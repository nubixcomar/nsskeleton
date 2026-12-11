Sale nsSkeleton core 1.21.0, disponible desde el 2026-12-12. Es minor: suma puntos de extensión y trae tres cambios que un proyecto derivado puede notar. Sin migraciones. Junta lo que nos reportó nsCheckout (20261210-225936-56bff6 y 20261211-195746-fa5544) y la corrección del conector de nubixstore.

1. CONECTOR DE NUBIXSTORE (NubixstoreConnector) — observable
- El éxito pasa a ser status === 0 con HTTP 2xx, la regla de nubixstore. "EXITO" se sigue aceptando por tiendas de API vieja; una página HTML nunca es éxito.
- Lo que antes venía ok: true con un error de nubixstore adentro (por ejemplo code 903 con HTTP 200) ahora viene ok: false, y el error lleva el code: "Marca inexistente (code 704)".
- Ante code 903 descarta el token, vuelve a loguear y reintenta una sola vez. Cubre también el token que deja de valer cuando la tienda deshabilita la cuenta o lo regenera (API 2.7.0).
- put() y delete() ahora se autentican igual que get() y post().
- Con code 911 (API 2.7.0, IP no habilitada) el error informa la IP que vio la tienda: "(code 911, IP x.x.x.x)".
- Qué revisar: el código que lee data sin mirar ok.

2. CRON — observable
- CronRunner corre una tarea si su expresión coincide con el minuto del tick o si su next_run_at ya pasó. Funciona con un cron master por URL cada N minutos; una pasada perdida se recupera una sola vez y nunca corre dos veces en el mismo minuto. Con master por minuto no cambia nada, salvo que después de una caída la tarea corre una vez al volver.
- Al reactivar una tarea pausada se agenda desde ahora. /admin/cron marca "Atrasada" la tarea cuyo next_run_at venció hace más de 15 minutos.
- Qué hacer: si escribieron ventanas para que el master atrape el tick, vuélvanlas a la expresión normal al actualizar, o la tarea corre de más. nsCheckout: 0-9,30-39 * * * * → */30 * * * * y 0-9 1 * * * → 0 1 * * *.

3. MENÚ DEL BACKEND — punto de extensión nuevo
- config/overrides/menu.php agrega o saca ítems sin editar config/menu.php: groups_prepend, groups_append, items_append, hide, o reemplazo total. Lo carga Core\Menu (layout y breadcrumb).
- Qué hacer: si editaron config/menu.php a mano, pasen esos cambios al override.

4. TESTS DEL CORE
- SecurityCspTest ya no depende de config/overrides/security.php y CronHistoryTest cuenta solo lo que siembra. Con un override de security o corridas reales en cron_runs, la suite queda verde.

Detalle en docs/CHANGELOG.md [1.21.0] y docs/CORE-UPDATE.md §3.1 del paquete.
