<?php

/*
| Proxies de confianza (revisión 2026-11-25). Los lee el middleware TrustProxies de Laravel en cada
| petición (`config('trustedproxy.proxies')`); las cabeceras que se aceptan de ellos (solo
| X-Forwarded-For y X-Forwarded-Proto) están en bootstrap/app.php.
|
| Por omisión ninguno: `ip()` es REMOTE_ADDR y el esquema sale de la variable HTTPS del servidor, así
| que un X-Forwarded-* inventado por el cliente no cambia nada. Es lo que pide el servidor, donde el
| nginx interno ya pone la IP real del cliente en REMOTE_ADDR (real_ip desde 127.0.0.1) y HTTPS=on
| cuando el frontal terminó TLS.
|
| TRUSTED_PROXIES: IP o redes CIDR separadas por coma de los proxies que están justo delante de PHP,
| por ejemplo `10.0.0.5,10.0.1.0/24`. `*` y `REMOTE_ADDR` se ignoran (App\Support\TrustedProxies).
*/

return [
    'proxies' => \App\Support\TrustedProxies::fromEnv(env('TRUSTED_PROXIES')),
];
