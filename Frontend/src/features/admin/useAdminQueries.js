import { useQuery, keepPreviousData } from '@tanstack/react-query';
import axiosClient from '../../core/axiosClient.js';

export const ADMIN_KEYS = {
  users: ['admin', 'users'],
  items: ['admin', 'items'],
  proposals: ['admin', 'proposals'],
  reports: ['admin', 'reports'],
  lists: ['admin', 'lists'],
};

// Listado paginado de una sección. Los filtros sin valor no se envían.
const useAdminTable = (section, filters, options) => {
  const params = Object.fromEntries(Object.entries(filters).filter(([, value]) => value !== '' && value !== undefined));

  return useQuery({
    queryKey: [...ADMIN_KEYS[section], params],
    queryFn: () => axiosClient.get(`/admin/${section}`, { params }),
    placeholderData: keepPreviousData,
    ...options,
  });
};

export const useAdminUsers = (filters) => useAdminTable('users', filters);
export const useAdminItems = (filters, options) => useAdminTable('items', filters, options);
export const useAdminProposals = (filters) => useAdminTable('proposals', filters);
export const useAdminReports = (filters) => useAdminTable('reports', filters);

export const useAdminUserDetail = (userId) => {
  return useQuery({
    queryKey: [...ADMIN_KEYS.users, userId],
    queryFn: () => axiosClient.get(`/admin/users/${userId}`),
    select: (response) => response.data,
  });
};

// Las listas editoriales son pocas y llegan todas a la vez.
export const useAdminLists = () => {
  return useQuery({
    queryKey: ADMIN_KEYS.lists,
    queryFn: () => axiosClient.get('/admin/lists'),
    select: (response) => response.data,
  });
};
export const useAdminList = (id) => {
  return useQuery({
    queryKey: [...ADMIN_KEYS.lists, id],
    queryFn: () => axiosClient.get(`/admin/lists/${id}`),
    select: (response) => response.data,
  });
};
