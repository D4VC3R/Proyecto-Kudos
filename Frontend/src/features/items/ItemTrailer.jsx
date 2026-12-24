import { useId, useState } from 'react';
import { Play } from 'lucide-react';
import Button from '../../components/ui/Button.jsx';
import Modal from '../../components/ui/Modal.jsx';
import { getTrailerLanguage } from './trailer.js';

// Hasta pulsar el botón no se pide nada a YouTube, tampoco la miniatura: es lo que promete la política de privacidad.
const ItemTrailer = ({ trailer, itemName }) => {
  const [isOpen, setIsOpen] = useState(false);
  const noticeId = useId();
  const language = getTrailerLanguage(trailer);
  const title = `Tráiler de ${itemName}`;

  return (
    <div className="mt-4 flex flex-wrap items-center gap-x-3 gap-y-2">
      <Button variant="secondary" icon={Play} onClick={() => setIsOpen(true)} aria-haspopup="dialog" aria-describedby={noticeId}>
        Ver tráiler
      </Button>
      <p id={noticeId} className="text-small text-ink-muted">
        El vídeo está en YouTube{language && `, en ${language}`}.
      </p>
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
