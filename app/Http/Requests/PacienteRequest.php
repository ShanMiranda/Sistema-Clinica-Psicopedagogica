<?php

namespace App\Http\Requests;

use App\Models\Paciente;
use App\Rules\Curp;
use App\Support\Curp as CurpSoporte;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PacienteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->tienePermiso('pacientes.crear');
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['curp' => CurpSoporte::normalizar($this->curp)]);
    }

    /** Datos generales editables sin autorización. */
    public static function reglasGenerales(): array
    {
        return [
            'sexo' => ['nullable', Rule::in(array_keys(Paciente::SEXOS))],
            'escuela' => ['nullable', 'string', 'max:160'],
            'nivel_escolar' => ['nullable', 'string', 'max:40'],
            'grado_escolar' => ['nullable', 'string', 'max:40'],
            'motivo_consulta' => ['nullable', 'string', 'max:3000'],
            'datos_generales' => ['nullable', 'string', 'max:3000'],
            'area_clinica_id' => ['nullable', 'integer', 'exists:areas_clinicas,id'],
        ];
    }

    public static function reglasFechaNacimiento(): array
    {
        return [
            'required',
            'date',
            'after_or_equal:'.today()->subYearsNoOverflow(70)->toDateString(),
            'before_or_equal:'.today()->subMonthsNoOverflow(3)->toDateString(),
        ];
    }

    public static function mensajesFechaNacimiento(string $campo = 'fecha_nacimiento'): array
    {
        return [
            "{$campo}.after_or_equal" => 'El paciente no puede tener más de 70 años.',
            "{$campo}.before_or_equal" => 'El paciente debe tener al menos 3 meses de edad.',
        ];
    }

    public function rules(): array
    {
        $tel = 'regex:/^[0-9 +()-]{8,20}$/';

        return self::reglasGenerales() + [
            'nombre' => ['required', 'string', 'max:80'],
            'apellido_paterno' => ['required', 'string', 'max:80'],
            'apellido_materno' => ['nullable', 'string', 'max:80'],
            'fecha_nacimiento' => self::reglasFechaNacimiento(),
            'curp' => ['nullable', new Curp($this->input('fecha_nacimiento'), $this->input('sexo')), 'unique:pacientes,curp'],
            'confirmar_no_duplicado' => ['nullable', 'boolean'],
            'tutores' => ['nullable', 'array', 'max:4'],
            'tutores.*.tutor_id' => ['nullable', 'integer'],
            'tutores.*.nombre' => ['nullable', 'string', 'max:80'],
            'tutores.*.apellido_paterno' => ['required_with:tutores.*.nombre', 'nullable', 'string', 'max:80'],
            'tutores.*.apellido_materno' => ['nullable', 'string', 'max:80'],
            'tutores.*.parentesco' => ['required_with:tutores.*.nombre,tutores.*.tutor_id', 'nullable', 'string', 'max:40'],
            'tutores.*.telefono_celular' => ['required_with:tutores.*.nombre', 'nullable', $tel],
            'tutores.*.telefono_casa' => ['nullable', $tel],
            'tutores.*.correo' => ['nullable', 'email', 'max:160'],
            'tutores.*.direccion' => ['nullable', 'string', 'max:500'],
            'tutores.*.contacto_adicional' => ['nullable', 'string', 'max:500'],
            'tutores.*.es_principal' => ['nullable', 'boolean'],
            'tutores.*.es_contacto_emergencia' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return self::mensajesFechaNacimiento() + [
            'curp.regex' => 'La CURP no tiene un formato válido.',
            'curp.unique' => 'Ya existe un paciente registrado con esta CURP.',
            'tutores.*.apellido_paterno.required_with' => 'Captura el apellido paterno del tutor.',
            'tutores.*.parentesco.required_with' => 'Indica el parentesco del tutor.',
            'tutores.*.telefono_celular.required_with' => 'Captura el teléfono celular del tutor.',
            'tutores.*.telefono_celular.regex' => 'El teléfono del tutor no es válido.',
        ];
    }
}