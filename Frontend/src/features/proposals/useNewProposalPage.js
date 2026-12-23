import { useParams } from 'react-router-dom';
import { useCategory } from '../categories/useCategoryQueries.js';
import { useProposal } from './useProposalQueries.js';

// La propuesta a editar se carga por su id, así que sobrevive a una recarga. Aquí se decide si hay que redirigir.
export const useNewProposalPage = ({ isEdit }) => {
  const { categorySlug, proposalId } = useParams();
  const { category, isLoading: isLoadingCategory, isError: isCategoryError } = useCategory(categorySlug);
  const proposalQuery = useProposal(isEdit ? proposalId : null);
  const proposal = proposalQuery.data;

  const isLoading = isLoadingCategory || proposalQuery.isLoading;
  const isNotFound = (!category && !isCategoryError) || proposalQuery.error?.status === 404;

  let redirectTo = null;
  if (!category) {
    redirectTo = '/';
  } else if (proposalQuery.isError) {
    redirectTo = '/profile/proposals';
  } else if (proposal?.category?.slug && proposal.category.slug !== categorySlug) {
    // El formulario envía el category_id de la URL: con otro slug movería la propuesta de categoría.
    redirectTo = `/${proposal.category.slug}/proposals/${proposal.id}/edit`;
  }

  return { state: { category, proposal, isLoading, isNotFound, redirectTo } };
};
