<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('incidencia', function (Blueprint $table) {
            $table->string('autorizado_por', 200)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('incidencia', function (Blueprint $table) {
            $table->dropColumn('autorizado_por');
        });
    }
};
