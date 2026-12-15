# Frontend: medición de rendimiento

`Frontend/scripts/perf/measure.sh` mide CLS, LCP, los bytes de imagen, el alto de bloques y la fluidez de los modales de la SPA con el método de la [auditoría de rendimiento](../auditorias/rendimiento.md) §2: build de producción, cargas en frío, perfiles de escritorio y de móvil limitado y la mediana de varias cargas. Las issues de rendimiento y sus revisiones lo usan en lugar de escribir un script propio, así las cifras se pueden comparar entre issues.

## 1. Uso

En el host no hace falta Node: todo va en la imagen de Playwright de `Frontend/compose.e2e.yml`. Desde la raíz del repositorio:

```bash
# CLS y LCP de la rama, en las mismas cargas
Frontend/scripts/perf/measure.sh --mode cls,lcp --routes /,/peliculas/explore,/peliculas

# La rama frente a main (compila los dos Frontend/ y mide los dos con la misma API)
Frontend/scripts/perf/measure.sh --mode cls,lcp --routes / --compare main

# Bytes de imagen de la portada y de una ficha, frente a main
Frontend/scripts/perf/measure.sh --mode bytes --routes /,/peliculas/item/<id> --compare main

# Solo móvil, 7 cargas, con la API de referencia del LCP fijada con una expresión regular
Frontend/scripts/perf/measure.sh --mode lcp --profiles mobile --runs 7 --routes '/peliculas/explore=/api/items\?'

# Alto del esqueleto frente al contenido
Frontend/scripts/perf/measure.sh --mode heights --routes /peliculas --selector 'main > div > div > *'

# Con sesión (API de los E2E)
Frontend/scripts/perf/measure.sh --mode cls --routes /profile,/mis-listas --auth

# Fotogramas al abrir y cerrar la recompensa diaria y el modal de «Nueva lista», en móvil y escritorio, frente a main
Frontend/scripts/perf/measure.sh --mode modal --routes '/,/mis-listas=Nueva lista' --auth --compare main
```

| Opción | Valor | Por defecto |
|---|---|---|
| `--mode` | `cls`, `lcp`, `bytes`, `heights`, `modal` o una lista como `cls,lcp,bytes` (`heights` y `modal` van solos) | Obligatoria |
| `--routes` | Rutas separadas por comas. En `lcp`, `ruta=regex` fija la petición de la API de referencia. En `modal`, `ruta=botón` abre el modal con el botón de ese nombre; sin botón, se mide la recompensa diaria (necesita `--auth`) | Obligatoria |
| `--profiles` | `desktop`, `tablet`, `mobile` o una lista | `desktop,mobile` |
| `--runs` | Cargas en frío por ruta y perfil | `5` |
| `--settle` | Milisegundos de espera tras `networkidle` (y tras cada fase de `heights`) antes de leer, o de pulsar el botón en `modal` | `2000` |
| `--selector` | `heights`: selector CSS de los bloques que se miden; se repite | — |
| `--hold` | `heights`: expresión regular de las peticiones retenidas; se repite y se sueltan en orden | Todas las de la API |
| `--api` | `sail`, `e2e` o una URL (§2) | `sail`; con `--auth`, `e2e` |
| `--compare` | Rama, etiqueta o commit con el que comparar | — |
| `--auth` | Mide con sesión (§2) | — |
| `--out` | Carpeta de los resultados | `.claude/ciclo/perf/` |

Tarda unos 5 segundos por carga en el perfil móvil y uno en el de escritorio, más medio minuto de cada build.

## 2. Contra qué API

La SPA se compila con `VITE_API_URL` apuntando a la API elegida y se sirve con `vite preview`:

- **`sail` (por defecto):** la API de desarrollo de Sail (`http://localhost:8095`, o `KUDOS_PERF_SAIL_URL`) con la base `kudos_db`: ítems reales con sus imágenes, que es lo que hace falta para que el LCP y el CLS signifiquen algo. La SPA se sirve en `http://localhost:5174`, el origen que admite el CORS de la API local (`FRONTEND_URL`), pero en la red propia del contenedor (§5), así que no choca con el servidor de desarrollo de Vite, que usa el mismo puerto del host: no hace falta pararlo. Solo navega sin sesión: no escribe nada en la base de datos.
- **`e2e`:** la API de `compose.e2e.yml` ([e2e.md](e2e.md)), con la base `kudos_e2e` en memoria y los datos de `E2eSeeder` (cuatro ítems sin imágenes). Si no está levantada, el script la levanta y al terminar la para con `docker compose -f compose.e2e.yml down`, que borra la base. Sirve para medir con sesión y para páginas que no dependen del catálogo.
- **Una URL:** cualquier otra API local, por ejemplo una instancia apuntando a `kudos_perf` como en la auditoría. Como con `sail`, la SPA se sirve en el `http://localhost:5174` del contenedor, así que el `FRONTEND_URL` de esa API tiene que admitirlo. Si la URL es `localhost` o `127.0.0.1`, el puerto tiene que estar publicado en todas las interfaces del host (no solo en `127.0.0.1`), porque el contenedor llega a él por `host.docker.internal`.

**Sesión (`--auth`).** Iniciar sesión crea un token en la base de datos de la API, así que solo se permite con `--api e2e`: el script da de alta una cuenta de usar y tirar por la API, inicia sesión por el formulario (saltando el onboarding y cerrando la recompensa diaria) y mide todas las cargas con ese estado guardado. Nada se escribe en `kudos_db` ni en `kudos_perf`. Con los datos de los E2E las páginas con sesión salen casi vacías: sirve para comparar el esqueleto y el pie, no para el LCP de las tarjetas.

## 3. Qué mide

Cada carga abre un contexto nuevo del navegador con la caché desactivada (en frío), espera a `networkidle` y `--settle` ms y lee los `PerformanceObserver` y la *Resource Timing*. Solo se habla con la SPA y con la API: el resto de hosts no se resuelve (lo que se corte sale como aviso).

- **`cls`:** el CLS como lo define Core Web Vitals (la ventana de sesión con más desplazamiento: huecos de menos de 1 s, 5 s como mucho). Da la mediana, el valor de cada carga y los desplazamientos de al menos 0,001 de la peor carga, con el nodo que se mueve, su `y` y su alto antes y después.
- **`lcp`:** el tiempo del LCP desde el inicio de la navegación, el elemento (etiqueta y tres primeras clases, o el texto), la imagen, su prioridad de red (inicial→final, del protocolo de DevTools), `loading`/`fetchpriority`, el fin de la petición de la API de referencia, el inicio de la descarga de la imagen y su diferencia, y lo que tarda la descarga. La API de referencia es la de `ruta=regex` o, si no se indica, la última petición a `/api/` que termina antes de que empiece la imagen (o antes del LCP, si es texto). Los datos del elemento salen de la carga con el LCP más cercano a la mediana; «(varía)» indica que no todas las cargas tienen el mismo.
- **`bytes`:** los bytes transferidos de todas las imágenes de la carga (cabeceras incluidas, del protocolo de DevTools, así que cuentan también las de otro origen) y cuántas son. Da la mediana.
- **`heights`:** retiene las peticiones de `--hold` (por defecto, todas las de la API), mide el alto de cada coincidencia de los `--selector`, la posición del pie y el alto del documento; suelta cada retención en orden y vuelve a medir; la última fase («contenido») es con todo cargado. Sirve para comprobar que el esqueleto mide lo mismo que el contenido.
- **`modal`:** en cada carga abre un modal, espera 1 s, lo cierra con su «Cerrar modal» y espera otro segundo. Antes que la SPA se instala un bucle de `requestAnimationFrame` que apunta cada fotograma, un envoltorio de `showModal()` y `close()` de los `dialog.modal` que apunta cuándo se llaman y un observador de *Long Animation Frames* (de 50 ms o más) y de desplazamientos de layout. Por fase (abrir y cerrar) se miran los 400 ms que siguen a la llamada (las transiciones duran 250 y 200 ms): si el diálogo tiene una transición en curso en el fotograma siguiente («Animada»: uno que se desmonta al cerrarse desaparece de golpe), del clic a la llamada («Entrada»), de la llamada al siguiente fotograma, el hueco máximo entre fotogramas, los fotogramas de 60 Hz que faltan («Perdidos»), los LoAF que tocan la ventana (cuántos, cuánto suman y el peor de la peor carga, con su parte de estilo y layout y sus dos scripts más largos) y el desplazamiento de layout. Da la mediana. Para la recompensa diaria se borra la fecha del último reclamo del usuario guardado y se simula la respuesta de `/api/profile/daily-claim`: se abre en cada carga sin escribir nada en la base de datos. Lo que cuenta es el hilo principal: un fotograma que el compositor tarda en pintar también retrasa el siguiente `requestAnimationFrame`, pero el navegador sin interfaz pinta por software, así que las cifras absolutas no son las de una GPU real: compara siempre con `--compare`.

**Perfiles** (los de la auditoría):

| Perfil | Ventana | Limitación |
|---|---|---|
| `desktop` | 1350 × 940 a 1 ppp | Ninguna |
| `tablet` | 820 × 1180 a 2 ppp, táctil | Ninguna |
| `mobile` | 412 × 823 a 2,625 ppp, táctil | CPU ×4, 150 ms de RTT, 1,6 Mbit/s de bajada y 750 kbit/s de subida |

En el escritorio local, sin limitar la red, el LCP sale siempre por debajo de 250 ms y solo sirve para ver qué elemento es: el que cuenta es el móvil. La tableta no es un perfil de la auditoría ni se limita: está para los bytes de imagen, porque con su ancho (`md`, por debajo de `lg`) y 2 ppp el `srcset` elige otra variante que en el móvil y en el escritorio.

## 4. Resultados

El script imprime una tabla en Markdown que se pega tal cual en el PR y guarda en `--out` `medicion-<fecha>.md` y `medicion-<fecha>.json`. El JSON lleva la configuración (`meta`: builds con su commit, API, perfiles, cargas, versión de Chromium) y, por ruta y perfil, el resumen y los datos de cada carga.

Con `--compare REF`, el script extrae `Frontend/` de `REF` con `git archive` a una carpeta temporal, compila los dos builds contra la misma API y los mide uno detrás de otro; las tablas dan las dos medianas y la diferencia. El build de la rama es el de la carpeta de trabajo, con los cambios sin commitear (la etiqueta lo marca con `+cambios`). Si el `pnpm-lock.yaml` de `REF` es distinto, instala sus dependencias aparte.

Las cifras absolutas dependen de la máquina y de los datos: compara siempre dentro de la misma ejecución (`--compare`) o con mediciones hechas con la misma API y en la misma máquina.

## 5. Mantenimiento

- **Piezas:** `measure.sh` resuelve la API, levanta o reutiliza la de los E2E, extrae `REF` y lanza el contenedor; `measure.mjs` compila, sirve, mide y escribe los resultados (sus argumentos, en su cabecera). Usan la imagen y los volúmenes de `node_modules` y del almacén de pnpm del servicio `playwright` de `compose.e2e.yml`: al actualizar Playwright ([e2e.md](e2e.md) §6) no hay que tocar nada más.
- **Red del contenedor:** con `sail` o una URL, el contenedor va en una red propia de Docker (`bridge`), no en la del host: su `localhost:5174` siempre está libre y el navegador, que corre en el mismo contenedor, sigue viendo la SPA en el origen que admite el CORS. Desde dentro, el `localhost` del host es `host.docker.internal` (`--add-host host.docker.internal:host-gateway`), así que `measure.sh` compila la SPA contra esa dirección y es la que sale en la cabecera de la tabla («API sail (http://host.docker.internal:8095)»); la API no ve diferencia, porque el CORS solo mira el origen de la página. Con `e2e` comparte la red del contenedor de la API, como el servicio `playwright`. En ningún modo se usa un puerto del host.
- **Prueba:** `Frontend/scripts/tests/run-measure-test.bash` (job «Scripts» del CI) ocupa el 5174 del host y ejecuta `measure.sh` en todos los modos, con y sin `--compare` y `--auth`, con un `docker` falso que hace de contenedor y una API de prueba con `/up`: comprueba que ninguno usa la red del host y que la SPA se sirve en `http://localhost:5174`. No compila ni mide: eso solo se prueba a mano.
- **Textos del inicio de sesión:** `--auth` pulsa los mismos botones que `Frontend/e2e/support/fixtures.js` («Iniciar sesión», «Saltar», «Cerrar modal»). Si cambian, se actualizan los dos.
