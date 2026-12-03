<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Enlace "Capturar resultados" desde la página de estudios.
 *
 * El botón que navega a `results.capture` (GET /studies/{study}/capturar) se muestra en
 * Interpretations.vue con `v-if="$page.props.auth.can.capturar_resultado"`, es decir,
 * usando la MISMA verdad que protege la ruta en el backend (gate `capturar-resultado`).
 * Este test fija esa fuente única: si el gate cambia, el botón lo sigue automáticamente.
 *
 *   - ADMIN: ve Interpretations (gate ver-interpretaciones) Y puede capturar → botón visible.
 *   - MEDICO: ve Interpretations pero NO está en `capturar-resultado` → botón oculto.
 *
 * No se cachea ningún permiso en el cliente: la seguridad real vive en el middleware `can:`.
 */
class CaptureLinkVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private function user(UserRole $role, string $email): User
    {
        return User::create([
            'name' => 'U '.$email, 'email' => $email,
            'password' => bcrypt('x'), 'role' => $role, 'active' => true,
        ]);
    }

    public function test_admin_recibe_permiso_de_captura_en_la_pagina_de_estudios(): void
    {
        $admin = $this->user(UserRole::ADMIN, 'admin@lis.test');

        $this->actingAs($admin)
            ->get('/interpretations')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Interpretations')
                ->where('auth.can.capturar_resultado', true));
    }

    public function test_medico_no_recibe_permiso_de_captura_en_la_pagina_de_estudios(): void
    {
        $medico = $this->user(UserRole::MEDICO, 'medico@lis.test');

        $this->actingAs($medico)
            ->get('/interpretations')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Interpretations')
                ->where('auth.can.capturar_resultado', false));
    }
}
