import { useState } from 'react';
import { useFilters } from '../../../hooks/useFilters';
import { useAdminReports } from '../useAdminQueries';
import { useResolveReport } from '../useAdminMutations';

export const useAdminReportsPage = () => {
  const { page, setPage, filters, handleFilterChange } =
    useFilters({ initialFilters: { status: 'pending', reportable_type: '' } });
  const query = useAdminReports({ page, per_page: 10, ...filters });

  const [resolution, setResolution] = useState(null);
  const resolveReport = useResolveReport();

  return {
    state: { filters, query, resolution, resolveReport },
    actions: {
      setPage, handleFilterChange,
      setResolution,
      openResolution: (report, action) => setResolution({ report, action, note: '' }),
    },
  };
};
