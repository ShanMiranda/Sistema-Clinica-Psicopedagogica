<?php

namespace App\Http\Requests;

use App\Models\ContactoEmergenciaPersonal;
use App\Models\Paciente;
use App\Models\Usuario;
use App\Rules\Curp;
use App\Services\RegistroTemporal;
use App\Support\Curp as CurpSoporte;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;


class RegistroEspecialistaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'curp' => CurpSoporte::normalizar($this->curp),
            'correo' => $this->correo ? mb_strtolower(trim($this->correo)) : null,
        ]);
       
        app(RegistroTemporal::class)->conservarYCompletar($this);
        $this->convertedFiles = null;
    }

    public function rules(): array
    {
        $kb = config('clinica.limites.documento_kb');
        $pdf = ['file', 'mimes:pdf', 'mimetypes:application/pdf', "max:$kb"];

        return [
            'rol_solicitado' => ['required', Rule::in(config('clinica.roles_registrables'))],
            'nombre' => ['required', 'string', 'max:80'],
            'apellido_paterno' => ['required', 'string', 'max:80'],
            'apellido_materno' => ['nullable', 'string', 'max:80'],
            'fecha_nacimiento' => ['required', 'date', 'before:-15 years', 'after:1930-01-01'],
            'sexo' => ['required', Rule::in(array_keys(Paciente::SEXOS))],
            'curp' => ['required', new Curp($this->input('fecha_nacimiento'), $this->input('sexo')), Rule::unique('perfiles_personal', 'curp')->where(fn ($q) => $q->whereNotIn('usuario_id', Usuario::where('estado', 'rechazada')->select('id')))],
            'telefono' => ['required', 'string', 'regex:/^\d{1,9}$/'],
            'correo' => ['required', 'email', 'max:160'],
            'direccion' => ['required', 'string', 'max:500'],
            'contrasena' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:'.config('clinica.limites.foto_kb')],

            'contactos' => ['required', 'array', 'min:1', 'max:'.ContactoEmergenciaPersonal::MAXIMO],
            'contactos.0.nombre' => ['required', 'string', 'max:80'],
            'contactos.*.nombre' => ['nullable', 'string', 'max:80'],
            'contactos.*.apellido_paterno' => ['nullable', 'string', 'max:80'],
            'contactos.*.apellido_materno' => ['nullable', 'string', 'max:80'],
            'contactos.*.telefono' => ['required_with:contactos.*.nombre', 'nullable', 'regex:/^\d{1,9}$/'],
            'contactos.*.parentesco' => ['required_with:contactos.*.nombre', 'nullable', 'string', 'max:40'],

            'licenciatura' => ['required', 'string', 'max:120'],
            'matricula' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9]{1,20}$/'],
            'situacion_academica' => ['required', 'in:cursando,egresado'],
            'semestre' => ['nullable', 'required_if:situacion_academica,cursando', 'prohibited_if:situacion_academica,egresado', 'integer', 'between:1,8'],
            'modalidad' => ['required', 'in:matutino,vespertino'],
            'tipo_perfil' => ['required', Rule::in($this->input('situacion_academica') === 'egresado' ? ['profesional'] : ['profesional', 'practicante'])],
            'antecedentes' => ['nullable', 'string', 'max:3000'],
            'areas' => ['required', 'array', 'min:1'],
            'areas.*' => ['integer', 'exists:areas_clinicas,id'],
            'cursos' => ['nullable', 'array', 'max:10'],
            'cursos.*.nombre' => ['nullable', 'string', 'max:160'],
            'cursos.*.institucion' => ['nullable', 'string', 'max:160'],
            'cursos.*.fecha_conclusion' => ['nullable', 'date', 'before_or_equal:today'],

            'documentos.ine' => ['required', ...$pdf],
            'documentos.curp' => ['required', ...$pdf],
            'documentos.cv' => ['required', ...$pdf],
            'documentos.historial_academico' => ['required', ...$pdf],
            'documentos.comprobante_domicilio' => ['required', ...$pdf],
            'documentos.constancia_curso' => ['required', 'array', 'min:1', 'max:10'],
            'documentos.constancia_curso.*' => $pdf,
            'aviso_privacidad' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'curp.regex' => 'La CURP no tiene un formato válido (18 caracteres).',
            'curp.unique' => 'Ya existe un registro con esta CURP.',
            'fecha_nacimiento.before' => 'Verifica la fecha de nacimiento.',
            'documentos.*.required' => 'Falta adjuntar un documento obligatorio.',
            'documentos.constancia_curso.required' => 'Adjunta al menos una constancia de cursos.',
            'documentos.*.mimes' => 'Los documentos deben ser archivos PDF.',
            'documentos.*.mimetypes' => 'Los documentos deben ser archivos PDF.',
            'documentos.*.max' => 'Cada documento debe pesar como máximo 5 MB.',
            'documentos.constancia_curso.*.max' => 'Cada constancia debe pesar como máximo 5 MB.',
            'areas.required' => 'Selecciona al menos un área de interés.',
            'contactos.0.nombre.required' => 'Registra al menos un contacto de emergencia.',
            'aviso_privacidad.accepted' => 'Debes aceptar el uso de tus datos para el proceso de registro.',
            'matricula.regex' => 'La matrícula debe contener solo letras y números, sin espacios ni caracteres especiales.',
            'matricula.max' => 'La matrícula no puede tener más de 20 caracteres.',
        ];
    }

    public function attributes(): array
    {
        return [
            'documentos.ine' => 'INE', 'documentos.curp' => 'CURP (documento)', 'documentos.cv' => 'currículum vitae',
            'documentos.historial_academico' => 'historial académico', 'documentos.comprobante_domicilio' => 'comprobante de domicilio',
            'apellido_paterno' => 'apellido paterno', 'fecha_nacimiento' => 'fecha de nacimiento', 'contrasena' => 'contraseña',
            'matricula' => 'matrícula', 'semestre' => 'semestre', 'situacion_academica' => 'situación académica',
            'tipo_perfil' => 'tipo de perfil', 'rol_solicitado' => 'puesto solicitado',
        ];
    }
}