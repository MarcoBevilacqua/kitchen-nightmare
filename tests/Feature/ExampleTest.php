<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Regression tests for the switch to an API-only backend (chore: api-backend-expo-app).
 */
class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_check_responds(): void
    {
        $this->get('/up')->assertOk();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function removedWebPages(): array
    {
        return [
            'home' => ['/'],
            'dashboard' => ['/dashboard'],
            'login page' => ['/login'],
            'register page' => ['/register'],
            'settings' => ['/settings/profile'],
        ];
    }

    #[DataProvider('removedWebPages')]
    public function test_livewire_web_pages_are_no_longer_served(string $uri): void
    {
        $this->get($uri)->assertNotFound();
    }

    public function test_api_errors_are_rendered_as_json(): void
    {
        $this->get('/api/does-not-exist')
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/json');
    }
}
