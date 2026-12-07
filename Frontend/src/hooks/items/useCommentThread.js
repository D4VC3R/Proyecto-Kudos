import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { useItemComments } from './useItemQueries';
import { useCreateComment, useDeleteComment } from './useItemMutations';
import { useAdminHideComment } from '../admin/useAdminMutations';
import { useModal } from '../common/useModal.js';
import { useSessionStore, selectIsVerified } from '../../store/useSessionStore';

/**
 * Lógica del hilo de comentarios de un ítem: publicar, responder y moderar (ocultar o eliminar).
 *
 * @param {object} options
 * @param {number|string} options.itemId Ítem del que se listan los comentarios.
 * @param {object} [options.userVote] Voto del usuario en el ítem; solo con una nota puede publicar una reseña.
 * @returns {object} `state` (comentarios, reseña, respuesta y modal) y `actions`.
 */
export const useCommentThread = ({ itemId, userVote }) => {
  const { data: comments, isLoading } = useItemComments(itemId);
  const createCommentMutation = useCreateComment();
  const { mutate: hideComment, isPending: isHiding } = useAdminHideComment();
  const { mutate: deleteComment, isPending: isDeleting } = useDeleteComment();

  const { register, handleSubmit, reset } = useForm();

  const { isOpen, modalType, openModal, closeModal, modalError, setModalError, handleModalError } = useModal();
  const [activeCommentId, setActiveCommentId] = useState(null);
  const [hideReason, setHideReason] = useState('');
  const [isReview, setIsReview] = useState(false);
  const [replyingTo, setReplyingTo] = useState(null);
  const [replyContent, setReplyContent] = useState('');

  const userId = useSessionStore((state) => state.user?.id);
  const isVerified = useSessionStore(selectIsVerified);
  // Reseña: solo con una nota (voto "vote") y si el usuario aún no tiene una reseña en la lista.
  const hasOwnReview = comments?.some((c) => c.is_review && c.user?.id === userId);
  const canReview = isVerified && userVote?.type === 'vote' && !hasOwnReview;

  const onSubmit = (data) => {
    if (!data.content.trim()) return;
    createCommentMutation.mutate(
      { itemId, content: data.content, isReview: canReview && isReview },
      { onSuccess: () => { reset(); setIsReview(false); } }
    );
  };

  const submitReply = (parentId) => {
    if (!replyContent.trim()) return;
    createCommentMutation.mutate(
      { itemId, content: replyContent, parentId },
      { onSuccess: () => { setReplyContent(''); setReplyingTo(null); } }
    );
  };

  const toggleReply = (commentId) => {
    setReplyingTo(replyingTo === commentId ? null : commentId);
    setReplyContent('');
  };

  const cancelReply = () => setReplyingTo(null);

  const requestHide = (commentId) => {
    setActiveCommentId(commentId);
    setHideReason('');
    openModal('hide');
  };

  const requestDelete = (commentId) => {
    setActiveCommentId(commentId);
    openModal('delete');
  };

  const executeAction = () => {
    if (!activeCommentId) return;
    setModalError(null);

    if (modalType === 'hide') {
      hideComment({ id: activeCommentId, reason: hideReason }, { onSuccess: closeModal, onError: handleModalError });
    } else if (modalType === 'delete') {
      deleteComment({ id: activeCommentId, itemId }, { onSuccess: closeModal, onError: handleModalError });
    }
  };

  return {
    state: {
      comments,
      isLoading,
      canReview,
      isReview,
      replyingTo,
      replyContent,
      isPosting: createCommentMutation.isPending,
      hideReason,
      modal: { isOpen, modalType, modalError, isBusy: isDeleting || isHiding },
    },
    actions: {
      register,
      submitComment: handleSubmit(onSubmit),
      setIsReview,
      toggleReply,
      cancelReply,
      setReplyContent,
      submitReply,
      requestHide,
      requestDelete,
      closeModal,
      confirmModal: executeAction,
      setHideReason,
    },
  };
};
