import React from 'react';
import { useNavigate, useLocation, Link } from 'react-router-dom';
import { loginSchema } from '../../lib/schemas';
import { Lock, User } from 'lucide-react';

import Input from '../../components/ui/Input.jsx';
import Button from '../../components/ui/Button.jsx';
import Checkbox from '../../components/ui/Checkbox.jsx';
import FormErrorAnnouncer from '../../components/ui/FormErrorAnnouncer.jsx';

import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { useLogin } from './useAuthMutations';
import { getReturnPath } from '../../lib/authRedirect.js';
import { ONBOARDING_PATH } from '../onboarding/onboarding.js';
import { useSessionStore } from '../../store/useSessionStore';

const LoginForm = () => {
  const navigate = useNavigate();
  const location = useLocation();
  const { mutate: login, isPending } = useLogin();

  const { register, handleSubmit, formState: { errors, submitCount } } = useForm({
    resolver: zodResolver(loginSchema),
    defaultValues: { remember: false },
  });

  const onSubmit = (data) => {
    login(data, {
      onSuccess: () => {
        // Cuenta sin intereses: primero el onboarding, que recuerda la página de origen.
        if (useSessionStore.getState().onboardingPending) {
          navigate(ONBOARDING_PATH, { replace: true, state: { from: location.state?.from } });
          return;
        }
        const destination = getReturnPath(location.state?.from);
        navigate(destination, { replace: true });
      }
    });
  };

  // `noValidate`: los mensajes son solo los de Zod (sin la burbuja del navegador) y react-hook-form lleva el
  // foco al primer campo con error. Los campos no se desactivan al enviar para no sacarlos del orden de Tab.
  return (
    <form noValidate onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-5">
      <Input
        label="Nombre de usuario"
        type="text"
        icon={User}
        placeholder=""
        autoComplete="username"
        autoCorrect="off"
        autoCapitalize="none"
        spellCheck={false}
        enterKeyHint="next"
        registration={register('username')}
        error={errors.username}
        hint="Si tu cuenta tiene correo, también puedes usarlo."
      />

      <Input
        label="Contraseña"
        type="password"
        icon={Lock}
        placeholder="••••••••"
        autoComplete="current-password"
        enterKeyHint="done"
        registration={register('password')}
        error={errors.password}
        labelEnd={
          <Link
            to="/forgot-password"
            className="rounded-sm text-caption font-semibold text-accent underline-offset-4 hover:underline focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-offset-2"
          >
            ¿Olvidaste tu contraseña?
          </Link>
        }
      />

      <Checkbox
        label="Recordarme"
        registration={register('remember')}
        error={errors.remember}
      />

      <Button
        type="submit"
        isLoading={isPending}
        isFullWidth
      >
        Iniciar sesión
      </Button>

      <FormErrorAnnouncer errors={errors} submitCount={submitCount} />
    </form>
  );
};

export default LoginForm;
