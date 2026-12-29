import { ArrowLeft, BookmarkPlus, EyeOff } from 'lucide-react';
import Button from '../../components/ui/Button.jsx';
import Kbd from '../../components/ui/Kbd.jsx';
import VoteStepHeader from '../votes/VoteStepHeader.jsx';

// Si no lo conoces, ¿te interesa? (wishlist o "no me interesa").
const VoteInterestStep = ({ counter, onWant, onNotInterested, onBack, isPending, autoFocus }) => (
  <div className="motion-safe:animate-rise motion-reduce:animate-fade-short">
    <VoteStepHeader counter={counter} autoFocus={autoFocus}>¿Te interesa?</VoteStepHeader>

    {/* El alto del dial con sus botones: así lo de debajo no se mueve al cambiar de paso. */}
    <div className="flex min-h-92 flex-col gap-3">
      <Button onClick={onWant} disabled={isPending} variant="primary" size="lg" icon={BookmarkPlus}>
        Me interesa
        <Kbd>1</Kbd>
      </Button>
      <Button onClick={onNotInterested} disabled={isPending} variant="secondary" size="lg" icon={EyeOff}>
        No me interesa
        <Kbd>2</Kbd>
      </Button>
      <Button onClick={onBack} variant="ghost" icon={ArrowLeft}>
        Volver
        <Kbd>Esc</Kbd>
      </Button>
    </div>
  </div>
);

export default VoteInterestStep;
