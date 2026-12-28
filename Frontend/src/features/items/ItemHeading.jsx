import { twMerge } from '../../lib/twMerge.js';

// Categoría, año y nombre del ítem, en la ficha, en «Descubrir» y en el onboarding, donde es un `h2`. `className` pone el
// margen de debajo y, si hace falta, otro tamaño.
const ItemHeading = ({ item, as: Title = 'h1', className = 'mb-1.5' }) => {
  const year = item.attributes?.year ?? item.released_at?.slice(0, 4);

  return (
    <>
      <p className="text-caption font-semibold uppercase tracking-widest text-kicker">
        {item.category?.name}{year ? ` · ${year}` : ''}
      </p>
      <Title id="item-title" className={twMerge('mt-2 font-display text-h1 text-ink', className)}>{item.name}</Title>
    </>
  );
};

export default ItemHeading;
