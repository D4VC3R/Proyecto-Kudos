# Kudos: frontend

SPA de Kudos (React 19 y Vite 8) que consume la API de `Backend/`; se despliega en Vercel. La estructura y las reglas están en [docs/frontend/arquitectura.md](../docs/frontend/arquitectura.md), y cómo levantarla en local, en [docs/infra/entorno-local.md](../docs/infra/entorno-local.md) §5.

## Comandos

En el host no hay Node: van con `docker compose run --rm kudos-frontend …`.

- `pnpm dev`: servidor de desarrollo, en el puerto 5174 (es lo que lanza `docker compose up`).
- `pnpm build` y `pnpm preview`: compila en `dist/` y lo sirve en el puerto 4174.
- `pnpm lint`: ESLint sobre `src/`, con las reglas de hooks y de accesibilidad.
- `pnpm test`: tests de Node (`tests/`): `seo/` prueba `api/`; `lib/`, las funciones puras de `src/`, y `config/`, `vite.config.js` y `vercel.json`. Uno suelto, con `node --test tests/lib/<archivo>`.
- `pnpm check:classes`: comprueba que las clases de Tailwind de `src/` están en el CSS compilado (antes, `pnpm build`).

Los que no usan ese contenedor se lanzan desde la raíz del repositorio y explican sus opciones en su cabecera:

- Tests E2E: [docs/frontend/e2e.md](../docs/frontend/e2e.md).
- `Frontend/scripts/visual-check.sh`: capturas, contraste, foco y desbordamiento por ruta, ancho y tema.
- `Frontend/scripts/perf/measure.sh`: CLS, LCP y alturas, y comparación de dos versiones ([docs/frontend/rendimiento.md](../docs/frontend/rendimiento.md)).
- `Frontend/scripts/og-image/og-image.sh`: regenera `public/og.png`, la imagen que ven las redes al compartir una página sin imagen propia.
