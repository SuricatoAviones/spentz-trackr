# Spentz Trackr — Documentación del Proyecto

Aplicación web de control de gastos e ingresos multi-moneda (USD, Bs, USDT) para Venezuela,
open-source y auto-hospedable.
Stack: Laravel 13 + Inertia v3 + React 19 + Tailwind 4 + shadcn/ui, sobre MySQL /
PostgreSQL en producción (SQLite solo local/tests). Despliegue soportado: Laravel Cloud y
Dokploy, con los comprobantes en un bucket S3-compatible. Incluye PWA, API REST y panel de
administración.

El `README.md` de la raíz del repo es el punto de entrada para usuarios; estos documentos
son la referencia técnica y de producto.

## Índice de documentos

| Documento | Descripción |
|---|---|
| [01-vision-y-alcance.md](01-vision-y-alcance.md) | Visión, objetivos, decisiones de producto y alcance |
| [02-casos-de-uso.md](02-casos-de-uso.md) | Actores, casos de uso detallados y diagramas |
| [03-modelo-de-datos.md](03-modelo-de-datos.md) | Entidades, relaciones y diagrama ER |
| [04-arquitectura.md](04-arquitectura.md) | Arquitectura técnica, flujos y decisiones (ADRs) |
| [05-reportes.md](05-reportes.md) | Dashboard, reportes y exportación |
| [06-despliegue-laravel-cloud.md](06-despliegue-laravel-cloud.md) | Despliegue en Laravel Cloud (MySQL/Postgres + Object Storage) |
| [07-roadmap.md](07-roadmap.md) | Fases de implementación y PWA |
| [08-panel-admin.md](08-panel-admin.md) | Panel admin: módulos, rutas, auditoría y backup |
| [09-despliegue-dokploy.md](09-despliegue-dokploy.md) | Despliegue en VPS con Dokploy (Docker + Traefik + MinIO/S3) |
| [10-multilenguaje.md](10-multilenguaje.md) | Planificación ES/EN: decisiones, fases y alcance |
| [11-seguridad.md](11-seguridad.md) | Controles de seguridad, endurecimiento del despliegue y páginas legales |
| [12-tarjetas-de-credito.md](12-tarjetas-de-credito.md) | Módulo de tarjetas: ciclo de corte, saldo híbrido y por qué el pago no es un gasto |
