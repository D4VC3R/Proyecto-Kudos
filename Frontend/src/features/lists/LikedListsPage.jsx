import { Heart } from 'lucide-react';
// Componentes
import FeedbackState from '../../components/ui/FeedbackState.jsx';
import LoadError from '../../components/ui/LoadError.jsx';
import PageHeader from '../../components/ui/PageHeader.jsx';
import Pagination from '../../components/ui/Pagination.jsx';
import FeaturedLists from './FeaturedLists.jsx';
import LikedListCard from './LikedListCard.jsx';
// Hooks
import { useLikedListsPage } from './useLikedListsPage.js';

const LikedListsPage = () => {
  const { state, actions, refs } = useLikedListsPage();

  const renderContent = () => {
    if (state.isError) return <LoadError title="No se han podido cargar las listas que te gustan" />;
    if (state.isLoading) return <FeedbackState isLoading description="Cargando..." />;
    if (state.lists.length === 0) {
      return (
        <div className="flex flex-col gap-8">
          <FeedbackState
            icon={Heart}
            title="Todavía no te gusta ninguna lista"
            titleAs="h2"
            description="Pulsa «Me gusta» en la página de una lista y la tendrás siempre a mano aquí."
            isBoxed
          />
          <FeaturedLists id="liked-featured-lists" title="Empieza por las listas destacadas" />
        </div>
      );
    }

    return (
      <>
        <ul className="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
          {state.lists.map((list) => (
            <li key={list.id} className="min-w-0">
              <LikedListCard list={list} onUnliked={actions.handleUnliked} />
            </li>
          ))}
        </ul>
        <Pagination meta={state.meta} onPageChange={actions.handlePageChange} />
      </>
    );
  };

  return (
    <>
      <PageHeader title="Listas que me gustan" subtitle="Las que has marcado con «Me gusta», primero las últimas." />

      <div ref={refs.contentRef} tabIndex={-1} className="focus:outline-hidden">
        {renderContent()}
      </div>
    </>
  );
};

export default LikedListsPage;
