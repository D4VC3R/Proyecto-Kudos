import React from 'react';
import { Compass, Loader2, ShieldAlert } from 'lucide-react';
// Componentes
import PageHeader from '../components/ui/PageHeader.jsx';
import ActionButton from '../components/ui/ActionButton.jsx';
import FeedbackState from '../components/ui/FeedbackState.jsx';
import { resolveCategoryIcon } from '../lib/formatters.js';
// Hooks
import { useDiscoverPage } from '../hooks/pages/useDiscoverPage.js';

const DiscoverPage = () => {
  const { state } = useDiscoverPage();

  if (state.isLoading) {
    return (
      <div className="min-h-loading">
        <FeedbackState icon={Loader2} isLoading titleAs="p" title="Cargando…" customLayoutClass="min-h-loading" />
      </div>
    );
  }

  return (
    <div className="flex min-h-loading flex-col gap-7 pt-2">
      <PageHeader
        title="Descubrir"
        subtitle="Elige una categoría y te enseñamos fichas que aún no has valorado."
      />

      {state.isError ? (
        <FeedbackState
          icon={ShieldAlert}
          titleAs="h2"
          title="Error"
          description="Servicio no disponible. Prueba de nuevo en unos minutos."
          iconColorClass="bg-danger text-canvas"
        />
      ) : state.isEmpty ? (
        <FeedbackState icon={Compass} titleAs="h2" title="Todavía no hay categorías" />
      ) : (
        <nav aria-label="Categorías">
          <ul className="grid grid-cols-1 gap-2 md:grid-cols-2 lg:grid-cols-4">
            {state.categories.map((category) => (
              <li key={category.id}>
                <ActionButton
                  title={category.name}
                  description={`Descubre ${category.name.toLowerCase()} que no conoces.`}
                  icon={resolveCategoryIcon(category)}
                  to={`/${category.slug}/descubrir`}
                />
              </li>
            ))}
          </ul>
        </nav>
      )}
    </div>
  );
};

export default DiscoverPage;
