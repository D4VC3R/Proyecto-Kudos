# Arquitectura

La puerta de entrada: qué piezas hay, cómo encajan y dónde va cada cosa. Las reglas y las trampas de cada parte están en los documentos que se enlazan.

## Las piezas

```
Navegador ─► kudos.dcerdan.es ─────► Vercel: la SPA (React) y su función para rastreadores
          └► api.kudos.dcerdan.es ─► VPS: Nginx del host (TLS) ─► nginx ─► app (Laravel, PHP-FPM)
                                                                             ├─ PostgreSQL: datos, sesiones y cola
                                                                             └─ Redis: caché
                                          scheduler ─ encola ─► worker ─► TMDB, IGDB, Steam, Wikimedia
```

- La web no tiene servidor propio: habla con la API por JSON y se identifica con una cookie de sesión ([ADR 0007](adr/0007-cookie-sanctum.md)).
- El catálogo se importa de fuentes externas en segundo plano y se guarda en la base de datos. Una petición solo llama a una de ellas cuando alguien busca o pide un título que falta, o conecta su cuenta de TMDB.
- Lo que tarda va a la cola: importar, descargar imágenes y recalcular medias y afinidades.

| Carpeta | Qué hay |
|---|---|
| `Backend/` | La API |
| `Frontend/` | La web |
| `deploy/`, `deploy.sh`, `.github/workflows/` | Producción y CI ([archivos](../deploy/README.md)) |
| `docs/` | Esta documentación ([índice](README.md)) |

## El camino de una petición

Votar un ítem, de la pantalla a la base de datos:

1. **Componente** (`features/discover/`, `features/items/`): pinta y llama a un hook. No sabe de URL.
2. **Mutación** (`features/votes/useVoteMutations.js`): `POST /votes` con `axiosClient` y, al acabar, actualiza la caché de React Query.
3. **Ruta** (`Backend/routes/api/user.php`): sesión, permisos y límites.
4. **Form Request** (`StoreVoteRequest`): valida.
5. **Controller** (`VoteController`): llama a la Action y devuelve un Resource. Sin lógica de negocio.
6. **Action** (`EmitVoteAction`): en una transacción, guarda el voto, recalcula la media del ítem y suma los kudos, con los Services.
7. **Resource** (`VoteResource`): el JSON de la respuesta, según el [contrato](backend/api.md).

Una lectura es igual sin Action: el controlador consulta el modelo o, si la consulta es compleja, un Service.

## Backend

### Capas

| Capa | Ubicación en `Backend/` | Responsabilidad |
|---|---|---|
| Rutas | `routes/api/` | El *middleware* de cada grupo; `routes/console.php`, las tareas programadas |
| Controller | `app/Http/Controllers/<Dominio>/` | HTTP de entrada y salida |
| Form Request | `app/Http/Requests/<Dominio>/` | Validación |
| Action | `app/Actions/<Dominio>/` | Un caso de uso de escritura, transaccional, con `execute(...)` |
| Service | `app/Services/<Dominio>/` | Lógica reutilizable y lecturas complejas |
| Resource | `app/Http/Resources/<Dominio>/` | Toda respuesta JSON |
| Model | `app/Models/` | Relaciones, *scopes* y *casts*. Clave UUID, salvo `VoteImportRow` |
| Policy | `app/Policies/` | Quién puede hacer qué, por modelo |
| Job | `app/Jobs/` | Trabajo en cola: `default` (avisos e importación de valoraciones) o `catalog` (catálogo y recálculos) |
| DTO | `app/Data/` | El resultado de una Action o un Service cuando es más que un modelo |
| Support | `app/Support/` | Utilidades sin estado |

### Dominios

Las capas con `<Dominio>`, y `tests/Feature`, se dividen en los mismos siete:

| Dominio | Qué incluye |
|---|---|
| `Account` | Sesión, alta y recuperación, perfil propio, estadísticas, ADN cultural, kudos y recompensa diaria, avisos y *push* |
| `Admin` | El panel y la moderación |
| `Items` | Categorías, ítems, personas (dirección, creación y reparto), comentarios, propuestas, búsqueda e importación del catálogo, portada, onboarding, recomendaciones |
| `Votes` | Votos e importación de valoraciones |
| `Lists` | Listas y sus «me gusta» |
| `Social` | Perfil público, ranking de personas, seguir, conexiones, chat, bloqueos, envío de reportes, afinidad, «Almas gemelas», comparación, «Qué vemos juntos» |
| `Site` | Salud, legal, sitemap, métricas de uso |

Dos módulos van aparte, porque no son de ningún dominio:

- **`app/Catalog/`**, las fuentes externas. En la raíz, la importación, la búsqueda y sus datos; `Clients/`, el HTTP de cada fuente; `Providers/`, el contrato `CatalogProvider` y un proveedor por categoría; `Support/`, utilidades sin estado. Los clientes de TMDB, IGDB, Steam y Wikimedia solo están aquí; la importación de valoraciones usa el de TMDB ([pipeline-catalogo.md](integraciones/pipeline-catalogo.md)).
- **`app/Services/Media/`**, las imágenes: recibirlas o descargarlas, procesarlas y guardarlas.

## Frontend

| Carpeta de `Frontend/src/` | Qué va ahí |
|---|---|
| `features/<función>/` | Todo lo de una función: páginas, componentes, hooks y llamadas a la API, sin subcarpetas.<br>Contenido: `home`, `items` (ficha, tarjetas y filas), `people` (reparto y página de cada persona), `comments`, `categories` (categoría y Explorar), `search`, `discover` (la cola de votación), `votes` (nota y «Mis votos»), `wishlist`, `lists`, `proposals`, `imports`, `onboarding` y `ranking`.<br>Personas: `auth`, `profile`, `rewards`, `share` (imagen para compartir), `chat` (también recomendar), `comparison`, `connections` (también «ver juntos»), `follows`, `soulmates`, `moderation` (denunciar y bloquear), `notifications`, `guide` («Cómo funciona») y `legal`.<br>Administración: `admin`, la única dividida, por secciones |
| `components/ui/` | Primitivas del sistema de diseño: míralas antes de escribir un control nuevo |
| `components/layout/` | Cabecera, navegación, buscador, tema y pie |
| `hooks/`, `lib/` | Hooks y funciones puras que no saben nada del dominio. `lib/share/` es lo que también importa `api/`, que corre en Node: sin JSX ni `lucide-react` |
| `core/` | El cliente de la API: `axiosClient`, `ApiError`, `queryClient` y el CSRF |
| `store/` | Zustand: la sesión, el chat y el ítem del modal «Añadir a una lista». Los datos de la API no van aquí, sino en la caché de React Query |
| `routes/` | El árbol de rutas y los guardas |
| `app/`, `main.jsx` | Arranque, proveedores globales, `App` (la ruta raíz) y el límite de errores |
| `styles/`, `index.css` | El tema y el CSS que no cabe en clases |

Fuera de `src/`: `api/` (las funciones de Vercel: [seo.md](frontend/seo.md)), `e2e/`, `tests/` y `scripts/`.

## Quiero añadir…

| Qué | Dónde |
|---|---|
| Un endpoint | Ruta en `routes/api/`, y Request, Controller, Action y Resource en su dominio; el test, en `tests/Feature/<Dominio>/`; el contrato, en [api.md](backend/api.md) |
| Una regla de negocio | En la Action si es de un caso de uso; en un Service si la usan varios |
| Una columna o una tabla | Migración compatible hacia atrás, modelo y [base-de-datos.md](backend/base-de-datos.md) |
| Trabajo que tarda o periódico | Un Job; si se repite, su línea en `routes/console.php` |
| Una fuente del catálogo | `app/Catalog/`, tras mirar si se permite en [fuentes-externas.md](integraciones/fuentes-externas.md) |
| Una pantalla | `features/<función>/XPage.jsx` y su ruta en `routes/routes.jsx`; si es pública, también [seo.md](frontend/seo.md) |
| Un control reutilizable | `components/ui/`, solo si no sabe nada del dominio |

Los detalles: [backend](backend/arquitectura.md) (reglas de las capas, trampas y patrones), [reglas por dominio](backend/dominios.md), [frontend](frontend/arquitectura.md) y las [decisiones](adr/README.md) con su porqué.
