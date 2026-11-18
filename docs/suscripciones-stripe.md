# Suscripciones mensuales de Fixly

La empresa cobra a cada fraccionamiento mediante Stripe Checkout y Stripe Billing.
Estos cobros se guardan en `suscripciones`, `pagos_suscripcion` e `historial_suscripciones`;
no se registran como cargos o pagos de residentes.

## Configuración local

1. Usar la cuenta Stripe de Fixly, inicialmente en modo de pruebas. Configurar en el `.env` del backend:

   ```env
   STRIPE_BILLING_SECRET=sk_test_...
   STRIPE_BILLING_WEBHOOK_SECRET=whsec_...
   FRONTEND_URL=http://localhost:5173
   ```

   Estas variables son independientes de `STRIPE_SECRET` y `STRIPE_WEBHOOK_SECRET`, utilizadas
   por los pagos de residentes. Se puede usar la misma cuenta en pruebas, pero cada destino
   de webhook debe llevar el secreto que le corresponde. Checkout alojado no necesita una
   clave pública adicional en React. Nunca colocar claves secretas en variables `VITE_`.

2. Aplicar la migración y limpiar la configuración:

   ```powershell
   docker exec -it fixly-backend php artisan migrate
   docker exec -it fixly-backend php artisan config:clear
   docker exec -it fixly-backend php artisan route:clear
   ```

3. Con Stripe CLI autenticado en la cuenta de Fixly:

   ```powershell
   stripe listen --events checkout.session.completed,customer.subscription.created,customer.subscription.updated,customer.subscription.deleted,customer.subscription.pending_update_applied,customer.subscription.pending_update_expired,invoice.paid,invoice.payment_failed,invoice.payment_action_required --forward-to http://localhost:8000/api/suscripcion/webhook
   ```

   Copiar el secreto mostrado por este proceso a `STRIPE_BILLING_WEBHOOK_SECRET` y ejecutar
   nuevamente `config:clear`. Mantener el proceso abierto durante las pruebas.

4. Verificar los precios y beneficios de la tabla `planes`. Ese catálogo es la fuente del
   precio mostrado y cobrado. No volver a ejecutar los seeders sobre datos existentes.
   No se añaden impuestos ni descuentos al importe: el monto del catálogo es el total cobrado.
   La determinación fiscal y la emisión de CFDI no están incluidas en esta integración.

## Flujo

- Solo administradores activos pueden consultar y contratar suscripciones.
- `POST /api/suscripcion/checkout` recibe únicamente `id_plan`; monto, moneda MXN y periodo
  mensual se definen en el servidor. Stripe crea un precio recurrente con el importe del catálogo.
- Se guarda una contratación pendiente antes de abrir Checkout. Los reintentos reutilizan la
  misma sesión; las respuestas de red perdidas se recuperan buscando la clave del intento.
- Un checkout abierto dura 24 horas. Volver con la URL de éxito no activa el plan.
- El webhook firmado consulta la suscripción actual en Stripe y valida cliente, plan, importe
  y periodo. Una factura pagada habilita o extiende el acceso. Las facturas se deduplican por ID.
- `GET /api/suscripcion` devuelve estado, plan vigente e historial reciente del fraccionamiento.
- `POST /api/suscripcion/reconciliar` recupera la confirmación consultando la sesión guardada
  en Stripe. Se ejecuta al volver de Checkout y al pulsar **Actualizar estado**. Valida la
  propiedad de la sesión y la factura pagada; no crea sesiones ni genera nuevos cobros.
  El webhook sigue siendo necesario para actualizar las renovaciones sin abrir la aplicación.
- `POST /api/suscripcion/portal` abre un portal creado con actualización de tarjeta, recibos
  y cancelación al terminar el periodo. Se deshabilitan cambios de precio, cantidad y plan.
- Al vencer el periodo pagado se devuelve el plan gratis, incluso si llega tarde un webhook.
  No se borran lotes ni usuarios existentes. Los límites de cada módulo siguen dependiendo
  de su aplicación mediante `PlanService`/`plan.feature`; esta integración no añade los
  controles de límites que faltaban previamente en otros módulos.
- Las mejoras a planes de mayor precio se confirman desde **Mejorar plan**, con cobro proporcional inmediato.
  Para bajar de plan, cancelar la renovación y esperar al fin del periodo. No se implementan
  descuentos ni reembolsos.

## Registro de cancelaciones

La sincronización de Stripe (webhook o reconciliación) guarda las solicitudes en
`cancelaciones`, dentro de la misma transacción que actualiza la suscripción. Conserva
la fecha de solicitud de Stripe (`canceled_at`), la fecha efectiva y el motivo; los
reintentos se deduplican por suscripción y fecha de solicitud bajo el bloqueo del
fraccionamiento. Si se reactiva y se vuelve a cancelar, se conserva cada solicitud.
El registro es histórico: una reactivación no lo elimina ni significa que siga pendiente.
Se reconocen tanto `cancel_at_period_end = true` (modo clásico) como una fecha
`cancel_at` con `cancel_at_period_end = false` (portal en modo flexible). En ambos
casos se guarda la solicitud y se desactiva la renovación en Fixly.

El portal solicita un motivo. Se convierte a las categorías de Fixly y se conservan
los detalles originales de Stripe en `detalle` como JSON; si no hay motivo, se usa
`otro`. `cancelado_por` queda nulo porque Stripe no identifica al usuario de Fixly
que realizó la acción. No se atribuye al usuario que consulta o reconcilia el estado.
El acceso continúa hasta el fin del periodo pagado. No se requieren nuevas migraciones.
Las cancelaciones anteriores se registran al volver a sincronizar su suscripción;
no se ejecuta una recuperación masiva ni se reconstruyen solicitudes ya revertidas.

## Mejorar un plan de pago

Aplicar la nueva migración de `mejoras_suscripcion` con `php artisan migrate`; no usar
`migrate:refresh` ni ejecutar seeders. La tabla conserva la cotización autorizada, su
factura y la clave de reintento. Mantener también los eventos de actualización pendiente
en el webhook indicados arriba.

1. Elegir un plan superior y pulsar **Consultar importe de la mejora**. El servidor consulta
   Stripe y muestra el crédito del periodo no utilizado, el costo del nuevo plan por ese
   tiempo y el total a cobrar. Cotizar no cobra; puede crear un precio recurrente en Stripe.
2. La cotización dura hasta diez minutos (menos si está próxima la renovación). Confirmar
   autoriza el importe mostrado con la tarjeta guardada y la nueva mensualidad.
3. Se actualiza la misma suscripción con `always_invoice`, `pending_if_incomplete` y
   la misma fecha de prorrateo utilizada en la cotización. Se conserva la fecha de renovación.
4. Si el banco rechaza el cobro o solicita autenticación, se mantiene el plan anterior.
   **Completar pago en Stripe** abre la factura alojada. Después, volver y pulsar
   **Actualizar estado**; el webhook también puede confirmar el cambio.
5. Solo una factura pagada, validada contra la cotización y la suscripción actual,
   activa el plan superior. El pago proporcional se registra una vez en el historial.
   La próxima renovación cobra la mensualidad completa del nuevo plan.

Las rutas administrativas son `POST /api/suscripcion/mejora/cotizar` (`id_plan`) y
`POST /api/suscripcion/mejora/confirmar` (`clave`). El navegador no define el monto.
Los reintentos reutilizan la autorización y la clave de idempotencia; si se pierde una
respuesta, primero se consulta Stripe. Tras 23 horas o al llegar la renovación, una
operación cuyo envío no pudo resolverse requiere revisión antes de volver a cobrar.
No borrar intentos pendientes para forzar un nuevo cobro.

Esta versión admite una suscripción mensual MXN, con un solo concepto, al corriente,
sin cancelación, impuestos, descuentos, saldos a favor ni otros cambios pendientes.
No admite mejoras con total cero. Los metadatos originales de Checkout se conservan;
el contrato vigente se obtiene de las mejoras pagadas, no del plan original del Checkout.

Las pruebas automatizadas simulan Stripe: cubren permisos, cotización, vencimiento,
reintentos, respuestas perdidas, pago pendiente, webhooks repetidos y renovación.
Antes de producción, probar en Stripe de pruebas una mejora exitosa, una tarjeta
rechazada y una autenticación bancaria. Comprobar el importe, que el ID de suscripción
y la fecha de renovación no cambien, y que no existan facturas o registros duplicados.
Validar también el flujo visual y la concurrencia con MySQL.

## Producción

Registrar `https://<dominio-api>/api/suscripcion/webhook` en la cuenta Stripe de Fixly con los
eventos anteriores y versión `2026-08-26.dahlia`, igual a la usada por el cliente instalado.
Configurar `FRONTEND_URL` con el dominio real y usar las credenciales del mismo entorno.
No reutilizar el secreto del listener local en producción. Habilitar los avisos de cobros
fallidos y la recuperación de pagos en Stripe según la política comercial de Fixly.

Los planes de pago que antes se asignaban manualmente, sin `plan_expires_at`, ahora se
consideran no pagados y usan el plan gratis. Revisar esos registros antes de desplegar.

## Verificación

Si Stripe cobró pero el plan no cambió, abrir `/pago-suscripcion` como administrador y pulsar
**Actualizar estado**, sin repetir el pago. Si la ruta devuelve 404, ejecutar `php artisan
route:clear` dentro del contenedor del backend. Si falla la consulta, revisar el mensaje
de respuesta y `storage/logs/laravel.log`.

Si no aparecen eventos en Stripe CLI, comprobar que el listener está abierto y pertenece
a la misma cuenta y entorno de pruebas que `STRIPE_BILLING_SECRET`. Su destino debe ser
`/api/suscripcion/webhook`, y su secreto debe estar en `STRIPE_BILLING_WEBHOOK_SECRET`.
Reiniciar la escucha no recupera por sí solo el cobro anterior; usar **Actualizar estado**.

```powershell
docker exec -it fixly-backend php artisan test
docker exec -it fixly-frontend npm run build
```

Realizar además una contratación con tarjeta de prueba desde el panel de administrador:
comprobar la confirmación del webhook, la renovación, el rechazo de una tarjeta y la
cancelación al final del periodo. Las pruebas automatizadas usan SQLite y una pasarela
simulada; no sustituyen esta comprobación con Stripe ni la concurrencia en MySQL.

Referencias: [Checkout](https://docs.stripe.com/api/checkout/sessions/create),
[webhooks de suscripciones](https://docs.stripe.com/billing/subscriptions/webhooks),
[configuración del portal](https://docs.stripe.com/api/customer_portal/configurations/create).
