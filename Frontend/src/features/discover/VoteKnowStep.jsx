import { Check, X } from 'lucide-react';
import Button from '../../components/ui/Button.jsx';
import Kbd from '../../components/ui/Kbd.jsx';
import VoteStepTitle from './VoteStepTitle.jsx';

// Paso 1 de la votación: "¿Lo conoces?". Sí lleva a valorar; No, a preguntar por el interés.
const VoteKnowStep = ({ onYes, onNo, isPending, autoFocus = false }) => {
  return (
    <div className="motion-safe:animate-rise motion-reduce:animate-fade-short">
      <VoteStepTitle autoFocus={autoFocus}>¿Lo conoces?</VoteStepTitle>

      <div className="grid grid-cols-2 gap-2.5">
        <Button onClick={onNo} disabled={isPending} variant="secondary" size="lg" icon={X}>
          No
          <Kbd>N</Kbd>
        </Button>
        <Button onClick={onYes} disabled={isPending} variant="primary" size="lg" icon={Check}>
          Sí
          <Kbd>S</Kbd>
        </Button>
      </div>

      <p className="mt-3 text-caption text-ink-muted sm:hidden">Desliza la tarjeta: a la derecha, Sí; a la izquierda, No</p>
      <p className="mt-3 hidden text-caption text-ink-muted sm:block">Atajos: S = Sí, N = No</p>
    </div>
  );
};

export default VoteKnowStep;
