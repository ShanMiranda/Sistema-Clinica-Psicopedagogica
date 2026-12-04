<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Clave Única de Registro de Población (CURP): normalización y verificación estructural.
 *
 * Posiciones (18 caracteres):
 *  1-4   iniciales: 1.ª letra del primer apellido, 1.ª vocal interna (o X), 1.ª letra del segundo apellido y del nombre
 *  5-10  fecha de nacimiento AAMMDD
 *  11    sexo: H (hombre), M (mujer) o X (no binario)
 *  12-13 entidad de nacimiento (catálogo de RENAPO; NE = nacido en el extranjero)
 *  14-16 primeras consonantes internas de apellidos y nombre
 *  17    diferenciador: dígito si nació antes de 2000, letra si nació en 2000 o después
 *  18    dígito verificador
 *
 * Validar la estructura no consulta a RENAPO: una CURP puede ser estructuralmente correcta y no estar asignada a nadie.
 */
class Curp
{
    public const ENTIDADES = [
        'AS' => 'Aguascalientes', 'BC' => 'Baja California', 'BS' => 'Baja California Sur', 'CC' => 'Campeche',
        'CL' => 'Coahuila', 'CM' => 'Colima', 'CS' => 'Chiapas', 'CH' => 'Chihuahua', 'DF' => 'Ciudad de México',
        'DG' => 'Durango', 'GT' => 'Guanajuato', 'GR' => 'Guerrero', 'HG' => 'Hidalgo', 'JC' => 'Jalisco',
        'MC' => 'Estado de México', 'MN' => 'Michoacán', 'MS' => 'Morelos', 'NT' => 'Nayarit', 'NL' => 'Nuevo León',
        'OC' => 'Oaxaca', 'PL' => 'Puebla', 'QT' => 'Querétaro', 'QR' => 'Quintana Roo', 'SP' => 'San Luis Potosí',
        'SL' => 'Sinaloa', 'SR' => 'Sonora', 'TC' => 'Tabasco', 'TS' => 'Tamaulipas', 'TL' => 'Tlaxcala',
        'VZ' => 'Veracruz', 'YN' => 'Yucatán', 'ZS' => 'Zacatecas', 'NE' => 'Nacido en el extranjero',
    ];

    /** Forma general; coincide con la restricción CHECK de PostgreSQL (pacientes_curp_formato y perfiles_curp_formato). */
    public const PATRON = '/^[A-Z][AEIOUX][A-Z]{2}\d{6}[HMX][A-Z]{5}[A-Z0-9]\d$/';

    private const DICCIONARIO = '0123456789ABCDEFGHIJKLMNÑOPQRSTUVWXYZ';

    /** Quita espacios y guiones de cualquier posición y convierte a mayúsculas. */
    public static function normalizar(?string $curp): ?string
    {
        $limpia = mb_strtoupper(preg_replace('/[\s\-]+/u', '', (string) $curp));

        return $limpia === '' ? null : $limpia;
    }

    /**
     * Devuelve la lista de problemas de la CURP (vacía si es válida).
     * $fechaNacimiento (Y-m-d) y $sexo ('femenino'|'masculino') son opcionales: si se reciben, deben coincidir.
     *
     * @return list<string>
     */
    public static function errores(string $curp, ?string $fechaNacimiento = null, ?string $sexo = null): array
    {
        if (mb_strlen($curp) !== 18) {
            return ['debe tener exactamente 18 caracteres (tiene '.mb_strlen($curp).')'];
        }
        if (! preg_match(self::PATRON, $curp)) {
            return ['no tiene la estructura de una CURP (4 letras, 6 dígitos de la fecha, H/M/X, 5 letras, 1 letra o dígito y 1 dígito)'];
        }

        $errores = [];
        if (! isset(self::ENTIDADES[substr($curp, 11, 2)])) {
            $errores[] = 'la entidad de nacimiento «'.substr($curp, 11, 2).'» no existe en el catálogo de RENAPO';
        }
        if (! preg_match('/^[B-DF-HJ-NP-TV-Z]{3}$/', substr($curp, 13, 3))) {
            $errores[] = 'las posiciones 14 a 16 deben ser consonantes';
        }
        $fecha = self::fecha($curp);
        if (! $fecha) {
            $errores[] = 'la fecha de nacimiento ('.substr($curp, 4, 6).') no es una fecha real';
        } elseif ($fechaNacimiento && $fecha->format('Y-m-d') !== CarbonImmutable::parse($fechaNacimiento)->format('Y-m-d')) {
            $errores[] = 'su fecha ('.$fecha->format('d/m/Y').') no coincide con la fecha de nacimiento capturada';
        }
        $letraSexo = $curp[10];
        $esperada = ['femenino' => 'M', 'masculino' => 'H'][$sexo] ?? null;
        if ($esperada && $letraSexo !== 'X' && $letraSexo !== $esperada) {
            $errores[] = 'la letra de sexo «'.$letraSexo.'» no coincide con el sexo capturado';
        }
        if ((int) $curp[17] !== self::digitoVerificador(substr($curp, 0, 17))) {
            $errores[] = 'el dígito verificador no corresponde (debería ser '.self::digitoVerificador(substr($curp, 0, 17)).')';
        }

        return $errores;
    }

    public static function esValida(string $curp, ?string $fechaNacimiento = null, ?string $sexo = null): bool
    {
        return self::errores($curp, $fechaNacimiento, $sexo) === [];
    }

    /** Fecha de nacimiento codificada; el carácter 17 indica el siglo (dígito: 1900-1999, letra: 2000 en adelante). */
    public static function fecha(string $curp): ?CarbonImmutable
    {
        $siglo = ctype_digit($curp[16]) ? '19' : '20';
        $texto = $siglo.substr($curp, 4, 6);
        $fecha = CarbonImmutable::createFromFormat('!Ymd', $texto);

        return $fecha && $fecha->format('Ymd') === $texto ? $fecha : null;
    }

    /** Algoritmo de RENAPO: suma ponderada de los 17 primeros caracteres (pesos 18 a 2), módulo 10. */
    public static function digitoVerificador(string $curp17): int
    {
        $suma = 0;
        for ($i = 0; $i < 17; $i++) {
            $suma += mb_strpos(self::DICCIONARIO, mb_substr($curp17, $i, 1)) * (18 - $i);
        }

        return (10 - $suma % 10) % 10;
    }
}