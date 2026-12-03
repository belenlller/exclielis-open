# Avisos de terceros

Exclie LIS se distribuye bajo la licencia AGPL-3.0 (archivo `LICENSE`). Este repositorio no trae versionados
binarios, fuentes tipográficas ni bibliotecas de terceros; sí trae algunos datos y fragmentos que no son del
proyecto, y cada uno conserva su propia licencia, que se resume aquí. Lo que se baja con `composer install` y
`npm ci` no está versionado: su lista completa, con la licencia que declara cada paquete, está en
`sbom/exclie-lis.cdx.json` (CycloneDX).

## 1. Datos de catálogos

### LOINC

`database/seeders/AnalyteReferenceSeeder.php` asigna a 15 analitos de la demostración su código LOINC (solo el
código, sin los nombres ni otros campos de la tabla LOINC).

This material contains content from LOINC (<https://loinc.org>). LOINC is copyright Regenstrief Institute, Inc. and
the Logical Observation Identifiers Names and Codes (LOINC) Committee and is available at no cost under the license
at <https://loinc.org/license>. LOINC® is a registered United States trademark of Regenstrief Institute, Inc.

Quien amplíe el catálogo con más contenido de LOINC debe revisar las condiciones de esa licencia.

### UCUM

Las unidades de los analitos se escriben en la notación del Unified Code for Units of Measure (UCUM), de Regenstrief
Institute, Inc. (<https://ucum.org>). El repositorio no incluye las tablas de UCUM, solo unidades escritas en esa
notación.

### CIE-10

`database/seeders/CieCodeSeeder.php` siembra 20 códigos de la Clasificación Internacional de Enfermedades, 10.ª
revisión, con su título en español, como motivos de solicitud de estudios. La CIE-10 es de la Organización Mundial de
la Salud (en español la publica la Organización Panamericana de la Salud). Quien cargue el catálogo completo debe
revisar las condiciones de la edición que use.

### Rangos de referencia

Los rangos de referencia de `AnalyteReferenceSeeder.php` son valores poblacionales representativos, para que la
demostración marque resultados fuera de rango. No son un conjunto validado: cada laboratorio carga los suyos.

## 2. Código derivado de proyectos con licencia MIT

- **Esqueleto de Laravel** (`laravel/laravel`, MIT): la estructura base de la
  aplicación (`artisan`, `bootstrap/`, `public/index.php`, buena parte de `config/`) y la vista por omisión
  `resources/views/welcome.blade.php`, que trae incrustada una hoja de estilos compilada de Tailwind CSS v4.0.7 (MIT).
- **Componentes de interfaz** (`resources/js/Components/ui/` y `resources/js/lib/utils.js`): siguen el patrón de
  shadcn-vue (MIT, <https://github.com/unovue/shadcn-vue>), adaptados al sistema de diseño del proyecto.

Texto de la licencia MIT: <https://opensource.org/license/mit>.

## 3. Dependencias que se instalan aparte

Se bajan con Composer y npm y no están versionadas. Algunas tienen licencias que piden algo al redistribuir:

- LGPL: `dompdf/dompdf` (LGPL-2.1-only), `dompdf/php-font-lib` (LGPL-2.1-or-later) y `dompdf/php-svg-lib`
  (LGPL-3.0-or-later), con las que se generan los PDF.
- MPL-2.0: `lightningcss` y sus binarios por plataforma (los usa el compilador del frontend).
- OFL-1.1: las fuentes Geist (`@fontsource/geist-sans`, `@fontsource/geist-mono`) que empaqueta el frontend.
- `nette/schema` y `nette/utils`, con licencia a elegir entre BSD-3-Clause, GPL-2.0 y GPL-3.0.

La licencia de cada paquete es la que declara su archivo de bloqueo (`composer.lock`, `package-lock.json`).

## 4. Servicios externos opcionales

- **Gemini** (Google): la captura de datos del paciente por foto llama a su API con la llave de cada instalación.
- **Stripe**: la recarga de créditos de IA con tarjeta usa su API con las llaves de cada instalación.
- **Meilisearch**: motor de búsqueda opcional, instalado aparte.

Usarlos queda sujeto a los términos de cada proveedor.
