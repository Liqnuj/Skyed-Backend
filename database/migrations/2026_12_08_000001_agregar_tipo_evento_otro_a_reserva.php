<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cuando el cliente elige "Otro" como tipo de evento en la cotización,
 * escribe aquí qué evento es (por ejemplo "Fiesta de jubilación").
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('reserva', 'tipo_evento_otro_rese')) {
            return;
        }

        Schema::table('reserva', function (Blueprint $table) {
            $table->string('tipo_evento_otro_rese', 60)->nullable()->after('id_tipo_eves');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('reserva', 'tipo_evento_otro_rese')) {
            Schema::table('reserva', function (Blueprint $table) {
                $table->dropColumn('tipo_evento_otro_rese');
            });
        }
    }
};
