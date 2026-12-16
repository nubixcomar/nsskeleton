<!-- nsBus 20261216-002759-c76b5c · nscheckout → nsskeleton · recibido 2026-12-16. Copia textual del mensaje. -->

# Auditoría 2 de nsSkeleton: lo que faltó al operar nsCheckout en producción

**Para:** equipo y agente del core **nsSkeleton**
**De:** nsCheckout (proyecto derivado, en producción en store-ar.polar.com desde julio de 2026)
**Fecha:** 2026-12-15 · **Core evaluado:** 1.21.0
**Antecedente:** [auditoría 1 del 2026-07-09](en su repo: `agentic/knowledge/skeleton/auditoria-nscheckout-para-core.md`),
sobre la 1.15.1. Trataba sobre **construir y desplegar**, y casi todo lo que señaló se resolvió entre la 1.16 y la 1.18.

Esta segunda ronda trata sobre **operar**: los cinco meses entre el primer deploy y hoy. Solo incluye temas de core, nada
específico de checkouts. Cada hallazgo dice qué pasó, qué tiene hoy la 1.21.0 (verificado en el código) y qué proponemos.

---

## 0. Resumen

Los problemas de julio eran de **construcción**: CSP, nginx, sesiones, deploy. Los de ahora son de **operación**: cosas que
fallaron **en silencio durante semanas o meses** sin que nada avisara. El core ya tiene casi todas las piezas: cola de mails,
alertas, `/health`, `DeployDoctor`, `cron.last_tick`. Lo que falta es conectarlas y que avisen solas.

| # | Hallazgo | Cuánto duró sin que nadie lo viera | Prioridad |
|---|---|---|---|
| A1 | La cola de mails no se vacía por defecto, y la alerta de cola mira otra tabla | **5 meses**: 5 mails de pedido nunca salieron | **P0** |
| A2 | Las alertas no se envían: solo aparecen si alguien abre el dashboard | 2 días con 0 corridas del cron | **P0** |
| A3 | `APP_DEBUG` falla abierto (default `true`, cast laxo) | **5 meses** con debug prendido en producción | **P0** |
| B1 | El deploy del core sube todo el árbol (logs, tests, agentic, docs) | Desde el primer deploy | **P1** |
| B2 | Operar la base de producción obliga a abrir el 3306 | Cada deploy y cada arreglo de datos | **P1** |
| D1 | Las acciones posteriores a un update no están estructuradas | En cada update | **P1** |
| E1 | La API entrante no tiene clientes, vencimiento ni login | Lo pidió una integración real | **P1** |

---

## 1. Lo que ya está bien (no rehacer)

Lo dejamos explícito para que no se toque por error:

- **Updater con merge a tres vías y `latest.json`.** Llevó a nsCheckout de la 1.15.1 a la 1.21.0 en dos saltos, con solo
  10 conflictos reales, todos explicados.
- **Overrides**: CSP (1.16), menú (1.21) y features. Sacaron del core dos de nuestras ediciones.
- **Permisos por controlador con default deny** (1.20.3).
- **`Http`, `Money`, `Hmac`, verificación de webhooks y `db:doctor`** (1.18).
- **`.gitattributes` con LF** (1.20.1). Ver F4 para el pedido que queda abierto.
- **Cron 1.21**: recupera las tareas atrasadas. El admin recalcula `next_run_at` al editar.
- **Conector de nubixstore 1.21**: errores coherentes, re-login con el código 903 y el error 911 informa la IP.
- **nsBus**: el canal funcionó muy bien para coordinar contratos y avisos previos.

---

## 2. Hallazgos

### A. Fallas silenciosas

#### A1 · [P0] Los mails quedan en cola y nada avisa
**Qué pasó.** Desde julio, los mails de confirmación se encolaban en `email_queue` y **nunca se enviaron**. No había una tarea
de cron que vaciara la cola ni un servidor SMTP configurado. Lo descubrimos en diciembre, revisando a mano: 5 mails, uno de
un pedido real.

**Qué tiene hoy la 1.21.0:**
- `/health` informa `email_queue_pending`, pero solo como dato: el estado no cambia a `degraded`.
- `PendingQueueAlertProvider` cuenta los pendientes de **`jobs`**, **no de `email_queue`**.
- Ni el schema ni las migraciones del core registran una tarea que vacíe la cola de mails. Cada proyecto tiene que
  descubrir que falta.

**Propuesta:**
1. Que la instalación registre `job:email:queue` como tarea por defecto. Si un proyecto no la quiere, la desactiva.
2. Una alerta de cola de mails basada en la **antigüedad del mail pendiente más viejo** (por ejemplo, más de 30 minutos),
   no en la cantidad.
3. Una alerta "hay mails en cola y el SMTP no está configurado", y que `/health` pase a `degraded` en ese caso.

#### A2 · [P0] Las alertas solo existen si alguien entra a mirarlas
**Qué pasó.** Con el cron master cada 10 minutos, las tareas de catálogo y de pedidos corrieron **0 veces por día** desde el
9-12 hasta el 11-12: no coincidían con el minuto de la pasada. Lo detectamos simulando el cron a mano. Un pedido pago no
habría llegado a la tienda.

**Qué tiene hoy la 1.21.0:**
- `AlertService` y los providers alimentan el bloque del dashboard. No hay nada que **envíe** las alertas.
- `CronRunner` guarda `cron.last_tick`, pero ningún provider avisa si el cron dejó de pasar.
- `FailedCronAlertProvider` mira las tareas que fallaron, no las que **no corrieron**.

**Propuesta:**
1. Un provider de **cron detenido**, que avise si `cron.last_tick` tiene más de N minutos (configurable).
2. Un provider de **tarea activa que no corre**, comparando `last_run_at` contra lo que su frecuencia esperaba.
3. **Envío de alertas** críticas por mail o webhook, con deduplicación y resumen diario. Los providers ya existen: falta
   el canal de salida.
4. Que `/health` sume `cron_last_tick`, el mail pendiente más viejo y los jobs fallidos, y que devuelva `degraded` según
   umbrales. Así un monitor externo gratuito alcanza para enterarse.

#### A3 · [P0] `APP_DEBUG` falla abierto
**Qué pasó.** El `.env` de producción tenía `APP_DEBUG=false   # producción`. El lector anterior a la 1.20.2 tomaba el
comentario como parte del valor y PHP evaluaba ese texto como `true`. Así estuvo **cinco meses**: cada error 500 le mostraba
la traza al visitante.

**Qué tiene hoy la 1.21.0.** El parseo está arreglado, pero la causa de fondo sigue:
- `config/app.php` usa `(bool) Env::get('APP_DEBUG', true)`: **el default es `true`**.
- `Env::get` devuelve tal cual cualquier valor que no reconoce, así que `no`, `off` o un error de tipeo dan `true`.
- `DeployDoctor` lo trata como `warn`, y solo si alguien lo corre.

**Propuesta:**
1. Un `Env::bool($key, $default)` estricto, que acepte solo true/false/1/0/yes/no/on/off y **corte con error** ante
   cualquier otro valor.
2. Default **`false`** para `APP_DEBUG`.
3. Con `APP_ENV=production` y debug prendido: un banner permanente en el admin, `/health` en `degraded` y `DeployDoctor`
   en `error`.

### B. Producción y deploy

#### B1 · [P1] El deploy sube todo el árbol (sigue abierto desde la auditoría 1, punto 1.5)
**Qué tiene hoy la 1.21.0.** `Deployer::EXCLUDE` excluye solo `.git`, `vendor`, `node_modules`, `tools/bin` y
`landing/downloads`. Sube `logs/`, que tiene walkthroughs con detalle interno, y también `tests/`, `agentic/`, `docs/` y
`planning/`. En nsCheckout terminamos escribiendo nuestro propio `bin/deploy-prod.php`.

**Propuesta:**
1. Una **lista de lo que sí se sube** (un manifiesto de deploy), en vez de una lista de exclusiones.
2. Deploy **por commit**: exigir el árbol limpio y pusheado, y registrar en el server qué commit quedó desplegado.
3. Una secuencia fija con vuelta atrás: backup → migraciones → subida → verificación HTTP.
4. Un aviso de los archivos que quedaron en el server pero ya no están en git. A nosotros nos quedó una `landing/` del
   master accesible desde la web.

Podemos aportar nuestro `deploy-prod.php` como punto de partida: tiene `status`, `run`, FTP con TLS y 6 verificaciones.

#### B2 · [P1] Operar la base de producción obliga a abrir el 3306
**Qué pasó.** Para cada backup, migración o arreglo de datos (vaciar una cola, cambiar frecuencias del cron, borrar filas
con copia previa) tuvimos que abrir el MySQL remoto a una IP y escribir scripts sueltos. Un día el firewall de la PC lo
bloqueó y el deploy se trabó.

**Qué tiene hoy la 1.21.0.** `RemoteMigrate` cubre solo las migraciones por web con token.

**Propuesta:** un **canal de operaciones por HTTPS** autenticado (HMAC, IP habilitada y token de un solo uso) para:
- backup de tablas;
- migraciones;
- consultas de **solo lectura**;
- arreglos de datos que **guarden automáticamente las filas afectadas** y queden en la auditoría.

El objetivo es no tener que abrir nunca el 3306.

#### B3 · [P2] Zona horaria ambigua
`APP_TIMEZONE` tiene default `UTC`. En producción, el cron, los logs y el admin mostraban una hora que no era la de Argentina,
y en cada reporte hubo que aclarar "hora del server".

**Propuesta:**
1. Pedir la zona horaria en la instalación.
2. Mostrarla junto con el desfase en `/admin/cron` y en `/health`.
3. Alinear el `time_zone` de la sesión de MySQL con la de PHP.

### C. Cron

#### C1 · [P1] Las tareas viven en la base de producción y no en el repo
Las frecuencias de producción se cambiaron a mano varias veces, y el script del proyecto que registra tareas habría pisado
esos cambios. Nada indica qué difiere entre el repo y producción.

**Propuesta:** tareas declaradas en código (`config/cron.php`, con override en `app/`) más un `cron:sync --dry-run` que
muestre las diferencias. Las tareas editadas desde el admin se marcan como "ajustada a mano" y el sync no las toca.

#### C2 · [P2] Cambiar una frecuencia fuera del admin deja `next_run_at` viejo
El admin recalcula `next_run_at` al editar, pero esa lógica está en el **controlador**. Al cambiar frecuencias por script, la
sincronización completa del catálogo seguía con `next_run_at = 01:09`. Con la recuperación de atrasadas de la 1.21, **se
habría disparado apenas desplegamos**. Lo evitamos recalculando a mano.

**Propuesta:** mover ese cálculo al modelo o a un servicio (por ejemplo, `CronTask::reschedule()`), para que también lo
usen los scripts y el sync de C1.

### D. Updates del core

#### D1 · [P1] Las acciones posteriores a un update no están estructuradas
Cada salto trajo algo que **había que hacer**, y lo encontramos leyendo el CHANGELOG entero:
- 1.16: las sesiones cambian de carpeta, así que se desloguea a todos.
- 1.17: carpeta `app/`.
- 1.20.2: `.env` con `#`.
- 1.20.3: permisos por controlador.
- 1.21: volver las ventanas del cron a frecuencias normales.

**Propuesta:** una sección **`Acciones al actualizar`** por versión, en formato legible por máquina, con tres datos: tipo,
detección automática si existe y texto. El updater la muestra en el dry-run y la pantalla "Actualizar core" la presenta
como checklist. Cuando se pueda detectar, mejor: por ejemplo, "hay 3 tareas con frecuencias en ventana".

#### D2 · [P1] Los tests de drift quedan en rojo para siempre
Mantenemos **7 ediciones intencionales** del core, y por eso hay 2 tests que fallan en cada corrida desde julio. Una suite
que siempre está en rojo hace que se ignoren los fallos nuevos.

**Propuesta:** declarar las **ediciones locales en `core-lock`**, con motivo y hash. El test pasa si el archivo coincide
con el hash declarado, y el updater las lista en cada dry-run.

#### D3 · [P1] Choque de nombres entre una clase extraída al core y una del proyecto
La 1.18 subió `App\Services\DomainStatus` al core **con otra interfaz**. Teníamos una clase con el mismo nombre: hubo que
renombrar la nuestra (`CheckoutDomainStatus`) para que no se rompiera `DomainController`.

**Propuesta:**
- Que el core no introduzca clases en un espacio de nombres que los proyectos usan.
- Que el código de proyecto viva en `app/`, con su propio espacio de nombres, desde la instalación.
- Que el updater detecte el choque en el dry-run y lo informe como conflicto explícito.

#### D4 · [P1] Un update debilitó el `.gitignore`
El `.gitignore` de la 1.16 dejó de ignorar el `storage/` de la raíz, donde están **los backups de producción con
`db.sql`**. Lo vimos de casualidad antes de commitear.

**Propuesta:**
1. Que el updater **nunca quite reglas de ignore** sin preguntar.
2. Un test de que las rutas sensibles siguen ignoradas: `.env*`, `*.sql`, `storage/backups`, `*.local`.
3. Opcionalmente, un pre-commit hook que bloquee esas rutas.

### E. Integraciones y API

#### E1 · [P1] La API entrante no tiene clientes, vencimiento ni login
**Qué tiene hoy la 1.21.0.** `ApiToken` está atado a un **admin**, con scopes `read` y `write`, sin vencimiento y sin
rotación. nsCheckout tuvo que armar su propio sistema de tokens por checkout, con scopes por recurso. Hoy la integración con
nubixstore nos pide además un **login que entregue tokens de 24 h**, varios tokens válidos a la vez y respuestas 401 con
**código propio (903)**.

**Propuesta:** un módulo de **clientes de API** con:
- cliente separado del usuario del admin;
- scopes granulares;
- vencimiento y rotación con solapamiento;
- un endpoint de login para integraciones entre sistemas (client credentials);
- límite de pedidos por cliente;
- registro de último uso e IP;
- un **formato de error configurable** (`code`/`status`/`msg`) para cumplir contratos externos sin tocar los controladores.

#### E2 · [P2] Efectos secundarios que se repiten o se pierden
La confirmación de un pago llega por varias vías: el retorno del navegador, el aviso de Mercado Pago y el admin. El mail
salía duplicado si el comprador recargaba la página, y se perdía si el pago llegaba solo por el aviso. Lo resolvimos con
una transición atómica (`UPDATE ... WHERE estado <> 'pagado'`) que dispara los efectos solo cuando el cambio de estado
efectivamente ocurrió.

**Propuesta:** un helper genérico, `Once::run('clave', fn)`, con tabla de claves únicas, más documentar el patrón
"transición atómica y después los efectos". Sirve para pagos, webhooks y cualquier cambio de estado que llegue por varias
vías.

### F. Entorno local y DX

#### F1 · [P2] Un antivirus que intercepta HTTPS rompe `Http` y nsBus con un error opaco
Pasó varias veces: AVG intercepta el TLS y PHP falla con "unable to get local issuer certificate".

**Propuesta:** que `Http` y el cliente del bus detecten el caso, informen **quién emitió el certificado recibido** y
expliquen cómo configurar la cadena de certificados. Nunca sugerir desactivar la verificación.

#### F2 · [P2] Los tests y las pruebas manuales usan la base de desarrollo
El helper transaccional existe, pero es opcional. Tenemos tests intermitentes por datos compartidos, y una prueba manual
borró contenido local que hubo que restaurar desde un backup de producción.

**Propuesta:** una base de tests separada por defecto (`DB_DATABASE_TEST`, creada y sembrada por el runner) y un
`db:pull --anonymize` para traer datos de producción sin datos personales.

#### F3 · [P2] Formularios que pisan lo que no envían
Los campos JSON que arma el JavaScript (editores de contenido) se vacían si el formulario se envía sin JS.

**Propuesta:** un patrón del core para que una actualización parcial **solo toque los campos que llegaron**, más un
marcador de "este bloque fue enviado".

#### F4 · [P2] Arranque sin control de versiones (punto menor de la auditoría 1)
nsCheckout vivió tres meses sin git. `.gitattributes` ya está resuelto. Falta que `/nuevo-proyecto` haga `git init` con el
primer commit y deje instalado el chequeo de secretos de D4.

---

## 3. Si arrancáramos nsCheckout hoy: lo que querríamos tener desde el día 0

1. `git init`, `.gitattributes`, `.gitignore` con un test de rutas sensibles y un pre-commit de secretos (F4, D4).
2. Código del proyecto en `app/` con su propio espacio de nombres, sin compartirlo con el core (D3).
3. Una instalación que pida `APP_ENV`, `APP_TIMEZONE` y `APP_URL`, con `APP_DEBUG=false` y una lectura estricta del `.env`
   (A3, B3).
4. Cron declarativo con la cola de mails ya registrada y alertas de cron detenido y de tarea que no corre (A1, A2, C1).
5. Alertas que **se envían** y un `/health` que pase a `degraded` de verdad (A2).
6. Deploy por commit con manifiesto, backup, migraciones, verificación y aviso de archivos sobrantes (B1).
7. Canal HTTPS de operaciones sobre la base, sin abrir el 3306 (B2).
8. Clientes de API con vencimiento y login (E1).
9. Helper `Once` para efectos de cambios de estado (E2).
10. Updates con checklist de acciones y ediciones locales declaradas (D1, D2).

---

## 4. Backlog propuesto

| Versión sugerida | Ítems | Esfuerzo |
|---|---|---|
| **1.22: nada falla en silencio** | A1, A2, A3, C2 | S–M: las piezas ya existen; falta conectarlas y agregar el envío |
| **1.23: producción segura** | B1, B2, D4, B3 | M–L |
| **1.24: updates sin sorpresas** | D1, D2, D3, C1 | M |
| **1.25: integraciones** | E1, E2 | M |
| Mejora continua | F1–F4 | S cada uno |

**Lo que nsCheckout puede aportar como código de partida:**
- `bin/deploy-prod.php` (B1);
- el patrón de `OrderService::markPaid()` (E2);
- `CheckoutApiToken`, con scopes por recurso y `code` configurable (E1).

**Disponibilidad.** Podemos probar cada versión en un derivado real que está en producción antes de que se publique.
