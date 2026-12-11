<?php

namespace App\Http\Controllers;

use App\Support\SkaiConocimiento;
use App\Support\SkaiSinConexion;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Backend del asistente virtual SKAI.
 *
 * Orden de respuesta (lo que primero funcione):
 *   1. Gemini (GEMINI_API_KEY), con su modelo de respaldo.
 *   2. Groq (GROQ_API_KEY), otro servicio con plan gratuito, por si Gemini
 *      falla o su clave fue revocada.
 *   3. Modo sin conexión (SkaiSinConexion): artículos del Centro de Ayuda y
 *      próximos eventos reales. El chat nunca queda mostrando un error.
 *
 * Migrado desde el prototipo original en PHP plano (api/asistente.php)
 * que vivía fuera de Laravel. La lógica (system prompt, historial,
 * llamada a Gemini) es la misma; lo único que cambia es que ahora
 * corre dentro de la app (validación con FormRequest-style, Http
 * facade en lugar de cURL crudo, y la API key sale del .env en vez de
 * estar escrita en el código).
 */
class SkaiController extends Controller
{
    public function responder(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => 'required|string|max:1000',
            'context' => 'sometimes|string|in:general,social,deportivo',
            'history' => 'sometimes|array|max:20',
            'history.*.role' => 'required_with:history|string|in:user,assistant',
            'history.*.content' => 'required_with:history|string',
            // Página en la que está la persona (p. ej. "/deportivo/eventos").
            'ruta' => 'sometimes|nullable|string|max:200',
        ]);

        // Preguntas que claramente no son de SKYED (la hora, una suma...):
        // se responden sin consultar a la IA.
        $fueraDeTema = SkaiConocimiento::fueraDeTema($validated['message'], $validated['context'] ?? 'general');
        if ($fueraDeTema !== null) {
            return response()->json(['reply' => $fueraDeTema]);
        }

        // Peor caso: el modelo principal agota su timeout y luego responde
        // el de respaldo (ver pedirAGemini). Le damos margen a PHP para que
        // eso no termine en un error fatal por tiempo máximo de ejecución.
        set_time_limit(100);

        $userMessage = trim($validated['message']);
        $context = $validated['context'] ?? 'general';
        $history = $validated['history'] ?? [];
        $ruta = $validated['ruta'] ?? null;

        // La ruta es pública, pero si llega el token se sabe quién pregunta:
        // así SKAI explica lo que esa persona puede hacer (participante,
        // cliente o administrador) y no le ofrece paneles a los que no entra.
        $usuario = $request->user('sanctum');
        $roles = $usuario ? $usuario->roles->pluck('nombre_rol')->unique()->values()->all() : [];
        $eventos = SkaiConocimiento::proximosEventos();

        $claveGemini = config('services.gemini.key');
        $claveGroq = config('services.groq.key');

        if (!$claveGemini && !$claveGroq) {
            Log::warning('SKAI: no hay GEMINI_API_KEY ni GROQ_API_KEY; responde en modo sin conexión.');

            return $this->sinConexion($userMessage, $context, $usuario, $eventos);
        }

        $systemPrompt = SkaiConocimiento::instrucciones($context, $usuario?->nombre_u, $roles, $ruta, $eventos);

        // Solo los últimos 10 turnos, igual que el prototipo original,
        // para no gastar tokens de más.
        $recentHistory = array_slice($history, -10);

        $replyText = null;

        if ($claveGemini) {
            $replyText = $this->responderConGemini($claveGemini, $systemPrompt, $recentHistory, $userMessage);
        }

        if ($replyText === null && $claveGroq) {
            $replyText = $this->responderConGroq($claveGroq, $systemPrompt, $recentHistory, $userMessage);
        }

        if ($replyText === null) {
            return $this->sinConexion($userMessage, $context, $usuario, $eventos);
        }

        if ($replyText === '') {
            // Puede pasar si el modelo bloqueó la respuesta (finishReason: SAFETY).
            $replyText = 'No obtuve una respuesta clara, ¿puedes reformular tu pregunta?';
        }

        // Solo quedan los botones que llevan a páginas que existen y a las
        // que esta persona puede entrar (el modelo podría inventar rutas).
        $replyText = SkaiConocimiento::limpiarEnlaces($replyText, $roles, $eventos);

        return response()->json(['reply' => $replyText]);
    }

    /**
     * Respuesta sin IA: Centro de Ayuda + eventos reales. "modo" le permite
     * al frontend (o a quien revise la red) saber que no respondió la IA.
     */
    private function sinConexion(string $mensaje, string $contexto, $usuario, array $eventos): JsonResponse
    {
        return response()->json([
            'reply' => SkaiSinConexion::responder($mensaje, $contexto, $usuario, $eventos),
            'modo' => 'sin_conexion',
        ]);
    }

    /** @return string|null texto de la respuesta, o null si Gemini no respondió bien */
    private function responderConGemini(string $apiKey, string $systemPrompt, array $history, string $userMessage): ?string
    {
        $contents = [];
        foreach ($history as $turn) {
            $contents[] = [
                'role' => $turn['role'] === 'assistant' ? 'model' : 'user',
                'parts' => [['text' => (string) $turn['content']]],
            ];
        }

        $contents[] = [
            'role' => 'user',
            'parts' => [['text' => $userMessage]],
        ];

        $payload = [
            'contents' => $contents,
            'systemInstruction' => [
                'parts' => [['text' => $systemPrompt]],
            ],
            'generationConfig' => [
                'maxOutputTokens' => config('services.gemini.max_tokens'),
            ],
        ];

        $response = $this->pedirAGemini($apiKey, $payload);
        $data = $response?->json();

        if (!$response || !$response->ok() || !isset($data['candidates'][0]['content']['parts'])) {
            return null;
        }

        $texto = '';
        foreach ($data['candidates'][0]['content']['parts'] as $part) {
            if (isset($part['text'])) {
                $texto .= $part['text'];
            }
        }

        return $texto;
    }

    /**
     * Groq usa el formato de OpenAI (chat/completions). Tiene plan gratuito
     * con límite de peticiones por minuto, suficiente para SKAI.
     *
     * @return string|null texto de la respuesta, o null si Groq no respondió bien
     */
    private function responderConGroq(string $apiKey, string $systemPrompt, array $history, string $userMessage): ?string
    {
        $messages = [['role' => 'system', 'content' => $systemPrompt]];
        foreach ($history as $turn) {
            $messages[] = [
                'role' => $turn['role'] === 'assistant' ? 'assistant' : 'user',
                'content' => (string) $turn['content'],
            ];
        }
        $messages[] = ['role' => 'user', 'content' => $userMessage];

        try {
            $response = Http::withToken($apiKey)
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(max(5, (int) config('services.groq.timeout')))
                ->retry(2, 600, function ($exception) {
                    return $exception instanceof RequestException
                        && in_array($exception->response->status(), [429, 503], true);
                }, throw: false)
                ->post(rtrim((string) config('services.groq.url'), '/') . '/chat/completions', [
                    'model' => config('services.groq.model'),
                    'messages' => $messages,
                    'max_tokens' => (int) config('services.groq.max_tokens'),
                    'temperature' => 0.4,
                ]);
        } catch (ConnectionException $e) {
            Log::error('SKAI: no se pudo conectar con Groq: ' . $e->getMessage());

            return null;
        }

        $texto = $response->json('choices.0.message.content');

        if (!$response->ok() || !is_string($texto)) {
            Log::warning('SKAI: respuesta inesperada de Groq', [
                'status' => $response->status(),
                'body' => $response->json(),
            ]);

            return null;
        }

        return trim($texto);
    }

    /**
     * Pide la respuesta al modelo principal y, si está saturado, tarda
     * demasiado o ya no existe, al modelo de respaldo. Devuelve la última
     * respuesta obtenida (aunque sea de error) o null si ningún intento
     * llegó a conectarse con Google.
     *
     * Antes había un solo intento con timeout de 12 s: los modelos 3.x
     * "piensan" antes de responder y con el prompt completo + historial
     * superaban ese límite, por eso el chat decía "No se pudo conectar"
     * y al rato (con Gemini menos cargado) volvía a funcionar.
     */
    private function pedirAGemini(string $apiKey, array $payload): ?Response
    {
        $principal = config('services.gemini.model');
        $respaldo = config('services.gemini.fallback_model');
        $timeout = max(5, (int) config('services.gemini.timeout'));
        $thinking = config('services.gemini.thinking_level');

        $conThinking = $payload;
        if ($thinking) {
            $conThinking['generationConfig']['thinkingConfig'] = ['thinkingLevel' => $thinking];
        }

        $response = $this->llamarModelo($apiKey, $principal, $conThinking, $timeout);

        // No todos los modelos aceptan cualquier nivel de "thinking"
        // (p. ej. algunos rechazan "minimal" con 400): reintentamos sin él.
        if ($thinking && $response?->status() === 400
            && str_contains(strtolower((string) $response->json('error.message')), 'thinking')) {
            $response = $this->llamarModelo($apiKey, $principal, $payload, $timeout);
        }

        $debeUsarRespaldo = !$response || in_array($response->status(), [404, 429, 500, 502, 503, 504], true);

        if ($respaldo && $respaldo !== $principal && $debeUsarRespaldo) {
            Log::info("SKAI: usando el modelo de respaldo {$respaldo}", [
                'motivo' => $response ? $response->status() : 'sin conexión / timeout',
            ]);

            $respuestaRespaldo = $this->llamarModelo($apiKey, $respaldo, $payload, min($timeout, 15));

            // Si el respaldo tampoco conectó, conservamos el error del principal.
            $response = $respuestaRespaldo ?? $response;
        }

        if ($response && !$response->ok()) {
            Log::warning('SKAI: respuesta inesperada de Gemini', [
                'status' => $response->status(),
                'body' => $response->json(),
            ]);
        }

        return $response;
    }

    /**
     * Una llamada a un modelo concreto. Reintenta una vez los picos de
     * demanda (429/503); devuelve null si no hubo conexión o se agotó el
     * tiempo de espera.
     */
    private function llamarModelo(string $apiKey, string $modelo, array $payload, int $timeout): ?Response
    {
        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$modelo}:generateContent";

        try {
            return Http::withHeaders([
                'Content-Type' => 'application/json',
                'x-goog-api-key' => $apiKey,
            ])
                ->connectTimeout(5)
                ->timeout($timeout)
                // throw: false => al agotar los intentos devolvemos la última
                // respuesta (503/429) para manejarla, en vez de lanzar una
                // RequestException sin capturar (500 con traza).
                ->retry(2, 600, function ($exception) {
                    return $exception instanceof RequestException
                        && in_array($exception->response->status(), [429, 503], true);
                }, throw: false)
                ->post($url, $payload);
        } catch (ConnectionException $e) {
            Log::error("SKAI: no se pudo conectar con Gemini ({$modelo}): " . $e->getMessage());

            return null;
        }
    }
}
