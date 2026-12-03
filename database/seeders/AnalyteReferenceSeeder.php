<?php

namespace Database\Seeders;

use App\Models\Analyte;
use App\Models\ReferenceRange;
use App\Models\StudyType;
use Illuminate\Database\Seeder;

/**
 * Poblado idempotente del catálogo de ANALITOS + sus
 * RANGOS DE REFERENCIA por edad/sexo, con vocabulario de interoperabilidad
 * LOINC/UCUM (NOM-024 / SIRES).
 *
 * Lleva el catálogo a datos: ya existían el
 * esquema (`analytes`, `reference_ranges`) y la lógica derivada (`ReferenceRange::
 * classify()`); este seeder da al catálogo un contenido clínico real mínimo para que
 * un resultado numérico pueda marcarse fuera de rango de forma DERIVADA, no
 * hardcodeada. NO es un import completo de LOINC — es la semilla curada, buscable y
 * ampliable después.
 *
 * Idempotente: `firstOrCreate` por (study_type, nombre del analito) y
 * por (analito, sexo, banda de edad completa: age_min_days + age_max_days). Correr el
 * seeder N veces no duplica filas.
 *
 * Los rangos son datos de REFERENCIA POBLACIONAL (no PHI). Los códigos LOINC son
 * códigos estándar reales; las unidades van en notación UCUM.
 *
 * Corte 4 — RANGOS PEDIÁTRICOS por banda de edad: la edad se guarda en DÍAS, así que
 * un mismo analito puede tener bandas [age_min_days, age_max_days] contiguas y sin
 * solaparse (neonato → lactante → infancia → escolar → adolescente → adulto). Con
 * esto un lactante con Hb 9.0 SÍ recibe bandera (baja para su banda), en vez de
 * quedar sin rango aplicable. Las bandas pediátricas terminan en `ADULT_MIN_DAYS - 1`
 * y la adulta arranca en `ADULT_MIN_DAYS`, de modo que cada edad cae en exactamente
 * una banda (ver test de no-solapamiento). Los analitos aún sin banda pediátrica
 * (p. ej. Glucosa) mantienen el comportamiento honesto: un menor no recibe bandera
 * con valores de adulto hasta que se cargue su rango.
 */
class AnalyteReferenceSeeder extends Seeder
{
    /** ≈18 años en días: límite inferior de los rangos de referencia de adulto. */
    private const ADULT_MIN_DAYS = 6570;

    // Bandas de edad pediátricas en DÍAS (contiguas, sin solape; cierran en
    // ADULT_MIN_DAYS - 1). Valores curados representativos, no un set certificado.
    private const NEONATE_MIN = 0;          // neonato: 0–30 días
    private const NEONATE_MAX = 30;
    private const INFANT_MIN = 31;          // lactante: 31 días – 1 año
    private const INFANT_MAX = 365;
    private const EARLY_CHILD_MIN = 366;    // 1–6 años
    private const EARLY_CHILD_MAX = 2190;
    private const SCHOOL_MIN = 2191;        // 6–12 años
    private const SCHOOL_MAX = 4380;
    private const ADOLESCENT_MIN = 4381;    // 12–18 años
    private const ADOLESCENT_MAX = self::ADULT_MIN_DAYS - 1;

    public function run(): void
    {
        // study_type (por nombre) => analitos, cada uno con sus rangos de referencia.
        // Cada rango: sex ('M'|'F'|'any'), low, high (null = lado abierto), 'age'
        // (= age_min_days) y opcional 'age_max' (= age_max_days; null = abierto arriba,
        // el caso adulto). Bandas pediátricas usan ambos extremos.
        $catalog = [
            'Biometría Hemática Completa' => [
                [
                    'name' => 'Hemoglobina', 'loinc' => '718-7', 'ucum' => 'g/dL', 'decimals' => 1,
                    'ranges' => [
                        // Adulto (sexo diferenciado tras la pubertad).
                        ['sex' => 'M', 'low' => 13.5, 'high' => 17.5, 'age' => self::ADULT_MIN_DAYS],
                        ['sex' => 'F', 'low' => 12.0, 'high' => 15.5, 'age' => self::ADULT_MIN_DAYS],
                        // Pediátricas (neutras: la Hb pre-puberal no se separa por sexo).
                        // Refleja el nadir fisiológico del lactante (~1–6 meses).
                        ['sex' => 'any', 'low' => 13.5, 'high' => 19.5, 'age' => self::NEONATE_MIN, 'age_max' => self::NEONATE_MAX],
                        ['sex' => 'any', 'low' => 10.0, 'high' => 14.0, 'age' => self::INFANT_MIN, 'age_max' => self::INFANT_MAX],
                        ['sex' => 'any', 'low' => 11.0, 'high' => 14.0, 'age' => self::EARLY_CHILD_MIN, 'age_max' => self::EARLY_CHILD_MAX],
                        ['sex' => 'any', 'low' => 11.5, 'high' => 15.5, 'age' => self::SCHOOL_MIN, 'age_max' => self::SCHOOL_MAX],
                        ['sex' => 'any', 'low' => 12.0, 'high' => 16.0, 'age' => self::ADOLESCENT_MIN, 'age_max' => self::ADOLESCENT_MAX],
                    ],
                ],
                [
                    'name' => 'Hematocrito', 'loinc' => '4544-3', 'ucum' => '%', 'decimals' => 1,
                    'ranges' => [
                        ['sex' => 'M', 'low' => 41.0, 'high' => 53.0, 'age' => self::ADULT_MIN_DAYS],
                        ['sex' => 'F', 'low' => 36.0, 'high' => 46.0, 'age' => self::ADULT_MIN_DAYS],
                    ],
                ],
                [
                    'name' => 'Leucocitos', 'loinc' => '6690-2', 'ucum' => '10*3/uL', 'decimals' => 1,
                    'ranges' => [
                        ['sex' => 'any', 'low' => 4.5, 'high' => 11.0, 'age' => self::ADULT_MIN_DAYS],
                        // Pediátricas: el conteo es alto al nacer y desciende con la edad.
                        ['sex' => 'any', 'low' => 9.0, 'high' => 30.0, 'age' => self::NEONATE_MIN, 'age_max' => self::NEONATE_MAX],
                        ['sex' => 'any', 'low' => 6.0, 'high' => 17.5, 'age' => self::INFANT_MIN, 'age_max' => self::INFANT_MAX],
                        ['sex' => 'any', 'low' => 5.0, 'high' => 15.5, 'age' => self::EARLY_CHILD_MIN, 'age_max' => self::EARLY_CHILD_MAX],
                        ['sex' => 'any', 'low' => 4.5, 'high' => 13.5, 'age' => self::SCHOOL_MIN, 'age_max' => self::SCHOOL_MAX],
                        ['sex' => 'any', 'low' => 4.5, 'high' => 13.0, 'age' => self::ADOLESCENT_MIN, 'age_max' => self::ADOLESCENT_MAX],
                    ],
                ],
                [
                    'name' => 'Plaquetas', 'loinc' => '777-3', 'ucum' => '10*3/uL', 'decimals' => 0,
                    'ranges' => [
                        ['sex' => 'any', 'low' => 150, 'high' => 450, 'age' => self::ADULT_MIN_DAYS],
                    ],
                ],
            ],
            'Glucosa en Ayuno' => [
                [
                    'name' => 'Glucosa en ayuno', 'loinc' => '1558-6', 'ucum' => 'mg/dL', 'decimals' => 0,
                    'ranges' => [
                        ['sex' => 'any', 'low' => 70, 'high' => 99, 'age' => self::ADULT_MIN_DAYS],
                    ],
                ],
            ],
            'Perfil de Lípidos' => [
                [
                    // Deseable < 200 mg/dL: sin cota inferior (low null), tope 200.
                    'name' => 'Colesterol total', 'loinc' => '2093-3', 'ucum' => 'mg/dL', 'decimals' => 0,
                    'ranges' => [
                        ['sex' => 'any', 'low' => null, 'high' => 200, 'age' => self::ADULT_MIN_DAYS],
                    ],
                ],
                [
                    // HDL: mientras más alto mejor → sin cota superior (high null); piso por sexo.
                    'name' => 'Colesterol HDL', 'loinc' => '2085-9', 'ucum' => 'mg/dL', 'decimals' => 0,
                    'ranges' => [
                        ['sex' => 'M', 'low' => 40, 'high' => null, 'age' => self::ADULT_MIN_DAYS],
                        ['sex' => 'F', 'low' => 50, 'high' => null, 'age' => self::ADULT_MIN_DAYS],
                    ],
                ],
                [
                    'name' => 'Colesterol LDL', 'loinc' => '2089-1', 'ucum' => 'mg/dL', 'decimals' => 0,
                    'ranges' => [
                        ['sex' => 'any', 'low' => null, 'high' => 100, 'age' => self::ADULT_MIN_DAYS],
                    ],
                ],
                [
                    'name' => 'Triglicéridos', 'loinc' => '2571-8', 'ucum' => 'mg/dL', 'decimals' => 0,
                    'ranges' => [
                        ['sex' => 'any', 'low' => null, 'high' => 150, 'age' => self::ADULT_MIN_DAYS],
                    ],
                ],
            ],
            'Pruebas de Función Hepática' => [
                [
                    'name' => 'Alanina aminotransferasa (ALT/TGP)', 'loinc' => '1742-6', 'ucum' => 'U/L', 'decimals' => 0,
                    'ranges' => [
                        ['sex' => 'M', 'low' => 7, 'high' => 55, 'age' => self::ADULT_MIN_DAYS],
                        ['sex' => 'F', 'low' => 7, 'high' => 45, 'age' => self::ADULT_MIN_DAYS],
                    ],
                ],
                [
                    'name' => 'Aspartato aminotransferasa (AST/TGO)', 'loinc' => '1920-8', 'ucum' => 'U/L', 'decimals' => 0,
                    'ranges' => [
                        ['sex' => 'any', 'low' => 8, 'high' => 48, 'age' => self::ADULT_MIN_DAYS],
                    ],
                ],
                [
                    'name' => 'Bilirrubina total', 'loinc' => '1975-2', 'ucum' => 'mg/dL', 'decimals' => 2,
                    'ranges' => [
                        ['sex' => 'any', 'low' => 0.1, 'high' => 1.2, 'age' => self::ADULT_MIN_DAYS],
                    ],
                ],
            ],
            'Perfil Tiroideo (TSH, T3, T4)' => [
                [
                    'name' => 'Hormona estimulante de tiroides (TSH)', 'loinc' => '3016-3', 'ucum' => 'mIU/L', 'decimals' => 2,
                    'ranges' => [
                        ['sex' => 'any', 'low' => 0.4, 'high' => 4.0, 'age' => self::ADULT_MIN_DAYS],
                    ],
                ],
                [
                    'name' => 'Tiroxina libre (T4 libre)', 'loinc' => '3024-7', 'ucum' => 'ng/dL', 'decimals' => 2,
                    'ranges' => [
                        ['sex' => 'any', 'low' => 0.8, 'high' => 1.8, 'age' => self::ADULT_MIN_DAYS],
                    ],
                ],
                [
                    'name' => 'Triyodotironina total (T3 total)', 'loinc' => '3053-6', 'ucum' => 'ng/dL', 'decimals' => 0,
                    'ranges' => [
                        ['sex' => 'any', 'low' => 80, 'high' => 200, 'age' => self::ADULT_MIN_DAYS],
                    ],
                ],
            ],
        ];

        foreach ($catalog as $studyTypeName => $analytes) {
            // Ancla al catálogo existente por nombre. Si el study_type no está sembrado
            // (esquema mínimo distinto), se omite sin fallar — no fabrica el catálogo.
            $studyType = StudyType::where('name', $studyTypeName)->first();

            if ($studyType === null) {
                continue;
            }

            foreach ($analytes as $a) {
                $analyte = Analyte::firstOrCreate(
                    ['study_type_id' => $studyType->id, 'name' => $a['name']],
                    [
                        'loinc_code' => $a['loinc'],
                        'unit_ucum' => $a['ucum'],
                        'decimals' => $a['decimals'],
                        'active' => true,
                    ]
                );

                foreach ($a['ranges'] as $r) {
                    ReferenceRange::firstOrCreate(
                        [
                            'analyte_id' => $analyte->id,
                            'sex' => $r['sex'],
                            'age_min_days' => $r['age'],
                            'age_max_days' => $r['age_max'] ?? null,
                        ],
                        [
                            'low' => $r['low'],
                            'high' => $r['high'],
                            'unit_ucum' => $a['ucum'],
                            'active' => true,
                        ]
                    );
                }
            }
        }
    }
}
