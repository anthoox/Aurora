# Módulo económico

La configuración general vive en `services.price` y `services.pricing_mode`.
Una fila de `service_source` puede sobrescribir ambos valores para un origen
concreto. Si un campo del origen es `NULL`, se hereda el valor general; no se
mezclan tramos de una configuración con otra.

Los tramos se almacenan en `service_pricing_tiers`. Los generales tienen
`source_id = NULL` y los específicos de origen tienen `source_id` informado.
El origen específico prevalece. Los límites son inclusivos y no pueden
solaparse dentro de la misma configuración.

Los servicios existentes reciben `fixed_booking` al aplicar la migración para
conservar el significado conservador del precio histórico: no se interpreta
automáticamente como precio por participante. Debe revisarse cada catálogo
antes de cambiar su modalidad.

`BookingPriceCalculator` devuelve precio base, modalidad, tramo e importe
total. Convierte los decimales a céntimos enteros antes de multiplicar o
aplicar descuentos; el resultado se formatea con dos decimales. El simulador
del formulario solo lee la configuración y nunca crea reservas ni persiste el
resultado.

La migración debe probarse primero en el esquema MySQL aislado. No se ha
ejecutado sobre la base de desarrollo habitual.

La primera fase está implementada y validada en los formularios de creación y
edición de servicios y en la edición de orígenes. La integración con el precio
final de Booking, promociones, descuentos manuales, pagos y facturación queda
pendiente para fases posteriores.

La fase 2.1 consolida `calculate()` y `calculateDraft()` sobre `calculateValues()`.
Ambos caminos validan la misma modalidad, rangos, tipos e importes. Los valores
negativos no se aceptan como configuración monetaria; el redondeo de descuentos
se realiza al céntimo más próximo con mitades hacia arriba. Cuando existe una
modalidad por tramos específica del origen, solo se consultan sus tramos; no se
mezclan con los tramos generales.
## Integración económica de reservas

Cada reserva puede conservar varias instantáneas económicas, pero solo una está
vigente. Las modificaciones usan bloqueo de la reserva y una transacción. El
recálculo explícito obtiene el catálogo en memoria y persiste como máximo una
instantánea definitiva, sin resultados intermedios.

`current_booking_key` es `NULL` en históricos y contiene el `booking_id` de la
instantánea vigente. Su índice único impide dos vigentes para la misma reserva y
permite conservar múltiples históricos. La FK de `booking_id` y su cascada se
mantienen. La consistencia se garantiza en el servicio transaccional; no se usa
una columna generada por compatibilidad entre MySQL y MariaDB.

El permiso `bookings.manage-economics` se concede a administradores y gestores.
Los operadores pueden calcular automáticamente, pero no modificar precios,
descuentos ni ejecutar recálculos manuales. Las reservas antiguas sin instantánea
siguen mostrando "Sin calcular" y no se rellenan automáticamente.
### Correcciones finales de creación y edición

Los campos `economic_*` se mantienen fuera del payload operativo y se envían
separadamente al servicio económico. Al editar, los valores se hidratan desde
la instantánea vigente y cualquier cambio reactivo marca la modificación
económica. La actualización se ejecuta dentro de la misma transacción de la
reserva y conserva la instantánea anterior como histórico.

La creación inicial conserva únicamente la instantánea económica definitiva;
los resultados intermedios de catálogo no se consideran histórico. Los servicios
sin precio configurado quedan sin instantánea y se muestran como «Sin calcular».
Un precio de catálogo de cero euros sí genera una instantánea válida.
## Cierre de la fase

La integración económica de reservas queda validada: `BookingEconomicCreationTest`
(5 tests, 12 assertions), `BookingEconomicSnapshotTest` (10 tests, 25 assertions)
y `ManualBookingSafetyTest` (34 tests, 186 assertions) finalizaron correctamente.
Total: 49 tests y 223 assertions, sin fallos. La siguiente etapa es el núcleo
comercial documentado en `docs/commercial-engine.md`; todavía no está implementado.
