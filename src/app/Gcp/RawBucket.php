<?php

declare(strict_types=1);

namespace App\Gcp;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use RuntimeException;

// 원본을 압축해 리전 B 버킷의 raw/에 새 파일로 올린다. 지우기와 덮어쓰기는 이 클래스에 없다 (규칙 5)
// 작성 Claude, 이해 확인 본인 (통과), 2026-12-26
final class RawBucket
{
    public function __construct(private readonly AccessTokenProvider $tokens) {}

    /**
     * $base 안의 폴더 $folder를 tar.gz로 묶어 올린다
     *
     * @return string 올린 곳 (gs://...)
     */
    public function uploadFolder(string $base, string $folder, string $objectName): string
    {
        $archive = "{$base}/upload.tar.gz";
        Process::run(['tar', 'czf', $archive, '-C', $base, $folder])->throw();
        $bytes = file_get_contents($archive);
        unlink($archive);

        $bucket = config('services.gcp.raw_bucket');
        $answer = Http::withToken($this->tokens->token())
            ->timeout(120)
            ->retry(3, 10_000, Retry::worthIt(...), throw: false)
            ->withBody($bytes, 'application/gzip')
            ->withQueryParameters([
                'uploadType' => 'media',
                'name' => $objectName,
                // 0 = 「같은 이름이 하나도 없을 때만」. 이미 있으면 412로 거절된다 → 덮어쓰지 못한다
                'ifGenerationMatch' => 0,
            ])
            ->post("https://storage.googleapis.com/upload/storage/v1/b/{$bucket}/o")
            ->throw();

        // 버킷이 받은 파일이 보낸 것과 같은지 지문 (MD5)으로 확인한다
        if ($answer->json('md5Hash') !== base64_encode(md5($bytes, true))) {
            throw new RuntimeException("올린 파일이 보낸 것과 다르다: {$objectName}");
        }

        return "gs://{$bucket}/{$objectName}";
    }
}
