---
code: RM-025
title: v1.23 — producción segura
status: 💡 Idea
priority: P2
start_tentative: 2027-01-04
due_tentative: 2027-01-29
version: 1.23.0
briefs: []
plans: []
owner: nubixcomar
created: 2026-12-16
updated: 2026-12-16
---

# RM-025 — v1.23 — producción segura

## Descripción
Desplegar y operar la base de producción sin subir de más ni abrir el MySQL a internet, y sin que un update debilite lo que protege los secretos.

## Objetivo y valor
Menos riesgo en producción: no se publican logs ni tests en el server, no se abre el 3306 para cada arreglo de datos, los backups con `db.sql` no terminan en git.

## Alcance macro
- **Incluye:**
- **B1 · deploy:** manifiesto de lo que sí se sube (en vez de exclusiones), deploy por commit (árbol limpio y pusheado, commit registrado en el server), secuencia backup → migraciones → subida → verificación HTTP con vuelta atrás, aviso de archivos sobrantes en el server. Verificado: `Deployer::EXCLUDE` solo excluye `.git`, `vendor`, `node_modules`, `tools/bin`, `landing/downloads`. nsCheckout aporta `bin/deploy-prod.php`.
- **B2 · canal de operaciones por HTTPS:** HMAC + IP habilitada + token de un solo uso para backup de tablas, migraciones, consultas de solo lectura y arreglos de datos que guardan las filas afectadas y quedan en auditoría. Hoy `RemoteMigrate` cubre solo migraciones.
- **D4 · `.gitignore` protegido:** el updater nunca quita reglas de ignore sin preguntar; test de rutas sensibles (`.env*`, `*.sql`, `storage/backups`, `*.local`); pre-commit hook opcional.
- **B3 · zona horaria:** pedirla en la instalación, mostrarla con el desfase en `/admin/cron` y `/health`, alinear `time_zone` de la sesión MySQL con PHP.
- **No incluye:** Clientes de API (RM-027).

## Dependencias
- Origen: Auditoría 2 de nsCheckout (nsBus `20261216-002759-c76b5c`, acusada el 2026-12-16). Texto completo en `app-agentic/knowledge/nsbus/pedidos/2026-12-16-auditoria-2-nscheckout.md`.

## Hitos
| Hito | Fecha tentativa | Estado |
|------|-----------------|--------|
| Brief | 2027-01-04 | 📋 |
| Release 1.23.0 | 2027-01-29 | 📋 |

## Briefs y planes vinculados
| Código | Nombre | Estado |
|--------|--------|--------|
| — | — | — |

## Historial de re-planificación
| Fecha | Cambio (de → a) | Motivo |
|-------|-----------------|--------|
| 2026-12-16 | — → RM-025 | Backlog propuesto por la auditoría 2 de nsCheckout |

## Notas
- Depende de cerrar RM-024. B2 es el ítem más grande y sensible: brief propio con revisión de seguridad.
