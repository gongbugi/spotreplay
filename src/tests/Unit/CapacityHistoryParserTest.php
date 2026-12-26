<?php

namespace Tests\Unit;

use App\Collect\CapacityHistoryParser;
use PHPUnit\Framework\TestCase;
use RuntimeException;

// 작성 Claude, 이해 확인 본인 (통과), 2026-12-26
class CapacityHistoryParserTest extends TestCase
{
    private function rate(string $start, string $end, float $rate): array
    {
        return ['preemptionHistory' => [['interval' => ['startTime' => $start, 'endTime' => $end], 'preemptionRate' => $rate]]];
    }

    public function test_이틀짜리_구간은_이틀로_펼치고_끝_날짜는_뺀다(): void
    {
        $days = CapacityHistoryParser::rates($this->rate('2026-11-14T08:00:00Z', '2026-11-16T08:00:00Z', 0.3));

        $this->assertSame(['2026-11-14' => '0.30', '2026-11-15' => '0.30'], $days);
    }

    public function test_서머타임이_끝나는_날도_하루로_센다(): void
    {
        // 2026-11-01은 25시간이다. 자정이 07:00Z에서 08:00Z로 바뀐다
        $days = CapacityHistoryParser::rates($this->rate('2026-10-31T07:00:00Z', '2026-11-03T08:00:00Z', 0.1));

        $this->assertSame(['2026-10-31', '2026-11-01', '2026-11-02'], array_keys($days));
    }

    public function test_가격은_소수_아홉째_자리까지_그대로(): void
    {
        $this->assertSame('0.080424000', CapacityHistoryParser::usd(['currencyCode' => 'USD', 'nanos' => 80424000]));
        $this->assertSame('1.253504000', CapacityHistoryParser::usd(['currencyCode' => 'USD', 'units' => '1', 'nanos' => 253504000]));
    }

    public function test_선점률이_1보다_크면_멈춘다(): void
    {
        $this->expectException(RuntimeException::class);
        CapacityHistoryParser::rates($this->rate('2026-11-14T08:00:00Z', '2026-11-15T08:00:00Z', 1.5));
    }

    public function test_PT_자정이_아닌_구간이면_멈춘다(): void
    {
        $this->expectException(RuntimeException::class);
        CapacityHistoryParser::rates($this->rate('2026-11-14T09:00:00Z', '2026-11-15T08:00:00Z', 0.1));
    }
}
