import React, { useEffect, useRef } from 'react';
import { ArrowLeft, Trash2 } from 'lucide-react';
import clsx from 'clsx';
import Button from '../../components/ui/Button.jsx';
import RatingInput from '../votes/RatingInput.jsx';
import VoteStepTitle from './VoteStepTitle.jsx';
import { KBD } from '../votes/voteStyles.js';

// Paso 2a de la votación: la nota de 0 a 100. `onRemove` solo llega si el ítem ya tenía nota.
const VoteRatingStep = ({ input, onConfirm, onBack, onRemove, isPending, autoFocus = false }) => {
  const ref = useRef(null);

  // En el móvil el póster ocupa casi toda la pantalla: la caja entera se trae a la vista para no tener que desplazarse
  // con el dial ya en la mano.
  useEffect(() => {
    ref.current.closest('[data-vote-question]').scrollIntoView({ block: 'nearest' });
  }, []);

  return (
    <div ref={ref} className="motion-safe:animate-rise motion-reduce:animate-fade-short">
      <VoteStepTitle autoFocus={autoFocus}>¿Qué te ha parecido?</VoteStepTitle>

      {/* La caja anuncia cada paso, pero la nota ya la lee el dial: sin esto se oiría también el botón en cada cambio. */}
      <div aria-live="off">
        <RatingInput input={input} onConfirm={onConfirm} isPending={isPending} />
      </div>

      <div className="mt-3 flex flex-wrap items-center justify-between gap-2">
        <Button onClick={onBack} variant="ghost" icon={ArrowLeft}>
          Volver
          <kbd className={clsx(KBD, 'hidden sm:inline-block')}>Esc</kbd>
        </Button>
        {onRemove && (
          <Button onClick={onRemove} disabled={isPending} variant="ghost" icon={Trash2} className="text-danger">
            Quitar nota
          </Button>
        )}
      </div>

      <p className="mt-3 hidden text-caption text-ink-muted sm:block">
        Atajos: escribe la nota con los números, ajústala con las flechas y confírmala con Intro
      </p>
    </div>
  );
};

export default VoteRatingStep;
