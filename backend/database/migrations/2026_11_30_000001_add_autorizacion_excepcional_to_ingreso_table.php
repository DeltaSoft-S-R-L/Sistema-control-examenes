<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // SQLite recrea la tabla al agregar una FK y esto rompe las vistas
        // existentes que dependen de ingreso. Sus ALTER TABLE nativos evitan
        // reconstruirla y mantienen la misma integridad referencial.
        if (DB::getDriverName() === 'sqlite') {
            DB::statement("ALTER TABLE ingreso ADD COLUMN tipo_ingreso VARCHAR(20) NOT NULL DEFAULT 'NORMAL'");
            DB::statement(
                'ALTER TABLE ingreso ADD COLUMN id_audit_log_autorizacion_excepcional INTEGER NULL '
                .'REFERENCES audit_logs(id_audit_log) ON DELETE RESTRICT'
            );

            return;
        }

        Schema::table('ingreso', function (Blueprint $table) {
            $table->string('tipo_ingreso', 20)->default('NORMAL');
            $table->unsignedBigInteger('id_audit_log_autorizacion_excepcional')->nullable();
            $table->foreign(
                'id_audit_log_autorizacion_excepcional',
                'ingreso_excepcion_audit_fk'
            )->references('id_audit_log')->on('audit_logs')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('ALTER TABLE ingreso DROP COLUMN id_audit_log_autorizacion_excepcional');
            DB::statement('ALTER TABLE ingreso DROP COLUMN tipo_ingreso');

            return;
        }

        Schema::table('ingreso', function (Blueprint $table) {
            $table->dropForeign('ingreso_excepcion_audit_fk');
            $table->dropColumn(['tipo_ingreso', 'id_audit_log_autorizacion_excepcional']);
        });
    }
};
