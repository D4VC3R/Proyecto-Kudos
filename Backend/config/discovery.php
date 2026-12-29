<?php

/*
 * Descubrimiento: cola de votación, onboarding, similares, recomendaciones y portada. Los parámetros del
 * catálogo (proveedores, calidad, importación) siguen en config/catalog.php.
 */

return [

    // Cola de votación ponderada (NextCategoryItemService::generateNewBatch()).
    // Peso de cada candidato: pop·popularidad normalizada (escala logarítmica, 0–1, respecto a la más alta
    // de los candidatos) + new·recencia (0–1) + qual·quality_score/100 + rand·azar (0–1). Suman 1.
    'queue_weights' => [
        'pop' => 0.45,
        'new' => 0.2,
        'qual' => 0.15,
        'rand' => 0.2,
    ],

    // Candidatos que se puntúan antes de quedarse con los 50 de más peso, en una sola consulta (UNION):
    // los más populares más unos cuantos al azar, para que la cola no se limite al top.
    'queue_candidates' => [
        'popular' => 300,
        'random' => 100,
    ],

    // Recencia: 1 si el lanzamiento es de los últimos full_days días o futuro; baja en línea recta
    // hasta 0 a los zero_years años. Sin released_at vale 0.
    'queue_recency' => [
        'full_days' => 90,
        'zero_years' => 5,
    ],

    // Onboarding (GET /api/onboarding/items): número máximo de ítems del speed-rating, repartidos
    // por turnos entre las categorías elegidas (los más populares de cada una, activos, descubribles y sin voto del usuario).
    'onboarding_items' => 10,

    // "Similares" de la ficha (SimilarItemsService). Puntuación de un candidato de la misma categoría:
    // genre por cada género en común + people si comparte dirección o creación + decade si es de la misma década.
    // Solo cuentan los candidatos con puntuación > 0; desempate por bayes_score y después por popularity.
    'similar' => [
        // Ítems que devuelve GET /api/items/{id}/similar.
        'limit' => 12,
        // Horas que se cachea la lista de similares de cada ítem.
        'cache_hours' => 24,
        // IDs que se guardan en caché por ítem: más que 'limit' para que las recomendaciones puedan
        // descartar los ya votados por el usuario y los que hayan dejado de ser elegibles.
        'cache_size' => 60,
        'weights' => [
            'genre' => 1,
            'people' => 2,
            'decade' => 1,
        ],
    ],

    // Relaciones de la ficha (GET /api/items/{id}/relations, ItemRelationsService).
    'relations' => [
        // Ítems por grupo.
        'limit' => 24,

        // Lo que está mal en Wikidata y catalog:sync-relations no guarda. Un cambio aquí se aplica en su siguiente pasada.
        // Entidades que no relacionan a nadie: las «sagas» que son el catálogo de un estudio, una lista o una franja de televisión.
        'excluded_targets' => [
            'Q26705935', // Las 100 mejores películas del siglo XXI según la BBC
            'Q56070713', // Películas de Walt Disney Animation Studios
            'Q906232', // Renacimiento de Disney
            'Q1247718', // Antología televisiva de Disney
            'Q71532350', // Disney Channel Premiere Films
            'Q2732470', // Películas de Pixar
            'Q26196748', // Películas de DreamWorks Animation
            'Q65071834', // Producciones de Sony Pictures Animation
            'Q65120698', // Películas de Illumination
            'Q104830727', // Películas de Studio Ghibli
            'Q6619965', // Películas basadas en dibujos de Hanna-Barbera
            'Q5433076', // Family Classics
            'Q1138628', // Asadora
            'Q1200935', // Taiga drama
            'Q8011140', // Nichiyō Gekijō
            'Q285491', // noitaminA
        ],
        // Relaciones sueltas: el QID de la ficha que la declara => los QID a los que apunta (una obra, un lugar o una saga).
        // Por ejemplo: 'Q1' => ['Q2', 'Q3'].
        'excluded_pairs' => [],
    ],

    // Personas en la búsqueda de ítems (GET /api/items?search=, PeopleSearchService).
    'people_search' => [
        // Personas por búsqueda: de ellas salen también los títulos.
        'limit' => 3,
        // Primeros del reparto que cuentan como papel principal, además de dirigir o crear.
        'main_cast' => 5,
    ],

    // Filtros del catálogo (GET /api/categories/{slug}/filters, CategoryFiltersService).
    'filters' => [
        // Minutos que se cachean los valores de cada atributo. No se borran al importar ni al moderar: el
        // recuento es orientativo, y el listado filtrado siempre sale de la base de datos.
        'cache_minutes' => 60,
        // Valores por atributo, los que tienen más fichas.
        'max_values' => 50,
        // Valores de un mismo atributo que se pueden pedir a la vez en GET /api/items.
        'max_selected_values' => 20,
        // Plataformas de vídeo que se pueden elegir en el perfil y pedir en GET /api/items.
        'max_watch_providers' => 100,
    ],

    // Portadas de cada categoría (GET /api/categories, CategoryCoversService): sus títulos más populares con imagen.
    'covers' => [
        // Títulos por categoría: los que usa como mucho una composición de "Descubrir".
        'per_category' => 5,
        // Minutos que se cachean los elegidos.
        'cache_minutes' => 60,
    ],

    // "Porque te gustó X", "Porque quieres ver X" y "A tus almas gemelas les encanta…" (GET /api/recommendations,
    // RecommendationService).
    'recommendations' => [
        // Nota mínima (0–100) de una valoración para servir de punto de partida, y de la de una persona afín para contar.
        'min_score' => 80,
        // Con menos valoraciones así no hay filas de valoraciones: salen las de la wishlist y los populares de sus intereses.
        'min_liked' => 3,
        // Máximo de filas de similares (una por valoración alta o ítem de la wishlist, de lo más reciente a lo más antiguo).
        'seeds' => 5,
        // De esas filas, cuántas salen como mucho de los últimos votos want (0 = ninguna).
        'wishlist_seeds' => 2,
        // Personas afines a las que les tiene que gustar un ítem. Bajarlo podría descubrir el voto de alguien.
        'min_people' => 3,
        // Ítems por fila.
        'items_per_group' => 12,
        // Ítems de la fila de populares.
        'popular_limit' => 12,
    ],

    // Portada (GET /api/home, HomeFeedService). La parte anónima (populares, novedades, listas
    // editoriales y mejor valorados) se cachea como IDs; con sesión, "Para ti" sale de las recomendaciones.
    'home' => [
        // Minutos que se cachea la parte anónima. Se borra al editar una lista editorial.
        'cache_minutes' => 10,
        // Ítems de las filas de novedades y mejor valorados (los populares sin sesión usan recommendations.popular_limit).
        'section_limit' => 12,
        // Novedades: released_at entre hoy - past_days y hoy + future_days.
        'new_releases_past_days' => 60,
        'new_releases_future_days' => 30,
        // Listas editoriales públicas que salen en la portada y primeros ítems de cada una.
        'editorial_lists' => 4,
        'items_per_list' => 6,
        // Mejor valorados: votos mínimos.
        'top_rated_min_votes' => 3,
    ],

];
