<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $facultades = DB::table('facultad')
            ->where('nombre', 'like', "%\u{00C3}%")
            ->orWhereRaw('nombre <> TRIM(nombre)')
            ->get(['id_facultad', 'nombre']);

        foreach ($facultades as $facultad) {
            $nombre = preg_replace_callback(
                '/\x{00C3}[\x{0080}-\x{00BF}]/u',
                fn ($match) => mb_convert_encoding($match[0], 'ISO-8859-1', 'UTF-8'),
                trim($facultad->nombre)
            );

            if ($nombre !== $facultad->nombre) {
                DB::table('facultad')->where('id_facultad', $facultad->id_facultad)->update(['nombre' => $nombre]);
            }
        }
    }

    public function down(): void
    {
        // Los nombres corregidos siguen siendo válidos al revertir.
    }
};
