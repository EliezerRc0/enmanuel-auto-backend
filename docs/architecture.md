# Arquitectura y migración de usuarios

## Estado inicial

La instalación inicial de Laravel crea usuarios con identificador entero y sesiones con `user_id` entero. La base SQLite local inspeccionada contiene cero usuarios, sesiones y solicitudes de recuperación. Otras instalaciones podrían contener información y deben evaluarse por separado.

## Estrategia de migración a UUID

En una instalación nueva, crear usuarios con UUID y ajustar `sessions.user_id` y cualquier otra referencia al mismo tipo. En una instalación con datos, realizar un respaldo verificable y ensayar primero sobre una copia. Inventariar todas las referencias, incluidas las de paquetes añadidos, y detener escrituras durante el cambio o utilizar una migración por etapas compatible con ambas versiones.

Generar una correspondencia persistente y única entre cada ID entero anterior y su UUID, sin regenerarla en un reintento. Crear las nuevas columnas, copiar los datos existentes y convertir cada referencia mediante esa correspondencia. Conservar los nombres y hashes originales y acordar cómo separar `name` en `first_name` y `last_name` cuando los datos no permitan hacerlo sin ambigüedad. Las solicitudes de recuperación vinculadas por correo se conservan. El contenido de sesiones puede contener identificadores serializados, por lo que se deben invalidar las sesiones activas al cambiar el identificador, previa comunicación operativa.

Antes de activar las restricciones, comprobar cantidad de filas, unicidad, ausencia de referencias sin correspondencia y preservación de atributos. Una vez verificados los datos y la aplicación, activar las nuevas claves y restricciones. Conservar el respaldo y la correspondencia conforme a la política de recuperación; una reversión que descarte datos escritos después de la migración requiere reconciliación y no debe ejecutarse automáticamente.

Se verificó en PostgreSQL 17, dentro de una transacción revertida, una conversión de muestra que conserva el hash y la asociación de una sesión y admite sesiones anónimas. Esta comprobación valida el método de correspondencia; la migración real y los datos de cada instalación requieren pruebas adicionales antes del despliegue.

La migración implementada conserva el identificador anterior en `users.legacy_id`, copia el nombre completo a `first_name` y deja `last_name` vacío para evitar una separación arbitraria. Las cuentas heredadas reciben el rol `seller` y quedan desactivadas hasta revisar su perfil y permisos. Se conservan las sesiones y se reasignan sus referencias, aunque su contenido serializado con el ID anterior deja de autenticar a ese usuario. Una referencia adicional mediante clave foránea o una sesión o token sin usuario correspondiente detiene la migración. La conversión se ejecuta en una transacción y no ofrece una reversión automática que pudiera descartar datos posteriores.

## Integridad del inventario

Las claves compuestas garantizan que el vendedor pertenece al concesionario del vehículo y que la versión corresponde a su modelo. El VIN es único, al igual que el número de inventario dentro de cada concesionario. PostgreSQL aplica restricciones a precios, millaje, VIN y valores de dominio. El índice parcial de imágenes limita a una la imagen principal por vehículo. El historial de precios conserva sus referencias al vehículo y al usuario mediante claves restrictivas.

## Clientes y leads

Los clientes se conservan mediante borrado lógico y deben tener un método de contacto. En PostgreSQL esta última condición se refuerza con una restricción de base de datos. Los leads referencian de forma restrictiva a clientes y vendedores, y una clave compuesta garantiza que el vehículo opcional pertenezca al vendedor del lead. El consentimiento de marketing comienza desactivado.

## Disponibilidad y citas

La disponibilidad recurrente usa la convención ISO de días, del lunes 1 al domingo 7. Los intervalos activos del mismo vendedor y día no pueden solaparse. Las citas pendientes y confirmadas bloquean el horario mediante restricciones de exclusión GiST sobre intervalos semiabiertos, por lo que una cita puede comenzar exactamente cuando termina otra. PostgreSQL también protege los test drives del mismo vehículo. Los instantes se guardan mediante una conexión configurada en UTC. La política de expiración de solicitudes pendientes se implementará en la fase de citas.

## Ventas

La venta conserva referencias restrictivas a vehículo, cliente, vendedor y lead. La base de datos admite una venta por vehículo y comprueba que el vehículo y el lead correspondan al vendedor y cliente indicados. El registro transaccional y la privacidad de comisiones se implementarán en la fase de ventas.

## Alcance de acceso

Un vendedor activo accede a sus propios vehículos, leads, citas y ventas. Un administrador activo accede a los recursos de vendedores de su concesionario y un superadministrador activo accede a toda la plataforma. El acceso a clientes se deriva de sus leads, citas o ventas asociados. Las consultas administrativas deben aplicar `AccessScope` antes de paginar y las operaciones individuales deben utilizar las policies correspondientes. La autorización de endpoints administrativos adicionales se completa con cada módulo.

## Organización del código

El proyecto sigue la estructura plana de Laravel en lugar de `app/Modules`. Los módulos se distinguen por responsabilidad y no por carpeta raíz:

- `app/Actions/<Dominio>` contiene las operaciones de negocio con lógica propia. Una Action no recibe el objeto `Request`: recibe datos ya validados, modelos y el usuario autenticado.
- `app/Queries` contiene los objetos de consulta, como el catálogo filtrado de vehículos.
- `app/Support` contiene utilidades sin estado, como la normalización de teléfonos, la generación de slugs y las invariantes de un vehículo.
- `app/Contracts` contiene los contratos de integraciones externas que aún no tienen implementación.
- `app/Events` contiene los eventos de dominio que se despachan después del commit.

Estas cuatro carpetas se añadieron porque el requerimiento exige Actions, objetos de consulta y contratos de integración. Los controladores públicos viven en `App\Http\Controllers\Api\V1\Storefront` y los administrativos en `App\Http\Controllers\Api\V1\Admin`. Se evitó el segmento `Public` porque es una palabra reservada de PHP y no era posible comprobar su validez como segmento de namespace en el entorno de desarrollo utilizado.

## Inventario y catálogo

El ciclo de vida del vehículo se controla en `App\Enums\VehicleStatus`, que contiene la matriz de transiciones. La publicación, el estado y el precio tienen operaciones propias y el endpoint general de actualización los rechaza, de modo que ningún cambio de precio puede quedar sin historial y ningún vehículo puede marcarse como vendido sin registrar la venta. Las reglas completas están en [business-rules.md](business-rules.md).

Las imágenes se almacenan con Laravel Storage en el disco configurado en `config/vehicle_images.php`. El contenido del archivo se inspecciona antes de almacenarlo y la extensión del objeto se deriva del tipo MIME detectado. Las operaciones de imágenes bloquean la fila del vehículo para serializar los cambios concurrentes y el índice único parcial de PostgreSQL sigue siendo la garantía final de una sola imagen principal. La compensación y la recuperación de archivos huérfanos se describen en [business-rules.md](business-rules.md).

El catálogo público se construye con `App\Queries\VehicleCatalogQuery`, que aplica una lista blanca de filtros y ordenamientos. Todas las comparaciones se resuelven en la base de datos y las relaciones se cargan con eager loading, de modo que el inventario nunca se carga completo en memoria.

## Eventos, notificaciones y procesos periódicos

Los eventos de dominio implementan `ShouldDispatchAfterCommit`, así que se despachan después del commit y una transacción revertida nunca notifica a nadie. Los listeners viven en `app/Listeners` y se registran en `AppServiceProvider`.

Las notificaciones se envían por correo y están en cola. Las que van dirigidas al cliente se envían con `Notification::route('mail', ...)`, porque los clientes no tienen cuenta y no son notificables. Cada solicitud de cita avisa al vendedor y a los administradores activos de su concesionario; si no hay ninguno, a los super administradores.

Los procesos periódicos se declaran en `routes/console.php` y los tres comandos son idempotentes. La expiración de citas pendientes además se aplica dentro de la transacción de reserva, de modo que una solicitud obsoleta no impide una reserva nueva aunque el scheduler no haya corrido. Los recordatorios y los seguimientos usan una clave de caché por entidad y momento, para que un reintento no duplique el envío.

## Ventas

El registro de una venta bloquea la fila del vehículo y escribe en una sola transacción la venta, el nuevo estado del vehículo, el del lead y la resolución de las citas futuras. Las reglas de resolución y la privacidad de las ganancias están en [business-rules.md](business-rules.md).

`SaleResource` oculta la rentabilidad y las notas a los vendedores, y `SalePolicy::updateCommission` solo permite a un administrador de la concesionario o a un superadministrador cambiar la comisión.

## Integraciones externas

Los contratos de calendario y de WhatsApp viven en `app/Contracts`. El de calendario no tiene implementación, así que la columna `appointments.external_calendar_event_id` permanece nula. El repositorio no incluye credenciales y ninguna respuesta afirma una entrega o una sincronización que no ocurrió.

`WhatsAppCloudGateway` envía con la API de WhatsApp Cloud de Meta y solo se activa con `WHATSAPP_TOKEN` y `WHATSAPP_PHONE_NUMBER_ID`. Cada solicitud de cita avisa a las mismas personas que el correo, siempre que tengan un número válido: el `whatsapp_number` del vendedor o, si falta, el teléfono de la cuenta. Correo y WhatsApp son trabajos distintos en la cola, de modo que el fallo de uno no afecta al otro.

Meta solo deja iniciar una conversación con una plantilla aprobada. Crea `nueva_solicitud_cita` en el administrador de WhatsApp con categoría Utilidad, idioma español (`es`), variables con nombre y este cuerpo:

```text
Nueva solicitud de cita de {{cliente}}.

Teléfono: {{telefono}}
Tipo: {{tipo}}
Fecha: {{fecha}}
Vehículo: {{vehiculo}}

Revisa la solicitud en el panel para confirmarla o cancelarla.
```
