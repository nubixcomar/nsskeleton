---
code: RM-023
title: v1.21 — conector nubixstore, override del menú y reporte de nsCheckout
status: 🟡 En curso
priority: P2
start_tentative: 2026-12-10
due_tentative: —
version: 1.21.0
briefs: []
plans: []
owner: nubixcomar
created: 2026-12-11
updated: 2026-12-11
---

# RM-023 — v1.21: conector nubixstore, override del menú y reporte de nsCheckout

## Descripción
Release que junta lo que hoy está en `docs/CHANGELOG.md` bajo **[Sin publicar]**:

- **`NubixstoreConnector`:** el éxito pasa a ser `status === 0` con HTTP 2xx, hace relogin ante un `903` y
  autentica `put` y `delete`. Commit `fdf82b2`.
- **Reporte de nsCheckout por nsBus** (`20261210-225936-56bff6`): los tests frágiles, el override del menú
  (`Core\Menu`), los avisos por versión de `CORE-UPDATE.md` §3.1 y la regla de nombres. Commit `4c09b79`.

Es minor (1.21.0) porque agrega puntos de extensión (`config/overrides/menu.php` y `Config::ignoreOverrides`). El
cambio del conector **es observable** para los derivados: lo que antes venía `ok: true` con un error adentro ahora
viene `ok: false`.

## 🔴 Compromisos con nsBus: no publicar el paquete sin esto
Prometido en `interop-nsskeleton.md` §4 y en el acuse a nsCheckout. nsCheckout usa `NubixstoreConnector` desde su
`OrderSync` y dijo que espera el aviso.

**Antes de publicar el paquete** (antes de `build-core-package.php` y de subir `latest.json`):
- [ ] `notice` con `deploy_eta`, dirigido a **`nscheckout,nswms`** y no a `all`. Tiene que decir:
  - qué cambia en el conector: `ok` según `status === 0`, el relogin ante un `903` y `put`/`delete`
    autenticados;
  - qué tiene que revisar el derivado: el código que lee `data` sin mirar `ok`;
  - el override del menú y la remisión a `CORE-UPDATE.md` §3.1;
  - la versión y la fecha.
- [ ] Mostrarle el texto al usuario y publicarlo **con su OK**: el bus no borra nada.
- [ ] No publicar el paquete antes del `deploy_eta`.

**Después de publicar la release:**
- [ ] Responderle a nsCheckout en el hilo de `20261210-225936-56bff6` qué quedó hecho y en qué versión.
- [ ] Publicar una revisión de `interop-nsskeleton.md` que cambie "versión siguiente a 1.20.3" por el número real y
      actualice el "core vigente" del encabezado. La fuente está en `app-agentic/knowledge/nsbus/`.

## Pendiente técnico
- [ ] Pushear `main` y las ramas `feat/nsbus-check-inbox` (ya mergeada) y `fix/core-reporte-nscheckout`. El push
      falla con 403 hasta que se renueve la credencial de GitHub.
- [ ] Decidir si `bin/` (el cliente del bus) y `app-agentic/{skills/check-inbox,knowledge/nsbus}` deben quedar
      afuera del paquete completo y de `/nuevo-proyecto`. Hoy viajan: no hay secretos, porque el `.env` se excluye,
      pero un proyecto nuevo heredaría `/check-inbox` y la carta de nsSkeleton.

## Dependencias
- Credencial de GitHub renovada, para el push.

## Briefs y planes vinculados
| Código | Nombre | Estado |
|--------|--------|--------|
| — | Correcciones chicas, sin brief ni plan | — |

## Historial de re-planificación
| Fecha | Cambio (de → a) | Motivo |
|-------|-----------------|--------|
| 2026-12-11 | — → RM-023 | Registrar la release y los compromisos con nsBus |
