import VoteStepTitle from './VoteStepTitle.jsx';

// Cabecera de la columna de la nota en `VoteCard`: por dónde va la votación (`counter`) y la pregunta.
const VoteStepHeader = ({ counter, autoFocus, children }) => (
  // En el móvil van en la misma línea, más pequeños para que quepa «10 de 10» a 320 px: si saltara, el dial bajaría. Lo
  // que no quepa ahí («Quedan 11») pasa encima de la pregunta, como en escritorio.
  <div className="flex flex-wrap-reverse items-baseline justify-between md:block">
    <p aria-live="polite" className="order-last text-caption font-semibold uppercase tracking-wide text-kicker md:mb-2 md:tracking-widest">
      {counter}
    </p>
    <VoteStepTitle autoFocus={autoFocus} className="max-md:text-xl">{children}</VoteStepTitle>
  </div>
);

export default VoteStepHeader;
