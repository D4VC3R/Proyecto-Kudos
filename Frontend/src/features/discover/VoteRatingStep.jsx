import { Trash2 } from 'lucide-react';
import Button from '../../components/ui/Button.jsx';
import Kbd from '../../components/ui/Kbd.jsx';
import RatingInput from '../votes/RatingInput.jsx';
import VoteStepHeader from '../votes/VoteStepHeader.jsx';

// Primer paso de la votación: la nota de 0 a 100. `onRemove` solo llega si el ítem ya tenía nota.
const VoteRatingStep = ({ counter, input, onConfirm, onUnknown, onRemove, isPending, autoFocus }) => (
  // Entra sin desplazarse: el dial aparece ya en su sitio con cada título.
  <div className="animate-fade-short">
    <VoteStepHeader counter={counter} autoFocus={autoFocus}>¿Qué te ha parecido?</VoteStepHeader>

    {/* La caja anuncia cada paso, pero la nota ya la lee el dial: sin esto se oiría también el botón en cada cambio. */}
    <div aria-live="off">
      <RatingInput input={input} onConfirm={onConfirm} isPending={isPending} />
      <div className="mt-3 flex gap-2.5">
        <Button onClick={onUnknown} disabled={isPending} variant="secondary" isFullWidth className="px-2">
          No lo conozco
          <Kbd>N</Kbd>
        </Button>
        {onRemove && (
          <Button onClick={onRemove} disabled={isPending} variant="ghost" icon={Trash2} isFullWidth className="px-2 text-danger">
            Quitar nota
          </Button>
        )}
      </div>
    </div>
  </div>
);

export default VoteRatingStep;
