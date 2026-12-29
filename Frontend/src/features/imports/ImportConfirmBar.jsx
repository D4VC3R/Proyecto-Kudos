import Button from '../../components/ui/Button.jsx';
import { formatTitles } from '../../lib/text.js';

// Fija abajo para confirmar desde cualquier punto de la lista. `data-bottom-bar` le reserva sitio (styles/base.css).
const ImportConfirmBar = ({ counts, onConfirm, isConfirming, onCancel }) => (
  <div
    data-bottom-bar
    className="sticky bottom-bar z-30 flex items-center justify-between gap-3 rounded-md border border-line-strong bg-surface px-3 py-2.5 shadow-raised"
  >
    {counts.found + counts.discarded > 0 && (
      <Button className="flex-1 sm:flex-none" onClick={onConfirm} isLoading={isConfirming} disabled={counts.found === 0}>
        Importar {formatTitles(counts.found)}
      </Button>
    )}
    <Button variant="ghost" onClick={onCancel} disabled={isConfirming}>Cancelar</Button>
  </div>
);

export default ImportConfirmBar;
