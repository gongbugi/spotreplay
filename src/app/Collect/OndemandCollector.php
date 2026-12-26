<?php

declare(strict_types=1);

namespace App\Collect;

use App\Gcp\AccessTokenProvider;
use App\Gcp\Retry;
use App\Gcp\RawBucket;
use App\Models\CollectionRun;
use App\Models\OndemandUnitPrice;
use App\Models\SpotPrice;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

// 온디맨드 단가 수집 한 번: 가격 목록을 쪽마다 받아 파일로 → 전부 압축해 버킷에 (O1) → 코어, 메모리 단가만 표에
// 작성 Claude, 이해 확인 본인 (통과), 2026-12-26
final class OndemandCollector
{
    // Compute Engine의 서비스 번호 (24 노트)
    private const URL = 'https://cloudbilling.googleapis.com/v1/services/6F81-5844-456A/skus';

    public int $inserted = 0;

    public function __construct(private readonly AccessTokenProvider $tokens, private readonly RawBucket $bucket) {}

    public function run(): CollectionRun
    {
        $run = CollectionRun::begin('ondemand');
        $dir = storage_path("app/private/collect/{$run->id}");
        try {
            $name = 'run-'.$run->started_at->format('Ymd\THis\Z');
            File::makeDirectory("{$dir}/{$name}/ondemand", recursive: true);

            $pages = $this->downloadPages("{$dir}/{$name}/ondemand");
            $rawPath = $this->bucket->uploadFolder($dir, "{$name}/ondemand", 'raw/'.$run->started_at->format('Y/m')."/{$name}-ondemand.tar.gz");
            $missing = $this->save(glob("{$dir}/{$name}/ondemand/*.json"), $run);

            $run->finish($pages, 0, $rawPath);
            if ($missing !== []) {
                // 요청은 다 됐지만 단가를 못 찾은 계열이 있다 (새 계열의 이름이 다를 때). 원본은 올라갔으니 규칙을 고쳐 다시 넣는다
                $run->update(['status' => 'partial', 'error' => '단가를 못 찾음: '.implode(', ', array_slice($missing, 0, 20))]);
                Log::error('온디맨드 단가를 못 찾은 것이 있다', ['missing' => $missing]);
            }
        } catch (Throwable $e) {
            $run->fail($e->getMessage());
            throw $e;
        } finally {
            File::deleteDirectory($dir);
        }

        return $run;
    }

    private function downloadPages(string $dir): int
    {
        $page = 0;
        $next = '';
        do {
            $answer = Http::withToken($this->tokens->token())
                // PC의 사람 계정 출입증은 어느 프로젝트로 셀지 알려 줘야 한다. VM의 서비스 계정은 자기 프로젝트로 세므로 붙이지 않는다
                ->when(config('services.gcp.access_token'), fn ($http) => $http->withHeader('x-goog-user-project', config('services.gcp.project')))
                ->timeout(60)
                ->retry(3, 10_000, Retry::worthIt(...))
                ->get(self::URL, ['pageSize' => 5000, 'pageToken' => $next])
                ->throw();
            $page++;
            file_put_contents("{$dir}/skus-{$page}.json", $answer->body());
            $next = $answer->json('nextPageToken') ?? '';   // 마지막 쪽은 빈 글자로 온다
        } while ($next !== '');

        return $page;
    }

    /**
     * @param  list<string>  $files
     * @return list<string> 스팟은 모으는데 온디맨드 단가를 못 찾은 (리전 계열 코어나 메모리)
     */
    private function save(array $files, CollectionRun $run): array
    {
        $wanted = $this->wanted();
        // 가격 목록에는 날짜가 없다 (effectiveTime은 물어본 때, 24 노트). 받은 날의 PT 날짜를 적는다
        $day = $run->started_at->setTimezone('America/Los_Angeles')->format('Y-m-d');

        $rows = [];
        foreach ($files as $file) {
            foreach (File::json($file, JSON_THROW_ON_ERROR)['skus'] as $sku) {
                $unit = UnitPriceParser::parse($sku);
                // 항목 하나가 여러 리전을 덮는다. 스팟을 모으는 (리전, 계열)만 넣는다
                foreach ($unit['regions'] ?? [] as $region) {
                    $key = "{$region} {$unit['series']} {$unit['resource']}";
                    if (! isset($wanted[$key])) {
                        continue;
                    }
                    if (isset($rows[$key])) {
                        throw new RuntimeException("단가가 두 개다: {$key} ({$rows[$key]['sku_id']}, {$unit['sku']})");
                    }
                    $rows[$key] = [
                        'region' => $region, 'series' => $unit['series'], 'resource' => $unit['resource'], 'day' => $day,
                        'price_usd' => $unit['price'], 'sku_id' => $unit['sku'], 'collection_run_id' => $run->id,
                    ];
                }
            }
        }

        // 같은 날 다시 돌리면 이미 있는 행은 건너뛴다
        $this->inserted = OndemandUnitPrice::insertOrIgnore(array_values($rows));

        return array_keys(array_diff_key($wanted, $rows));
    }

    /** @return array<string, true> 스팟 가격 표에 있는 (리전, 계열)마다 core와 ram */
    private function wanted(): array
    {
        $wanted = [];
        foreach (SpotPrice::select('region', 'machine_type')->distinct()->get() as $row) {
            $series = strtok($row->machine_type, '-');   // e2-standard-4 → e2
            $wanted["{$row->region} {$series} core"] = true;
            $wanted["{$row->region} {$series} ram"] = true;
        }
        if ($wanted === []) {
            throw new RuntimeException('스팟 가격 표가 비었다. collect:spot을 먼저 돌린다');
        }

        return $wanted;
    }
}
