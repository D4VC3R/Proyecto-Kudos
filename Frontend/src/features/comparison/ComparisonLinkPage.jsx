import { AlertCircle } from 'lucide-react';
// Componentes
import FadeUp from '../../components/ui/FadeUp.jsx';
import FeedbackState from '../../components/ui/FeedbackState.jsx';
import LoadError from '../../components/ui/LoadError.jsx';
import ComparisonLinkCard from './ComparisonLinkCard.jsx';
// Hooks
import { useComparisonLink } from './useComparisonQueries.js';

// Pestaña "Compara tus gustos" del perfil.
const ComparisonLinkPage = () => {
  const { data: link, isLoading, isError } = useComparisonLink();

  if (isLoading) return <FeedbackState isLoading />;

  if (isError) return <LoadError icon={AlertCircle} title="No se ha podido cargar tu enlace" />;

  return (
    <FadeUp>
      <ComparisonLinkCard code={link.code} />
    </FadeUp>
  );
};

export default ComparisonLinkPage;
