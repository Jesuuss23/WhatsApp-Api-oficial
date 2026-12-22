<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CoexistencePageTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/settings/whatsapp/coexistencia';

    public function test_requires_whatsapp_permission(): void
    {
        $this->get(self::URL)->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get(self::URL)->assertForbidden();
    }

    public function test_only_this_page_allows_the_facebook_sdk(): void
    {
        $admin = User::factory()->admin()->create();
        $this->app['env'] = 'production';

        $page = $this->actingAs($admin)->get(self::URL)->assertOk()->assertSee('2637332626781367');
        $this->assertStringContainsString("script-src 'self' 'unsafe-inline' https://*.facebook.com https://*.facebook.net", $page->headers->get('Content-Security-Policy'));
        $page->assertHeader('Cross-Origin-Opener-Policy', 'same-origin-allow-popups');

        $other = $this->actingAs($admin)->get('/profile')->assertOk();
        $this->assertStringNotContainsString('facebook', $other->headers->get('Content-Security-Policy'));
        $other->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
    }
}
