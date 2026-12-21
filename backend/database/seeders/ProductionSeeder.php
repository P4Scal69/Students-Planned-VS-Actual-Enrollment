<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class ProductionSeeder extends Seeder
{
    public function run(): void
    {
        $adminRole = Role::firstOrCreate(['name' => 'admin']);
        Role::firstOrCreate(['name' => 'Programme Team']);

        $password = 'Admin123';

        $admin = User::updateOrCreate(
            ['username' => 'admin001'],
            [
                'role_id' => $adminRole->id,
                'name' => 'Admin Staff',
                'password' => Hash::make($password),
                'status' => 'active',
            ]
        );

        $this->command?->info('Production seeding complete.');
        $this->command?->info('Created role: admin');
        $this->command?->info('Created role: Programme Team');
        $this->command?->info(sprintf(
            'Created admin user: %s (status: active)',
            $admin->name,
        ));
        $this->command?->info('Fixed admin password: Admin123');
    }
}
