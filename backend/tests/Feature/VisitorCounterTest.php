<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VisitorCounterTest extends TestCase
{
    public function test_visitors_installs_and_downloads_are_counted_once_a_day_and_shown_to_admins(): void
    {
        $a = str_repeat('a', 22); $b = str_repeat('b', 22); $phone = str_repeat('c', 22);
        $this->postJson('/api/v1/track', ['channel' => 'web', 'id' => $a])->assertNoContent();
        $this->postJson('/api/v1/track', ['channel' => 'web', 'id' => $a])->assertNoContent(); // same visitor, same day
        $this->postJson('/api/v1/track', ['channel' => 'web', 'id' => $b])->assertNoContent();
        $this->postJson('/api/v1/track', ['channel' => 'app', 'id' => $phone, 'app_version' => '1.0.44'])->assertNoContent();
        $this->postJson('/api/v1/track', ['channel' => 'app', 'id' => $phone, 'app_version' => '1.0.45'])->assertNoContent();
        $this->postJson('/api/v1/track', ['channel' => 'download', 'id' => $b])->assertNoContent();

        // Bad input is refused; nothing personal is stored.
        $this->postJson('/api/v1/track', ['channel' => 'tv', 'id' => $a])->assertJsonValidationErrors('channel');
        $this->postJson('/api/v1/track', ['channel' => 'web', 'id' => 'short'])->assertJsonValidationErrors('id');
        $this->postJson('/api/v1/track', ['channel' => 'web', 'id' => str_repeat('x', 20).'<script>'])->assertJsonValidationErrors('id');
        $this->assertSame(0, DB::table('visitor_days')->where('visitor', $a)->count(), 'ids are stored hashed');
        $this->assertSame('1.0.45', DB::table('app_installs')->value('app_version'));

        $this->actingAs(User::factory()->withRole('tenant')->create())->getJson('/api/v1/admin/stats')->assertForbidden();
        Cache::forget('admin.stats');
        app('auth')->forgetGuards();
        $s = $this->actingAs(User::factory()->withRole('admin')->create())->getJson('/api/v1/admin/stats')->assertOk()->json('data.visitors');
        $this->assertSame(2, $s['web']['today']);
        $this->assertSame(1, $s['app']['today']);
        $this->assertSame(['total' => 1, 'new_7_days' => 1, 'active_7_days' => 1], $s['installs']);
        $this->assertSame(1, $s['downloads']['total']);
        $this->assertCount(14, $s['daily']);
        $this->assertSame(['day' => today()->toDateString(), 'web' => 2, 'app' => 1, 'download' => 1], end($s['daily']));
    }
}
