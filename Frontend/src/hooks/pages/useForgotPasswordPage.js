import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { useRecoverAccount } from '../auth/useAuthMutations';
import { recoverAccountSchema } from '../../lib/schemas';

/**
 * Hook de la página "Recuperar contraseña": formulario con el código y, al terminar, el código nuevo.
 *
 * @returns {object} `state` (cuenta recuperada con su código nuevo, pendiente, errores y número de envíos) y `actions`
 * (registro, envío y navegación).
 */
export const useForgotPasswordPage = () => {
  const navigate = useNavigate();
  const [recovered, setRecovered] = useState(null);

  const { register, handleSubmit, setError, formState: { errors, submitCount } } = useForm({
    resolver: zodResolver(recoverAccountSchema),
  });
  const { mutate: recoverAccount, isPending } = useRecoverAccount({ setError });

  const onSubmit = (data) => {
    recoverAccount(data, {
      onSuccess: (response) => setRecovered({ username: data.username, code: response.data.recovery_code }),
    });
  };

  const goToLogin = () => navigate('/login');

  return {
    state: { recovered, isPending, errors, submitCount },
    actions: { register, submit: handleSubmit(onSubmit), goToLogin },
  };
};
