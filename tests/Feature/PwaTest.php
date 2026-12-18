<?php

use App\Models\User;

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

test('al cerrar sesión se olvida la copia de «En este dispositivo», pero no el audio', function () {
    $sw = file_get_contents(public_path('sw.js'));
    $app = file_get_contents(resource_path('js/lib/cerrarSesion.ts'));

    // La app avisa y el service worker borra las dos copias de la página.
    expect($app)->toContain('postMessage(')->toContain("tipo: 'olvidar-sesion'")
        ->toContain('router.clearHistory()')
        ->and($sw)->toContain("event.data?.tipo === 'olvidar-sesion'")
        ->toContain('cache.delete(DISPOSITIVO)')
        ->toContain('cache.delete(DISPOSITIVO_JSON)');

    // Lo que borra sale de CACHE_APP, nunca de la caché del audio.
    preg_match('/async function olvidarSesion\(\) \{(.*?)\n\}/s', $sw, $m);
    expect($m[1] ?? '')->toContain('CACHE_APP')->not->toContain('CACHE_AUDIO');

    // Los tres botones de «Cerrar sesión» pasan por ahí.
    foreach (['components/UserMenuContent.vue', 'pages/auth/Espera.vue', 'pages/auth/ConfirmarEmail.vue'] as $archivo) {
        expect(file_get_contents(resource_path("js/{$archivo}")))->toContain('olvidarSesion');
    }
});

test('el historial del navegador va cifrado y el SSR apagado', function () {
    expect(config('inertia.history.encrypt'))->toBeTrue()
        ->and(config('inertia.ssr.enabled'))->toBeFalse();

    $this->actingAs(User::factory()->create())
        ->get(route('inicio'))
        ->assertOk()
        ->assertSeeText('"encryptHistory":true', false);
});
