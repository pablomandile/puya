<?php

use App\Models\User;

test('«En este dispositivo» es sólo para admins', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get(route('dispositivo'))
        ->assertOk()
        ->assertInertia(fn ($p) => $p->component('Dispositivo'));

    $this->actingAs(User::factory()->create())
        ->get(route('dispositivo'))
        ->assertNotFound();
});

test('la página «sin conexión» abre sin sesión y no depende de los assets', function () {
    $res = $this->get(route('sin-conexion'));

    $res->assertOk()->assertSee('Sin conexión');
    // Se muestra justo cuando no hay red: nada de /build/.
    expect($res->getContent())->not->toContain('/build/');
});

test('el service worker usa la misma caché de audio que la app', function () {
    $sw = file_get_contents(public_path('sw.js'));
    $app = file_get_contents(resource_path('js/composables/useOffline.ts'));

    preg_match("/CACHE_AUDIO = '([^']+)'/", $sw, $enElSw);
    preg_match("/CACHE_AUDIO = '([^']+)'/", $app, $enLaApp);

    expect($enElSw[1] ?? null)->not->toBeNull()->toBe($enLaApp[1] ?? null);
});
