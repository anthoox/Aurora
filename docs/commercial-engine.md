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

## Bloque 2: motor

`CommercialRuleEligibilityService` devuelve reglas habilitadas y compatibles sin
persistir ni aplicar cambios. Comprueba alcance, participantes y los intervalos
independientes de contratación y realización. `CommercialRuleCalculator` calcula
en memoria el precio ordinario, una tarifa sustitutiva y descuentos en orden de
prioridad e identificador, devolviendo reglas, importes intermedios, advertencias
y total final. No integra todavía reservas, snapshots ni Filament.

Quedan por concretar el esquema exacto de condiciones, la interfaz para resolver
conflictos compatibles, el formato de advertencias, la auditoría detallada y el
procedimiento para habilitar reglas migradas. Este documento no decide esos
detalles funcionales.

## Validación del bloque 2

El motor valida todas las reglas seleccionadas mediante CommercialRuleEligibilityService
antes de calcular. La aplicación es determinista: tarifa sustitutiva, promociones
ordenadas por prioridad e identificador y, finalmente, descuento manual autorizado.
Los importes se manejan en céntimos enteros con redondeo half-up; un precio no
configurado no se convierte en cero. El cálculo no persiste datos ni aplica los
tramos históricos de ServicePricingTier.

Resultados en MySQL aislado:

- CommercialRuleFoundationTest: 8 tests, 22 assertions.
- CommercialRuleEligibilityTest: 5 tests, 15 assertions.
- CommercialRuleCalculatorTest: 8 tests, 18 assertions.
- BookingPriceCalculatorTest: 10 tests, 18 assertions.
- BookingEconomicSnapshotTest: 10 tests, 25 assertions.

La validación funcional del recurso Filament se completó con 5 tests y 21
assertions. También se confirmó CommercialRuleFoundationTest con 8 tests y 22
assertions. Se corrigió la inyección del parámetro query en la consulta de la
tabla, que provocaba un error de renderizado en Filament.

## Recurso Filament Tarifas y promociones

Disponible en /admin/commercial-rules, dentro de Gestión comercial. Incluye
listado, consulta, creación, edición, eliminación lógica y restauración. La
configuración está protegida por CommercialRulePolicy: administradores y
gestores pueden modificar; operadores solo consultar. Las asociaciones
específicas de servicios y orígenes se muestran separadas de los alcances
universales y las reglas nuevas aparecen deshabilitadas por defecto.
La consulta individual de cada regla utiliza un Infolist nativo de Filament 4 y
es exclusivamente de lectura. Tras incorporar permisos comerciales nuevos,
debe ejecutarse de forma controlada RolesSeeder y limpiarse la caché de
permisos para que los roles existentes reciban la matriz actualizada.
## Plantillas comerciales

El catálogo en memoria CommercialRuleTemplates ofrece seis configuraciones
iniciales: descuento porcentual, descuento fijo por reserva, descuento fijo por
participante, tarifa especial para grupos, precio especial por participante y
promoción de temporada. Se precargan en el formulario existente mediante el
parámetro de plantilla, permanecen deshabilitadas y no acumulables, y no crean
registros hasta guardar explícitamente. Para añadir una plantilla futura se
incorpora una entrada al catálogo, sin migración ni modelo nuevo.
## Simulador comercial

El formulario de Tarifas y promociones incluye una sección plegable de
simulación. Sus campos son no persistibles y utilizan el estado actual del
formulario para invocar CommercialRuleSimulationService. La simulación puede
usar reglas no guardadas o deshabilitadas únicamente en este contexto; las
operaciones reales continúan exigiendo elegibilidad y habilitación.
## Correcciones técnicas finales

El cálculo real exige reglas persistidas, habilitadas y no eliminadas. La
simulación usa exclusivamente calculateDraft(), permite asociaciones hipotéticas
del formulario y no persiste cambios. Los argumentos canónicos de servicio,
origen y participantes no pueden ser sobrescritos por el contexto.

Los importes y porcentajes admiten como máximo dos decimales significativos;
los ceros de relleno del casteo decimal son válidos y las precisiones superiores
se rechazan. El cálculo conserva céntimos enteros y redondeo half-up.

Regresiones finales: 52 tests y 140 assertions, sin fallos, en MySQL aislado.
El siguiente objetivo es el bloque 4.1, integración comercial con reservas.
