<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// 선점률 한 행 (장소, 타입, PT 날짜)
// 작성 Claude, 이해 확인 본인 (통과), 2026-12-26
class SpotPreemptionRate extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        // 어느 DB든 늘 '0.10'처럼 소수 2자리 글자로 읽는다 (비교할 때 모양이 같아야 한다)
        return ['rate' => 'decimal:2'];
    }
}
