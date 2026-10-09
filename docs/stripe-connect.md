# Cuenta Stripe del fraccionamiento

## Implementación de conexión

La sección Cuenta para recibir cuotas está dentro de Datos del fraccionamiento. Solo el administrador activo consulta o configura la cuenta de su propio fraccionamiento.

La cuenta utiliza Dashboard completo, procesamiento a cargo de la cuenta y pérdidas gestionadas por Stripe. Fixly no cobra una comisión adicional sobre las cuotas. El onboarding se realiza en Stripe; Fixly no almacena datos bancarios ni documentos de identidad.

La creación persiste una clave de idempotencia antes de llamar a Stripe. Ante una respuesta perdida se reintenta con esa misma clave. Después de 23 horas, una creación no resuelta requiere revisión para evitar cuentas duplicadas. Test y producción tienen registros separados.

Si Stripe repite el rechazo HTTP 400 que indica que Connect no estaba habilitado, el backend renueva la clave del intento bajo bloqueo y realiza un solo nuevo intento por solicitud. Las solicitudes concurrentes reutilizan la clave persistida. Solo se recupera ese rechazo específico con Idempotent-Replayed: true; las respuestas perdidas, errores 500 y otros rechazos conservan su clave. La cuenta debe seguir sin vincularse y el límite de 23 horas permanece vigente.

El regreso de onboarding vuelve a /fraccionamiento y consulta el estado real. Regresar no significa que Stripe haya terminado de verificar los datos.

## Configuración y validación pendientes

1. Habilitar Connect en la cuenta Stripe de Fixly correspondiente a STRIPE_SECRET. Comenzar en pruebas.
2. Revisar y aplicar la migración create_cuentas_stripe en el entorno autorizado; no ejecutar fresh, refresh ni seeders.
3. Configurar FRONTEND_URL con el origen del frontend, sin /api. En producción requiere HTTPS.
4. Crear un webhook para eventos de cuentas conectadas en /api/stripe-connect/webhook, incluyendo account.updated, payment_intent.succeeded, payment_intent.payment_failed y payment_intent.canceled, y guardar su secreto en STRIPE_CONNECT_WEBHOOK_SECRET.
5. Crear una cuenta de prueba desde Datos del fraccionamiento, completar onboarding y verificar capacidades de cobro y depósitos.
6. Comprobar reintento de enlaces, permisos, segregación entre fraccionamientos y eventos atrasados.

## Pagos directos de cuotas

Las cuotas nuevas se crean en la cuenta conectada del mismo fraccionamiento usando Stripe-Account. El backend consulta el estado actual de la cuenta y exige charges_enabled; no exige payouts_enabled para las pruebas acordadas. La cuenta asume el procesamiento y application_fee_amount se fija en cero. Si falta la conexión, el cobro se bloquea; no se redirige a Fixly.

Los cargos de origen reporte, con id_reporte o con el concepto histórico de comisión por gestión de reporte, permanecen en la cuenta de Fixly. Los planes conservan su servicio y credenciales de Stripe Billing. Los PaymentIntents anteriores a este cambio se recuperan en su contexto original de plataforma, sin moverlos entre cuentas.

Cada intento persiste en intentos_pago_stripe antes de enviar el POST a Stripe, bajo bloqueo del cargo. Guarda UUID, cuenta destino, entorno, importe en centavos, moneda y correo del recibo. Las solicitudes concurrentes y las respuestas perdidas reutilizan los mismos parámetros y clave de idempotencia. Sin respuesta identificable después de 23 horas, se exige revisión antes de volver a cobrar. Una tarjeta rechazada reutiliza el mismo intent; solo una cancelación confirmada habilita uno nuevo. El importe del intento abierto se conserva y se muestra en el formulario del residente.

El frontend recibe del backend la clave pública y la cuenta destino. Stripe.js mantiene una instancia por clave y cuenta y el formulario Elements se monta con el mismo contexto del PaymentIntent. Los errores de conexión durante la confirmación bloquean un nuevo envío hasta consultar el estado desde el servidor.

Los webhooks comprueban firma, entorno, cuenta, cargo, propietario, moneda e importe persistido. Consultan el estado actual de Stripe para evitar que un evento atrasado revierta un pago confirmado. La confirmación es idempotente y conserva las notificaciones de Fixly. Los pagos por otro medio se bloquean mientras exista un intento de tarjeta sin cancelar. No se agregan devoluciones ni se desactivan pagos por eventos externos de devolución.

## Migración y prueba local pendientes

La migración 2026_10_09_000003_create_intentos_pago_stripe.php crea una tabla nueva sin alterar cargos, pagos ni datos existentes. Debe aplicarse, con autorización, antes de usar el flujo actualizado de tarjetas o registrar pagos manuales. No se ejecutó sobre la base de datos de la aplicación durante la implementación.

1. Revisar php artisan migrate:status y aplicar la migración nueva en el entorno de pruebas autorizado.
2. Configurar STRIPE_KEY y STRIPE_SECRET de la misma plataforma y entorno. Mantener las credenciales de Billing que correspondan a los planes existentes.
3. Configurar el webhook de plataforma /api/pagos/stripe/webhook para los tres eventos payment_intent indicados, con STRIPE_WEBHOOK_SECRET. Conservar el webhook de suscripciones y su secreto de Billing.
4. En localhost, un listener puede reenviar ambos contextos:

```powershell
stripe listen --events account.updated,payment_intent.succeeded,payment_intent.payment_failed,payment_intent.canceled --forward-to http://localhost:8000/api/pagos/stripe/webhook --forward-connect-to http://localhost:8000/api/stripe-connect/webhook
```

Guardar el secreto whsec del listener en STRIPE_WEBHOOK_SECRET y STRIPE_CONNECT_WEBHOOK_SECRET, y ejecutar php artisan config:clear dentro del backend. En destinos del Dashboard, cada webhook utiliza su propio secreto.

5. Con un cargo existente autorizado, pagar una cuota usando una tarjeta de pruebas y comprobar el PaymentIntent en la cuenta conectada, un único Pago en Fixly y el cargo pagado.
6. Probar rechazo de tarjeta, consulta tras pérdida de respuesta, repetición y retraso de webhooks, y aislamiento entre dos fraccionamientos.
7. Pagar una comisión de reporte y comprobar que aparece en la cuenta de Fixly. Verificar también que las suscripciones mantienen su flujo original.
8. Antes de producción, validar HTTPS, depósitos habilitados y entregas reales de webhooks. Las pruebas con HTTP simulado no sustituyen esa validación.

Referencias: https://docs.stripe.com/connect/migrate-to-controller-properties y https://docs.stripe.com/connect/direct-charges.
