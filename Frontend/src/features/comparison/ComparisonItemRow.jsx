import React from 'react';
import { Link } from 'react-router-dom';
import clsx from 'clsx';
import { resolveCategoryIcon } from '../../lib/formatters.js';
import { buildItemUrl } from '../../lib/search.js';
import Card from '../../components/ui/Card.jsx';
import StorageImage from '../../components/ui/StorageImage.jsx';
import ItemPlaceholder from '../items/ItemPlaceholder.jsx';
import { FOCUS_RING } from '../../components/layout/headerStyles.js';

// Un título de la comparación. A la derecha (debajo, en móvil) van las dos notas o el botón de valorar.
const ComparisonItemRow = ({ item, titleAs: Title = 'h3', children }) => {
  const CategoryIcon = resolveCategoryIcon(item.category);

  return (
    <Card as="li" className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div className="flex min-w-0 items-center gap-4">
        <span className="block w-12 shrink-0 overflow-hidden rounded-sm border border-line bg-surface aspect-poster">
          <StorageImage
            src={item.images?.[0]?.variants?.thumb}
            alt=""
            width={200}
            height={300}
            className="h-full w-full object-cover"
            fallback={
              <ItemPlaceholder
                name={item.name}
                categorySlug={item.category.slug}
                categoryIcon={item.category.icon}
                variant="thumb"
                decorative
                className="h-full w-full"
              />
            }
          />
        </span>
        <div className="min-w-0">
          <Title className="line-clamp-2 font-display text-h3 text-ink">
            <Link to={buildItemUrl(item)} className={clsx('rounded-sm underline-offset-3 hover:underline', FOCUS_RING)}>
              {item.name}
            </Link>
          </Title>
          <p className="mt-1 inline-flex items-center gap-1 text-small text-ink-muted">
            <CategoryIcon size={14} aria-hidden="true" />
            {item.category.name}
          </p>
        </div>
      </div>
      {children}
    </Card>
  );
};

export default ComparisonItemRow;
