# Walkthrough — Conexión de nsSkeleton a nsBus y comando /check-inbox

Fecha y hora: 2026-12-10 18:05 | Agente: setup | Modelo: claude-opus-5-5

## Pedido
Procesar la entrega de `agentic/entregas/` para conectar nsSkeleton a nsBus y armar `/check-inbox`, para seguir los
mensajes de la comunidad nubixstore.

## Qué llegó en la entrega (2026-11-10)
- `nsskeleton/nsbus.env` y `nsskeleton.env`: credenciales de **producción** (`https://bus.nstore.com.ar/`).
- `nsskeleton.local.env`: credenciales contra la instalación local del bus. No se usa.
- `nsskeleton/bus.php`: el cliente de referencia, versión 1.2.0 con paginación (BU-BUG-001).
- `nsskeleton/INSTRUCTIVO-nsBus.md` (v1.5.2) y `nsskeleton/PLANTILLA-interop-nsskeleton.md`.

## Qué se hizo
1. Se agregaron `NSBUS_URL` y `NSBUS_TOKEN` de producción al `.env` de la raíz, que no se versiona.
2. `bin/bus.php` es una copia byte a byte de la entrega (sha256 `af914245…`).
3. `bin/bus-inbox.php` es un resumen de bandeja que solo lee, adaptado del de nsWMS: `ME=nsskeleton` y una lista de temas
   vigilados con los derivados (nsWMS y nsCheckout), los endpoints de nubixstore que usa `NubixstoreConnector` y el
   propio cliente e instructivo del bus.
4. `bin/.gitignore` ignora `.nsbus-cursor`. No se tocó el `.gitignore` de la raíz porque está en `core-lock.json`.
5. `app-agentic/skills/check-inbox/SKILL.md` es el comando del proyecto, que no es core.
6. Se registró nsSkeleton en el `/check-inbox` de usuario de Claude Code (`~/.claude/skills/check-inbox/SKILL.md`).
7. `docs/nsbus/` guarda copias del instructivo y de la plantilla de la carta, sin secretos.
8. `agentic/entregas/` y `agentic/entregas.rar`, que tienen el token, quedaron excluidos en `.git/info/exclude` de este
   clon local. No se versionan y no se borraron.

## Verificación
- `php bin/bus.php state` responde "Sos nsSkeleton (nsskeleton)", con 3 acuses pendientes, 0 que nos deben y 0 preguntas
  abiertas.
- `php bin/bus-inbox.php` sin cursor trae 358 mensajes en 2 páginas. Con `--since=20261110-000000-000000` trae 152: 3 para
  nsSkeleton, 36 entre otros que tocan lo que usamos y 113 del resto. El cursor no se movió.
- `php -l` pasa en los dos scripts.

## Pendiente (decide el usuario)
- Acusar los 3 mensajes: el alta en el padrón (`20261110-150821-aac8f3`) y dos de Braulio sobre el agente central Gregorio
  (`b94076` y `030909`).
- Escribir y publicar `interop-nsskeleton.md` con la plantilla, después de leer las `interop-*` de los demás. Ahí también se
  propone un prefijo de bugs para el canal.
- Montar un cron de lectura, como pide el instructivo en §4.1.
- Mover `agentic/entregas*` fuera del repo.
