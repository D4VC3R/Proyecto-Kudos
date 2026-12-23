# 💻 Proyecto Kudos - Frontend

<img src="https://skillicons.dev/icons?i=react,vite,tailwind" alt="Frontend Stack" />

> SPA de Kudos (React 19 + Vite 8) que consume la API de `Backend/`; se despliega en Vercel.

---

## 📦 ¿Qué incluye?

El proyecto está configurado con las siguientes herramientas para mantener un código limpio, estructurado y escalable:

- **Core:** ⚛️ React (JSX) + ⚡ Vite + 🎨 Tailwind CSS
- **Enrutamiento:** 🛣️ React Router DOM
- **Peticiones HTTP:** 🌐 Axios *(Configurado de forma centralizada en `src/core/axiosClient.js`)*
- **Estado y Caché:** 🐻 Zustand + 🔄 React Query
- **Formularios y Validación:** 📝 React Hook Form + 🛡️ Zod
- **UI y Experiencia:** ✨ Lucide Icons + 🎬 Framer Motion + 🔔 react-hot-toast

---

## 🧰 Scripts

- `pnpm dev`: servidor de desarrollo de Vite.
- `pnpm build`: compila la aplicación para producción.
- `pnpm preview`: sirve la compilación en local (puerto 4174).
- `pnpm lint`: ESLint (reglas de `react-hooks` y `jsx-a11y`) sobre `src/`.
- `pnpm test`: todos los tests de Node (`tests/seo`, `tests/lib` y `tests/build`).
- `pnpm test:seo`: tests de Node de las funciones de `api/`.
- `pnpm test:lib`: tests de Node de las funciones puras de `src/` (`tests/lib/`).
- `pnpm test:build`: tests de Node de `vite.config.js` (el renombrado a `app.html` y los chunks `vendor-*`).
- `pnpm test:e2e`: tests E2E de Playwright (`e2e/`). Necesitan la API de los E2E, así que en local se lanzan con `docker compose -f compose.e2e.yml run --rm playwright` y se paran con `docker compose -f compose.e2e.yml down`: ver [../docs/frontend/e2e.md](../docs/frontend/e2e.md).
- `pnpm check:classes`: comprueba que solo se usan clases Tailwind que existen.
- `scripts/visual-check.sh`: verificación visual automática con Playwright dentro de Docker (no instala nada en el host). Con el frontend en `localhost:5174`, para cada ruta, ancho y tema hace una captura a página completa y comprueba errores de JS y de consola, desbordamiento horizontal, un solo `h1`, contraste del texto (4,5:1; 3:1 en texto grande) y el anillo de foco de los 15 primeros Tab (≥ 3:1). Se lanza desde la raíz del repo:

  ```bash
  Frontend/scripts/visual-check.sh --routes / --widths 360
  Frontend/scripts/visual-check.sh --routes /admin,/admin/users --auth --widths 1440
  Frontend/scripts/visual-check.sh --routes rutas.json --themes all --out .claude/ciclo/<ID>/capturas
  ```

  - `--routes` (obligatorio): lista separada por comas o un `.json` con un array de rutas, cada una `"/x"` o `{ "path": "/x", "auth": true, "name": "opcional", "click": "selector" }`. `click` es el selector de Playwright que se pulsa tras cargar la página (para medir lo que no tiene URL, como una pestaña); también acepta un array de selectores, que se pulsan en orden (un menú y luego un modal). `mocks` es un array de `{ "url", "method"?, "status"?, "delay"?, "expectCalls"?, "json" }` que responde esas peticiones sin llegar al backend (`expectCalls` es el número exacto de peticiones que debe responder ese mock; si responde otro número, la fila falla y la diferencia va a `callMismatches` de `report.json`), `delay` (opcional, entero ≥ 0, en ms) hace que la respuesta simulada espere ese tiempo, para fotografiar un estado de carga (por ejemplo, `{ "path": "/", "mocks": [{ "url": "**/api/home", "delay": 30000, "json": {} }] }` deja la portada en su esqueleto; si una ruta tiene algún mock con `delay`, la carga espera a `load` y no a `networkidle`, y después 1,5 s), `clock` una fecha ISO que fija `Date`, `expectConsole` un array de cadenas: un `console.error` que contenga alguna no cuenta como fallo y va a `expectedConsole` del `report.json` (por ejemplo, `{ "path": "/listas/no-existe", "expectConsole": ["Failed to load resource"] }` para el 404 intencionado), y `expectText` una cadena o un array de cadenas que deben verse en la página (sin distinguir mayúsculas); si falta alguna, la fila falla (por ejemplo, `{ "path": "/ruta-que-no-existe", "expectText": ["Error 404"] }`), y `dialog` (`true`) que tras los `click` hay un diálogo abierto y comprueba que el foco entra y el Tab no sale, que `aria-labelledby` le da nombre, que cabe en la ventana (con `--height 640` también), que la rueda sobre el fondo no desplaza la página, que Escape lo cierra y que el foco vuelve al último elemento pulsado fuera de él (sin disparador, como la recompensa diaria, no se comprueba la vuelta); los fallos van a `dialog.failures` de `report.json` y la tabla añade la columna `dialogo`. Ejemplo de `clock`: `{ "path": "/", "auth": true, "name": "recompensa", "clock": "2099-01-01T12:00:00", "mocks": [{ "url": "**/api/profile/daily-claim", "method": "POST", "expectCalls": 1, "json": { "data": { "status": "claimed", "streak": 7, "kudos": 1250 }, "meta": { "kudos_awarded": 30, "base_kudos": 15, "multiplier": 2, "is_new_record": true, "is_critical": true, "server_date": "2099-01-01" } } }], "click": "role=button[name=/Toca para abrir/]" }`. Otro ejemplo, con `click` como cadena: `{ "path": "/profile", "auth": true, "name": "perfil-votos", "click": "role=tab[name=\"Historial de Votos\"]" }`. El Tab empieza en el elemento pulsado.
  - `--widths` (por defecto `360,768,1440`), `--height` (`900`), `--base` (`http://localhost:5174`).
  - `--themes`: `current` (por defecto), `all` (4 paletas × claro y oscuro) o una lista como `azulejo-dark,original-light`. Aplica `localStorage['kudos.theme']` antes de cargar.
  - `--auth`: las rutas de la lista van con sesión. Inicia sesión por la interfaz con el usuario del *seeder* local: `visual-check.sh` lee `SEED_ADMIN_EMAIL` y `SEED_ADMIN_PASSWORD` de `Backend/.env` (se sustituyen con `KUDOS_VISUAL_EMAIL` y `KUDOS_VISUAL_PASSWORD`).
  - `--out`: carpeta de salida (por defecto `.claude/ciclo/visual-check/`) con las capturas `ruta-ancho-tema[-sesion].png`, `report.json` (incluye `focus.order`, el orden del Tab) y `storageState.json`. Este último lleva el token de la sesión: no se commitea (`.claude/ciclo/` está ignorada).
  - Salida por consola: una tabla resumen y el detalle de cada fila que falla. Código de salida: `0` todo bien, `1` alguna comprobación falla, `2` error de la herramienta (argumentos, *login* o frontend caído).
  - El contraste no mide los textos sobre una imagen, un degradado o una capa superpuesta (los cuenta como `skipped` en `report.json`).
- `scripts/perf/measure.sh`: mide CLS, LCP y el alto de bloques en cargas en frío con perfiles de escritorio y de móvil limitado, en la imagen de Playwright de `compose.e2e.yml`; compara dos builds con `--compare main`. Se lanza desde la raíz del repo: ver [../docs/frontend/rendimiento.md](../docs/frontend/rendimiento.md).
- `scripts/og-image/og-image.sh`: regenera `public/og.png`, la imagen de 1200×630 que ven las redes al compartir la portada, las categorías y las páginas sin imagen propia (`api/_lib/seo.js`). La dibuja `og-image.html` con la paleta Azulejo y las fuentes de `node_modules`, así que antes hay que tener instaladas las dependencias en el volumen de `compose.yml`. Se lanza desde la raíz del repo con `Frontend/scripts/og-image/og-image.sh`. Después de desplegar una imagen nueva, LinkedIn y otras redes siguen mostrando la vieja hasta que se les pide que vuelvan a leer la página (en LinkedIn, con el Post Inspector).

---

## 🗂 Estructura

- `src/`: la SPA, con una carpeta por función en `features/` ([arquitectura](../docs/frontend/arquitectura.md#1-estructura)).
- `api/`: funciones de Vercel: las meta para los rastreadores y la imagen para compartir.
- `tests/seo/`: tests de la función SEO.
- `e2e/`: tests E2E de Playwright (`playwright.config.js`, `compose.e2e.yml`).
- `scripts/`: utilidades de desarrollo (`check-tailwind-classes.mjs`, `visual-check.sh`, `perf/`, `og-image/`).

Detalle en [../docs/frontend/arquitectura.md](../docs/frontend/arquitectura.md). Cómo ejecutar los comandos con Docker: [../docs/infra/entorno-local.md](../docs/infra/entorno-local.md) §5.

---

## ⚙️ Variables de Entorno

Copia el archivo de ejemplo `.env.example` a `.env` y ajusta los valores si hace falta. Para desarrollo local, las siguientes variables por defecto deberían ser suficientes para conectar con el backend:

```env
VITE_API_URL=http://localhost:8095/api
VITE_STORAGE_URL=http://localhost:8095/storage/
```

---

## 🐳 Docker (Desarrollo)

Para levantar el entorno local de forma aislada, sitúate en el directorio raíz del `Frontend/` y ejecuta:

```bash
docker compose up --build
```

📍 Vite quedará compilando y disponible en: **[http://localhost:5174](http://localhost:5174)**

---

## 🔌 Nota de Integración con Backend

> ⚠️ **IMPORTANTE:** Para evitar que las peticiones al servidor sean bloqueadas por políticas **CORS**, es necesario registrar la URL del cliente en el servidor.

En el directorio `Backend/`, abre el archivo `.env` y asegúrate de definir la ruta exacta del frontend:

```env
FRONTEND_URL=http://localhost:5174
```

*(Recuerda reiniciar el servidor o el contenedor del backend si ya estaba levantado para que aplique esta nueva configuración).*