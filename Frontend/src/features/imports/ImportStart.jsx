import React from 'react';
import { Link } from 'react-router-dom';
import { Download, ExternalLink } from 'lucide-react';
import Button from '../../components/ui/Button.jsx';
import ImportFileField from './ImportFileField.jsx';
import ImportHeading from './ImportHeading.jsx';
import { formatCount, formatDate } from '../../lib/formatters.js';
import { getProfileTabPath } from '../profile/profileTabs.js';
import { IMPORT_SERVICES, IMPORT_TEMPLATE_PATH } from './imports.js';

// Primer paso: de dónde vienen las notas, cómo sacarlas de allí y el archivo o la conexión con la cuenta.
const ImportStart = ({
  headingRef, lastFinished, serviceId, onSelectService, onSelectFile, isUploading, onConnect, isConnecting, error,
}) => {
  const service = IMPORT_SERVICES.find(({ id }) => id === serviceId);

  return (
    <section className="flex flex-col gap-6">
      <ImportHeading headingRef={headingRef}>¿Dónde tienes tus notas?</ImportHeading>

      {lastFinished && (
        <p className="text-small text-ink-muted">
          Tu última importación, del {formatDate(lastFinished.finished_at)}, {lastFinished.status === 'failed' && 'se interrumpió y '}
          guardó {lastFinished.counts.imported === 1 ? '1 título' : `${formatCount(lastFinished.counts.imported)} títulos`}.{' '}
          <Button as={Link} to={getProfileTabPath('votes')} variant="link">Ver mis votos</Button>
        </p>
      )}

      <div role="group" aria-label="Servicios" className="grid grid-cols-2 gap-3 sm:grid-cols-4">
        {IMPORT_SERVICES.map(({ id, name }) => (
          <Button key={id} variant="secondary" size="lg" aria-pressed={id === serviceId} onClick={() => onSelectService(id)}>
            {name}
          </Button>
        ))}
      </div>

      {service && (
        <div className="flex flex-col gap-4">
          {service.intro && <p className="text-body text-ink">{service.intro}</p>}
          <ol className="flex list-decimal flex-col gap-2 pl-5 text-body text-ink">
            {service.steps.map((step) => <li key={step}>{step}</li>)}
          </ol>
          {service.link && (
            <Button as="a" href={service.link.href} target="_blank" rel="noopener noreferrer" variant="secondary" icon={ExternalLink} className="self-start">
              {service.link.text}
              <span className="sr-only"> (se abre en otra pestaña)</span>
            </Button>
          )}
          {service.hasTemplate && (
            <Button as="a" href={IMPORT_TEMPLATE_PATH} download variant="secondary" icon={Download} className="self-start">
              Descargar la plantilla
            </Button>
          )}
          {service.canConnect ? (
            <div>
              <Button size="lg" onClick={onConnect} isLoading={isConnecting}>Conectar con TMDB</Button>
              {error && <p role="alert" className="mt-2 text-small font-semibold text-danger">{error}</p>}
            </div>
          ) : (
            <ImportFileField onSelect={onSelectFile} isUploading={isUploading} error={error} />
          )}
          <p className="text-small text-ink-muted">
            {!service.canConnect && 'Leemos el archivo para copiar tus notas y no lo guardamos. '}
            Antes de importar nada verás un resumen.
          </p>
        </div>
      )}
    </section>
  );
};

export default ImportStart;
