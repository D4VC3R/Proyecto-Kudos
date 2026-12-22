import React from 'react';

// Título de cada fase: recibe el foco al cambiar de una a otra.
const ImportHeading = ({ headingRef, children }) => (
  <h2 ref={headingRef} tabIndex={-1} className="font-display text-h2 text-ink focus:outline-hidden">{children}</h2>
);

export default ImportHeading;
