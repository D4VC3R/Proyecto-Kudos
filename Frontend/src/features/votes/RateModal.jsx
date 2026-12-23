import React, { useEffect } from 'react';
import { Trash2 } from 'lucide-react';
import Button from '../../components/ui/Button.jsx';
import Modal from '../../components/ui/Modal.jsx';
import RatingInput from './RatingInput.jsx';
import VoteStepTitle from '../discover/VoteStepTitle.jsx';
import { useRatingInput } from './useRatingInput.js';

// Aparte del modal porque se monta cada vez que se abre: la nota elegida y sin confirmar no pasa de una vez a otra.
const RateContent = ({ savedRating, onRate, isBusy }) => {
  const input = useRatingInput(savedRating);
  const { dialRef } = input;

  useEffect(() => {
    dialRef.current.focus({ preventScroll: true });
  }, [dialRef]);

  return (
    <>
      <VoteStepTitle>¿Qué te ha parecido?</VoteStepTitle>
      <RatingInput input={input} onConfirm={() => onRate(input.rating)} isPending={isBusy} />
    </>
  );
};

// Modal para valorar un ítem o cambiar su nota. `onRemove` solo llega donde también se puede quitar.
const RateModal = ({ isOpen, onClose, itemName, savedRating = null, onRate, onRemove, isBusy, error }) => (
  <Modal
    isOpen={isOpen}
    onClose={onClose}
    title={itemName}
    isBusy={isBusy}
    error={error}
    footer={onRemove && (
      <Button onClick={onRemove} disabled={isBusy} variant="ghost" icon={Trash2} className="text-danger">
        Quitar nota
      </Button>
    )}
  >
    <RateContent savedRating={savedRating} onRate={onRate} isBusy={isBusy} />
  </Modal>
);

export default RateModal;
