import { SourceLink } from './ItemAttribution.jsx';

// Pie de la foto: "Foto: {autor}, {licencia}, vía Wikimedia Commons" (legal/cumplimiento §1); sin autor
// (dominio público) queda "Foto: {licencia}, vía Wikimedia Commons".
// La licencia enlaza a su texto (si se conoce) y "Wikimedia Commons" a la página del archivo, que tiene todos los datos.
const ItemImageCredit = ({ credit }) => (
  <p className="max-w-2xl wrap-break-word text-xs font-medium leading-relaxed text-ink-muted">
    Foto:{' '}
    {credit.author && (
      <>
        <span className="font-semibold text-ink">{credit.author}</span>,{' '}
      </>
    )}
    <SourceLink href={credit.licenseUrl}>{credit.license}</SourceLink>, vía{' '}
    <SourceLink href={credit.sourceUrl}>Wikimedia Commons</SourceLink>
  </p>
);

export default ItemImageCredit;
