// Fila de acciones de la ficha, compartida con su esqueleto para que los dos midan lo mismo: en móvil, «Valorar» a todo el
// ancho y las otras dos debajo, en dos columnas; desde `sm`, una sola fila.
export const ITEM_ACTIONS_ROW = 'grid grid-cols-2 gap-2 sm:flex sm:flex-wrap';

// En las dos columnas del móvil más estrecho, los textos no caben en una línea con el relleno normal del botón.
export const ITEM_ACTION = 'px-2 sm:px-4';

// Las cuatro acciones, cuando se puede recomendar: dos por fila en móvil y las cuatro en una desde `sm`, también a 1024 px,
// donde la columna es más estrecha. Así ocupan las mismas filas que las tres del esqueleto.
export const ITEM_ACTION_COMPACT = 'px-2 xl:px-4';

export const ITEM_ACTION_MAIN = 'col-span-2';
