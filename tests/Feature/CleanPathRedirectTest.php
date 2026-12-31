<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** One address per page for Google: /index.php/... and a trailing slash go to the clean address. */
class CleanPathRedirectTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_php_and_trailing_slash_go_to_the_clean_address(): void
    {
        $this->get('/index.php/about')->assertRedirect(url('/about'))->assertStatus(301);
        $this->get('/index.php/packages?tab=domestic')->assertRedirect(url('/packages').'?tab=domestic');
        // The test client trims a trailing slash itself, so this one is sent to the middleware directly.
        $response = (new \App\Http\Middleware\RedirectToCleanPath)->handle(\Illuminate\Http\Request::create('http://localhost/hotels/?page=2'), fn () => response('page'));
        $this->assertSame(301, $response->getStatusCode());
        $this->assertSame('http://localhost/hotels?page=2', $response->headers->get('Location'));
        $this->assertSame(rtrim(url('/'), '/'), rtrim($this->get('/index.php')->assertStatus(301)->headers->get('Location'), '/'));
    }

    public function test_clean_addresses_and_forms_are_left_alone(): void
    {
        $this->get('/about')->assertOk();
        $this->get('/')->assertOk();
        $this->assertNotSame(301, $this->post('/index.php/contact')->getStatusCode());
    }
}
