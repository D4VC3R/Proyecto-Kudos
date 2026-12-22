<?php

/*
 * ADN cultural: el resumen de los gustos de una persona según sus notas (CulturalDnaService).
 */

return [

    // Títulos valorados que hacen falta para tener ADN.
    'min_titles' => 10,

    // El ADN se renueva al votar. Este límite es para lo que cambia sin que vote su dueño, como la media de la comunidad.
    'cache_minutes' => 60,

    // Géneros favoritos y década preferida. La nota media de cada grupo se acerca a affinity.center cuantos menos
    // títulos tiene: centro + (media - centro) * n / (n + shrinkage).
    'favorites' => [
        'min_titles' => 2,
        'shrinkage' => 5,
        'genres_limit' => 5,
    ],

    // Votos que necesita un título para que su media cuente como la opinión de la comunidad.
    'community_min_votes' => 5,

    // Comparación con la comunidad: títulos con esa media que hacen falta, y puntos de diferencia hasta los que las
    // dos medias se consideran parecidas.
    'comparison' => [
        'min_titles' => 5,
        'similar_margin' => 3,
    ],

];
