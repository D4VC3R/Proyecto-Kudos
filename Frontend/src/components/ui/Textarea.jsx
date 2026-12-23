import clsx from 'clsx';
import Field from './Field.jsx';

// Área de texto, con las mismas props que Input.
const Textarea = ({ rows = 4, inputClassName, ...props }) => (
  <Field as="textarea" rows={rows} iconClassName="top-3" controlClassName={clsx('py-3 resize-y', inputClassName)} {...props} />
);

export default Textarea;
