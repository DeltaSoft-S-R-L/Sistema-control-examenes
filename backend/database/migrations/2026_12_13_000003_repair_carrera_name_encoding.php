<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $carreras = DB::table('carrera')
            ->where('nombre', 'like', "%\u{00C3}%")
            ->get(['id_carrera', 'nombre']);

        foreach ($carreras as $carrera) {
            // The legacy import read two-byte UTF-8 accents as Latin-1.
            $nombre = preg_replace_callback(
                '/\x{00C3}[\x{0080}-\x{00BF}]/u',
                fn ($match) => mb_convert_encoding($match[0], 'ISO-8859-1', 'UTF-8'),
                $carrera->nombre
            );

            if ($nombre !== $carrera->nombre) {
                DB::table('carrera')->where('id_carrera', $carrera->id_carrera)->update(['nombre' => $nombre]);
            }
        }
    }

    public function down(): void
    {
        // Corrected names remain valid when reverting the application.
    }
};
