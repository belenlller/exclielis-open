<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ClinicalFile;
use App\Models\ClinicalNote;
use App\Models\Patient;
use App\Models\PatientAllergy;
use App\Models\PatientAntecedent;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Expediente clínico del paciente (multimodal, patrón Exclie):
 * resumen + antecedentes/alergias + notas NOM-004 versionadas + adjuntos de
 * laboratorio e imagen + historial de estudios. Todo acceso a PHI queda en
 * audit_log (append-only).
 */
class ExpedienteController extends Controller
{
    public function show(Request $request, int $id): Response
    {
        $patient = Patient::with([
            'allergies',
            'antecedents',
            'clinicalNotes' => fn ($q) => $q->where('is_current', true)
                ->with('author:id,name')->orderByDesc('created_at'),
            'clinicalFiles' => fn ($q) => $q->with('uploader:id,name')->orderByDesc('created_at'),
            'studies' => fn ($q) => $q->with(['branch:id,name', 'studyTypes:id,name'])
                ->orderByDesc('study_date'),
        ])->findOrFail($id);

        // Bitácora de acceso a PHI (NOM-004 / LFPDPPP).
        AuditLog::create([
            'user_id' => Auth::id(),
            'action' => 'EXPEDIENTE_VIEW',
            'patient_id' => $patient->id,
            'description' => "Consulta del expediente clínico del paciente #{$patient->id}",
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return Inertia::render('Expediente', [
            'patient' => $patient,
            'noteTypes' => ClinicalNote::TYPES,
            'antecedentTypes' => PatientAntecedent::TYPES,
            'fileKinds' => ClinicalFile::KINDS,
            'canWriteNotes' => Gate::allows('escribir-nota-clinica'),
            'successMessage' => session('success'),
        ]);
    }

    // ── Alergias y antecedentes (los captura recepción o el médico) ──────────

    public function storeAllergy(Request $request, int $id)
    {
        $patient = Patient::findOrFail($id);
        $validated = $request->validate([
            'substance' => 'required|string|max:255',
            'severity' => 'nullable|string|max:50',
            'reaction' => 'nullable|string|max:255',
        ]);

        $patient->allergies()->create($validated);

        return redirect()->back()->with('success', 'Alergia registrada.');
    }

    public function destroyAllergy(int $id)
    {
        PatientAllergy::findOrFail($id)->delete();

        return redirect()->back()->with('success', 'Alergia eliminada.');
    }

    public function storeAntecedent(Request $request, int $id)
    {
        $patient = Patient::findOrFail($id);
        $validated = $request->validate([
            'type' => 'required|string|in:' . implode(',', array_keys(PatientAntecedent::TYPES)),
            'description' => 'required|string',
        ]);

        $patient->antecedents()->create($validated);

        return redirect()->back()->with('success', 'Antecedente registrado.');
    }

    public function destroyAntecedent(int $id)
    {
        PatientAntecedent::findOrFail($id)->delete();

        return redirect()->back()->with('success', 'Antecedente eliminado.');
    }

    // ── Notas clínicas NOM-004 (solo médicos/admin; gate en la ruta) ─────────

    public function storeNote(Request $request, int $id)
    {
        $patient = Patient::findOrFail($id);
        $validated = $request->validate([
            'type' => 'required|string|in:' . implode(',', array_keys(ClinicalNote::TYPES)),
            'content' => 'required|string',
            'study_id' => 'nullable|exists:studies,id',
            // Si viene note_id se trata de EDITAR esa nota (versiona si está finalizada).
            'note_id' => 'nullable|exists:clinical_notes,id',
        ]);

        DB::transaction(function () use ($patient, $validated, $request) {
            if (! empty($validated['note_id'])) {
                $existing = ClinicalNote::where('id', $validated['note_id'])
                    ->where('patient_id', $patient->id)
                    ->firstOrFail();

                if ($existing->finalized_at) {
                    // NOM-004: finalizada = inmutable → nueva versión en el mismo grupo.
                    $existing->update(['is_current' => null]);
                    $patient->clinicalNotes()->create([
                        'study_id' => $existing->study_id,
                        'user_id' => Auth::id(),
                        'type' => $existing->type,
                        'content' => $validated['content'],
                        'note_group' => $existing->note_group,
                        'is_current' => true,
                        'version' => $existing->version + 1,
                    ]);
                    $action = 'NOTE_NEW_VERSION';
                } else {
                    // Borrador: se edita en sitio.
                    $existing->update(['content' => $validated['content'], 'user_id' => Auth::id()]);
                    $action = 'NOTE_UPDATE_DRAFT';
                }
            } else {
                $patient->clinicalNotes()->create([
                    'study_id' => $validated['study_id'] ?? null,
                    'user_id' => Auth::id(),
                    'type' => $validated['type'],
                    'content' => $validated['content'],
                    'note_group' => (string) Str::uuid(),
                    'is_current' => true,
                    'version' => 1,
                ]);
                $action = 'NOTE_CREATE';
            }

            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => $action,
                'patient_id' => $patient->id,
                'description' => "Nota clínica ({$validated['type']}) del paciente #{$patient->id}",
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
        });

        return redirect()->back()->with('success', 'Nota guardada.');
    }

    public function finalizeNote(Request $request, int $noteId)
    {
        $note = ClinicalNote::findOrFail($noteId);

        if ($note->finalized_at) {
            return redirect()->back()->withErrors(['error' => 'La nota ya está finalizada.']);
        }

        $note->update(['finalized_at' => Carbon::now(), 'approved_by' => Auth::id()]);

        // Sello criptográfico de la nota finalizada.
        app(\App\Services\DocumentSealService::class)->seal($note, $note->only([
            'patient_id', 'study_id', 'user_id', 'type', 'content', 'version', 'approved_by',
        ]));

        AuditLog::create([
            'user_id' => Auth::id(),
            'action' => 'NOTE_FINALIZE',
            'patient_id' => $note->patient_id,
            'description' => "Nota clínica #{$note->id} finalizada (inmutable NOM-004)",
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return redirect()->back()->with('success', 'Nota finalizada: ahora es inmutable; correcciones crearán una nueva versión.');
    }

    // ── Adjuntos de laboratorio e imagen ─────────────────────────────────────

    public function storeFile(Request $request, int $id)
    {
        $patient = Patient::findOrFail($id);
        $validated = $request->validate([
            'kind' => 'required|string|in:' . implode(',', array_keys(ClinicalFile::KINDS)),
            'title' => 'required|string|max:255',
            'study_id' => 'nullable|exists:studies,id',
            // Adjuntos de laboratorio: PDF/imágenes; 25 MB máx.
            // (LIS: no se ingieren estudios DICOM.)
            'file' => 'required|file|max:25600|mimes:pdf,jpg,jpeg,png,webp',
        ]);

        $disk = config('filesystems.uploads_disk');
        $path = $request->file('file')->store("expedientes/{$patient->id}", $disk);

        $file = $patient->clinicalFiles()->create([
            'study_id' => $validated['study_id'] ?? null,
            'uploaded_by' => Auth::id(),
            'kind' => $validated['kind'],
            'title' => $validated['title'],
            'file_path' => $path,
            // Tipo detectado en el servidor, no el que declara el navegador: es el Content-Type con el
            // que después se sirve el adjunto (revisión 2026-11-23).
            'mime' => $request->file('file')->getMimeType() ?: 'application/octet-stream',
            'size' => $request->file('file')->getSize(),
        ]);

        AuditLog::create([
            'user_id' => Auth::id(),
            'action' => 'CLINICAL_FILE_UPLOAD',
            'patient_id' => $patient->id,
            'description' => "Adjunto '{$file->title}' ({$file->kind}) subido al expediente #{$patient->id}",
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return redirect()->back()->with('success', 'Archivo adjuntado al expediente.');
    }

    /** Descarga/visualización autenticada del adjunto, con bitácora de acceso PHI. */
    public function downloadFile(Request $request, int $fileId)
    {
        $file = ClinicalFile::findOrFail($fileId);

        AuditLog::create([
            'user_id' => Auth::id(),
            'action' => 'CLINICAL_FILE_VIEW',
            'patient_id' => $file->patient_id,
            'description' => "Adjunto '{$file->title}' consultado (expediente #{$file->patient_id})",
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        $disk = Storage::disk(config('filesystems.uploads_disk'));

        return response()->streamDownload(
            fn () => print($disk->get($file->file_path)),
            basename($file->file_path),
            ['Content-Type' => $file->mime ?? 'application/octet-stream'],
        );
    }
}
