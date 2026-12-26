<?php

namespace App\Console\Commands;

use App\Collect\SpotCollector;
use App\Models\CollectionRun;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

// 이미 있는 원본 (손 수집분)을 표에 넣는다. GCP는 부르지 않는다
// php artisan import:spot /폴더/run-20261213T071858Z   → 그 이름으로 시작하는 -region, -zone tar.gz 둘을 읽는다
// 작성 Claude, 이해 확인 본인 (통과), 2026-12-26
#[Signature('import:spot {run : 압축 파일 두 개의 앞부분 경로}')]
#[Description('버킷에서 받아 둔 스팟 원본을 표에 넣는다')]
class ImportSpot extends Command
{
    public function handle(SpotCollector $collector): int
    {
        $path = $this->argument('run');
        $name = basename($path);
        $startedAt = Carbon::createFromFormat('Ymd\THis\Z', substr($name, 4), 'UTC');

        $run = CollectionRun::create([
            'kind' => 'spot', 'started_at' => $startedAt, 'status' => 'running',
        ]);
        $dir = storage_path("app/private/collect/{$run->id}");
        File::makeDirectory($dir, recursive: true);
        try {
            foreach (['region', 'zone'] as $kind) {
                Process::run(['tar', 'xzf', "{$path}-{$kind}.tar.gz", '-C', $dir])->throw();
            }
            $total = count(glob("{$dir}/{$name}/*/*.json"));
            $failed = $collector->saveFolder($dir, $run);
            $run->finish($total, $failed, 'gs://'.config('services.gcp.raw_bucket').'/raw/'.$startedAt->format('Y/m')."/{$name}-*.tar.gz");
        } finally {
            File::deleteDirectory($dir);
        }

        $this->info("실행 {$run->id}: {$run->status}, 파일 {$total}개 중 실패 {$failed}개. {$collector->summary()}");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
