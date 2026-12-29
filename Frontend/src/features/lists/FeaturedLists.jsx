import PageSection from '../../components/ui/PageSection.jsx';
import { useHome } from '../home/useHomeQueries.js';
import EditorialListCard from './EditorialListCard.jsx';

// Las listas de la portada, para una página que aún no tiene nada que enseñar.
const FeaturedLists = ({ id, title }) => {
  const { data: home } = useHome();
  if (!home?.editorial_lists?.length) return null;

  return (
    <PageSection id={id} title={title}>
      <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        {home.editorial_lists.map((list) => (
          <li key={list.id}><EditorialListCard list={list} /></li>
        ))}
      </ul>
    </PageSection>
  );
};

export default FeaturedLists;
