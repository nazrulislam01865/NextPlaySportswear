<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificationLookupOptimizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_required_notification_indexes_exist(): void
    {
        $this->assertTrue(
            Schema::hasIndex(
                'notifications',
                'idx_notifications_owner_created'
            )
        );

        $this->assertTrue(
            Schema::hasIndex(
                'notifications',
                'idx_notifications_owner_read'
            )
        );
    }

    public function test_unread_count_and_notification_ownership(): void
    {
        $admin = User::factory()->create([
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $otherAdmin = User::factory()->create([
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $first = $admin->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => 'OptimizationTest',
            'data' => ['title' => 'First notification'],
        ]);

        $admin->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => 'OptimizationTest',
            'data' => ['title' => 'Second notification'],
        ]);

        $other = $otherAdmin->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => 'OptimizationTest',
            'data' => ['title' => 'Other admin notification'],
        ]);

        $this->actingAs($admin, 'admin');

        $this->getJson(route('admin.notifications.feed'))
            ->assertOk()
            ->assertJsonCount(2, 'notifications')
            ->assertJsonPath('unread_count', 2);

        $this->postJson(
            route('admin.notifications.read', $first->id)
        )
            ->assertOk()
            ->assertJsonPath('unread_count', 1);

        $this->assertNotNull($first->fresh()->read_at);

        $this->postJson(
            route('admin.notifications.read', $other->id)
        )->assertNotFound();

        $this->assertNull($other->fresh()->read_at);

        $this->postJson(route('admin.notifications.read-all'))
            ->assertOk()
            ->assertJsonPath('unread_count', 0);

        $this->assertSame(
            0,
            $admin->unreadNotifications()->count()
        );

        $this->assertSame(
            1,
            $otherAdmin->unreadNotifications()->count()
        );
    }
}
