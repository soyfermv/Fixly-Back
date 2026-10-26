# Reportes comunitarios y ayuda a domicilio

Las solicitudes nuevas usan categoria=fraccionamiento o domicilio. Las anteriores conservan su categoría e historial.

## Flujo

- Fraccionamiento: tipo, descripción y foto opcional. Resolver no genera adeudo individual.
- Domicilio: título, tipo del catálogo de servicios, descripción, foto opcional y lote activo. Solo el autor y la administración pueden consultar su contenido.
- El formulario informa que existe una comisión adicional al pago del servicio. Antes de enviar muestra el importe y exige aceptación explícita. Cancelar no envía la solicitud.
- El servidor exige acepta_comision y comision_confirmada, consulta el importe vigente del catálogo y guarda comision_importe y comision_aceptada_at. Un cambio de tarifa devuelve 409 y requiere revisar y aceptar el nuevo importe.
- La administración puede marcar Resuelto directamente. Al resolver se genera una sola comisión con el importe aceptado, sin sumar el costo del servicio. Una comisión de cero no genera adeudo.
- Las solicitudes anteriores sin aceptación pueden resolverse sin generar una nueva comisión. Los cargos históricos permanecen intactos.

No se utiliza el flujo de presupuestos ni sus rutas. Las columnas históricas se conservan. Los campos de aceptación e importe guardado no pueden alterarse desde la actualización genérica.

## Despliegue

Aplicar las migraciones 2026_10_24_000005 y 2026_10_24_000006, y reiniciar workers. Las listas del administrador separan las categorías mediante pestañas y no repiten la categoría en cada fila.

## Pruebas

SolicitudesDomicilioTest verifica aceptación obligatoria, cambios de tarifa, importe congelado, resolución directa, cobro único, comisión cero, privacidad y ausencia de cargos comunitarios o retroactivos sin aceptación.

## Protección del flujo financiero

- Los conceptos automáticos de reportes no admiten edición, eliminación, asignación a lotes ni emisión manual. La misma regla se aplica en la API y las tareas recurrentes.
- Los cargos originados por reportes conservan sus importes y responsable; no se editan ni eliminan desde Finanzas. El pago sigue disponible por los canales existentes.
- Los reportes con comisión aceptada o cargo financiero conservan su historial. El borrado personal solo oculta el reporte en la cuenta del residente.
- Editar el último seguimiento sin cargo sincroniza el estado del reporte y genera la comisión al resolver. Los estados anteriores o con cargo se conservan; para cambiar el estado actual se agrega otro seguimiento. La comisión no se duplica.
- La tarea diaria no agrega recargos a las solicitudes de domicilio, aunque un concepto histórico tenga recargo configurado.

## Notificaciones de reportes

La migración 2026_10_24_000007 guarda el reporte y su categoría en las notificaciones nuevas. La campana y Web Push abren el listado del rol correspondiente con categoria y reporte en la URL. La pestaña se selecciona desde esos parámetros y el registro queda destacado, incluso cuando está en otra página del listado administrativo. Los enlaces no sustituyen los permisos del servidor. Las notificaciones históricas sin asociación permanecen genéricas; no se deduce la categoría por el título.
