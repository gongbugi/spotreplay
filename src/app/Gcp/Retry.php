<?php

declare(strict_types=1);

namespace App\Gcp;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Throwable;

// 다시 부를 만한 실패인가. 연결 실패, 429, 5xx는 잠깐 문제일 수 있고 400, 403, 412는 다시 불러도 같다
// 작성 Claude, 이해 확인 본인 (통과), 2026-12-26
final class Retry
{
    public static function worthIt(Throwable $e): bool
    {
        if ($e instanceof RequestException) {
            return $e->response->status() === 429 || $e->response->status() >= 500;
        }

        return $e instanceof ConnectionException;
    }
}
