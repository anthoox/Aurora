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
