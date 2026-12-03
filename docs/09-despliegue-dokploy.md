# 09 - Despliegue en Dokploy (VPS + Docker)

Guía para publicar Spentz Trackr en un VPS gestionado con [Dokploy](https://dokploy.com)
(PaaS self-hosted sobre Docker + Traefik). Es uno de los dos destinos de producción
soportados; el otro es Laravel Cloud ([`06-despliegue-laravel-cloud.md`](06-despliegue-laravel-cloud.md)).

Dokploy se encarga del build del `Dockerfile`, del reverse proxy con dominio propio, del SSL
automático (Let's Encrypt), de las redes internas y de los volúmenes persistentes.

## Requisitos del VPS

| Requisito | Mínimo recomendado | Notas |
|---|---|---|
| VPS | 2 vCPU / 2 GB RAM (+ 2 GB swap) | La app es ligera, pero el build compila extensiones PHP y assets: sin swap, 2 GB se quedan cortos y el build muere con `exit code: 137` |
| Docker | 24+ | Lo instala Dokploy con `curl -sSL https://dokploy.com/install.sh \| sh` |
| Dominio | 1 (A/AAAA → IP del VPS) | Para el panel de Dokploy y para la app |
| Puerto 80/443 | Abiertos | Traefik hace TLS automático |
| Object storage | MinIO en Dokploy o un bucket S3-compatible externo | Los comprobantes no pueden vivir en el disco del contenedor |

## 1. Preparar el repo

El repo ya incluye el `.dockerignore` y el `Dockerfile` multi-etapa (PHP + types de Wayfinder
+ assets Vite/React + runtime con `serversideup/php`). No hay que copiarlos a mano.

El `Dockerfile` compila `bcmath`, `gd` e `intl` en una etapa base con
`IPE_PROCESSOR_COUNT=1` para que el build no muera por OOM en un VPS de 2 GB. También genera
los types de Wayfinder en una etapa con PHP, porque `node:22-alpine` no lo incluye, y usa
`SKIP_WAYFINDER=1` en la etapa de Vite para no repetir la generación.

## 2. Crear la aplicación en Dokploy

1. **Projects → Nuevo proyecto** (ej. `spent-trackr`).
2. **Nueva aplicación → Git** → conecta el repo (GitHub/GitLab/Bitbucket) y elige `main`.
3. **Build**: método **Dockerfile** (ruta `Dockerfile`). Dokploy hace `docker build` y el
   deploy automático en cada push.
4. **Dominio**: añade el dominio/subdominio (ej. `spent.tudominio.com`). Dokploy crea el
   certificado SSL automáticamente y lo enruta por Traefik.

## 3. Base de datos MySQL

1. En el mismo proyecto: **Nuevo recurso → Database → MySQL** (8.x) o PostgreSQL.
2. Crea la base y un usuario con privilegios.
3. La app se conecta por la **red interna de Docker**: `DB_HOST` = nombre del servicio de la
   base de datos (lo verás en el detalle del recurso; normalmente `mysql` o `mysql-<id>`),
   puerto `3306`.

## 4. Bucket de comprobantes

Los comprobantes son documentos privados. En Dokploy hay dos opciones:

### Opción A - MinIO en el mismo Dokploy (recomendado)

1. En el proyecto, **Create Service → Template → [MinIO](https://docs.dokploy.com/docs/templates/minio)**.
2. Define `MINIO_ROOT_USER` y `MINIO_ROOT_PASSWORD` (largos y aleatorios) y despliega.
3. Abre la consola de MinIO y crea un bucket privado, por ejemplo
   `spenttrackr-receipts`.
4. Crea una **access key** para la app (mejor que usar el usuario root) con permiso de
   lectura/escritura sobre ese bucket.
5. La app y MinIO comparten `dokploy-network`; el endpoint interno suele ser
   `http://minio:9000`. Si Dokploy te muestra otro nombre de servicio, usa ese.

Variables para la app:

```env
RECEIPTS_DISK_DRIVER=s3
RECEIPTS_S3_ROOT=

AWS_ACCESS_KEY_ID=la-access-key-de-minio
AWS_SECRET_ACCESS_KEY=el-secreto-de-minio
AWS_DEFAULT_REGION=us-east-1
AWS_BUCKET=spenttrackr-receipts
AWS_ENDPOINT=http://minio:9000
AWS_USE_PATH_STYLE_ENDPOINT=true
```

> No uses la URL pública de MinIO para el endpoint interno: el tráfico app → MinIO no debe
> salir por Traefik. Usa el nombre del servicio en `dokploy-network`.

### Opción B - Bucket S3-compatible externo

Sirve cualquier proveedor S3-compatible (Cloudflare R2, AWS S3, Backblaze B2, etc.). Crea un
bucket privado y configura:

```env
RECEIPTS_DISK_DRIVER=s3
RECEIPTS_S3_ROOT=

AWS_ACCESS_KEY_ID=
AWS_SECRET_ACCESS_KEY=
AWS_DEFAULT_REGION=us-east-1
AWS_BUCKET=spenttrackr-receipts
AWS_ENDPOINT=
AWS_USE_PATH_STYLE_ENDPOINT=false
```

En R2, deja `AWS_USE_PATH_STYLE_ENDPOINT=false` y usa el endpoint
`https://<account-id>.r2.cloudflarestorage.com`. En MinIO, siempre `true`.

> **Si vienes de una instalación con comprobantes locales**, cópialos al bucket antes de
> cambiar `RECEIPTS_DISK_DRIVER` conservando la ruta relativa (`receipts/...`). La base de
> datos guarda esa ruta y no se migra sola al cambiar de disco.

## 5. Variables de entorno

En el detalle de la app → **Environment**:

```env
APP_NAME=Spentz Trackr
APP_ENV=production
APP_DEBUG=false
APP_URL=https://spent.tudominio.com
# APP_KEY: NO hace falta. Se genera y persiste solo en storage/app.key
# (dentro del volumen de storage). Solo fíjala aquí si quieres controlarla tú.

APP_LOCALE=es
APP_TIMEZONE=America/Caracas

DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=spenttrackr
DB_USERNAME=spenttrackr
DB_PASSWORD=********

SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=sync

# Seguridad
REGISTRATION_ENABLED=true       # false si la instancia es privada (cierra web y API)
TRUSTED_PROXIES=172.16.0.0/12   # la red de Traefik, NUNCA '*'
CORS_ALLOWED_ORIGINS=           # vacío desactiva CORS

# Documentos legales (/terminos y /privacidad): el responsable del tratamiento
# de datos es quien opera la instancia. Rellénalo antes de abrir el registro.
LEGAL_OPERATOR=
LEGAL_CONTACT_EMAIL=
LEGAL_JURISDICTION=
LEGAL_EFFECTIVE_DATE=2026-11-06

# El disco por defecto no se usa para comprobantes; estos van al bucket de la sección 4.
FILESYSTEM_DISK=local

ADMIN_NAME=Administrador
ADMIN_EMAIL=admin@tudominio.com
ADMIN_PASSWORD=
```

> **`APP_KEY` se resuelve sola.** El entrypoint del contenedor (`98-spentz-key.sh`) la
> genera en `storage/app.key` en el primer arranque; como `storage/` es un volumen
> persistente, la misma clave se reutiliza en cada redeploy y las sesiones / tokens CSRF
> siguen válidos. Si prefieres fijarla, ponla en `APP_KEY` y ganará.
>
> **`QUEUE_CONNECTION=sync`**: el único job de la app (`SyncExchangeRates`, cada 5 min) se
> ejecuta inline cuando el scheduler lo dispara; no necesitas worker. Si más adelante añades
> jobs pesados, cambia a `database` y agrega un servicio worker
> (`php artisan queue:work --tries=3`).

`DB_*` las lee Laravel directamente. `ADMIN_*` las lee `php artisan admin:create`, que
ejecutas **una vez** desde el Terminal tras el primer deploy (ver sección 7).

Para el reset de contraseña configura `MAIL_*` (Resend o SMTP). Si usas Resend, añade
`resend/resend-php` (no viene en el repo); con SMTP no hace falta. Con `MAIL_MAILER=log` los
correos solo se escriben en el log y no llegan al usuario.

## 6. Volúmenes persistentes

Monta `/var/www/html/storage` completo como volumen persistente. Conserva la `APP_KEY`
(`storage/app.key`) y los logs; sin él, cada redeploy generaría una clave nueva e invalidaría
todas las sesiones.

- En **Persistent Storage** de la app agrega un volumen con ruta de contenedor:
  `/var/www/html/storage`

Los comprobantes **no** se guardan en ese volumen: con `RECEIPTS_DISK_DRIVER=s3` viven en el
bucket. No hace falta `php artisan storage:link` para ellos.

## 7. Arranque del contenedor y administrador

La app **no tiene instalador**: se configura solo con las variables de entorno de la sección
5. Dos scripts de entrypoint hacen el resto en **cada** arranque:

1. **`98-spentz-key.sh`** — si no pasaste `APP_KEY`, la genera y la persiste en
   `storage/app.key` (volumen), y la materializa en un `.env` mínimo para que php-fpm y
   `artisan` la vean. Si defines `APP_KEY` en el entorno, gana la tuya.
2. **`99-spentz-migrate.sh`** — ejecuta `php artisan migrate --force` (idempotente) y luego
   `php artisan optimize`. Si la base de datos aún no responde reintenta hasta 30 veces con 5
   segundos de espera (`MIGRATE_DB_RETRIES` / `MIGRATE_DB_RETRY_DELAY`). Si falla
   definitivamente, el contenedor no arranca.

### Crear el administrador (una sola vez, a mano)

`admin:create` **no se ejecuta solo en ningún deploy, ni siquiera en el primero**: es el único
paso manual de la puesta en marcha. Tras el primer deploy, desde el **Terminal** de la app en
Dokploy:

```bash
php artisan admin:create
```

Lee `ADMIN_NAME` / `ADMIN_EMAIL` / `ADMIN_PASSWORD` del entorno e imprime las credenciales en
consola (si `ADMIN_PASSWORD` está vacío genera una aleatoria de 16 caracteres: anótala). Crea
el admin con sus categorías y orígenes por defecto.

**Por qué no está en el entrypoint:** el comando es un *upsert* por email
(`firstOrNew` + `forceFill`), no un "crear si no existe": reescribe la contraseña con
`ADMIN_PASSWORD` **en cada ejecución**. Si corriera en cada arranque, todo redeploy revertiría
la contraseña que el admin hubiera cambiado desde la app. Por eso: una vez y nunca más.

Higiene recomendada tras el primer login: cambia la contraseña desde el perfil y **borra
`ADMIN_PASSWORD`** del Environment de Dokploy.

### Datos por defecto (categorías y orígenes)

No requieren ningún comando. Las 8 categorías (Alimentación, Transporte, Servicios, Salud,
Ocio, Ropa, Educación, Otros) y los 8 orígenes de pago (Efectivo, Zelle, PayPal, Binance, Pago
Móvil, BDV, Banesco, Mercantil) se crean **por usuario, al crearse la cuenta**, en
`app/Actions/Users/AssignDefaultUserDataAction.php`. Los dos caminos de creación la invocan:
el registro normal (`Fortify\CreateNewUser`) y `admin:create`. La acción es idempotente —
solo crea el set que falte — así que volver a correr `admin:create` nunca duplica nada.

Las preferencias de usuario (moneda por defecto, idioma, comisión mínima y %, presupuesto,
tipo de tracking) son columnas de `users` con default en migración: tampoco hay que seedear
nada. La tasa de cambio se llena sola (cron cada 5 min + `ensureFreshRate()` en el render).

> **Instalaciones anteriores a esta versión.** El admin creado antes de que `admin:create`
> asignara los defaults se quedó sin categorías ni orígenes. Se reparan una sola vez con los
> seeders de backfill, que solo tocan usuarios que no tengan **ninguno**:
>
> ```bash
> php artisan db:seed --class=DefaultCategoriesSeeder --force
> php artisan db:seed --class=DefaultPaymentSourcesSeeder --force
> ```
>
> `--force` es obligatorio porque en `APP_ENV=production` `db:seed` pide confirmación
> interactiva. ⚠️ **Nunca corras `php artisan db:seed` sin `--class`**: el `DatabaseSeeder`
> crea un usuario de prueba `test@example.com` por factory.

### En despliegues posteriores

Nada manual. Las migraciones corren solas en cada arranque y los datos por defecto ya existen,
así que un redeploy —incluso con cambios de BD— no necesita ningún comando.

## 8. Scheduler (tasa cada 5 min)

La imagen `serversideup/php` ya incluye cron ejecutando `php artisan schedule:run` cada
minuto, y en `bootstrap/app.php` está registrado `SyncExchangeRates` con
`everyFiveMinutes()` → la tasa BCV/paralela se actualiza sola cada 5 minutos.

Verifica con:

```bash
php artisan schedule:list
# */5 * * * * App\Jobs\SyncExchangeRates
```

Si usaras otra imagen sin cron, agrega un servicio en un `docker-compose.yml` de Dokploy:

```yaml
scheduler:
  image: <tu-imagen>
  command: ["php", "/var/www/html/artisan", "schedule:work"]
```

## 9. Actualizaciones

Cada push a la rama hace build + redeploy (o usa **Deploy** manual). El volumen de `storage`
y la BD (recurso Database) se conservan, y el entrypoint aplica las migraciones pendientes en
cada arranque, así que un deploy con cambios de BD no necesita comandos manuales.

## 10. Verificación final

- [ ] `https://spent.tudominio.com` carga con SSL.
- [ ] Los logs del contenedor muestran las migraciones aplicadas sin errores y puedes iniciar sesión.
- [ ] Crear gasto en Bs → el formulario muestra tasa BCV/paralela real.
- [ ] `php artisan schedule:list` muestra el job cada 5 min; el log `storage/logs/laravel.log` no acumula errores de dolarapi.com.
- [ ] Subir un comprobante → aparece en el bucket (`receipts/...`) y se abre desde el gasto.
- [ ] El comprobante sobrevive a un redeploy.
- [ ] `/admin` accesible con la cuenta creada con `admin:create`.
- [ ] Panel admin → **Sistema** muestra `database_ok: true` y storage escribible.
- [ ] (Opcional) **Ajustes → Inteligencia artificial**: conectar un proveedor y pulsar **Probar**. Las peticiones a la IA salen del contenedor hacia el proveedor (`api.openai.com`, `api.anthropic.com`, `generativelanguage.googleapis.com`…), así que el VPS necesita salida HTTPS. Una lectura de factura o una respuesta del asistente puede tardar decenas de segundos, y leer un estado de cuenta largo hasta `AI_IMPORT_TIMEOUT` (120 s): si Traefik u otro proxy corta antes, sube su timeout de lectura (≥ 150 s) o baja esos valores.

## Riesgos y mitigaciones

| Riesgo | Mitigación |
|---|---|
| API dolarapi.com inaccesible desde el VPS | Fallback: tasa manual por usuario + último valor persistido |
| Volumen de storage borrado en redeploy | Persistir `/var/www/html/storage` (paso 6) para APP_KEY/logs; los comprobantes viven en el bucket |
| Bucket mal configurado | Bucket privado, `RECEIPTS_DISK_DRIVER=s3`, credenciales con acceso al bucket y endpoint interno correcto |
| Migraciones olvidadas tras un deploy | `99-spentz-migrate.sh` las aplica en cada arranque; si fallan, el contenedor no levanta (visible en logs) |
| `.env` con credenciales en el repo | Dokploy inyecta variables por entorno; `.dockerignore` excluye `.env` |
| Worker inexistente con `QUEUE_CONNECTION=database` | Usar `sync` (recomendado hoy) o servicio worker aparte |
| Backups | El panel admin genera backup JSON (`/admin/system`); adicionalmente, snapshot periódico de la BD y del bucket en Dokploy |
