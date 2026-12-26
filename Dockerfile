# spotreplay 앱 이미지. PC 개발, VM, Cloud Run이 같은 이미지를 쓴다 (I2, L1)
# 작성 Claude, 이해 확인 본인 (통과), 2026-12-19
# pdo_mysql 줄: 작성 Claude, 이해 확인 본인 (통과), 2026-12-21

# PHP 공식 이미지의 8.5 FPM, VM과 같은 Debian 13 (trixie) 기반. latest는 쓰지 않는다
FROM php:8.5-fpm-trixie

# Composer가 패키지를 받을 때 쓰는 도구 (zip 풀기 unzip, 원본 받기 git).
# 꼭 필요한 것만 깔고 (--no-install-recommends), 패키지 목록은 지워 이미지를 줄인다
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/*

# Laravel이 MariaDB에 붙을 때 쓰는 PHP 확장. 공식 이미지에는 PDO와 mysqlnd만 있고 이것은 없다.
# 이미지 안에 든 PHP 소스로 컴파일하는 공식 도우미 스크립트를 쓴다 (따로 깔 시스템 패키지 없음)
RUN docker-php-ext-install pdo_mysql

# Composer 공식 이미지에서 실행 파일 하나만 가져온다 (판 2, 이미지 약 0.9MB)
COPY --from=composer/composer:2-bin /composer /usr/bin/composer

# Laravel 프로젝트가 놓이는 곳. PC에서는 레포의 src/가 여기로 연결된다
WORKDIR /var/www/html

# ----- 여기부터는 VM과 Cloud Run용: 코드를 이미지 안에 넣는다. PC에서는 compose.dev.yaml이 src/를 위에 덮어 연결한다
# 작성 Claude, 이해 확인 본인 (통과), 2026-12-26

# 패키지 목록이 그대로면 아래 받기 단계는 다시 하지 않는다 (Docker 층 재사용). 그래서 코드보다 먼저 복사한다
COPY src/composer.json src/composer.lock ./
# composer.lock에 적힌 판 그대로. --no-dev: 시험 도구는 운영에 넣지 않는다. 코드가 아직 없어 스크립트는 다음 단계에서
RUN composer install --no-dev --no-interaction --no-progress --no-scripts --no-autoloader

COPY src/ ./
# 클래스를 찾는 표를 만들고, 골격의 스크립트 (package:discover)를 돌린다
RUN composer dump-autoload --no-dev --optimize
