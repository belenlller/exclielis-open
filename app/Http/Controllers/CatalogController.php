<?php

namespace App\Http\Controllers;

use App\Models\StudyType;
use App\Models\Payer;
use App\Models\User;
use App\Models\Branch;
use App\Models\LabArea;
use App\Models\PriceList;
use App\Enums\UserRole;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;

class CatalogController extends Controller
{
    /**
     * Display listings of all catalogs.
     */
    public function index(Request $request): Response
    {
        $user = Auth::user();
        if ($user->role !== UserRole::ADMIN) {
            abort(403, 'No autorizado.');
        }

        $studyTypes = StudyType::with(['labArea', 'prices', 'materials:id,name'])->orderBy('name')->get();
        // Catálogo de insumos para el editor de BOM (material necesario por servicio).
        $materials = \App\Models\Material::where('active', true)->orderBy('name')->get(['id', 'name']);
        $payers = Payer::orderBy('name')->get();
        $users = User::with('branch')->orderBy('name')->get();
        $labAreas = LabArea::all();
        $branches = Branch::all();

        // Let's structure pricing map: [study_type_id][payer_id] = price
        $pricesMap = [];
        $prices = PriceList::all();
        foreach ($prices as $p) {
            $pricesMap[$p->study_type_id][$p->payer_id] = (float) $p->price;
        }

        // Determine active tab based on route path
        $path = $request->path();
        $initialTab = 'services';
        if ($path === 'dependencias') {
            $initialTab = 'payers';
        } elseif ($path === 'u') {
            $initialTab = 'users';
        }

        return Inertia::render('Catalogs', [
            'studyTypes' => $studyTypes,
            'materials' => $materials,
            'payers' => $payers,
            'users' => $users,
            'lab_areas' => $labAreas,
            'branches' => $branches,
            'pricesMap' => $pricesMap,
            'initialTab' => $initialTab,
            'roles' => collect(UserRole::cases())->map(fn($role) => [
                'value' => $role->value,
                'label' => $role->label()
            ]),
            // Flash de sesión: Catalogs.vue ya esperaba estas props pero no se enviaban.
            'successMessage' => session('success'),
            'errorMessage' => session('error'),
        ]);
    }

    /**
     * Store or update a service (study type) and its prices.
     */
    public function storeService(Request $request)
    {
        $request->validate([
            'id' => 'nullable|exists:study_types,id',
            'name' => 'required|string|max:255',
            'lab_area_id' => 'required|exists:lab_areas,id',
            'is_interpretable' => 'required|boolean',
            'active' => 'required|boolean',
            'prices' => 'nullable|array', // Format: [payer_id => price_value]
            // BOM de insumos: [{material_id, quantity}]
            'materials' => 'nullable|array',
            'materials.*.material_id' => 'required|exists:materials,id',
            'materials.*.quantity' => 'required|numeric|min:0.01',
        ]);

        DB::transaction(function () use ($request) {
            $studyType = StudyType::updateOrCreate(
                ['id' => $request->id],
                [
                    'name' => $request->name,
                    'lab_area_id' => $request->lab_area_id,
                    'is_interpretable' => $request->is_interpretable,
                    'active' => $request->active,
                ]
            );

            if ($request->has('prices')) {
                foreach ($request->prices as $payerId => $priceValue) {
                    if ($priceValue !== null && $priceValue !== '') {
                        PriceList::updateOrCreate(
                            [
                                'study_type_id' => $studyType->id,
                                'payer_id' => $payerId,
                            ],
                            [
                                'price' => (float) $priceValue,
                            ]
                        );
                    }
                }
            }

            // Sincronizar el BOM de insumos del servicio.
            if ($request->has('materials')) {
                $sync = collect($request->materials)
                    ->mapWithKeys(fn ($m) => [(int) $m['material_id'] => ['quantity' => (float) $m['quantity']]]);
                $studyType->materials()->sync($sync);
            }
        });

        return redirect()->back()->with('success', 'Servicio guardado exitosamente.');
    }

    /**
     * Store or update a payer.
     */
    public function storePayer(Request $request)
    {
        $request->validate([
            'id' => 'nullable|exists:payers,id',
            'name' => 'required|string|max:255',
            'active' => 'required|boolean',
        ]);

        Payer::updateOrCreate(
            ['id' => $request->id],
            [
                'name' => $request->name,
                'active' => $request->active,
            ]
        );

        return redirect()->back()->with('success', 'Dependencia guardada exitosamente.');
    }

    /**
     * Store a new user or update an existing one.
     */
    public function storeUser(Request $request)
    {
        $request->validate([
            'id' => 'nullable|exists:users,id',
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,' . $request->id,
            'password' => $request->id ? 'nullable|string|min:6' : 'required|string|min:6',
            // Solo roles que existen: un entero cualquiera dejaba una cuenta que no se puede cargar (500).
            'role' => ['required', 'integer', \Illuminate\Validation\Rule::enum(UserRole::class)],
            'branch_id' => 'nullable|exists:branches,id',
            'show_kpis' => 'required|boolean',
            'active' => 'required|boolean',
            // Cédula profesional y firma digitalizada del médico (se estampan en el PDF de resultados)
            'professional_id' => 'nullable|string|max:50',
            'signature' => 'nullable|image|mimes:png,jpg,jpeg|max:2048',
        ]);

        DB::transaction(function () use ($request) {
            $data = [
                'name' => $request->name,
                'email' => $request->email,
                'role' => $request->role,
                'branch_id' => $request->branch_id,
                'show_kpis' => $request->show_kpis,
                'active' => $request->active,
                'professional_id' => $request->professional_id,
            ];

            // Imagen de la firma autógrafa (disco 'public')
            if ($request->hasFile('signature')) {
                $data['signature_path'] = $request->file('signature')->store('signatures', 'public');
            }

            if ($request->filled('password')) {
                $data['password'] = Hash::make($request->password);
            }

            if (!$request->id) {
                // Generate a unique 4-digit PIN for new user
                do {
                    $pin = str_pad(rand(0, 9999), 4, '0', STR_PAD_LEFT);
                } while (User::where('pin', $pin)->exists());
                $data['pin'] = $pin;
            }

            User::updateOrCreate(
                ['id' => $request->id],
                $data
            );
        });

        return redirect()->back()->with('success', 'Usuario guardado exitosamente.');
    }

    /**
     * Update a user's PIN code.
     */
    public function updatePin(Request $request, $id)
    {
        $request->validate([
            'pin' => 'required|string|size:4',
        ]);

        $pin = $request->pin;

        // Ensure PIN uniqueness
        $exists = User::where('pin', $pin)->where('id', '!=', $id)->exists();
        if ($exists) {
            return redirect()->back()->withErrors(['pin' => 'Este PIN ya está asignado a otro usuario.']);
        }

        $user = User::findOrFail($id);
        $user->update(['pin' => $pin]);

        return redirect()->back()->with('success', 'PIN actualizado correctamente.');
    }
}
