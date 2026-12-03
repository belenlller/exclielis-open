<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\LegalDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class LegalDocumentController extends Controller
{
    /**
     * Display the legal documents editor.
     */
    public function index(): Response
    {
        // Default documents to ensure database has the required files
        $defaults = [
            [
                'code' => 'privacy_notice',
                'title' => 'Aviso de Privacidad',
                'content' => 'Texto de ejemplo: cada instalación debe sustituirlo por su propio aviso de privacidad, revisado por su asesor legal. ' . config('branding.name') . ' está comprometido con salvaguardar la privacidad de la información clínica y de filiación de los pacientes. Los datos recopilados serán exclusivamente para fines de diagnóstico médico, integración del expediente clínico e informes internos para control de sucursal.',
            ],
            [
                'code' => 'terms_conditions',
                'title' => 'Términos y Condiciones',
                'content' => 'Los servicios clínicos brindados en ' . config('branding.name') . ' están sujetos a las políticas vigentes de cobro y de programación de citas. Las citas programadas deben respetarse con puntualidad, y las cancelaciones deben realizarse con al menos 24 horas de anticipación. Los resultados clínicos se entregarán exclusivamente al paciente o su médico tratante autorizado previa validación del token de acceso clínico seguro.',
            ],
            [
                'code' => 'liability_release',
                'title' => 'Liberación de Responsabilidad',
                'content' => 'Texto de ejemplo: cada instalación debe sustituirlo por el suyo, revisado por su asesor legal. El paciente, o su tutor legal, declara que recibió y siguió las indicaciones de preparación para los estudios solicitados (por ejemplo, ayuno u horario de la toma de muestra) y que informó al personal, con veracidad, sobre los medicamentos que toma y cualquier condición que pueda influir en la toma de muestra o en los resultados. Acepta las molestias habituales de la toma de muestra, como dolor leve o un moretón en el sitio de punción, y entiende que su médico debe interpretar los resultados junto con su valoración clínica.',
            ]
        ];

        foreach ($defaults as $def) {
            LegalDocument::firstOrCreate(
                ['code' => $def['code']],
                [
                    'title' => $def['title'],
                    'content' => $def['content'],
                    'version' => 1,
                    'active' => true,
                ]
            );
        }

        $documents = LegalDocument::orderBy('title')->get();

        return Inertia::render('LegalDocuments', [
            'documents' => $documents,
            'successMessage' => session('success'),
        ]);
    }

    /**
     * Update an existing legal document.
     */
    public function update(Request $request, $id)
    {
        $validated = $request->validate([
            'content' => 'required|string',
            'title' => 'required|string|max:255',
            'active' => 'boolean',
        ]);

        $doc = LegalDocument::findOrFail($id);

        // Track changes and versioning
        $oldContent = $doc->content;
        $doc->title = $validated['title'];
        $doc->content = $validated['content'];
        $doc->active = $validated['active'] ?? true;

        if ($oldContent !== $doc->content) {
            $doc->version += 1; // Auto-increment clinical version auditing
        }

        $doc->save();

        AuditLog::create([
            'user_id' => Auth::id(),
            'action' => 'LEGAL_DOCUMENT_UPDATE',
            'description' => "Se actualizó el documento legal: {$doc->title} a la versión v{$doc->version}",
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return redirect()->back()->with('success', 'Documento legal guardado correctamente.');
    }
}
