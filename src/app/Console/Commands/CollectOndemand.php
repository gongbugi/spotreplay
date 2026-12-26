<?php

namespace App\Console\Commands;

use App\Collect\OndemandCollector;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

// 작성 Claude, 이해 확인 본인 (통과), 2026-12-26
#[Signature('collect:ondemand')]
#[Description('온디맨드 가격 목록을 받아 원본은 버킷에, 코어와 메모리 단가는 표에 넣는다')]
class CollectOndemand extends Command
{
    public function handle(OndemandCollector $collector): int
    {
        $run = $collector->run();
        $seconds = (int) $run->started_at->diffInSeconds($run->finished_at);
        $this->info("실행 {$run->id}: {$run->status}, {$run->requests_total}쪽, {$seconds}초. 새로 넣은 단가 {$collector->inserted}개");

        return $run->status === 'succeeded' ? self::SUCCESS : self::FAILURE;
    }
}
