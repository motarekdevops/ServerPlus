<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserRoleTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_users_default_to_admin(): void
    {
        $user = User::factory()->create();

        $this->assertTrue($user->isAdmin());
        $this->assertSame('admin', $user->fresh()->role);
    }

    public function test_non_admin_role_is_not_treated_as_admin(): void
    {
        $user = User::factory()->create();
        $user->role = 'viewer';
        $user->save();

        $this->assertFalse($user->fresh()->isAdmin());
    }
}
