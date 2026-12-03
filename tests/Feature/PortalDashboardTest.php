<?php

namespace Tests\Feature;

use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_homepage_does_not_show_the_new_application_header_button(): void
    {
        $this->get(route('portal.dashboard'))
            ->assertOk()
            ->assertDontSee('Permohonan baru');
    }

    public function test_public_navigation_keeps_scanner_and_staff_login_out_of_the_main_menu(): void
    {
        $this->get(route('portal.dashboard'))
            ->assertOk()
            ->assertDontSee(route('scanner.index'), false)
            ->assertDontSee('Akses staf')
            ->assertDontSee('Akses internal')
            ->assertDontSee(route('login'), false);
    }

    public function test_applicant_navigation_keeps_status_and_shows_account_history_only_in_context(): void
    {
        $this->get(route('portal.track'))->assertOk()->assertDontSee(route('permits.index'), false);

        $response = $this->actingAs(User::factory()->create(['role' => 'tenant', 'phone' => '081234567890']))
            ->get(route('portal.track'))
            ->assertOk()
            ->assertSee('Permohonan Saya');

        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);

        foreach (['//nav[@aria-label="Menu utama"]', '//nav[@id="mobileNav"]'] as $nav) {
            $this->assertSame(1, $xpath->query($nav.'//a[@href="'.route('portal.track').'"]')->length);
            $this->assertSame(0, $xpath->query($nav.'//a[@href="'.route('permits.index').'"]')->length);
        }
    }
}
