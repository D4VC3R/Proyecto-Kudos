import React, {useRef, useState} from 'react';
import {KeyRound} from 'lucide-react';
// Componentes
import RecoveryCode from '../auth/RecoveryCode.jsx';
import Button from '../../components/ui/Button.jsx';
import Card from '../../components/ui/Card.jsx';
import Input from '../../components/ui/Input.jsx';
import Modal from '../../components/ui/Modal.jsx';
import ModalButtons from '../../components/ui/ModalButtons.jsx';
// Hooks
import {useGenerateRecoveryCode} from './useUserMutations.js';
import {useSessionStore} from '../../store/useSessionStore.js';

// Código de recuperación, en la pestaña "Privacidad": se genera con la contraseña. El código nuevo se enseña en la
// tarjeta y no en el diálogo, que se cerraría con Escape o con un clic fuera antes de guardarlo.
const RecoveryCodeCard = () => {
  const user = useSessionStore((state) => state.user);
  const [isOpen, setIsOpen] = useState(false);
  const [password, setPassword] = useState('');
  const [passwordError, setPasswordError] = useState(null);
  const [code, setCode] = useState(null);
  const headingRef = useRef(null);
  const {mutate: generateCode, isPending} = useGenerateRecoveryCode();

  const open = () => {
    setPassword('');
    setPasswordError(null);
    setIsOpen(true);
  };

  const generate = () => {
    if (password === '') {
      setPasswordError('Escribe tu contraseña.');
      return;
    }
    generateCode(password, {
      onSuccess: (response) => {
        setCode(response.data.recovery_code);
        setIsOpen(false);
      },
      onError: (error) => setPasswordError(error.message),
    });
  };

  // El botón que se acaba de pulsar desaparece con el código: el foco pasa al título de la tarjeta.
  const hideCode = () => {
    setCode(null);
    headingRef.current.focus();
  };

  return (
    <Card className="flex flex-col gap-4 p-6 md:p-8">
      <h2 ref={headingRef} tabIndex={-1} className="font-display text-h3 text-ink focus:outline-hidden">Código de recuperación</h2>
      {code ? (
        <div className="max-w-md">
          <RecoveryCode code={code} username={user?.username} continueText="Hecho" onContinue={hideCode} />
        </div>
      ) : (
        <>
          <p className="text-small text-ink-muted">
            {user?.has_recovery_code
              ? 'Tu cuenta tiene un código para cambiar la contraseña si la olvidas. Si lo has perdido, genera otro: el anterior dejará de valer.'
              : 'No tienes código. Sin él, si olvidas la contraseña no podrás recuperar tu cuenta.'}
          </p>
          <div>
            <Button variant="secondary" icon={KeyRound} onClick={open}>
              Generar código
            </Button>
          </div>
        </>
      )}

      <Modal
        isOpen={isOpen}
        onClose={() => setIsOpen(false)}
        title="Generar código"
        isBusy={isPending}
        footer={
          <ModalButtons
            onClose={() => setIsOpen(false)}
            onConfirm={generate}
            isPending={isPending}
            confirmText="Generar código"
          />
        }
      >
        <Input
          label="Contraseña"
          type="password"
          autoComplete="current-password"
          autoFocus
          value={password}
          onChange={(event) => {
            setPassword(event.target.value);
            setPasswordError(null);
          }}
          onKeyDown={(event) => {
            if (event.key === 'Enter') generate();
          }}
          error={passwordError}
          disabled={isPending}
        />
      </Modal>
    </Card>
  );
};

export default RecoveryCodeCard;
