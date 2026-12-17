# Núcleo comercial: especificación de la siguiente etapa

## Decisiones aprobadas

Aurora se distribuirá como instalaciones independientes por empresa, sin
multitenancy. Los servicios conservarán precio fijo por reserva o precio por
participante, manteniendo precios específicos por origen. Las tarifas por tramos
existentes se trasladarán al módulo comercial y se aplicarán manualmente.

El recurso unificado se denominará **Tarifas y promociones**. Admitirá precios
especiales por participante o por reserva, descuentos porcentuales y descuentos
fijos. Las condiciones podrán limitar participantes, servicios, orígenes, fechas
de contratación y fechas de realización. La fecha de contratación será
`Booking.created_at`.

Las reglas compatibles se detectarán automáticamente, pero su aplicación será
manual. Administradores, gestores y operadores podrán aplicar reglas compatibles
según sus permisos operativos. Configurar reglas, descuentos manuales, precios
personalizados y excepciones comerciales queda reservado a administradores y
gestores.

Los porcentajes acumulables se aplicarán sucesivamente y solo podrá aplicarse una
tarifa sustitutiva del precio ordinario. Los descuentos manuales podrán combinarse
con promociones si todas las reglas son acumulables y existe autorización. El
precio personalizado será un importe final incompatible con promociones, tarifas
especiales o descuentos. Una tarifa especial superior al precio ordinario podrá
aplicarse con advertencia explícita.

Las reglas nuevas se crearán deshabilitadas por defecto, usarán eliminación
lógica y conservarán su historial. Las reservas externas utilizarán inicialmente
el precio ordinario. Si una regla deja de ser compatible al editar una reserva,
se advertirá y podrá conservarse el importe acordado mediante autorización y
motivo registrado. Los importes históricos y sus condiciones originales
permanecerán intactos. El servidor calculará y validará siempre.

## Propuesta técnica

El módulo tendrá reglas con estado activo, borrado lógico, prioridad y vigencia.
Sus condiciones relacionarán servicios, orígenes, participantes, `created_at` y
fechas de realización. Las acciones describirán una tarifa sustitutiva o un
descuento, con tipo, valor y acumulabilidad.

El orden determinista será: precio ordinario servicio/origen; como máximo una
tarifa sustitutiva; descuentos acumulables en orden estable. El precio
personalizado detiene la evaluación promocional. El resultado se conservará en
una nueva instantánea económica, sin modificar instantáneas anteriores.

Los tramos existentes se conservarán y se trasladarán como reglas equivalentes,
inicialmente deshabilitadas, previa verificación de su significado. No se
eliminarán columnas ni históricos.

## Plan de implementación

1. Fundamentos: entidades, estados, borrado lógico, permisos y relaciones.
2. Motor: compatibilidad, orden determinista y cálculo monetario.
3. Filament: recurso Tarifas y promociones y simulador de solo lectura.
4. Reservas: aplicación manual, snapshots y trazabilidad.
5. Transición revisable de tramos existentes.
6. Validación de reglas, permisos, concurrencia, histórico y regresiones.

## Pendientes técnicos

Quedan por concretar el esquema exacto de condiciones, la interfaz para resolver
conflictos compatibles, el formato de advertencias, la auditoría detallada y el
procedimiento para habilitar reglas migradas. Este documento no decide esos
detalles funcionales.
