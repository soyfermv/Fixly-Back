# PWA y notificaciones de Fixly

La interfaz se instala y carga sin conexión. Los pagos y envíos de reportes requieren internet.

## Configuración

- Publicar el frontend en HTTPS con fallback de rutas React a index.html.
- Configurar VAPID_PUBLIC_KEY, VAPID_PRIVATE_KEY y VAPID_SUBJECT (mailto de contacto o URL HTTPS) en el backend. No exponer la clave privada al frontend.
- Usar QUEUE_CONNECTION=database y ejecutar un worker supervisado: php artisan queue:work --tries=3 --timeout=90.
- Aplicar migraciones pendientes mediante php artisan migrate, previa revisión y autorización del entorno. Nunca ejecutar fresh/refresh ni seeders destructivos.
- La nueva columna cargos.id_reporte evita duplicados de cargos nuevos. Los cargos históricos permanecen sin vínculo; revisar su asociación antes de reabrir reportes históricos con cargos existentes.
- No se necesita VITE_VAPID_PUBLIC_KEY: el frontend consulta la clave pública al backend autenticado.
- La campana usa notificaciones de Fixly; las clases WebPush solo envían al dispositivo después del commit.

## Comprobación manual

1. Instalar en Android/escritorio y abrir desde el icono. En iPhone: Compartir > Añadir a pantalla de inicio.
2. Activar notificaciones desde el botón, como administrador y residente.
3. Publicar aviso, generar cargo y confirmar pago; comprobar recepción y destino al tocar el aviso.
4. Cerrar sesión y comprobar que el dispositivo deja de recibir avisos de ese usuario.
5. Cambiar usuario en el mismo navegador y activar su suscripción.
6. Publicar otra versión: el aviso Actualizar debe esperar confirmación; comprobar formulario abierto.
7. Desconectar internet: debe aparecer el aviso, cargar la interfaz previamente visitada e impedir nuevas operaciones.
8. Revisar trabajos fallidos de la cola y reintentar tras corregir la configuración; un fallo Push no debe revertir una operación pagada.

Las pruebas automatizadas y el build no sustituyen estas comprobaciones en un dispositivo y dominio HTTPS.
