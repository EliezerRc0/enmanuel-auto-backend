# Esquema de base de datos

PostgreSQL es la base de referencia. Los identificadores principales son UUID, salvo los catálogos `roles`, `brands`, `vehicle_models`, `vehicle_trims` y `vehicle_features`, que usan enteros. Los importes usan `DECIMAL(12,2)` y la aplicación configura la conexión en UTC. El diagrama de relaciones está en [erd.mmd](erd.mmd).

| Tabla | Datos principales y relaciones |
| --- | --- |
| `roles` | Nombre único, descripción y fechas. |
| `users` | Rol, concesionario opcional para ámbito administrativo, nombres, correo único, contraseña, teléfono, actividad, verificación y borrado lógico. `legacy_id` conserva la correspondencia de IDs anteriores. |
| `dealerships` | Nombre, dirección, ciudad, estado, código postal, teléfono, zona horaria y actividad. Usa borrado lógico. |
| `sellers` | Usuario único, concesionario, nombre público, biografía, imagen, WhatsApp, Instagram, slug único y actividad. Usa borrado lógico. |
| `brands` | Nombre único, logo y actividad. |
| `vehicle_models` | Marca, nombre y actividad. El nombre es único por marca. |
| `vehicle_trims` | Modelo y nombre. El nombre es único por modelo. |
| `vehicles` | Vendedor, concesionario, modelo, versión opcional, VIN, stock, año, precio, MSRP, moneda, millaje, condición, carrocería, colores, transmisión, combustible, tracción, motor, puertas, asientos, descripción, estado, slug, publicación y fechas. Usa borrado lógico. |
| `vehicle_images` | Vehículo, URL, clave de almacenamiento, texto alternativo, indicador principal y orden. |
| `vehicle_features` | Nombre, categoría e icono. |
| `vehicle_feature_mappings` | Vehículo y característica, con clave primaria compuesta. |
| `vehicle_price_history` | Vehículo, precio anterior y nuevo, usuario, motivo y fecha. |
| `customers` | Nombres, correo, teléfono, idioma y contacto preferidos, consentimiento, fecha y borrado lógico. |
| `leads` | Cliente, vendedor, vehículo opcional, fuente, estado, mensaje, presupuesto, financiación, intercambio, notas y fechas de seguimiento. Usa borrado lógico. |
| `appointments` | Cliente, vendedor, vehículo y lead opcionales, concesionario, tipo, inicio, fin, estado, notas, cancelación, confirmación y referencia externa. |
| `seller_availability` | Vendedor, día ISO, horas de inicio y fin, duración del turno y actividad. |
| `seller_availability_exceptions` | Vendedor, inicio, fin y motivo del bloqueo. |
| `appointment_status_history` | Cita, estado anterior y nuevo, usuario opcional, notas y fecha. |
| `sales` | Vehículo único, cliente, vendedor, lead opcional, precio, ganancias, comisión, bono, pago, estado de comisión, fecha y notas. |

Las migraciones también crean las tablas internas de Laravel para sesiones, recuperación de contraseña, caché, colas y tokens de Sanctum. Las claves foráneas comerciales usan `RESTRICT`. La tabla pivote usa `CASCADE` porque sus filas carecen de identidad comercial independiente.

PostgreSQL comprueba VIN, valores de dominio, intervalos y montos donde corresponde. Las claves compuestas vinculan vendedor y concesionario, versión y modelo, vehículo y vendedor, y lead con cliente y vendedor. El índice parcial de `vehicle_images` admite como máximo una imagen principal. Las exclusiones GiST impiden solapamientos de disponibilidad y de citas que bloquean el horario, con intervalos `[inicio, fin)`. Bloquean el horario las citas en estado `pending`, `confirmed` y `rescheduled`.

Las restricciones de exclusión y algunas comprobaciones son específicas de PostgreSQL. Las pruebas SQLite no sustituyen las pruebas de integración con PostgreSQL. Las reglas transaccionales, autorización y privacidad de la API se completan en las fases de cada módulo.
