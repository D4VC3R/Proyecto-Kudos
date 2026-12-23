import { useState } from 'react';
import { useSessionStore, selectIsAdmin, selectIsAuthenticated, selectUserId } from '../../store/useSessionStore';
import { useAdminUnhideComment } from '../admin/useAdminMutations';
import { useUpdateComment } from './useItemComments.js';

// Lógica de un comentario: permisos del usuario según su sesión, edición en línea y restauración de uno oculto.
export const useComment = ({ comment, itemId }) => {
  const userId = useSessionStore(selectUserId);
  const isAdmin = useSessionStore(selectIsAdmin);
  const isAuthenticated = useSessionStore(selectIsAuthenticated);
  const isOwner = userId === comment.user?.id;
  const isEdited = comment.updated_at && comment.updated_at !== comment.created_at;
  // El autor borró su cuenta o hay un bloqueo entre los dos (la API no los distingue): queda el hueco, con user.id nulo.
  const isDeletedUser = !comment.user?.id;

  const { mutate: unhideComment, isPending: isUnhiding } = useAdminUnhideComment();
  const { mutate: updateComment, isPending: isUpdating } = useUpdateComment(itemId);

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
        { id: comment.id, content: editContent },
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
