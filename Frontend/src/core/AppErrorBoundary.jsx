import React, { useEffect } from 'react';
import { useRouteError } from 'react-router-dom';
import ErrorState from "../components/ui/ErrorState.jsx";
import Button from "../components/ui/Button.jsx";

const reload = () => {
  window.location.reload();
};

/**
 * Pantalla de un error no controlado. Sustituye a toda la aplicación: no hay cabecera ni <main>, así que pone el suyo.
 * «Volver al inicio» es un <a> normal porque, al navegar dentro de la SPA, seguiría mostrándose el error.
 * */
const AppErrorScreen = () => (
  <main id="contenido" className="mx-auto flex min-h-screen w-full max-w-content items-center justify-center px-4 py-8 md:px-6">
    <ErrorState
      title="Algo ha fallado"
      description="Se ha producido un error inesperado. Recarga la página para seguir navegando."
    >
      <Button size="lg" onClick={reload}>Recargar página</Button>
      <Button as="a" href="/" size="lg" variant="secondary">Volver al inicio</Button>
    </ErrorState>
  </main>
);

/**
 * `errorElement` de la ruta raíz: el router captura los errores de las páginas, la cabecera y los *loaders* antes de
 * que lleguen a `AppErrorBoundary`, así que muestra la misma pantalla.
 * */
export const RouteError = () => {
  const error = useRouteError();
  useEffect(() => {
    console.error('Error no controlado en la interfaz:', error);
  }, [error]);
  return <AppErrorScreen />;
};

/**
 * Pantalla de error, evita mostrar la página en blanco
 * si ocurre un error no controlado.
 * */
export class AppErrorBoundary extends React.Component {
  constructor(props) {
    super(props);
    this.state = { hasError: false };
  }

  static getDerivedStateFromError() {
    return { hasError: true };
  }

  componentDidCatch(error, info) {
    console.error('Error no controlado en la interfaz:', error, info?.componentStack);
  }

  render() {
    if (this.state.hasError) return <AppErrorScreen />;

    return this.props.children;
  }
}
