<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('padron_docente', function (Blueprint $table) {
            $table->foreignId('id_docente')->constrained('usuario', 'id_usuario')->cascadeOnDelete();
            $table->foreignId('id_asignatura')->constrained('asignatura', 'id_asignatura')->cascadeOnDelete();
            $table->foreignId('id_estudiante')->constrained('estudiante', 'id_estudiante')->cascadeOnDelete();
            $table->primary(['id_docente', 'id_asignatura', 'id_estudiante']);
            $table->index('id_estudiante');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('padron_docente');
    }
};
