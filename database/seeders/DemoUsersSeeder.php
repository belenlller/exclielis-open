<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Usuarios de prueba por rol. **Idempotente** (firstOrCreate por email): seguro en
 * prod de pruebas (SEED_CATALOGS=true). Sin PHI. Quitar al entrar datos/usuarios reales.
 */
class DemoUsersSeeder extends Seeder
{
    public function run(): void
    {
        $branch = Branch::where('name', 'Sucursal Centro')->first() ?? Branch::first();
        if (! $branch) {
            return; // sin catálogo base no se siembra nada
        }

        $users = [
            ['email' => 'recepcion@lis.test', 'name' => 'Laura Recepción', 'role' => UserRole::RECEPCION, 'pin' => '5555'],
            ['email' => 'tecnico@lis.test', 'name' => 'Tec. Carlos Técnico', 'role' => UserRole::TECNICO, 'pin' => '6666'],
        ];

        foreach ($users as $u) {
            User::firstOrCreate(
                ['email' => $u['email']],
                [
                    'name' => $u['name'],
                    'password' => Hash::make('password'),
                    'role' => $u['role'],
                    'branch_id' => $branch->id,
                    'pin' => $u['pin'],
                    'show_kpis' => false,
                    'active' => true,
                ],
            );
        }
    }
}
