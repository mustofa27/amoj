<?php

namespace App\Providers;

use App\Services\Judge0\CodeRunnerInterface;
use App\Services\Judge0\Judge0Client;
use App\Services\Judge0\LocalGccRunner;
use App\Services\Plagiarism\DolosHttpAnalyzer;
use App\Services\Plagiarism\PlagiarismAnalyzerInterface;
use App\Services\Plagiarism\TokenWinnowingAnalyzer;
use App\Services\Sso\PolteraSsoClient;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Judge0Client::class, static fn () => Judge0Client::fromConfig());

        $this->app->singleton(CodeRunnerInterface::class, static function ($app) {
            if (config('judge0.driver') === 'local') {
                return LocalGccRunner::fromConfig();
            }

            return $app->make(Judge0Client::class);
        });

        $this->app->singleton(PlagiarismAnalyzerInterface::class, static function () {
            return config('plagiarism.driver') === 'dolos'
                ? DolosHttpAnalyzer::fromConfig()
                : new TokenWinnowingAnalyzer;
        });

        $this->app->singleton(PolteraSsoClient::class, static fn () => PolteraSsoClient::fromConfig());
    }

    public function boot(): void
    {
        RateLimiter::for('amoj-login', static function (Request $request) {
            $key = strtolower(trim((string) $request->input('identifier'))).'|'.$request->ip();

            return Limit::perMinute(10)->by($key);
        });

        RateLimiter::for('amoj-custom-run', static function (Request $request) {
            return Limit::perMinute(15)->by((string) ($request->user()?->id ?? $request->ip()));
        });

        RateLimiter::for('amoj-submit', static function (Request $request) {
            return Limit::perMinute(10)->by((string) ($request->user()?->id ?? $request->ip()));
        });
    }
}
