<?php

declare(strict_types=1);

namespace App\Collect;

// 한 번 부를 대상: 장소 하나 (리전 전체 또는 존) + 머신 타입 하나
// 작성 Claude, 이해 확인 본인 (통과), 2026-12-26
final class Target
{
    public function __construct(
        public readonly string $location,
        public readonly string $machineType,
    ) {}

    // us-west1-a처럼 끝이 「-글자 하나」면 존, us-west1처럼 숫자로 끝나면 리전
    public function isZone(): bool
    {
        return preg_match('/-[a-z]$/', $this->location) === 1;
    }

    // us-west1-a → us-west1. 리전이면 그대로
    public function region(): string
    {
        return $this->isZone() ? substr($this->location, 0, -2) : $this->location;
    }

    // 원본 파일 이름. 12-13 손 수집 (collect.sh)과 같은 모양
    public function fileName(): string
    {
        return "{$this->location}__{$this->machineType}.json";
    }

    public static function fromFileName(string $path): self
    {
        [$location, $machineType] = explode('__', basename($path, '.json'), 2);

        return new self($location, $machineType);
    }

    // API에 보내는 질문. 존이면 locationPolicy로 「이 존만」을 더한다
    public function requestBody(): array
    {
        $body = [
            'types' => ['PREEMPTION', 'PRICE'],
            'instanceProperties' => [
                'machineType' => $this->machineType,
                'scheduling' => ['provisioningModel' => 'SPOT'],
            ],
        ];
        if ($this->isZone()) {
            $body['locationPolicy'] = ['location' => "zones/{$this->location}"];
        }

        return $body;
    }
}
