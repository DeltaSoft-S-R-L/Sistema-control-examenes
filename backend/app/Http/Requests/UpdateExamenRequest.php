<?php

namespace App\Http\Requests;

use App\Models\Examen;
use App\Services\TraslapeAmbienteService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateExamenRequest extends FormRequest
{
    public function authorize(): bool
    {
        $examen = Examen::findOrFail($this->route('examene'));
        return $examen->accesiblePara($this->user());
    }

    public function rules(): array
    {
        return [
            'id_asignatura' => [
                'sometimes',
                'required',
                'integer',
                'exists:asignatura,id_asignatura',
            ],
            'nombre' => [
                'sometimes',
                'required',
                'string',
                'max:150',
            ],
            'fecha' => [
                'sometimes',
                'required',
                'date',
                // Removido 'after_or_equal:today' ya que se podría actualizar un examen pasado.
            ],
            'hora_inicio' => [
                'sometimes',
                'required',
                'date_format:H:i',
            ],
            'duracion_minutos' => [
                'sometimes',
                'required',
                'integer',
                'min:15',
                'max:300',
            ],
            'descripcion' => [
                'nullable',
                'string',
                'max:1000',
            ],
            'estado' => [
                'sometimes',
                'required',
                'string',
                'in:PROGRAMADO,EN_CURSO,FINALIZADO,CANCELADO,programado,en_curso,finalizado,cancelado',
            ],
            'requiere_foto' => ['sometimes', 'boolean'],
            'id_ambiente' => [
                'nullable',
                'integer',
                'exists:ambiente,id_ambiente',
            ],
            'id_ambientes' => [
                'nullable',
                'array',
            ],
            'id_ambientes.*' => [
                'integer',
                'exists:ambiente,id_ambiente',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'id_asignatura.required' => 'Debe seleccionar una asignatura.',
            'id_asignatura.exists' => 'La asignatura seleccionada no existe.',
            'nombre.required' => 'El nombre del examen es obligatorio.',
            'fecha.required' => 'La fecha del examen es obligatoria.',
            'hora_inicio.required' => 'La hora de inicio es obligatoria.',
            'hora_inicio.date_format' => 'La hora de inicio debe tener el formato HH:MM.',
            'duracion_minutos.required' => 'La duración del examen es obligatoria.',
            'duracion_minutos.min' => 'El examen debe durar al menos 15 minutos.',
            'duracion_minutos.max' => 'El examen no puede durar más de 300 minutos (5 horas).',
            'estado.required' => 'El estado del examen es obligatorio.',
            'estado.in' => 'El estado seleccionado no es válido.',
            'id_ambiente.exists' => 'El ambiente seleccionado no existe.',
            'id_ambientes.*.exists' => 'Uno de los ambientes seleccionados no existe.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $id = $this->route('examene');

            $examen = Examen::with('asignacionesAmbiente')->find($id);

            if (! $examen) {
                return;
            }

            $data = $validator->getData();

            // Si se envía id_ambientes o id_ambiente, se actualizan los ambientes
            if (array_key_exists('id_ambientes', $data)) {
                $ambientes = is_array($data['id_ambientes'])
                    ? array_unique(array_filter(array_map('intval', $data['id_ambientes'])))
                    : [];
            } elseif (array_key_exists('id_ambiente', $data)) {
                $ambientes = empty($data['id_ambiente'])
                    ? []
                    : [(int) $data['id_ambiente']];
            } else {
                // Si no se envía, se conservan todos los ambientes actuales.
                $ambientes = $examen->asignacionesAmbiente
                    ->pluck('id_ambiente')
                    ->map(fn ($idAmbiente) => (int) $idAmbiente)
                    ->unique()
                    ->all();
            }

            if (empty($ambientes)) {
                return;
            }

            $estadoNuevo = strtoupper((string) ($data['estado'] ?? $examen->estado));
            $cambioDeProgramacion = array_key_exists('fecha', $data)
                || array_key_exists('hora_inicio', $data)
                || array_key_exists('duracion_minutos', $data)
                || array_key_exists('id_ambiente', $data)
                || array_key_exists('id_ambientes', $data)
                || array_key_exists('estado', $data);
            if (!$cambioDeProgramacion || in_array($estadoNuevo, ['CANCELADO', 'FINALIZADO'], true)) {
                return;
            }

            $fecha = $data['fecha']
                ?? $examen->fecha->format('Y-m-d');

            $horaInicio = $data['hora_inicio']
                ?? substr($examen->hora_inicio, 0, 5);

            $duracion = (int) ($data['duracion_minutos']
                ?? $examen->duracion_minutos);

            foreach ($ambientes as $idAmbiente) {
                if (!TraslapeAmbienteService::estaAdministrativamenteDisponible((int) $idAmbiente)) {
                    $validator->errors()->add(
                        'id_ambientes',
                        "El ambiente {$idAmbiente} está deshabilitado por mantenimiento."
                    );
                    $validator->errors()->add(
                        'id_ambiente',
                        "El ambiente {$idAmbiente} está deshabilitado por mantenimiento."
                    );

                    return;
                }

                $hayConflicto = TraslapeAmbienteService::existeConflicto(
                    $idAmbiente,
                    $fecha,
                    $horaInicio,
                    $duracion,
                    (int) $examen->id_examen
                );

                if ($hayConflicto) {
                    $validator->errors()->add(
                        'id_ambientes',
                        "El ambiente {$idAmbiente} ya está ocupado por otro examen en ese horario."
                    );
                    $validator->errors()->add(
                        'id_ambiente',
                        "El ambiente {$idAmbiente} ya está ocupado por otro examen en ese horario."
                    );

                    return;
                }
            }
        });
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('estado')) {
            $this->merge([
                'estado' => strtoupper($this->estado),
            ]);
        }
    }
}
