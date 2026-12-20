# Heladerías Club — API

API multiempresa de fidelización digital. Laravel 12, PHP 8.3, MySQL y Laravel Passport.

## Instalación / actualización en hosting

Desde la raíz de la API:

```bash
git pull origin main
/usr/php83/usr/bin/php /usr/bin/composer install --no-dev --optimize-autoloader
/usr/php83/usr/bin/php artisan migrate --force
/usr/php83/usr/bin/php artisan optimize:clear
/usr/php83/usr/bin/php artisan route:list --path=api/v1
```

No ejecutes `migrate:fresh` en producción: elimina los datos. Conserva `.env`, claves Passport y los archivos OAuth ya generados.

## Configuración

- `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` con la URL pública real de Laravel.
- Configura MySQL en `.env`.
- `CORS_ALLOWED_ORIGINS` debe contener el dominio de Vercel.
- Passport: el cliente personal y las claves se preparan una sola vez con `passport:install` y `passport:client --personal`. No repitas la instalación si ya existen.
- Para OTP SMS configura `TWILIO_ACCOUNT_SID`, `TWILIO_AUTH_TOKEN` y `TWILIO_FROM_NUMBER`. Sin estas credenciales el endpoint devuelve 503; no se simulan SMS.

## Reglas de negocio implementadas

- Aislamiento por `business_id`; las consultas de operación requieren `X-Business-Id`.
- Cliente único por teléfono dentro de cada negocio.
- QR aleatorio; solo se guarda SHA-256 del token. Escanear no registra compras.
- Acumulación por importe, compra, cantidad o IDs de productos configurados en `rules.product_ids`.
- Cálculo por importe: `saldo_anterior + importe_elegible`, sellos enteros por división y saldo sobrante conservado.
- Activación manual del ciclo siguiente; transferencia del sobrante una sola vez.
- Compras idempotentes, transacciones con bloqueo, canjes protegidos contra repetición y ledger de movimientos.
- Ajustes y reversos auditados; el reverso automático solo se permite si la compra sigue siendo la última operación del ciclo y sus sellos no se han consumido.
- Roles de negocio: business_admin, manager y staff.

## Rutas principales

- `POST /api/v1/auth/login`, `POST /api/v1/auth/logout`, `GET /api/v1/me`
- `GET/POST /api/v1/admin/businesses` (superadmin)
- `GET /api/v1/business/dashboard`
- `GET/POST/PUT /api/v1/business/programs`
- `GET/POST/PUT /api/v1/business/branches`
- `GET/POST/PUT /api/v1/business/customers`
- `POST /api/v1/business/qr/scan`
- `POST /api/v1/business/purchases`
- `GET/POST/PUT /api/v1/business/rewards`
- `GET/POST /api/v1/business/redemptions`
- `GET/POST /api/v1/business/staff`
- `POST /api/v1/public/{slug}/otp/request`, `POST /api/v1/public/{slug}/otp/verify`

## Verificación

Ejecuta en hosting después de actualizar:

```bash
/usr/php83/usr/bin/php artisan about
/usr/php83/usr/bin/php artisan migrate:status
/usr/php83/usr/bin/php artisan route:list --path=api/v1
/usr/php83/usr/bin/php artisan test
```

Los servicios SMS requieren credenciales reales. Antes de abrir el sistema a clientes, prueba el flujo completo con un negocio, sucursal, programa, cliente, compra, canje y reverso en un entorno controlado.
