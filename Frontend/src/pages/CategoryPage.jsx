import React from 'react';
// Componentes
import Ranking from '../components/ui/ranking/Ranking.jsx';
import SliderSkeleton from "../components/ui/skeletons/SliderSkeleton.jsx";
import CategoryHeaderSkeleton from "../components/ui/skeletons/CategoryHeaderSkeleton.jsx";
import RankingSkeleton from "../components/ui/skeletons/RankingSkeleton.jsx";
import PageHeader from "../components/ui/PageHeader.jsx";
import Card from "../components/ui/Card.jsx";
import ActionMenu from "../components/ui/ActionMenu.jsx";
import HomeRowSection from "../components/home/HomeRowSection.jsx";
import ErrorPage from "./ErrorPage.jsx";
// Hooks
import { useCategoryPage } from '../hooks/pages/useCategoryPage.js';

const CategoryPage = () => {
  const { state, actions } = useCategoryPage();

  if (state.isLoadingCategory) {
    return (
      <div className="flex min-h-loading w-full flex-col gap-12" aria-busy="true">
        <CategoryHeaderSkeleton title="Cargando la categoría" />
        <SliderSkeleton />
        <RankingSkeleton rows={state.itemsPerPage} />
      </div>
    );
  }

  // El 404 sustituye a la carga, que ocupa toda la ventana: reserva lo mismo para que el pie no suba.
  if (state.showNotFound) return <div className="min-h-loading"><ErrorPage /></div>;

  return (
    <div className={`flex w-full flex-col gap-12 transition-opacity duration-300 ${state.isBackgroundUpdating ? 'opacity-60' : 'opacity-100'}`}>
      <div className="flex flex-col gap-7 pt-2">
        <PageHeader kicker="Categoría" title={state.category?.name} subtitle={state.category?.description} />
        <ActionMenu categorySlug={state.categorySlug} name={state.category?.name} />
      </div>

      {state.isLoadingDetailed ? (
        <SliderSkeleton />
      ) : state.isErrorDetailed ? (
        <Card><p className="text-small text-ink-muted">No se pudieron cargar los ítems destacados.</p></Card>
      ) : state.sliderItems.length > 0 && (
        <HomeRowSection id="category-featured" title="Destacados" items={state.sliderItems} priority />
      )}

      {state.isLoadingRanking || (state.isFetchingRanking && !state.hasRankingData) ? (
        <RankingSkeleton rows={state.itemsPerPage} />
      ) : state.isErrorRanking && !state.hasRankingData ? (
        <Card><p className="text-small text-ink-muted">Error al cargar el ranking: {state.rankingError?.message}</p></Card>
      ) : (
        <Ranking
          title={state.category?.name}
          items={state.rankingItems}
          categorySlug={state.categorySlug}
          meta={state.rankingMeta}
          onPageChange={actions.setRankingPage}
          isChangingPage={state.isChangingRankingPage}
        />
      )}
    </div>
  );
};

export default CategoryPage;
