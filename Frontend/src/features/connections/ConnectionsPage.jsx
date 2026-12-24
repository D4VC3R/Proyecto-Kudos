import { Link } from 'react-router-dom';
import { Handshake } from 'lucide-react';
// Componentes
import Button from '../../components/ui/Button.jsx';
import FeedbackState from '../../components/ui/FeedbackState.jsx';
import LoadError from '../../components/ui/LoadError.jsx';
import PageHeader from '../../components/ui/PageHeader.jsx';
import Pagination from '../../components/ui/Pagination.jsx';
import BreakConnectionModal from './BreakConnectionModal.jsx';
import ConnectionCard from './ConnectionCard.jsx';
// Hooks
import { useConnectionsPage } from './useConnectionsPage.js';

const ConnectionsPage = () => {
  const { state, actions, refs } = useConnectionsPage();

  const renderContent = () => {
    if (state.isError) return <LoadError title="No se han podido cargar tus conexiones" />;
    if (state.isLoading) return <FeedbackState isLoading description="Cargando..." />;
    if (state.connections.length === 0) {
      return (
        <FeedbackState
          icon={Handshake}
          title="Aún no tienes conexiones"
          titleAs="h2"
          description="Pulsa «Conectar» en alguien de «Almas gemelas» o en una comparación. Si esa persona también lo hace, aparecerá aquí."
          isBoxed
        >
          <Button as={Link} to="/almas-gemelas">Ver «Almas gemelas»</Button>
        </FeedbackState>
      );
    }

    return (
      <>
        <ul className="grid grid-cols-1 gap-4 lg:grid-cols-2">
          {state.connections.map((connection) => (
            <ConnectionCard
              key={connection.id}
              connection={connection}
              onBreakClick={actions.setPersonToBreak}
              onBlocked={actions.handleRemoved}
            />
          ))}
        </ul>
        <Pagination meta={state.meta} onPageChange={actions.setPage} />
      </>
    );
  };

  return (
    <div className="flex min-h-loading w-full flex-col gap-8">
      <PageHeader title="Conexiones" subtitle="Personas afines que también han querido conectar contigo." />

      <div ref={refs.contentRef} tabIndex={-1} className="focus:outline-hidden">
        {renderContent()}
      </div>

      <BreakConnectionModal
        person={state.personToBreak}
        onClose={() => actions.setPersonToBreak(null)}
        onBroken={actions.handleRemoved}
      />
    </div>
  );
};

export default ConnectionsPage;
