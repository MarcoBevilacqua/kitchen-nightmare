<?php

namespace Tests\Feature\Api\V1;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Spec 000, T14: the /api/v1 routes match the contract in plan section 4
 * (method, URI, name, auth and verified middleware). The mobile app relies on these.
 */
class RouteContractTest extends TestCase
{
    /**
     * @return array<string, array{string, string, string, list<string>}>
     */
    public static function contract(): array
    {
        $auth = ['auth:sanctum'];
        $verified = ['auth:sanctum', 'verified'];

        return [
            'register' => ['POST', 'api/v1/auth/register', 'v1.auth.register', ['throttle:auth-guest']],
            'login' => ['POST', 'api/v1/auth/login', 'v1.auth.login', []],
            'logout' => ['POST', 'api/v1/auth/logout', 'v1.auth.logout', $auth],
            'forgot password' => ['POST', 'api/v1/auth/forgot-password', 'v1.auth.password.forgot', ['throttle:auth-guest']],
            'reset password' => ['POST', 'api/v1/auth/reset-password', 'v1.auth.password.reset', ['throttle:auth-guest']],
            'show me' => ['GET', 'api/v1/me', 'v1.me.show', $auth],
            'update me' => ['PATCH', 'api/v1/me', 'v1.me.update', $verified],
            'delete me' => ['DELETE', 'api/v1/me', 'v1.me.destroy', $auth],
            'change email' => ['PUT', 'api/v1/me/email', 'v1.me.email.update', $auth],
            'change password' => ['PUT', 'api/v1/me/password', 'v1.me.password.update', $verified],
            'send verification code' => ['POST', 'api/v1/email/verification-code', 'v1.email.verification-code.store', $auth],
            'list provinces' => ['GET', 'api/v1/provinces', 'v1.provinces.index', ['throttle:60,1']],
            'list catalog products' => ['GET', 'api/v1/catalog-products', 'v1.catalog-products.index', $verified],
            'show catalog product' => ['GET', 'api/v1/catalog-products/{catalogProduct}', 'v1.catalog-products.show', $verified],
            'set override' => ['PUT', 'api/v1/catalog-products/{catalogProduct}/override', 'v1.catalog-products.override.update', $verified],
            'remove override' => ['DELETE', 'api/v1/catalog-products/{catalogProduct}/override', 'v1.catalog-products.override.destroy', $verified],
            'show receipt consent' => ['GET', 'api/v1/receipt-consent', 'v1.receipt-consent.show', $verified],
            'accept receipt consent' => ['PUT', 'api/v1/receipt-consent', 'v1.receipt-consent.update', $verified],
            'upload receipt' => ['POST', 'api/v1/receipts', 'v1.receipts.store', [...$verified, 'throttle:receipt-uploads']],
            'list receipts' => ['GET', 'api/v1/receipts', 'v1.receipts.index', $verified],
            'show receipt' => ['GET', 'api/v1/receipts/{receipt}', 'v1.receipts.show', $verified],
            'show receipt file' => ['GET', 'api/v1/receipts/{receipt}/file', 'v1.receipts.file.show', $verified],
            'delete receipt line' => ['DELETE', 'api/v1/receipts/{receipt}/lines/{line}', 'v1.receipts.lines.destroy', $verified],
            'confirm receipt' => ['POST', 'api/v1/receipts/{receipt}/confirm', 'v1.receipts.confirm', $verified],
            'verify email' => ['POST', 'api/v1/email/verify', 'v1.email.verify', $auth],
        ];
    }

    /**
     * @param  list<string>  $middleware
     */
    #[DataProvider('contract')]
    public function test_route_matches_plan_contract(string $method, string $uri, string $name, array $middleware): void
    {
        $route = RouteFacade::getRoutes()->getByName($name);

        $this->assertInstanceOf(Route::class, $route, "route {$name} exists");
        $this->assertSame($uri, $route->uri());
        $this->assertContains($method, $route->methods());

        $routeMiddleware = $route->gatherMiddleware();
        foreach ($middleware as $expected) {
            $this->assertContains($expected, $routeMiddleware);
        }

        if (! in_array('verified', $middleware, true)) {
            $this->assertNotContains('verified', $routeMiddleware, 'open to unverified users (AC-24)');
        }
        if ($middleware === [] || $middleware === ['throttle:auth-guest'] || $middleware === ['throttle:60,1']) {
            $this->assertNotContains('auth:sanctum', $routeMiddleware, 'guest route');
        }
    }

    public function test_no_route_carries_an_override_id(): void
    {
        foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
            $this->assertStringNotContainsString('override}', $route->uri(), 'AC-16: Overrides are addressed by product only');
            $this->assertStringNotContainsString('province', implode(',', $route->gatherMiddleware()), 'MVP: no province middleware');
        }
    }

    public function test_no_other_api_routes_exist(): void
    {
        $names = collect(RouteFacade::getRoutes()->getRoutes())
            ->filter(fn (Route $route): bool => str_starts_with($route->uri(), 'api/'))
            ->map(fn (Route $route): ?string => $route->getName())
            ->sort()
            ->values()
            ->all();

        $expected = collect(self::contract())->map(fn (array $row): string => $row[2])->sort()->values()->all();

        $this->assertSame($expected, $names);
    }
}
