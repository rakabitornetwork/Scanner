<?php

namespace Tests\Feature\Database;

use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class AdminUserSeederTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_creates_admin_who_must_change_the_password(): void
    {
        $this->seed(AdminUserSeeder::class);

        $this->assertTrue(User::where('email', 'amon@teslatech.my.id')->sole()->must_change_password);
    }

    public function test_leaves_an_existing_admin_untouched(): void
    {
        $admin = User::factory()->create(['email' => 'amon@teslatech.my.id']);

        $this->seed(AdminUserSeeder::class);

        $this->assertSame($admin->password, User::sole()->password);
    }
}
