# Cumplimiento

Es una guía técnica para no incumplir lo evidente, **no asesoramiento jurídico**. Los textos legales definitivos los aprueba el humano.

**Sin ánimo de lucro:** TMDB e IGDB solo son gratuitas para uso no comercial. Por eso no hay publicidad, afiliados, funciones de pago ni muros de donación que bloqueen funciones. Si eso cambiara, habría que renegociar las licencias o retirar los datos.

**Proveedor de videojuegos:** IGDB es el proveedor principal (gratis para uso no comercial con el acuerdo de Twitch; permite almacenar y cachear los datos; la atribución solo es obligatoria en la asociación comercial, pero se muestra siempre, visible y en un lugar fijo). La descripción sale en cascada: Steam en español → Wikipedia ES → Wikidata → Steam en inglés → nada. RAWG se descartó (enlace obligatorio en cada página y prohíbe la redistribución). Contexto de la decisión: [../adr/0003-pipeline-catalogo.md](../adr/0003-pipeline-catalogo.md).

Las reglas técnicas de uso de datos de terceros (TMDB 6 meses, sin payload en bruto, sin portadas de iTunes) están en [../integraciones/fuentes-externas.md](../integraciones/fuentes-externas.md) §1.

## 1. Atribuciones obligatorias

| Fuente | Qué se muestra | Dónde |
|---|---|---|
| TMDB | Logo de TMDB, menos prominente que el de Kudos (`Frontend/public/tmdb-logo.svg`, descargado sin modificar de https://www.themoviedb.org/about/logos-attribution) + "This website uses TMDB and the TMDB APIs but is not endorsed, certified, or otherwise approved by TMDB." (literal de los [términos](https://www.themoviedb.org/api-terms-of-use) §3; traducción: "Esta web usa TMDB y sus API, pero TMDB no la respalda, certifica ni aprueba.") | Pie o "Acerca de", y enlace a TMDB en cada ficha con sus datos |
| Wikipedia ES | "Descripción: Wikipedia, licencia CC BY-SA 4.0", con enlace a `description_url` y a la licencia | Cada ficha con `description_source = wikipedia_es` |
| Wikimedia Commons | Pie "Foto: autor, licencia, vía Wikimedia Commons": la licencia enlaza a Creative Commons cuando se reconoce (CC BY, CC BY-SA, CC0…) y "Wikimedia Commons", a la página del archivo. Si la foto no tiene autor (dominio público, sin atribución obligatoria), el pie es "Foto: licencia, vía Wikimedia Commons" | Bajo la foto de la ficha |
| OpenStreetMap | "© OpenStreetMap contributors" con enlace (la atribución por defecto de Leaflet) | En el mapa de la ficha |
| IGDB | Atribución visible y en un lugar fijo, no en un registro de cambios (FAQ de [api-docs.igdb.com](https://api-docs.igdb.com); solo es obligatoria en la asociación comercial, pero se pone siempre): "Datos: IGDB" con enlace en la ficha y "Datos de videojuegos de IGDB.com" con enlace a `https://www.igdb.com` en el pie | Cada ficha con sus datos y el pie de todas las páginas |
| Steam | "Descripción: Steam", con enlace sin `nofollow` a la página de la tienda (`/app/{appid}/`, o `?l=english` en el respaldo en inglés); sin logo de Steam ni nada que sugiera respaldo de Valve | Cada ficha con `description_source = steam` |

## 2. Contenido de terceros

- **Wikipedia (CC BY-SA):** un texto modificado sigue bajo CC BY-SA y se atribuye igual. Nunca se presenta como contenido propio.
- **Descripciones de Steam:** son texto promocional del editor sin licencia explícita (riesgo aceptado). Solo se guarda la `short_description` (en español, o en inglés si no hay otra fuente), atribuida y enlazada, y se deja de usar si Valve o el editor lo piden.
- **Imágenes:** se guardan reducidas (`thumb`/`banner`), con `license`, `author` y `source_url`. Las portadas comerciales (TMDB, IGDB) llevan `license: "© titular de derechos"` y solo ilustran la ficha. Las fotos de Commons llevan su pie en la ficha (§1); en tarjetas, listados y la cola de descubrimiento no se repite (la tarjeta enlaza a la ficha; pendiente de validar por el humano).

## 3. DSA (Ley de Servicios Digitales)

1. **Notificación:** botón "Reportar" en comentarios, reseñas, respuestas, listas y perfiles (`reports`), para usuarios registrados, más un correo de contacto público. Las reseñas y las respuestas usan el mismo componente `Comment` que los comentarios.
2. **Cola de revisión** en el panel de administración (`/admin/reports`): `pending`, `resolved` y `dismissed`.
3. **Exposición de motivos:** al retirar u ocultar contenido, se avisa al autor de qué contenido, por qué y cómo reclamar, con una notificación dentro de la app (`ContentRemovedNotification`). La envían tanto la resolución de un reporte como el ocultado y el borrado manual de un comentario desde el panel (`ModerateCommentAction`), salvo que el administrador sea el autor; sin motivo, el aviso usa "Otro motivo". No se avisa al denunciante de la decisión. El aviso se conserva **12 meses**, leído o no (`kudos.notifications.content_removed_retention_days`), por encima de los 6 meses que tiene el autor para reclamar (art. 20).
4. **Punto de contacto:** correo visible en el aviso legal. Sale de `LEGAL_CONTACT_EMAIL` (`config('kudos.legal.contact_email')`), que elige el humano, y `/aviso-legal` y `/privacidad` lo leen de `GET /api/legal`.
5. **Registro:** las decisiones se registran con `ModerationAuditLogger`: `logReportResolution` (reportes), `logCommentModeration` (ocultar, restaurar y borrar un comentario desde el panel) y `logItemModeration` (borrar un ítem).

## 4. RGPD

| Requisito | Implementación |
|---|---|
| Política de privacidad | `/privacidad`: responsable, datos tratados (cuenta, votos, comentarios, listas, IP en los logs), finalidad, base legal (ejecución del servicio), conservación, derechos y contacto. Texto aprobado por el humano el 2026-11-01; la §7 (teselas de OpenStreetMap y fuente autoalojada), el 2026-12-01; los datos de la cuenta y el correo como dato opcional del perfil (§2), la afinidad (§3) y el consentimiento para compararse (§4), el 2026-12-22. «No enviamos correos» es cierto porque ningún código los envía (lo comprueba `NoMailTest`): si eso cambia, hay que revisar el texto. La rotación de los logs (json-file, 3 × 10 MB) está en `Backend/compose.prod.yml`. El correo de contacto (`LEGAL_CONTACT_EMAIL`) se pone en el paso 1 del *runbook* ([../infra/produccion.md](../infra/produccion.md) §5) |
| Conservación | Notificaciones dentro de la app, contados los plazos desde su envío (`created_at`): las leídas, 90 días; las no leídas, 180; los avisos de contenido retirado u ocultado, leídos o no, 12 meses (`config/kudos.php` → `notifications`; las borra `notifications:prune` a diario). Plazos decididos en la épica #190 (2026-12-12) y recogidos en el §5 de `/privacidad`. Los jobs fallidos de la cola (`failed_jobs`, con el *payload* del job) se borran a los 30 días (`queue:prune-failed --hours=720`). De una importación de valoraciones no se guarda el archivo; sus filas se borran al confirmarla o cancelarla y, si se abandona, a los 7 días (`imports:prune`); el resumen se conserva con la cuenta. El permiso de una cuenta de TMDB se retira al terminar de leerla. Si la lectura falla del todo, la retirada se encola justo antes de que el job pase a `failed_jobs` con el token cifrado, y el token solo sigue valiendo hasta que esa retirada se ejecuta; se reintenta durante más de tres días |
| Aceptación en el registro | Casilla **sin marcar** + declaración de tener **14 años o más** (edad de consentimiento digital en España). Se guarda `users.privacy_accepted_at`; las cuentas anteriores quedan con `null` sin volver a pedirles la aceptación |
| Privacidad por defecto | `profiles.is_public`, `profiles.show_dna` y `lists.visibility` son privados por defecto |
| Consentimiento para comparar gustos | Crear el enlace de «Compara tus gustos», con el aviso aprobado a la vista (perfil → pestaña "Compara tus gustos"); anularlo lo retira. Sin enlace no hay comparación |
| Supresión | `DELETE /api/profile` con contraseña (perfil → pestaña "Privacidad"): borra la cuenta, el perfil y el avatar, los votos, las importaciones de valoraciones, las listas, los tokens, los *likes*, los bloqueos (los hechos y los recibidos), las afinidades calculadas con otras personas, las transacciones de kudos y las notificaciones que nombran al usuario; los comentarios con respuestas se **anonimizan** y los reportes que envió se conservan sin denunciante. Los administradores no pueden borrarse desde el perfil |
| Acceso y portabilidad | `GET /api/profile/export` (JSON; perfil → pestaña "Privacidad" → "Descargar mis datos"): cuenta, perfil, votos, resumen de las importaciones, comentarios, listas, "me gusta", propuestas, kudos, el código del enlace de comparación y las personas que ha bloqueado, sin contraseña, código de recuperación ni datos de otros usuarios. Quién le ha bloqueado a él no se incluye: es un dato de esa otra persona. Tampoco sus personas afines, que se calculan también con los votos de ellas |
| Avisos | Solo dentro de la app |
| Cookies | La sesión va en cookies propias y técnicas ([../adr/0007-cookie-sanctum.md](../adr/0007-cookie-sanctum.md)) y no hay analítica de terceros, así que no hace falta banner. **Si se añade analítica, se vuelve a evaluar**. La API pone dos cookies de `.kudos.dcerdan.es` en cuanto se carga la SPA: la de sesión (`httpOnly`) y `XSRF-TOKEN` (protección CSRF); con "Recordarme" (la casilla del login), también `remember_web_…` (`httpOnly`, 30 días). La tabla `sessions` guarda la IP y el navegador de cada sesión. `localStorage` (`kudos_session`) ya no guarda ningún token, solo los datos del usuario para pintar la interfaz. El nombre de la cookie de sesión sale de `APP_NAME` (`Kudos` → `kudos-session`) mientras no se fije `SESSION_COOKIE`. La §10 de `/privacidad` lo recoge todo, también el tema (`kudos.theme`) en `localStorage`; texto aprobado por el humano el 2026-12-14 |
| Encargados | Vercel (frontend) y OVH (VPS), citados en la política |
