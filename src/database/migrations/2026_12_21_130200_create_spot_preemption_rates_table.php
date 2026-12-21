<?php

// 선점률 표. 장소 하나 (존 또는 리전 전체), 머신 타입 하나, 하루에 한 행 (T2)
// 작성 Claude, 이해 확인 본인 (통과), 2026-12-21

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('spot_preemption_rates', function (Blueprint $table) {
            $table->id();
            // 존 (us-east4-c) 또는 리전 전체 (us-east4)
            $table->string('location', 32);
            // 존이면 그 존이 속한 리전, 리전 전체면 location과 같다. 가격 표와 이을 때 쓴다
            $table->string('region', 32);
            $table->string('machine_type', 32);
            // PT 날짜. 같은 값이 이어진 여러 날 구간은 날마다 같은 값으로 펼친다
            $table->date('day');
            // 원본 값은 0 ~ 1, 소수 둘째 자리까지다 (12-13 수집분 전체).
            // DECIMAL(3,2)는 -9.99 ~ 9.99를 받는다 (12-21 시험: 1.5는 들어가고 10은 막힘).
            // 그래서 0 ~ 1 검사는 수집기가 넣기 전에 한다 (12-22)
            $table->decimal('rate', 3, 2);
            $table->foreignId('collection_run_id')->constrained();
            // 같은 장소, 타입, 날은 한 행만 들어간다
            $table->unique(['location', 'machine_type', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('spot_preemption_rates');
    }
};
