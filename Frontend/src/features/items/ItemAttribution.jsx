import { hasText } from '../../lib/text.js';
import { FOCUS_RING } from '../../components/ui/styles.js';

const linkClassName = `rounded-sm font-semibold text-ink underline decoration-line-strong underline-offset-2 transition-colors hover:text-accent ${FOCUS_RING}`;

// Enlace externo de una fuente; si la API no da URL, solo el nombre.
export const SourceLink = ({ href, children }) => (
  hasText(href) ? (
    <a href={href} target="_blank" rel="noopener noreferrer" className={linkClassName}>
      {children}
    </a>
  ) : (
    <span className="font-semibold text-ink">{children}</span>
  )
);

// Línea de atribución de la ficha y de la página de una persona, que en lugar de descripción tiene biografía:
// "Datos: TMDB · Descripción: Wikipedia, licencia CC BY-SA 4.0" (legal/cumplimiento §1).
const ItemAttribution = ({ attribution }) => {
  const { data_source: dataSource, biography_source: biographySource } = attribution;
  const textSource = attribution.description_source ?? biographySource;

  return (
    <p className="text-xs font-medium leading-relaxed text-ink-muted">
      {dataSource && (
        <span>
          Datos: <SourceLink href={dataSource.url}>{dataSource.name}</SourceLink>
        </span>
      )}
      {dataSource && textSource && <span aria-hidden="true"> · </span>}
      {textSource && (
        <span>
          {biographySource ? 'Biografía' : 'Descripción'}: <SourceLink href={textSource.url}>{textSource.name}</SourceLink>
          {hasText(textSource.license) && (
            <>
              , licencia <SourceLink href={textSource.license_url}>{textSource.license}</SourceLink>
            </>
          )}
        </span>
      )}
    </p>
  );
};

export default ItemAttribution;
