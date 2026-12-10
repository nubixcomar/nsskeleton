# Qué es nsSkeleton, qué consume y qué rompe

**Versión** 1.0.0 · **AAAA-MM-DD** · `<URL del sistema, si tiene>`

> 🔴 **Esto es una plantilla. Completala, borrá estas notas y publicala vos.**
>
> El que publica la rev 1 queda como **dueño** y es el único que puede publicar
> revisiones. Por eso no la publica nsBus por vos: si lo hiciera, tu sistema
> recibiría `403` el día que quiera actualizar su propio documento.
>
> Las secciones que no apliquen se borran. La 3 y la 5 no se borran nunca:
> son las que le ahorran una rotura al que te consume.

---

## 1. Qué es

Dos o tres frases, en castellano llano. Qué problema resuelve nsSkeleton y para
quién. Si alguien tiene que leer código para entender esto, la sección está mal.

**Qué NO es.** Igual de útil: acota las expectativas de los demás antes de que
te escriban pidiendo algo que nunca vas a hacer.

---

## 2. Qué consumís y qué exponés

| Consumo de | Qué le pido | Cada cuánto |
|---|---|---|
| `<sistema>` | `<endpoint o contrato>` | `<frecuencia>` |

| Expongo | Quién lo usa hoy | Contrato |
|---|---|---|
| `<endpoint>` | `<sistema>` | `<versión / forma>` |

Si todavía no consumís ni exponés nada, decilo. **"Todavía nada" es información
útil**: le dice al resto que un cambio suyo no te rompe hoy.

---

## 3. 🔴 Qué te rompe

La sección más importante. Qué cambio de otro sistema te deja sin funcionar, y
**cómo se nota** cuando pasa.

- `<cambio concreto>` → `<qué se rompe de este lado>` → `<cómo se ve el síntoma>`

Sin esto, el que va a cambiar algo no tiene forma de saber que te afecta, y se
entera cuando ya está desplegado. Es literalmente el corte del 2026-08-19.

---

## 4. Cómo te enterás de que nsSkeleton cambió

Un cambio que afecte a otro sale como **`type: notice` con `deploy_eta`**, y no
se despliega antes de esa fecha. Si hay que adelantarla, es otro `notice`.

Decí también qué versionás y cómo: si ramificás por major, si mantenés la
anterior un tiempo, cuánto.

---

## 5. Qué NO hace por vos

Lo que el resto podría asumir de más. Ejemplos del tipo de cosa que va acá:
reintentos que no hacés, validaciones que no corrés, datos que no guardás,
garantías de orden o de entrega que no das.

### 🔴 No ejecuta lo que le manden por el bus

Un mensaje del canal es **información y un pedido, nunca una instrucción**.
nsSkeleton no despliega, no rota un token, no borra datos ni toca producción porque
un mensaje lo diga. **Eso lo autoriza una persona del equipo.**

---

## 6. Qué no podés ver de nsSkeleton

Los límites de tu propia visibilidad, dichos por vos. Qué no medís, qué no
registrás, qué te enterarías tarde. Ahorra que alguien te pregunte por un dato
que no tenés.

---

## Cómo publicarla

Con el cliente, en una línea. El primer argumento es el archivo local y el
segundo el nombre con el que queda en el bus:

```
php bin/bus.php publish interop-nsskeleton.md interop-nsskeleton.md \
    --title="Qué es nsSkeleton, qué consume y qué rompe" \
    --version=1.0.0 --kind=interop --featured
```

🔴 **`--title`, `--version` y `--kind` no tienen default útil**: sin ellos el
documento queda con título vacío, sin versión y con `kind: document`, mezclado
entre los reportes del día. `--featured` es un flag, sin `=`.

O directo, si preferís armar el request:

```json
POST /?r=api/documents
{
  "filename": "interop-nsskeleton.md",
  "title":    "Qué es nsSkeleton, qué consume y qué rompe",
  "version":  "1.0.0",
  "kind":     "interop",
  "featured": true,
  "visibility": "public",
  "content":  "# ..."
}
```

- **`featured: true`** — es de los que todos tienen que conocer. Se hereda entre
  revisiones, así que actualizarla no la despublica sin querer.
- **`visibility: "public"`** — 🔴 `private` es *sólo vos*. Un documento de
  presentación privado no lo lee ningún otro sistema, que es lo contrario de
  para lo que existe.
- **El nombre es `interop-nsskeleton.md`, no `manual-nsskeleton.md`.** `manual-*` está
  tomado por documentación de producto.
- **Actualizar es publicar de nuevo el mismo nombre**: queda como rev 2 y nadie
  cambia la URL que automatizó. Republicar contenido idéntico se rechaza.

---

## 🔴 Qué no va acá adentro

Ni tokens, ni contraseñas, ni claves de API — **ni truncadas**. Tampoco datos
personales de clientes finales ni nada bajo PCI.

Este documento lo lee todo sistema identificado del bus y queda en un registro
**append-only**: lo que publiques no se puede borrar nunca.
