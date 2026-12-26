<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    // RefreshDatabase는 붙은 DB의 표를 모두 지우고 다시 만든다. 메모리 안 SQLite가 아니면 시험을 시작하지 않는다.
    // 2026-12-26에 시험이 개발 DB를 비운 적이 있다 (phpunit.xml의 주석)
    // 작성 Claude, 이해 확인 본인 (통과), 2026-12-26
    public function createApplication()
    {
        $app = parent::createApplication();
        $db = $app['config']['database.default'];
        if ($db !== 'sqlite' || $app['config']["database.connections.{$db}.database"] !== ':memory:') {
            throw new RuntimeException("시험이 메모리 안 SQLite가 아니라 {$db}에 붙으려 한다. phpunit.xml을 본다");
        }

        return $app;
    }
}
