<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\LabArea;
use App\Models\Payer;
use App\Models\StudyType;
use App\Models\PriceList;
use App\Models\User;
use App\Enums\UserRole;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // 1. Seed Branches (Sucursales ficticias de demostración)
        $matriz = Branch::create([
            'name' => 'Sucursal Centro',
            'address' => 'Av. Ejemplo 100, Col. Centro',
        ]);

        $norte = Branch::create([
            'name' => 'Sucursal Norte',
            'address' => 'Calle Ficticia 200, Col. Norte',
        ]);

        // 2. Seed Lab Areas (Áreas del laboratorio)
        $hematologia = LabArea::create(['name' => 'Hematología', 'code' => 'HEM']);
        $quimica = LabArea::create(['name' => 'Química Clínica', 'code' => 'QUI']);
        $microbiologia = LabArea::create(['name' => 'Microbiología', 'code' => 'MIC']);
        $inmunologia = LabArea::create(['name' => 'Inmunología', 'code' => 'INM']);
        $uroanalisis = LabArea::create(['name' => 'Uroanálisis', 'code' => 'URO']);

        // 3. Seed Payers (Dependencias)
        $publicoGeneral = Payer::create(['name' => 'Público en General']);
        $imss = Payer::create(['name' => 'IMSS']);
        $issste = Payer::create(['name' => 'ISSSTE']);
        $pensiones = Payer::create(['name' => 'Pensiones']);

        // 4. Seed Study Types (Estudios de laboratorio)
        $studiesData = [
            [
                'lab_area_id' => $hematologia->id,
                'name' => 'Biometría Hemática Completa',
                'price' => 180.00,
            ],
            [
                'lab_area_id' => $hematologia->id,
                'name' => 'Tiempos de Coagulación (TP/TTP)',
                'price' => 220.00,
            ],
            [
                'lab_area_id' => $quimica->id,
                'name' => 'Glucosa en Ayuno',
                'price' => 90.00,
            ],
            [
                'lab_area_id' => $quimica->id,
                'name' => 'Perfil de Lípidos',
                'price' => 350.00,
            ],
            [
                'lab_area_id' => $quimica->id,
                'name' => 'Pruebas de Función Hepática',
                'price' => 420.00,
            ],
            [
                'lab_area_id' => $microbiologia->id,
                'name' => 'Urocultivo con Antibiograma',
                'price' => 480.00,
            ],
            [
                'lab_area_id' => $inmunologia->id,
                'name' => 'Perfil Tiroideo (TSH, T3, T4)',
                'price' => 650.00,
            ],
            [
                'lab_area_id' => $uroanalisis->id,
                'name' => 'Examen General de Orina',
                'price' => 110.00,
            ],
        ];

        foreach ($studiesData as $data) {
            $studyType = StudyType::create([
                'lab_area_id' => $data['lab_area_id'],
                'name' => $data['name'],
                'is_interpretable' => true,
                'active' => true,
            ]);

            // Seed Price List for "Público en General"
            PriceList::create([
                'study_type_id' => $studyType->id,
                'payer_id' => $publicoGeneral->id,
                'price' => $data['price'],
            ]);
        }

        // 5. Seed Users (1 Admin, 1 Recepcionista, 1 Validador, 1 Capturista)
        User::create([
            'name' => 'Andrés Administrador',
            'email' => 'admin@lis.test',
            'password' => Hash::make('password'),
            'role' => UserRole::ADMIN,
            'branch_id' => $matriz->id,
            'pin' => '1111',
            'show_kpis' => true,
            'active' => true,
        ]);

        User::create([
            'name' => 'María Recepcionista',
            'email' => 'recep@lis.test',
            'password' => Hash::make('password'),
            'role' => UserRole::ADMINISTRATIVO,
            'branch_id' => $matriz->id,
            'pin' => '2222',
            'show_kpis' => false,
            'active' => true,
        ]);

        User::create([
            'name' => 'Q.F.B. Pedro Validador',
            'email' => 'validador@lis.test',
            'password' => Hash::make('password'),
            'role' => UserRole::MEDICO,
            'branch_id' => $matriz->id,
            'pin' => '3333',
            'show_kpis' => false,
            'active' => true,
        ]);

        User::create([
            'name' => 'Ana Capturista',
            'email' => 'captura@lis.test',
            'password' => Hash::make('password'),
            'role' => UserRole::CAPTURISTA,
            'branch_id' => $matriz->id,
            'pin' => '4444',
            'show_kpis' => false,
            'active' => true,
        ]);

        // Catálogo de modelos de IA con tarifas + paquetes de recarga (idempotentes).
        $this->call(AiModelsSeeder::class);
        $this->call(AiRechargePackagesSeeder::class);

        // Datos demo ricos (pacientes/estudios/cobros) para que dashboard y reportes se vean vivos.
        $this->call(DemoDataSeeder::class);

        // Usuarios de prueba por rol (Recepción, Técnico) — idempotente, sin PHI.
        $this->call(DemoUsersSeeder::class);

        // Almacenes por sucursal (General + reactivos) — idempotente.
        $this->call(WarehouseSeeder::class);

        // Catálogo CIE-10 de motivos de solicitud de laboratorio — idempotente.
        $this->call(CieCodeSeeder::class);

        // Catálogo de analitos + rangos de referencia (LOINC/UCUM) colgados de los
        // study_types ya sembrados arriba — idempotente, datos de referencia (no PHI).
        $this->call(AnalyteReferenceSeeder::class);
    }
}
