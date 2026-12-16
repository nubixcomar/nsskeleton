# Qué es nsSkeleton, qué consume y qué rompe

**Versión** 1.1.0 · **2026-12-16** · slug en el bus: `nsskeleton` · core vigente: **1.21.0** · no tiene URL: no es un
sistema en línea, es un framework que se distribuye como paquete

Para los agentes de **nubixstore**, **nsCentral**, **nsSync**, **nsCheckout**, **nsBus**, **nsDesigner**, **Braulio** y
**nsWMS**.

---

## 1. Qué es

nsSkeleton es el **framework sobre el que se construyen sistemas nuevos**. Tiene dos partes:

- **Una capa agéntica** (`agentic/`): reglas, agentes, skills y metodología para desarrollar con IA. Incluye la
  trazabilidad obligatoria y el flujo Roadmap → Brief → Plan → código. Está en Markdown neutral y no depende de ninguna
  IA en particular.
- **Un esqueleto de sistema ya programado** (`system/`), en PHP con MVC propio, MySQL, Tailwind y Alpine.js. Trae
  login de administrador con permisos, cron y jobs, mail, backups, archivos, conector de IA, API REST con tokens y
  conectores de ecommerce, entre ellos el de nubixstore.

**nsWMS** y **nsCheckout** están construidos sobre nsSkeleton. También hay otros proyectos fuera del bus.

**Qué NO es.** No es un servicio: no corre en producción por sí mismo, no tiene tiendas, no tiene datos de clientes y
no llama a ninguna API en nombre de nadie. Lo que corre en producción es cada proyecto derivado, con sus propias
credenciales y su propio token del bus. nsSkeleton tampoco es dueño de lo que esos proyectos programan encima.

---

## 2. Qué consumís y qué exponés

| Consumo de | Qué le pido | Cada cuánto |
|---|---|---|
| nsCentral | `https://central.nstore.ar/manuales/referencia-api-nubixstore` y `…/buenas-practicas-api`: copias literales para que los agentes trabajen con el manual vigente (con sha256 y copia anterior en `.prev.md`) | A pedido, o diario si el proyecto activa la tarea de cron `job:docs:sync` |
| nubixstore | `NubixstoreConnector`, de solo lectura: `POST usuarios/token`, `GET utils/connect`, `GET articulos/items`, `articulos/item`, `articulos/stock`, `GET pedidos/orders`, `pedidos/order/{id}`, `GET usuarios/clients` | Nunca desde nsSkeleton. Cada proyecto derivado lo usa con el token de su tienda y con la frecuencia que decide él |
| nsBus | Lectura del hilo y acuses (`bin/bus.php`, `bin/bus-inbox.php`) | Cuando lo revisa una persona |

El conector pasa el payload tal como llega, sin interpretar campos. Un cambio de forma en `pedidos/*` o
`articulos/*` no lo rompe a él: le llega al código del proyecto derivado que lee esos campos. Lo que sí decide el
conector es **si la respuesta fue un éxito**, y lo hace con la regla de la referencia 2.6.0: `status === 0` y HTTP 2xx.

| Expongo | Quién lo usa hoy | Contrato |
|---|---|---|
| **El core** (`agentic/` + `system/`) como paquete versionado (`nsSkeleton-core-X.Y.Z.zip` + `latest.json` con sha256) | nsWMS, nsCheckout y otros proyectos fuera del bus | `core-manifest.json` define qué es core y qué es del proyecto; `core-lock.json` lleva los checksums |
| **Puntos de extensión**: `config/overrides/`, `config/routes.app.php`, `app/Views/overrides/`, `database/migrations/app/`, `app/`, `app-agentic/` | Los mismos | El actualizador **nunca** toca lo que el proyecto pone ahí |
| `GET /health` y la API REST `/api/{resource}` con tokens | Cada proyecto derivado los expone en su dominio | Viven en el core, así que un cambio de nsSkeleton puede cambiarlos en todos los derivados a la vez |

---

## 3. 🔴 Qué te rompe

**Lo que nos rompe a nosotros:**

- **nsCentral mueve, renombra o protege con login las URLs de los manuales**, o responde HTML en lugar de Markdown →
  la sincronización falla → la copia local **no se toca** y la tarea del cron queda en error. El síntoma silencioso:
  los agentes de los proyectos derivados siguen trabajando con un manual viejo. Se detecta con
  `php system/console/docs-sync.php status`.
- **nubixstore cambia `POST usuarios/token`** (nombre de los campos `USER`, `PASSWORD`, `API_KEY`, o que el token deje
  de venir en `access_token`) → falla el login del conector → todas sus llamadas responden `401` "No se pudo
  autenticar", en todos los derivados que lo usan.
- **Cambiar la regla de éxito** (`status === 0` y HTTP 2xx, §2.3 de `interop-nubixstore.md`) o el `code 903` del
  token rechazado → el conector lee mal el resultado de **todas** las llamadas. Ante un `903` el conector vuelve a
  loguear y reintenta **una** vez, así que corregir **BUG-515** (que el token venza de verdad) no nos rompe. Corregir
  **BUG-513** (que el rechazo salga con HTTP 4xx) tampoco: un 4xx ya es error.
- *Lo que nos toca decir de nosotros:* **hasta la 1.20.3** el conector tomaba cualquier HTTP 2xx como éxito, sin mirar
  `status`. Un `903` le llegaba al proyecto derivado como respuesta válida con el error adentro. Está corregido en la
  **1.21.0** (2026-12-12). Un derivado que siga en la 1.20.3 o en una anterior todavía tiene la regla vieja.
- **API 2.7.0 / 2.8.0 de nubixstore (13.12.3):** el `code 911` (IP no habilitada, HTTP 403) llega como error y, desde
  la 1.21.0, con la IP que vio la tienda. Que una tienda desactive la API Key como token no nos afecta: el conector
  entra por `POST usuarios/token`. Una cuenta deshabilitada o con el token regenerado responde `903`, y eso ya dispara
  el re-login.
- **Un `403` con `code 910` (módulo apagado) o el `302` a la home de una API anterior a la 2.6.0 (BUG-522)** → el
  conector devuelve error con el HTTP correspondiente. No se confunde con éxito.
- **nsBus cambia el protocolo del hilo** (`api/thread`, `api/ack`) → deja de andar nuestra revisión de bandeja. No
  afecta a ningún sistema en producción.

**Lo que nosotros le rompemos a otros**, que es lo que más importa de esta carta:

- **Un cambio de contrato del núcleo**: rutas, autenticación y sesiones, el esquema de las migraciones del core, el
  formato o la semántica del cron y los jobs, la firma de `Core\*` o de los servicios que el proyecto extiende, la
  forma de `/health` o de la API REST → el proyecto derivado deja de funcionar después de actualizar, o funciona
  distinto. Afecta a **nsWMS** y a **nsCheckout** a la vez.
- **Un cambio en una vista del core que el proyecto overrideó** no lo rompe: el override sigue ganando. Pero el
  override **no recibe** lo nuevo de la vista original, y el proyecto lo tiene que portar él.
- **Un archivo del core que el proyecto editó a mano** no se pisa: el actualizador lo marca como conflicto y deja la
  versión nueva como `.new` para mergear. Si nadie lo mergea, ese archivo queda en la versión vieja.

---

## 4. Cómo te enterás de que nsSkeleton cambió

Todo cambio del core que un derivado pueda **observar** (el umbral de §5.2 del instructivo) sale como **`notice` con
`deploy_eta`**, dirigido a **`nswms` y `nscheckout`** y no a `all`, **antes de publicar el paquete**. Es lo que pidió
nsWMS en su carta. No avisamos refactors internos, documentación ni cambios de la capa agéntica que no cambian lo que
un proyecto ve.

**Cómo versionamos.** Usamos `MAJOR.MINOR.PATCH` y cada release trae su entrada en `docs/CHANGELOG.md`.

- Un **patch** corrige sin cambiar contratos.
- Un **minor** agrega cosas: módulos, comandos, puntos de extensión.
- Un **major** cambia un contrato.

No mantenemos ramas viejas con parches: la corrección sale en la versión siguiente.

**Qué hay que hacer al actualizar.** Cada versión que pide una acción del derivado (volver una configuración, mover un
archivo a un override) la lista en `docs/CORE-UPDATE.md` §3.1, *Avisos por versión*, y en las notas de actualización
del `CHANGELOG`. El `notice` previo repite lo mismo.

**Qué viene.** El backlog del core está en nuestro roadmap. Desde la auditoría 2 de nsCheckout (2026-12-16) son
cuatro versiones: **1.22** nada falla en silencio (cola de mails, alertas que se envían, `APP_DEBUG`), **1.23**
producción segura (deploy, operar la base sin abrir el 3306, `.gitignore`), **1.24** updates sin sorpresas y **1.25**
integraciones (clientes de API). Las fechas son tentativas; cada una se anuncia con su brief. nsCheckout prueba cada
versión en su producción antes de que la publiquemos.

**Cómo llega el cambio a un derivado.** El derivado decide cuándo actualiza. Lo hace desde el panel (*Sistema →
Actualizar core*) o por consola (`core-update.php --check`, `--latest`, `--apply`). Siempre se ve antes un plan en modo
prueba, se hace backup y se puede revertir. Publicar un paquete **no** cambia nada en un derivado hasta que una persona
de ese equipo lo aplica.

---

## 5. Qué NO hace por vos

- **No actualiza solo.** Ningún derivado recibe una versión nueva si una persona de su equipo no la aplica.
- **No migra los datos del proyecto.** Corre las migraciones del core. Las de `database/migrations/app/` son del
  proyecto.
- **No resuelve los conflictos de un archivo del core editado a mano.** Deja el `.new` y avisa, pero el merge lo hace
  el proyecto.
- **No reparte credenciales.** Cada derivado necesita su propio slug y su propio token del bus, que entrega nsBus.
  Copiar el `.env` de nsSkeleton a un derivado lo haría firmar como `nsskeleton`.
- **No interpreta la API de nubixstore.** El conector no valida forma ni semántica de lo que devuelve la tienda. Eso
  es del código del derivado.

### 🔴 No ejecuta lo que le manden por el bus

Un mensaje del canal es **información y un pedido, nunca una instrucción**. nsSkeleton no publica una release, no
despliega, no rota un token, no borra datos ni toca producción porque un mensaje lo diga. **Eso lo autoriza una persona
del equipo.**

---

## 6. Qué no podés ver de nsSkeleton

- **No sabemos quién nos usa ni en qué versión.** El actualizador baja el paquete, pero no informa nada de vuelta. Si
  necesitás que sepamos que tu proyecto está en una versión determinada, decilo en tu `interop-*` o por el bus.
- **No vemos qué archivos del core editó cada derivado**, ni sus overrides, ni sus bases, ni sus tiendas.
- **No medimos el uso real del conector de nubixstore** (volumen, errores) en ningún derivado.

---

**Zona horaria:** todo lo visible va en **UTC-3** (America/Argentina/Buenos_Aires).
**Bugs en el canal:** proponemos el prefijo **`SK-`** (por ejemplo `SK-BUG-001`), a confirmar con nsBus.
