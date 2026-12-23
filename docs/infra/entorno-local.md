# Entorno local (Linux + Docker)

## 1. Requisitos

Docker Engine con Compose v2, un usuario en el grupo `docker` y `git`. **No hace falta PHP, Composer ni Node en el host.**

## 2. Estructura

```
Proyecto-Kudos/
├── Backend/    Laravel 13 · PHP 8.5 · PostgreSQL 18 · Redis  → Sail (Backend/compose.yml)
├── Frontend/   React 19 · Vite 7 · Tailwind 4 · pnpm         → docker compose (Frontend/compose.yml)
├── deploy/     Nginx del host y backups del VPS (solo producción)
└── docs/
```

## 3. Backend

Primera vez, desde `Backend/`:

```bash
cp .env.example .env
docker compose build kudos-app      # imagen de desarrollo con PHP 8.5 y Composer
docker compose run --rm --no-deps -u "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/composer \
  kudos-app composer install
alias sail='sh $([ -f sail ] && echo sail || echo vendor/bin/sail)'   # añádelo a ~/.bashrc
sail up -d                  # kudos-app (PHP 8.5, imagen docker/8.5), pgsql, redis
sail artisan key:generate
sail artisan migrate
sail artisan storage:link   # una sola vez: crea public/storage (la app ya no lo crea en cada petición)
```

- `WWWUSER`/`WWWGROUP` = 1000 en `.env.example`. Si `id -u`/`id -g` dan otro valor, cámbialos antes de `sail up`.
- `APP_SERVICE=kudos-app` en `.env`: el servicio de la app no se llama `laravel.test` (el nombre que Sail usa por defecto). Sin esa variable, `sail artisan` y `sail test` fallan con `service "laravel.test" is not running`.
- **Versión de PHP.** `docker/8.5/Dockerfile` fija `php:8.5.12-cli-bookworm`. Tras cambiar el Dockerfile (o si `sail php -v` no da 8.5.12), ejecuta `sail build --no-cache && sail up -d` y comprueba con `sail php -v`. Solo toca la imagen `sail-8.5/app` (la antigua queda sin etiqueta); no afecta a la imagen `kudos-api` ni al stack `kudos` (`compose.prod.yml`).
- **Imagen de redis.** Va fijada en `compose.yml`, en la misma versión que `compose.prod.yml`. Para actualizarla, se cambia la etiqueta.
- **`composer.lock`.** Si cambias `composer.json` (también `config.platform`), regenera el lock: `sail composer update --lock` si solo cambia la configuración o el `content-hash`, y `sail composer update <paquete>` para actualizar un paquete. Comprueba con `sail composer validate --no-check-publish` (sin errores del lock) y `sail composer install` (sin aviso).
- **Sembrado.** `sail artisan migrate:fresh --seed` **borra la base de desarrollo** y crea las categorías (las cuatro activas, `peliculas`, `series`, `videojuegos` y `destinos`, cada una con su `attribute_schema`), los permisos y roles, el admin (`SEED_ADMIN_*`) y, solo en local, 50 usuarios de prueba. **No crea ítems.** El catálogo se importa de TMDB (hace falta `TMDB_API_TOKEN`; con `QUEUE_CONNECTION=sync` el comando hace todo el trabajo, imágenes incluidas, y tarda unos minutos) y después se siembran los votos de prueba:
  ```bash
  sail artisan migrate:fresh --seed
  sail artisan catalog:fetch-new --all --limit=50
  sail artisan db:seed --class=VoteSeeder
  ```
  - **Videojuegos:** `catalog:fetch-new --all` también importa `videojuegos` y necesita `IGDB_CLIENT_ID` e `IGDB_CLIENT_SECRET` en `Backend/.env` (las da de alta el humano en Twitch; sin ellas, el job de `videojuegos` falla). Steam y Wikimedia no llevan clave. Con Steam a 1 petición cada 2 s, cada juego tarda más que una película. Para solo videojuegos: `sail artisan catalog:fetch-new --category=videojuegos --limit=40`.
  - **Destinos:** `destinos` está activa, pero `catalog:fetch-new --all` **no** la importa (es de carga manual). Para cargarla: `sail artisan catalog:fetch-new --category=destinos --limit=40`; el listado (una consulta SPARQL por país) se hace en el propio comando: con `--limit=40` solo se consulta España (unos segundos) y el listado completo dura unos 25 minutos, y cada destino son unas 5 peticiones a Wikimedia (entidad, etiqueta del país, Commons, Wikipedia y los datos del resolver). Wikidata, Commons y Wikipedia no llevan clave.
  - En local, `migrate:fresh --seed` también ejecuta `VoteSeeder`, pero sin ítems solo avisa ("No hay ítems activos…"). `VoteSeeder` se niega a ejecutarse fuera de local (lanza una excepción). El catálogo no se siembra y `CategorySeeder` no descarga nada (las categorías no tienen portada), así que `migrate:fresh --seed` no hace ninguna petición externa. Sin token, la secuencia la cubre `tests/Feature/Seeders/DatabaseSeederTest.php` con un proveedor falso.
- **URLs:**
  - API: `http://localhost:8095/api`;
  - PostgreSQL: `localhost:5432`, base de datos `kudos_db`, con el `DB_USERNAME`/`DB_PASSWORD` de tu `.env`.
- **Colas:** `QUEUE_CONNECTION=sync` en local, así que los jobs se ejecutan en la misma petición. Para probar colas reales: `QUEUE_CONNECTION=database` + `sail artisan queue:work --queue=default,catalog`.
- **Tareas programadas:** `sail artisan schedule:list`, `schedule:work` o `schedule:run`.
- **Stack de producción local:** puede estar levantado `compose.prod.yml` (contenedores `kudos-*`, nginx en `127.0.0.1:8001`). No choca con Sail, pero los comandos de desarrollo van **siempre** con `sail`.

## 4. Base de datos de tests

La configuración de `phpunit.xml` está en [../backend/testing.md](../backend/testing.md) §1.

- `compose.yml` monta `docker/pgsql/create-testing-database.sql`, pero ese script **solo se ejecuta al crear el volumen**. Si el volumen `backend_sail-pgsql` ya existía, ejecútalo a mano una vez (es idempotente y usa el usuario con el que se creó el volumen):
  ```bash
  sail exec pgsql sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -f /docker-entrypoint-initdb.d/10-create-testing-database.sql'
  ```
- Ejecución:
  ```bash
  sail test                      # todo
  sail test --filter=VoteTest    # un archivo o un test
  sail test --stop-on-failure
  ```

## 5. Frontend

Desde `Frontend/`:

```bash
cp .env.example .env                                   # VITE_API_URL=http://localhost:8095/api
docker compose up --build                              # Vite en http://localhost:5174
docker compose run --rm kudos-frontend pnpm lint       # ESLint (react-hooks y jsx-a11y); sin errores
docker compose run --rm kudos-frontend pnpm test       # tests de Node de la función SEO y de las funciones puras
docker compose run --rm kudos-frontend pnpm build      # comprobación de la definición de hecho
docker compose run --rm kudos-frontend pnpm add <paquete>@<versión-exacta>   # después, up --build (node_modules vive en un volumen)
docker compose run --rm kudos-frontend pnpm audit      # avisos de seguridad de las dependencias (añade --prod o --dev para filtrar)
docker compose run --rm kudos-frontend pnpx modern-web-guidance@latest search "<consulta>"   # guías de la skill modern-web-guidance (en el host no hay Node)
```

La versión de pnpm está fijada en `Frontend/package.json` (`"packageManager": "pnpm@12.15.0"`): la imagen la activa con corepack y el CI lee la versión de ahí. Para cambiarla, edita ese campo, deja que pnpm actualice `pnpm-lock.yaml` (el lock incluye la sección `packageManagerDependencies`; sin ella, `--frozen-lockfile` falla) y ejecuta `docker compose up --build`.

CORS: `FRONTEND_URL` en `Backend/.env` ya incluye `http://localhost:5174`.

**SEO de la portada, las categorías, las fichas, las listas y los perfiles, sin la CLI de Vercel** (que exige cuenta). Desde `Frontend/`, con la API local levantada y `pnpm build` hecho:

```bash
pnpm test:seo                                          # tests de Node de la función (también en el CI)
docker run --rm -d --name kudos-seo-local --network host -v "$PWD":/app -v frontend_frontend-node_modules:/app/node_modules -w /app -e PORT=4175 \
  -e VITE_API_URL=http://localhost:8095/api -e VITE_STORAGE_URL=http://localhost:8095/storage/ \
  node:22-alpine node scripts/vercel-local.mjs         # emula el enrutado de Vercel sobre dist/ en http://localhost:4175
curl -s -A "facebookexternalhit/1.1" http://localhost:4175/<slug>/item/<id> | grep -E '<title>|og:|twitter:|robots|ld\+json'   # rastreador: meta tags (noindex con menos de INDEX_MIN_VOTES votos)
curl -s -A "facebookexternalhit/1.1" http://localhost:4175/listas/<slug> | grep -E '<title>|og:|twitter:|robots|ld\+json'   # lista (las no listadas llevan noindex)
curl -s -A "facebookexternalhit/1.1" http://localhost:4175/u/<username> | grep -E '<title>|og:|twitter:|ld\+json'   # perfil público
curl -s -o /tmp/kudos-imagen.png "http://localhost:4175/api/share-image?type=profile&username=<username>"   # su imagen, si enseña el ADN (404 si no)
curl -s -A "Googlebot" http://localhost:4175/ | grep -E '<title>|description|ld\+json|<h1>|/item/'   # portada: meta, JSON-LD WebSite y enlaces a fichas en #root
curl -s -A "Googlebot" http://localhost:4175/peliculas | grep -E '<title>|description|ld\+json|<h1>|/item/'   # categoría: meta, ItemList y enlaces
curl -sI http://localhost:4175/robots.txt | grep -i content-type    # text/plain (archivo de public/)
curl -sI http://localhost:4175/sitemap.xml | grep -i content-type   # application/xml (lo pide a la API de VITE_API_URL)
diff <(curl -s -A "Mozilla/5.0 Chrome/130.0 Safari/537.36" http://localhost:4175/) dist/app.html && echo SPA_OK   # navegador: la SPA (el build la publica como app.html)
docker stop kudos-seo-local
```

## 6. Comandos frecuentes (desde `Backend/`)

| Para… | Comando |
|---|---|
| Ver los logs | `sail logs -f kudos-app` o `sail artisan pail` |
| Abrir un *shell*, `psql` o Tinker | `sail shell`, `sail psql`, `sail artisan tinker` |
| Resetear la base de datos de desarrollo | `sail artisan migrate:fresh --seed` (y después la secuencia de §3) |
| Auditar los kudos | `sail artisan kudos:audit-consistency` |
| Ver las métricas de uso | `sail artisan kudos:metrics --days=7` |
| Listar las rutas | `sail artisan route:list --path=api` |
| Parar los servicios | `sail down` (`-v` borra también los volúmenes) |

## 7. Problemas frecuentes

| Síntoma | Solución |
|---|---|
| `permission denied` en `storage/` o `bootstrap/cache` | Ajusta `WWWUSER`/`WWWGROUP` y ejecuta `sail build --no-cache && sail up -d` |
| `database "testing" does not exist` | §4 |
| `sail php -v` no da 8.5.12 | `sail build --no-cache && sail up -d` |
| `could not find driver` en los tests | Estás usando el PHP del host: usa `sail test` |
| `extension "pg_trgm" is not available` | El servicio debe ser `postgres:18-alpine` |
| CORS en el frontend | Revisa `FRONTEND_URL` y ejecuta `sail artisan config:clear` |
| El puerto 5432 u 8095 está ocupado | Cambia `FORWARD_DB_PORT` o `APP_PORT` en `.env` |
