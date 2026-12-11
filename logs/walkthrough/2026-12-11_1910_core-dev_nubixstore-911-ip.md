# 2026-12-11 19:10 — core-dev — IP en el error del code 911 (nubixstore API 2.7.0)

## Contexto
`/check-inbox` trajo el NOTICE `20261211-183749-724d57` de nubixstore: desde 13.12.3 (no antes del
2026-12-14), API 2.7.0 con code 911 (IP no habilitada, HTTP 403, IP vista en el campo `IP`) y cambios en
`POST /usuarios/token` (todo rechazo = HTTP 200 + 907, cambia el texto de `msg`).

## Verificación del conector (sin cambios obligatorios)
- El login decide por la presencia de `access_token`; `msg` solo se usa para mostrar el error.
- El token viaja por `Authorization: Bearer`, no por `?access_token=` (no lo alcanza el control por parámetro).
- Un 911 cae como `ok: false` (HTTP 403) y no reintenta; un 903 por cuenta deshabilitada o token
  regenerado ya relogea una vez (corrección de `fdf82b2`).

## Cambio (pedido por el usuario)
- `NubixstoreConnector::errorFrom()`: con `code 911` agrega la IP (`IP` o `ip`) al error:
  `"IP no habilitada (code 911, IP 203.0.113.7)"`.
- Test nuevo en `tests/unit/EcommerceConnectorTest.php` (informa la IP, 2 llamadas, sin relogin).
- `docs/CHANGELOG.md` [Sin publicar] › Agregado; RM-023 suma el 911 al contenido del notice y marca el push hecho.
- `core-lock.json` regenerado (518 archivos core, sin drift).

## Resultado
`php tests/run.php` → 485 PASS / 0 FAIL / 1 SKIP. Sin commit todavía.
