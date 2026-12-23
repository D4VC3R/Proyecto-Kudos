import { AlertCircle, CheckCircle, Clock, XCircle } from 'lucide-react';

export const PROPOSAL_STATUS = {
  pending: { icon: Clock, label: 'Pendiente' },
  accepted: { icon: CheckCircle, label: 'Aceptada' },
  rejected: { icon: XCircle, label: 'Rechazada' },
  changes_requested: { icon: AlertCircle, label: 'Cambios solicitados' },
};
