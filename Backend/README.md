# Kudos: backend

API de Kudos: Laravel 13 (PHP 8.5) sobre PostgreSQL 18 y Redis. Se despliega en un VPS con Docker.

Todo se ejecuta con Laravel Sail, desde `Backend/`:

```bash
./vendor/bin/sail up -d
./vendor/bin/sail artisan migrate --seed          # categorías, roles y usuarios; el catálogo se importa aparte
./vendor/bin/sail test --filter=EmitVoteTest      # sin --filter, la suite completa
./vendor/bin/sail pint --dirty
./vendor/bin/sail artisan list                    # los comandos propios: catalog, items, kudos, wishlist…
./vendor/bin/sail artisan route:list --path=api
```

La especificación OpenAPI, generada con Scramble, está en `/docs/api` en local, y el CI la publica en GitHub Pages.

| Para… | Lee |
|---|---|
| Levantarlo por primera vez e importar el catálogo | [entorno-local.md](../docs/infra/entorno-local.md) |
| Saber dónde va cada cosa | [arquitectura.md](../docs/arquitectura.md) |
| Las reglas de las capas y las trampas conocidas | [backend/arquitectura.md](../docs/backend/arquitectura.md) |
| Las reglas del producto: votos, kudos, listas, parte social | [backend/dominios.md](../docs/backend/dominios.md) |
| Las respuestas y los errores de la API | [backend/api.md](../docs/backend/api.md) |
| Escribir tests | [backend/testing.md](../docs/backend/testing.md) |
