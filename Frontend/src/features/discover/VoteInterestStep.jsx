import { ArrowLeft, BookmarkPlus, EyeOff } from 'lucide-react';
import Button from '../../components/ui/Button.jsx';
import Kbd from '../../components/ui/Kbd.jsx';
import VoteStepTitle from './VoteStepTitle.jsx';

// Paso 2b de la votación: si no lo conoces, ¿te interesa? (wishlist o "no me interesa").
const VoteInterestStep = ({ onWant, onNotInterested, onBack, isPending, autoFocus = false }) => {
  return (
    <div className="motion-safe:animate-rise motion-reduce:animate-fade-short">
      <VoteStepTitle autoFocus={autoFocus}>¿Te interesa?</VoteStepTitle>

      <div className="grid grid-cols-2 gap-2.5">
        <Button onClick={onWant} disabled={isPending} variant="primary" size="lg" icon={BookmarkPlus}>
          Me interesa
          <Kbd>1</Kbd>
        </Button>
        <Button onClick={onNotInterested} disabled={isPending} variant="secondary" size="lg" icon={EyeOff}>
          No me interesa
          <Kbd>2</Kbd>
        </Button>
      </div>

      <Button onClick={onBack} variant="ghost" icon={ArrowLeft} className="mt-3">
        Volver
        <Kbd>Esc</Kbd>
      </Button>
    </div>
  );
};

export default VoteInterestStep;
