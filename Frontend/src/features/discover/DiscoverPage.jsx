import { Compass, ShieldAlert } from 'lucide-react';
// Componentes
import FeedbackState from '../../components/ui/FeedbackState.jsx';
import Skeleton from '../../components/ui/Skeleton.jsx';
import CategoryPanel from './CategoryPanel.jsx';
// Hooks
import { useDocumentMeta } from '../../hooks/useDocumentMeta.js';
import { useCategories } from '../categories/useCategoryQueries.js';

const DiscoverPage = () => {
  const { data: categories = [], isLoading, isError } = useCategories();

  // Es una página de sesión, sin nada que indexar.
  useDocumentMeta({ title: 'Descubrir · Kudos', robots: 'noindex' });

  return (
    <div className="flex min-h-discover flex-col" aria-busy={isLoading}>
      <div className="mx-auto flex w-full max-w-content flex-col gap-x-5 gap-y-1 px-4 py-4 md:flex-row md:items-baseline md:px-6">
        <h1 className="font-display text-h2">Descubrir</h1>
        <p className="text-small text-ink-muted">Te enseñamos fichas que aún no has valorado.</p>
      </div>

      {isLoading ? (
        <div className="discover-grid">
          {Array.from({ length: 4 }, (_, index) => <Skeleton key={index} className="discover-panel rounded-none bg-line/50" />)}
        </div>
      ) : categories.length > 0 ? (
        <nav aria-label="Categorías" className="flex grow flex-col">
          <ul className="discover-grid">
            {categories.map((category) => <CategoryPanel key={category.id} category={category} />)}
          </ul>
        </nav>
      ) : isError ? (
        <FeedbackState
          icon={ShieldAlert}
          titleAs="h2"
          title="Error"
          description="No se han podido cargar las categorías. Inténtalo de nuevo en unos minutos."
          iconColorClass="bg-danger text-canvas"
          customLayoutClass="grow justify-center px-4"
        />
      ) : (
        <FeedbackState icon={Compass} titleAs="h2" title="Todavía no hay categorías" customLayoutClass="grow justify-center px-4" />
      )}
    </div>
  );
};

export default DiscoverPage;
