<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\File\UploadedFile as ArchivoSubido;

/**
 * Almacenamiento privado de documentos y evidencias.*/
class Archivos
{
    public const DISCO = 'local';

    public static function guardar(UploadedFile $archivo, string $carpeta, array $mimesPermitidos): array
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($archivo->getRealPath());
        if (! in_array($mime, $mimesPermitidos, true)) {
            throw ValidationException::withMessages([
                'archivo' => "El archivo «{$archivo->getClientOriginalName()}» no tiene un formato permitido.",
            ]);
        }
        $sha256 = self::huella($archivo);

        $extension = match ($mime) {
            'application/pdf' => 'pdf',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            default => 'bin',
        };
        $ruta = trim($carpeta, '/').'/'.Str::uuid().'.'.$extension;
        Storage::disk(self::DISCO)->put($ruta, file_get_contents($archivo->getRealPath()));

        return [
            'ruta' => $ruta,
            'nombre_original' => mb_substr($archivo->getClientOriginalName(), 0, 255),
            'tipo_mime' => $mime,
            'tamano_bytes' => $archivo->getSize(),
            'sha256' => $sha256,
        ];
    }

    public static function huella(ArchivoSubido $archivo): string
    {
        $ruta = $archivo->getRealPath();
        $sha256 = $ruta === false ? false : hash_file('sha256', $ruta);

        if ($sha256 === false) {
            throw new \RuntimeException('No se pudo verificar el archivo cargado.');
        }

        return $sha256;
    }

    /** Respuesta para ver el archivo en el navegador sin exponer su ruta. */
    public static function entregar(string $ruta, string $nombre, string $mime, bool $descargar = false)
    {
        abort_unless(Storage::disk(self::DISCO)->exists($ruta), 404, 'El archivo no está disponible.');

        return response()->file(Storage::disk(self::DISCO)->path($ruta), [
            'Content-Type' => $mime,
            'Content-Disposition' => ($descargar ? 'attachment' : 'inline').'; filename="'.addslashes(Str::ascii($nombre)).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public static function eliminar(?string $ruta): void
    {
        if ($ruta) {
            Storage::disk(self::DISCO)->delete($ruta);
        }
    }
}