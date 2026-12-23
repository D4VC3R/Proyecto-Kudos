import { Filter } from 'lucide-react';
import SelectFilter from '../../components/ui/SelectFilter.jsx';

/** Desplegable de `useCategoryFilter`, que da `filter`. */
const CategoryFilter = ({ filter }) => (
  <SelectFilter
    ref={filter.selectRef}
    className="min-w-0"
    label="Categoría"
    icon={Filter}
    value={filter.category?.slug ?? ''}
    onChange={(event) => filter.change(event.target.value)}
    options={filter.options}
    defaultOption="Todas las categorías"
  />
);

export default CategoryFilter;
