import React from 'react';
import clsx from 'clsx';
import Button from '../../components/ui/Button.jsx';
import RatingDial from './RatingDial.jsx';
import { KBD } from './voteStyles.js';

// El dial con su botón de confirmar. `input` es lo que devuelve `useRatingInput`.
const RatingInput = ({ input, onConfirm, isPending = false }) => {
  const { rating, dialRef, change, handleKey } = input;

  return (
    <div onKeyDown={(event) => handleKey(event, onConfirm)} className="mx-auto max-w-sm">
      <RatingDial ref={dialRef} rating={rating} onChange={change} disabled={isPending} />
      <Button onClick={onConfirm} disabled={isPending || rating === null} size="lg" isFullWidth className="mt-4 tabular-nums">
        {rating === null ? 'Confirmar' : `Confirmar ${rating}`}
        <kbd className={clsx(KBD, 'hidden sm:inline-block')}>Intro</kbd>
      </Button>
    </div>
  );
};

export default RatingInput;
