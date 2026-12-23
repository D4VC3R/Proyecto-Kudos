import React from 'react';
import Button from '../../components/ui/Button.jsx';

// Contenido de un toast que se puede deshacer. react-hot-toast lo pinta dentro de un `role="status"`, que lo anuncia.
const UndoToast = ({ message, onUndo }) => (
  <span className="flex items-center gap-3">
    <span className="line-clamp-2 min-w-0 wrap-anywhere">{message}</span>
    <Button variant="link" onClick={onUndo} className="min-h-8 shrink-0">Deshacer</Button>
  </span>
);

export default UndoToast;
