# API

La API usa el prefijo `/api/v1` y responde en JSON. Los errores de validación devuelven 422 con `message` y `errors` por campo.

## Autenticación

| Método y ruta | Uso |
| --- | --- |
| `POST /auth/login` | Recibe `email` y `password`. Un cliente con sesión obtiene una cookie. Un cliente sin sesión debe incluir `token_name` y recibe un token personal una sola vez. |
| `POST /auth/logout` | Revoca el token utilizado o cierra la sesión actual. Requiere autenticación. |
| `GET /auth/me` | Devuelve el perfil del usuario autenticado y activo. |
| `POST /auth/forgot-password` | Recibe `email` y responde con el mismo mensaje tanto si la cuenta existe como si no. |
| `POST /auth/reset-password` | Recibe `email`, `token`, `password` y `password_confirmation`. La nueva contraseña requiere al menos 12 caracteres y se revocan los tokens personales. |

Para una SPA propia, configura `CORS_ALLOWED_ORIGINS`, los dominios stateful de Sanctum y `APP_FRONTEND_URL`. El cliente debe obtener la cookie CSRF en `/sanctum/csrf-cookie` y enviar el encabezado correspondiente antes de iniciar sesión. El enlace de recuperación apunta a `/reset-password` en `APP_FRONTEND_URL`, o en `APP_URL` si no se configura. Los clientes con token usan `Authorization: Bearer <token>`.

## Colaboradores y referidos

El rol `collaborator` requiere un concesionario activo. Las cuentas se crean desde Usuarios o la red de colaboradores del panel. El catálogo del portal muestra los vehículos publicados de ese concesionario y el historial se limita al usuario autenticado.

| Método y ruta | Uso |
| --- | --- |
| `GET /collaborator/overview` | Referidos activos, actividad reciente y estado de recepción. |
| `GET /collaborator/vehicles` | Catálogo paginado del concesionario. |
| `POST /collaborator/referrals` | Registra un vehículo, nombre, apellido, al menos un medio de contacto y `contact_authorized: true`. La cuenta autenticada determina la atribución. |
| `GET /collaborator/referrals` y `GET /collaborator/referrals/{id}` | Historial y detalle propios. |
| `PATCH /collaborator/referrals/{id}/appointment-preference` | Guarda `preferred_appointment_at` como preferencia. |
| `GET /collaborator/earnings` | Bonificaciones propias aprobadas o pagadas. |
| `GET /admin/referrals` y `GET /admin/referrals/{id}` | Revisión de referidos del alcance administrativo. El seguimiento comercial se actualiza con los endpoints de leads. |
| `POST /admin/referrals/{id}/appointment` | Agenda una visita pendiente en un horario disponible con `start_at`. Se confirma desde Agenda. |
| `GET /admin/collaborators` | Red de colaboradores visible para el administrador. |
| `PATCH /admin/dealerships/{id}/referral-settings` | Cambia `referrals_enabled`. La pausa bloquea nuevas altas y preferencias y permite consultar el historial. |
| `GET /admin/referral-bonuses`, `POST /admin/referral-bonuses`, `PATCH /admin/referral-bonuses/{id}` | Lista, registra el importe y actualiza el estado de una bonificación. |

Una venta atribuida al mismo vehículo del referido admite una bonificación manual independiente de la comisión del vendedor. Administración define el importe en USD. La bonificación empieza pendiente, puede aprobarse o cancelarse y una aprobada puede marcarse como pagada después de un pago realizado fuera del sistema.

## Catálogo público

No requiere autenticación. Solo aparecen vehículos publicados y vendedores activos.

| Método y ruta | Uso |
| --- | --- |
| `GET /vehicles` | Lista paginada de vehículos publicados con filtros y ordenamiento. |
| `GET /vehicles/{slug}` | Detalle de un vehículo publicado. Responde 404 si no está publicado o está vendido. |
| `GET /brands` | Marcas activas. |
| `GET /brands/{id}/models` | Modelos activos de una marca activa. |
| `GET /models/{id}/trims` | Versiones de un modelo activo. |
| `GET /sellers/{slug}` | Perfil público de un vendedor activo. |
| `GET /sellers/{slug}/vehicles` | Vehículos publicados del vendedor, con los mismos filtros del catálogo. |

El detalle público no incluye el número de inventario, los identificadores internos del vendedor ni del concesionario.

### Filtros del catálogo

`brand`, `model`, `trim`, `year`, `min_year`, `max_year`, `min_price`, `max_price`, `max_mileage`, `condition`, `body_type`, `fuel_type`, `transmission`, `drivetrain`, `exterior_color`, `seller`, `featured`, `search`, `sort`, `page`, `per_page`.

- `brand`, `model`, `trim`, `transmission`, `exterior_color` y `search` no distinguen mayúsculas.
- `seller` es el slug del vendedor.
- `search` busca en la descripción, el VIN, el número de inventario, el modelo y la marca.
- `sort` acepta `price_asc`, `price_desc`, `year_asc`, `year_desc`, `mileage_asc`, `newest` y `oldest`. Un valor fuera de la lista se rechaza con 422 y nunca se interpola como SQL.
- `per_page` tiene un máximo de 60 y un valor predeterminado de 12.

Ejemplo:

```http
GET /api/v1/vehicles?brand=chevrolet&body_type=suv&max_price=35000&sort=price_asc&page=1&per_page=12
```

## Inventario administrativo

Requiere autenticación. El alcance se deriva del usuario: un vendedor solo accede a su propio inventario, un administrador al de los vendedores de su concesionario y un superadministrador a toda la plataforma. Un recurso fuera del alcance responde 404.

| Método y ruta | Uso |
| --- | --- |
| `GET /admin/vehicles` | Lista paginada del inventario autorizado. Acepta los filtros del catálogo más `status`, `seller_id` e `is_published`. `per_page` hasta 100, 15 por defecto. |
| `POST /admin/vehicles` | Crea un vehículo. Nace como `draft` y sin publicar. |
| `GET /admin/vehicles/{id}` | Detalle del vehículo con imágenes, características, vendedor y concesionario. |
| `PATCH /admin/vehicles/{id}` | Actualiza los atributos descriptivos y las características. |
| `DELETE /admin/vehicles/{id}` | Eliminación lógica. Responde 409 si el vehículo tiene una venta registrada. |
| `PATCH /admin/vehicles/{id}/price` | Cambia el precio y registra el historial. |
| `GET /admin/vehicles/{id}/price-history` | Historial de precios, paginado y de solo lectura. |
| `PATCH /admin/vehicles/{id}/status` | Cambia el estado según la matriz de transiciones. |
| `PATCH /admin/vehicles/{id}/publish` | Publica o despublica el vehículo. |
| `POST /admin/vehicles/{id}/images` | Sube una imagen. |
| `DELETE /admin/vehicles/{id}/images/{imageId}` | Elimina una imagen del vehículo. |
| `PATCH /admin/vehicles/{id}/images/reorder` | Reordena las imágenes con la lista completa de identificadores. |
| `PATCH /admin/vehicles/{id}/images/{imageId}/primary` | Marca una imagen como principal. |

Restricciones de la creación y la actualización:

- `dealership_id` nunca se acepta: se deriva del vendedor.
- `status`, `is_published` y `published_at` no se aceptan en la creación ni en la actualización general; se cambian con sus propios endpoints.
- `price` solo se acepta en la creación. En la actualización general está prohibido, para que todo cambio de precio quede registrado en el historial.
- `seller_id` es opcional para un vendedor y obligatorio para un administrador o un superadministrador. En la actualización está prohibido.
- `vehicle_trim_id` debe pertenecer al modelo seleccionado.
- El VIN se normaliza a mayúsculas y debe tener 17 caracteres sin `I`, `O` ni `Q`. El VIN es único en toda la plataforma y el número de inventario es único dentro del concesionario, incluidos los vehículos eliminados lógicamente.

Las reglas completas están en [business-rules.md](business-rules.md).

## Catálogos administrativos

| Método y ruta | Uso |
| --- | --- |
| `GET /admin/brands`, `POST /admin/brands`, `GET /admin/brands/{id}`, `PATCH /admin/brands/{id}` | Marcas. |
| `GET /admin/models`, `POST /admin/models`, `GET /admin/models/{id}`, `PATCH /admin/models/{id}` | Modelos. `GET /admin/models?brand_id={id}` filtra por marca. |
| `GET /admin/trims`, `POST /admin/trims`, `GET /admin/trims/{id}`, `PATCH /admin/trims/{id}` | Versiones. `GET /admin/trims?vehicle_model_id={id}` filtra por modelo. |
| `GET /admin/features`, `POST /admin/features`, `GET /admin/features/{id}`, `PATCH /admin/features/{id}` | Características. |

La lectura está abierta a todo el personal activo. La escritura está restringida al superadministrador, porque los catálogos son globales. No hay eliminación: las entradas se retiran con `is_active = false`.

## Captación pública de leads

`POST /api/v1/leads` no requiere autenticación y está limitado a 5 solicitudes por minuto y dirección IP.

| Campo | Uso |
| --- | --- |
| `seller_id` | Obligatorio. El vendedor debe ser público: perfil, cuenta y concesionario activos. |
| `vehicle_id` | Opcional. Debe pertenecer al vendedor indicado y estar publicado. |
| `source` | Opcional. Uno de `website`, `instagram`, `facebook`, `tiktok`, `whatsapp`, `referral`, `qr_code`, `other`. Por defecto `website`. Es atribución comercial y nunca se usa para autorizar. |
| `first_name`, `last_name` | Obligatorios. |
| `email`, `phone` | Al menos uno es obligatorio. Se normalizan antes de validar. |
| `preferred_language`, `preferred_contact_method` | Opcionales. El método admite `email`, `phone`, `whatsapp`, `sms`. |
| `marketing_consent` | Opcional y `false` por defecto. |
| `message`, `estimated_budget`, `financing_interested`, `has_trade_in` | Opcionales. |

La respuesta solo contiene `id`, `status` y `created_at`. Nunca incluye las notas internas, el cliente ni los datos comerciales del lead. Las reglas de identidad y duplicados están en [business-rules.md](business-rules.md).

Un conflicto de identidad, cuando el correo y el teléfono identifican a clientes distintos, responde 409 con un mensaje genérico.

## Clientes administrativos

Requiere autenticación. Un cliente es visible para quien tenga un lead, una cita o una venta que lo referencie.

| Método y ruta | Uso |
| --- | --- |
| `GET /admin/customers` | Lista paginada de los clientes del ámbito autorizado. |
| `GET /admin/customers/{id}` | Detalle del cliente. |
| `PATCH /admin/customers/{id}` | Actualiza nombre, contacto, preferencias y consentimiento. |

El contacto se normaliza y un cliente no puede quedar sin correo ni teléfono. El correo y el teléfono no pueden tomar un valor que ya identifica a otro cliente. Al conceder el consentimiento se registra `consent_at` y al revocarlo se limpia.

## Leads administrativos

| Método y ruta | Uso |
| --- | --- |
| `GET /admin/leads` | Lista paginada de los leads del ámbito autorizado, con cliente, vendedor y vehículo. |
| `GET /admin/leads/{id}` | Detalle del lead, incluidas las notas internas. |
| `PATCH /admin/leads/{id}` | Actualiza notas, seguimiento, presupuesto, indicadores y vehículo asociado. |
| `PATCH /admin/leads/{id}/status` | Cambia el estado según la matriz de transiciones. |

`PATCH /admin/leads/{id}` rechaza `status`, `customer_id`, `seller_id` y `source`. El vehículo asociado debe pertenecer al vendedor del lead.

## Disponibilidad y citas públicas

`GET /api/v1/sellers/{slug}/availability` no requiere autenticación y devuelve solo los turnos libres.

| Parámetro | Uso |
| --- | --- |
| `date` | Fecha local del concesionario en formato `YYYY-MM-DD`. Por defecto, el día actual. |
| `days` | Cantidad de días a devolver, de 1 a 14. Por defecto 1. |
| `appointment_type` | Opcional. Filtra los turnos ocupados por el vehículo cuando es `test_drive`. |
| `vehicle_id` | Opcional. Vehículo a considerar para el test drive. |

La respuesta contiene la zona horaria del concesionario y, por cada día, los turnos con `start_at` y `end_at` en UTC y `local_start` y `local_end` en la zona del concesionario. Nunca incluye datos de otras citas.

`POST /api/v1/appointments` es anónimo y está limitado a 5 solicitudes por minuto y dirección IP.

| Campo | Uso |
| --- | --- |
| `seller_id` o `seller_slug` | El vendedor debe ser público. Cuando se omite el UUID se usa su identificador público. |
| `appointment_type` | Obligatorio: `test_drive`, `vehicle_viewing`, `financing_consultation` o `general_consultation`. |
| `start_at` | Obligatorio. Debe coincidir con un turno libre. El final se deriva de la duración del turno. |
| `vehicle_id` | Obligatorio para un test drive. Debe pertenecer al vendedor y estar `available` o `reserved`. |
| `lead_id` | Opcional. El lead debe pertenecer al mismo cliente y al mismo vendedor. |
| `first_name`, `last_name`, `email`, `phone` | Datos del cliente. Al menos un contacto es obligatorio. |
| `customer_notes` | Opcional. |

La respuesta contiene `id`, `appointment_type`, `start_at`, `end_at`, `status`, `created_at` y `status_path`. El último campo enlaza a una pantalla pública temporal. La pantalla consulta `GET /appointments/{id}/status` con la firma y el vencimiento del enlace. La respuesta muestra el estado actual sin datos del cliente. Un horario que ya ocupó otra cita responde 409. Un horario que el vendedor no ofrece responde 422 en `start_at`.

## Citas administrativas

Requiere autenticación y respeta el aislamiento por vendedor y concesionario.

| Método y ruta | Uso |
| --- | --- |
| `GET /admin/appointments` | Lista paginada del ámbito autorizado. |
| `GET /admin/appointments/{id}` | Detalle con cliente, vendedor, vehículo e historial de estados. |
| `PATCH /admin/appointments/{id}/confirm` | Pasa de `pending` a `confirmed` y registra `confirmed_at`. |
| `PATCH /admin/appointments/{id}/cancel` | Requiere `cancellation_reason`. |
| `PATCH /admin/appointments/{id}/complete` | Solo desde `confirmed` o `rescheduled`. |
| `PATCH /admin/appointments/{id}/reschedule` | Recibe el nuevo `start_at`. La cita pasa a `rescheduled` y vuelve a requerir confirmación. |
| `PATCH /admin/appointments/{id}/no-show` | Solo desde `confirmed` o `rescheduled`. |

Los endpoints de transición aceptan además `seller_notes`. Toda transición registra una entrada en `appointment_status_history`.

## Disponibilidad administrativa

| Método y ruta | Uso |
| --- | --- |
| `GET /admin/sellers/{id}/availability` | Intervalos recurrentes del vendedor. |
| `POST /admin/sellers/{id}/availability` | Crea un intervalo con `day_of_week`, `start_time`, `end_time` y `slot_duration_minutes`. |
| `PATCH /admin/sellers/{id}/availability/{intervalId}` | Actualiza un intervalo. |
| `DELETE /admin/sellers/{id}/availability/{intervalId}` | Elimina un intervalo. |
| `GET /admin/sellers/{id}/availability-exceptions` | Excepciones del vendedor. |
| `POST /admin/sellers/{id}/availability-exceptions` | Crea una excepción con `start_at`, `end_at` y `reason`. |
| `DELETE /admin/sellers/{id}/availability-exceptions/{exceptionId}` | Elimina una excepción. |

Un vendedor gestiona su propio horario, un administrador el de los vendedores de su concesionario y un superadministrador cualquiera. Dos intervalos activos que se solapan en el mismo día responden 409.

## Concesionarios administrativos

`GET /admin/dealerships` devuelve una lista paginada y `GET /admin/dealerships/{id}` muestra un concesionario autorizado. Un administrador solo puede consultar el suyo. Un superadministrador también puede crear con `POST /admin/dealerships`, modificar con `PATCH /admin/dealerships/{id}` y eliminar lógicamente con `DELETE /admin/dealerships/{id}`. Los vendedores no tienen acceso a estas rutas.

## Vendedores administrativos

Las rutas `/admin/sellers` admiten `GET` y `POST`, y `/admin/sellers/{id}` admite `GET`, `PATCH` y `DELETE`. Los administradores solo gestionan vendedores de su concesionario y las cuentas seleccionadas deben tener rol de vendedor. La creación deriva el concesionario del administrador autenticado. Los superadministradores pueden seleccionar el concesionario. El usuario y el concesionario de un perfil existente no se pueden cambiar mediante estas rutas.

## Códigos de respuesta

| Código | Uso |
| --- | --- |
| `200`, `201` | Operación exitosa. |
| `401` | Sin credenciales válidas o cuenta desactivada. |
| `403` | Autenticado pero sin permiso sobre el recurso. |
| `404` | Recurso inexistente o fuera del alcance del usuario. |
| `409` | Conflicto con un registro existente, por ejemplo una restricción de unicidad violada por dos solicitudes simultáneas. |
| `422` | Validación fallida, con `errors` por campo. |
| `429` | Límite de frecuencia excedido. |

Las listas paginadas devuelven `data`, `links` y `meta` con `current_page`, `per_page`, `total` y `last_page`. Las respuestas individuales devuelven `data` y `message`.
