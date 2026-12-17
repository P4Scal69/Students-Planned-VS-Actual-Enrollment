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
        Role::firstOrCreate(['name' => 'student']);

        $password = 'Admin123';

        $admin = User::updateOrCreate(
            ['email' => 'admin001@newinti.edu.my'],
            [
                'role_id' => $adminRole->id,
                'username' => 'admin001',
                'name' => 'Admin Staff',
                'password' => Hash::make($password),
                'status' => 'active',
            ]
        );

        $this->command?->info('Production seeding complete.');
        $this->command?->info('Created role: admin');
        $this->command?->info('Created role: student');
        $this->command?->info(sprintf(
            'Created admin user: %s <%s> (status: active)',
            $admin->name,
            $admin->email,
        ));
        $this->command?->info('Fixed admin password: Admin123');
    }
}
