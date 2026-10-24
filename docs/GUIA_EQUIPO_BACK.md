# Fixly Back — historial y guía del equipo

Actualizado el 24 de octubre de 2026. Repositorio: **Fixly-Back**. Ejecutar cada bloque desde la carpeta del repositorio y detenerse si un comando falla. Los ejemplos de terminal usan PowerShell.

## 1. Historial de lo implementado

### Actividad personal, avisos y recordatorios

- Estados personales para avisos, cargos y pagos: archivo/restauración y recordatorios por fecha y hora.
- Limpiar avisos afecta únicamente a la cuenta autenticada y cancela sus recordatorios pendientes asociados.
- Los recordatorios usan una bandeja de salida persistente, cola dedicada, bloqueos, identificadores de ocurrencia, reintentos y recuperación de workers interrumpidos.
- Se revalida la cuenta, su fraccionamiento, la vigencia del aviso y el estado del cargo antes de enviar.
- Se agregaron comandos para supervisar, reintentar y limpiar entregas terminadas.

### Reportes y comisiones

- Categorías `fraccionamiento` y `domicilio`; los reportes anteriores sin categoría conservan su historial.
- Reportar fallas del fraccionamiento no genera una comisión individual.
- Ayuda a domicilio exige aceptar el importe de la comisión antes de enviar. Se guarda el importe aceptado y su fecha, y se detectan cambios de tarifa durante la confirmación.
- Resolver puede hacerse directamente. Genera una sola comisión aceptada, independiente del costo del servicio, y no aplica recargos a domicilio.
- Se retiró el flujo obligatorio de presupuestos. Sus columnas históricas se conservaron.
- Las solicitudes de domicilio son privadas para su autor y la administración; compartir lote no concede acceso a ellas.
- Borrar un reporte desde Mi lista lo oculta para esa cuenta, sin borrar la evidencia financiera.
- Las comisiones, sus conceptos automáticos y sus referencias quedan protegidos contra alteraciones manuales.

### Finanzas e integridad

- Listado paginado de cuotas y comisiones: cada comisión tiene su propia fila e importe exacto, sin crear conceptos nuevos por cada contratación.
- Los cargos manuales exigen un residente activo asignado al lote del mismo fraccionamiento. Se valida también cuando se cambia el destinatario.
- Las cuentas/lotes con historial financiero no pueden eliminarse. Se permite desactivarlos; MySQL restringe los borrados que afectarían cargos/pagos.
- Desactivar una cuenta revoca sus tokens y bloquea nuevos inicios de sesión.
- Editar reportes rechaza lotes y servicios ajenos al ámbito autenticado.
- Catálogo base de tipos/comisiones de Fixly de solo lectura; nuevos servicios ligados al fraccionamiento que los crea.
- Recargos con control de fecha y bloqueo del cargo: una misma fecha no se aplica dos veces y no se alteran cargos pagados, cancelados, inactivos o de domicilio.
- Cobros recurrentes con período único, ajuste de días 29/30/31 y recuperación de ejecuciones perdidas, respetando la fecha de asignación.
- Saldos de lotes calculados con importes vigentes y pagos confirmados. Los residentes consultan únicamente sus saldos y datos permitidos.
- Los procesos de vencimiento y las lecturas atrasadas no pueden reabrir un cargo pagado.
- Las notificaciones de pago toman el nombre del titular real del cargo/pago, tanto en pagos manuales como en Stripe.
- Se conservan las protecciones de Stripe/Connect: propiedad del cargo, importe, moneda, cuenta, entorno, firma del webhook e idempotencia.

### Notificaciones

- Las notificaciones nuevas guardan el reporte y su categoría; la campana y Web Push apuntan a la pestaña correcta del rol autenticado.
- Residentes y administradores pueden limpiar únicamente su historial. El límite de ID conserva las notificaciones posteriores a la confirmación.
- Limpiar notificaciones no elimina pagos, reportes ni recordatorios programados.
- Las notificaciones antiguas sin referencia de categoría permanecen genéricas; no se adivina su origen por el texto.

## 2. Cambios que deben recibir los compañeros

Los cambios de **Back y Front deben compartirse juntos** mediante la rama acordada o una entrega completa de archivos. Esta guía no significa que ya se haya hecho commit, push o despliegue. Comprobar que se recibieron también los archivos nuevos de `app`, `config`, `database/migrations` y `tests`, no solamente los archivos modificados.

Las ocho migraciones nuevas del 24 de octubre son:

| Archivo | Función |
| --- | --- |
| `2026_10_24_000001_create_resident_item_states.php` | Estados personales y programación de recordatorios. |
| `2026_10_24_000002_harden_resident_reminders.php` | Entregas persistentes y controles de reintento. |
| `2026_10_24_000003_add_personal_notice_clearance.php` | Limpieza personal de avisos. |
| `2026_10_24_000004_create_reportes_ocultos.php` | Reportes ocultos por cuenta. |
| `2026_10_24_000005_add_report_request_categories.php` | Categorías y campos de solicitudes; conserva campos históricos. |
| `2026_10_24_000006_add_home_request_commission_consent.php` | Importe y aceptación de comisión. |
| `2026_10_24_000007_link_report_notifications.php` | `id_reporte` y `categoria_reporte` en notificaciones. |
| `2026_10_24_000008_protect_billing_and_scope_catalog.php` | Restricciones de integridad, ámbito del catálogo, períodos de cobro y control de recargos. |

El comando normal es **`php artisan migrate`**, que aplica todas las pendientes en orden. No ejecutar únicamente la última sobre una base que todavía no recibió las anteriores.

## 3. Requisitos y configuración

- Para el flujo recomendado: Docker Desktop en ejecución y Docker Compose con soporte para `!reset`. Si Compose rechaza esa etiqueta, actualizar Docker Desktop/Compose.
- El archivo del proyecto se llama **`Docker-compose.yml`**. Los ejemplos incluyen `-f` para evitar problemas de mayúsculas en Linux.
- PHP `8.2+`, Composer y extensiones requeridas por `composer.lock` si se ejecuta sin Docker.
- Para las pruebas: PDO SQLite. Para la aplicación: MySQL 8 o el motor configurado por el equipo.

Variables de desarrollo, sin incluir credenciales privadas:

```dotenv
APP_URL=http://localhost:8000
FRONTEND_URL=http://localhost:5173
APP_TIMEZONE=America/Mexico_City
QUEUE_CONNECTION=database
REMINDERS_QUEUE_CONNECTION=database
REMINDERS_QUEUE=reminders
```

Conexiones:

| Ejecución de PHP | DB_HOST | DB_PORT |
| --- | --- | --- |
| Dentro del Compose del proyecto | `fixly-db` | `3306` |
| PHP instalado directamente en la computadora, usando ese MySQL de Docker | `127.0.0.1` | `3307` |

Mantener `DB_DATABASE`, `DB_USERNAME` y `DB_PASSWORD` del entorno del equipo. No copiar credenciales de un ambiente a otro por suposición.

**Importante:** el Compose actual define variables en `environment`, incluida `APP_KEY` y la conexión MySQL. Esas variables tienen prioridad sobre `.env`. Cambiar solamente `.env` puede no cambiar la configuración del contenedor. Si se modifica `environment`, recrear backend, workers y scheduler para que compartan la misma configuración.

Conservar la `APP_KEY` del entorno existente. `key:generate` se usa únicamente en una instalación nueva sin clave; no forma parte de esta actualización. En Docker, no asumir que generar una clave en `.env` reemplaza la definida en Compose.

## 4. Actualización recomendada con Docker y base existente

No ejecutar estos bloques en otra carpeta ni continuar si `git status` muestra cambios propios que todavía no se han resuelto. Tener respaldo de la base antes de actualizar un entorno con información real.

### A. Recibir cambios y detener procesos que usan el código anterior

Con el backend actual en ejecución:

```powershell
git status
git branch --show-current
docker exec fixly-backend php artisan down --retry=60
docker compose -f Docker-compose.yml stop queue-worker reminder-worker scheduler
git pull --ff-only
```

Usar la rama acordada por el equipo. No utilizar `reset --hard` para resolver cambios propios.

### B. Instalar dependencias y aplicar migraciones

```powershell
docker compose -f Docker-compose.yml up -d --wait db
docker compose -f Docker-compose.yml up -d backend
docker exec fixly-backend composer install --no-interaction --prefer-dist
docker exec fixly-backend php artisan config:clear
docker exec fixly-backend php artisan migrate
docker exec fixly-backend php artisan migrate:status
docker exec fixly-backend php artisan optimize:clear
```

Las ocho migraciones anteriores deben figurar como `Ran`. Si alguna falla, detenerse y revisar el error; no borrar tablas ni marcar migraciones como aplicadas manualmente.

### C. Habilitar el backend y los procesos de fondo

```powershell
docker exec fixly-backend php artisan up
docker compose -f Docker-compose.yml up -d queue-worker reminder-worker scheduler
docker exec fixly-backend php artisan queue:restart
docker compose -f Docker-compose.yml ps
docker exec fixly-backend php artisan residentes:recordatorios-estado
```

En este Compose los workers comparten el volumen `vendor` del backend. No sustituirlos por contenedores independientes con dependencias antiguas.

No ejecutar `php artisan serve` en el host mientras el backend de Docker ya ocupa el puerto 8000.

## 5. Primera instalación con Docker y base nueva

Después de recibir el código y entrar a `Fixly-Back`:

```powershell
if (!(Test-Path .env)) { Copy-Item .env.example .env }
docker compose -f Docker-compose.yml up -d --wait db
docker compose -f Docker-compose.yml up -d backend
docker exec fixly-backend composer install --no-interaction --prefer-dist
docker exec fixly-backend php artisan config:clear
docker exec fixly-backend php artisan migrate
```

**Solo si la base es nueva y está vacía**, inicializar los catálogos del proyecto:

```powershell
docker exec fixly-backend php artisan db:seed
```

No usar `db:seed` como actualización rutinaria sobre datos del equipo: los seeders también configuran catálogos generales.

Después:

```powershell
docker exec fixly-backend php artisan optimize:clear
docker exec fixly-backend php artisan up
docker compose -f Docker-compose.yml up -d queue-worker reminder-worker scheduler
docker exec fixly-backend php artisan queue:restart
```

El backend queda en **http://localhost:8000**. Las credenciales de servicios externos se configuran por el medio privado del equipo.

## 6. Alternativa: PHP directamente en la computadora

Elegir esta alternativa **en lugar del servicio backend de Docker**, no ambas en el mismo puerto. Configurar `.env` con `DB_HOST=127.0.0.1` y `DB_PORT=3307` si MySQL sigue en Docker. Mantener la misma clave, base y configuración de colas para los procesos de este entorno.

```powershell
composer install --no-interaction --prefer-dist
php artisan config:clear
php artisan migrate
php artisan migrate:status
php artisan optimize:clear
php artisan up
```

En cuatro terminales separadas, dentro de `Fixly-Back`:

```powershell
# Terminal 1: API
php artisan serve --host=127.0.0.1 --port=8000
```

```powershell
# Terminal 2: notificaciones generales
php artisan queue:work database --queue=default --sleep=1 --tries=3 --timeout=60
```

```powershell
# Terminal 3: recordatorios
php artisan queue:work database --queue=reminders --sleep=1 --tries=1 --timeout=60
```

```powershell
# Terminal 4: programación
php artisan schedule:work
```

Si se elige Redis, cambiar la conexión del worker y configurar el broker en todos los procesos. No usar `QUEUE_CONNECTION=sync` para los recordatorios. `composer run dev` por sí solo no reemplaza el worker dedicado de `reminders` y el scheduler.

## 7. Pruebas sin usar la base MySQL de trabajo

La suite utiliza `RefreshDatabase`. **No se ejecuta contra una base con información real.** En Docker las variables MySQL ya están exportadas, por lo que se deben forzar los valores de prueba y limpiar primero la caché de configuración.

Desde `Fixly-Back`, en el entorno local de desarrollo:

```powershell
docker exec fixly-backend php artisan config:clear
docker exec -e APP_ENV=testing -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: -e DB_URL= -e CACHE_STORE=array -e SESSION_DRIVER=array -e QUEUE_CONNECTION=sync -e MAIL_MAILER=array fixly-backend php vendor/phpunit/phpunit/phpunit --no-progress
```

El contenedor local revisado tiene PDO SQLite. Si otro equipo recibe `could not find driver`, debe habilitar PDO SQLite en su imagen/CLI de pruebas. No cambiar la suite a MySQL de trabajo para saltarse ese error.

La última revisión aprobó **289 pruebas y 1999 aserciones**, incluyendo Stripe simulado, aislamiento entre cuentas, comisiones, recargos, calendario, recordatorios y limpieza de notificaciones. No hizo cobros reales.

## 8. Stripe, Web Push y procesos de fondo

- Para subir imágenes, configurar Cloudinary con las variables indicadas en `.env.example`. Para correo y consultas de código postal, configurar también el proveedor de correo y `COPOMEX_TOKEN`. Instalar dependencias no crea esas credenciales.
- Configurar por separado las claves de pagos de residentes, Connect y facturación de Fixly, según `config/services.php` y `.env.example`.
- Pagos y claves públicas/secretas deben pertenecer al mismo entorno de Stripe. Usar el entorno de pruebas para comprobaciones del equipo.
- Conservar las firmas de los webhooks correctos; no intercambiar la firma de Connect con la de plataforma.
- Para cobros de cuotas con tarjeta, el fraccionamiento necesita su cuenta Connect válida. Las comisiones por reportes siguen su contexto de cobro de Fixly.
- Configurar `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY` y `VAPID_SUBJECT`. No regenerar estas claves como parte de cada actualización: las suscripciones existentes dependen de ellas.
- Solo en un entorno nuevo sin claves VAPID puede utilizarse `php artisan webpush:vapid` y guardar los valores en ese entorno. No publicar su salida con la clave privada.
- El navegador necesita permisos de notificación y un contexto admitido para Web Push. La campana y las notificaciones del dispositivo son canales distintos.

Comprobaciones:

```powershell
docker exec fixly-backend php artisan schedule:list
docker exec fixly-backend php artisan residentes:recordatorios-estado
docker exec fixly-backend php artisan queue:failed
docker compose -f Docker-compose.yml logs --tail=100 queue-worker reminder-worker scheduler
```

Para investigar una entrega fallida, revisar primero la causa. Reintentar una entrega específica de recordatorio con su ID:

```powershell
docker exec fixly-backend php artisan residentes:recordatorios-reintentar ID
```

Reemplazar `ID` por el identificador real revisado. No reintentar todos los trabajos automáticamente ni ejecutar tareas de generación de cargos manualmente para comprobar que el servidor está vivo.

## 9. Error `Unknown column id_reporte` en notificaciones

Ocurre cuando el código nuevo apunta a una base que no tiene la migración de notificaciones. En el backend/base realmente utilizados:

```powershell
docker exec fixly-backend php artisan config:clear
docker exec fixly-backend php artisan migrate
docker exec fixly-backend php artisan migrate:status
docker exec fixly-backend php artisan queue:restart
```

Comprobar que `2026_10_24_000007_link_report_notifications` figure como `Ran`. Si ya aparece aplicada y la columna sigue faltando, detenerse y comparar la conexión del servidor HTTP con la del comando. No recrear tablas, reejecutar todo con `migrate:fresh` ni cambiar la tabla de migraciones a mano.

Si el frontend apunta al backend publicado, migrar Docker local no modifica esa base remota. Revisar `VITE_API_URL` y el servidor que atiende las solicitudes.

## 10. Producción y límites de esta entrega

El workflow actual envía una solicitud de despliegue a Render; no contiene un paso que garantice la ejecución de estas migraciones en la base publicada. El proceso de despliegue del backend debe incluir instalación con `composer.lock`, migraciones y reinicio de workers en **ese entorno**:

```sh
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
php artisan config:clear
php artisan migrate --force
php artisan optimize:clear
php artisan config:cache
php artisan queue:restart
```

Coordinar mantenimiento/tráfico, credenciales y procesos supervisados con el hosting. Mantener un scheduler y workers de `default` y `reminders`; el servidor HTTP por sí solo no los ejecuta. No arrancar una segunda programación paralela por error si el hosting ya administra la misma.

Estos cambios no necesitan borrar datos. No usar `migrate:fresh`, `db:wipe` ni `docker compose down -v` como actualización: eliminarían tablas o volúmenes con información financiera. No regenerar claves de aplicaciones existentes ni ejecutar seeders generales como sustituto de migraciones.

Para el detalle de la última revisión: [Integridad de pagos y aislamiento](revision-integridad-pagos.md). Para la operación de recordatorios: [Guía de recordatorios](recordatorios-operacion.md).
