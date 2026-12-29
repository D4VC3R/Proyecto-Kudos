# Cumplimiento

Es una guía técnica para no incumplir lo evidente, **no asesoramiento jurídico**. Los textos legales definitivos los aprueba el humano.

**Sin ánimo de lucro:** TMDB, IGDB y la API de MusicBrainz solo son gratuitas para uso no comercial. Por eso no hay publicidad, afiliados, funciones de pago ni muros de donación que bloqueen funciones. Si eso cambiara, habría que renegociar las licencias o retirar los datos.

**Proveedor de videojuegos:** IGDB es el proveedor principal (gratis para uso no comercial con el acuerdo de Twitch; permite almacenar y cachear los datos; la atribución solo es obligatoria en la asociación comercial, pero se muestra siempre, visible y en un lugar fijo). La descripción sale en cascada: Steam en español → Wikipedia ES → Wikidata → Steam en inglés → nada. RAWG se descartó (enlace obligatorio en cada página y prohíbe la redistribución). Contexto de la decisión: [../adr/0003-pipeline-catalogo.md](../adr/0003-pipeline-catalogo.md).

Las reglas técnicas de uso de datos de terceros (TMDB 6 meses, sin payload en bruto, sin portadas de iTunes) están en [../integraciones/fuentes-externas.md](../integraciones/fuentes-externas.md) §1.

## 1. Atribuciones obligatorias

| Fuente | Qué se muestra | Dónde |
|---|---|---|
| TMDB | Logo de TMDB, menos prominente que el de Kudos (`Frontend/public/tmdb-logo.svg`, descargado sin modificar de https://www.themoviedb.org/about/logos-attribution) + "This website uses TMDB and the TMDB APIs but is not endorsed, certified, or otherwise approved by TMDB." (literal de los [términos](https://www.themoviedb.org/api-terms-of-use) §3; traducción: "Esta web usa TMDB y sus API, pero TMDB no la respalda, certifica ni aprueba.") | Pie o "Acerca de", y enlace a TMDB en cada ficha con sus datos |
| JustWatch | "Datos de JustWatch", con enlace a `https://www.justwatch.com/es`. TMDB exige citarlo, sin un texto exacto ([documentación](https://developer.themoviedb.org/reference/movie-watch-providers)) | Al pie de «Dónde verla», en cada ficha con plataformas; en «Mis plataformas», en «Ajustes», y junto al filtro «En mis plataformas» de Explorar |
| Wikipedia ES | "Descripción: Wikipedia, licencia CC BY-SA 4.0", con enlace a `description_url` y a la licencia | Cada ficha con `description_source = wikipedia_es` |
| Wikimedia Commons | Pie "Foto: autor, licencia, vía Wikimedia Commons": la licencia enlaza a Creative Commons cuando se reconoce (CC BY, CC BY-SA, CC0…) y "Wikimedia Commons", a la página del archivo. Si la foto no tiene autor (dominio público, sin atribución obligatoria), el pie es "Foto: licencia, vía Wikimedia Commons" | Bajo la foto de la ficha y, en la galería y los lugares de interés de un destino, bajo cada foto en el visor que se abre al pulsarla |
| NASA POWER | Solo texto, sin el logotipo de la NASA ni nada que sugiera su respaldo: el proyecto POWER del Langley Research Center de la NASA, financiado por su Earth Science Division, con enlace a `https://power.larc.nasa.gov`, la versión del servicio y la fecha de acceso ([cómo citar](https://power.larc.nasa.gov/docs/referencing/)). La API da las dos últimas en `climate.version` y `climate.accessed_on` | Junto al clima, en cada ficha que lo muestre |
| OpenStreetMap | "© OpenStreetMap contributors" con enlace (la atribución por defecto de Leaflet) | En el mapa de la ficha |
| IGDB | Atribución visible y en un lugar fijo, no en un registro de cambios (FAQ de [api-docs.igdb.com](https://api-docs.igdb.com); solo es obligatoria en la asociación comercial, pero se pone siempre): "Datos: IGDB" con enlace en la ficha y "Datos de videojuegos de IGDB.com" con enlace a `https://www.igdb.com` en el pie | Cada ficha con sus datos y el pie de todas las páginas |
| MusicBrainz | No es obligatoria (los datos que usamos son CC0), pero se cita igual, con enlace a la página del álbum | Cada ficha de un álbum, cuando se dé de alta la categoría |
| Steam | "Descripción: Steam", con enlace sin `nofollow` a la página de la tienda (`/app/{appid}/`, o `?l=english` en el respaldo en inglés); sin logo de Steam ni nada que sugiera respaldo de Valve | Cada ficha con `description_source = steam` |

## 2. Contenido de terceros

- **Wikipedia (CC BY-SA):** un texto modificado sigue bajo CC BY-SA y se atribuye igual. Nunca se presenta como contenido propio.
- **Descripciones de Steam:** son texto promocional del editor sin licencia explícita (riesgo aceptado). Solo se guarda la `short_description` (en español, o en inglés si no hay otra fuente), atribuida y enlazada, y se deja de usar si Valve o el editor lo piden.
- **Imágenes:** la portada se guarda reducida (`thumb`/`banner`), con `license`, `author` y `source_url`; las de la galería y las de los lugares de interés no se guardan, se enlazan desde el CDN de la fuente. Las portadas comerciales (TMDB, IGDB) llevan `license: "© titular de derechos"` y solo ilustran la ficha. Las fotos de Commons llevan su pie en la ficha (§1); en tarjetas, listados y la cola de descubrimiento no se repite (la tarjeta enlaza a la ficha; pendiente de validar por el humano), ni bajo las miniaturas de la galería y de los lugares de interés, que abren el visor donde está.
- **Portadas de álbumes (Cover Art Archive):** no tienen licencia ni un permiso de la fuente, a diferencia de las de TMDB e IGDB. El humano aceptó el riesgo el 25-12-2026 con estas condiciones:
  - se piden y se guardan reducidas (500 px);
  - llevan `license: "© titular de derechos"` y su `source_url`, y solo ilustran la ficha;
  - se retiran si alguien lo pide.

## 3. DSA (Ley de Servicios Digitales)

1. **Notificación:** botón "Reportar" en comentarios, reseñas, respuestas, listas y perfiles (`reports`), para usuarios registrados. A una persona se la puede reportar también desde su tarjeta de «Almas gemelas» y desde la conexión, aunque su perfil sea privado. También se reportan los mensajes privados recibidos, con el botón que tiene cada uno: el reporte guarda una copia del mensaje y de los 5 de antes y de después, que es lo único de la conversación que ve la administración. Además hay un correo de contacto público. Las reseñas y las respuestas usan el mismo componente `Comment` que los comentarios.
2. **Cola de revisión** en el panel de administración (`/admin/reports`): `pending`, `resolved` y `dismissed`.
3. **Exposición de motivos:** al retirar u ocultar contenido, se avisa al autor de qué contenido, por qué y cómo reclamar, con una notificación dentro de la app (`ContentRemovedNotification`). La envían tanto la resolución de un reporte como el ocultado y el borrado manual de un comentario desde el panel (`ModerateCommentAction`), salvo que el administrador sea el autor; sin motivo, el aviso usa "Otro motivo". El aviso de un mensaje privado lo identifica por su fecha, sin repetir el texto. No se avisa al denunciante de la decisión. El aviso se conserva **12 meses**, leído o no (`kudos.notifications.content_removed_retention_days`), por encima de los 6 meses que tiene el autor para reclamar (art. 20).
4. **Punto de contacto:** correo visible en el aviso legal. Sale de `LEGAL_CONTACT_EMAIL` (`config('kudos.legal.contact_email')`), que elige el humano, y `/aviso-legal` y `/privacidad` lo leen de `GET /api/legal`.
5. **Registro:** las decisiones se registran con `ModerationAuditLogger`: `logReportResolution` (reportes), `logCommentModeration` (ocultar, restaurar y borrar un comentario desde el panel) y `logItemModeration` (borrar un ítem).

## 4. RGPD

### Textos aprobados

Lo que ve el usuario está en `/privacidad`; aquí solo consta cuándo lo aprobó el humano:

| Fecha | Qué se aprobó |
|---|---|
| 2026-11-01 | El texto completo |
| 2026-12-01 | §7: teselas de OpenStreetMap y fuente autoalojada |
| 2026-12-14 | §10: cookies y `localStorage` |
| 2026-12-22 | Datos de la cuenta y correo opcional del perfil (§2), «Almas gemelas» (§3 y §9), mensajes privados (§3) y su conservación (§5) |
| 2026-12-23 | La afinidad con su nota media y las notas que ven las conexiones (§3), y su consentimiento (§4) |
| 2026-12-24 | §2: plataformas de vídeo del perfil. §7: imágenes de las fichas servidas por TMDB, IGDB y Wikimedia. §7 y §10: tráileres de YouTube, que solo se cargan al pulsar |
| 2026-12-28 | §7: los avisos *push* pasan por el servicio de notificaciones del navegador, y se guarda la dirección del dispositivo |

**Hay que revisar el texto** si un cambio envía correos («No enviamos correos» lo comprueba `NoMailTest`), añade analítica (hoy no hay, y por eso no hace falta banner de cookies) o un encargado nuevo (hoy, Vercel para el frontend y OVH para el VPS).

### Qué se guarda y cuánto tiempo

La base legal general es la ejecución del servicio; lo que depende de un consentimiento está en el apartado siguiente. El §5 de `/privacidad` recoge los plazos: si cambia uno, cambia también el texto.

| Dato | Plazo | Dónde se fija |
|---|---|---|
| Cuenta, perfil, votos, comentarios, listas, insignias y resumen de las importaciones | Mientras exista la cuenta | `DeleteAccountAction` |
| Notificaciones, desde su envío | Leídas, 90 días; no leídas, 180; avisos de contenido retirado u ocultado, 12 meses, leídos o no (épica #190, 2026-12-12) | `config/kudos.php` → `notifications` |
| Dispositivos con avisos *push* (dirección en su servicio *push* y claves) | Hasta desactivarlos, cerrar sesión en ellos o borrar la cuenta; también cuando el servicio dice que ya no existen | `push_subscriptions` |
| Mensajes privados | Mientras exista la conexión; al romperla dejan de verse y se borran a los 30 días | `config/kudos.php` → `chat` |
| Copia de un mensaje reportado | 12 meses desde el reporte | `config/kudos.php` → `chat` |
| Quién rompió una conexión con quién | 90 días | `config/affinity.php` → `connections` |
| Filas de una importación de valoraciones | Hasta confirmarla o cancelarla; abandonada, 7 días. El archivo no se guarda | `imports:prune` |
| Permiso de una cuenta de TMDB | Se retira al terminar de leerla. Si la lectura falla, la retirada se encola y se reintenta más de tres días; el token, cifrado, solo vale hasta entonces | [fuentes-externas.md](../integraciones/fuentes-externas.md) |
| Jobs fallidos, con su *payload* | 30 días | `queue:prune-failed` |
| IP y navegador de cada sesión (`sessions`) | Hasta que se cierra o caduca | [ADR 0007](../adr/0007-cookie-sanctum.md) |
| IP en los logs | Rotación de 3 × 10 MB por contenedor | `Backend/compose.prod.yml` |

### Consentimientos

Todo nace privado o apagado: `profiles.is_public`, `show_dna`, `soulmates_enabled`, `wishlist_matches_enabled`, `ratings_visible_to_connections`, `push_*` y `lists.visibility`. Salvo la aceptación de la privacidad, cada consentimiento se da con su aviso a la vista (el humano aprobó los de comparar gustos, «Almas gemelas» y «Qué vemos juntos») y se retira al momento donde se dio. Las reglas de cada función están en [dominios.md](../backend/dominios.md).

| Consentimiento | Cómo se da | Qué permite, y qué no |
|---|---|---|
| Aceptar la privacidad | Casilla **sin marcar** del registro, con la declaración de tener **14 años o más** (edad de consentimiento digital en España) | Se guarda `users.privacy_accepted_at`; las cuentas anteriores quedan con `null`, sin volver a pedírsela |
| Hacer público el perfil | Interruptor de «Ajustes», que lo avisa | Que cualquiera lo siga y vea todas sus valoraciones, reseñas y listas públicas nuevas; nunca los votos importados, la *wishlist* ni «No me interesa». El número de seguidores es público; quiénes son solo lo ve el dueño, que puede quitarlos |
| Comparar gustos | Crear el enlace; anularlo lo retira | Sin enlace no hay comparación |
| «Almas gemelas» | Activarla en `/almas-gemelas`, en «Ajustes» o desde una comparación | Verse solo con quien también la ha activado, y conectar; nunca enseña la edad, la fecha de nacimiento, la ciudad ni el correo. Al desactivarla se rompen las conexiones y se retiran los intereses propios |
| «Qué vemos juntos» | Activar «Mostrar coincidencias de mi wishlist a mis conexiones» | Entre dos conexiones que lo tengan activado las dos, solo los títulos que están en ambas *wishlist*. Si falta el de alguna, no se dice de cuál |
| Enseñar las notas | Activar «Mis conexiones pueden ver mis notas» | El nombre y la nota en la ficha de cada título, solo a las conexiones |
| Avisos *push* | Activarlos en un dispositivo, además del permiso del navegador | Avisar en él de conexiones, mensajes y estrenos; cada tipo se apaga por separado. De un mensaje se dice de quién es, nunca su texto. El aviso pasa cifrado por el servicio *push* del navegador (Google, Mozilla, Apple o Microsoft), que ve a qué dispositivo va y cuándo, pero no lo que dice |

La nota media de las personas afines no necesita consentimiento porque es anónima: sale a partir de 5 personas, redondeada a múltiplos de 5, y no dice quiénes ni cuántas son.

**Menores:** quienes tienen de 14 a 17 años y los adultos no aparecen entre sí en «Almas gemelas» ni pueden conectar, tampoco desde una comparación. Si una de las dos personas de una conexión cumple 18 años, la conexión deja de tener efecto hasta que los cumpla la otra. Lo impone la API con la fecha de nacimiento declarada, que no se comprueba con un documento. Pasar de un grupo al otro solo se permite una vez; después hay que escribir al contacto legal.

### Derechos

- **Supresión** («Ajustes», `DELETE /api/profile` con contraseña): borra la cuenta y todo lo que creó o la nombra, con estas excepciones:
  - los comentarios con respuestas se **anonimizan**, y los reportes que envió se conservan sin denunciante;
  - la otra persona conserva la conversación privada, con los mensajes de las dos y sin el nombre, el avatar ni el id de quien se fue, hasta que la borre o borre su cuenta (decisión del humano, 2026-12-22); la que ya no se veía se borra a los 30 días. El texto no se revisa, así que puede contener datos que alguien escribiera en él: lo avisan la confirmación del borrado y el §5 de `/privacidad`;
  - la copia de un mensaje suyo ya reportado se conserva hasta su plazo, sin su nombre;
  - los administradores no pueden borrarse desde el perfil.
- **Acceso y portabilidad** («Ajustes» → «Descargar mis datos», `GET /api/profile/export`): un JSON con todo lo suyo; los campos están en `AccountExportResource`. No incluye la contraseña, el código de recuperación, las claves de los dispositivos con avisos *push* ni datos de otras personas: los mensajes recibidos, sus personas afines (que se calculan también con los votos de ellas) y quién le sigue, le ha bloqueado o descartado, se ha interesado por él o ha roto con él.

### Cookies

Salvo lo que YouTube pueda guardar si se reproduce un tráiler, solo hay cookies propias y técnicas, de `.kudos.dcerdan.es` y desde que se carga la SPA: la de sesión (`httpOnly`) y `XSRF-TOKEN` (protección CSRF); con «Recordarme», también `remember_web_…` (`httpOnly`, 30 días). El nombre de la de sesión sale de `APP_NAME` (`Kudos` → `kudos-session`) mientras no se fije `SESSION_COOKIE`; cambiarlo obliga a revisar la §10 de `/privacidad`. En `localStorage` solo están los datos del usuario para pintar la interfaz (`kudos_session`) y el tema (`kudos.theme`).
