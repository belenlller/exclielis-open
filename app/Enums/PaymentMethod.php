<?php

namespace App\Enums;

/**
 * Formas de pago (7 métodos). Fuente ÚNICA de
 * verdad: POS (dropdown + validación), reportes (etiquetas) y recibos.
 * Las claves 'debito'/'credito' se conservan por compatibilidad con los pagos
 * ya registrados (son Tarjeta Débito / Tarjeta Crédito).
 */
enum PaymentMethod: string
{
    case EFECTIVO = 'efectivo';
    case TARJETA_DEBITO = 'debito';
    case TARJETA_CREDITO = 'credito';
    case CHEQUE = 'cheque';
    case TRANSFERENCIA = 'transferencia';
    case CREDITO = 'credito_convenio'; // Crédito: pago posterior (convenios)
    case CORTESIA = 'cortesia';

    public function label(): string
    {
        return match ($this) {
            self::EFECTIVO => 'Efectivo',
            self::TARJETA_DEBITO => 'Tarjeta Débito',
            self::TARJETA_CREDITO => 'Tarjeta Crédito',
            self::CHEQUE => 'Cheque',
            self::TRANSFERENCIA => 'Transferencia',
            self::CREDITO => 'Crédito',
            self::CORTESIA => 'Cortesía',
        };
    }

    /** ¿Este método requiere capturar tarjeta (últimos 4 dígitos + banco)? */
    public function requiresCard(): bool
    {
        return in_array($this, [self::TARJETA_DEBITO, self::TARJETA_CREDITO], true);
    }

    /** @return string[] claves válidas (para Rule::in) */
    public static function values(): array
    {
        return array_map(fn (self $m) => $m->value, self::cases());
    }

    /** @return array<int, array{value: string, label: string, requiresCard: bool}> para la UI */
    public static function options(): array
    {
        return array_map(fn (self $m) => [
            'value' => $m->value,
            'label' => $m->label(),
            'requiresCard' => $m->requiresCard(),
        ], self::cases());
    }

    public static function labelFor(?string $value): string
    {
        return $value ? (self::tryFrom($value)?->label() ?? $value) : '';
    }
}
