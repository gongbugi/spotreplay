<?php

declare(strict_types=1);

namespace App\Collect;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

// capacityHistory 응답 하나를 「PT 날짜 => 값」으로 펼친다 (T2). DB도 네트워크도 모르는 순수 PHP
// 작성 Claude, 이해 확인 본인 (통과), 2026-12-26
final class CapacityHistoryParser
{
    /** @return array<string, string> 예: ['2026-12-11' => '0.080424000'] */
    public static function prices(array $response): array
    {
        $days = [];
        foreach ($response['priceHistory'] ?? [] as $entry) {
            $price = self::usd($entry['listPrice']);
            foreach (self::days($entry['interval']) as $day) {
                $days[$day] = $price;
            }
        }

        return $days;
    }

    /** @return array<string, string> 예: ['2026-12-11' => '0.38'] */
    public static function rates(array $response): array
    {
        $days = [];
        foreach ($response['preemptionHistory'] ?? [] as $entry) {
            // 0이면 API가 칸을 빼고 줄 수도 있어 (protobuf의 기본값) 없으면 0으로 읽는다
            $rate = self::rate($entry['preemptionRate'] ?? 0);
            foreach (self::days($entry['interval']) as $day) {
                $days[$day] = $rate;
            }
        }

        return $days;
    }

    // units (정수 달러) + nanos (10억분의 1달러) → '0.080424000'. 소수 계산을 하지 않고 글자로 잇는다
    public static function usd(array $money): string
    {
        if ($money['currencyCode'] !== 'USD') {
            throw new RuntimeException("USD가 아닌 통화: {$money['currencyCode']}");
        }

        return sprintf('%d.%09d', $money['units'] ?? 0, $money['nanos'] ?? 0);
    }

    // DB의 DECIMAL(3,2)는 1.5도 받는다 (12-21 시험). 그래서 여기서 0 ~ 1과 소수 둘째 자리를 지킨다
    private static function rate(int|float $rate): string
    {
        if ($rate < 0 || $rate > 1 || abs($rate - round($rate, 2)) > 0.000001) {
            throw new RuntimeException("선점률이 0 ~ 1, 소수 둘째 자리가 아니다: {$rate}");
        }

        return number_format($rate, 2, '.', '');
    }

    // 구간 [시작, 끝)을 PT 날짜들로. 끝 날짜는 들어가지 않는다 (11-14 ~ 11-16이면 14일, 15일)
    private static function days(array $interval): array
    {
        $pt = new DateTimeZone('America/Los_Angeles');
        $start = (new DateTimeImmutable($interval['startTime']))->setTimezone($pt);
        $end = (new DateTimeImmutable($interval['endTime']))->setTimezone($pt);
        // 12-13 원본 70,668개 구간은 모두 PT 자정에서 자정이었다. 아니면 날로 나눌 수 없으니 멈춘다
        if ($start->format('H:i:s') !== '00:00:00' || $end->format('H:i:s') !== '00:00:00') {
            throw new RuntimeException("구간이 PT 자정에서 시작하거나 끝나지 않는다: {$interval['startTime']} ~ {$interval['endTime']}");
        }

        $days = [];
        for ($day = $start; $day < $end; $day = $day->modify('+1 day')) {
            $days[] = $day->format('Y-m-d');
        }

        return $days;
    }
}
