# Fixly Backend

API Laravel 12 de Fixly. Requiere PHP 8.2+; el entorno Docker incluye MySQL y los procesos de notificaciones y programación.

## Historial y actualización del equipo

La guía contiene el historial de cambios, las ocho migraciones nuevas, actualización con Docker, primera instalación, alternativa con PHP local y comandos seguros de pruebas.

- [Guía del equipo: backend](docs/GUIA_EQUIPO_BACK.md)
- [Revisión de integridad de pagos y separación entre cuentas](docs/revision-integridad-pagos.md)
- [Operación de recordatorios y workers](docs/recordatorios-operacion.md)
- [Reglas de reportes y ayuda a domicilio](docs/solicitudes-y-presupuestos.md)

## Antes de ejecutar comandos

Ejecutar desde Fixly-Back y usar el archivo Docker-compose.yml con su nombre exacto. Conservar la configuración y las credenciales del entorno. No regenerar APP_KEY en una actualización ni borrar tablas o volúmenes.

Las migraciones se aplican con php artisan migrate en el backend/base realmente utilizados. Los workers y el scheduler deben permanecer activos; abrir la API no los reemplaza.

Los cambios de frontend y backend se deben recibir juntos desde la rama acordada por el equipo. La existencia de esta documentación no significa que los cambios ya estén publicados.
