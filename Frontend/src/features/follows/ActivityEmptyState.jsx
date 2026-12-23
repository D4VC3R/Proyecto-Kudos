import React from 'react';
import { Link } from 'react-router-dom';
import { Rss, UserCircle } from 'lucide-react';
import EditorialListCard from '../lists/EditorialListCard.jsx';
import Card from '../../components/ui/Card.jsx';
import FeedbackState from '../../components/ui/FeedbackState.jsx';
import SectionHead from '../../components/ui/SectionHead.jsx';
import StorageImage from '../../components/ui/StorageImage.jsx';
import { useFollowSuggestions } from './useFollowQueries.js';
import { useHome } from '../home/useHomeQueries.js';

const GRID = 'grid gap-4 sm:grid-cols-2 lg:grid-cols-3';

const SuggestedProfiles = ({ people }) => (
  <section aria-labelledby="activity-suggestions" className="flex flex-col gap-4">
    <SectionHead id="activity-suggestions" title="Perfiles con gustos parecidos a los tuyos" />
    <ul className={GRID}>
      {people.map((person) => (
        <li key={person.id}>
          <Card as={Link} to={`/u/${person.username}`} variant="interactive" className="flex items-center gap-3">
            <span className="h-10 w-10 shrink-0 overflow-hidden rounded-full bg-line text-ink-muted">
              <StorageImage src={person.avatar} alt="" className="h-full w-full" fallbackIcon={UserCircle} />
            </span>
            <span className="min-w-0 wrap-break-word font-semibold text-ink">{person.name}</span>
          </Card>
        </li>
      ))}
    </ul>
  </section>
);

const EditorialLists = () => {
  const { data: home } = useHome();
  if (!home?.editorial_lists?.length) return null;

  return (
    <section aria-labelledby="activity-lists" className="flex flex-col gap-4">
      <SectionHead id="activity-lists" title="Mientras tanto, echa un vistazo a estas listas" />
      <ul className={GRID}>
        {home.editorial_lists.map((list) => (
          <li key={list.id}><EditorialListCard list={list} /></li>
        ))}
      </ul>
    </section>
  );
};

// Sin actividad: propone perfiles afines o, si no hay, las listas de la portada.
const ActivityEmptyState = () => {
  const { data: people, isPending } = useFollowSuggestions();

  return (
    <div className="flex flex-col gap-8">
      <FeedbackState
        icon={Rss}
        title="Aún no hay nada que ver"
        titleAs="h2"
        description="Sigue a alguien desde su perfil público y aquí verás sus valoraciones, reseñas y listas nuevas."
        customLayoutClass="rounded-md border border-line bg-surface p-8 sm:p-12"
      />
      {people?.length > 0 && <SuggestedProfiles people={people} />}
      {!isPending && !people?.length && <EditorialLists />}
    </div>
  );
};

export default ActivityEmptyState;
