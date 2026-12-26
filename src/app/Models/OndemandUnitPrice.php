<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// 온디맨드 단가 한 행 (리전, 계열, core나 ram, PT 날짜)
// 작성 Claude, 이해 확인 본인 (통과), 2026-12-26
class OndemandUnitPrice extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        // 어느 DB든 늘 '0.021812000'처럼 소수 9자리 글자로 읽는다 (비교할 때 모양이 같아야 한다)
        return ['price_usd' => 'decimal:9'];
    }
}
