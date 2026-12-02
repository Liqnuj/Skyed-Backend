<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('reporte_descarga')) {
            return;
        }

        Schema::create('reporte_descarga', function (Blueprint $table) {
            $table->id('id_rd');
            $table->foreignId('id_u')->nullable()->constrained('usuario', 'id_u')->nullOnDelete();

            // Copia del nombre y correo: el historial sigue siendo exacto aunque el usuario cambie o se elimine.
            $table->string('usuario_rd', 150);
            $table->string('correo_rd', 150)->nullable();

            $table->string('modulo_rd', 20);
            $table->string('reporte_rd', 60);
            $table->string('titulo_rd', 150);
            $table->string('formato_rd', 4);
            $table->json('filtros_rd')->nullable();
            $table->unsignedInteger('registros_rd')->default(0);
            $table->unsignedBigInteger('tamano_rd')->nullable();
            $table->string('ip_rd', 45)->nullable();
            $table->timestamps();

            $table->index(['modulo_rd', 'created_at']);
            $table->index('id_u');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reporte_descarga');
    }
};