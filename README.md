# Proyecto Kudos

<p align="center">
  <img src="./Frontend/public/logo.svg" alt="Logo Kudos" width="200" />
</p>

Kudos es una comunidad para puntuar pelis, series, videojuegos y destinos: votas lo que conoces, guardas lo que te falta, creas listas, propones lo que aún no está y sumas kudos por participar.

> **Kudos 2.0.** Una comunidad para puntuar pelis, series, videojuegos y destinos, con listas públicas o privadas, propuestas y kudos por participar. La documentación está en [docs/](docs/README.md).

---

## 🚀 Tecnologías utilizadas

**Backend**: Laravel 12, PHP 8.5, PostgreSQL 18, Redis, Docker (Laravel Sail)  
  <img src="https://skillicons.dev/icons?i=laravel,php,postgres,redis,docker" alt="Backend Stack" />

**Frontend**: React 18, JavaScript, Tailwind CSS 3, Vite 6, pnpm  
  <img src="https://skillicons.dev/icons?i=react,js,tailwind,vite" alt="Frontend Stack" />

**Otros**: Git, GitHub  
  <img src="https://skillicons.dev/icons?i=git,github" alt="Dev Tools" />

---

## 📦 Librerías y herramientas

- **Backend**: Laravel Sanctum, Spatie Laravel Permission, Intervention Image. En desarrollo: Laravel Breeze, Laravel Sail, Laravel Pint y PHPUnit 11.
- **Frontend**: React Router, Axios, Zustand, TanStack Query (React Query), React Hook Form, Zod, Lucide Icons, Framer Motion, react-hot-toast, clsx y tailwind-merge.

---


## 🏗 Estructura del proyecto
```text
.
├── .github/workflows/      # tests.yml (CI) y docs.yml (phpDocumentor al hacer push a main)
├── Backend/                # API Laravel (Sail en desarrollo, compose.prod.yml en producción)
│   ├── app/
│   │   ├── Actions/
│   │   ├── Catalog/        # proveedores, enriquecimiento e importación del catálogo
│   │   ├── Console/Commands/   # con la subcarpeta Catalog/
│   │   ├── Contracts/
│   │   ├── Http/           # Controllers, Middleware, Requests, Resources
│   │   ├── Jobs/           # con la subcarpeta Catalog/
│   │   ├── Models/
│   │   ├── Notifications/
│   │   ├── Policies/
│   │   ├── Providers/
│   │   ├── Rules/
│   │   ├── Services/
│   │   └── Support/
│   ├── bootstrap/
│   ├── config/
│   ├── database/
│   │   ├── factories/
│   │   ├── migrations/
│   │   └── seeders/
│   ├── docker/
│   │   ├── 8.5/            # imagen de Sail (desarrollo)
│   │   ├── pgsql/          # crea la base de datos de tests `testing`
│   │   └── prod/           # php.ini, PHP-FPM, Nginx interno y entrypoint
│   ├── docs/               # contrato de la API (`api-contract.md`)
│   ├── public/
│   ├── routes/             # api.php, auth.php, console.php
│   ├── scripts/            # verify-test-db-guard.sh
│   ├── storage/
│   └── tests/
│       ├── Concerns/
│       ├── Feature/
│       ├── Fixtures/
│       └── Unit/
├── Frontend/               # React + Vite (desplegado en Vercel)
│   ├── api/                # función SEO de Vercel
│   ├── public/
│   ├── scripts/            # check-tailwind-classes.mjs
│   ├── src/
│   │   ├── app/
│   │   ├── components/
│   │   ├── core/
│   │   ├── hooks/
│   │   ├── lib/
│   │   ├── pages/
│   │   ├── routes/
│   │   └── store/
│   └── tests/seo/          # tests de la función SEO (pnpm test:seo)
├── deploy/                 # Nginx del host y copias de seguridad del VPS
├── deploy.sh               # despliegue en producción
└── docs/                   # documentación de Kudos 2.0
```

---

## 🛠 Puesta en marcha

No hace falta PHP, Composer ni Node en tu máquina, solo Docker con Compose v2. El backend se levanta con Laravel Sail desde `Backend/` y el frontend con `docker compose up --build` desde `Frontend/`.

El paso a paso está en [docs/infra/entorno-local.md](docs/infra/entorno-local.md). Para producción, consulta [deploy/README.md](deploy/README.md) y [docs/infra/produccion.md](docs/infra/produccion.md).

---

## 🧪 Tests

Los tests del backend son de PHPUnit y se ejecutan **siempre con Sail**, contra una base de datos PostgreSQL aparte llamada `testing`: nunca SQLite ni la base de datos de desarrollo (`tests/TestCase.php` aborta si la base de datos no es `testing`). Ninguno hace peticiones a APIs externas reales: `tests/TestCase.php` activa `Http::preventStrayRequests()` y cada petición tiene que estar simulada con `Http::fake()`.

Desde `Backend/`, con los servicios levantados:

```bash
./vendor/bin/sail up -d
./vendor/bin/sail test                          # todos los tests
./vendor/bin/sail test --filter=EmitVoteTest    # un archivo o un test
```

Si el volumen de PostgreSQL ya existía antes de añadir la base de datos `testing`, créala una vez:

```bash
./vendor/bin/sail exec pgsql sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -f /docker-entrypoint-initdb.d/10-create-testing-database.sql'
```

Más detalle en [docs/infra/entorno-local.md](docs/infra/entorno-local.md) §4 y [docs/backend/testing.md](docs/backend/testing.md). El frontend no incluye tests de la SPA: se comprueba que compila con `docker compose run --rm kudos-frontend pnpm build` desde `Frontend/`, y la función SEO de `Frontend/api/` tiene tests de Node (`pnpm test:seo`). En GitHub, `.github/workflows/tests.yml` ejecuta estos tests contra PostgreSQL y compila el frontend en cada pull request y en cada push a `main` y `rediseno-fase-0` ([docs/backend/testing.md](docs/backend/testing.md) §7).

---

## 📚 Documentación

- [docs/README.md](docs/README.md): índice de la documentación.
- [docs/guia-agentes.md](docs/guia-agentes.md): reglas de trabajo.
- [docs/roadmap/README.md](docs/roadmap/README.md): tablero de tareas.
- [Backend/README.md](Backend/README.md): arquitectura del backend.
- [Backend/docs/api-contract.md](Backend/docs/api-contract.md): contrato JSON de la API.
- [Frontend/README.md](Frontend/README.md): frontend.
- [deploy/README.md](deploy/README.md): despliegue en producción.

---

## 👤 Autor

Kudos lo desarrolla **David Cerdán Valero**. Empezó como proyecto final del ciclo de Desarrollo de Aplicaciones Web en el IES Paco Mollà y ha seguido creciendo como Kudos 2.0.

- Portfolio: [dcerdan.es](https://dcerdan.es)
- Caso de estudio de Kudos: [dcerdan.es/es/proyectos/kudos](https://dcerdan.es/es/proyectos/kudos)

---

## 📄 Licencia

Este proyecto se distribuye bajo la licencia MIT. Consulta el archivo [LICENSE](LICENSE).
