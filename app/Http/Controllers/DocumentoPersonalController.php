<?php

namespace App\Http\Controllers;

use App\Models\DocumentoPersonal;
use App\Models\Usuario;
use App\Services\Archivos;
use App\Services\Auditoria;
use App\Services\DocumentosPersonal;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;


class DocumentoPersonalController extends Controller
{
    public function show(Request $request, $documento)
    {
        $doc = DocumentoPersonal::withTrashed()->findOrFail($documento);
        $this->authorize('ver', $doc);
        Auditoria::registrar('consultar_documento', 'personal', "Consulta del documento {$doc->tipo_legible} de {$doc->perfil->usuario->nombre_completo}", $doc);

        return Archivos::entregar($doc->ruta, $doc->nombre_original, $doc->tipo_mime, $request->boolean('descargar'));
    }

    
    public function store(Request $request, Usuario $usuario, DocumentosPersonal $documentos)
    {
        $datos = $this->validarArchivo($request);
        $reemplazar = $request->boolean('reemplazar');
        abort_unless($usuario->perfil, 404);
        $documentos->incorporar($usuario->perfil, $datos['tipo'], $request->file('archivo'), $request->user(), $reemplazar);

        return back()->with('exito', 'Documento incorporado al expediente.');
    }

    
    public function storePropio(Request $request, DocumentosPersonal $documentos)
    {
        $datos = $this->validarArchivo($request);
        $perfil = $request->user()->perfil;
        abort_unless($perfil, 404);
        $documentos->cargarPropio($perfil, $datos['tipo'], $request->file('archivo'), $request->user());

        return redirect()->to(route('perfil.show').'#expediente')->with('exito', $request->user()->esCoordinador()
            ? 'Documento incorporado y aprobado.'
            : 'Documento enviado. La coordinación lo revisará.');
    }

    public function aprobar(Request $request, DocumentoPersonal $documento, DocumentosPersonal $documentos)
    {
        $documentos->aprobar($documento, $request->user());

        return back()->with('exito', 'Documento aprobado.');
    }

    public function rechazar(Request $request, DocumentoPersonal $documento, DocumentosPersonal $documentos)
    {
        $motivo = $request->validate(['motivo' => ['required', 'string', 'min:5', 'max:500']])['motivo'];
        $documentos->rechazar($documento, $motivo, $request->user());

        return back()->with('exito', 'Documento rechazado. Se notificó al colaborador.');
    }

    public function aprobarMasivo(Request $request, DocumentosPersonal $documentos)
    {
        $datos = $request->validate([
            'documentos' => ['required', 'array', 'min:1'],
            'documentos.*' => ['integer', 'exists:documentos_personal,id'],
        ], ['documentos.required' => 'Selecciona al menos un documento.', 'documentos.min' => 'Selecciona al menos un documento.']);
        $resultado = $documentos->aprobarMasivo($datos['documentos'], $request->user());

        return back()->with('exito', "Se aprobaron {$resultado['aprobados']} documento(s)."
            .($resultado['omitidos'] ? ' Algunos documentos ya no podían procesarse.' : ''));
    }

    public function rechazarMasivo(Request $request, DocumentosPersonal $documentos)
    {
        $datos = $request->validate([
            'documentos' => ['required', 'array', 'min:1'],
            'documentos.*' => ['integer', 'exists:documentos_personal,id'],
            'motivo' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'documentos.required' => 'Selecciona al menos un documento.',
            'motivo.required' => 'Indica el motivo del rechazo masivo.',
        ]);
        $resultado = $documentos->rechazarMasivo($datos['documentos'], $datos['motivo'], $request->user());

        return back()->with('exito', "Se rechazaron {$resultado['rechazados']} documento(s)."
            .($resultado['omitidos'] ? ' Algunos documentos ya no podían procesarse.' : ''));
    }

    private function validarArchivo(Request $request): array
    {
        return $request->validate([
            'tipo' => ['required', Rule::in(array_keys(config('clinica.documentos_requeridos')))],
            'archivo' => ['required', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:'.config('clinica.limites.documento_kb')],
        ], ['archivo.mimes' => 'El documento debe ser un archivo PDF.', 'archivo.max' => 'El documento no debe pesar más de 5 MB.']);
    }
}