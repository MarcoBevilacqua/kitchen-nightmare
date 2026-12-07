<?php

namespace Tests;

use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    private const BREACH_API_URL = 'https://api.pwnedpasswords.com/range/';

    /**
     * Response the faked breached-password API returns. Null means "no match".
     */
    private Closure|PromiseInterface|null $breachApiResponse = null;

    /**
     * Block real HTTP calls and fake the breached-password API (R5) for every test.
     * Tests change its answer with fakeBreachApi() instead of registering a second fake,
     * because Laravel uses the first stub that matches.
     */
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            if (! str_starts_with($request->url(), self::BREACH_API_URL)) {
                return null;
            }

            $response = $this->breachApiResponse;

            if ($response instanceof Closure) {
                return $response($request);
            }

            return $response ?? Http::response("0018A45C4D1DEF81644B54AB7F969B88D65:1\r\n", 200);
        });
    }

    /**
     * Set what the faked breached-password API answers for the rest of the test.
     */
    protected function fakeBreachApi(Closure|PromiseInterface $response): void
    {
        $this->breachApiResponse = $response;
    }
}
