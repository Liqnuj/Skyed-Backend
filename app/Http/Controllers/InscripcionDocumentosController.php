<?php

namespace App\Http\Controllers;

use App\Models\Inscripcion;
use App\Services\Inscripciones\DocumentosInscripcion;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Descarga de documentos PDF de una inscripción (comprobante y constancia de resultado). */
class InscripcionDocumentosController extends Controller
{
    public function __construct(private readonly DocumentosInscripcion $documentos)
    {
    }

    public function comprobante(Request $request, int $id): Response
    {
        $inscripcion = Inscripcion::findOrFail($id);
        $this->authorize('view', $inscripcion);

        return $this->pdf(
            $this->documentos->comprobantePdf($inscripcion),
            $this->documentos->nombreArchivo('comprobante', $inscripcion)
        );
    }

    public function constancia(Request $request, int $id): Response
    {
        $inscripcion = Inscripcion::findOrFail($id);
        $this->authorize('view', $inscripcion);

        if (!$this->documentos->resultadoOficial($inscripcion)) {
            abort(422, 'Esta inscripción todavía no tiene un resultado oficial.');
        }

        return $this->pdf(
            $this->documentos->constanciaPdf($inscripcion),
            $this->documentos->nombreArchivo('constancia', $inscripcion)
        );
    }

    private function pdf(string $contenido, string $nombre): Response
    {
        return response($contenido, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $nombre . '"',
            'Cache-Control' => 'no-store, private',
            'Access-Control-Expose-Headers' => 'Content-Disposition',
        ]);
    }
}
