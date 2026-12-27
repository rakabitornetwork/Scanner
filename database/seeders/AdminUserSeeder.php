<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class AdminUserSeeder extends Seeder
{
    /**
     * Create the initial administrator. An existing account is left untouched.
     */
    public function run(): void
    {
        $email = config('scanner.admin.email');

        if (User::where('email', $email)->exists()) {
            $this->command?->info("Akun admin {$email} sudah ada, tidak diubah.");

            return;
        }

        $configuredPassword = config('scanner.admin.password');
        $password = $configuredPassword ?: Str::password(20, symbols: false);

        User::create([
            'name' => 'Administrator',
            'email' => $email,
            'password' => $password,
            'must_change_password' => true,
        ]);

        $this->command?->info("Akun admin dibuat: {$email}");

        if (! $configuredPassword) {
            $this->command?->warn("Kata sandi sementara (hanya ditampilkan sekali): {$password}");
        }
    }
}
