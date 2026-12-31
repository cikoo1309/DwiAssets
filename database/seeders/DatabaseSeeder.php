<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(DefaultAssetsSeeder::class);

        $admin = config('dwiassets.initial_admin');

        if (! filled($admin['name']) || ! filled($admin['username']) || ! filled($admin['password'])) {
            return;
        }

        User::firstOrCreate(
            ['username' => $admin['username']],
            [
                'name' => $admin['name'],
                'email' => $admin['username'].'@local.invalid',
                'role' => User::ROLE_ADMIN,
                'status' => 'aktif',
                'password' => $admin['password'],
            ],
        );
    }
}
