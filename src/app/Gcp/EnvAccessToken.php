<?php

declare(strict_types=1);

namespace App\Gcp;

// PC용 (P1). 명령을 칠 때 환경 변수 GCP_ACCESS_TOKEN으로 넘긴 출입증을 그대로 준다.
// gcloud가 만든 1시간짜리라 시간이 지나면 못 쓴다. 파일로 남기지 않는다
// 작성 Claude, 이해 확인 본인 (통과), 2026-12-26
final class EnvAccessToken implements AccessTokenProvider
{
    public function __construct(private readonly string $token) {}

    public function token(): string
    {
        return $this->token;
    }
}
