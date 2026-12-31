<?php

namespace Tests\Feature;

use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InertiaBootstrapTest extends TestCase
{
    public function test_guest_is_redirected_from_home_to_login(): void
    {
        $response = $this->get('/');

        $response->assertRedirect('/login');
    }

    public function test_login_page_renders_inertia_view_in_rtl_modern_theme(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
        $response->assertSee('lang="ar"', false);
        $response->assertSee('dir="rtl"', false);
        $response->assertSee('data-visual-theme="modern"', false);

        $response->assertInertia(fn (Assert $page) => $page
            ->component('Auth/Login')
            ->missing('laravelVersion')
            ->missing('phpVersion')
        );
    }
}
