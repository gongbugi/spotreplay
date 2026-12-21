<?php

// 수집 실행 기록 표. 수집기가 한 번 돌 때마다 한 행
// 작성 Claude, 이해 확인 본인 (통과), 2026-12-21

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('collection_runs', function (Blueprint $table) {
            $table->id();
            // 무엇을 모았나: spot (capacityHistory) 또는 ondemand (Cloud Billing 가격 목록)
            $table->string('kind', 16);
            // 시각은 UTC로 적는다 (앱 시간대 UTC)
            $table->dateTime('started_at');
            // 도는 중이면 비어 있다
            $table->dateTime('finished_at')->nullable();
            // running, succeeded, partial (일부 요청만 실패), failed
            $table->string('status', 16);
            $table->unsignedInteger('requests_total')->default(0);
            $table->unsignedInteger('requests_failed')->default(0);
            // 이 실행이 버킷에 남긴 원본 위치 (gs://spotreplay-raw-spotreplay/raw/...)
            $table->string('raw_path')->nullable();
            // 실패했으면 그 내용
            $table->text('error')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collection_runs');
    }
};
