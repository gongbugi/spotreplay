<?php

declare(strict_types=1);

namespace App\Collect;

use App\Gcp\RawBucket;
use App\Models\CollectionRun;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Throwable;

// 스팟 수집 한 번: 목록 → 부르기 → 원본 올리기 → 표에 넣기.
// 원본을 먼저 올린다. 표는 원본에서 다시 만들 수 있지만 원본은 30일이 지나면 다시 못 받는다
// 작성 Claude, 이해 확인 본인 (통과), 2026-12-26. 12-29 목록을 못 받은 존 세기 (통과)
final class SpotCollector
{
    public function __construct(
        private readonly TargetList $targets,
        private readonly CapacityHistoryClient $client,
        private readonly RawBucket $bucket,
        private readonly SpotStore $store,
    ) {}

    /** 전체: 리전 전부, 존 전부, 원본은 버킷 raw/에 */
    public function all(): CollectionRun
    {
        return $this->record(function (CollectionRun $run, string $dir) {
            $zones = $this->targets->zones();
            $regions = TargetList::regionsOf($zones);

            $name = 'run-'.$run->started_at->format('Ymd\THis\Z');
            $prefix = 'raw/'.$run->started_at->format('Y/m')."/{$name}";
            $failed = count($this->targets->failedZones);   // 목록을 못 받은 존도 실패로 센다
            // 작은 쪽 (리전)을 먼저 끝내고 올린다: 존에서 끊겨도 리전은 남는다 (collect.sh와 같은 순서)
            foreach (['region' => $regions, 'zone' => $zones] as $kind => $targets) {
                $folder = "{$name}/{$kind}";
                File::makeDirectory("{$dir}/{$folder}", recursive: true);
                $failed += $this->client->download($targets, "{$dir}/{$folder}");
                $this->bucket->uploadFolder($dir, $folder, "{$prefix}-{$kind}.tar.gz");
            }

            $failed += $this->saveFolder("{$dir}/{$name}", $run);

            return [count($regions) + count($zones) + count($this->targets->failedZones), $failed, 'gs://'.config('services.gcp.raw_bucket')."/{$prefix}-*.tar.gz"];
        });
    }

    /** 시험용: 한 건만 불러 표에 넣는다. 버킷에는 올리지 않는다 */
    public function one(Target $target): CollectionRun
    {
        return $this->record(function (CollectionRun $run, string $dir) use ($target) {
            $failed = $this->client->download([$target], $dir);

            return [1, $failed + $this->saveFolder($dir, $run), null];
        });
    }

    /**
     * 폴더 안의 원본 JSON을 모두 표에 넣는다. 파일 하나가 이상해도 나머지는 넣는다
     *
     * @return int 넣지 못한 파일 수
     */
    public function saveFolder(string $dir, CollectionRun $run): int
    {
        $failed = 0;
        foreach (File::allFiles($dir) as $file) {
            if ($file->getExtension() !== 'json') {
                continue;
            }
            try {
                $this->store->save(Target::fromFileName($file->getFilename()), File::json($file->getPathname(), JSON_THROW_ON_ERROR), $run);
            } catch (Throwable $e) {
                $failed++;
                Log::error('원본을 표에 넣지 못했다', ['file' => $file->getFilename(), 'error' => $e->getMessage()]);
            }
        }

        return $failed;
    }

    // 실행 기록을 열고, 일을 하고, 결과를 적는다. 임시 폴더는 성공이든 실패든 지운다
    private function record(callable $work): CollectionRun
    {
        $run = CollectionRun::begin('spot');
        $dir = storage_path("app/private/collect/{$run->id}");
        File::makeDirectory($dir, recursive: true);
        try {
            [$total, $failed, $rawPath] = $work($run, $dir);
            $run->finish($total, $failed, $rawPath, $failed > 0 ? "{$failed}개 실패. 자세한 것은 로그" : null);
        } catch (Throwable $e) {
            $run->fail($e->getMessage());
            throw $e;
        } finally {
            File::deleteDirectory($dir);
        }

        return $run;
    }

    public function summary(): string
    {
        return "새로 넣은 날 {$this->store->inserted}개, 값이 달라진 날 {$this->store->changed}개";
    }
}
