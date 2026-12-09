<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SecuritySeoFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_rich_text_profile_keeps_formatting_and_drops_scripts(): void
    {
        $out = clean('<p>Fee <strong>₹500</strong></p><script>alert(1)</script><img src=x onerror=alert(1)><a href="javascript:alert(1)">x</a>', 'rich_text');

        $this->assertStringContainsString('<strong>₹500</strong>', $out);
        $this->assertStringNotContainsString('<script', $out);
        $this->assertStringNotContainsString('onerror', $out);
        $this->assertStringNotContainsString('javascript:', $out);
    }

    public function test_google_login_takes_over_an_unverified_account_and_drops_its_password(): void
    {
        $squatted = User::factory()->create([
            'email' => 'victim@gmail.com',
            'email_verified_at' => null,
            'password' => Hash::make('Attacker@123'),
        ]);

        $google = \Mockery::mock(\Laravel\Socialite\Two\User::class);
        $google->shouldReceive('getEmail')->andReturn('victim@gmail.com');
        $google->shouldReceive('getName')->andReturn('Victim');
        $google->shouldReceive('getId')->andReturn('g-victim');
        $provider = \Mockery::mock(\Laravel\Socialite\Contracts\Provider::class);
        $provider->shouldReceive('user')->andReturn($google);
        \Laravel\Socialite\Facades\Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $this->get('/auth/google/callback');

        $squatted->refresh();
        $this->assertNotNull($squatted->email_verified_at);
        $this->assertFalse(Hash::check('Attacker@123', $squatted->password));
        $this->assertSame('g-victim', $squatted->google_id);
    }

    public function test_google_login_keeps_the_password_of_a_verified_account(): void
    {
        $user = User::factory()->create(['email' => 'real@gmail.com', 'password' => Hash::make('Mine@1234')]);

        $google = \Mockery::mock(\Laravel\Socialite\Two\User::class);
        $google->shouldReceive('getEmail')->andReturn('real@gmail.com');
        $google->shouldReceive('getName')->andReturn('Real');
        $google->shouldReceive('getId')->andReturn('g-real');
        $provider = \Mockery::mock(\Laravel\Socialite\Contracts\Provider::class);
        $provider->shouldReceive('user')->andReturn($google);
        \Laravel\Socialite\Facades\Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $this->get('/auth/google/callback');

        $this->assertTrue(Hash::check('Mine@1234', $user->fresh()->password));
    }

    public function test_search_pages_are_noindex_and_listing_page_is_indexable(): void
    {
        $this->get('/hotels')->assertOk()->assertSee('content="index, follow"', false);
        $this->get('/hotels?destination=goa')->assertOk()->assertSee('content="noindex, follow"', false);
    }

    public function test_sitemap_lists_cabs_and_insurance(): void
    {
        $this->get('/sitemap.xml')->assertOk()
            ->assertSee(route('cabs'), false)
            ->assertSee(route('insurance'), false);
    }
}
