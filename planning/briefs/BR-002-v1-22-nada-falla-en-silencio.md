---
code: BR-002
title: v1.22 — nada falla en silencio
status: ✅ Listo
rm: RM-024
plans: []
size: M
requested_by: proyecto derivado nsCheckout (auditoría 2, nsBus 20261216-002759-c76b5c) · priorizado por el humano
created: 2026-12-16
updated: 2026-12-16
---

# BR-002 — v1.22 — nada falla en silencio

> **Origen:** auditoría 2 de nsCheckout, puntos A1, A2, A3 y C2. Texto completo en
> `app-agentic/knowledge/nsbus/pedidos/2026-12-16-auditoria-2-nscheckout.md`. Compromiso con nsCheckout: pasarles este
> brief antes del plan y que prueben la 1.22 en su producción antes de publicarla.

## 1. El problema en una frase
Un proyecto hecho con nsSkeleton puede pasar semanas o meses con algo roto en producción (mails que no salen, cron que no
corre, debug prendido) sin que nada avise, porque el core detecta varias de esas fallas pero solo las muestra si alguien
abre el panel.

## 2. Contexto
La auditoría 1 de nsCheckout (julio) fue sobre construir y desplegar; casi todo se resolvió entre la 1.16 y la 1.18. La
auditoría 2 es sobre **operar**: cinco meses de producción. Las piezas ya existen (`email_queue`, `AlertService` con 4
providers, `/health`, `DeployDoctor`, `cron.last_tick`), pero no se conectan entre sí ni avisan solas. Llega ahora porque
nsCheckout descubrió las fallas revisando a mano en diciembre, y porque la 1.21 (cron que recupera atrasadas) lo dejó listo
para operar con un cron por URL.

## 3. Quiénes lo sufren (actores)
| Actor / perfil | Qué hace hoy | Cómo lo afecta el problema | Frecuencia / volumen |
|----------------|--------------|----------------------------|----------------------|
| Dueño / operador del derivado | Entra al panel de vez en cuando | Se entera de las fallas semanas después, por un reclamo o revisando a mano | Cada falla de operación |
| Cliente final del derivado (comprador) | Compra, espera el mail de confirmación | No recibe el mail; si el cron se frena, su pedido no llega a la tienda | Cada pedido mientras dure la falla |
| Visitante del sitio | Navega | Con debug prendido ve trazas con rutas y datos internos ante un error 500 | Cada error 500 |
| Dev del derivado | Configura `.env`, cron y tareas | Tiene que descubrir solo que falta la tarea de la cola de mails; un typo en `APP_DEBUG` lo deja prendido | Al instalar y en cada cambio de `.env` |
| Monitor externo (UptimeRobot o similar) | Consulta `/health` | Ve `ok` aunque la cola esté trabada o el cron frenado | Continuo |

## 4. Dolores y experiencia actual (as-is)
- **Mails:** desde julio, los mails de confirmación de nsCheckout se encolaban y nunca salieron: no había tarea que
  vaciara la cola ni SMTP configurado. 5 mails, uno de un pedido real. Lo descubrieron en diciembre.
  - Verificado: `PendingQueueAlertProvider` cuenta `jobs`, no `email_queue`; ninguna migración registra `job:email:queue`;
    la pantalla de la cola solo tiene un tip ("programá el job…"); `/health` informa `email_queue_pending` solo en la vista
    autenticada y el estado no cambia.
- **Cron:** del 9 al 11 de diciembre las tareas de catálogo y pedidos corrieron 0 veces (bug de la 1.20, corregido en la
  1.21). Nada avisó: lo detectaron simulando el cron a mano.
  - Verificado: `AlertService` solo lo usa el dashboard; no hay envío. `cron.last_tick` se guarda pero ningún provider lo
    mira. `FailedCronAlertProvider` mira tareas que fallaron, no las que no corrieron.
- **Debug:** `APP_DEBUG=false   # producción` se leyó como `true` durante 5 meses (parseo corregido en la 1.20.2). Cada
  error 500 mostraba la traza al visitante.
  - Verificado: `config/app.php` usa `(bool) Env::get('APP_DEBUG', true)`; `Env::get` devuelve tal cual lo que no
    reconoce (`no`, `off`, `fasle` → `true`); `DeployDoctor` lo marca `warn` y solo si alguien lo corre.
- **`next_run_at`:** al cambiar frecuencias por script, una tarea quedó con `next_run_at` viejo; con la recuperación de la
  1.21 se habría disparado apenas desplegaron. Lo evitaron recalculando a mano.
  - Verificado: el recálculo vive en `CronController` (editar y activar) y en `CronRunner`; no hay API para scripts.

## 5. Necesidades concretas
- Cuando un mail queda en cola más de lo razonable, quiero enterarme sin abrir el panel, para que ningún cliente se quede
  sin su confirmación.
- Cuando el cron deja de pasar o una tarea activa no corre, quiero enterarme el mismo día, para que los pedidos no se
  frenen.
- Cuando pongo un monitor externo sobre `/health`, quiero que pase a "degradado" si algo de eso ocurre, para no depender
  de que el propio sistema pueda mandar un mail.
- Cuando escribo mal `APP_DEBUG` o me olvido de definirlo, quiero que el sistema quede con debug apagado, y si en
  producción queda prendido, quiero verlo en todos lados.
- Cuando instalo un proyecto nuevo, quiero que la cola de mails ya se vacíe sola sin tener que saberlo.
- Cuando cambio la frecuencia de una tarea por script o por migración, quiero que su próxima corrida se recalcule igual
  que desde el panel.

## 6. Resultado deseado (to-be)
Un derivado en producción con un monitor externo gratuito sobre `/health` y una dirección de alertas configurada se entera
el mismo día de que el cron se frenó, de que hay mails trabados o de que el debug quedó prendido. Una instalación nueva
arranca con la cola de mails vaciándose sola y con debug apagado salvo que se pida explícitamente.

## 7. Criterios de éxito
- [ ] Con el cron sin pasar más de 30 minutos (configurable), `/health` devuelve `degraded`; el aviso lo ve un monitor externo (y el webhook, si otro proceso lo dispara).
- [ ] Con un mail pendiente más viejo de 30 minutos (configurable), llega un aviso y `/health` devuelve `degraded`.
- [ ] Con mails en cola y SMTP sin configurar, `/health` devuelve `degraded` y el panel lo dice.
- [ ] Una tarea activa que no corrió en lo que su frecuencia esperaba genera alerta.
- [ ] La misma falla avisa al aparecer, recuerda una vez por día mientras siga y avisa cuando se resuelve; nunca uno por pasada.
- [ ] `APP_DEBUG` ausente, vacío o mal escrito ⇒ debug apagado y advertencia; nunca prendido ni sitio caído.
- [ ] Con `APP_ENV=production` y debug prendido: banner en el admin, `/health` `degraded`, `DeployDoctor` en `error`.
- [ ] Instalación nueva: `job:email:queue` registrada y activa sin pasos manuales.
- [ ] Un script puede recalcular `next_run_at` de una tarea con una sola llamada, con el mismo resultado que el panel.
- [ ] nsCheckout lo prueba en su producción antes de publicar y confirma por nsBus.

## 8. Alcance
- **Incluye:** A1 (cola de mails), A2 (alertas que se envían + `/health` con umbrales), A3 (`APP_DEBUG` falla cerrado),
  C2 (reagendar fuera del admin).
- **No incluye (explícito):** deploy, base de producción, zona horaria, `.gitignore` (RM-025); updates, drift, choque de
  nombres, cron declarativo en código (RM-026); clientes de API y efectos idempotentes (RM-027); un sistema de
  monitoreo propio (gráficos, historial de métricas); canales de aviso pagos o específicos (Slack, WhatsApp, SMS) más allá
  de un webhook genérico.

## 9. Reglas de negocio
- Una alerta no puede depender del mismo componente que está reportando como roto: si el mail no sale, el aviso de "mail
  trabado" no puede ir solo por mail; si el cron no pasa, el aviso de "cron detenido" no lo puede mandar el cron.
- El `/health` público no expone datos sensibles (hoy: estado, versión, base y hora).
- Los derivados existentes no pueden quedar con una tarea duplicada ni con avisos que no pidieron al actualizar.
- Todo cambio observable va con notice previo y `deploy_eta` a los derivados (compromiso de nuestra carta interop).

## 10. Escenarios y casos borde
| # | Escenario | Comportamiento esperado |
|---|-----------|-------------------------|
| 1 | Cron detenido: nadie dispara `/cron/run` ni el cron del SO | `/health` `degraded` por `cron_last_tick` viejo; el aviso lo ve un monitor externo (el cron no puede mandarlo) |
| 2 | SMTP sin configurar y mails en cola | `/health` `degraded`; alerta en panel; aviso por webhook si está configurado (el mail no puede salir) |
| 3 | SMTP configurado pero rechaza (credenciales vencidas) | Los mails pasan a `failed` tras reintentos; alerta por antigüedad/fallidos |
| 4 | Instalación sin dirección ni webhook de alertas | Alertas en panel y `/health` como hoy, sin envío; el panel sugiere configurarlo |
| 5 | Tarea con frecuencia anual (`0 0 1 1 *`) | No se marca "no corre" hasta que su frecuencia lo justifique |
| 6 | Tarea pausada | No genera alerta de "no corre" |
| 7 | Derivado que ya tiene su propia tarea para la cola | La actualización no agrega una segunda |
| 8 | `APP_DEBUG=no`, `off`, `0`, `FALSE` | Debug apagado |
| 9 | `APP_DEBUG=fasle` (typo) o `APP_DEBUG=` vacío | Apagado; `DeployDoctor` en `error` y aviso en el panel |
| 10 | Falla que dura 3 días | Un aviso al aparecer, recordatorio diario, y no uno por cada pasada |
| 11 | Script de migración cambia `schedule` de una tarea | Recalcula `next_run_at` con el mismo cálculo que el panel |

## 11. Restricciones
- Hosting compartido barato: no hay procesos residentes; todo se dispara por cron del SO o cron por URL.
- PHP 8.x sin dependencias nuevas de Composer en el core.
- Compatibilidad: los derivados actualizan con el actualizador de core (merge a tres vías); los cambios en `config/` tienen
  que poder overridearse.
- Ventana: release tentativa 2026-12-30 (RM-024).

## 12. Dependencias e integraciones
- `Mailer` / `SmtpMailer` (`fromSettings()`), `EmailQueue`, `Notifier` (notificaciones internas del panel), `AlertService` +
  `config/alert_providers.php`, `Health` + `HealthController`, `DeployDoctor`, `CronRunner`, `config/jobs.php`, `Env`.
- Monitor externo del lado de cada derivado (lo elige cada uno).
- nsCheckout como banco de prueba en producción.

## 13. Supuestos y riesgos
| Supuesto / riesgo | Impacto si es falso | Cómo validarlo |
|-------------------|---------------------|----------------|
| Los derivados aceptan que `/health` pase a `degraded` por cosas que no son la base | Un monitor que hoy está en verde empieza a alertar al actualizar | Notice previo; preguntar a nsCheckout y nsWMS |
| Agregar `job:email:queue` por migración no duplica envíos | Mails enviados dos veces si un derivado ya tiene otra tarea que vacía la cola | Revisar `cron_tasks` de nsCheckout y nsWMS; la migración chequea antes de insertar |
| Cambiar el default de `APP_DEBUG` a `false` no rompe a nadie en desarrollo | Un dev pierde las trazas en local y no sabe por qué | `.env.example` con `APP_DEBUG=true` para local; nota en el CHANGELOG |
| Un `APP_DEBUG` inválido apagado en silencio pasa desapercibido | El dev cree tener debug y no lo tiene | `DeployDoctor` en `error` + aviso en el panel (P3) |

## 14. Alternativas exploradas (creative-explorer)
<!-- Pasada completa 2026-12-16. -->
**Reformulación del problema.** No falta detectar fallas: el core ya detecta casi todas. Falta que la detección **salga del
panel** por un camino que no dependa de lo que está roto.

| Alternativa | Pros | Contras | ¿Se descarta? |
|-------------|------|---------|---------------|
| No construir nada: documentar un checklist de producción | Cero código | Es lo que hay hoy (el tip de la pantalla de cola) y no funcionó durante 5 meses | Sí |
| Solo `/health` con umbrales + monitor externo, sin envío propio | Simple; no depende del mail ni del cron; es lo único que cubre "cron detenido" | Exige que cada derivado configure un monitor; sin detalle ni resumen | No: es la base mínima y va igual |
| Solo envío propio (mail + webhook), sin tocar `/health` | Avisa con detalle | No cubre cron detenido ni SMTP caído | Sí, sola |
| **`/health` con umbrales + envío propio (elegida)** | Cubre todos los escenarios de §10 | Más superficie | — |
| Envío al final de cada tick del cron, en lugar de una tarea `alerts:dispatch` | No hay que registrar otra tarea; no puede quedar desactivada | Alarga el tick; si el cron no pasa tampoco envía (igual que la tarea) | Abierta para el plan |
| Chequeo oportunista al entrar al panel (banner "el cron no pasa hace X") | Funciona sin monitor externo | Depende de que alguien entre: es lo que ya falló | Complemento barato, no reemplazo |
| Reutilizar piezas existentes: `CronRunner::isOverdue()` (1.21) para "tarea que no corre", `Notifier::notifyAll()` para la notificación interna, `Http` + `Hmac` para el webhook firmado | Menos código; mismo criterio que el badge "Atrasada" del panel | `WebhookDeliverJob` va por la cola de `jobs`, que depende del cron: el aviso tiene que salir en el momento, no encolado | Sí a reutilizar, no a encolar |
| Integraciones específicas (Slack, Telegram, WhatsApp) | Llegan al celular | Una por proveedor; el webhook genérico ya permite usar n8n/Zapier/Slack incoming | Sí: fuera de alcance |

**Oportunidad detectada.** El mismo canal de avisos sirve después para otras fallas silenciosas sin trabajo extra: backup
viejo (`OldBackupAlertProvider` ya existe), jobs fallidos, disco lleno. Basta con que sean providers.

## 15. Cuestionamientos (devils-advocate)
<!-- Pasada completa 2026-12-16, con verificación en el código. Severidad: 🔴 alta · 🟠 media · 🟡 baja. -->
- 🔴 **`cron.last_tick` no se guarda por defecto.** `CronRunner` solo lo escribe si `cron.min_interval > 0`, y el default es
  0. Un provider de "cron detenido" basado en ese dato daría siempre falso o vacío. **Resolución:** el plan tiene que
  registrar el último tick siempre (mismo dato u otro), independiente del throttle.
- 🔴 **El aviso que no puede salir.** El envío corre en el cron y usa mail: justo lo que falló en nsCheckout.
  **Resolución:** `/health` es el canal que no depende de ninguno de los dos; el webhook no depende del SMTP (P1). Los
  avisos de mail se mandan **directo**, nunca por `email_queue`: si la cola está trabada, el aviso quedaría trabado con
  ella. Lo mismo el webhook: directo, no por la cola de `jobs`.
- 🟠 **`/health` público con más detalle = fuga de información.** Resuelto (P2): público solo `ok`/`degraded`.
- 🟠 **Un monitor que hoy está verde se pone rojo al actualizar.** `/health` empieza a degradar por cosas que antes no
  miraba, y los tests del core afirman `status: ok` (`FeatureFlagsHealthTest`). **Resolución:** notice previo que lo diga;
  los umbrales se pueden ajustar por derivado; el test se adapta.
- 🟠 **Falsas alarmas de cron con master por URL lento.** Con un master cada 30 minutos, un umbral de 30 avisa en cada
  pasada tardía. **Resolución:** umbral configurable (P5) y el panel muestra el intervalo real observado entre ticks.
- 🟠 **Doble envío de mails.** `EmailQueue::process()` no bloquea filas. El cron tiene un `flock`, así que dos tareas del
  cron no se pisan, pero el botón "Procesar" del panel sí puede correr a la vez que el cron. Y un derivado con su propia
  tarea con otro comando (por ejemplo, un shell que llama al job) no la detecta la migración por comando exacto.
  **Resolución:** la migración busca cualquier tarea que mencione `email:queue`; el plan evalúa marcar filas como
  "enviando" antes de mandar.
- 🟠 **Ruido.** Sin deduplicación se apagan las alertas. Resuelto (P6): al aparecer + recordatorio diario + resuelto.
- 🟡 **Falsos positivos en tareas poco frecuentes.** Resuelto reutilizando `isOverdue()`: decide por `next_run_at`, que sale
  de la frecuencia de la tarea, no por un umbral fijo.
- 🟡 **Default `APP_DEBUG=false` en local.** Un dev pierde las trazas. **Resolución:** `.env.example` ya trae
  `APP_DEBUG=true` para local; nota en el CHANGELOG.
- 🟡 **`Env::bool` sin uso fuera de `APP_DEBUG`.** Hoy solo `config/app.php` y `DeployDoctor` castean booleanos del `.env`;
  el resto de flags vive en `settings`. No hay otros flags que migrar.
- 🟡 **Fecha.** Release tentativa 2026-12-30, en fiestas, y depende de que nsCheckout responda y pruebe. Riesgo de correr
  a enero; se re-planifica en RM-024 si pasa.

## 16. Ideas para el plan
- `PendingQueueAlertProvider` → separar en provider de `jobs` y provider de `email_queue` por antigüedad.
- Registrar el último tick **siempre**, no solo con `cron.min_interval > 0` (§15, 🔴).
- Providers nuevos: `CronStoppedAlertProvider` (último tick), `TaskNotRunningAlertProvider` (reutiliza
  `CronRunner::isOverdue()`).
- Envío directo: mail con `Mailer::send()` (no `queue()`), webhook con `Http` + firma `Hmac` (no `WebhookDeliverJob`).
- Evaluar marcar filas de `email_queue` como "enviando" antes de mandar, para el botón del panel vs el cron.
- Job `alerts:dispatch` con tabla o setting de "ya avisado" (clave del provider + hash) para deduplicar; resumen diario.
- `Health::summary()` con `status` calculado por umbrales; detalle solo en `full()` o con token.
- `Env::bool()`; `config/app.php` con default `false`; banner en el layout admin; `DeployDoctor` en `error`.
- `CronTask::reschedule()` (o `CronSchedule` en `Core\`, ver regla de nombres) usado por el controlador, el runner y los
  scripts.
- Migración idempotente que registra `job:email:queue` si no existe una tarea con ese comando.

## 17. Preguntas abiertas
| # | Pregunta | ¿Bloqueante? | Respuesta | Fecha |
|---|----------|--------------|-----------|-------|
| P1 | ¿Por qué canal salen los avisos y a quién? | sí | Mail a una dirección de alertas configurable + webhook opcional; siempre también notificación interna del panel | 2026-12-16 |
| P2 | ¿Qué muestra `/health` público cuando está `degraded`? | sí | Solo el estado (`ok`/`degraded`); los motivos, en el panel o con token | 2026-12-16 |
| P3 | `APP_DEBUG` mal escrito: ¿error que corta o apagado con advertencia? | sí | Apagado + advertencia: `DeployDoctor` en `error` y aviso en el panel; nunca corta el arranque | 2026-12-16 |
| P4 | ¿La tarea de la cola de mails se registra también en derivados existentes? | sí | Sí: migración que la agrega activa solo si no hay otra con ese comando; avisado en el notice previo | 2026-12-16 |
| P5 | Umbrales por defecto y dónde se configuran | no | Mail pendiente > 30 min; cron sin pasar > 30 min; configurables por derivado | 2026-12-16 |
| P6 | Cadencia de avisos: ¿al aparecer + recordatorio diario + "resuelto"? | no | Sí: al aparecer, recordatorio diario mientras siga, y aviso de resuelto | 2026-12-16 |
| P7 | ¿Consultamos a nsCheckout y nsWMS por nsBus antes del plan o les pasamos el brief ya listo? | no | Brief listo, como pregunta a nsCheckout; el plan arranca con su respuesta | 2026-12-16 |

## 18. Registro de entrevista
### Ronda 1 — 2026-12-16
- **P1:** ¿Por qué canal salen los avisos y a quién?
  **R:** Mail a una dirección de alertas configurable + webhook opcional (sirve cuando el SMTP es lo que falla); siempre también la notificación interna del panel.
- **P2:** ¿Qué muestra `/health` público cuando está `degraded`?
  **R:** Solo el estado. Los motivos se ven en el panel o con token: un monitor externo gratis alcanza y no se le da información a un atacante.
- **P3:** `APP_DEBUG` mal escrito: ¿error o apagado?
  **R:** Apagado + advertencia. Nunca queda prendido y un update no puede tirar el sitio. (Se aparta del pedido de nsCheckout de cortar con error: se les explica en el brief.)
- **P4:** ¿Tarea de cola también en derivados existentes?
  **R:** Sí, por migración idempotente: solo si no existe ya una tarea con ese comando.

### Ronda 2 — 2026-12-16
- **P5:** Umbrales por defecto.
  **R:** Mail pendiente más viejo de 30 minutos; cron sin pasar hace 30 minutos (tolera un master por URL cada 10 a 15 minutos). Configurables por derivado.
- **P6:** Cadencia.
  **R:** Al aparecer, recordatorio diario mientras siga, y aviso de resuelto.
- **P7:** ¿Cuándo ve nsCheckout el brief?
  **R:** Cuando esté listo, como pregunta por nsBus; el plan arranca con su respuesta.

## 19. Decisiones tomadas
| Fecha | Decisión | Motivo |
|-------|----------|--------|
| 2026-12-16 | El brief se arma sobre la auditoría 2, verificada contra el código | Mismo criterio que BR-001: el informe del derivado es la fuente |
| 2026-12-16 | Avisos por mail a dirección configurable + webhook opcional + notificación interna | El webhook cubre el caso de SMTP caído (§9) |
| 2026-12-16 | `/health` público muestra solo `ok`/`degraded` | No exponer estado interno; un monitor gratis alcanza |
| 2026-12-16 | `APP_DEBUG` inválido ⇒ apagado + `DeployDoctor` en `error` + aviso en panel | Falla cerrado sin poder tirar un sitio en un update |
| 2026-12-16 | `job:email:queue` por migración idempotente, también en derivados existentes | Arregla a quien hoy tiene la cola trabada sin duplicar tareas |
| 2026-12-16 | Umbrales 30/30 min configurables; cadencia al aparecer + diario + resuelto | Sin falsas alarmas con master por URL; sin ruido |
| 2026-12-16 | Avisos por mail y webhook salen directo, nunca por `email_queue` ni por la cola de `jobs` | No pueden depender de lo que reportan como roto |
| 2026-12-16 | El plan arranca después de la respuesta de nsCheckout al brief | Compromiso del acuse de la auditoría 2 |

---

## Definition of Ready (para pasar a ✅ Listo)
- [x] Problema formulado y entendible sin contexto.
- [x] Actores y experiencia actual identificados.
- [x] Criterios de éxito observables.
- [x] Alcance incluye / no incluye explícito.
- [x] Reglas de negocio y casos borde escritos.
- [x] Pasada de `creative-explorer` hecha.
- [x] Pasada de `devils-advocate` hecha.
- [x] Cero preguntas abiertas bloqueantes.
