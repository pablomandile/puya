<?php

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

test('hacer admin y quitar admin', function () {
    $admin = User::factory()->admin()->create();
    $usuario = User::factory()->create();

    $this->actingAs($admin)->patch(route('admin.usuarios.rol', $usuario), ['rol' => 'admin']);
    expect($usuario->fresh()->esAdmin())->toBeTrue();

    $this->actingAs($admin)->patch(route('admin.usuarios.rol', $usuario), ['rol' => 'coordinador']);
    expect($usuario->fresh()->esAdmin())->toBeFalse();
});

test('un pendiente no puede pasar a admin sin aprobarlo antes', function () {
    $admin = User::factory()->admin()->create();
    $pendiente = User::factory()->pendiente()->create();

    $this->actingAs($admin)->patch(route('admin.usuarios.rol', $pendiente), ['rol' => 'admin']);

    expect($pendiente->fresh()->rol)->toBe(User::ROL_COORDINADOR);
});

test('no se puede quitar ni bloquear al único admin', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->patch(route('admin.usuarios.rol', $admin), ['rol' => 'coordinador']);
    $this->actingAs($admin)->patch(route('admin.usuarios.estado', $admin), ['estado' => 'bloqueado']);

    expect($admin->fresh()->esAdmin())->toBeTrue();
});

test('con dos admins, uno puede quitarle el rol al otro', function () {
    $admin = User::factory()->admin()->create();
    $otro = User::factory()->admin()->create();

    $this->actingAs($admin)->patch(route('admin.usuarios.rol', $otro), ['rol' => 'coordinador']);

    expect($otro->fresh()->esAdmin())->toBeFalse();
});
