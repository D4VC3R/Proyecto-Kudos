<?php

/*
 * ADN cultural: el resumen de los gustos de una persona según sus notas (CulturalDnaService).
 */

return [

    // Títulos valorados que hacen falta para tener ADN, y los de una categoría para tener el de esa categoría.
    'min_titles' => 10,
    'category_min_titles' => 5,

    // El ADN se renueva al votar. Este límite es para lo que cambia sin que vote su dueño, como la media de la comunidad.
    'cache_minutes' => 60,

    // Favoritos (géneros, personas, plataformas, países…), década preferida y géneros que menos gustan. La nota media de
    // cada grupo se acerca a affinity.center cuantos menos títulos tiene: centro + (media - centro) * n / (n + shrinkage).
    'favorites' => [
        'min_titles' => 2,
        'shrinkage' => 5,
        'limit' => 5,
    ],

    // Votos que necesita un título para que su media cuente como la opinión de la comunidad.
    'community_min_votes' => 5,

    // Comparación con la comunidad: títulos con esa media que hacen falta, y puntos de diferencia hasta los que las
    // dos medias se consideran parecidas.
    'comparison' => [
        'min_titles' => 5,
        'similar_margin' => 3,
    ],

    // Popular o minoritario. Un título es minoritario si está en la parte menos popular de su categoría (niche_quantile);
    // el veredicto sale del porcentaje de minoritarios entre los títulos con popularidad conocida.
    'popularity' => [
        'niche_quantile' => 0.5,
        'min_titles' => 5,
        'niche_from' => 35,
        'mainstream_to' => 15,
    ],

    // Joya oculta: nota a partir de la que un título minoritario puede serlo.
    'hidden_gem_min_rating' => 80,

    // Rasgos de los arquetipos: años a partir de los que un título es un clásico, años hasta los que es reciente y
    // porcentaje de los títulos que tiene que juntar una categoría para contar en la variedad.
    'classic_years' => 25,
    'recent_years' => 2,
    'variety_min_percentage' => 20,

    // Arquetipos: toca el primero que cumple todos los mínimos de `when`, de lo más distintivo a lo más común. El último
    // no pide nada, para que siempre toque uno. Los rasgos los calcula CulturalDnaService::traits():
    // - niche y mainstream: porcentaje de títulos minoritarios y del resto.
    // - stricter y more_generous: puntos por debajo o por encima de la nota media de la comunidad.
    // - independent: distancia media a la nota de la comunidad, título a título.
    // - classic y recent: porcentaje de títulos clásicos y recientes.
    // - variety: número de categorías con peso.
    // - el slug de una categoría: su porcentaje de los títulos.
    'archetypes' => [
        ['key' => 'explorer', 'name' => 'Radar de rarezas', 'phrase' => 'Encuentras joyas donde casi nadie está mirando.', 'when' => ['niche' => 35]],
        ['key' => 'demanding', 'name' => 'Paladar exigente', 'phrase' => 'Una nota alta tuya hay que ganársela, y por eso vale tanto.', 'when' => ['stricter' => 10]],
        ['key' => 'enthusiast', 'name' => 'Entusiasmo contagioso', 'phrase' => 'Le ves el lado bueno a casi todo, y se nota en tus notas.', 'when' => ['more_generous' => 10]],
        ['key' => 'independent', 'name' => 'Criterio propio', 'phrase' => 'Tus notas van por libre: lo que opine la mayoría no te hace cambiar de idea.', 'when' => ['independent' => 20]],
        ['key' => 'classic', 'name' => 'Espíritu clásico', 'phrase' => 'Sabes que lo bueno no caduca y vuelves a los títulos de siempre.', 'when' => ['classic' => 50]],
        ['key' => 'up_to_date', 'name' => 'Siempre al día', 'phrase' => 'Si acaba de salir, seguramente ya tienes una opinión.', 'when' => ['recent' => 50]],
        ['key' => 'versatile', 'name' => 'Curiosidad sin límites', 'phrase' => 'Saltas de un mundo a otro y en todos encuentras algo que te gusta.', 'when' => ['variety' => 3]],
        ['key' => 'film', 'name' => 'Mirada de cine', 'phrase' => 'Lo tuyo es apagar la luz y dejarte llevar por una buena película.', 'when' => ['peliculas' => 60]],
        ['key' => 'series', 'name' => 'Un capítulo más', 'phrase' => 'Te gustan las historias largas y los personajes que se quedan contigo.', 'when' => ['series' => 60]],
        ['key' => 'games', 'name' => 'Mando en mano', 'phrase' => 'Prefieres vivir la historia a que te la cuenten.', 'when' => ['videojuegos' => 60]],
        ['key' => 'travel', 'name' => 'Maleta lista', 'phrase' => 'Tu próximo recuerdo favorito está en un sitio que aún no conoces.', 'when' => ['destinos' => 60]],
        ['key' => 'popular', 'name' => 'Pulso popular', 'phrase' => 'Conectas con lo que emociona a todo el mundo.', 'when' => ['mainstream' => 85]],
        ['key' => 'balanced', 'name' => 'Gusto equilibrado', 'phrase' => 'Un poco de todo y sin extremos: sabes disfrutar de cada cosa en su momento.', 'when' => []],
    ],

];
