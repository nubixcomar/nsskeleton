# 2026-12-11 20:50 — core-dev — Cron: recuperación por next_run_at (reporte nsCheckout)

## Contexto
Mensaje de nsCheckout por nsBus `20261211-195746-fa5544` (acusado con OK del usuario): con el cron master
por URL cada 10 minutos (ticks a los :x8), `CronRunner::runDue()` solo corría tareas cuyo minuto coincidía
con el tick (`CronExpression::isDue`). `0 1 * * *` y `*/59` corrían 0 veces por día; la remisión de pedidos
de nsCheckout estuvo frenada desde el 9-12. `next_run_at` se guardaba pero no se usaba.
Reproducido: con el criterio viejo y ticks a los :x8, `0 1 * * *` → 0, `*/59` → 0, `* * * * *` → 144.
Además, la propia pantalla del master sugiere `*/5 * * * * curl ...`.

## Cambio
- `CronRunner::shouldRun($task, $now)`: corre si coincide el minuto **o** si `next_run_at <= now`; nunca dos
  veces en el mismo minuto. runTask() ya recalcula `next_run_at` desde el tick → varias pasadas perdidas se
  recuperan con una corrida.
- `runDue()`: una tarea sin `next_run_at` (sembrada por SQL) se agenda en el primer tick, sin correr.
- `CronController::toggle()`: al reactivar, reagenda desde ahora (una tarea pausada hace días no corre de golpe).
- `CronRunner::isOverdue()` + marca **Atrasada** en `/admin/cron` si `next_run_at` venció hace > 15 min.
- Tests: `tests/unit/CronCatchUpTest.php` (9, simulan un día de ticks cada 10 y cada 1 minuto) y 1 de
  integración en `tests/feature/CronJobTest.php` (itDb: pausa las tareas reales dentro de la transacción).
- Docs: `core-manual.md` (CronRunner y cron master por URL), CHANGELOG [Sin publicar], CORE-UPDATE §3.1
  (volver las ventanas a expresiones normales), RM-023 (contenido del notice y respuesta en el hilo).

## Resultado
`php tests/run.php` → 495 PASS / 0 FAIL / 1 SKIP; core-lock regenerado sin drift. Sin commit todavía.
