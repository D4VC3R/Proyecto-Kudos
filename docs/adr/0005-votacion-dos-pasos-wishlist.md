# ADR 0005: Votación en dos pasos y *wishlist* como tipo de voto

**Estado:** aceptada.

## Contexto

La votación original solo tenía "votar con nota" y "saltar". Saltar mezclaba dos situaciones muy distintas (no lo conozco pero me interesa, y no me interesa) y se perdía la señal más útil para recomendar: lo que el usuario quiere ver.

## Decisión

**Tipos de voto.** `votes.type` admite `vote` (con nota), `want` (me interesa) y `not_interested`. El antiguo `skip` se acepta en la entrada y se guarda como `not_interested`; las lecturas tratan los dos igual. La *wishlist* de un usuario son sus votos `want`, no una tabla aparte.

**Flujo en dos pasos.** La pantalla de votación pregunta primero "¿Lo conoces?":
- **Sí** → se valora con una nota de 0 a 100 ([ADR 0008](0008-escala-0-100.md));
- **No** → "Me interesa" (`want`) o "No me interesa" (`not_interested`).

En móvil la tarjeta se desliza (derecha = Sí, izquierda = No), con botones visibles como alternativa; con teclado, S/N y las cifras de la nota.

**Reglas.**
- Solo `vote` lleva nota y cuenta para las medias, el ranking y los kudos (`Vote::RATED_TYPES`).
- Un `want` o un `not_interested` puede pasar a `vote` más tarde; los kudos de la primera valoración se dan una sola vez. `vote` no vuelve a otro tipo: hay que borrar el voto.
- La cola de votación excluye cualquier ítem con un voto del usuario, de cualquier tipo.

## Consecuencias

- La *wishlist* es `GET /api/votes/my-votes?type=want`, y el aviso de estreno (`wishlist:notify-releases`) sale de los votos `want`.
- `want` y `not_interested` alimentan las recomendaciones y las métricas sin alterar el ranking.
- La API conserva `total_skips` como alias de `total_not_interested` por compatibilidad.
