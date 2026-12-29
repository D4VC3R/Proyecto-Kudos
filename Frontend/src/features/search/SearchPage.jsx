import { Search, SearchX, Telescope } from 'lucide-react';
// Componentes
import PageHeader from '../../components/ui/PageHeader.jsx';
import FeedbackState from '../../components/ui/FeedbackState.jsx';
import ItemGrid, { ITEM_GRID_CLASSES } from '../items/ItemGrid.jsx';
import PeopleResults from '../people/PeopleResults.jsx';
import Skeleton from '../../components/ui/Skeleton.jsx';
import CatalogImportPanel from './CatalogImportPanel.jsx';
// Hooks
import { useSearchPage } from './useSearchPage.js';

const SearchPage = () => {
  const { state, actions, refs } = useSearchPage();

  return (
    <div className="flex flex-col gap-8 animate-fade-in">
      <PageHeader
        title={state.term ? 'Resultados para' : 'Buscar'}
        highlight={state.term ? `«${state.term}»` : undefined}
      />

      {!state.term ? (
        <FeedbackState
          icon={Search}
          titleAs="h2"
          title="¿Qué estás buscando?"
          description="Escribe al menos 2 caracteres en el buscador."
        />
      ) : state.isLoading ? (
        <div className={ITEM_GRID_CLASSES}>
          {[0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11].map((card) => (
            <Skeleton key={card} className="w-full aspect-poster rounded-md border border-line" />
          ))}
        </div>
      ) : state.isError ? (
        <FeedbackState
          icon={Telescope}
          titleAs="h2"
          title="Problemas de conexión"
          description="No se han podido cargar los resultados. Inténtalo más tarde."
          iconColorClass="bg-danger text-canvas"
        />
      ) : state.items.length === 0 ? (
        <FeedbackState
          icon={SearchX}
          titleAs="h2"
          title="Sin resultados"
          description={`No hemos encontrado nada para «${state.term}».`}
        />
      ) : (
        <>
          {state.people.length > 0 && <PeopleResults people={state.people} />}
          <ItemGrid items={state.items} priority />
        </>
      )}

      {state.catalog.isVisible && <CatalogImportPanel catalog={state.catalog} term={state.term} actions={actions} />}

      {state.isFetchingNextPage && (
        <div className="py-4">
          <FeedbackState icon={Telescope} isLoading titleAs="h2" title="Cargando más resultados..." />
        </div>
      )}
      <div ref={refs.observerRef} className="h-4 w-full" />
    </div>
  );
};

export default SearchPage;
