# ADR 0005: Valorar o «No lo conozco», y *wishlist* como tipo de voto

**Estado:** aceptada.

## Contexto

La votación original solo tenía "votar con nota" y "saltar". Saltar mezclaba dos situaciones muy distintas (no lo conozco pero me interesa, y no me interesa) y se perdía la señal más útil para recomendar: lo que el usuario quiere ver.

## Decisión

**Tipos de voto.** `votes.type` admite `vote` (con nota), `want` (me interesa) y `not_interested`. El antiguo `skip` ya no existe: los que quedaban pasaron a `not_interested`. La *wishlist* de un usuario son sus votos `want`, no una tabla aparte.

**Flujo.** La pantalla de votación enseña el dial desde el principio, y no pregunta antes si se conoce el título:
- quien lo conoce lo valora con una nota de 0 a 100 ([ADR 0008](0008-escala-0-100.md));
- **«No lo conozco»** lleva a "Me interesa" (`want`) o "No me interesa" (`not_interested`), con vuelta atrás.

Al principio había una pregunta previa, "¿Lo conoces?", que en el móvil se respondía deslizando la tarjeta. Se quitó al llevar a «Descubrir» el diseño del onboarding: valorar cuesta un toque menos y, sin una pregunta de sí o no, el gesto no tenía a qué responder.

**Reglas.**
- Solo `vote` lleva nota y cuenta para las medias, el ranking y los kudos (`Vote::RATED_TYPES`).
- Un `want` o un `not_interested` puede pasar a `vote` más tarde; los kudos de la primera valoración se dan una sola vez. `vote` no vuelve a otro tipo: hay que borrar el voto.
- La cola de votación excluye cualquier ítem con un voto del usuario, de cualquier tipo.

## Consecuencias

- La *wishlist* es `GET /api/votes/my-votes?type=want`, y el aviso de estreno (`wishlist:notify-releases`) sale de los votos `want`.
- `want` y `not_interested` alimentan las recomendaciones y las métricas sin alterar el ranking.
- La API conserva `total_skips` como alias de `total_not_interested` por compatibilidad.
