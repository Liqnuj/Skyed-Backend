<?php

namespace App\Http\Controllers;

use App\Models\Reserva;
use App\Services\Reservas\ComprobanteReserva;
use App\Support\PermisosAsistente;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Descarga el comprobante (PDF) de UNA reserva.
 * Lo puede descargar su dueño o el Administrador Social (igual que ver la reserva).
 */
class ReservaComprobanteController extends Controller
{
    public function descargar(Request $request, $id)
    {
        $reserva = Reserva::with(ComprobanteReserva::relaciones())->find($id);

        if (! $reserva) {
            return response()->json(['message' => 'Reserva no encontrada'], 404);
        }

        $usuario = $request->user();
        $esDueno = (int) $reserva->id_u === (int) $usuario->id_u;
        $esAdmin = $usuario->hasRole('adminSocial')
            || PermisosAsistente::puedeVer($usuario, 'social', 'reservas');

        if (! $esDueno && ! $esAdmin) {
            return response()->json(['message' => 'No tienes permisos para ver esta reserva'], 403);
        }

        Log::info('Comprobante de reserva descargado', ['id_u' => $usuario->id_u, 'id_rese' => $reserva->id_rese]);

        $pdf = app(ComprobanteReserva::class)->generar(
            $reserva,
            trim($usuario->nombre_u . ' ' . $usuario->apellido_u)
        );

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . ComprobanteReserva::nombreArchivo($reserva) . '"',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}