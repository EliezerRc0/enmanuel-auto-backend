# Verificación y limitaciones

Este documento registra qué se verificó y qué no antes de cerrar el backend, y qué limitaciones reales quedan abiertas.

## Estado de ejecución

Ejecutado el 28 de diciembre de 2026 con PHP 8.4 y PostgreSQL 17 en Windows, sobre una base temporal:

| Comprobación | Resultado |
| --- | --- |
| `php artisan migrate` desde una base limpia y `DemoSeeder` | Correcto |
| `php artisan test` en PostgreSQL | 230 pruebas pasan, ninguna omitida |
| `php artisan test` en SQLite | 211 pasan y 19 se omiten por depender de PostgreSQL |
| `vendor/bin/pint --test` y `vendor/bin/phpstan analyse` | Sin errores |
| `composer audit` | Sin avisos |
| Recorrido HTTP, anterior al portal de colaboradores | 118 peticiones cubren las 89 operaciones que tenía la especificación con el código esperado |
| Reservas simultáneas por HTTP | En 6 de 6 intentos con dos servidores se aceptó una sola cita |
| Arranque de `docker compose` desde cero | Correcto en Windows con Docker 29: API, worker, scheduler e imágenes en RustFS |
| `Dockerfile.production` con 512 MB de memoria | Correcto en local: reserva, correos en el log, sesión, confirmación e imagen. Sin probar en Render ni con una clave real de Brevo |

## Cómo verificar

```sh
cp .env.example .env
composer install
php artisan key:generate
php artisan migrate:fresh --seed
php artisan test
vendor/bin/pint --test
vendor/bin/phpstan analyse --no-progress --memory-limit=512M
composer audit
```

Las pruebas que dependen de restricciones de PostgreSQL se saltan cuando la conexión es SQLite. Para ejecutarlas hay que apuntar `DB_CONNECTION=pgsql` a una base de pruebas, como hace la integración continua.

## Cobertura de los casos mínimos

| Área | Casos cubiertos por pruebas |
| --- | --- |
| Autenticación | Login con token y con sesión, credenciales inválidas, cuenta desactivada, token revocado, límite de frecuencia, recuperación y restablecimiento. |
| Autorización | Acceso anónimo, permisos por rol, aislamiento entre vendedores y entre concesionarios, recursos fuera del ámbito como 404. |
| Inventario | Creación, actualización, VIN duplicado, precio y millaje negativos, versión incompatible, publicación, historial de precios encadenado, borrado lógico, imagen principal única. |
| Clientes y leads | Alta sin cuenta, normalización, reutilización y conflicto de identidad, consentimiento, transiciones válidas e inválidas, privacidad de las notas. |
| Citas | Reserva exitosa, fecha pasada, vendedor no disponible, excepción de disponibilidad, vehículo vendido, solapamiento, reprogramación, cancelación, historial, zonas horarias y cambios de horario de verano, expiración. |
| Ventas | Registro exitoso, venta duplicada, actualización del vehículo y del lead, resolución de citas futuras, reversión ante error, privacidad de las ganancias. |
| Notificaciones | Notificación al vendedor y al cliente, ausencia de notificación tras una reversión, idempotencia de los comandos programados. |
| Concurrencia | Dos conexiones Insertan citas solapadas del mismo vendedor y dos test drives del mismo vehículo, y PostgreSQL las rechaza con el SQLSTATE `23P01`. Dos citas consecutivas que se tocan sí se aceptan. Con dos procesos reales, en los que el segundo espera el bloqueo del primero: cambios de precio con historial encadenado, cambio y borrado de la imagen principal, y reserva de un horario mientras expira la solicitud que lo ocupaba. |

## Limitaciones conocidas

1. **La reserva simultánea por HTTP se comprobó a mano.** La suite prueba con dos conexiones que PostgreSQL rechaza el solapamiento con `23P01`, pero no lanza dos peticiones HTTP en paralelo. `ActionConcurrencyTest` sí ejecuta dos reservas en procesos distintos y comprueba que la segunda recibe el conflicto.
2. **Las restricciones de PostgreSQL no se prueban en SQLite.** El archivo `phpunit.xml` usa SQLite en memoria por defecto, así que las pruebas de solapamiento, índices parciales y exclusiones se saltan salvo que se ejecute la suite contra PostgreSQL.
3. **La configuración de `phpunit.xml` apunta a SQLite.** Conviene ejecutar la suite contra PostgreSQL antes de dar por cerrada cualquier fase, porque varias reglas del negocio solo existen en ese motor.
4. **`Model::preventLazyLoading()` no está activado.** Es la recomendación habitual para detectar consultas N+1 en desarrollo, pero activarlo rompería las pruebas existentes: `AccessScope::canAccess()` y `UserController` leen la relación `role` del usuario sin cargarla antes. Para habilitarlo hay que cargar el rol en `EnsureUserIsActive` y cambiar esas lecturas por consultas explícitas. El código nuevo sí evita las cargas perezosas: las notificaciones y los listeners usan consultas de relación explícitas en lugar de acceder a la relación.
5. **Los importes de comisión y ganancia solo son visibles para la administración**, y un vendedor no puede fijarlos. Si el negocio necesita que el vendedor vea la rentabilidad de su operación, hay que cambiar `SaleResource` y `SalePolicy`.
6. **Los listados administrativos de clientes y leads no tienen filtros**, solo paginación. El requerimiento no los pedía; si el frontend los necesita, es un cambio pequeño sobre `Admin\CustomerController` y `Admin\LeadController`.
7. **El final de una cita se deriva de la duración del turno.** El cliente envía únicamente `start_at`. Si el negocio necesita duraciones distintas por tipo de cita, hay que extender el modelo de disponibilidad.
8. **WhatsApp está implementado pero sin comprobar contra Meta**, porque faltan las credenciales y la plantilla aprobada: las pruebas simulan la API. Google Calendar solo tiene el contrato.
9. **El segmento de namespace `Public` se evitó** en favor de `Storefront` para los controladores públicos, porque no fue posible comprobar con PHP si una palabra reservada es válida como segmento final de namespace.
10. **Los comandos programados exigen una caché con bloqueos atómicos.** `withoutOverlapping()` y `onOneServer()` necesitan el almacén `database`, `redis`, `memcached` o `dynamodb`. La configuración de ejemplo usa `database`, que cumple la condición.

## Criterios de aceptación

| Criterio | Estado |
| --- | --- |
| Las migraciones funcionan desde una base limpia | Verificado |
| Las 19 tablas están relacionadas | Implementado, verificado por pruebas de esquema existentes |
| La API administra el inventario | Implementado |
| El catálogo público filtra y pagina | Implementado |
| Se pueden subir y organizar imágenes | Implementado |
| El precio se modifica conservando el historial | Implementado |
| Los clientes envían solicitudes sin registrarse | Implementado |
| Los clientes agendan citas | Implementado |
| No existen reservas incompatibles ni simultáneas | Verificado con dos conexiones y por HTTP |
| Los vendedores están aislados | Implementado |
| Se gestionan leads y se registran ventas | Implementado |
| Las estadísticas comerciales son correctas | Implementado con fórmulas documentadas |
| Las pruebas críticas pasan | Verificado |
| El backend está documentado | Sí |
| No hay secretos en el repositorio | `.env` está en `.gitignore`; no se añadieron credenciales |
| El código es legible y mantenible | Pint y Larastan sin errores |
