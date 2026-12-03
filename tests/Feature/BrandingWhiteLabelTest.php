<?php

namespace Tests\Feature;

use Tests\Support\ClientTraces;
use Tests\TestCase;

/**
 * Contrato white-label: la identidad de marca vive como
 * CONFIGURACIÓN (config/branding.php ← env), nunca hardcodeada en las vistas.
 * Un informe de resultados o una nota de venta NO puede llevar el nombre de
 * ningún cliente escrito en el código.
 *
 * Los blades heredados de imagen (interpretation-pdf/payment-receipt) traían el
 * cliente fijo; este candado impide que vuelva. Los nombres prohibidos no se
 * escriben aquí: se buscan por huella (Tests\Support\ClientTraces).
 */
class BrandingWhiteLabelTest extends TestCase
{
    private const BLADES_DOCUMENTO = [
        'interpretation-pdf.blade.php',
        'payment-receipt.blade.php',
    ];

    /**
     * Superficies de correo/notificación al paciente que también son marca:
     * membretes de email, asuntos de Mailable y notificación de reset. Rutas
     * relativas a base_path(). Deben leer config('branding.name'), nunca el
     * cliente fijo (barrido white-label).
     */
    private const SUPERFICIES_CORREO = [
        'resources/views/emails/interpretation-result.blade.php',
        'resources/views/emails/portal-access-link.blade.php',
        'resources/views/app.blade.php',
        'app/Mail/InterpretationResultMail.php',
        'app/Mail/PortalAccessLinkMail.php',
        'app/Notifications/ResetPasswordNotification.php',
    ];

    /**
     * Superficies Vue (chrome de la app: auth, portal del paciente, shell del staff y
     * header público) que pintan la marca. Deben leerla del shared prop de Inertia
     * `branding` (config/branding.php), nunca hardcodear al cliente. Rutas relativas a
     * base_path(). Barrido white-label del frontend.
     */
    private const SUPERFICIES_VUE = [
        'resources/js/Components/AuthBrandPanel.vue',
        'resources/js/Pages/Auth/Login.vue',
        'resources/js/Pages/Auth/ForgotPassword.vue',
        'resources/js/Pages/Auth/ResetPassword.vue',
        'resources/js/Pages/ResultPortal.vue',
        'resources/js/Pages/ResultPortalDashboard.vue',
        'resources/js/Pages/MarketingPublic.vue',
        'resources/js/Layouts/AppLayout.vue',
    ];

    /**
     * Superficies Vue que ARMAN mensajes de SALIDA al paciente (WhatsApp): la
     * entrega del magic-link de resultados y la promoción. Eran las fugas
     * centrales: el encabezado/firma del mensaje traía el nombre
     * del cliente fijo en el código. Ya se cablearon al shared prop `branding`;
     * este candado impide la regresión. Rutas relativas a base_path().
     */
    private const SUPERFICIES_WHATSAPP_PACIENTE = [
        'resources/js/Pages/Interpretations.vue',
        'resources/js/Pages/Marketing.vue',
    ];

    /**
     * Superficies del PORTAL que el paciente ve tras el magic-link.
     * El white-label no es solo el nombre del cliente: en un LIS,
     * decirle al paciente que consulta «estudios de imagenología» es una fuga de
     * DOMINIO heredada del RIS/PACS de origen. La corrección `3209614` cambió el
     * portal a «estudios de laboratorio» pero aterrizó SIN candado; este test
     * impide la regresión silenciosa.
     * Rutas relativas a base_path().
     */
    private const SUPERFICIES_PORTAL_PACIENTE = [
        'resources/js/Pages/ResultPortal.vue',
        'resources/js/Pages/ResultPortalDashboard.vue',
    ];

    /**
     * Superficies del CHROME del STAFF que heredaron terminología de imagen
     * (RIS/PACS de origen) en TEXTO visible: la tarjeta del módulo de
     * interpretaciones del dashboard («Texto de radiología») y los rótulos del
     * reporte de productividad («Productividad por radiólogo»). En un LIS es una
     * fuga de DOMINIO —el rol médico ya es «Médico Patólogo Clínico»—,
     * misma clase que AuthBrandPanel/portal ya corregidos. Este candado impide la
     * regresión silenciosa. Rutas relativas a base_path().
     *
     * Incluye Login.vue: su botón de credencial demo del rol MEDICO decía
     * «Radiólogo» (texto acentuado, terminología de imagen) y apuntaba a una
     * cuenta MUERTA heredada del RIS de origen (nunca sembrada). Ya lee el
     * rótulo neutro «Médico» sobre la cuenta demo `validador@lis.test`; el
     * email es identificador ASCII, fuera del criterio.
     *
     * Incluye LegalDocumentController.php: sus textos legales por omisión (los que el
     * laboratorio publica o hace firmar al paciente) hablaban de contraste y de «médico
     * radiólogo»; ahora son de laboratorio clínico.
     */
    private const SUPERFICIES_STAFF_DOMINIO = [
        'resources/js/Pages/Dashboard.vue',
        'resources/js/Pages/Reports.vue',
        'resources/js/Pages/Auth/Login.vue',
        'app/Http/Controllers/LegalDocumentController.php',
    ];

    /**
     * Terminología de dominio de imagen (RIS/PACS) que NO debe aparecer en texto
     * de cara al paciente de un laboratorio clínico. Se usan las formas acentuadas
     * en español (texto de usuario) para no chocar con identificadores de código
     * en inglés legítimos (p. ej. `radiologist_id`), que son ASCII sin acento y
     * quedan fuera del criterio white-label.
     */
    private const TERMINOLOGIA_IMAGEN_PROHIBIDA = [
        'imagenolog',   // imagenología / imagenológico (sin acento: sin colisión en inglés)
        'radiología',
        'radiológic',   // radiológico / radiológica
        'radiólogo',
    ];

    /**
     * Superficies del STAFF cuyos PLACEHOLDERS ejemplificaban qué buscar/promocionar
     * con **modalidades de imagen** (RIS/PACS de origen) — «buscar estudios (ej.
     * tomografía)», «Promoción de primavera en resonancias»— en un sistema de
     * LABORATORIO. Es fuga de DOMINIO (no de nombre de cliente): un LIS no ofrece
     * tomografías ni resonancias; sus estudios son analitos (biometría hemática,
     * química sanguínea…). Ya se corrigieron a ejemplos de laboratorio; este candado
     * impide la regresión. Rutas relativas a base_path().
     */
    private const SUPERFICIES_STAFF_BUSQUEDA = [
        'resources/js/Pages/Agenda.vue',
        'resources/js/Pages/Worklist.vue',
        'resources/js/Pages/Marketing.vue',
    ];

    /**
     * Nombres de MODALIDAD de imagen (RIS/PACS) que NO son estudios de un LIS y no
     * deben aparecer como ejemplo en texto de usuario. Formas acentuadas en español
     * (texto de UI); no colisionan con identificadores de código en inglés.
     */
    private const MODALIDAD_IMAGEN_PROHIBIDA = [
        'tomografía',
        'resonancia',
        'radiografía',
        'ultrasonido',
        'mastografía',
        'mamografía',
        'densitometría',
    ];

    public function test_config_branding_resuelve_con_fallback_neutro(): void
    {
        // Sin BRANDING_NAME en el entorno, el nombre cae a APP_NAME (fuente única).
        $this->assertSame(config('app.name'), config('branding.name'));

        // El giro y contacto tienen fallbacks NEUTROS, sin cliente.
        $this->assertSame('Laboratorio Clínico', config('branding.tagline'));
        $this->assertIsString(config('branding.address'));
        $this->assertIsString(config('branding.website'));

        // El giro por defecto no debe traer terminología de imagen (RIS/PACS heredado).
        $this->assertStringNotContainsStringIgnoringCase(
            'radiolog',
            (string) config('branding.tagline'),
        );

        // El cargo bajo la firma del informe tiene fallback NEUTRO y overridable,
        // sin terminología de imagen heredada (era «Médico Especialista en
        // Radiología e Imagen» fijo en interpretation-pdf).
        $this->assertIsString(config('branding.signature_title'));
        $this->assertNotEmpty(config('branding.signature_title'));
        $this->assertStringNotContainsStringIgnoringCase(
            'radiolog',
            (string) config('branding.signature_title'),
        );
    }

    public function test_blade_interpretacion_no_hardcodea_terminologia_de_imagen_en_la_firma(): void
    {
        $ruta = resource_path('views/interpretation-pdf.blade.php');
        $this->assertFileExists($ruta);
        $contenido = file_get_contents($ruta);

        // Terminología de imagen (RIS/PACS heredado) que NO debe quedar
        // fija en la firma de un informe de un LIS white-label; el cargo del
        // firmante se lee de config/branding.php (overridable por instancia).
        $this->assertStringNotContainsStringIgnoringCase(
            'Especialista en Radiología',
            $contenido,
            'La firma del interpretation-pdf no debe hardcodear el cargo de imagen; usa config(branding.signature_title).'
        );
        $this->assertStringContainsString(
            "config('branding.signature_title')",
            $contenido,
            'El cargo bajo la firma debe leerse de config/branding.php (fuente única white-label).'
        );
    }

    public function test_blades_de_documento_no_hardcodean_cliente_y_leen_branding(): void
    {
        $dir = resource_path('views');

        foreach (self::BLADES_DOCUMENTO as $blade) {
            $ruta = $dir.DIRECTORY_SEPARATOR.$blade;
            $this->assertFileExists($ruta);
            $contenido = file_get_contents($ruta);

            $this->assertSame(
                [],
                ClientTraces::find($contenido),
                "El blade {$blade} no debe hardcodear el nombre de un cliente (white-label)."
            );

            $this->assertStringContainsString(
                "config('branding.name')",
                $contenido,
                "El blade $blade debe leer la marca desde config/branding.php."
            );
        }
    }

    public function test_superficies_de_correo_no_hardcodean_cliente_y_leen_branding(): void
    {
        foreach (self::SUPERFICIES_CORREO as $relativa) {
            $ruta = base_path($relativa);
            $this->assertFileExists($ruta);
            $contenido = file_get_contents($ruta);

            $this->assertSame(
                [],
                ClientTraces::find($contenido),
                "«{$relativa}» no debe hardcodear el nombre de un cliente (white-label)."
            );

            $this->assertStringContainsString(
                "config('branding.name')",
                $contenido,
                "«{$relativa}» debe leer la marca desde config/branding.php."
            );
        }
    }

    public function test_middleware_inertia_comparte_branding_como_shared_prop(): void
    {
        $ruta = base_path('app/Http/Middleware/HandleInertiaRequests.php');
        $this->assertFileExists($ruta);
        $contenido = file_get_contents($ruta);

        // El frontend recibe la marca por shared prop, no la hardcodea cada vista.
        $this->assertStringContainsString(
            "'branding' =>",
            $contenido,
            'HandleInertiaRequests debe compartir el prop «branding» con el frontend Inertia.'
        );
        $this->assertStringContainsString(
            "config('branding.name')",
            $contenido,
            'El prop «branding» debe leer la marca desde config/branding.php (fuente única).'
        );
    }

    public function test_superficies_vue_no_hardcodean_cliente_y_leen_branding(): void
    {
        foreach (self::SUPERFICIES_VUE as $relativa) {
            $ruta = base_path($relativa);
            $this->assertFileExists($ruta);
            $contenido = file_get_contents($ruta);

            $this->assertSame(
                [],
                ClientTraces::find($contenido),
                "«{$relativa}» no debe hardcodear el nombre de un cliente (white-label)."
            );

            // Debe leer la marca del shared prop de Inertia (page.props.branding).
            $this->assertStringContainsString(
                'props.branding',
                $contenido,
                "«{$relativa}» debe leer la marca del shared prop «branding» de Inertia."
            );
        }
    }

    public function test_mensajes_whatsapp_al_paciente_no_hardcodean_cliente_y_leen_branding(): void
    {
        foreach (self::SUPERFICIES_WHATSAPP_PACIENTE as $relativa) {
            $ruta = base_path($relativa);
            $this->assertFileExists($ruta);
            $contenido = file_get_contents($ruta);

            $this->assertSame(
                [],
                ClientTraces::find($contenido),
                "«{$relativa}» arma un mensaje al paciente: no debe hardcodear el nombre de un cliente (white-label)."
            );

            // El nombre de marca del mensaje se resuelve del shared prop de Inertia
            // (config/branding.php), nunca fijo al cliente.
            $this->assertStringContainsString(
                'props.branding',
                $contenido,
                "«{$relativa}» debe leer la marca del shared prop «branding» de Inertia (mensaje de salida al paciente)."
            );
        }
    }

    public function test_portal_del_paciente_no_reintroduce_terminologia_de_imagen_de_dominio(): void
    {
        foreach (self::SUPERFICIES_PORTAL_PACIENTE as $relativa) {
            $ruta = base_path($relativa);
            $this->assertFileExists($ruta);
            $contenido = file_get_contents($ruta);

            foreach (self::TERMINOLOGIA_IMAGEN_PROHIBIDA as $termino) {
                $this->assertStringNotContainsStringIgnoringCase(
                    $termino,
                    $contenido,
                    "«{$relativa}» es superficie del portal del paciente en un LIS: no debe reintroducir "
                    ."terminología de imagen «{$termino}» (fuga de dominio RIS/PACS)."
                );
            }
        }
    }

    public function test_chrome_del_staff_no_hardcodea_terminologia_de_imagen_de_dominio(): void
    {
        foreach (self::SUPERFICIES_STAFF_DOMINIO as $relativa) {
            $ruta = base_path($relativa);
            $this->assertFileExists($ruta);
            $contenido = file_get_contents($ruta);

            foreach (self::TERMINOLOGIA_IMAGEN_PROHIBIDA as $termino) {
                $this->assertStringNotContainsStringIgnoringCase(
                    $termino,
                    $contenido,
                    "«{$relativa}» es chrome del staff de un LIS: no debe reintroducir "
                    ."terminología de imagen «{$termino}» (fuga de dominio RIS/PACS). "
                    ."El identificador de código `radiologists` (ASCII sin acento) queda fuera."
                );
            }
        }
    }

    public function test_placeholders_de_busqueda_del_staff_no_ejemplifican_con_estudios_de_imagen(): void
    {
        foreach (self::SUPERFICIES_STAFF_BUSQUEDA as $relativa) {
            $ruta = base_path($relativa);
            $this->assertFileExists($ruta);
            $contenido = file_get_contents($ruta);

            foreach (self::MODALIDAD_IMAGEN_PROHIBIDA as $modalidad) {
                $this->assertStringNotContainsStringIgnoringCase(
                    $modalidad,
                    $contenido,
                    "«{$relativa}» es superficie de un LIS: sus placeholders no deben ejemplificar "
                    ."estudios con la modalidad de imagen «{$modalidad}» (fuga de dominio RIS/PACS). "
                    ."Un laboratorio busca/promociona analitos (biometría hemática, química sanguínea…)."
                );
            }
        }
    }
}
