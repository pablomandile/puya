<?php

/*
 * Rehace el logo y todos los íconos de public/ a partir de
 * resources/marca/logo-original.png (el loto con las manos, sobre negro).
 *
 *   php resources/marca/generar-iconos.php
 *
 * Con GD, sin dependencias. Si cambian los íconos, hay que subirles el ?v= en
 * app.blade.php, en el manifest y en AppLogoIcon.vue: el CDN de Hostinger
 * cachea 7 días los estáticos de URL fija.
 */

chdir(dirname(__DIR__, 2));

const ORIGINAL = 'resources/marca/logo-original.png';
/** El fondo de la marca, para los íconos que no pueden ser transparentes. */
const FONDO = [0x1F, 0x15, 0x30];

/*
 * Debajo de este brillo es fondo; arriba de este otro, logo pleno. En el medio
 * están los bordes suavizados contra el negro: se les da transparencia en vez
 * de dejarlos oscuros, o sobre un fondo claro el logo tendría un halo negro.
 * Funciona porque el logo no tiene nada negro adentro (las líneas son naranja).
 */
const UMBRAL_FONDO = 12;
const UMBRAL_LLENO = 190;

/** Saca el fondo negro y devuelve el logo recortado a su contenido. */
function sinFondo(string $archivo): GdImage
{
    $src = imagecreatefrompng($archivo);
    $w = imagesx($src);
    $h = imagesy($src);

    $out = imagecreatetruecolor($w, $h);
    imagealphablending($out, false);
    imagesavealpha($out, true);
    imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));

    [$x0, $y0, $x1, $y1] = [$w, $h, 0, 0];

    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            $c = imagecolorat($src, $x, $y);
            $r = ($c >> 16) & 0xFF;
            $g = ($c >> 8) & 0xFF;
            $b = $c & 0xFF;

            $a = (max($r, $g, $b) - UMBRAL_FONDO) / (UMBRAL_LLENO - UMBRAL_FONDO);

            if ($a <= 0) {
                continue;
            }

            $a = min(1, $a);

            // El borde es el color del logo mezclado con negro: se lo separa.
            $color = imagecolorallocatealpha(
                $out,
                (int) min(255, round($r / $a)),
                (int) min(255, round($g / $a)),
                (int) min(255, round($b / $a)),
                127 - (int) round($a * 127),
            );
            imagesetpixel($out, $x, $y, $color);

            if ($a > 0.05) {
                [$x0, $y0, $x1, $y1] = [min($x0, $x), min($y0, $y), max($x1, $x), max($y1, $y)];
            }
        }
    }

    $recorte = imagecrop($out, ['x' => $x0, 'y' => $y0, 'width' => $x1 - $x0 + 1, 'height' => $y1 - $y0 + 1]);
    imagealphablending($recorte, false);
    imagesavealpha($recorte, true);

    return $recorte;
}

/**
 * El logo centrado en un cuadrado de `$lado`, ocupando `$ocupa` del ancho, sobre
 * el fondo de la marca o transparente.
 */
function cuadrado(GdImage $logo, int $lado, float $ocupa, bool $conFondo): GdImage
{
    $lienzo = imagecreatetruecolor($lado, $lado);
    imagesavealpha($lienzo, true);

    if ($conFondo) {
        imagefill($lienzo, 0, 0, imagecolorallocate($lienzo, ...FONDO));
        imagealphablending($lienzo, true);
    } else {
        imagealphablending($lienzo, false);
        imagefill($lienzo, 0, 0, imagecolorallocatealpha($lienzo, 0, 0, 0, 127));
    }

    $w = imagesx($logo);
    $h = imagesy($logo);
    $escala = ($lado * $ocupa) / max($w, $h);
    $nw = (int) round($w * $escala);
    $nh = (int) round($h * $escala);

    imagecopyresampled($lienzo, $logo, intdiv($lado - $nw, 2), intdiv($lado - $nh, 2), 0, 0, $nw, $nh, $w, $h);

    return $lienzo;
}

function guardar(GdImage $imagen, string $archivo): void
{
    if (! is_dir(dirname($archivo))) {
        mkdir(dirname($archivo), 0755, true);
    }

    imagepng($imagen, $archivo, 9);
    echo sprintf("  %-34s %4dx%-4d %6.1f KB\n", $archivo, imagesx($imagen), imagesy($imagen), filesize($archivo) / 1024);
}

$logo = sinFondo(ORIGINAL);

// El logo, transparente: el grande para usar afuera (mails, documentos) y el
// de la interfaz, que cubre hasta 128 px en pantallas de doble densidad.
guardar(cuadrado($logo, 1024, 0.96, false), 'public/img/logo.png');
guardar(cuadrado($logo, 256, 0.96, false), 'public/img/logo-256.png');

// La pestaña del navegador: transparente.
guardar(cuadrado($logo, 96, 0.96, false), 'public/favicon-96.png');

// Apple le pone fondo negro a la transparencia: va con el fondo de la marca.
guardar(cuadrado($logo, 180, 0.80, true), 'public/apple-touch-icon.png');

// La PWA. El maskable deja aire: Android lo recorta en círculo y lo que quede
// fuera del 80 % central se pierde.
guardar(cuadrado($logo, 192, 0.84, true), 'public/icons/icon-192.png');
guardar(cuadrado($logo, 512, 0.84, true), 'public/icons/icon-512.png');
guardar(cuadrado($logo, 512, 0.62, true), 'public/icons/icon-maskable-512.png');

// El .ico es un directorio de imágenes; desde Vista acepta PNG adentro tal cual.
$pngs = [];
foreach ([16, 32, 48] as $lado) {
    ob_start();
    imagepng(cuadrado($logo, $lado, 1.0, false), null, 9);
    $pngs[$lado] = ob_get_clean();
}

$ico = pack('vvv', 0, 1, count($pngs));
$datos = '';
$offset = 6 + 16 * count($pngs);
foreach ($pngs as $lado => $png) {
    $ico .= pack('CCCCvvVV', $lado % 256, $lado % 256, 0, 0, 1, 32, strlen($png), $offset);
    $datos .= $png;
    $offset += strlen($png);
}
file_put_contents('public/favicon.ico', $ico.$datos);
echo sprintf("  %-34s 16/32/48  %6.1f KB\n", 'public/favicon.ico', filesize('public/favicon.ico') / 1024);
