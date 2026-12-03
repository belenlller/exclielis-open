<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Identidad de marca (white-label)
    |--------------------------------------------------------------------------
    |
    | La identidad del laboratorio (nombre, giro, contacto) vive como
    | CONFIGURACIÓN, nunca hardcodeada en las vistas. Un informe de resultados
    | o una nota de venta NO puede llevar el nombre de ningún cliente escrito
    | en el código. Los membretes de los PDF/notas (interpretation-pdf,
    | payment-receipt, analyte-results-pdf) leen su marca desde aquí.
    |
    | Todos los valores se resuelven desde el entorno con fallbacks NEUTROS
    | (sin cliente). El desplegador fija BRANDING_* en su `.env` por instancia.
    |
    */

    // Nombre del laboratorio para el membrete de documentos.
    // Cae a APP_NAME si no se define uno específico de marca.
    'name' => env('BRANDING_NAME', env('APP_NAME', 'Laboratorio Clínico')),

    // Descriptor bajo el nombre (giro del establecimiento).
    'tagline' => env('BRANDING_TAGLINE', 'Laboratorio Clínico'),

    // Datos de contacto del membrete (vacíos = no se pintan).
    'address' => env('BRANDING_ADDRESS', ''),
    'website' => env('BRANDING_WEBSITE', ''),

    // Cargo/especialidad bajo la firma del médico responsable en el informe
    // (interpretation-pdf). Fallback NEUTRO, sin terminología de imagen
    // (RIS/PACS heredado): el desplegador fija BRANDING_SIGNATURE_TITLE por
    // instancia (p. ej. "Químico Clínico Responsable", "Médico Patólogo Clínico").
    'signature_title' => env('BRANDING_SIGNATURE_TITLE', 'Médico responsable del informe'),

];
