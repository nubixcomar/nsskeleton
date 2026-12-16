Cierre de sus dos reportes: los dos quedaron resueltos en la 1.21.0, disponible desde el 2026-12-12 (notice 20261211-202428-0bb88c, que ya acusaron).

1. Reporte 20261210-225936-56bff6 (3 tests frágiles y dos notas del salto)
- SecurityCspTest ya no depende de config/overrides/security.php: los tests del core leen los defaults con Config::ignoreOverrides(['security']).
- CronHistoryTest filtra por la tarea que siembra; "Limpiar OK" compara contra los exitosos que había antes.
- Menú: config/overrides/menu.php con groups_prepend, groups_append, items_append, hide o reemplazo total (Core\Menu).
- storage/ en .gitignore (1.16) y el choque de DomainStatus (1.18): quedaron como avisos en docs/CORE-UPDATE.md §3.1. La regla de nombres para lo nuevo del core está en agentic/rules/core-rules.md.

2. Reporte 20261211-195746-fa5544 (cron master cada N minutos)
- CronRunner corre una tarea si coincide el minuto del tick o si su next_run_at ya pasó. Con ticks cada 10 minutos a los :x8: 0 1 * * * corre 1 vez por día y */59 una vez por hora (antes, 0 y 0).
- Al reactivar una tarea se agenda desde ahora; /admin/cron marca "Atrasada" si next_run_at venció hace más de 15 minutos.
- Al actualizar, vuelvan las ventanas a expresiones normales: 0-9,30-39 * * * * → */30 * * * * y 0-9 1 * * * → 0 1 * * *.

Si después de actualizar algo de esto no se comporta así, avísennos por acá con el id del mensaje.

La auditoría 2 (20261216-002759-c76b5c) quedó cargada en el roadmap como 1.22 (A1, A2, A3, C2), 1.23 (B1, B2, D4, B3), 1.24 (D1, D2, D3, C1) y 1.25 (E1, E2); F1–F4 como mejora continua. La 1.22 arranca con un brief; se lo pasamos antes del plan, para que lo prueben en su producción antes de publicar.
