# Integridad de pagos y aislamiento — revisión del 24 de octubre de 2026

## Siete fallos corregidos

1. **Historial financiero:** las cuentas y lotes con cargos, pagos o comisiones aceptadas no se eliminan. La API informa que deben desactivarse y los formularios ofrecen esa opción. Las claves foráneas de MySQL impiden borrar cuentas/lotes que sostienen cargos y pagos. La validación ocurre antes de eliminar fotos o registrar una eliminación en bitácora.
2. **Destinatario de cargos:** solo se emiten cargos manuales a residentes activos con asignación activa al lote elegido y dentro del mismo fraccionamiento. Se revalida al cambiar usuario o lote. La pantalla ofrece únicamente esos residentes; conserva el destinatario histórico al editar un cargo anterior sin cambiar su identidad.
3. **Lotes de reportes:** editar un reporte valida que el lote pertenezca al fraccionamiento autenticado. El tipo de servicio también debe estar disponible en ese ámbito.
4. **Tarifas:** los tipos existentes sin fraccionamiento son el catálogo base de Fixly, consultable pero inmutable para administradores locales. Los nuevos servicios pertenecen al fraccionamiento del administrador autenticado y otros fraccionamientos no pueden consultarlos, usarlos, editarlos ni desactivarlos. Desactivar un tipo conserva sus referencias históricas.
5. **Recargos:** se guarda la última fecha aplicada y cada cargo se procesa con el mismo bloqueo utilizado al pagar. Repetir la tarea el mismo día no suma otro recargo. Se recuperan días pendientes; el recargo base cubre el primer día vencido y no se cobran días anteriores al vencimiento. Las solicitudes de domicilio, cargos pagados, cancelados o inactivos quedan excluidos.
6. **Nombre del pagador:** tanto el pago manual como la confirmación de Stripe toman al titular del cargo/pago, en lugar de la primera persona asociada al lote.
7. **Calendario:** el día 31 se ajusta al último día del mes, incluidos años bisiestos. Un registro de avance permite recuperar ejecuciones perdidas entre meses. Los ciclos tienen una clave única por lote/concepto/período; repetir el proceso no duplica cuotas. Se respeta la fecha de asignación y no se generan cargos anteriores a ella. La activación no crea cargos históricos automáticamente.

## Hallazgos adicionales de la segunda revisión

- Las consultas de lotes y asignaciones ahora se limitan a los datos de la cuenta residente. Los reportes privados de domicilio no se exponen mediante el detalle del lote.
- El saldo de un lote usa importes vigentes con recargos y pagos confirmados, excluye cargos cancelados y evita saldos negativos o divisiones entre cero. Se corrigieron columnas inexistentes en el detalle de cargos de un lote.
- Los conceptos financieros administrativos dejaron de ser consultables por cuentas residentes; los residentes conservan los detalles de sus propios cargos/pagos.
- Una consulta atrasada o la tarea de vencimientos no puede reabrir un cargo ya pagado. Un cargo que vence hoy permanece pagable durante el día completo.
- Las tarifas negativas y los importes con fracciones de centavo se rechazan.
- Se rechazan asignaciones de usuarios ajenos al fraccionamiento y se coordinan cambios de propietario mediante bloqueo del lote.
- Desactivar una cuenta revoca sus tokens y bloquea nuevos inicios de sesión. Al cambiar la cuenta en otra pestaña, la interfaz se recarga para no combinar un nombre anterior con un token nuevo.

## Despliegue y validación

La migración `2026_10_24_000008_protect_billing_and_scope_catalog.php` fue aplicada en Docker local. Conserva los importes existentes, protege sus referencias e inicia los controles de calendario/recargos. Los workers fueron reiniciados. No se hicieron cobros reales ni se ejecutó manualmente la generación de cargos sobre datos del usuario.

Las pruebas de regresión están en `tests/Feature/BillingIsolationRegressionTest.php`; se añadió cobertura del nombre del pagador en `StripePagoConnectTest.php`. La suite incluye autorizaciones, Stripe/Connect, webhooks repetidos, importes manipulados, comisiones aceptadas, solicitudes, avisos, recordatorios y limpieza personal de notificaciones. El frontend se verifica con ESLint, compilación de producción y una comprobación aislada del cambio de sesión entre pestañas.

La consulta de integridad sobre la base local no encontró cargos/pagos cruzados entre cuentas o fraccionamientos, pagos activos duplicados ni propietarios activos duplicados por lote. Estas comprobaciones no equivalen a una compra real con tarjeta ni a una prueba de carga en producción.
