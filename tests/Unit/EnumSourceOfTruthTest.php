<?php

namespace Tests\Unit;

use App\Enums\PaymentMethod;
use App\Enums\StudyStatus;
use App\Enums\UserRole;
use PHPUnit\Framework\TestCase;

/**
 * Verdad de dominio: los enums backed son la ÚNICA fuente de verdad
 * de estados y roles; su label() se expone desde el backend, no se duplica en Vue.
 *
 * label() usa match() exhaustivo: si alguien agrega un case y olvida su etiqueta,
 * PHP lanza \UnhandledMatchError. Este test recorre TODOS los casos y falla si eso
 * ocurre, protegiendo la fuente de verdad de una degradación silenciosa.
 */
class EnumSourceOfTruthTest extends TestCase
{
    public function test_todo_StudyStatus_tiene_label_no_vacio(): void
    {
        foreach (StudyStatus::cases() as $case) {
            $this->assertNotSame('', trim($case->label()), "StudyStatus::{$case->name} sin label");
        }
    }

    public function test_todo_UserRole_tiene_label_no_vacio(): void
    {
        foreach (UserRole::cases() as $case) {
            $this->assertNotSame('', trim($case->label()), "UserRole::{$case->name} sin label");
        }
    }

    public function test_todo_PaymentMethod_tiene_label_no_vacio(): void
    {
        foreach (PaymentMethod::cases() as $case) {
            $this->assertNotSame('', trim($case->label()), "PaymentMethod::{$case->name} sin label");
        }
    }

    public function test_valores_backed_son_unicos(): void
    {
        foreach ([StudyStatus::class, UserRole::class, PaymentMethod::class] as $enum) {
            $values = array_map(fn ($c) => $c->value, $enum::cases());
            $this->assertSame(
                count($values),
                count(array_unique($values)),
                "{$enum} tiene valores backed duplicados"
            );
        }
    }
}
