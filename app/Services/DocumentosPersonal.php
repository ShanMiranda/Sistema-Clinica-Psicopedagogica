<?php

namespace App\Services;

use App\Models\DocumentoPersonal;
use App\Models\PerfilPersonal;
use App\Models\Usuario;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Expediente documental del personal.
 * - El coordinador incorpora documentos aprobados, incluso los propios, que puede reemplazar directamente.
 * - El resto del personal carga documentos pendientes; quedan «en revisión» hasta que coordinación decide.
 * Un documento aprobado reemplaza al anterior del mismo tipo (que se conserva como histórico con borrado lógico),
 * salvo las constancias de cursos, que pueden ser varias.
 */
class DocumentosPersonal
{
    public function incorporar(PerfilPersonal $perfil, string $tipo, UploadedFile $archivo, Usuario $coordinador, bool $reemplazar = false): DocumentoPersonal
    {
        return DB::transaction(function () use ($perfil, $tipo, $archivo, $coordinador, $reemplazar) {
            PerfilPersonal::whereKey($perfil->id)->lockForUpdate()->firstOrFail();
            $this->exigirApartadoDisponible($perfil, $tipo, $reemplazar);
            $this->exigirPdfUnico($perfil, $tipo, $archivo);
            $this->retirarRechazados($perfil, $tipo);
            $vigenteAnterior = $tipo === 'constancia_curso' ? null : $perfil->documentos()
                ->where('tipo', $tipo)->where('estado_revision', 'aprobado')->first();
            if ($vigenteAnterior) {
                $vigenteAnterior->delete();
            }
            $doc = $this->crear($perfil, $tipo, $archivo, $coordinador, [
                'estado_revision' => 'aprobado', 'revisado_por' => $coordinador->id, 'revisado_en' => now(),
            ]);
            if ($vigenteAnterior) {
                Auditoria::registrar('sustituir_documento', 'personal',
                    "Documento {$doc->tipo_legible} sustituido en el expediente de {$perfil->usuario->nombre_completo}",
                    $doc, ['documento_anterior_id' => $vigenteAnterior->id, 'estado_anterior' => 'aprobado'],
                    ['estado_nuevo' => 'aprobado']);
            }
            Auditoria::registrar('cargar_documento', 'personal', "Documento {$doc->tipo_legible} incorporado al expediente de {$perfil->usuario->nombre_completo}", $doc);

            return $doc;
        });
    }

    public function cargarPropio(PerfilPersonal $perfil, string $tipo, UploadedFile $archivo, Usuario $colaborador): DocumentoPersonal
    {
        $esCoordinador = $colaborador->esCoordinador();

        return DB::transaction(function () use ($perfil, $tipo, $archivo, $colaborador, $esCoordinador) {
            PerfilPersonal::whereKey($perfil->id)->lockForUpdate()->firstOrFail();
            $this->exigirApartadoDisponible($perfil, $tipo, $esCoordinador, $esCoordinador);
            $this->exigirPdfUnico($perfil, $tipo, $archivo);
            $this->retirarRechazados($perfil, $tipo);
            if ($esCoordinador && $tipo !== 'constancia_curso') {
                $perfil->documentos()->where('tipo', $tipo)->whereIn('estado_revision', ['aprobado', 'en_revision'])->get()->each->delete();
            }
            $estado = $esCoordinador
                ? ['estado_revision' => 'aprobado', 'revisado_por' => $colaborador->id, 'revisado_en' => now()]
                : ['estado_revision' => 'en_revision'];
            $doc = $this->crear($perfil, $tipo, $archivo, $colaborador, $estado);
            Auditoria::registrar('cargar_documento', 'personal', $esCoordinador
                ? "{$colaborador->nombre_completo} actualizó su documento {$doc->tipo_legible}; quedó aprobado"
                : "{$colaborador->nombre_completo} envió su documento {$doc->tipo_legible} para revisión", $doc);
            if (! $esCoordinador) {
                Notificador::enviar(Notificador::conPermiso('personal.documentos.gestionar'), 'documento.revision', 'Documento por revisar',
                    "{$colaborador->nombre_completo} envió su documento «{$doc->tipo_legible}».", route('personal.show', $colaborador).'#expediente', $doc);
            }

            return $doc;
        });
    }

    public function aprobar(DocumentoPersonal $doc, Usuario $coordinador): void
    {
        $this->exigirEnRevision($doc);
        DB::transaction(function () use ($doc, $coordinador) {
            $this->retirarAnteriores($doc->tipo, $doc->perfil_personal_id); // primero se retira el vigente: solo puede haber uno aprobado por tipo
            $doc->forceFill(['estado_revision' => 'aprobado', 'revisado_por' => $coordinador->id, 'revisado_en' => now(), 'motivo_rechazo' => null])->save();
            Auditoria::registrar('aprobar_documento', 'personal', "Documento {$doc->tipo_legible} de {$doc->perfil->usuario->nombre_completo} aprobado", $doc,
                ['estado_revision' => 'en_revision'], ['estado_revision' => 'aprobado']);
            Notificador::enviar($doc->perfil->usuario, 'documento.aprobado', 'Documento aprobado',
                "La coordinación aprobó tu documento «{$doc->tipo_legible}».", route('perfil.show').'#expediente', $doc);
        });
    }

    public function rechazar(DocumentoPersonal $doc, string $motivo, Usuario $coordinador): void
    {
        $this->exigirEnRevision($doc);
        DB::transaction(function () use ($doc, $motivo, $coordinador) {
            $doc->forceFill(['estado_revision' => 'rechazado', 'revisado_por' => $coordinador->id, 'revisado_en' => now(), 'motivo_rechazo' => $motivo])->save();
            Auditoria::registrar('rechazar_documento', 'personal', "Documento {$doc->tipo_legible} de {$doc->perfil->usuario->nombre_completo} rechazado", $doc,
                ['estado_revision' => 'en_revision'], ['estado_revision' => 'rechazado'], $motivo);
            Notificador::enviar($doc->perfil->usuario, 'documento.rechazado', 'Documento rechazado',
                "La coordinación rechazó tu documento «{$doc->tipo_legible}». Motivo: {$motivo}", route('perfil.show').'#expediente', $doc);
        });
    }

    /** Procesa una selección masiva sin permitir que estados o permisos cambien entre documentos. */
    public function aprobarMasivo(array $ids, Usuario $coordinador): array
    {
        abort_unless($coordinador->tienePermiso('personal.documentos.gestionar'), 403);
        $resultado = ['aprobados' => 0, 'omitidos' => []];

        foreach (array_values(array_unique(array_map('intval', $ids))) as $id) {
            $doc = DocumentoPersonal::withTrashed()->find($id);
            if (! $doc || $doc->trashed() || $doc->estado_revision !== 'en_revision') {
                $resultado['omitidos'][] = $id;
                continue;
            }
            try {
                $this->aprobar($doc, $coordinador);
                $resultado['aprobados']++;
            } catch (ValidationException $e) {
                $resultado['omitidos'][] = $id;
            }
        }

        return $resultado;
    }

    public function rechazarMasivo(array $ids, string $motivo, Usuario $coordinador): array
    {
        abort_unless($coordinador->tienePermiso('personal.documentos.gestionar'), 403);
        $resultado = ['rechazados' => 0, 'omitidos' => []];

        foreach (array_values(array_unique(array_map('intval', $ids))) as $id) {
            $doc = DocumentoPersonal::withTrashed()->find($id);
            if (! $doc || $doc->trashed() || $doc->estado_revision !== 'en_revision') {
                $resultado['omitidos'][] = $id;
                continue;
            }
            try {
                $this->rechazar($doc, $motivo, $coordinador);
                $resultado['rechazados']++;
            } catch (ValidationException $e) {
                $resultado['omitidos'][] = $id;
            }
        }

        return $resultado;
    }

    private function crear(PerfilPersonal $perfil, string $tipo, UploadedFile $archivo, Usuario $actor, array $estado): DocumentoPersonal
    {
        return $perfil->documentos()->create(
            Archivos::guardar($archivo, "personal/{$perfil->id}/documentos", ['application/pdf'])
            + ['tipo' => $tipo, 'subido_por' => $actor->id] + $estado
        );
    }

    private function exigirApartadoDisponible(PerfilPersonal $perfil, string $tipo, bool $reemplazar = false, bool $permitirPendiente = false): void
    {
        if ($tipo === 'constancia_curso') {
            return;
        }

        $etiqueta = config('clinica.documentos_requeridos')[$tipo] ?? $tipo;
        if (! $reemplazar && $perfil->documentos()->where('tipo', $tipo)->where('estado_revision', 'aprobado')->exists()) {
            throw ValidationException::withMessages([
                'archivo' => "El apartado «{$etiqueta}» ya tiene un documento aprobado y no admite otra carga.",
            ]);
        }

        if (! $permitirPendiente && $perfil->documentos()->where('tipo', $tipo)->where('estado_revision', 'en_revision')->exists()) {
            throw ValidationException::withMessages([
                'archivo' => "El apartado «{$etiqueta}» ya tiene un documento en revisión. Espera la respuesta de coordinación.",
            ]);
        }
    }

    private function exigirPdfUnico(PerfilPersonal $perfil, string $tipo, UploadedFile $archivo): void
    {
        $huella = Archivos::huella($archivo);
        $mismoCampo = DocumentoPersonal::withTrashed()
            ->where('perfil_personal_id', $perfil->id)
            ->where('tipo', $tipo)
            ->where('sha256', $huella)
            ->whereNull('deleted_at')
            ->where('estado_revision', '<>', 'rechazado')
            ->exists();
        if ($mismoCampo) {
            throw ValidationException::withMessages([
                'archivo' => 'Este PDF ya está registrado en el mismo apartado. Selecciona un documento diferente.',
            ]);
        }
        $anterior = DocumentoPersonal::withTrashed()
            ->where('perfil_personal_id', $perfil->id)
            ->where('sha256', $huella)
            ->where('tipo', '<>', $tipo)
            ->first();

        if ($anterior) {
            $apartado = config('clinica.documentos_requeridos')[$anterior->tipo] ?? $anterior->tipo;
            throw ValidationException::withMessages([
                'archivo' => "Este PDF ya está registrado en «{$apartado}». Cada apartado debe tener un archivo distinto.",
            ]);
        }

        if ($tipo === 'constancia_curso' && $perfil->documentos()
            ->where('tipo', $tipo)
            ->where('sha256', $huella)
            ->whereIn('estado_revision', ['aprobado', 'en_revision'])
            ->exists()) {
            throw ValidationException::withMessages([
                'archivo' => 'Esta constancia ya está registrada en el expediente.',
            ]);
        }
    }

    private function retirarRechazados(PerfilPersonal $perfil, string $tipo): void
    {
        if ($tipo !== 'constancia_curso') {
            $perfil->documentos()->where('tipo', $tipo)->where('estado_revision', 'rechazado')->delete();
        }
    }

    /** Un documento aprobado sustituye al aprobado anterior del mismo tipo (excepto constancias), que se conserva como histórico. */
    private function retirarAnteriores(string $tipo, int $perfilId): void
    {
        if ($tipo === 'constancia_curso') {
            return;
        }
        DocumentoPersonal::where('perfil_personal_id', $perfilId)->where('tipo', $tipo)
            ->where('estado_revision', 'aprobado')->get()->each->delete();
    }

    private function exigirEnRevision(DocumentoPersonal $doc): void
    {
        if ($doc->trashed() || $doc->estado_revision !== 'en_revision') {
            throw ValidationException::withMessages(['documento' => 'Este documento ya fue revisado.']);
        }
    }
}