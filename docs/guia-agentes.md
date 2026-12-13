# Guía de trabajo

Reglas y flujo para cualquiera que cambie el código, persona o agente. Las tareas viven en [GitHub Issues](https://github.com/D4VC3R/Proyecto-Kudos/issues), con una etiqueta `etapa-N` por etapa. El histórico de Kudos 2.0 (las fichas de las fases 0–5 y del rediseño) ya no está en el repositorio: lo conserva la etiqueta `roadmap-2.0`.

## 1. Reglas

Las marcadas con 🔒 las hace cumplir el hook [`.claude/hooks/proteger-bash.sh`](../.claude/hooks/proteger-bash.sh) o una regla `deny` de [`.claude/settings.json`](../.claude/settings.json). El resto depende de quien trabaja y de la revisión.

| # | Regla |
|---|---|
| R1 | Los documentos describen la intención; **el código es la verdad**. Si se contradicen, sigue el código y corrige el documento. |
| R2 🔒 | PHP, Artisan y Composer se ejecutan **dentro de Sail**, desde `Backend/`: `./vendor/bin/sail test`, `./vendor/bin/sail artisan …`, `./vendor/bin/sail pint`. Nunca en el host. Entorno: [infra/entorno-local.md](infra/entorno-local.md). |
| R3 🔒 | Los tests van contra la base de datos PostgreSQL `testing`, nunca contra SQLite. No quites la protección de `tests/TestCase.php`. |
| R4 | Ningún test hace peticiones reales: `Http::preventStrayRequests()` y `Http::fake()` con *fixtures* ([backend/testing.md](backend/testing.md) §5). |
| R5 | Migraciones siempre **nuevas**, con un `down()` que funcione, y compatibles hacia atrás (*expand/contract*): una columna no se borra ni se renombra en el mismo despliegue que deja de usarla, porque volver a la imagen anterior no deshace una migración. |
| R6 | Cambio acotado a la issue: no refactorices lo que no toca. Pasa `./vendor/bin/sail pint --dirty` antes de hacer el commit (el CI exige `pint --test`). |
| R7 | El contrato JSON solo se amplía: los campos no se renombran ni se quitan sin una issue que lo prevea. |
| R8 | No borres tests ni desactives validaciones, *policies* o middlewares para que algo pase. |
| R9 | Sin secretos en el repo. Cada variable nueva va vacía en `Backend/.env.example` y `Backend/.env.production.example`, y se documenta en [infra/produccion.md](infra/produccion.md) §3. |
| R10 🔒 | **Prohibido sin permiso del humano:** el VPS, `deploy.sh` y cualquier comando contra producción; APIs de pago o pruebas que caduquen; incumplir los términos de una API ([integraciones/fuentes-externas.md](integraciones/fuentes-externas.md) §1); enviar correos reales o crear cuentas en servicios externos. |
| R11 🔒 | Git: en `main` no se hace ningún commit; todo entra por un PR desde una rama `etapa-N/<issue>-descripcion`. Nunca `push` a `main`, `--force` ni `--no-verify`. Fusionar no despliega: el despliegue lo lanza el humano. |
| R12 | Si la issue es inviable, mucho mayor de lo que describe o exige una decisión de §6, **para y pregunta**. Nunca des por hecho algo sin verificarlo. |
| R13 | Los comentarios explican el **porqué**, no el qué, y no citan IDs de tareas (`F5-02`) ni de issues: la trazabilidad la dan el commit, el PR y `git blame`. |

## 2. Flujo de una issue

La skill [`/ciclo-tareas`](../.claude/skills/ciclo-tareas/SKILL.md) lo automatiza con dos agentes ([`.claude/agents/`](../.claude/agents/)):

| Paso | Quién | Qué hace |
|---|---|---|
| Elegir | Sesión principal | La primera issue abierta de la etapa más baja con issues abiertas, sin las etiquetas `humano` ni `epica`, y sin dependencias abiertas (la relación "bloqueada por" de GitHub). Crea la rama y se asigna la issue. |
| Implementar | `kudos-implementador` (Opus; Sonnet si la issue lleva `mecanica`) | Lee la issue, explora el código, implementa, verifica (§3), actualiza la documentación afectada y hace los commits (§4). Deja la descripción del PR. |
| Revisar | `kudos-revisor` (Opus, solo lectura) | Con el contexto limpio revisa el diff contra los criterios de la issue y estas reglas. Aprueba o devuelve una lista de correcciones al mismo implementador (3 rondas como máximo). |
| Integrar | Sesión principal | Sube la rama, abre el PR con `Closes #N`, publica la revisión, espera al CI y fusiona. Si el CI falla, el implementador lo corrige y el revisor mira solo lo nuevo. |

**Por qué así:** cada subagente nuevo empieza de cero y vuelve a leer lo que necesita. Explorar e implementar son pasos dependientes, así que los hace un solo agente; la revisión sí gana con un contexto limpio, y le basta con leer el diff.

**Épicas:** las etapas lejanas tienen una sola issue con la etiqueta `epica`. Antes de empezar una etapa, el humano y la sesión principal la dividen en issues concretas, que pasan a ser *sub-issues* de la épica; los agentes no lo hacen por su cuenta.

## 3. Definición de "hecho"

- [ ] Se cumplen los **criterios de aceptación** de la issue.
- [ ] **Backend tocado:** `./vendor/bin/sail test` en verde, con tests nuevos que cubren el cambio. Un bug corregido lleva un test que fallaba antes del arreglo.
- [ ] **Frontend tocado:** desde `Frontend/`, `docker compose run --rm kudos-frontend pnpm build`, `pnpm lint` y `pnpm test` terminan bien, y se ha probado a mano el flujo tocado.
- [ ] **Migraciones:** `down()` y `migrate:fresh` probados **contra `testing`** (desde `Backend/`: `docker compose exec -T -e DB_DATABASE=testing kudos-app php artisan migrate:fresh`, `… migrate:rollback --step=N`, `… migrate`).
- [ ] Se cumplen R4, R9 y R13, y los documentos de referencia afectados están al día.

## 4. Commits, PR e issues

- **Commits:** `Área: descripción`, en español. Áreas: `Votos`, `Catálogo`, `Ranking`, `Social`, `Tests`, `Frontend`, `Infra`, `Despliegue`, `Legal`, `Docs`, `Seguridad`, `General`. Un commit por unidad lógica (el código con sus tests; la documentación al final), con `Issue: #N` en el cuerpo.
- **PR:** el título es como un commit. La descripción sigue [`.github/pull_request_template.md`](../.github/pull_request_template.md) y termina con `Closes #N`, así que la issue se cierra al fusionar. Lleva las etiquetas de su issue.
- **Revisión:** antes de fusionar, el PR recibe un comentario `## Revisión independiente` con cada criterio y su evidencia. GitHub no deja aprobar un PR propio; el comentario deja constancia.
- **Fusión:** solo con el workflow `Tests` en verde, con `gh pr merge --merge` (nunca *squash*, *rebase* ni `--admin`). Los arreglos van en commits nuevos en la misma rama, sin reescribir el historial.
- **Issues nuevas:** con la plantilla [`.github/ISSUE_TEMPLATE/tarea.md`](../.github/ISSUE_TEMPLATE/tarea.md). Las dependencias se marcan con la relación nativa "bloqueada por" de GitHub, y las issues de una épica son sus *sub-issues*.
- **Bloqueos:** si una issue necesita al humano, recibe un comentario con el motivo y la pregunta, y la etiqueta `humano`. No hace falta ningún PR.

## 5. Convenciones

**Backend** ([backend/arquitectura.md](backend/arquitectura.md)):
- Controller → Form Request → Action (una escritura transaccional) o Service (lógica reutilizable) → Model. Sin repositorios.
- Toda respuesta JSON pasa por `app/Http/Resources`. Los errores siguen el formato `{"error": {"code", "message", "details?"}}` de `bootstrap/app.php`.
- Los parámetros ajustables (pesos, umbrales, recompensas) van en `config/*.php`. `env()` solo se usa dentro de `config/`.
- Nombres en inglés. Comentarios y mensajes al usuario, en español.

**Frontend** ([frontend/arquitectura.md](frontend/arquitectura.md)):
- Cada página tiene un hook `hooks/pages/useXPage.js` que devuelve `{ state, actions }`. Las llamadas a la API van solo en `hooks/<dominio>/`, con React Query.
- Solo se usan clases Tailwind que existan; lo nuevo se define en el `@theme` de `Frontend/src/index.css`.
- Textos de la interfaz en español, tuteando.

**Dependencias nuevas:** solo si la issue las prevé o se justifican en el PR; con versión fijada y sin servicios de pago.

## 6. Pregunta al humano antes de…

- decidir algo de producto que no esté en la issue ni en [producto/vision.md](producto/vision.md): textos legales, pesos y umbrales, diseño visual nuevo;
- cambiar un contrato de la API que la issue no prevea;
- integrar una API nueva o una cuyos términos hayan cambiado respecto a lo documentado.
