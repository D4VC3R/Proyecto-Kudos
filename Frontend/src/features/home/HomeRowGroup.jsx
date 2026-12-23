import React from 'react';
import HomeItemRow from '../items/ItemRow.jsx';
import RowArrows from '../items/RowArrows.jsx';
import { useScrollRow } from '../../hooks/useScrollRow.js';

// Una fila de "Para ti" con su título («Porque te gustó X», «Populares»…) y sus flechas.
// `because` es el nombre del ítem de origen, si lo tiene.
const HomeRowGroup = ({ id, title, because, items, priority = false }) => {
  // `ref` no puede ir en el spread de las flechas: React lo trataría como el ref del componente.
  const { ref, ...arrows } = useScrollRow(items?.length ?? 0);
  if (!items?.length) return null;

  return (
    <div className="flex flex-col gap-3">
      <div className="flex items-center justify-between gap-3">
        <h3 id={`${id}-title`} className="text-h3 text-ink">
          {title}
          {because && <> <span className="font-display text-lg">{because}</span></>}
        </h3>
        <RowArrows controls={`${id}-row`} {...arrows} />
      </div>
      <HomeItemRow id={`${id}-row`} labelledBy={`${id}-title`} rowRef={ref} items={items} priority={priority} />
    </div>
  );
};

export default HomeRowGroup;
