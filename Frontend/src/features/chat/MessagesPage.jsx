import { Link } from 'react-router-dom';
import { MessageCircle } from 'lucide-react';
import clsx from 'clsx';
// Componentes
import Conversation from './Conversation.jsx';
import ConversationList from './ConversationList.jsx';
import Button from '../../components/ui/Button.jsx';
import FeedbackState from '../../components/ui/FeedbackState.jsx';
import LoadError from '../../components/ui/LoadError.jsx';
import PageHeader from '../../components/ui/PageHeader.jsx';
import PushOffer from '../notifications/PushOffer.jsx';
// Hooks
import { useMessagesPage } from './useMessagesPage.js';

const MessagesPage = () => {
  const { state, actions } = useMessagesPage();

  const renderList = () => {
    if (state.isError) return <LoadError customLayoutClass="p-6" title="No se han podido cargar tus conversaciones" />;
    if (state.isLoading) return <FeedbackState isLoading description="Cargando..." customLayoutClass="p-6" />;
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
      <>
        {state.pushOffer.isOffered && (
          <div className="border-b border-line p-4">
            <PushOffer title="¿Te avisamos cuando te escriban?" offer={state.pushOffer} />
          </div>
        )}
        <ConversationList
          conversations={state.conversations}
          activeId={state.partnerId}
          hasMore={state.hasMore}
          isLoadingMore={state.isLoadingMore}
          onLoadMore={actions.loadMore}
        />
      </>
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
