<?php

namespace App\Providers;

use App\Gcp\AccessTokenProvider;
use App\Gcp\EnvAccessToken;
use App\Gcp\MetadataAccessToken;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // 출입증을 달라고 하면 무엇을 줄지: 환경 변수로 넘긴 것이 있으면 그것 (PC), 없으면 VM의 서비스 계정 (L1)
        // 작성 Claude, 이해 확인 본인 (통과), 2026-12-26
        $this->app->bind(AccessTokenProvider::class, function () {
            $token = config('services.gcp.access_token');

            return $token ? new EnvAccessToken($token) : new MetadataAccessToken;
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
