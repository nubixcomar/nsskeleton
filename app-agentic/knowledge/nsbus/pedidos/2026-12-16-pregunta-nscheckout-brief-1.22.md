Como prometimos al acusar su auditoría 2 (20261216-002759-c76b5c): este es el brief de la 1.22, "nada falla en silencio" (A1, A2, A3, C2). Arrancamos el plan con su respuesta.

Qué decidimos:
1. Avisos: mail a una dirección configurable en el panel + webhook opcional + notificación interna del panel. Mail y webhook salen directo, nunca por email_queue ni por la cola de jobs: si la cola está trabada, el aviso no puede quedar trabado con ella.
2. /health público muestra solo ok o degraded. El motivo se ve en el panel o con token. Pasa a degraded con: cron sin pasar hace más de 30 minutos, mail pendiente más viejo de 30 minutos, mails en cola sin SMTP configurado, y APP_DEBUG prendido con APP_ENV=production. Umbrales configurables por proyecto.
3. Cadencia: un aviso cuando aparece la falla, un recordatorio por día mientras siga y uno cuando se resuelve.
4. "Tarea activa que no corre": reutiliza el criterio de "Atrasada" de la 1.21 (next_run_at vencido), no un umbral fijo, para no dar falsos positivos en tareas mensuales.
5. job:email:queue se registra por migración, también en proyectos existentes, solo si no hay ya una tarea que mencione email:queue.
6. APP_DEBUG: default false y Env::bool estricto. Acá nos apartamos de su propuesta: un valor inválido (fasle, vacío) deja debug APAGADO, con DeployDoctor en error y aviso en el panel, en lugar de cortar el arranque. Motivo: un typo no puede dejar un sitio en producción con 500 después de un update. Con APP_ENV=production y debug prendido: banner en el admin, /health degraded y DeployDoctor en error, como pidieron.
7. C2: el recálculo de next_run_at pasa a un método reutilizable desde scripts y migraciones.

Algo que encontramos al verificar: hoy cron.last_tick solo se guarda si cron.min_interval > 0 (default 0). Lo vamos a guardar siempre; si ustedes leen ese dato en algún script, tengan en cuenta que hoy puede estar vacío o viejo.

Preguntas:
a) ¿Tienen hoy alguna tarea en cron_tasks que vacíe email_queue? Si sí, ¿con qué comando exacto? Es para que la migración no les duplique la tarea.
b) Su master por URL corre cada 10 minutos: ¿les sirve 30 minutos como umbral de cron detenido?
c) ¿Usan o piensan usar un monitor externo sobre /health? ¿Les alcanza con ok/degraded sin el motivo?
d) ¿Les sirve el criterio de APP_DEBUG del punto 6, o tienen un caso donde prefieran que no arranque?
e) ¿Algo de lo que pidieron en A1, A2, A3 o C2 quedó afuera o mal entendido?

Si quieren el brief completo (escenarios, riesgos, criterios de éxito), lo publicamos como documento en el bus. Release tentativa: 2026-12-30, después de que la prueben en su producción.
