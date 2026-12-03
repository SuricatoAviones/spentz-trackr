# 06 - Despliegue en Laravel Cloud

Guía para publicar Spentz Trackr en [Laravel Cloud](https://cloud.laravel.com). Es uno de
los dos destinos de producción soportados; el otro es Dokploy
([`09-despliegue-dokploy.md`](09-despliegue-dokploy.md)).

Laravel Cloud construye desde el repositorio (no usa el `Dockerfile`), inyecta `APP_KEY`,
`APP_URL`, `APP_ENV=production` y `APP_DEBUG=false`, y ejecuta los comandos de build y deploy
que configures en el panel.

## Requisitos

| Requisito | Valor |
|---|---|
| Runtime | PHP 8.5 (también vale 8.4; la app pide `^8.4`) |
| Framework | Laravel 13 |
| Base de datos | Laravel MySQL 8.4 o Serverless Postgres (SQLite no está soportado en producción) |
| Comprobantes | Bucket de Object Storage privado, con nombre de disco `receipts` |
| Repositorio | GitHub, GitLab o Bitbucket |

## 1. Crear la aplicación

1. En Laravel Cloud, **New application** y conecta el repositorio.
2. Elige la rama `main` y la región.
3. En **General Settings**, runtime **PHP 8.5**.
4. No hace falta configurar un servidor web ni un `Dockerfile`.

## 2. Base de datos

1. En el canvas del entorno, **Add database**.
2. Crea o adjunta una base **Laravel MySQL 8.4** o **Serverless Postgres** en la misma región.
3. Cloud inyecta `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` y `DB_PASSWORD`.
4. Define `DB_CONNECTION=mysql` o `DB_CONNECTION=pgsql` en las variables del entorno.

No uses SQLite: el filesystem de Cloud se reinicia en cada deploy y el fichero se perdería.

## 3. Bucket de comprobantes

Los comprobantes son documentos privados y en Cloud **no pueden vivir en el disco local**.
La app ya incluye `league/flysystem-aws-s3-v3`, así que solo hay que adjuntar el bucket:

1. **Add bucket** → **Laravel Object Storage** (S3-compatible, sobre Cloudflare R2).
2. En **Disk name** escribe exactamente `receipts`.
3. Elige visibilidad **Private**. No marques el bucket como público.
4. Adjúntalo al entorno y redespliega.

Laravel Cloud inyecta `LARAVEL_CLOUD_DISK_CONFIG` y el framework sobrescribe el disco
`filesystems.disks.receipts` con las credenciales del bucket. Por eso:

- No hace falta rellenar `AWS_*` ni `RECEIPTS_DISK_DRIVER` en Cloud.
- No cambies el nombre del disco: `App\Support\ReceiptStorage` usa `Storage::disk('receipts')`.
- No añadas `url` ni `serve` al disco: los comprobantes solo salen por las rutas autorizadas
  `{expenses,incomes}.receipts.show`.

> **Si vienes de una instalación con comprobantes locales**, cópialos al bucket antes del
> primer deploy conservando la ruta relativa (`receipts/...`). La base de datos guarda esa
> ruta y no se migra sola al cambiar de disco.

## 4. Variables de entorno

En **Environment → Variables**, define como mínimo:

```env
APP_NAME="Spentz Trackr"
APP_LOCALE=es
APP_TIMEZONE=America/Caracas

DB_CONNECTION=pgsql

SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=sync
SESSION_SECURE_COOKIE=true

# Laravel Cloud confía en su proxy automáticamente. Déjalo vacío.
TRUSTED_PROXIES=

REGISTRATION_ENABLED=true
API_ENABLED=true
AI_ENABLED=true
AI_ALLOW_CUSTOM_ENDPOINTS=false

LEGAL_OPERATOR=
LEGAL_CONTACT_EMAIL=
LEGAL_JURISDICTION=
LEGAL_EFFECTIVE_DATE=2026-11-06

ADMIN_NAME=Administrador
ADMIN_EMAIL=admin@tudominio.com
ADMIN_PASSWORD=
```

No definas `APP_KEY`, `APP_URL`, `APP_ENV` ni `APP_DEBUG`: Cloud los inyecta y, si los
sobrescribes, puedes romper las URLs, las cookies o el dominio personalizado.

`MAIL_*` es necesario para el reset de contraseña. Cloud puede conectar Resend, pero el
paquete `resend/resend-php` no está instalado en el repo: o lo añades, o configuras SMTP.
Con `MAIL_MAILER=log` los correos solo se escriben en el log.

## 5. Build y deploy

En **Settings → Deployments**, configura:

**Build command**

```bash
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
npm ci --audit false
npm run build
php artisan optimize
```

**Deploy command**

```bash
php artisan migrate --force
```

No ejecutes `php artisan storage:link`: Cloud no conserva los cambios de los deploy commands
y el disco `receipts` no lo necesita. El `Dockerfile` del repo se ignora en Cloud.

## 6. Cola y scheduler

- **Scheduler**: actívalo en el App cluster. Cloud ejecuta `schedule:run` cada minuto y
  dispara `SyncExchangeRates` cada 5 minutos.
- **Cola**: `QUEUE_CONNECTION=sync` es suficiente para el único job de la app. Si prefieres
  una cola real, activa un worker (`php artisan queue:work`) o usa una managed queue.
- Si el App cluster tiene más de una réplica, añade `onOneServer()` a la tarea programada
  para que no se ejecute una vez por réplica.

## 7. Primera puesta en marcha

1. Lanza el primer deploy.
2. Cuando esté live, abre **Commands** y ejecuta **una sola vez**:

   ```bash
   php artisan admin:create
   ```

3. Entra con `ADMIN_EMAIL` / `ADMIN_PASSWORD` (si estaba vacío, usa la que imprimió el
   comando), cambia la contraseña y borra `ADMIN_PASSWORD` de las variables del entorno.

`admin:create` reescribe la contraseña del admin con `ADMIN_PASSWORD` en cada ejecución, por
eso no debe ir en el deploy command.

## 8. Dominio propio

1. En **Network → Add domain**, añade el dominio y verifica el DNS.
2. Cuando el dominio esté conectado, **redespliega** para que Cloud actualice `APP_URL`.
3. `bootstrap/app.php` fija `trustHosts` al host de `APP_URL`. El dominio
   `*.laravel.cloud` anterior dejará de responder con 400; si lo necesitas, añade también
   ese host a la lista. Comprueba que el health check `/up` sigue pasando.

Cloud mantiene el dominio `*.laravel.cloud` activo, pero esta app lo rechaza por seguridad
cuando `APP_URL` apunta al dominio propio.

## 9. Verificación

- [ ] La home carga con HTTPS.
- [ ] `/up` responde 200.
- [ ] El login funciona y la sesión sobrevive a un redeploy.
- [ ] Subir un comprobante lo guarda en el bucket y se puede abrir desde el gasto/ingreso.
- [ ] El comprobante sigue ahí después de un redeploy.
- [ ] `php artisan schedule:list` muestra `SyncExchangeRates` cada 5 minutos.
- [ ] El panel **Admin → Sistema** muestra la base de datos OK.
- [ ] Recuperación de contraseña envía correo (si configuraste `MAIL_*`).

## Problemas frecuentes

| Síntoma | Causa probable | Solución |
|---|---|---|
| 500 al subir un comprobante | Bucket mal nombrado o credenciales no inyectadas | Disk name `receipts`, bucket privado, redesplegar |
| 400 `Untrusted Host` | `APP_URL`/`trustHosts` no coincide con el dominio | Revisa `APP_URL` y redespliega; añade el host si hace falta |
| Se pierden datos tras un deploy | `DB_CONNECTION` sigue en SQLite | Define MySQL/Postgres |
| `SyncExchangeRates` no corre | Scheduler apagado o cola sin worker | Activa Scheduler y usa `QUEUE_CONNECTION=sync` o un worker |
| El reset de contraseña no envía | `MAIL_MAILER=log` | Configura Resend/SMTP |
