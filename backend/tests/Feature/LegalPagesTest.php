<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\User;
use Database\Seeders\PageSeeder;
use Tests\TestCase;

class LegalPagesTest extends TestCase
{
    public function test_each_page_is_fully_english_and_fully_hindi(): void
    {
        foreach (['about', 'terms', 'privacy', 'refund', 'safety'] as $slug) {
            $d = $this->getJson("/api/v1/pages/{$slug}")->assertOk()->json('data');
            foreach (['title', 'body', 'meta_description', 'title_hi', 'body_hi', 'meta_title_hi', 'meta_description_hi'] as $k) {
                $this->assertNotEmpty($d[$k], "{$slug}.{$k}");
            }
            // No Hindi inside the English page...
            $this->assertDoesNotMatchRegularExpression('/\p{Devanagari}/u', $d['body'].$d['title'].$d['meta_description'], $slug);
            // ...and the Hindi page is Hindi, with the same sections.
            $this->assertMatchesRegularExpression('/\p{Devanagari}/u', $d['title_hi']);
            $this->assertSame(substr_count($d['body'], '<h2>'), substr_count($d['body_hi'], '<h2>'), $slug);
            $this->assertSame(substr_count($d['body'], '<li>'), substr_count($d['body_hi'], '<li>'), $slug);
        }
    }

    public function test_old_untouched_pages_are_updated_but_admin_edits_are_kept(): void
    {
        // As left by the first version: mixed text, never edited.
        Page::where('slug', 'about')->update(['body' => '<p lang="hi">सरल शब्दों में</p><p>Old</p>', 'body_hi' => null]);
        Page::query()->update(['updated_at' => \DB::raw('created_at')]);
        // An admin edited Terms in English.
        $admin = User::factory()->withRole('super_admin')->create();
        $id = Page::where('slug', 'terms')->value('id');
        Page::where('slug', 'terms')->update(['body_hi' => null]);
        $this->actingAs($admin)->patchJson("/api/v1/admin/pages/{$id}", ['body' => '<p>Our own terms</p>'])->assertOk();

        (new PageSeeder)->run();

        $this->assertStringNotContainsString('सरल', Page::where('slug', 'about')->value('body'));
        $this->assertNotNull(Page::where('slug', 'about')->value('body_hi'));
        $terms = Page::where('slug', 'terms')->first();
        $this->assertSame('<p>Our own terms</p>', $terms->body);
        $this->assertStringContainsString('उपयोग की शर्तें', $terms->title_hi);

        // Admins can edit the Hindi version too (sanitised like the English one).
        $this->actingAs($admin)->patchJson("/api/v1/admin/pages/{$id}", ['body_hi' => '<p onclick="x()">हमारी शर्तें</p><script>1</script>'])->assertOk();
        $this->assertSame('<p>हमारी शर्तें</p>', Page::find($id)->body_hi);
    }
}
