<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Humo de las pantallas núcleo: que RESPONDAN 200, no solo que compilen.
 *
 * Nace del retiro quirúrgico (2026-07-24): al borrar modelos del bloque
 * hospitalario quedó un eager load muerto (`anesthesiaRecord`, `surgicalChecklist`,
 * `nursingRecords`, `surgicalNote`) en `InterpretationController` que ningún test
 * cubría — habría reventado en runtime. Este test cierra ese hueco: cada página
 * que un corte pueda romper se ejercita de verdad.
 */
class CorePagesRenderTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $branch = Branch::create(['name' => 'Matriz', 'address' => 'Demo 1']);

        return User::create([
            'name' => 'Admin de prueba',
            'email' => 'admin.smoke@lis.local',
            'password' => Hash::make('secret'),
            'role' => UserRole::ADMIN,
            'branch_id' => $branch->id,
            'pin' => '9999',
            'active' => true,
        ]);
    }

    public static function paginasNucleo(): array
    {
        return [
            'dashboard' => ['/dashboard'],
            'worklist' => ['/main'],
            'interpretaciones' => ['/interpretations'],
            'inventario' => ['/inventory'],
            'catálogos' => ['/catalogs'],
            'agenda' => ['/agenda'],
        ];
    }

    #[DataProvider('paginasNucleo')]
    public function test_la_pagina_responde_200(string $uri): void
    {
        $this->actingAs($this->admin())
            ->get($uri)
            ->assertSuccessful();
    }
}
