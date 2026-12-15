<?php

use App\Models\Pqr;
use App\Models\User;

/*
 * El panel deportivo usa el mismo gestor de PQR que el social. Antes,
 * abrir / iniciar gestión / resolver pedían siempre adminSocial y el admin
 * deportivo recibía "No tienes permisos" (403) en sus propias PQR.
 */

function pqrDelModulo(string $contexto): Pqr
{
    $usuario = User::factory()->create();

    return Pqr::create([
        'tipo_pqr' => Pqr::TIPOS[0],
        'asunto_pqr' => 'Consulta sobre la inscripción',
        'mensaje_pqr' => 'No me llegó el correo con el código QR.',
        'estado_pqr' => 'abierto',
        'creado_en_pqr' => now(),
        'id_u' => $usuario->id_u,
        'contexto_pqr' => $contexto,
    ]);
}

it('el admin deportivo gestiona de principio a fin una PQR deportiva', function () {
    $admin = userWithRole('adminDeportivo', 'deportivo');
    $pqr = pqrDelModulo('deportivo');

    $this->actingAs($admin, 'sanctum')->postJson("/api/pqr/{$pqr->id_pqr}/abrir")->assertOk();
    $this->actingAs($admin, 'sanctum')->postJson("/api/pqr/{$pqr->id_pqr}/iniciar-gestion")->assertOk();
    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/pqr/{$pqr->id_pqr}/resolver", ['respuesta' => 'Te reenviamos el correo con tu código QR.'])
        ->assertOk();

    expect($pqr->fresh()->estado_pqr)->toBe('resuelto');
});

it('el admin deportivo no puede gestionar una PQR del módulo social', function () {
    $admin = userWithRole('adminDeportivo', 'deportivo');
    $pqr = pqrDelModulo('social');

    $this->actingAs($admin, 'sanctum')->postJson("/api/pqr/{$pqr->id_pqr}/abrir")->assertForbidden();
    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/pqr/{$pqr->id_pqr}/resolver", ['respuesta' => 'Respuesta que no debería guardarse.'])
        ->assertForbidden();
});

it('el admin social sigue gestionando sus PQR sociales', function () {
    $admin = userWithRole('adminSocial', 'social');
    $pqr = pqrDelModulo('social');

    $this->actingAs($admin, 'sanctum')->postJson("/api/pqr/{$pqr->id_pqr}/abrir")->assertOk();
    expect($pqr->fresh()->estado_pqr)->toBe('en_revision');
});
