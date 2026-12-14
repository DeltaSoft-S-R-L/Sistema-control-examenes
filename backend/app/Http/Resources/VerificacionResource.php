<?php

namespace App\Http\Resources;

use App\Models\Estudiante;
use App\Models\Examen;
use App\Services\EstudianteFotoService;
use App\Services\HabilitacionService;
use App\Services\HistorialDisciplinarioService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

class VerificacionResource extends JsonResource
{
    /**
     * Desactivar envoltura "data" para responder con la estructura directa.
     */
    public static $wrap = null;

    protected string $metodo;
    protected Estudiante $estudiante;
    protected Examen $examen;

    /**
     * Constructor flexible para aceptar ($metodo, $estudiante, $examen)
     * o un array asociativo ['metodo' => ..., 'estudiante' => ..., 'examen' => ...].
     */
    public function __construct(mixed $resource, ?Estudiante $estudiante = null, ?Examen $examen = null)
    {
        if (is_string($resource) && $estudiante instanceof Estudiante && $examen instanceof Examen) {
            $this->metodo = $resource;
            $this->estudiante = $estudiante;
            $this->examen = $examen;
            parent::__construct(null);
        } elseif (is_array($resource)) {
            $this->metodo = (string) ($resource['metodo'] ?? 'QR');
            $this->estudiante = $resource['estudiante'];
            $this->examen = $resource['examen'];
            parent::__construct($resource);
        } else {
            parent::__construct($resource);
        }
    }

    /**
     * Transformar el recurso a array según el contrato acordado de VER-01.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $fecha = $this->examen->fecha;
        if ($fecha instanceof \DateTimeInterface) {
            $fechaFormatted = $fecha->format('Y-m-d');
        } elseif (!empty($fecha)) {
            $fechaFormatted = substr((string) $fecha, 0, 10);
        } else {
            $fechaFormatted = null;
        }

        $habilitacion = HabilitacionService::verificarHabilitacion(
            $this->estudiante,
            $this->examen
        );
        $antecedentes = $habilitacion['habilitado']
            && in_array($request->user()?->rolCanonico(), ['DOCENTE', 'CONTROL_INGRESO'], true)
            ? HistorialDisciplinarioService::antecedentes((int) $this->estudiante->getKey())
            : [];

        return [
            'metodo' => $this->metodo,
            'estudiante' => Arr::only(self::datosEstudiante($this->estudiante), [
                'id', 'nombres', 'apellidos', 'ci', 'codigo_sis', 'url_foto', 'foto_url',
            ]),
            'examen' => [
                'id'         => (int) $this->examen->id_examen,
                'asignatura' => (string) ($this->examen->asignatura?->nombre ?? ''),
                'fecha'      => $fechaFormatted,
                'hora'       => (string) $this->examen->hora_inicio,
            ],
            'habilitacion' => $habilitacion,
            'antecedentes_disciplinarios' => $this->when($antecedentes !== [], $antecedentes),
        ];
    }

    /** @return array<string, int|string|null>|null */
    public static function datosEstudiante(?Estudiante $estudiante): ?array
    {
        if ($estudiante === null) {
            return null;
        }

        $id = (int) $estudiante->id_estudiante;
        $foto = $estudiante->foto;
        $urlFoto = null;
        if ($foto) {
            try {
                $urlFoto = app(EstudianteFotoService::class)->obtenerUrlTemporal(
                    $foto->cloudinary_public_id,
                    $foto->cloudinary_type,
                    $id
                );
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return [
            'id'                   => $id,
            'id_estudiante'        => $id,
            'nombre'               => (string) $estudiante->nombre,
            'nombres'              => (string) $estudiante->nombre,
            'apellido'             => (string) $estudiante->apellido,
            'apellidos'            => (string) $estudiante->apellido,
            'ci'                   => (string) $estudiante->ci,
            'codigo_universitario' => (string) $estudiante->codigo_universitario,
            'codigo_sis'           => (string) $estudiante->codigo_universitario,
            'url_foto'             => $urlFoto,
            'foto_url'             => $urlFoto,
        ];
    }
}
