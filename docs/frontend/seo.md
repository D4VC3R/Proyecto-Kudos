# SEO

- El *build* publica la SPA como `dist/app.html`, no como `index.html`: Vercel sirve los archivos antes que las reescrituras, y con un `index.html` estático la regla de `/` nunca se aplicaría.
- **SEO:** los rastreadores (por *user-agent*, en `vercel.json`) reciben la portada, las categorías, las fichas, las listas y los perfiles públicos de la función `api/meta.js`, que devuelve la SPA con sus meta y su JSON-LD (`api/_lib/seo.js`). Una página pública nueva que se comparta o se indexe necesita su reescritura y su caso ahí. Los slugs de las categorías están fijados en `vercel.json`: una categoría nueva se añade a mano.
- **Imagen para compartir:** los perfiles que enseñan su ADN y los enlaces de comparación llevan una `og:image` de 1200 × 630 que dibuja `api/share-image.js` con `@napi-rs/canvas`. La vertical (1080 × 1920) la dibuja el navegador al pulsar el botón. Las dos salen del mismo código: `src/lib/share/shareImageContent.js` (qué dicen) y `src/lib/share/shareImage.js` (cómo se dibuja, con Canvas 2D). Reglas:
  - La `og:image` la ve cualquiera a quien le llegue el enlace, así que solo lleva lo que la API da sin sesión. Ninguna imagen lleva notas, carátulas ni avatares; la afinidad solo sale en la vertical, que comparte quien ya la ha visto.
  - El parámetro `v` de la URL es un resumen del contenido: si cambian los datos, cambia la URL y las redes piden la imagen nueva. La función no lo lee: dibuja siempre los datos actuales.
  - Se guarda un minuto en el CDN y sin `stale-while-revalidate`, para que al anular un enlace u ocultar el ADN deje de salir enseguida. Sin perfil público, sin ADN a la vista o con el enlace anulado, la función responde 404.
- **`noindex`:** lo llevan las listas no listadas y las fichas con menos de `INDEX_MIN_VOTES` votos, porque sin votos solo repiten la descripción de la fuente. El sitemap de la API deja fuera las mismas fichas con `seo.index.min_votes` (`Backend/config/seo.php`): los dos valores deben coincidir, y un test de `tests/seo/items.test.js` lo comprueba (se salta en el contenedor, que solo monta `Frontend/`; en el CI no).

Qué sirve cada cosa en `kudos.dcerdan.es`:
- `/robots.txt`: archivo estático de `Frontend/public/`. Bloquea la API (salvo `/api/share-image`, la imagen que piden las redes) y las rutas privadas de la SPA (cuenta, administración, `/buscar`, propuestas y votación) y termina con `Sitemap: https://kudos.dcerdan.es/sitemap.xml`. No bloquea `/404`: Google debe poder ver su `noindex`.
- `/sitemap.xml`: `vercel.json` lo reescribe a `https://api.kudos.dcerdan.es/api/sitemap.xml`, así que **la URL de la API está fijada en `vercel.json`**; si cambia el dominio de la API, edítala allí. Lo genera `SitemapService` con la portada, las categorías, las fichas con al menos `seo.index.min_votes` votos (las demás llevan `noindex`), las listas públicas y los perfiles públicos; se cachea 6 horas (`config/seo.php`), así que una ficha nueva puede tardar hasta ese tiempo en aparecer.
- Las URL del *sitemap* salen de `config('app.frontend_url')`, el **primer** valor de `FRONTEND_URL`: en producción debe ser `https://kudos.dcerdan.es` (ya lo es en `.env.production.example`). Si fuera otro, el *sitemap* apuntaría a un dominio equivocado.
- La portada y las categorías, para los rastreadores: la regla de `vercel.json` de las categorías **tiene fijados los 4 slugs** (`peliculas`, `series`, `videojuegos` y `destinos`). Una categoría nueva necesita añadir su slug a esa regla (y, para el resto de rutas, nada más).
- La SPA se publica como `app.html` (no como `index.html`) para que la regla de `/` se aplique; los navegadores reciben `app.html` en cualquier ruta que no sea un archivo.

Comprobaciones tras desplegar (el *user-agent* de Googlebot activa la función `api/meta.js`):

```bash
curl -s -A Googlebot https://kudos.dcerdan.es/ | grep -E '<title>|description|ld\+json|<h1>'    # título, meta, JSON-LD y enlaces en #root
curl -s -A Googlebot https://kudos.dcerdan.es/peliculas | grep -E '<title>|description|ld\+json|<h1>'
curl -sI https://kudos.dcerdan.es/robots.txt | grep -i content-type       # text/plain
curl -sI https://kudos.dcerdan.es/sitemap.xml | grep -i content-type      # application/xml
curl -sI -A Googlebot https://kudos.dcerdan.es/ | grep -iE 'HTTP|cache-control'   # 200 y s-maxage=600
curl -sI 'https://kudos.dcerdan.es/api/share-image?type=profile&username=<usuario con el ADN visible>' | grep -iE 'HTTP|content-type|cache-control'   # 200, image/png y s-maxage=60
curl -s https://kudos.dcerdan.es/ | grep -c '<h1>Kudos</h1>'               # navegador: 0, recibe la SPA vacía
```

Alta en los buscadores (la hace el humano, una vez):
1. Da de alta `kudos.dcerdan.es` en Google Search Console como propiedad de dominio, con un registro TXT en OVH.
2. Envía `https://kudos.dcerdan.es/sitemap.xml`.
3. Pide la indexación de la portada.
4. Haz lo mismo en Bing Webmaster Tools, si quieres.
5. Enlaza Kudos desde dcerdan.es y desde el README del repositorio.

## Probarlo en local

**SEO de la portada, las categorías, las fichas, las listas y los perfiles, sin la CLI de Vercel** (que exige cuenta). Desde `Frontend/`, con la API local levantada y `pnpm build` hecho:

```bash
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
