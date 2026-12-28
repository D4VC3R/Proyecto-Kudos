# Backend: medición de rendimiento

Dos piezas para medir las consultas de la API con un volumen de datos realista y repetir la medida después de cada cambio:

- **`Backend/database/seeders/VolumeSeeder.php`:** amplía una copia de la base de desarrollo al volumen previsto a largo plazo (§2).
- **`Backend/scripts/count-queries.php`:** cuenta las consultas y mide el tiempo de las rutas principales, en frío y en caliente (§3).

El cálculo nocturno de personas afines se mide aparte (§4).

Todo es local: nada toca producción ni llama a una API externa. Para el CLS y el LCP, el script del frontend: [../frontend/rendimiento.md](../frontend/rendimiento.md).

## 1. Uso

Desde `Backend/`, con Sail levantado:

```bash
# 1. Copia de la base de desarrollo (con el catálogo ya importado). TEMPLATE falla si alguien está
#    conectado a kudos_db: para antes el servidor de desarrollo y los workers de la cola.
./vendor/bin/sail exec pgsql sh -c 'psql -U "$POSTGRES_USER" -d postgres -c "CREATE DATABASE kudos_perf_2 TEMPLATE kudos_db"'

# 2. Ampliarla (unos 30 s). REDIS_CACHE_DB aparte: el seeder recalcula las medias de las categorías y las
#    guarda en la caché, y en la de desarrollo (1) las leería la API de kudos_db durante una hora.
docker compose exec -T -e DB_DATABASE=kudos_perf_2 -e REDIS_CACHE_DB=15 kudos-app php artisan db:seed --class=VolumeSeeder

# 3. Contar las consultas (unos 5 s)
./vendor/bin/sail php scripts/count-queries.php --database=kudos_perf_2

# Solo algunas rutas, con el detalle de las consultas en frío (las repetidas se marcan con [×N])
./vendor/bin/sail php scripts/count-queries.php --database=kudos_perf_2 --only='Portada' --sql

# 4. Al terminar
./vendor/bin/sail exec pgsql sh -c 'psql -U "$POSTGRES_USER" -d postgres -c "DROP DATABASE kudos_perf_2"'
```

Para comparar antes y después de un cambio, mide la misma base con `main` y con la rama: el script lee el código de la carpeta de trabajo. Si el cambio escribe en la base (una migración, por ejemplo), mide cada versión en su propia copia (`CREATE DATABASE … TEMPLATE kudos_perf_2`).

`count-queries.php --help` lista todas las opciones: `--runs` (peticiones en caliente, 7), `--redis-db` (15), `--category` (`peliculas`), `--item`, `--profile`, `--user`, `--only` y `--sql`.

## 2. El volumen (`VolumeSeeder`)

Parte de los ítems reales de la base (en desarrollo, los importados con `catalog:fetch-new`) y añade, en una transacción:

| Tabla | Volumen por defecto | Cómo |
|---|---|---|
| `items` | 26.000 en total: 12.000 películas, 7.000 series, 5.000 videojuegos y 2.000 destinos | Clones por turnos de los ítems de cada categoría, con sus imágenes, atributos, plataformas y descripción. Cambian el nombre y el *slug* (sufijo `-pN`), la fecha de estreno, la popularidad (cola larga hasta 500) y la fecha de alta (el último año). Un 3 % queda inactivo |
| `users` y `profiles` | 5.000 (`perfN@example.test`, usuario `perf_N`) | Con la privacidad aceptada, con una contraseña inservible y sin rol. Un 60 % de perfiles públicos |
| `votes` | 45 elecciones por usuario, unos 224.000 votos | Sesgadas hacia los populares de cada categoría (el 10 % más popular se lleva unos dos tercios; algo más de la mitad de los ítems se queda sin votos). Un 85 % con nota (0-10), un 10 % `want` y un 5 % `not_interested`. Las repetidas se descartan |
| `kudos_transactions` | Uno por voto con nota | Con la recompensa de `kudos.voting.reward` y la clave de `KudosService`; `total_kudos` cuadra (`kudos:audit-consistency`) |
| `items` (estadísticas) | — | `vote_count`, `vote_avg` y `bayes_score` como `ItemStatsService` |
| `item_comments` | 20.000 | Comentarios sueltos (sin reseña ni respuestas) sobre unos 3.000 de los ítems más votados |
| `lists` y `list_items` | 1.000 listas de usuarios distintos, unas 20.000 entradas | Un 60 % públicas y un 30 % ordenadas, con 10 a 30 ítems activos, la portada en el primero |

Al acabar ejecuta `VACUUM (ANALYZE)` en esas tablas y en `categories`. Esta última importa: con cuatro filas, *autovacuum* no la analiza nunca, el planificador supone unas 20 y la consulta de `GET /categories` pasa el umbral del JIT de PostgreSQL y tarda el doble (unos 40 ms en lugar de 20). Si mides otra base, analízala también.

- **Solo en local y nunca sobre `kudos_db`:** fuera de `APP_ENV=local` lanza una excepción, como `VoteSeeder`, y también si la base es `kudos_db` (sin el `-e DB_DATABASE=…` de §1 ampliaría la base de desarrollo, y no se puede deshacer). No forma parte de `DatabaseSeeder`.
- **Una sola vez:** si la base ya tiene usuarios `perf%@example.test`, no hace nada. Sin ítems, tampoco.
- **Repetible:** fija la semilla de `random()` de PostgreSQL, así que sobre la misma base de partida salen los mismos clones, votos, comentarios y listas. Cambian los UUID y las fechas, que dependen del momento.
- **Solo PostgreSQL:** genera los datos con SQL (`generate_series`, `gen_random_uuid()`).
- El volumen se cambia con el constructor (`new VolumeSeeder(['users' => 500])`, como en `tests/Feature/Site/VolumeSeederTest.php`); por defecto es `VolumeSeeder::DEFAULT_VOLUME`.

## 3. Las consultas (`count-queries.php`)

Por cada petición arranca una aplicación nueva, conecta con PostgreSQL, escucha `QueryExecuted` y pasa la petición por el kernel HTTP. El tiempo es el del kernel (middleware, controlador y serialización), sin el arranque del framework ni la conexión. Cada ruta se pide una vez con la caché vacía (frío) y `--runs` veces con la caché llena (caliente, mediana). Antes de la primera ruta hace una petición de calentamiento que no cuenta: la primera del proceso carga las clases y tarda unos 50 ms más.

Las rutas son, sin sesión, la portada, los rankings y sus curiosidades, las categorías, el listado y la exploración de una categoría (también con el filtro por plataformas), la lista de plataformas, la ficha, sus similares y comentarios y un perfil público; con sesión, la portada, la ficha, los similares, el ranking de usuarios, el perfil propio y las notificaciones. Por defecto, la ficha es la del ítem activo más popular de la categoría, el perfil es el público con más votos y la sesión es la del usuario con más votos.

Imprime una tabla en Markdown que se pega tal cual en el PR, con el estado HTTP (sale con código 1 si alguna ruta no responde 200), las consultas en frío y en caliente, los tiempos (entre paréntesis, la suma del SQL) y el tamaño de la respuesta.

**Qué toca:**

- **Base de datos:** crea una sesión para las rutas con sesión y la borra al acabar; cada petición la lee y la actualiza, y esas consultas entran en la cuenta. Por eso se niega a medir `kudos_db`.
- **Redis:** vacía la base de Redis de `--redis-db` antes de cada ruta y al acabar (`FLUSHDB`), así que se niega a usar la 0 y la 1, las de desarrollo. La cola es `null`: nada se encola.
- **Configuración efectiva:** antes de conectar, comprueba que la base de datos, la base de Redis de la caché y el almacén de caché (`redis`) que ha cargado Laravel son los pedidos. Con la configuración cacheada (`config:cache`) las variables de entorno no cuentan y mediría `kudos_db`: en ese caso sale con código 2 sin tocar nada.

**Las cifras.** El número de consultas no depende de la máquina; los tiempos sí. En producción hay PHP-FPM, nginx y opcache, así que los tiempos absolutos cambian: compara siempre las dos versiones en la misma máquina y con la misma base.

## 4. El cálculo de personas afines

`affinities:recalculate` se mide sobre la misma base ampliada, con los límites del *worker* de producción. El pico de memoria es el `VmHWM` de `/proc/<pid>/status` del proceso `queue:work`:

```bash
# La cola, en la base de datos como en producción
E="-e DB_DATABASE=kudos_perf_2 -e REDIS_CACHE_DB=15 -e QUEUE_CONNECTION=database"
docker compose exec -T $E kudos-app php artisan affinities:recalculate --all
time docker compose exec -T $E kudos-app php -d memory_limit=384M artisan queue:work --queue=default,catalog --stop-when-empty
```

Con 5.000 usuarios y 45 votos cada uno (22-12-2026, en local):

| Caso | Tiempo | Pico del *worker* | `user_affinities` |
|---|---|---|---|
| `VolumeSeeder` tal cual, cálculo completo (51 jobs) | 24 s | 96 MB | 166 filas, 96 kB con índices |
| Peor caso, cálculo completo (51 jobs) | 287 s; el job más lento, 14 s | 96 MB | 500.000 filas, 64 MB con índices |
| Peor caso, 500 usuarios cambian un voto (5 jobs) | 35 s | 95 MB | — |

- **Peor caso:** `VolumeSeeder` reparte los votos entre 26.000 títulos y casi nadie llega a cinco en común. Para llenar las listas se han repartido los mismos votos entre solo 300 títulos, con gustos parecidos.
- El tiempo crece con los títulos en común, no solo con los usuarios. Hay 40 minutos hasta la tarea programada siguiente.
- Al reescribir muchas filas, la tabla ocupa varias veces más en disco hasta que *autovacuum* recupera el espacio (330 MB tras tres cálculos seguidos del peor caso).
