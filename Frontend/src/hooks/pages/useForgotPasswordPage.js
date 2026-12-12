import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { useForgotPassword } from '../auth/useAuthMutations';
import { forgotPasswordSchema } from '../../lib/schemas';

/**
 * Hook de la página "Recuperar contraseña": formulario del correo y estado de envío.
 *
 * @returns {object} `state` (enviado, pendiente, errores y número de envíos) y `actions` (registro, envío y navegación).
 */
export const useForgotPasswordPage = () => {
  const navigate = useNavigate();
  const [isSubmitted, setIsSubmitted] = useState(false);
  const { mutate: sendResetLink, isPending } = useForgotPassword();

  const { register, handleSubmit, formState: { errors, submitCount } } = useForm({
    resolver: zodResolver(forgotPasswordSchema),
  });

  const onSubmit = (data) => {
    sendResetLink(data, {
      onSuccess: () => setIsSubmitted(true),
    });
  };

  const goToLogin = () => navigate('/login');

  return {
    state: { isSubmitted, isPending, errors, submitCount },
    actions: { register, submit: handleSubmit(onSubmit), goToLogin },
  };
};
