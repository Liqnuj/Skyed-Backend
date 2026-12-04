<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use Illuminate\Support\Facades\Password;
use App\Mail\CodigoVerificacionMail;
use App\Models\User;
use App\Models\Role;
use App\Support\ReglasUsuario;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use Carbon\Carbon;

class AuthController extends Controller
{
    /**
     * Iniciar sesión
     */
        public function login(LoginRequest $request): JsonResponse
    {
        $user = ReglasUsuario::buscarPorIdentificacion($request->identificacion);

        if (!$user || !Hash::check($request->contrasena_u, $user->contrasena_u)) {
            return response()->json([
                'message' => 'Correo, documento o contraseña incorrectos'
            ], 401);
        }

        // FIX: una cuenta desactivada (por el propio usuario desde su
        // perfil o por un administrador) podía volver a iniciar sesión.
        if ($user->estado_u === 'inactivo') {
            return response()->json([
                'message' => 'Tu cuenta está desactivada. Comunícate con el administrador de Skyed para reactivarla.'
            ], 403);
        }

        $token = $user->createToken('skyed-token')->plainTextToken;

        return response()->json([
            'message' => 'Inicio de sesión exitoso',
            'token' => $token,
            'user' => $this->formatUser($user),
        ]);
    }

    /**
     * Registro público (autoservicio de participantes/clientes).
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $contexto = $validated['contexto'] ?? 'deportivo';
        // El captcha ya se validó: no es un dato del usuario.
        unset($validated['contexto'], $validated['captcha'], $validated['captcha_id']);

        // Las casillas se guardan como columnas propias, con la fecha de aceptación
        unset($validated['acepta_terminos'], $validated['acepta_privacidad']);
        $validated['acepta_terminos_u'] = true;
        $validated['terminos_aceptados_en'] = now();
        $validated['acepta_privacidad_u'] = true;
        $validated['privacidad_aceptada_en'] = now();

        $validated['contrasena_u'] = Hash::make($validated['contrasena_u']);
        $validated['estado_u'] = 'activo';
        $validated['rh_u'] = 'N/A';

        $user = User::create($validated);

        // Primero el rol del módulo desde el que se registró...
        $nombreRol = $contexto === 'social' ? 'cliente' : 'participante';
        $rol = Role::firstOrCreate(['nombre_rol' => $nombreRol]);
        $user->roles()->attach($rol->id_rol, ['contexto' => $contexto]);

        // ...y también el del otro módulo: con una sola cuenta puede inscribirse
        // en Deportivo y reservar en Social, y así cada panel lo ve con su rol.
        $user->asegurarRolesBase();

        $user->load('roles');

        $token = $user->createToken('skyed-token')->plainTextToken;

        return response()->json([
            'message' => 'Registro exitoso',
            'token' => $token,
            'user' => $this->formatUser($user),
        ], 201);
    }

    /**
     * Solicitar enlace/código de recuperación de contraseña.
     */
    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        $user = ReglasUsuario::buscarPorCorreo($request->correo_u);

        if (!$user) {
            return response()->json([
                'message' => 'Si el correo existe, se enviaron instrucciones de recuperación'
            ]);
        }

        $token = Str::random(64);

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $user->correo_u],
            [
                'token' => Hash::make($token),
                'created_at' => now(),
            ]
        );

        $frontendUrl = config('app.frontend_reset_url', env('FRONTEND_URL', 'http://localhost:5173'));
        $resetLink = "{$frontendUrl}/reset-password?token={$token}&email=" . urlencode($user->correo_u);

        Mail::raw(
            "Hola {$user->nombre_u},\n\n" .
            "Recibimos una solicitud para restablecer tu contraseña en SkyEd.\n" .
            "Usa este enlace (válido por 60 minutos):\n{$resetLink}\n\n" .
            "Si no fuiste tú, ignora este correo.",
            function ($message) use ($user) {
                $message->to($user->correo_u)
                    ->subject('Recuperación de contraseña - SkyEd');
            }
        );

        return response()->json([
            'message' => 'Si el correo existe, se enviaron instrucciones de recuperación'
        ]);
    }

    /**
     * Verificar que el código de 6 dígitos sea correcto antes de cambiar contraseña
     */
    public function verificarCodigo(Request $request): JsonResponse
    {
        // La recuperación es solo por correo (se quitó la opción por documento).
        $request->validate([
            'correo_u' => 'required|email',
            'token' => 'required|string',
        ], [
            'correo_u.required' => 'El correo es obligatorio.',
            'correo_u.email' => 'Ingresa un correo electrónico válido.',
        ]);

        $user = $this->usuarioDeRecuperacion($request->only(['correo_u']));

        if ($error = $this->validarCodigoRecuperacion($user, $request->token)) {
            return $error;
        }

        return response()->json(['message' => 'Código válido'], 200);
    }

    /**
     * Restablecer la contraseña con el token recibido por correo.
     */
    /**
     * Restablecer la contraseña con el token recibido por correo.
     */
    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $user = $this->usuarioDeRecuperacion($validated);

        if ($error = $this->validarCodigoRecuperacion($user, $validated['token'])) {
            return $error;
        }

        if (Hash::check($validated['contrasena_u'], $user->contrasena_u)) {
            return response()->json([
                'message' => 'La nueva contraseña no puede ser igual a la contraseña actual.'
            ], 400);
        }

        $historial = DB::table('historial_contrasena')
                        ->where('id_u', $user->id_u)
                        ->orderBy('created_at', 'desc')
                        ->take(3) 
                        ->get();

        foreach ($historial as $registro) {
            if (Hash::check($validated['contrasena_u'], $registro->contrasena_hash)) {
                return response()->json([
                    'message' => 'No puedes reutilizar contraseñas recientes. Por favor, elige una nueva.'
                ], 400);
            }
        }

        DB::table('historial_contrasena')->insert([
            'id_u' => $user->id_u,
            'contrasena_hash' => $user->contrasena_u,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user->contrasena_u = Hash::make($validated['contrasena_u']);
        $user->codigo = null;
        $user->codigo_expira_at = null;
        $user->save();
        
        $user->tokens()->delete();
        RateLimiter::clear($this->claveIntentosCodigo($user));

        return response()->json([
            'message' => 'Contraseña actualizada correctamente'
        ], 200);
    }

    /**
     * Obtener el usuario autenticado
     */
    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => $this->formatUser($request->user()),
        ]);
    }

    /**
     * Cerrar sesión
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Sesión cerrada correctamente'
        ]);
    }

    /**
     * Enviar código de recuperación
     */
    public function enviarCodigoRecuperacion(ForgotPasswordRequest $request)
    {
        $user = ReglasUsuario::buscarPorCorreo($request->correo_u);

        if (!$user) {
            return response()->json(['message' => 'El correo no está registrado en Skyed'], 404);
        }

        // random_int es criptográficamente seguro; rand() es predecible.
        $codigoGenerado = random_int(100000, 999999);
        $user->codigo = $codigoGenerado;
        $user->codigo_expira_at = now()->addMinutes(15);
        $user->save();
        RateLimiter::clear($this->claveIntentosCodigo($user));
        
        try {
            Mail::to($user->correo_u)->send(new CodigoVerificacionMail((string)$codigoGenerado));
            
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'No hay conexión a internet o el servidor de correos no responde. Por favor, intenta de nuevo.'
            ], 500);
        }
        return response()->json([
            'message' => 'Código de verificación enviado con éxito'
        ], 200);
    }

    /**
     * Valida el código de recuperación de 6 dígitos. Devuelve la respuesta
     * de error, o null si el código es correcto y vigente.
     *
     * Tras 5 intentos fallidos el código se invalida: así no se puede
     * adivinar por fuerza bruta aunque se cambie de IP (el throttle de la
     * ruta solo limita por IP).
     */
    private function validarCodigoRecuperacion(?User $user, string $token): ?JsonResponse
    {
        $incorrecto = response()->json([
            'message' => 'El código ingresado es incorrecto o no existe'
        ], 400);

        if (!$user || !$user->codigo) {
            return $incorrecto;
        }

        $clave = $this->claveIntentosCodigo($user);

        if (!hash_equals((string) $user->codigo, trim($token))) {
            RateLimiter::hit($clave, 15 * 60);

            if (RateLimiter::attempts($clave) >= 5) {
                $user->codigo = null;
                $user->codigo_expira_at = null;
                $user->save();
                RateLimiter::clear($clave);

                return response()->json([
                    'message' => 'Demasiados intentos fallidos. Por seguridad el código se anuló: solicita uno nuevo.'
                ], 429);
            }

            return $incorrecto;
        }

        if (!$user->codigo_expira_at || now()->greaterThan($user->codigo_expira_at)) {
            return response()->json([
                'message' => 'El código ha expirado. Por favor, solicita uno nuevo.'
            ], 400);
        }

        return null;
    }

    /** Quién recupera la contraseña: se identifica solo con su correo. */
    private function usuarioDeRecuperacion(array $datos): ?User
    {
        return empty($datos['correo_u'])
            ? null
            : ReglasUsuario::buscarPorCorreo((string) $datos['correo_u']);
    }

    private function claveIntentosCodigo(User $user): string
    {
        return 'codigo-recuperacion:' . $user->id_u;
    }

    /**
     * Formato consistente del usuario para las respuestas de auth.
     */
    private function formatUser(User $user): array
    {
        return [
            'id_u' => $user->id_u,
            'nombre_u' => $user->nombre_u,
            'apellido_u' => $user->apellido_u,
            'correo_u' => $user->correo_u,
            'ciudad_u' => $user->ciudad_u,
            'telefono_u' => $user->telefono_u,
            'tipo_documento_u' => $user->tipo_documento_u,
            'rh_u' => $user->rh_u,
            'documento_u' => $user->documento_u,
            'fecha_nacimiento_u' => $user->fecha_nacimiento_u,
            'foto_url' => $user->foto_u ? asset('storage/' . $user->foto_u) : null,
            'roles' => $user->roles->map(function ($role) {
                return [
                    'id_rol' => $role->id_rol,
                    'nombre_rol' => $role->nombre_rol,
                    'contexto' => $role->pivot->contexto,
                ];
            }),
        ];
    }

        /**
     * Actualizar los datos personales del usuario logueado
     * (autoservicio — no requiere rol de admin).
     */
    public function updatePerfil(Request $request): JsonResponse
    {
        $user = $request->user();

        // El documento no se cambia desde el perfil: solo el super administrador
        // puede corregirlo desde el panel de usuarios. Si el formulario lo envía
        // sin cambios se ignora; si intenta cambiarlo, se rechaza.
        $limpio = ReglasUsuario::limpiar($request->only(['tipo_documento_u', 'documento_u']), $user->tipo_documento_u);
        $cambiaDocumento = ($request->has('documento_u') && (string) ($limpio['documento_u'] ?? '') !== (string) $user->documento_u)
            || ($request->has('tipo_documento_u') && (string) $request->input('tipo_documento_u') !== (string) $user->tipo_documento_u);
        if ($cambiaDocumento) {
            return response()->json([
                'message' => 'El documento no se puede cambiar desde tu perfil. Si tiene un error, comunícate con el administrador.',
                'errors' => ['documento_u' => ['El documento no se puede cambiar desde tu perfil.']],
            ], 422);
        }
        $request->request->remove('documento_u');
        $request->request->remove('tipo_documento_u');

        // Mismas reglas que el registro antes de validar los datos del perfil.
        $request->merge(ReglasUsuario::limpiar($request->only([
            'nombre_u', 'apellido_u', 'telefono_u', 'correo_u', 'ciudad_u',
        ])));

        $validated = $request->validate([
            'nombre_u' => ['sometimes', 'required', 'string', 'max:50', 'regex:' . ReglasUsuario::NOMBRE],
            'apellido_u' => ['sometimes', 'required', 'string', 'max:50', 'regex:' . ReglasUsuario::NOMBRE],
            'correo_u' => ['sometimes', 'required', 'email', 'max:80', ReglasUsuario::correoUnico($user->id_u)],
            'telefono_u' => 'sometimes|required|digits_between:7,15|unique:usuario,telefono_u,' . $user->id_u . ',id_u',
            'ciudad_u' => 'sometimes|nullable|string|max:80',
            'rh_u' => 'sometimes|nullable|string|in:O+,O-,A+,A-,B+,B-,AB+,AB-',
            'fecha_nacimiento_u' => 'sometimes|required|date|after:1900-01-01|before_or_equal:' . ReglasUsuario::fechaMaximaNacimiento(),
        ], ReglasUsuario::mensajes());

        $user->update($validated);

        return response()->json([
            'message' => 'Perfil actualizado correctamente',
            'user' => $this->formatUser($user->fresh()->load('roles')),
        ]);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $request->validate([
            'contrasena_actual' => 'required|string',
            // Misma regla que el registro y la recuperación de contraseña.
            'nueva_contrasena' => array_merge(ReglasUsuario::contrasena(), ['different:contrasena_actual']),
        ], array_merge(ReglasUsuario::mensajes('nueva_contrasena'), [
            'contrasena_actual.required' => 'Escribe tu contraseña actual.',
            'nueva_contrasena.different' => 'La nueva contraseña debe ser distinta a la actual.',
        ]));

        $user = $request->user();

        if (!Hash::check($request->contrasena_actual, $user->contrasena_u)) {
            return response()->json([
                'message' => 'La contraseña actual es incorrecta'
            ], 400);
        }

        // No se puede reutilizar ninguna de las últimas 3 contraseñas (historial_contrasena).
        $recientes = DB::table('historial_contrasena')
            ->where('id_u', $user->id_u)
            ->latest('created_at')
            ->take(3)
            ->pluck('contrasena_hash');

        foreach ($recientes as $hash) {
            if (Hash::check($request->nueva_contrasena, $hash)) {
                return response()->json([
                    'message' => 'Por seguridad, no puedes usar una contraseña que ya hayas utilizado recientemente.'
                ], 400);
            }
        }

        // La contraseña que se reemplaza queda en el historial.
        DB::table('historial_contrasena')->insert([
            'id_u' => $user->id_u,
            'contrasena_hash' => $user->contrasena_u,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user->update([
            'contrasena_u' => Hash::make($request->nueva_contrasena)
        ]);

        // Cierra las demás sesiones; la actual se conserva si es un token guardado.
        $actual = $request->user()->currentAccessToken();
        $user->tokens()
            ->when($actual instanceof \Laravel\Sanctum\PersonalAccessToken, fn ($q) => $q->where('id', '!=', $actual->id))
            ->delete();

        return response()->json([
            'message' => 'Contraseña actualizada correctamente'
        ], 200);
    }

    /**
     * Subir/actualizar la foto de perfil del usuario logueado.
     */
    public function updateFoto(Request $request): JsonResponse
    {
        $request->validate([
            'foto' => 'required|image|mimes:jpg,jpeg,png,webp|max:3072',
        ], [
            'foto.uploaded' => 'El servidor no pudo recibir la foto. Intenta con otra imagen o reinicia "php artisan serve".',
            'foto.max' => 'La foto no debe superar 3 MB.',
            'foto.image' => 'El archivo debe ser una imagen.',
        ]);

        $user = $request->user();
        $archivo = $request->file('foto');

        // Borra la foto anterior si existía, para no dejar basura en el disco
        if ($user->foto_u) {
            Storage::disk('public')->delete($user->foto_u);
        }

        // extension() se deduce del contenido real del archivo, no del nombre que
        // manda el navegador (evita guardar algo como "foto.php").
        $nombreArchivo = uniqid() . '.' . $archivo->extension();
        $contenido = $archivo->get(); // lee el contenido en memoria, sin depender de getRealPath()

        Storage::disk('public')->put('fotos_perfil/' . $nombreArchivo, $contenido);
        $path = 'fotos_perfil/' . $nombreArchivo;

        $user->update(['foto_u' => $path]);

        return response()->json([
            'message' => 'Foto de perfil actualizada correctamente',
            'foto_url' => asset('storage/' . $path),
        ]);
    }


    public function desactivarCuenta(Request $request): JsonResponse
    {
        $user = $request->user();

        $user->estado_u = 'inactivo';
        $user->save();

        // Revoca todos los tokens activos, para cerrar sesión en todos lados
        $user->tokens()->delete();

        return response()->json([
            'message' => 'Cuenta desactivada correctamente'
        ]);
    }

    public function verificarContrasena(Request $request): JsonResponse
    {
        $request->validate(['contrasena_actual' => 'required|string']);

        // Comparamos lo que digitó el usuario con su contraseña actual en la base de datos
        if (!Hash::check($request->contrasena_actual, $request->user()->contrasena_u)) {
            return response()->json(['message' => 'La contraseña actual es incorrecta.'], 400);
        }

        return response()->json(['message' => 'Contraseña validada correctamente.'], 200);
    }

    // Método para el Paso 2 (Guardar la nueva contraseña validando el historial)
}