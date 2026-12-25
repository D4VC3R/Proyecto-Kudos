import { Link } from 'react-router-dom';
import { AlertTriangle, Bookmark, Dices } from 'lucide-react';
import { SHARING_SETTINGS } from '../profile/sharingSettings.js';
// Componentes
import Button from '../../components/ui/Button.jsx';
import FeedbackState from '../../components/ui/FeedbackState.jsx';
import LoadError from '../../components/ui/LoadError.jsx';
import PageHeader from '../../components/ui/PageHeader.jsx';
import SectionHead from '../../components/ui/SectionHead.jsx';
import CategoryFilter from '../categories/CategoryFilter.jsx';
import ItemGrid from '../items/ItemGrid.jsx';
import WishlistPickModal from '../wishlist/WishlistPickModal.jsx';
// Hooks
import { useWatchTogetherPage } from './useWatchTogetherPage.js';

const { label, description } = SHARING_SETTINGS.wishlist_matches_enabled;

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
          isBoxed
        >
          <Button as={Link} to="/conexiones">Ver mis conexiones</Button>
        </FeedbackState>
      );
    }
    if (state.isError) return <LoadError title="No se ha podido cargar «Qué vemos juntos»" />;
    if (state.isLoading) return <FeedbackState isLoading description="Cargando..." />;
    if (!state.isEnabled) {
      // No dice de quién falta: quien ya lo tiene activado ve el mismo texto, sin el botón.
      return (
        <FeedbackState
          icon={Bookmark}
          title="Tenéis que activarlo las dos personas"
          titleAs="h2"
          description={`Se activa en «Ajustes», con «${label}».`}
          isBoxed
        >
          {state.canActivate && (
            <div className="flex max-w-sm flex-col items-center gap-4">
              <p className="text-small text-ink-muted">{description}</p>
              <Button onClick={actions.handleActivate} isLoading={state.isActivating}>Activar</Button>
            </div>
          )}
        </FeedbackState>
      );
    }
    if (!hasTitles && state.categoryFilter.category) {
      return (
        <FeedbackState
          icon={Bookmark}
          title={`No tenemos nada de ${state.categoryFilter.category.name} para proponeros`}
          titleAs="h2"
          description="Prueba con otra categoría o quita el filtro."
          isBoxed
        >
          <Button variant="secondary" onClick={state.categoryFilter.clear}>Quitar filtro</Button>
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
          isBoxed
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
          <CategoryFilter filter={state.categoryFilter} />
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
