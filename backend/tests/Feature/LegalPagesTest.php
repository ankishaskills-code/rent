<?php

namespace Tests\Feature;

use App\Models\Page;
use Database\Seeders\PageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LegalPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_legal_pages_are_published(): void
    {
        foreach (['about', 'terms', 'privacy', 'refund', 'safety'] as $slug) {
            $r = $this->getJson("/api/v1/pages/{$slug}")->assertOk();
            $this->assertNotEmpty($r->json('data.meta_description'));
            $this->assertStringContainsString('<h2>', $r->json('data.body'));
        }
    }

    public function test_admin_edits_are_not_overwritten(): void
    {
        Page::where('slug', 'terms')->update(['body' => '<p>Edited by admin</p>']);
        (new PageSeeder)->run();
        $this->assertSame('<p>Edited by admin</p>', Page::where('slug', 'terms')->value('body'));
    }
}
