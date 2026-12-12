<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('controlador_examen', function (Blueprint $table) {
            $table->id('id_controlador_examen');
            $table->unsignedBigInteger('id_examen');
            $table->unsignedBigInteger('id_usuario');
            // T05 completa esta asignación con el ambiente concreto del examen.
            $table->unsignedBigInteger('id_asignacion_ambiente')->nullable();

            $table->unique(
                ['id_examen', 'id_usuario', 'id_asignacion_ambiente'],
                'controlador_examen_usuario_ambiente_unique'
            );
            $table->index(['id_usuario', 'id_examen'], 'controlador_examen_usuario_examen_index');

            $table->foreign('id_examen')->references('id_examen')->on('examen')->cascadeOnDelete();
            $table->foreign('id_usuario')->references('id_usuario')->on('usuario')->cascadeOnDelete();
            $table->foreign('id_asignacion_ambiente')
                ->references('id_asignacion_ambiente')
                ->on('asignacion_ambiente')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('controlador_examen');
    }
};
