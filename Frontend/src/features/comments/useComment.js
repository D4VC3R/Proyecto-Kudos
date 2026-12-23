import { useState } from 'react';
import { useSessionStore, selectIsAdmin, selectIsAuthenticated } from '../../store/useSessionStore';
import { useAdminUnhideComment } from '../admin/useAdminMutations';
import { useUpdateComment } from './useItemMutations';

/**
 * Lógica de un comentario: permisos del usuario según su sesión, edición en línea y restauración
 * de un comentario oculto.
 *
 * @param {object} options
 * @param {object} options.comment Comentario que se pinta.
 * @param {number|string} options.itemId Ítem al que pertenece, para refrescar su hilo al editar.
 * @returns {object} `state` (permisos y estado de edición) y `actions`.
 */
export const useComment = ({ comment, itemId }) => {
  const userId = useSessionStore((state) => state.user?.id);
  const isAdmin = useSessionStore(selectIsAdmin);
  const isAuthenticated = useSessionStore(selectIsAuthenticated);
  const isOwner = userId === comment.user?.id;
  const isEdited = comment.updated_at && comment.updated_at !== comment.created_at;
  // El autor borró su cuenta o hay un bloqueo entre los dos (la API no los distingue): queda el hueco, con user.id nulo.
  const isDeletedUser = !comment.user?.id;

  const { mutate: unhideComment, isPending: isUnhiding } = useAdminUnhideComment();
  const { mutate: updateComment, isPending: isUpdating } = useUpdateComment();

  const [isEditing, setIsEditing] = useState(false);
  const [editContent, setEditContent] = useState(comment.content);

  const startEditing = () => {
    setIsEditing(true);
    setEditContent(comment.content);
  };

  const cancelEditing = () => setIsEditing(false);

  const saveEdit = () => {
    if (editContent.trim() && editContent !== comment.content) {
      updateComment(
        { id: comment.id, itemId, content: editContent },
        { onSuccess: () => setIsEditing(false) }
      );
    } else {
      setIsEditing(false);
    }
  };

  const unhide = () => unhideComment(comment.id);

  return {
    state: { isAdmin, isOwner, isAuthenticated, isEdited, isDeletedUser, isEditing, editContent, isUnhiding, isUpdating },
    actions: { startEditing, cancelEditing, setEditContent, saveEdit, unhide },
  };
};
