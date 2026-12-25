import { Compass, Telescope, Search } from 'lucide-react';
// Componentes
import PageHeader from '../../components/ui/PageHeader.jsx';
import BackButton from "../../components/ui/BackButton.jsx";
import Button from '../../components/ui/Button.jsx';
import Input from '../../components/ui/Input.jsx';
import Select from '../../components/ui/Select.jsx';
import FeedbackState from '../../components/ui/FeedbackState.jsx';
import ActiveFilters from './ActiveFilters.jsx';
import ExploreFilterBar from './ExploreFilterBar.jsx';
import ExploreFilterPanel from './ExploreFilterPanel.jsx';
import ItemGrid from '../items/ItemGrid.jsx';
import ErrorPage from '../../components/ui/ErrorPage.jsx';
// Hooks
import { useExplorePage } from './useExplorePage.js';

const ExplorePage = () => {
  const { state, actions, refs } = useExplorePage();
  const hasFilters = !state.filters.isLoading && state.filters.chips.length > 0;

  // El 404 sustituye a la carga, que ocupa toda la ventana: reserva lo mismo para que el pie no suba.
  if (state.showNotFound) return <div className="min-h-loading"><ErrorPage /></div>;

  return (
    <>
      <BackButton />
      <div className="flex flex-col gap-8">
        <div className="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
          <PageHeader title="Explorar" highlight={state.displayCategoryName} />
          <div className="flex flex-wrap gap-3">
            <Input
              type="search"
              icon={Search}
              label="Buscar ítem"
              hideLabel
              placeholder="Buscar ítem..."
              value={state.searchInput}
              onChange={actions.handleSearchChange}
              className="min-w-0 flex-1 lg:w-60 lg:flex-none"
            />
            {!state.isDesktop && (
              <div ref={refs.filtersRef}>
                <ExploreFilterPanel {...state.filters} onChange={actions.changeParams} onClear={actions.handleClearFilters} />
              </div>
            )}
            <Select
              hideLabel
              label="Ordenar por"
              options={state.sorts}
              value={state.sortValue}
              onChange={actions.handleSortChange}
              className="w-full md:w-auto"
              selectClassName="w-full"
            />
          </div>
        </div>

        {state.isDesktop && (
          <div ref={refs.filtersRef}>
            <ExploreFilterBar {...state.filters} onChange={actions.changeParams} />
          </div>
        )}

        {state.mayHaveChips && <div className="h-8" />}
        {hasFilters && (
          <ActiveFilters
            chips={state.filters.chips}
            onRemove={actions.changeParams}
            onClear={actions.handleClearFilters}
            onEmpty={actions.focusFilters}
          />
        )}

        <p role="status" className="sr-only">{state.resultsSummary}</p>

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
          ) : state.flattenedItems.length === 0 && hasFilters ? (
            <FeedbackState
              icon={Telescope}
              titleAs="h2"
              title="No hay resultados con estos filtros"
              description="Prueba otra combinación o límpialos."
            >
              <Button variant="secondary" onClick={actions.handleClearFilters}>Limpiar filtros</Button>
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