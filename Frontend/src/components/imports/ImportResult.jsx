import React from 'react';
import { Link } from 'react-router-dom';
import Button from '../ui/Button.jsx';
import ImportHeading from './ImportHeading.jsx';
import { formatCount } from '../../lib/formatters.js';
import { ONBOARDING_PATH } from '../../lib/onboarding.js';
import { getProfileTabPath } from '../../lib/profileTabs.js';

const ImportResult = ({ headingRef, voteImport, onStartAgain, isOnboarding, onboardingLinkState }) => {
  const { imported, not_imported: notImported } = voteImport.counts;
  const isFailed = voteImport.status === 'failed';
  const importedText = imported === 1 ? '1 valoración importada' : `${formatCount(imported)} valoraciones importadas`;

  return (
    <section className="flex flex-col gap-6">
      <ImportHeading headingRef={headingRef}>
        {isFailed ? 'La importación se ha interrumpido' : importedText}
      </ImportHeading>

      {isFailed && (
        <p className="text-body text-ink">{importedText}. Vuelve a subir el archivo para seguir con el resto.</p>
      )}
      {!isFailed && notImported > 0 && (
        <p className="text-body text-ink-muted">Encontradas que no se han podido importar: {formatCount(notImported)}.</p>
      )}

      <div className="flex flex-wrap items-center gap-3">
        {isOnboarding && (
          <Button as={Link} to={ONBOARDING_PATH} state={onboardingLinkState}>Seguir con mis intereses</Button>
        )}
        <Button as={Link} to={getProfileTabPath('votes')} variant={isOnboarding ? 'secondary' : 'primary'}>Ver mis votos</Button>
        <Button as={Link} to={getProfileTabPath('compare')} variant="secondary">Compara tus gustos</Button>
        <Button variant="ghost" onClick={onStartAgain}>{isFailed ? 'Volver a subir el archivo' : 'Importar otro archivo'}</Button>
      </div>
    </section>
  );
};

export default ImportResult;
