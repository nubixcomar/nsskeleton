# Walkthrough — NubixstoreConnector: regla de éxito y renovación de token

Fecha y hora: 2026-12-10 19:20 | Agente: core-dev | Modelo: claude-opus-5-5

## Origen
El defecto apareció al escribir la carta `interop-nsskeleton.md` para nsBus. Comparando el conector con
`interop-nubixstore.md` §2.3 y con la referencia de la API 2.6.0 (`app-agentic/knowledge/remote/nubixstore/`), el
éxito para nubixstore es `status === 0` y HTTP 2xx. Un token rechazado responde **HTTP 200** con `code 903`
(BUG-513 de nubixstore). `AbstractStoreConnector::request()` marcaba `ok` con cualquier 2xx, así que un error le
llegaba al proyecto derivado como `ok: true`.

## Cambios
- `AbstractStoreConnector`:
  - `isSuccess(int, mixed)`: el hook de éxito. Por defecto es HTTP 2xx, así que los otros drivers no cambian.
  - `normalize()`: extraído de `request()`.
  - `withTransport(callable)`: un transporte HTTP inyectable para tests sin red.
- `NubixstoreConnector`:
  - `isSuccess`: hay éxito con `status` 0, `"0"` o `"EXITO"` (manual 2.1, tiendas con API vieja) y HTTP 2xx. Si el
    cuerpo no trae `status`, un `code` distinto de 900 es error. Un cuerpo que no es JSON (HTML de una redirección,
    BUG-522) nunca es éxito.
  - `errorFrom`: el mensaje incluye `(code N)`.
  - `authed()`: `get`, `post`, `put` y `delete` aseguran el token. Ante un `903` descartan el token, vuelven a
    loguear y reintentan **una** vez. Antes, `put` y `delete` no se autenticaban.
  - `expires_in`: si llega como segundos relativos, se convierte. Antes, ese caso forzaba un login por llamada.
- `tests/unit/EcommerceConnectorTest.php`: 9 tests nuevos con transporte falso.
- `docs/CHANGELOG.md`: va en "Sin publicar", marcado como **observable para los derivados**.
- `core-lock.json`: regenerado, sin drift.

## Verificación
- `php tests/run.php` da 477 PASS, 0 FAIL y 1 SKIP. Antes de este cambio eran 466 PASS y 2 FAIL; esas 2 fallas eran
  el drift del lock, que causaban las carpetas que se movieron.
- `core-manifest.php --check`: sin drift.

## Efecto colateral resuelto
`docs/nsbus/` y `agentic/entregas/` estaban en rutas de core, y el lock y el paquete se arman recorriendo el árbol.
La entrega, que trae el token de nsBus, habría viajado en el próximo paquete de core.
- Se movió `agentic/entregas*` a `C:\Users\marti\nsbus-entregas\`, fuera del repo y de `htdocs`.
- Se movió `docs/nsbus/` a `app-agentic/knowledge/nsbus/`, que es del proyecto y no viaja.

## Pendiente
- Publicar una release con este cambio. Según la carta interop §4, antes del paquete hay que mandar un `notice` con
  `deploy_eta` a `nswms` y `nscheckout`, porque el cambio es observable.
- `API_MANUAL_VERSION` sigue en `2.1`, igual que el manual portado en `agentic/knowledge/nubixstore/`. Actualizarlo a
  2.6.0 es una tarea aparte.
