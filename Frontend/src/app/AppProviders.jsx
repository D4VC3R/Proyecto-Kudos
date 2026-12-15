import { QueryClientProvider } from '@tanstack/react-query';
import { Toaster } from 'react-hot-toast';
import { CircleCheck, CircleX } from 'lucide-react';
import { AppErrorBoundary } from '../core/AppErrorBoundary.jsx';
import { queryClient } from '../core/queryClient.js';
import { useTheme } from '../hooks/common/useTheme.js';
import { useReducedMotion } from '../hooks/common/useReducedMotion.js';

// react-hot-toast pone el fondo y el color en línea, así que los tokens van en `style` con las variables CSS
// (cambian con la paleta y el modo).
const TOAST_OPTIONS = {
  duration: 3000,
  style: {
    background: 'var(--color-surface)',
    color: 'var(--color-ink)',
    border: '1px solid var(--color-line-strong)',
    borderRadius: '8px',
    boxShadow: '0 16px 32px -16px color-mix(in srgb, var(--color-ink) 35%, transparent)',
    fontSize: '0.875rem',
  },
  success: { iconTheme: { primary: 'var(--color-success)', secondary: 'var(--color-surface)' } },
  error: { iconTheme: { primary: 'var(--color-danger)', secondary: 'var(--color-surface)' } },
};

// La librería solo acorta el fundido del toast con movimiento reducido: su icono sigue entrando con escala, giro y
// rebote. Un icono que es un elemento de React se pinta tal cual, sin la capa que lo anima.
const REDUCED_MOTION_TOAST_OPTIONS = {
  ...TOAST_OPTIONS,
  success: { icon: <CircleCheck size={20} aria-hidden="true" className="shrink-0 text-success" /> },
  error: { icon: <CircleX size={20} aria-hidden="true" className="shrink-0 text-danger" /> },
};

// Los 16 px de la librería, por encima de la barra inferior del móvil.
const TOASTER_STYLE = { bottom: 'calc(16px + var(--mobile-nav-space))' };

/**
 * Proveedores globales de la aplicación (errores, alertas toast, React Query)
 * */
export const AppProviders = ({ children }) => {
  // Mantiene sincronizados el tema del sistema, las pestañas y theme-color aunque ningún componente muestre el selector.
  useTheme();
  const reduceMotion = useReducedMotion();

  return (
    <AppErrorBoundary>
      <QueryClientProvider client={queryClient}>
        {children}
        <Toaster position="bottom-center" containerStyle={TOASTER_STYLE} toastOptions={reduceMotion ? REDUCED_MOTION_TOAST_OPTIONS : TOAST_OPTIONS} />
      </QueryClientProvider>
    </AppErrorBoundary>
  );
};