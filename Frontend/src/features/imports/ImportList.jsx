import { useId, useRef } from 'react';
import clsx from 'clsx';
import { Search } from 'lucide-react';
import Button from '../../components/ui/Button.jsx';
import FeedbackState from '../../components/ui/FeedbackState.jsx';
import FilterBar from '../../components/ui/FilterBar.jsx';
import Input from '../../components/ui/Input.jsx';
import PageSection from '../../components/ui/PageSection.jsx';
import Pagination from '../../components/ui/Pagination.jsx';
import Select from '../../components/ui/Select.jsx';
import Tabs from '../../components/ui/Tabs.jsx';
import { prefersReducedMotion } from '../../hooks/useReducedMotion.js';
import { formatCount } from '../../lib/formatters.js';
import ImportListRow from './ImportListRow.jsx';
import { useImportList } from './useImportList.js';

const ImportList = ({ voteImport }) => {
  const { state, actions } = useImportList(voteImport);
  const { groups, group, rows, meta } = state;
  const isSelectable = group.id === 'found';
  const idPrefix = useId();
  const panelRef = useRef(null);

  // La paginación queda debajo de la lista: al cambiar de página se vuelve a su principio.
  const handlePageChange = (page) => {
    actions.setPage(page);
    panelRef.current.scrollIntoView({ block: 'start', behavior: prefersReducedMotion() ? 'auto' : 'smooth' });
  };

  // Con filtros, «todas» son las que se ven filtradas.
  const target = state.isFiltered ? `estas ${formatCount(meta?.total ?? 0)}` : 'todas';

  return (
    <PageSection id="import-list" title="Revisa la lista">
      <Tabs
        items={groups.map(({ id, label, count }) => ({ id, label: `${label} (${formatCount(count)})` }))}
        activeId={group.id}
        onChange={actions.changeGroup}
        label="Qué ha pasado con cada una"
        idPrefix={idPrefix}
      />
      <div
        ref={panelRef}
        id={`${idPrefix}-panel-${group.id}`}
        role="tabpanel"
        aria-labelledby={`${idPrefix}-tab-${group.id}`}
        className="flex scroll-mt-20 flex-col gap-4"
      >
        <FilterBar label="Filtrar la lista">
          <Input
            type="search"
            label="Título"
            icon={Search}
            value={state.searchInput}
            onChange={actions.changeSearch}
            className="w-full sm:w-64"
          />
          <Select
            label="Categoría"
            placeholder="Todas"
            options={state.categoryOptions}
            value={state.category}
            onChange={actions.changeCategory}
          />
        </FilterBar>

        {isSelectable ? (
          <div className="flex flex-wrap items-center justify-between gap-3">
            <p aria-live="polite" className="text-small text-ink">
              Se importarán {formatCount(voteImport.counts.found)} de {formatCount(group.count)}.
            </p>
            {rows.length > 0 && (
              <div className="flex flex-wrap gap-2">
                <Button variant="secondary" onClick={() => actions.selectAll(true)}>Marcar {target}</Button>
                <Button variant="secondary" onClick={() => actions.selectAll(false)}>Desmarcar {target}</Button>
              </div>
            )}
          </div>
        ) : (
          <p className="text-small text-ink-muted">{group.reason}</p>
        )}

        {state.isLoading && <FeedbackState isLoading description="Cargando la lista..." />}
        {state.isError && <p role="alert" className="text-body text-danger">No se ha podido cargar la lista. Inténtalo más tarde.</p>}
        {!state.isLoading && !state.isError && rows.length === 0 && (
          <p className="text-body text-ink-muted">Ningún título coincide con los filtros.</p>
        )}

        <ul
          aria-busy={state.isChangingRows || undefined}
          className={clsx('divide-y divide-line transition-opacity', state.isChangingRows && 'pointer-events-none opacity-60')}
        >
          {rows.map((row) => (
            <ImportListRow
              key={row.row}
              row={row}
              categoryName={state.categoryNames[row.category]}
              onToggle={isSelectable ? actions.toggleRow : undefined}
            />
          ))}
        </ul>
        <Pagination meta={meta} onPageChange={handlePageChange} />
      </div>
    </PageSection>
  );
};

export default ImportList;
