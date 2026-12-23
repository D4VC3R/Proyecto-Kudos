import { useState, useMemo } from 'react';
import { useNavigate } from 'react-router-dom';
import { useMyProposals } from './useProposalQueries.js';
import { useDeleteProposal } from './useProposalMutations.js';

/**
 * Hook para gestionar la lógica de la página "Mis Propuestas".
 *
 * @return {object} Objeto con el estado y acciones para manejar la lista de propuestas del usuario, filtros, eliminación y navegación.
 * - `state`: Contiene la lista de propuestas, filtros, estado de carga, la mutación de eliminar y la propuesta que se va a eliminar.
 * - `actions`: Funciones para actualizar filtros, abrir y cerrar el modal de eliminar y navegar a la edición de una propuesta.
 * */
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
  const isBackgroundUpdating = isFetching && !showSkeletons;


  const updateParams = (updates) => setFilters((prev) => ({ ...prev, ...updates }));

  const handleEditClick = (proposal) => {
    const categorySlug = proposal.category?.slug || proposal.categorySlug;
    navigate(`/${categorySlug}/proposals/${proposal.id}/edit`);
  };

  return {
    state: {
      proposals,
      filteredProposals,
      meta,
      filters,
      showSkeletons,
      isBackgroundUpdating,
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
