<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

// 수집 실행 기록 한 행
// 작성 Claude, 이해 확인 본인 (통과), 2026-12-26
#[Fillable(['kind', 'started_at', 'finished_at', 'status', 'requests_total', 'requests_failed', 'raw_path', 'error'])]
class CollectionRun extends Model
{
    // 이 표에는 created_at, updated_at 칸이 없다
    public $timestamps = false;

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public static function begin(string $kind): self
    {
        return self::create(['kind' => $kind, 'started_at' => now(), 'status' => 'running']);
    }

    // 다 되면 succeeded, 일부 요청만 실패하면 partial, 하나도 못 받으면 failed
    public function finish(int $total, int $failed, ?string $rawPath = null, ?string $error = null): void
    {
        $this->update([
            'finished_at' => now(),
            'status' => match (true) {
                $failed === 0 => 'succeeded',
                $failed < $total => 'partial',
                default => 'failed',
            },
            'requests_total' => $total,
            'requests_failed' => $failed,
            'raw_path' => $rawPath,
            'error' => $error,
        ]);
    }

    // 도중에 예외로 멈췄을 때
    public function fail(string $error): void
    {
        $this->update(['finished_at' => now(), 'status' => 'failed', 'error' => $error]);
    }
}
