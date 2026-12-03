import { useState } from 'react';
import { useModal } from '../common/useModal';
import {
  useCreateCategory, useUpdateCategory, useDeleteCategory,
  useAdminCreateList, useAdminUpdateList, useAdminDeleteList,
  useAdminModerateItem, useAdminDeleteItem,
  useReviewProposal, useResolveReport,
  useBanUser, useUnbanUser, useRevokeUserSessions
} from './useAdminMutations';

/**
* Centraliza la lógica de acciones administrativas para categorías, ítems, propuestas y usuarios.
* Proporciona funciones para abrir modales, manejar formularios y ejecutar mutaciones.
* Cada sección (categorías, ítems, propuestas, usuarios) tiene su propio hook para mantener la claridad y separación de responsabilidades.
*/


export const useAdminCategoryActions = () => {
  const { isOpen, modalType, modalData: selectedCat, openModal, closeModal, modalError, setModalError, handleModalError } = useModal();
  const [formData, setFormData] = useState({ name: '', description: '' });

  const { mutate: createCat, isPending: isCreating } = useCreateCategory();
  const { mutate: updateCat, isPending: isUpdating } = useUpdateCategory();
  const { mutate: deleteCat, isPending: isDeleting } = useDeleteCategory();

  const handleOpenAction = (cat, type) => {
    openModal(type, cat);
    if (type === 'edit') setFormData({ name: cat.name, description: cat.description });
    if (type === 'create') setFormData({ name: '', description: '' });
  };

  const handleCloseModal = () => {
    closeModal();
    setFormData({ name: '', description: '' });
  };

  const executeAction = () => {
    setModalError(null);
    if (modalType === 'create') {
      createCat(formData, { onSuccess: handleCloseModal, onError: handleModalError });
    } else if (modalType === 'edit') {
      updateCat({ slug: selectedCat.slug, data: formData }, { onSuccess: handleCloseModal, onError: handleModalError });
    } else if (modalType === 'delete') {
      deleteCat(selectedCat.slug, { onSuccess: handleCloseModal, onError: handleModalError });
    }
  };

  return {
    isOpen, modalType, selectedCat, handleCloseModal,
    handleOpenAction, executeAction,
    isPending: isCreating || isUpdating || isDeleting,
    modalError,
    formData, setFormData,
  };
};


// --- LISTAS EDITORIALES (F2-09) ---
const EMPTY_LIST_FORM = { title: '', description: '', is_ranked: false };

export const useAdminListActions = () => {
  const { isOpen, modalType, modalData: selectedList, openModal, closeModal, modalError, setModalError, handleModalError } = useModal();
  const [formData, setFormData] = useState(EMPTY_LIST_FORM);

  const { mutate: createList, isPending: isCreating } = useAdminCreateList();
  const { mutate: updateList, isPending: isUpdating } = useAdminUpdateList();
  const { mutate: deleteList, isPending: isDeleting } = useAdminDeleteList();

  const handleOpenAction = (list, type) => {
    openModal(type, list);
    if (type === 'edit') {
      setFormData({ title: list.title, description: list.description ?? '', is_ranked: Boolean(list.is_ranked) });
    }
    if (type === 'create') setFormData(EMPTY_LIST_FORM);
  };

  const handleCloseModal = () => {
    closeModal();
    setFormData(EMPTY_LIST_FORM);
  };

  const executeAction = () => {
    setModalError(null);
    if (modalType === 'create') {
      createList(formData, { onSuccess: handleCloseModal, onError: handleModalError });
    } else if (modalType === 'edit') {
      updateList({ id: selectedList.id, data: formData }, { onSuccess: handleCloseModal, onError: handleModalError });
    } else if (modalType === 'delete') {
      deleteList(selectedList.id, { onSuccess: handleCloseModal, onError: handleModalError });
    }
  };

  return {
    isOpen, modalType, selectedList, handleCloseModal,
    handleOpenAction, executeAction,
    isPending: isCreating || isUpdating || isDeleting,
    modalError,
    formData, setFormData,
  };
};


export const useAdminItemActions = () => {
  const { isOpen, modalType: actionType, modalData: selectedItem, openModal, closeModal, modalError, setModalError, handleModalError } = useModal();
  const [modStatus, setModStatus] = useState('active');
  const [modReason, setModReason] = useState('');

  const { mutate: moderateItem, isPending: isModerating } = useAdminModerateItem();
  const { mutate: deleteItem, isPending: isDeleting } = useAdminDeleteItem();

  const handleOpenAction = (item, type) => {
    openModal(type, item);
    if (type === 'moderate') {
      setModStatus(item.status);
      setModReason('');
    }
  };

  const executeAction = () => {
    setModalError(null);
    if (!selectedItem) return;
    if (actionType === 'moderate') {
      moderateItem(
        { id: selectedItem.id, status: modStatus, reason: modReason },
        { onSuccess: closeModal, onError: handleModalError }
      );
    } else if (actionType === 'delete') {
      deleteItem(selectedItem.id, { onSuccess: closeModal, onError: handleModalError });
    }
  };

  return {
    isOpen, actionType, selectedItem, closeModal,
    handleOpenAction, executeAction,
    isPending: isModerating || isDeleting,
    modalError,
    modStatus, setModStatus, modReason, setModReason,
  };
};

// --- PROPOSAL ACTIONS ---
export const useAdminProposalActions = () => {
  const { isOpen, modalType: actionType, modalData: selectedProposal, openModal, closeModal, modalError, setModalError, handleModalError } = useModal();
  const [adminNotes, setAdminNotes] = useState('');
  const { mutate: reviewProposal, isPending } = useReviewProposal();

  const handleOpenAction = (proposal, type) => {
    openModal(type, proposal);
    setAdminNotes('');
  };

  const executeAction = () => {
    setModalError(null);
    if (!selectedProposal) return;
    reviewProposal({
      id: selectedProposal.id,
      status: actionType,
      admin_notes: adminNotes
    }, { onSuccess: closeModal, onError: handleModalError });
  };

  return {
    isOpen, actionType, selectedProposal, closeModal,
    handleOpenAction, executeAction, isPending, modalError,
    adminNotes, setAdminNotes,
  };
};

// --- REPORT ACTIONS (F3-04) ---
export const useAdminReportActions = () => {
  const { isOpen, modalType: actionType, modalData: selectedReport, openModal, closeModal, modalError, setModalError, handleModalError } = useModal();
  const [note, setNote] = useState('');
  const { mutate: resolveReport, isPending } = useResolveReport();

  const handleOpenAction = (report, type) => {
    openModal(type, report);
    setNote('');
  };

  const executeAction = () => {
    setModalError(null);
    if (!selectedReport) return;
    resolveReport(
      { id: selectedReport.id, action: actionType, note: note.trim() || null },
      { onSuccess: closeModal, onError: handleModalError }
    );
  };

  return {
    isOpen, actionType, selectedReport, closeModal,
    handleOpenAction, executeAction, isPending, modalError,
    note, setNote,
  };
};

// --- USER ACTIONS ---
export const useAdminUserActions = () => {
  const { isOpen, modalType, modalData: selectedUser, openModal, closeModal, modalError, setModalError, handleModalError } = useModal();
  const [banParams, setBanParams] = useState({ reason: '', days: 0, is_permanent: false });

  const { mutate: banUser, isPending: isBanning } = useBanUser();
  const { mutate: unbanUser, isPending: isUnbanning } = useUnbanUser();
  const { mutate: revokeTokens, isPending: isRevoking } = useRevokeUserSessions();

  const handleOpenAction = (user, type) => {
    openModal(type, user);
    if (type === 'ban') {
      setBanParams({ reason: '', days: 0, is_permanent: false });
    }
  };

  const handleToggleBan = (user) => {
    if (user.is_banned) {
      unbanUser(user.id);
    } else {
      handleOpenAction(user, 'ban');
    }
  };

  const executeAction = () => {
    setModalError(null);
    if (!selectedUser) return;
    if (modalType === 'ban') {
      banUser({
        userId: selectedUser.id,
        reason: banParams.reason,
        days: banParams.is_permanent ? null : banParams.days,
        is_permanent: banParams.is_permanent
      }, { onSuccess: closeModal, onError: handleModalError });
    } else if (modalType === 'revoke') {
      revokeTokens(selectedUser.id, { onSuccess: closeModal, onError: handleModalError });
    }
  };

  return {
    isOpen, modalType, selectedUser, closeModal,
    handleOpenAction, handleToggleBan, executeAction,
    isPending: isBanning || isRevoking,
    modalError,
    isBanning, isUnbanning, isRevoking,
    banParams, setBanParams,
  };
};
