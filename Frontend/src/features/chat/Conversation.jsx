import React, { useEffect, useRef, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { AlertTriangle, ArrowLeft, Loader2, UserCircle } from 'lucide-react';
import clsx from 'clsx';
import { useConversation } from './useConversation.js';
import { useDeleteMessage } from './useConversationMutations.js';
import { useVisualHeight } from './useVisualHeight.js';
import { useReportForm } from '../moderation/useReportForm.js';
import { selectIsAdmin, useSessionStore } from '../../store/useSessionStore.js';
import ReportModal from '../moderation/ReportModal.jsx';
import Button from '../../components/ui/Button.jsx';
import ConfirmModal from '../../components/ui/ConfirmModal.jsx';
import FeedbackState from '../../components/ui/FeedbackState.jsx';
import StorageImage from '../../components/ui/StorageImage.jsx';
import UserLink from '../../components/ui/UserLink.jsx';
import ClosedConversation from './ClosedConversation.jsx';
import ConversationMenu from './ConversationMenu.jsx';
import DeletedAccountNotice from './DeletedAccountNotice.jsx';
import MessageComposer from './MessageComposer.jsx';
import MessageList from './MessageList.jsx';

/** Conversación abierta. Va con `key`: al cambiar de persona se monta de nuevo. */
const Conversation = ({ partnerId }) => {
  const { state, actions } = useConversation(partnerId);
  const { partner } = state;
  const navigate = useNavigate();
  const goToList = () => navigate('/mensajes', { replace: true });
  const isAdmin = useSessionStore(selectIsAdmin);
  const fieldRef = useRef(null);
  const listRef = useRef(null);
  useVisualHeight(fieldRef);

  const [reportedId, setReportedId] = useState(undefined);
  const reportForm = useReportForm({ type: 'message', id: reportedId });
  const [messageToDelete, setMessageToDelete] = useState(null);
  const deleteMessage = useDeleteMessage(partnerId);

  // Al eliminar un mensaje desaparece el botón al que volvería el foco.
  const isDeletedRef = useRef(false);
  useEffect(() => {
    if (messageToDelete || !isDeletedRef.current) return;
    isDeletedRef.current = false;
    listRef.current?.focus({ preventScroll: true });
  }, [messageToDelete]);

  const renderContent = () => {
    if (state.isClosed) return <ClosedConversation unsentText={state.unsentText} />;
    if (state.isLoading) {
      return <FeedbackState icon={Loader2} isLoading description="Cargando..." customLayoutClass="flex-1 justify-center" />;
    }
    if (state.isError) {
      return (
        <FeedbackState
          icon={AlertTriangle}
          title="No hemos podido cargar la conversación"
          titleAs="h2"
          customLayoutClass="flex-1 justify-center p-6"
        >
          <Button variant="secondary" onClick={() => actions.reload()}>Reintentar</Button>
        </FeedbackState>
      );
    }

    return (
      <>
        {!state.isReadOnly && (
          <Button
            onClick={() => fieldRef.current.focus()}
            className="sr-only focus:not-sr-only focus:absolute focus:left-3 focus:top-3 focus:z-10 focus:inline-flex focus:px-4"
          >
            Saltar al campo de escritura
          </Button>
        )}
        <MessageList
          state={state}
          actions={actions}
          canReport={!isAdmin}
          listRef={listRef}
          onReport={({ id }) => {
            setReportedId(id);
            reportForm.open();
          }}
          onDelete={setMessageToDelete}
          onPhrasePick={(phrase) => {
            actions.pickPhrase(phrase);
            fieldRef.current.focus();
          }}
        />
        <p role="status" className="px-4 text-caption text-ink-muted">
          {state.isOffline && 'Ahora mismo no llegan mensajes nuevos. Lo seguimos intentando.'}
        </p>
        {state.isReadOnly ? (
          <DeletedAccountNotice conversationId={partnerId} unsentText={state.unsentText} onDeleted={goToList} />
        ) : (
          <MessageComposer
            name={partner.name}
            draft={state.draft}
            fieldRef={fieldRef}
            onChange={actions.changeDraft}
            onSend={actions.send}
          />
        )}
      </>
    );
  };

  return (
    <section
      aria-label={partner && !state.isClosed ? `Conversación con ${partner.name}` : 'Conversación'}
      className="relative flex h-full min-w-0 flex-1 flex-col"
    >
      <div className={clsx('flex min-h-16 items-center gap-3 border-b border-line px-3 py-2 md:px-4', state.isClosed && 'md:hidden')}>
        <Button
          as={Link}
          to="/mensajes"
          variant="ghost"
          icon={ArrowLeft}
          aria-label="Volver a mensajes"
          className="w-11 px-0 md:hidden"
        />
        {partner && !state.isClosed && (
          <>
            <div className="h-10 w-10 shrink-0 overflow-hidden rounded-full border border-line bg-canvas text-ink-muted">
              <StorageImage src={partner.avatar} alt="" className="h-full w-full" fallbackIcon={UserCircle} />
            </div>
            <h2 className="min-w-0 flex-1 truncate font-display text-h3 text-ink">
              <UserLink username={partner.username}>{partner.name}</UserLink>
            </h2>
            {!state.isReadOnly && <ConversationMenu partner={partner} onClosed={goToList} />}
          </>
        )}
      </div>

      {renderContent()}

      <div aria-live="polite" className="sr-only">
        <p key={state.announced.position}>{state.announced.text}</p>
      </div>

      <ReportModal {...reportForm.modalProps} />
      <ConfirmModal
        isOpen={Boolean(messageToDelete)}
        onClose={() => setMessageToDelete(null)}
        title="¿Eliminar este mensaje?"
        confirmText="Eliminar"
        actionStyle="danger"
        mutation={deleteMessage}
        variables={messageToDelete?.id}
        onConfirmed={() => { isDeletedRef.current = true; }}
      >
        Desaparecerá también para la otra persona. No se puede deshacer.
      </ConfirmModal>
    </section>
  );
};

export default Conversation;
