<?php

namespace App\Http\Requests;

use App\Models\ContactoEmergenciaPersonal;
use App\Models\Paciente;
use App\Models\Rol;
use App\Rules\Curp;
use App\Support\Curp as CurpSoporte;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;


class PersonalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->tienePermiso('personal.gestionar');
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['curp' => CurpSoporte::normalizar($this->curp)]);
    }

    public function rules(): array
    {
        $usuario = $this->route('usuario');
        $creando = ! $usuario;

        return [
            'correo' => [$creando ? 'required' : 'prohibited', 'email', 'max:160', 'unique:usuarios,correo'],
            'contrasena' => [$creando ? 'required' : 'prohibited', Password::min(10)->letters()->numbers()],
            'roles' => [$creando ? 'required' : 'prohibited', 'array', 'min:1'],
            'roles.*' => ['integer', Rule::in(Rol::idsAsignablesPor($this->user()))],
            'nombre' => [$creando ? 'required' : 'prohibited', 'string', 'max:80'],
            'apellido_paterno' => [$creando ? 'required' : 'prohibited', 'string', 'max:80'],
            'apellido_materno' => [$creando ? 'nullable' : 'prohibited', 'string', 'max:80'],
            'curp' => ['nullable', $creando ? new Curp($this->input('fecha_nacimiento'), $this->input('sexo')) : 'prohibited', 'unique:perfiles_personal,curp'],
            'fecha_nacimiento' => [$creando ? 'nullable' : 'prohibited', 'date', 'before:-15 years'],
            'sexo' => ['nullable', Rule::in(array_keys(Paciente::SEXOS))],
            'contactos' => [$creando ? 'nullable' : 'prohibited', 'array', 'max:'.ContactoEmergenciaPersonal::MAXIMO],
            'contactos.*.nombre' => ['nullable', 'string', 'max:80'],
            'contactos.*.apellido_paterno' => ['nullable', 'string', 'max:80'],
            'contactos.*.apellido_materno' => ['nullable', 'string', 'max:80'],
            'contactos.*.telefono' => ['required_with:contactos.*.nombre', 'nullable', 'regex:/^\d{1,9}$/'],
            'contactos.*.parentesco' => ['required_with:contactos.*.nombre', 'nullable', 'string', 'max:40'],
            'telefono' => ['nullable', 'regex:/^\d{1,9}$/'],
            'direccion' => ['nullable', 'string', 'max:500'],
            'licenciatura' => ['nullable', 'string', 'max:120'],
            'matricula' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9]{1,20}$/'],
            'semestre' => ['nullable', 'integer', 'between:1,14'],
            'modalidad' => ['nullable', Rule::in(['matutino', 'vespertino'])],
            'tipo_perfil' => ['nullable', Rule::in(['profesional', 'practicante'])],
            'antecedentes' => ['nullable', 'string', 'max:3000'],
            'areas' => ['nullable', 'array'],
            'areas.*' => ['integer', 'exists:areas_clinicas,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'correo.prohibited' => 'El correo se modifica desde «Datos críticos» con autorización.',
            'matricula.regex' => 'La matrícula debe contener solo letras y números, sin espacios ni caracteres especiales.',
            'matricula.max' => 'La matrícula no puede tener más de 20 caracteres.',
        ];
    }
}