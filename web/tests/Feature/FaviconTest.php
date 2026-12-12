<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The tab icon (the "a." logo): every page links the SVG favicon, the ICO fallback, the touch
 * icon and the web-app manifest, public and signed in alike, and a Shariah-mode user gets the
 * sage-dot SVG, chosen on the server when the page loads.
 */
class FaviconTest extends TestCase
{
    use RefreshDatabase;

    private function assertFaviconLinks($response, string $svg = '/favicon.svg'): void
    {
        $response->assertOk()
            ->assertSee('<link rel="icon" href="/favicon.ico" sizes="32x32">', false)
            ->assertSee('<link rel="icon" href="'.$svg.'" type="image/svg+xml">', false)
            ->assertSee('<link rel="apple-touch-icon" href="/apple-touch-icon.png">', false)
            ->assertSee('<link rel="manifest" href="/site.webmanifest">', false);
    }

    public function test_tc_logo_01_a_public_page_links_the_favicons(): void
    {
        $this->assertFaviconLinks($this->get('/'));
        $this->assertFaviconLinks($this->get('/login'));
    }

    public function test_tc_logo_02_a_signed_in_page_links_the_favicons(): void
    {
        $this->assertFaviconLinks($this->actingAs(User::factory()->investor()->verified()->create())->get('/individual'));
        $this->assertFaviconLinks($this->actingAs(User::factory()->admin()->create())->get('/admin'));
    }

    public function test_tc_logo_03_shariah_mode_gets_the_sage_dot_icon_and_conventional_the_blue(): void
    {
        $this->assertFaviconLinks($this->actingAs(User::factory()->investor()->verified()->shariahMode()->create())->get('/individual'), '/favicon-shariah.svg');

        $this->assertStringContainsString('#2A835F', file_get_contents(public_path('favicon-shariah.svg')));
        $this->assertStringContainsString('#2E62D9', file_get_contents(public_path('favicon.svg')));
    }

    public function test_tc_logo_04_the_plain_error_page_links_them_too(): void
    {
        $html = view('errors.minimal')->render();

        $this->assertStringContainsString('<link rel="icon" href="/favicon.svg" type="image/svg+xml">', $html);
    }

    public function test_tc_logo_05_the_linked_files_exist_and_the_manifest_names_the_app(): void
    {
        foreach (['favicon.ico', 'favicon.svg', 'favicon-shariah.svg', 'apple-touch-icon.png', 'icon-192.png', 'icon-512.png'] as $file) {
            $this->assertFileExists(public_path($file));
        }

        // The SVG favicon follows the browser's light or dark tab bar.
        $this->assertStringContainsString('@media (prefers-color-scheme: dark)', file_get_contents(public_path('favicon.svg')));

        // The touch icon has no transparency (iOS would fill it black).
        $touch = imagecreatefrompng(public_path('apple-touch-icon.png'));
        $this->assertSame([180, 180], [imagesx($touch), imagesy($touch)]);
        $this->assertSame(0, imagecolorsforindex($touch, imagecolorat($touch, 0, 0))['alpha']);

        $manifest = json_decode(file_get_contents(public_path('site.webmanifest')), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(config('app.name'), $manifest['name']);
        $this->assertNotEmpty($manifest['theme_color']);
        foreach ($manifest['icons'] as $icon) {
            $this->assertFileExists(public_path(ltrim($icon['src'], '/')));
        }
    }
}
