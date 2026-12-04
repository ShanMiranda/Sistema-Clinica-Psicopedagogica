<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\File\UploadedFile as ArchivoSubido;

/**
 * Conserva los PDF del registro público mientras la persona corrige errores del formulario (H-12).
 *
 * - Cada PDF válido (tipo real application/pdf y tamaño permitido) se copia al disco PRIVADO,
 *   en storage/app/private/temporales/registro/{token}/, con nombre aleatorio.
 * - El token es aleatorio y vive solo en la sesión de esa persona: nadie más puede reutilizar sus archivos.
 * - Los archivos nunca se sirven por URL; solo se muestran sus nombres.
 * - Se borran al completar el registro y, si se abandona, a las 2 horas (limpieza oportunista
 *   en cada registro y comando clinica:limpiar-temporales).
 */
class RegistroTemporal
{
    public const CARPETA = 'temporales/registro';

    public const HORAS_VIGENCIA = 2;

    private const SESION = 'registro_temporal';

    /** Guarda los PDF válidos de esta petición y completa la petición con los conservados de envíos anteriores. */
    public function conservarYCompletar(Request $request): void
    {
        $this->purgarAbandonados();
        $estado = $request->session()->get(self::SESION, ['token' => Str::random(40), 'archivos' => []]);
        $carpeta = self::CARPETA.'/'.$estado['token'];
        // Se leen los archivos crudos (FileBag) para no congelar la caché de archivos convertidos de Laravel.
        $subidos = $request->files->get('documentos') ?? [];

        if ($request->boolean('descartar_constancias')) {
            foreach ($estado['archivos']['constancia_curso'] ?? [] as $a) {
                Storage::disk(Archivos::DISCO)->delete($a['ruta']);
            }
            unset($estado['archivos']['constancia_curso']);
        }

        $invalidos = [];
        foreach (array_keys(config('clinica.documentos_requeridos')) as $tipo) {
            $archivos = $subidos[$tipo] ?? null;
            foreach ($archivos ? (is_array($archivos) ? $archivos : [$archivos]) : [] as $archivo) {
                if (! $this->esPdfValido($archivo)) {
                    $invalidos[$tipo] = true; // la validación normal informará el error de este archivo

                    continue;
                }
                $ruta = $carpeta.'/'.Str::uuid().'.pdf';
                Storage::disk(Archivos::DISCO)->put($ruta, file_get_contents($archivo->getRealPath()));
                $dato = ['ruta' => $ruta, 'nombre' => mb_substr($archivo->getClientOriginalName(), 0, 255)];
                if ($tipo === 'constancia_curso') {
                    $estado['archivos'][$tipo][] = $dato;
                } else {
                    foreach ($estado['archivos'][$tipo] ?? [] as $anterior) {
                        Storage::disk(Archivos::DISCO)->delete($anterior['ruta']);
                    }
                    $estado['archivos'][$tipo] = [$dato];
                }
            }
        }
        $estado['archivos']['constancia_curso'] = array_slice($estado['archivos']['constancia_curso'] ?? [], 0, 10);
        $request->session()->put(self::SESION, $estado);

        // Los tipos sin archivo nuevo (o con archivos nuevos válidos) se completan con lo conservado,
        // como si se hubieran vuelto a adjuntar. Si un archivo nuevo no es válido, se deja tal cual
        // para que la validación muestre el error.
        $documentos = $subidos;
        foreach ($estado['archivos'] as $tipo => $lista) {
            if (isset($invalidos[$tipo])) {
                continue;
            }
            $objetos = [];
            foreach ($lista as $a) {
                $absoluta = Storage::disk(Archivos::DISCO)->path($a['ruta']);
                if (is_file($absoluta)) {
                    $objetos[] = new UploadedFile($absoluta, $a['nombre'], 'application/pdf', null, true);
                }
            }
            if ($objetos) {
                $documentos[$tipo] = $tipo === 'constancia_curso' ? $objetos : $objetos[0];
            }
        }
        if ($documentos) {
            $request->files->set('documentos', $documentos);
        }
    }

    /** Nombres de los archivos conservados, por tipo, para mostrarlos en el formulario. */
    public function conservados(Request $request): array
    {
        return collect($request->session()->get(self::SESION.'.archivos', []))
            ->map(fn ($lista) => array_column($lista, 'nombre'))->filter()->all();
    }

    /** Se llama después de un registro exitoso: los documentos ya se copiaron al expediente. */
    public function limpiar(Request $request): void
    {
        $token = $request->session()->pull(self::SESION.'.token');
        $request->session()->forget(self::SESION);
        if ($token) {
            Storage::disk(Archivos::DISCO)->deleteDirectory(self::CARPETA.'/'.$token);
        }
    }

    /** Borra las carpetas temporales con más de 2 horas. Devuelve cuántas borró. */
    public function purgarAbandonados(): int
    {
        $disco = Storage::disk(Archivos::DISCO);
        $limite = now()->subHours(self::HORAS_VIGENCIA)->getTimestamp();
        $borradas = 0;
        foreach ($disco->directories(self::CARPETA) as $dir) {
            $archivos = $disco->files($dir);
            $ultima = $archivos ? max(array_map(fn ($f) => $disco->lastModified($f), $archivos)) : 0;
            if ($ultima < $limite) {
                $disco->deleteDirectory($dir);
                $borradas++;
            }
        }

        return $borradas;
    }

    private function esPdfValido(mixed $archivo): bool
    {
        return $archivo instanceof ArchivoSubido && $archivo->isValid()
            && $archivo->getSize() <= config('clinica.limites.documento_kb') * 1024
            && (new \finfo(FILEINFO_MIME_TYPE))->file($archivo->getRealPath()) === 'application/pdf';
    }
}