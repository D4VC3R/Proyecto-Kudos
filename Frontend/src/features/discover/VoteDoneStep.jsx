import { Check } from 'lucide-react';
import KudosBadge from '../../components/ui/KudosBadge.jsx';
import VoteStepHeader from '../votes/VoteStepHeader.jsx';

// Panel que sustituye a la pregunta cuando el voto ya se ha guardado, hasta que llega el siguiente ítem.
const VoteDoneStep = ({ counter, kudosAwarded, autoFocus }) => (
  <div className="motion-safe:animate-rise motion-reduce:animate-fade-short">
    <VoteStepHeader counter={counter} autoFocus={autoFocus}>¡Hecho!</VoteStepHeader>

    {/* El alto del dial con sus botones, como en `VoteInterestStep`. */}
    <div className="flex min-h-92 flex-col items-center justify-center gap-4">
      <span className="grid h-20 w-20 place-items-center rounded-full border-2 border-success text-success">
        <Check size={40} aria-hidden="true" className="motion-safe:animate-draw" />
      </span>
      <p className="flex items-center gap-1.5 text-small text-ink-muted">
        {kudosAwarded > 0 ? (
          <>Tu voto suma <KudosBadge value={`+${kudosAwarded}`} /></>
        ) : (
          'Tu respuesta se ha guardado.'
        )}
      </p>
    </div>
  </div>
);

export default VoteDoneStep;
