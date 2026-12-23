import { useState } from 'react';
import { useFilters } from '../../../hooks/useFilters';
import { useCategories } from '../../categories/useCategoryQueries';
import { useCreateCategory, useDeleteCategory, useUpdateCategory } from '../useAdminMutations';

export const useAdminCategoriesPage = () => {
  const { searchInput, debouncedSearch = '', handleSearchChange } = useFilters();
  const query = useCategories();
  const search = debouncedSearch.toLowerCase();
  const categories = query.data?.filter(({ name, description }) =>
    [name, description].some((text) => text?.toLowerCase().includes(search)));

  // Con `slug`, el formulario edita esa categoría; sin él, crea una.
  const [form, setForm] = useState(null);
  const [categoryToDelete, setCategoryToDelete] = useState(null);
  const createCategory = useCreateCategory();
  const updateCategory = useUpdateCategory();
  const deleteCategory = useDeleteCategory();

  return {
    state: {
      searchInput, query, categories,
      form, saveCategory: form?.slug ? updateCategory : createCategory,
      categoryToDelete, deleteCategory,
    },
    actions: {
      handleSearchChange,
      setForm,
      openCreate: () => setForm({ name: '', description: '' }),
      openEdit: ({ slug, name, description }) => setForm({ slug, name, description }),
      setCategoryToDelete,
    },
  };
};
