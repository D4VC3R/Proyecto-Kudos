import React from 'react';
import ItemCard from './ItemCard.jsx';
import { getCardImagePriority } from '../../lib/imagePriority.js';

// Fila de títulos con la nota que les ha puesto otra persona debajo de cada tarjeta. `priority` es para la primera fila de la
// página, para que sus imágenes no esperen. El `relative` de cada tarjeta retiene los textos `sr-only`: sin él, los de las
// tarjetas fuera de la vista ensanchan la página.
const RatedItemsRow = ({ entries, labelledBy, priority = false }) => (
  <ul aria-labelledby={labelledBy} className="flex gap-4 overflow-x-auto snap-x snap-mandatory pb-2">
    {entries.map((entry, i) => (
      <li key={entry.item.id} className="relative w-36 shrink-0 snap-start sm:w-44">
        <div className="flex flex-col gap-2">
          <ItemCard item={entry.item} index={i} imagePriority={getCardImagePriority(i, priority)} />
          <p className="text-small text-ink">Su nota: {entry.rating}<span className="sr-only"> de 100</span></p>
        </div>
      </li>
    ))}
  </ul>
);

export default RatedItemsRow;
