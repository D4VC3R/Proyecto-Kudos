import React from 'react';
import {Link} from 'react-router-dom';
import {Mail, ArrowLeft, KeyRound, CheckCircle} from 'lucide-react';
// Componentes
import Input from '../../components/ui/Input.jsx';
import Button from '../../components/ui/Button.jsx';
import Card from '../../components/ui/Card.jsx';
import FadeUp from '../../components/animations/FadeUp.jsx';
import FeedbackState from '../../components/ui/FeedbackState.jsx';
import FormErrorAnnouncer from '../../components/ui/FormErrorAnnouncer.jsx';
// Hooks
import {useForgotPasswordPage} from '../../hooks/pages/useForgotPasswordPage.js';

const ForgotPasswordPage = () => {
  const {state, actions} = useForgotPasswordPage();

  return (
    <div className="flex min-h-box flex-col items-center justify-center p-4">
      <FadeUp className="w-full max-w-md">
        <Card className="p-8 sm:p-10">
        {state.isSubmitted ? (
          <FeedbackState
            icon={CheckCircle}
            iconColorClass="bg-success/10 text-success"
            title="Revisa tu correo"
            description="Si el email está registrado, recibirás un enlace para restablecer tu contraseña en unos minutos."
            actionText="Volver al inicio de sesión"
            onAction={actions.goToLogin}
          />
        ) : (
          <>
            <div className="mb-8 text-center flex flex-col items-center">
              <div className="mb-4 flex h-16 w-16 items-center justify-center rounded-full bg-accent/10 text-accent">
                <KeyRound aria-hidden="true" size={32}/>
              </div>
              <h1 className="font-display text-h2 text-ink">Recuperar contraseña</h1>
              <p className="mt-2 text-small text-ink-muted">
                Introduce tu correo electrónico y te enviaremos instrucciones para crear una nueva contraseña.
              </p>
            </div>

            <form noValidate onSubmit={actions.submit} className="flex flex-col gap-5">
              <Input
                label="Correo electrónico"
                type="email"
                icon={Mail}
                placeholder="tu@email.com"
                autoComplete="email"
                spellCheck={false}
                enterKeyHint="send"
                registration={actions.register('email')}
                error={state.errors.email}
              />

              <Button
                type="submit"
                isLoading={state.isPending}
                isFullWidth
              >
                Enviar enlace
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