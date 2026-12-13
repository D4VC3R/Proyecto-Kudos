---
name: ciclo-tareas
description: Resuelve de forma automática las issues de Kudos en GitHub. Cada issue la implementa kudos-implementador y la revisa kudos-revisor con contexto limpio; la sesión principal abre el PR, espera al CI y lo fusiona. Úsala cuando el humano pida avanzar, empezar o continuar con las issues o las tareas.
argument-hint: "[número de issue | cantidad de issues]"
---

# Ciclo de issues de Kudos

Tú eres la sesión principal: eliges la issue, lanzas los dos agentes e integras. No implementas ni revisas, y mantienes tu contexto pequeño: de los agentes solo recibes informes mínimos (estado, línea de tests y qué validar): el detalle está en `pr.md` y `revision.md`, que no lees enteros. Reglas de fondo: `docs/guia-agentes.md`.

Todos los comandos `gh` llevan `--repo D4VC3R/Proyecto-Kudos`. Si `gh` o `git push` fallan por un error de GitHub (5xx o `Something went wrong`), espera unos 60 s (`timeout 60 tail -f /dev/null`) y repite, hasta 5 veces.

**Argumento:** un número de issue (`#212` o `212`) hace solo esa; una cantidad (`3`) hace como máximo esas; sin argumento, sigue hasta una condición de parada.

**Definiciones al día:** si en esta sesión ha cambiado algún archivo de `.claude/agents/`, añade al prompt de ese agente: "Antes de nada, lee `.claude/agents/<agente>.md` y síguelo; prevalece sobre tus instrucciones".

## 0. Preparación (una vez por sesión)

Desde la raíz del repo:
1. `git switch main`, `git status --short` vacío y `git pull --ff-only origin main`. Si hay cambios sin commitear, para y pregunta.
2. `gh auth status`. Sin sesión, para y pide al humano que ejecute `gh auth login`.
3. Desde `Backend/`: `./vendor/bin/sail up -d`.

## 1. Elegir la issue

1. `gh issue list --state open --limit 200 --json number,title,labels` y quédate con las que tienen etiqueta `etapa-N`. La **etapa actual** es la N más baja que tenga issues abiertas.
2. Candidatas: las de la etapa actual sin las etiquetas `humano` ni `epica`, por número ascendente.
3. Para cada candidata, sus dependencias nativas de GitHub ("bloqueada por"): `gh api repos/D4VC3R/Proyecto-Kudos/issues/<n>/dependencies/blocked_by --jq '[.[] | select(.state == "open") | .number]'`. Vale la primera que devuelve `[]`.

Si en la etapa actual solo quedan épicas o issues de `humano`, o ninguna tiene sus dependencias cerradas, para (§5): toca dividir la épica o que decida el humano. Pasar a la etapa siguiente con issues abiertas en la actual requiere que el humano lo pida.

## 2. Preparar la rama

Desde `main` actualizado: `git switch -c etapa-N/<n>-<descripcion-corta>`. Después: `gh issue edit <n> --add-assignee @me` y `gh issue comment <n> --body "En curso en la rama <rama>."`.

## 3. Implementar

Lanza `kudos-implementador` con `name: "impl-<n>"`, el número de la issue y la rama. Si la issue tiene la etiqueta `mecanica`, pásale `model: "sonnet"`.

- `HECHO` (con la línea de tests y, como mucho, 2 líneas de `Validar:`) → paso 4.
- `BLOQUEO` → comenta en la issue el motivo y la pregunta, añádele la etiqueta `humano`, vuelve a `main` (`git switch main && git branch -D <rama>`, si la rama no tiene commits) y pregunta al humano con `AskUserQuestion`. Con su respuesta, vuelve a lanzar el paso 3 o pasa a la siguiente issue.

## 4. Revisar

Lanza `kudos-revisor` con `name: "rev-<n>"`, el número de la issue y la rama.

- `VEREDICTO: APROBADO` → paso 5.
- `VEREDICTO: CORRECCIONES` → pasa la lista tal cual al implementador con `SendMessage` (`to: "impl-<n>"`). Cuando responda, avisa al revisor con `SendMessage` (`to: "rev-<n>"`) de que hay commits nuevos. Máximo **3 rondas** entre revisión y CI; a la cuarta, para y pregunta al humano.
- `VEREDICTO: BLOQUEADA` → como el `BLOQUEO` del paso 3.

## 5. Integrar

1. `git status --short` vacío y `git log --oneline main..` con los commits del implementador.
2. `git push -u origin <rama>`.
3. El título es la primera línea de `.claude/ciclo/<n>/pr.md` sin `Título: ` (`sed -n '1s/^Título: //p'`), y el cuerpo, desde la tercera (`tail -n +3 … > .claude/ciclo/<n>/pr-cuerpo.md`). `gh pr create --base main --head <rama> --title "<título>" --body-file .claude/ciclo/<n>/pr-cuerpo.md`, con un `--label` por cada etiqueta de la issue.
4. `gh pr comment <pr> --body-file .claude/ciclo/<n>/revision.md`.
5. `gh pr checks <pr> --watch --fail-fast`, con el *timeout* máximo de Bash; si se corta, vuelve a lanzarlo. Si en 2 minutos no aparece ningún check, para.
6. **CI en rojo:** `gh run view <id> --log-failed | tail -200 > .claude/ciclo/<n>/ci-<intento>.log` y pásale esa ruta al implementador con `SendMessage`. Luego el revisor mira lo nuevo (paso 4) y, aprobado, `git push origin <rama>` y vuelve al punto 5.
7. **CI en verde:** `gh pr merge <pr> --merge` (nunca `--admin`, `--squash` ni `--rebase`). Comprueba que `gh issue view <n> --json state --jq .state` da `CLOSED` (lo cierra el `Closes #n` del PR); si no, `gh issue close <n> --comment "Hecha en #<pr>."`.
8. `git switch main && git pull --ff-only origin main && git branch -d <rama>`.

## 6. Cerrar y seguir

1. Escribe al humano 5–8 líneas: issue, enlace del PR, la línea real de los tests y el resultado del CI, rondas de corrección y lo que tiene que validar. Sale del informe corto del implementador (`Tests:` y `Validar:`), sin leer `pr.md` entero. Si necesitas las notas, extrae solo esa sección: `sed -n '/^## Notas/,/^Closes/p' .claude/ciclo/<n>/pr.md`.
2. De cada issue solo te guardas ese resumen. El estado vive en GitHub y en git: tras una compactación, vuelve al paso 1.
3. Siguiente issue (paso 1).

## Condiciones de parada (avisa al humano y termina)

- No queda ninguna issue que se pueda hacer en la etapa actual (§1).
- Un bloqueo, o algo prohibido por R10 o R11.
- 3 rondas de corrección sin aprobar.
- Un fallo del entorno que no se arregla solo (Docker caído, base de datos `testing` inaccesible…).
- Se ha alcanzado la cantidad del argumento.

**Límite de uso:** si un agente se corta por el límite de uso, no lances otro: cuando se restablezca, retómalo con `SendMessage` y conservará lo que había leído.

**Consumo:** para medir una issue, suma el `usage` de los mensajes del asistente (deduplicados por `message.id`) en `~/.claude/projects/<proyecto>/<sesión>/subagents/agent-*.jsonl`.
