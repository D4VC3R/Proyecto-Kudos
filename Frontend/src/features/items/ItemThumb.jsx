import clsx from 'clsx';
import StorageImage from '../../components/ui/StorageImage.jsx';
import ItemPlaceholder from './ItemPlaceholder.jsx';

// Carátula en miniatura de un ítem. Decorativa: el nombre va siempre al lado. `className` pone el tamaño y las esquinas.
const ItemThumb = ({ item, className = 'aspect-poster w-12 rounded-sm' }) => {
  const variants = item?.images?.[0]?.variants;

  return (
    <span className={clsx('block shrink-0 overflow-hidden border border-line bg-surface', className)}>
      <StorageImage
        src={variants?.thumb || variants?.banner}
        alt=""
        width={200}
        height={300}
        className="h-full w-full object-cover"
        fallback={<ItemPlaceholder name={item?.name} category={item?.category} variant="thumb" decorative className="h-full w-full" />}
      />
    </span>
  );
};

export default ItemThumb;
