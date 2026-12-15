<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;


final class FotoPerfil
{
    public const LADO_MINIMO = 200;

    public const LADO_MAXIMO = 4000;

    /** @return array{0: string, 1: string} bytes recodificados y extensión */
    public static function procesar(UploadedFile $archivo): array
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($archivo->getRealPath());
        if (! in_array($mime, ['image/jpeg', 'image/png'], true)) {
            throw ValidationException::withMessages(['foto' => 'La fotografía debe ser JPG o PNG.']);
        }

        $medidas = @getimagesize($archivo->getRealPath());
        if ($medidas === false) {
            throw ValidationException::withMessages(['foto' => 'El archivo no es una imagen válida.']);
        }
        [$ancho, $alto] = $medidas;
        if ($ancho < self::LADO_MINIMO || $alto < self::LADO_MINIMO || $ancho > self::LADO_MAXIMO || $alto > self::LADO_MAXIMO) {
            throw ValidationException::withMessages(['foto' => 'Usa una imagen de entre '.self::LADO_MINIMO.' × '.self::LADO_MINIMO.' y '.self::LADO_MAXIMO.' × '.self::LADO_MAXIMO.' píxeles.']);
        }

        $png = $mime === 'image/png';
        $origen = $png ? @imagecreatefrompng($archivo->getRealPath()) : @imagecreatefromjpeg($archivo->getRealPath());
        if ($origen === false) {
            throw ValidationException::withMessages(['foto' => 'No se pudo leer la imagen. Prueba con otro archivo.']);
        }

        $lienzo = imagecreatetruecolor($ancho, $alto);
        if ($png) {
            imagealphablending($lienzo, false);
            imagesavealpha($lienzo, true);
            imagefill($lienzo, 0, 0, imagecolorallocatealpha($lienzo, 0, 0, 0, 127));
        } else {
            imagefill($lienzo, 0, 0, imagecolorallocate($lienzo, 255, 255, 255));
        }
        imagecopy($lienzo, $origen, 0, 0, 0, 0, $ancho, $alto);

        ob_start();
        $png ? imagepng($lienzo, null, 6) : imagejpeg($lienzo, null, 90);
        $bytes = ob_get_clean();

        return [$bytes, $png ? 'png' : 'jpg'];
    }
}
