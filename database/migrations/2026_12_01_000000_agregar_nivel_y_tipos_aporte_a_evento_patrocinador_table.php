<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('evento_patrocinador', function (Blueprint $table) {
            // Nivel del patrocinador EN ESTE evento: oro | plata | bronce | aliado
            $table->string('nivel', 20)->nullable()->after('evento_id_e');
            // Tipos de aporte en este evento, separados por coma: economico,especie,logistico
            $table->string('tipos_aporte', 100)->nullable()->after('nivel');
        });
    }

    public function down(): void
    {
        Schema::table('evento_patrocinador', function (Blueprint $table) {
            $table->dropColumn(['nivel', 'tipos_aporte']);
        });
    }
};