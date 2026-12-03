<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ConsentForm;
use App\Models\MaterialEntry;
use App\Models\MaterialStock;
use App\Models\Study;
use App\Models\StudyMaterialConsumption;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Documentación clínica del procedimiento (multimodal): anestesia,
 * checklist de cirugía segura, consentimientos y enfermería. Endpoints
 * upsert (autosave-friendly); todo queda en audit_log.
 */
class ProcedureClinicalController extends Controller
{
    /** Crear consentimiento informado (pendiente de firma). */
    public function storeConsent(Request $request, int $studyId)
    {
        $study = Study::findOrFail($studyId);

        $validated = $request->validate([
            'type' => 'required|in:' . implode(',', array_keys(ConsentForm::TYPES)),
            'content' => 'required|string',
        ]);

        ConsentForm::create([
            'patient_id' => $study->patient_id,
            'study_id' => $study->id,
            'created_by' => Auth::id(),
            'type' => $validated['type'],
            'content' => $validated['content'],
        ]);

        return redirect()->back()->with('success', 'Consentimiento generado (pendiente de firma).');
    }

    /** Marcar consentimiento como firmado (con testigo opcional). */
    public function signConsent(Request $request, int $consentId)
    {
        $consent = ConsentForm::findOrFail($consentId);

        if ($consent->signed_at) {
            return redirect()->back()->withErrors(['error' => 'Este consentimiento ya está firmado.']);
        }

        $validated = $request->validate(['witness' => 'nullable|string|max:255']);

        $consent->update(['signed_at' => Carbon::now(), 'witness' => $validated['witness'] ?? null]);

        AuditLog::create([
            'user_id' => Auth::id(),
            'action' => 'CONSENT_SIGNED',
            'patient_id' => $consent->patient_id,
            'study_id' => $consent->study_id,
            'description' => "Consentimiento '{$consent->type}' firmado" . ($consent->witness ? " (testigo: {$consent->witness})" : ''),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return redirect()->back()->with('success', 'Consentimiento firmado.');
    }

    /**
     * Sincronizar el consumo REAL de insumos del estudio (persistencia del tab
     * Insumos). Ajusta material_stock de la sucursal por el DELTA y deja rastro
     * en material_entries (negativo = consumo) y audit_log.
     */
    public function syncMaterials(Request $request, int $studyId)
    {
        $study = Study::findOrFail($studyId);

        $validated = $request->validate([
            'items' => 'present|array',
            'items.*.material_id' => 'required|exists:materials,id',
            'items.*.quantity' => 'required|numeric|min:0.01',
        ]);

        \Illuminate\Support\Facades\DB::transaction(function () use ($study, $validated, $request) {
            $existing = StudyMaterialConsumption::where('study_id', $study->id)
                ->get()->keyBy('material_id');
            $incoming = collect($validated['items'])->keyBy('material_id');

            // Altas/cambios y bajas → delta por material.
            $materialIds = $existing->keys()->merge($incoming->keys())->unique();

            foreach ($materialIds as $materialId) {
                $before = (float) ($existing[$materialId]->quantity ?? 0);
                $after = (float) ($incoming[$materialId]['quantity'] ?? 0);
                $delta = $after - $before; // positivo = se consumió más → baja stock

                if ($after <= 0) {
                    $existing[$materialId]?->delete();
                } else {
                    StudyMaterialConsumption::updateOrCreate(
                        ['study_id' => $study->id, 'material_id' => $materialId],
                        ['quantity' => $after, 'recorded_by' => Auth::id()],
                    );
                }

                if (abs($delta) > 0.001) {
                    // Stock de la sucursal del estudio (no negativo).
                    $stock = MaterialStock::firstOrCreate(
                        ['material_id' => $materialId, 'branch_id' => $study->branch_id],
                        ['quantity' => 0],
                    );
                    $stock->update(['quantity' => max(0, (float) $stock->quantity - $delta)]);

                    // Bitácora de inventario: negativo = consumo en procedimiento.
                    MaterialEntry::create([
                        'material_id' => $materialId,
                        'branch_id' => $study->branch_id,
                        'quantity' => -$delta,
                        'notes' => "Consumo en procedimiento #{$study->id}",
                        'entry_date' => Carbon::now(),
                    ]);
                }
            }

            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'STUDY_MATERIALS_SYNC',
                'patient_id' => $study->patient_id,
                'study_id' => $study->id,
                'description' => 'Consumo de insumos del estudio #' . $study->id
                    . ' (' . $incoming->count() . ' insumos)',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
        });

        return redirect()->back()->with('success', 'Consumo de insumos guardado y stock actualizado.');
    }

    /** Agregar diagnóstico CIE al procedimiento (patrón Exclie: código+título). */
    public function storeDiagnosis(Request $request, int $studyId)
    {
        $study = Study::findOrFail($studyId);
        $validated = $request->validate([
            'cie_code' => 'nullable|string|max:20',
            'cie_title' => 'required|string|max:255',
            'kind' => 'required|in:' . implode(',', array_keys(\App\Models\StudyDiagnosis::KINDS)),
            'is_primary' => 'nullable|boolean',
        ]);

        $study->diagnoses()->create([...$validated, 'created_by' => Auth::id()]);

        return redirect()->back()->with('success', 'Diagnóstico agregado.');
    }

    public function destroyDiagnosis(int $id)
    {
        \App\Models\StudyDiagnosis::findOrFail($id)->delete();

        return redirect()->back()->with('success', 'Diagnóstico eliminado.');
    }

    /** Búsqueda de códigos CIE (Scout: Meili en prod, database local). */
    public function searchCie(Request $request)
    {
        $q = trim((string) $request->input('q', ''));
        if (strlen($q) < 2) {
            return response()->json([]);
        }

        return response()->json(
            \App\Models\CieCode::search($q)->take(10)->get()
                ->map(fn ($c) => ['code' => $c->code, 'title' => $c->title]),
        );
    }
}
