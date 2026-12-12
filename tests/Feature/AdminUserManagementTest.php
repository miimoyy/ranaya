<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminUserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_and_filter_users(): void
    {
        $admin = User::factory()->admin()->create();
        $active = User::factory()->create(['name' => 'Pelanggan Aktif']);
        $suspended = User::factory()->suspended()->create(['name' => 'Pelanggan Ditangguhkan']);

        $this->actingAs($admin)
            ->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee($active->name)
            ->assertSee($suspended->name);

        $this->actingAs($admin)
            ->get(route('admin.users.index', ['status' => 'suspended']))
            ->assertOk()
            ->assertSee($suspended->name)
            ->assertDontSee($active->name);
    }

    public function test_admin_can_suspend_user_with_reason(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();

        $this->actingAs($admin)
            ->patch(route('admin.users.suspend', $user), [
                'suspension_reason' => 'Spam pesanan fiktif.',
            ])
            ->assertRedirect();

        $user->refresh();

        $this->assertSame(User::STATUS_SUSPENDED, $user->status);
        $this->assertSame('Spam pesanan fiktif.', $user->suspension_reason);
    }

    public function test_suspension_requires_reason(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();

        $this->actingAs($admin)
            ->patch(route('admin.users.suspend', $user), [])
            ->assertSessionHasErrors('suspension_reason');

        $this->assertSame(User::STATUS_ACTIVE, $user->fresh()->status);
    }

    public function test_admin_cannot_suspend_self(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->patch(route('admin.users.suspend', $admin), [
                'suspension_reason' => 'Mencoba menangguhkan diri sendiri.',
            ])
            ->assertForbidden();

        $this->assertSame(User::STATUS_ACTIVE, $admin->fresh()->status);
    }

    public function test_suspended_user_cannot_login_and_sees_reason(): void
    {
        $user = User::factory()->suspended()->create([
            'password' => 'password',
            'suspension_reason' => 'Tidak menyelesaikan pembayaran.',
        ]);

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertStringContainsString('ditangguhkan', session('errors')->first('email'));
        $this->assertStringContainsString('Tidak menyelesaikan pembayaran.', session('errors')->first('email'));
    }

    public function test_admin_can_reactivate_user(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->suspended()->create();

        $this->actingAs($admin)
            ->patch(route('admin.users.reactivate', $user))
            ->assertRedirect();

        $user->refresh();

        $this->assertSame(User::STATUS_ACTIVE, $user->status);
        $this->assertNull($user->suspension_reason);
    }

    public function test_non_admin_cannot_manage_users(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('admin.users.index'))
            ->assertForbidden();

        $this->actingAs(User::factory()->umkm()->create())
            ->get(route('admin.users.index'))
            ->assertForbidden();
    }
}
