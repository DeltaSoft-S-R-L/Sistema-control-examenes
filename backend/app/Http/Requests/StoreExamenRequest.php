<?php

namespace App\Http\Requests;

use App\Services\TraslapeAmbienteService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreExamenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id_asignatura' => [
                'required',
                'integer',
                'exists:asignatura,id_asignatura',
            ],
            'nombre' => [
                'required',
                'string',
                'max:150',
            ],
            'fecha' => [
                'required',
                'date',
                'after_or_equal:'.now((string) config('app.exam_timezone', 'America/La_Paz'))->toDateString(),
            ],
            'hora_inicio' => [
                'required',
                'date_format:H:i',
            ],
            'duracion_minutos' => [
                'required',
                'integer',
                'min:15',
                'max:300', // max 5 horas
            ],
            'descripcion' => [
                'nullable',
                'string',
                'max:1000',
            ],
            'estado' => [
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
            'fecha.after_or_equal' => 'La fecha del examen no puede estar en el pasado.',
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

            $data = $validator->getData();

            $ambientes = [];
            if (!empty($data['id_ambientes']) && is_array($data['id_ambientes'])) {
                $ambientes = array_unique(array_filter(array_map('intval', $data['id_ambientes'])));
            } elseif (!empty($data['id_ambiente'])) {
                $ambientes = [(int) $data['id_ambiente']];
            }

            if (empty($ambientes)) {
                return;
            }

            foreach ($ambientes as $idAmbiente) {
                if (!TraslapeAmbienteService::estaAdministrativamenteDisponible((int) $idAmbiente)) {
                    $validator->errors()->add(
                        'id_ambientes',
                        'El ambiente seleccionado está deshabilitado por mantenimiento.'
                    );
                    $validator->errors()->add(
                        'id_ambiente',
                        'El ambiente seleccionado está deshabilitado por mantenimiento.'
                    );
                    break;
                }

                $hayConflicto = TraslapeAmbienteService::existeConflicto(
                    (int) $idAmbiente,
                    $data['fecha'],
                    $data['hora_inicio'],
                    (int) $data['duracion_minutos']
                );

                if ($hayConflicto) {
                    $validator->errors()->add(
                        'id_ambientes',
                        'El ambiente seleccionado ya está ocupado por otro examen en ese horario.'
                    );
                    $validator->errors()->add(
                        'id_ambiente',
                        'El ambiente seleccionado ya está ocupado por otro examen en ese horario.'
                    );
                    break;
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
