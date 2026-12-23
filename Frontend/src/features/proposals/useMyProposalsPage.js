import { useState, useMemo } from 'react';
import { useNavigate } from 'react-router-dom';
import { useMyProposals } from './useProposalQueries.js';
import { useDeleteProposal } from './useProposalMutations.js';

export const useMyProposalsPage = () => {
  const navigate = useNavigate();

  const { data: response, isLoading, isFetching } = useMyProposals();
  const deleteProposal = useDeleteProposal();

  const [proposalToDelete, setProposalToDelete] = useState(null);
  const [filters, setFilters] = useState({ status: '', search: '' });

  const proposals = response?.data || [];
  const meta = response?.meta || {};

  const filteredProposals = useMemo(() => {
    return proposals.filter((proposal) => {
      const matchesSearch = filters.search
        ? proposal.name?.toLowerCase().includes(filters.search.toLowerCase())
        : true;
      const matchesStatus = filters.status
        ? proposal.status === filters.status
        : true;
      return matchesSearch && matchesStatus;
    });
  }, [proposals, filters]);

  const showSkeletons = isLoading || (isFetching && proposals.length === 0);
  const updateParams = (updates) => setFilters((prev) => ({ ...prev, ...updates }));

  const handleEditClick = (proposal) => {
    navigate(`/${proposal.category.slug}/proposals/${proposal.id}/edit`);
  };

  return {
    state: {
      proposals,
      filteredProposals,
      meta,
      filters,
      showSkeletons,
      proposalToDelete,
      deleteProposal,
    },
    actions: {
      updateParams,
      setProposalToDelete,
      handleEditClick,
    }
  };
};
