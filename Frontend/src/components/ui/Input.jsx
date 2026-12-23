import clsx from 'clsx';
import Field from './Field.jsx';

// Campo de texto. `inputClassName` es del control; el resto de props, en `Field`.
const Input = ({ type = 'text', inputClassName, ...props }) => (
  <Field as="input" type={type} controlClassName={clsx('h-10', inputClassName)} {...props} />
);

export default Input;
