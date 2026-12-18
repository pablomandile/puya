<?php

use App\Models\Lugar;
use App\Models\User;

test('un usuario común no ve la pantalla de usuarios (404, no 403)', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('admin.usuarios'))->assertNotFound();
});

test('un usuario común no puede aprobar a nadie', function () {
    $pendiente = User::factory()->pendiente()->create();
    $this->actingAs(User::factory()->create());

    $this->patch(route('admin.usuarios.estado', $pendiente), ['estado' => 'aprobado'])
        ->assertNotFound();

    expect($pendiente->fresh()->estado)->toBe(User::ESTADO_PENDIENTE);
});

test('el admin ve a todos, con los pendientes primero', function () {
    $admin = User::factory()->admin()->create(['name' => 'Zoe']);
    User::factory()->create(['name' => 'Aprobada']);
    User::factory()->pendiente()->create(['name' => 'Pendiente']);

    $this->actingAs($admin)
        ->get(route('admin.usuarios'))
        ->assertOk()
        ->assertInertia(fn ($pagina) => $pagina
            ->component('admin/Usuarios')
            ->where('pendientes', 1)
            ->where('usuarios.0.name', 'Pendiente')
            ->has('usuarios', 3));
});

test('el filtro por estado', function () {
    $admin = User::factory()->admin()->create();
    User::factory()->pendiente()->count(2)->create();

    $this->actingAs($admin)
        ->get(route('admin.usuarios', ['estado' => 'pendiente']))
        ->assertInertia(fn ($pagina) => $pagina->has('usuarios', 2)->where('filtro', 'pendiente'));
});

test('aprobar deja constancia de quién y cuándo', function () {
    $admin = User::factory()->admin()->create();
    $pendiente = User::factory()->pendiente()->create();

    $this->actingAs($admin)
        ->patch(route('admin.usuarios.estado', $pendiente), ['estado' => 'aprobado'])
        ->assertRedirect();

    $pendiente->refresh();
    expect($pendiente->estado)->toBe(User::ESTADO_APROBADO)
        ->and($pendiente->aprobado_por)->toBe($admin->id)
        ->and($pendiente->aprobado_en)->not->toBeNull();
});

test('bloquear corta el acceso en la siguiente visita', function () {
    $admin = User::factory()->admin()->create();
    $usuario = User::factory()->create();

    $this->actingAs($admin)->patch(route('admin.usuarios.estado', $usuario), ['estado' => 'bloqueado']);

    $this->actingAs($usuario->fresh())->get('/')->assertRedirect(route('espera'));
});

test('no se puede volver a dejar pendiente a nadie', function () {
    $admin = User::factory()->admin()->create();
    $usuario = User::factory()->create();

    $this->actingAs($admin)
        ->patch(route('admin.usuarios.estado', $usuario), ['estado' => 'pendiente'])
        ->assertSessionHasErrors('estado');
});

test('hacer admin de un Centro y quitarlo: el rol es de ese lugar', function () {
    $admin = User::factory()->admin()->create();
    $centro = Lugar::factory()->create();
    $usuario = User::factory()->create();
    $usuario->lugares()->attach($centro);

    $this->actingAs($admin)->patch(route('admin.usuarios.rol', $usuario), ['lugar' => $centro->id, 'rol' => 'admin']);
    expect($usuario->lugares()->sole()->pivot->rol)->toBe(User::ROL_ADMIN)
        ->and($usuario->fresh()->esSuperadmin())->toBeFalse();

    $this->actingAs($admin)->patch(route('admin.usuarios.rol', $usuario), ['lugar' => $centro->id, 'rol' => 'coordinador']);
    expect($usuario->lugares()->sole()->pivot->rol)->toBe(User::ROL_COORDINADOR);
});

test('en un Anexo todos son coordinadores', function () {
    $admin = User::factory()->admin()->create();
    $anexo = Lugar::factory()->anexo()->create();
    $usuario = User::factory()->create();
    $usuario->lugares()->attach($anexo);

    foreach (['editor', 'admin'] as $rol) {
        $this->actingAs($admin)
            ->patch(route('admin.usuarios.rol', $usuario), ['lugar' => $anexo->id, 'rol' => $rol])
            ->assertSessionHas('inertia.flash_data.toast.message', 'En un Anexo todos son coordinadores.');
    }

    expect($usuario->lugares()->sole()->pivot->rol)->toBe(User::ROL_COORDINADOR);
});

test('un pendiente no puede pasar a admin sin aprobarlo antes', function () {
    $admin = User::factory()->admin()->create();
    $centro = Lugar::factory()->create();
    $pendiente = User::factory()->pendiente()->create();
    $pendiente->lugares()->attach($centro);

    $this->actingAs($admin)->patch(route('admin.usuarios.rol', $pendiente), ['lugar' => $centro->id, 'rol' => 'admin']);

    expect($pendiente->lugares()->sole()->pivot->rol)->toBe(User::ROL_COORDINADOR);
});

test('no se puede quitar ni bloquear al único superadmin', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->patch(route('admin.usuarios.superadmin', $admin), ['superadmin' => false]);
    $this->actingAs($admin)->patch(route('admin.usuarios.estado', $admin), ['estado' => 'bloqueado']);

    expect($admin->fresh()->esSuperadmin())->toBeTrue();
});

test('con dos superadmins, uno puede sacárselo al otro', function () {
    $admin = User::factory()->admin()->create();
    $otro = User::factory()->admin()->create();

    $this->actingAs($admin)->patch(route('admin.usuarios.superadmin', $otro), ['superadmin' => false]);

    expect($otro->fresh()->esSuperadmin())->toBeFalse();
});
