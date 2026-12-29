# Backend: reglas por dominio

Qué hace cada parte del producto y por qué, para no romper una decisión sin saberlo. Las capas y los patrones que usan todas están en [arquitectura.md](arquitectura.md). Las rutas son relativas a `Backend/`.

## Votos

([ADR 0008](../adr/0008-escala-0-100.md) y [0005](../adr/0005-votacion-dos-pasos-wishlist.md))

- Tipos: `vote` (el único con nota y el único que cuenta para medias y kudos), `want` (la *wishlist*) y `not_interested`.
- Una nota no se convierte en `want` ni en `not_interested`: hay que borrar el voto y crear otro. Al revés sí se puede, y da los kudos de la primera valoración.
- Todo lo que pone, cambia o quita una nota recalcula con `ItemStatsService::recalculate()`, bajo el bloqueo del ítem ([arquitectura.md](arquitectura.md) §4).
- La cola de descubrimiento (`NextCategoryItemService`) se cachea por usuario y categoría, y al servir cada ítem se vuelve a filtrar con los mismos criterios: puede haberse votado, desactivado o empobrecido después. `meta.remaining` es lo que queda del lote y `meta.remaining_total`, el total real.
- En la *wishlist*, la fecha de «ya disponible» la manda el cliente (`available_on`), porque «hoy» depende de su zona horaria. `random=1` no sirve para paginar.

## Importar valoraciones

(`/imports`; qué permite cada servicio, en [fuentes-externas.md](../integraciones/fuentes-externas.md) §5)

- `VoteFileReader` lee el archivo en la propia petición y no lo guarda. IMDb y Letterboxd se reconocen por la cabecera; en otro CSV se buscan las columnas por su nombre. Si no aparecen, la respuesta es un 422 `columns_not_recognized` con las columnas y tres filas, y el cliente vuelve a enviar el archivo con las elegidas: guardarlo entre las dos peticiones obligaría a borrarlo después.
- Con una cuenta de TMDB no hay archivo: `ReadTmdbAccountJob` crea las filas a partir de sus listas y `RevokeTmdbAccessJob` retira el permiso ([fuentes-externas.md](../integraciones/fuentes-externas.md) §4). El resto del flujo es el mismo. Las filas traen el ID de TMDB, así que no hay dudosas.
- Una fila sin `rating` es un título pendiente: entra en la *wishlist* (`want`) y nunca cambia un voto que ya existe, sea del tipo que sea.
- Dos jobs en `default`: `MatchVoteImportJob` busca los títulos e `ImportVotesJob`, ya confirmada, guarda los votos. Trabajan en tramos de 30 s y se vuelven a encolar con una pausa, para que una importación larga no retenga los avisos ni dé por enferma la cola.
- **En la duda, no se elige.** Una fila solo queda `found` si coincide en título y año (±1, si el archivo lo trae) con una única candidata; el resto son `doubtful` y decide la persona. Un fallo de la fuente reintenta el job; solo tras todos los intentos la fila cuenta como no encontrada.
- **Antes de confirmar se elige qué entra.** Lo desmarcado queda `discarded` en la propia fila: ni crea títulos, ni cuenta para `max_new_items`, ni se guarda como voto o *wishlist*, y en el recuento final va aparte de `not_imported`, que es lo que ha fallado. La búsqueda guarda en `match` lo que se enseña de cada fila, porque un título que aún no está en el catálogo no tiene otro sitio del que salir.
- Los votos no pasan por `EmitVoteAction`: no dan kudos uno a uno ni racha, y las medias se recalculan una vez al final. **Nunca cambian una nota que ya existe**; un `want` o un `not_interested` sí pasa a `vote`. `votes.imported_at` los distingue.
- Estados: `matching` → `ready` → `importing` → `completed`, o `cancelled`, `expired` (a los 7 días) y `failed`. Al cerrarse se borran las filas y queda el recuento en `summary`. Una fila que falla en la fuente todos los intentos se queda fuera, tanto al buscar como al guardar; con tres seguidas se da la fuente por caída y la importación acaba en `failed`. Entonces, los votos guardados se conservan y repetir la importación sigue por lo que falta.
- Los límites, en `config/kudos.php` → `imports`.

## Ítems y categorías

- **«Ítem visible»** es `Item::scopeVisible()` (activo y de una categoría activa) y **«descubrible»**, `scopeDiscoverable()` (con `quality_score` suficiente, [ADR 0002](../adr/0002-quality-score.md)). No se escriben esas condiciones a mano en otro sitio.
- `slug` se genera al crear (el de las personas, al tener ficha) y no cambia al renombrar (`HasUniqueSlug`, compartido con las listas y las personas). Lo pone el modelo al guardar, no quien lo crea: si otra petición se queda antes con el mismo, el guardado se repite con el siguiente libre.
- `quality_score` se recalcula al guardar si cambia algo de lo que depende. Sin descripción nunca llega al umbral de descubrimiento.
- El orden por nota usa `bayes_score` ([ADR 0001](../adr/0001-ranking-bayesiano.md)), aunque la API sigue enseñando la media.
- El `user_vote` de `ItemListResource` sale de la relación `userVote`, que carga quien lista.
- **Filtros por atributos:** `Category::filterableAttributes()` es la única definición de «atributo filtrable» (`filterable` en el esquema y tipo `tags` o `string`; por eso `year` y `runtime`, que son números, no tienen lista de valores: se filtran por rango, y solo en las categorías que los declaran filtrables). Los valores se comparan exactos: de un mismo atributo basta uno y de atributos distintos se exigen todos. Cada valor es una contención (`attributes @> …`), que es lo que puede usar el índice GIN. El recuento de cada valor se cachea sin invalidación: es orientativo.
- `POST /items` y las rutas de edición no aceptan `images`: las imágenes solo entran por las propuestas, el avatar y el catálogo.

## Kudos

- Todo pasa por `KudosService`, idempotente gracias a un `action_key` único ([arquitectura.md](arquitectura.md) §4). Los valores están en `config/kudos.php`.
- Cada recompensa se da una sola vez: borrar y repetir no vuelve a darla. No hay tope de kudos al día; votar tiene un límite de ritmo (`voting.per_minute`).

| Acción | Kudos | Veces | `reason` |
|---|---|---|---|
| Valorar un título | 2 | Una por título | `vote_first_time_item` |
| …que estaba en la *wishlist* | +5 | Una por título | `wishlist_item_rated` |
| Primera valoración en una categoría | 50 | Una por categoría | `first_rating_in_category` |
| Llegar a 10, 50, 100, 250, 500 y 1000 valoraciones | 50, 100, 200, 400, 800 y 1500 | Una por hito | `rating_milestone` |
| Escribir una reseña | 20 | Una por título | `review_written` |
| Terminar la primera importación | 200 | Una | `first_import_completed` |
| Completar el perfil (foto y biografía) | 100 | Una | `profile_completed` |
| Publicar una lista con 5 títulos o más | 50 | En las 5 primeras listas | `list_published` |
| Recibir un «me gusta» en una lista | 5 | Una por persona y lista | `list_liked` |
| Conectar con alguien | 25 para cada persona | Una por pareja | `connection_made` |
| Propuesta aceptada | 1000 | Una por propuesta | `proposal_accepted` |
| Racha diaria | 10 a 200, con multiplicador al azar | Una al día | `daily_login_streak` |

- Seguir, comentar sin reseña y enviar mensajes no dan nada.
- **«Tus kudos»:** un movimiento no revela nada que su dueño no pueda ver ya. A la persona de una conexión solo se la nombra mientras siguen conectadas (`connectedTo()`), y de un «me gusta» no se dice de quién es.
- **Propuesta aceptada:** el movimiento enlaza el ítem que salió de ella (`proposals.item_id`), si es visible.
- **Hitos:** cuentan todas las valoraciones, también las importadas, y se comprueban al valorar: quien ya los había pasado los recibe con su siguiente valoración. Es lo único que se da por lo ya hecho.
- ***Wishlist*:** el +5 solo acompaña a la primera valoración premiada. Borrar el voto de un título ya premiado, guardarlo en la *wishlist* y volver a valorarlo no da nada.
- **Categoría:** una valoración importada cuenta como la primera, así que después ya no hay recompensa.
- **Importación:** es la primera terminada que ha guardado algún título.
- **Listas:** se da al pasar a pública con los títulos suficientes o al llegar a ellos siendo pública, nunca en una editorial. Las cinco se cuentan por sus movimientos, no por las listas que siguen existiendo.
- `kudos:audit-consistency [--fix]` compara los totales con las transacciones.

**Niveles.** Salen del total de kudos (`kudos.levels`, `KudosLevel`) y no se guardan: Espectador (0), Aficionado (500), Entendido (2500), Crítico (10 000) y Leyenda (50 000). Al pasar de uno a otro, `KudosService` avisa.

**Insignias.** Se ganan una vez y no se pierden, aunque después se borre lo que las dio. `BadgeService` las guarda en `user_badges` y avisa; los nombres y los objetivos están en `kudos.badges`. Cada una se comprueba solo con la acción que puede darla, y deja de comprobarse al tenerla:

| Insignia | Clave | Qué cuenta |
|---|---|---|
| Todoterreno | `all_rounder` | 10 valoraciones en cada categoría activa en ese momento |
| Trotamundos | `globetrotter` | 25 destinos valorados |
| Pluma fina | `fine_pen` | 10 reseñas propias, sin las borradas ni las ocultas por moderación |
| Comisario | `curator` | 10 «me gusta» en una misma lista, nunca editorial |
| Cazatesoros | `treasure_hunter` | 3 propuestas aceptadas |
| Promesa cumplida | `promise_kept` | 20 movimientos `wishlist_item_rated`: no cuenta lo valorado antes de que existiera esa recompensa, porque no quedó registrado |
| Alma gemela | `soulmate` | Una conexión |
| Constante | `constant` | Racha máxima de 30 días |

- Las valoraciones importadas cuentan para «Todoterreno» y «Trotamundos», y se comprueban al cerrar la importación.
- No dan kudos.
- `kudos:award-badges` da las ya merecidas, sin avisar ([operacion.md](../infra/operacion.md) §5).

## Curiosidades del ranking

`UserCuriositiesService` y `CategoryCuriositiesService`; la respuesta está en [api.md](api.md) §14.

- **Quién cuenta:** en las de usuarios, solo quien tiene el perfil público y no está suspendido. Las de una categoría son recuentos y medias de toda la comunidad, sin nombres, y no cuentan las listas privadas.
- **Qué cuenta:** votos con nota de títulos que se pueden ver.
- **«Hoy» y «este mes»** son en UTC y van por el último cambio del voto (`updated_at`). Lo importado no cuenta: quien se trae mil notas de golpe no es quien más ha valorado este mes.
- **Mínimos** (`kudos.curiosities`): 20 notas para la media de una persona, 5 votos del mes para el mejor y el peor valorado y 10 votos para el que más divide. Con un solo voto, la media sería la nota de alguien.
- La nota más baja y el peor valorado no se dan si coinciden con la más alta y el mejor: no hay con quién comparar.
- **A igualdad**, la cuenta más antigua, como en el ranking de usuarios, o el título con mejor `bayes_score`; después, el `id`.
- **Caché** de 15 minutos con los IDs y las cifras. Las personas y los títulos se leen en cada petición: quien oculta su perfil o el título que se desactiva dejan de salir al momento, sin sustituto hasta que caduca. Los bloqueos se aplican también fuera de la caché.
- **Sin índice en `votes.updated_at`:** con el volumen de `VolumeSeeder` ahorra unos 5 ms en lo de hoy, pero las consultas del mes van más lentas con él, y habría que actualizarlo en cada voto.

## Similares, recomendaciones y portada

- Los similares se calculan al vuelo en SQL y se cachean **como IDs**, sin invalidación; al servirlos se comprueba que sigan siendo elegibles. No hay tabla de similitudes: el cálculo programado de todo el catálogo tardaba de 4 a 15 minutos y ocupaba 74 MB, más que el Redis de producción.
- En las recomendaciones, la *wishlist* ocupa sitio dentro del máximo de filas, y un ítem no se repite entre filas.
- **«A tus almas gemelas les encanta…»** sale de las personas afines guardadas (`user_affinities`), tengan o no activado «Almas gemelas»: la fila no enseña a nadie. Como los votos pueden ser privados, un título necesita que les guste a 3 personas o más, contadas sin las bloqueadas ni las suspendidas, y la respuesta no dice quiénes ni cuántas son: no se añade ese dato ni se baja el mínimo.
  - Cada persona pesa lo que su afinidad pasa del 50 %, que es la neutra. Con el porcentaje entero, muchas personas poco afines ganarían a pocas muy afines.
  - No se cachea: así los votos, los bloqueos y las suspensiones se notan al momento. El tiempo depende de cuántos votos tengan las 100 personas afines: unos 7 ms con 40 votos cada una, 20 ms con 450, 45 ms con 1.000 y 95 ms con 2.250.
- La parte anónima de la portada también se cachea como IDs, porque cada tarjeta lleva el voto del usuario. Quien escriba en una lista editorial llama a `HomeFeedService::forgetCache()`.
- Novedades y populares se reparten por turnos entre categorías: cada fuente mide la popularidad en su propia escala y no se pueden ordenar juntas.
- Los pesos y los límites, en `config/discovery.php`.

## Afinidad

([ADR 0009](../adr/0009-afinidad.md))

- `AffinityService::between()` compara a dos usuarios con una sola consulta. Devuelve IDs de ítems y de categorías: quien los muestre los carga con las relaciones que necesite.
- No comprueba permisos: quien la llame decide si esas dos personas pueden compararse. Los títulos en común de la *wishlist*, que es privada, solo influyen en el porcentaje y no salen en la respuesta.
- **Enlace de comparación** (`users.comparison_code`): tenerlo es el consentimiento de quien invita, así que la comparación sale aunque su perfil sea privado. Hay uno por cuenta; crear otro o anularlo invalida el anterior.
- Un código que no existe, el anulado y el de una cuenta borrada o suspendida dan el mismo 404, sin decir cuál es el caso.
- Sin sesión, la respuesta solo lleva el nombre, el avatar y el recuento. Las sugerencias dicen qué ha valorado quien invita, pero nunca sus notas; las notas solo salen en los títulos que han valorado los dos.
- Las sugerencias comparten el reparto por turnos con el onboarding, que con `comparison_code` pone delante los títulos de quien invita, sean o no de las categorías elegidas: son los que hacen falta para llegar al mínimo.
- **Personas afines** (`user_affinities`): `UserAffinityService` guarda la lista de cada persona. Repite la fórmula en SQL para comparar a un bloque de usuarios con todos los demás a la vez; un test exige que dé lo mismo que `between()`, así que **un cambio en la fórmula se hace en los dos sitios**.
  - Quien muestre estas filas quita antes a las personas de `UserBlockService::blockedIds()` y filtra con `User::notCurrentlyBanned()`; para usar sus notas, `UserAffinityService::affineVotes()` ya lo hace. Las filas de alguien suspendido siguen ahí hasta que el *worker* procesa su job. Los bloqueos no entran en el cálculo para que se noten al momento, y para que desbloquear no obligue a recalcular.
  - `affinities:recalculate` encola cada noche, en bloques, a quienes tienen unos votos distintos de los de su último cálculo. Lo sabe por la huella `users.affinity_signature`, que también cambia al borrar un voto. **Lo que no pasa por los votos no la cambia** (la fórmula, `config/affinity.php`, ocultar un título): después de algo así, `affinities:recalculate --all`. Por eso el porcentaje guardado puede separarse del de `between()` cuando `catalog:purge-stale` o un 404 en `catalog:refresh` desactivan títulos, hasta el siguiente recálculo de alguno de los dos.
  - Cada bloque cambia las filas de sus usuarios en los dos sentidos, dentro de una transacción. Si en la lista llena de otra persona queda sitio, se borra la huella de esa persona y su lista se completa en el cálculo siguiente. Al borrar una cuenta se hace lo mismo con todas las listas en las que salía.
  - Al llegar al mínimo de títulos y al terminar una importación no se espera a la noche: se encola el cálculo de esa persona, como mucho uno por hora.
  - Suspender a alguien encola el cálculo que quita sus filas; al levantar o vencer la suspensión, vuelven la noche siguiente.
- **«Almas gemelas»** (`SoulmateService`): las personas afines guardadas que también lo han activado (`profiles.soulmates_enabled`) y son del mismo grupo de edad.
  - **El grupo de edad (de 14 a 17 años o adulto) lo impone la API** con la edad del día: `Profile::ageGroup()` y el *scope* `inAgeGroup()` son la misma regla y se cambian juntos, igual que `getAgeGroup()` en el frontend, que solo decide si se pide confirmación. Todo lo que ponga en contacto a dos personas pasa por `SoulmateService::reachableFrom()`, que la une a las demás condiciones: los dos lo tienen activado y no hay suspensión ni bloqueo.
  - La fecha de nacimiento solo cambia de grupo una vez (`profiles.age_group_changed_at`), y al hacerlo «Almas gemelas» se desactiva. Cumplir 18 años no cuenta; borrar la fecha y poner otra de otro grupo, sí. Si alguien demuestra un error al contacto legal, se pone `age_group_changed_at` a `null` a mano.
  - Los porcentajes se calculan al momento (`AffinityService::withMany()`), también el total: el guardado podría contradecir a los de las categorías. Se calculan todas las candidatas y se pagina después, para que ningún total ni hueco delate un bloqueo.
  - Descartar a alguien vale en un solo sentido, no se avisa y responde lo mismo con cualquier cuenta.
  - `user_affinities` guarda las 100 personas más afines entre todas las cuentas, no entre las que lo han activado: con muchos usuarios, alguien activado puede quedarse fuera.
- **Conexiones** (`ConnectionService`): hay conexión cuando las dos personas han pulsado «Conectar», desde «Almas gemelas» o desde una comparación.
  - **Si dos personas están conectadas se pregunta solo a `areConnected()` o `connectedTo()`**, nunca a la tabla: además de la fila, tienen que seguir cumpliendo `reachableFrom()`. Una suspensión, o que una cumpla 18 años y la otra no, deja la conexión sin efecto mientras dure, sin borrarla.
  - Conectar exige tener activado «Almas gemelas», también desde una comparación: ahí están el consentimiento y la fecha de nacimiento.
  - El interés no correspondido no se dice a la otra persona. Quien pulsa recibe siempre la misma respuesta aunque la otra no pueda conectar (bloqueo, descarte, otro grupo de edad, desactivado): el interés se guarda y queda pendiente, también si ya había una conexión sin efecto. Solo se conecta si en ese momento se cumple `reachableFrom()`.
  - Conectar, romper y bloquear a alguien bloquean antes las dos filas de `users`, siempre en el mismo orden (`User::lockPair()`); desactivar «Almas gemelas» y borrar la cuenta, la propia. Lo que escriba en estas tablas tiene que hacer lo mismo, o dos acciones simultáneas podrían duplicar la conexión o dejar una que ya no debe existir. La transacción se repite si hay un *deadlock*: borrar la cuenta toca las mismas filas en otro orden.
  - Romperla no se avisa y borra los avisos de conexión de los dos y los intereses que guardaran mientras no tenía efecto, para que no vuelvan a conectar sin pedirlo. Quien rompe no sale en «Almas gemelas» de la otra persona durante un plazo; bloquear cuenta como romper.
  - Desactivar «Almas gemelas», cambiar de grupo de edad o borrar la fecha de nacimiento rompe todas las conexiones y retira los intereses propios: no vuelven al activarlo de nuevo.
- **Chat** (`ChatService`): mensajes de texto entre dos personas conectadas, sin WebSockets; la web pregunta cada pocos segundos. Las rutas, en [api.md](api.md) §9.
  - Leer y escribir pasa por `connectedTo()` en cada petición, y sin conexión siempre se responde el mismo 404, sea cual sea el motivo. Vale también para la administración.
  - Enviar bloquea las dos filas de `users`, como conectar y romper, y vuelve a comprobar la conexión: ningún mensaje entra en una conversación que se está cerrando.
  - Al romper la conexión, bloquear, desactivar «Almas gemelas» o cambiar de grupo de edad, la conversación se cierra (`closed_at`) y se borra a los 30 días. Si vuelven a conectar, empieza otra. Si la conexión solo está sin efecto, no se cierra: vuelve con ella.
  - **Al borrar una cuenta, la otra persona conserva la conversación**, solo para leerla y sin nada que identifique a quien se fue, hasta que la borre o borre su cuenta. Se identifica con su propio id, porque el de la persona ya no existe. Las que en ese momento no se ven (también por una suspensión) se cierran, para que no reaparezcan. El borrado bloquea primero filas de `users` y después `conversations`, igual que enviar un mensaje.
  - Cada mensaje lleva su posición en la conversación, que no cambia ni se reutiliza: con ella se pagina, se piden los nuevos y se guarda hasta dónde ha leído cada uno.
  - **La administración solo ve la copia que guarda el reporte** (`reports.message_copy`): el mensaje y los 5 de antes y de después, tal como estaban. Nada del panel lee `messages`. La copia se borra a los 12 meses, también si el reporte sigue pendiente. Se puede reportar un mensaje recibido aunque la conexión ya esté rota.
  - **El texto de un mensaje no sale de `messages` y de esa copia**: ni avisos, ni jobs, ni logs. Por eso la conexión de PostgreSQL oculta los valores en los errores de consulta (`mask_bindings_in_exception_messages`) y ninguna restricción de la tabla depende de `body`.
  - **«Recomiéndaselo» es un mensaje con `item_id`**, no un recurso aparte: así cumple sin más código los límites, el bloqueo, los reportes, la exportación y el borrado del chat. La ficha se lee en cada petición con `visible()`: si se retira, el mensaje sigue y `item` pasa a `null`. La copia de un reporte guarda el nombre del título, aunque esté retirado.
- **«Qué vemos juntos»** (`WatchTogetherService`): los títulos que dos personas conectadas tienen en las dos *wishlist*. Pasa por `connectedTo()` en cada petición, con el mismo 404 que el chat.
  - **La *wishlist* es privada: un título que solo está en una no sale nunca**, tampoco entre las sugerencias. Hace falta que las dos personas tengan `profiles.wishlist_matches_enabled`; si no, `meta.enabled` es `false` y no se dice de quién falta.
  - Con pocas coincidencias se añaden similares a lo que comparten (lo que gusta a las dos o quieren ver las dos), sin nada que haya votado alguna y sin decir de qué título sale cada uno.
  - No se cachea: apagar el ajuste o romper la conexión vale desde la siguiente petición.
- **«Qué opinan los tuyos»** (`CircleRatingsService`): la nota media de las personas afines y la de cada conexión que activa `profiles.ratings_visible_to_connections`. Va en su propia ruta, con sesión: la ficha es pública y se cachea igual para todos.
  - La media es anónima. Necesita 5 personas, la respuesta no dice cuántas son y se redondea en el servidor a múltiplos de 5: si no, bloquear a una y comparar la media de antes y la de después diría su nota. Queda un límite aceptado: si son justo 5, al bloquear a una la media desaparece, lo que indica que había valorado el título, pero no con qué nota. **No cuenta a las conexiones que ya salen con su nombre**: con su nota se podría despejar la de las demás.
  - No se cachea: romper la conexión, bloquear o apagar el ajuste vale desde la siguiente petición.
- La fórmula, los mínimos, los límites y los plazos, en `config/affinity.php`.

## ADN cultural

- `CulturalDnaService` resume las notas de una persona. Solo cuentan los títulos que se pueden ver, y un apartado sin datos suficientes va vacío o a `null`. Los umbrales, en `config/dna.php`.
- Un género, una persona, una plataforma, un estudio, un país o una región es favorito por su media acercada al centro de la afinidad, tanto más cuantos menos títulos tiene, y solo si supera ese centro. La década preferida sigue la misma regla, y los géneros que menos gustan, la contraria. La API enseña la media real, así que el orden puede no coincidir con ella.
- La nota media se compara con la de la comunidad en los mismos títulos, no con la de todo el catálogo: si no, quien solo ve lo mejor valorado parecería generoso.
- La caché guarda números e IDs; el título y las categorías se cargan en cada petición. La vacía el modelo `Vote` al guardar o borrar, así que una escritura masiva de votos sin eventos tendría que vaciarla aparte.
- **Solo para su dueño:** el ADN por categoría, el arquetipo, los géneros que menos gustan, si sus títulos son populares y la joya oculta. Van en `OwnCulturalDnaResource`; el perfil público usa `CulturalDnaResource`, y la comparación no usa el ADN. Lo que se añada va al primero, salvo que se decida enseñarlo a otras personas.
- El ADN de una categoría tiene su propio mínimo de títulos, aparte del general. Una categoría nueva no lo tiene hasta que `CulturalDnaService` diga cuáles son sus favoritos.
- Un título es minoritario si su popularidad está por debajo de la mediana de su categoría, porque cada fuente la mide en una escala distinta. Un 0 es que no hay dato y no cuenta. **Los destinos tampoco cuentan:** su popularidad es la población, y Venecia saldría como una rareza.
- El arquetipo es el primero de `dna.archetypes` que cumple todos sus mínimos; el último no pide nada, así que siempre toca uno. Los nombres y las frases son positivos y no dicen nada de rasgos personales sensibles.
- Si cambia la forma de lo que guarda la caché, hay que subir la versión de su clave: un despliegue no la vacía.
- En el perfil público, `dna` es `null` tanto si su dueño no lo enseña como si le faltan títulos: no se dice cuál es el caso.

## Estadísticas

- Son **solo para su dueño** (`UserStatisticsService`, `UserStatisticsResource`): no van en el perfil público ni en ninguna otra respuesta.
- Los votos se agrupan en la base de datos, con un número fijo de consultas, y no se guardan en la caché.
- La fecha de una nota es la de su último cambio (`updated_at`): un título que pasa de la *wishlist* a valorado conserva su `created_at`. Cambiar una nota la mueve al mes del cambio. Los meses son en UTC.
- Los votos importados van aparte en la actividad y no cuentan para el mes con más votos, que si no sería siempre el de la importación. Un voto importado que después se cambia a mano pasa a contar como hecho a mano (`Vote::BY_HAND_SQL`, la misma regla que las métricas de uso).
- Los 100 mejores son los primeros de «Mejor valorados» en cada categoría. Un título sin votos no está entre ellos.
- El título más antiguo sale de `released_at`, así que un destino nunca lo es. El que más se aparta de la comunidad sigue el criterio del ADN (`dna.community_min_votes`).

## Listas

- La tabla es `lists` y el modelo, `UserList` (`List` es una palabra reservada). Las editoriales solo las gestiona el admin; las de usuario, su dueño.
- Las escrituras bloquean la lista y mantienen las posiciones 1..n e `items_count`. `likes_count` se recalcula sin tocar `updated_at`.
- El aviso de «me gusta» sale como mucho una vez al día por lista.
- Las listas que le gustan a alguien solo las ve esa persona, y solo mientras pueda abrirlas. La consulta de `ListLikeController::index` repite la regla de `UserListPolicy::view` para no comprobar las listas una a una: si cambia una, cambia la otra.

## Usuarios y perfil público

- El nombre visible de una persona es su `username`: es lo que sale en el campo `name` de todas las respuestas. `username` no es asignable en masa. Su formato está en `ValidatesUsername`, común al registro y al perfil, donde se cambia pero no se vacía.
- `User::hasPublicProfile()` decide si se enlaza a alguien. El campo `username` de las respuestas sirve para ese enlace: lleva el nombre si el perfil es público y no hay un bloqueo con quien mira, y `null` si no (la sesión propia lo lleva siempre); quien liste usuarios carga antes `username` y `profile.is_public` para no lanzar una consulta por fila. Un perfil privado da 404 a todos menos a su dueño, también a los admins.
- **Bloqueo entre personas:** la regla está solo en `UserBlockService` y actúa en los dos sentidos. Todo lo que relacione a dos usuarios la consulta ahí: `blockedIds()` como subconsulta para filtrar listados e `isBlocked()` para una pareja.
  - No se avisa y no se puede deducir: el perfil, las listas y la comparación dan el mismo 404 que si no existieran, y un comentario con respuestas de otros queda como el de una cuenta borrada, también en el orden (sin el puesto de las reseñas) y al responder: ni a uno ni a otro se puede. En el ranking y en el autor de una ficha la persona sigue saliendo, pero con `username` a `null`, como un perfil privado: un enlace a un 404 delataría el bloqueo. En las curiosidades del ranking no hay perfiles privados con los que confundirlo, así que se omite la curiosidad entera, como si no hubiera datos.
  - Solo cambia lo que ve quien tiene la sesión iniciada: ni los recuentos, ni las medias, ni las páginas públicas en caché, que se piden sin sesión, dependen de los bloqueos.
  - La administración no bloquea ni se puede bloquear, y lo ve todo: tiene que poder moderar.
  - Bloquear borra las notificaciones entre los dos y rompe su conexión. Desbloquear solo quita el bloqueo propio: si el otro también bloqueó, siguen sin verse.
- **Seguir a alguien** exige que tenga el perfil público. `FollowService::visibleTo()` decide a quién se puede seguir y de quién se ve la actividad:
  - Si el perfil pasa a privado, se suspende o hay un bloqueo, la fila de `follows` no se borra: se filtra al leer. Así la actividad desaparece al momento y los seguidores vuelven con el perfil, y quien sigue a la persona que le bloquea no lo deduce de su exportación. Bloquear no hace dejar de seguir.
  - El máximo de seguidos cuenta también a quienes ya no se ven.
  - Del número de seguidores se quitan los que tienen un bloqueo con el dueño. Quiénes son solo lo ve él. A quien quita no se le avisa, y puede volver a seguirle.
  - Las sugerencias salen de las personas afines con perfil público, sin las descartadas y sin el porcentaje, que cuenta también valoraciones que no son públicas.
- **La actividad** (`ActivityService`) se calcula al leerla, sin tablas de copias, con las reglas de `PublicProfileService`: **lo que se quite del perfil público se quita también aquí**. La diferencia está en las valoraciones: el perfil enseña las mejores y la actividad, todas las nuevas. El texto de «Hacer público mi perfil» lo dice.
  - La fecha de una valoración es la de su último cambio (`updated_at`), porque un título que pasa de la wishlist a valorado conserva su `created_at`. Una nota corregida vuelve arriba.
  - Un voto importado no sale nunca, tampoco si después se cambia la nota a mano.
  - La de una lista es la primera vez que se hizo pública (`lists.published_at`): se crean privadas, y ocultarla y volver a publicarla no la hace nueva.
- El ADN cultural solo sale en el perfil público si su dueño lo activa (`profiles.show_dna`).
- El perfil público nunca incluye el correo, la ciudad, la fecha de nacimiento, los enlaces ni los intereses.
- **Borrar la cuenta** (`DeleteAccountAction`) borra lo que creó el usuario y anonimiza sus comentarios con respuestas vivas de otros. **Una tabla nueva con datos personales se añade ahí y a `AccountExportResource`** (RGPD). Un admin no puede borrar su propia cuenta.
- El registro exige aceptar la privacidad y confirmar que se tienen 14 años.

## SEO

El sitemap (`SitemapService`) y el `noindex` de las fichas con pocos votos están en [../frontend/seo.md](../frontend/seo.md). El umbral está dos veces, `seo.index.min_votes` en la API e `INDEX_MIN_VOTES` en el frontend, y los dos valores deben coincidir.

## Salud

- `/up` solo dice que la aplicación arranca. Lo usan `deploy.sh` y el *healthcheck* de nginx, así que no se le cuelgan más comprobaciones: una cola atrasada no debe tumbar un despliegue.
- `GET /api/health` comprueba la base de datos, Redis y la edad del job más viejo de cada cola, con los mismos márgenes que `deploy/monitor.sh`. No dice qué falla: va al log. Lo vigila `.github/workflows/uptime.yml`.

## Métricas

- `kudos:metrics {--days=7}` (`UsageMetricsService`), solo lectura. El periodo son N días naturales en UTC que terminan ahora.
- Usuarios activos: los que han votado (por `updated_at`) o comentado, aunque el comentario se borrara. Votos por día: por `created_at` y tipo actual. Importar no es votar ni estar activo: un voto importado no sale en los votos por día, aunque antes fuera un `want` hecho a mano, y solo cuenta como actividad si se cambia después. En los ítems bien valorados sí cuenta. Ítems bien valorados: visibles con al menos `kudos.metrics.min_ratings` votos con nota. Listas: las creadas en el periodo, borradas incluidas, y las que tienen algún «me gusta».
- Parte social, por semana: tramos de 7 días que terminan hoy, y el primero es más corto si los días no son múltiplo de 7.
  - Conexiones nuevas: las que se hicieron esa semana y siguen existiendo.
  - Conversaciones con respuesta: aquellas en las que la segunda persona escribió por primera vez esa semana. Al purgar una cerrada deja de contar.
  - Enlaces de comparación usados: comparaciones vistas con sesión, una por persona, enlace y día. Se suman en `comparison_uses`, que no guarda de quién son; la clave que evita repetirlas está en la caché hasta que acaba el día. Se cuenta después de responder (`defer`), para que un fallo no deje sin comparación.
  - Importaciones terminadas (`completed`, por `finished_at`) y títulos que se guardaron en ellas.
- «Almas gemelas»: cuántas personas lo tienen activado ahora, y qué porcentaje de los usuarios activos tiene alguna fila en `user_affinities`, aunque no lo tenga activado.
- Solo salen recuentos. Lo de una cuenta borrada deja de contar, menos las comparaciones, que son anónimas, y la conversación que conserva la otra persona.

## Notificaciones

- A las cuentas anteriores al registro sin correo se les dice una vez su nombre de usuario (`UsernameAssignedNotification`, enviada por una migración). La reciben todas las que tienen correo: no consta a cuáles se les asignó el nombre.
- Todas van dentro de la aplicación (`InAppNotification`, canal `database`), y se insertan en la misma petición.
- Cada notificación define en `TYPE` el tipo con el que se guarda, y las consultas usan esa constante.
- `wishlist:notify-releases` revisa desde su última ejecución, marcada en la caché. El job no repite un aviso ya enviado, así que perder la marca no duplica.
- `notifications:prune` conserva un año las de contenido retirado, porque son la exposición de motivos de la DSA. Ningún plazo puede bajar de `kudos.wishlist.release_lookback_days`.
- ***Push*** (`PushChannel`): las conexiones nuevas, los estrenos de la *wishlist* y los mensajes llegan además a los dispositivos que la persona haya dado de alta. Sin claves VAPID no se ofrecen ni se envían. Los plazos y los límites, en `config/kudos.php` → `push`.
  - Cada tipo tiene su preferencia en `profiles`, apagada hasta el primer dispositivo. Al darlo de alta se encienden las que la persona no haya elegido; las que apagó siguen apagadas.
  - **Un dispositivo avisa a una sola cuenta.** Al activarlo otra en el mismo navegador, la suscripción anterior se borra en vez de cambiar de dueño: así lo que aún espera en la cola para la primera no le llega a la segunda.
  - El servidor hace peticiones a la dirección que manda el navegador, así que solo admite las de los servicios *push* conocidos (`PushEndpoint`) y no sigue redirecciones.
  - Un job por dispositivo (`SendPushJob`): reintentar uno no repite el aviso en los demás. Va cifrado en la cola, porque nombra a otra persona, y si el servicio responde 404 o 410 borra la suscripción. Si el aviso es de una conexión, antes de cada intento comprueba que lo siga siendo: entre reintentos pasan minutos.
  - **De un mensaje se dice de quién es, nunca su texto**, y no se guarda en `notifications`: en la web ya están los no leídos. Se comprueba unos segundos después de enviarlo (`PushNewMessageJob`): si ya está leído, la persona tiene la conversación abierta; si han roto, se han bloqueado o se ha borrado, tampoco avisa.
  - Varios mensajes seguidos avisan una vez: uno no avisa si hay otro sin leer de la misma persona en los minutos anteriores.

## Propuestas, moderación y reportes

- Revisar una propuesta que ya no está pendiente da 409. Guardar una edición, también, si entretanto la han aceptado, rechazado o borrado; si solo han pedido cambios, vuelve a pendiente.
- Al editar una propuesta, sin imagen nueva se conserva la guardada; una nueva la sustituye. Un fallo al descargarla o procesarla no impide crear ni editar la propuesta, que se queda con la que tuviera: la respuesta lo dice con `meta.images_failed`.
- Ocultar o borrar contenido ajeno se registra con `ModerationAuditLogger` y avisa al autor con el motivo y el correo de reclamación (`LEGAL_CONTACT_EMAIL`). Los comentarios pasan por `ModerateCommentAction` y los reportes, por `ResolveReportAction`, que cierra también los demás reportes pendientes del mismo contenido.
- Una lista ocultada por moderación lleva `hidden_by_moderation_at`, para que su dueño no pueda volver a publicarla. Un perfil no se oculta: se vacía. Un mensaje privado tampoco: se elimina.
- `reportable_type` guarda el nombre corto del *morph map*, que es también el valor de la API ([base-de-datos.md](base-de-datos.md) §1).

## Media

- Las imágenes de los usuarios se procesan en la propia petición (`dispatchSync`), no en el *worker*: de ahí el limitador `image-uploads` y el tope de píxeles (`media.max_pixels`), que se comprueba leyendo la cabecera antes de decodificar.
- Solo `TemporaryUploadStore` escribe en `temp_uploads` desde HTTP, y lo hace antes de tocar la base de datos, para que una imagen no válida dé un 422 sin dejar nada a medias. Los jobs borran el temporal también si fallan.
- Toda descarga de una URL pasa por `RemoteImageDownloader` (protección contra SSRF, tipo, tamaño y píxeles). El host se valida en la URL inicial y en cada redirección, antes de pedirla.
  - La conexión va a la IP validada, que tiene que ser una IPv4 pública, por los puertos 80 o 443, y ninguna redirección pasa de `https` a `http`. Sin `stream`, para que se use la IP validada.
  - Sus fallos son una `RemoteImageException`: en el avatar da un 422; en una propuesta, solo si sobran píxeles, y si no se guarda con `meta.images_failed`.
- Los ficheros que se sustituyen o se rechazan se borran después del commit (`DB::afterCommit`).
- El formato de `items.images` está en [base-de-datos.md](base-de-datos.md) §3.
