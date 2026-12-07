import { useMemo, useState } from 'react';
import { useParams } from 'react-router-dom';
import { useCategories, useCategoryRanking } from '../categories/useCategoryQueries.js';
import { useInfiniteItems } from '../items/useItemQueries.js';
import { useDocumentMeta } from '../common/useDocumentMeta.js';

/**
 * Hook para la página de categoría, que maneja tanto el ranking como los ítems destacados.
 *
 * @returns {Object} Un objeto con el estado y las acciones para la página de categoría.
 * - `state`: Contiene toda la información relevante para renderizar la página, como el slug de la categoría, los datos del ranking, los ítems destacados, estados de carga y errores.
 * - `actions`: Funciones para manejar interacciones del usuario, como cambiar de página del ranking.
 * */
export const useCategoryPage = () => {
  const { categorySlug } = useParams();
  const itemsPerPage = 12;

  // La existencia se decide con la lista de categorías activas (cacheada y compartida),
  // para no pedir ranking ni destacados de un slug que no existe.
  const { data: categories, isLoading: isLoadingCategory } = useCategories();
  const category = useMemo(
    () => categories?.find((c) => c.slug === categorySlug) ?? null,
    [categories, categorySlug]
  );

  // La ruta reutiliza el componente al cambiar de categoría, así que la página va ligada al slug:
  // otra categoría empieza en la 1. Llevarla a la URL es cosa de otra tarea.
  // Sin categoría (cargando o inexistente) no se toca el `<head>`: el título de la 404 lo fija ErrorPage.
  useDocumentMeta(category ? {
    title: `${category.name} · Kudos`,
    description: category.description
      || `Las mejores ${category.name.toLowerCase()} según la comunidad de Kudos: ranking, fichas y valoraciones.`,
  } : null);

  const [rankingPageState, setRankingPageState] = useState({ slug: categorySlug, page: 1 });
  const rankingPage = rankingPageState.slug === categorySlug ? rankingPageState.page : 1;
  const setRankingPage = (page) => setRankingPageState({ slug: categorySlug, page });

  const {
    data: rankingData,
    isLoading: isLoadingRanking,
    isFetching: isFetchingRanking,
    isPlaceholderData: isPlaceholderDataRanking,
    isError: isErrorRanking,
    error: rankingError
  } = useCategoryRanking(category?.slug, rankingPage, itemsPerPage);

  const {
    data: detailedItemsData,
    isLoading: isLoadingDetailed,
    isError: isErrorDetailed
  } = useInfiniteItems(
    {
      category_slug: categorySlug,
      sort_by: 'vote_avg',
      sort_order: 'desc',
      per_page: 20,
      // Destacados: solo fichas con calidad suficiente (F0-05)
      discoverable: 1
    },
    { enabled: !!category }
  );

  const rankingItems = useMemo(() => rankingData?.data?.ranking ?? [], [rankingData]);
  const rankingMeta = rankingData?.meta ?? null;

  const sliderItems = useMemo(() => {
    if (!detailedItemsData) return [];
    return detailedItemsData.pages.flatMap(page => page.data).slice(0, 20);
  }, [detailedItemsData]);

  const hasRankingData = rankingItems.length > 0;
  const showNotFound = !isLoadingCategory && !category;
  const isChangingRankingPage = isPlaceholderDataRanking;
  const isBackgroundUpdating = isFetchingRanking && !isLoadingRanking && !isPlaceholderDataRanking;

  return {
    state: {
      categorySlug,
      category,
      isLoadingCategory,
      rankingItems,
      sliderItems,
      hasRankingData,
      isLoadingRanking,
      isFetchingRanking,
      rankingMeta,
      rankingPage,
      isChangingRankingPage,
      isErrorRanking,
      rankingError,
      isLoadingDetailed,
      isErrorDetailed,
      itemsPerPage,
      showNotFound,
      isBackgroundUpdating,
    },
    actions: {
      setRankingPage,
    }
  };
};