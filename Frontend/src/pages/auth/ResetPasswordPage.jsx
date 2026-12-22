import React from 'react';
import {Lock, ShieldCheck} from 'lucide-react';
// Componentes
import Input from '../../components/ui/Input.jsx';
import Button from '../../components/ui/Button.jsx';
import Card from '../../components/ui/Card.jsx';
import FadeUp from '../../components/animations/FadeUp.jsx';
import FeedbackState from '../../components/ui/FeedbackState.jsx';
import FormErrorAnnouncer from '../../components/ui/FormErrorAnnouncer.jsx';
// Hooks
import {useResetPasswordPage} from '../../hooks/pages/useResetPasswordPage.js';

const ResetPasswordPage = () => {
  const {state, actions} = useResetPasswordPage();

  if (!state.hasValidLink) {
    return (
      <div className="flex min-h-box flex-col items-center justify-center p-4">
        <FadeUp className="w-full max-w-md">
          <Card className="p-8 sm:p-10">
            <FeedbackState
              icon={Lock}
              iconColorClass="bg-danger/10 text-danger"
              title="Enlace inválido"
              description="Faltan parámetros de seguridad en la URL. Puedes cambiar la contraseña con tu código de recuperación."
              actionText="Usar mi código"
              onAction={actions.goToForgotPassword}
            />
          </Card>
        </FadeUp>
      </div>
    );
  }

  return (
    <div className="flex min-h-box flex-col items-center justify-center p-4">
      <FadeUp className="w-full max-w-md">
        <Card className="p-8 sm:p-10">
        {state.isSuccess ? (
          <FeedbackState
            icon={ShieldCheck}
            iconColorClass="bg-success/10 text-success"
            title="¡Contraseña actualizada!"
            description="Tu contraseña se ha cambiado correctamente. Todas tus sesiones anteriores han sido cerradas por seguridad."
            actionText="Iniciar sesión"
            onAction={actions.goToLogin}
          />
        ) : (
          <>
            <div className="mb-8 text-center flex flex-col items-center">
              <div className="mb-4 flex h-16 w-16 items-center justify-center rounded-full bg-accent/10 text-accent">
                <Lock aria-hidden="true" size={32}/>
              </div>
              <h1 className="font-display text-h2 text-ink">Nueva contraseña</h1>
              <p className="mt-2 text-small text-ink-muted">
                Elige una contraseña segura para la cuenta asociada a <span className="font-semibold text-ink">{state.email}</span>.
              </p>
            </div>

            <form noValidate onSubmit={actions.submit} className="flex flex-col gap-5">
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
                Actualizar contraseña
              </Button>

              <FormErrorAnnouncer errors={state.errors} submitCount={state.submitCount} />
            </form>
          </>
        )}
        </Card>
      </FadeUp>
    </div>
  );
};

export default ResetPasswordPage;