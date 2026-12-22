import React from 'react';
import ItemCard from '../items/ItemCard.jsx';
import { getCardImagePriority } from '../../lib/imagePriority.js';

// Fila de los mejores ítems de un usuario en una categoría, con su nota debajo de cada tarjeta. `priority` marca la
// primera fila del perfil, para que sus imágenes no esperen. El `relative` de cada tarjeta retiene los textos `sr-only`:
// sin él, los de las tarjetas fuera de la vista ensanchan la página.
const PublicTopCategoryRow = ({ group, priority = false }) => {
  if (!group?.items?.length) return null;

  const labelId = `top-${group.category.slug}`;

  return (
    <div className="flex flex-col gap-3">
      <h3 id={labelId} className="font-display text-h3 text-ink">{group.category.name}</h3>
      <ul aria-labelledby={labelId} className="flex gap-4 overflow-x-auto snap-x snap-mandatory pb-2">
        {group.items.map((entry, i) => (
          <li key={entry.item.id} className="relative w-36 shrink-0 snap-start sm:w-44">
            <div className="flex flex-col gap-2">
              <ItemCard item={entry.item} index={i} imagePriority={getCardImagePriority(i, priority)} />
              <p className="text-small text-ink">Su nota: {entry.rating}<span className="sr-only"> de 100</span></p>
            </div>
          </li>
        ))}
      </ul>
    </div>
  );
};

export default PublicTopCategoryRow;
