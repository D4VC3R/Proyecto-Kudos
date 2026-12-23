import React from 'react';
import { Loader2 } from 'lucide-react';
import Button from '../../components/ui/Button.jsx';
import Card from '../../components/ui/Card.jsx';
import FeedbackState from '../../components/ui/FeedbackState.jsx';
import ItemPlaceholder from '../items/ItemPlaceholder.jsx';
import SectionHead from '../../components/ui/SectionHead.jsx';
import StorageImage from '../../components/ui/StorageImage.jsx';
import { useCategories } from '../categories/useCategoryQueries.js';

const CandidateButton = ({ candidate, categoryName, isChosen, onClick }) => (
  <Button variant="secondary" aria-pressed={isChosen} onClick={onClick} className="w-full justify-start gap-3 p-2 text-left">
    <span className="block aspect-poster w-12 shrink-0 overflow-hidden rounded-sm border border-line">
      <StorageImage
        src={candidate.thumb}
        alt=""
        width={200}
        height={300}
        className="h-full w-full"
        fallback={<ItemPlaceholder name={candidate.name} categorySlug={candidate.category} variant="thumb" decorative className="h-full w-full" />}
      />
    </span>
    <span className="flex min-w-0 flex-col gap-1">
      <span className="break-words">{candidate.name}</span>
      <span className="font-normal text-ink-muted">{[candidate.year, categoryName].filter(Boolean).join(' · ')}</span>
    </span>
  </Button>
);

// Títulos con varias candidatas. Revisarlos es opcional.
const ImportDoubtfulList = ({ rows, scale, onChoose, isLoading, isError, hasMore, onLoadMore, isFetchingMore }) => {
  const { data: categories = [] } = useCategories();
  const categoryNames = Object.fromEntries(categories.map(({ slug, name }) => [slug, name]));

  return (
    <section aria-labelledby="import-doubtful" className="flex flex-col gap-4">
      <SectionHead id="import-doubtful" title="Revisa las dudosas" />
      <p className="text-body text-ink-muted">Es opcional: elige cuál es cada una y se sumará a las encontradas.</p>

      {isLoading && <FeedbackState icon={Loader2} isLoading description="Cargando las dudosas..." />}
      {isError && <p role="alert" className="text-body text-danger">No hemos podido cargar las dudosas. Inténtalo más tarde.</p>}

      <ul className="flex flex-col gap-4">
        {rows.map((row) => (
          <Card as="li" key={row.row} className="flex flex-col gap-3">
            <div>
              <h3 id={`import-row-${row.row}`} className="break-words text-body font-semibold text-ink">
                {row.title}{row.year && ` (${row.year})`}
              </h3>
              <p className="text-small text-ink-muted">Tu nota: {row.rating.toLocaleString('es-ES')} sobre {scale}</p>
            </div>
            <div role="group" aria-labelledby={`import-row-${row.row}`} className="grid gap-2 sm:grid-cols-2">
              {row.candidates.map((candidate, index) => (
                <CandidateButton
                  key={index}
                  candidate={candidate}
                  categoryName={categoryNames[candidate.category]}
                  isChosen={row.choice === index}
                  onClick={() => onChoose(row.row, index)}
                />
              ))}
              <Button variant="secondary" aria-pressed={row.choice === null} onClick={() => onChoose(row.row, null)}>
                Ninguna de estas
              </Button>
            </div>
          </Card>
        ))}
      </ul>

      {hasMore && (
        <Button variant="secondary" onClick={onLoadMore} isLoading={isFetchingMore} className="self-center">Ver más dudosas</Button>
      )}
    </section>
  );
};

export default ImportDoubtfulList;
