<?php

namespace Database\Seeders;

use App\Models\RBAC\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->call(RBACSeeder::class);
        $this->call(JobPostsSeeder::class);
        $this->seedDefaultAdmin();

        // Local/dev only: a normal non-admin user for dashboard testing (OTP login).
        if (app()->environment('local', 'development')) {
            $this->call(DemoUserSeeder::class);
        }

        if (env('MP_HR_FRM_0037_SEED', false)) {
            $this->call(\Database\Seeders\HR\MpHrFrm0037Seeder::class);
        }
    }

    protected function seedDefaultAdmin(): void
    {
        $admin = User::firstOrCreate(
            ['email' => 'admin@sima.local'],
            [
                'name' => 'System Administrator',
                'password' => bcrypt('admin123'),
            ]
        );
        $admin->assignRole('admin');
    }
}
