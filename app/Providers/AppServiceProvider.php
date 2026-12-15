<?php

namespace App\Providers;

use Anthropic\Client as AnthropicClient;
use App\Contracts\ReceiptExtractor;
use App\Receipts\Extraction\Claude\ClaudeReceiptExtractor;
use App\Receipts\Matching\ProductMatcher;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(AnthropicClient::class, fn (): AnthropicClient => new AnthropicClient(
            apiKey: (string) config('services.anthropic.key'),
            requestOptions: ['timeout' => (float) config('receipts.claude.timeout_seconds')],
        ));

        $this->app->bind(ProductMatcher::class, fn (): ProductMatcher => new ProductMatcher(
            threshold: (float) config('receipts.matching.threshold'),
            minLead: (float) config('receipts.matching.min_lead'),
        ));

        $this->app->bind(ReceiptExtractor::class, fn ($app): ReceiptExtractor => match (config('receipts.extractor')) {
            'claude' => $app->make(ClaudeReceiptExtractor::class),
            default => throw new InvalidArgumentException('Unknown receipt extractor ['.config('receipts.extractor').'].'),
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): Password => Password::min(8)->max(128)->uncompromised());

        RateLimiter::for('auth-guest', fn (Request $request): Limit => Limit::perMinute(10)->by((string) $request->ip()));

        // Each upload costs one paid extraction call (spec 002).
        RateLimiter::for('receipt-uploads', function (Request $request): array {
            $key = (string) ($request->user()?->getAuthIdentifier() ?? $request->ip());

            return [Limit::perHour(20)->by($key), Limit::perDay(60)->by($key)];
        });
    }
}
