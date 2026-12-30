<?php

namespace Tests\Feature;

use App\Collect\SpotCollector;
use App\Collect\Target;
use App\Gcp\RawBucket;
use App\Models\CollectionRun;
use App\Models\SpotPreemptionRate;
use App\Models\SpotPrice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use RuntimeException;
use Tests\TestCase;

// GCP를 부르지 않고 가짜 응답으로 본다. DB는 메모리 안 SQLite
// 작성 Claude, 이해 확인 본인 (통과), 2026-12-26. 12-29 존마다 요청하는 시험 둘 (통과)
class CollectSpotTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.gcp.access_token' => 'fake']);
        Sleep::fake();
        Http::preventStrayRequests();
    }

    private function history(float $rate = 0.1): array
    {
        $interval = ['startTime' => '2026-12-10T08:00:00Z', 'endTime' => '2026-12-12T08:00:00Z'];

        return [
            'preemptionHistory' => [['interval' => $interval, 'preemptionRate' => $rate]],
            'priceHistory' => [['interval' => $interval, 'listPrice' => ['currencyCode' => 'USD', 'nanos' => 80424000]]],
        ];
    }

    // 존 셋: a와 b에는 e2-standard-4가 있고 c에는 맞는 것이 없다. 존 목록은 일부러 두 쪽으로 나눠 준다
    private function fakeGcp(mixed $history, mixed $zoneB = null): void
    {
        $types = Http::response(['items' => [['name' => 'e2-standard-4']]]);
        Http::fake([
            '*/zones?*' => Http::sequence()
                ->push(['items' => [['name' => 'us-west1-a'], ['name' => 'us-west1-b']], 'nextPageToken' => 'p2'])
                ->push(['items' => [['name' => 'us-west1-c']]]),
            '*/zones/us-west1-a/machineTypes*' => $types,
            '*/zones/us-west1-b/machineTypes*' => $zoneB ?? $types,
            '*/zones/us-west1-c/machineTypes*' => Http::response(['warning' => ['code' => 'NO_RESULTS_ON_PAGE']]),
            '*/advice/capacityHistory' => $history,
            'storage.googleapis.com/*' => fn (Request $r) => Http::response(['md5Hash' => base64_encode(md5($r->body(), true))]),
        ]);
    }

    public function test_존과_리전을_모으고_원본을_덮어쓰기_금지로_올린다(): void
    {
        $this->fakeGcp(Http::response($this->history()));

        $this->artisan('collect:spot')->assertSuccessful();

        // 리전 1 + 존 2 = 3건, 이틀치. 가격은 리전에서만
        $this->assertSame(6, SpotPreemptionRate::count());
        $this->assertSame(2, SpotPrice::count());
        $run = CollectionRun::sole();
        $this->assertSame(['succeeded', 3, 0], [$run->status, $run->requests_total, $run->requests_failed]);
        Http::assertSentCount(2 + 3 + 3 + 2);   // 존 목록 두 쪽, 존마다 한 번, 수집 3건, 올리기 2번
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'ifGenerationMatch=0') && str_contains(urldecode($r->url()), '-zone.tar.gz'));
    }

    public function test_한_존의_목록을_못_받아도_나머지는_모으고_일부_실패로_남긴다(): void
    {
        $this->fakeGcp(Http::response($this->history()), zoneB: Http::response('', 503));

        $this->artisan('collect:spot')->assertFailed();

        // 리전 1 + 존 a = 2건은 표에. 못 받은 존 b가 실패 1
        $this->assertSame(4, SpotPreemptionRate::count());
        $run = CollectionRun::sole();
        $this->assertSame(['partial', 3, 1], [$run->status, $run->requests_total, $run->requests_failed]);
    }

    public function test_목록을_하나도_못_받으면_빈_원본을_올리지_않고_멈춘다(): void
    {
        Http::fake([
            '*/zones?*' => Http::response(['items' => [['name' => 'us-west1-a']]]),
            '*/zones/us-west1-a/machineTypes*' => Http::response('no', 403),
            // 올리기도 되는 것처럼 답해 둔다. 막아 두면 코드가 안 멈춰도 여기서 멈춰 시험이 통과해 버린다
            'storage.googleapis.com/*' => fn (Request $r) => Http::response(['md5Hash' => base64_encode(md5($r->body(), true))]),
        ]);

        try {
            app(SpotCollector::class)->all();
        } catch (RuntimeException) {
            // 멈추는 것이 맞다. 무엇이 남았는지는 아래에서 본다
        }

        $this->assertSame('failed', CollectionRun::sole()->status);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'storage.googleapis.com'));
    }

    public function test_다시_돌리면_새로_넣지_않고_처음_값을_지킨다(): void
    {
        $this->fakeGcp(Http::sequence()->push($this->history(0.1))->push($this->history(0.9)));

        $this->artisan('collect:spot --location=us-west1 --type=e2-standard-4')->assertSuccessful();
        $this->artisan('collect:spot --location=us-west1 --type=e2-standard-4')
            ->expectsOutputToContain('새로 넣은 날 0개, 값이 달라진 날 2개')->assertSuccessful();

        $this->assertSame(2, SpotPreemptionRate::where('rate', 0.1)->count());
    }

    public function test_429는_다시_부르고_403은_다시_부르지_않는다(): void
    {
        $this->fakeGcp(Http::sequence()->push('', 429)->push('', 503)->push($this->history()));
        $this->artisan('collect:spot --location=us-west1 --type=e2-standard-4')->assertSuccessful();
        Http::assertSentCount(3);
        Sleep::assertSleptTimes(2);
    }

    public function test_권한이_없으면_실패로_남는다(): void
    {
        $this->fakeGcp(Http::response('no', 403));
        $this->artisan('collect:spot --location=us-west1 --type=e2-standard-4')->assertFailed();

        $this->assertSame('failed', CollectionRun::sole()->status);
        Http::assertSentCount(1);
    }

    public function test_같은_이름이_있으면_한_번만_올려_보고_503이면_다시_올린다(): void
    {
        File::ensureDirectoryExists(storage_path('framework/testing/raw/f'));
        File::put(storage_path('framework/testing/raw/f/a.txt'), 'a');
        Http::fake(['storage.googleapis.com/*' => Http::sequence()
            ->push('', 412)
            ->push('', 503)->pushResponse(fn (Request $r) => Http::response(['md5Hash' => base64_encode(md5($r->body(), true))]))]);
        $upload = fn () => app(RawBucket::class)->uploadFolder(storage_path('framework/testing/raw'), 'f', 'trial/x.tar.gz');

        try {
            $upload();
            $this->fail('412인데 올라갔다고 했다');
        } catch (RequestException $e) {
            $this->assertSame(412, $e->response->status());
        }
        Http::assertSentCount(1);

        $upload();
        Http::assertSentCount(3);
    }

    public function test_존_이름에서_리전을_뽑는다(): void
    {
        $this->assertSame('europe-west8', (new Target('europe-west8-b', 'x'))->region());
        $this->assertTrue((new Target('europe-west8-b', 'x'))->isZone());
        $this->assertFalse((new Target('europe-west8', 'x'))->isZone());
    }
}
