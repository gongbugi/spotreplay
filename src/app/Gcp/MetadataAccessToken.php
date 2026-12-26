<?php

declare(strict_types=1);

namespace App\Gcp;

use Illuminate\Support\Facades\Http;

// VM용. GCP의 VM 안에서만 닿는 메타데이터 서버가 VM에 붙은 서비스 계정 (spotreplay-vm)의 출입증을 준다.
// 그래서 VM에는 키 파일도 비밀값도 없다
// 작성 Claude, 이해 확인 본인 (통과), 2026-12-26
final class MetadataAccessToken implements AccessTokenProvider
{
    private const URL = 'http://metadata.google.internal/computeMetadata/v1/instance/service-accounts/default/token';

    public function token(): string
    {
        return Http::withHeader('Metadata-Flavor', 'Google')
            ->timeout(5)
            ->get(self::URL)
            ->throw()
            ->json('access_token');
    }
}
