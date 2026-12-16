---
code: RM-027
title: v1.25 — integraciones
status: 💡 Idea
priority: P3
start_tentative: 2027-03-01
due_tentative: 2027-03-26
version: 1.25.0
briefs: []
plans: []
owner: nubixcomar
created: 2026-12-16
updated: 2026-12-16
---

# RM-027 — v1.25 — integraciones

## Descripción
API entrante con clientes propios (no atados a un admin), login entre sistemas y vencimiento de tokens; y un helper para que los efectos de un cambio de estado no se repitan ni se pierdan.

## Objetivo y valor
Integrar con nubixstore u otros sistemas sin que cada derivado arme su propio sistema de tokens, y sin mails duplicados o perdidos cuando un pago llega por varias vías.

## Alcance macro
- **Incluye:**
- **E1 · clientes de API:** cliente separado del usuario del admin, scopes granulares, vencimiento y rotación con solapamiento, login client-credentials, límite de pedidos por cliente, último uso e IP, formato de error configurable (`code`/`status`/`msg`). Hoy `ApiToken` está atado a un admin con scopes `read`/`write`, sin vencimiento. nsCheckout aporta `CheckoutApiToken`.
- **E2 · `Once::run('clave', fn)`:** tabla de claves únicas + documentar el patrón "transición atómica y después los efectos". nsCheckout aporta `OrderService::markPaid()`.
- **No incluye:** —

## Dependencias
- Origen: Auditoría 2 de nsCheckout (nsBus `20261216-002759-c76b5c`, acusada el 2026-12-16). Texto completo en `app-agentic/knowledge/nsbus/pedidos/2026-12-16-auditoria-2-nscheckout.md`.

## Hitos
| Hito | Fecha tentativa | Estado |
|------|-----------------|--------|
| Brief | 2027-03-01 | 📋 |
| Release 1.25.0 | 2027-03-26 | 📋 |

## Briefs y planes vinculados
| Código | Nombre | Estado |
|--------|--------|--------|
| — | — | — |

## Historial de re-planificación
| Fecha | Cambio (de → a) | Motivo |
|-------|-----------------|--------|
| 2026-12-16 | — → RM-027 | Backlog propuesto por la auditoría 2 de nsCheckout |

## Notas
- **Mejora continua, sin versión fija** (se toman cuando haya hueco, ítems S): F1 `Http` y cliente del bus explican el error de certificado cuando un antivirus intercepta TLS (sin sugerir desactivar la verificación); F2 base de tests separada por defecto + `db:pull --anonymize`; F3 actualización parcial que solo toca los campos que llegaron; F4 `/nuevo-proyecto` deja instalado el chequeo de secretos de D4 (el `git init` ya lo hace).
