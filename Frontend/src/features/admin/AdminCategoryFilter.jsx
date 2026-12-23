import { LayoutGrid } from 'lucide-react';
import Select from '../../components/ui/Select.jsx';
import { useCategories } from '../categories/useCategoryQueries.js';

const AdminCategoryFilter = (props) => {
  const { data: categories = [] } = useCategories();

  return (
    <Select
      label="Categoría"
      icon={LayoutGrid}
      placeholder="Todas"
      selectClassName="w-auto"
      options={categories.map(({ id, name }) => ({ value: id, label: name }))}
      {...props}
    />
  );
};

export default AdminCategoryFilter;
