# Contribuir a Kudos

Las reglas completas están en [docs/guia-agentes.md](docs/guia-agentes.md) y valen igual para personas y para agentes de IA. Lo esencial:

1. **Las tareas son [issues de GitHub](https://github.com/D4VC3R/Proyecto-Kudos/issues)**, con la etiqueta `etapa-N` de su etapa. Las nuevas se abren con la plantilla de tarea.
2. **Una rama por issue**, `etapa-N/<issue>-descripcion`. En `main` no se hace ningún commit: todo entra por un pull request con el CI en verde.
3. **Commits** en español, con el formato `Área: descripción` y `Issue: #N` en el cuerpo.
4. **El backend se ejecuta con Sail** desde `Backend/` (`./vendor/bin/sail test`, `./vendor/bin/sail pint --dirty`), nunca con el PHP de tu máquina. Los tests van contra PostgreSQL y no llaman a APIs reales.
5. **El frontend** se comprueba desde `Frontend/` con `docker compose run --rm kudos-frontend pnpm lint`, `pnpm test` y `pnpm build`.
6. **El PR** sigue [la plantilla](.github/pull_request_template.md), cuenta cómo se ha verificado y termina con `Closes #N`.

El código va en inglés; los comentarios, los textos de la interfaz y los commits, en español. Antes de cambiar algo de producto, un contrato de la API o una integración nueva, pregunta en la issue (guía §6).

Cómo levantar el entorno: [docs/infra/entorno-local.md](docs/infra/entorno-local.md).
