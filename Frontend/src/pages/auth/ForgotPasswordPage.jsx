import React from 'react';
import {Link} from 'react-router-dom';
import {ArrowLeft, KeyRound, Lock, ShieldCheck, User} from 'lucide-react';
// Componentes
import Input from '../../components/ui/Input.jsx';
import Button from '../../components/ui/Button.jsx';
import Card from '../../components/ui/Card.jsx';
import FadeUp from '../../components/animations/FadeUp.jsx';
import FormErrorAnnouncer from '../../components/ui/FormErrorAnnouncer.jsx';
import RecoveryCode from '../../components/auth/RecoveryCode.jsx';
// Hooks
import {useForgotPasswordPage} from '../../hooks/pages/useForgotPasswordPage.js';

const ForgotPasswordPage = () => {
  const {state, actions} = useForgotPasswordPage();

  return (
    <div className="flex min-h-box flex-col items-center justify-center p-4">
      <FadeUp className="w-full max-w-md">
        <Card className="p-8 sm:p-10">
        {state.recovered ? (
          <>
            <div className="mb-8 text-center flex flex-col items-center">
              <div className="mb-4 flex h-16 w-16 items-center justify-center rounded-full bg-success/10 text-success">
                <ShieldCheck aria-hidden="true" size={32}/>
              </div>
              <h1 className="font-display text-h2 text-ink">Contraseña cambiada</h1>
              <p className="mt-2 text-small text-ink-muted">
                Hemos cerrado todas tus sesiones. El código que has usado ya no vale: este es el nuevo.
              </p>
            </div>
            <RecoveryCode
              code={state.recovered.code}
              username={state.recovered.username}
              continueText="Ir a iniciar sesión"
              onContinue={actions.goToLogin}
            />
          </>
        ) : (
          <>
            <div className="mb-8 text-center flex flex-col items-center">
              <div className="mb-4 flex h-16 w-16 items-center justify-center rounded-full bg-accent/10 text-accent">
                <KeyRound aria-hidden="true" size={32}/>
              </div>
              <h1 className="font-display text-h2 text-ink">Recuperar contraseña</h1>
              <p className="mt-2 text-small text-ink-muted">
                Usa el código de recuperación que te dimos al crear la cuenta o que generaste en tu perfil.
              </p>
            </div>

            <form noValidate onSubmit={actions.submit} className="flex flex-col gap-5">
              <Input
                label="Nombre de usuario"
                type="text"
                icon={User}
                autoComplete="username"
                autoCorrect="off"
                autoCapitalize="none"
                spellCheck={false}
                enterKeyHint="next"
                registration={actions.register('username')}
                error={state.errors.username}
              />

              <Input
                label="Código de recuperación"
                type="text"
                icon={KeyRound}
                placeholder="XXXX-XXXX-XXXX-XXXX-XXXX"
                autoComplete="off"
                autoCorrect="off"
                autoCapitalize="characters"
                spellCheck={false}
                enterKeyHint="next"
                registration={actions.register('recovery_code')}
                error={state.errors.recovery_code}
              />

              <Input
                label="Nueva contraseña"
                type="password"
                icon={Lock}
                placeholder="••••••••"
                autoComplete="new-password"
                enterKeyHint="next"
                registration={actions.register('password')}
                error={state.errors.password}
              />

              <Input
                label="Confirmar contraseña"
                type="password"
                icon={Lock}
                placeholder="••••••••"
                autoComplete="new-password"
                enterKeyHint="done"
                registration={actions.register('password_confirmation')}
                error={state.errors.password_confirmation}
              />

              <Button
                type="submit"
                isLoading={state.isPending}
                isFullWidth
              >
                Cambiar contraseña
              </Button>

              <FormErrorAnnouncer errors={state.errors} submitCount={state.submitCount} />
            </form>

            <div className="mt-8 text-center">
              <Button as={Link} to="/login" variant="ghost" icon={ArrowLeft}>
                Volver al inicio de sesión
              </Button>
            </div>
          </>
        )}
        </Card>
      </FadeUp>
    </div>
  );
};

export default ForgotPasswordPage;