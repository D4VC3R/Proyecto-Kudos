// Categoría, año y nombre del ítem, en la ficha y en «Descubrir». `className` pone el margen de debajo.
const ItemHeading = ({ item, className = 'mb-1.5' }) => {
  const year = item.attributes?.year ?? item.released_at?.slice(0, 4);

  return (
    <>
      <p className="text-caption font-semibold uppercase tracking-widest text-kicker">
        {item.category?.name}{year ? ` · ${year}` : ''}
      </p>
      <h1 id="item-title" className={`mt-2 font-display text-h1 text-ink ${className}`}>{item.name}</h1>
    </>
  );
};

export default ItemHeading;
