import Select from './Select.jsx';

// Filtro de un listado. `defaultOption` es la opción sin filtrar y, sin `label`, también su nombre accesible.
const SelectFilter = ({ defaultOption, label = defaultOption, ...props }) => (
  <Select hideLabel label={label} placeholder={defaultOption} selectClassName="w-auto max-w-full text-ellipsis" {...props} />
);

export default SelectFilter;
