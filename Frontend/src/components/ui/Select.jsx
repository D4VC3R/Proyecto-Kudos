import clsx from 'clsx';
import Field from './Field.jsx';

// Desplegable. `selectClassName` es del control y, con `placeholder`, se añade la opción vacía (`value=""`).
const Select = ({ options = [], placeholder, selectClassName, ...props }) => (
  <Field as="select" controlClassName={clsx('h-10 pr-8', selectClassName)} {...props}>
    {placeholder !== undefined && <option value="">{placeholder}</option>}
    {options.map((opt) => (
      <option key={opt.value} value={opt.value}>
        {opt.label}
      </option>
    ))}
  </Field>
);

export default Select;
