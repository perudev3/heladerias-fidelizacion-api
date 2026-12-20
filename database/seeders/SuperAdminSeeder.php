<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('SUPERADMIN_EMAIL');
        $password = env('SUPERADMIN_PASSWORD');

        if (!$email || !$password || strlen($password) < 8) {
            throw new RuntimeException('Configura SUPERADMIN_EMAIL y SUPERADMIN_PASSWORD (minimo 8 caracteres) en .env antes de ejecutar db:seed.');
        }

        User::updateOrCreate(
            ['email' => $email],
            [
                'name' => 'Superadministrador',
                'password' => Hash::make($password),
                'role' => 'superadmin',
                'status' => 'active',
                'is_superadmin' => true,
            ]
        );
    }
}
