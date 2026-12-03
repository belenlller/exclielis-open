# Exclie LIS

Exclie LIS es un sistema de información de laboratorio clínico: recepción de órdenes, agenda, lista de trabajo,
cobro y caja, captura de resultados por analito con rangos de referencia, validación, informe en PDF con QR y entrega
al paciente por un portal web. Está hecho con Laravel, Vue e Inertia, y la interfaz está en español de México. Es de
marca blanca: el nombre, los datos de contacto y el membrete de cada laboratorio son configuración.

> **Aviso clínico.** Exclie LIS es una herramienta de apoyo administrativo y documental. No sustituye el juicio de los
> profesionales del laboratorio ni del médico tratante. Los rangos de referencia que trae la demostración son
> valores representativos para probar el sistema, no un conjunto validado: cada laboratorio carga y valida los suyos.
> Quien instale el sistema responde de su validación, de su configuración y del cumplimiento de la normativa que le
> aplique.

## Qué trae

- **Recepción y agenda:** pacientes, alta rápida desde la cita, agenda por sucursal con bloqueos, lista de trabajo
  con estados del estudio y entrega de resultados.
- **Cobro:** punto de venta con IVA calculado en el servidor, descuentos, formas de pago, folio de nota de venta,
  convenios con su lista de precios y honorarios definidos como datos.
- **Resultados:** catálogo de analitos con código LOINC y unidad UCUM, rangos de referencia por sexo y edad, bandera
  de fuera de rango calculada, captura por analito con versiones (corregir crea una versión nueva; la anterior no se
  edita) e informe en PDF con QR.
- **Portal del paciente:** enlace opaco de un solo uso y con vencimiento, enviado por correo; descarga del PDF.
- **Expediente:** alergias, antecedentes, notas clínicas con versiones y autoguardado, adjuntos.
- **Administración:** finanzas (ingresos, egresos, cuentas), inventario de reactivos e insumos por almacén con
  consumo por estudio, reportes, documentos legales editables y páginas de promoción.
- **Seguridad:** permisos por rol, bitácora de solo agregar que sobrevive al borrado de un paciente, cabeceras de
  seguridad y respuestas del portal sin caché.
- **Apoyo con IA (opcional):** captura de los datos del paciente a partir de la foto de una identificación. Ver
  «Inteligencia artificial».

## Requisitos

- macOS o Linux. Las pruebas de este repositorio se corren en macOS con herramientas nativas (Homebrew).
- PHP 8.4 o posterior (se desarrolla con 8.5) con las extensiones `ctype`, `dom`, `fileinfo`, `iconv`, `mbstring`,
  `openssl`, `pdo_sqlite`, `tokenizer` y `xml`; `pdo_mysql` para MySQL o MariaDB.
- Composer 2.
- Node.js 20.19 o 22.12 en adelante, y npm.
- SQLite para desarrollo; MySQL 8 o MariaDB para un servidor.
- Opcionales: Meilisearch (búsqueda), una llave de Gemini (captura por foto) y una cuenta de Stripe (recarga de
  créditos de IA con tarjeta).

## Instalación desde cero con datos de demostración

Todo lo que siembra la demostración es ficticio: pacientes, médicos, sucursales, convenios y precios.

```bash
git clone <url-del-repositorio> exclie-lis
cd exclie-lis
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed      # esquema y base de demostración
npm ci
npm run build                   # o `npm run dev` mientras se programa
php artisan serve               # http://127.0.0.1:8000
```

### Cuentas de demostración

`database/seeders/DatabaseSeeder.php` y `DemoUsersSeeder.php` crean una cuenta por perfil, todas con la contraseña
`password`:

| Perfil | Cuenta |
|---|---|
| Administración | `admin@lis.test` |
| Administrativo | `recep@lis.test` |
| Recepción | `recepcion@lis.test` |
| Médico validador | `validador@lis.test` |
| Técnico | `tecnico@lis.test` |
| Capturista | `captura@lis.test` |

Con `npm run dev` la pantalla de inicio muestra además un botón de acceso rápido por perfil. Con `npm run build` esos
botones no se compilan. Antes de cargar datos reales, borra o cambia estas cuentas.

### Pruebas

```bash
npm run build                                                      # primero: algunas pruebas leen el manifiesto de Vite
php -d opcache.enable_cli=0 -d memory_limit=1G vendor/bin/phpunit --no-progress
```

La suite corre en SQLite en memoria y no toca la base de `database/database.sqlite`. Se apaga opcache en la línea de
comandos porque el JIT de algunas instalaciones de PHP provoca fallas falsas.

`tests/Feature/NoClientTracesTest.php` revisa que no se cuele el nombre de un cliente o de una persona en el
repositorio. Guarda huellas SHA-256, no los nombres; para agregar uno, `php tools/rastros/huella.php completo "Nombre"`.

## Configurar la marca

Ningún nombre de laboratorio se escribe a mano en el código: los membretes de los PDF, los correos y las pantallas
leen `config/branding.php`, que toma sus valores del `.env`.

| Variable | Qué cambia |
|---|---|
| `APP_NAME` | Nombre del sistema; es el nombre del laboratorio si no se define `BRANDING_NAME` |
| `BRANDING_NAME`, `BRANDING_TAGLINE` | Nombre del laboratorio y giro bajo el nombre |
| `BRANDING_ADDRESS`, `BRANDING_WEBSITE` | Datos de contacto del membrete (vacíos no se imprimen) |
| `BRANDING_SIGNATURE_TITLE` | Cargo bajo la firma del informe |
| `APP_TIMEZONE` | Zona horaria del laboratorio (por omisión `America/Chihuahua`) |

Los textos legales (aviso de privacidad, términos, liberación de responsabilidad) traen un ejemplo y se editan en la
pantalla «Documentos legales». El aviso de privacidad de ejemplo no sirve tal cual: cada laboratorio pone el suyo,
revisado por su asesor legal.

## Inteligencia artificial

La única función de IA activa es la captura de datos del paciente desde la foto de una identificación: devuelve un
borrador que recepción revisa y confirma; no crea al paciente por sí sola. Usa Gemini por su API y cobra de un
monedero de créditos por instalación que el administrador recarga a mano o con Stripe. Sin `GEMINI_API_KEY` el botón
de captura por foto responde con un error y el alta se hace a mano. Cada instalación usa su propia llave, que va solo
en su `.env`. El código está en `app/Domain/Ai/`.

## Seguridad

- Un servidor debe correr con `APP_ENV=production` y `APP_DEBUG=false`.
- Las llaves y contraseñas van solo en `.env`, que no se versiona.
- Si encuentras una vulnerabilidad, no abras un reporte público: usa el reporte privado de vulnerabilidades del
  repositorio o escribe al titular para coordinar la corrección. No uses datos reales de pacientes en reportes ni
  pruebas.

## Licencia

Copyright (C) 2026 Gustavo Alberto Morales Fierro

Este programa es software libre: puedes redistribuirlo y modificarlo bajo los términos de la Licencia Pública General
Affero de GNU, versión 3, publicada por la Free Software Foundation. El texto completo está en `LICENSE`. Si ofreces
el sistema a usuarios a través de una red, la licencia te obliga a ofrecerles también el código fuente de tu versión.

Para usarlo en condiciones distintas a las de la AGPL-3.0 existe una licencia comercial aparte; pídela al titular.

El código y los datos de terceros que vienen en el repositorio conservan su propia licencia: ver
`THIRD-PARTY-NOTICES.md`. La lista de dependencias está en `sbom/exclie-lis.cdx.json`.

---

## English summary

Exclie LIS is a clinical laboratory information system built with Laravel, Vue and Inertia. It covers patient
intake, scheduling, worklist, point of sale with server-side tax calculation, per-analyte result entry with LOINC
codes, UCUM units and age and sex reference ranges, versioned results, PDF reports with QR codes, and a patient
portal with single-use, expiring links. It is white-label: each laboratory's name and letterhead are configuration.
The user interface is in Mexican Spanish.

**Clinical notice.** Exclie LIS is a support tool. The demo reference ranges are representative values for testing,
not a validated set; each laboratory must load and validate its own. The only AI feature drafts patient data from a
photo of an ID card, and staff must review and confirm it.

**Quick start:** `composer install`, `cp .env.example .env`, `php artisan key:generate`,
`touch database/database.sqlite`, `php artisan migrate --seed`, `npm ci`, `npm run build`, `php artisan serve`. All
seeded data is fictitious; demo accounts use the password `password`. Run production servers with
`APP_ENV=production` and `APP_DEBUG=false`.

**License.** Licensed under the GNU Affero General Public License, version 3 only (`LICENSE`). A separate commercial
license is available from the copyright holder. Third-party components keep their own licenses
(`THIRD-PARTY-NOTICES.md`).

Copyright (C) 2026 Gustavo Alberto Morales Fierro
