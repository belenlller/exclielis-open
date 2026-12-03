<?php

namespace App\Support;

/**
 * Lista de proxies de confianza a partir de `TRUSTED_PROXIES` (revisión 2026-11-25).
 *
 * IP o redes CIDR separadas por coma, de los proxies que están justo delante de PHP. Vacío da `[]`
 * (ningún proxy) y no `null`: con `null`, el middleware TrustProxies de Laravel confía en todos si
 * detecta Laravel Cloud, Forge o Vapor. `*`, `**` y `REMOTE_ADDR` se descartan porque equivalen a
 * confiar en cualquier origen, que es justo el hueco que se cerró.
 */
final class TrustedProxies
{
    private const ANY_ORIGIN = ['*', '**', 'REMOTE_ADDR'];

    /** @return list<string> */
    public static function fromEnv(mixed $value): array
    {
        if (! is_string($value)) {
            return [];
        }

        return array_values(array_filter(
            array_map(trim(...), explode(',', $value)),
            static fn (string $proxy) => $proxy !== '' && ! in_array(strtoupper($proxy), self::ANY_ORIGIN, true),
        ));
    }
}
