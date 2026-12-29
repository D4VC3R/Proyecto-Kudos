import { Link } from 'react-router-dom';
import Button from '../../components/ui/Button.jsx';
import ImportHeading from './ImportHeading.jsx';
import { formatCount } from '../../lib/formatters.js';
import { ONBOARDING_PATH } from '../onboarding/onboarding.js';
import { getProfileTabPath } from '../profile/profileTabs.js';

const ImportResult = ({ headingRef, voteImport, onStartAgain, isOnboarding }) => {
  const { imported, discarded, not_imported: notImported } = voteImport.counts;
  const isFailed = voteImport.status === 'failed';
  const importedText = imported === 1 ? '1 título importado' : `${formatCount(imported)} títulos importados`;

  return (
    <section className="flex flex-col gap-6">
      <ImportHeading headingRef={headingRef}>
        {isFailed ? 'La importación se ha interrumpido' : importedText}
      </ImportHeading>

      {isFailed && (
        <p className="text-body text-ink">{importedText}. Repite la importación para seguir con el resto.</p>
      )}
      {!isFailed && notImported > 0 && (
        <p className="text-body text-ink-muted">Encontradas que no se han podido importar: {formatCount(notImported)}.</p>
      )}

      {!isFailed && discarded > 0 && (
        <p className="text-body text-ink-muted">Las que has dejado sin marcar: {formatCount(discarded)}.</p>
      )}

      <div className="flex flex-wrap items-center gap-3">
        {isOnboarding && (
          <Button as={Link} to={ONBOARDING_PATH}>Seguir con los primeros pasos</Button>
        )}
        <Button as={Link} to={getProfileTabPath('votes')} variant={isOnboarding ? 'secondary' : 'primary'}>Ver mis votos</Button>
        <Button as={Link} to="/profile/compare" variant="secondary">Compara tus gustos</Button>
        <Button variant="ghost" onClick={onStartAgain}>{isFailed ? 'Repetir la importación' : 'Importar más notas'}</Button>
      </div>
    </section>
  );
};

export default ImportResult;
