import React from 'react';
import StorageImage from '../../components/ui/StorageImage.jsx';
import ItemPlaceholder from './ItemPlaceholder.jsx';

// Carátula en miniatura de un ítem. Decorativa: el nombre va siempre al lado.
const ItemThumb = ({ item }) => {
  const variants = item.images?.[0]?.variants;

  return (
    <span className="block w-12 shrink-0 overflow-hidden rounded-sm border border-line bg-surface aspect-poster">
      <StorageImage
        src={variants?.thumb || variants?.banner}
        alt=""
        width={200}
        height={300}
        className="h-full w-full object-cover"
        fallback={
          <ItemPlaceholder
            name={item.name}
            categorySlug={item.category?.slug}
            categoryIcon={item.category?.icon}
            variant="thumb"
            decorative
            className="h-full w-full"
          />
        }
      />
    </span>
  );
};

export default ItemThumb;
