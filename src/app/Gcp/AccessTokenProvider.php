<?php

declare(strict_types=1);

namespace App\Gcp;

// GCP API를 부를 때 쓰는 출입증 (access token)을 주는 것.
// 어디서 받아 오는지는 PC와 VM이 다르므로, 쓰는 쪽은 이 인터페이스만 안다 (L1)
// 작성 Claude, 이해 확인 본인 (통과), 2026-12-26
interface AccessTokenProvider
{
    public function token(): string;
}
