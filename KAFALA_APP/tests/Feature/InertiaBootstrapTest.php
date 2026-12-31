<?php

namespace Tests\Feature;

use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InertiaBootstrapTest extends TestCase
{
    public function test_home_route_renders_inertia_design_system_playground(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('lang="ar"', false);
        $response->assertSee('dir="rtl"', false);
        $response->assertSee('data-visual-theme="modern"', false);

        $response->assertInertia(fn (Assert $page) => $page
            ->component('Validation/DesignSystemPlayground')
            ->has('appName')
            ->has('laravelVersion')
            ->has('phpVersion')
        );
    }
}
