# Puesta en marcha del VPS

Del servidor vacío a `api.kudos.dcerdan.es` y `kudos.dcerdan.es` funcionando. Lo ejecuta el humano, en orden; ningún agente (R10). Después, el día a día está en [operacion.md](operacion.md), y qué es cada archivo, en [deploy/README.md](../../deploy/README.md).

Solo el Nginx del host escucha en internet. Ningún contenedor publica puertos salvo el Nginx interno, y solo en `127.0.0.1:8001`. Docker escribe sus propias reglas de iptables y se salta ufw, así que un puerto publicado sin `127.0.0.1:` quedaría abierto aunque el firewall diga lo contrario.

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

Añade a `~/.bashrc` la función `kudos-dc` ([operacion.md](operacion.md) §1), que usan los pasos siguientes.

## 3. `.env.production`

```bash
cp .env.production.example .env.production
chmod 600 .env.production          # solo tu usuario puede leerlo
# Contraseña aleatoria de PostgreSQL escrita directamente en el fichero, sin mostrarla en pantalla:
sed -i "s|^DB_PASSWORD=.*|DB_PASSWORD=$(openssl rand -hex 24)|" .env.production
nano .env.production
```

En `nano`, rellena las variables ([produccion.md](produccion.md) §3):

- `SEED_ADMIN_NAME` (el nombre de usuario del administrador), `SEED_ADMIN_EMAIL` y `SEED_ADMIN_PASSWORD`: sin ellas, `UserSeeder` falla. Para la contraseña puedes usar `openssl rand -hex 16`; guárdala en tu gestor de contraseñas y no reutilices ninguna de desarrollo.
- `TMDB_API_TOKEN`, `IGDB_CLIENT_ID`, `IGDB_CLIENT_SECRET`, `CATALOG_USER_AGENT` (con un correo real) y `CATALOG_IMPORT_LIMIT=300`.
- `LEGAL_CONTACT_EMAIL`: un buzón que reciba correo.

Después genera la `APP_KEY`. El primer `run` construye la imagen, así que tarda unos minutos:

```bash
kudos-dc run --rm --no-deps app php artisan key:generate --show
```

Copia la salida (`base64:...`) en `APP_KEY=` dentro de `.env.production`.

Comprueba que no falta ninguna variable de la plantilla, sin mostrar valores (no debe salir ninguna línea con `<`):

```bash
diff <(grep -o '^[A-Z_]*=' .env.production.example | sort) <(grep -o '^[A-Z_]*=' .env.production | sort)
```

## 4. Desplegar y sembrar

```bash
cd ~/apps/kudos
SKIP_BACKUP=1 ./deploy.sh
```

`SKIP_BACKUP=1` omite la copia previa de la base de datos y es solo para este primer despliegue,
cuando PostgreSQL aún no está en marcha y no hay nada que copiar. Los siguientes la hacen siempre.

Comprobación local, antes de tocar Nginx:

```bash
kudos-dc ps                                        # todo "Up", postgres/redis/nginx "healthy"
curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:8001/up     # 200
sudo ss -tulpn | grep 8001                         # solo 127.0.0.1:8001
```

### Siembra

```bash
kudos-dc run --rm app php artisan db:seed --force
```

Tarda segundos: crea las categorías, los permisos, los roles y el admin. Los 50 usuarios de prueba solo se siembran en local, y `VoteSeeder` y `VolumeSeeder` se niegan a ejecutarse fuera de ahí.

### Importación inicial del catálogo

```bash
kudos-dc run --rm app php artisan catalog:fetch-new --all        # solo encola; el worker importa
# --all omite destinos: su listado se hace en el propio proceso del comando
kudos-dc run --rm app php artisan catalog:fetch-new --category=destinos --limit=3000
kudos-dc logs -f --tail=100 worker                               # Ctrl+C solo deja de mirar
```

- **Límite:** cuenta solo los ítems nuevos, así que relanzar un comando (por ejemplo, destinos tras un corte) importa lo que falta sin duplicar. Hazlo si al final sale «no se pudieron listar las ciudades de algunos países de destinos».
- **Duración:** la marca Wikimedia (150 peticiones por minuto). Steam va a 1 petición cada 2 s, así que 300 juegos tardan al menos 10 minutos. El listado de destinos (unas 200 consultas SPARQL, una por país, con una pausa entre ellas) tarda unos 25 minutos; encola unos 2.100 jobs, y el worker tarda más de 1 hora en procesarlos.
- **Fotos con retraso:** cada importación encola su `DownloadItemImagesJob` al final de la misma cola `catalog`. Tras una importación grande, las fichas pueden pasar horas sin portada.
- **Fallos:** se reintentan con `kudos-dc exec app php artisan queue:retry all`.
- **Refresco:** todo lo importado cumple 150 días en la misma ventana, así que `catalog:refresh` tendrá entonces un pico de hasta ~900 refrescos al día; `CATALOG_REFRESH_BATCH` lo cubre.

### Comprobaciones del catálogo

- `curl -s https://api.kudos.dcerdan.es/api/categories | python3 -c 'import json,sys; [print(c["slug"], c["image"]) for c in json.load(sys.stdin)["data"]]'` devuelve `peliculas`, `series`, `videojuegos` y `destinos`, en ese orden y sin imagen (antes del paso 6, contra `http://127.0.0.1:8001`).
- `kudos-dc exec app php artisan schedule:list` muestra las tareas de `Backend/routes/console.php`.
- La cola está vacía y sin fallos (órdenes en [operacion.md](operacion.md) §5).
- Recuento por categoría (el umbral 40 es `catalog.min_quality_for_discovery`):
  `kudos-dc exec postgres sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "SELECT c.slug, count(i.id) AS items, count(i.description) AS con_descripcion, count(*) FILTER (WHERE i.quality_score >= 40) AS sobre_umbral FROM categories c LEFT JOIN items i ON i.category_id = c.id GROUP BY c.slug ORDER BY c.slug;"'`
- Descripción por fuente (`steam` con `?l=english` en la URL es el inglés de respaldo):
  `kudos-dc exec postgres sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "SELECT c.slug, COALESCE(i.description_source, '"'"'sin descripcion'"'"') AS fuente, count(*) FROM items i JOIN categories c ON c.id = i.category_id GROUP BY 1, 2 ORDER BY 1, 3 DESC;"'`
- El volumen del log de moderación existe: `docker volume ls | grep kudos_storage-logs`.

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

## 7. Copias y vigilancia

Programa las copias ([operacion.md](operacion.md) §3) y `monitor.sh` (§4) en el cron del host.

## 8. Vercel

1. **Settings → General → Root Directory**: `Frontend`. `Frontend/vercel.json` decide cuándo se construye y se publica ([operacion.md](operacion.md) §2).
2. **Settings → Environment Variables** (*Production* y *Preview*: la función `api/meta.js` también las lee al ejecutarse):
   - `VITE_API_URL` = `https://api.kudos.dcerdan.es/api`
   - `VITE_STORAGE_URL` = `https://api.kudos.dcerdan.es/storage/`
3. **Deployments → Redeploy**. Las variables de Vite se incrustan al construir, así que no
   cambian nada hasta el siguiente build.
4. **Settings → Domains**: añade `kudos.dcerdan.es` y crea en OVH el CNAME que te indique.
5. Da de alta la web en los buscadores ([seo.md](../frontend/seo.md)).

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

1. Regístrate: debe salir "Cuenta creada." y tu código de recuperación.
2. Inicia sesión, vota y sube un avatar.
3. Comprueba que la consola no muestra errores de CORS y que las fichas muestran sus atribuciones.

## 10. Volver a empezar desde cero

Rehace producción con el esquema limpio y el catálogo importado de nuevo. **Borra todos los datos:** `migrate:fresh` vacía la base de datos y, con ella, cierra todas las sesiones y revoca los tokens. Solo tiene sentido si los datos son de prueba o hay una copia que se va a restaurar.

**Ventana:** fuera de 02:00–06:00 UTC (tareas programadas) y de las copias del host (03:30 y 03:45, hora del host). Conviene empezar pronto: destinos ocupa al worker más de 1 hora.

1. **Variables.** Repasa las del paso 3, con su `diff`, y las de Vercel (paso 8).
2. **Pausar Vercel (solo si hay usuarios)**, para que nadie vea el frontend nuevo contra la API antigua. El ajuste «Auto-assign Custom Production Domains» no está en Settings → Environments → Production: búscalo en Settings → Git o en el menú ⋯ del despliegue. Desactivado, el despliegue se construye, pero no se asigna a `kudos.dcerdan.es` hasta que lo promuevas. No sirve el «Ignored Build Step» del panel, porque lo anula el `ignoreCommand` de `Frontend/vercel.json`. Para comprobarlo, anota el *bundle* servido, que no debe cambiar al publicar:

   ```bash
   curl -s https://kudos.dcerdan.es/ | grep -o 'assets/index-[^"]*\.js'
   ```
3. **Copias.** Lanza los dos scripts de copia ([operacion.md](operacion.md) §3) y comprueba que los dos imprimen "OK".
4. **Despliegue**, con el código ya fusionado en `main` ([operacion.md](operacion.md) §2). Si falla en las migraciones por los datos que hay, sigue con el paso 5, que vacía la base de datos, y despliega otra vez al acabar el 6. **Eso vale solo aquí, donde se van a borrar los datos de todas formas.** En un despliegue normal, una migración que falla no se arregla vaciando la base: se restaura la copia ([operacion.md](operacion.md) §2).
5. **Reset.**

   ```bash
   # Parar worker y scheduler: que ningún job ni tarea programada se ejecute mientras se rehace el esquema
   kudos-dc stop worker scheduler
   kudos-dc run --rm app php artisan migrate:fresh --seed --force
   # Vaciar las imágenes, porque ninguna fila las referencia ya
   kudos-dc run --rm app sh -c 'cd storage/app/public && rm -rf items/* proposals/* avatars/* categories/*'
   ```

   El disco `public` es el volumen `kudos_storage-public`, montado en `app`, `worker` y `scheduler` (en `nginx`, solo lectura). El de los logs, `kudos_storage-logs`, no se toca: conserva `moderation/` (30 días) y `security/` (90 días).
6. **Caché y arranque.** Las colas de votación (6 h) guardan IDs de ítems que ya no existen:

   ```bash
   kudos-dc run --rm app php artisan cache:clear
   kudos-dc start worker scheduler
   ```
7. **Importación inicial y sus comprobaciones**, como en el paso 4 de la puesta en marcha.
8. **Reanudar Vercel.** En Deployments, el último despliegue de *Production* de `main` → ⋯ → Promote, y vuelve a activar «Auto-assign Custom Production Domains». El `curl` del punto 2 debe devolver otro nombre de *bundle*. Repite las comprobaciones finales (paso 9).

**Si algo sale mal:** restaura el volcado y las imágenes ([operacion.md](operacion.md) §3; restaurar las imágenes no borra los archivos nuevos). Mientras no se promueva el despliegue, el dominio sigue sirviendo el frontend anterior.
