<?php

declare(strict_types=1);

namespace App\Collect;

use App\Models\CollectionRun;
use App\Models\SpotPreemptionRate;
use App\Models\SpotPrice;
use Illuminate\Support\Facades\Log;

// 응답 하나를 표에 넣는다. 매일 지난 30일을 다시 받으므로 대부분은 이미 있는 날이다
// 작성 Claude, 이해 확인 본인 (통과), 2026-12-26
final class SpotStore
{
    public int $inserted = 0;

    public int $changed = 0;

    public function save(Target $target, array $response, CollectionRun $run): void
    {
        // 선점률은 존과 리전 전체를 둘 다 넣는다 (리전 값은 존 값으로 다시 계산할 수 없다)
        $this->saveDays(
            SpotPreemptionRate::class,
            ['location' => $target->location, 'region' => $target->region(), 'machine_type' => $target->machineType],
            'rate',
            CapacityHistoryParser::rates($response),
            $run,
        );

        // 가격은 존마다 같으므로 (09 노트) 리전 응답에서만 넣는다
        if (! $target->isZone()) {
            $this->saveDays(
                SpotPrice::class,
                ['region' => $target->region(), 'machine_type' => $target->machineType],
                'price_usd',
                CapacityHistoryParser::prices($response),
                $run,
            );
        }
    }

    // 표에 없는 날만 넣는다. 이미 있는 날은 처음 값을 지키고, 값이 달라졌으면 기록만 남긴다
    private function saveDays(string $model, array $keys, string $column, array $days, CollectionRun $run): void
    {
        $existing = $model::where($keys)->pluck($column, 'day');

        $rows = [];
        foreach ($days as $day => $value) {
            if (! $existing->has($day)) {
                $rows[] = [...$keys, 'day' => $day, $column => $value, 'collection_run_id' => $run->id];
            } elseif ($existing[$day] !== $value) {
                $this->changed++;
                Log::warning('이미 있는 날의 값이 달라졌다 (처음 값을 지킴)', [...$keys, 'day' => $day, 'old' => $existing[$day], 'new' => $value]);
            }
        }

        $model::insert($rows);
        $this->inserted += count($rows);
    }
}
