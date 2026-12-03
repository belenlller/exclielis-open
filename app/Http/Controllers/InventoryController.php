<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Material;
use App\Models\MaterialEntry;
use App\Models\MaterialStock;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class InventoryController extends Controller
{
    /**
     * Display the inventory dashboard.
     */
    public function index(Request $request): Response
    {
        $materials = Material::with(['stocks.branch'])->orderBy('name')->get();
        $branches = Branch::all();
        
        $recentEntries = MaterialEntry::with(['material', 'branch'])
            ->latest()
            ->limit(50)
            ->get();

        $warehouses = \App\Models\Warehouse::active()->with('branch:id,name')->orderBy('branch_id')->get();
        return Inertia::render('Inventory', [
            'warehouses' => $warehouses,
            'materials' => $materials,
            'branches' => $branches,
            'recentEntries' => $recentEntries,
            'successMessage' => session('success'),
        ]);
    }

    /**
     * Store a new material (catalogue entry).
     */
    public function storeMaterial(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'provider' => 'required|string|max:255',
            'measure_unit' => 'required|string|max:50',
            'presentation' => 'required|string|max:100',
            'cost' => 'required|numeric|min:0',
            'min_quantity' => 'required|numeric|min:0',
            'active' => 'boolean',
        ]);

        DB::beginTransaction();

        try {
            $material = Material::create($validated);

            // Initialize stock as 0 for all branches
            $branches = Branch::all();
            foreach ($branches as $branch) {
                MaterialStock::firstOrCreate([
                    'material_id' => $material->id,
                    'branch_id' => $branch->id,
                ], [
                    'quantity' => 0.00,
                ]);
            }

            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'INVENTORY_MATERIAL_CREATE',
                'description' => "Material creado: {$material->name} (Proveedor: {$material->provider})",
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            DB::commit();

            return redirect()->back()->with('success', 'Material creado exitosamente.');

        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->withErrors(['error' => 'Error al crear material: ' . $e->getMessage()]);
        }
    }

    /**
     * Log a purchase / entry of material stock.
     */
    public function addStock(Request $request)
    {
        $validated = $request->validate([
            'material_id' => 'required|exists:materials,id',
            'branch_id' => 'required|exists:branches,id',
            'quantity' => 'required|numeric',
            'invoice_number' => 'nullable|string|max:100',
            'notes' => 'nullable|string',
            'entry_date' => 'required|date',
        ]);

        DB::beginTransaction();

        try {
            // Log the material entry
            $entry = MaterialEntry::create([
                'material_id' => $validated['material_id'],
                'branch_id' => $validated['branch_id'],
                'quantity' => $validated['quantity'],
                'invoice_number' => $validated['invoice_number'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'entry_date' => Carbon::parse($validated['entry_date']),
            ]);

            // Increment branch stock (supports positive or negative additions)
            $stock = MaterialStock::firstOrCreate([
                'material_id' => $validated['material_id'],
                'branch_id' => $validated['branch_id'],
            ], [
                'quantity' => 0.00,
            ]);

            $stock->quantity += (float) $validated['quantity'];
            $stock->save();

            $material = Material::find($validated['material_id']);
            $branch = Branch::find($validated['branch_id']);

            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'INVENTORY_STOCK_ADD',
                'description' => "Entrada de stock: {$validated['quantity']} {$material->measure_unit} de {$material->name} a sucursal {$branch->name}",
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            DB::commit();

            return redirect()->back()->with('success', 'Stock ingresado correctamente.');

        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->withErrors(['error' => 'Error al registrar entrada de stock: ' . $e->getMessage()]);
        }
    }

    /**
     * Transfer stock between branches.
     */
    public function transfer(Request $request)
    {
        $validated = $request->validate([
            'material_id' => 'required|exists:materials,id',
            'from_branch_id' => 'required|exists:branches,id',
            'to_branch_id' => 'required|exists:branches,id|different:from_branch_id',
            'quantity' => 'required|numeric|min:0.01',
            'notes' => 'nullable|string',
        ]);

        DB::beginTransaction();

        try {
            $material = Material::findOrFail($validated['material_id']);
            $fromBranch = Branch::findOrFail($validated['from_branch_id']);
            $toBranch = Branch::findOrFail($validated['to_branch_id']);
            $qty = (float) $validated['quantity'];

            // Decrement source stock
            $fromStock = MaterialStock::firstOrCreate([
                'material_id' => $material->id,
                'branch_id' => $fromBranch->id,
            ], [
                'quantity' => 0.00,
            ]);
            $fromStock->quantity -= $qty;
            $fromStock->save();

            // Increment destination stock
            $toStock = MaterialStock::firstOrCreate([
                'material_id' => $material->id,
                'branch_id' => $toBranch->id,
            ], [
                'quantity' => 0.00,
            ]);
            $toStock->quantity += $qty;
            $toStock->save();

            // Log entries (one outbound negative, one inbound positive)
            MaterialEntry::create([
                'material_id' => $material->id,
                'branch_id' => $fromBranch->id,
                'quantity' => -$qty,
                'invoice_number' => 'TRANSFER',
                'notes' => "Transferencia saliente hacia {$toBranch->name}. " . ($validated['notes'] ?? ''),
                'entry_date' => Carbon::now(),
            ]);

            MaterialEntry::create([
                'material_id' => $material->id,
                'branch_id' => $toBranch->id,
                'quantity' => $qty,
                'invoice_number' => 'TRANSFER',
                'notes' => "Transferencia entrante desde {$fromBranch->name}. " . ($validated['notes'] ?? ''),
                'entry_date' => Carbon::now(),
            ]);

            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'INVENTORY_TRANSFER',
                'description' => "Traspaso de inventario: {$qty} {$material->measure_unit} de {$material->name} transferidos de {$fromBranch->name} a {$toBranch->name}",
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            DB::commit();

            return redirect()->back()->with('success', 'Traspaso de inventario completado con éxito.');

        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->withErrors(['error' => 'Error en el traspaso de inventario: ' . $e->getMessage()]);
        }
    }
}
