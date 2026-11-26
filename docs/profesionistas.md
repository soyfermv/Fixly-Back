# Profesionales de Fixit en Reportes

La vista administrativa de Reportes incluye la pestaña Profesionales junto a las categorías de solicitudes. Al abrirla carga tarjetas de profesionales de Fixit con foto, nombre, descripción, experiencia, calificación, verificación y ubicación. Los campos faltantes tienen textos alternativos y las fotos que no cargan se sustituyen por un icono.

La sección tiene carga independiente de los reportes, reintento, actualización manual y paginación. No registra asignaciones, no contacta profesionales y no modifica estados, presupuestos ni comisiones.

## Configuración

Configurar `FIXIT_API_KEY` únicamente en el backend, en `.env` local o en las variables del servicio backend de Render. Usar la clave completa entregada por Fixit, incluido su prefijo. No agregarla a variables `VITE_*` ni al repositorio.

Después de configurar la clave, recargar la configuración de Laravel según el despliegue (`php artisan config:clear` y, si utiliza caché, `php artisan config:cache`). Desplegar tanto el backend como el frontend para publicar la sección. No requiere migraciones ni seeders.

## Consulta

El frontend llama a `GET /api/profesionales?page=1` con la sesión habitual de Fixly. Solo administradores activos tienen acceso, con límite de 30 solicitudes por minuto. `page` debe ser un entero de 1 a 1000000.

Laravel consulta `https://fixit-backend-1-s9g7.onrender.com/api/v1/professionals` mediante Bearer y devuelve exclusivamente los campos del catálogo; no expone credenciales, errores del proveedor ni encabezados externos. La respuesta incluye `data` y `meta` con `current_page`, `last_page`, `per_page` y `total`. La paginación conserva el tamaño que devuelve Fixit.

El servidor espera como máximo 10 segundos para conectar y 30 segundos para completar la consulta. No sigue redirecciones con la clave ni reintenta automáticamente. Las respuestas del catálogo tienen `Cache-Control: no-store`.

| Estado | Significado |
| --- | --- |
| 200 | Listado disponible, incluso si está vacío |
| 401 | Falta una sesión de Fixly |
| 403 | La cuenta no es un administrador activo |
| 422 | Página inválida |
| 429 | Límite de solicitudes excedido |
| 502 | Fixit no responde, rechaza la consulta o devuelve un formato inválido |
| 503 | Falta configurar la clave de Fixit |

## Verificación

`php artisan test --filter=ProfesionalesTest` verifica autorización, transmisión de credenciales y página, campos permitidos, datos incompletos, listado vacío y errores externos sin llamadas reales. El frontend se comprueba con ESLint y `npm.cmd run build`.
