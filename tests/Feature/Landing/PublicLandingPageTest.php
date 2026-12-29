<?php

namespace Tests\Feature\Landing;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PublicLandingPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_route_uses_the_accessible_blade_landing_instead_of_the_legacy_inertia_welcome_module(): void
    {
        $this->withoutVite();

        $response = $this->get('/');

        $response
            ->assertOk()
            ->assertViewIs('landing.index')
            ->assertSee('لنیا | مدیریت یکپارچه امور مالی و کسب‌وکار')
            ->assertSee('<html lang="fa" dir="rtl"', false)
            ->assertSee('data-landing-page', false)
            ->assertSee('href="#main-content"', false)
            ->assertSee('id="main-content"', false)
            ->assertSee('aria-label="بازگشت به بالای صفحه"', false)
            ->assertSee('prefers-reduced-motion: reduce', false)
            ->assertDontSee('data-page=', false)
            ->assertViewHas('features', fn (array $features): bool => count($features) === 6)
            ->assertViewHas('steps', fn (array $steps): bool => count($steps) === 3)
            ->assertViewHas('faqs', fn (array $faqs): bool => count($faqs) === 3);
    }
}
