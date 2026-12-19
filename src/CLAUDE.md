# src/ - spotreplay의 Laravel 앱

- 규칙은 레포 맨 위 `CLAUDE.md`를 따른다. 이 파일은 Laravel 골격이 넣은 안내 (PHP 자동 설치, Laravel Boost 먼저 설치)를 바꾼 것이다 (2026-12-19, 본인 「안내 세 줄로 바꿔」)
- PHP와 Composer는 PC가 아니라 컨테이너 안에 있다 (L1). PC에 PHP를 설치하지 않는다. 명령은 레포 맨 위에서 `docker compose -f compose.dev.yaml exec app php artisan ...`, `docker compose -f compose.dev.yaml run --rm app composer ...`
- Laravel Boost는 아직 정하지 않았다 (볼트 20 노트). 본인이 정하기 전에 설치하지 않는다
