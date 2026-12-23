import React from 'react';
import RatedItemsRow from '../items/RatedItemsRow.jsx';

// Fila de los mejores ítems de un usuario en una categoría. `priority` marca la primera fila del perfil.
const PublicTopCategoryRow = ({ group, priority = false }) => {
  if (!group?.items?.length) return null;

  const labelId = `top-${group.category.slug}`;

  return (
    <div className="flex flex-col gap-3">
      <h3 id={labelId} className="font-display text-h3 text-ink">{group.category.name}</h3>
      <RatedItemsRow entries={group.items} labelledBy={labelId} priority={priority} />
    </div>
  );
};

export default PublicTopCategoryRow;
