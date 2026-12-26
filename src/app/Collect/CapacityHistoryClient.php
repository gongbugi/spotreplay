<?php

declare(strict_types=1);

namespace App\Collect;

use App\Gcp\AccessTokenProvider;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

// 대상마다 capacityHistory를 부르고, 성공한 답을 받은 그대로 파일로 남긴다
// 작성 Claude, 이해 확인 본인 (통과), 2026-12-26
final class CapacityHistoryClient
{
    private const TRIES = 3;

    public function __construct(private readonly AccessTokenProvider $tokens) {}

    /**
     * @param  list<Target>  $targets
     * @return int 끝까지 실패한 수
     */
    public function download(array $targets, string $dir): int
    {
        $failed = 0;
        $todo = $targets;

        for ($try = 1; $try <= self::TRIES && $todo !== []; $try++) {
            if ($try > 1) {
                Sleep::for(($try - 1) * 10)->seconds();   // 10초, 20초 쉬고 다시
            }
            $again = [];
            foreach (array_chunk($todo, 100) as $chunk) {
                foreach ($this->askTogether($chunk) as $i => $answer) {
                    $status = $answer instanceof Response ? $answer->status() : 0;   // 0 = 연결 자체가 실패
                    if ($status === 200) {
                        file_put_contents("{$dir}/{$chunk[$i]->fileName()}", $answer->body());
                    } elseif ($status === 0 || $status === 429 || $status >= 500) {
                        $again[] = $chunk[$i];   // 잠깐 문제일 수 있다: 다시 부른다
                    } else {
                        $failed++;               // 400, 403은 다시 불러도 같다
                        Log::error("capacityHistory {$status}", ['target' => $chunk[$i]->fileName(), 'body' => $answer->body()]);
                    }
                }
            }
            $todo = $again;
        }

        foreach ($todo as $target) {
            Log::error('capacityHistory를 '.self::TRIES.'번 불러도 실패', ['target' => $target->fileName()]);
        }

        return $failed + count($todo);
    }

    // 최대 100개를 동시에 8개씩 부른다. 답은 끝난 순서로 오지만 번호 ($i)는 넣을 때 그대로라 누구의 답인지 안다
    private function askTogether(array $chunk): array
    {
        // 메타데이터 서버는 곧 끝날 출입증을 줄 수도 있다. 100개마다 새로 물어 도중에 끊기지 않게 한다
        $token = $this->tokens->token();
        $project = config('services.gcp.project');

        return Http::pool(fn (Pool $pool) => array_map(
            fn (Target $target) => $pool->withToken($token)->timeout(30)->post(
                "https://compute.googleapis.com/compute/beta/projects/{$project}/regions/{$target->region()}/advice/capacityHistory",
                $target->requestBody(),
            ),
            $chunk,
        ), concurrency: 8);
    }
}
