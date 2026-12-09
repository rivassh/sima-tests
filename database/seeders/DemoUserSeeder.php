<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DemoUserSeeder extends Seeder
{
    /**
     * A normal (non-admin) user who can log in via OTP and view the dashboard.
     * Idempotent: keyed on the unique phone number.
     */
    public function run(): void
    {
        $user = User::firstOrCreate(
            ['phone_number' => '09120000000'],
            [
                'name' => 'کاربر نمونه',
                'email' => 'demo@sima.local',
                'password' => Hash::make(Str::random(32)),
                'email_verified_at' => now(),
                'phone_verified_at' => now(),
            ]
        );

        // Ensure a non-admin, role-less account even if the row pre-existed.
        if (! $user->hasRole('admin')) {
            $user->syncRoles([]);
        }
    }
}