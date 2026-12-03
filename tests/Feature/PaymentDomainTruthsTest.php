<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\LabArea;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Study;
use App\Models\StudyCost;
use App\Models\StudyType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Cobertura de las verdades de dominio financieras heredadas del RIS de origen
 * (#1 y #2, abajo). Guardan el flujo POS de `PaymentController::store`:
 *
 *   #1  La verdad del cobro es la EXISTENCIA de un `payment` ligado al estudio
 *       (`Study::isPaid()` deriva de la relación `payments`), nunca un flag cacheado.
 *   #2  El total/IVA/descuento se recalculan SIEMPRE server-side desde el catálogo
 *       (`study_costs.price` s/IVA × 1.16). IVA = 16%. Los montos del cliente se
 *       ignoran: el request solo aporta forma de pago y descuento, no importes.
 *
 * Antes de este archivo, ningún test ejercitaba el flujo de cobro (solo
 * `SchemaBootsTest` ancla la existencia de las tablas). Es un candado de regresión,
 * no un cambio de comportamiento.
 */
class PaymentDomainTruthsTest extends TestCase
{
    use RefreshDatabase;

    /** Usuario con rol (patrón del resto de tests de endpoint). */
    private function user(UserRole $role, string $email): User
    {
        return User::create([
            'name' => 'U '.$email, 'email' => $email,
            'password' => bcrypt('x'), 'role' => $role, 'active' => true,
        ]);
    }

    /**
     * Estudio con 2 líneas de catálogo (s/IVA): $100.00 + $150.00 = $250.00.
     * Grafo mínimo branch → payer → patient → study → study_costs, sin PHI real.
     */
    private function makeStudyWithCosts(): Study
    {
        $branchId = DB::table('branches')->insertGetId(['name' => 'Sucursal Prueba']);
        $payerId = DB::table('payers')->insertGetId(['name' => 'Particular', 'active' => true]);
        $area = LabArea::create(['name' => 'Química Clínica', 'code' => 'QC']);

        $t1 = StudyType::create(['lab_area_id' => $area->id, 'name' => 'Glucosa', 'active' => true]);
        $t2 = StudyType::create(['lab_area_id' => $area->id, 'name' => 'Colesterol Total', 'active' => true]);

        $patient = Patient::create([
            'first_name' => 'Ana', 'paternal_last_name' => 'Prueba',
            'birth_date' => '1990-01-01', 'municipality' => 'CHIHUAHUA',
            'phone_primary' => '6140000000',
        ]);

        $study = Study::create([
            'patient_id' => $patient->id, 'branch_id' => $branchId,
            'payer_id' => $payerId, 'study_date' => now(),
        ]);

        StudyCost::create(['study_id' => $study->id, 'study_type_id' => $t1->id, 'price' => 100.00]);
        StudyCost::create(['study_id' => $study->id, 'study_type_id' => $t2->id, 'price' => 150.00]);

        return $study;
    }

    public function test_el_cobro_se_deriva_de_payments_y_el_iva_es_16_server_side(): void
    {
        $study = $this->makeStudyWithCosts();
        $cajera = $this->user(UserRole::RECEPCION, 'caja@lis.test');

        // Verdad #1: antes del pago el estudio NO está pagado — derivado de payments, no de un flag.
        $this->assertFalse($study->isPaid());

        $response = $this->actingAs($cajera)->post('/payments', [
            'study_ids' => [$study->id],
            'payment_method' => 'efectivo',
            'discount_type' => 'pesos',
            'discount_amount' => 0,
        ]);

        $response->assertSessionHas('success');

        // Verdad #1: ahora SÍ está pagado, y lo sabe por la relación payments (sin columna cacheada).
        $this->assertTrue($study->fresh()->isPaid());
        $this->assertTrue($study->fresh()->payments()->exists());

        // Verdad #2: IVA 16% recalculado server-side desde el catálogo (250 × 1.16 = 290; IVA = 40).
        $payment = Payment::firstOrFail();
        $this->assertEqualsWithDelta(250.00, (float) $payment->subtotal, 0.001, 'subtotal = suma de study_costs s/IVA');
        $this->assertEqualsWithDelta(40.00, (float) $payment->tax, 0.001, 'IVA = 16% del neto');
        $this->assertEqualsWithDelta(290.00, (float) $payment->total, 0.001, 'total = neto × 1.16');

        // La identidad del cobro: Σ(payment_categories.amount) s/IVA × 1.16 == total c/IVA.
        $sumCategorias = (float) DB::table('payment_categories')
            ->where('payment_id', $payment->id)->sum('amount');
        $this->assertEqualsWithDelta(250.00, $sumCategorias, 0.001);
        $this->assertEqualsWithDelta((float) $payment->total, $sumCategorias * 1.16, 0.01);
    }

    public function test_los_montos_del_cliente_se_ignoran_el_recalculo_es_server_side(): void
    {
        $study = $this->makeStudyWithCosts();
        $cajera = $this->user(UserRole::RECEPCION, 'caja2@lis.test');

        // El cliente intenta inyectar importes arbitrarios: deben ser IGNORADOS.
        $this->actingAs($cajera)->post('/payments', [
            'study_ids' => [$study->id],
            'payment_method' => 'efectivo',
            'discount_type' => 'pesos',
            'discount_amount' => 0,
            'subtotal' => 1.00,   // basura del cliente
            'tax' => 1.00,        // basura del cliente
            'total' => 1.00,      // basura del cliente
        ])->assertSessionHas('success');

        $payment = Payment::firstOrFail();
        // Se impuso el catálogo (250/40/290), NO lo que mandó el cliente (1.00).
        $this->assertEqualsWithDelta(250.00, (float) $payment->subtotal, 0.001);
        $this->assertEqualsWithDelta(40.00, (float) $payment->tax, 0.001);
        $this->assertEqualsWithDelta(290.00, (float) $payment->total, 0.001);
    }

    public function test_el_descuento_en_porcentaje_se_recalcula_server_side(): void
    {
        $study = $this->makeStudyWithCosts();
        $cajera = $this->user(UserRole::RECEPCION, 'caja3@lis.test');

        // 10% sobre $250 = $25 de descuento → neto $225 → IVA $36 → total $261.
        $this->actingAs($cajera)->post('/payments', [
            'study_ids' => [$study->id],
            'payment_method' => 'efectivo',
            'discount_type' => 'percentage',
            'discount_amount' => 10,
        ])->assertSessionHas('success');

        $payment = Payment::firstOrFail();
        $this->assertEqualsWithDelta(250.00, (float) $payment->subtotal, 0.001, 'subtotal es s/descuento');
        $this->assertEqualsWithDelta(25.00, (float) $payment->discount_amount, 0.001, '10% de 250');
        $this->assertEqualsWithDelta(36.00, (float) $payment->tax, 0.001, 'IVA del neto con descuento');
        $this->assertEqualsWithDelta(261.00, (float) $payment->total, 0.001, 'neto (225) × 1.16');
    }

    public function test_no_se_puede_cobrar_dos_veces_el_mismo_estudio(): void
    {
        $study = $this->makeStudyWithCosts();
        $cajera = $this->user(UserRole::RECEPCION, 'caja4@lis.test');

        $payload = [
            'study_ids' => [$study->id],
            'payment_method' => 'efectivo',
            'discount_type' => 'pesos',
            'discount_amount' => 0,
        ];

        $this->actingAs($cajera)->post('/payments', $payload)->assertSessionHas('success');

        // Segundo intento sobre un estudio ya pagado: rechazado por el guard isPaid().
        $this->actingAs($cajera)->post('/payments', $payload)->assertSessionHasErrors('error');

        // No se creó un segundo pago: la unicidad del cobro se sostiene.
        $this->assertSame(1, $study->fresh()->payments()->count());
        $this->assertSame(1, Payment::count());
    }

    public function test_un_rol_sin_permiso_no_puede_cobrar(): void
    {
        $study = $this->makeStudyWithCosts();
        // El técnico captura resultados pero NO cobra (gate 'cobrar' no lo incluye).
        $tecnico = $this->user(UserRole::TECNICO, 'tec-caja@lis.test');

        $this->actingAs($tecnico)->post('/payments', [
            'study_ids' => [$study->id],
            'payment_method' => 'efectivo',
            'discount_type' => 'pesos',
            'discount_amount' => 0,
        ])->assertForbidden();

        $this->assertSame(0, Payment::count());
        $this->assertFalse($study->fresh()->isPaid());
    }
}
