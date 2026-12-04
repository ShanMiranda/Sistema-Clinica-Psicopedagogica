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
            $this->retirarAnteriores($tipo, $perfil->id);
            $doc = $this->crear($perfil, $tipo, $archivo, $coordinador, [
                'estado_revision' => 'aprobado', 'revisado_por' => $coordinador->id, 'revisado_en' => now(),
            ]);
            Auditoria::registrar('cargar_documento', 'personal', "Documento {$doc->tipo_legible} incorporado al expediente de {$perfil->usuario->nombre_completo}", $doc);

            return $doc;
        });
    }

    public function cargarPropio(PerfilPersonal $perfil, string $tipo, UploadedFile $archivo, Usuario $colaborador): DocumentoPersonal
    {
        if ($tipo !== 'constancia_curso' && $perfil->documentos()->where('tipo', $tipo)->where('estado_revision', 'en_revision')->exists()) {
            throw ValidationException::withMessages(['archivo' => 'Ya enviaste este documento y está en revisión. Espera la respuesta de la coordinación.']);
        }

        return DB::transaction(function () use ($perfil, $tipo, $archivo, $colaborador) {
            $doc = $this->crear($perfil, $tipo, $archivo, $colaborador, ['estado_revision' => 'en_revision']);
            Auditoria::registrar('cargar_documento', 'personal', "{$colaborador->nombre_completo} envió su documento {$doc->tipo_legible} para revisión", $doc);
            Notificador::enviar(Notificador::conPermiso('personal.documentos.gestionar'), 'documento.revision', 'Documento por revisar',
                "{$colaborador->nombre_completo} envió su documento «{$doc->tipo_legible}».", route('personal.show', $colaborador).'#expediente', $doc);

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

    private function crear(PerfilPersonal $perfil, string $tipo, UploadedFile $archivo, Usuario $actor, array $estado): DocumentoPersonal
    {
        return $perfil->documentos()->create(
            Archivos::guardar($archivo, "personal/{$perfil->id}/documentos", ['application/pdf'])
            + ['tipo' => $tipo, 'subido_por' => $actor->id] + $estado
        );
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