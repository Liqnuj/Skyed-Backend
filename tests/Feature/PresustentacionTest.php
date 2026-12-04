<?php

use App\Models\Reserva;
use App\Models\TipoEvento;
use App\Models\User;
use App\Support\CotizacionWhatsApp;

/*
| Correcciones pedidas en la presustentación:
|  - El documento solo lo cambia el super administrador.
|  - Una reserva confirmada ya no se cancela (política de no devoluciones).
|  - Cotización: tipo "Otro" escrito por el cliente y presupuesto mínimo de $5.000.000.
|  - La cotización se guarda y devuelve el mensaje para el WhatsApp de logística.
*/

function presusTipo(string $nombre): TipoEvento
{
    return TipoEvento::firstOrCreate(
        ['nombre_tipo_eves' => $nombre, 'modulo_tipo_eves' => 'social'],
        ['descripcion_eves' => $nombre]
    );
}

function presusCotizacion(array $sobre = []): array
{
    return array_merge([
        'id_tipo_eves' => presusTipo('Boda')->id_tipo_eves,
        'fecha_evento_rese' => now()->addDays(30)->toDateString(),
        'invitados_rese' => 120,
        'presupuesto_rese' => 18000000,
        'ubicacion_rese' => 'Salón Cristal, Sogamoso',
        'Observaciones_rese' => 'Decoración en tonos blancos',
    ], $sobre);
}

/* ---------------- Documento ---------------- */

it('el usuario no puede cambiar su documento desde el perfil, pero sí sus otros datos', function () {
    $usuario = userWithRole('cliente');
    $documento = (string) $usuario->documento_u;

    $this->actingAs($usuario)->putJson('/api/perfil', ['documento_u' => '99887766'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('documento_u');
    expect((string) $usuario->fresh()->documento_u)->toBe($documento);

    // Si el formulario envía el mismo documento junto a otros cambios, se acepta.
    $this->actingAs($usuario)->putJson('/api/perfil', ['documento_u' => $documento, 'ciudad_u' => 'Sogamoso'])
        ->assertOk();
    expect($usuario->fresh()->ciudad_u)->toBe('Sogamoso');
});

it('un admin de módulo no cambia el documento de un usuario; el super administrador sí', function () {
    $admin = userWithRole('adminSocial', 'social');
    $super = userWithRole('adminSocial', 'social');
    $super->roles()->attach(\App\Models\Role::firstOrCreate(['nombre_rol' => 'adminDeportivo'])->id_rol, ['contexto' => 'deportivo']);
    $cliente = userWithRole('cliente', 'social');

    $this->actingAs($admin)->putJson("/api/users/{$cliente->id_u}", ['documento_u' => '1057000111'])
        ->assertForbidden();

    app('auth')->forgetGuards();
    $this->actingAs($super)->putJson("/api/users/{$cliente->id_u}", ['documento_u' => '1057000111'])
        ->assertOk();
    expect((string) $cliente->fresh()->documento_u)->toBe('1057000111');
});

/* ---------------- Reservas confirmadas ---------------- */

it('el cliente puede cancelar una reserva pendiente pero no una confirmada', function () {
    $cliente = userWithRole('cliente');
    $this->actingAs($cliente)->postJson('/api/reservas', presusCotizacion())->assertCreated();
    $reserva = Reserva::latest('id_rese')->first();

    $reserva->update(['estado_rese' => 'confirmada']);
    $this->actingAs($cliente)->postJson("/api/reservas/{$reserva->id_rese}/cancelar")
        ->assertStatus(422)
        ->assertJsonPath('message', fn ($m) => str_contains($m, 'no se puede cancelar ni tiene devolución'));
    expect($reserva->fresh()->estado_rese)->toBe('confirmada');

    $reserva->update(['estado_rese' => 'pendiente']);
    $this->actingAs($cliente)->postJson("/api/reservas/{$reserva->id_rese}/cancelar")->assertOk();
});

/* ---------------- Cotización: "Otro" y presupuesto ---------------- */

it('exige escribir el tipo cuando el cliente elige "Otro" y lo guarda', function () {
    $cliente = userWithRole('cliente');
    $otro = presusTipo('Otro');

    $this->actingAs($cliente)->postJson('/api/reservas', presusCotizacion(['id_tipo_eves' => $otro->id_tipo_eves]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('tipo_evento_otro_rese');

    $this->actingAs($cliente)->postJson('/api/reservas', presusCotizacion([
        'id_tipo_eves' => $otro->id_tipo_eves,
        'tipo_evento_otro_rese' => 'Fiesta de jubilación',
    ]))->assertCreated()
        ->assertJsonPath('reserva.tipo_evento_otro_rese', 'Fiesta de jubilación');
});

it('ignora el texto "Otro" si el tipo elegido no es Otro', function () {
    $cliente = userWithRole('cliente');

    $this->actingAs($cliente)->postJson('/api/reservas', presusCotizacion(['tipo_evento_otro_rese' => 'Algo raro']))
        ->assertCreated();
    expect(Reserva::latest('id_rese')->value('tipo_evento_otro_rese'))->toBeNull();
});

it('el presupuesto mínimo es de 5 millones y acepta un valor escrito por el cliente', function () {
    $cliente = userWithRole('cliente');

    $this->actingAs($cliente)->postJson('/api/reservas', presusCotizacion(['presupuesto_rese' => 4999999]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('presupuesto_rese');

    $this->actingAs($cliente)->postJson('/api/reservas', presusCotizacion(['presupuesto_rese' => 7350000]))
        ->assertCreated();
    expect((float) Reserva::latest('id_rese')->value('presupuesto_rese'))->toBe(7350000.0);
});

it('"Tu visión" es opcional al cotizar', function () {
    $cliente = userWithRole('cliente');

    $this->actingAs($cliente)->postJson('/api/reservas', presusCotizacion(['Observaciones_rese' => '']))
        ->assertCreated();
});

/* ---------------- WhatsApp de logística ---------------- */

it('guarda la cotización y devuelve el mensaje completo para el WhatsApp de logística', function () {
    config(['services.whatsapp_logistica' => '573001112233']);
    $cliente = userWithRole('cliente');
    $servicio = \App\Models\Servicio::create(['nombre_s' => 'DJ y sonido profesional']);
    $otro = presusTipo('Otro');

    $respuesta = $this->actingAs($cliente)->postJson('/api/reservas', presusCotizacion([
        'id_tipo_eves' => $otro->id_tipo_eves,
        'tipo_evento_otro_rese' => 'Aniversario de empresa',
        'presupuesto_rese' => 12500000,
        'hora_aprox_rese' => '19:00',
        'duracion_horas_rese' => 6,
        'servicios_solicitados' => [['id_s' => $servicio->id_s]],
        'contacto' => ['nombre' => 'Laura', 'apellido' => 'Gómez', 'telefono' => '3124587410', 'correo' => 'laura@correo.test'],
    ]))->assertCreated();

    $reserva = Reserva::latest('id_rese')->first();
    $mensaje = $respuesta->json('whatsapp.mensaje');

    expect($respuesta->json('whatsapp.numero'))->toBe('573001112233')
        ->and($respuesta->json('whatsapp.url'))->toStartWith('https://api.whatsapp.com/send?phone=573001112233&text=')
        ->and($mensaje)->toContain('Solicitud N.º ' . $reserva->id_rese)
        ->toContain('Laura Gómez')
        ->toContain('3124587410')
        ->toContain('laura@correo.test')
        ->toContain('Otro: Aniversario de empresa')
        ->toContain('Invitados: 120')
        ->toContain('Salón Cristal, Sogamoso')
        ->toContain('$12.500.000 COP')
        ->toContain('Hora aproximada: 19:00')
        ->toContain('Duración: 6 horas')
        ->toContain('DJ y sonido profesional')
        ->toContain('Decoración en tonos blancos');

    // También quedó guardada para el administrador.
    expect($reserva->estado_rese)->toBe('pendiente')
        ->and($reserva->gestion)->not->toBeNull();
});

it('el número de WhatsApp de logística se toma de la configuración', function () {
    config(['services.whatsapp_logistica' => '+57 317 703 7517']);
    expect(CotizacionWhatsApp::numero())->toBe('573177037517');
});
