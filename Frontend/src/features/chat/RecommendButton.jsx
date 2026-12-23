import React, { useState } from 'react';
import clsx from 'clsx';
import { Send } from 'lucide-react';
import { useRecommendItem } from './useConversationMutations.js';
import { sendErrorText } from './chat.js';
import Button from '../../components/ui/Button.jsx';
import Modal from '../../components/ui/Modal.jsx';
import RecommendForm from './RecommendForm.jsx';

// «Recomiéndaselo»: envía la ficha por el chat a una o varias conexiones.
const RecommendButton = ({ item, className }) => {
  const [isOpen, setIsOpen] = useState(false);
  const { mutate: recommend, isPending, error, reset } = useRecommendItem(item.id);

  const handleOpen = () => {
    reset();
    setIsOpen(true);
  };

  return (
    <>
      <Button
        onClick={handleOpen}
        aria-haspopup="dialog"
        variant="secondary"
        icon={Send}
        // Es el texto más largo: a 320 px no cabe con la separación normal.
        className={clsx('gap-1 sm:gap-2', className)}
      >
        Recomiéndaselo
      </Button>
      <Modal
        isOpen={isOpen}
        onClose={() => setIsOpen(false)}
        title={`Recomendar «${item.name}»`}
        isBusy={isPending}
        error={error && sendErrorText(error)}
      >
        <RecommendForm itemId={item.id} onSend={recommend} isSending={isPending} />
      </Modal>
    </>
  );
};

export default RecommendButton;
