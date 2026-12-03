<?php

namespace App\Http\Controllers;

use App\Models\Patient;
use App\Models\Study;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PatientsController extends Controller
{
    /**
     * Display a list of clinical patients.
     */
    public function index(Request $request): Response
    {
        $search = $request->input('search');

        if ($search) {
            // Búsqueda vía Scout (Meilisearch o database engine según SCOUT_DRIVER).
            // withCount añade la cantidad de estudios al hidratar; full_name y age
            // se serializan vía $appends del modelo.
            $patients = Patient::search($search)
                ->query(fn ($q) => $q->withCount('studies'))
                ->paginate(15)
                ->withQueryString();
        } else {
            $patients = Patient::withCount('studies')
                ->orderBy('paternal_last_name')
                ->orderBy('first_name')
                ->paginate(15)
                ->withQueryString();
        }

        // Pin de pacientes fijados (patrón transversal): mapa
        // patient_id => pin_id SOLO del usuario autenticado y SOLO de los
        // pacientes de la página actual. Alimenta el botón toggle Fijar/Desfijar
        // de cada fila; la lectura se ancla a Auth (nunca a pins ajenos, sin IDOR).
        $pinnedPins = \App\Models\UserPinnedPatient::query()
            ->where('user_id', $request->user()->id)
            ->whereIn('patient_id', $patients->getCollection()->pluck('id'))
            ->pluck('id', 'patient_id');

        return Inertia::render('Patients', [
            'patients' => $patients,
            'pinnedPins' => $pinnedPins,
            'filters' => [
                'search' => $search,
            ]
        ]);
    }

    /**
     * Store or update a patient.
     */
    public function store(Request $request)
    {
        $request->validate([
            'id' => 'nullable|exists:patients,id',
            'first_name' => 'required|string|max:100',
            'paternal_last_name' => 'required|string|max:100',
            'maternal_last_name' => 'nullable|string|max:100',
            'gender' => 'required|in:M,F,O',
            'birth_date' => 'required|date',
            'state' => 'required|string|max:100',
            'municipality' => 'required|string|max:100',
            'address' => 'nullable|string|max:500',
            'phone_primary' => 'required|string|max:20',
            'phone_secondary' => 'nullable|string|max:20',
            'occupation' => 'nullable|string|max:150',
            'civil_status' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:150',
            'referred_by' => 'nullable|string|max:255',
            'medical_history' => 'nullable|array',
        ]);

        Patient::updateOrCreate(
            ['id' => $request->id],
            $request->all()
        );

        return redirect()->back()->with('success', 'Paciente guardado exitosamente.');
    }

    /**
     * Alta rápida desde la agenda (botón del modal de cita).
     * Captura mínima: nombre, apellido y teléfono; lo demás se completa cuando el
     * paciente llega (GUARDAR de recepción). Devuelve JSON para seleccionarlo
     * de inmediato en el autocomplete del modal.
     */
    public function quickStore(Request $request)
    {
        $validated = $request->validate([
            'first_name' => 'required|string|max:100',
            'paternal_last_name' => 'required|string|max:100',
            'maternal_last_name' => 'nullable|string|max:100',
            'phone_primary' => 'required|string|max:20',
            'birth_date' => 'nullable|date|before_or_equal:today',
            'gender' => 'nullable|in:M,F,O',
        ]);

        $patient = Patient::create([
            ...$validated,
            'gender' => $validated['gender'] ?? 'O',
            // Defaults geográficos del centro; se corrigen al verificar datos en recepción.
            'state' => 'CHIHUAHUA',
            'municipality' => 'CHIHUAHUA',
        ]);

        return response()->json([
            'id' => $patient->id,
            'full_name' => $patient->full_name,
            'age' => $patient->age,
            'birth_date' => $patient->birth_date?->toDateString(),
            'phone_primary' => $patient->phone_primary,
            'studies_count' => 0,
            'label' => "{$patient->full_name} · " . ($patient->age !== null ? "{$patient->age} años · " : '')
                . "{$patient->phone_primary} · paciente nuevo",
        ], 201);
    }

    public function history(Request $request, $id = null)
    {
        $id = $id ?? $request->query('id');
        if (!$id) {
            return response()->json(['error' => 'ID de paciente requerido.'], 400);
        }
        $patient = Patient::findOrFail($id);
        $studies = Study::with(['branch', 'studyTypes', 'payments'])
            ->where('patient_id', $id)
            ->orderBy('study_date', 'desc')
            ->get();

        return response()->json([
            'patient' => $patient,
            'studies' => $studies
        ]);
    }
}
