import React, { useEffect, useRef } from 'react';
import { Link } from 'react-router-dom';
import { Dices } from 'lucide-react';
import Modal from '../../components/ui/Modal.jsx';
import Button from '../../components/ui/Button.jsx';
import StorageImage from '../../components/ui/StorageImage.jsx';
import ItemPlaceholder from '../items/ItemPlaceholder.jsx';
import { resolveCategoryIcon } from '../../lib/formatters.js';
import { buildItemUrl } from '../../lib/search.js';

const PickPoster = ({ item }) => {
  const variants = item.images?.[0]?.variants;

  return (
    <div className="aspect-poster w-48 max-w-full overflow-hidden rounded-md border border-line bg-surface">
      <StorageImage
        src={variants?.thumb || variants?.banner}
        alt=""
        width={400}
        height={600}
        loading="eager"
        className="h-full w-full object-cover"
        fallback={
          <ItemPlaceholder
            name={item.name}
            categorySlug={item.category?.slug}
            categoryIcon={item.category?.icon}
            decorative
            className="h-full w-full"
          />
        }
      />
    </div>
  );
};

// «Otra» usa `aria-disabled`: con `disabled` perdería el foco del teclado en cada propuesta.
const PickActions = ({ item, hasAnother, isPicking, onAnother }) => {
  const itemLinkRef = useRef(null);

  // El foco va a la acción principal al abrirse (React no aplica `autoFocus` a un enlace) y cuando «Otra», que lo
  // tenía, desaparece porque ya no queda nada más.
  useEffect(() => itemLinkRef.current?.focus(), [hasAnother]);

  return (
    <>
      {hasAnother && (
        <Button variant="secondary" icon={Dices} onClick={onAnother} aria-disabled={isPicking}>Otra</Button>
      )}
      <Button as={Link} ref={itemLinkRef} to={buildItemUrl(item)}>Ver ficha</Button>
    </>
  );
};

// Propuesta de «Elige por mí» o de «Elige por los dos». La primera la lee el lector de pantalla como descripción del
// diálogo; las siguientes, la región `aria-live`, que por eso no se vuelve a montar: solo cambia lo de dentro.
const WishlistPickModal = ({ title, item, hasAnother, isPicking, error, onAnother, onClose }) => {
  const CategoryIcon = resolveCategoryIcon(item?.category);

  return (
    <Modal
      isOpen={!!item}
      onClose={onClose}
      title={title}
      describeContent
      error={error}
      footer={item && <PickActions item={item} hasAnother={hasAnother} isPicking={isPicking} onAnother={onAnother} />}
    >
      {item && (
        <div aria-live="polite" aria-atomic="true">
          <div key={item.id} data-wishlist-pick className="flex flex-col items-center gap-4 text-center motion-safe:animate-rise">
            <PickPoster item={item} />
            <div>
              <h2 className="font-display text-h2 text-ink">{item.name}</h2>
              <p className="mt-1 inline-flex items-center gap-1 text-small text-ink-muted">
                <CategoryIcon size={14} aria-hidden="true" />
                {item.category?.name}
              </p>
            </div>
          </div>
        </div>
      )}
    </Modal>
  );
};

export default WishlistPickModal;
