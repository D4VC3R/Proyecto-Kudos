# Archivos del despliegue

Qué es cada uno. Cómo se usan: [puesta en marcha](../docs/infra/puesta-en-marcha.md), [operación](../docs/infra/operacion.md) y [cómo es la producción](../docs/infra/produccion.md).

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
