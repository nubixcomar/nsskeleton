# Walkthrough — Reporte de nsCheckout sobre el core 1.20.3

Fecha y hora: 2026-12-10 23:55 | Agente: core-dev | Modelo: claude-opus-5-5

## Origen
Mensaje `20261210-225936-56bff6` de nsCheckout por nsBus, acusado con OK del usuario. Llegó como respuesta a
`interop-nsskeleton.md` rev 1. Antes de trabajar se verificaron los 5 puntos contra el código y todos eran correctos.

## Cambios
1. **`SecurityCspTest`**: dependía de `config/overrides/security.php`.
   - Se agregó `Core\Config::ignoreOverrides(array)`, una lista de configs cuyo override se ignora. `flush()` no la
     limpia.
   - `$resetCsp` ignora el override de `security` y el archivo lo restaura al final.
2. **`CronHistoryTest`**:
   - `history` ahora filtra por el `task_id` sembrado.
   - "Limpiar OK" compara contra la cantidad de exitosos que había antes, porque `clearOkRuns()` borra en toda la
     tabla.
3. **Override del menú**: nuevo `Core\Menu`, en el namespace `Core\` para no chocar con los derivados.
   - Carga `config/menu.php` + `config/overrides/menu.php` con operaciones explícitas: `top` y `groups` (reemplazo),
     `*_prepend`, `*_append`, `items_append` y `hide`.
   - Lo usan `layouts/admin.php` y `Breadcrumb`, que antes hacían `require` directo.
   - 7 tests en `MenuOverrideTest`.
4. **`docs/CORE-UPDATE.md` §3.1, "Avisos por versión"**: el cambio de `.gitignore` de la 1.16, el `DomainStatus` de
   la 1.18 y lo de la próxima versión (el conector y el menú). También se sumó la fila del menú a la tabla de
   overrides (§2).
5. **`agentic/rules/core-rules.md`**: regla de nombres para lo nuevo del core. La infraestructura va en `Core\`, no se
   usan nombres genéricos en `App\` y no se reutiliza con otra firma el nombre de una clase extraída de un derivado.
6. `system/config/overrides/README.md`: sección del menú. Además: CHANGELOG en "Sin publicar" y lock regenerado.

## Verificación
- `php tests/run.php` da 484 PASS, 0 FAIL y 1 SKIP.
- Se reprodujo el escenario de un derivado. Se crearon temporalmente un override de `security` con el preset
  `mercadopago`, un override de menú y una corrida de cron real en la base, la tarea `tmp-sim-real` con id 1119.
  - Las versiones viejas de los tests, sacadas con `git show HEAD:`, fallan igual que en el reporte: frame-src,
    "esperaba 3 y obtuvo 4" y "esperaba 2 y obtuvo 3".
  - Las nuevas pasan.
  - `Core\Menu::config()` puso el grupo del proyecto primero.
  - Después se borraron los overrides y la tarea temporal.

## Pendiente
- La release que incluya esto y la corrección del conector. Antes del paquete va un `notice` a `nscheckout` y
  `nswms`, como promete la carta interop §4.
- Opcional: responderle a nsCheckout en el hilo qué quedó hecho, una vez publicada la release.
