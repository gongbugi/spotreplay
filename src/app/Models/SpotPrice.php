<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// 스팟 가격 한 행 (리전, 타입, PT 날짜)
// 작성 Claude, 이해 확인 본인 (통과), 2026-12-26
class SpotPrice extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        // 어느 DB든 늘 '0.080424000'처럼 소수 9자리 글자로 읽는다 (비교할 때 모양이 같아야 한다)
        return ['price_usd' => 'decimal:9'];
    }
}
