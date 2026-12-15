import React from 'react';
import { Link } from 'react-router-dom';
import clsx from 'clsx';
import { FOCUS_RING } from '../layout/headerStyles.js';

// Nombre de un usuario: enlaza a su perfil si la API manda `username` (solo con perfil público); si no, es texto.
// `underlined` es para un nombre dentro de una frase, donde el enlace tiene que distinguirse sin pasar el ratón.
const UserLink = ({ username, underlined = false, className, children }) => {
  if (!username) return <span className={className}>{children}</span>;

  return (
    <Link
      to={`/u/${username}`}
      className={clsx('rounded-sm underline-offset-3', underlined ? 'underline' : 'hover:underline', FOCUS_RING, className)}
    >
      {children}
    </Link>
  );
};

export default UserLink;
