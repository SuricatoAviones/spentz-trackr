<div align="center">

# Spentz Trackr

**Control de gastos e ingresos multi-moneda (USD · Bs · USDT), _open source_ y auto-hospedable.**

Pensado para Venezuela, donde conviven tres monedas y la tasa de cambio se mueve todos los días.

[![Tests](https://github.com/SuricatoAviones/spentz-trackr/actions/workflows/tests.yml/badge.svg)](https://github.com/SuricatoAviones/spentz-trackr/actions/workflows/tests.yml)
[![Latest release](https://img.shields.io/github/v/release/SuricatoAviones/spentz-trackr?display_name=tag&sort=semver)](https://github.com/SuricatoAviones/spentz-trackr/releases)
[![License: MIT](https://img.shields.io/badge/license-MIT-green.svg)](LICENSE)
[![PHP 8.4+](https://img.shields.io/badge/PHP-8.4%2B-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![Laravel 13](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)](https://laravel.com/)

</div>

---

## ¿Qué es?

Spentz Trackr es una aplicación web que respondes de un vistazo:
**¿cuánto gasté y cuánto gané este mes, en USD y en USDT?**

Es **software libre** (licencia MIT): clonas el repositorio, lo instalas en tu propio
servidor y tus datos financieros nunca salen de ahí. No hay SaaS, no hay cuenta central, no
hay telemetría.

## ¿Cómo funciona?

El problema que resuelve: si registras un gasto en bolívares hoy y consultas el reporte
dentro de tres meses, la tasa ya cambió y el "equivalente en dólares" que ves sería falso.

Spentz Trackr **congela la conversión en el momento de la transacción**:

```
Gasto: 280 Bs  ·  tasa del día: 28,00 Bs/USD  ·  comisión pago móvil: 14 Bs
        └── se guarda para siempre: exchange_rate = 28.0000
                                    usd_amount   = (280 + 14) / 28 = 10.50
                                    usdt_amount  = 10.50   (USDT ≈ 1:1 con USD)
```

A partir de ahí, **los reportes nunca recalculan** con la tasa actual. Un gasto de agosto
vale lo que valía en agosto.

Alrededor de esa idea:

- **Tres monedas** por transacción: USD, Bs y USDT. Un gasto puede incluso ser **mixto**
  (parte en Bs, parte en USDT) y cada porción congela su propia tasa.
- **Tasa Bs/USD automática** desde [ve.dolarapi.com](https://ve.dolarapi.com) (BCV y
  paralelo), sincronizada cada 5 minutos, con override manual por día.
- **Comisiones de pago móvil / transferencia**: `max(mínimo, monto × %)`, configurable.
- **Gastos, ingresos, metas de ahorro y pagos recurrentes**, con presupuesto mensual
  global y por categoría.
- **Reportes** con exportación CSV, **API REST** (tokens Sanctum + OpenAPI) y
  **panel de administración** multiusuario.
- **Estado de cuenta** por periodo: movimientos con neto acumulado, desgloses, CSV e
  impresión.
- **Asistente de IA con tu propia clave** (OpenAI, Claude, Gemini, Mistral, Groq, DeepSeek,
  OpenRouter, OpenCode u Ollama): lee facturas y comprobantes para rellenar el gasto,
  importa de una vez los movimientos de un estado de cuenta bancario (PDF o capturas),
  responde preguntas sobre tus finanzas, arma estados de cuenta y propone gastos que tú
  confirmas.
  Las cifras las calcula la app; la IA solo las interpreta.
- **PWA** instalable, interfaz en **español e inglés**, 2FA y passkeys.

## Instalación

Spentz Trackr **no tiene instalador**: se configura con variables de entorno, como cualquier
proyecto Laravel. Para producción solo se soportan dos destinos: **Laravel Cloud** y
**Dokploy**. SQLite queda para desarrollo y tests; en producción usa MySQL 8 o PostgreSQL.
Los comprobantes van a un bucket S3-compatible: Object Storage (R2) en Laravel Cloud, o
MinIO/S3/R2 en Dokploy.

### 1 · Laravel Cloud

1. Conecta el repositorio y elige PHP 8.5.
2. Adjunta una base **Laravel MySQL 8.4** o **Serverless Postgres** y define
   `DB_CONNECTION=mysql|pgsql`.
3. Adjunta un bucket privado con **disk name** `receipts`.
4. Build: `composer install --no-dev`, `npm ci`, `npm run build`, `php artisan optimize`.
   Deploy: `php artisan migrate --force`.
5. Activa el **Scheduler** y ejecuta una vez `php artisan admin:create` desde **Commands**.

Guía completa, variables y health checks:
[`docs/06-despliegue-laravel-cloud.md`](docs/06-despliegue-laravel-cloud.md).

### 2 · Dokploy (VPS + Docker)

1. Instala Dokploy en el VPS y conecta el repo con build por **Dockerfile**.
2. Crea una base MySQL/PostgreSQL en el mismo proyecto.
3. Crea un bucket privado: plantilla **MinIO** de Dokploy o un S3-compatible externo.
4. Configura `RECEIPTS_DISK_DRIVER=s3` y las variables `AWS_*`; monta
   `/var/www/html/storage` como volumen para `APP_KEY` y logs.
5. Tras el deploy, ejecuta una vez `php artisan admin:create` desde el terminal.

Guía completa, MinIO y variables:
[`docs/09-despliegue-dokploy.md`](docs/09-despliegue-dokploy.md).

### Actualizar

Haz push a `main`: Laravel Cloud y Dokploy reconstruyen y redespliegan. En Dokploy las
migraciones corren en el arranque; en Cloud van en el deploy command
(`php artisan migrate --force`).

## Desarrollo

```bash
git clone https://github.com/SuricatoAviones/spentz-trackr.git
cd spentz-trackr
composer install && npm install
cp .env.example .env && php artisan key:generate
php artisan migrate         # SQLite por defecto (database/database.sqlite)
composer run dev            # serve + queue:listen + vite
```

```bash
php artisan test --compact                 # Pest
composer run ci:check                      # eslint + prettier + tsc + phpstan + pint + tests
vendor/bin/pint --dirty                    # formateo PHP
```

> En local puede hacer falta subir `memory_limit` en `php.ini` para correr toda la suite y
> PHPStan; en CI es ilimitado.

Para probar el stack Docker en local (no es un destino de producción):
`cp .env.docker .env && docker compose up -d --build`, y después
`docker compose exec app php artisan admin:create`.

## Stack

Laravel 13 (PHP 8.4+) · Inertia v3 · React 19 · Tailwind 4 · shadcn/ui · Wayfinder ·
Sanctum · Scramble · Pest / Larastan / Pint. Base de datos MySQL 8 o PostgreSQL 12+ en
producción; SQLite solo para desarrollo y tests.

## Documentación

Índice en [`docs/README.md`](docs/README.md). Para trabajar en el código, empieza por
[`docs/04-arquitectura.md`](docs/04-arquitectura.md) (contiene los ADRs) y las reglas de
`.ai/rules/`.

## Contribuir

Issues, discussions y pull requests son bienvenidos. Lee **[CONTRIBUTING.md](CONTRIBUTING.md)**
antes de empezar: explica cómo levantar el proyecto, qué comprueba `composer run ci:check` y
—lo más útil— dónde están las reglas del repositorio, que documentan por qué las cosas son
como son. Al participar aceptas el **[código de conducta](CODE_OF_CONDUCT.md)**.

El proyecto se desarrolla en español; la aplicación es bilingüe (ES/EN). Para preguntas de
instalación o ideas abiertas usa **[Discussions](https://github.com/SuricatoAviones/spentz-trackr/discussions)**.

## Seguridad

¿Encontraste un fallo? **No abras un issue público.** Ver **[SECURITY.md](SECURITY.md)**.

## Versiones

Las versiones publicadas están en **[CHANGELOG.md](CHANGELOG.md)** y siguen SemVer. Si
auto-hospedas, sitúate en un tag (`git checkout v1.3.0`) en vez de seguir `main`: sabrás qué
tienes y qué cambia al actualizar. Las entradas marcadas **⚠ Acción requerida** piden algo de
tu parte.

## Licencia

[MIT](LICENSE).
