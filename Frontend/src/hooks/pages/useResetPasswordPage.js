import { useState } from 'react';
import { useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { useResetPassword } from '../auth/useAuthMutations';
import { resetPasswordSchema } from '../../lib/schemas';

/**
 * Hook de la página "Nueva contraseña": lee el token y el correo del enlace y gestiona el formulario.
 *
 * @returns {object} `state` (correo, validez del enlace, éxito, pendiente, errores y número de envíos) y `actions`.
 */
export const useResetPasswordPage = () => {
  const { token } = useParams();
  const [searchParams] = useSearchParams();
  const email = searchParams.get('email');

  const navigate = useNavigate();
  const [isSuccess, setIsSuccess] = useState(false);
  const { mutate: resetPassword, isPending } = useResetPassword();

  const { register, handleSubmit, formState: { errors, submitCount } } = useForm({
    resolver: zodResolver(resetPasswordSchema),
  });

  const onSubmit = (data) => {
    resetPassword({ ...data, token, email }, {
      onSuccess: () => setIsSuccess(true),
    });
  };

  return {
    state: { email, hasValidLink: Boolean(token && email), isSuccess, isPending, errors, submitCount },
    actions: {
      register,
      submit: handleSubmit(onSubmit),
      goToLogin: () => navigate('/login'),
      goToForgotPassword: () => navigate('/forgot-password'),
    },
  };
};
