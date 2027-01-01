<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_admin_panel_redirects_guests_to_its_login_page(): void
    {
        $this->get('/')->assertRedirect('/login');
    }
}
