import clsx from 'clsx';
import Chip from '../../components/ui/Chip.jsx';

const TONES = {
  success: 'bg-success',
  warning: 'bg-warning',
  danger: 'bg-danger',
  neutral: 'bg-ink-muted',
};

const STATUS = {
  active: { tone: 'success', label: 'ACTIVO' },
  accepted: { tone: 'success', label: 'ACEPTADA' },
  resolved: { tone: 'success', label: 'RESUELTO' },
  pending: { tone: 'warning', label: 'PENDIENTE' },
  changes_requested: { tone: 'warning', label: 'CAMBIOS SOLICITADOS' },
  rejected: { tone: 'danger', label: 'RECHAZADA' },
  inactive: { tone: 'neutral', label: 'INACTIVO' },
  dismissed: { tone: 'neutral', label: 'DESCARTADO' },
};

// Estado de una fila: el estado se lee en el texto y el punto lo refuerza.
const AdminStatusChip = ({ status, tone, children }) => (
  <Chip className="gap-1.5 font-semibold text-ink">
    <span
      aria-hidden="true"
      className={clsx('h-2 w-2 shrink-0 rounded-full', TONES[tone ?? STATUS[status]?.tone ?? 'neutral'])}
    />
    {children ?? STATUS[status]?.label ?? status}
  </Chip>
);

export default AdminStatusChip;
