<?php

namespace Tests\Feature\Foundation;

use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    public function test_private_pages_send_security_and_no_index_headers(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive')
            ->assertHeader('Content-Security-Policy');
    }
}
