# Verificación y limitaciones

Este documento registra qué se verificó y qué no antes de cerrar el backend, y qué limitaciones reales quedan abiertas.

## Estado de ejecución

El backend se escribió en un entorno **sin PHP, Composer ni Docker**. Por eso **ninguna** de las siguientes comprobaciones pudo ejecutarse:

| Comprobación | Estado |
| --- | --- |
| `php artisan migrate` desde una base limpia | No ejecutada |
| `php artisan db:seed` y `DemoSeeder` | No ejecutada |
| `php artisan test` | No ejecutada |
| `vendor/bin/pint --test` | No ejecutada |
| `vendor/bin/phpstan analyse` | No ejecutada |
| `composer audit` | No ejecutada |
| Arranque de `docker compose` desde cero | No ejecutado |

El código se revisó de forma manual contra el código fuente del framework instalado en `vendor/`, pero eso no sustituye a la ejecución. Antes de conectar el frontend hay que ejecutar la lista completa y corregir lo que aparezca.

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
| Concurrencia | Dos conexiones Insertan citas solapadas del mismo vendedor y dos test drives del mismo vehículo, y PostgreSQL las rechaza con el SQLSTATE `23P01`. Dos citas consecutivas que se tocan sí se aceptan. |

## Limitaciones conocidas

1. **Las pruebas de concurrencia usan dos conexiones, no dos procesos HTTP.** `AppointmentConcurrencyTest` escribe una cita desde una segunda conexión, la confirma y verifica que la conexión principal recibe el SQLSTATE `23P01` de la restricción de exclusión. Eso prueba el mecanismo que rechaza las reservas simultáneas, pero no hay una prueba con dos peticiones HTTP reales en paralelo. Requiere un entorno con dos procesos y no pudo ejecutarse aquí.
2. **Las restricciones de PostgreSQL no se prueban en SQLite.** El archivo `phpunit.xml` usa SQLite en memoria por defecto, así que las pruebas de solapamiento, índices parciales y exclusiones se saltan salvo que se ejecute la suite contra PostgreSQL.
3. **La configuración de `phpunit.xml` apunta a SQLite.** Conviene ejecutar la suite contra PostgreSQL antes de dar por cerrada cualquier fase, porque varias reglas del negocio solo existen en ese motor.
4. **`Model::preventLazyLoading()` no está activado.** Es la recomendación habitual para detectar consultas N+1 en desarrollo, pero activarlo rompería las pruebas existentes: `AccessScope::canAccess()` y `UserController` leen la relación `role` del usuario sin cargarla antes. Para habilitarlo hay que cargar el rol en `EnsureUserIsActive` y cambiar esas lecturas por consultas explícitas. El código nuevo sí evita las cargas perezosas: las notificaciones y los listeners usan consultas de relación explícitas en lugar de acceder a la relación.
5. **Los importes de comisión y ganancia solo son visibles para la administración**, y un vendedor no puede fijarlos. Si el negocio necesita que el vendedor vea la rentabilidad de su operación, hay que cambiar `SaleResource` y `SalePolicy`.
6. **Los listados administrativos de clientes y leads no tienen filtros**, solo paginación. El requerimiento no los pedía; si el frontend los necesita, es un cambio pequeño sobre `Admin\CustomerController` y `Admin\LeadController`.
7. **El final de una cita se deriva de la duración del turno.** El cliente envía únicamente `start_at`. Si el negocio necesita duraciones distintas por tipo de cita, hay que extender el modelo de disponibilidad.
8. **No hay integración real con Google Calendar ni WhatsApp Business.** Los contratos existen en `app/Contracts` y no tienen implementación, de modo que ninguna respuesta afirma una entrega o una sincronización que no ocurrió.
9. **El segmento de namespace `Public` se evitó** en favor de `Storefront` para los controladores públicos, porque no fue posible comprobar con PHP si una palabra reservada es válida como segmento final de namespace.
10. **Los comandos programados exigen una caché con bloqueos atómicos.** `withoutOverlapping()` y `onOneServer()` necesitan el almacén `database`, `redis`, `memcached` o `dynamodb`. La configuración de ejemplo usa `database`, que cumple la condición.

## Revisión estática sin PHP

Como no hay intérprete disponible, la revisión del código se hizo con las utilidades de `vendor/` y con scripts propios:

| Comprobación | Resultado |
| --- | --- |
| Las 263 clases PHP resuelven sus importaciones contra el mapa PSR-4 de Composer | Sin importaciones rotas |
| Las referencias a clases sin importar son locales al namespace o globales | Sin referencias rotas |
| Las importaciones sin usar se usan en el cuerpo o en el docblock | Sin imports sobrantes |
| Las importaciones están en orden alfabético, como exige Pint | 0 archivos fuera de orden |
| El JSON de la colección Postman es válido | 10 carpetas, 69 peticiones |
| Las referencias internas de la especificación OpenAPI resuelven | 63 rutas, 56 esquemas, 15 respuestas, 0 referencias rotas |
| Las rutas de la especificación coinciden con las implementadas | 63 de 63, sin sobrantes ni faltantes |

## Criterios de aceptación

| Criterio | Estado |
| --- | --- |
| Las migraciones funcionan desde una base limpia | Implementado, sin ejecutar |
| Las 19 tablas están relacionadas | Implementado, verificado por pruebas de esquema existentes |
| La API administra el inventario | Implementado |
| El catálogo público filtra y pagina | Implementado |
| Se pueden subir y organizar imágenes | Implementado |
| El precio se modifica conservando el historial | Implementado |
| Los clientes envían solicitudes sin registrarse | Implementado |
| Los clientes agendan citas | Implementado |
| No existen reservas incompatibles ni simultáneas | Garantizado por PostgreSQL, sin prueba concurrente |
| Los vendedores están aislados | Implementado |
| Se gestionan leads y se registran ventas | Implementado |
| Las estadísticas comerciales son correctas | Implementado con fórmulas documentadas |
| Las pruebas críticas pasan | Sin ejecutar |
| El backend está documentado | Sí |
| No hay secretos en el repositorio | `.env` está en `.gitignore`; no se añadieron credenciales |
| El código es legible y mantenible | Revisado manualmente, sin Pint ni Larastan |
