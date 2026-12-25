import { AlertCircle } from 'lucide-react';
// Componentes
import FadeUp from '../../components/ui/FadeUp.jsx';
import FeedbackState from '../../components/ui/FeedbackState.jsx';
import LoadError from '../../components/ui/LoadError.jsx';
import PageHeader from '../../components/ui/PageHeader.jsx';
import ComparisonLinkCard from './ComparisonLinkCard.jsx';
// Hooks
import { useComparisonLink } from './useComparisonQueries.js';
import { useDocumentMeta } from '../../hooks/useDocumentMeta.js';

const ComparisonLinkPage = () => {
  const { data: link, isLoading, isError } = useComparisonLink();
  useDocumentMeta({ title: 'Compara tus gustos · Kudos', robots: 'noindex' });

  const renderContent = () => {
    if (isLoading) return <FeedbackState isLoading />;
    if (isError) return <LoadError icon={AlertCircle} title="No se ha podido cargar tu enlace" />;
    return (
      <FadeUp>
        <ComparisonLinkCard code={link.code} />
      </FadeUp>
    );
  };

  return (
    <div className="flex min-h-loading w-full flex-col gap-8">
      <PageHeader title="Compara" highlight="tus gustos" />
      {renderContent()}
    </div>
  );
};

export default ComparisonLinkPage;
