import { Info } from 'lucide-react';
import AttributeChips from './AttributeChips.jsx';
import CircleRatings from './CircleRatings.jsx';
import ItemActionBar from './ItemActionBar.jsx';
import ItemClimate from './ItemClimate.jsx';
import ItemFacts from './ItemFacts.jsx';
import ItemHeading from './ItemHeading.jsx';
import ItemLandmarks from './ItemLandmarks.jsx';
import ItemPlaceMap from './ItemPlaceMap.jsx';
import ItemTrailer from './ItemTrailer.jsx';
import ScoreStamp from './ScoreStamp.jsx';
import VoteDistribution from './VoteDistribution.jsx';
import WatchProviders from './WatchProviders.jsx';
import SectionHead from '../../components/ui/SectionHead.jsx';
import UserLink from '../../components/ui/UserLink.jsx';
import CommentBox from '../comments/CommentBox.jsx';
import CastSection from '../people/CastSection.jsx';
import { hasText } from '../../lib/text.js';
import { getAttributeEntries } from './attributes.js';
import { getPlaceCoordinates, getPlaceMapZoom } from './places.js';
import { formatScore, formatVotes } from '../../lib/formatters.js';

const PILL = 'inline-flex items-center gap-2 rounded-full border border-line px-3 py-1 text-small text-ink';

const ItemDetailColumn = ({ item }) => {
  // Los ítems sin descripción (p. ej. importados) no muestran la sección "Acerca de".
  const description = hasText(item.description) ? item.description.trim() : null;
  // Mapa solo con coordenadas válidas (destinos); el resto de categorías no las tienen.
  const coordinates = getPlaceCoordinates(item.attributes);
  const score = formatScore(item.rating_avg);

  const schema = item.category?.attribute_schema;
  // Lo que ya sale como chips (los atributos de la tarjeta) no se repite en la cuadrícula de datos.
  const chipKeys = new Set(getAttributeEntries(schema, item.attributes, { cardOnly: true }).map((entry) => entry.key));
  const facts = getAttributeEntries(schema, item.attributes).filter((entry) => !chipKeys.has(entry.key));
  const cast = item.people?.filter((person) => person.role === 'cast') ?? [];
  const hasOriginalTitle = hasText(item.original_title) && item.original_title.trim() !== item.name?.trim();

  return (
    <article aria-labelledby="item-title" className="min-w-0">
      <ItemHeading item={item} />
      {hasOriginalTitle && (
        <p className="text-small text-ink-muted">
          Título original: <i className="font-display not-italic">{item.original_title.trim()}</i>
        </p>
      )}

      <AttributeChips schema={schema} attributes={item.attributes} category={item.category} />
      <ItemFacts entries={facts} people={item.people} places={item.production_places} />

      <div className="my-6 flex items-center gap-6">
        <div className="relative shrink-0">
          <ScoreStamp score={score} size="lg" />
          {/* Sin votos no hay reparto, ni el hueco que ocupa, ni nada que enseñar. */}
          {score !== null && <CircleRatings itemId={item.id} />}
        </div>
        <div className="min-w-0 flex-1">
          <div className="flex items-baseline justify-between gap-3 text-small">
            <p className="font-semibold">Nota de la comunidad</p>
            <p className="tabular-nums text-ink-muted">{formatVotes(item.vote_count)}</p>
          </div>
          <VoteDistribution distribution={item.rating_distribution} />
        </div>
      </div>

      {item.creator && (
        <span className={PILL}>
          <Info size={16} aria-hidden="true" />
          <span>
            Aportado por{' '}
            <strong><UserLink username={item.creator.username} underlined>{item.creator.name}</UserLink></strong>
          </span>
        </span>
      )}

      <ItemActionBar item={item} className="mt-6" />
      {item.trailer && <ItemTrailer trailer={item.trailer} itemName={item.name} />}
      {item.watch_providers && <WatchProviders providers={item.watch_providers} />}

      {description && (
        <section aria-labelledby="item-about" className="mt-10 flex flex-col gap-4">
          <SectionHead id="item-about" title="Acerca de" />
          <p className="max-w-prose whitespace-pre-line text-body leading-relaxed text-ink">{description}</p>
        </section>
      )}

      {cast.length > 0 && (
        <div className="mt-10">
          <CastSection cast={cast} />
        </div>
      )}

      {item.landmarks?.length > 0 && (
        <div className="mt-10">
          <ItemLandmarks item={item} />
        </div>
      )}

      {coordinates && (
        <ItemPlaceMap
          name={item.name}
          coordinates={coordinates}
          zoom={getPlaceMapZoom(item.attributes)}
          className="mt-10"
        />
      )}

      {item.climate && <ItemClimate item={item} className="mt-10" />}

      <CommentBox itemId={item.id} userVote={item.user_vote} className="mt-10" />
    </article>
  );
};

export default ItemDetailColumn;
