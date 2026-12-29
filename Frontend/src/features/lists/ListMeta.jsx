import { Link } from 'react-router-dom';
import { Heart } from 'lucide-react';
import { resolveCategoryIcon } from '../../lib/categoryIcons.js';
import { FOCUS_RING } from '../../components/ui/styles.js';

// Piezas de la línea de datos de una lista. Menos `ListByline`, que lleva un enlace, también van dentro de un `<a>`.

export const ListItemCount = ({ count }) => (
  <>
    <span className="tabular-nums">{count}</span> {count === 1 ? 'elemento' : 'elementos'}
  </>
);

export const ListLikes = ({ count }) => (
  <span className="inline-flex items-center gap-1">
    <Heart size={14} className="shrink-0" aria-hidden="true" />
    <span className="tabular-nums">{count}</span> me gusta
  </span>
);

// De quién es y cuántos elementos tiene. Sin autor ni ser editorial es de alguien con el perfil privado, y no se dice.
export const ListByline = ({ list, count }) => (
  <>
    {list.author ? (
      <>
        Lista de{' '}
        <Link
          to={`/u/${list.author.username}`}
          className={`relative text-accent underline decoration-1 underline-offset-3 hover:decoration-2 ${FOCUS_RING}`}
        >
          @{list.author.username}
        </Link>
      </>
    ) : (
      list.is_editorial && 'Lista editorial'
    )}
    {(list.author || list.is_editorial) && ' · '}
    <ListItemCount count={count} />
  </>
);

// Categorías de las entradas, sin repetir: iconos a la vista y nombres para los lectores de pantalla.
export const ListCategories = ({ entries = [] }) => {
  const categories = [...new Map(entries.map(({ item }) => [item.category.slug, item.category])).values()];
  if (categories.length === 0) return null;

  return (
    <>
      {categories.map((category) => {
        const Icon = resolveCategoryIcon(category);
        return <Icon key={category.slug} size={16} className="text-cat-icon" aria-hidden="true" />;
      })}
      <span className="sr-only">Incluye: {categories.map(({ name }) => name).join(', ')}</span>
    </>
  );
};
