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
 * - El coordinador incorpora documentos ya aprobados.
 * - El propio colaborador carga sus documentos pendientes; quedan «en revisión» hasta que un coordinador decide.
 * Un documento aprobado reemplaza al anterior del mismo tipo (que se conserva como histórico con borrado lógico),
 * salvo las constancias de cursos, que pueden ser varias.
 */
class DocumentosPersonal
{
    public function incorporar(PerfilPersonal $perfil, string $tipo, UploadedFile $archivo, Usuario $coordinador): DocumentoPersonal
    {
        return DB::transaction(function () use ($perfil, $tipo, $archivo, $coordinador) {
            PerfilPersonal::whereKey($perfil->id)->lockForUpdate()->firstOrFail();
            $this->exigirApartadoDisponible($perfil, $tipo);
            $this->exigirPdfUnico($perfil, $tipo, $archivo);
            $this->retirarRechazados($perfil, $tipo);
            $doc = $this->crear($perfil, $tipo, $archivo, $coordinador, [
                'estado_revision' => 'aprobado', 'revisado_por' => $coordinador->id, 'revisado_en' => now(),
            ]);
            Auditoria::registrar('cargar_documento', 'personal', "Documento {$doc->tipo_legible} incorporado al expediente de {$perfil->usuario->nombre_completo}", $doc);

            return $doc;
        });
    }

    public function cargarPropio(PerfilPersonal $perfil, string $tipo, UploadedFile $archivo, Usuario $colaborador): DocumentoPersonal
    {
        return DB::transaction(function () use ($perfil, $tipo, $archivo, $colaborador) {
            PerfilPersonal::whereKey($perfil->id)->lockForUpdate()->firstOrFail();
            $this->exigirApartadoDisponible($perfil, $tipo);
            $this->exigirPdfUnico($perfil, $tipo, $archivo);
            $this->retirarRechazados($perfil, $tipo);
            $doc = $this->crear($perfil, $tipo, $archivo, $colaborador, ['estado_revision' => 'en_revision']);
            Auditoria::registrar('cargar_documento', 'personal', "{$colaborador->nombre_completo} envió su documento {$doc->tipo_legible} para revisión", $doc);
            Notificador::enviar(Notificador::conPermiso('personal.documentos.gestionar'), 'documento.revision', 'Documento por revisar',
                "{$colaborador->nombre_completo} envió su documento «{$doc->tipo_legible}».", route('personal.show', $colaborador).'#expediente', $doc);

            return $doc;
        });
    }

    public function aprobar(DocumentoPersonal $doc, Usuario $coordinador): void
    {
        DB::transaction(function () use ($doc, $coordinador) {
            $perfil = PerfilPersonal::whereKey($doc->perfil_personal_id)->lockForUpdate()->firstOrFail();
            $doc = DocumentoPersonal::where('perfil_personal_id', $perfil->id)->whereKey($doc->id)->lockForUpdate()->firstOrFail();
            $this->aprobarEnTransaccion($doc, $coordinador);
        });
    }

    public function aprobarLote(PerfilPersonal $perfil, array $ids, Usuario $coordinador): int
    {
        return DB::transaction(function () use ($perfil, $ids, $coordinador) {
            PerfilPersonal::whereKey($perfil->id)->lockForUpdate()->firstOrFail();
            $documentos = DocumentoPersonal::where('perfil_personal_id', $perfil->id)
                ->whereKey(array_map('intval', $ids))->lockForUpdate()->get();

            if ($documentos->count() !== count($ids)) {
                throw ValidationException::withMessages([
                    'documentos' => 'Selecciona documentos vigentes de este expediente.',
                ]);
            }

            if ($documentos->contains(fn ($doc) => $doc->estado_revision !== 'en_revision')) {
                throw ValidationException::withMessages([
                    'documentos' => 'Solo se pueden aprobar documentos que sigan en revisión.',
                ]);
            }

            $tipoDuplicado = $documentos->filter(fn ($doc) => $doc->tipo !== 'constancia_curso')
                ->groupBy('tipo')->first(fn ($grupo) => $grupo->count() > 1);
            if ($tipoDuplicado) {
                throw ValidationException::withMessages([
                    'documentos' => 'Selecciona como máximo un documento de cada apartado, excepto constancias de cursos.',
                ]);
            }

            foreach ($documentos as $doc) {
                $this->aprobarEnTransaccion($doc, $coordinador);
            }

            return $documentos->count();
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

    public function cancelarAprobacion(DocumentoPersonal $doc, string $motivo, Usuario $coordinador): void
    {
        DB::transaction(function () use ($doc, $motivo, $coordinador) {
            $perfil = PerfilPersonal::whereKey($doc->perfil_personal_id)->lockForUpdate()->firstOrFail();
            $doc = DocumentoPersonal::where('perfil_personal_id', $perfil->id)->whereKey($doc->id)->lockForUpdate()->firstOrFail();

            if ($doc->estado_revision !== 'aprobado') {
                throw ValidationException::withMessages([
                    'documento' => 'Solo se puede cancelar la aprobación de un documento aprobado y vigente.',
                ]);
            }

            $antes = [
                'estado_revision' => $doc->estado_revision,
                'revisado_por' => $doc->revisado_por,
                'revisado_en' => $doc->revisado_en,
                'motivo_rechazo' => $doc->motivo_rechazo,
                'deleted_at' => $doc->deleted_at,
            ];
            $doc->forceFill(['motivo_rechazo' => DocumentoPersonal::PREFIJO_MOTIVO_CANCELACION.$motivo])->save();
            $doc->delete();

            $despues = [
                'estado_revision' => $doc->estado_revision,
                'revisado_por' => $doc->revisado_por,
                'revisado_en' => $doc->revisado_en,
                'deleted_at' => $doc->deleted_at,
                'motivo_rechazo' => $doc->motivo_rechazo,
            ];
            Auditoria::registrar(
                'cancelar_aprobacion_documento',
                'personal',
                "Aprobación del documento {$doc->tipo_legible} de {$perfil->usuario->nombre_completo} cancelada",
                $doc,
                $antes,
                $despues,
                $motivo,
                actor: $coordinador,
            );
            Notificador::enviar($perfil->usuario, 'documento.aprobacion_cancelada', 'Aprobación cancelada',
                "La coordinación canceló la aprobación de tu documento «{$doc->tipo_legible}». Motivo: {$motivo}",
                route('perfil.show').'#expediente', $doc);
        });
    }

    private function crear(PerfilPersonal $perfil, string $tipo, UploadedFile $archivo, Usuario $actor, array $estado): DocumentoPersonal
    {
        return $perfil->documentos()->create(
            Archivos::guardar($archivo, "personal/{$perfil->id}/documentos", ['application/pdf'])
            + ['tipo' => $tipo, 'subido_por' => $actor->id] + $estado
        );
    }

    private function exigirApartadoDisponible(PerfilPersonal $perfil, string $tipo): void
    {
        if ($tipo === 'constancia_curso') {
            return;
        }

        $etiqueta = config('clinica.documentos_requeridos')[$tipo] ?? $tipo;
        if ($perfil->documentos()->where('tipo', $tipo)->where('estado_revision', 'aprobado')->exists()) {
            throw ValidationException::withMessages([
                'archivo' => "El apartado «{$etiqueta}» ya tiene un documento aprobado y no admite otra carga.",
            ]);
        }

        if ($perfil->documentos()->where('tipo', $tipo)->where('estado_revision', 'en_revision')->exists()) {
            throw ValidationException::withMessages([
                'archivo' => "El apartado «{$etiqueta}» ya tiene un documento en revisión. Espera la respuesta de coordinación.",
            ]);
        }
    }

    private function exigirPdfUnico(PerfilPersonal $perfil, string $tipo, UploadedFile $archivo): void
    {
        $huella = Archivos::huella($archivo);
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

    private function aprobarEnTransaccion(DocumentoPersonal $doc, Usuario $coordinador): void
    {
        $this->exigirEnRevision($doc);
        $this->retirarAnteriores($doc->tipo, $doc->perfil_personal_id);
        $doc->forceFill([
            'estado_revision' => 'aprobado',
            'revisado_por' => $coordinador->id,
            'revisado_en' => now(),
            'motivo_rechazo' => null,
        ])->save();
        Auditoria::registrar('aprobar_documento', 'personal', "Documento {$doc->tipo_legible} de {$doc->perfil->usuario->nombre_completo} aprobado", $doc,
            ['estado_revision' => 'en_revision'], ['estado_revision' => 'aprobado']);
        Notificador::enviar($doc->perfil->usuario, 'documento.aprobado', 'Documento aprobado',
            "La coordinación aprobó tu documento «{$doc->tipo_legible}».", route('perfil.show').'#expediente', $doc);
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