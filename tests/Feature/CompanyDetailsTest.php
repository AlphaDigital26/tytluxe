<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Our phone, email, WhatsApp and address come from config/company.php on every page. */
class CompanyDetailsTest extends TestCase
{
    use RefreshDatabase;

    public function test_config_formats_the_phone_every_way_pages_need(): void
    {
        $this->assertSame('+91 98750 73788', config('company.phone'));
        $this->assertSame('98750 73788', config('company.phone_short'));
        $this->assertSame('+919875073788', config('company.phone_tel'));
        $this->assertSame('https://wa.me/919875073788', config('company.whatsapp'));
    }

    public function test_contact_page_shows_the_configured_details(): void
    {
        $this->get('/contact')->assertOk()
            ->assertSee('Contact TYT Luxe — Talk to Our Travel Experts | +91 98750 73788', false)
            ->assertSee('href="tel:+919875073788"', false)
            ->assertSee('href="https://wa.me/919875073788"', false)
            ->assertSee(config('company.email'))
            ->assertSee(config('company.address'))
            ->assertDontSee("\$company", false);
    }
}
