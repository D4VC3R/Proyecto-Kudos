import { useState } from 'react';
import { Play } from 'lucide-react';
import Button from '../../components/ui/Button.jsx';
import Modal from '../../components/ui/Modal.jsx';

// Hasta pulsar el botón no se pide nada a YouTube, tampoco la miniatura: es lo que promete la política de privacidad.
const ItemTrailer = ({ trailer, itemName }) => {
  const [isOpen, setIsOpen] = useState(false);
  const title = `Tráiler de ${itemName}`;

  return (
    <div className="mt-4">
      <Button variant="secondary" icon={Play} onClick={() => setIsOpen(true)} aria-haspopup="dialog">
        Ver tráiler
      </Button>
      <Modal isOpen={isOpen} onClose={() => setIsOpen(false)} title={title} isWide>
        <iframe
          src={`https://www.youtube-nocookie.com/embed/${trailer.youtube_id}`}
          title={title}
          allowFullScreen
          className="aspect-video max-h-viewer w-full rounded-md bg-line"
        />
      </Modal>
    </div>
  );
};

export default ItemTrailer;
