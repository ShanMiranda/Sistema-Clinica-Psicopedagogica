<?php

namespace App\Services\Operaciones;

use App\Models\AreaClinica;
use App\Models\SolicitudAutorizacion;
use App\Models\Usuario;
use App\Rules\Curp;
use App\Services\Auditoria;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Corrección de datos propios: el personal solicita autorización y coordinación aplica sus cambios directamente.
 */

class CorregirDatosPropios extends EditarIdentidadPersonal
{
    public const CAMPOS_PROPIOS = [
        'correo', 'nombre', 'apellido_paterno', 'apellido_materno', 'curp', 'fecha_nacimiento',
        'sexo', 'licenciatura', 'modalidad', 'tipo_perfil', 'areas',
    ];

    private const ETIQUETAS = [
        'correo' => 'Correo de acceso', 'nombre' => 'Nombre(s)', 'apellido_paterno' => 'Apellido paterno',
        'apellido_materno' => 'Apellido materno', 'curp' => 'CURP', 'fecha_nacimiento' => 'Fecha de nacimiento',
        'sexo' => 'Sexo', 'licenciatura' => 'Licenciatura', 'modalidad' => 'Modalidad', 'tipo_perfil' => 'Tipo de perfil',
        'areas' => 'Áreas de interés',
    ];

    public function etiqueta(): string
    {
        return 'Corregir mis datos';
    }

    public function validarCarga(array $carga, Usuario $actor): void
    {
        abort_unless((int) ($carga['usuario_id'] ?? 0) === $actor->id, 403, 'Solo puedes solicitar la corrección de tus propios datos.');
        $this->validarCampos($carga);
    }

    /** Forma canónica de los datos: vacíos en null y áreas como lista ordenada de identificadores. */
    public static function normalizar(array $campos): array
    {
        $normal = [];
        foreach (self::CAMPOS_PROPIOS as $c) {
            $normal[$c] = $c === 'areas'
                ? collect($campos['areas'] ?? [])->map(fn ($id) => (int) $id)->unique()->sort()->values()->all()
                : (($campos[$c] ?? null) === '' ? null : ($campos[$c] ?? null));
        }

        return $normal;
    }

    protected function validarCampos(array $carga): void
    {
        $u = $this->objetivo($carga);
        $campos = $carga['campos'] ?? [];
        Validator::make($campos, [
            'correo' => ['required', 'email', 'max:160', 'unique:usuarios,correo,'.$u->id],
            'nombre' => ['required', 'string', 'max:80'],
            'apellido_paterno' => ['required', 'string', 'max:80'],
            'apellido_materno' => ['nullable', 'string', 'max:80'],
            // La CURP se valida con el sexo solicitado, no con el que está registrado.
            'curp' => ['nullable', new Curp($campos['fecha_nacimiento'] ?? null, $campos['sexo'] ?? $u->perfil?->sexo), 'unique:perfiles_personal,curp,'.$u->perfil?->id],
            'fecha_nacimiento' => ['nullable', 'date', 'before:today'],
            'sexo' => ['nullable', Rule::in(['masculino', 'femenino', 'otro'])],
            'licenciatura' => ['nullable', 'string', 'max:120'],
            'modalidad' => ['nullable', Rule::in(['matutino', 'vespertino'])],
            'tipo_perfil' => ['nullable', Rule::in(['profesional', 'practicante'])],
            'areas' => ['nullable', 'array'],
            'areas.*' => ['integer', Rule::in(AreaClinica::activas()->pluck('id')->all())],
        ])->validate();
    }

    public function valoresActuales(array $carga): array
    {
        $u = $this->objetivo($carga)->load('perfil.areas');
        $p = $u->perfil;

        return self::normalizar([
            'correo' => $u->correo,
            'nombre' => $p?->nombre, 'apellido_paterno' => $p?->apellido_paterno, 'apellido_materno' => $p?->apellido_materno,
            'curp' => $p?->curp, 'fecha_nacimiento' => $p?->fecha_nacimiento?->format('Y-m-d'),
            'sexo' => $p?->sexo, 'licenciatura' => $p?->licenciatura, 'modalidad' => $p?->modalidad, 'tipo_perfil' => $p?->tipo_perfil,
            'areas' => $p?->areas->pluck('id')->all() ?? [],
        ]);
    }

    public function describir(array $carga): array
    {
        $u = $this->objetivo($carga)->load('perfil.areas');
        $actuales = $this->valoresActuales($carga);
        $pedidos = self::normalizar($carga['campos'] ?? []);
        $nombresArea = AreaClinica::whereIn('id', array_merge($actuales['areas'], $pedidos['areas']))->pluck('nombre', 'id');

        $filas = ['Colaborador' => $u->nombre_completo];
        foreach (self::CAMPOS_PROPIOS as $c) {
            if ($actuales[$c] == $pedidos[$c]) {
                continue;
            }
            $texto = fn ($v) => $c === 'areas'
                ? (collect($v)->map(fn ($id) => $nombresArea[$id] ?? $id)->implode(', ') ?: '—')
                : ($v ?? '—');
            $filas[self::ETIQUETAS[$c]] = $texto($actuales[$c]).' → '.$texto($pedidos[$c]);
        }

        return $filas;
    }

    public function ejecutar(array $carga, Usuario $actor, SolicitudAutorizacion $autorizacion): mixed
    {
        return $this->aplicar($carga, $actor, $autorizacion);
    }

    public function ejecutarDirectamente(array $carga, Usuario $actor): Usuario
    {
        abort_unless($actor->esCoordinador() && (int) ($carga['usuario_id'] ?? 0) === $actor->id, 403);
        $this->validarCampos($carga);

        return $this->aplicar($carga, $actor, null);
    }

    private function aplicar(array $carga, Usuario $actor, ?SolicitudAutorizacion $autorizacion): Usuario
    {
        $u = $this->objetivo($carga);
        $campos = self::normalizar($carga['campos']);

        $u->correo = $campos['correo'];
        [$a1, $d1] = Auditoria::diferencias($u);
        $u->save();

        $perfil = $u->perfil;
        $perfil->fill(collect($campos)->only(['nombre', 'apellido_paterno', 'apellido_materno', 'curp', 'fecha_nacimiento', 'sexo', 'licenciatura', 'modalidad', 'tipo_perfil'])->all());
        [$a2, $d2] = Auditoria::diferencias($perfil);
        $perfil->save();

        $areasAntes = $perfil->areas()->pluck('nombre')->sort()->implode(', ');
        $perfil->areas()->sync($campos['areas']);
        $areasDespues = AreaClinica::whereIn('id', $campos['areas'])->pluck('nombre')->sort()->implode(', ');
        if ($areasAntes !== $areasDespues) {
            $a2['areas'] = $areasAntes ?: null;
            $d2['areas'] = $areasDespues ?: null;
        }

        Auditoria::registrar($autorizacion ? 'correccion_critica' : 'correccion_directa', 'personal',
            "Corrección de datos de {$u->nombre_completo}", $u,
            $a1 + $a2, $d1 + $d2, $autorizacion?->justificacion ?? 'Actualización directa por el coordinador.',
            $autorizacion?->id, $actor);

        return $u;
    }
}