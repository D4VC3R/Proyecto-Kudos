import { Compass, Telescope, Flame, Search } from 'lucide-react';
// Componentes
import PageHeader from '../../components/ui/PageHeader.jsx';
import BackButton from "../../components/ui/BackButton.jsx";
import Button from '../../components/ui/Button.jsx';
import Input from '../../components/ui/Input.jsx';
import SelectFilter from '../../components/ui/SelectFilter.jsx';
import FeedbackState from '../../components/ui/FeedbackState.jsx';
import ExploreFilters from './ExploreFilters.jsx';
import ItemGrid from '../items/ItemGrid.jsx';
import ErrorPage from '../../components/ui/ErrorPage.jsx';
// Hooks
import { useExplorePage } from './useExplorePage.js';

const ExplorePage = () => {
  const { state, actions, refs } = useExplorePage();

  // El 404 sustituye a la carga, que ocupa toda la ventana: reserva lo mismo para que el pie no suba.
  if (state.showNotFound) return <div className="min-h-loading"><ErrorPage /></div>;

  return (
    <>
      <BackButton />
      <div className="flex flex-col gap-8">
        <PageHeader title="Explorar" highlight={state.displayCategoryName}>
          <SelectFilter
            label="Ordenar por"
            icon={Flame}
            value={state.sortValue}
            onChange={actions.handleSortChange}
            defaultOption="Mejor valorados"
            options={[
              { value: 'recent|desc', label: 'Más recientes' },
              { value: 'recent|asc', label: 'Más antiguos' },
              { value: 'vote_avg|asc', label: 'Peor valorados' }
            ]}
          />
          <Input
            type="search"
            icon={Search}
            label="Buscar ítem"
            hideLabel
            placeholder="Buscar ítem..."
            value={state.searchInput}
            onChange={actions.handleSearchChange}
            className="w-full sm:w-60"
          />
        </PageHeader>

        <ExploreFilters
          ref={refs.filtersRef}
          filters={state.filters}
          platforms={state.platforms}
          isLoading={state.isLoadingFilters}
          hasActiveFilters={state.hasActiveFilters}
          onChange={actions.handleFilterChange}
          onPlatformsChange={actions.handlePlatformsChange}
          onClear={actions.handleClearFilters}
        />

        {/* Toda la ventana en cualquier estado: si lo que llega es más bajo, el pie no entra en la primera pantalla. */}
        <div className="min-h-loading">
          {state.isLoading ? (
            <FeedbackState icon={Telescope} isLoading titleAs="h2" title={`Explorando ${state.displayCategoryName}...`} />
          ) : state.isError ? (
            <FeedbackState
              icon={Compass}
              titleAs="h2"
              title="Problemas de conexión"
              description="No se han podido cargar los resultados. Inténtalo más tarde."
              iconColorClass="bg-danger text-canvas"
            />
          ) : state.flattenedItems.length === 0 && state.hasActiveFilters ? (
            <FeedbackState
              icon={Telescope}
              titleAs="h2"
              title="No hay resultados con estos filtros"
              description="Prueba con otra combinación o quítalos para ver todo."
            >
              <Button variant="secondary" onClick={actions.handleClearFilters}>Quitar filtros</Button>
            </FeedbackState>
          ) : state.flattenedItems.length === 0 ? (
            <FeedbackState
              icon={Telescope}
              titleAs="h2"
              title="Buscas cosas muy raras, ¿no?"
              description="No hemos encontrado nada con esta búsqueda."
            />
          ) : (
            <ItemGrid data-explore-grid items={state.flattenedItems} priority />
          )}
        </div>

        {state.isFetchingNextPage && (
          <FeedbackState icon={Telescope} isLoading titleAs="h2" title="Cargando más resultados..." />
        )}
        <div ref={refs.observerRef} className="h-4 w-full" />
      </div>
    </>
  );
};

export default ExplorePage;