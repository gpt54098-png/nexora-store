<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * صفحات السياسات بتتخدم من نفس الـSPA، ولازم ترد 200 مش 404 — اللينكات في الفوتر
 * بتشاور عليها.
 */
class PolicyPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_policy_page_is_served(): void
    {
        foreach (['shipping', 'returns', 'wholesale', 'pricing'] as $page) {
            $this->get('/store/policies/'.$page)->assertStatus(200);
        }
    }
}
