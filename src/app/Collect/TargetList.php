<?php

declare(strict_types=1);

namespace App\Collect;

use App\Gcp\AccessTokenProvider;
use App\Gcp\Retry;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

// 무엇을 모을지 (S2): 계열마다 대표 크기 -standard-4 + 크기 비교용 n2 네 개, 실제로 있는 존에서만.
// 손으로 적지 않고 GCP에 물어서 만든다. 새 계열이나 존이 생기면 저절로 들어온다
// 전체 목록 (aggregated/machineTypes) 한 번으로 받지 않는다: 같은 줄을 되풀이해 빠뜨린다 (12-27에 잼). 존마다 따로 요청하면 빠지지 않는다
// 작성 Claude, 이해 확인 본인 (통과), 2026-12-29
final class TargetList
{
    private const FILTER = 'name eq ".*-standard-4|n2-standard-(2|8|16|32)"';

    /** @var list<string> 목록을 끝내 못 받은 존. 수집기가 실패 수에 더한다 */
    public array $failedZones = [];

    public function __construct(private readonly AccessTokenProvider $tokens) {}

    /** @return list<Target> */
    public function zones(): array
    {
        $this->failedZones = [];
        $targets = [];

        foreach ($this->items('zones') as $zone) {
            try {
                foreach ($this->items("zones/{$zone['name']}/machineTypes", ['filter' => self::FILTER]) as $type) {
                    $targets[] = new Target($zone['name'], $type['name']);
                }
            } catch (Throwable $e) {
                // 존 하나 때문에 나머지 존의 하루를 잃지 않는다. 적어 두고 다음 존으로
                $this->failedZones[] = $zone['name'];
                Log::error('머신 타입 목록을 못 받은 존', ['zone' => $zone['name'], 'error' => $e->getMessage()]);
            }
        }

        if ($targets === []) {
            throw new RuntimeException('머신 타입 목록을 한 존에서도 못 받았다');   // 빈 원본을 버킷에 올리지 않게 여기서 멈춘다
        }

        return $targets;
    }

    // 목록 하나를 끝까지 받는다. 한 쪽에 최대 500개라 다음 쪽이 있으면 이어서 부른다
    private function items(string $path, array $query = []): array
    {
        $items = [];
        $page = '';
        do {
            $answer = Http::withToken($this->tokens->token())
                ->retry(3, 10_000, Retry::worthIt(...))
                ->get('https://compute.googleapis.com/compute/v1/projects/'.config('services.gcp.project')."/{$path}", array_merge($query, [
                    'maxResults' => 500,
                    'pageToken' => $page,
                ]))->throw()->json();

            $found = $answer['items'] ?? [];           // 찾는 타입이 없는 존은 items 칸이 없을 수 있다. 그때는 빈 목록
            $items = array_merge($items, $found);      // 지금까지 받은 목록 뒤에 붙인다
            $page = $answer['nextPageToken'] ?? '';    // 다음 쪽이 없으면 이 칸이 없다. 그때는 빈 글자
        } while ($page !== '');

        return $items;
    }

    /**
     * 존 목록에서 리전 목록을 뽑는다 (같은 리전, 타입은 한 번만)
     *
     * @param  list<Target>  $zones
     * @return list<Target>
     */
    public static function regionsOf(array $zones): array
    {
        $regions = [];
        foreach ($zones as $zone) {
            $regions["{$zone->region()} {$zone->machineType}"] = new Target($zone->region(), $zone->machineType);
        }

        return array_values($regions);
    }
}
