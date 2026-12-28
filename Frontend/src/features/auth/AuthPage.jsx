import { useLocation } from 'react-router-dom';
import { useSessionStore } from '../../store/useSessionStore.js';
// Componentes
import LoginForm  from './LoginForm.jsx';
import RegisterForm from './RegisterForm.jsx';
import RecoveryCode from './RecoveryCode.jsx';
import Card from '../../components/ui/Card.jsx';
import PageHeader from '../../components/ui/PageHeader.jsx';
import Tabs from '../../components/ui/Tabs.jsx';
import FadeUp from '../../components/ui/FadeUp.jsx';
import LogoMark from '../../components/layout/LogoMark.jsx';

const AuthPage = () => {
  const location = useLocation();
  const isLogin = location.pathname !== '/register';
  const recoveryCode = useSessionStore((state) => state.recoveryCode);
  const username = useSessionStore((state) => state.user?.username);
  const forgetRecoveryCode = useSessionStore((state) => state.forgetRecoveryCode);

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
        {recoveryCode ? (
          <>
            <PageHeader title="Guarda tu código" subtitle="Tu cuenta ya está creada. Solo falta este paso." />
            <FadeUp className="mt-8">
              <RecoveryCode
                code={recoveryCode}
                username={username}
                continueText="Continuar"
                // Sin el código pendiente, RequireGuest lleva al onboarding con la página de origen.
                onContinue={forgetRecoveryCode}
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
              {isLogin ? <LoginForm /> : <RegisterForm />}
            </FadeUp>
          </>
        )}
      </div>
    </Card>
  );
};

export default AuthPage;
