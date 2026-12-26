<?php

namespace App\Console\Commands;

use App\Collect\SpotCollector;
use App\Collect\Target;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

// php artisan collect:spot                                   전체
// php artisan collect:spot --location=us-west1 --type=e2-standard-4   한 건 시험
// 작성 Claude, 이해 확인 본인 (통과), 2026-12-26
#[Signature('collect:spot {--location= : 리전이나 존 하나 (시험)} {--type= : 머신 타입 하나 (시험)}')]
#[Description('스팟 가격과 선점률을 모아 원본은 버킷에, 값은 표에 넣는다')]
class CollectSpot extends Command
{
    public function handle(SpotCollector $collector): int
    {
        [$location, $type] = [$this->option('location'), $this->option('type')];
        if (($location === null) !== ($type === null)) {
            $this->error('--location과 --type은 같이 준다');

            return self::FAILURE;
        }

        $run = $location === null ? $collector->all() : $collector->one(new Target($location, $type));

        $seconds = (int) $run->started_at->diffInSeconds($run->finished_at);
        $this->info("실행 {$run->id}: {$run->status}, 요청 {$run->requests_total}개 중 실패 {$run->requests_failed}개, {$seconds}초. {$collector->summary()}");

        // 일부 실패도 0이 아닌 값으로 끝내 예약 작업 로그에서 눈에 띄게 한다
        return $run->status === 'succeeded' ? self::SUCCESS : self::FAILURE;
    }
}
