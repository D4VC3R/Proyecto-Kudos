import React from 'react';
import { AlertTriangle, Loader2 } from 'lucide-react';
// Componentes
import FeedbackState from '../components/ui/FeedbackState.jsx';
import PageHeader from '../components/ui/PageHeader.jsx';
import ActivityEmptyState from '../components/follows/ActivityEmptyState.jsx';
import ActivityEntry from '../components/follows/ActivityEntry.jsx';
// Hooks
import { useActivityPage } from '../hooks/pages/useActivityPage.js';

const ActivityPage = () => {
  const { state, refs } = useActivityPage();

  const renderContent = () => {
    if (state.isError) {
      return (
        <FeedbackState
          icon={AlertTriangle}
          title="No hemos podido cargar la actividad"
          titleAs="h2"
          description="Inténtalo más tarde."
        />
      );
    }
    if (state.isLoading) return <FeedbackState icon={Loader2} isLoading description="Cargando..." />;
    if (state.entries.length === 0) return <ActivityEmptyState />;

    return (
      <>
        <ul className="flex flex-col gap-8">
          {state.entries.map((entry, index) => (
            <ActivityEntry key={entry.id} entry={entry} isFirst={index === 0} />
          ))}
        </ul>
        <div ref={refs.lastElementRef} className="flex h-12 w-full items-center justify-center py-4">
          {state.isFetchingNextPage && <Loader2 aria-hidden="true" className="animate-spin text-accent" size={24} />}
        </div>
      </>
    );
  };

  return (
    <div className="flex min-h-loading w-full flex-col gap-8">
      <PageHeader title="Siguiendo" subtitle="Lo último de las personas a las que sigues." />
      <div>{renderContent()}</div>
    </div>
  );
};

export default ActivityPage;
