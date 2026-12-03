<?php

namespace App\Http\Controllers;

use App\Models\Patient;
use App\Models\UserPinnedPatient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * CRUD del pin de pacientes fijados (patrón transversal EXCLIE).
 *
 * El pin es PERSONAL: cada operación se ancla a `Auth::id()` y la baja verifica
 * ownership (sin IDOR). El listado ligero (`index`) alimenta el menú del header
 * global con el color ya resuelto en el backend.
 */
class PinnedPatientController extends Controller
{
    /** Listado ligero del usuario para el menú del header (JSON, carga bajo demanda). */
    public function index(Request $request): JsonResponse
    {
        $pins = UserPinnedPatient::query()
            ->where('user_id', $request->user()->id)
            ->with('patient:id,first_name,paternal_last_name,maternal_last_name')
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->get()
            ->filter(fn (UserPinnedPatient $p) => $p->patient !== null) // por si el paciente ya no existe
            ->map(fn (UserPinnedPatient $p) => [
                'id' => $p->id,
                'patient_id' => $p->patient_id,
                'name' => $p->patient->full_name,
                'status' => $p->status,
                'color' => UserPinnedPatient::colorFor($p->status),
                'reason' => $p->reason,
            ])
            ->values();

        return response()->json([
            'count' => $pins->count(),
            'patients' => $pins,
        ]);
    }

    /** Fija un paciente para el usuario autenticado (idempotente por el unique). */
    public function store(Request $request, Patient $patient): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(UserPinnedPatient::STATUSES)],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        UserPinnedPatient::firstOrCreate(
            ['user_id' => $request->user()->id, 'patient_id' => $patient->id],
            [
                'status' => $data['status'] ?? 'Nuevo',
                'reason' => $data['reason'] ?? null,
            ],
        );

        return back();
    }

    /** Quita el pin. Verifica ownership: un usuario no puede desfijar por otro. */
    public function destroy(UserPinnedPatient $pinnedPatient): RedirectResponse
    {
        abort_unless($pinnedPatient->user_id === Auth::id(), 403);

        $pinnedPatient->delete();

        return back();
    }
}
