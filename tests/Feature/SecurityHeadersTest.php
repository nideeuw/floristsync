<?php

namespace Tests\Feature;

use App\Http\Middleware\SecurityHeaders;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesMenusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use ReflectionClassConstant;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesMenusSeeder::class);
    }

    /** Report-Only today, enforcing after the flip: the tests follow the constant. */
    private function cspHeaderName(): string
    {
        $reportOnly = (new ReflectionClassConstant(SecurityHeaders::class, 'CSP_REPORT_ONLY'))->getValue();

        return $reportOnly ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy';
    }

    private function otherCspHeaderName(): string
    {
        return $this->cspHeaderName() === 'Content-Security-Policy'
            ? 'Content-Security-Policy-Report-Only'
            : 'Content-Security-Policy';
    }

    private function csp(string $url = '/login'): string
    {
        return (string) $this->get($url)->headers->get($this->cspHeaderName());
    }

    /** @return array<int, string> */
    private function directive(string $csp, string $name): array
    {
        foreach (explode(';', $csp) as $part) {
            $tokens = preg_split('/\s+/', trim($part));

            if (($tokens[0] ?? '') === $name) {
                return array_slice($tokens, 1);
            }
        }

        return [];
    }

    private function assertSecurityHeaders(TestResponse $response): void
    {
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(self)');
        $response->assertHeader($this->cspHeaderName());
    }

    public function test_headers_exist_on_home_and_both_login_pages(): void
    {
        foreach (['/', '/login', '/admin/login'] as $url) {
            $this->assertSecurityHeaders($this->get($url));
        }
    }

    public function test_headers_exist_on_a_json_route(): void
    {
        $member = User::factory()->create([
            'role_id' => Role::where('role_name', Role::MEMBER)->value('id'),
            'is_active' => true,
        ]);

        $this->assertSecurityHeaders($this->actingAs($member)->getJson('/api/notifications'));
    }

    public function test_csp_allows_payment_and_map_hosts(): void
    {
        $response = $this->get('/login');

        $response->assertHeaderMissing($this->otherCspHeaderName());

        $csp = (string) $response->headers->get($this->cspHeaderName());
        foreach ([
            'https://app.sandbox.midtrans.com',
            'https://app.midtrans.com',
            'https://api.sandbox.midtrans.com',
            'https://api.midtrans.com',
            'https://tile.openstreetmap.org',
            "frame-ancestors 'self'",
        ] as $expected) {
            $this->assertStringContainsString($expected, $csp);
        }
    }

    public function test_script_src_uses_a_nonce_and_has_no_unsafe_inline(): void
    {
        $scriptSrc = $this->directive($this->csp(), 'script-src');

        $this->assertNotContains("'unsafe-inline'", $scriptSrc);
        $this->assertSame(1, preg_match("/^'nonce-[A-Za-z0-9+\/]+={0,2}'$/", implode("\n", array_filter($scriptSrc, fn ($s) => str_starts_with($s, "'nonce-")))));
        $this->assertSame(["'none'"], $this->directive($this->csp(), 'script-src-attr'));
    }

    public function test_the_nonce_is_new_for_every_request(): void
    {
        $nonces = [];

        foreach (range(1, 2) as $ignored) {
            $scriptSrc = $this->directive($this->csp(), 'script-src');
            $nonces[] = collect($scriptSrc)->first(fn ($s) => str_starts_with($s, "'nonce-"));
        }

        $this->assertNotNull($nonces[0]);
        $this->assertNotSame($nonces[0], $nonces[1]);
    }

    public function test_frame_src_only_allows_midtrans_and_the_map_host(): void
    {
        $expected = [
            "'self'",
            'https://app.midtrans.com',
            'https://app.sandbox.midtrans.com',
            'https://api.midtrans.com',
            'https://api.sandbox.midtrans.com',
            'https://maps.google.com',
            'https://www.google.com',
        ];

        $actual = $this->directive($this->csp(), 'frame-src');

        sort($expected);
        sort($actual);

        $this->assertSame($expected, $actual);
    }

    public function test_no_view_has_an_inline_script_without_a_nonce_or_an_inline_handler(): void
    {
        $root = resource_path('views');
        $offenders = [];

        foreach ((new Finder)->files()->in($root)->name('*.blade.php') as $file) {
            $source = $file->getContents();
            $path = str_replace($root.DIRECTORY_SEPARATOR, '', $file->getPathname());

            if (preg_match('/<script\b(?![^>]*\b(?:src|nonce)=)(?![^>]*type="application\/(?:ld\+)?json")[^>]*>/i', $source)) {
                $offenders[] = $path.': inline <script> without a nonce';
            }

            if (preg_match('/\son(?:click|change|submit|input|load|keydown|keyup|focus|blur|mouseover|mouseout|error)\s*=/i', $source)) {
                $offenders[] = $path.': inline on*= handler';
            }
        }

        $this->assertSame([], $offenders, "These views would break under the CSP:\n".implode("\n", $offenders));
    }

    public function test_hsts_is_absent_in_the_testing_environment(): void
    {
        $this->get('https://localhost/login')->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_hsts_is_sent_only_in_production_over_https(): void
    {
        $this->app['env'] = 'production';

        $this->get('https://localhost/login')
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000');

        $this->get('http://localhost/login')
            ->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_api_products_returns_json_429_after_the_limit(): void
    {
        for ($i = 0; $i < 60; $i++) {
            $this->getJson('/api/products');
        }

        $response = $this->getJson('/api/products');

        $response->assertStatus(429);
        $response->assertJsonStructure(['message']);
        $response->assertHeader('Retry-After');
    }

    public function test_forgot_password_is_limited_to_three_per_minute(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->post('/forgot-password', ['email' => 'nobody@example.com']);
        }

        $this->post('/forgot-password', ['email' => 'nobody@example.com'])->assertStatus(429);
    }

    public function test_register_is_limited_to_five_per_minute(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/register', []);
        }

        $this->post('/register', [])->assertStatus(429);
    }
}
