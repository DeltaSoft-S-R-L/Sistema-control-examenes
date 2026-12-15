<?php

namespace App\Services;

use App\Models\Asignatura;
use App\Models\Carrera;
use App\Models\Estudiante;
use App\Models\Usuario;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ImportadorEstudiantesCsvService
{
    private const COLUMNAS = [
        'ci',
        'codigo_universitario',
        'nombre',
        'apellido',
        'correo',
        'estado',
        'carrera',
        'asignaturas',
    ];

    public function verificar(UploadedFile $archivo, Usuario $usuario, ?int $idAsignaturaDestino, ?int $idCarreraDestino = null): array
    {
        $analisis = $this->analizar($archivo, $usuario, $idAsignaturaDestino, $idCarreraDestino);
        if (isset($analisis['error'])) {
            return $analisis;
        }

        $filas = $analisis['filas'];
        $resumen = [
            'filas' => count($filas),
            'total_registros' => count($filas),
            'nuevos' => 0,
            'existentes' => 0,
            'previamente_asociados' => 0,
            'duplicados' => 0,
            'incorrectos' => 0,
            'con_errores' => 0,
            'importables' => 0,
        ];

        $data = array_map(function (array $fila) use (&$resumen) {
            $estado = $fila['estado'];
            if ($estado === 'NUEVO') {
                $resumen['nuevos']++;
                $resumen['importables']++;
            } elseif ($estado === 'EXISTENTE') {
                $resumen['existentes']++;
                $resumen['importables']++;
            } elseif ($estado === 'YA_ASOCIADO') {
                $resumen['existentes']++;
                $resumen['previamente_asociados']++;
            } elseif ($estado === 'DUPLICADO') {
                $resumen['duplicados']++;
                $resumen['con_errores']++;
            } else {
                $resumen['incorrectos']++;
                $resumen['con_errores']++;
            }

            return [
                'fila' => $fila['fila'],
                'estado' => $estado,
                'ci' => $fila['datos']['ci'] ?? null,
                'codigo_universitario' => $fila['datos']['codigo_universitario'] ?? null,
                'nombre' => $fila['datos']['nombre'] ?? null,
                'apellido' => $fila['datos']['apellido'] ?? null,
                'correo' => $fila['datos']['correo'] ?? null,
                'carrera' => $fila['datos']['carrera'] ?? null,
                'asignaturas' => $fila['datos']['asignaturas'] ?? null,
                'errores' => $fila['errores'],
            ];
        }, $filas);
        $resumen['validos_para_importar'] = $resumen['importables'];

        $materiaDestino = $idAsignaturaDestino
            ? Asignatura::query()->find($idAsignaturaDestino, ['id_asignatura', 'codigo', 'nombre'])
            : null;

        return [
            'materia_destino' => $materiaDestino,
            'resumen' => $resumen,
            'data' => $data,
            'message' => 'Verificación completada. No se guardaron cambios.',
        ];
    }

    public function importar(UploadedFile $archivo, Usuario $usuario, ?int $idAsignaturaDestino, ?int $idCarreraDestino = null): array
    {
        $analisis = $this->analizar($archivo, $usuario, $idAsignaturaDestino, $idCarreraDestino);
        if (isset($analisis['error'])) {
            return $analisis;
        }

        $importados = 0;
        $yaAsociados = 0;
        $errores = [];

        foreach ($analisis['filas'] as $fila) {
            if ($fila['estado'] === 'YA_ASOCIADO') {
                $yaAsociados++;
                continue;
            }

            if (!in_array($fila['estado'], ['NUEVO', 'EXISTENTE'], true)) {
                $errores[] = [
                    'fila' => $fila['fila'],
                    'mensaje' => implode(' ', $fila['errores']),
                ];
                continue;
            }

            try {
                $resultadoFila = DB::transaction(function () use ($fila, $usuario, $idAsignaturaDestino) {
                    $datos = $fila['datos'];
                    $rol = strtoupper($usuario->rol?->nombre ?? '');
                    if ($rol === 'DOCENTE' && $idAsignaturaDestino !== null
                        && !DB::table('docente_asignatura')
                            ->where('id_usuario', $usuario->id_usuario)
                            ->where('id_asignatura', $idAsignaturaDestino)
                            ->where('id_carrera', $fila['carrera']->id_carrera)
                            ->exists()) {
                        throw new \RuntimeException('Ya no tienes autorización para importar en la materia seleccionada.');
                    }

                    $this->bloquearIdentidades($datos);
                    $coincidencia = $this->buscarEstudiantePorIdentidades($datos, true);
                    if ($coincidencia['error'] !== null) {
                        throw new \RuntimeException($coincidencia['error']);
                    }

                    /** @var Estudiante|null $existente */
                    $existente = $coincidencia['estudiante'];
                    if ($existente) {
                        $inconsistencia = $this->inconsistenciaConExistente($existente, $datos, $fila['carrera']);
                        if ($inconsistencia !== null) {
                            throw new \RuntimeException($inconsistencia);
                        }
                    }

                    if ($existente) {
                        $estudiante = $existente;
                    } else {
                        $estudiante = Estudiante::create([
                            'ci' => $datos['ci'],
                            'codigo_universitario' => $datos['codigo_universitario'],
                            'nombre' => $datos['nombre'],
                            'apellido' => $datos['apellido'],
                            'id_carrera' => $fila['carrera']->id_carrera,
                            'correo' => trim($datos['correo']),
                            'estado' => $datos['estado'],
                        ]);
                    }

                    $idsImportar = $fila['asignaturas_importar']->pluck('id_asignatura')
                        ->map(fn ($id) => (int) $id)
                        ->all();
                    $idsAsociados = DB::table('padron_docente')
                        ->where('id_docente', $usuario->id_usuario)
                        ->where('id_estudiante', $estudiante->id_estudiante)
                        ->whereIn('id_asignatura', $idsImportar)
                        ->pluck('id_asignatura')
                        ->map(fn ($id) => (int) $id)
                        ->all();
                    $idsFaltantes = array_values(array_diff($idsImportar, $idsAsociados));

                    if ($idsFaltantes === []) {
                        return ['ya_asociado' => true];
                    }

                    $estudiante->asignaturas()->syncWithoutDetaching($idsFaltantes);
                    DB::table('padron_docente')->insertOrIgnore(array_map(fn ($idAsignatura) => [
                        'id_docente' => $usuario->id_usuario,
                        'id_asignatura' => $idAsignatura,
                        'id_estudiante' => $estudiante->id_estudiante,
                    ], $idsFaltantes));

                    if ($estudiante->id_usuario === null) {
                        app(CuentaEstudianteService::class)->crearCuenta($estudiante, encolarConfirmacion: true);
                    }

                    return ['ya_asociado' => false];
                });

                if ($resultadoFila['ya_asociado']) {
                    $yaAsociados++;
                    continue;
                }

                $importados++;
            } catch (\Throwable $e) {
                report($e);
                $errores[] = [
                    'fila' => $fila['fila'],
                    'mensaje' => 'No se pudo guardar el estudiante y sus materias.',
                ];
            }
        }

        return [
            'message' => 'Proceso de importación finalizado.',
            'importados' => $importados,
            'ya_asociados' => $yaAsociados,
            'errores' => $errores,
        ];
    }

    private function analizar(UploadedFile $archivo, Usuario $usuario, ?int $idAsignaturaDestino, ?int $idCarreraDestino = null): array
    {
        $rol = strtoupper($usuario->rol?->nombre ?? '');
        if ($rol !== 'DOCENTE') {
            abort(403, 'La importación masiva por CSV está disponible únicamente para docentes.');
        }

        if ($rol === 'DOCENTE') {
            if ($idAsignaturaDestino === null) {
                return $this->error('Debes seleccionar una materia de destino.', 422, [
                    'errors' => ['id_asignatura' => ['Selecciona una materia autorizada.']],
                ]);
            }

            $materiaAutorizada = DB::table('docente_asignatura')
                ->where('id_usuario', $usuario->id_usuario)
                ->where('id_asignatura', $idAsignaturaDestino)
                ->when($idCarreraDestino !== null, fn ($query) => $query->where('id_carrera', $idCarreraDestino))
                ->exists();

            if (!$materiaAutorizada) {
                abort(403, 'No tienes autorización para importar estudiantes a esta materia.');
            }
        }

        $handle = fopen($archivo->getRealPath(), 'r');
        if ($handle === false) {
            return $this->error('No se pudo leer el archivo CSV.', 422);
        }

        $primeraLinea = fgets($handle);
        if ($primeraLinea === false) {
            fclose($handle);
            return $this->error('El archivo CSV está vacío.', 422);
        }

        $delimitador = substr_count($primeraLinea, ';') > substr_count($primeraLinea, ',') ? ';' : ',';
        rewind($handle);
        $encabezados = fgetcsv($handle, null, $delimitador, '"', '\\');

        if (!$encabezados) {
            fclose($handle);
            return $this->error('El archivo CSV está vacío.', 422);
        }

        $encabezados = array_map(fn ($valor) => trim((string) $valor), $encabezados);
        $encabezados[0] = preg_replace('/^\xEF\xBB\xBF/', '', $encabezados[0]);
        while (count($encabezados) > 0 && trim((string) end($encabezados)) === '') {
            array_pop($encabezados);
        }

        $columnasAbreviadas = array_slice(self::COLUMNAS, 0, 6);
        $formatoAbreviado = $encabezados === $columnasAbreviadas;
        $columnasConCarrera = array_slice(self::COLUMNAS, 0, 7);
        if ($encabezados !== self::COLUMNAS && $encabezados !== $columnasConCarrera && !$formatoAbreviado) {
            fclose($handle);
            return $this->error('El formato del archivo CSV no es válido.', 422, [
                'columnas_esperadas' => self::COLUMNAS,
            ]);
        }

        $codigoDestino = Asignatura::findOrFail($idAsignaturaDestino)->codigo;
        $datosDestino = ['asignaturas' => $codigoDestino];
        if ($formatoAbreviado) {
            $carrerasAutorizadas = DB::table('docente_asignatura as da')
                ->join('carrera_asignatura as ca', function ($join) {
                    $join->on('ca.id_carrera', '=', 'da.id_carrera')
                        ->on('ca.id_asignatura', '=', 'da.id_asignatura');
                })
                ->join('carrera as c', 'c.id_carrera', '=', 'ca.id_carrera')
                ->where('da.id_usuario', $usuario->id_usuario)
                ->where('da.id_asignatura', $idAsignaturaDestino)
                ->when($idCarreraDestino !== null, fn ($query) => $query->where('da.id_carrera', $idCarreraDestino))
                ->distinct()
                ->limit(2)
                ->pluck('c.codigo');

            if ($carrerasAutorizadas->count() !== 1) {
                fclose($handle);
                return $this->error(
                    'No se puede determinar una única carrera para la materia seleccionada. Incluye el código de carrera en el CSV.',
                    422
                );
            }

            $datosDestino['carrera'] = $carrerasAutorizadas->sole();
        }

        $filas = [];
        $vistos = ['ci' => [], 'sis' => [], 'correo' => []];
        $numeroFila = 1;

        while (($valores = fgetcsv($handle, null, $delimitador, '"', '\\')) !== false) {
            $numeroFila++;
            while (count($valores) > 0 && trim((string) end($valores)) === '') {
                array_pop($valores);
            }
            if (count(array_filter($valores, fn ($valor) => trim((string) $valor) !== '')) === 0) {
                continue;
            }

            if ($encabezados === self::COLUMNAS && count($valores) === count($columnasConCarrera)) {
                $valores[] = $codigoDestino;
            }

            if (count($valores) !== count($encabezados)) {
                $filas[] = $this->filaError($numeroFila, 'La cantidad de columnas no es válida.');
                continue;
            }

            $valores = array_map(function ($valor) {
                $valor = trim((string) $valor);
                if (!mb_check_encoding($valor, 'UTF-8')) {
                    $valor = mb_convert_encoding($valor, 'UTF-8', 'Windows-1252');
                }
                return $valor;
            }, $valores);
            $datos = array_combine($encabezados, $valores) + $datosDestino;
            $datos['estado'] = strtoupper($datos['estado']);

            $validator = Validator::make($datos, [
                'ci' => 'required|string|max:20',
                'codigo_universitario' => 'required|string|max:50',
                'nombre' => 'required|string|max:100',
                'apellido' => 'required|string|max:100',
                'correo' => 'required|email|max:150',
                'estado' => 'required|in:ACTIVO,INACTIVO',
                'carrera' => 'required|string|max:30',
                'asignaturas' => 'required|string',
            ]);

            if ($validator->fails()) {
                $filas[] = $this->filaError($numeroFila, $validator->errors()->first(), $datos);
                continue;
            }

            $carrera = Carrera::query()->where('codigo', $datos['carrera'])->first();
            if (!$carrera) {
                $filas[] = $this->filaError($numeroFila, "La carrera {$datos['carrera']} no existe.", $datos);
                continue;
            }

            if ($idCarreraDestino !== null && (int) $carrera->id_carrera !== $idCarreraDestino) {
                $filas[] = $this->filaError($numeroFila, 'La carrera de la fila no coincide con la carrera de destino.', $datos);
                continue;
            }

            $codigosAsignaturas = array_values(array_unique(array_filter(array_map(
                'trim',
                explode('|', $datos['asignaturas'])
            ))));
            if ($codigosAsignaturas === []) {
                $filas[] = $this->filaError($numeroFila, 'Debe indicar al menos una asignatura.', $datos);
                continue;
            }

            $asignaturas = Asignatura::query()
                ->whereIn('codigo', $codigosAsignaturas)
                ->whereHas('carreras', fn ($query) => $query->where('carrera.id_carrera', $carrera->id_carrera))
                ->get();

            if ($asignaturas->count() !== count($codigosAsignaturas)) {
                $codigosEncontrados = $asignaturas->pluck('codigo')->all();
                $noEncontrados = array_values(array_diff($codigosAsignaturas, $codigosEncontrados));
                $filas[] = $this->filaError(
                    $numeroFila,
                    'Las siguientes asignaturas no existen o no pertenecen a la carrera ' .
                        $carrera->codigo . ': ' . implode(', ', $noEncontrados) . '.',
                    $datos
                );
                continue;
            }

            if ($rol === 'DOCENTE') {
                $idsAsignaturas = $asignaturas->pluck('id_asignatura')->all();
                $cantidadAutorizada = DB::table('docente_asignatura')
                    ->where('id_usuario', $usuario->id_usuario)
                    ->where('id_carrera', $carrera->id_carrera)
                    ->whereIn('id_asignatura', $idsAsignaturas)
                    ->distinct()
                    ->count('id_asignatura');

                if ($cantidadAutorizada !== count($idsAsignaturas)) {
                    $filas[] = $this->filaError(
                        $numeroFila,
                        'No tienes autorización para importar estudiantes en una o más materias de esta carrera.',
                        $datos
                    );
                    continue;
                }
            }

            if ($idAsignaturaDestino !== null && !$asignaturas->contains('id_asignatura', $idAsignaturaDestino)) {
                $filas[] = $this->filaError(
                    $numeroFila,
                    'La materia de destino no está incluida en la fila del CSV.',
                    $datos
                );
                continue;
            }

            $identificadores = [
                'ci' => $this->normalizarIdentificador($datos['ci']),
                'sis' => $this->normalizarIdentificador($datos['codigo_universitario']),
                'correo' => $this->normalizarCorreo($datos['correo']),
            ];
            $filaDuplicada = null;
            foreach ($identificadores as $tipo => $valor) {
                if ($valor !== '' && isset($vistos[$tipo][$valor])) {
                    $filaDuplicada = $vistos[$tipo][$valor];
                    break;
                }
            }
            foreach ($identificadores as $tipo => $valor) {
                if ($valor !== '' && !isset($vistos[$tipo][$valor])) {
                    $vistos[$tipo][$valor] = $numeroFila;
                }
            }

            if ($filaDuplicada !== null) {
                $filas[] = [
                    'fila' => $numeroFila,
                    'estado' => 'DUPLICADO',
                    'datos' => $datos,
                    'errores' => ["Registro duplicado en la fila {$filaDuplicada} del archivo."],
                    'estudiante_existente' => null,
                    'carrera' => $carrera,
                    'asignaturas_importar' => collect(),
                ];
                continue;
            }

            $coincidencia = $this->buscarEstudiantePorIdentidades($datos);
            if ($coincidencia['error'] !== null) {
                $filas[] = $this->filaError($numeroFila, $coincidencia['error'], $datos);
                continue;
            }

            $estudianteExistente = $coincidencia['estudiante'];
            if ($estudianteExistente) {
                $inconsistencia = $this->inconsistenciaConExistente($estudianteExistente, $datos, $carrera);
                if ($inconsistencia !== null) {
                    $filas[] = $this->filaError($numeroFila, $inconsistencia, $datos);
                    continue;
                }
            }

            $asignaturasImportar = $rol === 'DOCENTE' && $idAsignaturaDestino !== null
                ? $asignaturas->where('id_asignatura', $idAsignaturaDestino)->values()
                : $asignaturas;
            $idsImportar = $asignaturasImportar->pluck('id_asignatura')->map(fn ($id) => (int) $id)->all();
            $idsYaAsociados = $estudianteExistente
                ? DB::table('padron_docente')
                    ->where('id_docente', $usuario->id_usuario)
                    ->where('id_estudiante', $estudianteExistente->id_estudiante)
                    ->whereIn('id_asignatura', $idsImportar)
                    ->pluck('id_asignatura')
                    ->map(fn ($id) => (int) $id)
                    ->all()
                : [];
            $sinCambiosEnMateria = $estudianteExistente
                && array_diff($idsImportar, $idsYaAsociados) === [];

            $filas[] = [
                'fila' => $numeroFila,
                'estado' => $sinCambiosEnMateria ? 'YA_ASOCIADO' : ($estudianteExistente ? 'EXISTENTE' : 'NUEVO'),
                'datos' => $datos,
                'errores' => [],
                'estudiante_existente' => $estudianteExistente,
                'carrera' => $carrera,
                'asignaturas_importar' => $asignaturasImportar,
            ];
        }

        fclose($handle);

        return ['filas' => $filas];
    }

    private function buscarEstudiantePorIdentidades(array $datos, bool $bloquear = false): array
    {
        $ci = $this->normalizarIdentificador($datos['ci'] ?? '');
        $sis = $this->normalizarIdentificador($datos['codigo_universitario'] ?? '');
        $correo = $this->normalizarCorreo($datos['correo'] ?? '');

        $consulta = Estudiante::query()->where(function ($query) use ($ci, $sis, $correo) {
            $query->whereRaw('UPPER(TRIM(ci)) = ?', [$ci])
                ->orWhereRaw('UPPER(TRIM(codigo_universitario)) = ?', [$sis])
                ->orWhereRaw('LOWER(TRIM(correo)) = ?', [$correo]);
        });

        if ($bloquear) {
            $consulta->lockForUpdate();
        }

        $estudiantes = $consulta->get();
        if ($estudiantes->pluck('id_estudiante')->unique()->count() > 1) {
            return [
                'estudiante' => null,
                'error' => 'El CI, el código SIS o el correo coinciden con estudiantes diferentes en el registro.',
            ];
        }

        return ['estudiante' => $estudiantes->first(), 'error' => null];
    }

    private function inconsistenciaConExistente(Estudiante $estudiante, array $datos, Carrera $carrera): ?string
    {
        $campos = [
            'CI' => $this->normalizarIdentificador($estudiante->ci) === $this->normalizarIdentificador($datos['ci']),
            'código SIS' => $this->normalizarIdentificador($estudiante->codigo_universitario)
                === $this->normalizarIdentificador($datos['codigo_universitario']),
            'correo electrónico' => $this->normalizarCorreo($estudiante->correo) === $this->normalizarCorreo($datos['correo']),
            'nombre' => $this->normalizarTexto($estudiante->nombre) === $this->normalizarTexto($datos['nombre']),
            'apellido' => $this->normalizarTexto($estudiante->apellido) === $this->normalizarTexto($datos['apellido']),
            'estado' => strtoupper(trim((string) $estudiante->estado)) === strtoupper(trim((string) $datos['estado'])),
            'carrera' => (int) $estudiante->id_carrera === (int) $carrera->id_carrera,
        ];
        $inconsistentes = array_keys(array_filter($campos, fn ($coincide) => !$coincide));

        return $inconsistentes === []
            ? null
            : 'Los datos no coinciden con el estudiante registrado en: '.implode(', ', $inconsistentes).'. No se modificaron los datos existentes.';
    }

    private function bloquearIdentidades(array $datos): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $claves = [
            'estudiante:ci:'.$this->normalizarIdentificador($datos['ci'] ?? ''),
            'estudiante:sis:'.$this->normalizarIdentificador($datos['codigo_universitario'] ?? ''),
            'estudiante:correo:'.$this->normalizarCorreo($datos['correo'] ?? ''),
        ];
        sort($claves, SORT_STRING);

        foreach ($claves as $clave) {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', [$clave]);
        }
    }

    private function normalizarIdentificador(?string $valor): string
    {
        return mb_strtoupper(trim((string) $valor), 'UTF-8');
    }

    private function normalizarCorreo(?string $valor): string
    {
        return mb_strtolower(trim((string) $valor), 'UTF-8');
    }

    private function normalizarTexto(?string $valor): string
    {
        $normalizado = preg_replace('/\s+/u', ' ', trim((string) $valor));

        return mb_strtolower($normalizado ?? '', 'UTF-8');
    }

    private function filaError(int $numeroFila, string $mensaje, array $datos = []): array
    {
        return [
            'fila' => $numeroFila,
            'estado' => 'ERROR',
            'datos' => $datos,
            'errores' => [$mensaje],
            'estudiante_existente' => null,
            'carrera' => null,
            'asignaturas_importar' => collect(),
        ];
    }

    private function error(string $mensaje, int $status, array $extra = []): array
    {
        return [
            'error' => true,
            'status' => $status,
            'body' => ['message' => $mensaje, ...$extra],
        ];
    }
}
