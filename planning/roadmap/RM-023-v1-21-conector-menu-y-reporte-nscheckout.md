---
code: RM-023
title: v1.21 — conector nubixstore, override del menú y reporte de nsCheckout
status: ✅ Entregado
priority: P2
start_tentative: 2026-12-10
due_tentative: —
version: 1.21.0
briefs: []
plans: []
owner: nubixcomar
created: 2026-12-11
updated: 2026-12-16
---

# RM-023 — v1.21: conector nubixstore, override del menú y reporte de nsCheckout

## Descripción
Release que junta lo que hoy está en `docs/CHANGELOG.md` bajo **[Sin publicar]**:

- **`NubixstoreConnector`:** el éxito pasa a ser `status === 0` con HTTP 2xx, hace relogin ante un `903` y
  autentica `put` y `delete`. Commit `fdf82b2`. Además, el error del `code 911` (API 2.7.0 de nubixstore: IP no
  habilitada) informa la IP que vio la tienda.
- **Reporte de nsCheckout por nsBus** (`20261210-225936-56bff6`): los tests frágiles, el override del menú
  (`Core\Menu`), los avisos por versión de `CORE-UPDATE.md` §3.1 y la regla de nombres. Commit `4c09b79`.
- **Segundo reporte de nsCheckout** (`20261211-195746-fa5544`): el cron corre también las tareas atrasadas
  (`next_run_at <= now`), así funciona con un master por URL cada N minutos; marca **Atrasada** en `/admin/cron`.

Es minor (1.21.0) porque agrega puntos de extensión (`config/overrides/menu.php` y `Config::ignoreOverrides`). El
cambio del conector **es observable** para los derivados: lo que antes venía `ok: true` con un error adentro ahora
viene `ok: false`.

## 🔴 Compromisos con nsBus: no publicar el paquete sin esto
Prometido en `interop-nsskeleton.md` §4 y en el acuse a nsCheckout. nsCheckout usa `NubixstoreConnector` desde su
`OrderSync` y dijo que espera el aviso.

**Antes de publicar el paquete** (antes de `build-core-package.php` y de subir `latest.json`):
- [x] `notice` con `deploy_eta`, dirigido a **`nscheckout,nswms`** — enviado 2026-12-11 (`20261211-202428-0bb88c`, eta 2026-12-12) y no a `all`. Tiene que decir:
  - qué cambia en el conector: `ok` según `status === 0`, el relogin ante un `903`, `put`/`delete`
    autenticados y la IP en el error del `911`;
  - qué tiene que revisar el derivado: el código que lee `data` sin mirar `ok`;
  - el override del menú y la remisión a `CORE-UPDATE.md` §3.1;
  - el cron: corre también las tareas atrasadas, y quien escribió ventanas para atrapar el tick (nsCheckout:
    `0-9,30-39 * * * *`, `0-9 1 * * *`) tiene que volverlas a expresiones normales al actualizar;
  - la versión y la fecha.
- [x] Mostrarle el texto al usuario y publicarlo **con su OK**: el bus no borra nada.
- [x] No publicar el paquete antes del `deploy_eta` (la fecha, 2026-12-12, ya pasó; acusó nscheckout, nswms todavía no).

**Después de publicar la release:**
- [x] Responderle a nsCheckout en los hilos de `20261210-225936-56bff6` (tests, menú) y `20261211-195746-fa5544`
      (cron) qué quedó hecho y en qué versión. Hecho 2026-12-16 en un solo mensaje: `20261216-222423-69aae4`.
- [x] Publicar una revisión de `interop-nsskeleton.md` que cambie "versión siguiente a 1.20.3" por el número real y
      actualice el "core vigente" del encabezado. La fuente está en `app-agentic/knowledge/nsbus/`. Hecho 2026-12-16: rev 2 (1.1.0).

## Pendiente técnico
- [x] Pushear `main` (2026-12-11, con la credencial renovada; las ramas se mergearon y se borraron).
- [x] (Resuelto en 1.21.0: se excluyen.) Decidir si `bin/` (el cliente del bus) y `app-agentic/{skills/check-inbox,knowledge/nsbus}` deben quedar
      afuera del paquete completo y de `/nuevo-proyecto`. Hoy viajan: no hay secretos, porque el `.env` se excluye,
      pero un proyecto nuevo heredaría `/check-inbox` y la carta de nsSkeleton.

## Dependencias
- Ninguna pendiente.

## Briefs y planes vinculados
| Código | Nombre | Estado |
|--------|--------|--------|
| — | Correcciones chicas, sin brief ni plan | — |

## Historial de re-planificación
| Fecha | Cambio (de → a) | Motivo |
|-------|-----------------|--------|
| 2026-12-11 | — → RM-023 | Registrar la release y los compromisos con nsBus |
