import { resolveCategoryIcon } from '../../lib/categoryIcons.js';
import { formatCount } from '../../lib/formatters.js';
import Card from '../../components/ui/Card.jsx';
import ProgressBar from '../../components/ui/ProgressBar.jsx';

// Cuántos de los 100 mejores de cada categoría se han valorado. El total baja de 100 si no hay tantos con votos.
const TopProgress = ({ categories }) => (
  <ul className="grid gap-4 md:grid-cols-2">
    {categories.map(({ category, top_100: { rated, total } }) => {
      const CategoryIcon = resolveCategoryIcon(category);

      return (
        <Card as="li" key={category.id} className="flex flex-col gap-2">
          <h3 className="inline-flex items-center gap-2 font-display text-h3 text-ink">
            <CategoryIcon size={16} aria-hidden="true" />
            {category.name}
          </h3>
          <ProgressBar aria-label={`Los mejores de ${category.name}`} value={rated} max={total} />
          <p className="text-small tabular-nums text-ink-muted">Llevas {formatCount(rated)} de {formatCount(total)}</p>
        </Card>
      );
    })}
  </ul>
);

export default TopProgress;
