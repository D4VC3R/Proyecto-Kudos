# ADR 0002: `quality_score` para apartar las fichas pobres

**Estado:** aceptada.

## Contexto

El catálogo se importa de fuentes externas y no todas las fichas salen completas: algunas no tienen imagen, otras no tienen descripción en español. Ofrecerlas en la cola de votación o en los destacados empeora la primera impresión, pero borrarlas haría perder títulos que alguien puede buscar.

## Decisión

Cada ítem guarda un `quality_score` de 0 a 100 que calcula `ItemQualityScorer`:

| Condición | Puntos |
|---|---|
| Al menos una imagen | +40 |
| Descripción de 60 caracteres o más que no sea una plantilla (`catalog.template_description_patterns`) | +40 |
| `released_at` o `attributes` con datos | +20 |

Sin descripción, la puntuación nunca llega al umbral. Por debajo de `catalog.min_quality_for_discovery` (40), el ítem queda fuera de la cola de votación, de los destacados de cada categoría, de la portada, del onboarding y de los similares (`Item::scopeDiscoverable()`), pero sigue visible en Explorar, en la búsqueda y en su ficha.

El hook `saving` del modelo lo recalcula cuando cambian esos campos, y `items:recalculate-quality` lo repite cada semana por si cambian las reglas.

## Consecuencias

- Una ficha mejora sola en cuanto un refresco del catálogo le trae imagen o descripción.
- Los puntos son constantes de `ItemQualityScorer`; el umbral y los patrones están en `config/catalog.php`.
- Los recálculos masivos escriben sin eventos y sin tocar `updated_at`, porque no son ediciones.
