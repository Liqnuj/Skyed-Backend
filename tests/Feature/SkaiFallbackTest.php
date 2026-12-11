<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

// Respuesta mínima válida de Gemini.
function respuestaGemini(string $texto): array
{
    return ['candidates' => [['content' => ['parts' => [['text' => $texto]]]]]];
}

function errorGemini(int $codigo, string $status, string $mensaje = 'error'): array
{
    return ['error' => ['code' => $codigo, 'status' => $status, 'message' => $mensaje]];
}

beforeEach(function () {
    // Sin esperas reales entre reintentos.
    Sleep::fake();

    config([
        'services.gemini.key' => 'test-api-key',
        'services.gemini.model' => 'modelo-principal',
        'services.gemini.fallback_model' => 'modelo-respaldo',
        'services.gemini.thinking_level' => 'minimal',
        'services.gemini.max_tokens' => 100,
        'services.gemini.timeout' => 25,
        // Sin Groq salvo en las pruebas que lo activan.
        'services.groq.key' => null,
        'services.groq.model' => 'modelo-groq',
        'services.groq.url' => 'https://groq.test/openai/v1',
    ]);
});

it('envia el nivel de thinking configurado al modelo principal', function () {
    Http::fake(['*modelo-principal:generateContent' => Http::response(respuestaGemini('ok'))]);

    $this->postJson('/api/asistente', ['message' => 'hola'])
        ->assertOk()
        ->assertJson(['reply' => 'ok']);

    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'modelo-principal')
        && $r['generationConfig']['thinkingConfig']['thinkingLevel'] === 'minimal');
});

it('usa el modelo de respaldo cuando el principal sigue saturado', function () {
    Http::fake([
        '*modelo-principal:generateContent' => Http::response(errorGemini(503, 'UNAVAILABLE'), 503),
        '*modelo-respaldo:generateContent' => Http::response(respuestaGemini('desde el respaldo')),
    ]);

    $this->postJson('/api/asistente', ['message' => 'hola'])
        ->assertOk()
        ->assertJson(['reply' => 'desde el respaldo']);

    // El respaldo no recibe thinkingConfig (no todos los modelos lo aceptan).
    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'modelo-respaldo')
        && !isset($r['generationConfig']['thinkingConfig']));
});

it('usa el modelo de respaldo cuando el principal no responde a tiempo', function () {
    Http::fake([
        '*modelo-principal:generateContent' => Http::failedConnection('cURL error 28: Operation timed out'),
        '*modelo-respaldo:generateContent' => Http::response(respuestaGemini('a tiempo')),
    ]);

    $this->postJson('/api/asistente', ['message' => 'hola'])
        ->assertOk()
        ->assertJson(['reply' => 'a tiempo']);
});

it('reintenta sin thinking si el modelo no acepta ese nivel', function () {
    Http::fake([
        '*modelo-principal:generateContent' => Http::sequence()
            ->push(errorGemini(400, 'INVALID_ARGUMENT', 'Thinking level MINIMAL is not supported for this model.'), 400)
            ->push(respuestaGemini('sin thinking')),
    ]);

    $this->postJson('/api/asistente', ['message' => 'hola'])
        ->assertOk()
        ->assertJson(['reply' => 'sin thinking']);
});

it('responde en modo sin conexion (sin error) si ningun modelo esta disponible', function () {
    Http::fake([
        '*' => Http::response(errorGemini(503, 'UNAVAILABLE'), 503),
    ]);

    $this->postJson('/api/asistente', ['message' => 'hola'])
        ->assertOk()
        ->assertJsonPath('modo', 'sin_conexion')
        ->assertJsonMissingPath('error');
});

it('responde en modo sin conexion sin traza si no hay conexion con Google', function () {
    Http::fake(['*' => Http::failedConnection()]);

    $this->postJson('/api/asistente', ['message' => 'hola'])
        ->assertOk()
        ->assertJsonMissingPath('exception')
        ->assertJsonPath('modo', 'sin_conexion');
});

it('usa Groq cuando Gemini falla y hay GROQ_API_KEY', function () {
    config(['services.groq.key' => 'clave-groq']);

    Http::fake([
        '*generateContent' => Http::response(errorGemini(403, 'PERMISSION_DENIED', 'API key was reported as leaked'), 403),
        'groq.test/*' => Http::response(['choices' => [['message' => ['content' => 'respuesta de Groq']]]]),
    ]);

    $this->postJson('/api/asistente', ['message' => '¿cómo me inscribo?'])
        ->assertOk()
        ->assertJson(['reply' => 'respuesta de Groq'])
        ->assertJsonMissingPath('modo');

    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'groq.test/openai/v1/chat/completions')
        && $r->hasHeader('Authorization', 'Bearer clave-groq')
        && $r['model'] === 'modelo-groq'
        && $r['messages'][0]['role'] === 'system'
        && end($r->data()['messages'])['content'] === '¿cómo me inscribo?');
});

it('usa solo Groq si no hay clave de Gemini', function () {
    config(['services.gemini.key' => null, 'services.groq.key' => 'clave-groq']);

    Http::fake(['groq.test/*' => Http::response(['choices' => [['message' => ['content' => 'solo Groq']]]])]);

    $this->postJson('/api/asistente', ['message' => 'hola'])
        ->assertOk()
        ->assertJson(['reply' => 'solo Groq']);

    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'generativelanguage'));
});

it('sin ninguna clave responde con el Centro de Ayuda y sin llamar a internet', function () {
    config(['services.gemini.key' => null, 'services.groq.key' => null]);
    Http::fake();

    $categoria = \App\Models\AyudaCategoria::create([
        'nombre_ayc' => 'Reservas', 'slug_ayc' => 'reservas-skai', 'modulo_ayc' => 'social', 'orden_ayc' => 1, 'activa_ayc' => true,
    ]);
    \App\Models\AyudaArticulo::create([
        'id_ayc' => $categoria->id_ayc, 'titulo_aya' => 'Cómo cancelar una reserva', 'slug_aya' => 'como-cancelar-una-reserva',
        'resumen_aya' => 'Puedes cancelar mientras esté pendiente o confirmada.', 'contenido_aya' => 'Entra a tu perfil, pestaña Reservas.',
        'palabras_clave_aya' => 'cancelar, reserva', 'modulo_aya' => 'social', 'audiencia_aya' => 'publico', 'estado_aya' => 'publicado',
    ]);

    $respuesta = $this->postJson('/api/asistente', ['message' => '¿Puedo cancelar mi reserva?', 'context' => 'social'])
        ->assertOk()
        ->assertJsonPath('modo', 'sin_conexion')
        ->json('reply');

    expect($respuesta)->toContain('Cómo cancelar una reserva')
        ->toContain('[[Leer la guía|/social/ayuda/articulo/como-cancelar-una-reserva]]');

    Http::assertNothingSent();
});

it('sin ninguna clave saluda y ofrece botones del modulo', function () {
    config(['services.gemini.key' => null, 'services.groq.key' => null]);

    $respuesta = $this->postJson('/api/asistente', ['message' => 'Hola', 'context' => 'deportivo'])
        ->assertOk()
        ->json('reply');

    expect($respuesta)->toContain('Soy SKAI')->toContain('[[Ver eventos|/deportivo/eventos]]');
});

it('sin ninguna clave guia paso a paso las preguntas frecuentes', function (string $pregunta, string $contexto, string $esperado, string $boton) {
    config(['services.gemini.key' => null, 'services.groq.key' => null]);

    $respuesta = $this->postJson('/api/asistente', ['message' => $pregunta, 'context' => $contexto])
        ->assertOk()
        ->assertJsonPath('modo', 'sin_conexion')
        ->json('reply');

    expect($respuesta)->toContain($esperado)->toContain($boton);
})->with([
    ['¿Cómo hago una reserva?', 'social', 'Enviar solicitud', '[[Reservar mi evento|/social/reservar]]'],
    ['quiero inscribirme a una carrera', 'deportivo', 'Inscribirme', '[[Ver eventos|/deportivo/eventos]]'],
    ['olvidé mi contraseña', 'general', 'código de 6 dígitos', '[[Recuperar contraseña|/recuperar]]'],
    ['¿cómo creo una cuenta?', 'general', 'Crear cuenta', '[[Crear cuenta|/registro]]'],
    ['quiero poner una queja', 'social', 'Radicar solicitud', '[[Radicar PQRS|/social/pqr]]'],
]);
