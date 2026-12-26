<?php

namespace Tests\Feature;

use App\Collect\UnitPriceParser;
use App\Models\CollectionRun;
use App\Models\OndemandUnitPrice;
use App\Models\SpotPrice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// 작성 Claude, 이해 확인 본인 (통과), 2026-12-26
class CollectOndemandTest extends TestCase
{
    use RefreshDatabase;

    private function sku(string $id, string $description, int $nanos, string $unit = 'h', string $usage = 'OnDemand', array $regions = ['us-west1', 'us-east1']): array
    {
        return [
            'skuId' => $id, 'description' => $description, 'category' => ['usageType' => $usage], 'serviceRegions' => $regions,
            'pricingInfo' => [['pricingExpression' => [
                'usageUnit' => $unit,
                'tieredRates' => [['unitPrice' => ['currencyCode' => 'USD', 'units' => '0', 'nanos' => $nanos]]],
            ]]],
        ];
    }

    private function collect(array $skus): void
    {
        config(['services.gcp.access_token' => 'fake']);
        Http::preventStrayRequests();
        Http::fake([
            'cloudbilling.googleapis.com/*pageToken=p2*' => Http::response(['skus' => array_slice($skus, 1), 'nextPageToken' => '']),
            'cloudbilling.googleapis.com/*' => Http::response(['skus' => array_slice($skus, 0, 1), 'nextPageToken' => 'p2']),
            'storage.googleapis.com/*' => fn (Request $r) => Http::response(['md5Hash' => base64_encode(md5($r->body(), true))]),
        ]);
        // 스팟은 us-west1의 e2만 모으는 것으로 둔다
        $run = CollectionRun::begin('spot');
        SpotPrice::insert(['region' => 'us-west1', 'machine_type' => 'e2-standard-4', 'day' => '2026-12-24', 'price_usd' => '0.080424000', 'collection_run_id' => $run->id]);
    }

    public function test_스팟을_모으는_리전과_계열의_코어와_메모리만_넣는다(): void
    {
        $this->collect([
            $this->sku('CORE', 'E2 Instance Core running in Americas', 21812000),
            $this->sku('RAM', 'E2 Instance Ram running in Americas', 2924000, 'GiBy.h'),
            $this->sku('CUSTOM', 'E2 Custom Instance Core running in Americas', 1),
            $this->sku('SPOT', 'Spot Preemptible E2 Instance Core running in Americas', 2, usage: 'Preemptible'),
            $this->sku('N2', 'N2 Instance Core running in Americas', 3),
        ]);

        $this->artisan('collect:ondemand')->assertSuccessful();

        $this->assertSame(['CORE', 'RAM'], OndemandUnitPrice::orderBy('sku_id')->pluck('sku_id')->all());
        $this->assertSame(['us-west1'], OndemandUnitPrice::distinct()->pluck('region')->all());
        $this->assertSame(2, CollectionRun::where('kind', 'ondemand')->sole()->requests_total);
    }

    public function test_단가를_못_찾으면_partial로_남기고_무엇이_없는지_적는다(): void
    {
        $this->collect([$this->sku('CORE', 'E2 Instance Core running in Americas', 21812000)]);

        $this->artisan('collect:ondemand')->assertFailed();

        $run = CollectionRun::where('kind', 'ondemand')->sole();
        $this->assertSame('partial', $run->status);
        $this->assertStringContainsString('us-west1 e2 ram', $run->error);
    }

    public function test_GB_단위_메모리는_GiB로_바꾼다(): void
    {
        $unit = UnitPriceParser::parse($this->sku('C4D', 'C4D Instance Ram running in Americas', 3495578, 'GBy.h'));

        // 0.003495578 × 1.073741824 = 0.003753348...
        $this->assertSame(['c4d', 'ram', '0.003753348'], [$unit['series'], $unit['resource'], $unit['price']]);
    }
}
