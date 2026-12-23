import { useEffect, useRef, useState } from 'react';
import { useLocation } from 'react-router-dom';
import { useForm } from 'react-hook-form';
import { useItemComments, useCreateComment, useDeleteComment } from './useItemComments.js';
import { useAdminHideComment } from '../admin/useAdminMutations';
import { useUnblockUser } from '../moderation/useBlockMutations.js';
import { useSessionStore, selectIsAuthenticated, selectUserId } from '../../store/useSessionStore';
import { buildAuthLinkState } from '../../lib/authRedirect.js';

// Lógica del hilo de comentarios de un ítem: publicar, responder, moderar (ocultar o eliminar) y deshacer un bloqueo.
// Con `userVote` (el voto del usuario en el ítem), y solo si es una nota, se puede publicar una reseña.
export const useCommentThread = ({ itemId, userVote }) => {
  const { data: comments, isLoading } = useItemComments(itemId);
  const createCommentMutation = useCreateComment(itemId);
  const hideComment = useAdminHideComment();
  const deleteComment = useDeleteComment(itemId);

  const { register, handleSubmit, reset } = useForm();

  const [commentToHide, setCommentToHide] = useState(null);
  const [commentToDelete, setCommentToDelete] = useState(null);
  const [hideReason, setHideReason] = useState('');
  const [isReview, setIsReview] = useState(false);
  const [replyingTo, setReplyingTo] = useState(null);
  const [replyContent, setReplyContent] = useState('');
  // A quién se acaba de bloquear: sus comentarios desaparecen, y con ellos el menú para deshacerlo.
  const [blockedUser, setBlockedUser] = useState(null);
  const { mutate: unblockUser, isPending: isUnblocking } = useUnblockUser();
  const sectionRef = useRef(null);

  const location = useLocation();
  const isAuthenticated = useSessionStore(selectIsAuthenticated);
  const userId = useSessionStore(selectUserId);
  // Reseña: solo con una nota (voto "vote") y si el usuario aún no tiene una reseña en la lista.
  const hasOwnReview = comments?.some((c) => c.is_review && c.user?.id === userId);
  const canReview = userVote?.type === 'vote' && !hasOwnReview;

  const onSubmit = (data) => {
    if (!data.content.trim()) return;
    createCommentMutation.mutate(
      { content: data.content, isReview: canReview && isReview },
      { onSuccess: () => { reset(); setIsReview(false); } }
    );
  };

  const submitReply = (parentId) => {
    if (!replyContent.trim()) return;
    createCommentMutation.mutate(
      { content: replyContent, parentId },
      { onSuccess: () => { setReplyContent(''); setReplyingTo(null); } }
    );
  };

  const toggleReply = (commentId) => {
    setReplyingTo(replyingTo === commentId ? null : commentId);
    setReplyContent('');
  };

  const cancelReply = () => setReplyingTo(null);

  const requestHide = (commentId) => {
    setHideReason('');
    setCommentToHide(commentId);
  };

  // El foco pasa a la sección, donde está el aviso, después de que el modal lo devuelva al menú.
  useEffect(() => {
    if (blockedUser) sectionRef.current.focus();
  }, [blockedUser]);

  const unblock = () => {
    unblockUser(blockedUser.id, {
      onSuccess: () => {
        setBlockedUser(null);
        sectionRef.current.focus();
      },
    });
  };

  return {
    state: {
      isAuthenticated,
      loginLinkState: buildAuthLinkState(location),
      comments,
      isLoading,
      canReview,
      isReview,
      replyingTo,
      replyContent,
      isPosting: createCommentMutation.isPending,
      commentToHide,
      hideComment,
      hideReason,
      commentToDelete,
      deleteComment,
      blockedUser,
      isUnblocking,
      sectionRef,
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
      setCommentToHide,
      setCommentToDelete,
      setHideReason,
      setBlockedUser,
      unblock,
    },
  };
};
