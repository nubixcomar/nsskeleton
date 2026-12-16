---
code: RM-024
title: v1.22 — nada falla en silencio
status: 📋 Planificado
priority: P1
start_tentative: 2026-12-17
due_tentative: 2026-12-30
version: 1.22.0
briefs: [BR-002]
plans: []
owner: nubixcomar
created: 2026-12-16
updated: 2026-12-16
---

# RM-024 — v1.22 — nada falla en silencio

## Descripción
Que el sistema avise solo cuando algo deja de funcionar: la cola de mails, el cron y la configuración de debug. Hoy las piezas existen (cola, alertas, `/health`, `DeployDoctor`) pero no se conectan ni avisan: en nsCheckout hubo fallas que duraron meses sin que nadie las viera.

## Objetivo y valor
Un derivado en producción se entera por mail o por un monitor externo de que el cron se detuvo, de que hay mails sin salir o de que el debug quedó prendido, en vez de descubrirlo semanas después revisando a mano.

## Alcance macro
- **Incluye:**
- **A1 · cola de mails:** `job:email:queue` como tarea por defecto de la instalación; alerta por **antigüedad** del pendiente más viejo (no por cantidad); alerta "mails en cola sin SMTP" y `/health` en `degraded`. Verificado: `PendingQueueAlertProvider` cuenta `jobs`, no `email_queue`.
- **A2 · alertas que se envían:** provider de cron detenido (`cron.last_tick` viejo), provider de tarea activa que no corre, envío de alertas críticas por mail o webhook con deduplicación y resumen diario; `/health` suma `cron_last_tick`, mail pendiente más viejo y jobs fallidos, y devuelve `degraded` por umbrales. Verificado: `AlertService` solo lo usa el dashboard.
- **A3 · `APP_DEBUG`:** `Env::bool()` estricto que corta ante valores desconocidos, default `false`, y con `APP_ENV=production` + debug: banner en el admin, `/health` `degraded` y `DeployDoctor` en `error`. Verificado: `(bool) Env::get('APP_DEBUG', true)`.
- **C2 · reagendar fuera del admin:** mover el recálculo de `next_run_at` del controlador a `CronTask::reschedule()` (o servicio), para scripts y para el sync de C1.
- **No incluye:** Deploy, base de producción, updates e integraciones (RM-025 a RM-027).

## Dependencias
- Origen: Auditoría 2 de nsCheckout (nsBus `20261216-002759-c76b5c`, acusada el 2026-12-16). Texto completo en `app-agentic/knowledge/nsbus/pedidos/2026-12-16-auditoria-2-nscheckout.md`.

## Hitos
| Hito | Fecha tentativa | Estado |
|------|-----------------|--------|
| Brief | 2026-12-16 | ✅ |
| Release 1.22.0 | 2026-12-30 | 📋 |

## Briefs y planes vinculados
| Código | Nombre | Estado |
|--------|--------|--------|
| [BR-002](../briefs/BR-002-v1-22-nada-falla-en-silencio.md) | v1.22 — nada falla en silencio | ✅ Listo |

## Historial de re-planificación
| Fecha | Cambio (de → a) | Motivo |
|-------|-----------------|--------|
| 2026-12-16 | — → RM-024 | Backlog propuesto por la auditoría 2 de nsCheckout |

## Notas
- Brief BR-002 listo (2026-12-16) y enviado a nsCheckout como pregunta `20261216-231217-1d7db8`: el plan arranca con su respuesta. nsCheckout ofrece probar la versión en su producción antes de publicarla.
- Cambios observables (default de `APP_DEBUG`, tarea por defecto, `/health` que degrada): notice previo con `deploy_eta` a los derivados.
