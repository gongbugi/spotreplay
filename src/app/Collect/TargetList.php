<?php

declare(strict_types=1);

namespace App\Collect;

use App\Gcp\AccessTokenProvider;
use App\Gcp\Retry;
use Illuminate\Support\Facades\Http;

// 무엇을 모을지 (S2): 계열마다 대표 크기 -standard-4 + 크기 비교용 n2 네 개, 실제로 있는 존에서만.
// 손으로 적지 않고 GCP에 물어서 만든다. 새 계열이나 존이 생기면 저절로 들어온다
// 작성 Claude, 이해 확인 본인 (통과), 2026-12-26
final class TargetList
{
    private const FILTER = 'name eq ".*-standard-4|n2-standard-(2|8|16|32)"';

    public function __construct(private readonly AccessTokenProvider $tokens) {}

    /** @return list<Target> */
    public function zones(): array
    {
        $targets = [];
        $page = '';
        do {
            $answer = Http::withToken($this->tokens->token())
                ->retry(3, 10_000, Retry::worthIt(...))
                ->get('https://compute.googleapis.com/compute/v1/projects/'.config('services.gcp.project').'/aggregated/machineTypes', [
                    'filter' => self::FILTER,
                    'maxResults' => 500,
                    'pageToken' => $page,
                ])->throw()->json();

            foreach ($answer['items'] as $place) {
                foreach ($place['machineTypes'] ?? [] as $type) {
                    $targets[] = new Target($type['zone'], $type['name']);
                }
            }
            $page = $answer['nextPageToken'] ?? '';   // 다음 쪽이 없으면 이 칸이 없다
        } while ($page !== '');

        return $targets;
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
