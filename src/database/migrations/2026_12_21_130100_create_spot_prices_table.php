<?php

// 스팟 가격 표. 리전 하나, 머신 타입 하나, 하루에 한 행 (T2)
// 가격은 리전 단위다 (존 가격은 늘 리전 가격과 같았다, 09 노트)
// 작성 Claude, 이해 확인 본인 (통과), 2026-12-21

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('spot_prices', function (Blueprint $table) {
            $table->id();
            // us-west1 같은 리전 이름 (원본에서 가장 긴 장소 이름 25자)
            $table->string('region', 32);
            // e2-standard-4 같은 머신 타입 (원본에서 가장 긴 것 14자)
            $table->string('machine_type', 32);
            // PT (태평양 시간) 날짜. GCP의 하루 경계가 PT 자정이다. API의 여러 날 구간은 날마다 한 행으로 펼친다
            $table->date('day');
            // 1시간 USD. 원본 listPrice의 units (정수 달러) + nanos (소수 9자리)
            $table->decimal('price_usd', 12, 9);
            // 이 행을 넣은 수집 실행 (collection_runs 표의 id)
            $table->foreignId('collection_run_id')->constrained();
            // 같은 리전, 타입, 날은 한 행만 들어간다
            $table->unique(['region', 'machine_type', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('spot_prices');
    }
};
