import React from 'react';
import clsx from 'clsx';
import Skeleton from './Skeleton.jsx';
import { ITEM_ACTIONS_ROW } from '../../items/itemActionStyles.js';

// Columna de la ficha mientras llega el ítem completo: el nombre y la categoría ya vienen de la tarjeta, y el resto
// guarda el sitio de la nota, las acciones y la descripción para que la página no salte al llegar.
const ItemDetailColumnSkeleton = ({ item }) => {
  const year = item.attributes?.year ?? item.released_at?.slice(0, 4);

  return (
    <article aria-labelledby="item-title" aria-busy="true" className="min-w-0">
      <p className="text-caption font-semibold uppercase tracking-widest text-kicker">
        {item.category?.name}{year ? ` · ${year}` : ''}
      </p>
      <h1 id="item-title" className="mb-1.5 mt-2 font-display text-h1 text-ink">{item.name}</h1>

      <div className="mt-3 flex flex-wrap gap-2">
        <Skeleton className="h-7 w-20 rounded-full" />
        <Skeleton className="h-7 w-24 rounded-full" />
      </div>

      <div className="my-6 flex items-center gap-6">
        <Skeleton className="h-28 w-28 shrink-0 rounded-full" />
        <div className="flex min-w-0 flex-1 flex-col gap-2">
          <Skeleton className="h-4 w-full" />
          <Skeleton className="h-3 w-full" />
          <Skeleton className="h-3 w-4/5" />
          <Skeleton className="h-3 w-3/5" />
        </div>
      </div>

      <div className={clsx('mt-6', ITEM_ACTIONS_ROW)}>
        <Skeleton className="h-11 rounded-sm sm:w-28" />
        <Skeleton className="h-11 rounded-sm sm:w-32" />
        <Skeleton className="h-11 rounded-sm sm:w-44" />
        <Skeleton className="h-11 rounded-sm sm:w-40" />
      </div>

      <div className="mt-10 flex flex-col gap-3">
        <Skeleton className="h-6 w-32" />
        <Skeleton className="h-4 w-full" />
        <Skeleton className="h-4 w-11/12" />
        <Skeleton className="h-4 w-4/5" />
      </div>
    </article>
  );
};

export default ItemDetailColumnSkeleton;
