import Button from '../../components/ui/Button.jsx';
import Kbd from '../../components/ui/Kbd.jsx';
import RatingDial from './RatingDial.jsx';

// El dial con su botón de confirmar. `input` es lo que devuelve `useRatingInput`.
const RatingInput = ({ input, onConfirm, isPending = false }) => {
  const { rating, dialRef, change, handleKey } = input;

  return (
    <div onKeyDown={(event) => handleKey(event, onConfirm)} className="mx-auto max-w-sm">
      <RatingDial ref={dialRef} rating={rating} onChange={change} disabled={isPending} />
      <Button onClick={onConfirm} disabled={isPending || rating === null} size="lg" isFullWidth className="mt-4 tabular-nums">
        {rating === null ? 'Confirmar' : `Confirmar ${rating}`}
        <Kbd>Intro</Kbd>
      </Button>
    </div>
  );
};

export default RatingInput;
