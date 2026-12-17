<?php

test('el manifest es válido y sus íconos existen', function () {
    $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);

    expect($manifest)
        ->name->toBe('Puya')
        ->display->toBe('standalone')
        ->start_url->toBe('/');

    $tamanios = [];
    foreach ($manifest['icons'] as $icono) {
        $archivo = public_path(parse_url($icono['src'], PHP_URL_PATH));
        expect(file_exists($archivo))->toBeTrue("Falta {$icono['src']}");

        [$ancho, $alto] = getimagesize($archivo);
        expect("{$ancho}x{$alto}")->toBe($icono['sizes']);
        $tamanios[] = $icono['sizes'].' '.$icono['purpose'];
    }

    // Lo que Chrome pide para ofrecer instalar, y el maskable para Android.
    expect($tamanios)->toContain('192x192 any', '512x512 any', '512x512 maskable');
});

test('el evento de instalar se captura en el <head>, antes de los bundles', function () {
    $html = $this->get(route('login'))->assertOk()->getContent();

    $captura = strpos($html, "addEventListener('beforeinstallprompt'");
    $bundle = strpos($html, '/build/');

    expect($captura)->not->toBeFalse()
        ->and($captura)->toBeLessThan($bundle)
        ->and($html)->toContain('<link rel="manifest" href="/manifest.webmanifest">');
});

test('cada ícono y logo que se referencia existe', function () {
    $html = $this->get(route('login'))->assertOk()->getContent();
    preg_match_all('~<link rel="(?:icon|apple-touch-icon)" href="([^"?]+)~', $html, $iconos);

    $componente = file_get_contents(resource_path('js/components/AppLogoIcon.vue'));
    preg_match('~src="([^"?]+)~', $componente, $logo);

    $rutas = [...$iconos[1], $logo[1] ?? '/falta-el-src-del-logo'];
    expect($iconos[1])->not->toBeEmpty();

    foreach ($rutas as $ruta) {
        expect(file_exists(public_path($ruta)))->toBeTrue("Falta {$ruta}");
    }
});

test('la página sin conexión trae el logo embebido (sin red no lo podría pedir)', function () {
    expect($this->get(route('sin-conexion'))->getContent())->toContain('src="data:image/png;base64,');
});
