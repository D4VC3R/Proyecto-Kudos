import { useParams } from 'react-router-dom';
import { useCategoryDetail } from '../categories/useCategoryQueries';
import { useProposal } from '../proposals/useProposalQueries';

/**
 * Hook de la página de crear o editar una propuesta. La propuesta a editar se carga por su id (así
 * sobrevive a una recarga) y se decide aquí si hay que redirigir.
 *
 * @param {object} options
 * @param {boolean} options.isEdit `true` al editar una propuesta existente.
 * @returns {object} `state` (categoría, propuesta, carga, 404 y redirección) y `actions`.
 */
export const useNewProposalPage = ({ isEdit = false } = {}) => {
  const { categorySlug, proposalId } = useParams();
  const categoryQuery = useCategoryDetail(categorySlug);
  const proposalQuery = useProposal(isEdit ? proposalId : null);

  const category = categoryQuery.data;
  const proposal = isEdit ? proposalQuery.data : undefined;

  const isLoading = categoryQuery.isLoading || (isEdit && proposalQuery.isLoading);
  const isNotFound = categoryQuery.error?.status === 404 || (isEdit && proposalQuery.error?.status === 404);

  let redirectTo = null;
  if (!isLoading && !isNotFound) {
    if (categoryQuery.isError || !category) {
      redirectTo = '/';
    } else if (isEdit && proposalQuery.isError) {
      redirectTo = '/profile/proposals';
    } else if (isEdit && proposal?.category?.slug && proposal.category.slug !== categorySlug) {
      // El formulario envía el category_id de la URL: con otro slug movería la propuesta de categoría.
      redirectTo = `/${proposal.category.slug}/proposals/${proposal.id}/edit`;
    }
  }

  return {
    state: { category, proposal, isLoading, isNotFound, redirectTo },
    actions: {},
  };
};
