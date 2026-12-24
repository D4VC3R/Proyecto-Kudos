import { Compass, ShieldAlert } from 'lucide-react';
// Componentes
import PageHeader from '../../components/ui/PageHeader.jsx';
import ActionButton from '../categories/ActionButton.jsx';
import FeedbackState from '../../components/ui/FeedbackState.jsx';
import { resolveCategoryIcon } from '../../lib/categoryIcons.js';
// Hooks
import { useDocumentMeta } from '../../hooks/useDocumentMeta.js';
import { useCategories } from '../categories/useCategoryQueries.js';

const DiscoverPage = () => {
  const { data: categories = [], isLoading, isError } = useCategories();

  // Es una página de sesión, sin nada que indexar.
  useDocumentMeta({ title: 'Descubrir · Kudos', robots: 'noindex' });

  if (isLoading) {
    return (
      <div className="min-h-loading">
        <FeedbackState isLoading titleAs="p" title="Cargando…" customLayoutClass="min-h-loading" />
      </div>
    );
  }

  return (
    <div className="flex min-h-loading flex-col gap-7 pt-2">
      <PageHeader
        title="Descubrir"
        subtitle="Elige una categoría y te enseñamos fichas que aún no has valorado."
      />

      {categories.length > 0 ? (
        <nav aria-label="Categorías">
          <ul className="grid grid-cols-1 gap-2 md:grid-cols-2 lg:grid-cols-4">
            {categories.map((category) => (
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
      ) : isError ? (
        <FeedbackState
          icon={ShieldAlert}
          titleAs="h2"
          title="Error"
          description="No se han podido cargar las categorías. Inténtalo de nuevo en unos minutos."
          iconColorClass="bg-danger text-canvas"
        />
      ) : (
        <FeedbackState icon={Compass} titleAs="h2" title="Todavía no hay categorías" />
      )}
    </div>
  );
};

export default DiscoverPage;
