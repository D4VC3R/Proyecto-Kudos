import { useState } from 'react';
import { useParams } from 'react-router-dom';
import { keepPreviousData } from '@tanstack/react-query';
import { useCategory, useCategoryCuriosities, useCategoryRanking } from './useCategoryQueries.js';
import { useItems } from '../items/useItemQueries.js';
import { useDocumentMeta } from '../../hooks/useDocumentMeta.js';

export const RANKING_PER_PAGE = 12;

export const useCategoryPage = () => {
  const { categorySlug } = useParams();
  const { category, isLoading: isLoadingCategory } = useCategory(categorySlug);

  // Sin categoría (cargando o inexistente) no se toca el `<head>`: el título de la 404 lo fija ErrorPage.
  useDocumentMeta(category ? {
    title: `${category.name} · Kudos`,
    description: category.description
      || `Las mejores ${category.name.toLowerCase()} según la comunidad de Kudos: ranking, fichas y valoraciones.`,
  } : null);

  // La ruta reutiliza el componente al cambiar de categoría, así que la página va ligada al slug:
  // otra categoría empieza en la 1. Llevarla a la URL queda pendiente.
  const [rankingPageState, setRankingPageState] = useState({ slug: categorySlug, page: 1 });
  const rankingPage = rankingPageState.slug === categorySlug ? rankingPageState.page : 1;
  const setRankingPage = (page) => setRankingPageState({ slug: categorySlug, page });

  const ranking = useCategoryRanking(category?.slug, rankingPage, RANKING_PER_PAGE);

  const curiosities = useCategoryCuriosities(category?.slug);

  const featured = useItems(
    {
      category_slug: categorySlug,
      sort_by: 'vote_avg',
      sort_order: 'desc',
      per_page: 20,
      // Destacados: solo fichas con calidad suficiente
      discoverable: 1
    },
    { enabled: !!category, placeholderData: keepPreviousData, staleTime: 1000 * 60 * 60 }
  );

  return {
    state: {
      categorySlug,
      category,
      isLoadingCategory,
      showNotFound: !isLoadingCategory && !category,
      rankingItems: ranking.data?.data?.ranking ?? [],
      rankingMeta: ranking.data?.meta,
      curiosities: curiosities.isPending ? null : curiosities.data ?? [],
      isLoadingRanking: ranking.isLoading,
      rankingError: ranking.error,
      isChangingRankingPage: ranking.isPlaceholderData,
      isBackgroundUpdating: ranking.isFetching && !ranking.isLoading && !ranking.isPlaceholderData,
      sliderItems: featured.data?.data ?? [],
      isLoadingDetailed: featured.isLoading,
      isErrorDetailed: featured.isError,
    },
    actions: { setRankingPage },
  };
};
