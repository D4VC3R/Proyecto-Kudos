import React from 'react';
import { Compass, ShieldAlert } from 'lucide-react';
// Componentes
import PageHeader from '../components/ui/PageHeader.jsx';
import FeedbackState from '../components/ui/FeedbackState.jsx';
import SliderSkeleton from '../components/ui/skeletons/SliderSkeleton.jsx';
import CategoryShortcuts from '../components/home/CategoryShortcuts.jsx';
import HomeSection from '../components/home/HomeSection.jsx';
import HomeRowSection from '../components/home/HomeRowSection.jsx';
import HomeRowGroup from '../components/home/HomeRowGroup.jsx';
import HomeRankingBand from '../components/home/HomeRankingBand.jsx';
import EditorialListCard from '../components/home/EditorialListCard.jsx';
// Hooks
import { useHomePage } from '../hooks/pages/useHomePage.js';

const HomePage = () => {
  const { state } = useHomePage();
  // Solos no llevan título propio: basta el de la sección.
  const hasOnlyPopular = state.forYouRows.length === 1 && state.forYouRows[0].key === 'popular';

  return (
    <div className={`flex w-full flex-col gap-12 transition-opacity duration-300 ${state.isBackgroundUpdating ? 'opacity-60' : 'opacity-100'}`}>
      <div className="flex flex-col gap-7 pt-2">
        <PageHeader
          size="display"
          kicker={state.heroKicker}
          title="Descubre qué ver"
          subtitle="Puntúa lo que conoces, guarda lo que te falta y descubre qué opina la comunidad de pelis, series, juegos y destinos."
        />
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
          description="Servicio no disponible. Prueba de nuevo en unos minutos."
          iconColorClass="bg-danger text-canvas"
        />
      ) : state.isEmpty ? (
        <FeedbackState
          icon={Compass}
          titleAs="h2"
          title="Todavía no hay nada que mostrar"
          description="Vuelve en unos días o explora las categorías."
        />
      ) : (
        <>
          {hasOnlyPopular && (
            <HomeRowSection id="home-for-you" title={state.forYouTitle} items={state.forYouRows[0].items} priority />
          )}
          {state.forYouRows.length > 0 && !hasOnlyPopular && (
            <HomeSection id="home-for-you" title={state.forYouTitle}>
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
            </HomeSection>
          )}

          <HomeRankingBand ranking={state.ranking} isAuthenticated={state.isAuthenticated} />

          {state.newReleases.length > 0 && (
            <HomeRowSection id="home-new-releases" title="Novedades" items={state.newReleases} priority={state.forYouRows.length === 0} />
          )}

          {state.topRated.length > 0 && (
            <HomeRowSection id="home-top-rated" title="Mejor valorados" items={state.topRated} />
          )}

          {state.editorialLists.length > 0 && (
            <HomeSection id="home-editorial-lists" title="Listas destacadas">
              <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
                {state.editorialLists.map((list) => (
                  <EditorialListCard key={list.id} list={list} />
                ))}
              </div>
            </HomeSection>
          )}
        </>
      )}
    </div>
  );
};

export default HomePage;
