<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('docente_controlador', function (Blueprint $table) {
            $table->unsignedBigInteger('id_docente');
            $table->unsignedBigInteger('id_controlador');
            $table->timestamp('created_at')->useCurrent();

            $table->primary(['id_docente', 'id_controlador']);
            $table->unique('id_controlador', 'docente_controlador_unico_propietario');
            $table->foreign('id_docente')->references('id_usuario')->on('usuario')->cascadeOnDelete();
            $table->foreign('id_controlador')->references('id_usuario')->on('usuario')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('docente_controlador');
    }
};
