# Fixly Backend

Sistema de gestión Fixly.

## Instalación para desarrollo

### Pre-requisitos
- Docker Desktop
- PHP 8.2+
- Composer
- Node.js 18+

### Pasos de instalación

1. **Clonar el repositorio**
```bash
git clone https://github.com/tu-usuario/Fixly-Back.git
cd Fixly-Back
```

2. **Configurar variables de entorno**
```bash
cp .env.example .env
```

Editar `.env` y configurar la base de datos:
```env
DB_HOST=127.0.0.1
DB_PORT=3307
DB_DATABASE=fixly
DB_USERNAME=f1xlyusr
DB_PASSWORD=F1X!yPasWd.
```

3. **Levantar contenedor de MySQL**
```bash
docker compose up -d
```

4. **Instalar dependencias**
```bash
composer install
npm install
```

5. **Configurar Laravel**
```bash
php artisan key:generate
php artisan migrate
php artisan db:seed
```

6. **Iniciar servidor**
```bash
php artisan serve
```

Abrir: http://localhost:8000

## Comandos útiles

```bash
# Ver logs de MySQL
docker compose logs -f db

# Detener contenedores
docker compose down

# Reiniciar contenedores
docker compose restart

# Limpiar cache
php artisan config:clear
php artisan cache:clear

# Ver rutas
php artisan route:list
```

## Tecnologías

- Laravel 12
- MySQL 8.0
- Vite
- Docker