# Puesta en marcha del VPS

## 1. DNS (panel de OVH)

| Registro | Tipo | Valor |
|---|---|---|
| `api.kudos` | A | IPv4 del VPS |
| `api.kudos` | AAAA | IPv6 del VPS (si tiene) |
| `kudos` | CNAME | El que indique Vercel al añadir el dominio (paso 8) |

Comprobar antes de seguir: `dig +short api.kudos.dcerdan.es` debe devolver la IP del VPS.
El registro CAA ya autoriza a Let's Encrypt.

## 2. Código

```bash
mkdir -p ~/apps
git clone https://github.com/D4VC3R/Proyecto-Kudos.git ~/apps/kudos
cd ~/apps/kudos/Backend
```

## 3. `.env.production`

```bash
cp .env.production.example .env.production
chmod 600 .env.production          # solo tu usuario puede leerlo
# Contraseña aleatoria de PostgreSQL escrita directamente en el fichero, sin mostrarla en pantalla:
sed -i "s|^DB_PASSWORD=.*|DB_PASSWORD=$(openssl rand -hex 24)|" .env.production
nano .env.production
```

En `nano`, rellena `SEED_ADMIN_EMAIL` y `SEED_ADMIN_PASSWORD`. Para la contraseña del admin puedes usar `openssl rand -hex 16`, y
guárdala en tu gestor de contraseñas. Las contraseñas de desarrollo o de Railway no valen.

Después genera la `APP_KEY`. El primer `run` construye la imagen, así que tarda unos minutos:

```bash
docker compose -f compose.prod.yml --env-file .env.production run --rm --no-deps app php artisan key:generate --show
```

Copia la salida (`base64:...`) en `APP_KEY=` dentro de `.env.production`.

## 4. Desplegar y sembrar

```bash
cd ~/apps/kudos
SKIP_BACKUP=1 ./deploy.sh
```

`SKIP_BACKUP=1` omite la copia previa de la base de datos y es solo para este primer despliegue,
cuando PostgreSQL aún no está en marcha y no hay nada que copiar. Los siguientes la hacen siempre.

La siembra no crea ítems y es rápida: solo categorías, permisos, roles y el
admin (los 50 usuarios de prueba y los votos solo se siembran en local). Después de `./deploy.sh`
(sin `nohup`):

```bash
kudos-dc run --rm app php artisan db:seed --force                # categorías, roles y el admin
kudos-dc run --rm app php artisan catalog:fetch-new --all        # solo encola; el worker importa
# --all omite destinos: su listado (unos 25 min) se hace en el propio proceso del comando
kudos-dc run --rm app php artisan catalog:fetch-new --category=destinos --limit=3000
kudos-dc logs -f worker                                          # Ctrl+C solo deja de mirar
```

Para el paso a Kudos 2.0, o para resetear una base con datos de prueba, sigue el *runbook* de
«Volver a empezar desde cero». Los datos son desechables,
pero no lo hagas cuando ya haya usuarios reales.

Comprobación local, antes de tocar Nginx:

```bash
kudos-dc ps                                        # todo "Up", postgres/redis/nginx "healthy"
curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:8001/up     # 200
sudo ss -tulpn | grep 8001                         # solo 127.0.0.1:8001
```

## 5. Nginx del host

```bash
sudo cp ~/apps/kudos/deploy/nginx/api.kudos.dcerdan.es.conf /etc/nginx/sites-available/api.kudos.dcerdan.es
sudo ln -s /etc/nginx/sites-available/api.kudos.dcerdan.es /etc/nginx/sites-enabled/
sudo nginx -t                    # valida la sintaxis ANTES de aplicar nada
sudo systemctl reload nginx      # reload, no restart: no corta las conexiones de dcerdan.es
curl -s -o /dev/null -w '%{http_code}\n' http://api.kudos.dcerdan.es/up    # 200
```

El bloque **sobrescribe** las cabeceras `X-Forwarded-*` en vez de añadir a las del cliente.
Este Nginx es la puerta de entrada, así que lo que mande el cliente en esas cabeceras no es de
fiar. El throttle del login se calcula por IP, y las URLs que genera la API dependen de
`X-Forwarded-Proto`.

## 6. Certificado

```bash
sudo certbot --nginx -d api.kudos.dcerdan.es
curl -sI https://api.kudos.dcerdan.es/up | head -1      # HTTP/2 200
```

Certbot añade el bloque 443 y la redirección de HTTP a HTTPS **en el fichero de
`/etc/nginx`**, así que a partir de aquí ese fichero tiene más líneas que la copia del
repositorio. Es lo esperado: la copia del repo es el punto de partida, no se vuelve a copiar
encima.

## 8. Vercel

1. **Settings → General → Root Directory**: `Frontend`. `Frontend/vercel.json` incluye un
   `ignoreCommand` que, en las vistas previas, salta el build cuando la rama no cambia `Frontend/`
   respecto a `main` (`docs/frontend/arquitectura.md`, *Vistas previas*).
   Un push a `main` ya no publica producción: lo hace el workflow de despliegue con el *deploy hook*
   ([operacion.md](operacion.md) §2).
2. **Settings → Environment Variables** (Production):
   - `VITE_API_URL` = `https://api.kudos.dcerdan.es/api`
   - `VITE_STORAGE_URL` = `https://api.kudos.dcerdan.es/storage/`
3. **Deployments → Redeploy**. Las variables de Vite se incrustan al construir, así que no
   cambian nada hasta el siguiente build.
4. **Settings → Domains**: añade `kudos.dcerdan.es` y crea en OVH el CNAME que te indique.

CORS solo admite `FRONTEND_URL` (`https://kudos.dcerdan.es`). Si quieres probar antes desde la
URL `*.vercel.app`, añádela separada por coma (`FRONTEND_URL=https://kudos.dcerdan.es,https://xxx.vercel.app`)
y ejecuta `kudos-dc up -d`. El primer valor es el que se usa en los enlaces del sitemap.

## 9. Comprobaciones finales

```bash
sudo ss -tulpn                    # nada nuevo en 0.0.0.0 salvo 22, 80 y 443
kudos-dc ps                       # todo arriba, nada reiniciándose
docker stats --no-stream          # dentro del presupuesto (~2,3 GB de límites)
free -h
curl -I https://api.kudos.dcerdan.es/up
curl -s https://api.kudos.dcerdan.es/api/health  # {"data":{"status":"ok"}}
curl -I https://api.kudos.dcerdan.es/.env       # 404
```

Desde el navegador, en `https://kudos.dcerdan.es`:

1. Regístrate: debe llevarte al login con "Cuenta creada. Ya puedes iniciar sesión".
2. Inicia sesión, vota y sube un avatar.
3. Comprueba que la consola no muestra errores de CORS.

## Duración de la siembra y la importación

La siembra tarda segundos: no crea ítems. Lo que tarda es la importación inicial del catálogo, que
hace el worker y limita Wikimedia; las cifras están en el paso 8 del *runbook* de
«Volver a empezar desde cero».

Consumo en reposo medido con `docker stats`: unos 170 MB en total (nginx 10, app 29, worker 33,
postgres 90, redis 7). Los límites de `compose.prod.yml` son techos, no reservas.

## Volver a empezar desde cero

Rehace producción con el esquema limpio y el catálogo importado de nuevo (es como se puso en marcha Kudos 2.0, el 03-12-2026). Lo ejecuta el humano; ningún agente (R10). **Borra todos los datos:** `migrate:fresh` vacía la base de datos y, con ella, cierra todas las sesiones y revoca los tokens. Solo tiene sentido si los datos son de prueba o hay una copia que se va a restaurar.

**Ventana:** fuera de 02:00–06:00 UTC (tareas programadas) y de las copias del host (03:30 y 03:45, hora del host). Conviene empezar pronto: destinos ocupa al worker más de 1 hora.

**1. Variables.** En `Backend/.env.production` ([produccion.md](produccion.md) §3): `TMDB_API_TOKEN`, `IGDB_CLIENT_ID`, `IGDB_CLIENT_SECRET`, `CATALOG_USER_AGENT` (con un correo real), `CATALOG_IMPORT_LIMIT=300`, `LEGAL_CONTACT_EMAIL` (un buzón que reciba correo), `SEED_ADMIN_NAME` (el nombre de usuario del administrador), `SEED_ADMIN_EMAIL` y `SEED_ADMIN_PASSWORD` (sin ellas, `UserSeeder` falla). Comprueba que no falta ninguna, sin mostrar valores, desde `~/apps/kudos/Backend` (no debe salir ninguna línea con `<`):

```bash
diff <(grep -o '^[A-Z_]*=' .env.production.example | sort) <(grep -o '^[A-Z_]*=' .env.production | sort)
```

En Vercel, `VITE_API_URL` y `VITE_STORAGE_URL` en *Production* y *Preview* ([produccion.md](produccion.md) §1 y «Vercel»).

**2. Pausar el despliegue de Vercel (solo si hay usuarios).** Sirve para que nadie vea el frontend nuevo contra la API antigua durante la ventana; sin usuarios activos se puede omitir. El ajuste "Auto-assign Custom Production Domains" no está en Settings → Environments → Production: búscalo en Settings → Git o en el menú ⋯ del despliegue. Al desactivarlo, el *push* a `main` construye el despliegue, pero no lo asigna a `kudos.dcerdan.es` hasta que lo promuevas. No sirve el "Ignored Build Step" del panel, porque lo anula el `ignoreCommand` de `Frontend/vercel.json`. Para comprobarlo, antes del *push* anota el *bundle* servido:

```bash
curl -s https://kudos.dcerdan.es/ | grep -o 'assets/index-[^"]*\.js'
```

Tras el *push*, el despliegue nuevo aparece en Deployments sin el dominio asignado, y el mismo `curl` devuelve el mismo nombre.

**3. Copias.** En el VPS, y comprueba que las dos imprimen "OK":

```bash
~/apps/kudos/deploy/backup-db.sh
~/apps/kudos/deploy/backup-storage.sh
```

**4. Código en `main`.** Lo que se va a desplegar está fusionado en `main` por su PR.

**5. Despliegue.** En el VPS: `cd ~/apps/kudos && ./deploy.sh` (*pull*, *build*, `migrate --force` y `up -d`). Si falla en `migrate` por los datos heredados, la imagen ya está construida: sigue con el paso 6 y, al acabar el paso 7, ejecuta `dc up -d --remove-orphans`.

**6. Reset.**

```bash
cd ~/apps/kudos/Backend
dc() { docker compose -f compose.prod.yml --env-file .env.production "$@"; }

# Parar worker y scheduler: que ningún job ni tarea programada se ejecute mientras se rehace el esquema
dc stop worker scheduler
# Esquema limpio: 4 categorías activas sin portada, roles y el admin.
# Sin usuarios de prueba, ítems, propuestas ni votos (esos solo se siembran en local)
dc run --rm app php artisan migrate:fresh --seed --force
# Vaciar las imágenes. categories/* incluye las portadas sembradas categories/{slug}/seed/ y las carpetas
# de las categorías retiradas, porque ninguna fila las referencia ya
dc run --rm app sh -c 'cd storage/app/public && rm -rf items/* proposals/* avatars/* categories/*'
```

**7. Caché y arranque.** Las colas de votación (6 h) guardan IDs de ítems que ya no existen:

```bash
dc run --rm app php artisan cache:clear
dc start worker scheduler
```

**8. Importación inicial.** El primer comando (películas, series y videojuegos) solo encola; `destinos` no entra en `--all` y hace su listado en el propio proceso del comando:

```bash
dc run --rm app php artisan catalog:fetch-new --all --limit=300
dc run --rm app php artisan catalog:fetch-new --category=destinos --limit=3000
dc logs -f --tail=100 worker                        # Ctrl+C solo deja de mirar
```

- El límite cuenta solo los ítems nuevos: relanzar un comando (por ejemplo, destinos tras un corte) solo importa lo que falta. Como todo lo importado cumple 150 días en la misma ventana, `catalog:refresh` tendrá un pico de hasta ~900 refrescos al día unos 150 días después (`CATALOG_REFRESH_BATCH`, 2000 por defecto, lo cubre).
- Duración: el trabajo lo hace el worker y lo limita Wikimedia (150 peticiones por minuto). Steam va a 1 petición cada 2 s, así que 300 juegos tardan al menos 10 minutos. El listado de destinos (unas 200 consultas SPARQL, una por país, con una pausa entre ellas) tarda unos 25 minutos; encola unos 2.100 jobs, y el worker tarda más de 1 hora en procesarlos.
- Si al final sale "no se pudieron listar las ciudades de algunos países de destinos", vuelve a lanzar el mismo comando: reimporta sin duplicar.
- Los fallos se reintentan con `dc exec app php artisan queue:retry all`.
- Las fotos llegan con retraso: cada importación encola su `DownloadItemImagesJob` al final de la misma cola `catalog`, y el worker la procesa en orden. Tras una importación grande, las fichas pueden pasar horas sin portada hasta que el worker llega a sus descargas.

**9. Comprobaciones:**
- `curl -s https://api.kudos.dcerdan.es/api/categories` devuelve 4 categorías, en este orden: `peliculas`, `series`, `videojuegos` y `destinos`. Todas con `image: null` y `attribute_schema`, y `destinos` con `has_catalog_provider: false`. Para verlo de un vistazo (`Controller::respondData` envuelve la lista en `data`): `| python3 -c 'import json,sys; [print(c["slug"], c["image"]) for c in json.load(sys.stdin)["data"]]'`.
- `dc exec app php artisan schedule:list` muestra 13 tareas (la cifra sale de `grep -c "Schedule::" Backend/routes/console.php`): `affinities:recalculate` (02:00), `conversations:prune` (02:30), `reported-messages:prune` (02:35), `notifications:prune` (02:40), `imports:prune` (02:45), `queue:prune-failed --hours=720` (02:50), `connection-breaks:prune` (02:55), `items:recalculate-stats` (03:00), `items:recalculate-quality` (lunes, 03:30), `catalog:fetch-new --all` (04:00), `catalog:refresh` (05:00), `catalog:purge-stale` (domingos, 05:30) y `wishlist:notify-releases` (06:00).
- La cola está vacía y sin fallos: `dc exec app php artisan queue:failed` y `dc exec postgres sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "SELECT queue, count(*) FROM jobs GROUP BY queue;"'`.
- Recuento por categoría (el umbral 40 es `catalog.min_quality_for_discovery`):
  `dc exec postgres sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "SELECT c.slug, count(i.id) AS items, count(i.description) AS con_descripcion, count(*) FILTER (WHERE i.quality_score >= 40) AS sobre_umbral FROM categories c LEFT JOIN items i ON i.category_id = c.id GROUP BY c.slug ORDER BY c.slug;"'`
- Descripción por fuente (`steam` con `?l=english` en la URL es el inglés de respaldo):
  `dc exec postgres sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "SELECT c.slug, COALESCE(i.description_source, '"'"'sin descripcion'"'"') AS fuente, count(*) FROM items i JOIN categories c ON c.id = i.category_id GROUP BY 1, 2 ORDER BY 1, 3 DESC;"'`
- El volumen del log de moderación existe: `docker volume ls | grep kudos_storage-logs`.

**10. Reanudar Vercel.** En Deployments, el último despliegue de *Production* de `main` → ⋯ → Promote, y vuelve a activar "Auto-assign Custom Production Domains". Comprobaciones: el `curl` del paso 2 devuelve otro nombre de *bundle*; en `https://kudos.dcerdan.es` salen las 4 categorías y las fichas muestran las atribuciones; la pestaña de red llama a `api.kudos.dcerdan.es` y la consola no muestra errores de CORS.

**Ruta de las imágenes:** la raíz del disco `public` es el volumen `kudos_storage-public`, montado en `/var/www/html/storage/app/public` en `app`, `worker` y `scheduler` (en `nginx`, solo lectura); el `WORKDIR` de la imagen `app` es `/var/www/html`, así que `storage/app/public/…` dentro de `dc run --rm app sh -c '…'` es correcto. Dentro hay `items/{categoría}/{id}/` (de propuestas aceptadas y del importador), `proposals/` y `avatars/`. `categories/` queda vacía: ya no hay portadas de categoría.

**Logs:** `storage-logs` es un volumen con nombre del ancla `x-laravel` (`app`, `worker` y `scheduler`), así que sobrevive a `deploy.sh`, a `migrate:fresh` y al paso 6. En él están `moderation/` (30 días) y `security/` (90 días); `LOG_CHANNEL=stderr` solo afecta al canal por defecto. Este *runbook* no lo borra.

**Si algo sale mal:** restaurar el volcado y las imágenes como en [operacion.md](operacion.md) §3 (restaurar las imágenes no borra los archivos nuevos). Mientras no se promueva el despliegue, el dominio sigue sirviendo el frontend anterior.

`VoteSeeder` y `VolumeSeeder` se niegan a ejecutarse fuera de local (fallan con "… solo se ejecuta en local…"), y `UserSeeder` solo crea los 50 usuarios de prueba en local: en producción la base queda con el admin como único usuario.
