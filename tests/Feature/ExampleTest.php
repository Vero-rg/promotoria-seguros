<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_root_redirects_to_the_login_page()
    {
        // La raíz redirige al login; no expone ninguna vista pública.
        $this->get('/')->assertRedirect('/login');
    }
}
