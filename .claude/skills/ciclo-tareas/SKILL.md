---
name: ciclo-tareas
description: Resuelve de forma automática las issues de Kudos en GitHub. Cada issue la implementa kudos-implementador y la revisa kudos-revisor con contexto limpio; la sesión principal abre el PR, espera al CI y lo fusiona. Úsala cuando el humano pida avanzar, empezar o continuar con las issues o las tareas.
argument-hint: "[número de issue | cantidad de issues]"
---

# Ciclo de issues de Kudos

Tú eres la sesión principal: eliges la issue, lanzas los dos agentes e integras. No implementas ni revisas, y mantienes tu contexto pequeño: el detalle está en `pr.md` y `revision.md`, que no lees enteros. Reglas de fondo: `docs/guia-agentes.md`.

Todos los comandos `gh` llevan `--repo D4VC3R/Proyecto-Kudos`. Si `gh` o `git push` fallan por un error de GitHub (5xx o `Something went wrong`), espera unos 60 s (`timeout 60 tail -f /dev/null`) y repite, hasta 5 veces.

**Argumento:** un número de issue (`#212` o `212`) hace solo esa; una cantidad (`3`) hace como máximo esas; sin argumento, sigue hasta una condición de parada.

## 0. Preparación (una vez por sesión)

Desde la raíz del repo:
1. `git switch main`, `git status --short` vacío y `git pull --ff-only origin main`. Si hay cambios sin commitear, para y pregunta.
2. `gh auth status`. Sin sesión, para y pide al humano que ejecute `gh auth login`.
3. Desde `Backend/`: `./vendor/bin/sail up -d`.

## 1. Elegir la issue

1. **`main` en verde:** `gh run list --branch main --workflow tests.yml --limit 2 --json databaseId,status,conclusion`. Si la última ejecución terminada ha fallado, mira por qué (`gh run view <id> --log-failed | tail -60`). Si es la infraestructura (red, una descarga), `gh run rerun <id> --failed` y sigue; si es el código, para y avisa: con `main` en rojo no se puede desplegar.
2. `gh issue list --state open --limit 200 --json number,title,labels` y quédate con las que tienen etiqueta `etapa-N`. La **etapa actual** es la N más baja que tenga issues abiertas.
3. Candidatas: las de la etapa actual sin las etiquetas `humano` ni `epica`, por número ascendente.
4. Para cada candidata, sus dependencias nativas de GitHub ("bloqueada por"): `gh api repos/D4VC3R/Proyecto-Kudos/issues/<n>/dependencies/blocked_by --jq '[.[] | select(.state == "open") | .number]'`. Vale la primera que devuelve `[]`.

Si en la etapa actual solo quedan épicas o issues de `humano`, o ninguna tiene sus dependencias cerradas, para: toca cerrar la épica (§6), dividirla o que decida el humano. Pasar a la etapa siguiente con issues abiertas en la actual requiere que el humano lo pida.

## 2. Preparar la rama

Desde `main` actualizado: `git switch -c etapa-N/<n>-<descripcion-corta>`. Después: `gh issue edit <n> --add-assignee @me` y `gh issue comment <n> --body "En curso en la rama <rama>."`.

## 3. Implementar

Lanza `kudos-implementador` con `name: "impl-<n>"`, el número de la issue y la rama. Si la issue tiene la etiqueta `mecanica`, pásale `model: "sonnet"`.

- `HECHO` → paso 4.
- `BLOQUEO` → comenta en la issue el motivo y la pregunta, añádele la etiqueta `humano`, vuelve a `main` (`git switch main && git branch -D <rama>`, si la rama no tiene commits) y pregunta al humano con `AskUserQuestion`. Con su respuesta, vuelve a lanzar el paso 3 o pasa a la siguiente issue.

## 4. Abrir el PR y revisar a la vez

El CI y la revisión van en paralelo:
1. `git status --short` vacío y `git log --oneline main..` con los commits del implementador.
2. `git push -u origin <rama>`.
3. El título es la primera línea de `.claude/ciclo/<n>/pr.md` sin `Título: ` (`sed -n '1s/^Título: //p'`), y el cuerpo, desde la tercera (`tail -n +3 … > .claude/ciclo/<n>/pr-cuerpo.md`). `gh pr create --base main --head <rama> --title "<título>" --body-file .claude/ciclo/<n>/pr-cuerpo.md`, con un `--label` por cada etiqueta de la issue.
4. Lanza `kudos-revisor` con `name: "rev-<n>"`, el número de la issue y la rama. No esperes al CI: míralo cuando responda.

Según el veredicto:
- `APROBADO` → paso 5.
- `CORRECCIONES` → mira el CI (`gh pr checks <pr>`) y, si algo ha fallado, guarda su log (`gh run view <id> --log-failed | tail -200 > .claude/ciclo/<n>/ci-<intento>.log`). Pasa al implementador, en un solo `SendMessage` (`to: "impl-<n>"`), la lista tal cual y la ruta del log. Cuando responda, `git push origin <rama>` y avisa al revisor (`to: "rev-<n>"`) de que hay commits nuevos. Máximo **3 rondas** entre revisión y CI; a la cuarta, para y pregunta al humano.
- `BLOQUEADA` → como el `BLOQUEO` del paso 3, con el PR abierto.

## 5. Integrar

1. `git push origin <rama>`: el revisor puede haber añadido un commit.
2. Vuelve a generar `pr-cuerpo.md` como en el paso 4, `gh pr edit <pr> --body-file .claude/ciclo/<n>/pr-cuerpo.md` y `gh pr comment <pr> --body-file .claude/ciclo/<n>/revision.md`.
3. `gh pr checks <pr> --watch --fail-fast`, con el *timeout* máximo de Bash; si se corta, vuelve a lanzarlo. Si en 2 minutos no aparece ningún check, para.
4. **CI en rojo:** guarda el log y pásaselo al implementador como en el paso 4. Luego el revisor mira lo nuevo y vuelves al punto 1 (sin repetir el comentario de la revisión).
5. **CI en verde:** `gh pr merge <pr> --merge` (nunca `--squash` ni `--rebase`). Comprueba que `gh issue view <n> --json state --jq .state` da `CLOSED` (lo cierra el `Closes #n` del PR); si no, `gh issue close <n> --comment "Hecha en #<pr>."`.
6. `git switch main && git pull --ff-only origin main && git branch -d <rama>` y `rm -rf .claude/ciclo/<n>`: la descripción y la revisión ya están en el PR.

## 6. Cerrar y seguir

1. Escribe al humano 5–8 líneas: issue, enlace del PR, la línea real de los tests y el resultado del CI, rondas de corrección y lo que tiene que validar. Sale del informe corto del implementador (`Tests:` y `Validar:`).
2. De cada issue solo te guardas ese resumen. El estado vive en GitHub y en git: tras una compactación, vuelve al paso 1.
3. Siguiente issue (paso 1).

**Al terminar la última issue de una épica**, haz una pasada de sencillez antes de cerrarla: en una rama `etapa-N/<épica>-simplificar`, pasa la skill `simplify` sobre lo que ha añadido la etapa (`git diff <main antes de la etapa>..main -- Backend Frontend`), sin cambiar el comportamiento ni el contrato de la API. Ejecuta las comprobaciones de la guía §3, escribe `.claude/ciclo/<épica>/pr.md` (con `Relacionado con #<épica>` en lugar de `Closes`) y sigue desde el paso 4. Si no encuentra nada que merezca un PR, dilo y no lo abras. Cerrar la épica lo decide el humano.

## Condiciones de parada (avisa al humano y termina)

- No queda ninguna issue que se pueda hacer en la etapa actual (§1).
- Un bloqueo, o algo prohibido por R10 o R11.
- 3 rondas de corrección sin aprobar.
- Un fallo del entorno que no se arregla solo (Docker caído, base de datos `testing` inaccesible…).
- Se ha alcanzado la cantidad del argumento.

Si has fusionado algo, antes de terminar espera al workflow `Tests` de `main` (`gh run watch <id> --exit-status`) y di cómo ha quedado.

**Límite de uso:** si un agente se corta por el límite de uso, no lances otro: cuando se restablezca, retómalo con `SendMessage` y conservará lo que había leído.

**Consumo:** `.claude/skills/ciclo-tareas/scripts/consumo.py [AAAA-MM-DD]` da el coste de cada issue por agente y la media, desde esa fecha.
