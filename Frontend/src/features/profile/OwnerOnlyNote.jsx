import { Lock } from 'lucide-react';

/** Aviso de que algo del perfil no lo ve nadie más. */
const OwnerOnlyNote = ({ children }) => (
  <p className="flex items-center gap-2 text-small text-ink-muted">
    <Lock size={16} aria-hidden="true" className="shrink-0" />
    {children}
  </p>
);

export default OwnerOnlyNote;
