<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('usuario', 'deleted_at')) {
            throw new RuntimeException('La tabla usuario debe tener deleted_at antes de actualizar sus índices únicos.');
        }

        $this->dropLegacyUniqueIndex('usuario_correo_unique');
        $this->dropLegacyUniqueIndex('usuario_username_unique');

        $driver = DB::getDriverName();

        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS usuario_correo_activo_unique ON usuario (correo) WHERE deleted_at IS NULL');
            DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS usuario_username_activo_unique ON usuario (username) WHERE deleted_at IS NULL');

            return;
        }

        if ($driver === 'mysql') {
            Schema::table('usuario', function (Blueprint $table) {
                $table->string('correo_activo', 150)
                    ->nullable()
                    ->storedAs('CASE WHEN deleted_at IS NULL THEN correo ELSE NULL END');
                $table->string('username_activo', 50)
                    ->nullable()
                    ->storedAs('CASE WHEN deleted_at IS NULL THEN username ELSE NULL END');
                $table->unique('correo_activo', 'usuario_correo_activo_unique');
                $table->unique('username_activo', 'usuario_username_activo_unique');
            });

            return;
        }

        throw new RuntimeException("El motor de base de datos [{$driver}] no está soportado por esta migración.");
    }

    public function down(): void
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            DB::statement('DROP INDEX IF EXISTS usuario_correo_activo_unique');
            DB::statement('DROP INDEX IF EXISTS usuario_username_activo_unique');
        } elseif ($driver === 'mysql') {
            Schema::table('usuario', function (Blueprint $table) {
                $table->dropUnique('usuario_correo_activo_unique');
                $table->dropUnique('usuario_username_activo_unique');
                $table->dropColumn(['correo_activo', 'username_activo']);
            });
        }

        Schema::table('usuario', function (Blueprint $table) {
            $table->unique('correo', 'usuario_correo_unique');
            $table->unique('username', 'usuario_username_unique');
        });
    }

    private function dropLegacyUniqueIndex(string $index): void
    {
        if (Schema::hasIndex('usuario', $index, 'unique')) {
            Schema::table('usuario', fn (Blueprint $table) => $table->dropUnique($index));
        }
    }
};
