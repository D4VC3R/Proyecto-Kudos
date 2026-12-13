import React from 'react';
import clsx from 'clsx';
import ItemCard from './ItemCard.jsx';
import { getCardImagePriority } from '../../lib/imagePriority.js';

// Rejilla de tarjetas de Explorar y de los resultados de búsqueda: mismas columnas y huecos en las dos páginas.
export const ITEM_GRID_CLASSES = 'grid grid-cols-2 gap-x-3 gap-y-6 sm:grid-cols-3 md:grid-cols-4 md:gap-x-4 md:gap-y-8 lg:grid-cols-6';

// Las dos primeras filas de la rejilla más ancha (6 columnas) son lo que cabe en la primera pantalla: no se difieren.
const DEFER_FROM = 12;

// `priority` marca la rejilla que se ve al abrir la página, para que su primera fila cargue antes.
const ItemGrid = ({ items, className, priority = false, ...props }) => (
  <ul className={clsx(ITEM_GRID_CLASSES, className)} {...props}>
    {items.map((item, index) => (
      <li key={item.id} className={clsx('min-w-0', index >= DEFER_FROM && 'defer-card')}>
        <ItemCard item={item} index={index} imagePriority={getCardImagePriority(index, priority)} />
      </li>
    ))}
  </ul>
);

export default ItemGrid;
