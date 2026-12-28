import { Link } from 'react-router-dom';
import { Compass, ShieldAlert, Trophy } from 'lucide-react';
// Componentes
import Button from '../../components/ui/Button.jsx';
import PageHeader from '../../components/ui/PageHeader.jsx';
import FeedbackState from '../../components/ui/FeedbackState.jsx';
import SliderSkeleton from '../../components/ui/SliderSkeleton.jsx';
import CategoryShortcuts from './CategoryShortcuts.jsx';
import PageSection from '../../components/ui/PageSection.jsx';
import ItemRowSection from '../items/ItemRowSection.jsx';
import HomeRowGroup from './HomeRowGroup.jsx';
import HomeGettingStarted from './HomeGettingStarted.jsx';
import HomeRankingBand from './HomeRankingBand.jsx';
import HomeSignUp from './HomeSignUp.jsx';
import HomeYours from './HomeYours.jsx';
import EditorialListCard from '../lists/EditorialListCard.jsx';
// Hooks
import { useHomePage } from './useHomePage.js';

const HomePage = () => {
  const { state } = useHomePage();
  // Solos no llevan título propio: basta el de la sección.
  const hasOnlyPopular = state.forYouRows.length === 1 && state.forYouRows[0].key === 'popular';
  const gettingStarted = state.isAuthenticated && <HomeGettingStarted />;

  return (
    <div className={`flex w-full flex-col gap-12 transition-opacity duration-300 ${state.isBackgroundUpdating ? 'opacity-60' : 'opacity-100'}`}>
      <div className="flex flex-col gap-7 pt-2">
        <PageHeader
          size="display"
          kicker={state.heroKicker}
          title="Descubre qué ver"
          subtitle="Puntúa lo que conoces, guarda lo que te falta y descubre qué opina la comunidad de pelis, series, juegos y destinos."
        >
          {/* En el móvil, la barra de navegación no lleva al ranking. */}
          <Button as={Link} to="/ranking" variant="secondary" icon={Trophy} className="md:hidden">Ver ranking</Button>
        </PageHeader>
        {state.isAuthenticated ? <HomeYours /> : <HomeSignUp />}
        <CategoryShortcuts categories={state.categories} />
      </div>

      {state.isLoading ? (
        <>
          <SliderSkeleton />
          <SliderSkeleton />
        </>
      ) : state.isError ? (
        <FeedbackState
          icon={ShieldAlert}
          titleAs="h2"
          title="Error"
          description="No se ha podido cargar la portada. Inténtalo de nuevo en unos minutos."
          iconColorClass="bg-danger text-canvas"
        />
      ) : state.isEmpty ? (
        <>
          <FeedbackState
            icon={Compass}
            titleAs="h2"
            title="Todavía no hay nada que mostrar"
            description="Vuelve en unos días o explora las categorías."
          />
          {gettingStarted}
        </>
      ) : (
        <>
          {hasOnlyPopular && (
            <ItemRowSection id="home-for-you" title={state.forYouTitle} items={state.forYouRows[0].items} priority />
          )}
          {state.forYouRows.length > 0 && !hasOnlyPopular && (
            <PageSection id="home-for-you" title={state.forYouTitle}>
              <div className="flex flex-col gap-7">
                {state.forYouRows.map((row, index) => (
                  <HomeRowGroup
                    key={row.key}
                    id={`home-for-you-${row.key}`}
                    title={row.title}
                    because={row.because}
                    items={row.items}
                    priority={index === 0}
                  />
                ))}
              </div>
            </PageSection>
          )}

          {/* Debajo de «Para ti»: carga más tarde y, más arriba, movería lo que ya se está viendo. */}
          {gettingStarted}

          <HomeRankingBand ranking={state.ranking} isAuthenticated={state.isAuthenticated} />

          {state.newReleases.length > 0 && (
            <ItemRowSection id="home-new-releases" title="Novedades" items={state.newReleases} priority={state.forYouRows.length === 0} />
          )}

          {state.topRated.length > 0 && (
            <ItemRowSection id="home-top-rated" title="Mejor valorados" items={state.topRated} />
          )}

          {state.editorialLists.length > 0 && (
            <PageSection id="home-editorial-lists" title="Listas destacadas">
              <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
                {state.editorialLists.map((list) => (
                  <EditorialListCard key={list.id} list={list} />
                ))}
              </div>
            </PageSection>
          )}
        </>
      )}
    </div>
  );
};

export default HomePage;
