<?php

namespace Tests\Feature;

use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * A form sent from a page whose security code has gone stale ("419 Page
 * Expired") reloads the page the guest was on with a plain message,
 * instead of showing the bare error page. CSRF checks are off in tests, so
 * a test route throws the same exception the check would.
 */
class PageExpiredRefreshTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->post('/_test/expired-form', fn () => throw new TokenMismatchException('CSRF token mismatch.'));
    }

    public function test_stale_form_goes_back_to_the_same_page_with_a_message(): void
    {
        $page = url('/hotels/amari-phuket-1?checkin=2027-02-20&checkout=2027-02-24');

        $this->post('/_test/expired-form', ['option_id' => 'abc', 'password' => 'secret'], ['referer' => $page])
            ->assertRedirect($page)
            ->assertSessionHas('page_refreshed')
            ->assertSessionHasInput('option_id', 'abc')
            ->assertSessionMissing('_old_input.password');
    }

    public function test_message_is_shown_on_the_reloaded_page(): void
    {
        $this->withSession(['page_refreshed' => 'This page had been open for a while, so we\'ve refreshed it for you. Please click your choice again.'])
            ->get(route('home'))
            ->assertOk()
            ->assertSee('Page refreshed')
            ->assertSee('click your choice again', false);
    }

    public function test_never_redirects_to_another_website(): void
    {
        $this->post('/_test/expired-form', [], ['referer' => 'https://evil.example/phish'])
            ->assertRedirect(url('/'));
    }

    public function test_json_requests_still_get_419(): void
    {
        $this->postJson('/_test/expired-form')->assertStatus(419);
    }
}
