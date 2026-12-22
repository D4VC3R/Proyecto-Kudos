# ADR 0004: Escala de cinco niveles guardada como 2–10

**Estado:** sustituida por la [0008](0008-escala-0-100.md).

## Contexto

Una escala de diez puntos con medios puntos obliga a pensar demasiado cada voto y frena la votación rápida desde el móvil. A la vez, la base de datos, las medias y el ranking ya trabajan sobre una nota de 0 a 10, y hay votos guardados con esa escala.

## Decisión

La interfaz ofrece **cinco niveles** con texto, y cada uno se guarda como una nota par en `votes.score`:

| Nivel | Texto | `score` |
|---|---|---|
| 1 | No me gustó | 2 |
| 2 | Flojo | 4 |
| 3 | Bien | 6 |
| 4 | Muy bien | 8 |
| 5 | Me encantó | 10 |

La API sigue aceptando cualquier nota de 0 a 10 en pasos de 0,5 (`multiple_of:0.5`). Los niveles están en `VOTE_LEVELS` (`Frontend/src/lib/constants.js`, ya retirado) y en `Vote::SCORE_LEVELS` (el reparto de votos de la ficha).

## Consecuencias

- Las medias, el ranking bayesiano y el contrato de la API no cambian.
- Los votos antiguos con notas intermedias siguen siendo válidos y cuentan en la media; el reparto por niveles de la ficha los asigna al nivel más cercano.
- Cambiar los niveles exige tocar a la vez el frontend y `Vote::SCORE_LEVELS`.
