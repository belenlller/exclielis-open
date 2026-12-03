<?php

namespace Tests\Support;

/**
 * Detector de rastros de clientes por HUELLAS (sin la lista en claro).
 *
 * La prueba de rastros necesita saber qué nombres buscar, pero escribirlos aquí revelaría justo lo
 * que se quiere ocultar. Por eso el repositorio solo guarda la huella SHA-256 de cada término ya
 * normalizado (minúsculas, sin acentos, sin espacios ni signos), con una sal fija. La lista en claro
 * vive fuera del repositorio, con quien mantiene el producto.
 *
 * Cómo busca:
 *  - Parte el texto en palabras (letras y dígitos), separando también camelCase y el paso de letra a
 *    dígito: «ClinicaNorte», «clínica-norte» y «Clínica Norte» dan la misma secuencia.
 *  - COMPLETOS: una o varias palabras seguidas cuya unión normalizada es exactamente el término.
 *  - PREFIJOS_FRASE: el inicio de una o varias palabras seguidas («Clínica del Nor…»).
 *  - PREFIJOS_PALABRA: el inicio de una sola palabra escrita sin separadores («Ejemplom…»).
 *
 * Límite conocido: una huella no resiste un ataque de diccionario. Quien pruebe candidatos puede
 * confirmar un término corto o adivinable. Sirve para no publicar la lista, no para hacerla secreta.
 *
 * Para agregar un término: `php tools/rastros/huella.php completo "Nombre"` imprime su huella y su
 * longitud; se pegan aquí sin el texto.
 */
final class ClientTraces
{
    /** Sal fija: cambia todas las huellas si se cambia (hay que regenerarlas con tools/rastros/huella.php). */
    public const SAL = 'exclie-lis-rastros-v1|';

    /** Palabras seguidas que se unen como máximo para comparar. */
    private const MAX_PALABRAS = 8;

    /** @var array<string, true> huella => true */
    private const COMPLETOS = [
        '478a07272508f2304efc253ee4d22a24bc65bec6f678308d09991ac89f452056' => true,
        '95aff981982936039e8750d164e13226d44084ea2b77976bdff09ef9346abbcd' => true,
        '7f627a1937cd76265fcfdadd0a4f61a09ff3c7e6374d937ebb924d324ffdf2c8' => true,
        'd4865034a0c7459d13c73661940123824e75db4b88bdd0cf2c6e138cbaee8b21' => true,
        'a3f67100b7c2404f7e526361e435e44a9d5305b7ab00a45d205d5b12cdfecab6' => true,
        '97bdd6ecb8865fba41509e0596960bdefed1c081165f50e0daefbd516d71ad2d' => true,
        '235c4067eb00aff713079b23ba2c21dc0a4ace4a7b208201cfebea79b501cfd6' => true,
        '2c42471121229bd6ca520da5236757d220c06d98db31340e0e8971440555a68d' => true,
        '1c56720f167fbaf9be9079b9c4fc2414b3ec644f1c5d769e3cd7780d937fd369' => true,
        'a1222816f6003d86ef5789df24b0dbc7968bcff7e8c785292b7a684a08a06593' => true,
        '1418e08bcb8063b8c136202264295fb31415aaebd5999aafc982b208175277ff' => true,
        '311fa4577524430afba506b99d960bc80f9b05790d97dafa952dfbd48f4a67f4' => true,
        '538701d13ba3ea6611d9a8ccd206928780f68f396426b10fc4b1acc3deabe4d5' => true,
        '8785a4e4319bac2df234084ac544c45f7bca05b089767ad91c7ce8eb0e4482e0' => true,
        '0216ef25fef249005594d8bfc0712310f3c592c2321367984361f9d6724662f5' => true,
        '6e0893ce31965cd9cdf7e8f922c1538e30081a05ef0b306a7c67ef426b038f3a' => true,
        'ab9c5e4d8f5969a35f27f70969e77fa2c5ce6ea8ee388aab55e9b518a49c512b' => true,
        'e07077502d86b3123b31a4727b1180df79e2592f445c3448ea3e4776c0e65d6e' => true,
        'a27a5c1306092c25633091592b9f25b0723dadd2e42b017c589d39305e792398' => true,
        '01d002fc221101e197da176a8f5b4845959c5b4f104cd211d39f32ee04481246' => true,
        '7652b8172877588cca7c5987aacce7900463e27049b9f8d87e6e8a0bd81bdee1' => true,
        '62c559ec0640913107445759e0bc144f5b5eb7aca59440bdcae672e76c04b730' => true,
        '52cdabe53a5007cef9976568de3ac620abee891c7195db58a558b44fa591fa37' => true,
        '38afaa939106b0efcf7fa79a94a31fc823114f14b1b4a3e331d220de19643031' => true,
        'c9eee9eaa69798c4819266724993ebdf44e6739ba975497ca8d024cefacf96c8' => true,
        'f02153c225322edcba67958076ce88d89308a6d11908c826540e35cbedd97bca' => true,
        'ccd89bf5aed2bbd3bc8adb71e2e3f2f6b24e699af29ebe54673c2e4263d0d7a1' => true,
        '92e37568512f90f331eb017a6f61fa721b65824ce1a92ffd567bdc59a989174f' => true,
        'd3fb5258f3c0d5864811747861e94386ff8c1f21cc27b706a7b690f4a0a7e846' => true,
        '8c46f8cdccd0b2d3ea6a13e6c4aebe466a664f82205c06debdb9508f402707f7' => true,
        '60b91f4860025e8b3735c721ea6bd8dd09b7c1c26098b64e167a9bc10e9ec174' => true,
        '37dda216988f036f5e5dcd9b55c25dd169747663f5268118a8b6094b4a6ee99e' => true,
        '3a48f03d75df8f82d46b15f1e686ecdd8f1c31295a571de64db4fb2dff3322e3' => true,
        'b1c7b3a2e158d9245eb7726471a6c48dd0854f54828899d80457180c64c9ab83' => true,
        'cb76deafbce7139bbec33b451a079cf3cc0ac289a009b35b7deb22adf49f7899' => true,
        '255341042c324d23cf74a40b5cbcb5f7359e04b59ab7af169b7897d29de595ec' => true,
        'fc112d3c7b38986d82ceff54c801d1629191de9fc4f9de83e03b29753ee7909c' => true,
        'b5537a27442940513a253bd0acce5175ee8410b774284f5a21d22f2b841e8a06' => true,
        '19737cd5a1d832982030ab746e80ea0d75905b73032a6527a55cabb3b750e5fb' => true,
        'aa8b4cfc38033ccb03ee70dc8ea5a79dfe7901f33f3eea217d0a2e520f33ef27' => true,
        '2c56f4129317ce494b2589f4a544cc85be84ff964c343e5e7267d78853a42338' => true,
        'd5b5166b9445bf0a1e7ccc1b3cba04d744e414b7cf7beae70a11e757abe36d4b' => true,
        '0e7bde3ce2eeb6a4721b5bf985193c33eab95eb0b80482a1de4742e2516735dc' => true,
        'c2a28f6fe70a3a4f8bffba57b5966a0a90663dada175f5c6bc1dc7c4a53fd898' => true,
        'a018d748087006e84889f6632cff67c7368d214cf7585cbad1b64f9ecacadd79' => true,
        'f21c97e544cee8aa40c1d71026f4b84e849b963411f043745e5962193fb6fcf6' => true,
    ];

    /** @var array<int, array<string, true>> longitud del prefijo => [huella => true] */
    private const PREFIJOS_FRASE = [
        18 => ['bf8e9597455c86ffeeb2183b37381f729a0319951f58b0e9bb74f33546c64d32' => true],
        26 => ['9ebd99516bde08e706e0d6320b7ffc398a9e2ec9cbde7417a05cc78f1f259fba' => true],
    ];

    /** @var array<int, array<string, true>> longitud del prefijo => [huella => true] */
    private const PREFIJOS_PALABRA = [
        9 => ['8339fe4b96e0ca6fb09779810fa06330d8ef9bc6ed1ee607a262d80d81ee4743' => true],
    ];

    /** @var array<int, true> longitudes (caracteres normalizados) de los términos completos; filtra antes de calcular huellas */
    private const LONGITUDES = [
        3 => true, 4 => true, 5 => true, 6 => true, 7 => true, 8 => true, 9 => true, 10 => true, 12 => true, 13 => true, 14 => true, 15 => true, 17 => true, 18 => true,
    ];

    /** Minúsculas y sin acentos (á → a, ñ → n, ü → u). */
    public static function fold(string $text): string
    {
        $text = mb_strtolower(mb_scrub($text, 'UTF-8'), 'UTF-8');
        if (class_exists(\Normalizer::class)) {
            $text = (string) \Normalizer::normalize($text, \Normalizer::FORM_D);

            return (string) preg_replace('/\p{Mn}+/u', '', $text);
        }

        return strtr($text, [
            'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
            'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i', 'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o', 'õ' => 'o',
            'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u', 'ñ' => 'n', 'ç' => 'c',
        ]);
    }

    /** Forma normalizada de un término: sin acentos, minúsculas y solo [a-z0-9]. */
    public static function normalize(string $term): string
    {
        return (string) preg_replace('/[^a-z0-9]+/', '', self::fold($term));
    }

    /** Huella de un término ya escrito como se escribe («Clínica Norte»). */
    public static function fingerprint(string $term): string
    {
        return self::hash(self::normalize($term));
    }

    private static function hash(string $normalized): string
    {
        return hash('sha256', self::SAL.$normalized);
    }

    /**
     * Rastros en un texto. Devuelve «línea N: «texto»» por cada coincidencia (el texto es la forma
     * normalizada de lo que se encontró, para poder corregirlo); lista vacía si no hay.
     *
     * @return list<string>
     */
    public static function find(string $text): array
    {
        $hallazgos = [];
        $palabras = [];   // palabras normalizadas, en orden
        $lineas = [];     // línea de cada palabra
        $prefijos = self::PREFIJOS_PALABRA !== [];

        // Línea por línea para no cargar en memoria un arreglo por palabra (los archivos de bloqueo pesan).
        foreach (preg_split('/\n/', mb_scrub($text, 'UTF-8')) ?: [] as $numero => $linea) {
            if ($linea === '' || ! preg_match('/[\p{L}\p{N}]/u', $linea)) {
                continue;
            }
            // Separa camelCase y letra/dígito antes de normalizar: «ClinicaNorte» y «Clínica Norte» quedan iguales.
            $partida = (string) preg_replace('/(?<=\p{Ll})(?=\p{Lu})|(?<=\p{L})(?=\p{N})|(?<=\p{N})(?=\p{L})/u', ' ', $linea);
            preg_match_all('/[a-z0-9]+/', self::fold($partida), $m);
            foreach ($m[0] as $palabra) {
                $palabras[] = $palabra;
                $lineas[] = $numero + 1;
            }

            // Prefijos dentro de una sola palabra escrita sin separadores (sin partir camelCase).
            if ($prefijos) {
                preg_match_all('/[a-z0-9]+/', self::fold($linea), $m2);
                foreach ($m2[0] as $palabra) {
                    foreach (self::PREFIJOS_PALABRA as $l => $huellas) {
                        if (strlen($palabra) >= $l && isset($huellas[self::hash(substr($palabra, 0, $l))])) {
                            $hallazgos[] = self::donde($numero + 1, substr($palabra, 0, $l).'…');
                        }
                    }
                }
            }
        }

        // Una o varias palabras seguidas (pueden cruzar el salto de línea, como un nombre partido).
        $maxLongitud = max(array_merge(array_keys(self::LONGITUDES), array_keys(self::PREFIJOS_FRASE), [0]));
        $n = count($palabras);
        for ($i = 0; $i < $n; $i++) {
            $union = '';
            for ($j = $i; $j < $n && $j < $i + self::MAX_PALABRAS; $j++) {
                $antes = strlen($union);
                $union .= $palabras[$j];
                $largo = strlen($union);

                if (isset(self::LONGITUDES[$largo]) && isset(self::COMPLETOS[self::hash($union)])) {
                    $hallazgos[] = self::donde($lineas[$i], $union);
                }
                foreach (self::PREFIJOS_FRASE as $l => $huellas) {
                    if ($antes < $l && $l <= $largo && isset($huellas[self::hash(substr($union, 0, $l))])) {
                        $hallazgos[] = self::donde($lineas[$i], substr($union, 0, $l).'…');
                    }
                }
                if ($largo >= $maxLongitud) {
                    break;
                }
            }
        }

        return $hallazgos;
    }

    private static function donde(int $linea, string $encontrado): string
    {
        return 'línea '.$linea.': «'.$encontrado.'»';
    }
}
