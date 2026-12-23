<?php

/*
 * Afinidad entre dos personas (AffinityService). La fórmula y un ejemplo, en docs/adr/0009-afinidad.md.
 */

return [

    // Nota (0–100) que no dice nada del gusto: por encima gusta y por debajo no.
    'center' => 60,

    // Títulos valorados por los dos que hacen falta para dar un porcentaje, también en cada categoría.
    'min_common' => 5,

    // Reducción cuando comparten pocos: la similitud se multiplica por n / (n + shrinkage).
    'shrinkage' => 5,

    // Títulos que los dos tienen en la wishlist: puntos que suma cada uno al total y máximo que suman entre todos.
    'wishlist' => [
        'points' => 1,
        'max_points' => 5,
    ],

    // Coincidencias: los dos con min_rating o más.
    'matches' => [
        'min_rating' => 80,
        'limit' => 10,
    ],

    // Desacuerdos: min_difference o más puntos entre las dos notas.
    'disagreements' => [
        'min_difference' => 40,
        'limit' => 5,
    ],

    // Personas afines que se guardan de cada usuario (user_affinities): solo por encima de above, y las limit primeras.
    'stored' => [
        'above' => 50,
        'limit' => 100,
    ],

    // «Almas gemelas»: personas por página y coincidencias que se enseñan de cada una.
    'soulmates' => [
        'per_page' => 12,
        'matches' => 3,
    ],

    // Conexiones: personas por página, «Conectar» al día por usuario y días que quien rompe no sale en «Almas gemelas» de
    // la otra persona.
    'connections' => [
        'per_page' => 24,
        'per_day' => 30,
        'hidden_days_after_break' => 90,
    ],

    // «Qué vemos juntos»: máximo de coincidencias de las dos wishlist. Con menos de fill_to se completa hasta ahí con
    // similares a todas ellas y a los seeds títulos mejor valorados que gustan a las dos personas.
    'watch_together' => [
        'limit' => 60,
        'fill_to' => 12,
        'seeds' => 6,
    ],

    // «Qué opinan los tuyos»: personas afines que tienen que haber valorado el título para dar su nota media, y múltiplo al
    // que se redondea. Con menos personas o más precisión, comparar la media de antes y de después de bloquear a una dice
    // su nota. /privacidad cuenta el mínimo: no se cambia sin cambiar antes ese texto.
    'circle' => [
        'min_people' => 5,
        'round_to' => 5,
    ],

];
