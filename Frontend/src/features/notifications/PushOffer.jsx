import { useId } from 'react';
import Button from '../../components/ui/Button.jsx';

// Oferta de activar los avisos dentro de una página. `offer` es lo que devuelve `usePushOffer`.
const PushOffer = ({ title, offer }) => {
  const titleId = useId();

  return (
    <section aria-labelledby={titleId} className="flex flex-col gap-3">
      <h2 id={titleId} className="font-semibold text-ink">{title}</h2>
      <p className="max-w-prose text-small text-ink-muted">
        Recibirás en este dispositivo los avisos de mensajes, conexiones nuevas y estrenos de tu wishlist, aunque Kudos
        esté cerrado. En «Ajustes» eliges cuáles.
      </p>
      <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
        <Button variant="secondary" onClick={offer.activate} isLoading={offer.isActivating}>Activar avisos</Button>
        <Button variant="link" onClick={offer.dismiss} isLoading={offer.isDismissing}>No volver a mostrar</Button>
      </div>
    </section>
  );
};

export default PushOffer;
