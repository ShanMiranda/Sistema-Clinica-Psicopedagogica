# Sistema de gestión — Clínica Psicopedagógica Jean Piaget

## A. Descripción
Sistema web para administrar solicitudes de registro, personal, pacientes, expedientes clínicos, citas, evaluaciones, documentos, auditoría y configuración de la Clínica Psicopedagógica Jean Piaget.

## B. Tecnologías utilizadas
- PHP 8.3 o superior.
- Laravel 13.17.
- PostgreSQL.
- Blade, JavaScript, CSS y DOMPDF.
- PHPUnit 12.5.12 para pruebas automatizadas.

## C. Estructura principal
- `app/Http/Controllers`: operaciones web y APIs internas.
- `app/Http/Requests`: validaciones del servidor.
- `app/Models`: modelos y relaciones Eloquent.
- `app/Services`: agenda, registros, documentos, auditoría y procesos clínicos.
- `app/Support`: utilidades reutilizables, incluyendo CURP y normalización de texto.
- `resources/views`: vistas Blade y componentes.
- `public/js` y `public/css`: interacción y diseño del navegador.
- `database/migrations`: estructura PostgreSQL.
- `tests/Feature`: pruebas funcionales.

## D. Módulos
Solicitudes de personal, perfiles, roles y permisos, pacientes y tutores, expedientes, calendario y citas, agenda clínica, evaluaciones, reportes, auditoría, notificaciones y ajustes.

## E. Historial de modificaciones
| Fecha | Módulo | Componentes | Cambio | Motivo | Resultado esperado |
|---|---|---|---|---|---|
| 2026-12-15 | Validaciones generales | `app/Support/Normalizacion.php`, middleware web, `public/js/app.js` | Normalización server-side y validación inmediata de teléfonos, matrículas y campos de texto. | Estandarizar datos y evitar formatos inválidos. | Datos legibles y límites aplicados en cliente y servidor. |
| 2026-12-15 | Ajustes y sesiones | AjustesController, AppServiceProvider, configuración de sesión | Duración configurable entre 30 y 60 minutos. | Cumplir el rango operativo permitido. | Valores fuera del rango son rechazados y la sesión usa el valor válido persistido. |
| 2026-12-15 | Calendario | Agenda, CitaController, vista y pruebas | Citas limitadas a dos años de anticipación y validación de empalmes existente reforzada. | Evitar agendamientos excesivos y conservar integridad de horarios. | Fechas posteriores al límite son rechazadas en frontend y backend. |
| 2026-12-15 | Mi perfil y documentos | PerfilPersonal, DocumentoPersonal, DocumentosPersonal, vistas de perfil/personal y PDF preview | Matrículas alfanuméricas de máximo 20 caracteres, reemplazo controlado de documentos, duplicados por SHA-256 y autorización masiva. | Completar el módulo Mi perfil y gestión documental sin exponer archivos privados. | Matrículas válidas se aceptan, documentos vigentes pueden sustituirse con confirmación y documentos seleccionados se aprueban o rechazan desde backend. |

## F. Validaciones implementadas
- Teléfonos: menos de 10 dígitos, máximo 9.
- Matrículas: máximo 20 caracteres alfanuméricos, sin espacios ni símbolos.
- Códigos de pruebas: menos de 15 dígitos, máximo 14.
- Campos de texto libre sin límite específico: máximo 250 caracteres en el navegador; reglas específicas pueden establecer límites mayores para datos clínicos.
- CURP: normalización y validación estructural/local, incluyendo fecha, sexo y dígito verificador; no existe integración oficial inventada.
- La validación JavaScript mejora la experiencia, pero todas las reglas críticas se mantienen en Laravel.

## G. Gestión documental
Los documentos personales usan almacenamiento privado, reglas MIME reales y hashes SHA-256. Los documentos aprobados deben conservarse y solo pueden reemplazarse mediante el proceso autorizado correspondiente. La visualización PDF se maneja con controles de privacidad y permisos en el servidor.

### Gestión ampliada de Mi perfil
- Las matrículas aceptan letras y números alfanuméricos, sin espacios ni símbolos, con máximo 20 caracteres.
- La distribución usa dos columnas en escritorio ancho y cambia a una sola columna por debajo de 1200 px, evitando secciones superpuestas en tablets y teléfonos.
- Los documentos PDF se sirven desde almacenamiento privado y solo pueden visualizarse o descargarse con autorización.
- Los documentos idénticos se reconocen por SHA-256, incluso si cambian de nombre.
- Un documento aprobado puede sustituirse desde Personal mediante reemplazo confirmado; el anterior queda conservado con borrado lógico.
- La coordinación puede seleccionar varios documentos pendientes, aprobarlos o rechazarlos masivamente y recibir el resultado por operación.

## H. Calendario y permisos
El calendario verifica disponibilidad en backend y usa transacciones y restricciones PostgreSQL para evitar empalmes. Coordinación y administrativo conservan las operaciones permitidas por sus permisos; especialistas están limitados por las policies y permisos asignados. Una cita no puede programarse con más de dos años de anticipación.

## I. Seguridad
El sistema conserva sesiones protegidas por CSRF, autenticación activa, RBAC, policies y registros de auditoría. Los archivos privados no se exponen como recursos públicos. Los secretos y datos clínicos no deben incluirse en respuestas técnicas o registros visibles.

## J. Instalación y configuración
```bash
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

Configure PostgreSQL, `APP_URL`, zona horaria y `SESSION_DRIVER` en `.env`. Para producción, revise `SESSION_SECURE_COOKIE`, HTTPS y el rango de duración de sesión.

## K. Pruebas
```bash
php artisan test
# o
composer test
```

Se ejecutarán las pruebas existentes junto con las verificaciones agregadas para rango de sesión y límite de dos años en el calendario.
El último intento de pruebas se encontró bloqueado porque el entorno no proporcionó contraseña para PostgreSQL y la base `clinica_jean_piaget_test` no pudo autenticarse.
Las pruebas aisladas ampliadas de ajustes, citas, registro, pacientes, tutores, expedientes, bitácoras, catálogos y normalización pasan con PostgreSQL configurado: 68 pruebas y 332 assertions.

## L. Limitaciones conocidas
- La consulta oficial de CURP requiere una integración autorizada externa; actualmente el sistema solo realiza validación estructural y comparación local.
- La normalización conserva formatos especiales como CURP, correos, contraseñas, códigos y matrículas.
- Las opciones académicas existentes deben conservarse sin migraciones destructivas; las nuevas modalidades académicas deben revisarse contra el significado real de los datos de modalidad actuales.

## M. Código agregado y eliminado

Esta sección registra los fragmentos de código incorporados o sustituidos el 15 de diciembre de 2026.

### Archivos nuevos agregados

#### `app/Support/Normalizacion.php`
```php
<?php

namespace App\Support;

class Normalizacion
{
    private const EXCLUIDOS = [
        'correo', 'email', 'contrasena', 'password', 'curp', 'matricula',
        'codigo', 'folio', 'telefono', 'celular', 'codigo_postal', 'ruta',
        'sha256', 'hash',
    ];

    public static function texto(string $texto): string
    {
        $texto = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $texto)), 'UTF-8');

        return preg_replace_callback(
            '/(^|[\s\-\'’])([\p{L}])/u',
            fn (array $m) => $m[1].mb_strtoupper($m[2], 'UTF-8'),
            $texto
        ) ?? $texto;
    }

    public static function claveExcluida(string $clave): bool
    {
        $clave = mb_strtolower(preg_replace('/[^a-z0-9_]/', '', mb_strtolower($clave, 'UTF-8')), 'UTF-8');

        return in_array($clave, self::EXCLUIDOS, true)
            || str_ends_with($clave, '_correo')
            || str_ends_with($clave, '_curp')
            || str_ends_with($clave, '_telefono')
            || str_ends_with($clave, '_celular')
            || str_ends_with($clave, '_matricula')
            || str_ends_with($clave, '_codigo')
            || str_ends_with($clave, '_folio');
    }

    public static function normalizarArreglo(array $datos): array
    {
        foreach ($datos as $clave => $valor) {
            if (is_array($valor)) {
                $datos[$clave] = self::normalizarArreglo($valor);
            } elseif (is_string($valor) && ! self::claveExcluida((string) $clave)) {
                $datos[$clave] = self::texto($valor);
            }
        }

        return $datos;
    }
}
```

#### `app/Http/Middleware/NormalizarTexto.php`
```php
<?php

namespace App\Http\Middleware;

use App\Support\Normalizacion;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class NormalizarTexto
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('POST') || $request->isMethod('PUT') || $request->isMethod('PATCH')) {
            $request->merge(Normalizacion::normalizarArreglo($request->except([
                'contrasena', 'contrasena_confirmation', 'contrasena_acceso',
                'contrasena_seguridad', 'seguridad', 'password', 'password_confirmation',
                'curp', 'correo', 'email',
            ])));

            if ($request->has('correo')) {
                $request->merge(['correo' => mb_strtolower(trim((string) $request->correo), 'UTF-8')]);
            }
            if ($request->has('curp')) {
                $request->merge(['curp' => \App\Support\Curp::normalizar((string) $request->curp)]);
            }
        }

        return $next($request);
    }
}
```

### Código agregado a archivos existentes

#### `bootstrap/app.php`
Agregado:
```php
use App\Http\Middleware\NormalizarTexto;
```

Agregado a la pila web:
```php
$middleware->web(append: [CabecerasSeguridad::class, NormalizarTexto::class]);
```

#### `app/Http/Controllers/AjustesController.php`
Sustituida la configuración de duración de sesión:
```php
'duracion_sesion_minutos' => [
    'etiqueta' => 'Duración predeterminada de una sesión', 'unidad' => 'minutos',
    'ayuda' => 'Duración predeterminada de una sesión (de 30 a 60 minutos).',
    'reglas' => ['required', 'integer', 'between:30,60'],
],
```

Agregado al guardar el parámetro:
```php
if ($clave === 'duracion_sesion_minutos') {
    config(['session.lifetime' => max(30, min(60, (int) $valor))]);
}
```

#### `config/session.php`
Sustituida la duración de sesión:
```php
'lifetime' => max(30, min(60, (int) env('SESSION_LIFETIME', 60))),
```

#### `app/Services/Agenda.php`
Agregado límite backend de dos años:
```php
if ($inicio->greaterThan(now()->addYears(2)->endOfDay())) {
    $errores['fecha'] = 'No es posible registrar citas con más de 2 años de anticipación.';
}
```

#### `resources/views/citas/calendario.blade.php`
Agregado el límite del campo de fecha:
```blade
<input type="date" id="agFecha" name="fecha" required
       min="{{ today()->toDateString() }}"
       max="{{ today()->addYears(2)->toDateString() }}">
```

#### `resources/views/auth/registro.blade.php`
Sustituido el límite visual de matrícula:
```blade
<input id="matricula" name="matricula" value="{{ old('matricula') }}"
       placeholder="Ej. MAT-2026-001" required maxlength="15">
```

#### `public/js/app.js`
Agregado en la validación inmediata:
```javascript
const nombresExcluidos = /(?:correo|email|contrasena|password|curp|matricula|codigo|folio|telefono|celular|codigo_postal)/i;
document.querySelectorAll('input:not([type]), input[type="text"], textarea').forEach(campo => {
    if (!nombresExcluidos.test(`${campo.name} ${campo.id}`) && !campo.maxLength) campo.maxLength = 250;
    if (/(?:nombre|apellido|direccion|dirección|domicilio|descripcion|descripción|observacion|observación|antecedentes|licenciatura|institucion|escuela)/i.test(`${campo.name} ${campo.id}`)) {
        campo.addEventListener('blur', () => {
            campo.value = campo.value.trim().replace(/\s+/g, ' ').toLocaleLowerCase('es-MX')
                .replace(/(^|[\s\-\'’])([\p{L}])/gu, (_, separador, letra) =>
                    separador + letra.toLocaleUpperCase('es-MX'));
        });
    }
});
```

Agregado el límite automático de teléfonos:
```javascript
document.querySelectorAll('input[type="tel"], input[name*="telefono"], input[name*="celular"]').forEach(campo => {
    campo.maxLength = 9;
    campo.inputMode = 'numeric';
    campo.pattern = '\\d{1,9}';
    campo.addEventListener('input', () => {
        campo.value = campo.value.replace(/\D/g, '').slice(0, 9);
    });
});
```

Agregado el límite automático de matrículas y códigos:
```javascript
document.querySelectorAll('input[name*="codigo"], input[name*="matricula"]').forEach(campo => {
    campo.maxLength = campo.name.includes('matricula') ? 20 : 14;
    if (campo.name.includes('codigo')) {
        campo.inputMode = 'numeric';
        campo.pattern = '\\d{1,14}';
        campo.addEventListener('input', () => {
            campo.value = campo.value.replace(/\D/g, '').slice(0, 10);
        });
    }
});
```

Agregada la selección automática de placeholders:
```javascript
document.querySelectorAll('input:not([type="hidden"]):not([type="checkbox"]):not([type="radio"]):not([type="file"]), textarea').forEach(campo => {
    if (campo.placeholder) return;
    const nombre = `${campo.name} ${campo.id}`.toLocaleLowerCase('es-MX');
    if (campo.type === 'email' || nombre.includes('correo')) campo.placeholder = 'Ej. usuario@correo.com';
    else if (nombre.includes('telefono') || nombre.includes('celular')) campo.placeholder = 'Ej. 551234567';
    else if (nombre.includes('curp')) campo.placeholder = 'Ej. PEHJ000101HDFRNN09';
    else if (nombre.includes('matricula')) campo.placeholder = 'Ej. MAT-2026-001';
    else if (nombre.includes('apellido')) campo.placeholder = 'Ej. Pérez Hernández';
    else if (nombre.includes('nombre')) campo.placeholder = 'Ej. Juan Carlos';
    else if (nombre.includes('direccion') || nombre.includes('domicilio')) campo.placeholder = 'Ej. Calle Principal 123, Colonia Centro';
    else campo.placeholder = 'Escribe la información solicitada';
});
```

### Código backend eliminado o sustituido

#### Duración de sesión
Código eliminado o sustituido:
```php
'lifetime' => (int) env('SESSION_LIFETIME', 120),
```

Código reemplazante:
```php
'lifetime' => max(30, min(60, (int) env('SESSION_LIFETIME', 60))),
```

#### Ajustes de duración
Código eliminado:
```php
'ayuda' => 'Se propone al agendar; puede ajustarse en cada cita (de 15 a 240 minutos).',
'reglas' => ['required', 'integer', 'between:15,240'],
```

Código reemplazante:
```php
'ayuda' => 'Duración predeterminada de una sesión (de 30 a 60 minutos).',
'reglas' => ['required', 'integer', 'between:30,60'],
```

#### Matrícula
Código eliminado:
```php
'matricula' => ['required', 'string', 'max:40'],
'matricula' => ['nullable', 'string', 'max:40'],
```

Código reemplazante:
```php
'matricula' => ['required', 'string', 'max:15'],
'matricula' => ['nullable', 'string', 'max:15'],
```

Código visual eliminado:
```blade
placeholder="Escribe tu matrícula" required maxlength="40"
```

Código visual reemplazante:
```blade
placeholder="Ej. MAT-2026-001" required maxlength="15"
```

#### Teléfonos
Código eliminado:
```php
'regex:/^[0-9 +()-]{8,20}$/'
```

Código reemplazante:
```php
'regex:/^\d{1,9}$/'
```

También se sustituyó el patrón HTML de ejemplo en el registro:
```blade
pattern="[0-9 +\(\)\-]{8,20}"
```

Por el límite controlado mediante el bloque JavaScript común de `public/js/app.js`.

#### Código de pruebas
Código eliminado:
```php
'codigo' => ['required', 'string', 'max:40', Rule::unique(...)->ignore($p?->id)],
```

Código reemplazante:
```php
'codigo' => [
    'required',
    'string',
    'regex:/^\d{1,14}$/',
    'max:14',
    Rule::unique('catalogo_pruebas')->where(fn ($q) => $q->where('version', request('version', 1)))->ignore($p?->id),
],
```

### Pruebas agregadas

#### `tests/Feature/AjustesParametrosTest.php`
```php
$this->put(route('ajustes.parametros'), $this->valores(['duracion_sesion_minutos' => 29]))
    ->assertSessionHasErrors('duracion_sesion_minutos');
$this->put(route('ajustes.parametros'), $this->valores(['duracion_sesion_minutos' => 61]))
    ->assertSessionHasErrors('duracion_sesion_minutos');
```

#### `tests/Feature/CitasTest.php`
```php
public function test_rechaza_citas_a_mas_de_dos_anos(): void
{
    $admin = $this->usuario(['administrativo']);
    $t = $this->usuario(['terapeuta']);
    $p = $this->paciente($admin);

    $this->actingAs($admin)->postJson(route('citas.store'), $this->payload($p, $t, [
        'fecha' => now()->addYears(2)->addDay()->toDateString(),
    ]))->assertJsonValidationErrors('fecha');
}
```

#### `tests/Feature/NormalizacionCambiosTest.php`
Incluye pruebas para normalización de nombres, conservación de correos, CURP, contraseñas y matrículas, además de límites de códigos de pruebas.

No se agregó, eliminó ni modificó ninguna migración destructiva.
