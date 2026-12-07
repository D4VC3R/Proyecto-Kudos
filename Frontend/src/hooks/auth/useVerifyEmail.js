import {useEffect, useMemo} from 'react';
import {useSearchParams, useNavigate} from 'react-router-dom';
import {useQueryClient} from '@tanstack/react-query';
import toast from 'react-hot-toast';
import {Loader2, MailCheck, Mail, AlertCircle} from 'lucide-react';
import {useVerifyEmail as useVerifyEmailQuery} from './useAuthQueries';
import {useResendVerificationEmail} from './useAuthMutations';
import {USER_KEYS} from '../users/useUserQueries';
import {selectIsAuthenticated, selectIsVerified, useSessionStore} from '../../store/useSessionStore';
import {isTrustedVerifyUrl} from '../../lib/verifyEmail.js';
import {ONBOARDING_PATH} from '../../lib/onboarding.js';

// Destino al terminar con la sesión abierta: el onboarding si sigue pendiente y, si no, el inicio.
const getSessionHomePath = () => (useSessionStore.getState().onboardingPending ? ONBOARDING_PATH : '/');

/**
 * Custom hook para manejar la lógica de verificación de email.
 * Extrae el parámetro de verificación de la URL, realiza la consulta de verificación y maneja los estados de carga, éxito y error.
 * Sin enlace, con la sesión abierta y sin verificar, ofrece reenviarlo.
 * Devuelve un objeto con la información necesaria para mostrar el estado actual de la verificación en la interfaz de usuario.
 */
const useVerifyEmail = () => {
  const [searchParams] = useSearchParams();
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const verifyUrl = searchParams.get('verify_url');
  const isAuthenticated = useSessionStore(selectIsAuthenticated);
  const isVerified = useSessionStore(selectIsVerified);
  const {mutate: resend, isPending} = useResendVerificationEmail();

  const {isLoading, isSuccess, isError} = useVerifyEmailQuery(verifyUrl);
  const isUntrusted = !!verifyUrl && !isTrustedVerifyUrl(verifyUrl, import.meta.env.VITE_API_URL, window.location.origin);

  useEffect(() => {
    if (isSuccess) {
      toast.success("¡Email verificado correctamente!");
      if (isAuthenticated) {
        // La sincronización de la sesión trae el email_verified_at real. No se parchea a mano porque el enlace puede ser de otra cuenta.
        queryClient.invalidateQueries({queryKey: USER_KEYS.minimalProfile});
      }
      const timer = setTimeout(() => navigate(isAuthenticated ? getSessionHomePath() : '/login'), 3000);
      return () => clearTimeout(timer);
    }
    if (isError || isUntrusted) {
      toast.error("El enlace ha expirado o es inválido.");
    }
  }, [isSuccess, isError, isUntrusted, isAuthenticated, queryClient, navigate]);

  return useMemo(() => {
    const resendAction = {
      actionText: isPending ? 'Enviando…' : 'Reenviar el enlace',
      onAction: () => {
        if (!isPending) resend();
      },
    };

    if (!verifyUrl) {
      if (isAuthenticated && !isVerified) {
        return {
          icon: Mail,
          title: "Verifica tu correo",
          description: "Te hemos enviado un enlace de confirmación. Ábrelo para activar tu cuenta; si no te ha llegado, te mandamos otro.",
          ...resendAction,
        };
      }

      if (isAuthenticated) {
        return {
          icon: MailCheck,
          iconColorClass: 'bg-success/10 text-success',
          title: "Tu correo ya está verificado",
          description: "Ya puedes acceder a todas las funciones.",
          actionText: "Ir al inicio",
          onAction: () => navigate('/')
        };
      }

      return {
        icon: Mail,
        title: "Revisa tu bandeja de entrada",
        description: "Te hemos enviado un enlace de confirmación. Haz clic en él para validar tu cuenta de forma segura.",
        actionText: "Ir al login",
        onAction: () => navigate('/login')
      };
    }

    if (isLoading) {
      return {
        icon: Loader2,
        isLoading: true,
        title: "Verificando tu cuenta",
        description: "Estableciendo conexión segura, por favor espera..."
      };
    }

    if (isSuccess) {
      return {
        icon: MailCheck,
        iconColorClass: 'bg-success/10 text-success',
        title: "¡Cuenta verificada!",
        description: "Tu email ha sido validado correctamente. Ya puedes acceder a todas las funciones.",
        actionText: isAuthenticated ? "Continuar" : "Iniciar sesión",
        onAction: () => navigate(isAuthenticated ? getSessionHomePath() : '/login')
      };
    }

    return {
      icon: AlertCircle,
      iconColorClass: 'bg-danger/10 text-danger',
      title: "Fallo de verificación",
      ...(isAuthenticated
        ? {
          description: "El enlace es inválido o ha expirado por seguridad. Te podemos enviar uno nuevo.",
          ...resendAction,
        }
        : {
          description: "El enlace es inválido o ha expirado por seguridad. Entra en tu cuenta para pedir un enlace nuevo.",
          actionText: "Ir al login",
          onAction: () => navigate('/login')
        }),
    };
  }, [verifyUrl, isLoading, isSuccess, isAuthenticated, isVerified, isPending, resend, navigate]);
};

export default useVerifyEmail;
