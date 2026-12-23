# ADR 0001: Ranking con media bayesiana

**Estado:** aceptada.

## Contexto

Ordenar el ranking por la media simple premia a los ítems con muy pocos votos: un solo 10 queda por encima de una película con veinte votos y media 8. Con una comunidad pequeña, casi todo el catálogo está en esa situación.

## Decisión

El ranking y los destacados se ordenan por `items.bayes_score`, una media bayesiana:

```
bayes = (v·R + m·C) / (v + m)   si v > 0
bayes = 0                        si v = 0
```

- `v` = `vote_count` y `R` = `vote_avg` del ítem (solo votos `type = 'vote'`).
- `C` = media de todos los votos con nota de la categoría, cacheada 1 h; si la categoría no tiene votos, `kudos.ranking.category_mean_fallback` (50 sobre 100).
- `m` = `kudos.ranking.bayes_min_votes` (5): bajo a propósito, para que pocos votos ya cuenten.

`ItemStatsService::recalculate()` calcula la media, el contador y `bayes_score` de forma exacta (`COUNT`/`AVG`, no incremental) cada vez que se emite, cambia o borra un voto, y `items:recalculate-stats` lo repite cada noche.

## Consecuencias

- Un ítem con pocos votos se acerca a la media de su categoría; necesita votos para subir o bajar mucho.
- Los ítems sin votos van al final.
- El contrato de la API no cambia: el parámetro sigue siendo `sort_by=vote_avg` y la respuesta conserva `vote_avg` y `vote_count`.
- `C` tiene hasta 1 h de retraso en los votos en vivo; el recálculo nocturno la refresca.
- Parámetros: `config/kudos.php` → `ranking`; cálculo: `app/Services/Items/ItemStatsService.php`.
