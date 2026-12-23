import React from 'react';
import StorageImage from '../../components/ui/StorageImage.jsx';
import ItemPlaceholder from '../items/ItemPlaceholder.jsx';

// Pósters del collage de la tarjeta.
const COLLAGE_SIZE = 4;

const FRAME = 'block aspect-poster overflow-hidden rounded border border-line bg-surface';

// Collage con los primeros pósters de una lista. Sin ítems pinta los huecos vacíos para que la tarjeta no cambie de alto.
// Todo son `span` para que pueda ir dentro de un `<a>`.
const ListCollage = ({ items }) => {
  if (items.length === 0) {
    return (
      <span className="grid grid-cols-4 gap-1.5" aria-hidden="true">
        {Array.from({ length: COLLAGE_SIZE }, (_, index) => (
          <span key={index} className={FRAME} />
        ))}
      </span>
    );
  }

  return (
    <span className="grid grid-cols-4 gap-1.5">
      {items.slice(0, COLLAGE_SIZE).map((item) => (
        <span key={item.id} className={FRAME}>
          <StorageImage
            src={item.images?.[0]?.variants?.thumb}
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
      ))}
    </span>
  );
};

export default ListCollage;
