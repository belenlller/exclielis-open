<?php

namespace App\Enums;

enum UserRole: int
{
    case ADMIN = 1;
    case ADMINISTRATIVO = 2;
    case MEDICO = 3;
    case DOCTOR = 4;
    case TECNICO = 5;
    case DOCTOR_EXTERNO = 6;
    case CAPTURISTA = 7;
    // Rol operativo principal del centro (el más numeroso).
    // Si se importan usuarios de otro sistema, su rol se TRADUCE a estos valores; nunca se copia el número crudo.
    case RECEPCION = 8;
    case DEPENDENCIA = 9;

    public function label(): string
    {
        return match($this) {
            self::ADMIN => 'Administrador',
            self::ADMINISTRATIVO => 'Administrativo',
            self::MEDICO => 'Médico Patólogo Clínico',
            self::DOCTOR => 'Doctor',
            self::TECNICO => 'Técnico',
            self::DOCTOR_EXTERNO => 'Médico Externo',
            self::CAPTURISTA => 'Capturista',
            self::RECEPCION => 'Recepción',
            self::DEPENDENCIA => 'Dependencia',
        };
    }
}
