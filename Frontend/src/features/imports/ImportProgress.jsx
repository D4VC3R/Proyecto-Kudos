import { useId } from 'react';
import Button from '../../components/ui/Button.jsx';
import ProgressBar from '../../components/ui/ProgressBar.jsx';
import ImportHeading from './ImportHeading.jsx';
import { formatCount } from '../../lib/formatters.js';
import { getImportProgress } from './imports.js';

// El servidor busca los títulos o guarda los votos. Solo la búsqueda se puede cancelar.
const ImportProgress = ({ headingRef, voteImport, onCancel }) => {
  const labelId = useId();
  const { done, total } = getImportProgress(voteImport);
  const isMatching = voteImport.status === 'matching';
  // Las listas de TMDB se leen antes de buscar, y el total crece con cada página.
  const isReading = isMatching && voteImport.source === 'tmdb' && done === 0;

  return (
    <section className="flex flex-col gap-4">
      <ImportHeading headingRef={headingRef}>
        <span id={labelId}>{isMatching ? 'Buscando tus títulos' : 'Guardando tus títulos'}</span>
      </ImportHeading>
      <ProgressBar aria-labelledby={labelId} value={done} max={total || 1} />
      <p className="text-body text-ink">{isReading ? 'Leyendo tus listas de TMDB' : `${formatCount(done)} de ${formatCount(total)}`}</p>
      <p className="text-body text-ink-muted">
        Puede tardar unos minutos. Si sales de esta página, sigue sola: vuelve cuando quieras.
      </p>
      {isMatching && <Button variant="ghost" onClick={onCancel} className="self-start">Cancelar importación</Button>}
    </section>
  );
};

export default ImportProgress;
