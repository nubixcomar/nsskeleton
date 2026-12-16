---
code: RM-026
title: v1.24 — updates sin sorpresas
status: 💡 Idea
priority: P2
start_tentative: 2027-02-01
due_tentative: 2027-02-26
version: 1.24.0
briefs: []
plans: []
owner: nubixcomar
created: 2026-12-16
updated: 2026-12-16
---

# RM-026 — v1.24 — updates sin sorpresas

## Descripción
Que actualizar el core no dependa de leer el CHANGELOG entero ni deje la suite de tests del derivado en rojo para siempre.

## Objetivo y valor
Cada update muestra qué hay que hacer (y lo detecta cuando puede), las ediciones locales del core quedan declaradas, y el cron de producción se puede comparar con el del repo.

## Alcance macro
- **Incluye:**
- **D1 · acciones al actualizar:** sección por versión legible por máquina (tipo, detección automática, texto); el updater la muestra en el dry-run y la pantalla "Actualizar core" la presenta como checklist.
- **D2 · ediciones locales declaradas:** en `core-lock`, con motivo y hash; el test de drift pasa si coincide con lo declarado; el updater las lista en cada dry-run.
- **D3 · choques de nombres:** el core no introduce clases en espacios de nombres que usan los proyectos; código del proyecto en `app/` con espacio propio desde la instalación; el updater detecta el choque en el dry-run. (La regla de nombres ya está en `core-rules.md` desde 1.21.)
- **C1 · cron declarado en código:** `config/cron.php` con override en `app/` + `cron:sync --dry-run`; las tareas editadas desde el admin quedan "ajustadas a mano" y el sync no las toca. Usa `CronTask::reschedule()` de RM-024.
- **No incluye:** Deploy y canal de operaciones (RM-025).

## Dependencias
- Origen: Auditoría 2 de nsCheckout (nsBus `20261216-002759-c76b5c`, acusada el 2026-12-16). Texto completo en `app-agentic/knowledge/nsbus/pedidos/2026-12-16-auditoria-2-nscheckout.md`.

## Hitos
| Hito | Fecha tentativa | Estado |
|------|-----------------|--------|
| Brief | 2027-02-01 | 📋 |
| Release 1.24.0 | 2027-02-26 | 📋 |

## Briefs y planes vinculados
| Código | Nombre | Estado |
|--------|--------|--------|
| — | — | — |

## Historial de re-planificación
| Fecha | Cambio (de → a) | Motivo |
|-------|-----------------|--------|
| 2026-12-16 | — → RM-026 | Backlog propuesto por la auditoría 2 de nsCheckout |

## Notas
- C1 depende de C2 (RM-024).
