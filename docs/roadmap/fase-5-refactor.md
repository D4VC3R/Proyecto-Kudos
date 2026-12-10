# Fase 5: refactor y preparación para `main`

**Objetivo:** dejar `rediseno-fase-0` lista para fusionarse en `main` y desplegarse: red de tests sobre el código heredado, correcciones puntuales, datos de terceros fuera, *runbook* único, documentación para personas y formato con Pint al final.

**Por qué:** la auditoría del 02-11-2026 (sobre `bdb7adc`, 209 commits por delante de `main`; cuatro informes de sección y una síntesis en `.claude/ciclo/auditoria/`, que git ignora) concluye que hace falta un refactor **puntual, no estructural**. Los fallos se concentran en tres zonas:
1. el **código heredado** de antes de Kudos 2.0, sin tests y con fallos reales (moderación sin aviso DSA, barrera de errores rota, tarjetas inaccesibles, ruta inalcanzable);
2. los **bordes del contrato** (formato de error incumplido en el backend y descartado por el frontend, N+1, reglas duplicadas);
3. la **preparación de la fusión** (datos de terceros en el repo, *runbook* desfasado, documentación orientada a agentes, Pint).

Las fichas copian los hallazgos que necesitan, así que no hace falta leer los informes. Los IDs llevan el prefijo de su informe: `BE` (núcleo del backend), `CAT` (catálogo), `FE` (frontend) y `TR` (transversal). Las rutas `ruta:línea` son de `bdb7adc` y se han comprobado al escribir esta fase; si una línea se ha movido, busca por el contenido citado.

**Orden:** F5-00 (hecho) → F5-01 → correcciones (F5-02…F5-12) → F5-13 → F5-14 → F5-15 (**la última**) → F5-16 (humano). F5-02, F5-07 y F5-09 no dependen de nada y pueden ir en paralelo con F5-01.

**Reglas durante la fase:** siguen R1–R13. R6 sigue vigente hasta F5-15 (estilo del archivo, sin Pint). Las únicas excepciones son las de F5-00 (D4 y D6), y los cambios de contrato son solo los aprobados en D8.

**Lee para toda la fase:** [../guia-agentes.md](../guia-agentes.md), [../backend/arquitectura.md](../backend/arquitectura.md), [../backend/testing.md](../backend/testing.md) y [../frontend/arquitectura.md](../frontend/arquitectura.md).

### Lo que NO se toca

- **Arquitectura del backend:** Controller → FormRequest/Policy → Action/Service → Resource. Las Actions de F2–F3 (`DeleteAccountAction`, `ResolveReportAction`, `LikeListAction`, `AddItemToListAction`) son el patrón que hay que imitar, no que cambiar.
- **Kudos y medias:** `KudosService::awardIfFirst` con `action_key` único, `kudos:audit-consistency`, `ItemStatsService` con `AVG` y la media bayesiana cacheada.
- **Catálogo:** contrato `CatalogProvider` + DTO inmutable + registro por config; `CatalogImporter` (fuente → QID, nunca por nombre); cumplimiento de [../integraciones/fuentes-externas.md](../integraciones/fuentes-externas.md) §1; R4. F5-21 solo quita duplicación interna.
- **Tests e infraestructura:** la protección de `TestCase` y `preventStrayRequests` global; el Dockerfile multietapa, `compose.prod.yml`, `deploy.sh` y las copias de seguridad; el CI con PostgreSQL real.
- **Frontend:** la capa de datos (`hooks/<dominio>/`, factorías de claves, invalidación precisa), `lib/` puro, Leaflet aislado con `lazy` y los estados de carga, vacío y error.
- **No hacer:**
  - reescribir los ~450 comentarios que citan IDs del roadmap;
  - renombrar campos heredados del contrato (`total_skips`, `categorySlug`; R7);
  - unificar las rutas en inglés y en español (FE-C3);
  - factorizar duplicación de tests con variaciones legítimas (`rate()`, `fakeWikidata()`);
  - migrar a TypeScript u Octane;
  - pasar Pint antes de F5-15.

---

## F5-00 · Decisiones previas a la fase (HUMANO)

**Depende:** —

**Decisión (02-11-2026, del humano):** se aprueban las nueve tal como las recomienda la auditoría ("All as recommended").

| # | Decisión aprobada | Se aplica en |
|---|---|---|
| D1 | **Portadas de `CategorySeeder` a `null`**, como `destinos` (el frontend pinta el icono o el *placeholder* de la categoría). El *runbook* borra además `categories/*/seed/` del volumen de producción. Las fotos de Commons o propias quedan para después. | F5-08, F5-13 |
| D2 | **Borrar `Backend/database/seed-data/` del árbol**, sin purgar el historial (nada de `--force`, R11). La purga solo se haría si lo pide un titular. | F5-08 |
| D3 | **Se conservan `.claude/`, `AGENTS.md`, `CLAUDE.md` y el roadmap.** El roadmap queda como histórico (aviso de "plan cerrado") y `docs/README.md` se reescribe como índice para personas. | F5-14 |
| D4 | **Excepción a R6:** un único commit de Pint sobre `Backend/` al final de la fase, más `pint --test` en el CI y el hash en `.git-blame-ignore-revs`. Hasta entonces, R6 sigue igual. | F5-15 |
| D5 | **Inter autoalojada** (sin Google Fonts) y **OpenStreetMap citado en `/privacidad`**. El texto legal nuevo lo aprueba el humano al verificar la tarea. | F5-08 |
| D6 | **Excepción a R5:** esquema literal en las dos migraciones de activación (`2026_11_04_000000_activate_videojuegos_category.php` y `2026_11_05_000000_activate_destinos_category.php`). Se permite porque aún no están en `main` ni se han ejecutado en producción. No vale para ninguna otra migración. | F5-06 |
| D7 | **Fusionar F0–F4 de una vez**, con un *runbook* único que absorbe la F1-11. El despliegue automático de Vercel **se pausa** durante la ventana. | F5-13, F5-16 |
| D8 | **Cambios de contrato aprobados** (guía §6). F5-04: el 404 de modelo pasa de `route_not_found` a `not_found`; 429, 405 y 500 con el formato `{"error"}`; `forgot-password` responde siempre 200. F5-06: se quitan la ruta `GET /api/items/my-items` y el campo `images` de las tres peticiones de escritura. | F5-04, F5-06 |
| D9 | **Versionar `Backend/docs/api-contract.md` revisado** (`Backend/.gitignore` pasa a ignorar solo `/docs/api`), retirar `api-reference.md` si está desfasado y **corregir** `.github/workflows/docs.yml`, sin borrarlo. | F5-14 |

Decisiones menores, que se toman después de `main`: la popularidad de IGDB (F5-22), los tests que fijan valores de configuración (F5-23) y las rutas mezcladas en inglés y español (se dejan como están).

---

## F5-01 · Tests de caracterización de la API heredada (QA, BE)

**Depende:** — · **Cierra:** TR-H1 · **Lee:** [../backend/testing.md](../backend/testing.md) §3–§6

**Objetivo:** tener una red de seguridad antes de refactorizar el código heredado. Solo se añaden tests del comportamiento **correcto** actual.

**Hallazgo (TR-H1):** hay **0 tests** de estas rutas (comprobado con `grep` en `Backend/tests/`):
- `Backend/routes/auth.php:15-43`: `forgot-password`, `reset-password`, `verify-email/{id}/{hash}`, `email/verification-notification`, `logout` y `logout-all`. El login solo se prueba de pasada (`ProfileInterestsTest:108`) y `not_banned`, solo en 3 tests de votos y catálogo.
- `Backend/routes/api.php`:
  - `:77` `POST /profile/daily-claim`;
  - `:114-119` `proposals` (alta, `my-proposals`, ver, editar y borrar);
  - `:128-129` `PUT/DELETE /comments/{comment}`;
  - `:153-154` `POST/DELETE /items`;
  - `:156-159` `admin/items` (`update` y `moderate`);
  - `:162-167` `admin/users` (listar, ver, `ban`, `unban` y `sessions/revoke`);
  - `:170-173` `admin/proposals` (listar, `pending` y `review`);
  - `:176-178` `admin/comments` (`hide` y `unhide`).

**Archivos (nuevos, en `Backend/tests/Feature/`):** `Auth/LoginLogoutTest.php`, `Auth/PasswordResetTest.php`, `Auth/EmailVerificationTest.php`, `Admin/AdminUserBanTest.php`, `Admin/AdminItemModerationTest.php`, `Proposals/ProposalFlowTest.php`, `Kudos/DailyClaimTest.php`, `Items/CommentModerationTest.php` e `Items/ItemCrudTest.php`. Si hace falta, estados nuevos en `database/factories/ProposalFactory.php` (`pending()`…), sin cambiar los existentes.

**Pasos:**
1. **Login y logout:** login correcto, credenciales malas (422), cuenta baneada; `logout` revoca el token actual y `logout-all` todos.
2. **Recuperación:** con `Notification::fake()`, un correo **existente** recibe el enlace, y `reset-password` con un token válido cambia la contraseña. El caso del correo inexistente **no** se fija: hoy responde 422 y enumera cuentas (BE-R2), y eso lo corrige F5-04.
3. **Verificación:** `verify-email` con una firma válida marca `email_verified_at` y con un *hash* malo responde 403. `email/verification-notification` envía la notificación.
4. **Baneos:** ban temporal y permanente; el baneado recibe 403 en una ruta `not_banned`; `unban`; `sessions/revoke` revoca los tokens; un usuario que no es admin recibe 403 y un invitado, 401.
5. **Propuestas:** CRUD del dueño; una propuesta ajena da 403; una revisión aceptada crea el ítem y da la recompensa `proposal_accepted` **una sola vez** (repetir la revisión no la duplica); una rechazada no tiene efectos.
6. **Recompensa diaria:** racha, idempotencia en el mismo día (con `travelTo`) y reinicio de la racha tras un día sin reclamar.
7. **Comentarios:** editar el propio; uno ajeno da 403; `DELETE` según lo que decida hoy `ItemCommentPolicy::delete` (`app/Policies/ItemCommentPolicy.php:62`); `hide` y `unhide` como admin cambian el estado. **No** se fija la ausencia de notificación (BE-B2, la corrige F5-03).
8. **Ítems y panel:** `POST/DELETE /items` y `admin/items` (`update`, `moderate`) como admin, y 403 como usuario normal.
9. Cada ruta lleva su caso 401 (invitado) y 403 (rol insuficiente o baneado) cuando aplique.

**Restricciones:**
- No cambia `app/`. Los bugs ya conocidos (BE-B2, BE-R2, BE-R7, BE-R9, BE-R12, BE-R16) no se fijan en un test, porque los corrige su tarea.
- Un bug **nuevo** se anota en **Notas** y solo se arregla aquí si es trivial, con su test.
- `GET /items/my-items` no se prueba: es inalcanzable (BE-R9) y F5-06 la quita.

**Riesgo:** medio (puede destapar bugs).

**Hecho cuando:**
- `sail test` en verde, con los tests nuevos y ningún test existente tocado.
- Un `grep` de cada URI de las rutas listadas arriba en `Backend/tests/` da al menos un resultado por ruta (salvo `my-items`), con su 401 o 403.
- `git diff --stat` no toca nada fuera de `Backend/tests/` y `database/factories/`, salvo los bugs triviales anotados.

**Notas (F5-01):**
- **Archivos nuevos** (`Backend/tests/Feature/`, 85 tests): `Auth/LoginLogoutTest` (10), `Auth/PasswordResetTest` (6), `Auth/EmailVerificationTest` (8), `Admin/AdminUserBanTest` (12), `Admin/AdminItemModerationTest` (8), `Items/ItemCrudTest` (5), `Items/CommentModerationTest` (11), `Proposals/ProposalFlowTest` (17) y `Kudos/DailyClaimTest` (8). No se ha tocado `app/`, ni ningún test existente, ni ninguna factory.
- **Discrepancias con la ficha (R1, se sigue el código):**
  - El login con credenciales malas responde **401 `unauthenticated`** (`AuthenticatedSessionController.php:29-35`), no 422 como decía el paso 1; el 422 solo sale con campos vacíos o mal formados. Los tests fijan las dos cosas.
  - `ProposalFactory` queda sin cambios: `pending` ya es su estado por defecto.
  - Repetir una revisión aceptada por HTTP da **422** (`ReviewProposalRequest.php:57-59`, solo se revisan las `pending`) y no llega a la Action. El test fija ese 422 y que no se duplican ni el ítem ni los kudos; la carrera de dos aceptaciones simultáneas dentro de la Action (BE-R16) solo se puede probar allí, en F5-03.
  - `forgot-password`, `reset-password`, `login` y `verify-email` son rutas `guest` o firmadas: no tienen caso 401. Su 403 es el baneo en `login` y la firma o el *hash* malos en `verify-email`.
  - La recompensa diaria tiene un bonus aleatorio (`random_int`, no se puede sembrar): los tests comprueban que la cuantía sea la base o la base con el multiplicador de la racha efectiva (limitada al tope de 5).
- **Lo que no se fija a propósito:** BE-R1 (código de los 404 de modelo y `invalid-hash`), BE-R2 (correo inexistente en `forgot-password`) y BE-R3 (textos en inglés de los mensajes) → F5-04; BE-B2 (ausencia de aviso o registro al ocultar o borrar), BE-R8 (`reviewer` en `my-proposals`) y BE-R16 (carrera de la revisión) → F5-03; BE-R13 (`can_edit`/`can_delete`) → F5-05; BE-R9 (`my-items`) y BE-R10 (`images` en las altas y ediciones de ítems) → F5-06.
- **Bugs nuevos encontrados:** ninguno. No se ha arreglado nada en `app/`.

---

## F5-02 · Rendimiento de los listados: N+1 y límites (BE)

**Depende:** — · **Cierra:** BE-B1, BE-R5, BE-R6

**Hallazgos:**
- **BE-B1:** `Backend/app/Models/Category.php:65-73`. El *accessor* `itemsCount()` hace `activeItems()->count()` si la categoría no viene con `withCount`, y `CategoryResource.php:33` lo lee en **cada ítem** de los listados (categoría anidada). Medido: `GET /api/home` hace 56 consultas, 36 de ellas `select count(*) from items`. Afecta a `/api/items`, la portada, las listas, los similares, las recomendaciones y el onboarding.
- **BE-R6:** `app/Http/Controllers/Item/ItemCommentController.php:47,51,87,102,119,133` carga `user:id,name`, pero `ItemCommentResource.php:37` lee `user->profile->avatar`: una consulta por comentario y por respuesta.
- **BE-R5:** `app/Http/Controllers/Category/CategoryController.php:86` hace `(int) $request->query('per_page', 10)` sin validar en una ruta pública: con `per_page=100000` o `-1` devuelve la categoría entera.

**Pasos:**
1. El *accessor* (o el Resource) solo lee el valor cargado: `$this->attributes['items_count'] ?? null`, sin consultas implícitas. La clave `items_count` se mantiene en `CategoryResource` (R7). `index` y `show` de categorías siguen con `withItemCount()` y `loadCount('items')` (`CategoryController.php:37,55`), y `HomeFeedService.php:70` usa `withItemCount()`. En el frontend solo la lee `components/category/CategoryCard.jsx:30`, que es código muerto.
2. Revisa los demás usos (`grep -rn "itemsCount\|items_count" Backend/app`). `CategoryController.php:70` (el mensaje del 409) leería `null`: si el cambio lo rompe, corrígelo aquí con una cuenta explícita y anótalo (es BE-C5, previsto en F5-04).
3. Comentarios: carga `user.profile:id,user_id,avatar` en los seis puntos.
4. `app/Http/Requests/Category/ListCategoryRankingRequest.php` (nuevo): `per_page` `integer|min:1|max:100`, por defecto 10. El controlador lo usa en lugar de `$request->query`.
5. `Model::preventLazyLoading(! app()->isProduction())` en `AppServiceProvider::boot()`. Arregla lo que destape la suite con la carga mínima y anótalo. Si salta en `my-proposals` (`ProposalController.php:74`, `fresh()`), quita el `fresh()` aquí y anótalo (BE-R8, previsto en F5-03).

**Riesgo:** bajo.

**Hecho cuando:**
- Hay tests de consultas con `DB::enableQueryLog()` en `/api/home`, `/api/items` y `/api/items/{id}/comments`: el número de consultas **no crece** con el número de ítems o comentarios (p. ej., 3 frente a 12). **Fallan antes del cambio.**
- `GET /api/categories/{slug}/ranking` responde 422 con `per_page` igual a `-1`, `0`, `101` y `abc`, y 200 con `100`.
- `sail test` en verde con `preventLazyLoading` activo.

**Notas (F5-02):**
- **Archivos tocados** (`Backend/`): `app/Models/Category.php` (el *accessor* `itemsCount()` solo lee `items_count` y da `null` si no viene; nuevo `loadItemCount()` con el mismo recuento de activos que `withItemCount()`), `app/Http/Controllers/Category/CategoryController.php`, `app/Http/Requests/Category/ListCategoryRankingRequest.php` (nuevo), `app/Http/Controllers/Item/ItemCommentController.php` (`user.profile:id,user_id,avatar` en los seis puntos), `app/Http/Controllers/Proposal/ProposalController.php` (sin `fresh()` en `my-proposals`) y `app/Providers/AppServiceProvider.php` (`Model::preventLazyLoading(! $this->app->isProduction())`).
- **Tests nuevos (15):** `Performance/ListingQueryCountTest` (3), `Performance/CommentQueryCountTest` (2), `Performance/LazyLoadingTest` (2), `Categories/CategoryItemsCountTest` (4) y 4 más al final de `Ranking/CategoryRankingTest`. Antes del cambio fallaban 8 (las tres mediciones de consultas, los dos de `LazyLoadingTest`, la clave `items_count: null`, el 422 del ranking y el texto del 409). Suite completa: 868 tests en verde.
- **Consultas medidas** (con la caché vacía), pocos frente a muchos elementos: `GET /api/home` 16 (2 novedades) → 32 (10) antes, 12 → 12 después; `GET /api/items` 6 (3 ítems) → 15 (12) antes, 3 → 3 después; `GET /api/items/{id}/comments` 10 (2 hilos) → 22 (8 hilos) antes, 8 → 8 después.
- **R7:** la categoría anidada en los ítems devuelve `items_count: null` (la clave se mantiene; solo la leía `CategoryCard.jsx`, que es código muerto). `store`, `update` y `ranking` siguen dando el número real con `loadItemCount()`.
- **409 de `destroy`:** ahora cuenta todos los ítems con una consulta explícita; antes el texto contaba solo los activos y con un ítem inactivo decía "tiene 0 ítems" (parte de BE-C5; F5-04 puede revisarlo).
- **`my-proposals` sin `fresh()`:** la respuesta añade `category` y `reviewer`, que el Resource solo pone si la relación está cargada (parte de BE-R8; F5-03 ya no tiene que quitarlo).
- **Discrepancia sin tocar (R1/R6):** `show` cuenta con `loadCount('items')` todos los ítems, mientras que `index` cuenta solo los activos.
- **Violaciones de *lazy loading* destapadas por la suite:** una sola, en un test: `tests/Feature/Items/ItemCatalogFieldsTest.php:85` (`test_sources_devuelve_las_fuentes_del_item`) leía `$sources->first()->item` sin cargarla. Se cambia `$item->fresh()->sources` por `$item->fresh('sources.item')->sources`; la aserción no cambia. Ninguna más en `app/`.

---

## F5-03 · Moderación coherente con la DSA y propuestas (BE, LEGAL)

**Depende:** F5-01 · **Cierra:** BE-B2, BE-R16, BE-R8 · **Lee:** [../legal/cumplimiento.md](../legal/cumplimiento.md) §3 (puntos 3 y 5)

**Hallazgos:**
- **BE-B2:** `Backend/app/Http/Controllers/Item/ItemCommentController.php:105-136`. `hide`, `unhide` y `destroy` (los usa el panel: `Frontend/src/components/comments/CommentBox.jsx:70` y `hooks/admin/useAdminMutations.js:35`) no envían `ContentRemovedNotification` ni registran en `ModerationAuditLogger`. Solo lo hace `ResolveReportAction` (`app/Actions/ResolveReportAction.php:131-140`). Contradice cumplimiento §3: exposición de motivos (punto 3) y registro (punto 5). `ItemController::destroy` (`ItemController.php:96-101`) tampoco audita.
- **BE-R16:**
  - `app/Actions/ReviewProposalAction.php:39` bloquea la propuesta, pero no vuelve a comprobar que siga `pending`: dos aceptaciones simultáneas crean dos ítems.
  - `:90` mueve ficheros **dentro** de la transacción.
  - `ResolveReportAction.php:111` borra el avatar dentro de la transacción, al contrario que `DeleteAccountAction.php:100`, que lo hace fuera a propósito.
- **BE-R8:**
  - `app/Http/Controllers/Proposal/ProposalController.php:74`: `$proposals->fresh()` vuelve a consultar sin `with`, así que hay *lazy loading* de `category` en `ProposalListResource.php:41` y se pierde `reviewer`.
  - `:55-60`: un `catch (\Throwable)` vacío devuelve 201 aunque fallen las imágenes.
  - `:24-26`: constructor vacío.

**Pasos:**
1. `app/Actions/ModerateCommentAction.php` (nueva): ocultar, restaurar y borrar como admin, en una transacción corta y con el patrón de `ResolveReportAction`:
   - **ocultar y borrar** notifican al autor con `ContentRemovedNotification` (salvo que el admin sea el autor) y registran en `ModerationAuditLogger`;
   - **restaurar** solo se registra.
   
   Si hace falta un método nuevo en el *logger* (hoy tiene `logProposalReview`, `logItemModeration`, `logUserBanChange` y `logReportResolution`), se añade con el mismo formato. No se escriben textos legales nuevos: se reutilizan los de la notificación (guía §6).
2. `ItemCommentController::hide`, `unhide` y `destroy` (este último cuando borra un admin) delegan en la Action. Cuando el autor borra su propio comentario, no hay aviso.
3. `ResolveReportAction` reutiliza la Action para los comentarios, sin cambiar su comportamiento observable.
4. `ItemController::destroy` registra con `logItemModeration`.
5. `ReviewProposalAction`: después del `lockForUpdate`, si el estado no es `pending`, responde 409 (código `conflict`, formato `{"error"}`). El movimiento de ficheros va a `DB::afterCommit()`, y lo mismo el borrado del avatar en `ResolveReportAction`.
6. `ProposalController`:
   - sin `fresh()` en `my-proposals` (conserva el `with`, incluido `reviewer`);
   - en `store`, `report($e)` y `meta.images_failed: true` cuando fallan las imágenes (solo se añade un campo, R7);
   - quita el constructor vacío.

**Riesgo:** bajo-medio (moderación).

**Hecho cuando:**
- Estos tests **fallan antes** del cambio:
  - el autor recibe `ContentRemovedNotification` al ocultar desde `admin/comments/{id}/hide` y al borrar como admin;
  - hay registro de moderación (espía o *mock* de `ModerationAuditLogger`) al ocultar, restaurar y borrar, y al borrar un ítem;
  - revisar una propuesta que ya no está `pending` (la Action, llamada después de cambiar el estado) da 409 y no crea un segundo ítem;
  - `my-proposals` incluye `reviewer` sin *lazy loading* (con `preventLazyLoading` activo).
- `store` con el job de imágenes fallando responde 201 con `meta.images_failed`.
- Los tests de F3-04 (`tests/Feature/Reports/`) siguen en verde y `sail test` también.

**Notas (F5-03):**
- **Archivos tocados** (`Backend/`): `app/Actions/ModerateCommentAction.php` (nueva; `execute()` en transacción con estado, registro y aviso, y `apply()` solo con el cambio de estado), `app/Services/ModerationAuditLogger.php` (`logCommentModeration`), `app/Http/Controllers/Item/ItemCommentController.php` (`hide`, `unhide` y `destroy` delegan en la Action), `app/Actions/ResolveReportAction.php`, `app/Http/Controllers/Item/ItemController.php` (`destroy` registra `admin_delete_item`), `app/Actions/ReviewProposalAction.php` y `app/Http/Controllers/Proposal/ProposalController.php`.
- **Tests nuevos (17):** `Items/CommentModerationNoticeTest` (10), `Admin/ItemDeletionAuditTest` (1), `Reports/ResolveReportAfterCommitTest` (1), `Proposals/ProposalReviewConcurrencyTest` (3) y `Proposals/ProposalStoreImagesTest` (2). Antes del cambio fallaban 12 (los 3 de aviso al autor: ocultar, ocultar sin motivo y borrar; los 3 de registro de comentarios; el del logger, que no tenía el método; el del ítem; el del avatar tras el commit; el 409; los ficheros tras el commit; y `images_failed`). Suite completa: 885 tests en verde.
- **Discrepancia (R1):** `my-proposals` ya no usa `fresh()` y conserva `reviewer` desde la F5-02, y `LazyLoadingTest::test_mis_propuestas_traen_la_categoria_y_el_revisor_sin_carga_perezosa` ya lo cubre en verde, así que no hay test nuevo que falle antes.
- **Rama del autor en `destroy`:** hoy es inalcanzable, porque `ItemCommentPolicy::delete` solo deja borrar al admin (lo fija `test_el_autor_no_puede_borrar_su_comentario`). Se deja por si F5-05 cambia la policy.
- **Motivo por defecto:** ocultar sin motivo o borrar (que no lo pide) avisa con `Report::REASON_LABELS['otro']` ("Otro motivo"), para no escribir textos legales nuevos y no dejar "Motivo: ." en el aviso. Pendiente de validar por el humano.
- **`ResolveReportAction`** solo reutiliza `ModerateCommentAction::apply()`: el mock estricto de `AdminReportTest::test_registra_la_decision_en_el_log_de_moderacion` solo admite `logReportResolution`. Sigue avisando al autor aunque sea el propio admin (sin cambios).
- **Ficheros tras el commit:** un fallo al mover una imagen de la propuesta aceptada se reporta con `report()` y ya no deshace la aceptación; el ítem puede apuntar a una imagen que no se movió (decisión a validar).
- **`meta.images_failed`:** solo aparece con `true`, y solo cuando falla el job entero (p. ej., al resolver sus dependencias). Los fallos de una imagen concreta los sigue absorbiendo el job con `Log::warning`.
- **Comentarios desfasados sin tocar (R8):** `CommentModerationTest.php:12-15` y `ProposalFlowTest.php:204-205` siguen aludiendo a esta tarea.

---

## F5-04 · Contrato de errores y endpoints de cuenta (BE)

**Depende:** F5-01, F5-00 (D8) · **Cierra:** BE-R1, BE-R2, BE-R3, BE-R17, BE-C5, BE-C7

**Hallazgos:**
- **BE-R1:**
  - En `Backend/bootstrap/app.php:57-66` y `:107-129`, los *handlers* de `ModelNotFoundException` y `AuthorizationException` son código muerto: `Handler::render()` llama a `prepareException()` antes de los *callbacks* (`vendor/laravel/framework/.../Handler.php:616-618,668-672`). Por eso todo 404 de modelo responde `route_not_found` "La ruta solicitada no existe.", aunque `docs/backend/arquitectura.md:22` promete `not_found`.
  - Los 429 (`app/Http/Requests/Auth/LoginRequest.php:68` y `throttle:6,1` en `routes/auth.php:33,37`), los 405 y los 500 salen como `{"message": …}`.
  - Hay códigos fuera del catálogo: `CONFLICT_CATEGORY_HAS_ITEMS` (`app/Http/Controllers/Category/CategoryController.php:69`) e `invalid-hash` (`app/Http/Controllers/Auth/VerifyEmailController.php:26`).
- **BE-R2:**
  - `app/Http/Controllers/Auth/PasswordResetLinkController.php:31-35` responde 422 "We can't find a user…" con un correo inexistente y 200 con uno existente: enumera cuentas.
  - `app/Providers/AppServiceProvider.php:55` mete el correo sin codificar en la URL (`?email={...}`), así que `a+b@x.com` llega como `a b@x.com` (`Frontend/src/pages/auth/ResetPasswordPage.jsx:18`).
  - `register` y `forgot-password` no tienen límite.
- **BE-R3:** `config/app.php:95` usa `APP_LOCALE=es`, pero no existe `Backend/lang/`. Salen en inglés `__('auth.failed')` (`LoginRequest.php:49`), `__($status)` de los dos controladores de contraseña, los mensajes de validación por defecto y los correos de `app/Notifications/Auth/QueuedVerifyEmail.php` y `QueuedResetPassword.php`. También `app/Http/Controllers/User/DailyRewardController.php:37,52` (mensajes escritos a mano).
- **BE-R17:** los tokens caducan en un día (`config/sanctum.php:50`), pero `sanctum:prune-expired` no está programado en `routes/console.php`.
- **BE-C5:** el mensaje del 409 (`CategoryController.php:70`) usa `itemsCount` (solo los activos), mientras que la condición cuenta todos: con solo inactivos dice "tiene 0 ítems".
- **BE-C7:** `app/Http/Requests/Users/UpdateProfileRequest.php:45,77` exige 13 años; el registro y la documentación legal, 14.

**Pasos:**
1. **Handlers de `bootstrap/app.php`:**
   - En el de `NotFoundHttpException`, mira `$e->getPrevious()`: si es `ModelNotFoundException`, responde `not_found` con un mensaje por modelo ("El ítem no existe."…); si no, sigue con `route_not_found`.
   - 429 → `too_many_requests`, conservando la cabecera `Retry-After`.
   - 405 → `method_not_allowed`.
   - 500 → `server_error`, sin detalles fuera de `local` y `testing`.
   - Quita los dos *handlers* muertos o haz que sean alcanzables, y anota en **Notas** cuál de las dos cosas.
2. **Códigos normalizados:** `CONFLICT_CATEGORY_HAS_ITEMS` → `conflict` (o `category_has_items` en minúsculas, igual que el resto del catálogo de códigos) e `invalid-hash` → `invalid_hash`. El frontend no lee `error.code` en ningún sitio (comprobado), así que es inocuo para la SPA.
3. **`forgot-password`:** responde siempre 200 con el mismo mensaje, salvo los errores de validación. El correo va codificado en la URL (`http_build_query` o `rawurlencode`).
4. **Limitador `auth`:** un limitador con nombre `auth` (por IP, con la respuesta en el formato de la API, como `AppServiceProvider::tooManyRequests`) en `register` y `forgot-password`.
5. **Español:**
   - `lang/es/{auth,passwords,validation}.php` con al menos las claves que usa el proyecto;
   - `toMail()` propio en español en `QueuedVerifyEmail` y `QueuedResetPassword`;
   - los dos mensajes de `DailyRewardController`.
6. **Purga de tokens:** `Schedule::command('sanctum:prune-expired --hours=24')->daily()` en `routes/console.php`, en una hora libre (fuera de 03:00–05:30 UTC y de las copias de 03:30 y 03:45). Así pasan a ser **7** tareas programadas: anótalo para F5-13.
7. **Mensaje del 409:** que cuente todos los ítems (BE-C5), si no se arregló ya en F5-02.
8. **Edad:** `before:-14 years` y su mensaje en `UpdateProfileRequest` (BE-C7).
9. **Documentación:** actualiza `docs/backend/arquitectura.md` §1 (formato y códigos de error).

**Restricciones:**
- Es un cambio de contrato aprobado en D8.
- Los tests que esperan `route_not_found` se **actualizan, no se borran** (R8). Están en `tests/Feature/Users/PublicProfileTest.php:73,78,83,107-108`, `Categories/CategoryVisibilityTest.php:13,63,78,88` y `Notifications/NotificationApiTest.php:190`. Antes de tocar cada uno, comprueba si es un 404 de modelo (pasa a `not_found`) o de ruta o de `abort(404)` (se queda en `route_not_found`).

**Riesgo:** medio.

**Hecho cuando:**
- Estos tests **fallan antes** del cambio:
  - formato `{"error": {"code", "message"}}` en un 404 de modelo (`not_found`), un 429 del login, un 405 y un 500 simulado (sin traza fuera de `local` y `testing`);
  - `forgot-password` responde igual (200, mismo cuerpo) con un correo existente y con uno inexistente;
  - la URL del correo de restablecimiento lleva `a%2Bb%40x.com` para `a+b@x.com`;
  - el limitador `auth` responde 429 en el formato de la API;
  - el mensaje de `auth.failed` sale en español;
  - el perfil rechaza una fecha de nacimiento de 13 años.
- `sail artisan schedule:list` muestra 7 tareas.
- `sail test` en verde.

**Notas (F5-04):**
- **Archivos tocados** (`Backend/`): `bootstrap/app.php`, `app/Http/Requests/Auth/LoginRequest.php`, `app/Http/Controllers/Category/CategoryController.php`, `app/Http/Controllers/Auth/{VerifyEmailController,PasswordResetLinkController}.php`, `app/Http/Controllers/User/DailyRewardController.php`, `app/Http/Requests/Users/UpdateProfileRequest.php`, `app/Providers/AppServiceProvider.php`, `app/Notifications/Auth/{QueuedResetPassword,QueuedVerifyEmail}.php`, `config/kudos.php`, `routes/auth.php`, `routes/console.php` y `lang/es/{auth,passwords,validation}.php` + `lang/es.json` (nuevos).
- **Tests nuevos (24):** `Errors/ErrorResponseFormatTest` (8), `Auth/AuthRateLimitTest` (3), `Auth/SpanishMessagesTest` (4), `Auth/AuthNotificationMailTest` (3), `Auth/TokenPruneScheduleTest` (1), `Users/ProfileBirthdateTest` (2), más 2 en `PasswordResetTest` y 1 en `DailyClaimTest`. Antes del cambio fallaban 32 (los nuevos salvo `test_una_ruta_inexistente_sigue_respondiendo_route_not_found` y `test_el_perfil_acepta_una_fecha_de_nacimiento_de_14_anos`, más 10 tests con aserciones actualizadas: `PublicProfileTest` (2), `CategoryVisibilityTest` (3), `NotificationApiTest` (2), `ItemCrudTest`, `EmailVerificationTest` y `CategoryItemsCountTest`; 22 + 10). Suite completa: 909 tests en verde.
- **Handlers muertos:** se **quitan** los dos. El de `AuthorizationException` ya lo cubre `AccessDeniedHttpException` (el mismo cuerpo, `Handler::prepareException()` la convierte antes); el de `ModelNotFoundException` pasa al de `NotFoundHttpException` y se reconoce por `getPrevious()`, con más modelos en el mapa de mensajes (`ItemComment`, `ListItem`, `Proposal`, `Report`, `UserList`).
- **BE-C5** ya estaba resuelto en F5-02 (`destroy` cuenta todos los ítems): aquí solo cambia el código del 409 a `conflict`.
- **`auth.failed`** no llega a ninguna respuesta (el login responde 401 "Credenciales inválidas."), así que su test comprueba la traducción y no una respuesta HTTP.
- **Correos:** se sobrescribe `buildMailMessage()` y no `toMail()` (desviación menor respecto a la ficha), para no duplicar la lógica de la URL ni la de `toMailUsing()` de los padres. El *layout* del correo (saludo, despedida y *subcopy*) se traduce con `lang/es.json`.
- **`forgot-password`** también tapaba el estado `throttled` (segunda petición en menos de 60 s daba 422 y delataba la cuenta): ahora responde siempre 200 con el mismo cuerpo; `data.status` se mantiene con un valor fijo. `passwords.user` y `passwords.token` llevan el mismo texto para que `reset-password` tampoco enumere cuentas.
- **`LoginRequest`** añade `Retry-After` a su 429.
- **Limitador `auth`:** por IP y compartido entre `register` y `forgot-password` (6 por minuto, `kudos.auth.per_minute`, no es una variable de entorno).
- **7 tareas programadas** (la purga de tokens, a las 02:30 UTC), para F5-13: `docs/infra/produccion.md:103` dice "cinco" y lo rehace F5-13.
- **Fuera de alcance:** los `HttpException` con estados distintos de 404/403/405/409/422/429/500 (p. ej. 419 o 503) siguen con el formato por defecto.
- **Locale:** `config/app.php` sigue con `'en'` por defecto; el `es` sale de `APP_LOCALE` en los dos `.env.*.example`.
- **Edad mínima:** `UpdateProfileRequest` pasa a 14 años, como el registro.
- **Textos nuevos pendientes de validar por el humano:** los dos correos de cuenta, `lang/es/*` y `lang/es.json`, los mensajes de 404 por modelo, 405, 429 y 500 y los de la recompensa diaria.
- **Salida de `sail artisan schedule:list`:**
  ```
  0  3 * * *  php artisan items:recalculate-stats
  30 3 * * 1  php artisan items:recalculate-quality
  0  4 * * *  php artisan catalog:fetch-new --all
  0  5 * * *  php artisan catalog:refresh
  30 5 * * 0  php artisan catalog:purge-stale
  0  6 * * *  php artisan wishlist:notify-releases
  30 2 * * *  php artisan sanctum:prune-expired --hours=24
  ```

---

## F5-05 · Visibilidad y autorización coherentes (BE)

**Depende:** F5-01 · **Cierra:** BE-R4, BE-R7, BE-R12, BE-R13, BE-R14, BE-R15

**Hallazgos:**
- **BE-R4:** "activo, sin borrar y de categoría activa" se reescribe con `whereHas('category', fn … is_active)` en ~12 sitios:
  - `app/Services/HomeFeedService.php:146,163`, `RecommendationService.php:40` y `PublicProfileService.php:43,93`;
  - `app/Models/UserList.php:139` y `app/Services/UsageMetricsService.php:126`;
  - el comando y el job de la *wishlist*…

  `ItemController::index` (`app/Http/Controllers/Item/ItemController.php:33-39`) solo filtra `active()`: `/api/items` devuelve ítems de categorías desactivadas. `ItemPolicy::view` (`app/Policies/ItemPolicy.php:33`) tampoco la aplica.
- **BE-R7:** `app/Http/Requests/Items/ListItemCommentsRequest.php:25` usa `Gate::allows()` con la *guard* por defecto (`web`): en `GET /items/{id}/comments` el admin es anónimo y recibe 403 en un ítem inactivo. Conviven otras tres formas de resolver el usuario opcional: `$request->user('sanctum')`, `Auth::guard('sanctum')->user()` (`app/Http/Controllers/User/UserRankingController.php:16`) y `resolveViewer()`, duplicado en `ItemListResource` e `ItemDetailResource`.
- **BE-R12:** `app/Services/ItemStatsService.php:25` hace `Item::lockForUpdate()->findOrFail()`, que excluye los borrados: borrar o cambiar un voto de un ítem borrado da 404 y deshace la operación.
- **BE-R13:** `app/Http/Resources/ItemCommentResource.php:40` (`can_delete` es `true` para el autor, pero `ItemCommentPolicy::delete`, `:62`, solo deja al admin) e `ItemListResource.php:57` (`can_edit` para el creador, pero `ItemPolicy::update` solo deja al admin).
- **BE-R14:** `app/Http/Resources/MinimalProfileResource.php:19` calcula la posición con `count(total_kudos > los míos) + 1`, sin desempate y con una consulta dentro del Resource. El ranking usa `User::getKudosRank()` (`app/Models/User.php:265`).
- **BE-R15:** `Requests/Admin/{BanUser,UnbanUser,ShowAdminUser,ListAdminUsers,RevokeUserTokens,ListAdminReports,ResolveReport}Request.php` usan `hasRole('admin')`. No existen `UserPolicy` ni `ReportPolicy`, y la prohibición de que un admin borre su cuenta está en `app/Http/Controllers/User/ProfileController.php:120`.

**Pasos:**
1. `Category::scopeActive()` e `Item::scopeVisible()` (activo + categoría activa; los borrados ya quedan fuera por `SoftDeletes`). Úsalos en todos los sitios de BE-R4 (`grep -rn "whereHas('category'" Backend/app`) y en `ItemController::index`.
2. Ficha de un ítem de categoría inactiva: **404 para invitados y usuarios, visible para el admin**, igual que la categoría (`CategoryVisibilityTest`). Hazlo en `ItemPolicy::view` y anótalo en **Notas**.
3. Middleware `auth.optional` (alias en `bootstrap/app.php`) que haga `Auth::shouldUse('sanctum')` en las rutas públicas de `routes/api.php`. Quita las otras variantes (`resolveViewer()`, `Auth::guard('sanctum')`, `user('sanctum')` en esas rutas).
4. `withTrashed()` en `ItemStatsService::recalculate()`.
5. `can_delete` y `can_edit` con `$user->can('delete', $comment)` y `$user->can('update', $item)`. El campo no cambia de forma (R7): solo corrige su valor.
6. `MinimalProfileResource`: la posición se calcula en el controlador con `getKudosRank()` y se pasa al Resource.
7. `app/Policies/UserPolicy.php` (`viewAny`, `view`, `ban`, `unban`, `revokeTokens`, `deleteOwnAccount`) y `ReportPolicy.php` (`viewAny`, `resolve`). Los siete FormRequests usan `$this->user()->can(...)`, y la regla del controlador de perfil pasa a la policy.

**Restricciones:** el contrato JSON queda intacto (R7). No se desactiva ninguna comprobación (R8).

**Riesgo:** medio (muchos archivos).

**Hecho cuando:**
- Estos tests **fallan antes** del cambio:
  - un ítem de una categoría inactiva no sale en `/api/items` (ni en búsqueda ni en listados);
  - su ficha da 404 a un invitado y 200 al admin;
  - un admin con token lista los comentarios de un ítem inactivo (200);
  - borrar el voto de un ítem borrado funciona y el voto desaparece;
  - `can_delete` es `false` para el autor que no es admin (si la policy lo dice);
  - la posición de la cabecera coincide con la del ranking cuando hay empates.
- Hay tests de 403 por policy en `admin/users` y `admin/reports`.
- `sail test` en verde.

**Notas (F5-05):**
- **Archivos tocados** (`Backend/`):
  - Modelos y consultas: `app/Models/{Category,Item,UserList}.php`, `app/Services/{HomeFeed,Recommendation,PublicProfile,UsageMetrics,OnboardingItems,ItemStats}Service.php`, `app/Console/Commands/NotifyWishlistReleasesCommand.php` y `app/Jobs/NotifyWishlistReleasesJob.php`.
  - Autorización: `app/Policies/{ItemPolicy,UserPolicy,ReportPolicy}.php`, `app/Providers/AppServiceProvider.php` y los siete FormRequests de `app/Http/Requests/Admin/` (más `Items/ShowItemRequest.php`).
  - Sesión opcional: `app/Http/Middleware/AuthenticateOptionally.php` (nuevo), `bootstrap/app.php` y `routes/api.php`.
  - Controladores: `Category/CategoryController`, `Item/{ItemController,ItemCommentController}`, `Home/HomeController`, `Lists/ListController` y `User/{PublicProfileController,UserRankingController,ProfileController}`.
  - Resources: `ItemListResource`, `ItemDetailResource`, `ItemCommentResource`, `UserListResource` y `MinimalProfileResource`.
- **Tests nuevos (26):** `Items/ItemVisibilityTest` (7), `Auth/OptionalAuthTest` (5), `Items/PermissionFlagsTest` (5), `Votes/DeletedItemVoteTest` (1), `Users/MinimalProfileRankTest` (2) y `Admin/AdminPolicyTest` (6). Antes del cambio fallaban 15: 14 de los nuevos (5 de `ItemVisibilityTest`, 3 de `PermissionFlagsTest`, 3 de `AdminPolicyTest`, y uno de `OptionalAuthTest`, `DeletedItemVoteTest` y `MinimalProfileRankTest`) y el actualizado `SimilarItemsTest`. El de la posición fallaba antes por un error 500 del ranking con sesión (ver «Latente») y no por el «da 1» previsto. Suite completa: 935 tests en verde (909 + 26).
- **404 de la ficha:** lo da `ItemPolicy::view` con `Response::denyAsNotFound('El ítem no existe.')`, y `ShowItemRequest::authorize()` devuelve `Gate::inspect()` para conservar el estado. Como `Handler::prepareException()` lo convierte en un `HttpException(404)` genérico, `bootstrap/app.php` tiene una rama nueva 404 → `not_found` en el *handler* de `HttpExceptionInterface`; el cuerpo es idéntico al de un ítem inexistente. Los similares siguen a la ficha.
- **Ítem inactivo de una categoría activa:** sigue dando 403 al público, como hasta ahora. **Un ítem sin categoría** (`category_id` es nullable) se trata como no visible.
- **`deleteOwnAccount`:** la regla está en `UserPolicy`, pero se comprueba en `ProfileController::destroy` y no en `DeleteAccountRequest::authorize()`, para conservar el mensaje propio (el *handler* de 403 lo cambiaría por el genérico) y el orden actual (primero la contraseña, luego el 403).
- **Autobaneo y autorrevocación:** se quedan como 422 de validación (`BanUserRequest`, `RevokeUserTokensRequest`); pasarlos a la policy los convertiría en 403.
- **Ampliaciones (R1):** `ItemDetailResource` tenía el mismo `can_edit` erróneo que `ItemListResource` y se corrige igual; `can_edit` de un comentario oculto de su autor decía `true` aunque la policy lo deniega, y ahora sale de la policy.
- **Discrepancias con la ficha:**
  - `PublicProfileService.php:43` no usa `whereHas`, sino un `join` con `categories` (necesita `sort_order` y `name` para el `ROW_NUMBER`), y se queda como está.
  - Los sitios de `whereHas` de visibilidad eran 8, no ~12; las demás consultas `Category::…where('is_active', true)` pasan a `Category::active()`.
  - `ListItemCommentsRequest` no se toca: su `Gate::allows()` ya resuelve el usuario de `sanctum` gracias al *middleware*.
- **Tests actualizados (R8):** `SimilarItemsTest::test_un_item_de_una_categoria_inactiva_no_tiene_similares` ahora espera 404 para el invitado y `[]` para el admin; `ItemSearchTest::test_la_busqueda_global_carga_la_categoria_con_una_sola_consulta` filtra las consultas de `items`, porque el `exists` de `Item::scopeVisible()` también contiene `from "categories"`.
- **Latente (corregido de paso):** `GET /api/users/ranking` con sesión daba 500 con `preventLazyLoading` cuando había varios usuarios, porque la página del propio usuario no cargaba `profile`; `UserRankingController` la carga ahora con la misma consulta que la página Top.
- **Pendiente (no es de esta tarea):** los comentarios (`ItemCommentPolicy::viewAny`) y los votos (`VotePolicy::create`) de un ítem de una categoría inactiva siguen sin mirar la categoría.

---

## F5-06 · Código muerto y contratos heredados del backend (BE, INT)

**Depende:** F5-01, F5-00 (D6, D8) · **Cierra:** BE-R9, BE-R10, BE-C3; CAT-C-4, CAT-C-9, CAT-C-10, CAT-R-g

**Hallazgos:**
- **BE-R9 (código muerto o inalcanzable):**
  - `GET /api/items/my-items` (`Backend/routes/api.php:124`) queda tapada por `GET /items/{item}` (`:40`, sin `whereUuid`) y responde 404.
  - `ItemController::myItems` (`ItemController.php:103-`) y `ItemController::update` (`:89-94`) no tienen ruta útil; `app/Http/Requests/Admin/UpdateItemRequest.php` solo lo usa `update`.
  - `Category::loadAcceptedItemsWithDetails()` (`app/Models/Category.php:81`) carga la relación inexistente `fieldDefinitions`.
  - `app/Actions/EmitVoteAction.php:49-60`: el `catch (QueryException)` de "condición de carrera" ya no puede ocurrir (el bloqueo previo serializa) y en PostgreSQL tampoco funcionaría.
  - `app/Http/Middleware/CheckMinimumKudos.php`; `Item::scopeInactive`; `Proposal::scopeRejected/ChangesRequested`; `Item::kudosTransactions` y `Vote::kudosTransactions`; `UserList::coverItem`; `ListItem::userList`; `ItemComment::hiddenByUser`.
  - El comando `inspire` (`routes/console.php:8`) y el canal de log `kudos` (`config/logging.php:137`).
- **BE-R10:** `app/Http/Requests/Items/StoreItemRequest.php`, `Admin/AdminUpdateItemRequest.php` y `Proposals/UpdateProposalRequest.php` aceptan `images.*.{path,disk,alt,order}` y lo guardan tal cual, pero los Resources leen `variants.thumb/banner`. Un `PUT /admin/items/{id}` con `images` sustituye las imágenes reales del catálogo por entradas vacías.
- **BE-C3:** comentarios residuales en `app/Http/Controllers/Admin/AdminItemController.php:15,34,39` ("<-- Inyectamos el logger", "estaba en el repo"), `AdminUserController.php:67` ("movida desde AdminService"), `ProfileController.php:22` ("Display a listing of the resource.") y el *docblock* de `User.php:5-11`, que va antes de los `use`.
- **CAT-C-4:** constantes muertas en `app/Catalog/Providers/WikidataPlaceProvider.php:42-50` (`SOVEREIGN_STATE`, `HISTORICAL_COUNTRY`, `CITY`, `MUNICIPALITY` y `SPANISH_PROVINCE`) y `MAX_BYTES` en `app/Jobs/ProcessUserAvatarJob.php:25` y `ProcessProposalImagesJob.php:27`.
- **CAT-C-10:** `ProcessUserAvatarJob` (borrado del temporal en `:65`) y `ProcessProposalImagesJob::processItem()` (`:88-106`, borrado en `:104`) no borran el temporal si el procesado lanza una excepción. No tienen `finally`, a diferencia de `app/Jobs/Catalog/DownloadItemImagesJob.php:87-91`.
- **CAT-C-9:**
  - la ayuda de `catalog:import` solo cita `movie:603, tv:1399` (`app/Console/Commands/Catalog/ImportOneCommand.php:18`);
  - el mensaje de `catalog:refresh` (`RefreshCommand.php:84`) muestra el umbral global aunque se apliquen los de cada categoría.
- **CAT-R-g:** las migraciones `2026_11_04_000000_activate_videojuegos_category.php:16` y `2026_11_05_000000_activate_destinos_category.php:16` leen `IgdbGameProvider::ATTRIBUTE_SCHEMA` y `WikidataPlaceProvider::ATTRIBUTE_SCHEMA`. Si la constante cambia, `migrate:fresh` aplica otro esquema, y si la clase se renombra, se rompe.

**Pasos:**
1. **Ruta `my-items`:** quita la ruta y `ItemController::myItems` (D8). El *hook* `useMyItems` del frontend lo borra F5-12.
2. **Resto de BE-R9:** quita `ItemController::update` con `UpdateItemRequest`, `loadAcceptedItemsWithDetails`, el `catch` muerto de `EmitVoteAction` (el `Vote::create` se queda), `CheckMinimumKudos` (y su alias, si lo tiene), los *scopes* y relaciones sin uso, `inspire` y el canal `kudos`. Antes de borrar cada cosa, comprueba con `grep -rn` en `Backend/` y `Frontend/src` que no tiene referencias.
3. **`images`:** quítalo de las reglas y los mensajes de las tres peticiones (D8). Las imágenes solo entran por el *pipeline* de propuestas, avatar y catálogo.
4. **Comentarios residuales (BE-C3):** solo en esas líneas, sin reformatear (R6).
5. **Constantes muertas (CAT-C-4).**
6. **Temporales:** `try/finally` que borra el temporal en los dos jobs heredados (CAT-C-10).
7. **Textos (CAT-C-9):** la ayuda de `catalog:import` con ejemplos de IGDB y de QID, y el mensaje de `catalog:refresh` con el umbral real de cada categoría.
8. **Migraciones (D6):** escribe el JSON literal del esquema actual en las dos migraciones (copiado del valor de la constante en `bdb7adc`) y quita los `use` de los proveedores. Es la **única** edición de migraciones existentes permitida (excepción a R5, F5-00).
9. **Documentación:** actualiza las trampas 5 y 6 de `docs/backend/arquitectura.md` §3 (pasan a "(resuelta, F5-06)").

**Riesgo:** bajo (lo que se borra no se usa). El punto 3 cambia lo que admite el panel: el frontend no envía `images` en esas peticiones (compruébalo con `grep -rn "images" Frontend/src/hooks`).

**Hecho cuando:**
- `sail artisan route:list` no muestra `my-items`, y un `grep` de cada símbolo borrado no da resultados.
- Un test de F5-01 o uno nuevo comprueba que `PUT /admin/items/{id}` con `images` **no** cambia las imágenes (falla antes).
- Hay un test de que el temporal se borra cuando el procesado lanza una excepción (falla antes).
- Contra `testing`: `migrate:fresh`, `migrate:rollback --step=2` y `migrate` funcionan.
- `ActivateVideojuegosCategoryMigrationTest` y `ActivateDestinosCategoryMigrationTest` siguen en verde, y `sail test` también.

**Notas (F5-06):**
- **Archivos borrados:** `app/Http/Requests/Admin/UpdateItemRequest.php` y `app/Http/Middleware/CheckMinimumKudos.php`.
- **Símbolos quitados:** la ruta `GET /api/items/my-items`, `ItemController::update` y `::myItems`, `Category::loadAcceptedItemsWithDetails`, el `catch (QueryException)` de `EmitVoteAction` (con su import y los *docblocks* que hablaban de carreras), `Item::kudosTransactions` y `::scopeInactive`, `Vote::kudosTransactions`, `Proposal::scopeRejected` y `::scopeChangesRequested`, `UserList::coverItem`, `ListItem::userList`, `ItemComment::hiddenByUser`, el comando `inspire`, el canal de log `kudos`, las cinco constantes muertas de `WikidataPlaceProvider` (`SOVEREIGN_STATE`, `HISTORICAL_COUNTRY`, `CITY`, `MUNICIPALITY`, `SPANISH_PROVINCE`) y los dos `MAX_BYTES` de los jobs. Se quitan también los `use` que quedaron sin uso (`MorphMany` en `Item` y `Vote`, `UpdateItemRequest`, `Request`, `QueryException` e `Inspiring`).
- **Discrepancias (R1):** las líneas de la ficha son de `bdb7adc` y se habían movido (por ejemplo, la ruta estaba en `routes/api.php:127`). `CheckMinimumKudos` no tenía alias en `bootstrap/app.php`. `User::kudosTransactions()` **se queda**: lo usan `ProfileController` y `AccountExportResource` (la ficha solo pedía las de `Item` y `Vote`). `Backend/docs/api-reference.md` (ignorado por git) sigue citando `my-items`; se deja para F5-14.
- **`images`:** ahora se ignora en silencio (no da 422): las reglas desaparecen y `validated()` ya no lo incluye. El frontend no lo enviaba (`grep -rn "images" Frontend/src/hooks` solo da nombres de *hooks*). `AdminItemController::update` sigue leyendo `images` para el registro de auditoría, que ahora no cambia.
- **`catalog:refresh`:** con un único umbral el mensaje dice `(sincronizados hace más de N días)`; con varios, `(umbral en días por categoría: destinos 90, peliculas 150, series 150)`. El `Log::warning` de lote pendiente guarda ahora `older_than_days` como un mapa *slug* → días (antes, un entero global).
- **Temporales:** el borrado en `finally` no afecta a reintentos, porque los dos jobs se lanzan con `dispatchSync` (`ProfileController`, `ProposalController`). El fallo se sigue propagando igual (el avatar) o se registra y sigue (la propuesta).
- **Migraciones (D6):** el esquema literal es el valor de la constante en `bdb7adc` (los dos proveedores no han cambiado desde entonces). Los dos tests de activación siguen comparando con la constante, así que, si algún día cambia el esquema del proveedor, ese test avisará y habrá que pasarlo a comparar con el literal. Contra `testing` funcionan `migrate:fresh`, `migrate:rollback --step=2` y `migrate`.
- **Tests nuevos (11):** `AdminItemModerationTest`, `ItemCrudTest` y `ProposalFlowTest` (uno cada uno, de `images`), `Media/TempUploadCleanupTest` (4), `RefreshCommandTest` (3) e `ImportOneCommandTest` (1). Antes del cambio fallaban 7: los tres de `images`, los dos de temporales con fallo, uno de `catalog:refresh` y el de la ayuda de `catalog:import`. Suite completa: 946 tests en verde (935 + 11).

---

## F5-07 · Catálogo: política de jobs, *throttle* acotado e importación concurrente (INT)

**Depende:** — · **Cierra:** CAT-R-a, CAT-R-b, CAT-R-c, CAT-R-h · **Lee:** [../integraciones/pipeline-catalogo.md](../integraciones/pipeline-catalogo.md) y [../integraciones/fuentes-externas.md](../integraciones/fuentes-externas.md) §1

**Hallazgos:**
- **CAT-R-a:** `Backend/app/Catalog/Clients/Concerns/ThrottlesRequests.php:14-21` duerme hasta que haya hueco en el RateLimiter, y las claves `catalog:wikimedia` (ventana de 60 s) y `catalog:steam` (2 s) se comparten con el worker. Un `POST /api/catalog/import` durante una carga puede esperar decenas de segundos dentro de PHP-FPM (5 procesos). El "timeout corto" de `catalog.on_demand` solo limita el socket (`app/Catalog/Concerns/CallsProvidersOnDemand.php:21-38`).
- **CAT-R-b:**
  - `app/Jobs/Catalog/ImportCatalogItemJob.php:17-44` y los otros tres jobs del catálogo no declaran `tries`, `timeout`, `backoff` ni unicidad. Dependen del worker (`compose.prod.yml:50`: `--tries=3 --backoff=60`, *timeout* por defecto de 60 s).
  - Una importación de IGDB puede pasar de 60 s (7 peticiones en serie, más las esperas).
  - Los errores permanentes (`UnexpectedValueException`, `InvalidArgumentException`) se reintentan sin sentido.
  - `fetch-new` y `refresh` pueden encolar el mismo título dos veces.
  - `retry_after` de la conexión `database` es 90 (`config/queue.php:43`).
- **CAT-R-c:** el candado `catalog:on-demand-import:*` (`app/Actions/ImportCatalogItemOnDemandAction.php:45`) solo lo toma la importación bajo demanda. Si el worker importa el mismo título a la vez, la segunda transacción choca con el índice único de `item_sources (provider, external_id)` o de `items.wikidata_id` (`app/Catalog/CatalogImporter.php:98-106`) y el usuario recibe un 500.
- **CAT-R-h:** el *docblock* de `CallsProvidersOnDemand.php:16` dice "TMDB, Wikidata y Wikipedia", pero ya afecta también a IGDB, Steam y Commons.

**Pasos:**
1. **Espera máxima en `throttle()`:** un parámetro o un valor en el contenedor (`maxWaitSeconds`). Si la espera necesaria lo supera, lanza una `RuntimeException`, que `callProvider` ya traduce en 503. Durante la petición bajo demanda vale `catalog.on_demand.timeout_seconds` (o una clave nueva `on_demand.max_throttle_wait_seconds` en `config/catalog.php`, comentada). En los jobs no tiene límite. Se restaura en el mismo `finally` que el resto de la configuración bajo demanda.
2. **`ImportCatalogItemJob`:**
   - `ShouldBeUnique` con `uniqueId = "{categorySlug}:{externalId}"` y `uniqueFor = 3600` (el candado va por la caché, que es Redis en producción);
   - `$tries = 3`, `$backoff = [30, 120]` y `$timeout = 120`;
   - `$this->fail($e)` ante `UnexpectedValueException` e `InvalidArgumentException`.
   
   Valores explícitos también en `FetchNewCatalogItemsJob`, `DownloadItemImagesJob` y `PurgeStaleCatalogItemsJob`.
3. **`retry_after`:** súbelo por encima del mayor *timeout* (p. ej. 180) en `config/queue.php` para `database` y `redis`. Si cambia el comando del worker en `compose.prod.yml:50` (`--timeout`), anótalo para F5-13 (no se despliega nada, R10).
4. **Candado de importación:** muévelo a `CatalogImporter` (un `importLocked(provider, externalId)` que usen el job y la acción). Alternativa: capturar `UniqueConstraintViolationException` y repetir una vez la búsqueda por fuente. Anota en **Notas** cuál se elige.
5. **Docblock:** corrige el de `CallsProvidersOnDemand`. El *singleton* `CatalogHttpProfile` es opcional: hazlo solo si simplifica el punto 1.

**Restricciones:** R4 (`StrayRequestException` siempre se vuelve a lanzar). Sin variables de entorno nuevas, salvo que hagan falta (R9).

**Riesgo:** medio (reintentos y cola).

**Hecho cuando:**
- Estos tests **fallan antes** del cambio:
  - con el RateLimiter saturado y `Sleep::fake()`, una importación bajo demanda responde 503 sin dormir más que el máximo;
  - el mismo título encolado dos veces da un solo job (`Queue::fake` con la unicidad);
  - una `UnexpectedValueException` hace `fail()` sin reintento;
  - una fuente creada a mitad de la importación (evento `creating` que inserta la fuente) no da 500 ni duplica el ítem.
- `CatalogImportApiTest` e `ImportCatalogItemJobTest` siguen en verde, y `sail test` también.

**Notas (F5-07):**
- **Archivos tocados** (`Backend/`): `app/Catalog/Clients/Concerns/ThrottlesRequests.php`, `app/Catalog/Concerns/CallsProvidersOnDemand.php` (también su *docblock*, que ya cita los seis clientes), `app/Catalog/CatalogImporter.php`, los cuatro jobs de `app/Jobs/Catalog/`, `config/catalog.php` y `config/queue.php`.
- **Tests nuevos (12):** `Unit/Catalog/Clients/ThrottlesRequestsTest` (3), `CatalogImportApiTest` (2), `ImportCatalogItemJobTest` (5) y `CatalogImportConcurrencyTest` (2, archivo nuevo). Antes del cambio fallaban los cuatro que pide la ficha: el 503 con el límite agotado (respondía 201 tras dormir), el título encolado dos veces (se encolaban tres jobs en lugar de dos), la `UnexpectedValueException` (`handle()` la lanzaba y el test daba error) y la fuente creada a mitad de la importación (respondía 201 con un ítem nuevo).
- **Punto 4: alternativa B.** `CatalogImporter::import()` repite una vez si salta `UniqueConstraintViolationException`, y la fuente primaria nueva se inserta con un `create()` plano. No se hace el candado compartido (alternativa A) porque no cubriría `catalog:import` ni otra escritura sin candado, y el test que pide la ficha (un evento `creating` que inserta la fuente) lo saltaría igualmente. El candado `catalog:on-demand-import:*` de la acción se queda: evita llamar dos veces al proveedor por el mismo título.
- **Discrepancia (R1):** `updateOrCreate` (en Laravel 12.69 hace `firstOrCreate` → `createOrFirst`) **captura** la violación del índice único de `item_sources` y luego actualiza la fila encontrada, así que ahí no había un 500 sino un **duplicado silencioso**: la fuente se movía al ítem nuevo y el original quedaba sin ella. El 500 solo aparecía con el índice único de `items.wikidata_id` (INSERT plano del ítem).
- **Espera máxima:** claves nuevas `catalog.http.max_throttle_wait_seconds = null` (sin límite en jobs y comandos) y `catalog.on_demand.max_throttle_wait_seconds = 5`, que `withShortHttpTimeout()` sustituye y restaura en el mismo `finally`. Si la espera supera el máximo, `throttle()` lanza una `RuntimeException` sin consumir hueco de la ventana. El *singleton* `CatalogHttpProfile` no se hace porque no simplifica nada.
- **Sin 503 con Wikimedia, Steam o Commons saturados** durante una importación bajo demanda: `DescriptionResolver` e `IgdbGameProvider` capturan la `RuntimeException` y se importa sin esos datos (el comportamiento previo ante cualquier fallo de esas fuentes). Solo el proveedor principal (TMDB, IGDB) da 503.
- **Para F5-13:** no cambia el comando del worker de `compose.prod.yml`, porque `$tries`, `$backoff` y `$timeout` del job prevalecen sobre `--tries=3 --backoff=60` y el `--timeout` por defecto. `retry_after` pasa a 180 por defecto para `database` y `redis` (`DB_QUEUE_RETRY_AFTER` y `REDIS_QUEUE_RETRY_AFTER` siguen sin estar en los `.env.*.example`). No hay variables de entorno nuevas.

---

## F5-08 · Datos y recursos de terceros (BE, FE, LEGAL)

**Depende:** F5-00 (D1, D2, D5) · **Cierra:** TR-H2, CAT-B-1, FE-R8 · **Lee:** [../integraciones/fuentes-externas.md](../integraciones/fuentes-externas.md) §1 y §3, y [../legal/cumplimiento.md](../legal/cumplimiento.md) §2 y §4

**Hallazgos:**
- **TR-H2:** `Backend/database/seed-data/` contiene volcados que el proyecto declara no redistribuibles, en un repositorio público. Son unos 3,3 MB en total:
  - RAWG: `videojuegos/rawg_videojuegos_es.json` y `_backup.json`;
  - iTunes: `albumes-musicales/itunes_albumes_es_global.json`;
  - TMDB: `peliculas/` y `series/`;
  - además: `artistas-musicales`, `ciudades`, `libros`, `paises` y `politicos`.
  
  Ver `docs/integraciones/fuentes-externas.md:43` (RAWG prohíbe redistribuir). Solo los lee `database/seeders/ItemSeeder.php:42-50`, que no se ejecuta (`DatabaseSeeder.php:33`). `ProposalSeeder` tampoco se ejecuta.
- **CAT-B-1:** `database/seeders/CategorySeeder.php:37,47,57` descarga portadas de Amazon/IMDb, Empire e IGN en `categories/{slug}/seed/`, y el seeder se ejecuta en producción.
- **FE-R8:** `Frontend/src/index.css:1` importa Inter desde Google Fonts, así que cada visita envía la IP a Google. `pages/legal/PrivacyPage.jsx` no lo menciona, y tampoco las teselas de OSM (F4-03).

**Pasos:**
1. **D2:** borra `Backend/database/seed-data/`, `ItemSeeder.php` y `ProposalSeeder.php`, y ajusta el comentario de `DatabaseSeeder.php:33`. Sin tocar el historial.
2. **D1:** `CategorySeeder` deja `image => null` en las cuatro categorías y ya no usa `DownloadsSeedImages`. Si el *trait* (`database/seeders/Trait/DownloadsSeedImages.php`) se queda sin usuarios, bórralo. Quita también el comentario de `CategorySeeder.php:31` sobre `seed-data`.
3. **Test de portadas:** `tests/Feature/Seeders/CategorySeederTest.php:35-40,97-100` espera portadas descargadas en `categories/{slug}/seed/`. **Modifícalo, no lo borres** (R8): ahora debe comprobar `image = null` y que no se hace ninguna petición.
4. **Frontend sin portada:** comprueba que la portada, `/buscar` y la página de categoría se ven bien sin portada, como ya pasa con `destinos`.
5. **D5, fuente:** Inter autoalojada, con `@fontsource-variable/inter` a versión fijada o con `public/fonts/` y `@font-face` (incluye su licencia OFL). Quita el `@import` de Google.
6. **D5, privacidad:** en `PrivacyPage.jsx`, añade OpenStreetMap (las teselas del mapa de destinos envían la IP a `tile.openstreetmap.org`) a la sección de terceros, con un texto **propuesto** y marcado para que el humano lo apruebe al verificar (guía §6).
7. **Documentación:** quita las menciones a `seed-data` y a las portadas de `README.md:56`, `Backend/README.md:187-189`, `docs/producto/vision.md:27`, `docs/infra/entorno-local.md` §3 y `docs/backend/arquitectura.md` (Media). Deja una línea en [../integraciones/fuentes-externas.md](../integraciones/fuentes-externas.md) §3: "portadas de categoría: ninguna (D1)". El *runbook* (borrar `categories/*/seed/` del volumen) lo hace F5-13.

**Riesgo:** bajo en lo técnico y alto en lo legal (por eso va antes de `main`).

**Hecho cuando:**
- `git grep -n "seed-data\|ItemSeeder\|ProposalSeeder" -- Backend/app Backend/database Backend/tests` no da resultados.
- Contra `testing`, `migrate:fresh --seed` termina sin peticiones externas.
- `CategorySeederTest` y `DatabaseSeederTest` en verde, y `sail test` también.
- `pnpm build` y `pnpm test:seo` sin errores.
- En la prueba de navegador (`vite preview` + `puppeteer-core`, con las peticiones externas interceptadas), no hay ninguna petición a `fonts.googleapis.com` ni a `fonts.gstatic.com`, y Inter se carga desde el propio origen.
- El texto nuevo de `/privacidad` queda señalado en **Notas** para que lo apruebe el humano.

**Notas (F5-08):**
- **Archivos borrados** (`Backend/`, con `git rm`, sin tocar el historial): `database/seed-data/` (10 archivos), `database/seeders/ItemSeeder.php`, `database/seeders/ProposalSeeder.php` y `database/seeders/Trait/DownloadsSeedImages.php` (se quedó sin usuarios).
- **Archivos tocados:** `Backend/database/seeders/DatabaseSeeder.php` (comentario), `Backend/database/seeders/CategorySeeder.php` (sin trait, `image => null` en las cuatro y `'image' => $row['image']` en el `updateOrCreate`, así que al volver a sembrar se ponen a `null` las portadas existentes; los archivos los borra el *runbook* de la F5-13), `Backend/tests/Feature/Seeders/CategorySeederTest.php` y `DatabaseSeederTest.php`, `Frontend/package.json`, `Frontend/pnpm-lock.yaml`, `Frontend/src/main.jsx`, `Frontend/src/index.css`, `Frontend/tailwind.config.js`, `Frontend/src/pages/legal/PrivacyPage.jsx` y la documentación de "Documentación" de la ficha.
- **Tests:** ninguno nuevo; `CategorySeederTest::test_guarda_las_portadas_en_el_disco_public` pasa a `test_siembra_las_categorias_sin_portada_y_sin_peticiones` (`image` nula en las cuatro, `Http::assertNothingSent()` y el disco `public` vacío), y `test_fuera_de_local_siembra_categorias_roles_y_solo_el_admin` comprueba además que no hay peticiones ni categorías con `image`. **Comprobación "falla antes": no se ha hecho** contra el código viejo: sin `fakeHostResolver`, el `DnsHostResolver` real habría hecho consultas DNS (R4). No es un bug, así que no se exige.
- **Fuente (D5):** `@fontsource-variable/inter` **5.3.0**, versión exacta en `package.json` y lock actualizado. El paquete trae `opsz.css` y `opsz-italic.css` (los que se usan, equivalentes a lo que se pedía a Google: ital, opsz 14–32 y wght 100–900) y su `LICENSE` (SIL Open Font License 1.1, Inter Project Authors). La familia se llama "Inter Variable" y `tailwind.config.js` la pone la primera en `sans`. `dist/assets/` lleva los `inter-*.woff2` y no queda ninguna mención a `fonts.googleapis` ni `fonts.gstatic`.
- **Discrepancia (R1):** `category.image` solo lo pinta `components/category/CategoryCard.jsx`, que no importa ningún archivo; la portada, `/buscar` y `/:categorySlug` no usan la imagen de la categoría, así que no hizo falta cambiar nada en el frontend (paso 4). Se comprobó en el navegador.
- **Discrepancia (R1):** `PrivacyPage.jsx` no tenía una sección de terceros (la §6 son los encargados y OSM no lo es), así que se crea la §7 y las siguientes pasan a 8, 9 y 10.
- **`processCategory`:** `MediaManager::processCategory()` se queda sin llamadas; no se toca (R6) y `docs/backend/arquitectura.md` lo señala.
- **Texto propuesto de `/privacidad` §7 (y nueva fecha de actualización): pendiente de que lo apruebe el humano.** Es el texto literal; no lleva `<LegalPending>`:
  > **7. Servicios de terceros que carga tu navegador.** Al abrir la ficha de un destino, tu navegador descarga el mapa (las teselas) directamente de los servidores de la Fundación OpenStreetMap (`tile.openstreetmap.org`), que reciben tu dirección IP y los datos técnicos de cualquier petición web (navegador y página de origen). Solo ocurre en las fichas con mapa. La Fundación OpenStreetMap, con sede en el Reino Unido (país con decisión de adecuación de la Comisión Europea), trata esos datos según su [política de privacidad](https://osmfoundation.org/wiki/Privacy_Policy).
  >
  > La tipografía de la web se sirve desde nuestro propio servidor: no se contacta con Google ni con otros proveedores de fuentes.

  "Última actualización" pasa de "1 de noviembre de 2026" a "26 de noviembre de 2026", y "Tus derechos", "Edad mínima" y "Cookies y almacenamiento local" pasan de 7, 8 y 9 a 8, 9 y 10.
- **Comentario desfasado:** `PrivacyPage.jsx:9` sigue diciendo "texto aprobado el 2026-11-01" (no se tocó, R6); que lo corrija quien apruebe el texto nuevo.
- **Para F5-13:** borrar `categories/*/seed/` del volumen `kudos_storage-public` y actualizar `docs/infra/produccion.md:98` y `deploy/README.md:288`, que aún hablan de `ItemSeeder` y de las portadas sembradas (no se tocaron: son del *runbook*).
- **Prueba de navegador** (`vite preview` en `:4174`, Chrome headless y todo lo externo interceptado; script en `.claude/ciclo/F5-08/e2e/f5-08.mjs`): `/`, `/buscar`, `/peliculas`, `/destinos` y `/privacidad` en escritorio (1440x900) y en móvil (360x740), 39 comprobaciones por modo, todas en verde: 0 peticiones a Google Fonts, `/assets/inter-*.woff2` desde el propio origen, `document.fonts.check('16px "Inter Variable"')` verdadero y la familia del documento incluye "Inter Variable", ninguna petición a `/storage/categories/`, sin `pageerror` ni peticiones externas sin interceptar, sin desbordamiento horizontal, y en `/privacidad` la §7 con `tile.openstreetmap.org`, el enlace a la política de la OSMF y los `h2` numerados del 1 al 10.
- **Verificación:** `sail test` 958 passed; `migrate:fresh --seed` contra `testing` termina en "Seeding completado." sin avisos de descarga y deja 0 categorías con `image`; `pnpm build` y `pnpm test:seo` (45/45) sin errores.

---

## F5-09 · Barrera de errores y tarjetas de ítem como enlaces (FE)

**Depende:** — · **Cierra:** FE-B1, FE-B2, FE-C1

**Hallazgos:**
- **FE-B1:**
  - `Frontend/src/core/AppErrorBoundary.jsx:3,28` pasa `icon={logo}` (una URL importada de `public/logo.svg`) a `FeedbackState`, que la pinta como componente (`<Icon size={40}/>`, `components/ui/FeedbackState.jsx:26`). El propio *fallback* lanza una excepción y la página queda en blanco.
  - `:33`: `onAction={this.handleReload}` es `undefined` (el método no existe), así que el botón "Recargar página" no sale.
  - `:20`: `console.error('Error chungo: ', …)`.
- **FE-B2:**
  - `components/items/ItemCard.jsx:14` es un `BouncyCard` (`motion.article`, `components/animations/BouncyCard.jsx:8-15`) con `onClick`: sin enlace, sin teclado (WCAG 2.1.1), sin "abrir en pestaña nueva" y sin enlaces rastreables.
  - `handleItemClick` está copiado en `hooks/pages/useListPage.js:26`, `usePublicProfilePage.js:23`, `useHomePage.js:33`, `useSearchPage.js:57`, `useExplorePage.js:61` y `useCategoryPage.js:63`, más `handleSimilarItemClick` en `pages/ItemDetailPage.jsx:22`.
  - Pasan `onItemClick` u `onClick`: `components/home/HomeItemRow.jsx`, `home/EditorialListCard.jsx`, `items/SimilarItemsRow.jsx`, `items/InfiniteItemSlider.jsx`, `profile/PublicTopCategoryRow.jsx` y `ui/ranking/Ranking.jsx`, además de las páginas `HomePage`, `CategoryPage`, `ItemDetailPage` y `PublicProfilePage`.
- **FE-C1:** textos poco profesionales:
  - `pages/ErrorPage.jsx:15`: "¡Enhorabuena, has me has roto el proyecto!", con errata;
  - `pages/auth/ForbiddenPage.jsx:15`: "¡Alto ahí, individuo!";
  - `AppErrorBoundary.jsx:20`;
  - "lobby" en `routes/guards/RequireGuest.jsx:22`.

**Pasos:**
1. **Barrera de errores:** icono de lucide (`AlertTriangle`), `handleReload = () => window.location.reload()` y un mensaje de log neutro.
2. **Textos:** reescribe los de FE-C1 en español claro, tuteando. Si cambia algún texto de cara al usuario más allá de esos, anótalo.
3. **Tarjeta como enlace:** `ItemCard` envuelve el contenido en `<Link to={buildItemUrl(item)}>` (`lib/search.js:17`) o en `motion(Link)`, conservando la animación. `buildItemUrl` devuelve `null` sin categoría: en ese caso, una tarjeta sin enlace.
4. **Botón dentro del enlace:** `components/lists/AddToListButton.jsx` añade `preventDefault()` a su `stopPropagation()`. Revisa cualquier otro botón dentro de la tarjeta.
5. **Limpieza:** quita los siete manejadores y las *props* `onItemClick`/`onClick` de la cadena. El *scroll* arriba de la ficha ya lo hace su `useEffect([itemId])`.

**Riesgo:** medio (muchos puntos de uso).

**Hecho cuando:**
- `docker compose run --rm kudos-frontend pnpm build` y `pnpm test:seo` sin errores.
- `grep -rn "handleItemClick\|onItemClick\|handleSimilarItemClick" Frontend/src` no da resultados.
- Prueba de navegador (`vite preview` + `puppeteer-core`, API local de solo lectura, peticiones externas interceptadas):
  - un `throw` temporal en una página muestra el *fallback* con "Recargar página" y no una página en blanco (el `throw` no se queda en el código);
  - con Tab + Enter se abre una ficha desde la portada, una categoría, `/buscar`, una lista y un perfil público;
  - las tarjetas son `<a href>` (clic central = pestaña nueva);
  - "Añadir a lista" abre el modal y no navega;
  - sin `pageerror`.

**Notas (F5-09):**
- **Archivos tocados** (todo bajo `Frontend/src/`): `core/AppErrorBoundary.jsx`, `pages/ErrorPage.jsx`, `pages/auth/ForbiddenPage.jsx`, `routes/guards/RequireGuest.jsx` (comentario), `components/items/ItemCard.jsx`, `components/animations/BouncyCard.jsx`, `components/lists/AddToListButton.jsx`, `components/ui/ranking/PodiumItem.jsx` y `Ranking.jsx`, `components/home/HomeItemRow.jsx` y `EditorialListCard.jsx`, `components/items/SimilarItemsRow.jsx` e `InfiniteItemSlider.jsx`, `components/profile/PublicTopCategoryRow.jsx`, las páginas `HomePage`, `CategoryPage`, `ItemDetailPage`, `PublicProfilePage`, `SearchPage`, `ListPage` y `ExplorePage`, los seis `hooks/pages/use*Page.js` y `docs/frontend/arquitectura.md` (§4).
- **Tests:** ninguno nuevo (el frontend no tiene tests de componentes); la verificación es el *build*, `test:seo` y la prueba de navegador.
- **Discrepancia (R1):** el ranking de categoría (`Ranking` -> `PodiumItem`) también navegaba a la ficha con un `onClick`, y sus ítems vienen de `ItemMinimalResource` **sin `category`**, así que `buildItemUrl(item)` daría `null`. `Ranking` recibe ahora `categorySlug` (en lugar de `onItemClick`) y construye la URL con `buildItemUrl({ id, category: { slug } })`; `PodiumItem` recibe `to` y, con él, pinta un `motion.create(Link)` con las variantes de `StaggerItem` (sin `alternate`, índice 0); sin `to` (ranking de usuarios) sigue siendo un `StaggerItem` sin enlace ni chevron.
- **Decisión:** las copias del slider infinito (`InfiniteItemSlider`) van `aria-hidden` e `inert`; si no, cada tarjeta sería dos paradas de Tab y se leería dos veces.
- **Textos cambiados más allá de FE-C1 (para validar):** barrera "Algo ha fallado" / "Se ha producido un error inesperado. Recarga la página para seguir navegando."; `/404` "No encontramos esta página" / "Puede que el enlace esté mal escrito o que la página ya no exista." / botón "Volver al inicio"; `/forbidden` "No tienes acceso a esta página" / "Tu cuenta no tiene permiso para ver este contenido." / botón "Volver al inicio". En `RequireGuest.jsx` solo cambia un comentario ("al lobby" -> "a la portada").
- **Desviación del plan:** `BouncyCard` (`whileTap`) hace que framer-motion ponga `tabIndex=0` al `article`, de modo que cada tarjeta daba **dos** paradas de Tab (el enlace y el artículo); se detectó en la prueba de navegador. `BouncyCard` acepta ahora una *prop* `tabIndex` (sin valor, no cambia nada para `CategoryCard` ni `ActionButton`) y `ItemCard` pasa `tabIndex={-1}`.
- **Pendiente (fuera de alcance):** `CategoryCard` (`<Link>` + `BouncyCard`) y `ActionButton` tienen la misma doble parada de Tab; no se tocan (R6).
- **Prueba de navegador** (`vite preview` en `:4174`, Chrome headless, API local real solo de lectura, todo lo demás interceptado; script en `.claude/ciclo/F5-09/e2e/f5-09.mjs`; escritorio 1440x900 y móvil 360x740, 90 comprobaciones por modo, todas en verde). La base local no tiene listas ni perfiles públicos con datos: `/listas/lista-prueba` y `/u/tester` se simulan interceptando la respuesta con ítems reales; la sesión verificada se simula con `localStorage` y respuestas de `/profile*` y `/notifications*` simuladas. Toda escritura se aborta (la app intenta `POST /profile/daily-claim` con sesión y se aborta). Con un `throw` temporal en `ErrorPage` (build aparte en `dist-throw`, ya borrado) sale "Algo ha fallado" con "Recargar página", que recarga; Tab + Enter abre una ficha desde la portada, una categoría, `/<categoria>/explore`, `/buscar?q=ma`, una lista y un perfil; todas las tarjetas son `a[href="/<slug>/item/<id>"]`; las filas del ranking de categoría son enlaces y Enter abre la ficha, y `/ranking` no tiene enlaces ni chevron; el slider tiene la mitad de las tarjetas bajo `[aria-hidden="true"][inert]` y Tab recorre las 10 distintas sin pasar por las inertes; "Añadir a una lista" abre el modal sin cambiar la URL; sin `pageerror` ni peticiones externas. Contenedores de Chrome y del preview eliminados.
- **Comprobación "falla antes": no se ha hecho** contra el código viejo: no hay tests automáticos nuevos, y las comprobaciones de la prueba de navegador describen el comportamiento nuevo (el *fallback* de la barrera revienta con el código anterior por `icon={logo}`, por lectura de código).
- **Verificación:** `pnpm build` y `pnpm test:seo` (45/45) sin errores; `grep -rn "handleItemClick\|onItemClick\|handleSimilarItemClick" Frontend/src` sin resultados; sin imports huérfanos de `buildItemUrl`/`useNavigate` en `hooks/pages`.

---

## F5-10 · Errores de API tipados en el frontend (FE)

**Depende:** F5-04 · **Cierra:** FE-R1

**Hallazgo (FE-R1):**
- `Frontend/src/core/axiosClient.js:41-55` hace `Promise.reject(new Error(finalMessage))`, que pierde `status`, `error.code` y `error.details` del formato `{"error": {...}}`. Consecuencias:
  - `pages/ItemDetailPage.jsx:46-55` responde "Intenta nuevamente en unos segundos" ante un 404;
  - los 422 no llegan a los campos de react-hook-form;
  - se pierden los detalles del baneo del login.
- `hooks/common/useBaseMutation.js:41` lee `error?.response?.data?.message`, que ya no existe: es código muerto.

**Pasos:**
1. **`core/apiError.js`:** `class ApiError extends Error { status, code, details }`. El interceptor lo rechaza conservando `message`, así que los *toasts* actuales siguen igual. Los errores sin respuesta (red) llevan `status = 0`.
2. **`useBaseMutation`:** acepta `onFieldErrors` o un `setError` de react-hook-form y, ante un 422, reparte `details` por campo. Quita la lectura muerta de `:41`.
3. **Ficha:** distingue `status === 404` ("Este ítem no existe o ya no está disponible") del resto de errores.
4. **Formularios:** el registro (`RegisterForm`), el perfil (`ProfileEditForm`) y la propuesta (`NewProposalForm`) marcan el campo del 422.
5. **Documentación:** documenta `ApiError` en `docs/frontend/arquitectura.md` §5.

**Riesgo:** medio (todo el manejo de errores pasa por aquí).

**Hecho cuando:**
- `pnpm build` y `pnpm test:seo` sin errores.
- Prueba de navegador con la API local:
  - una ficha con un UUID inexistente muestra el mensaje de "no existe";
  - un registro con un correo repetido marca el campo de correo;
  - un error genérico sigue saliendo como *toast*;
  - el login de una cuenta baneada sigue mostrando su mensaje;
  - sin `pageerror`.

**Notas (F5-10):**
- **Archivos tocados** (todo bajo `Frontend/src/`): nuevo `core/apiError.js` (`ApiError` con `status`, `code` y `details`, y `applyFieldErrors`), `core/axiosClient.js`, `hooks/common/useBaseMutation.js`, `hooks/items/useItemQueries.js`, `pages/ItemDetailPage.jsx`, `hooks/auth/useAuthMutations.js` (`useRegister`), `hooks/users/useUserMutations.js` (`useUpdateProfile`), `hooks/proposals/useProposalMutations.js` (`useCreateProposal` y `useUpdateProposal`) y los formularios `RegisterForm`, `ProfileEditForm` y `NewProposalForm`. Documentación: `docs/frontend/arquitectura.md` §1 y §5.
- **Tests:** ninguno nuevo (el frontend no tiene tests de componentes); la verificación es el *build*, `test:seo` y la prueba de navegador.
- **Decisiones del plan (para validar):** ante un 422 se mantiene el *toast* además de marcar el campo; textos nuevos de la ficha ante un 404: título "Ítem no encontrado" y descripción "Este ítem no existe o ya no está disponible."; `useItem` deja de reintentar un 404 (el resto conserva el reintento global). `useBaseMutation` recibe el `setError` de react-hook-form (no un `onFieldErrors`) y los formularios llaman a `useForm` antes que al hook de mutación.
- **Discrepancia (R1):** los pasos citaban `axiosClient.js:41-55` y `ItemDetailPage.jsx:46-55`; las líneas reales eran `:39-56` y `:39-48`. Sin efecto.
- **Desviaciones del plan:** ninguna.
- **Prueba de navegador** (`vite preview` en `:4174`, Chrome headless en Docker, API local real para los GET, todo POST/PUT respondido con el JSON exacto del backend, cualquier otro origen abortado; script en `.claude/ciclo/F5-10/e2e/f5-10.mjs`, reutiliza la estructura del de F5-09; escritorio 1440x900 y móvil 360x740, 34 comprobaciones por modo, todas en verde): la ficha con un UUID inexistente (404 real) muestra "Ítem no encontrado" y "Este ítem no existe o ya no está disponible." con **una sola** petición a `/items/<uuid>`; con un 500 simulado muestra "Intenta nuevamente en unos segundos." (con su reintento: 2 peticiones); un 422 con `details.email` en `/register`, `details.username` en `/profile` y `details.name` en `/<categoria>/proposals/new` marca solo ese campo y además sale el *toast*; un 500 en `PUT /profile` sale como *toast* "Error interno del servidor." sin campos marcados; el 403 de un baneo en `/login` muestra "Tu cuenta está suspendida y no puedes iniciar sesión." sin sesión; sin `pageerror` ni peticiones externas. Contenedores de Chrome y del preview eliminados.
- **Comprobación "falla antes": no se ha hecho** contra el código viejo (no hay tests automáticos nuevos); por lectura de código, con el `Error` genérico `error.status` es `undefined`, así que el 404 y los campos no se marcarían.
- **Verificación:** `pnpm build` y `pnpm test:seo` (45/45) sin errores; `grep -rn "response?.data?.message" Frontend/src/hooks` sin salida.

---

## F5-11 · Accesibilidad de formularios, modal y botones (FE)

**Depende:** F5-09 · **Cierra:** FE-R3 y el `useDismiss` de FE-R10

**Hallazgos:**
- **FE-R3:**
  - `Frontend/src/components/ui/InputField.jsx:6,15`: el `<label>` no está asociado al `<input>`, y el error no lleva `aria-invalid` ni `aria-describedby`. Lo mismo en `ui/TextAreaField.jsx`.
  - `ui/Modal.jsx:83-116`: le faltan `role="dialog"`, `aria-modal` y `aria-labelledby`; no se cierra con Escape, no atrapa el foco y no lo devuelve al cerrar.
  - Botones de solo icono sin `aria-label`: `components/comments/CommentBox.jsx:93,127` y `Comment.jsx:104-105`.
  - Campos sin etiqueta: `CommentBox.jsx:87,118`, `ui/SearchFilter.jsx:8` y `ui/SelectFilter.jsx:7`.
  - `ui/Button.jsx` no reenvía `ref`, y por eso `hooks/reports/useReportMenu.js:96` busca el botón con `querySelector('button')`.
- **FE-R10 (parte):** "clic fuera + Escape" está copiado en `hooks/notifications/useNotificationBell.js:36-57` y `useReportMenu.js:86-107`.

**Pasos:**
1. `useId` en `InputField` y `TextAreaField`: `htmlFor` e `id`, y `aria-invalid` y `aria-describedby` con el error.
2. `Modal`: `role="dialog"`, `aria-modal="true"` y `aria-labelledby` (el título); Escape cierra; el foco queda atrapado dentro y vuelve al disparador al cerrar. Sin dependencias nuevas si es posible.
3. `aria-label` en español en los botones de icono y en los campos sin etiqueta citados.
4. `forwardRef` en `Button`, y `useReportMenu` usa la `ref`.
5. `hooks/common/useDismiss.js` (clic fuera + Escape), usado por la campana de notificaciones y el menú de reporte.

**Riesgo:** bajo-medio.

**Hecho cuando:**
- `pnpm build` y `pnpm test:seo` sin errores.
- Prueba de navegador:
  - un clic en la etiqueta enfoca el campo en el login y el registro;
  - un campo con error tiene `aria-invalid="true"`;
  - Escape cierra el modal de "Añadir a lista" y el foco vuelve al botón;
  - Tab no sale del modal abierto;
  - la campana y el menú de reporte se cierran con un clic fuera y con Escape.
- *axe-core* (inyectado en la prueba, sin añadirlo al `package.json`) no da errores `critical` en el login, el registro, una ficha y el panel de admin. Lo que quede por debajo de `critical` se anota en **Notas**.

**Notas (F5-11):**
- **Archivos tocados** (todo bajo `Frontend/src/`): nuevos `hooks/common/useDialogFocus.js` y `hooks/common/useDismiss.js`; `components/ui/` (`InputField`, `TextAreaField`, `SearchFilter`, `SelectFilter`, `Modal`, `Button`, `ActionButton`), `components/comments/` (`CommentBox`, `Comment`), `components/category/CategoryCard.jsx`, `components/reports/` (`ReportMenu`, `ReportModal`), `components/proposals/MyProposalsHeader.jsx`, `components/votes/MyVotesHeader.jsx`, `hooks/notifications/useNotificationBell.js`, `hooks/reports/useReportMenu.js` y las páginas `ExplorePage` y `admin/AdminItems`, `AdminProposals`, `AdminReports` y `AdminUsers` (solo la prop `label`). Documentación: `docs/frontend/arquitectura.md` §1, §4 y §5.
- **Tests:** ninguno nuevo (el frontend no tiene tests de componentes); la verificación es el *build*, `test:seo` y la prueba de navegador.
- **Decisiones del plan (para validar):** los textos de `aria-label` los eligió el plan (sin cambio visual): "Escribe un comentario", "Publicar comentario", "Escribe una respuesta", "Enviar respuesta", "Cancelar respuesta", "Editar comentario", "Cancelar edición", "Guardar cambios", y las `label` de los filtros ("Ordenar por", "Categoría", "Estado", "Tipo de contenido", "Estado de la cuenta", "Rol", "Verificación del email", "Buscar usuarios"). `SearchFilter` y `SelectFilter` toman `label ?? placeholder` / `label ?? defaultOption`. `useDialogFocus` lee el disparador **durante el render** (un `autoFocus` del contenido mueve el foco antes que cualquier efecto) y, si el disparador ya no existe, el foco va a `returnFocusRef` (el botón "⋯" en el reporte, porque el ítem "Reportar" desaparece al abrir el modal). Escape en el modal hace `stopPropagation` para que no llegue al oyente de `/votar`. `Modal` no toca `ModalTransition` ni `Fade`. `CategoryCard` y `ActionButton` ponen `tabIndex={-1}` en `BouncyCard` como `ItemCard` (una sola parada de Tab).
- **Discrepancia (R1):** la ficha citaba `ui/Modal.jsx:83-116`; el archivo real tiene unas 60 líneas (el `Modal` entero). Sin efecto.
- **Desviaciones del plan:** ninguna. (En la prueba, el botón "Añadir a una lista" de la ficha es el de texto "Añadir a lista", que no lleva `aria-label`; el arnés enfoca el de icono si existe y, si no, el de texto.)
- **Prueba de navegador** (`vite preview` en `:4174`, Chrome headless en Docker, API local real para los GET, escrituras abortadas, otros orígenes abortados; script en `.claude/ciclo/F5-11/e2e/f5-11.mjs`, reutiliza el de F5-10; escritorio y móvil, 42 comprobaciones por modo, todas en verde): un clic en cada etiqueta de `/login` y `/register` enfoca su campo; en `/login` vacío los campos tienen `aria-invalid="true"` y `aria-describedby` apunta al texto del error; en la ficha, Enter sobre "Añadir a lista" abre un `role="dialog"` `aria-modal` con `aria-labelledby` → "Añadir a una lista", 15 Tab y 15 Shift+Tab no salen del diálogo, Escape lo cierra y el foco vuelve al botón; la campana y el menú "⋯" se cierran con un clic fuera y con Escape (foco al disparador), y Escape en el modal de reporte devuelve el foco a "⋯"; todos los `select`/`input` de `/admin/items` tienen nombre accesible; ningún `article` de `/` ni de `/<categoria>` es tabulable; sin `pageerror` ni peticiones externas. Contenedores de Chrome y del preview eliminados.
- ***axe-core* 4.10.2 (inyectado, no está en `package.json`): 0 `critical` en `/login`, `/register`, la ficha y `/admin/items`.** Por debajo (escritorio): `color-contrast` (serious, 2 nodos) en `/login`, `/register` y `/admin/items`; `heading-order` (moderate, 1) en la ficha; `landmark-unique` (moderate, 1) en `/admin/items`. En móvil además `link-name` (serious, 1 nodo) en las cuatro páginas, y `color-contrast` con 1 nodo en login y registro. Quedan sin arreglar (no son nombres accesibles de un componente de la tarea).
- **Comprobación "falla antes":** el mismo script contra el *build* de `rediseno-fase-0` da 15 fallos: etiquetas sin `for` (0 en `/login` y `/register`), sin `aria-invalid`, sin `role="dialog"` (Tab sale del modal, 15 de 15), el modal de reporte no se identifica, los filtros de `/admin/items` sin nombre, 3 `article` tabulables en `/<categoria>` y 3 `critical` de *axe* (`label` en `/register`, `button-name` en la ficha, `select-name` en `/admin/items`).
- **Verificación:** `pnpm build` y `pnpm test:seo` (45/45) sin errores; `useReportMenu` ya no usa `querySelector`.

---

## F5-12 · Clases sin definir, duplicados y código muerto del frontend (FE)

**Depende:** F5-06, F5-09 · **Cierra:** FE-R9, FE-R10 (iconos, `StatCard` y *observer*), FE-R11, FE-R13, FE-C2 y el favicon de FE-C6

**Hallazgos:**
- **FE-R9:**
  - `Frontend/src/pages/auth/AuthPage.jsx:18-20` usa `animate-blob`, `animation-delay-2000` y `animation-delay-4000`, que no existen.
  - `bg-surface/60` (`components/admin/AdminNav.jsx:12`), `border-border/60` (`components/items/ItemImage.jsx:41`) y `text-text-btn/80` (`components/ui/ActionButton.jsx:31`) no se generan: los colores son `var(--color-…)` en hexadecimal y Tailwind 3 no puede aplicarles opacidad.
- **FE-R10:**
  - hay tres mapas de iconos (`lib/constants.js:90,104,117`);
  - `components/home/CategoryShortcuts.jsx:13` usa `getCategoryIcon(category.name)` (`lib/formatters.js:65`) e ignora `category.icon`, mientras que `components/ui/ItemPlaceholder.jsx:18` sí lo usa;
  - `components/ui/ranking/Ranking.jsx:20-40` reimplementa el `IntersectionObserver` (ya existe `hooks/common/useInfiniteScroll.js`);
  - hay dos `StatCard`: `components/admin/StatCard.jsx` y `components/profile/StatCard.jsx`.
- **FE-R11:**
  - archivos sin importar: `components/category/CategoryCard.jsx` y `components/ui/skeletons/CategoryCardSkeleton.jsx`;
  - *exports* sin uso: `useAdminCreateItem` y `useAdminUpdateItem` (`hooks/admin/useAdminMutations.js:49,56`), `useMyItems` (`hooks/items/useItemQueries.js:62`; su ruta la quita F5-06), `useMyVotes` (`hooks/votes/useVoteQueries.js:11`), `usePendingProposals` (`hooks/admin/useAdminQueries.js:52`) y `EASING` (`lib/animations.js`);
  - `useProposal` y `useResendVerificationEmail` **se conservan**: los usan F5-18 y F5-17;
  - `vite.config.js:5`: `env` sin uso;
  - `@types/react`, `@types/react-dom` y `@types/node` en `package.json`, sin TypeScript (y `@types/react@19` con React 18).
- **FE-R13:** `components/ui/StorageImage.jsx:33` no usa `loading="lazy"` ni `decoding="async"`.
- **FE-C2:** `ui/Button.jsx:67` concatena `className` sin `twMerge`.
- **FE-C6 (favicon):** `Frontend/index.html` apunta a `./public/favicon.svg` y `./public/favicon.ico`, en lugar de `/favicon.svg` y `/favicon.ico`.

**Pasos:**
1. **Colores:** pasa los de `index.css` a canales RGB y `tailwind.config.js` a `rgb(var(--…) / <alpha-value>)`, sin cambiar los colores visibles. Alternativa: quitar los modificadores de opacidad. Define `blob` y sus retardos en `tailwind.config.js` o quítalos de `AuthPage`.
2. **Iconos:** una sola `resolveCategoryIcon(category)` (primero `category.icon`, después el *slug*, después un icono genérico) en `lib/`, usada por `CategoryShortcuts`, `ItemPlaceholder` y el resto; quita los mapas sobrantes.
3. **Ranking:** `Ranking.jsx` con `useInfiniteScroll`.
4. **`StatCard`:** uno solo, si las dos variantes caben con *props*. Si no, renómbralos para que no se confundan y anótalo.
5. **Código muerto:** borra los archivos, *exports* y dependencias de FE-R11, comprobando antes cada uno con `grep -rn`. Regenera `pnpm-lock.yaml` dentro del contenedor.
6. **Imágenes:** `loading="lazy"` y `decoding="async"` por defecto en `StorageImage`, sobrescribibles. La imagen principal de la ficha va con `loading="eager"`.
7. **Botón:** `twMerge(clsx(...))` en `Button`.
8. **Favicon:** rutas absolutas en `index.html`.
9. **Documentación:** `docs/frontend/arquitectura.md` §3 (colores con opacidad).

**Riesgo:** bajo.

**Hecho cuando:**
- `pnpm build` y `pnpm test:seo` sin errores.
- El script que compara las clases usadas en `src/` con el CSS generado (el de la auditoría: extraer las clases de los `className` y buscarlas en `dist/assets/*.css`) no devuelve ninguna clase de Tailwind sin generar. El script se deja en `Frontend/scripts/` o se describe en **Notas**.
- `grep` de cada símbolo borrado vacío.
- Prueba de navegador: la portada muestra el icono correcto de las 4 categorías, el ranking carga más al hacer *scroll*, el favicon carga y no hay `pageerror`.

**Notas (F5-12):**
- **Archivos tocados:** nuevo `Frontend/scripts/check-tailwind-classes.mjs` (y el *script* `check:classes` en `package.json`); `Frontend/src/index.css` y `tailwind.config.js` (colores en canales RGB); `pages/auth/AuthPage.jsx`; `lib/constants.js` y `lib/formatters.js` (`resolveCategoryIcon`); `components/home/CategoryShortcuts.jsx`, `components/ui/ItemPlaceholder.jsx` y `components/ui/ranking/Ranking.jsx`; `components/admin/StatCard.jsx` → `AdminStatCard.jsx` y `components/profile/StatCard.jsx` → `ProfileStatCard.jsx` (con `AdminUserStatsPanel.jsx` y `pages/profile/MyStatsPage.jsx`); borrados `components/category/CategoryCard.jsx` (la carpeta desaparece) y `components/ui/skeletons/CategoryCardSkeleton.jsx`; `hooks/admin/useAdminMutations.js`, `useAdminQueries.js`, `hooks/items/useItemQueries.js`, `hooks/votes/useVoteQueries.js`, `lib/animations.js`, `vite.config.js`; `package.json` y `pnpm-lock.yaml` (sin `@types/node`, `@types/react` ni `@types/react-dom`); `components/ui/StorageImage.jsx`, `components/items/ItemImage.jsx`, `components/ui/Button.jsx` e `index.html`; y `docs/frontend/arquitectura.md` (§1, §3 y §4).
- **Tests:** ninguno nuevo de unidad (el frontend no los tiene). El *script* `check:classes` hace de test "que falla antes": busca cada clase de `src/` en `dist/assets/*.css`.
- **Decisiones del plan (para validar):** se quitan las clases de los *blobs* de `AuthPage` en vez de animarlos (el aspecto no cambia, siguen estáticos); los `StatCard` se **renombran** en vez de unificarse, porque son diseños distintos (columna centrada con `AnimatedCard` frente a fila con recuadro de icono y `FadeUp`); `check:classes` no se añade al CI.
- **Discrepancias (R1):** `getCategoryIcon` normalizaba el nombre y no leía `category.icon`, así que con el seeder "Destinos" salía con `LayoutGrid` (bug real, no solo duplicado): a `CATEGORY_SLUG_ICONS` le faltaba `destinos`, que ahora tiene `MapPin`. `ActionButton.jsx:32` (no `:31`) y `useMyItems` en `useItemQueries.js:64` (no `:62`). `EASING` se usa dentro de `lib/animations.js`, así que solo pierde el `export`. `useMyItems` se borra junto con la clave `ITEM_KEYS.myItems`, `useMyVotes` con `VOTE_KEYS.myVotes` y `usePendingProposals` con `ADMIN_PROPOSAL_KEYS.pending`, que solo usaban ellos. `pnpm-lock.yaml` conserva entradas de `@types/*` porque son dependencias (de pares) de otras.
- **Clases extra del *script*:** ninguna real. La primera versión daba 15 candidatas: las 6 de FE-R9 y 9 que no son clases (claves de React Query como `my-lists` o `my-votes`, el id `list-visibility`, la posición `bottom-center` de `react-hot-toast`). Se afinó el prefijo de margen y relleno (`p-`/`m-` solo con número, `auto`, `px` o corchetes) y dos palabras sueltas van a `IGNORE`, comentadas (`bottom-center`, `list-visibility`). Sale con 0 sobre el código nuevo (716 clases).
- **Desviaciones del plan:** ninguna de fondo. Por la regla del ejecutor de no tocar el índice de git, los renombrados y borrados se hicieron con `mv` y `rm` en vez de `git mv` y `git rm` (git los ve como borrado y archivo nuevo). `package.json` ya llevaba el *script* `check:classes` antes del commit 3, porque hacía falta para ejecutarlo.
- **Comprobación "falla antes":** el *script* sobre el *build* de `rediseno-fase-0` (con el *script* ya escrito) da exit 1 y detecta exactamente las 6 clases de FE-R9: `animate-blob`, `animation-delay-2000`, `animation-delay-4000`, `bg-surface/60`, `border-border/60` y `text-text-btn/80`. Tras los pasos 1 a 3, sale con 0. Salidas guardadas en `.claude/ciclo/F5-12/check-antes.txt` y `check-despues.txt`.
- **Prueba de navegador** (`vite preview` en `:4174`, Chrome headless en Docker, API local real para los GET, escrituras abortadas, otros orígenes abortados; script en `.claude/ciclo/F5-12/e2e/f5-12.mjs`, reutiliza el arnés de F5-11; escritorio y móvil, 30 comprobaciones por modo, todas en verde): en `/` los 4 accesos de categoría llevan `lucide-clapperboard`, `lucide-tv`, `lucide-gamepad-2` y `lucide-map-pin`, y ninguno `lucide-layout-grid`; en `/<slug>` (ranking simulado de 12 ítems por página) un *scroll* hasta el final del contenedor pide `page=2` y pasa de 12 a 24 filas (hay que acercar antes el contenedor a la ventana, porque el centinela queda fuera de pantalla); `/favicon.svg` y `/favicon.ico` dan 200 y los `link` van con `href` absoluto; el `nav` de `AdminNav` tiene `rgba(255, 255, 255, 0.6)`, y `bg-surface`, `bg-background` y `text-text-highlight` siguen en `rgb(255, 255, 255)`, `rgb(248, 250, 252)` y `rgb(15, 23, 42)`; las tarjetas de la portada llevan `loading=lazy` y `decoding=async`, y la imagen principal de la ficha y su fondo desenfocado `loading=eager`; la pestaña de estadísticas de `/profile` y `/admin/users/:id` (con respuestas simuladas) se pintan; 0 `pageerror` y 0 peticiones externas.
- **Verificación:** `pnpm build`, `pnpm test:seo` (45/45), `pnpm check:classes` (exit 0) y `pnpm install --frozen-lockfile` sin errores; el `grep -rnw` de cada símbolo borrado, `export const EASING` y `@types/` en `package.json` salen vacíos.

---

## F5-13 · *Runbook* único del paso a Kudos 2.0 y salvaguardas de `main` (INFRA, DOCS)

**Depende:** F5-00 (D7), F5-07, F5-08 · **Cierra:** TR-H3, TR-H9 y la frontera "log de moderación" del informe del backend · **Lee:** [../infra/produccion.md](../infra/produccion.md) §3 y §5–§7

**Hallazgos:**
- **TR-H3:** `docs/infra/produccion.md:57-108` (§5) asume "`main` con la Fase 1 fusionada" (`:62`). Además:
  - espera "solo `peliculas` y `series`" (`:102`, `:107`) y "las cinco tareas" (`:103`), cuando `routes/console.php` programa 6 (7 tras F5-04);
  - los requisitos (`:61-64`) no piden `IGDB_CLIENT_ID` ni `IGDB_CLIENT_SECRET`, que solo aparecen en §6 (`:117`);
  - §6 y §7 dicen "con producción ya sembrada (§5)";
  - el *push* a `main` despliega Vercel al instante (`deploy.sh:7`).
  
  `deploy/README.md:264` también dice "las cinco tareas", y `:282-290` dice que "la duración de la importación nueva se anotará en la F1-11".
- **TR-H9:** `.claude/settings.json:9-10` permite sin preguntar `git switch *` y `git merge --no-ff *`, y por tanto `git switch main && git merge --no-ff rediseno-fase-0`. El `deny` (`:12`) solo cubre `push`, `deploy.sh` y `ssh`.
- **Log de moderación:** el canal `moderation` escribe en un fichero de `storage/logs` y en producción `LOG_CHANNEL=stderr`. Hay que confirmar que el volumen es persistente: `compose.prod.yml:28` monta `storage-logs` en `app`; comprueba también `worker` y `scheduler`.

**Pasos:**
1. **Un solo procedimiento:** funde §5, §6 y §7 de `produccion.md` en "§5. *Runbook*: paso a Kudos 2.0 (fases 0–4)", que ejecuta el humano en F5-16 (D7). Orden:
   1. variables en `Backend/.env.production`: `TMDB_API_TOKEN`, `IGDB_CLIENT_ID`, `IGDB_CLIENT_SECRET`, `CATALOG_USER_AGENT`, `CATALOG_IMPORT_LIMIT`, `LEGAL_CONTACT_EMAIL`, `SEED_ADMIN_*` y las de Vercel (cotejadas con `.env.production.example` y §3);
   2. **pausar el despliegue automático de Vercel** (en el panel de Vercel; el *runbook* indica dónde y cómo comprobarlo);
   3. copias de seguridad (base de datos e imágenes);
   4. *push* a `main` (lo hace el humano);
   5. `deploy.sh`;
   6. parar el worker y el scheduler, `migrate:fresh --seed --force` y limpiar el volumen: `items/*`, `proposals/*`, `avatars/*` y **`categories/*`** (D1: ya no hay portadas de categoría);
   7. `cache:clear` y arrancar el worker y el scheduler;
   8. `catalog:fetch-new --all` y la carga de destinos (`--category=destinos`, en el proceso del comando);
   9. comprobaciones;
   10. **reanudar Vercel** y comprobar que la web nueva apunta a la API nueva.
2. **Coherencia con F5-07:** si F5-07 cambió el comando del worker (`--timeout`) o `retry_after`, el *runbook* lo refleja.
3. **Comprobaciones:**
   - `/api/categories` devuelve las **4** categorías activas en orden (`peliculas`, `series`, `videojuegos`, `destinos`), con `image = null`;
   - `schedule:list` muestra el número real de tareas (`grep -c "Schedule::" Backend/routes/console.php`: 6 en `bdb7adc`, 7 tras F5-04);
   - cola vacía y sin fallos;
   - recuento por categoría;
   - la web enseña las 4 categorías con atribuciones.
   
   Los resultados se anotan en la ficha de F5-16.
4. **`deploy/README.md`:** actualiza `:264` (número de tareas) y `:282-290` (la duración se anota en F5-16, no en F1-11). Revisa también `:173`.
5. **Log de moderación:** confirma con `compose.prod.yml` que `storage/logs` es persistente en los servicios que escriben en él. Si no lo es, anótalo como requisito del *runbook* (no se toca producción, R10).
6. **`.claude/settings.json`:** añade a `deny` `"Bash(git switch main*)"`, `"Bash(git checkout main*)"` y `"Bash(git merge * main*)"`. Comprueba que el flujo normal (`git switch rediseno-fase-0`, `git merge --no-ff fase-5/...`) sigue permitido.
7. **Enlaces:** la ficha de F1-11 ya está `bloqueada` y remite a F5-16 (F5-00). Comprueba que `produccion.md` y `deploy/README.md` no la citan como pendiente.

**Restricciones:** no se ejecuta nada contra producción ni el VPS, y no se ejecuta `deploy.sh` (R10).

**Riesgo:** bajo en el repositorio; alto si no se hace.

**Hecho cuando:**
- El *runbook* se ha revisado contra el código: el número de `Schedule::`, las migraciones `activate_*` (4 categorías), las variables de `.env.production.example` (todas las que necesita el *runbook* están en §3) y las rutas del volumen.
- `grep -n "F1-11\|cinco tareas\|solo .peliculas. y .series." docs/infra/produccion.md deploy/README.md` no da resultados obsoletos.
- `.claude/settings.json` es JSON válido (`python3 -m json.tool`).
- El orden del *runbook* queda señalado en **Notas** para que lo valide el humano.

**Notas (F5-13):**
- **Archivos tocados:** `docs/infra/produccion.md` (§5, §6 y §7 sustituidas por un único §5; §1–§4 intactas), `deploy/README.md` (siembra inicial, enlace al *runbook*, espacio de copias, tareas programadas y "Duración de la siembra") y `.claude/settings.json` (3 `deny` nuevos). No hay código ni tests: el CI no cambia.
- **Orden del *runbook* (para validar):** 1 variables (con `diff` de nombres contra `.env.production.example`, sin mostrar valores) → 2 pausar Vercel → 3 copias de la base y de las imágenes → 4 *push* a `main` (humano) → 5 `deploy.sh` → 6 parar worker y scheduler, `migrate:fresh --seed --force` y vaciar `items/*`, `proposals/*`, `avatars/*` y `categories/*` → 7 `cache:clear` y arrancar worker y scheduler → 8 `catalog:fetch-new --all --limit=300` y `--category=destinos --limit=3000` → 9 comprobaciones (categorías, 7 tareas, cola, recuentos, descripción por fuente, volumen `storage-logs`) → 10 reanudar Vercel. Dos puntos a validar: `deploy.sh` migra los datos heredados **antes** de `migrate:fresh` (si falla en `migrate`, se sigue con el paso 6 y al final `dc up -d --remove-orphans`), y el método de pausa de Vercel.
- **Pausa de Vercel:** Settings → Environments → Production, desactivar "Auto-assign Custom Production Domains": el *push* construye el despliegue, pero no lo asigna a `kudos.dcerdan.es` hasta promoverlo (Deployments → ⋯ → Promote). No sirve el "Ignored Build Step" del panel, porque lo anula el `ignoreCommand` de `Frontend/vercel.json`. Se comprueba con el nombre del *bundle* (`curl` + `grep -o 'assets/index-…js'`) antes y después. Las rutas del panel de Vercel deben confirmarse en la F5-16.
- **Discrepancias (R1):** la ficha da 6 tareas en `bdb7adc` y 7 tras la F5-04, y `routes/console.php` tiene 7 `Schedule::`, que son las que listan el *runbook* y `deploy/README.md` (y la purga de tokens no encola: es un `DELETE`). `.claude/settings.json` ya no permitía `git merge --no-ff *` (la ficha cita `:9-10`), pero sí `git switch *`: los `deny` nuevos cubren `switch`/`checkout` a `main` y `merge` con `main` como argumento. `storage-logs` **es persistente**: es un volumen con nombre (`compose.prod.yml:158`) montado por el ancla `x-laravel` en `app`, `worker` y `scheduler`, así que no hace falta ningún requisito nuevo; `LOG_CHANNEL=stderr` solo afecta al canal por defecto, no a `moderation` ni `security`. El worker no cambió tras la F5-07 (`retry_after` 180) y no hay variables nuevas; todas las del paso 1 están en `.env.production.example`, y en §3 salvo `SEED_ADMIN_*`, que son anteriores.
- **Salvaguardas de `main`:** los patrones nuevos no coinciden con `git switch rediseno-fase-0`, `git switch -c fase-5/…` ni `git merge --no-ff fase-5/…`, que siguen permitidos. Solo se razonó sobre los patrones y se validó el JSON: no se probó `git switch main`, porque con los permisos sin recargar habría cambiado de rama de verdad.
- **Enlaces (paso 7 de la ficha):** `produccion.md` y `deploy/README.md` ya no citan la F1-11 (remiten a la F5-16), y `grep -rn "produccion.md.*§[67]" docs deploy` solo da menciones históricas en la ficha de la F4-01 y en esta cabecera ("Lee: §3 y §5–§7", que se deja como estaba). `docs/README.md` sigue describiendo `produccion.md` como "*runbook* del reset", que no es falso y no se ha tocado (R6).
- **Desviaciones del plan:** ninguna.
- **Comprobación "falla antes":** no aplica (tarea solo de documentación y configuración). Verificación textual: los `grep` de "Hecho cuando" salen vacíos, `grep -c "Schedule::"` da 7, `python3 -m json.tool` da OK y `grep -n "^## " docs/infra/produccion.md` termina en `## 5.`.

---

## F5-14 · Documentación lista para `main` (DOCS)

**Depende:** F5-01…F5-13, F5-00 (D3, D9) · **Cierra:** TR-H4, TR-H5, TR-H6, TR-H7, TR-H10 y la parte documental de FE-C6

**Hallazgos:**
- **TR-H4:** `README.md:126-127`, `Backend/README.md:148` y `:231-232` enlazan a `Backend/docs/api-contract.md` y `api-reference.md`, que solo existen en local: `Backend/.gitignore:25` ignora `/docs` entero.
- **TR-H5:**
  - `docs/README.md:3` ("`docs/` solo existe en ella") y `:9` ("Siempre: guia-agentes.md");
  - `README.md:9` ("Kudos 2.0 en curso…");
  - `AGENTS.md:10` y `docs/guia-agentes.md:28,37` hablan de `rediseno-fase-0` como rama base.
- **TR-H6:**
  - `README.md:116` dice "El frontend no tiene tests" (existen `Frontend/tests/seo/`);
  - al árbol de `README.md:35-86` le faltan `app/Catalog/`, `app/Support/`, `Frontend/api/`, `Frontend/tests/` y `Frontend/scripts/`;
  - `Backend/README.md:26` (comandos), `:46-121` (módulos) y `:76-78` (kudos por "primer voto") están desfasados;
  - `Frontend/README.md:5` dice "Esqueleto base".
- **TR-H7:** `.github/workflows/docs.yml:31` usa `-d ./Backend/app/Repositories`, que no existe, y `:23-35` no incluye `app/Catalog`, `Actions`, `Jobs`, `Console`, `Support` ni `Notifications`. Usa `actions/checkout@v4`, mientras que `tests.yml` usa `@v7`.
- **TR-H10:**
  - `docs/backend/testing.md:26` (*fixtures*: faltan `igdb/`, `steam/` y `commons/`), `:84` (factorías: faltan `ItemComment`, `ListItem`, `Report` y `UserList`) y `:132` (falta `pnpm test:seo`);
  - `docs/backend/arquitectura.md:14` (lista 5 de las 15 Actions) y `:17` (Jobs);
  - la trampa 7 (`:137`) está resuelta y no lo dice.
- **FE-C6:** `docs/frontend/arquitectura.md` §1 no menciona `app/` y dice que "cada página tiene su hook" y que no hay clases sin definir.

**Pasos:**
1. **D9:**
   - `Backend/.gitignore` ignora solo `/docs/api`;
   - revisa `Backend/docs/api-contract.md` contra el código (formato y códigos de error de F5-04; rutas actuales) y versiónalo;
   - `api-reference.md` se versiona solo si está al día; si no, se retira y los enlaces apuntan al contrato y a `docs/backend/arquitectura.md`;
   - `Kudos.drawio.xml`: por defecto no se versiona (anota la decisión).
2. **D9, `docs.yml`:** `-d ./Backend/app` (con `--ignore` si hace falta), `actions/checkout` y el resto de acciones a la versión de `tests.yml`. Actualiza la trampa 12 de `arquitectura.md`. No se ejecuta en el CI hasta el *push* a `main`, así que se valida su sintaxis.
3. **D3:**
   - `docs/README.md` se reescribe como índice para personas: arquitectura, puesta en marcha, producción, integraciones y legal, con una sección "Proceso de desarrollo" que enlaza la guía de agentes y el roadmap;
   - `docs/roadmap/README.md` recibe un aviso de "plan cerrado: histórico de Kudos 2.0" (las fichas no se mueven, porque el código las cita unas 450 veces).
4. **READMEs:** el raíz, `Backend/` y `Frontend/` describen el código actual y enlazan a `docs/` en vez de duplicarla. Sin "en curso".
5. **Referencia técnica:** `testing.md` y `arquitectura.md` (backend y frontend) al día con lo hecho en F5-01…F5-12.
6. **Rama base:** `AGENTS.md` y `docs/guia-agentes.md` usan `main` como rama base **a partir de la fusión** (redacción condicional: "hasta F5-16, `rediseno-fase-0`; después, `main`"), para que el ciclo siga funcionando hasta F5-16.

**Riesgo:** bajo.

**Hecho cuando:**
- Un comprobador de enlaces relativos sobre todos los `.md` versionados (extraer `](ruta)` y hacer `test -e` relativo al archivo) no da enlaces rotos.
- `git grep -n "solo existe en ella\|en curso\|no tiene tests\|Esqueleto base\|app/Repositories" -- ':!docs/roadmap'` no da resultados (el roadmap histórico queda fuera).
- `api-contract.md` está versionado y coincide con F5-04 (`not_found`, `too_many_requests`, `method_not_allowed`, `server_error`).
- `docs.yml` es YAML válido.

**Notas (F5-14):**
- **Archivos tocados:** `Backend/.gitignore` (`/docs` pasa a `/docs/api` y `/docs/Kudos.drawio.xml`), `Backend/docs/api-contract.md` (ahora versionable), `.github/workflows/docs.yml`, `README.md`, `Backend/README.md` (reescrito), `Frontend/README.md`, `docs/README.md` (reescrito como índice), `docs/roadmap/README.md` (aviso de plan cerrado), `docs/backend/testing.md`, `docs/backend/arquitectura.md`, `docs/frontend/arquitectura.md`, `AGENTS.md` y `docs/guia-agentes.md`. No hay código ni tests nuevos (ni PHP ni JS, R6): el CI no cambia.
- **Decisiones del plan (para validar):** el `git grep` se acota a `2.0 en curso`, porque los demás "en curso" son legítimos (el estado del tablero, `compose.prod.yml:51`, un mensaje de `ImportCatalogItemOnDemandAction` y `pipeline-catalogo.md:173`); `api-reference.md` se retira (desfasado) con copia en `.claude/ciclo/F5-14/`; `Kudos.drawio.xml` se ignora con su propia línea; la rama base condicional ("hasta F5-16, `rediseno-fase-0`; después, `main`") solo está en `AGENTS.md` y la guía, y R11, `.claude/agents` y `.claude/skills` se actualizan en F5-16.
- **Discrepancias del contrato corregidas (R1):** faltaban `invalid_signature`, `invalid_hash`, `method_not_allowed`, `server_error` y `catalog_unavailable` (y los de 404 y 429 sin matices); §3 solo hablaba de `vote`/`skip` (el código: `vote|want|not_interested`, con `skip` normalizado) y de `PUT` "solo la nota" (ahora cambia el tipo, que es opcional; `vote` → `vote` cambia la nota sin kudos); `my-votes` filtra por `category_slug`, no por `category_id`; `verify-email` solo exige `signed`, sin sesión, y su mensaje era otro. Se añaden §6 (grupos de rutas) y §7 (cambios respecto a la API anterior). Se quita la cita `(F0-21)`. `next-item` excluye cualquier tipo de interacción, no solo `vote` y `skip`.
- **Riesgo:** `docs.yml` solo se ejecuta al hacer *push* a `main`, así que no se ha probado en el CI; se comprueba en la F5-16 (primer *push*).
- **Discrepancias en la referencia técnica:** `docs.yml` tenía 13 `-d` (con `app/Repositories`, que no existe) y dejaba `.nojekyll` fuera del artefacto; ahora usa `-d ./Backend/app`, `checkout@v7` y `.nojekyll` en `Backend/docs/api`. Hay 16 Actions (no 15), 12 Services y 4 Jobs en `Jobs/Catalog/`. Las líneas de la ficha y del plan (`arquitectura.md:14`, `:15`, `:17`) estaban movidas: la Action, el Service y el Job están en las líneas 12, 13 y 17.
- **Pendiente de F5-08:** el comentario de `Frontend/src/pages/legal/PrivacyPage.jsx:8` ("texto aprobado el 2026-11-01") no se toca (texto legal, guía §6): el humano decide si la fecha sigue valiendo.
- **Desviaciones del plan:** (1) el plan pedía "El frontend no tiene tests de la SPA", pero eso coincide con el `git grep "no tiene tests"` de su propia verificación; el `README.md` dice "El frontend no incluye tests de la SPA". (2) La trampa 7 de `arquitectura.md` dice ahora "`phpunit.xml` usaba SQLite" (pasado), porque ya no es cierto. (3) El comando `python3 -c 'import yaml…; print(sorted(d))'` del plan falla con `TypeError` porque YAML 1.1 lee la clave `on` como `True`; se ejecutó con `sorted(map(str, d))`.
- **Comprobación "falla antes":** el comprobador de enlaces daba 2 rotos sobre `rediseno-fase-0` (`README.md` → `Backend/docs/api-contract.md` y `api-reference.md`; `enlaces-antes.txt`) y 0 después (`enlaces-despues.txt`). El `git grep` acotado sale vacío y `git check-ignore` confirma `Backend/docs/api/` y `Kudos.drawio.xml` ignorados.

---

## F5-15 · Formato con Pint y controles de CI (INFRA)

**Depende:** F5-14, F5-00 (D4) · **Cierra:** BE-R18, TR-H8 y el Pint pendiente del catálogo

**Hallazgos:** `sail pint --test` falla en 180 de 399 archivos PHP (65 con tabuladores; p. ej. `app/Http/Middleware/EnsureUserIsAdmin.php:21-39`, `DailyRewardController.php:40,56-58` y `bootstrap/app.php:37`), entre ellos `config/catalog.php` y los jobs heredados. El CI (`.github/workflows/tests.yml:63-64`) no comprueba formato ni que las migraciones sean reversibles.

**Pasos:**
1. Con todo lo demás de la fase ya fusionado, `sail test` en verde y anota el número de tests.
2. `sail pint` sobre todo `Backend/` (con la configuración por defecto: no hay `pint.json`), en un **único commit** `General: formato con Pint`, sin ningún cambio de lógica (excepción a R6, D4).
3. `sail test` en verde otra vez, con el mismo número de tests.
4. Segundo commit: `.git-blame-ignore-revs` en la raíz con el hash del commit de formato y un comentario.
5. `tests.yml`:
   - paso `vendor/bin/pint --test` en el job del backend;
   - paso `php artisan migrate:fresh && php artisan migrate:rollback && php artisan migrate` contra la base del job (la `testing` del servicio de PostgreSQL), antes de los tests.
6. Documenta en `docs/backend/testing.md` §7 los pasos nuevos del CI, y en la guía, que R6 deja de aplicar al formato tras F5-15 (Pint se ejecuta sobre los archivos tocados).

**Riesgo:** nulo en la lógica y alto en conflictos. Por eso va la última y no puede haber ninguna rama de tarea abierta.

**Hecho cuando:**
- `sail pint --test` termina con 0.
- `sail test` en verde antes y después, con el mismo número de tests.
- `git show --stat -w <hash>` del commit de formato apenas tiene cambios (solo espacios y orden de `use`), y no toca nada fuera de `Backend/`.
- `.git-blame-ignore-revs` contiene el hash.
- El *workflow* es YAML válido y sus pasos funcionan en local: `pint --test` y el ciclo de migraciones contra `testing`, con los comandos de la guía §3.

**Notas (F5-15):**
- **Archivos tocados:** 182 PHP de `Backend/` (`app` 114, `tests` 40, `database` 15, `config` 8, `routes` 3, `bootstrap` 2; solo los que cambia Pint, sin `pint.json`) en el commit de formato; `.git-blame-ignore-revs` (nuevo, el integrador sustituye el marcador `HASH_COMMIT_FORMATO` por el hash del commit de formato); `.github/workflows/tests.yml` (job `backend`: pasos `vendor/bin/pint --test` tras `composer install` y `migrate:fresh` → `migrate:rollback` → `migrate` con `DB_DATABASE: testing` y `CACHE_STORE: array` antes de los tests, más la cabecera); `docs/backend/testing.md` §7 y `docs/guia-agentes.md` (R6 y las excepciones). No hay tests nuevos.
- **Antes y después:** `sail test` da `Tests: 958 passed (4552 assertions)` antes del formato, después del formato y al terminar. `sail pint --test` falló en 182 archivos (`pint-antes.json`) y ahora termina con 0. `git diff --name-only -- 'Backend/*.php'` da 182, igual que antes; `git status --porcelain | grep -v '^ M Backend/.*\.php$'` solo muestra lo de los pasos 4, 5 y 7 (más `docs/roadmap/README.md`, que ya venía modificado del tablero).
- **Residuo con `git diff -w --ignore-blank-lines`:** 91 archivos, 169 inserciones y 162 borrados, todo no funcional. (a) Imports y traits: 128 líneas `use` movidas por `ordered_imports`; `ordered_traits` en 36 archivos (p. ej. `User.php`: `use HasApiTokens, HasFactory, HasRoles, HasUuids, Notifiable;`, mismo conjunto de traits); `no_unused_imports` borra 10 `use` que no se usan (`Str` en `ReviewProposalAction`, `Auth` en `AuthenticatedSessionController`, `Category` y `ValidationRule` en cuatro Form Request, `HasFactory` en `KudosTransaction`, `VoteFactory` en `Vote`, `WithoutModelEvents` en `RoleSeeder`). (b) FQCN pasados a `use` (`fully_qualified_strict_types`): `bootstrap/providers.php`, `config/auth.php`, `catalog.php`, `permission.php`, `sanctum.php`, `NotificationResource` y `InAppNotificationsTest`; el valor de cada `::class` es el mismo. (c) `@return` superfluos borrados (unos 40, `no_superfluous_phpdoc_tags`) y líneas `*` de separación en docblocks. (d) Comas finales (`trailing_comma_in_multiline`). (e) `new X()` pasa a `new X` (`new_with_parentheses`). (f) Comillas simples en `DatabaseSeeder` (`single_quote`). (g) Llaves: `if (…) return;` pasa a bloque `{}` (`control_structure_braces`) y `): bool\n{` a `): bool {`, y `{` en línea propia en `LaravelMediaStorage` (`braces_position`, `function_declaration`). Ninguno cambia la lógica.
- **Decisiones del plan (para validar):** la configuración por defecto de Pint (D4) acepta estos *fixers* que no son solo espacios; la suite igual es la red. `.claude/agents/kudos-ejecutor.md:20` y `kudos-planificador.md:103` siguen diciendo "imita los tabuladores" y "sin Pint en archivos ajenos": no se tocan aquí (son configuración de los agentes) y conviene que el humano los cambie a `sail pint --dirty`. La fusión debe ser un *merge commit* para que el hash del commit de formato se conserve.
- **Discrepancias con la ficha (R1):** decía 180 de 399 archivos y son 182 de 435; "solo espacios y orden de `use`" no es cierto (ver el residuo de arriba).
- **Comprobación "falla antes":** no hay test que falle: `pint --test` falla antes (182 archivos) y pasa después. El ciclo `fresh`/`rollback`/`migrate` contra `testing` termina con 0 en los tres comandos (el `down()` de todas las migraciones funciona). El `yaml.safe_load` de `tests.yml` da `ok`. Los dos pasos nuevos del CI se han probado en local, pero no en GitHub Actions: lo comprueba el CI del PR.
- **Desviaciones del plan:** ninguna.
- **Ronda de correcciones 1:** el paso de migraciones del CI fallaba sin Redis (la migración de permisos limpia la caché y `.env.example` usa `CACHE_STORE=redis`); se añade `CACHE_STORE: array` al `env` del paso, probado en local con `REDIS_HOST` inalcanzable. Se corrige también la referencia `tests.yml:115` de `testing.md` §7.

---

## F5-24 · Categoría inexistente con la 404 común (FE)

**Depende:** F5-15 · **Cierra:** —

**Contexto:** RC-12 y RD-01 vieron que una URL de un solo tramo que no existe (p. ej. `/ruta-que-no-existe`) la captura `/:categorySlug` (`Frontend/src/routes/routes.jsx:61`) y pinta «Categoría no encontrada» con un `FeedbackState`, en lugar de la 404 de `ErrorState`. Las URL de dos o más tramos sí llegan a `*` → `/404`.

**Pasos:**
1. En `CategoryPage`, cuando `state.showNotFound`, se pinta la misma 404 que `/404` (o se redirige con `replace`), con un solo `h1`, el *kicker* «Error 404» y «Volver al inicio».
2. Ninguna consulta extra: se mantiene lo de RA-03 (sin consultas inútiles para una categoría inexistente).
3. `ExplorePage`, `VotePage` y `NewProposalPage` con un `categorySlug` inexistente se comportan igual.

**Hecho cuando:**
- Un script de Playwright comprueba que `/ruta-que-no-existe`, `/ruta-que-no-existe/explore` y `/ruta-que-no-existe/vote` muestran la 404, y que falla antes del cambio.
- El script de RA-00 con `--themes all` pasa sobre esas rutas.
- `pnpm build`, `check:classes` y `test:seo` en verde.

**Notas (F5-24):**
- **Archivos tocados:** `Frontend/scripts/visual-check.mjs` (opción por ruta `expectText`: valida, comprueba el `innerText` sin distinguir mayúsculas, `missingText` en `report.json`, columna `texto` y detalle de fallos); `useCategoryQueries.js` (`useNextCategoryItem` y `useCategoryDetail` no reintentan un 404); `useCategoryPage.js` y `CategoryPage.jsx` (`<ErrorPage />` en lugar del `FeedbackState`; fuera `useNavigate`, `handleGoHome`, `Telescope` y `FeedbackState`); `useExplorePage.js` y `ExplorePage.jsx` (la existencia sale de `useCategories()`, los ítems solo con `enabled: !!category`, `showNotFound` y `<ErrorPage />`); `useVotePage.js` y `VotePage.jsx` (`isNotFound` si `next-item` da 404); `NewProposalPage.jsx` (`<ErrorPage/>` si el detalle da 404; el resto de errores siguen yendo a `/`); `docs/frontend/arquitectura.md` §5 (fila «Categoría inexistente» y viñeta de verificación visual) y `Frontend/README.md` (`--routes`). No hay tests de la SPA (arquitectura.md §5): la comprobación es Playwright con `rutas-404.json` (en `.claude/ciclo/F5-24/`, ignorado por git).
- **Decisiones del plan (para validar):** la 404 se pinta en la misma URL, sin redirigir a `/404`. Explore espera a la lista de categorías (cacheada 24 h y compartida) antes de pedir los ítems: en una carga directa son dos peticiones en serie, pero no se piden ítems de un slug inexistente. Si falla `GET /categories`, Category y Explore lo tratan como «no existe» (ya lo hacía `CategoryPage`). Vote y NewProposal no usan `useCategories()` porque `useCreateVote` invalida `['categories']` y la lista se volvería a pedir tras cada voto; basta el 404 de la consulta que ya hacían.
- **Discrepancias con la ficha (R1):** `/ruta-que-no-existe/vote` no daba la antigua «Categoría no encontrada», sino `EmptyVoteState`; `explore` daba un 422 de `/items` y «Problemas de conexión»; `proposals/new` redirigía a `/`. La ficha solo describía el caso de `CategoryPage`.
- **Comprobación "falla antes":** con `rutas-404.json` (cuatro rutas inexistentes con `expectText` «Error 404» y «No encontramos esta página» y tres de regresión), antes del cambio el check sale con código 1: 8 de 14 filas `FALLA` (las cuatro rutas inexistentes a 360 y 1440 px, `missingText` con los dos textos; explore además con un 422 en consola, y vote/propuesta sin `h1`). Después: código 0, 14 de 14 `OK` (un `h1`, sin errores de consola, el 404 esperado de vote y propuesta en `expectedConsole`); con `--themes all` (3 anchos × 8 temas × 7 rutas): 168 comprobaciones, 0 con fallos. Revisadas las capturas de `/ruta-que-no-existe/explore` (404) y de `/peliculas/explore` y `/peliculas/vote` (como antes). `pnpm build`, `check:classes` (586 clases) y `test:seo` (45 pasan) en verde.
- **Desviaciones del plan:** ninguna.

## F5-25 · Recompensa diaria con StrictMode (FE)

**Depende:** F5-15 · **Cierra:** —

**Contexto:** RC-14 y RD-01 confirmaron que, en desarrollo y con `React.StrictMode`, el modal de la recompensa diaria nunca se abre. En `Frontend/src/hooks/users/useDailyRewardCheck.js`, el doble montaje de StrictMode da de baja el observador de `useMutation`, el `onSuccess` pasado a `mutate` no llega a ejecutarse y el candado `checkedUserId` impide repetir la llamada. La recompensa se cobra en el backend, pero el usuario no ve el modal. En producción no hay doble montaje, pero el mismo fallo aparecería si el componente se desmonta antes de que llegue la respuesta. Hoy, para medir esas pantallas, hay que quitar StrictMode a mano de `main.jsx`.

**Pasos:**
1. El resultado del cobro se trata en un sitio que no dependa de que el observador siga suscrito: el `onSuccess` de `useClaimDailyReward` (en `useMutation`) o el estado de la mutación (`data`/`isSuccess`) en lugar del callback de `mutate`.
2. El candado sigue impidiendo un segundo `POST /profile/daily-claim` en la misma sesión.
3. No cambia el contrato de la API ni el aspecto del modal (RC-14).

**Hecho cuando:**
- Con `StrictMode` activo, un script de Playwright (con la respuesta simulada y el reloj fijo de `visual-check.mjs`) comprueba que el modal aparece y que solo sale un `POST /profile/daily-claim`; falla antes del cambio.
- Las rutas `recompensa-*` de RC-14 pasan con `--themes all` sin tocar `main.jsx`.
- `pnpm build`, `check:classes` y `test:seo` en verde.

**Notas (F5-25):**
- **Archivos tocados:** `Frontend/src/hooks/users/useDailyRewardCheck.js` (la respuesta se trata en la promesa de `mutateAsync`, con `claimDailyReward` en las dependencias del efecto); `Frontend/scripts/visual-check.mjs` (opción por mock `expectCalls`: valida, cuenta solo las peticiones que el mock responde, `callMismatches` en `report.json`, columna `peticiones` y detalle de fallos); `Frontend/README.md` (`--routes`) y `docs/frontend/arquitectura.md` §5 (viñeta de verificación visual). `main.jsx` y `useClaimDailyReward` no cambian. No hay tests de la SPA (arquitectura.md §5): la comprobación es Playwright con `rutas-recompensa.json` (en `.claude/ciclo/F5-25/`, ignorado por git): `recompensa-caja`, `recompensa-premio` y la nueva `recompensa-una-peticion` (sin `click`, espera «Toca para abrir»), las tres con `expectCalls: 1`.
- **Decisiones del plan (para validar):** se usa la promesa de `mutateAsync` en lugar de las dos vías de la ficha, porque no depende de los observadores y `useClaimDailyReward` no cambia de firma. Un desmontaje real antes de la respuesta sigue sin mostrar el modal (el estado es local), pero los kudos y la racha sí se actualizan y no se repite el POST. `visual-check.mjs` gana `expectCalls`.
- **Discrepancias con la ficha (R1):** la segunda opción del paso 1 (leer `data`/`isSuccess`) no funciona: en query-core 5.100.13 la limpieza de StrictMode da de baja el observador de la mutación y, al volver a suscribirse, no se reengancha, así que `data`/`isSuccess` del resultado de `useMutation` también se pierden. Y el candado ya impedía hoy un segundo POST: la comprobación mide 1 petición también antes del cambio.
- **Comprobación "falla antes":** con el check de `visual-check.mjs` ya hecho y el hook sin cambiar, `--widths 1440` sale con código 1: `recompensa-caja` y `recompensa-premio` dan error al pulsar el `[role="dialog"]` (timeout de 10 s) y `recompensa-una-peticion` no encuentra «Toca para abrir»; las tres con 1 petición contada. Después del cambio: código 0, 3 de 3 `OK`; con `--themes all` (3 anchos × 8 temas × 3 rutas): 72 comprobaciones, 0 con fallos. Revisada la captura de `recompensa-premio` (modal abierto con multiplicador y récord). Un `expectCalls: 2` temporal hace fallar la fila con «peticiones simuladas: POST **/api/profile/daily-claim: 1 peticiones (se esperaban 2)». `pnpm build`, `check:classes` (586 clases) y `test:seo` (45 pasan) en verde; `git diff rediseno-fase-0 -- Frontend/src/main.jsx Frontend/src/hooks/users/useUserMutations.js` vacío.
- **Desviaciones del plan:** ninguna.

## F5-26 · Capturas fuera del repositorio (INFRA)

**Depende:** F5-15 · **Cierra:** —

**Contexto:** `docs/redesign/capturas/` versiona 311 capturas WebP (unos 21 MB): las 113 de la auditoría (RA-01) en la raíz y las 198 finales de RD-01 en `final/`. El humano decide (2026-12-01) sacarlas del repositorio y guardarlas solo en local, para que no siga creciendo. Las de la maqueta (`docs/redesign/mockups/capturas/`, 72 archivos, 6,4 MB) **se quedan**, porque son la referencia de diseño que citan las fichas. La historia de git no se reescribe: lo que ya está en ella se queda.

**Pasos:**
1. `git rm -r --cached docs/redesign/capturas` (los archivos siguen en el disco) y `docs/redesign/capturas/` en `.gitignore`.
2. Los enlaces a esas capturas (`docs/redesign/plan.md`, `docs/roadmap/fase-r-rediseno.md` y los que salgan con `grep`) pasan a texto sin enlace que diga que están en local, fuera del repositorio. Las fichas cerradas solo se tocan en esos enlaces.
3. Si la guía, la skill `/ciclo-tareas`, los agentes o `Frontend/README.md` piden versionar capturas, se cambia: las capturas de una comprobación visual van a `.claude/ciclo/<ID>/capturas/` o a otra carpeta ignorada, nunca a un commit.

**Hecho cuando:**
- `git ls-files docs/redesign/capturas` sale vacío y las 311 capturas siguen en el disco.
- Ningún enlace de Markdown apunta a `docs/redesign/capturas/` (`grep`).
- `docs/redesign/mockups/capturas/` no cambia.

**Notas (F5-26):**
- **Archivos tocados:** `.gitignore` (sección `# --- DOCUMENTACIÓN ---` con `/docs/redesign/capturas/` y un comentario con el porqué); `docs/redesign/auditoria.md` (la frase de la intro dice que las capturas están en local, fuera del repo, y los 26 enlaces pasan a su nombre de archivo en código: 23 líneas cambiadas); `docs/redesign/plan.md` (líneas 40 y 198, sin enlace); `docs/roadmap/fase-r-rediseno.md` (una frase al paso 6 de RD-01); `Frontend/README.md` (ejemplo de `--out`). Los 311 archivos de `docs/redesign/capturas/` se sacan del índice con `git rm -r --cached` (el borrado lo hace el integrador, ver Desviaciones). No hay código ni tests nuevos: las comprobaciones son las del plan (`git ls-files`, `find`, `git check-ignore`, `git grep`, `diff -r`).
- **Copia de seguridad y restauración:** antes de tocar nada se copió la carpeta a `.claude/ciclo/F5-26/capturas-respaldo/` (311 archivos, `diff -r` vacío). Al traer el commit de borrado con `git pull`, git quita los archivos del disco; para recuperarlos: `cp -a .claude/ciclo/F5-26/capturas-respaldo/. docs/redesign/capturas/ && find docs/redesign/capturas -type f | wc -l` (tiene que dar 311).
- **Decisiones del plan (para validar):** la copia de seguridad va a una carpeta ignorada y se restaura a mano; cualquier otro clon pierde los archivos del disco al traer este cambio (si los quiere, que los copie antes). En `Frontend/README.md` el ejemplo `--out ./capturas` pasa a `.claude/ciclo/<ID>/capturas`, porque `./capturas` en la raíz no estaba ignorada y sus capturas podían acabar en un commit.
- **Discrepancias con la ficha (R1):** `docs/roadmap/fase-r-rediseno.md` no tenía enlaces a estas capturas, solo rutas en código; se añade una frase a la instrucción de RD-01 (línea 889) y las Notas cerradas (líneas 898 y 904) no se tocan. La guía, `SKILL.md` y los agentes no piden versionar capturas. Los enlaces de la ficha estaban en `auditoria.md` y `plan.md`, no en `fase-r-rediseno.md`.
- **Comprobación "falla antes":** con la rama sin tocar, el `git grep` de enlaces a `capturas/` daba 25 líneas con enlace; ahora no da ninguna. `git check-ignore` solo da 0 con `--no-index` mientras los archivos sigan en el índice (git no informa de ignorados que están versionados).
- **Desviaciones del plan:** el paso 2 (`git rm -r --cached`) no lo ha ejecutado el ejecutor, porque su regla le prohíbe tocar el índice. Debe ejecutarlo el integrador antes del commit de Infra.

## F5-27 · Legal: §7 aprobada y rotación de logs garantizada en el código (INFRA, LEGAL)

**Depende:** F5-15 · **Cierra:** —

**Contexto:** el humano aprueba el 2026-12-01 la §7 de la política de privacidad (teselas de OpenStreetMap y fuente autoalojada, F5-08), que `docs/legal/cumplimiento.md` §4 da por pendiente. `/privacidad` promete que los registros del servidor se rotan (3 ficheros de 10 MB) y muestra un `<LegalPending>` para confirmarlo (`Frontend/src/pages/legal/PrivacyPage.jsx:70`), pero `Backend/compose.prod.yml` no tiene ningún bloque `logging`: hoy depende del `daemon.json` del VPS. El humano decide garantizarlo en el código. El correo de contacto legal lo elige el humano y va en la variable `LEGAL_CONTACT_EMAIL` del `.env.production` del VPS (paso 1 del runbook): **no se escribe en el repositorio**.

**Pasos:**
1. `Backend/compose.prod.yml`: `logging: {driver: json-file, options: {max-size: "10m", max-file: "3"}}` en todos los servicios que se quedan corriendo, con una extensión YAML (`x-logging: &default-logging`) para no repetirlo.
2. `PrivacyPage.jsx`: fuera el `<LegalPending>` de la rotación; el texto que ya hay se queda.
3. `docs/legal/cumplimiento.md` §4: la §7, aprobada el 2026-12-01; la rotación, garantizada en `compose.prod.yml`; solo queda el correo, que se pone en el paso 1 del runbook.
4. `docs/infra/produccion.md`: anota la rotación y que se aplica al recrear los contenedores (`docker compose up -d`). No se toca el VPS.

**Hecho cuando:**
- `docker compose -f compose.prod.yml config` (en local, con un `.env` de prueba si hace falta) es válido y muestra el `logging` en cada servicio.
- `grep -n LegalPending Frontend/src/pages/legal/PrivacyPage.jsx` no saca la rotación.
- `pnpm build` y `test:seo` en verde; `visual-check` de `/privacidad` sin fallos.

**Notas (F5-27):**
- **Archivos tocados:** `Backend/compose.prod.yml` (ancla `x-logging: &default-logging` antes de `x-laravel`; `logging: *default-logging` en `x-laravel`, que heredan `app`, `worker` y `scheduler`, y en `nginx`, `postgres` y `redis`); `Frontend/src/pages/legal/PrivacyPage.jsx` (fuera el `<LegalPending>` de la rotación y su import, y el comentario de cabecera cita la aprobación de la §7); `docs/legal/cumplimiento.md` §4; `docs/infra/produccion.md` §2. No hay tests nuevos: las comprobaciones son las del plan (`docker compose config`, `grep`, `pnpm build`, `test:seo`, `visual-check`).
- **Decisiones del plan (para validar):** la rotación se aplica también a `postgres` y `redis` (la ficha dice "todos los servicios que se quedan corriendo"); el comentario de `PrivacyPage.jsx` pasa a citar la fecha de aprobación de la §7. El texto visible de la §5 no cambia.
- **Comprobación "falla antes":** antes del cambio, `.logging` era `null` en los 6 servicios y `grep -n LegalPending` sacaba 3 líneas (5, 9 y 70). Ahora `config --format json | jq` da `{"driver":"json-file","options":{"max-file":"3","max-size":"10m"}}` en los 6 y el `grep` solo saca el comentario (línea 8).
- **Discrepancias con la ficha (R1):** `PrivacyPage.jsx` ya no tenía el `<LegalPending>` en la línea 70 sino que se quitó junto al `{' '}` anterior; el correo sigue como `<LegalPending>` dentro de `LegalContactEmail`. No se ha ejecutado nada contra el VPS.
- **Desviaciones del plan:** ninguna.

## F5-28 · Dependencias del backend con avisos de seguridad (BE)

**Depende:** F5-15 · **Cierra:** —

**Contexto:** `composer audit` (2026-11-28) da 15 avisos en 7 paquetes: `laravel/framework` (bajo), `symfony/http-foundation` (5), `http-kernel` (2), `mailer` (2), `mime` (medio), `routing` (3) y `yaml` (1). Varios tocan los *trusted proxies* y las cabeceras reenviadas, que importan detrás del nginx del VPS. Los 2 paquetes abandonados (`sebastian/code-unit*`) son de PHPUnit y no importan.

**Pasos:**
1. `sail composer update` de los paquetes afectados con `--with-dependencies`, a las versiones corregidas, sin saltos de versión mayor. Si alguno exige un salto mayor, se para y se pregunta.
2. Repasa el *changelog* de lo que cambie de versión menor en `laravel/framework` y Symfony por si toca algo que el proyecto use (proxies, colas, correo).

**Hecho cuando:**
- `sail composer audit` no da avisos (salvo los abandonados de PHPUnit, anotados en las Notas).
- `sail test`, Pint y el CI en verde.

**Notas (F5-28):**
- **Archivos tocados:** solo `Backend/composer.lock` (`composer.json` sin cambios; `composer validate` válido). Comando: `sail composer update laravel/framework symfony/http-foundation symfony/http-kernel symfony/mailer symfony/mime symfony/routing symfony/yaml --with-dependencies`. No hay tests nuevos: la tarea no cambia código de la aplicación, solo versiones; lo protege la suite completa (la de caracterización de F5-01 incluida) y el job `backend` del CI con `composer install` del lock nuevo.
- **`composer audit`, antes y después:** antes, 15 avisos en 7 paquetes y exit 1; ahora, "No security vulnerability advisories found." y solo la tabla de los 2 abandonados (`sebastian/code-unit` y `sebastian/code-unit-reverse-lookup`, de PHPUnit 11), así que `composer audit` sigue saliendo con exit 1 y `composer audit --locked --abandoned=report` da exit 0, igual que en F0-20. No se silencian ni se sube PHPUnit (fuera de alcance).
- **Versiones (de → a) de los 7 afectados:** `laravel/framework` v12.69.3 → v12.74.0; `symfony/http-foundation` v7.4.20 → v7.4.25; `http-kernel` v7.4.20 → v7.4.25; `mailer` v7.4.19 → v7.4.24; `mime` v7.4.19 → v7.4.24; `routing` v7.4.20 → v7.4.24; `yaml` v8.1.9 → v8.1.13. En total cambian 44 paquetes del lock (43 actualizaciones y 1 instalación nueva, `symfony/polyfill-time` v1.42.0), sin eliminaciones y **sin saltos de versión mayor**. Saltos menores dentro de la 8.x: `symfony/clock`, `css-selector`, `event-dispatcher` y `string` 8.0 → 8.2, y `translation` 8.0 → 8.1. Arrastran además `guzzlehttp/guzzle` 7.15.5 → 7.17.0, `nesbot/carbon` 3.14.2 → 3.15.1, `monolog` 3.12.1 → 3.13.0 y `ramsey/uuid` 4.9.4 → 4.10.0, entre otros.
- **Repaso de los cambios de versión (`gh`, solo lectura):** Laravel v12.70.0 a v12.74.0 (no hay etiqueta v12.71.0): validación (email conforme a RFC 5321, reglas `sometimes` anidadas y comodín con claves vacías, bypass de validación de archivos con campos vacíos que colisionan, normalización de entradas numéricas), escape de atributos en el correo Markdown; nada toca proxies, colas ni `throttle`. Symfony v7.4.21 a v7.4.25: v7.4.23 añade la lista de rangos privados utilizables como proxies de confianza y corrige `getBaseUrl()`, `UrlHelper` con `X-Forwarded-Prefix` y host en routing; v7.4.24 endurece routing (host con caracteres prohibidos, URLs generadas, redirecciones `//`) y el TLS del mailer (`require_tls`); v7.4.22 es la corrección de `mime`. Los arreglos de `RateLimiter`, `Messenger` y sesiones de Symfony no aplican: el proyecto limita con `throttle` de Laravel, usa la cola `database` y no usa esos componentes. De los CHANGELOG de `clock`, `event-dispatcher`, `translation` y `css-selector` (8.1 y 8.2) solo hay añadidos y un cambio incompatible de `AsEventListener::$priority` que el proyecto no usa. El proyecto mantiene `trustProxies(at: '*')` (`bootstrap/app.php`), sin `private_ranges`, y el correo va con `MAIL_MAILER=log` en producción: no hay que tocar código.
- **Proxies ya mitigados:** los avisos de cabeceras reenviadas (`X-Forwarded-*`) ya estaban mitigados en producción porque el nginx del host (`deploy/nginx/api.kudos.dcerdan.es.conf`) sobrescribe esas cabeceras; la actualización cierra el aviso en el código.
- **Verificación:** `sail artisan about` arranca con Laravel 12.74.0 y PHP 8.5.12; `sail pint --test` pasa; `sail test`: 974 passed (4636 assertions).
- **Comprobación "falla antes":** no aplica (no hay tests nuevos). El equivalente es el `composer audit` anterior (15 avisos, 7 paquetes) frente al actual (0 avisos).
- **Desviaciones del plan:** `sail composer update` escribió el lock pero no pudo reemplazar los archivos de `vendor/` (pertenecen a root: "Could not delete /var/www/html/vendor/symfony/deprecation-contracts/composer.json"). Se completó con `sail root-shell -c "composer install"` dentro del mismo contenedor, a partir del lock ya escrito; el resultado es el mismo que habría dado el update. `vendor/` no está en git.

## F5-29 · Dependencias del frontend con avisos de seguridad (FE)

**Depende:** F5-15 · **Cierra:** —

**Contexto:** `pnpm audit --prod` (2026-11-28) da 31 avisos, 14 altos: `axios` (≥ 1.18.0, y arrastra `follow-redirects` y `form-data`), `react-router` vía `react-router-dom` (≥ 7.18.0; uno es una redirección abierta con `\` en `<Link>`/`useNavigate`) y `zod` (≥ 4.6.6). El humano pide actualizar **todas** las dependencias con avisos, también las de desarrollo.

**Pasos:**
1. Sube las dependencias con avisos a las versiones corregidas, con el mismo formato de versión que ya usa `package.json`, y regenera `pnpm-lock.yaml` dentro de Docker. Sin saltos de versión mayor: si alguno lo exige, se para y se pregunta.
2. Repasa lo que cambie de `react-router` entre la versión actual y la nueva (rutas, `loader`, `useNavigate`).

**Hecho cuando:**
- `pnpm audit` (producción y desarrollo) no da avisos; si alguno no tiene arreglo sin salto mayor, queda justificado en las Notas.
- `pnpm build`, `check:classes` y `test:seo` en verde.
- `visual-check --themes all` sobre las rutas públicas y las de sesión sin fallos ni errores de consola.

**Notas (F5-29):**
- **Archivos tocados:** `Frontend/package.json` (4 líneas) y `Frontend/pnpm-lock.yaml`; `Frontend/src/` sin cambios. Comando, dentro de Docker y sin `--latest`: `pnpm update axios react-router-dom vite postcss react-router follow-redirects form-data nanoid source-map-js browserslist baseline-browser-mapping postcss-selector-parser @babel/core`. `package.json` conserva el formato `^` y solo cambian `axios` `^1.8.4` → `^1.21.1`, `react-router-dom` `^7.6.0` → `^7.18.7`, `vite` `^6.2.0` → `^6.4.6` y `postcss` `^8.5.3` → `^8.5.34`; el suelo del rango ya es la versión corregida. El lock conserva `packageManagerDependencies` y `pnpm install --frozen-lockfile` pasa. No hay tests nuevos: la tarea no cambia código de la aplicación; la protegen `pnpm build`, `check:classes`, `test:seo` y `visual-check`.
- **`pnpm audit`, antes y después:** el 2026-12-01 había **52 avisos** (3 bajos, 26 moderados, 23 altos), más que los 31 de la ficha (28-11): ya no eran solo `axios`, `react-router` y `zod`, también `vite`, `postcss` y varias transitivas. Ahora queda **1 aviso alto** (`zod`): `pnpm audit --prod` da solo ese, `pnpm audit --dev` da "No known vulnerabilities found" y `pnpm audit --ignore GHSA-mrhx-c7xc-m3w5` sale con código 0. Las auditorías (JSON) se guardaron en `.claude/ciclo/F5-29/audit-antes.json` y `audit-despues.json` (carpeta ignorada por git).
- **Versiones (de → a):** `axios` 1.16.1 → 1.21.1; `react-router` y `react-router-dom` 7.15.1 → 7.18.7; `vite` 6.4.2 → 6.4.6; `postcss` 8.5.15 → 8.5.34. Transitivas: `follow-redirects` 1.16.0 → 1.16.3, `form-data` 4.0.5 → 4.0.6, `nanoid` 3.3.12 → 3.3.20, `source-map-js` 1.2.1 → 1.3.0, `browserslist` 4.28.2 → 4.29.6, `baseline-browser-mapping` 2.10.32 → 2.11.41, `postcss-selector-parser` 6.1.2 → 6.1.6 y `@babel/core` 7.29.0 → 7.29.16 (con el resto de `@babel/*` en 7.29.x), más `caniuse-lite`, `electron-to-chromium`, `node-releases` y `update-browserslist-db` por arrastre. Sin saltos de versión mayor. Bastó el paso 2 del plan (`pnpm update` dentro de los rangos): no hizo falta tocar padres, `pnpm audit --fix` ni overrides.
- **`zod` se queda en 3.25.76 con el aviso abierto (GHSA-mrhx-c7xc-m3w5, alto, "memory exhaustion validating oversized constrained collections", afecta a `<4.6.6`).** No tiene arreglo sin un salto mayor: `zod@3` ya está en su última versión (3.25.76) y la corrección solo existe en zod 4, que obliga además a pasar `@hookform/resolvers` de 3 a 5 (la 3.10.0 es la última de la 3.x). Son dos saltos mayores que tocan los 5 formularios y `src/lib/schemas.js`, fuera de esta tarea. El riesgo real es bajo: `zod` solo valida formularios en el cliente (`src/lib/schemas.js`), sin `z.array` ni `z.set` (el aviso es de colecciones restringidas de gran tamaño) y nada en `Frontend/api/`. Queda como tarea aparte si el humano quiere cerrarlo.
- **Repaso de los cambios de versión (CHANGELOG de los paquetes, solo lectura):**
  - `react-router` 7.15.1 → 7.18.7: solo parches y dos menores (7.16 estabiliza una *future flag* de peticiones de datos con barra final y 7.17 empaqueta documentación). Lo que afecta al proyecto: el endurecimiento de la validación de URLs y de la generación de rutas en `href()`, `generatePath()`, enlaces, formularios y redirecciones (7.18.0, 7.18.3 y 7.18.6; es el arreglo de la redirección abierta con `\` en `<Link>`/`useNavigate`), la normalización de URL con barras mezcladas (7.18.0) y el rendimiento del emparejado de rutas largas (7.18.0, 7.18.3), más el límite de 12 marcadores `?` opcionales por patrón en `matchPath` (7.18.7): `routes.jsx` no usa rutas opcionales. Lo demás (modo framework, RSC, `loader`, `Suspense`, hidratación, CSRF, `turbo-stream`, `useNavigation`) no aplica: el proyecto usa solo `BrowserRouter`, `Routes`/`Route`, `Navigate`, `Outlet`, `Link`, `NavLink`, `useNavigate`, `useLocation`, `useParams` y `useSearchParams`.
  - `axios` 1.16.1 → 1.21.1 (el CHANGELOG no trae la 1.20.0): el único cambio incompatible (1.21.0) es que solo los objetos planos, de prototipo nulo y `AxiosHeaders` compatibles se tratan como valores por defecto `common` o por método; `axiosClient.js` pasa un objeto plano con `Content-Type` y `Accept` y añade `Authorization` en el interceptor, así que no le afecta. El resto son endurecimientos de URL, proxy, redirecciones y `FormData` (Node o `fetch`), la eliminación de interceptores por ID, que una petición ya no se envía si falla un interceptor de petición síncrono (1.19.0) y el rechazo de URL `http:`/`https:` sin `//` (1.18.0); `create`, los interceptores, `headers` y el manejo de errores de respuesta (`ApiError`) siguen igual.
  - `vite` 6.4.2 → 6.4.6: el paquete publicado no incluye CHANGELOG, así que no se pudo repasar con los archivos locales (los planes prohíben salir del registro npm). Son parches dentro de la 6.4 (la 6.4.4 es el mínimo corregido según `pnpm audit`); lo cubren `pnpm build` y el servidor de desarrollo reconstruido, que responde en `:5174`.
  - Resultado: no hizo falta cambiar código.
- **Verificación:** `pnpm install --frozen-lockfile` pasa y `docker compose up -d --build` reinicia Vite en `:5174` (HTTP 200); `pnpm build` ok (`built in 3.88s`); `pnpm check:classes`: "OK: las 586 clases de Tailwind de src/ existen en el CSS compilado"; `pnpm test:seo`: 45 pass, 0 fail. `visual-check --themes all` (24 rutas públicas y de sesión × 3 anchos × 8 paletas = 576 filas): 0 fallos, 0 errores de consola y 0 errores de JS; las rutas de error esperadas llevan `expectText` o `expectConsole`. La fila de navegación (`Link`/`NavLink` de la cabecera hacia `/ranking`, con `expectText` "Ranking") solo existe con la barra de escritorio, así que se pasó aparte a 1440 px con las 8 paletas: 8 filas, 0 fallos. Se revisaron a mano las capturas de `/`, de la ficha de un ítem y de `/admin`.
- **Comprobación "falla antes":** no aplica (no hay tests nuevos). El equivalente es la auditoría anterior (52 avisos) frente a la actual (solo el de `zod`).
- **Discrepancias y desviaciones:** (1) La ficha hablaba de 31 avisos; hoy son 52 (ver arriba). (2) `pnpm audit --ignore <GHSA>` **escribe** `auditConfig.ignoreGhsas` en `Frontend/pnpm-workspace.yaml`, aunque el plan lo trataba como una comprobación sin persistencia; se revirtió con `git checkout` y el archivo no cambia en la tarea. (3) Durante la primera pasada de `visual-check` el endpoint `/api/categories` del backend local devolvía 500 ("Call to a member function App\Catalog\filled() on null"): era un fallo del entorno (caché de PHP del contenedor tras ejecutar la suite de tests), no de la tarea; se resolvió con `sail restart kudos-app` y la ejecución definitiva sale limpia. (4) La base local no tenía ninguna lista, así que se creó una pública temporal para probar `/listas/<slug>` y se borró al terminar; los usuarios no tienen `username`, por lo que el perfil se probó con `/u/visual_publico`.

## F5-30 · Notas con coma decimal (FE)

**Depende:** F5-15 · **Cierra:** —

**Contexto:** las notas salen con punto («8.4»): `formatScore` usa `toFixed(1)` (`Frontend/src/lib/formatters.js:75`). La maqueta y el uso en español piden coma («8,4»). RA-04 lo dejó para RC-01 y RC-03, y ninguna de las dos lo hizo.

**Pasos:**
1. `formatScore` con `toLocaleString('es-ES', {minimumFractionDigits: 1, maximumFractionDigits: 1})` o un `Intl.NumberFormat` reutilizado.
2. Busca cualquier otra nota o media que se pinte con punto (`grep` de `toFixed`, de `average` y de `score` en `src/` y en `Frontend/api/`) y pásala por el mismo formateador. Los valores que se envían a la API no cambian.

**Hecho cuando:**
- Ninguna nota visible sale con punto: `visual-check` de la portada, una categoría, su ranking, una ficha y el perfil, con `expectText` de una nota con coma.
- `pnpm build`, `check:classes` y `test:seo` en verde.

**Notas (F5-30):**
- **Archivos tocados:** `Frontend/src/lib/formatters.js` (`SCORE_FORMATTER`, un `Intl.NumberFormat('es-ES')` de una cifra a nivel de módulo; `formatScore` lo usa en lugar de `toFixed(1)`), `Frontend/src/pages/profile/MyStatsPage.jsx` (la tarjeta «Puntuación media» pasa por `formatScore(stats.average_score, stats.total_votes) ?? '-'`; antes pintaba el valor crudo, p. ej. `7.3`) y `docs/frontend/arquitectura.md` §1 (fila `lib/`). Las demás notas (`ItemCard`, `PodiumItem`, `ItemDetailColumn`, `AdminItemsTable`) ya pasaban por `formatScore` y no cambian. No hay tests de la SPA (arquitectura.md §5): la comprobación es Playwright con `rutas-notas.json` (en `.claude/ciclo/F5-30/`, ignorado por git).
- **`expectText` usados** (notas reales de la API local, redondeadas a un decimal): portada `7,3` (7.29), ranking de `/peliculas`, `/peliculas/explore` y ficha de «Street Fighter» `8,4` (8.43), y perfil `7,3` con el mock de `/api/profile/statistics` (`average_score` 7.3, `total_votes` 4, `expectCalls: 1`, sin fallos).
- **`seo.js` no cambia:** el `ratingValue` del JSON-LD es un número para los buscadores (schema.org lo pide numérico), no texto visible, y la descripción meta no lleva la nota. Las notas enteras del usuario (`VOTE_LEVELS` 2…10) no tienen decimales y no se tocan. Los valores enviados a la API no cambian.
- **Decisión del plan (para validar):** la media del perfil sale siempre con un decimal («7,0» en lugar de «7»), igual que la de los ítems.
- **Comprobación "falla antes":** con `rutas-notas.json` escrito y `src/` sin cambiar, `visual-check --widths 1440` sale con código 1 y `missingText` en las 5 filas (pintaba «7.3»/«8.4»). Después del cambio, `--widths 360,1440` y `--themes all` salen con código 0; `pnpm build`, `check:classes` y `test:seo` (45 pasan) en verde y `grep toFixed Frontend/src` sin resultados.
- **Desviaciones del plan:** ninguna.

## F5-31 · Textos de producto que reflejen todo lo que ofrece Kudos (FE, BE)

**Depende:** F5-15 · **Cierra:** —

**Contexto:** el humano rechaza (2026-12-01) parte de la redacción de RC-15. Por ejemplo, «Inicia sesión para continuar votando» (`AuthPage.jsx:31`) reduce la cuenta a votar, cuando sirve para mucho más. Una cuenta de Kudos permite: puntuar pelis, series, videojuegos y destinos; la *wishlist*; las listas propias, públicas o privadas; proponer ítems que faltan; comentar y reportar; tener un perfil público; y sumar kudos (recompensa diaria y participación) para subir en el ranking de usuarios.

**Alcance:**
- el lema del login y el del registro (`AuthPage`);
- el subtítulo de la portada (`HomePage`);
- las cuatro descripciones de categoría (`CategorySeeder`);
- la primera frase y el destacado de `README.md`;
- **todos** los textos que invitan a iniciar sesión o a registrarse: `grep` de «Inicia sesión», «Regístrate», «para votar», «para continuar» y parecidos en `Frontend/src`, por ejemplo «Inicia sesión para añadir» en `CatalogImportPanel`, los avisos para invitados y los estados vacíos.

**Textos de partida** (se usan salvo que el planificador vea algo que no sea cierto; las invitaciones sueltas se adaptan a su contexto con el mismo criterio):
- Login: «Entra para puntuar, guardar en tus listas y seguir sumando kudos.»
- Registro: «Crea tu cuenta para puntuar, hacer listas, proponer lo que falta y ganar kudos.»
- Portada: «Puntúa lo que conoces, guarda lo que te falta y descubre qué opina la comunidad de pelis, series, juegos y destinos.»
- Películas: «Estrenos, clásicos y joyas por descubrir: puntúa las que has visto, apunta las pendientes y mira qué opina la comunidad.»
- Series: «De las que se ven de un tirón a las que duran temporadas: puntúa, apunta las siguientes y compara tu nota con la de la comunidad.»
- Videojuegos: «Grandes sagas, indies y clásicos de todas las plataformas: puntúa los que has jugado, guarda los pendientes y mira el ranking.»
- Destinos: «Ciudades y países de todo el mundo: puntúa los que conoces, guarda los que quieres visitar y descubre los favoritos de la comunidad.»
- `README.md`: «Kudos es una comunidad para puntuar pelis, series, videojuegos y destinos: votas lo que conoces, guardas lo que te falta, creas listas, propones lo que aún no está y sumas kudos por participar.»

**Reglas:** solo se nombran funciones que existen; «kudos» en minúscula cuando es la moneda (RC-15); el título «Descubre qué ver» no cambia. Las descripciones llegan a producción con el `migrate:fresh --seed` del runbook.

**Hecho cuando:**
- Los `grep` de los textos anteriores salen vacíos y `CategorySeederTest` comprueba las descripciones nuevas.
- `visual-check` de `/login`, `/register`, `/` y las cuatro categorías, con `expectText`.
- `sail test`, `pnpm build`, `check:classes` y `test:seo` en verde.

**Notas (F5-31):**
- **Archivos tocados:** `Backend/database/seeders/CategorySeeder.php` (las cuatro `description`, con los textos de la ficha), `Backend/tests/Feature/Seeders/CategorySeederTest.php` (test nuevo `test_las_descripciones_presentan_todo_lo_que_ofrece_kudos`, `assertSame` de los cuatro textos), `Frontend/src/pages/auth/AuthPage.jsx` (subtítulos de login y registro, y la banda lateral: «Mucho más que puntuar» y su párrafo con wishlist, listas públicas o privadas, propuestas y comentarios), `Frontend/src/pages/HomePage.jsx` (subtítulo), `Frontend/src/components/catalog/CatalogImportPanel.jsx` (párrafo y botón «Entra para añadirlo» de la rama sin sesión), `Frontend/src/hooks/auth/useVerifyEmail.js` (aviso de enlace inválido: «Entra en tu cuenta para pedir un enlace nuevo.»), `Frontend/api/_lib/seo.js` (`DEFAULT_DESCRIPTION`, unos 100 caracteres) y `README.md` (primera frase y destacado).
- **Decisiones del plan (para validar):** los textos que no vienen de la ficha son la banda de acceso, el panel de importación, el aviso de verificación, `DEFAULT_DESCRIPTION` y el destacado del `README.md`. Se quedan fuera el botón «Regístrate» de `HeaderLogin.jsx`, `CategoryFactory` (datos de test), el lema de `docs/producto/vision.md` y `docs/README.md`, y el histórico de `fase-1-catalogo-vivo.md`.
- **Discrepancias:** ninguna. Los tests de SEO importan la constante y no asertan el literal, así que no cambian; `Frontend/index.html` no tiene `meta description`.
- **Comprobación "falla antes":** con el test nuevo escrito y el seeder sin tocar, `CategorySeederTest` da 1 fallo (la descripción de películas era la antigua). Después, 8 tests en verde.
- **Visual-check:** `rutas.json` (`/login`, `/register`, `/`, las cuatro categorías y `/buscar?q=zzqxkudos`, con `expectText`; antes se sembró `CategorySeeder` en la base local) a 360 y 1440 px: 16 comprobaciones, 0 con fallos, código 0, y el panel de importación sale en `/buscar`. `rutas-banda.json` (la banda de `/login` y `/register`, a 1440 px): 2 comprobaciones, 0 fallos. Ambos archivos están en `.claude/ciclo/F5-31/`, ignorado por git.
- **Greps:** el de los textos antiguos y el de «inicia sesi|para votar|para continuar» salen vacíos; «Regístrate» solo aparece en `HeaderLogin.jsx`.
- **Verificación:** `sail test` 975 passed, `pint --dirty` limpio, `pnpm build`, `check:classes` y `test:seo` (45 pasan) en verde.
- **Desviaciones del plan:** ninguna.

## F5-32 · Ranking de categoría paginado (FE)

**Depende:** F5-15 · **Cierra:** —

**Contexto:** RC-05 dejó el ranking de la categoría con un botón «Ver más» (`Frontend/src/components/ui/ranking/Ranking.jsx` y `useInfiniteCategoryRanking` en `useCategoryQueries.js`): en categorías con muchos ítems la página crece sin fin. El humano decide (2026-12-01) paginarlo como el ranking de usuarios (`RankingPage`, con `Pagination`), con anterior y siguiente, primera y última página e ir a una página concreta.

**Pasos:**
1. `Frontend/src/components/ui/Pagination.jsx`, que es común: añade «Primera» y «Última» y un campo para ir a una página (número de 1 a `last_page`, con Enter o un botón «Ir»; fuera de rango no navega y lo dice). Accesible (etiquetas, `aria-current` o equivalente) y sin desbordar a 360 px. Lo heredan el ranking de usuarios y las tablas del admin, que así quedan iguales.
2. El ranking de la categoría pasa a una consulta paginada (`useQuery` con `keepPreviousData`) en lugar de `useInfiniteQuery`. Las posiciones siguen la numeración global (la página 2 empieza en el 13 si hay 12 por página). Al cambiar de página, la vista vuelve al principio del ranking, no al de la página.
3. La página va en el estado local, como en `/ranking`; llevarla a la URL es de F5-18.

**Hecho cuando:**
- `visual-check` con `click` sobre la paginación de una categoría con más de una página (con `mocks` si la base local no tiene ítems suficientes) y de `/ranking`, a 360 y 1440 px, sin fallos.
- Las tablas del admin siguen pasando el `visual-check`.
- `pnpm build`, `check:classes` y `test:seo` en verde.

**Notas (F5-32):**
- **Archivos tocados:** `Frontend/src/components/ui/Pagination.jsx` (botones «Primera», «Anterior», «Siguiente» y «Última» con `data-page-action`, solo icono visible a 360 px, y el salto «Ir a la página» con `data-page-jump` y aviso `role="alert"` fuera de rango; texto «Página X de Y» con `aria-live`), `Frontend/src/hooks/categories/useCategoryQueries.js` (`useCategoryRanking` con `useQuery` y `placeholderData` solo de la misma categoría; se borran `useInfiniteCategoryRanking` y la clave `infiniteRanking`), `Frontend/src/hooks/pages/useCategoryPage.js` (página ligada al slug, `rankingMeta`, `rankingPage`, `isChangingRankingPage` y `setRankingPage`), `Frontend/src/components/ui/ranking/Ranking.jsx` (`Pagination`, posición global y scroll al principio de la banda), `Frontend/src/pages/CategoryPage.jsx` (props nuevas) y `Frontend/src/index.css` (ver desviaciones). Documentación: `docs/frontend/arquitectura.md` §1 y §2.
- **Tests nuevos:** ninguno (la SPA no tiene tests, `frontend/arquitectura.md` §5); se verifica con build, `check:classes`, `test:seo` y `visual-check`.
- **Decisiones del plan (para validar):** textos nuevos «Primera», «Última», «Ir a la página», «Ir» y «Escribe un número de página entre 1 y N.»; a 360 px los cuatro botones solo enseñan el icono; la vuelta al principio solo se hace en la categoría (no en `/ranking` ni en el admin); al cambiar de página solo se atenúa la banda.
- **Discrepancias:** ninguna con el código. La base local ya tiene categorías con varias páginas (destinos: 6, videojuegos: 4), así que no hizo falta `mocks`.
- **Comprobación "falla antes":** la primera pasada del `visual-check` dio 8 filas con fallo de contraste: dentro de la banda `.home-ranking` el botón «Ir» salía blanco sobre blanco y el aviso de error en rojo oscuro sobre azul (1,44:1); el campo habría sido igual. Tras la corrección, 8 comprobaciones sin fallos.
- **Visual-check:** `rutas.json` (`/destinos` con `next`, `last` y el salto vacío con `expectText`, y `/ranking` con `next`) a 360 y 1440 px: 8 comprobaciones, 0 fallos. Las cuatro tablas del admin con `--auth`: 8 comprobaciones, 1 fallo en `/admin/items` a 360 px por desbordamiento horizontal de `a.inline-flex` con el icono `lucide-target`; es anterior a la tarea (con los cambios en `git stash` sale igual) y no es de la paginación. Además, el salto vacío a 360 px en las 8 paletas y modos: 0 fallos. Archivos en `.claude/ciclo/F5-32/`, ignorado por git; a ojo, a 360 px la paginación queda en dos filas sin desbordar.
- **Desviaciones del plan:** la banda `.home-ranking` no reasignaba `--color-surface` ni `--color-danger`, así que el botón `secondary` y el campo de «Ir a la página» (fondo `surface`, texto `ink`) salían blanco sobre blanco y el aviso, ilegible. Se reasignan en `Frontend/src/index.css` (`surface` al fondo de la banda y `danger` a un rojo claro) y se anota en el comentario del bloque. Afecta a `/ranking` y a la categoría, y en la prueba por temas se ve bien en todas las paletas.
- **Pendiente (para F5-36):** el desbordamiento horizontal de `/admin/items` a 360 px (`a.inline-flex` con el icono `lucide-target`) no se arregla aquí. El verificador lo ha reproducido con el código de `rediseno-fase-0`, así que no lo introduce esta tarea; es el único fallo que queda del criterio «las tablas del admin siguen pasando el `visual-check`». **Cerrado en F5-36** (`DataTable`, ver sus Notas).

## F5-33 · Collage de portadas en «Mis listas» (BE, FE)

**Depende:** F5-15 · **Cierra:** —

**Contexto:** RC-07 dejó `MyListCard` sin collage porque `GET /profile/lists` (`OwnListController@index`) no trae los ítems; `EditorialListCard` sí lo tiene. El humano decide (2026-12-01) ampliar el backend.

**Pasos:**
1. `GET /profile/lists` devuelve, por lista, hasta 4 ítems de vista previa (los primeros por posición) con lo que necesita el collage (id, título e imagen con sus variantes), en el mismo formato que use el collage de las listas editoriales si ya existe. Sin N+1: carga con límite por lista (Laravel admite `limit` en la carga ansiosa sobre PostgreSQL).
2. Si las listas públicas del perfil público tienen el mismo hueco, se cubren con el mismo cambio y se anota.
3. `MyListCard` pinta el collage con la misma pieza que `EditorialListCard` (sacándola a un componente común si hace falta) y un relleno para la lista vacía.

**Hecho cuando:**
- Un test de *feature* comprueba que el índice trae como mucho 4 vistas previas por lista, en orden de posición, y que el número de consultas no crece con el número de listas.
- `visual-check` de la pestaña de listas de `/profile` con listas de 0, 1 y 4 o más ítems.
- `sail test`, `pnpm build`, `check:classes` y `test:seo` en verde.

**Notas (F5-33):**
- **Archivos tocados:** Backend: `config/kudos.php` (`lists.preview_items` = 4), `app/Models/UserList.php` (`scopeWithPreviewItems`), `app/Http/Controllers/Lists/OwnListController.php` y `app/Services/PublicProfileService.php` (`->withPreviewItems()`), `app/Http/Resources/UserListResource.php` (solo el comentario de `items`). Frontend: `components/lists/ListCollage.jsx` (nuevo, sacado de `EditorialListCard`), `components/home/EditorialListCard.jsx`, `components/lists/MyListCard.jsx` y `components/profile/PublicListCard.jsx`. Documentación: `docs/backend/arquitectura.md` y `docs/frontend/arquitectura.md` §1.
- **Tests nuevos:** `Backend/tests/Feature/Lists/ListPreviewItemsTest.php` (5): máximo 4 entradas por lista en orden de posición con `items_count` intacto, omite inactivos, borrados y de categoría inactiva, lista vacía con `items: []`, mismas consultas con 1 lista que con 4, y vista previa en el perfil público.
- **Decisiones del plan (para validar):** la vista previa va en la clave `items` ya existente (truncada, como en la portada) y no en una clave nueva; la del dueño solo muestra ítems visibles, igual que el perfil público (el detalle de edición los muestra todos); la lista vacía pinta 4 huecos con el marco de los pósters y las de 1 a 3 ítems no se rellenan; el perfil público también lleva collage (paso 2 de la ficha).
- **Discrepancias:** la ficha habla de la «pestaña de listas de `/profile`», pero no existe: «Mis listas» es la página `/mis-listas` (`MyListsPage` → `MyListCard`), y el `visual-check` se hizo sobre esa ruta.
- **Comprobación "falla antes":** antes de tocar el backend fallaban 4 de los 5 tests (no existía la clave `items`); solo el de consultas pasaba, como era de esperar. Después, los 5 pasan.
- **Visual-check:** `rutas-listas.json` (`/mis-listas` con `mocks` de 3 listas con 0, 1 y 6 ítems, más `/` con sesión) a 360, 768 y 1440 px en las 8 paletas y modos: 48 comprobaciones, 0 fallos. A ojo, a 360 y 1440 px se ven los 4 huecos vacíos, 1 póster y 4 pósters con la misma altura de collage. Archivos en `.claude/ciclo/F5-33/`, ignorado por git.
- **Desviaciones del plan:** ninguna.

## F5-34 · «Quedan N por votar» con el total real (BE, FE)

**Depende:** F5-15 · **Cierra:** —

**Contexto:** RC-04 quitó el contador de la pantalla de votar porque `meta.remaining` es `count($queue)` del lote cacheado (`Backend/app/Services/NextCategoryItemService.php:74`), no lo que de verdad le queda al usuario. El humano acepta (2026-12-01) mostrarlo con el total real.

**Pasos:**
1. El backend calcula cuántos ítems de la categoría le quedan por votar al usuario, con los mismos criterios que `generateNewBatch()` (activos, descubribles, sin borrar, sin voto ni *skip* suyo), con un `count` que use índices; si hace falta, con una caché corta por usuario y categoría que se invalide al votar o saltar.
2. Ese total sale en la respuesta de `next-item` (el planificador decide si reutiliza `meta.remaining` o añade un campo nuevo, y lo anota).
3. `VotePage` muestra «Quedan N por votar» (con separador de miles en español) y lo actualiza tras cada voto; con 0 se queda el panel «¡Hecho!» de RC-04.

**Hecho cuando:**
- Un test de *feature* comprueba que el total coincide con el real aunque supere el tamaño del lote, y que baja en 1 tras un voto y tras un *skip*.
- `visual-check` de `/peliculas/vote` con `expectText` «por votar».
- `sail test`, `pnpm build`, `check:classes` y `test:seo` en verde.

**Notas (F5-34):**
- **Archivos tocados:** Backend: `app/Services/NextCategoryItemService.php` (`eligibleItemsQuery()` con los criterios, compartido por el lote y por el nuevo `countRemaining()`; `getNextItem()` devuelve `remaining_total`) y `app/Http/Controllers/Category/CategoryController.php` (`meta.remaining_total`). Frontend: `lib/formatters.js` (`formatCount`), `hooks/pages/useVotePage.js` (`remainingCount`) y `pages/VotePage.jsx` (cabecera). Documentación: `Backend/docs/api-contract.md`, `docs/backend/arquitectura.md` y `docs/frontend/arquitectura.md`.
- **Tests nuevos:** en `Backend/tests/Feature/Votes/NextCategoryItemTest.php` (4): total real con 60 elegibles (más votado, inactivo, ficha pobre, borrado y de otra categoría) con `remaining` en 49; baja en 1 tras un `vote`; baja en 1 tras un `skip`; cuenta el ítem servido (1 con `remaining` 0 y, tras votarlo, 204). Además, una aserción nueva `remaining_total` = 5000 en el test del lote de 5000 ítems.
- **Decisiones del plan (para validar):** campo nuevo `meta.remaining_total` (incluye el ítem servido) y `meta.remaining` no cambia; sin caché (un `count` por índices en cada `next-item`); formato es-ES estándar («1234» sin punto, «12.345» con punto) y singular «Queda 1 por votar»; el contador baja 1 durante el «¡Hecho!» y no se pinta con 0.
- **Discrepancias:** ninguna.
- **Comprobación "falla antes":** sin el cambio del servicio y del controlador fallaban los 5 tests que comprueban `remaining_total` (los 12 existentes pasaban); con él, los 17 pasan.
- **Visual-check:** `rutas-votar.json` (`/peliculas/vote` con sesión y `mocks` de `next-item` con `remaining_total` 12345 y 1; `expectText` «Quedan 12.345 por votar» y «Queda 1 por votar») a 360 y 1440 px: 4 comprobaciones, 0 fallos. Archivos en `.claude/ciclo/F5-34/`, ignorado por git. Flujo real, sin mocks (verificador, Playwright con `visual@kudos.test` contra el backend local): 11 al cargar, 10 tras votar y 9 tras «No me interesa», lo mismo que devuelve la API y que un recuento en la base local.
- **Desviaciones del plan:** ninguna.

## F5-35 · Revisión de los modales (FE)

**Depende:** F5-15 · **Cierra:** —

**Contexto:** RC-14 unificó los 14 modales. El humano acepta (2026-12-01) sus decisiones (variantes, el icono `Gift` y el fondo) y pide aplicar las mejoras visuales o funcionales que se detecten.

**Pasos:**
1. Audita el modal base y sus 14 usos con esta lista:
   - el foco entra al abrir, queda atrapado dentro y vuelve al botón que lo abrió al cerrar;
   - Escape y el clic fuera cierran, salvo con una acción en curso;
   - el fondo no se desplaza;
   - `aria-labelledby` y `aria-describedby`;
   - a 360 px y con poca altura (≤ 640 px), el contenido se desplaza dentro del modal y los botones siguen a la vista;
   - el botón principal muestra que está cargando y no permite el doble envío;
   - los botones dicen un verbo concreto;
   - los errores del servidor se ven dentro del modal;
   - la animación respeta `prefers-reduced-motion`.
2. Aplica las mejoras y anota en las Notas cuáles se descartan y por qué. Las decisiones de RC-14 no cambian.

**Hecho cuando:**
- Un script de Playwright comprueba el foco, Escape y el bloqueo del fondo en al menos el modal base y uno de confirmación.
- `visual-check` con `click` que abre cada modal, a 360 y 1440 px y con `--themes all`, sin fallos.
- `pnpm build`, `check:classes` y `test:seo` en verde.

**Notas (F5-35):**
- **Archivos tocados:** `components/ui/Modal.jsx` (props `isBusy`, `error` y `describeContent`; alto máximo con el cuerpo desplazable y el pie fijo, `flex-wrap` en el pie), `hooks/common/useDialogFocus.js` (`isBusy`; el foco vuelve al diálogo al terminar el envío), `hooks/common/useModal.js` (`modalError`, `setModalError`, `handleModalError`), `hooks/admin/useAdminActions.js` (los seis hooks), `hooks/pages/` (`useMyListsPage`, `useMyVotesPage`, `useMyProposalsPage`, `useWishlistPage`), `hooks/lists/useAddToListModal.js`, las 15 vistas con `<Modal>` salvo `DailyRewardModal` y `scripts/visual-check.mjs` (opción `dialog`). Documentación: `docs/frontend/arquitectura.md` y `Frontend/README.md`.
- **Tests nuevos:** no hay tests de la SPA. La red es `visual-check` con `dialog: true` (`.claude/ciclo/F5-35/rutas-admin.json`, 10 filas, y `rutas-usuario.json`, 8, todas con el mock de `daily-claim`; solo el `DELETE` de la fila `modal-error-servidor` tiene mock de error, con `expectCalls: 1`; los datos que faltan en local —reportes, propuestas, listas editoriales, comentarios, wishlist y propuestas propias— se simulan con el `GET`).
- **Decisiones del plan (para validar):** los verbos de los botones («Suspender», «Revocar sesiones», «Moderar», «Eliminar», «Aprobar», «Rechazar», «Ocultar», «Descartar», «Vaciar perfil», «Crear categoría», «Crear lista», «Guardar cambios», «Eliminar voto», «Eliminar propuesta»); el error del servidor se ve dentro del modal y también en el toast (no se quita porque `useBaseMutation` se usa fuera de los modales).
- **Descartado, y por qué:** movimiento reducido (ya se cumple: `MotionConfig reducedMotion="user"` en `AppProviders.jsx` anula la escala y el desplazamiento de `ModalTransition`, y `Fade` usa `useReducedMotion`); quitar el toast (duplicado a propósito, ver arriba); probar en Playwright que no se cierra mientras envía (los mocks responden al instante, no hay ventana para pulsar Escape).
- **Discrepancias (R1):** la ficha habla de 14 usos y hay 16 `<Modal`: `WishlistPage`, `AdminUserDetail`, `MyProposalsPage`, `ProfilePrivacyPage`, `MyVotesPage`, `AdminProposals`, `MyListsPage`, `AdminUsers`, `AdminCategories`, `AdminLists`, `AdminItems`, `AdminReports`, `DailyRewardModal`, `ReportModal`, `AddToListModal` y `CommentBox`. `DailyRewardModal` no envía nada desde el modal y no cambia; `ProfilePrivacyPage` y `ReportModal` ya mostraban el error dentro y solo reciben `isBusy`.
- **Resultados:** `pnpm build`, `check:classes` (587 clases) y `test:seo` en verde. `visual-check` con `--themes all` a 360 y 1440 px: usuario, 128 comprobaciones, 0 fallos; admin, 160 comprobaciones, 8 fallos, todos de `/admin/items` a 360 px por un desbordamiento horizontal de la página de fondo (`a.inline-flex` con el icono `lucide-target` de la tabla), que se repite sin abrir ningún modal (se anota sin arreglar, R6) y sin fallos de diálogo. Con `--height 640` (tema `current`): usuario, 16 comprobaciones, 0 fallos; admin, 20, el mismo desbordamiento. En todas las filas el diálogo cabe en la ventana, y la fila `modal-error-servidor` encuentra el `role="alert"` dentro del diálogo.
- **Comprobación "falla antes":** con `git stash` de `Frontend/src` (el `visual-check` nuevo se conserva), el usuario con `--height 640` falla en 3 filas: `modal-mis-listas-crear` a 360 px («el diálogo no cabe en la ventana») y `modal-error-servidor` a 360 y 1440 px (el `role="alert"` no aparece dentro del diálogo y el clic agota el tiempo). Con el arreglo, 0 fallos.
- **Visual-check:** archivos en `.claude/ciclo/F5-35/`, ignorado por git.
- **Desviaciones del plan:** `visual-check` añade el fallo «no hay ningún diálogo abierto» si una fila con `dialog: true` no encuentra ninguno, para no dar como fallos engañosos el resto de las comprobaciones.

## F5-36 · Cierre de las partes incompletas de la Fase R (FE, QA)

**Depende:** F5-15 · **Cierra:** —

**Contexto:** el informe previo a la fusión (§5) deja dos cabos de la Fase R. `SliderSkeleton.jsx` conserva `rounded-3xl`, `shadow-xl` y `bg-surface`, que no coinciden con la tarjeta real. Y `MyProposalItemCard` y `/admin/lists/:id` solo se han visto vacíos o con datos simulados, porque la base local no tiene propuestas ni listas editoriales.

**Pasos:**
1. `SliderSkeleton` con los mismos tokens de forma, sombra y fondo que la tarjeta a la que sustituye.
2. En `kudos_db` local, crea con la API o con `tinker` (nada versionado) propuestas propias en varios estados y una lista editorial con ítems. Pasa `visual-check` por la pestaña de propuestas de `/profile` y por `/admin/lists/:id` con `--themes all` y corrige lo que salga.

**Hecho cuando:**
- `visual-check` de esas rutas y de las que usan `SliderSkeleton` (con `mocks` que retrasen la respuesta) sin fallos, y las capturas revisadas.
- `pnpm build`, `check:classes` y `test:seo` en verde.

**Notas (F5-36):**
- **Archivos tocados:** `Frontend/scripts/visual-check.mjs` (opción `delay` de los mocks: validación, espera en el manejador, carga hasta `load` + 1,5 s y `clearTimeout` al cerrar), `Frontend/src/components/ui/skeletons/SliderSkeleton.jsx` (reescrito como la sección real: filete, título y 6 tarjetas con la rejilla de `HomeItemRow`; sin `rounded-3xl`, `shadow-xl`, `ring-1` ni `bg-surface`), `skeletons/HeaderSkeleton.jsx` (prop `title` con un `h1 sr-only`) y `CategoryPage`, `ListPage`, `PublicProfilePage` (le pasan «Cargando la categoría», «Cargando la lista» y «Cargando el perfil»), `components/ui/DataTable.jsx` (`relative` en la región desplazable), `Frontend/README.md` y `docs/frontend/arquitectura.md` §5 (`delay`).
- **Tests nuevos:** ninguno (la SPA no tiene tests, `frontend/arquitectura.md` §5); se verifica con build, `check:classes`, `test:seo` y `visual-check`.
- **Datos locales (nada versionado):** con `tinker`, 4 propuestas del admin (pendiente, aceptada, rechazada y cambios solicitados, esta con un nombre de 135 caracteres y una nota del administrador de 360) y la lista editorial «Lista editorial de prueba» con 6 ítems, la mitad con nota. Rutas en `.claude/ciclo/F5-36/` (`rutas-esqueletos.json`, `rutas-datos.json`, `rutas-admin.json`).
- **Decisiones del plan (para validar):** `h1` solo para lectores en los estados de carga de categoría, lista y perfil (sin él esas filas no pasan el `visual-check` y no cambia nada visible); opción nueva `delay` en `visual-check`; arreglo del admin en `DataTable` (común a todas las tablas) y no en `AdminItems`.
- **Discrepancias (R1):** la ficha da por existente la opción de `visual-check` que retrasa respuestas y no existía (los mocks respondían al instante y la carga esperaba a `networkidle`): se ha añadido `delay`. El nombre de usuario del admin local es `kudosadmin`, no `admin` (la ruta del perfil es `/u/kudosadmin`).
- **Causa del desbordamiento de `/admin/items` (360 px):** el `<span class="sr-only">Nota X de 10</span>` de `ScoreStamp` es `position: absolute` y, sin un ancestro `relative` dentro de la región `overflow-auto` de `DataTable`, su bloque contenedor quedaba fuera y no se recortaba; la lista de elementos desbordados (`a.inline-flex` con `lucide-target`) era solo la pestaña «Ítems», el primero del DOM que `checkLayout` listaba.
- **Comprobación "falla antes":** `/admin/items` a 360 px, antes de `DataTable`: 1 fallo por desbordamiento; después: 0. Esqueletos a 360 px antes de `SliderSkeleton` y `HeaderSkeleton`: 3 fallos (`/destinos` con `**/api/categories`, `/listas/<slug>` y `/u/kudosadmin`, con 0 `h1` en vez de 1) y las capturas con la caja con sombra. `"delay": -1` devuelve código 2 con ««delay» de un mock de / debe ser un entero mayor o igual que 0».
- **Visual-check (`--themes all`, 360 y 1440 px, todas con código 0):** esqueletos, 80 comprobaciones, 0 fallos (las capturas muestran el esqueleto, no los datos, y el script no se cuelga); `/my-proposals` (con la nota larga de 360 caracteres en la propuesta de cambios solicitados) y `/admin/lists/:id`, 32, 0 fallos (repetida tras alargar la nota); admin de la tarea (6 tablas), 96, 0 fallos, incluido `/admin/items` a 360 px; modales del admin de F5-35, 160, 0 fallos. A ojo, el esqueleto de la portada y el de la categoría se ven como la fila real, y a 360 px las propuestas (con el nombre largo recortado con puntos suspensivos y la nota larga del admin, que entra en su caja sin desbordar) y la tabla de la lista editorial no desbordan ni necesitan corrección. Archivos en `.claude/ciclo/F5-36/`, ignorado por git.
- **Desviaciones del plan:** ninguna.

## F5-37 · Catálogo: el límite de `fetch-new` cuenta solo los ítems nuevos (INT)

**Depende:** F5-15 · **Cierra:** —

**Contexto:** `FetchNewCatalogItemsJob` encola un `ImportCatalogItemJob` por cada resultado de `fetchNew($limit)`, también los que ya existen. Así, el límite diario (`CATALOG_IMPORT_LIMIT`, 300 en producción) se gasta sobre todo en refrescar los populares de siempre, y el catálogo crece cada vez menos. El humano lo acepta como mejora antes de la fusión (2026-12-01).

**Pasos:**
1. `fetchNew` o el *job* descartan los `external_id` que ya existen en la categoría (una consulta por página, no una por ítem) y siguen paginando hasta reunir `limit` nuevos o llegar a `MAX_PAGES`. Vale para TMDB, IGDB y destinos.
2. El refresco de los ítems ya importados queda en `catalog:refresh`: comprueba que el *scheduler* lo cubre y anótalo; si no, se para y se pregunta.
3. Actualiza `docs/` donde se describa el límite (pipeline del catálogo y `docs/infra/produccion.md` §5).

**Hecho cuando:**
- Tests con respuestas simuladas (`Http::fake`, sin APIs reales) comprueban que, con la primera página ya importada, se importan `limit` ítems nuevos de las páginas siguientes y que se para en `MAX_PAGES`.
- `sail test`, Pint y el CI en verde.

**Notas (F5-37):**
- **Archivos tocados:** `Backend/app/Jobs/Catalog/FetchNewCatalogItemsJob.php` (pide `fetchNew(PHP_INT_MAX)`, comprueba los candidatos contra `item_sources` en bloques de 50 limitado a la categoría y con borrados incluidos, y encola solo los nuevos hasta `limit`; `$timeout` 170), `Console/Commands/Catalog/FetchNewCommand.php` (descripción de `--limit`), `Console/Commands/Catalog/RefreshCommand.php` (`--batch` sin valor fijo: sale de `catalog.refresh_batch`), `config/catalog.php` (`refresh_batch`, 1000 por defecto), `routes/console.php` (comentario), `.env.example` y `.env.production.example` (`CATALOG_REFRESH_BATCH=` vacía). Documentación: `docs/integraciones/pipeline-catalogo.md` (§2, §5, §6 y §8) y `docs/infra/produccion.md` (§3 y §5, paso 8).
- **Tests nuevos:** `tests/Feature/Catalog/FetchNewCatalogItemsJobTest.php` (6: primera página importada y 25 nuevos de las siguientes sin pedir `page=4`; para en `MAX_PAGES` con IGDB, 40 peticiones, 950 encolados y ningún `offset 1000`; un borrado cuenta como existente; una fuente de otra categoría no cuenta; 2 consultas a `item_sources` para 60 candidatos; sin nuevos no encola) y `RefreshCommandTest::test_sin_batch_usa_catalog_refresh_batch`. Todo con `Http::fake`.
- **Decisiones del plan (para validar):** el filtro va en el job y no en los proveedores (el contrato `CatalogProvider` no cambia); decisión B del humano: `catalog:refresh` no cubre el pico de refrescos a los 150 días con 200 al día, así que el lote pasa a ser `refresh_batch` (1000 por defecto, `CATALOG_REFRESH_BATCH`), leído en `RefreshCommand` y no como argumento en `routes/console.php` (el efecto en la tarea programada es el mismo y vale al lanzarlo a mano); `$timeout` del job de 120 a 170 s (por debajo del `retry_after` de 180 s).
- **Comprobación del scheduler:** `catalog:refresh` sigue programado a las 05:00 sin `--batch` y refresca por antigüedad; con el lote antiguo (200) no cubría el pico, de ahí `refresh_batch`.
- **Discrepancias (R1):** con `--category=destinos` el listado ya no se detiene tras España si esos destinos ya existen: sigue por los países siguientes hasta reunir `limit` nuevos.
- **Comprobación "falla antes":** con el job anterior, 5 de los 6 tests nuevos fallan (el sexto pasa porque el código antiguo también encolaba todo en ese caso); con el arreglo, los 6 pasan.
- **Desviaciones del plan:** ninguna.

## F5-38 · Formularios con zod 4 (FE)

**Depende:** F5-29 · **Cierra:** —

**Contexto:** F5-29 dejó un aviso alto abierto en `pnpm audit`: `zod` 3.25.76 (GHSA-mrhx-c7xc-m3w5, agotamiento de memoria con colecciones enormes; se corrige en ≥ 4.6.6). `zod@3` ya está en su última versión, así que cerrarlo exige dos saltos de versión mayor: `zod` 4 y `@hookform/resolvers` 5. El humano pidió (2026-12-01) actualizar todas las dependencias con avisos antes de la fusión. Los esquemas están en `Frontend/src/lib/schemas.js` y `zodResolver` se usa en 7 archivos de `src/`.

**Pasos:**
1. `zod` a la versión 4 corregida y `@hookform/resolvers` a la 5, con el mismo formato de versión de `package.json`; el lock se regenera dentro de Docker. `react-hook-form` solo sube si `@hookform/resolvers` 5 lo exige, sin salto mayor.
2. Adapta `schemas.js` a la API de zod 4 siguiendo su guía de migración: mensajes de error (`message` → `error` donde cambie), `.email()`, `.url()` y demás formatos, `refine`/`superRefine`, `z.infer` si se usa, y lo que haya cambiado en `errors`/`issues`.
3. Los mensajes de validación que ve el usuario no cambian: compáralos uno a uno antes y después.

**Hecho cuando:**
- `pnpm audit` (producción y desarrollo) sin avisos.
- Un script de Playwright envía con datos inválidos y válidos el login, el registro, el perfil, una propuesta y una lista, y comprueba que salen los mismos mensajes de error que antes del cambio y que el envío válido funciona.
- `pnpm build`, `check:classes` y `test:seo` en verde; `visual-check` de esas pantallas sin fallos ni errores de consola.

**Notas (F5-38):**
- **Archivos tocados:** `Frontend/package.json` y `pnpm-lock.yaml` (`zod` `^3.24.2` (3.25.76) → `^4.6.7`; `@hookform/resolvers` `^3.10.0` (3.10.0) → `^5.9.2`; `react-hook-form` sigue en 7.76.1, cumple la peer `^7.55.0`), `Frontend/src/lib/schemas.js` (`z.literal(true, {errorMap})` → `{error: '…'}` en las dos casillas del registro y `message` → `error` en los tres `refine`; comentario sobre por qué se mantienen `.min(1).email()` y `.trim().url()`). Documentación: `docs/frontend/arquitectura.md` (línea 5).
- **Tests nuevos:** ninguno commiteado (la SPA no tiene tests, `arquitectura.md` §5). La red fueron dos scripts locales en `.claude/ciclo/F5-38/` (ignorada por git): `schema-messages.mjs` (30 casos de los 6 esquemas a través de `zodResolver`: mensajes y valores) y `forms-check.mjs` (Playwright: inválido y válido de login, registro, olvido de contraseña, perfil, propuesta y lista; envíos válidos con `page.route`, salvo el login, que va contra el backend local).
- **Decisiones del plan (para validar):** se mantienen `z.string().email()` y `.url()` (obsoletos en zod 4 pero soportados): `z.email()`/`z.url()` comprueban el formato antes que `.min`/`.trim` y cambiarían el mensaje del email vacío y rechazarían URLs con espacios alrededor.
- **Discrepancias (R1):** `zodResolver` se usa en 6 archivos (`LoginForm`, `RegisterForm`, `ProfileEditForm`, `NewProposalForm`, `ForgotPasswordPage`, `ResetPasswordPage`), no en 7, y sus imports no cambian en la v5. El formulario de lista (`MyListsPage` + `MyListFormFields`) no usa zod (un título vacío se ignora en `useMyListsPage`); se probó solo como regresión.
- **Comparación antes/después:** `diff antes-schemas.json despues-schemas.json` vacío (30 casos, incluidos las uniones de `username`, `avatar` e `image_path`, el caso combinado del perfil y los tres `refine`) y `diff antes-forms.json despues-forms.json` vacío (25 escenarios: textos de error visibles, toasts, y método, URL y cuerpo de cada petición válida; 0 `pageerror` y 0 `console.error`). No hizo falta ninguna corrección del paso 4: las uniones y el `refine` de objeto dan los mismos mensajes en zod 4.
- **Comprobación "falla antes":** `pnpm audit --json` con zod 3.25.76 dio GHSA-mrhx-c7xc-m3w5 (alta, `<4.6.6`); ahora `pnpm audit`, `--prod` y `--dev` dicen "No known vulnerabilities found". Además, con zod 4 y **sin** el cambio de `schemas.js`, el diff de esquemas detecta las casillas del registro con "Invalid input: expected true" (5 líneas distintas); con el cambio, vacío.
- **Verificación:** `pnpm install --frozen-lockfile`, `build`, `check:classes` y `test:seo` (45 pass) en verde; `pnpm-workspace.yaml` sin cambios; `visual-check` de `/login`, `/register`, `/forgot-password` (360 y 1440) y de `/profile`, `/mis-listas` y `/peliculas/proposals/new` con sesión: 12 comprobaciones, 0 fallos.
- **Desviaciones del plan:** ninguna.

## F5-16 · Fusión en `main` y paso a producción (HUMANO)

**Depende:** F5-15, F5-24, F5-25 y F5-26 a F5-38

Sustituye a la F1-11 (D7). El humano:
1. Revisa la rama y fusiona `rediseno-fase-0` en `main` (ningún agente lo hace, R11).
2. Ejecuta el *runbook* único de [../infra/produccion.md](../infra/produccion.md) §5 (F5-13), pausando el despliegue automático de Vercel durante la ventana.
3. Anota aquí la fecha y el resultado: duración de la importación, ítems por categoría, tareas programadas, incidencias. Marca F1-11 como `hecho` con una remisión a esta ficha.

**Hecho cuando:** producción sirve Kudos 2.0 con las 4 categorías, la web de Vercel apunta a la API nueva y las comprobaciones del *runbook* se cumplen.

**Hecho (03-12-2026).** El humano fusionó el PR #149 desde la web, porque la protección de `main` no deja hacerlo con `gh pr merge`. Después siguió el *runbook* desde el VPS, con el orquestador guiándolo orden a orden. Horas del VPS (UTC+1):
- **Paso 1:** faltaban 6 variables (`TMDB_API_TOKEN`, `IGDB_CLIENT_ID`, `IGDB_CLIENT_SECRET`, `CATALOG_USER_AGENT`, `CATALOG_IMPORT_LIMIT` y `LEGAL_CONTACT_EMAIL`); el humano las rellenó.
- **Paso 2 (pausa de Vercel):** se omitió, porque aún no había usuarios y el ajuste no estaba donde decía el *runbook* (corregido en §5).
- **Paso 3:** copia de la base de datos a las 17:08. `backup-storage.sh` no existía en el `main` antiguo, así que se ejecutó después del *pull*, antes del reset.
- **Pasos 5 a 7:** `deploy.sh` terminó a las 17:20 con los 6 servicios en marcha, y el reset salió bien a las 17:22.
- **Paso 8:** importación lanzada a las 17:24. Las 300 películas, 300 series y 300 videojuegos se importaron en la primera hora. Los destinos (unos 25 minutos de listado y después la cola) ya habían terminado el 04-12. El 04-12, la tarea de las 04:00 (`catalog:fetch-new --all`) añadió otros 300 por categoría.
- **Resultado (04-12, API pública):** 600 películas, 600 series, 600 videojuegos y 2.145 destinos.
- **Paso 9:** `/api/categories` devuelve las 4 categorías en orden.
- **Paso 10:** `kudos.dcerdan.es` sirve el *bundle* nuevo. Muestra las 4 categorías sin imágenes rotas, y la ficha de un destino lleva la atribución de Commons. Las llamadas a `api.kudos.dcerdan.es` responden 200, sin errores de CORS ni avisos en la consola.

**Incidencias:**
- **Fotos de los videojuegos.** Tardaron horas en aparecer, porque sus `DownloadItemImagesJob` comparten la cola `catalog` con las importaciones y se procesan en orden (FIFO). No es un fallo.
- **Fichas sin imagen.** 51 se quedaron sin imagen: 46 destinos cuya descarga falló sin reintento y 5 fichas de TMDB sin póster.
- **Destinos que no lo son.** Entraron condados de EE. UU., provincias, municipios y áreas metropolitanas, y algunos lugares están duplicados.
- **Paso 9, terminado el 06-12.** `schedule:list` muestra las 7 tareas y `queue:failed` está vacío.

La segunda y la tercera pasan a la [F5-42](#f5-42--destinos-lugares-que-no-son-destinos-duplicados-y-fotos-sin-reintento-int).

---

## Después de `main`

Fichas más breves. Se planifican cuando F5-16 esté hecha. Para entonces, la rama base es `main` (F5-14).

## F5-39 · Imágenes del backend en GHCR con la etiqueta del commit (INFRA)

**Depende:** F5-16 · **Cierra:** —

**Contexto:** el humano decide (2026-12-03) automatizar los despliegues de `main` como se hace en el sector. Hoy `deploy.sh` hace `git pull` y `docker compose build` en el VPS. No hay forma rápida de volver a la versión anterior, y el servidor compila con su poca CPU y sus 40 GB de disco. El primer paso es que el CI construya la imagen una sola vez y el VPS solo la descargue, de modo que se despliegue exactamente lo que se probó.

**Pasos:**
1. Un *workflow* que, en cada push a `main` con el CI en verde, construye las imágenes del backend (`app`, y `nginx` si tiene imagen propia) para `linux/amd64` y las publica en `ghcr.io/<propietario>/kudos-api` con dos etiquetas: el SHA corto del commit y `main`. Las *actions* se fijan por SHA y el `GITHUB_TOKEN` lleva solo `packages: write` y `contents: read`.
2. `Backend/compose.prod.yml` usa `image: ghcr.io/…:${KUDOS_TAG:-main}`. Se conserva un modo de construcción local para probar.
3. `deploy.sh` acepta una etiqueta (`./deploy.sh <sha>`): hace `docker compose pull` de esa etiqueta en lugar de `build` y guarda en `~/apps/kudos/.deployed-tag` la etiqueta desplegada y la anterior. Sin etiqueta sigue funcionando como hoy, para el primer despliegue del *runbook*.
4. Documenta en `docs/infra/produccion.md` cómo descargar las imágenes: si el paquete de GHCR es privado, el VPS necesita un token de solo lectura (`read:packages`), y eso lo hace el humano en F5-41.

**Hecho cuando:**
- `actionlint` pasa sobre el *workflow* nuevo.
- En local, `KUDOS_TAG=<sha> docker compose -f compose.prod.yml config` es válido y apunta a la imagen de GHCR, y `SKIP_PULL=1 ./deploy.sh` con construcción local sigue funcionando.
- Tras fusionar, el *workflow* publica la imagen con la etiqueta del commit, comprobado con `gh api` sobre los paquetes.

**Notas (F5-39):**
- **Archivos tocados:** `.github/workflows/images.yml` (nuevo: `workflow_run` sobre `Tests` en `main`, `permissions: {}` y `publish` con `contents: read` y `packages: write`; *actions* por SHA; imágenes `kudos-api` (`app`) y `kudos-web` (`web`) para `linux/amd64`, con el SHA corto de 7 caracteres y `main`, y caché `gha`), `Backend/compose.prod.yml` (`image: ghcr.io/d4vc3r/kudos-{api,web}:${KUDOS_TAG:-main}`, `build:` conservado), `deploy.sh` (etiqueta como argumento, `compose pull app nginx` en lugar de `build`, comprobación de las dos imágenes antes de migrar, `docker tag … kudos-api:latest`, `.deployed-tag` con `current=` y `previous=`, y limpieza de etiquetas antiguas), `.gitignore` (`/.deployed-tag`), `.github/workflows/tests.yml` (job `scripts`: `shellcheck` v0.10.0 y la prueba del script de despliegue). Documentación: `docs/infra/produccion.md` (§3 `KUDOS_TAG` y §6 nueva) y `deploy/README.md` (tabla, función `kudos-dc`, operación diaria).
- **Tests nuevos:** `deploy/tests/run-deploy-script-test.bash`, con `docker` y `git` falsos y seis casos: `sin_etiqueta`, `con_etiqueta`, `sha_completo`, `misma_etiqueta`, `etiqueta_invalida` y `con_git_pull`. No hay tests PHPUnit (no se toca PHP). Solo se ejecuta en el CI: ningún agente ejecuta el script de despliegue ni su prueba en local (R10).
- **Decisiones del plan (para validar):** el job de scripts va en `tests.yml` y no en un workflow aparte, así que si falla también bloquea la publicación de imágenes; `KUDOS_TAG` no va en los `.env.*.example`, se documenta en `produccion.md` §3; la imagen de nginx también se publica (`kudos-web`) porque tiene etapa propia en el `Dockerfile`; `kudos-api:latest` se mantiene con un `docker tag` para `backup-storage.sh`; `kudos-dc` pasa de alias a función para leer la etiqueta de `.deployed-tag`.
- **Discrepancias (R1):** la ficha dice «`~/apps/kudos/.deployed-tag`»; el script lo escribe en `<raíz del repositorio>/.deployed-tag`, que en el VPS es la misma ruta. El «hecho cuando» pide `SKIP_PULL=1 ./deploy.sh` con construcción local: se cubre con la prueba de los falsos (`sin_etiqueta`) y con una construcción local de `compose.prod.yml`, no ejecutando el script con Docker real.
- **Comprobación "falla antes":** no aplica a PHPUnit. La prueba del script depende de que el CI la ejecute; en local solo se comprobó la sintaxis (`bash -n`) y `shellcheck` sobre el propio archivo de prueba (sin avisos).
- **Verificación local:** `actionlint` 1.7.12 sobre `images.yml` y `tests.yml` sin avisos; `compose config --quiet` correcto y `config --images` da `ghcr.io/d4vc3r/kudos-{api,web}:abc1234` con `KUDOS_TAG=abc1234` y `:main` sin ella; `compose build app nginx` con `KUDOS_TAG=verificacion-local` construye las dos imágenes y se borran después. Pendiente en el CI del PR: `shellcheck` sobre `deploy.sh` y la prueba de los falsos; y, tras fusionar, `gh api /users/D4VC3R/packages/container/kudos-api/versions` con el SHA corto y `main`.
- **Desviaciones del plan:** ninguna.

## F5-40 · Pipeline de despliegue con aprobación, copia previa, salud y vuelta atrás (INFRA)

**Depende:** F5-39 · **Cierra:** —

**Contexto:** con las imágenes en GHCR (F5-39), el despliegue se automatiza con las medidas habituales:
- Despliega cuando el humano lo decide, no en cada fusión: el ciclo fusiona varias tareas al día en `main`.
- Copia la base de datos antes de migrar, porque volver a la imagen anterior no deshace una migración.
- Comprueba la salud tras desplegar y vuelve sola a la versión anterior si falla.
- Publica el frontend después del backend, para que no use campos de la API que aún no existen.

Hoy Vercel publica el frontend por su cuenta en cada push a `main`.

**Pasos:**
1. `.github/workflows/deploy.yml`:
   - **Disparo:** al publicar una *release* de GitHub (`v*`) y con `workflow_dispatch` (etiqueta o SHA como entrada).
   - **Ejecución:** `environment: production`, con la aprobación obligatoria del humano configurada en F5-41, y `concurrency: deploy-production` sin cancelar el que está en curso.
   - **Comprobaciones previas:** que el commit está en `main`, que su CI está en verde y que la imagen existe en GHCR.
   - **Seguridad:** las *actions* se fijan por SHA y los permisos son los mínimos.
2. **Conexión:** por SSH con la clave de despliegue y `known_hosts` fijado, ambos en los *secrets* del entorno `production`. En el VPS, la clave solo puede ejecutar un *script* de entrada (`command=` en `authorized_keys`, F5-41), que recibe la etiqueta y valida su formato.
3. **`deploy.sh`, en este orden:**
   1. `deploy/backup-db.sh`; si falla, no se sigue.
   2. `pull` de la etiqueta.
   3. `migrate --force`.
   4. `up -d`.
   5. Comprobación de `/up` con reintentos.
   6. Si la comprobación falla, vuelve a la etiqueta anterior de `.deployed-tag`, avisa de que las migraciones no se han deshecho y sale con error.
4. **Vercel:**
   - se desactiva el despliegue automático de producción desde `main` (`git.deploymentEnabled` en `Frontend/vercel.json`, sin tocar las vistas previas de los PR);
   - el *workflow* lanza el *deploy hook* de producción, guardado en un *secret*, solo cuando el backend ya está sano.
5. **Documentación:**
   - `docs/infra/produccion.md`: cómo desplegar (crear una *release*), cómo volver atrás (`workflow_dispatch` con la etiqueta anterior) y qué hacer si una migración rompe (restaurar la copia).
   - En la guía de agentes, la regla de migraciones compatibles hacia atrás (*expand/contract*: no se borra ni se renombra una columna en el mismo despliegue que deja de usarla).
6. Después de F5-16, ningún agente lanza el *workflow* ni crea *releases*: eso es del humano (R10).

**Hecho cuando:**
- `actionlint` y `shellcheck` pasan.
- Un test de `deploy.sh` en local, con Docker y una etiqueta inexistente o un `/up` simulado que falla, demuestra que no migra sin copia previa y que vuelve a la etiqueta anterior.
- La prueba de punta a punta la hace el humano en F5-41.

**Notas (F5-40):**
- **Archivos tocados:** `deploy.sh` (copia previa con `deploy/backup-db.sh` y `SKIP_BACKUP=1` solo para el primer despliegue; migración con aviso si falla; `api_healthy` con reintentos sobre `HEALTH_URL`, `HEALTH_RETRIES` y `HEALTH_DELAY`; `rollback` a la etiqueta de `.deployed-tag`, que avisa de que las migraciones no se deshacen y sale con error; `.deployed-tag` solo se escribe si `/up` responde), `deploy/deploy-entry.sh` (nuevo, modo 755: solo acepta el SHA corto de `SSH_ORIGINAL_COMMAND`, ignora `SKIP_PULL` y `SKIP_BACKUP` y hace `exec` de `deploy.sh`), `.github/workflows/deploy.yml` (nuevo: release `v*` o `workflow_dispatch`, `concurrency` sin cancelar, job `check` con la referencia, `main`, el CI en verde y las imágenes en GHCR, y job `deploy` en el entorno `production` con SSH, comprobación externa de `/up` y *deploy hook*), `.github/workflows/tests.yml` (paso nuevo en el job `scripts`), `Frontend/vercel.json`. Documentación: `docs/infra/produccion.md` (§3, §6 y §7 nueva), `deploy/README.md`, `docs/guia-agentes.md` (R5: *expand/contract*).
- **Tests nuevos:** `deploy/tests/run-deploy-script-test.bash` se amplía con `curl` y la copia falsos y siete casos (`copia_previa`, `copia_falla`, `etiqueta_inexistente`, `salud_reintenta`, `salud_falla_vuelve_atras`, `salud_falla_sin_anterior` y `sin_copia_primer_despliegue`), sin quitar ninguno. `deploy/tests/run-deploy-entry-test.bash` (nuevo): `sha_corto_valido`, `ignora_variables` y `rechaza_invalidas`. No hay tests PHPUnit (no se toca PHP).
- **Decisiones del plan (para validar):** el *deploy hook* construye la punta de `main`, así que si el commit desplegado no lo es, no se publica el frontend y el *workflow* avisa; el `ignoreCommand` pasa a construir siempre en producción (`[ "$VERCEL_ENV" != production ] && git diff --quiet …`); `SKIP_BACKUP=1` es solo para el primer despliegue; tras fusionar, nada publica el frontend hasta la F5-41. El script de entrada se llama `deploy/deploy-entry.sh` y el *workflow* solo envía el SHA corto.
- **Discrepancias (R1):** ninguna con el código. El aviso de «migraciones no deshechas» se imprime antes de intentar la vuelta atrás, también cuando no hay versión anterior.
- **Comprobación "falla antes":** el arnés ampliado, ejecutado contra el `deploy.sh` de `HEAD` (extraído con `git archive` a un directorio temporal), pasa los casos antiguos y falla en `copia_previa` (no hay copia). Con el script nuevo pasan los 13 casos, y el de entrada pasa sus 3.
- **Verificación local:** `actionlint` 1.7.12 sobre todos los *workflows* y `shellcheck` v0.10.0 sobre `deploy/*.sh` y `deploy/tests/*.bash`, sin avisos; `json.tool` sobre `Frontend/vercel.json`. Los dos arneses se ejecutaron en local solo con falsos. Pendiente en el CI del PR: `shellcheck` sobre `deploy.sh` (la regla del repositorio impide lanzarlo desde un agente) y el job «Scripts».
- **Correcciones tras la verificación:** un fallo de `docker compose up -d` con etiqueta ahora sigue el mismo camino que un `/up` caído (`rollback` recibe el motivo); si la propia vuelta atrás falla, lo dice y sale con error sin reintentar. El modo sin etiqueta no cambia. El `docker tag … kudos-api:latest` pasa a después de migrar, para que un fallo de migración no mueva el alias a la imagen nueva. Casos nuevos en el arnés: `up_falla_vuelve_atras`, `vuelta_atras_falla` y `migracion_falla` (el primero falla contra el script sin la corrección).
- **Corrección tras el CI:** el test SEO `Frontend/tests/seo/vercel-config.test.js` comprobaba el `ignoreCommand` antiguo y fallaba en el job «Frontend (build)». Ahora comprueba el nuevo y `git.deploymentEnabled` (`main: false`), y un test nuevo (`vercel_ignore_command_always_builds_in_production_and_diffs_in_previews`) ejecuta el comando con `sh` y un `git` falso: en producción siempre construye sin mirar git, y en las vistas previas salta el build solo si el commit no toca el frontend. Con el `ignoreCommand` antiguo fallan los dos tests.
- **Desviaciones del plan:** ninguna.

## F5-41 · Configuración del despliegue en el VPS, GitHub y Vercel (HUMANO)

**Depende:** F5-40 · **Cierra:** —

**Contexto:** las piezas de F5-39 y F5-40 necesitan credenciales y ajustes en producción que solo puede tocar el humano (R10). Los agentes le dejan en `docs/infra/produccion.md` las órdenes exactas.

**Pasos (humano):**
1. **VPS:**
   - genera una clave SSH solo para desplegar y añádela a `authorized_keys` con `command="…/deploy-entry.sh",no-pty,no-port-forwarding,no-agent-forwarding,no-X11-forwarding`;
   - si el paquete de GHCR es privado, `docker login ghcr.io` con un token de solo lectura.
2. **GitHub:**
   - crea el entorno `production`, con tu aprobación obligatoria y solo para `main` y las etiquetas `v*`;
   - guarda en ese entorno los *secrets*: la clave privada, el host, el `known_hosts` y la URL del *deploy hook* de Vercel.
3. **Vercel:**
   - crea el *deploy hook* de producción;
   - comprueba que un push a `main` ya no publica producción por su cuenta.
4. **Prueba:**
   - publica una *release* (`v2.0.1`), apruébala y comprueba en el registro que hizo la copia, migró, pasó `/up` y publicó el frontend;
   - después, vuelve a la etiqueta anterior con `workflow_dispatch` para probar la vuelta atrás.

**Hecho cuando:** el despliegue y la vuelta atrás funcionan de punta a punta y la fecha y el resultado quedan anotados aquí.

**Hecho (07-12-2026).**
- **VPS:**
  - Lo hizo el agente, con permiso del humano: `git pull` a 8275d43, la clave `kudos-deploy` en `authorized_keys` con `command="/home/davcer/apps/kudos/deploy/deploy-entry.sh",restrict` (`restrict` incluye `no-pty` y los demás `no-*`) y la función `kudos-dc` en lugar del alias.
  - Probado desde el propio VPS: con esa clave, `ls -la`, `main` y la orden vacía dan "Etiqueta no válida" y no despliegan.
  - La clave privada se borró del VPS después de guardarla en GitHub.
  - Las imágenes de GHCR son públicas: no hizo falta `docker login`.
- **GitHub y Vercel (humano):** el entorno `production`, con aprobación obligatoria y solo para `main` y `v*`; sus cuatro *secrets*; el *deploy hook* de `main`. «Scripts (shellcheck y deploy.sh)» pasa a ser un check obligatorio de `main`.
- **Prueba** (el humano aprobó cada ejecución), con la *release* `v2.0.0` en lugar de `v2.0.1`, porque es la primera de Kudos 2.0:
  - `v2.0.0` (8275d43): copia de la base de datos, "Nothing to migrate", `/up` y frontend publicado.
  - Vuelta atrás con `workflow_dispatch` a `cacd773`: se desplegó y el frontend no se publicó, con el aviso esperado (no es la punta de `main`).
  - Vuelta a `v2.0.0`: ídem que la primera.
  - Las tres ejecuciones terminaron bien.
- **Al terminar:** `.deployed-tag` dice `current=8275d43` y `previous=cacd773`. Hay tres copias en `~/backups/kudos`. La API y la web responden 200. El humano borró la imagen antigua `kudos-web:latest`.

## F5-42 · Destinos: lugares que no son destinos, duplicados y fotos sin reintento (INT)

**Depende:** F5-16 · **Cierra:** —

**Contexto:** tras el paso a producción (F5-16), un repaso de los 2.145 destinos por la API pública (04-12-2026) encontró cuatro problemas.

1. **Lugares que no son destinos, todos con `kind: ciudad`.** Ejemplos:
   - condados de EE. UU.: "condado de Hamilton" sale 3 veces, sin el estado;
   - "Provincia de Konya";
   - "Municipio de Monterrey", "Municipio de Puebla" y "Municipio de Tonalá";
   - "Zona Metropolitana de Juárez y El Paso".

   La causa está en `citiesQuery()` de `WikidataPlaceProvider`. Pide `wdt:P31/wdt:P279*` sobre ciudad (Q515) y municipio (Q15284), y en Wikidata los condados, las provincias y las áreas metropolitanas descienden de municipio por la jerarquía de subclases.
2. **El mismo lugar, dos veces.** Copenhague, Malmö y Bremen aparecen dos veces cada uno, porque la ciudad y su municipio o *land* son ítems distintos de Wikidata y los dos tienen foto, población y eswiki.
3. **Homónimos imposibles de distinguir.** Fuzhou, Suzhou, Taizhou y Yulin son dos ciudades chinas cada una, y San José, Santo Domingo, Córdoba o Valencia están en varios países. Son lugares distintos y deben quedarse, pero la tarjeta solo muestra el país y, entre ciudades del mismo país, no hay forma de saber cuál es cuál.
4. **46 destinos sin foto**, entre ellos India, Yakarta, La Paz, Bangalore y Bielorrusia. Todos tienen P18 (la consulta lo exige). El diagnóstico del 06-12-2026 encontró tres causas:
   - **Casi todos tienen el autor vacío.** El campo `Artist` de su archivo en Commons está vacío, y `WikidataPlaceProvider::images()` descarta la foto sin intentar descargarla ("la foto de Commons no tiene licencia o autor; no se guarda"). Comprobado en Commons:
     - Yakarta (`Jakarta.jpg`, "Copyrighted free use") y Bielorrusia (`Satellite image of Belarus in December 2002.jpg`, dominio público) no tienen autor, pero tampoco lo exigen (`AttributionRequired: false`).
     - La Paz (`La Paz-center.jpg`, CC BY-SA 3.0) sí exige atribución (`AttributionRequired: true`) y no tiene autor. Su archivo da el usuario que lo subió ("Paul Richter").
   - **Algunos países tienen un mapa como P18:** India (`India-locator-map-blank.svg`), Vanuatu (`Vanuatu Provinces.JPG`) y Papúa Nueva Guinea (`Papua New Guinea map.png`). Aunque se guardara, no es una foto del destino.
   - **Solo 4 descargas fallaron**, según el registro del worker: 2 por *timeout* en la petición `HEAD` (10 s, `RemoteImageDownloader`) y 2 porque Commons devolvió un formato no permitido (seguramente GIF). `DownloadItemImagesJob` captura el error, deja un aviso en el registro y guarda la lista vacía, sin reintentar. `queue:failed` está vacío.

   Las 5 fichas de TMDB sin imagen ("Die Johannes B. Kerner Show", "Alpha Forum", "ZIBB", "Love?" y "Sesión Continua") no tienen póster en TMDB: quedan fuera de esta tarea.

**Diagnóstico (06-12-2026, humano en el VPS):** hecho; el resultado está en el punto 4. `schedule:list` y `queue:failed` cierran el paso 9 de la F5-16.

**Pasos:**
1. **Alcance de la consulta.**
   - Excluye de `citiesQuery()` los ítems cuyo P31 desciende de condado, provincia, área metropolitana u otra división administrativa que no sea una ciudad. El planificador confirma los QID en WDQS antes de escribir el plan (por ejemplo, Q47168 condado de EE. UU., Q28575 condado, Q34876 provincia y Q1907114 área metropolitana).
   - Comprueba que Madrid, Copenhague y las capitales de provincia españolas siguen entrando.
2. **Duplicados.** En `rows()`, cuando dos candidatos del mismo país tienen el mismo nombre y sus coordenadas (P625) están a menos de 25 km, se queda uno solo:
   - el que es instancia directa de ciudad;
   - si los dos lo son, el de mayor población.

   Los homónimos lejanos (Fuzhou, Córdoba…) se conservan.
3. **Región.**
   - Atributo nuevo `region`: la división de primer nivel del país, sacada de P131 subiendo hasta la que cuelga directamente del país. Se muestra en la tarjeta y en la ficha junto al país ("ciudad · Fujian, República Popular China").
   - El JSON solo se amplía (R7), y el `attribute_schema` de destinos lo declara.
4. **Fotos.**
   1. **Autor vacío.** `CommonsClient::imageInfo()` pide también `AttributionRequired` (en `iiextmetadatafilter`) y el usuario que subió el archivo (`iiprop=user`).
      - Sin `Artist` y con `AttributionRequired: false` (dominio público, uso libre), la foto se guarda sin autor, y la atribución muestra la licencia y el enlace a Commons.
      - Sin `Artist` y con atribución obligatoria, el autor es el usuario que subió el archivo.
      - Sin licencia, la foto se sigue descartando.
      - Revisa que el frontend muestre bien una atribución sin autor.
   2. **Mapas.** Si el P18 de un país es un SVG o su nombre contiene `map` o `locator`, se usa el P18 de su capital (P36). Si no hay, el país entra sin foto.
   3. **Reintento.** Si `DownloadItemImagesJob` no consigue ninguna imagen de un ítem que no tenía ninguna, lanza la excepción para que la cola lo reintente con su *backoff*. Si el error es un 429, lo libera con el `Retry-After`.
5. **Comando para el humano** que limpia lo que ya está en producción (`--dry-run` lista sin tocar nada):
   - vuelve a encolar la descarga de fotos de los ítems sin imagen;
   - retira los destinos que ya no cumplen el alcance o que son duplicados, igual que retira `catalog:purge-stale`;
   - rellena `region` en los destinos existentes.
6. Documenta el comando en `docs/infra/produccion.md`. Lo ejecuta el humano tras el siguiente despliegue (R10), primero con `--dry-run`.

**Hecho cuando:**
- Hay tests con `Http::fake()` (R4) para cada pieza:
  - la consulta excluye las clases nuevas;
  - la deduplicación conserva un solo Copenhague y los dos Fuzhou;
  - `region` se rellena;
  - una foto sin `Artist` se guarda según `AttributionRequired`, y un país con mapa toma la foto de su capital;
  - el *job* lanza la excepción o libera el trabajo cuando todo falla;
  - el comando, con y sin `--dry-run`.
- El humano ejecuta el comando en producción y anota aquí cuántos destinos se retiraron y cuántas fotos se recuperaron.

**Notas (F5-42):**
- **Archivos tocados:**
  - Backend: `config/catalog.php` (`places.duplicate_radius_km`, 25), `WikidataPlaceProvider.php` (`EXCLUDED_CITY_CLASSES`, `CITY_CLASSES`, `scopeCondition()`, `citiesQuery()` con coordenadas e `isCity`, `rows()` sin duplicados, `duplicates()`, `classify()`, `region()`, foto de la capital cuando el P18 de un país es un mapa, `images()` con `AttributionRequired`, y `region` en `ATTRIBUTE_SCHEMA`), `CommonsClient.php` (`attribution_required` y `uploader`), la migración `2026_12_07_000000_add_region_to_destinos_attribute_schema.php`, `RemoteImageRateLimitedException.php` (nueva), `RemoteImageDownloader.php` (429), `DownloadItemImagesJob.php` (lanza o libera) y `Console/Commands/Catalog/RepairPlacesCommand.php` (nuevo).
  - Frontend: `lib/attribution.js`, `ItemImageCredit.jsx`, `lib/attributes.js` (`joinRegionWithCountry`) y `AttributeChips.jsx`.
  - Documentación: `produccion.md` §8, `fuentes-externas.md`, `pipeline-catalogo.md` y `legal/cumplimiento.md`.
- **Tests nuevos:**
  - `WikidataPlaceProviderTest`: 10 (exclusión en la consulta, deduplicación con Copenhague y Fuzhou, `duplicates()`, región, país sin región, foto sin autor en dominio público y con usuario, país con mapa con y sin foto en la capital, `classify()`).
  - `CommonsClientTest`: 1. `DownloadItemImagesJobTest`: 2. `RemoteImageDownloaderTest`: 2 (el segundo, un `Retry-After` que no es un entero). `RepairPlacesCommandTest`: 3. `AddRegionToDestinosSchemaMigrationTest`: 2.
  - Fixtures nuevos: `sparql-ciudades-Q35.json`, `sparql-ciudades-Q148.json`, `sparql-region-Q2807.json`, `Q29-espana-mapa.json` y las dos de `imageinfo-sin-autor-*`.
- **Decisiones del plan (para validar):** Q1952852 (municipio de México) puede quitar alguna ciudad que solo exista como municipio; la lista `CITY_CLASSES` de clases que nunca se excluyen (sin ella se pierde Berlín); Vanuatu sigue mostrando un mapa (`Vanuatu Provinces.JPG` no cumple la regla); México tardó 26,6 s en WDQS; `region` es un chip sin filtro.
- **Detalles de implementación:**
  - `catalog:repair-places` encola la reimportación solo de lo que no se retira; la tabla de retirados muestra QID, nombre, país y motivo.
  - Una ciudad que Wikidata no devuelve en `classify()` se conserva.
  - `rows()` agrupa los duplicados por consulta (un solo país por consulta), así que los candidatos llevan `country => ''`.
- **Discrepancias (R1):** ninguna con el código. Se ajustaron tests existentes sin borrar ninguno: `ActivateDestinosCategoryMigrationTest` compara con el esquema de 4 campos que escribe esa migración (la constante ya lleva `region`); `test_no_descarga_de_un_host_que_resuelve_a_una_ip_privada` espera ahora la excepción (el ítem no tenía imágenes); los tests de `WikidataPlaceProviderTest` que falseaban Wikidata sin SPARQL añaden la consulta de la región.
- **Comprobación "falla antes":** los tests de `DownloadItemImagesJobTest` ejecutados contra el job de `HEAD` fallan en `si_fallan_todas_y_no_tenia_imagenes_lanza_para_reintentar`, en `un_429_libera_el_job_con_retry_after` y en el de la IP privada (ya no espera guardar `[]`); con el job nuevo pasan los 11.
- **Verificación:** `sail test` (1011 pasan), `pint --test` y `pnpm build` en verde; `migrate:fresh`, `rollback --step=1` y `migrate` sobre `testing` sin errores. El pie sin autor se comprobó con `getCommonsImageCredit` (autor `null` con la licencia y la página de Commons); no hay prueba visual en navegador.
- **Producción (07-12-2026, con la F5-44 desplegada en `v2.0.2`):** el humano ejecutó `catalog:repair-places` después de revisar el `--dry-run`.
  - Retiró 280 destinos: 277 fuera del alcance y 3 duplicados.
  - Encoló 1.705 reimportaciones: 35 destinos sin foto y 1.698 ciudades sin región (28 estaban en las dos listas).
  - Con la cola terminada (medido el 10-12-2026 con la API pública, sobre los 1.865 destinos activos), se recuperaron **34 de las 35 fotos** (solo Pikine sigue sin foto) y **1.608 de las 1.698 regiones**.
  - Las 90 ciudades que siguen sin región son capitales o divisiones de primer nivel que en Wikidata cuelgan directamente del país (Viena, Berlín, Tokio, Seúl, Moscú…). `region()` busca una división intermedia entre la ciudad y el país, y no la hay: es lo esperado.
  - **Observado al medir, sin tarea todavía:**
    - Algunas ciudades llevan un país histórico: Leópolis, «Ducado de Polonia (960-1025)»; Fráncfort del Meno, «reino de los francos en la época merovingia».
    - Siguen activos lugares que no son ciudades: «Provincia de Phrae», Quảng Ninh, «Área metropolitana de Buenos Aires» y «Bordeaux Métropole».
- **Desviaciones del plan:** el plan suponía que el chip de `region` se veía sin tocar ningún componente, pero la tarjeta solo pinta dos valores y perdía el país; la región se une al país en un solo chip («Comunidad de Madrid, España»), tanto en la tarjeta como en la ficha.

## F5-43 · SEO: robots, sitemap y portada y categorías indexables (BE, FE, INFRA)

**Depende:** F5-16 · **Cierra:** —

**Contexto:** cuatro días después del paso a producción, Google no tiene indexado `kudos.dcerdan.es`. La F2-10 ya sirve a los rastreadores las fichas, las listas y los perfiles con título, descripción, `canonical`, OG y JSON-LD (`Frontend/api/meta.js` y `api/_lib/seo.js`). Comprobado desde fuera el 07-12-2026:
- `/robots.txt` y `/sitemap.xml` no existen. La reescritura general `/(.*)` → `/index.html` de `vercel.json` devuelve la portada con un 200.
- La portada y las categorías, también para Googlebot, solo llevan `<title>Kudos</title>`: sin descripción ni OG, y con el cuerpo vacío (`<div id="root"></div>`). Un rastreador que no ejecuta JavaScript no encuentra ningún enlace a las fichas.
- Una ruta que no existe (`/esto-no-existe-xyz`) devuelve 200 con la portada. Google lo trata como *soft 404*. Una ficha que no existe sí da 404 a los rastreadores.
- No hay JSON-LD `WebSite`/`Organization`: nada relaciona el nombre «Kudos» con el dominio.

**Pasos:**
1. **`robots.txt`**, estático en `Frontend/public/`, que tiene prioridad sobre las reescrituras:
   - permite todo menos las rutas privadas de la SPA (cuenta, ajustes, administración…); el planificador las saca del *router*;
   - termina con `Sitemap: https://kudos.dcerdan.es/sitemap.xml`.
2. **`sitemap.xml` dinámico**, generado por la API, que tiene los datos:
   - Ruta pública de Laravel, sin autenticación, que devuelve XML (`application/xml`) con la portada, las categorías, las fichas activas (`lastmod` = su última actualización) y las listas públicas. Quedan fuera las no listadas (F3, `noindex`), las privadas y los ítems inactivos. Los perfiles, solo si su página es pública e indexable.
   - Las URL son absolutas, del frontend (`config('app.frontend_url')` o la que ya use la API para los enlaces; el planificador la localiza). Con más de 50.000 URL, índice de *sitemaps* por páginas. Hoy hay unas 4.000.
   - En caché unas horas y sin consultas N+1, con `cursor()` o `chunk`.
   - `vercel.json` reescribe `/sitemap.xml` a la API (va antes de la regla general), así Google lo lee en el dominio del frontend.
3. **Portada y categorías para rastreadores**, ampliando `api/meta.js` y `api/_lib/seo.js` con la misma regla `has` por *user-agent*:
   - `/` y `/:categorySlug` (solo los slugs de categoría que existen; el resto sigue en la SPA) con un título descriptivo ("Kudos · Vota y descubre las mejores películas, series, videojuegos y destinos" y "Películas · Kudos" o similar), `description`, `canonical`, OG y `twitter:card`;
   - en la portada, JSON-LD `WebSite` (`name: "Kudos"`, `url`) y `Organization`; en las categorías, `ItemList` con sus primeras fichas;
   - en el `<div id="root">`, HTML sencillo con un `<h1>`, un párrafo y enlaces a las fichas más votadas de cada categoría, para que el rastreador pueda seguir enlaces. React lo sustituye al montar, así que el usuario no lo ve; es el mismo contenido que la SPA, no *cloaking*.
4. **SPA:**
   - `index.html` lleva una `description` y un título por defecto mejores que "Kudos";
   - la portada y las categorías fijan su título y su descripción como ya lo hacen las fichas;
   - la página de "no encontrado" añade `<meta name="robots" content="noindex">`.
5. **Tests** sin red (R4):
   - Laravel: el *sitemap* incluye fichas y listas públicas y excluye las inactivas, las no listadas y las privadas; XML válido.
   - `pnpm test:seo`: las meta y el JSON-LD de la portada y las categorías, los enlaces del cuerpo, una categoría inexistente que no se reescribe, las reglas nuevas de `vercel.json` en su orden y el contenido de `robots.txt`.
6. **Documentación:** `docs/infra/produccion.md` explica cómo comprobarlo (`curl -A Googlebot …`) y los pasos del humano.

**Hecho cuando:** los tests de los dos lados pasan, y con el emulador local (`node scripts/vercel-local.mjs`), un rastreador recibe en `/` y en una categoría las meta, el JSON-LD y los enlaces, y `/sitemap.xml` y `/robots.txt` responden con su tipo correcto.

**Después del despliegue (humano, no bloquea la tarea):**
1. Da de alta `kudos.dcerdan.es` en Google Search Console como propiedad de dominio, con un registro TXT en OVH.
2. Envía `https://kudos.dcerdan.es/sitemap.xml`.
3. Pide la indexación de la portada.
4. Haz lo mismo en Bing Webmaster Tools, si quieres.
5. Enlaza Kudos desde dcerdan.es y desde el README del repositorio.

**Notas (F5-43):**
- **Archivos tocados:**
  - Backend: `config/seo.php`, `app/Services/SitemapService.php`, `app/Http/Controllers/Seo/SitemapController.php` y `routes/api.php` (`GET /api/sitemap.xml`, fuera del grupo `auth.optional`).
  - Frontend: `api/_lib/seo.js` (`buildHomeMeta`, `buildCategoryMeta`, `injectMeta` con `bodyHtml` y sin `description` duplicada, `parseRoute`, `resolveHomePage` y `resolveCategoryPage`) y `api/meta.js`; `public/robots.txt`, `vercel.json`, `vite.config.js` (plugin `spa-as-app-html`) y `scripts/vercel-local.mjs`; `index.html`, `src/lib/constants.js`, `hooks/common/useDocumentMeta.js` (nuevo), `useHomePage.js`, `useCategoryPage.js` y `pages/ErrorPage.jsx`.
  - Documentación: `produccion.md` §9, `entorno-local.md` §5, `frontend/arquitectura.md` y `backend/arquitectura.md`.
- **Tests nuevos:**
  - `SitemapTest`: 7 (XML con lo público, inactivas y categorías inactivas, listas, perfiles, sin consultas por URL, caché e índice por páginas).
  - `home-categories.test.js`: 10 (portada, JSON-LD, API caída, categoría, reserva de la descripción, 404 de la API, slug no válido sin llamar a la API, escape, una sola `description` y `parseRoute`).
  - `vercel-config.test.js` (los existentes se adaptan sin borrar ninguno: `/index.html` pasa a `/app.html`): 7 nuevos (portada y categorías para rastreadores y navegadores, categoría desconocida, `/sitemap.xml`, `compileSource` con patrón, `localizeDestination` y `robots.txt`).
- **Decisiones del plan (para validar):**
  - la SPA se publica como `dist/app.html`: Vercel sirve los archivos antes que las reescrituras y con un `index.html` la regla de `/` nunca se aplicaría (la alternativa, un *Routing Middleware*, añade una dependencia);
  - la regla de las categorías tiene fijados los 4 slugs, y la URL de la API va fija en `vercel.json`;
  - `robots.txt` bloquea `/buscar` y las rutas privadas.
- **Discrepancias (R1):** la ficha decía que las fichas ya fijan el título en la SPA, pero ninguna página lo hacía (no había ningún `document.title`): `useDocumentMeta` es nuevo y solo lo usan la portada, las categorías y la 404.
- **Desviaciones del plan:** el plugin de Vite no lleva `apply: 'build'`, porque así no se ejecutaría `configurePreviewServer` (`vite preview` carga los plugins en modo `serve`); el renombrado se protege con `config.command === 'build'`.
- **Comprobación "falla antes":** `home-categories.test.js` ejecutado contra el `seo.js` anterior ni siquiera carga (no existe `HOME_TITLE`) y `vercel-config.test.js` contra el `vercel.json` anterior falla en 10 de sus 17 pruebas; con el código nuevo pasan los 63 de `pnpm test:seo`. Backend (verificador): con el `routes/api.php` de `main`, los 7 tests de `SitemapTest` fallan; y si las listas se filtran solo por `visibility != private`, falla `excluye_listas_privadas_no_listadas_y_ocultadas`.
- **Verificación:** `sail test` (1018 pasan), `pint`, `pnpm test:seo`, `pnpm build` (existe `dist/app.html` y no `dist/index.html`) y `pnpm check:classes` en verde. Con el emulador y la API de Sail: Googlebot recibe en `/` y en `/peliculas` el título, la `description`, el JSON-LD (`@graph` e `ItemList`) y los enlaces en `#root`; `/robots.txt` sale como `text/plain`, `/sitemap.xml` como `application/xml` y un navegador recibe `dist/app.html`. Títulos de la SPA en Vite comprobados por el verificador con Chrome sin interfaz (`zenika/alpine-chrome:124 --dump-dom`): `/` → el título de la portada; `/series` → `Series · Kudos` con la descripción de la categoría; `/esto-no-existe` → `Página no encontrada · Kudos` con `<meta name="robots" content="noindex">`. `vite preview` sirve `app.html` en `/`, `/peliculas` y en las rutas profundas.

## F5-44 · Destinos: el filtro de alcance retira ciudades (INT)

**Depende:** F5-42 · **Cierra:** —

**Contexto:** el 07-12-2026, con la F5-42 desplegada (`v2.0.1`), `catalog:repair-places --dry-run` en producción retiraría 283 destinos: 280 por estar fuera del alcance y 3 por estar duplicados. El orquestador revisó la lista con consultas de solo lectura:
- **Bien retirados:**
  - condados de EE. UU.;
  - provincias de Vietnam y Turquía;
  - los «Municipio de…» de México, cuya ciudad sigue activa por separado (Guadalajara, Monterrey, Tijuana, Mérida…; México conserva 79 destinos);
  - áreas metropolitanas cuya ciudad también sigue (Gran Manila, Johannesburgo, Tshwane, Gran Vancouver);
  - los duplicados de Copenhague, Malmö y Bremen.
- **Falsos positivos:**

  | Destino | P31 en Wikidata |
  |---|---|
  | Filadelfia (Q1345) | *city of Pennsylvania* (Q21010817), *consolidated city-county* (Q3301053) |
  | Esmirna (Q35997) | *metropolitan municipality in Turkey* (Q2716259), *port city* (Q2264924) |
  | Halifax (Q2141) | *regional municipality in Canada* (Q1388464), *metropolitan area* (Q1907114) |

**Causa:**
- `WikidataPlaceProvider::CITY_CLASSES` (Q515, Q1549591, Q200250, Q5119) solo salva las instancias **directas** de esas clases.
- *City of Pennsylvania* y *port city* descienden de ciudad, pero no están en la lista, así que *consolidated city-county* y *metropolitan municipality* las excluyen.
- El filtro es el mismo en `citiesQuery()`: `fetch-new` tampoco las importaría.

**Pasos:**
1. **Regla de excepción.** Un candidato se salva si alguna de sus clases P31 directas es Q515 o desciende de ella (`?class wdt:P279* wd:Q515`). Antes de escribir el plan, el planificador comprueba en WDQS dos cosas:
   - Que la regla no vuelve a dejar entrar condados, provincias ni áreas metropolitanas. Si *consolidated city-county* desciende de ciudad, Manhattan y los condados consolidados volverían a entrar, y hay que tratarlo.
   - El coste de la consulta: México tardó 26,6 s en la F5-42.
2. **Halifax** no tiene ninguna clase de ciudad, así que la regla no la salva. El planificador elige entre:
   - una lista corta y documentada de QID que siempre entran;
   - aceptar que quede fuera.

   Lo anota como decisión para validar.
3. **Distritos de Nueva York** (Manhattan, Queens, el Bronx y Staten Island): se retiran, porque Nueva York (Q60) sigue.
4. **Tests** con `Http::fake()` (R4):
   - Filadelfia y Esmirna se quedan, y Halifax según la decisión del paso 2;
   - un condado y Waukesha (Q370654, *county of Wisconsin*) se van;
   - `repair-places` deja de retirar las que se quedan.
5. **Documentación.** En `docs/infra/produccion.md` §8, el humano repite el `--dry-run` y revisa que no salgan las ciudades del contexto antes de ejecutarlo de verdad.

**Hecho cuando:**
- Los tests pasan.
- Pendiente del humano: ejecuta `catalog:repair-places` en producción y anota aquí y en la ficha F5-42 cuántos destinos se retiraron y cuántas fotos se recuperaron.

**Notas (F5-44):**
- **Archivos tocados:**
  - Backend: `app/Catalog/Providers/WikidataPlaceProvider.php` (constante `ALWAYS_IN_SCOPE` y `scopeCondition()` reescrita; la usan `citiesQuery()` y `classify()`).
  - Tests: `WikidataPlaceProviderTest` y `RepairPlacesCommandTest` (el cierre `$city` del `setUp` pasa a un método privado `city()`).
  - Documentación: `fuentes-externas.md` (Alcance de las ciudades) y `produccion.md` §8.
- **Tests nuevos:** 3.
  - `WikidataPlaceProviderTest`: `test_el_alcance_salva_ciudades_que_tambien_son_division_y_la_lista_fija`, `test_always_in_scope_contiene_filadelfia_y_halifax`; y 2 aserciones más en `test_classify_marca_el_alcance_y_si_es_ciudad`.
  - `RepairPlacesCommandTest`: `test_conserva_las_ciudades_que_salva_el_alcance_y_retira_condados_y_distritos` (Filadelfia, Esmirna y Halifax siguen activas; Manhattan, Waukesha y el condado de ejemplo se retiran).
- **Decisiones del plan (para validar):**
  - Halifax (Q2141) y Filadelfia (Q1345) entran por la lista fija `ALWAYS_IN_SCOPE`, porque ninguna regla por clases los salva sin devolver los distritos de Nueva York o las áreas metropolitanas;
  - la regla de la ficha se sustituye por la variante comprobada en WDQS (la actual más dos alternativas: la lista fija y «ninguna clase directa excluida sin ser de ciudad y alguna de ciudad sin ser excluida»); se usa `MINUS` porque WDQS evalúa mal un `FILTER NOT EXISTS` anidado dentro de `EXISTS`.
- **Discrepancias (R1):** la regla de la ficha («alguna P31 directa desciende de Q515») no sirve. Devolvía al alcance las áreas metropolitanas *megacity* (Nueva York, Gran Manila), las provincias de Vietnam y Turquía y los municipios metropolitanos de Sudáfrica. Y *city of Pennsylvania* no desciende de Q515, así que no salvaba a Filadelfia; tomar Q1093829 como clase de ciudad devolvería también Manhattan y los demás distritos. Entre 19 países, la regla elegida solo cambia Esmirna.
- **Desviaciones del plan:** ninguna.
- **Comprobación "falla antes":** con el `WikidataPlaceProvider` anterior (`git stash`), `test_conserva_las_ciudades_que_salva_el_alcance` falla (Filadelfia, Esmirna y Halifax acaban `inactive`); con el nuevo pasa.
- **Verificación:** `sail test` (1021 pasan) y `pint --test` en verde. El punto de producción (repetir el `--dry-run` y ejecutar `repair-places`) queda pendiente del humano (R10).
- **Producción (07-12-2026):** el humano repitió el `--dry-run` con la F5-44 desplegada (`v2.0.2`) y ejecutó `repair-places`. Retiró 280 destinos (277 fuera del alcance y 3 duplicados), 3 menos que el `--dry-run` del contexto: Filadelfia, Esmirna y Halifax se quedan. Lo que recuperó la reimportación está en la ficha F5-42.

## F5-17 · Sesión y verificación de correo en el frontend (FE)

**Depende:** F5-16 · **Cierra:** FE-R6, FE-R7

**Hallazgos:**
- **FE-R6:** el `user` del login se persiste en `Frontend/src/store/useSessionStore.js:13-14,21-41` y se parchea a mano en seis sitios (`hooks/users/useUserMutations.js:20,34,58,64`, `hooks/votes/useVoteMutations.js:28` y `hooks/auth/useAuthMutations.js:27`). `role` y `email_verified_at` no se refrescan. `selectIsBanned` lee `is_banned`, que el login no envía (`Backend/app/Http/Controllers/Auth/AuthenticatedSessionController.php:59-72`); lo usan `RequireVerified` y `hooks/pages/useSearchPage.js:59`.
- **FE-R7** (latente con `AUTH_EMAIL_VERIFICATION=false`, `Backend/config/auth.php:133`):
  - `/verify-email` está dentro de `RequireGuest` (`routes/routes.jsx:50`);
  - `useResendVerificationEmail` no se usa;
  - `routes/guards/RequireVerified.jsx:12` manda a `/forbidden`;
  - `hooks/users/useDailyRewardCheck.js:15-43` reclama también sin verificar;
  - `hooks/auth/useAuthQueries.js:7` hace un `GET` de `verify_url` sin validar el origen.

**Pasos:**
1. `patchUser(partial)` en el store, usado en los seis sitios.
2. Al arrancar con un token, se pide `/profile/minimal` y se fusiona en la sesión.
3. Se quita `selectIsBanned`, o se añade `is_banned` al contrato (solo se añade, R7).
4. `/verify-email` fuera de `RequireGuest`, validando que el origen de `verify_url` coincide con `VITE_API_URL`.
5. Pantalla "Verifica tu correo" con "Reenviar" en lugar de `/forbidden`.
6. `useDailyRewardCheck` se salta las cuentas no verificadas.

**Hecho cuando:**
- Con `AUTH_EMAIL_VERIFICATION=true` en local, el flujo funciona: registro → login sin verificar → reenviar → abrir el enlace con sesión → acceso. No sale el *toast* de la recompensa diaria.
- Un `verify_url` de otro origen se rechaza.
- `pnpm build` sin errores.

**Notas (F5-17):**
- **Archivos tocados:**
  - Backend: `Http/Resources/MinimalProfileResource.php` (añade `email_verified_at`, `role` e `is_admin`).
  - Frontend: `store/useSessionStore.js` (`patchUser`, sin `selectIsBanned`), `hooks/users/{useUserMutations,useUserQueries,useDailyRewardCheck}.js`, `hooks/users/useSessionSync.js` (nuevo), `hooks/votes/useVoteMutations.js`, `hooks/auth/{useAuthQueries,useVerifyEmail}.js`, `hooks/pages/useSearchPage.js`, `components/catalog/CatalogImportPanel.jsx`, `routes/guards/RequireVerified.jsx`, `routes/routes.jsx`, `lib/verifyEmail.js` (nuevo), `App.jsx`, `package.json` (`test:lib`) y `.github/workflows/tests.yml` (paso de `pnpm test:lib`).
  - Documentación: `frontend/arquitectura.md` (§1 y §2) y `backend/arquitectura.md`.
- **Tests nuevos:** 9.
  - `Backend/tests/Feature/Users/MinimalProfileSessionTest.php` (3): verificación y rol del usuario, administrador, y 403 `forbidden` para cuentas sin verificar.
  - `Frontend/tests/lib/verify-email.test.js` (6): enlace de la API aceptado; rechaza otro origen, otro protocolo o puerto, otra ruta de la API y valores no válidos; resuelve un `VITE_API_URL` relativo.
- **Decisiones del plan (para validar):**
  - se amplía `MinimalProfileResource` (R7, solo se añade): sin eso la sincronización no refresca ni el rol ni la verificación;
  - se quita `selectIsBanned` y no se añade `is_banned` al contrato: el login rechaza a los baneados y banear revoca sus tokens (401 → `clearSession`);
  - al verificar con sesión no se parchea `email_verified_at` a mano: se invalida `minimalProfile` y la sincronización trae el real (el enlace puede ser de otra cuenta);
  - `RequireVerified` ya no mira el ban y lleva a `/verify-email` con `state.from`;
  - script `test:lib` y paso propio del CI; F5-19 lo agrupará en `pnpm test`.
- **Discrepancias (R1):** la ficha habla de seis parches a mano, pero `useAuthMutations.js:27` es el `setSession` del login (sustitución completa, no parche) y se queda: `patchUser` sustituye a cinco. Además `/profile/minimal` está tras `verified`, así que con una cuenta sin verificar responde 403 y la sesión se conserva tal cual.
- **Desviaciones del plan:** ninguna.
- **Comprobación "falla antes":** con el `MinimalProfileResource` anterior, `test_el_perfil_minimo_incluye_la_verificacion_y_el_rol` y `test_el_perfil_minimo_marca_al_administrador` fallan; con el nuevo pasan. El test de `verifyEmail.js` no tiene "antes": el módulo es nuevo.
- **Verificación:** `sail test` (1024 pasan), `pint --test`, `pnpm test:lib` (6), `pnpm test:seo` (63) y `pnpm build` en verde; `grep` de `selectIsBanned` sin resultados y `setSession` solo en el store y en `useLogin`.
- **Flujo manual (R12):** en este entorno no hay navegador, así que se hizo con `curl` y `AUTH_EMAIL_VERIFICATION=true` y `MAIL_MAILER=log` temporales (`Backend/.env` restaurado después). Registro (`requires_email_verification: true`) → login con `email_verified_at: null` → `/profile/minimal` y `/profile/daily-claim` dan 403 → `POST /email/verification-notification` 200 y enlace en `laravel.log` → `GET` del enlace con el Bearer: `verified` → `/profile/minimal` devuelve `email_verified_at` no nulo, `role` e `is_admin` y `daily-claim` pasa a 200. **Por probar en el navegador:** la pantalla "Verifica tu correo" en `/wishlist`, el botón "Reenviar", el paso por `/verify-email` con sesión hasta "¡Cuenta verificada!", la ausencia del *toast* de la recompensa y que `?verify_url=` de otro origen no genere ninguna petición (cubierto por los tests de `isTrustedVerifyUrl`, no por la pestaña Red). Con `APP_URL` del `.env` local en `192.168.0.15`, el enlace firmado toma el host de la petición (`localhost` en el `curl`): para que el origen coincida con `VITE_API_URL` hay que abrir el registro desde el mismo host que la API.

## F5-18 · Convención de página y estado en la URL (FE)

**Depende:** F5-16 · **Cierra:** FE-R4, FE-R5, FE-C4

**Pasos:**
1. **Hooks de página:** `useProfilePage`, `useNewProposalPage`, `useResetPasswordPage` (y el de `ForgotPasswordPage`) y `useCommentThread`. Sacan la lógica de `pages/profile/ProfilePage.jsx`, `NewProposalPage.jsx`, `auth/{Forgot,Reset}PasswordPage.jsx` y `components/comments/{CommentBox,Comment}.jsx`. `ItemDetailPage.jsx` (91 líneas) y `RankingPage.jsx` (37) ya solo llaman a sus *queries* y quedan **fuera del alcance** (revisión del 07-12-2026).
2. **Store:** selectores en lugar de `const { user } = useSessionStore()` (`CommentBox.jsx:33` y `Comment.jsx:15`).
3. **Pestaña del perfil en la URL** (`/profile/:tab`), con `/my-proposals` como alias (`routes.jsx:74` y `ProfilePage.jsx:16`).
4. **Edición de propuestas** por id con `useProposal` (`hooks/proposals/useProposalQueries.js:17`), sin `location.state` (`NewProposalPage.jsx:17-20`).
5. **Ubicación (FE-C4):** las pestañas de `pages/profile/` pasan a `components/profile/tabs/`.

**Hecho cuando:** `pnpm build` sin errores; los flujos de comentar, responder, ocultar y borrar funcionan; y recargar en `/profile/votes` y en la edición de una propuesta conserva el estado.

**Notas (F5-18):**
- **Archivos tocados (todos en `Frontend/`):**
  - `src/lib/profileTabs.js` (nuevo) y `src/routes/routes.jsx` (`/profile/:tab?`; `/my-proposals` pasa a alias).
  - Hooks nuevos en `src/hooks/pages/`: `useProfilePage`, `useNewProposalPage`, `useForgotPasswordPage` y `useResetPasswordPage`; en `src/hooks/items/`: `useCommentThread` y `useComment`.
  - Páginas y componentes que ahora solo pintan: `pages/profile/ProfilePage.jsx`, `pages/NewProposalPage.jsx`, `pages/auth/{Forgot,Reset}PasswordPage.jsx`, `components/comments/{CommentBox,Comment}.jsx`.
  - Las cinco pestañas pasan de `pages/profile/` a `components/profile/tabs/` (sin renombrar, con los imports corregidos).
  - `hooks/proposals/useProposalQueries.js` (`retry` sin reintento en 403 y 404), `hooks/pages/useMyProposalsPage.js` (la edición ya no envía `state`) y `components/proposals/NewProposalForm.jsx` (vuelve a `/profile/proposals`).
  - Documentación: `frontend/arquitectura.md` (§1, §2 y §5).
- **Tests nuevos:** 5. `Frontend/tests/lib/profileTabs.test.js`: sin segmento abre `info`, acepta una pestaña conocida, rechaza una desconocida (`null`), `info` vive en `/profile` y el resto de pestañas llevan su segmento.
- **Decisiones del plan (para validar):**
  - cambiar de pestaña es un `push` (el botón «atrás» vuelve a la anterior) y una pestaña desconocida redirige a `/profile` en lugar de mostrar la 404;
  - las pestañas se mueven sin renombrar (`MyVotesPage`… dentro de `components/`) para que el cambio sea mínimo;
  - una sola ruta `/profile/:tab?`, para que cambiar de pestaña no vuelva a montar la página ni pierda el foco del `tablist`;
  - la edición espera a `useProposal` antes de montar el formulario (que lee `defaultValues` al montar); si el slug de la URL no es el de la propuesta redirige a la URL correcta, porque el formulario envía el `category_id` de la URL y movería la propuesta de categoría;
  - `Comment` usa `selectIsAdmin` (`role === 'admin'` o `is_admin`), el de las guardas, en lugar de comparar solo `role`.
- **Discrepancias (R1):** el router está en `routes/routes.jsx`, no en `src/routes.jsx`. `docs/frontend/arquitectura.md` §5 decía que las pestañas de `/profile` «no tienen URL propia» y §1/§2 citaban `pages/profile/` y `/my-proposals` como ruta: corregido. La ficha cita `CommentBox.jsx:33` y `Comment.jsx:15` para el `useSessionStore()` sin selector; estaban en las líneas 37 y 16.
- **Desviaciones del plan:** ninguna.
- **Comprobación "falla antes":** no aplica a la SPA (no hay tests de componentes); `profileTabs.js` es un módulo nuevo y no tiene "antes".
- **Verificación:** `pnpm build`, `pnpm test:lib` (11 pasan) y `pnpm check:classes` en verde; el `grep` de `proposalToEdit`, `my-proposals'` y las rutas antiguas de las pestañas solo devuelve la clave `'my-proposals'` de `PROPOSAL_KEYS` y la URL de la API; `CommentBox` y `Comment` ya no tienen `useSessionStore()` sin selector.
- **Prueba con `visual-check`** (con sesión, 360 y 1280 px, contra el entorno local; los comentarios, simulados con `mocks`): `/profile/votes`, `/profile/proposals`, `/my-proposals` y `/profile/nope` (acaba en «Información») pasan; la ficha con «Responder», «Ocultar (Moderación)» y «Eliminar» (los dos últimos con `dialog: true`) pasa sin fallos de JS ni de consola. La edición `/<slug>/proposals/<id>/edit` carga el formulario con el nombre y la descripción de la propuesta tras una carga directa (captura revisada); el `expectText` falla porque el nombre está en el `value` de un `input`, que `innerText` no ve.

## F5-19 · *Code splitting*, ESLint y tests de `lib/` (FE, QA)

**Depende:** F5-16 · **Cierra:** FE-R2, FE-R12, FE-C5

**Pasos:**
1. `React.lazy` y `Suspense` en `routes/routes.jsx:7-38` para admin, legal, auth, perfil, listas propias y onboarding. Medición con `vite build`: hoy `index` pesa 385 kB (108 kB gzip).
2. ESLint 9 (*flat config*) con `react-hooks` y `jsx-a11y`, versiones fijadas y **sin formateo masivo**. `useMyListEditPage.js:44` ya tiene un `eslint-disable`.
3. Tests `node:test` de `lib/` (`search.js`, `combobox.js`, `authRedirect.js`, `wishlist.js`, `attributes.js`, `places.js`, `onboarding.js`), sin dependencias nuevas.
4. `pnpm lint` y `pnpm test` en la definición de hecho y en el CI.

**Notas (revisión del 07-12-2026):**
- La F5-43 ya montó `node:test` (`Frontend/tests/seo/`, `pnpm test:seo`, que corre en `.github/workflows/tests.yml`). Los tests de `lib/` van en `Frontend/tests/lib/` y `pnpm test` ejecuta los dos grupos; el paso del CI pasa a `pnpm test`.
- Los 385 kB son de antes de la Fase R y la F5-43: se vuelve a medir antes de tocar nada y la cifra de partida se anota aquí.

**Hecho cuando:** el chunk `index` baja de forma medible y el panel de admin sale aparte; `pnpm lint` termina sin errores (los *warnings* se documentan); y `pnpm test` y el CI están en verde.

**Notas (F5-19):**
- **Archivos tocados:**
  - Frontend: `routes/routes.jsx` (20 páginas con `lazy` y un `Suspense` con `RouteFallback`, que reutiliza `FeedbackState` con `titleAs="p"`), `components/layout/UserMenu.jsx` (`tabIndex={-1}` en el contenedor `role="menu"`), `eslint.config.js` (nuevo), `package.json` (`lint`, `test` y las tres dependencias de ESLint), `pnpm-lock.yaml` y `README.md`.
  - CI: `.github/workflows/tests.yml` (el job `frontend` ejecuta `pnpm lint` tras instalar y `pnpm test` al final, en lugar de `test:seo` y `test:lib`; el nombre del job no cambia).
  - Documentación: `guia-agentes.md` §3, `frontend/arquitectura.md` (§2 y §5), `backend/testing.md` §7 e `infra/entorno-local.md` §5.
- **Medición (R1):** `index-*.js` pasa de 437,36 kB (129,26 kB gzip) a 337,22 kB (106,16 kB gzip), unos 100 kB menos (la cifra de 385 kB de la ficha era anterior). `dist/assets` tiene `AdminLayout-*.js` y un chunk por cada página de admin, además de los de las demás páginas diferidas (`ProfilePage` 24 kB, la más grande).
- **Tests nuevos:** 84, en `Frontend/tests/lib/`: `search` (13), `combobox` (20), `authRedirect` (10), `wishlist` (7), `attributes` (21), `places` (7) y `onboarding` (6). `pnpm test`: 158 pasan (63 de `seo` y 95 de `lib`).
- **ESLint:** 9.39.5, `eslint-plugin-react-hooks` 5.2.0 (la 7 trae las reglas del React Compiler) y `eslint-plugin-jsx-a11y` 6.10.2, con versión exacta. Solo `rules-of-hooks` (error), `exhaustive-deps` (*warning*) y `jsx-a11y/recommended`. La primera pasada dio 18 errores, todos de jsx-a11y y ninguno de hooks; se arregló uno en el sitio (`interactive-supports-focus` en `UserMenu`) y 17 corresponden a patrones deliberados (foco inicial en diálogos y pasos de votación, regiones desplazables enfocables, teclas en el fondo del modal y en el buscador), así que cinco reglas pasan a `warn` en `eslint.config.js`, con su comentario y conservando las opciones de `recommended` (un `'warn'` a secas las pierde y la regla se vuelve más estricta). `pnpm lint`: 0 errores y 21 *warnings*: `no-autofocus` 12, `exhaustive-deps` 4, `no-noninteractive-element-interactions` 1, `no-noninteractive-tabindex` 2, `click-events-have-key-events` 1 y `no-static-element-interactions` 1. No se ha usado `--fix` ni se han añadido `eslint-disable`.
- **Decisiones del plan (para validar):** solo las reglas de hooks y de accesibilidad (sin `@eslint/js` ni `no-unused-vars`, para evitar cambios masivos); `WishlistPage`, `NewProposalPage` y `VotePage` siguen en el chunk inicial porque la ficha no las lista.
- **Discrepancias (R1):** la ficha dice que `index` pesa 385 kB (108 kB gzip); hoy pesaba 437 kB (129 kB gzip). Los dos `eslint-disable` que cita (`useMyListEditPage.js:44` y `useDialogFocus.js:27`) siguen ahí.
- **Desviaciones del plan:** `<Routes>` queda reindentado dentro del `Suspense` (solo espacios, para que el archivo siga legible). `pnpm add -E eslint@^9` dejó el rango `^9.39.5` y se fijó a mano en `9.39.5`.
- **Comprobación "falla antes":** no aplica; los tests cubren código que ya existía.
- **Verificación:** `pnpm install --frozen-lockfile`, `pnpm lint` (0 errores), `pnpm test` (158 pasan), `pnpm build` y `pnpm check:classes` (582 clases) en verde. Prueba visual con el servidor de desarrollo de Vite (`localhost:5174`, que no se compila en chunks): `visual-check.sh` en `/`, `/privacidad`, `/login` y `/ranking` (4 sin fallos) y, con sesión de administrador, en `/admin`, `/admin/users`, `/profile`, `/profile/votes`, `/mis-listas` y `/onboarding` (6 sin fallos), sin errores de JS ni de consola. El verificador repitió la prueba sobre el `build` (`dist/` servido con `vite preview`), con las mismas rutas: 4 sin fallos sin sesión y 6 con sesión de administrador, con las páginas completas y no el estado de carga.

## F5-20 · Capa de aplicación: Actions y servicios para el código heredado (BE)

**Depende:** F5-16 · **Cierra:** BE-R11, BE-R19, BE-R20, BE-C1, BE-C2, BE-C8, BE-C9, BE-C10

**Pasos:**
1. **Actions nuevas:**
   - `CreateProposalAction` (desde `ProposalController::store`);
   - `UpdateProfileAction` (`ProfileController.php:46-84`, en una transacción);
   - `BanUserAction` (`AdminUserController.php:60-79`);
   - `ModerateItemAction` (`AdminItemController`).
2. **Subida temporal en un solo sitio:** hoy está en `ProfileController.php:57` y `ProposalController.php:40`.
3. **Servicios de usuario:** `UserStatisticsService` (una consulta agregada con `FILTER`) y `UserRankingService`, extraídos de `Models/User.php:135-290`.
4. **Duplicación:**
   - `paginationMeta()` en el `Controller` base (BE-C1);
   - *trait* `HasUniqueSlug` (`Item.php:97` y `UserList.php:74`, BE-C2);
   - DTO de resultado del voto en lugar de atributos dinámicos (`EmitVoteAction.php:41-42,70-71`, BE-C9);
   - `MeResource`, compartido por el login y el perfil (`AuthenticatedSessionController.php:56-74`, BE-C10).
5. **Enlace de `storage`:** `storage:link` pasa al *entrypoint* y sale de `AppServiceProvider.php:45-46,116-152` (BE-R20).
6. **Cupo diario de kudos:** se gasta solo cuando la recompensa es nueva (`KudosService.php:85,203-211`, BE-C8).

**Hecho cuando:** `sail test` en verde sin cambios de contrato; hay un test que fallaba antes para BE-C8; y la ficha anota las consultas antes y después en `/profile/statistics`.

**Notas (F5-20):**
- **Archivos tocados (`Backend/`):**
  - Actions nuevas: `app/Actions/{CreateProposalAction,UpdateProfileAction,BanUserAction,ModerateItemAction}.php`. Los controladores `ProposalController::store`, `ProfileController::update`, `AdminUserController::ban` y `AdminItemController::moderate` solo validan, llaman a la Action y responden.
  - `app/Data/{EmitVoteResult,CreatedProposal}.php` (carpeta nueva): DTO de resultado; `EmitVoteAction` y `VoteController::store` dejan de usar `setAttribute('was_existing' | 'kudos_awarded')`.
  - Servicios: `app/Services/{UserStatisticsService,UserRankingService}.php` y `app/Services/Media/TemporaryUploadStore.php`. `User.php` pierde `getProfileStatistics`, `getRankingPaginator` y `getKudosRank`.
  - `app/Models/Concerns/HasUniqueSlug.php` (carpeta nueva), usado por `Item` y `UserList`, que conservan su `generateUniqueSlug()` público.
  - `Controller::paginationMeta()` en los 11 bloques (Vote, ItemComment, Notification, AdminReport, AdminItem, AdminUser, Proposal ×2, Category y UserRanking ×2).
  - `app/Http/Resources/MeResource.php` (login) y `MinimalProfileResource extends MeResource`; `AuthenticatedSessionController::store`.
  - `AppServiceProvider` (sin `ensureStorageSymlinkExists()`) y `docker/prod/entrypoint.sh` (`storage:link` si falta el enlace).
  - `KudosService::processFirstTimeVote` (BE-C8).
  - Documentación: `docs/backend/arquitectura.md` (§1, §2 y §4) y `docs/infra/entorno-local.md` §3.
- **Tests nuevos:** `VoteKudosTest` (+1, BE-C8), `LoginLogoutTest` (+1, mismas 11 y 8 claves y los 6 campos de identidad comunes), `Users/ProfileStatisticsTest` (3), `Media/TemporaryUploadStoreTest` (3) y `Lists/UserListSlugTest` (2). La red existente (EmitVote, VoteTypes, ItemSlug, Proposal*, ProfileUsername, MinimalProfile*, AdminUserBan y AdminItemModeration) pasa sin tocarla.
- **Consultas de `GET /api/profile/statistics`:** **antes 8** (4 recuentos y medias sobre `votes`, la categoría favorita, `Category::find`, las propuestas aceptadas y los comentarios; 7 si no había favorita) y **después 2** (un `SELECT` con `COUNT(*) FILTER` y subconsultas, y la categoría favorita con un `join` a `categories`). Lo comprueba `test_el_servicio_resuelve_las_estadisticas_en_dos_consultas`. Las 11 claves siguen en el mismo orden, con el alias `total_skips`.
- **Comprobación "falla antes" (BE-C8):** `test_volver_a_votar_un_item_ya_premiado_no_gasta_el_cupo_diario` falló antes del arreglo (`Failed asserting that 0 is identical to 2`: el ítem B no daba kudos porque el voto repetido de A había gastado el cupo) y pasa después.
- **Decisiones del plan (para validar):**
  - `ensureFrameworkDirectoriesExist()` se queda (lo necesita el CI); solo sale el enlace de `public/storage`, que en local pasa a ser un paso de instalación (`sail artisan storage:link`, una vez).
  - DTO en `app/Data/` y trait en `app/Models/Concerns/`, carpetas nuevas.
  - `ChangeVoteAction` mantiene `setAttribute('kudos_awarded')`, porque la ficha no lo cita.
  - `CreateProposalAction` no usa transacción (un único `INSERT`); `UpdateProfileAction` sí, y procesa el avatar después de ella.
  - `ModerateItemAction` bloquea el ítem (`lockForUpdate`) para que el estado previo auditado sea el real.
  - El cupo diario de kudos solo se gasta con una recompensa nueva: si la `action_key` ya existe se devuelve 0 sin tocar el contador, y si otra petición se lleva la recompensa se devuelve el hueco con `Cache::decrement`.
- **Discrepancias (R1):**
  - La ficha cita `AuthenticatedSessionController.php:56-74`, `EmitVoteAction.php:41-42,70-71` y `KudosService.php:85,203-211`; las líneas actuales son otras (`EmitVoteAction` 41-42 y 60-61).
  - El `grep` de verificación `getRankingPaginator` devuelve dos líneas de `Category` (`CategoryController:93` y `Category.php:104`): es otro método, del modelo `Category`; en `User` ya no queda ninguno.
  - En `/api/categories/{slug}/ranking` el orden de las claves de `meta` cambia (`current_page` antes que `total`); los campos son los mismos.
- **Desviaciones del plan:** `NextCategoryItemTest::test_con_la_misma_semilla_el_lote_sale_en_el_mismo_orden` (existente) empezó a fallar en la suite completa al añadir `ProfileStatisticsTest`, también sin el código de producción nuevo: si el recolector de basura libera a mitad de la petición un `Faker\Generator` de un test anterior, su `__destruct()` llama a `mt_srand()` sin semilla y la fija se pierde (con `gc_collect_cycles()` antes de `mt_srand(7)` pasa). Se ha añadido esa línea, con su comentario, en ese test; no se ha borrado ni relajado ninguna aserción.
- **Verificación:** `sail test` con 1034 pasan; `pint --test` limpio; `sh -n docker/prod/entrypoint.sh` sin errores.

## F5-21 · Catálogo: helpers comunes y Wikidata sin peticiones duplicadas (INT)

**Depende:** F5-16 · **Cierra:** CAT-R-d, CAT-R-e, CAT-R-f, CAT-C-1, CAT-C-2, CAT-C-3, CAT-C-5…C-8, CAT-C-11

**Pasos:**
1. **`App\Catalog\Support\SoftFail`:** `rememberNullable` y `orNull`, que vuelven a lanzar `StrayRequestException` (R4). Sustituye las 7 copias:
   - `DescriptionResolver.php:108-127,134-147`;
   - `IgdbGameProvider.php:384-408,417-437`;
   - `WikidataPlaceProvider.php:221,243,535-543`;
   - `CallsProvidersOnDemand.php:51`.
2. **Utilidades nuevas:**
   - `Qid::isValid()` (la expresión regular aparece 7 veces);
   - `Sources` con las claves y las URL base (CAT-C-3);
   - *trait* `UsesWikimediaQuota` y `request()` común (`WikidataClient.php:203`, `WikipediaClient.php:116` y `CommonsClient.php:122`);
   - `NormalizesProviderPayload` (`text()`, `names()`, imagen, CAT-C-1);
   - `InterleavedPager` (CAT-C-2).
3. **`WikidataClient::fetchEntity()`:** común a `getEntity()` y `label()` (`:32-72` y `:80-118`).
4. **Caché de la entidad de Wikidata:** compartida por el proveedor y el resolver, para que haya una sola petición por destino (`WikidataPlaceProvider.php:109` + `DescriptionResolver.php:112`).
5. **Cosméticos:** CAT-C-5 (test de `withDescription`), CAT-C-6 (coincidencia de `CATEGORY_SLUG` con la config), CAT-C-7 (`SupportsSearch`, opcional), CAT-C-8 (`Retry-After` con tope) y CAT-C-11 (*throttle* en `RemoteImageDownloader` para Commons).

**Hecho cuando:**
- `sail test` en verde **sin tocar los tests existentes** (R8).
- Un test nuevo con `Http::assertSentCount` demuestra **un solo** `wbgetentities` por destino.
- Pint limpio en los archivos tocados.

**Notas (F5-21):**
- **Archivos tocados (`Backend/`):**
  - Utilidades nuevas: `app/Catalog/Support/{SoftFail,Qid,Sources,Html,InterleavedPager}.php`, `app/Catalog/Concerns/NormalizesProviderPayload.php`, `app/Catalog/Clients/Concerns/UsesWikimediaQuota.php` y `app/Catalog/Enrichment/WikidataEntityCache.php`.
  - Clientes: `WikidataClient` (`fetchEntity()` común a `getEntity()` y `label()`), `WikipediaClient`, `CommonsClient` y `SteamStoreClient` (sin su `plainText()`), y `RetryPolicy` (Retry-After).
  - Proveedores: `AbstractTmdbProvider`, `IgdbGameProvider` (su `image()` pasa a `igdbImage()`) y `WikidataPlaceProvider`; `DescriptionResolver`, `CallsProvidersOnDemand`, `CatalogImporter`, `ItemDetailResource` (las claves del mapa de fuentes), `RemoteImageDownloader` y `config/catalog.php` (`http.retry_after_max_seconds`).
  - `app/Console/Commands/Catalog/RepairPlacesCommand.php`: ver desviaciones.
  - Documentación: `docs/integraciones/pipeline-catalogo.md` §2, §4 (paso 2) y §8.
- **Tests nuevos (+17):** `Support/{SoftFailTest (5),QidTest (2),InterleavedPagerTest (4)}`, `WikidataPlaceImportTest` (+1), `RetryPolicyTest` (+2), `RemoteImageDownloaderTest` (+1), `CatalogItemDataTest` (+1) y `CatalogProviderRegistryTest` (+1). No se ha tocado ninguna línea de los tests existentes (`git diff main -- tests | grep '^-[^-]'` vacío).
- **Peticiones por destino (R-e):** **antes 2** `wbgetentities` de la entidad completa (el proveedor y el resolver, cada uno con su caché) y **después 1**: el proveedor deja el resumen en la clave `catalog:wikidata:entity:{qid}`. Una importación completa de Madrid son 5 peticiones (entidad, etiqueta del país, región por SPARQL, Commons y Wikipedia).
- **Comprobación "falla antes":** `test_importar_un_destino_pide_la_entidad_a_wikidata_una_sola_vez` se escribió antes de conectar la caché y falló con `Failed asserting that actual size 2 matches expected size 1`; con `WikidataEntityCache` pasa.
- **Decisiones del plan (para validar):**
  - C-8: tope de 10 s para `Retry-After` (`catalog.http.retry_after_max_seconds`, sin variable de entorno); solo se lee en 429 y 503 y solo si es un entero positivo (las fechas se ignoran). La espera es la mayor entre la lineal y la del servidor.
  - C-11: un *throttle* por cada petición de las fotos de Commons (HEAD y GET) dentro de la cuota de 150/min; solo para `commons.wikimedia.org` y `upload.wikimedia.org`.
  - C-7 (`SupportsSearch`): no se hace (es opcional y tocaría el contrato `CatalogProvider`).
  - R-e: solo se cachea el resumen de la entidad (`eswiki` y descripción `es`), no la entidad con sus *claims*.
  - Las constantes públicas antiguas (`CatalogImporter::WIKIDATA_PROVIDER`, `DescriptionResolver::SOURCE_*`, `AbstractTmdbProvider::PROVIDER_KEY`…) se quedan como alias de `Sources`.
- **Discrepancias (R1):** las líneas de la ficha son anteriores a Pint (hoy: `DescriptionResolver.php:108-147`, `IgdbGameProvider.php:390-445`, `WikidataPlaceProvider.php:250,272,800-810` y `CallsProvidersOnDemand.php:52-63`). Además de las siete copias que cita la ficha, el patrón `catch (StrayRequestException …)` aparecía en `RepairPlacesCommand`.
- **Desviaciones del plan:** `RepairPlacesCommand` también usa `SoftFail::attempt()` (el plan no lo citaba, pero su `grep "catch (StrayRequestException" app` tenía que dar solo `SoftFail.php`). El comportamiento no cambia: si Wikidata falla, el comando muestra el mismo error y devuelve `FAILURE`.
- **Verificación:** `sail test` con 1051 pasan; `pint --test` limpio; los tres `grep` del plan solo dan `Qid.php`, `SoftFail.php` y `UsesWikimediaQuota.php`.

## F5-22 · Catálogo: fuentes huérfanas, popularidad y `config/discovery.php` (INT, BE)

**Depende:** F5-16 · **Cierra:** CAT-R-k, CAT-R-j, CAT-R-i

**Pasos:**
1. **Fuentes huérfanas (CAT-R-k):** al sincronizar, se borran las fuentes secundarias declaradas por el proveedor (p. ej. `IgdbGameProvider::SECONDARY_PROVIDERS = ['steam']`) que ya no vienen (`CatalogImporter.php:231-254`).
2. **Popularidad (CAT-R-j):** en IGDB, `max(hypes, total_rating_count)` (con `hypes` en `FIELDS`). En «Novedades» (`HomeFeedService`, clave `new_releases`), **reparto por turnos**: se intercalan las categorías y dentro de cada una se ordena por su propia `popularity`. *Decisión del humano (07-12-2026): hypes y reparto por turnos; se descarta normalizar por percentil.*
3. **Configuración (CAT-R-i):** `queue_*`, `onboarding_items`, `similar`, `recommendations` y `home` pasan de `config/catalog.php:125-197` a `config/discovery.php`, junto con sus 5 servicios.

**Hecho cuando:**
- Hay un test de un juego que pierde su *appid* (su fuente `steam` desaparece), otro del mapeo de `hypes` y otro de que «Novedades» intercala las categorías aunque una tenga una `popularity` mucho mayor.
- `grep -rn "catalog\.\(queue_\|similar\|recommendations\|home\|onboarding\)" Backend/app` no da resultados.
- `sail test` en verde.

**Notas (F5-22):**
- **Archivos tocados (`Backend/`):**
  - Fuentes huérfanas: `app/Catalog/Contracts/DeclaresSecondaryProviders.php` (nuevo), `IgdbGameProvider` (la implementa, `SECONDARY_PROVIDERS`, `hypes` en `FIELDS` y `popularity()`) y `CatalogImporter` (recibe `CatalogProviderRegistry`; al final de `syncSecondarySources()` borra las secundarias declaradas que ya no vienen).
  - Configuración: `config/discovery.php` (nuevo, con el bloque movido tal cual) y `config/catalog.php` (sin ese bloque); `NextCategoryItemService`, `OnboardingItemsService`, `SimilarItemsService`, `RecommendationService`, `HomeFeedService` y los docblocks de `ItemController` y `OnboardingController`.
  - Novedades: `HomeFeedService::newReleaseIds()` (turnos entre categorías con `ROW_NUMBER()`, una consulta).
  - Documentación: `docs/integraciones/{pipeline-catalogo,fuentes-externas}.md`, `docs/backend/{base-de-datos,arquitectura}.md`.
- **Tests nuevos (+10):** `CatalogImporterTest` (+3: pierde el appid, fuente no declarada, Wikidata se conserva), `IgdbGameProviderTest` (+4: hypes en la consulta, hypes mayores, `total_rating_count` mayor, declara `steam`), `HomeTest` (+2: intercalado y límite) y `Unit/Catalog/DiscoveryConfigTest` (+1). Los tests existentes solo cambian `catalog.*` por `discovery.*` en 3 archivos (`OnboardingItemsTest`, `NextCategoryItemTest`, `NextCategoryItemServiceTest`).
- **Comprobación "falla antes":** con la rama de borrado del importador desactivada, `test_borra_la_fuente_de_steam_si_el_juego_pierde_su_appid` y `test_perder_el_appid_no_borra_la_fuente_de_wikidata` fallan; con el arreglo pasan.
- **Decisiones del plan (para validar):**
  - El proveedor declara sus secundarias con la interfaz opcional `DeclaresSecondaryProviders` (como `RecognizesExternalIds`), sin tocar el contrato `CatalogProvider`; `IgdbGameProvider::SECONDARY_PROVIDERS` existe igualmente. El importador solo borra si el proveedor del DTO es el de la categoría, y no toca la fuente de Wikidata ni las no declaradas.
  - Dentro de un turno de Novedades las categorías van por `sort_order` y `name` (igual que el onboarding); dentro de cada categoría, `popularity` desc, `released_at` desc, `id`.
- **Discrepancias (R1):** `IgdbGameProvider::SECONDARY_PROVIDERS` no existía (la ficha lo daba como ejemplo); el bloque de `config/catalog.php` estaba en las líneas 144-219 y no en 125-197.
- **Desviaciones del plan:** ninguna.
- **Verificación:** `sail test` con 1061 pasan; `pint --test` limpio; `grep -rn "catalog\.\(queue_\|similar\|recommendations\|home\|onboarding\)" app tests config` sin resultados.

## F5-23 · Limpieza de tests y del entorno de desarrollo (QA, INFRA)

**Depende:** F5-16 · **Cierra:** TR-H11, TR-H12, TR-H13

**Pasos:**
1. **TR-H11 (R8). Decisión del humano (07-12-2026): mixta.**
   - **Se quedan**, con un comentario que diga que fijan una decisión de producto y que cambiarlos debe ser deliberado: `tests/Feature/Kudos/VoteKudosTest.php:36-51` (recompensas), `Lists/UserListLimitsTest.php:28-29` (límites de listas) y `tests/Unit/Services/NextCategoryItemServiceTest.php:24-30` (pesos de la cola, que suman 1).
   - **Se quitan** las dos aserciones de `timeout_seconds` y `retry_times` de `Catalog/CatalogSearchApiTest.php:234-235`; el resto de ese test se queda.
2. **TR-H12:** quita las 44 llamadas redundantes a `Http::preventStrayRequests()` en los `setUp()` (eran 41; recontadas el 07-12-2026), porque ya la hace `tests/TestCase.php:45`.
3. **TR-H13:**
   - `LABEL` de plantilla en `Backend/docker/8.5/Dockerfile:4`;
   - imagen de `docs/infra/entorno-local.md:24` (`php84-composer` con `--ignore-platform-reqs` en un proyecto con PHP ^8.5);
   - versiones fijas de `mailpit` y `redis` en `Backend/compose.yml:50,62`;
   - quitar `laravel/breeze` de `require-dev`;
   - borrar las ramas locales ya fusionadas (`git branch -d`, nunca `-D` sin permiso; eran 64 el 07-12-2026).

**Hecho cuando:** `sail test` en verde con el mismo número de tests (el punto 1 solo quita aserciones, no tests), y `composer.lock` regenerado dentro de Sail.

**Notas (F5-23):**
- **Archivos tocados:**
  - `Backend/tests/Feature/**`: 45 archivos pierden la llamada redundante a `Http::preventStrayRequests()` y el `use` de `Http` (38 pierden el `setUp()` entero; los 7 con más contenido, DiscoverableItems, BayesianRanking, Sitemap, ProfileInterests, VoteKudos, Wishlist y VoteTransitions, lo conservan sin la llamada).
  - Docblocks de decisión de producto en `VoteKudosTest`, `UserListLimitsTest` y `Unit/Services/NextCategoryItemServiceTest`; `Catalog/CatalogSearchApiTest` sin las aserciones fijas.
  - `Backend/docker/8.5/Dockerfile` (el `LABEL` de plantilla pasa a `org.opencontainers.image.title`), `Backend/compose.yml` (redis y mailpit fijados), `Backend/composer.json` y `Backend/composer.lock` (sin `laravel/breeze`, regenerados en Sail; solo desaparece ese paquete).
  - Documentación: `docs/backend/testing.md` §5, `docs/infra/entorno-local.md` §3 (primer `composer install` con la imagen del proyecto, y viñeta de redis y mailpit) y `README.md`.
- **Tests nuevos:** ninguno ni se borra ninguno (1061 antes y después). `test_bajo_demanda_hace_un_solo_intento_y_restaura_la_configuracion`: -2 aserciones fijas (10 y 3) y +1 que compara `config('catalog.http')` con el valor capturado antes de la búsqueda.
- **Comprobación "falla antes":** con el `finally` de `CallsProvidersOnDemand::withShortHttpTimeout()` vaciado, ese test falla en la aserción nueva; restaurado, pasa.
- **Decisiones del plan (para validar):** la aserción nueva de restauración (sin ella nada comprobaría lo que dice el nombre del test); redis `8.10-alpine` (la de producción) y mailpit `v1.31.4` (la que corría en local).
- **Discrepancias (R1):** las llamadas redundantes eran 45 y no 44.
- **Ramas locales:** se han borrado 64 ramas fusionadas con `git branch -d`; solo quedan `main` y la rama de la tarea. No se ha tocado ninguna rama remota.
- **Desviaciones del plan:** ninguna.
- **Verificación:** `sail test` con 1061 pasan; `pint --test` limpio; `composer validate` y `composer install` sin avisos de lock; `docker compose config`, `docker build --check`, `compose pull` y `sail up -d` correctos (redis 8.10-alpine y mailpit v1.31.4 en marcha); `composer install` con el comando nuevo de la doc: "Nothing to install". `composer install` informa de 13 avisos de seguridad en 3 paquetes ya existentes, ajenos a esta tarea.
