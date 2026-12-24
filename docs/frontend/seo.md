# SEO

La SPA llega vacía al navegador, así que los rastreadores (por *user-agent*, en `Frontend/vercel.json`) reciben las páginas públicas de la función `Frontend/api/meta.js`, que devuelve la SPA con sus meta y su JSON-LD (`api/_lib/seo.js`). Las rutas de este documento son relativas a `Frontend/`.

## Reglas

- **Una página pública nueva** que se comparta o se indexe necesita su reescritura en `vercel.json` y su caso en `api/meta.js`. Una categoría nueva, añadir su slug a la regla de las categorías, que los tiene fijados.
- **El *build* publica la SPA como `dist/app.html`**, no como `index.html`: Vercel sirve los archivos antes que las reescrituras, y con un `index.html` estático la regla de `/` nunca se aplicaría.
- **`noindex`:** lo llevan las listas no listadas y las fichas con menos de `INDEX_MIN_VOTES` votos, porque sin votos solo repiten la descripción de la fuente. El sitemap de la API deja fuera las mismas fichas con `seo.index.min_votes` (`Backend/config/seo.php`): los dos valores deben coincidir, y un test de `tests/seo/items.test.js` lo comprueba (se salta en el contenedor, que solo monta `Frontend/`; en el CI no).
- **Una persona sin biografía** también lleva `noindex` y queda fuera del sitemap: su página solo tendría el nombre y unos títulos que ya se indexan.
- **`/sitemap.xml`** es una reescritura a la API, con su dominio fijado en `vercel.json`: si cambia, edítalo allí. Lo genera `SitemapService` y se cachea 6 horas, lo que puede tardar en aparecer una ficha nueva. Sus URL usan el **primer** valor de `FRONTEND_URL`, que en producción debe ser `https://kudos.dcerdan.es`.
- **`/robots.txt`** (`public/`) bloquea la API, salvo `/api/share-image`, y las rutas privadas de la SPA. No bloquea `/404`: Google debe poder ver su `noindex`.

## Imagen para compartir

Los perfiles que enseñan su ADN y los enlaces de comparación llevan una `og:image` de 1200 × 630 que dibuja `api/share-image.js` con `@napi-rs/canvas`. La vertical (1080 × 1920) la dibuja el navegador al pulsar el botón. Las dos salen del mismo código: `src/lib/share/shareImageContent.js` (qué dicen) y `src/lib/share/shareImage.js` (cómo se dibuja, con Canvas 2D).

- La `og:image` la ve cualquiera a quien le llegue el enlace, así que solo lleva lo que la API da sin sesión. Ninguna imagen lleva notas, carátulas ni avatares; la afinidad solo sale en la vertical, que comparte quien ya la ha visto.
- El parámetro `v` de la URL es un resumen del contenido: si cambian los datos, cambia la URL y las redes piden la imagen nueva. La función no lo lee: dibuja siempre los datos actuales.
- Se guarda un minuto en el CDN y sin `stale-while-revalidate`, para que al anular un enlace u ocultar el ADN deje de salir enseguida. Sin perfil público, sin ADN a la vista o con el enlace anulado, la función responde 404.

## Comprobarlo en producción

```bash
curl -s -A Googlebot https://kudos.dcerdan.es/ | grep -E '<title>|description|ld\+json|<h1>'    # título, meta, JSON-LD y enlaces en #root
curl -s -A Googlebot https://kudos.dcerdan.es/peliculas | grep -E '<title>|description|ld\+json|<h1>'
curl -sI https://kudos.dcerdan.es/robots.txt | grep -i content-type       # text/plain
curl -sI https://kudos.dcerdan.es/sitemap.xml | grep -i content-type      # application/xml
curl -sI -A Googlebot https://kudos.dcerdan.es/ | grep -iE 'HTTP|cache-control'   # 200 y s-maxage=600
curl -sI 'https://kudos.dcerdan.es/api/share-image?type=profile&username=<usuario con el ADN visible>' | grep -iE 'HTTP|content-type|cache-control'   # 200, image/png y s-maxage=60
curl -s https://kudos.dcerdan.es/ | grep -c '<h1>Kudos</h1>'               # navegador: 0, recibe la SPA vacía
```

## Probarlo en local

La CLI de Vercel exige cuenta; `scripts/vercel-local.mjs` emula su enrutado sobre `dist/`. Desde `Frontend/`, con la API local levantada y `pnpm build` hecho:

```bash
docker run --rm -d --name kudos-seo-local --network host -v "$PWD":/app -v frontend_frontend-node_modules:/app/node_modules -w /app -e PORT=4175 \
  -e VITE_API_URL=http://localhost:8095/api -e VITE_STORAGE_URL=http://localhost:8095/storage/ \
  node:22-alpine node scripts/vercel-local.mjs         # emula el enrutado de Vercel sobre dist/ en http://localhost:4175
curl -s -A "facebookexternalhit/1.1" http://localhost:4175/<slug>/item/<id> | grep -E '<title>|og:|twitter:|robots|ld\+json'   # rastreador: meta tags (noindex con menos de INDEX_MIN_VOTES votos)
curl -s -A "facebookexternalhit/1.1" http://localhost:4175/listas/<slug> | grep -E '<title>|og:|twitter:|robots|ld\+json'   # lista (las no listadas llevan noindex)
curl -s -A "facebookexternalhit/1.1" http://localhost:4175/u/<username> | grep -E '<title>|og:|twitter:|ld\+json'   # perfil público
curl -s -A "facebookexternalhit/1.1" http://localhost:4175/persona/<slug> | grep -E '<title>|og:|twitter:|robots|ld\+json'   # persona (noindex sin biografía)
curl -s -o /tmp/kudos-imagen.png "http://localhost:4175/api/share-image?type=profile&username=<username>"   # su imagen, si enseña el ADN (404 si no)
curl -s -A "Googlebot" http://localhost:4175/ | grep -E '<title>|description|ld\+json|<h1>|/item/'   # portada: meta, JSON-LD WebSite y enlaces a fichas en #root
curl -s -A "Googlebot" http://localhost:4175/peliculas | grep -E '<title>|description|ld\+json|<h1>|/item/'   # categoría: meta, ItemList y enlaces
curl -sI http://localhost:4175/robots.txt | grep -i content-type    # text/plain (archivo de public/)
curl -sI http://localhost:4175/sitemap.xml | grep -i content-type   # application/xml (lo pide a la API de VITE_API_URL)
diff <(curl -s -A "Mozilla/5.0 Chrome/130.0 Safari/537.36" http://localhost:4175/) dist/app.html && echo SPA_OK   # navegador: la SPA (el build la publica como app.html)
docker stop kudos-seo-local
```

## Alta en los buscadores

La hace el humano, una vez:

1. Da de alta `kudos.dcerdan.es` en Google Search Console como propiedad de dominio, con un registro TXT en OVH.
2. Envía `https://kudos.dcerdan.es/sitemap.xml`.
3. Pide la indexación de la portada.
4. Haz lo mismo en Bing Webmaster Tools, si quieres.
5. Enlaza Kudos desde dcerdan.es y desde el README del repositorio.
