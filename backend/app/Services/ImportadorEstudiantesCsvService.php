<?php

namespace App\Services;

use App\Mail\BienvenidaEstudianteMail;
use App\Models\Asignatura;
use App\Models\Carrera;
use App\Models\Estudiante;
use App\Models\Usuario;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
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

    public function verificar(UploadedFile $archivo, Usuario $usuario, ?int $idAsignaturaDestino): array
    {
        $analisis = $this->analizar($archivo, $usuario, $idAsignaturaDestino);
        if (isset($analisis['error'])) {
            return $analisis;
        }

        $filas = $analisis['filas'];
        $resumen = [
            'filas' => count($filas),
            'nuevos' => 0,
            'existentes' => 0,
            'duplicados' => 0,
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
            } elseif ($estado === 'DUPLICADO') {
                $resumen['duplicados']++;
                $resumen['con_errores']++;
            } else {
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

    public function importar(UploadedFile $archivo, Usuario $usuario, ?int $idAsignaturaDestino): array
    {
        $analisis = $this->analizar($archivo, $usuario, $idAsignaturaDestino);
        if (isset($analisis['error'])) {
            return $analisis;
        }

        $importados = 0;
        $errores = [];

        foreach ($analisis['filas'] as $fila) {
            if (!in_array($fila['estado'], ['NUEVO', 'EXISTENTE'], true)) {
                $errores[] = [
                    'fila' => $fila['fila'],
                    'mensaje' => implode(' ', $fila['errores']),
                ];
                continue;
            }

            try {
                $usuarioParaActivar = DB::transaction(function () use ($fila) {
                    /** @var Estudiante|null $existente */
                    $existente = $fila['estudiante_existente'];
                    $datos = $fila['datos'];

                    if ($existente) {
                        $estudiante = $existente->fresh();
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

                    $estudiante->asignaturas()->syncWithoutDetaching(
                        $fila['asignaturas_importar']->pluck('id_asignatura')->all()
                    );

                    return app(CuentaEstudianteService::class)->crearCuenta($estudiante);
                });

                $importados++;

                if ($usuarioParaActivar !== null) {
                    try {
                        Mail::to($usuarioParaActivar->correo)->send(new BienvenidaEstudianteMail($usuarioParaActivar));
                    } catch (\Throwable $e) {
                        report($e);
                    }
                }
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
            'errores' => $errores,
        ];
    }

    private function analizar(UploadedFile $archivo, Usuario $usuario, ?int $idAsignaturaDestino): array
    {
        $rol = strtoupper($usuario->rol?->nombre ?? '');
        if (!in_array($rol, ['ADMINISTRADOR', 'DOCENTE'], true)) {
            abort(403, 'No tienes permiso para importar estudiantes.');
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

        if ($encabezados !== self::COLUMNAS) {
            fclose($handle);
            return $this->error('El formato del archivo CSV no es válido.', 422, [
                'columnas_esperadas' => self::COLUMNAS,
            ]);
        }

        $filas = [];
        $vistos = ['ci' => [], 'sis' => []];
        $numeroFila = 1;

        while (($valores = fgetcsv($handle, null, $delimitador, '"', '\\')) !== false) {
            $numeroFila++;
            while (count($valores) > 0 && trim((string) end($valores)) === '') {
                array_pop($valores);
            }
            if (count(array_filter($valores, fn ($valor) => trim((string) $valor) !== '')) === 0) {
                continue;
            }

            if (count($valores) !== count(self::COLUMNAS)) {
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
            $datos = array_combine(self::COLUMNAS, $valores);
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

            $ciNormalizado = strtoupper($datos['ci']);
            $sisNormalizado = strtoupper($datos['codigo_universitario']);
            $filaDuplicada = $vistos['ci'][$ciNormalizado] ?? $vistos['sis'][$sisNormalizado] ?? null;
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
            $vistos['ci'][$ciNormalizado] = $numeroFila;
            $vistos['sis'][$sisNormalizado] = $numeroFila;

            $porCi = Estudiante::query()->where('ci', $datos['ci'])->first();
            $porCodigo = Estudiante::query()->where('codigo_universitario', $datos['codigo_universitario'])->first();

            if ($porCi && $porCodigo && $porCi->id_estudiante !== $porCodigo->id_estudiante) {
                $filas[] = $this->filaError($numeroFila, 'El CI y el código universitario pertenecen a estudiantes diferentes.', $datos);
                continue;
            }

            $estudianteExistente = $porCi ?? $porCodigo;
            if ($estudianteExistente && (
                $estudianteExistente->ci !== $datos['ci'] ||
                $estudianteExistente->codigo_universitario !== $datos['codigo_universitario']
            )) {
                $filas[] = $this->filaError($numeroFila, 'El CI o el código universitario no coincide con el estudiante registrado.', $datos);
                continue;
            }

            if ($estudianteExistente && (int) $estudianteExistente->id_carrera !== (int) $carrera->id_carrera) {
                $filas[] = $this->filaError($numeroFila, 'La carrera del CSV no coincide con la carrera registrada del estudiante.', $datos);
                continue;
            }

            $asignaturasImportar = $rol === 'DOCENTE' && $idAsignaturaDestino !== null
                ? $asignaturas->where('id_asignatura', $idAsignaturaDestino)->values()
                : $asignaturas;

            $filas[] = [
                'fila' => $numeroFila,
                'estado' => $estudianteExistente ? 'EXISTENTE' : 'NUEVO',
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
