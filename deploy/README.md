# Despliegue de la API de Kudos en el VPS

Guía para poner en marcha `api.kudos.dcerdan.es` y mantenerla. El frontend sigue en Vercel.

```
Navegador ─► kudos.dcerdan.es ─────► Vercel (React)
          └► api.kudos.dcerdan.es ─► Nginx del host (80/443, TLS)
                                        └► 127.0.0.1:8001 ─► nginx (Docker) ─► app (PHP-FPM)
                                                                 worker (cola) · scheduler · postgres · redis
```

Solo el Nginx del host escucha en internet. Ningún contenedor publica puertos salvo el Nginx
interno, y solo en `127.0.0.1:8001`. Docker escribe sus propias reglas de iptables y se salta
ufw, así que un puerto publicado sin `127.0.0.1:` quedaría abierto aunque el firewall diga lo contrario.

| Fichero | Para qué sirve |
|---|---|
| `Backend/Dockerfile` | Imagen multietapa: `app` (PHP-FPM + código) y `web` (Nginx interno) |
| `Backend/compose.prod.yml` | Stack de producción: nginx, app, worker, scheduler, postgres, redis |
| `Backend/.env.production.example` | Plantilla del `.env.production` (el real nunca se sube) |
| `Backend/docker/prod/` | `php.ini`, pool de PHP-FPM, Nginx interno y entrypoint |
| `deploy.sh` | Despliegue en una orden: pull, copia de la base de datos, descarga de las imágenes de GHCR (o build), migraciones, arranque, comprobación de `/up` y vuelta atrás si falla |
| `deploy/deploy-entry.sh` | Script de entrada de la clave SSH del CI (`command=` en `authorized_keys`): valida el SHA corto y lanza `deploy.sh` |
| `deploy/tests/` | Pruebas de `deploy.sh`, `deploy-entry.sh` y `monitor.sh` con `docker`, `git`, `curl`, `df` y la copia falsos (las ejecuta el CI) |
| `deploy/nginx/api.kudos.dcerdan.es.conf` | Bloque del Nginx del host (se copia a `/etc/nginx`) |
| `deploy/backup-db.sh` | Volcado diario de PostgreSQL con rotación |
| `deploy/backup-storage.sh` | Copia diaria de las imágenes que suben las personas, con rotación (las del catálogo se vuelven a descargar) |
| `deploy/monitor.sh` | Vigilancia cada 5 minutos (disco, memoria, OOM, salud de los contenedores y colas) con avisos por ntfy |
| `deploy/monitor.env.example` | Plantilla de la configuración de `monitor.sh` (el *topic* de ntfy); la real va en `~/.config/kudos/monitor.env` |
| `.github/workflows/uptime.yml` | Comprueba desde GitHub cada 15 minutos que `/api/health` (la API con su base de datos, Redis y la cola) y la portada responden |

Todas las órdenes de Compose llevan `-f compose.prod.yml --env-file .env.production`. Para no
escribirlo cada vez, añade esta función a `~/.bashrc` en el servidor (y `source ~/.bashrc`). Lee
de `.deployed-tag` la etiqueta de las imágenes en marcha: sin ella, `kudos-dc up -d` usaría `main`
y podría cambiar la versión desplegada (en el primer despliegue el fichero aún no existe y se usa `main`):

```bash
kudos-dc() {
    KUDOS_TAG="$(sed -n 's/^current=//p' ~/apps/kudos/.deployed-tag 2>/dev/null)" \
        docker compose -f ~/apps/kudos/Backend/compose.prod.yml --env-file ~/apps/kudos/Backend/.env.production "$@"
}
```

---
