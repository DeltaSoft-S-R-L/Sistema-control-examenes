<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('incidencia', function (Blueprint $table) {
            $table->text('resolucion')->nullable();
            $table->unsignedBigInteger('resuelto_por')->nullable();
            $table->timestamp('resuelto_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('incidencia', function (Blueprint $table) {
            $table->dropColumn(['resolucion', 'resuelto_por', 'resuelto_at']);
        });
    }
};
