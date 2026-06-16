<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\DnsResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;
use Mockery\MockInterface;
use Tests\TestCase;

class LinkPreviewApiTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        RateLimiter::clear('link-preview');

        parent::tearDown();
    }

    public function test_link_preview_requires_authentication(): void
    {
        $this->postJson('/api/link-preview', [
            'url' => 'https://example.com',
        ])->assertUnauthorized();
    }

    public function test_link_preview_returns_open_graph_metadata(): void
    {
        $this->actingAsUser();
        $this->fakePublicDns();

        Http::fake([
            'https://example.com/*' => Http::response(<<<'HTML'
                <html>
                    <head>
                        <title>Fallback title</title>
                        <meta property="og:title" content="Open Graph title">
                        <meta property="og:description" content="Open Graph description">
                        <meta property="og:image" content="/images/preview.jpg">
                    </head>
                </html>
                HTML, 200, ['Content-Type' => 'text/html; charset=utf-8']),
        ]);

        $this->postJson('/api/link-preview', [
            'url' => 'https://example.com/articles/1',
        ])
            ->assertOk()
            ->assertExactJson([
                'url' => 'https://example.com/articles/1',
                'domain' => 'example.com',
                'title' => 'Open Graph title',
                'description' => 'Open Graph description',
                'image' => 'https://example.com/images/preview.jpg',
            ]);
    }

    public function test_link_preview_falls_back_to_html_metadata(): void
    {
        $this->actingAsUser();
        $this->fakePublicDns();

        Http::fake([
            '*' => Http::response(<<<'HTML'
                <html>
                    <head>
                        <title>Page title</title>
                        <meta name="description" content="Page description">
                    </head>
                </html>
                HTML, 200, ['Content-Type' => 'text/html']),
        ]);

        $this->postJson('/api/link-preview', [
            'url' => 'https://example.com',
        ])
            ->assertOk()
            ->assertExactJson([
                'url' => 'https://example.com',
                'domain' => 'example.com',
                'title' => 'Page title',
                'description' => 'Page description',
            ]);
    }

    public function test_private_open_graph_image_is_omitted(): void
    {
        $this->actingAsUser();
        $this->fakePublicDns();

        Http::fake([
            '*' => Http::response(<<<'HTML'
                <html>
                    <head>
                        <meta property="og:title" content="Safe page">
                        <meta property="og:image" content="http://127.0.0.1/private.jpg">
                    </head>
                </html>
                HTML, 200, ['Content-Type' => 'text/html']),
        ]);

        $this->postJson('/api/link-preview', [
            'url' => 'https://example.com',
        ])
            ->assertOk()
            ->assertExactJson([
                'url' => 'https://example.com',
                'domain' => 'example.com',
                'title' => 'Safe page',
            ]);
    }

    public function test_private_and_local_addresses_are_blocked_before_request(): void
    {
        $this->actingAsUser();
        Http::fake();

        foreach ([
            'http://localhost',
            'http://127.0.0.1',
            'http://0.0.0.0',
            'http://10.0.0.1',
            'http://172.16.0.1',
            'http://192.168.0.1',
            'http://169.254.169.254',
            'http://224.0.0.1',
            'http://[::1]',
            'http://[fe80::1]',
        ] as $url) {
            $this->postJson('/api/link-preview', ['url' => $url])
                ->assertUnprocessable()
                ->assertExactJson(['message' => 'Preview unavailable']);
        }

        Http::assertNothingSent();
    }

    public function test_domain_resolving_to_private_address_is_blocked(): void
    {
        $this->actingAsUser();
        Http::fake();

        $this->mock(DnsResolver::class, function (MockInterface $mock): void {
            $mock->shouldReceive('resolve')
                ->once()
                ->with('internal.example')
                ->andReturn(['10.0.0.10']);
        });

        $this->postJson('/api/link-preview', [
            'url' => 'https://internal.example',
        ])
            ->assertUnprocessable()
            ->assertExactJson(['message' => 'Preview unavailable']);

        Http::assertNothingSent();
    }

    public function test_redirect_to_private_address_is_blocked(): void
    {
        $this->actingAsUser();
        $this->fakePublicDns();

        Http::fake([
            'https://example.com/*' => Http::response(
                '',
                302,
                ['Location' => 'http://127.0.0.1/admin'],
            ),
        ]);

        $this->postJson('/api/link-preview', [
            'url' => 'https://example.com/link',
        ])
            ->assertUnprocessable()
            ->assertExactJson(['message' => 'Preview unavailable']);

        Http::assertSentCount(1);
    }

    public function test_only_one_redirect_is_allowed(): void
    {
        $this->actingAsUser();
        $this->fakePublicDns();

        Http::fake([
            'https://example.com/first' => Http::response(
                '',
                302,
                ['Location' => 'https://example.com/second'],
            ),
            'https://example.com/second' => Http::response(
                '',
                302,
                ['Location' => 'https://example.com/third'],
            ),
        ]);

        $this->postJson('/api/link-preview', [
            'url' => 'https://example.com/first',
        ])
            ->assertUnprocessable()
            ->assertExactJson(['message' => 'Preview unavailable']);

        Http::assertSentCount(2);
    }

    public function test_not_found_page_returns_not_found_response(): void
    {
        $this->actingAsUser();
        $this->fakePublicDns();

        Http::fake([
            '*' => Http::response('', 404, ['Content-Type' => 'text/html']),
        ]);

        $this->postJson('/api/link-preview', [
            'url' => 'https://example.com/missing',
        ])
            ->assertNotFound()
            ->assertExactJson(['message' => 'Preview unavailable']);
    }

    public function test_link_preview_is_limited_to_thirty_requests_per_minute(): void
    {
        $user = $this->actingAsUser();
        $this->fakePublicDns();

        Http::fake([
            '*' => Http::response('<html></html>', 200, ['Content-Type' => 'text/html']),
        ]);

        for ($request = 1; $request <= 30; $request++) {
            $this->postJson('/api/link-preview', [
                'url' => 'https://example.com',
            ])->assertOk();
        }

        $this->postJson('/api/link-preview', [
            'url' => 'https://example.com',
        ])->assertTooManyRequests();

        RateLimiter::clear('link-preview:'.$user->id);
    }

    public function test_unsupported_protocol_is_rejected(): void
    {
        $this->actingAsUser();
        Http::fake();

        $this->postJson('/api/link-preview', [
            'url' => 'file:///etc/passwd',
        ])
            ->assertUnprocessable()
            ->assertExactJson(['message' => 'Preview unavailable']);

        $this->postJson('/api/link-preview', [
            'url' => 'ftp://example.com/file',
        ])
            ->assertUnprocessable()
            ->assertExactJson(['message' => 'Preview unavailable']);

        Http::assertNothingSent();
    }

    private function actingAsUser(): User
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        return $user;
    }

    private function fakePublicDns(): void
    {
        $this->mock(DnsResolver::class, function (MockInterface $mock): void {
            $mock->shouldReceive('resolve')->andReturn(['93.184.216.34']);
        });
    }
}
