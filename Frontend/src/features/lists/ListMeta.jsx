import { resolveCategoryIcon } from '../../lib/categoryIcons.js';

// Piezas de la línea de datos de una lista. Son `span` porque también van dentro de un `<a>`.

export const ListItemCount = ({ count }) => (
  <>
    <span className="tabular-nums">{count}</span> {count === 1 ? 'elemento' : 'elementos'}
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
