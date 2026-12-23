import { useState } from 'react';
import { useFilters } from '../../../hooks/useFilters';
import { useAdminProposals } from '../useAdminQueries';
import { useReviewProposal } from '../useAdminMutations';

export const useAdminProposalsPage = () => {
  const { page, setPage, searchInput, debouncedSearch, handleSearchChange, filters, handleFilterChange } =
    useFilters({ initialFilters: { status: 'pending', category_id: '' } });
  const query = useAdminProposals({ page, search: debouncedSearch, per_page: 9, ...filters });

  const [review, setReview] = useState(null);
  const reviewProposal = useReviewProposal();

  return {
    state: { searchInput, filters, query, review, reviewProposal },
    actions: {
      setPage, handleSearchChange, handleFilterChange,
      setReview,
      openReview: ({ id, name }, status) => setReview({ id, name, status, admin_notes: '' }),
    },
  };
};
