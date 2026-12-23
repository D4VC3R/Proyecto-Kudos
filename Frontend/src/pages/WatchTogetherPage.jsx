import React from 'react';
import { Link } from 'react-router-dom';
import { AlertTriangle, Bookmark, Dices, Filter, Loader2 } from 'lucide-react';
import { WISHLIST_MATCHES_LABEL, WISHLIST_MATCHES_NOTICE } from '../lib/watchTogether.js';
// Componentes
import Button from '../components/ui/Button.jsx';
import FeedbackState from '../components/ui/FeedbackState.jsx';
import PageHeader from '../components/ui/PageHeader.jsx';
import SectionHead from '../components/ui/SectionHead.jsx';
import SelectFilter from '../components/ui/SelectFilter.jsx';
import ItemGrid from '../components/items/ItemGrid.jsx';
import WishlistPickModal from '../components/votes/WishlistPickModal.jsx';
// Hooks
import { useWatchTogetherPage } from '../hooks/pages/useWatchTogetherPage.js';

const BOXED = 'rounded-md border border-line bg-surface p-8 sm:p-12';

const WatchTogetherPage = () => {
  const { state, actions, refs } = useWatchTogetherPage();
  const { matches, suggestions } = state;
  const hasTitles = matches.length + suggestions.length > 0;

  const renderContent = () => {
    if (state.isNotFound) {
      return (
        <FeedbackState
          icon={AlertTriangle}
          title="No está disponible"
          titleAs="h2"
          description="Solo puedes ver «Qué vemos juntos» con tus conexiones."
          customLayoutClass={BOXED}
        >
          <Button as={Link} to="/conexiones">Ver mis conexiones</Button>
        </FeedbackState>
      );
    }
    if (state.isError) {
      return (
        <FeedbackState
          icon={AlertTriangle}
          title="No hemos podido cargar «Qué vemos juntos»"
          titleAs="h2"
          description="Inténtalo más tarde."
        />
      );
    }
    if (state.isLoading) return <FeedbackState icon={Loader2} isLoading description="Cargando..." />;
    if (!state.isEnabled) {
      // No dice de quién falta: quien ya lo tiene activado ve el mismo texto, sin el botón.
      return (
        <FeedbackState
          icon={Bookmark}
          title="Tenéis que activarlo las dos personas"
          titleAs="h2"
          description={`Se activa en el perfil, con «${WISHLIST_MATCHES_LABEL}».`}
          customLayoutClass={BOXED}
        >
          {state.canActivate && (
            <div className="flex max-w-sm flex-col items-center gap-4">
              <p className="text-small text-ink-muted">{WISHLIST_MATCHES_NOTICE}</p>
              <Button onClick={actions.handleActivate} isLoading={state.isActivating}>Activar en mi perfil</Button>
            </div>
          )}
        </FeedbackState>
      );
    }
    if (!hasTitles && state.category) {
      return (
        <FeedbackState
          icon={Bookmark}
          title={`No tenemos nada de ${state.category.name} para proponeros`}
          titleAs="h2"
          description="Prueba con otra categoría o quita el filtro."
          customLayoutClass={BOXED}
        >
          <Button variant="secondary" onClick={actions.handleClearCategory}>Quitar filtro</Button>
        </FeedbackState>
      );
    }
    if (!hasTitles) {
      return (
        <FeedbackState
          icon={Bookmark}
          title="Aún no coincidís en nada"
          titleAs="h2"
          description="Aquí saldrán los títulos que las dos personas tengáis en la wishlist."
          customLayoutClass={BOXED}
        >
          <Button as={Link} to="/descubrir">Descubrir</Button>
        </FeedbackState>
      );
    }

    return (
      <div className="flex flex-col gap-10">
        {matches.length > 0 && (
          <section className="flex flex-col gap-6">
            <SectionHead title="En las dos wishlist" />
            <ItemGrid items={matches} priority />
          </section>
        )}
        {suggestions.length > 0 && (
          <section className="flex flex-col gap-6">
            <div>
              <SectionHead title="También os puede gustar" />
              <p className="mt-2 text-small text-ink-muted">Encajan con lo que tenéis en común y aún no los habéis valorado.</p>
            </div>
            <ItemGrid items={suggestions} priority={matches.length === 0} />
          </section>
        )}
      </div>
    );
  };

  return (
    <div className="flex min-h-loading w-full flex-col gap-8">
      <PageHeader
        title="Qué vemos"
        highlight="juntos"
        subtitle={state.partner && !state.isError ? `Con ${state.partner.name}.` : undefined}
      />

      {state.isEnabled && !state.isError && (
        <div className="flex flex-wrap items-center gap-3">
          <div ref={refs.filterRef}>
            <SelectFilter
              label="Categoría"
              icon={Filter}
              value={state.category?.slug ?? ''}
              onChange={(event) => actions.handleCategoryChange(event.target.value)}
              options={state.categoryOptions}
              defaultOption="Todas las categorías"
            />
          </div>
          {hasTitles && <Button variant="secondary" icon={Dices} onClick={actions.handlePick}>Elige por los dos</Button>}
        </div>
      )}

      <div ref={refs.contentRef} tabIndex={-1} className="focus:outline-hidden">
        {renderContent()}
      </div>

      <WishlistPickModal
        title="Elige por los dos"
        item={state.pick}
        hasAnother={state.hasAnother}
        onAnother={actions.handlePick}
        onClose={actions.handleClosePick}
      />
    </div>
  );
};

export default WatchTogetherPage;
