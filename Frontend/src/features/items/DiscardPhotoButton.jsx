import { ImageOff } from 'lucide-react';
import Button from '../../components/ui/Button.jsx';
import { selectIsAdmin, useSessionStore } from '../../store/useSessionStore.js';
import { useAdminDiscardPhoto } from '../admin/useAdminMutations.js';
import { getCommonsImageCredit } from './attribution.js';

// Descarta una foto de Commons de la ficha (la portada o una de la galería). Solo lo ve un admin y no pide confirmación:
// su sitio lo ocupa otra foto.
const DiscardPhotoButton = ({ itemId, photo, onDiscard }) => {
  const isAdmin = useSessionStore(selectIsAdmin);
  const { mutate, isPending } = useAdminDiscardPhoto();
  if (!isAdmin || !getCommonsImageCredit(photo)) return null;

  return (
    <Button
      variant="link"
      icon={ImageOff}
      // Sin `isLoading`: desactivarlo le quitaría el foco, y el visor dejaría de responder a las flechas.
      onClick={() => !isPending && mutate({ itemId, sourceUrl: photo.source_url }, { onSuccess: onDiscard })}
      className="min-h-11 text-small"
    >
      Descartar foto
    </Button>
  );
};

export default DiscardPhotoButton;
