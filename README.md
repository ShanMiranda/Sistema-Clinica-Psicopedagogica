# Sistema de Gestión Psicopedagógica

Sistema web para la gestión de una clínica psicopedagógica, desarrollado con Laravel y PostgreSQL.

## Tecnologías

- PHP 8.3
- Laravel
- PostgreSQL 16
- Nginx
- Docker y Docker Compose

## Requisitos previos

Para ejecutar el proyecto en otra computadora únicamente se necesita:

- Git.
- Docker Desktop (Windows y macOS) o Docker Engine con Docker Compose (Linux).

No es necesario instalar PHP, Composer, PostgreSQL ni Nginx directamente en el equipo. Docker proporciona los entornos necesarios mediante contenedores.

## Instalación y configuración

### 1. Clonar el repositorio

```bash
git clone https://github.com/ShanMiranda/Sistema-Clinica-Psicopedagogica.git

cd Sistema-Clinica-Psicopedagogica
```

### 2. Configurar las variables de entorno

Crear los archivos locales a partir de sus plantillas:

```bash
cp .env.example .env
cp .env.docker.example .env.docker
```

En Windows PowerShell:

```powershell
Copy-Item .env.example .env
Copy-Item .env.docker.example .env.docker
```

Configurar las variables de conexión a PostgreSQL en ambos archivos:

```env
DB_CONNECTION=pgsql
DB_HOST=db
DB_PORT=5432
DB_DATABASE=clinica_psicopedagogica_dev
DB_USERNAME=clinica
DB_PASSWORD=TU_CONTRASEÑA_SEGURA
```

**Importante:** El archivo `.env` proporciona a Docker Compose las variables utilizadas para configurar PostgreSQL. El archivo `.env.docker` proporciona las variables de entorno de Laravel dentro del contenedor de la aplicación.

Ambos archivos deben contener los mismos valores de conexión.

Configurar también en `.env.docker`:

```env
APP_NAME="Clínica Psicopedagógica"
APP_ENV=local
APP_KEY=
APP_DEBUG=true
APP_URL=http://localhost:8080
APP_TIMEZONE=America/Mexico_City
```

Generar una clave de aplicación nueva para esta instalación:

```bash
docker compose run --rm app php artisan key:generate --show
```

Copiar la clave generada y colocarla en `APP_KEY` dentro de `.env.docker`.

No compartir esta clave ni utilizar la de otra instalación.

### 3. Construir e iniciar los contenedores

```bash
docker compose up -d --build
```

Este comando construye las imágenes necesarias e inicia los siguientes servicios:

| Servicio | Función |
|---|---|
| app | Ejecuta Laravel mediante PHP-FPM. |
| web | Proporciona el servidor web Nginx. |
| db | Ejecuta PostgreSQL 16. |

PostgreSQL cuenta con una comprobación de disponibilidad para que la aplicación espere a que la base de datos esté preparada.

### 4. Crear las tablas y cargar los datos iniciales

Ejecutar:

```bash
docker compose exec app php artisan migrate --seed
```

Este comando crea la estructura de la base de datos y carga los datos obligatorios mediante los seeders:

- Roles y permisos.
- Catálogos y configuraciones iniciales.

No crea cuentas de usuario.

### 5. Crear las cuentas administrativas

**Cuenta técnica Root**

```bash
docker compose exec app php artisan clinica:crear-root
```

El comando solicita interactivamente:

- Correo electrónico.
- Contraseña de acceso.
- Configuración del segundo factor de autenticación (2FA).
- Confirmación del código de autenticación.

Los códigos de recuperación se muestran una sola vez y deben guardarse en un lugar seguro.

**Cuenta Coordinador**

```bash
docker compose exec app php artisan clinica:crear-coordinador
```

Solicita los datos personales, correo electrónico, contraseña de acceso y contraseña de seguridad.

### 6. Cargar datos de demostración (opcional)

Para disponer de usuarios, pacientes, tutores y citas ficticias:

```bash
docker compose exec app php artisan db:seed --class=DemoSeeder
```

El seeder crea información de demostración para facilitar las pruebas y presentación del sistema.

**Advertencias:**

- Los datos y usuarios son ficticios.
- Las cuentas de demostración comparten una contraseña definida en `DemoSeeder.php`.
- El seeder no crea cuentas Root ni Coordinador.
- No debe ejecutarse en producción.
- La información de demostración no debe utilizarse como información real de pacientes.

## Acceso al sistema

Una vez iniciados los servicios, acceder desde el navegador:

**http://localhost:8080**

## Comandos de administración

Consultar el estado de los contenedores:

```bash
docker compose ps
```

Consultar los registros:

```bash
docker compose logs -f
```

Consultar únicamente los registros de Laravel:

```bash
docker compose logs -f app
```

Ejecutar comandos de Laravel:

```bash
docker compose exec app php artisan
```

Consultar el estado de las migraciones:

```bash
docker compose exec app php artisan migrate:status
```

Detener los servicios:

```bash
docker compose down
```

Reiniciar los servicios:

```bash
docker compose restart
```

Reconstruir las imágenes:

```bash
docker compose up -d --build
```

**Importante:** No ejecutar `docker compose down -v` si se desea conservar la información de la base de datos y los archivos persistentes. La opción `-v` elimina los volúmenes asociados.

## Persistencia de información

Docker Compose utiliza volúmenes persistentes:

- `postgres_data`: conserva la información de PostgreSQL.
- `app_storage`: conserva los archivos almacenados por Laravel.

Los datos permanecen disponibles aunque se detengan o reconstruyan los contenedores, siempre que no se eliminen los volúmenes.

## Respaldos y recuperación

El sistema incorpora comandos para administrar los respaldos:

Crear un respaldo:

```bash
docker compose exec app php artisan clinica:respaldo
```

Verificar un respaldo:

```bash
docker compose exec app php artisan clinica:respaldo-verificar
```

Restaurar un respaldo:

```bash
docker compose exec app php artisan clinica:respaldo-restaurar
```

La restauración es una operación destructiva. Debe realizarse únicamente con un respaldo válido y siguiendo el procedimiento correspondiente.

## Seguridad y consideraciones de despliegue

- Los archivos `.env` y `.env.docker` no deben compartirse ni incluirse en el repositorio.
- Cada instalación debe utilizar su propia `APP_KEY`.
- Las contraseñas de acceso y seguridad deben ser únicas y robustas.
- Las cuentas Root y Coordinador se crean desde la consola del servidor.
- Los datos de demostración son exclusivos de entornos de desarrollo.
- Para producción se debe establecer `APP_ENV=production`, `APP_DEBUG=false` y configurar HTTPS.
- Con HTTPS se debe habilitar `SESSION_SECURE_COOKIE=true`.
- El puerto web está enlazado a `127.0.0.1:8080`, por lo que el acceso está limitado al equipo anfitrión. Para acceso desde otros equipos se requiere configurar la exposición de red y las medidas de seguridad correspondientes.

## Arquitectura Docker

La aplicación utiliza tres servicios independientes:

1. **Nginx:** recibe las solicitudes HTTP y sirve los archivos públicos.
2. **PHP-FPM / Laravel:** procesa las solicitudes y ejecuta la lógica del sistema.
3. **PostgreSQL:** almacena la información de la aplicación.

Los servicios se comunican mediante una red interna de Docker Compose.

El entorno permite ejecutar el sistema sin instalar individualmente sus dependencias de infraestructura en cada computadora.