import React, { useState } from 'react';
import { useLocation, useNavigate } from 'react-router-dom';
// Componentes
import LoginForm  from '../../components/auth/LoginForm.jsx';
import RegisterForm from '../../components/auth/RegisterForm.jsx';
import RecoveryCode from '../../components/auth/RecoveryCode.jsx';
import Card from '../../components/ui/Card.jsx';
import PageHeader from '../../components/ui/PageHeader.jsx';
import Tabs from '../../components/ui/Tabs.jsx';
import FadeUp from '../../components/animations/FadeUp.jsx';
import LogoMark from '../../components/layout/LogoMark.jsx';
// Hooks
import { requiresEmailVerification } from '../../hooks/auth/useAuthMutations.js';

const AuthPage = () => {
  const location = useLocation();
  const navigate = useNavigate();
  const isLogin = location.pathname !== '/register';
  // Respuesta del registro mientras se enseña el código de recuperación.
  const [registration, setRegistration] = useState(null);
  // /login y /register comparten esta instancia: el código no puede seguir aquí si se vuelve a /register.
  if (isLogin && registration) setRegistration(null);

  const leaveRegistration = () => {
    if (requiresEmailVerification(registration)) {
      navigate('/verify-email', { replace: true, state: { registered: true } });
    } else {
      navigate('/login', { replace: true, state: location.state });
    }
  };

  return (
    <Card className="mx-auto flex w-full max-w-5xl overflow-hidden p-0">
      <div className="hidden flex-col justify-between gap-12 bg-band p-10 text-band-ink md:flex md:w-5/12 lg:p-12">
        <LogoMark size={48} />
        <div>
          <p className="font-display text-h2">Mucho más que puntuar</p>
          <p className="mt-4 text-body text-band-muted">
            Puntúa pelis, series, videojuegos y destinos, guarda en tu wishlist lo que te falta, crea listas públicas o privadas, propón lo que no está, comenta y suma kudos para subir en el ranking.
          </p>
        </div>
      </div>

      <div className="flex w-full flex-col justify-center p-6 sm:p-10 md:w-7/12 lg:p-14">
        {registration ? (
          <>
            <PageHeader title="Guarda tu código" subtitle="Tu cuenta ya está creada. Solo falta este paso." />
            <FadeUp className="mt-8">
              <RecoveryCode
                code={registration.data.recovery_code}
                username={registration.data.user.username}
                continueText="Continuar"
                onContinue={leaveRegistration}
              />
            </FadeUp>
          </>
        ) : (
          <>
            <PageHeader
              title={isLogin ? 'Iniciar sesión' : 'Crear cuenta'}
              subtitle={isLogin
                ? 'Entra para puntuar, guardar en tus listas y seguir sumando kudos.'
                : 'Crea tu cuenta para puntuar, hacer listas, proponer lo que falta y ganar kudos.'}
            />

            <Tabs
              label="Acceso"
              activeId={isLogin ? 'login' : 'register'}
              items={[
                { id: 'login', label: 'Ya tengo cuenta', to: '/login', state: location.state },
                { id: 'register', label: 'No tengo cuenta', to: '/register', state: location.state },
              ]}
              className="mb-8 mt-8"
            />

            <FadeUp key={isLogin ? 'login' : 'register'}>
              {isLogin ? <LoginForm /> : <RegisterForm onRegistered={setRegistration} />}
            </FadeUp>
          </>
        )}
      </div>
    </Card>
  );
};

export default AuthPage;
