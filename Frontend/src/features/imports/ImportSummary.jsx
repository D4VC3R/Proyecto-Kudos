import React, { useId } from 'react';
import Button from '../../components/ui/Button.jsx';
import ImportHeading from './ImportHeading.jsx';
import { formatCount } from '../../lib/formatters.js';
import { IMPORT_SCALES } from './imports.js';

const COUNTS = [
  { id: 'found', label: 'Encontradas' },
  { id: 'doubtful', label: 'Dudosas' },
  { id: 'not_found', label: 'No están' },
  { id: 'already_rated', label: 'Ya las tenías' },
];

// Resultado de la búsqueda, con un solo botón para importar lo encontrado.
const ImportSummary = ({ headingRef, voteImport, onChangeScale, onConfirm, isConfirming, onCancel }) => {
  const scaleId = useId();
  const { counts, scale } = voteImport;
  const newItemsLeftOut = voteImport.new_items - voteImport.max_new_items;

  return (
    <section className="flex flex-col gap-6">
      <ImportHeading headingRef={headingRef}>Esto es lo que hemos encontrado</ImportHeading>

      <dl className="grid grid-cols-2 gap-3 sm:grid-cols-4">
        {COUNTS.map(({ id, label }) => (
          <div key={id} className="flex flex-col-reverse justify-end rounded-md border border-line bg-surface p-4">
            <dt className="text-small text-ink-muted">{label}</dt>
            <dd className="font-display text-h2 text-ink">{formatCount(counts[id])}</dd>
          </div>
        ))}
      </dl>

      {voteImport.can_change_scale && (
        <div className="flex flex-col gap-2">
          <p id={scaleId} className="text-small font-semibold text-ink">¿Sobre cuánto están tus notas?</p>
          <div role="group" aria-labelledby={scaleId} className="flex flex-wrap gap-2">
            {IMPORT_SCALES.filter((option) => option >= voteImport.max_rating).map((option) => (
              <Button key={option} variant="secondary" aria-pressed={option === scale} onClick={() => onChangeScale(option)}>
                Sobre {option}
              </Button>
            ))}
          </div>
        </div>
      )}

      <div className="flex flex-col gap-1 text-small text-ink-muted">
        <p>Lo que ya habías votado en Kudos no cambia.</p>
        {voteImport.source === 'tmdb' && <p>Los títulos que tienes pendientes en TMDB entran en tu wishlist.</p>}
        {counts.found === 0 && counts.doubtful === 0 && <p>No hay nada nuevo que importar.</p>}
        {counts.doubtful > 0 && <p>Las dudosas se quedan fuera si no eliges cuál es.</p>}
        {counts.episodes > 0 && <p>No importamos episodios sueltos: {formatCount(counts.episodes)} en tu archivo.</p>}
        {counts.invalid > 0 && <p>Filas sin título o sin una nota válida: {formatCount(counts.invalid)}.</p>}
        {newItemsLeftOut > 0 && (
          <p>
            Cada importación puede añadir a Kudos {formatCount(voteImport.max_new_items)} títulos nuevos:{' '}
            {formatCount(newItemsLeftOut)} se quedarán fuera. Repite la importación después para seguir con ellos.
          </p>
        )}
      </div>

      <div className="flex flex-wrap gap-3">
        {counts.found > 0 && (
          <Button size="lg" onClick={onConfirm} isLoading={isConfirming}>
            {counts.found === 1 ? 'Importar 1 encontrada' : `Importar ${formatCount(counts.found)} encontradas`}
          </Button>
        )}
        <Button size="lg" variant="ghost" onClick={onCancel} disabled={isConfirming}>Cancelar importación</Button>
      </div>
    </section>
  );
};

export default ImportSummary;
