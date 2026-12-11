# ADR 0003: Catálogo importado de proveedores externos

**Estado:** aceptada.

## Contexto

Kudos necesita un catálogo amplio, en español y al día en cuatro categorías, sin coste y respetando los términos de cada API. Los volcados estáticos se quedan viejos y algunos tienen licencias incompatibles; crear las fichas a mano no escala.

## Decisión

El módulo `app/Catalog` importa el catálogo desde un **proveedor por categoría**, configurado en `config/catalog.php`:

| Categoría | Proveedor | Descripción en español |
|---|---|---|
| Películas y series | TMDB | TMDB y, si no, Wikipedia ES o Wikidata |
| Videojuegos | IGDB | Steam (`short_description` en español) y, si no, Wikipedia ES o Wikidata |
| Destinos | Wikidata (lista cerrada de ciudades y países) | Wikipedia ES, con foto de Wikimedia Commons |

- Cada proveedor implementa `CatalogProvider` (`search`, `fetch`, `fetchNew`) y devuelve un DTO normalizado, `CatalogItemData`.
- `CatalogImporter` hace un *upsert* idempotente: identifica el ítem por `item_sources (provider, external_id)` o por el QID de Wikidata dentro de la categoría, **nunca por el nombre**.
- `DescriptionResolver` completa la descripción con una cadena fija de fuentes, todas en español.
- Nunca se llama a una API al servir una página: las importaciones y los refrescos van en jobs de la cola `catalog`, programados cada día. La única excepción es la importación bajo demanda desde `/buscar`, con *timeout* corto y límite por usuario.
- Los refrescos y la purga cumplen los plazos de TMDB (como máximo 6 meses sin actualizar).

## Consecuencias

- Una categoría nueva es un proveedor nuevo más su entrada en `config/catalog.php`; el importador, los jobs y los comandos no cambian.
- El catálogo depende de la disponibilidad y los términos de terceros: cada fuente tiene su límite de peticiones y su atribución obligatoria ([../integraciones/fuentes-externas.md](../integraciones/fuentes-externas.md), [../legal/cumplimiento.md](../legal/cumplimiento.md)).
- Los tests nunca llaman a las APIs reales: usan `Http::fake()` con *fixtures*.
- Detalle del flujo: [../integraciones/pipeline-catalogo.md](../integraciones/pipeline-catalogo.md).
