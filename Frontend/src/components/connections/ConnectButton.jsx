import React from 'react';
import { UserMinus, UserPlus } from 'lucide-react';
import Button from '../ui/Button.jsx';
import { useConnect, useDisconnect } from '../../hooks/connections/useConnectionMutations.js';

/**
 * «Conectar» o, si ya se ha pulsado, «Retirar interés». Va dentro de un contenedor `flex-wrap`.
 *
 * @param {object} props
 * @param {string} props.path Ruta de la API de esa conexión (useConnectionMutations.js).
 * @param {string} props.name Nombre de la otra persona.
 * @param {boolean} props.isInterested Si el usuario ya ha pulsado «Conectar».
 * @param {() => void} [props.onConnected] Se llama si la otra persona también había pulsado.
 */
const ConnectButton = ({ path, name, isInterested, onConnected }) => {
  const { mutate: connect, isPending: isConnecting } = useConnect();
  const { mutate: disconnect, isPending: isDisconnecting } = useDisconnect();
  const isPending = isConnecting || isDisconnecting;
  const label = isInterested ? 'Retirar interés' : 'Conectar';

  const handleClick = () => {
    if (isPending) return;
    if (isInterested) {
      disconnect(path);
      return;
    }
    connect(path, {
      onSuccess: ({ data }) => {
        if (data.status === 'connected') onConnected?.();
      },
    });
  };

  return (
    <>
      {isInterested && (
        <p className="w-full text-small text-ink-muted">Has pulsado «Conectar». Si también quiere, os avisaremos.</p>
      )}
      {/* `aria-disabled` y no `isLoading`: con `disabled` perdería el foco, y al terminar sigue siendo el mismo botón. */}
      <Button
        variant={isInterested ? 'secondary' : 'primary'}
        icon={isInterested ? UserMinus : UserPlus}
        aria-disabled={isPending || undefined}
        aria-label={`${label}: ${name}`}
        onClick={handleClick}
      >
        {label}
      </Button>
    </>
  );
};

export default ConnectButton;
