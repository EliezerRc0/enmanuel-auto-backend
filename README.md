# Enmanuel Auto Miami

Backend Laravel para el catálogo de vehículos, la captación de clientes, el agendamiento de citas y el seguimiento comercial de un vendedor de vehículos, preparado para crecer a varios vendedores y concesionarios.

El trabajo de implementación se organiza en OpenSpec. Los archivos de trabajo de OpenSpec se mantienen localmente.

## Documentación

| Documento | Contenido |
| --- | --- |
| [docs/api.md](docs/api.md) | Endpoints, parámetros y códigos de respuesta. |
| [docs/openapi.yaml](docs/openapi.yaml) | Especificación OpenAPI 3.1 de toda la API. |
| [docs/postman-collection.json](docs/postman-collection.json) | Colección Postman equivalente. |
| [docs/business-rules.md](docs/business-rules.md) | Reglas de negocio: transiciones, privacidad, expiración y fórmulas del dashboard. |
| [docs/architecture.md](docs/architecture.md) | Decisiones de arquitectura, organización del código e integridad. |
| [docs/database-schema.md](docs/database-schema.md) | Esquema de las 19 tablas de negocio. |
| [docs/erd.mmd](docs/erd.mmd) | Diagrama entidad-relación en Mermaid. |
| [docs/verification.md](docs/verification.md) | Estado de verificación y limitaciones conocidas. |

## Requisitos

- Docker con Compose, o PHP 8.4 con `pdo_pgsql` y Composer.
- PostgreSQL 17.

## Instalación con Docker

```sh
cp .env.example .env
docker compose build
docker compose run --rm --no-deps app composer install
docker compose run --rm --no-deps app php artisan key:generate
docker compose up -d db
docker compose run --rm app php artisan migrate
docker compose run --rm app php artisan db:seed
docker compose up -d
```

Asigna una contraseña de desarrollo a `DB_PASSWORD` en `.env` antes de iniciar. La aplicación escucha en el puerto 8000. Compose ejecuta también el worker de colas y el scheduler. Las dependencias se guardan en el volumen `vendor` y los datos de PostgreSQL en `postgres_data`; el servidor de base de datos no se publica en el host.

Para una aplicación SPA propia, configura `CORS_ALLOWED_ORIGINS` con los orígenes autorizados separados por comas y `APP_FRONTEND_URL` con la dirección del frontend.

## Migraciones y datos

- `php artisan migrate` crea las 19 tablas de negocio y las tablas internas de Laravel.
- `php artisan db:seed` carga los roles y los catálogos de marcas, modelos, versiones y características. Es el seeder que se puede ejecutar en producción.
- `php artisan db:seed --class=DemoSeeder` carga datos ficticios de desarrollo. Requiere `DEMO_PASSWORD` en `.env`, crea las cuentas `superadmin@example.test`, `admin@example.test` y `seller@example.test`, todas con esa contraseña, y se niega a ejecutarse en producción.

## Colas y scheduler

El worker procesa las notificaciones y el scheduler ejecuta los procesos periódicos:

| Comando | Frecuencia | Función |
| --- | --- | --- |
| `appointments:expire-pending` | cada 5 minutos | Cancela las solicitudes pendientes que superaron su ventana de confirmación. |
| `appointments:send-reminders` | cada hora | Remember las citas confirmadas que empiezan dentro de la ventana configurada. |
| `leads:send-follow-ups` | diario a las 08:00 | Avisa al vendedor de los seguimientos vencidos. |

Los tres comandos son idempotentes: una ejecución repetida no duplica efectos. Con Docker, el worker y el scheduler ya están definidos en `docker-compose.yml`. Sin Docker:

```sh
php artisan queue:work --sleep=3 --tries=3
php artisan schedule:work
```

## Almacenamiento de imágenes

Las fotografías de los vehículos se guardan con Laravel Storage en el disco indicado por `VEHICLE_IMAGES_DISK`:

- `public` para desarrollo local. Ejecuta `php artisan storage:link` una vez para publicar el enlace simbólico.
- `s3` para un bucket compatible con S3. Configura `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_BUCKET` y, si aplica, `AWS_ENDPOINT` y `AWS_USE_PATH_STYLE_ENDPOINT`.

`docker-compose.yml` incluye un servicio RustFS para probar el almacenamiento compatible con S3 en local:

```sh
docker compose up -d storage storage-init
```

`storage-init` crea el bucket con lectura pública y termina. Para usarlo, configura `.env` antes de iniciar los servicios:

```ini
VEHICLE_IMAGES_DISK=s3
AWS_ACCESS_KEY_ID=rustfsadmin
AWS_SECRET_ACCESS_KEY=rustfsadmin
AWS_BUCKET=enmanuel-auto
AWS_ENDPOINT=http://storage:9000
AWS_URL=http://localhost:9000/enmanuel-auto
AWS_USE_PATH_STYLE_ENDPOINT=true
```

`AWS_ENDPOINT` es la dirección que usa la aplicación dentro de Compose y `AWS_URL` la que recibe el navegador. En producción, el bucket también debe permitir lectura pública o servirse a través de una CDN, porque el catálogo expone la URL de cada imagen.

## Pruebas y calidad

```sh
vendor/bin/pint --test
vendor/bin/phpstan analyse --no-progress --memory-limit=512M
composer audit
php artisan test
```

Las pruebas que verifican restricciones de PostgreSQL, como los solapamientos de citas y de disponibilidad, se saltan cuando la conexión no es PostgreSQL. La integración continua ejecuta la suite completa contra PostgreSQL 17.

## Despliegue

1. Provisiona una base de datos PostgreSQL y un bucket compatible con S3.
2. Configura las variables de entorno de `.env.example`. `APP_DEBUG` debe ser `false` y `APP_ENV` `production`.
3. Instala las dependencias sin las de desarrollo: `composer install --no-dev --optimize-autoloader`.
4. Ejecuta `php artisan migrate --force` y `php artisan db:seed --class=RoleSeeder` si la base está vacía. El seeder de demostración nunca se ejecuta en producción. Crea después la primera cuenta con `php artisan users:create-super-admin`, que pide los datos y la contraseña en la terminal.
5. Cachea la configuración y las rutas: `php artisan config:cache`, `php artisan route:cache`.
6. Inicia el worker de colas y el scheduler como procesos supervisados.
7. Sirve el directorio `public` con el servidor web y apunta el dominio al frontend.

El repositorio no contiene credenciales. Todas las claves, incluida `APP_KEY`, se generan o se inyectan por entorno.
