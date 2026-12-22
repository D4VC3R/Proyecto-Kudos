import React from 'react';
import { Link } from 'react-router-dom';
import { AlertTriangle, Loader2, MessageCircle } from 'lucide-react';
import clsx from 'clsx';
// Componentes
import Conversation from '../components/chat/Conversation.jsx';
import ConversationList from '../components/chat/ConversationList.jsx';
import Button from '../components/ui/Button.jsx';
import FeedbackState from '../components/ui/FeedbackState.jsx';
import PageHeader from '../components/ui/PageHeader.jsx';
// Hooks
import { useMessagesPage } from '../hooks/pages/useMessagesPage.js';

const MessagesPage = () => {
  const { state, actions } = useMessagesPage();

  const renderList = () => {
    if (state.isError) {
      return (
        <FeedbackState
          icon={AlertTriangle}
          title="No hemos podido cargar tus conversaciones"
          titleAs="h2"
          description="Inténtalo más tarde."
          customLayoutClass="p-6"
        />
      );
    }
    if (state.isLoading) return <FeedbackState icon={Loader2} isLoading description="Cargando..." customLayoutClass="p-6" />;
    if (state.conversations.length === 0) {
      return (
        <FeedbackState
          icon={MessageCircle}
          title="Aún no tienes conversaciones"
          titleAs="h2"
          description="Escribe a alguien con quien hayas conectado."
          customLayoutClass="p-6"
        >
          <Button as={Link} to="/conexiones" variant="secondary">Ver conexiones</Button>
        </FeedbackState>
      );
    }

    return (
      <ConversationList
        conversations={state.conversations}
        activeId={state.partnerId}
        hasMore={state.hasMore}
        isLoadingMore={state.isLoadingMore}
        onLoadMore={actions.loadMore}
      />
    );
  };

  return (
    <div className="flex w-full flex-col gap-8">
      {/* En el móvil, la conversación ocupa toda la ventana. */}
      <div className={clsx(state.partnerId && 'max-md:sr-only')}>
        <PageHeader title="Mensajes" />
      </div>

      <div
        className={clsx(
          'flex border-line bg-surface md:h-chat-wide md:overflow-hidden md:rounded-md md:border',
          state.partnerId ? 'max-md:-mx-4 max-md:-my-8 max-md:h-chat' : 'max-md:min-h-loading max-md:rounded-md max-md:border',
        )}
      >
        {state.isListShown && (
          <div className="w-full md:w-72 md:shrink-0 md:overflow-y-auto md:border-r md:border-line">{renderList()}</div>
        )}
        {state.isConversationShown && (state.partnerId ? (
          <Conversation key={state.partnerId} partnerId={state.partnerId} />
        ) : (
          <FeedbackState
            icon={MessageCircle}
            description="Elige una conversación para verla aquí."
            customLayoutClass="flex-1 justify-center p-6"
          />
        ))}
      </div>
    </div>
  );
};

export default MessagesPage;
