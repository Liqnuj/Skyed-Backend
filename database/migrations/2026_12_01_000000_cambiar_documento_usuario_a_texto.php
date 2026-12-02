<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuario', function (Blueprint $table) {
            $table->string('documento_u', 12)->change();
        });
    }

    public function down(): void
    {
        $hayDocumentosNoReversibles = DB::table('usuario')
            ->pluck('documento_u')
            ->contains(fn ($documento) => !preg_match('/^[1-9]\d{4,11}$/', (string) $documento));

        if ($hayDocumentosNoReversibles) {
            throw new \RuntimeException('No se puede volver a un documento numérico mientras existan documentos alfanuméricos o con ceros iniciales.');
        }

        Schema::table('usuario', function (Blueprint $table) {
            $table->bigInteger('documento_u')->change();
        });
    }
};
