# Reglas de negocio

Este documento fija las reglas que el código aplica y que las pruebas verifican. Cada regla indica dónde vive la decisión para que un cambio se haga en un solo lugar.

## Ciclo de vida del vehículo

Estados: `draft`, `available`, `reserved`, `sold`, `unavailable`.

| Estado actual | Estados permitidos |
| --- | --- |
| `draft` | `available`, `unavailable` |
| `available` | `reserved`, `sold`, `unavailable` |
| `reserved` | `available`, `sold`, `unavailable` |
| `unavailable` | `available`, `draft` |
| `sold` | ninguno |

- La matriz está en `App\Enums\VehicleStatus::canTransitionTo()`.
- `sold` es terminal y **no se puede fijar desde `PATCH /admin/vehicles/{id}/status`**: ese estado solo lo produce el registro de una venta, que además crea la venta y resuelve las citas relacionadas. El endpoint de estado responde 422 si se solicita `sold`.
- Un vehículo que pasa a `draft` o `unavailable` se despublica en la misma transacción, para que el catálogo público nunca muestre un vehículo que no se puede comprar.
- Un vehículo nuevo se crea siempre como `draft` y sin publicar. El estado y la publicación se cambian con sus propios endpoints.

## Publicación

- Solo se puede publicar un vehículo `available` o `reserved`.
- `published_at` marca el inicio de la publicación vigente: se establece al publicar y se limpia al despublicar. El orden `newest` y `oldest` del catálogo usa esa fecha.
- Repetir el estado actual es una operación idempotente: no cambia nada y no emite el evento `VehiclePublished`.
- Un vehículo aparece en el catálogo público solo si `is_published = true`, `published_at IS NOT NULL` y su estado no es `sold` (scope `published` de `Vehicle`).

## Precio e historial

- El precio solo se modifica con `PATCH /admin/vehicles/{id}/price`. El endpoint general de actualización rechaza `price` con 422, de modo que ningún cambio de precio puede quedar sin historial.
- Cada cambio bloquea la fila del vehículo, actualiza el precio y crea la entrada en `vehicle_price_history` dentro de la misma transacción. Si la entrada no se puede crear, el precio anterior se conserva.
- Un precio igual al actual es una operación idempotente y no genera una entrada nueva.
- El historial es inmutable desde la API: solo existe la lectura `GET /admin/vehicles/{id}/price-history`.
- El `msrp` es un valor de referencia y no forma parte del historial.

## Imágenes

- Solo se aceptan archivos cuyo contenido sea una imagen JPEG, PNG o WebP. El tipo MIME se obtiene del contenido con `getimagesize()`, nunca del nombre enviado por el cliente, y la extensión del objeto almacenado se deriva de ese tipo.
- El tamaño máximo se configura con `VEHICLE_IMAGES_MAX_KILOBYTES` (8192 KB por defecto).
- La primera imagen de un vehículo queda como principal. Un vehículo tiene como máximo una imagen principal, garantizado por el índice único parcial de PostgreSQL.
- Las operaciones de imágenes bloquean la fila del vehículo, de modo que dos solicitudes concurrentes sobre el mismo vehículo se aplican en serie.
- El archivo se escribe antes de crear la fila porque el almacenamiento y la base de datos no comparten transacción. Si la fila no se puede crear, el archivo se elimina.
- Al eliminar la imagen principal, la siguiente en `display_order` pasa a ser la principal.
- El reordenamiento exige la lista completa de imágenes del vehículo, cada una exactamente una vez.

### Recuperación de archivos huérfanos

Un archivo puede quedar huérfano si el almacenamiento falla al eliminarlo después de borrar la fila. El borrado registra una advertencia en el log con la `storage_key`. La recuperación consiste en listar los objetos del directorio configurado en `VEHICLE_IMAGES_DIRECTORY` y eliminar los que no aparecen en `vehicle_images.storage_key`. La operación inversa, una fila que apunta a un archivo inexistente, se corrige subiendo de nuevo la imagen o eliminando la fila.

## Vendedor y concesionario

- El `dealership_id` de un vehículo se deriva siempre del vendedor y nunca se acepta del cliente.
- Un vendedor solo crea y modifica vehículos de su propio perfil. Un administrador solo puede asignar vendedores de su concesionario. Un superadministrador puede asignar cualquier vendedor.
- El vendedor de un vehículo existente no se puede cambiar: los leads, citas y ventas que lo referencian están ligados al vendedor original mediante claves compuestas.
- Un vendedor público es el que tiene perfil, cuenta de usuario y concesionario activos. Un lead o una cita nunca se crean para un vendedor que no puede atenderlos.

## Catálogos de vehículos

- Las marcas, modelos, versiones y características son globales y los comparten todos los concesionarios.
- Cualquier miembro activo del personal puede leerlos. Solo un superadministrador puede crearlos o modificarlos.
- No existe eliminación física: las entradas se retiran con `is_active = false`, porque los vehículos las referencian con claves restrictivas.
- El nombre de la marca es único, el del modelo es único dentro de su marca y el de la versión es único dentro de su modelo.

## Eliminación de vehículos

- La eliminación es lógica. Un vehículo con una venta registrada no se puede eliminar y la API responde 409, para que el historial comercial siga siendo auditable.

## Ámbito de los datos

- El alcance se deriva del usuario autenticado y nunca de un `seller_id`, `user_id` o `dealership_id` enviado por el cliente.
- Un recurso fuera del alcance responde 404 y no 403, para no revelar la existencia de identificadores ajenos.

## Identidad del cliente

- El cliente no necesita cuenta. Debe proporcionar al menos un correo o un teléfono válido; en PostgreSQL lo refuerza además una restricción de base de datos.
- El correo se normaliza a minúsculas y sin espacios sobrantes. El teléfono se normaliza a formato E.164: un número local de diez dígitos se almacena como `+1XXXXXXXXXX` y un número internacional conserva su prefijo. Un número que no se puede normalizar a entre 7 y 15 dígitos se rechaza.
- La detección de duplicados busca clientes existentes por correo normalizado y por teléfono normalizado, sin incluir los eliminados lógicamente:
  - Si ningún contacto coincide, se crea un cliente nuevo.
  - Si solo uno coincide, o ambos coinciden con el mismo cliente, se reutiliza ese cliente.
  - Si el correo identifica a un cliente y el teléfono a otro distinto, la solicitud se rechaza con 409 y un mensaje genérico. No se fusionan identidades sin evidencia y la respuesta no indica cuál de los dos contactos coincidió.
- Al reutilizar un cliente solo se completa el dato de contacto que le falta; nunca se sobrescribe un nombre, un correo o un teléfono ya registrado.
- El consentimiento de marketing es explícito y `false` por defecto. Un formulario solo puede concederlo: si el cliente ya lo tenía concedido, no se revoca. La revocación se hace desde la administración de clientes.
- La creación de un lead bloquea la fila del vendedor durante la transacción, de modo que dos envíos simultáneos al mismo vendedor no crean dos clientes para el mismo contacto. Dos vendedores distintos sí pueden crear registros separados para el mismo contacto, porque son relaciones comerciales diferentes; la revisión de duplicados corresponde al personal.
- No se solicitan datos bancarios, números de Seguro Social ni documentos financieros.

## Ciclo de vida del lead

Estados: `new`, `contacted`, `qualified`, `appointment_scheduled`, `negotiation`, `won`, `lost`.

| Estado actual | Estados permitidos |
| --- | --- |
| `new` | `contacted`, `qualified`, `appointment_scheduled`, `lost` |
| `contacted` | `qualified`, `appointment_scheduled`, `negotiation`, `lost` |
| `qualified` | `contacted`, `appointment_scheduled`, `negotiation`, `lost` |
| `appointment_scheduled` | `contacted`, `qualified`, `negotiation`, `lost` |
| `negotiation` | `qualified`, `won`, `lost` |
| `won` | ninguno |
| `lost` | `contacted` |

Un lead `new` puede pasar directamente a `appointment_scheduled` porque un visitante puede reservar una cita sin que el vendedor lo haya contactado antes.

- La matriz está en `App\Enums\LeadStatus::canTransitionTo()`.
- `won` no se puede fijar desde `PATCH /admin/leads/{id}/status`: ese estado lo produce el registro de una venta. El endpoint responde 422 si se solicita, igual que `sold` en los vehículos, para que la conversión de leads refleje ventas reales.
- Al pasar a `contacted` se registra `last_contact_at` si aún no tenía un valor. No se sobrescribe un contacto anterior.
- Al pasar a `lost` se limpia `next_follow_up_at`, porque un lead cerrado no debe aparecer como pendiente de seguimiento.
- Un lead cerrado en `lost` puede reactivarse a `contacted`. Un lead `won` es terminal.
- El estado no se cambia desde `PATCH /admin/leads/{id}`: ese endpoint solo actualiza notas, seguimiento, presupuesto, indicadores y el vehículo asociado. El cliente, el vendedor y el estado están prohibidos.
- El vehículo asociado a un lead debe pertenecer al vendedor del lead; la clave compuesta de la base de datos lo exige y la validación lo comprueba antes.
- Las notas internas y el presupuesto estimado nunca forman parte de la respuesta pública de creación de un lead.

## Captación pública

- `POST /api/v1/leads` es anónimo y está limitado a 5 solicitudes por minuto y dirección IP. Es la protección contra spam de los formularios públicos.
- El vendedor debe ser público: perfil, cuenta de usuario y concesionario activos. Un lead nunca se crea para un vendedor que no puede atenderlo.
- El vehículo opcional debe pertenecer al vendedor indicado y estar publicado. Un vehículo no publicado no se puede referenciar desde un formulario público.

## Disponibilidad del vendedor

- Los intervalos recurrentes usan la convención ISO de días: lunes `1` y domingo `7`. Un vendedor puede tener varios intervalos por día, por ejemplo de 09:00 a 12:00 y de 13:00 a 18:00.
- Los intervalos activos del mismo vendedor y día no pueden solaparse; PostgreSQL lo garantiza con una restricción de exclusión.
- Los horarios se interpretan en la zona horaria del concesionario y se almacenan como instantes UTC.
- Un horario local que no existe, como las 02:30 del día en que adelanta el reloj, o que es ambiguo, como las 01:30 del día en que se atrasa, no se ofrece: no se puede determinar el instante de forma inequívoca.
- Una excepción bloquea la disponibilidad del vendedor durante un intervalo concreto, sin importar la recurrencia.

## Cálculo de horarios

- Los turnos se generan recorriendo cada intervalo activo del día en pasos de `slot_duration_minutes`. Solo se ofrece un turno cuyo final no supere el final del intervalo.
- El final de una cita se deriva de la duración del turno: el cliente envía únicamente `start_at`.
- No se ofrece un turno que haya empezado, que se solape con una excepción, que se solape con una cita que bloquea al vendedor o, cuando se trata de un test drive, que se solape con otro test drive del mismo vehículo.
- La disponibilidad pública muestra solo los turnos libres. Nunca expone los datos de otras citas.

## Ciclo de vida de la cita

Estados: `pending`, `confirmed`, `completed`, `cancelled`, `no_show`, `rescheduled`.

| Estado actual | Estados permitidos |
| --- | --- |
| `pending` | `confirmed`, `cancelled`, `rescheduled` |
| `confirmed` | `completed`, `cancelled`, `rescheduled`, `no_show` |
| `rescheduled` | `confirmed`, `cancelled`, `completed`, `no_show`, `rescheduled` |
| `completed` | ninguno |
| `cancelled` | ninguno |
| `no_show` | ninguno |

- La matriz está en `App\Enums\AppointmentStatus::canTransitionTo()`.
- Bloquean la disponibilidad del vendedor y del vehículo los estados `pending`, `confirmed` y `rescheduled`. Las restricciones de exclusión de PostgreSQL cubren esos tres estados.
- Toda transición registra una entrada inmutable en `appointment_status_history` con el estado anterior, el nuevo, el usuario que la provocó y la fecha. Las transiciones automáticas, como la expiración, registran un usuario nulo.
- Reprogramar conserva la misma cita: se mueven `start_at` y `end_at`, el estado pasa a `rescheduled` y la cita vuelve a requerir confirmación. El horario anterior queda libre y el nuevo queda bloqueado.
- Confirmar registra `confirmed_at`. Cancelar registra `cancellation_reason`.

## Reservas

- Una cita no puede empezar en el pasado y su final es posterior al inicio.
- El vendedor debe ser público y el horario debe existir en su disponibilidad.
- El `dealership_id` se deriva del vendedor y nunca se acepta del cliente.
- Si se indica un vehículo, debe pertenecer al vendedor y estar `available` o `reserved`. Un vehículo `sold` no admite citas nuevas.
- Un test drive exige un vehículo.
- La concurrencia se resuelve en la base de datos: las restricciones de exclusión GiST sobre rangos semiabiertos `[inicio, fin)` impiden dos citas solapadas del mismo vendedor y dos test drives solapados del mismo vehículo. Una solicitud para un horario que ya ocupó otra cita recibe 409, y una para un horario que el vendedor no ofrece recibe 422 en `start_at`. Lo mismo vale al reprogramar.
- Si la cita indica un lead, ese lead debe pertenecer al mismo cliente y al mismo vendedor.
- Al crear una cita asociada a un lead, el lead avanza a `appointment_scheduled` cuando la transición está permitida.

## Expiración de solicitudes pendientes

Una cita `pending` deja de bloquear el horario cuando se cumple alguna de estas condiciones:

1. Se creó hace más de `APPOINTMENTS_PENDING_TTL_MINUTES` minutos, 1440 por defecto, es decir 24 horas.
2. Su hora de inicio ya pasó.

Al expirar, la cita pasa a `cancelled` con `cancellation_reason = expired` y registra la transición en el historial. La política se aplica en dos momentos:

- El comando `appointments:expire-pending`, programado cada cinco minutos.
- Dentro de la transacción de reserva, limitado al vendedor que se está reservando, para que una solicitud obsoleta nunca impida una reserva nueva.

La operación es idempotente: solo afecta a las citas que siguen en `pending`.

## Registro de venta

El registro de una venta es atómico: se crea la venta, el vehículo pasa a `sold`, el lead asociado pasa a `won`, se resuelven las citas futuras relacionadas y se registra el historial de cada cambio. Si cualquiera de las operaciones falla, la transacción completa se revierte.

- Solo existe una venta por vehículo; la base de datos lo garantiza con un índice único.
- El vendedor y el concesionario de la venta se derivan del vehículo y nunca se aceptan del cliente.
- El vehículo debe estar `available` o `reserved`. Un vehículo `draft`, `unavailable` o `sold` no se puede vender.
- El cliente debe estar dentro del ámbito de quien registra la venta, es decir, tener un lead, una cita o una venta visible para esa persona. Un cliente ajeno responde 422 con el mismo mensaje que uno inexistente, para no revelar que existe. Si se indica un lead, ese lead debe pertenecer al mismo cliente y al mismo vendedor.
- Al vender, el vehículo se despublica, porque deja de aparecer en el catálogo.
- El lead asociado pasa a `won` desde cualquier estado y se limpia su `next_follow_up_at`. La venta es la prueba de que se ganó, así que no depende de la matriz de transiciones, que solo rige los cambios manuales.

### Resolución de citas futuras

Una cita está relacionada con la venta cuando está en un estado que bloquea disponibilidad (`pending`, `confirmed` o `rescheduled`), su inicio es posterior al momento de la venta y además referencia el vehículo vendido o el lead de la venta.

| Tipo de cita | Resolución |
| --- | --- |
| `test_drive`, `vehicle_viewing` | Se cancelan con `cancellation_reason = vehicle_sold`. El vehículo ya no está disponible para esas citas. |
| `financing_consultation`, `general_consultation` | Se conservan. Siguen siendo útiles después de la venta, por ejemplo para la financiación o la entrega. |

Cada cita cancelada registra su transición en `appointment_status_history`. Las citas pasadas y las que ya están en un estado cerrado no se modifican.

## Comisiones y privacidad comercial

Estados de comisión: `pending`, `approved`, `paid`, `cancelled`.

| Estado actual | Estados permitidos |
| --- | --- |
| `pending` | `approved`, `cancelled` |
| `approved` | `paid`, `cancelled` |
| `paid` | ninguno |
| `cancelled` | ninguno |

- La matriz está en `App\Enums\CommissionStatus::canTransitionTo()`.
- `front_end_gross` y `back_end_gross` solo son visibles para un administrador de su concesionario y para un superadministrador.
- `commission_amount` y `bonus_amount` son visibles para el vendedor de la venta, para el administrador de su concesionario y para un superadministrador.
- Solo un administrador de la concesionario o un superadministrador puede cambiar el estado o los importes de una comisión. Un vendedor no fija su propia comisión.
- Un vendedor no puede registrar una venta con importes de comisión o de ganancia: esos campos están prohibidos para su rol y los establece la administración.

## Dashboard comercial

Todas las métricas se calculan dentro del ámbito autorizado: un vendedor ve sus propios datos, un administrador los de los vendedores de su concesionario y un superadministrador toda la plataforma.

El rango de fechas se indica con `from` y `to`. Por defecto son los últimos 30 días hasta el momento actual. Las métricas de inventario son una foto del estado actual y no dependen del rango.

| Métrica | Fórmula |
| --- | --- |
| Vehículos disponibles | Vehículos del ámbito con estado `available`. |
| Vehículos reservados | Vehículos del ámbito con estado `reserved`. |
| Vehículos vendidos | Vehículos del ámbito con estado `sold`. |
| Vehículos publicados | Vehículos del ámbito con `is_published = true` y estado distinto de `sold`. |
| Clientes registrados | Clientes visibles en el ámbito creados dentro del rango. |
| Leads nuevos | Leads del ámbito con estado `new` creados dentro del rango. |
| Leads pendientes de contacto | Leads del ámbito en un estado abierto, sin `last_contact_at`, creados dentro del rango. |
| Citas por estado | Citas del ámbito agrupadas por estado, con `start_at` dentro del rango. |
| Ventas mensuales | Ventas del ámbito agrupadas por mes de `sold_at`, con cantidad e importe total de `final_sale_price`, dentro del rango. |
| Comisiones pendientes | Suma de `commission_amount` y `bonus_amount` de las ventas del ámbito con estado `pending`, con `sold_at` dentro del rango. |
| Comisiones pagadas | La misma suma para el estado `paid`. |
| Conversión de leads | Leads `won` creados en el rango, dividido entre los leads creados en el rango. |
| Conversión de citas a ventas | Clientes distintos con una cita cuyo `start_at` está en el rango y que tienen una venta, dividido entre los clientes distintos con una cita en el rango. |
| Distribución de leads por fuente | Leads del ámbito creados en el rango, agrupados por `source`. |

Cuando el denominador de una conversión es cero, el resultado es `null` y no `0`, para no confundir ausencia de datos con una conversión nula.

## Transiciones pendientes de documentar

Ninguna. Las reglas de las fases implementadas están documentadas en este archivo.
