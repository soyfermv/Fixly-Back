# API para el proyecto de reparaciones

Esta integración entre servidores permite consultar usuarios activos de **todos los fraccionamientos activos**, incluyendo todos los roles. Solo entrega identificadores, nombre completo, rol y fraccionamiento. No autentica personas en el proyecto de reparaciones ni demuestra su identidad.

## Consulta

```http
GET /api/integraciones/v1/usuarios?page=1&per_page=50
Authorization: Bearer TOKEN_FICTICIO
Accept: application/json
```

Usar la URL HTTPS del backend de Fixly. `page` es un entero desde 1; `per_page` admite de 1 a 100 y vale 50 por defecto. El orden es por ID de usuario ascendente. No hay filtros ni operaciones de escritura.

```json
{
  "data": [
    {
      "id": 25,
      "nombre": "Ana López Pérez",
      "rol": { "id": 2, "nombre": "Residente" },
      "fraccionamiento": { "id": 8, "nombre": "Los Olivos" }
    }
  ],
  "meta": { "current_page": 1, "last_page": 1, "per_page": 50, "total": 1 }
}
```

El nombre une nombre y apellidos omitiendo partes vacías. Se excluyen usuarios sin rol existente o sin fraccionamiento activo. Un listado vacío o una página fuera de rango devuelve `data: []` con HTTP 200. La paginación refleja los datos al momento de cada solicitud: no es una instantánea de toda la base. Al sincronizar, actualizar por ID y completar un recorrido exitoso antes de considerar ausente a un usuario.

Las respuestas incluyen `Cache-Control: no-store`. No se entregan correo, teléfono, contraseña, dirección, datos financieros ni otros atributos de los modelos.

## Activación y credenciales

No requiere migraciones, cuentas de usuarios ni tokens Sanctum. Desplegar el código no habilita la integración hasta configurar la credencial.

1. En una terminal privada, ejecutar `php artisan integraciones:generar-token-reparaciones`. Genera un token aleatorio de 32 bytes y un vencimiento a 90 días. Solo imprime los valores; no escribe archivos ni activa acceso. No ejecutar en una terminal grabada o en logs de CI.
2. Guardar `TOKEN_DE_INTEGRACION` en la configuración privada del **backend consumidor**, nunca en React, variables `VITE_*`, repositorios o URLs. Entregarlo por un canal privado.
3. Configurar en el entorno del servidor de Fixly únicamente `REPARACIONES_API_TOKEN_HASH` y `REPARACIONES_API_TOKEN_EXPIRES_AT`, usando los valores del comando. El vencimiento debe tener formato ISO 8601 con offset: `AAAA-MM-DDTHH:MM:SS+00:00`.
4. Si el despliegue usa caché de configuración, reconstruirla con `php artisan config:cache`; reiniciar los procesos persistentes que cargan la aplicación. Aplicar la configuración a todas las instancias.
5. Verificar por HTTPS una consulta válida, el rechazo sin token y el rechazo del token externo en `/api/user`. No registrar el encabezado Authorization ni el cuerpo del listado en proxy, aplicación o consumidor.

Fixly valida el hash SHA-256 con comparación segura y no crea una sesión autenticada. Los tokens normales de Fixly no autorizan este listado global, y la credencial de reparaciones no autoriza rutas internas protegidas por Sanctum.

**Rotar:** generar otra credencial, reemplazar hash y vencimiento en Fixly y token en el consumidor, y recargar configuración/procesos. Solo hay una credencial vigente; coordinar el reemplazo porque el token anterior deja de funcionar inmediatamente al aplicar el cambio. Planificar el reemplazo antes de los 90 días.

**Revocar o desactivar:** retirar el hash del entorno de Fixly y recargar configuración/procesos en todas las instancias. La integración devolverá 503. No modifica credenciales de usuarios de Fixly.

## Errores y límites

| HTTP | Significado | Acción del consumidor |
| --- | --- | --- |
| 401 | Token ausente, incorrecto o vencido | Revisar la credencial con el administrador |
| 422 | Paginación inválida | Corregir `page` o `per_page`; ver `errors` |
| 429 | Límite de solicitudes excedido | Esperar lo indicado por `Retry-After` |
| 503 | Integración sin configuración válida o desactivada | Contactar al administrador |

Los errores incluyen `message`. Los límites son 120 solicitudes por minuto por IP antes de autenticar, y 60 por minuto para la integración completa después de autenticar. Configurar un almacenamiento de caché persistente y compartido entre instancias para que los límites se apliquen al conjunto del servicio.

## Ejemplo desde un backend JavaScript

```javascript
// Variables privadas del backend consumidor, sin prefijo VITE_.
const url = new URL('/api/integraciones/v1/usuarios', process.env.FIXLY_API_URL);
url.searchParams.set('page', '1');
url.searchParams.set('per_page', '50');

const respuesta = await fetch(url, {
  headers: {
    Accept: 'application/json',
    Authorization: `Bearer ${process.env.FIXLY_REPARACIONES_TOKEN}`,
  },
});
if (!respuesta.ok) {
  throw new Error(`Error al consultar Fixly: ${respuesta.status}`);
}
const { data, meta } = await respuesta.json();
// Procesar data y avanzar hasta meta.last_page.
```

## Verificación local

Ejecutar `php artisan test --filter=ApiReparacionesTest` y después `php artisan test`. El proyecto configura SQLite en memoria para estas pruebas; no requieren acceso a la base real ni credenciales reales. La suite verifica contrato, alcance global, exclusiones, aislamiento de autenticación, paginación, límites, rotación y generación sin persistencia.
