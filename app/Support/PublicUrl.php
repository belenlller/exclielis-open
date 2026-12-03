<?php

namespace App\Support;

use RuntimeException;

/**
 * URL pública canónica para todo enlace que sale del sistema hacia una persona: correo, QR
 * impreso o enlace que el staff copia a WhatsApp.
 *
 * `route()` arma la URL con el host de la petición. Con `trustProxies('*')`, ese host lo
 * elige el cliente (cabecera `Host` o `X-Forwarded-Host`). Así, un atacante que solo sabe
 * el correo del paciente podía hacer que el laboratorio le mandara un enlace legítimo a
 * `evil.example` con un token válido 7 días. Aquí la raíz sale SIEMPRE de `config('app.url')`.
 *
 * Se lee `config('app.url')` en cada llamada, no se congela al arrancar (por eso no se usa
 * `URL::forceRootUrl`). Así, un middleware que primero valide el host y luego ajuste
 * `app.url` en la petición (p. ej. una marca por host) sigue funcionando.
 */
final class PublicUrl
{
    /**
     * Raíz pública sin barra final. En producción se fuerza https, igual que
     * `AppServiceProvider::boot()` con `URL::forceScheme`.
     */
    public static function root(): string
    {
        $root = rtrim(trim((string) config('app.url')), '/');

        if (parse_url($root, PHP_URL_HOST) === null || parse_url($root, PHP_URL_HOST) === false) {
            // Sin APP_URL válido no hay a dónde mandar al paciente. Es mejor fallar en voz
            // alta que enviar un enlace relativo o volver a tomar el host de la petición.
            throw new RuntimeException('APP_URL no está configurado con un host válido; no se puede armar un enlace público.');
        }

        if (config('app.env') === 'production') {
            $root = preg_replace('#^http://#i', 'https://', $root);
        }

        return $root;
    }

    /**
     * URL absoluta de una ruta con nombre: la ruta va relativa (sin host de la petición)
     * y se le antepone la raíz pública.
     */
    public static function route(string $name, mixed $parameters = []): string
    {
        return self::root().route($name, $parameters, false);
    }
}
