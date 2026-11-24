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