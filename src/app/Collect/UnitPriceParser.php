<?php

declare(strict_types=1);

namespace App\Collect;

use RuntimeException;

// 가격 목록의 항목 (SKU) 하나에서 「어느 계열의 코어나 메모리 단가인가」를 읽는다. 순수 PHP
// 작성 Claude, 이해 확인 본인 (통과), 2026-12-26
final class UnitPriceParser
{
    // 'E2 Instance Core running in Americas', 'N2D AMD Instance Ram running in ...', 'N1 Predefined Instance Core ...'
    // Custom, Sole Tenancy, DWS가 붙은 것은 값이 다른 상품이라 이 모양에 걸리지 않는다. C2만 이름이 'Compute optimized'다
    private const NAME = '/^(?:(?<c2>Compute optimized)|(?<series>[A-Z]\d+[A-Z]?)(?: AMD| Arm| Predefined)?)(?: Instance)? (?<resource>Core|Ram) (?:running )?in /';

    /** @return array{series: string, resource: string, price: string, sku: string, regions: list<string>}|null 우리가 찾는 항목이 아니면 null */
    public static function parse(array $sku): ?array
    {
        if ($sku['category']['usageType'] !== 'OnDemand' || ! preg_match(self::NAME, $sku['description'], $match)) {
            return null;
        }

        $pricing = $sku['pricingInfo'][0]['pricingExpression'];
        if (count($pricing['tieredRates']) !== 1) {
            throw new RuntimeException("쓰는 양에 따라 단가가 바뀌는 항목이다: {$sku['skuId']}");
        }

        return [
            'series' => $match['c2'] !== '' ? 'c2' : strtolower($match['series']),
            'resource' => strtolower($match['resource']),
            'price' => self::perUnit($pricing),
            'sku' => $sku['skuId'],
            'regions' => $sku['serviceRegions'],
        ];
    }

    // 표의 단위에 맞춘다: core는 vCPU 1개 1시간, ram은 GiB 1시간
    private static function perUnit(array $pricing): string
    {
        $money = $pricing['tieredRates'][0]['unitPrice'];

        return match ($pricing['usageUnit']) {
            'h', 'GiBy.h' => CapacityHistoryParser::usd($money),
            // C4D의 메모리만 GB (10억 바이트) 단위다. 1GiB = 1.073741824GB라 그만큼 곱한다. 정수로 계산해 9자리에서 반올림.
            // 2026-12-26에 같은 날 스팟 값으로 확인: 환산하면 21개 리전 중 20개가 capacityHistory와 같고, 안 하면 모두 다르다
            'GBy.h' => CapacityHistoryParser::usd([...$money, 'nanos' => intdiv($money['nanos'] * 1_073_741_824 + 500_000_000, 1_000_000_000)]),
            default => throw new RuntimeException("모르는 단위: {$pricing['usageUnit']}"),
        };
    }
}
