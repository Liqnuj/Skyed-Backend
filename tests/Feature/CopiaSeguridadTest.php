<?php

use App\Models\CopiaSeguridad;
use App\Models\Pqr;
use App\Models\User;
use App\Support\CatalogoCopias;
use App\Support\GestorCopias;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
});

function superAdminDeCopias(): User
{
    $usuario = userWithRole('adminSocial', 'social');
    $rol = \App\Models\Role::firstOrCreate(['nombre_rol' => 'adminDeportivo']);
    $usuario->roles()->attach($rol->id_rol, ['contexto' => 'deportivo']);

    return $usuario;
}

function pqrDePrueba(User $usuario, string $mensaje = 'Mensaje original'): Pqr
{
    return Pqr::forceCreate([
        'id_u' => $usuario->id_u,
        'tipo_pqr' => 'peticion',
        'asunto_pqr' => 'Asunto',
        'mensaje_pqr' => $mensaje,
        'estado_pqr' => 'abierto',
    ]);
}

/** El contenido de un archivo de la copia, leído del .zip guardado. */
function archivoDeCopia(CopiaSeguridad $copia, string $entrada): ?string
{
    $temporal = tempnam(sys_get_temp_dir(), 'prueba');
    file_put_contents($temporal, Storage::disk('local')->get($copia->archivo_cs));
    $zip = new ZipArchive();
    $zip->open($temporal);
    $contenido = $zip->getFromName($entrada);
    $zip->close();
    @unlink($temporal);

    return $contenido === false ? null : $contenido;
}

it('tiene clasificadas todas las tablas de la base de datos', function () {
    $clasificadas = array_merge(CatalogoCopias::tablasDe(array_keys(CatalogoCopias::conjuntos())), CatalogoCopias::TABLAS_EXCLUIDAS);
    $sinClasificar = array_diff(array_column(Schema::getTables(), 'name'), $clasificadas);

    expect(array_values($sinClasificar))->toBe([]);
});

/* ---------------- Copias generales: cualquiera de los administradores ---------------- */

it('muestra a cualquier administrador lo que incluye una copia general', function () {
    $grupos = fn (User $u) => collect($this->actingAs($u, 'sanctum')->getJson('/api/copias-seguridad')->assertOk()->json('grupos'))->pluck('clave')->all();

    expect($grupos(userWithRole('adminSocial', 'social')))->toBe(['deportivo', 'social', 'sistema'])
        ->and($grupos(userWithRole('adminDeportivo', 'deportivo')))->toBe(['deportivo', 'social', 'sistema'])
        ->and($grupos(superAdminDeCopias()))->toBe(['deportivo', 'social', 'sistema']);
});

it('no deja entrar a quien no es administrador', function () {
    $this->actingAs(userWithRole('cliente', 'social'), 'sanctum')->getJson('/api/copias-seguridad')->assertStatus(403);
    $this->postJson('/api/copias-seguridad')->assertStatus(403);

    expect(CopiaSeguridad::count())->toBe(0);
});

it('toda copia es general: incluye los dos módulos y el sistema aunque se pida un solo conjunto', function () {
    $admin = userWithRole('adminSocial', 'social');
    pqrDePrueba($admin, 'Una petición con tildes y ñ');

    $respuesta = $this->actingAs($admin, 'sanctum')
        ->postJson('/api/copias-seguridad', ['conjuntos' => ['pqr']])
        ->assertCreated()
        ->assertJsonPath('copia.alcance', 'general')
        ->assertJsonPath('copia.restaurable', true);

    $copia = CopiaSeguridad::find($respuesta->json('copia.id'));

    Storage::disk('local')->assertExists($copia->archivo_cs);
    expect($copia->id_u)->toBe($admin->id_u)
        ->and(json_decode(archivoDeCopia($copia, 'datos/pqr.json'), true)[0]['mensaje_pqr'])->toBe('Una petición con tildes y ñ')
        ->and(archivoDeCopia($copia, 'excel/pqr.csv'))->toContain('Una petición con tildes y ñ')
        ->and(archivoDeCopia($copia, 'manifiesto.json'))->toContain('"alcance": "general"')
        // Tablas de los dos módulos y del sistema, incluida la más nueva.
        ->and(archivoDeCopia($copia, 'datos/usuario.json'))->not->toBeNull()
        ->and(archivoDeCopia($copia, 'datos/inscripcion.json'))->not->toBeNull()
        ->and(archivoDeCopia($copia, 'datos/reserva.json'))->not->toBeNull()
        ->and(archivoDeCopia($copia, 'datos/reporte_descarga.json'))->not->toBeNull();
});

it('incluye la contraseña cifrada (para poder entrar después de restaurar) pero no los códigos de recuperación', function () {
    $super = superAdminDeCopias();
    $super->forceFill(['codigo' => '123456'])->save();
    $hash = DB::table('usuario')->where('id_u', $super->id_u)->value('contrasena_u');

    $copia = GestorCopias::crear(null, $super);
    $usuarios = archivoDeCopia($copia, 'datos/usuario.json');

    expect($usuarios)->toContain($hash)
        ->and($usuarios)->not->toContain('"codigo"')
        ->and($usuarios)->not->toContain('123456')
        ->and($usuarios)->toContain($super->correo_u);
});

it('evita que un texto se ejecute como fórmula al abrir el CSV en Excel', function () {
    $admin = userWithRole('adminSocial', 'social');
    pqrDePrueba($admin, '=HYPERLINK("http://malo.test")');

    $copia = GestorCopias::crear(null, $admin);

    expect(archivoDeCopia($copia, 'excel/pqr.csv'))->toContain("'=HYPERLINK");
});

it('cualquier administrador ve y descarga las copias, pero solo el super administrador restaura o elimina', function () {
    $social = userWithRole('adminSocial', 'social');
    $deportivo = userWithRole('adminDeportivo', 'deportivo');
    $copia = GestorCopias::crear(null, $social);

    $this->actingAs($deportivo, 'sanctum');
    expect($this->getJson('/api/copias-seguridad')->json('copias'))->toHaveCount(1);
    expect($this->getJson('/api/copias-seguridad')->json('puede_restaurar'))->toBeFalse();
    $this->getJson("/api/copias-seguridad/{$copia->id_cs}/descargar")->assertOk();
    $this->deleteJson("/api/copias-seguridad/{$copia->id_cs}")->assertForbidden();
    $this->postJson("/api/copias-seguridad/{$copia->id_cs}/restaurar", ['confirmacion' => 'RESTAURAR'])->assertForbidden();

    app('auth')->forgetGuards();
    $this->actingAs(superAdminDeCopias(), 'sanctum');
    expect($this->getJson('/api/copias-seguridad')->json('puede_restaurar'))->toBeTrue();
    $this->deleteJson("/api/copias-seguridad/{$copia->id_cs}")->assertOk();

    Storage::disk('local')->assertMissing($copia->archivo_cs);
    expect(CopiaSeguridad::find($copia->id_cs))->toBeNull();
});

/* ---------------- Restauración completa ---------------- */

it('al restaurar borra lo creado después y deja los datos exactamente como en la copia', function () {
    $super = superAdminDeCopias();
    $borrada = pqrDePrueba($super, 'Se va a borrar');
    $cambiada = pqrDePrueba($super, 'Texto original');

    $copia = GestorCopias::crear(null, $super);

    $borrada->delete();
    $cambiada->update(['mensaje_pqr' => 'Texto cambiado por error']);
    $nueva = pqrDePrueba($super, 'Creada después de la copia');
    $usuarioNuevo = userWithRole('cliente', 'social');

    $this->actingAs($super, 'sanctum')
        ->postJson("/api/copias-seguridad/{$copia->id_cs}/restaurar", ['confirmacion' => 'RESTAURAR'])
        ->assertOk();

    expect(Pqr::find($borrada->id_pqr)?->mensaje_pqr)->toBe('Se va a borrar')
        ->and(Pqr::find($cambiada->id_pqr)->mensaje_pqr)->toBe('Texto original')
        // Lo creado después de la copia se elimina.
        ->and(Pqr::find($nueva->id_pqr))->toBeNull()
        ->and(User::find($usuarioNuevo->id_u))->toBeNull()
        ->and(Pqr::count())->toBe(2);
});

it('después de restaurar se puede seguir creando registros sin chocar con los restaurados', function () {
    $super = superAdminDeCopias();
    pqrDePrueba($super, 'Uno');
    pqrDePrueba($super, 'Dos');
    $copia = GestorCopias::crear(null, $super);

    $this->actingAs($super, 'sanctum')
        ->postJson("/api/copias-seguridad/{$copia->id_cs}/restaurar", ['confirmacion' => 'RESTAURAR'])
        ->assertOk();

    $nueva = pqrDePrueba($super, 'Tres');
    expect($nueva->id_pqr)->toBeGreaterThan(Pqr::where('mensaje_pqr', 'Dos')->value('id_pqr'));
});

it('restaura una copia hecha cuando la tabla tenía otras columnas', function () {
    $super = superAdminDeCopias();
    $pqr = pqrDePrueba($super, 'Copia antigua');
    $copia = GestorCopias::crear(null, $super);

    // Una copia vieja: no trae una columna que se agregó después y trae una que ya no existe.
    $filas = json_decode(archivoDeCopia($copia, 'datos/pqr.json'), true);
    $filas = array_map(function (array $fila) {
        unset($fila['respuesta_pqr']);

        return $fila + ['columna_eliminada' => 'x'];
    }, $filas);

    $temporal = tempnam(sys_get_temp_dir(), 'prueba');
    file_put_contents($temporal, Storage::disk('local')->get($copia->archivo_cs));
    $zip = new ZipArchive();
    $zip->open($temporal);
    $zip->addFromString('datos/pqr.json', json_encode($filas));
    $zip->close();
    $contenido = file_get_contents($temporal);
    @unlink($temporal);
    Storage::disk('local')->put($copia->archivo_cs, $contenido);
    $copia->update(['checksum_cs' => hash('sha256', $contenido)]);

    $pqr->delete();

    $this->actingAs($super, 'sanctum')
        ->postJson("/api/copias-seguridad/{$copia->id_cs}/restaurar", ['confirmacion' => 'RESTAURAR'])
        ->assertOk();

    expect(Pqr::find($pqr->id_pqr)?->mensaje_pqr)->toBe('Copia antigua');
});

it('antes de restaurar guarda una copia del estado actual y las copias conservan su autor', function () {
    $super = superAdminDeCopias();
    pqrDePrueba($super);
    $copia = GestorCopias::crear(null, $super);

    $this->actingAs($super, 'sanctum')
        ->postJson("/api/copias-seguridad/{$copia->id_cs}/restaurar", ['confirmacion' => 'RESTAURAR'])
        ->assertOk()
        ->assertJsonPath('copia_previa.origen', 'previa_restauracion');

    expect(CopiaSeguridad::where('origen_cs', 'previa_restauracion')->count())->toBe(1)
        ->and(CopiaSeguridad::find($copia->id_cs)->id_u)->toBe($super->id_u);
});

it('pide confirmación escrita para restaurar', function () {
    $super = superAdminDeCopias();
    $copia = GestorCopias::crear(null, $super);

    $this->actingAs($super, 'sanctum');
    $this->postJson("/api/copias-seguridad/{$copia->id_cs}/restaurar")->assertStatus(422);
    $this->postJson("/api/copias-seguridad/{$copia->id_cs}/restaurar", ['confirmacion' => 'si'])->assertStatus(422);
});

it('no restaura un archivo que fue modificado', function () {
    $super = superAdminDeCopias();
    $pqr = pqrDePrueba($super, 'Original');
    $copia = GestorCopias::crear(null, $super);
    $pqr->update(['mensaje_pqr' => 'Actual']);

    Storage::disk('local')->put($copia->archivo_cs, 'archivo alterado');

    $this->actingAs($super, 'sanctum')
        ->postJson("/api/copias-seguridad/{$copia->id_cs}/restaurar", ['confirmacion' => 'RESTAURAR'])
        ->assertStatus(422);

    expect($pqr->fresh()->mensaje_pqr)->toBe('Actual');
});

it('no restaura una copia por módulo del formato anterior', function () {
    $super = superAdminDeCopias();
    $pqr = pqrDePrueba($super, 'Actual');
    $copia = GestorCopias::crear(null, $super);
    $copia->update(['alcance_cs' => 'social']);

    $this->actingAs($super, 'sanctum')
        ->postJson("/api/copias-seguridad/{$copia->id_cs}/restaurar", ['confirmacion' => 'RESTAURAR'])
        ->assertStatus(422);

    expect($pqr->fresh()->mensaje_pqr)->toBe('Actual');
});

it('si la restauración falla no aplica ningún cambio', function () {
    $super = superAdminDeCopias();
    $pqr = pqrDePrueba($super, 'Original');
    $copia = GestorCopias::crear(null, $super);

    // Una fila imposible de insertar en el archivo: la restauración entera se cancela.
    $temporal = tempnam(sys_get_temp_dir(), 'prueba');
    file_put_contents($temporal, Storage::disk('local')->get($copia->archivo_cs));
    $zip = new ZipArchive();
    $zip->open($temporal);
    $zip->addFromString('datos/pqr.json', json_encode([['id_pqr' => 999, 'id_u' => 987654, 'tipo_pqr' => 'peticion', 'asunto_pqr' => 'x', 'mensaje_pqr' => 'x', 'estado_pqr' => 'abierto']]));
    $zip->close();
    $contenido = file_get_contents($temporal);
    @unlink($temporal);
    Storage::disk('local')->put($copia->archivo_cs, $contenido);
    $copia->update(['checksum_cs' => hash('sha256', $contenido)]);

    $pqr->update(['mensaje_pqr' => 'Actual']);

    $this->actingAs($super, 'sanctum')
        ->postJson("/api/copias-seguridad/{$copia->id_cs}/restaurar", ['confirmacion' => 'RESTAURAR'])
        ->assertStatus(422);

    expect($pqr->fresh()?->mensaje_pqr)->toBe('Actual')
        ->and(User::find($super->id_u))->not->toBeNull();
});

it('después de restaurar todos pueden entrar con su contraseña de ese momento', function () {
    $super = superAdminDeCopias();
    $cliente = userWithRole('cliente', 'social');
    $hashCliente = DB::table('usuario')->where('id_u', $cliente->id_u)->value('contrasena_u');
    $copia = GestorCopias::crear(null, $super);

    // El cliente se borra después de la copia: vuelve con la contraseña que tenía.
    DB::table('usuario_contexto_rol')->where('id_u', $cliente->id_u)->delete();
    DB::table('usuario')->where('id_u', $cliente->id_u)->delete();

    $this->actingAs($super, 'sanctum')
        ->postJson("/api/copias-seguridad/{$copia->id_cs}/restaurar", ['confirmacion' => 'RESTAURAR'])
        ->assertOk();

    expect(DB::table('usuario')->where('id_u', $cliente->id_u)->value('contrasena_u'))->toBe($hashCliente);
});

it('el comando crea una copia general y conserva solo las automáticas recientes', function () {
    $this->artisan('skyed:copia-seguridad --conservar=2')->assertSuccessful();
    $this->artisan('skyed:copia-seguridad --conservar=2')->assertSuccessful();
    $this->artisan('skyed:copia-seguridad --conservar=2')->assertSuccessful();

    $copias = CopiaSeguridad::where('origen_cs', 'automatica')->get();

    expect($copias)->toHaveCount(2)
        ->and($copias->first()->alcance_cs)->toBe('general')
        ->and(Storage::disk('local')->allFiles('copias-seguridad'))->toHaveCount(2);
});
