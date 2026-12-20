# API - Heladerías Fidelización

API REST multiempresa para el sistema de fidelización digital de heladerías.

## Stack
- Laravel 12
- PHP 8.3+
- MySQL / MariaDB
- Laravel Passport

## Registro público de clientes
El registro solicita un código de seis dígitos que se genera en el servidor y se muestra directamente en la pantalla. No se integra Twilio ni ningún servicio de SMS. El código vence en cinco minutos y permite hasta cinco intentos de validación.

**Importante:** como el código se muestra en la misma pantalla, este flujo confirma la continuidad del registro, pero no demuestra que la persona controle el número telefónico ingresado. No utilizarlo como verificación de titularidad del teléfono.

## Autenticación
- POST /api/v1/auth/login: inicia sesión y entrega un token Passport.
- POST /api/v1/auth/logout: revoca el token activo.
- GET /api/v1/me: devuelve el usuario y los negocios disponibles.

## Instalación
1. Copiar .env.example a .env y completar la conexión MySQL.
2. Ejecutar composer install --no-dev --optimize-autoloader.
3. Ejecutar php artisan key:generate.
4. Ejecutar php artisan migrate --force.
5. Configurar los orígenes permitidos en CORS_ALLOWED_ORIGINS.
6. Crear el superadministrador con SUPERADMIN_EMAIL y SUPERADMIN_PASSWORD y ejecutar el seeder correspondiente.

No ejecutar migrate:fresh en instalaciones con información existente.
