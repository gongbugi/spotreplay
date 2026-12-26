<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// 매일 PT 01:00 (한국 겨울 18:00, 여름 17:00). GCP의 하루가 PT 자정에 끝나므로 그 뒤에 어제까지를 받는다 (S2).
// 같은 시각의 예약은 적힌 순서대로 하나씩 돈다: 스팟이 끝난 뒤 온디맨드 (온디맨드는 스팟 표를 보고 고른다)
// 작성 Claude, 이해 확인 본인 (통과), 2026-12-26
// 예약 작업의 출력은 기본으로 버려진다. 컨테이너 1번 프로세스의 출력으로 보내 docker compose logs에서 보이게 한다
Schedule::command('collect:spot')->dailyAt('01:00')->timezone('America/Los_Angeles')->appendOutputTo('/proc/1/fd/1');
Schedule::command('collect:ondemand')->dailyAt('01:00')->timezone('America/Los_Angeles')->appendOutputTo('/proc/1/fd/1');
