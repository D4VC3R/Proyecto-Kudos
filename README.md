# Kudos

<p align="center">
  <img src="./Frontend/public/logo.svg" alt="Logo Kudos" width="160" />
</p>

<p align="center">
  <strong>Encuentra a gente con tus gustos y descubre lo próximo que te va a gustar.</strong><br />
  <a href="https://kudos.dcerdan.es">kudos.dcerdan.es</a>
</p>

Kudos es una comunidad para valorar películas, series, videojuegos y destinos, en español. Votas lo que conoces, guardas en tu *wishlist* lo que te falta, creas listas y comentas, y sumas kudos por participar. Cada valoración construye un perfil de gustos que sirve para descubrir contenido y, más adelante, personas afines.

El catálogo se importa de APIs gratuitas (TMDB, IGDB, Steam, Wikidata, Wikipedia y Wikimedia Commons) con su atribución, y el proyecto no tiene ánimo de lucro.

## Stack

| Parte | Tecnologías |
|---|---|
| API | Laravel 12, PHP 8.5, PostgreSQL 18, Redis, Sanctum, spatie/laravel-permission, Intervention Image |
| Web | React 18, Vite 6, React Router 7, TanStack Query, Zustand, React Hook Form + Zod, Tailwind CSS 3, Framer Motion, Leaflet |
| Infraestructura | Docker (Laravel Sail en desarrollo), VPS con Docker Compose para la API, Vercel para la web, imágenes en GHCR, GitHub Actions |

## Arranque rápido

Solo hace falta Docker con Compose v2: ni PHP, ni Composer, ni Node en tu máquina.

**API**, desde `Backend/`:

```bash
cp .env.example .env
docker compose build kudos-app
docker compose run --rm --no-deps -u "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/composer kudos-app composer install
./vendor/bin/sail up -d
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate --seed
./vendor/bin/sail artisan storage:link
```

**Web**, desde `Frontend/`:

```bash
cp .env.example .env
docker compose up --build          # http://localhost:5174
```

El catálogo no se siembra: se importa con `catalog:fetch-new` y necesita las claves de las APIs. La guía completa, con el catálogo de prueba y los problemas frecuentes, está en [docs/infra/entorno-local.md](docs/infra/entorno-local.md).

## Tests

```bash
./vendor/bin/sail test                                   # desde Backend/: PHPUnit contra PostgreSQL (base `testing`)
docker compose run --rm kudos-frontend pnpm lint         # desde Frontend/
docker compose run --rm kudos-frontend pnpm test
docker compose run --rm kudos-frontend pnpm build
```

Los tests del backend nunca usan SQLite ni llaman a APIs reales. El CI de GitHub Actions ejecuta todo lo anterior en cada pull request. Detalle: [docs/backend/testing.md](docs/backend/testing.md).

## Documentación

- [docs/README.md](docs/README.md): índice de la documentación (arquitectura, base de datos, integraciones, producción y legal).
- [docs/adr/](docs/adr/README.md): decisiones de arquitectura.
- [Backend/docs/api-contract.md](Backend/docs/api-contract.md): contrato JSON de la API.
- [CONTRIBUTING.md](CONTRIBUTING.md) y [docs/guia-agentes.md](docs/guia-agentes.md): cómo se trabaja en el repositorio.
- [deploy/README.md](deploy/README.md): despliegue en el VPS.

## Autor

Kudos lo desarrolla **David Cerdán Valero**. Empezó como proyecto final del ciclo de Desarrollo de Aplicaciones Web en el IES Paco Mollà y ha seguido creciendo después.

- Portfolio: [dcerdan.es](https://dcerdan.es)
- Caso de estudio: [dcerdan.es/es/proyectos/kudos](https://dcerdan.es/es/proyectos/kudos)

## Licencia

MIT. Consulta [LICENSE](LICENSE).
