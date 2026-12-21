<?php

// 온디맨드 단가 표. 리전 하나, 계열 하나, 코어나 메모리, 하루에 한 행 (T2)
// 가격 목록에는 머신 타입 값이 없고 계열의 코어, 메모리 단가만 있다 (24 노트).
// 머신 타입 값 = vCPU 수 × 코어 단가 + GiB × 메모리 단가. 12-24 수집기 때 이 표가 바뀔 수 있다
// 작성 Claude, 이해 확인 본인 (통과), 2026-12-21

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ondemand_unit_prices', function (Blueprint $table) {
            $table->id();
            $table->string('region', 32);
            // 머신 계열 (e2, n2, c3 ...)
            $table->string('series', 16);
            // core (vCPU 1개 1시간) 또는 ram (메모리 1GiB 1시간)
            $table->string('resource', 8);
            $table->date('day');
            // USD. core면 vCPU 시간당, ram이면 GiB 시간당
            $table->decimal('price_usd', 12, 9);
            // 가격 목록의 SKU 번호 (CF4E-A0C7-E3BF 같은 것). 어느 항목에서 온 값인지 거슬러 찾을 때
            $table->string('sku_id', 32);
            $table->foreignId('collection_run_id')->constrained();
            // 같은 리전, 계열, 코어나 메모리, 날은 한 행만 들어간다
            $table->unique(['region', 'series', 'resource', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ondemand_unit_prices');
    }
};
