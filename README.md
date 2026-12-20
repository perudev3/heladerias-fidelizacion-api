# Heladerias Fidelizacion API

API REST multiempresa para Heladerias Club. Stack: Laravel 12, PHP 8.3+, MySQL 8/MariaDB compatible y Laravel Passport.

## Estado del repositorio

Base inicial de Laravel y autenticacion de operadores. Los modulos de fidelizacion, OTP SMS, QR, compras, recompensas, auditoria y portal de clientes deben completarse y probarse antes de considerar esta API lista para produccion.

## Requisitos

- PHP 8.3 o superior con extensiones Laravel habituales y PDO MySQL.
- Composer 2.
- MySQL 8 o MariaDB compatible.

## Instalacion

1. Instala dependencias: `composer install --no-dev --optimize-autoloader`.
2. Copia `.env.example` a `.env` y configura URL, base de datos, CORS y credenciales iniciales del superadmin.
3. Genera la clave: `php artisan key:generate`.
4. Ejecuta migraciones: `php artisan migrate --force`.
5. Instala Passport: `php artisan install:api --passport` (si el comando esta disponible en la version instalada).
6. Ejecuta el seeder: `php artisan db:seed --force`.
7. Configura el document root del dominio o subdominio apuntando a la carpeta `public`.

Nunca subas `.env`, contraseñas, claves OAuth ni llaves Passport al repositorio.
