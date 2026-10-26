# Recordatorios: operación con múltiples workers

## Flujo

El programador consulta fechas pendientes mediante un índice compuesto,
en lotes de 200 y hasta 5,000 por ejecución. Bloquea cada estado personal
y guarda juntos: notificación de campana, entrega en `reminder_deliveries`
y consumo de la fecha. Esta transacción no contacta al broker ni al proveedor.

Después despacha la bandeja de salida persistente a una cola dedicada.
Si el broker está caído, el registro permanece para el siguiente intento.
Cada worker reclama una entrega con ticket y lease exclusivos, revalida
cuenta, pertenencia, vigencia y estado, y envía fuera de las transacciones.
Se guardan las confirmaciones por dispositivo como hashes de endpoint.

Los bloqueos, tickets y restricciones únicas protegen la integridad aunque
haya varios schedulers. `withoutOverlapping` reduce trabajo repetido pero
no es la única protección. Usar MySQL/PostgreSQL compartido en producción;
SQLite en memoria solo se utiliza para las pruebas automatizadas.

## Garantías y límites

- Una sola campana por ocurrencia, incluso al reejecutar el scheduler.
- Cancelar, archivar o reprogramar invalida trabajos anteriores pendientes.
- Revalidación antes de enviar: no recordar avisos finalizados, cargos
  liquidados/cancelados, cuentas inactivas ni contenido fuera de la comunidad.
- Recuperación de worker interrumpido o mensaje perdido al vencer un lease
  de 300 segundos.
- Hasta 8 intentos, con esperas de 1, 2, 5, 10, 30, 60 y 120 minutos,
  más hasta 15 segundos de dispersión. Después queda en estado `failed`.
- Se comprueban los reportes del proveedor: respuestas de error también
  reintentan aunque el SDK no haya lanzado una excepción. El canal elimina
  suscripciones expiradas. Los dispositivos ya confirmados no se reenvían.
- Los payloads push se acortan; el contenido completo queda en la campana.

WebPush tiene semántica de **al menos una vez**, con mitigación de duplicados.
Una caída después de la aceptación del proveedor y antes de guardar el
resultado puede ocasionar reenvío. Se conserva el mismo `tag` y `topic` por
ocurrencia y el service worker respeta ese tag. No se promete entrega
exactamente una vez ni lectura por el usuario. Un envío ya iniciado o
aceptado no puede retirarse después de una cancelación.

Recordatorios atrasados más de 24 horas se descartan para evitar mensajes
obsoletos después de una interrupción prolongada. Valores en `config/reminders.php`.

## Despliegue

1. Ejecutar `php artisan migrate --force` para aplicar las nuevas migraciones
   antes de iniciar este código.
2. Configurar un broker persistente compartido. Redis administrado con
   persistencia y política de memoria apropiadas, o SQS, permiten separar
   la carga de cola de la base principal. `database` también funciona.
   El comando rechaza conexiones `sync`, `null` y otras no admitidas.
3. Mantener `php artisan schedule:run` cada minuto desde cron. En desarrollo
   se puede usar `php artisan schedule:work`.
4. Ejecutar workers supervisados dedicados a la cola de recordatorios y
   conservar los workers existentes para las otras notificaciones.

Variables de ejemplo, sin cambiar credenciales ni la conexión actual:

```dotenv
REMINDERS_QUEUE_CONNECTION=redis
REMINDERS_QUEUE=reminders
REMINDERS_MAX_PER_RUN=5000
REDIS_QUEUE_RETRY_AFTER=90
```

Worker dedicado:

```sh
php artisan queue:work redis --queue=reminders --sleep=1 --tries=1 --timeout=60 --max-time=3600
```

El timeout del job es 60 segundos. Configurar `retry_after` o visibility timeout
del broker por encima de 60 (90 en el ejemplo), y por debajo del lease de 300.
El canal WebPush limita las peticiones HTTP a 30 segundos. Usar Supervisor,
systemd o el supervisor del hosting para reiniciar workers. Permitir al menos
90 segundos de cierre antes de matar procesos. Después de desplegar, ejecutar
`php artisan queue:restart`; usar caché compartida para coordinar reinicios
entre nodos.

Empezar con los workers que soporte la infraestructura y ajustar según atraso.
No se atribuye una capacidad de usuarios sin medir: realizar carga en staging
con la misma base/broker, recordatorios concentrados a una misma hora y
latencias/fallos de proveedor simulados. Estas pruebas funcionales no sustituyen
una prueba de concurrencia real sobre PostgreSQL/MySQL.

## Supervisión y recuperación

`php artisan residentes:recordatorios-estado` imprime JSON con:

- `overdue`: fechas pendientes con más de 5 minutos de atraso.
- `delivery_backlog`: entregas activas con más de 5 minutos de atraso.
- `failed`: entregas con intentos agotados.
- `expired_leases`: leases de procesamiento vencidos.

Devuelve error si hay incidencias y registra `reminders.health_degraded`.
El scheduler ejecuta el control cada 5 minutos. Configurar el sistema externo
de monitoreo para alertar por ese evento/código y por ausencia del cron o de
workers. Los logs por sí solos no envían alertas. Si el scheduler se detiene,
su propio control también se detiene: el chequeo externo debe ser independiente.

Se registran categorías de fallo e IDs, sin endpoints, credenciales ni contenido
de las notificaciones. Después de corregir la causa de una entrega fallida:

```sh
php artisan residentes:recordatorios-reintentar ID
```

Conserva confirmaciones por dispositivo y no duplica campana. Revalida vigencia
y antigüedad al ejecutar. No recuperar únicamente con `queue:retry`: los tickets
antiguos pierden vigencia.

`residentes:recordatorios-limpiar` corre diariamente y elimina en lotes hasta
10,000 entregas terminadas de más de 30 días. No elimina campanas ni entregas
fallidas, que se conservan para investigación. Aumentar frecuencia/capacidad
de limpieza si el volumen de terminadas supera ese límite diario.

## Pruebas

```sh
php vendor/phpunit/phpunit/phpunit --filter='ResidentItemTest|ResidentReminderDeliveryTest'
```

Cubren aislamiento, zona horaria, rollback conjunto, repetición de scheduler y
mensajes, cancelación/reprogramación, broker caído, recuperación de worker,
backoff, confirmaciones por dispositivo, límites de trabajo y errores del
proveedor. No envían notificaciones reales.
