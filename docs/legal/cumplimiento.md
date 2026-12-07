# Cumplimiento

Es una guía técnica para no incumplir lo evidente, **no asesoramiento jurídico**. Los textos legales definitivos los aprueba el humano.

**Sin ánimo de lucro:** TMDB e IGDB solo son gratuitas para uso no comercial. Por eso no hay publicidad, afiliados, funciones de pago ni muros de donación que bloqueen funciones. Si eso cambiara, habría que renegociar las licencias o retirar los datos.

**Proveedor de videojuegos (F4-00):** IGDB es el proveedor principal (gratis para uso no comercial con el acuerdo de Twitch; permite almacenar y cachear los datos; la atribución solo es obligatoria en la asociación comercial, pero se muestra siempre, visible y en un lugar fijo). La descripción sale en cascada: Steam en español → Wikipedia ES → Wikidata → Steam en inglés → nada. RAWG se descartó (enlace obligatorio en cada página y prohíbe la redistribución). Detalle en [../roadmap/fase-4-mas-categorias.md](../roadmap/fase-4-mas-categorias.md) (F4-00).

Las reglas técnicas de uso de datos de terceros (TMDB 6 meses, sin payload en bruto, sin portadas de iTunes) están en [../integraciones/fuentes-externas.md](../integraciones/fuentes-externas.md) §1.

## 1. Atribuciones obligatorias

| Fuente | Qué mostrar | Dónde | Tarea |
|---|---|---|---|
| TMDB | Logo de TMDB, menos prominente que el de Kudos (`Frontend/public/tmdb-logo.svg`, descargado sin modificar de https://www.themoviedb.org/about/logos-attribution) + "This website uses TMDB and the TMDB APIs but is not endorsed, certified, or otherwise approved by TMDB." (literal de los [términos](https://www.themoviedb.org/api-terms-of-use) §3; traducción: "Esta web usa TMDB y sus API, pero TMDB no la respalda, certifica ni aprueba.") | Pie o "Acerca de", y enlace a TMDB en cada ficha con sus datos | F1-08 |
| Wikipedia ES | "Descripción: Wikipedia, licencia CC BY-SA 4.0", con enlace a `description_url` y a la licencia | Cada ficha con `description_source = wikipedia_es` | F1-08 |
| Wikimedia Commons | Autor, licencia y enlace a la página del archivo *Implementado en la F4-04: pie "Foto: autor, licencia, vía Wikimedia Commons" bajo la foto de la ficha; la licencia enlaza a Creative Commons cuando se reconoce (CC BY, CC BY-SA, CC0…) y "Wikimedia Commons" a la página del archivo. Desde la F5-42, si la foto no tiene autor (dominio público, sin atribución obligatoria), el pie es "Foto: licencia, vía Wikimedia Commons".* | Pie de la imagen | F4-04 |
| OpenStreetMap | "© OpenStreetMap contributors" con enlace *Implementado en la F4-03: atribución por defecto de Leaflet, visible en el mapa de la ficha.* | En el mapa (Leaflet lo hace por defecto) | F4-03 |
| IGDB | Atribución visible y en un lugar fijo, no en un registro de cambios (FAQ de [api-docs.igdb.com](https://api-docs.igdb.com); solo es obligatoria en la asociación comercial, pero se pone siempre) *Implementado en la F4-04: "Datos: IGDB" con enlace en la ficha y "Datos de videojuegos de IGDB.com" con enlace a `https://www.igdb.com` en el pie de todas las páginas.* | `data_source` en cada ficha con sus datos, y pie o "Acerca de" | F4-04 |
| Steam | "Descripción: Steam", con enlace sin `nofollow` a la página de la tienda; sin logo de Steam ni nada que sugiera respaldo de Valve *Implementado en la F4-04: "Descripción: Steam" con enlace a la tienda (`/app/{appid}/`, o `?l=english` en el respaldo en inglés), sin `nofollow` ni logo.* | Cada ficha con `description_source = steam` | F4-04 |

## 2. Contenido de terceros

- **Wikipedia (CC BY-SA):** un texto modificado sigue bajo CC BY-SA y se atribuye igual. Nunca se presenta como contenido propio.
- **Descripciones de Steam:** son texto promocional del editor sin licencia explícita (riesgo aceptado en la F4-00). Solo se guarda la `short_description` (en español, o en inglés si no hay otra fuente), atribuida y enlazada, y se deja de usar si Valve o el editor lo piden.
- **Imágenes:** se guardan reducidas (`thumb`/`banner`), con `license`, `author` y `source_url`. Las portadas comerciales (TMDB, IGDB) llevan `license: "© titular de derechos"` y solo ilustran la ficha. Las fotos de Commons llevan el pie "Foto: autor, licencia, vía Wikimedia Commons" en la ficha (F4-04; sin autor, "Foto: licencia, vía Wikimedia Commons", F5-42); en tarjetas, listados y `/votar` no se repite (la tarjeta enlaza a la ficha; pendiente de validar por el humano).

## 3. DSA (requisito de la Fase 3, antes de abrir listas y reseñas)

1. **Notificación:** botón "Reportar" en comentarios, reseñas, listas y perfiles (`reports`, F3-04), al menos para usuarios registrados, más un correo de contacto público. *Implementado en la F3-04 para comentarios y listas; el botón en perfiles, implementado en la F3-03 (`/u/:username`). Las reseñas y las respuestas (F3-02) usan el mismo componente `Comment` que los comentarios, así que también tienen "Reportar".*
2. **Cola de revisión** en el panel de admin: `pending`, `resolved` y `dismissed`. *Implementada en la F3-04 (`/admin/reports`).*
3. **Exposición de motivos:** al retirar u ocultar contenido, se avisa al autor de qué contenido, por qué y cómo reclamar, con una notificación dentro de la app (F3-05). *Implementado en la F3-04 con `ContentRemovedNotification`; no se avisa al denunciante de la decisión. Desde la F5-03 también avisan el ocultado y el borrado manual de un comentario desde el panel (`ModerateCommentAction`), salvo que el admin sea el autor; si no indica motivo, el aviso usa "Otro motivo".*
4. **Punto de contacto:** correo visible en el aviso legal. *El correo sale de `LEGAL_CONTACT_EMAIL` (`config('kudos.legal.contact_email')`, F3-04), que elige el humano. Implementado en la F3-07: `/aviso-legal` (y `/privacidad`) lo muestran leyéndolo de `GET /api/legal`.*
5. **Registro:** las decisiones se registran con `ModerationAuditLogger` (`logReportResolution`, F3-04). *Desde la F5-03 también `logCommentModeration` (ocultar, restaurar y borrar un comentario desde el panel) y `logItemModeration` al borrar un ítem.*

## 4. RGPD (requisito de la Fase 3, antes de perfiles públicos y listas)

| Requisito | Implementación | Tarea |
|---|---|---|
| Política de privacidad | `/privacidad`: responsable, datos tratados (cuenta, votos, comentarios, listas, IP en los logs), finalidad, base legal (ejecución del servicio), conservación, derechos y contacto. **La aprueba el humano**. *Implementado en la F3-07; texto aprobado por el humano el 2026-11-01. La F5-08 añade la §7 (teselas de OpenStreetMap y fuente autoalojada), que el humano aprobó el 2026-12-01 (F5-27). La rotación de los logs (json-file, 3 × 10 MB) está garantizada en `Backend/compose.prod.yml` (F5-27), así que ya no es un dato pendiente. Solo queda pendiente el correo de contacto (`LEGAL_CONTACT_EMAIL`), que se pone en el paso 1 del runbook (`docs/infra/produccion.md` §5)* | F3-07 |
| Aceptación en el registro | Casilla **sin marcar** + declaración de tener **14 años o más** (edad de consentimiento digital en España). *Implementado en la F3-07 (texto aprobado el 2026-11-01): se guarda `users.privacy_accepted_at`; las cuentas anteriores quedan con `null` sin volver a pedirles la aceptación* | F3-07 |
| Privacidad por defecto | `profiles.is_public` y `lists.visibility` privados por defecto. *`lists.visibility` privada por defecto implementado en la F3-01; `profiles.is_public` privado por defecto implementado en la F3-03* | F3-01, F3-03 |
| Supresión | `DELETE /api/profile` con contraseña: borra la cuenta, los votos, las listas, los tokens, los *likes* y las transacciones de kudos; los comentarios con respuestas se **anonimizan**. *Implementado en la F3-08 (perfil → pestaña "Privacidad"): también se borran el perfil y el avatar, las notificaciones que nombran al usuario, y los reportes que envió se conservan sin denunciante; los administradores no pueden borrarse desde el perfil* | F3-08 |
| Acceso y portabilidad | `GET /api/profile/export` (JSON). Deseable, no bloqueante. *Implementado en la F3-08 (perfil → pestaña "Privacidad" → "Descargar mis datos"): cuenta, perfil, votos, comentarios, listas, "me gusta", propuestas y kudos, sin contraseña ni datos de otros usuarios* | F3-08 |
| Correos | Solo transaccionales sin consentimiento expreso; las notificaciones van solo dentro de la app | F3-05 |
| Cookies | El token está en `localStorage` y no hay analítica de terceros, así que no hace falta banner. **Si se añade analítica, se vuelve a evaluar** | — |
| Encargados | Vercel (frontend) y OVH (VPS), citados en la política. *Implementado en la F3-07 (texto aprobado el 2026-11-01)* | F3-07 |
