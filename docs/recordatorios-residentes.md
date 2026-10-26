# Avisos, archivo personal y recordatorios

La operación escalable, las garantías de entrega y la configuración de workers
se describen en [operación de recordatorios](recordatorios-operacion.md).

Cada cuenta guarda su archivo y sus recordatorios en `resident_item_states`.
Archivar no elimina avisos, cargos ni comprobantes. Solo se permite archivar
pagos realizados; los cargos pendientes permanecen visibles. Restaurar un
registro no vuelve a activar sus recordatorios cancelados.

## Activación

1. Instalar las dependencias del backend con `composer install`.
2. Aplicar la nueva migración con `php artisan migrate`.
3. Mantener el scheduler habitual de Laravel (`php artisan schedule:run`
   cada minuto, o `php artisan schedule:work` en desarrollo).
4. Mantener el worker dedicado (`php artisan queue:work --queue=reminders`)
   además de los workers de las demás notificaciones. Para Redis consultar
   los comandos de la guía de operación.

El scheduler ejecuta `residentes:recordatorios` cada minuto. Guarda la campana
y una entrega persistente en la misma transacción. Workers dedicados de la
cola `reminders` envían WebPush con recuperación y reintentos.
Los usuarios eligen fecha y hora local; el navegador la envía como fecha UTC
y el backend la convierte a la zona horaria de la aplicación para almacenarla.
No se envían recordatorios de avisos finalizados, registros archivados,
cargos pagados/cancelados ni cuentas inactivas. Cada recordatorio se consume
una sola vez en la campana; WebPush usa reintentos con mitigación de duplicados.
Se puede programar otro después.

## Verificación

`php artisan test --filter=Resident` cubre aislamiento por cuenta,
archivo sin eliminación, fechas, cancelación y recuperación de entregas.
Para comprobar la entrega al dispositivo también se necesita WebPush
configurado y permiso de notificaciones concedido en ese dispositivo.
