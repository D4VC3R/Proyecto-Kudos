import { Navigate } from 'react-router-dom';
import { Loader2, Star } from 'lucide-react';
import BackButton from '../../components/ui/BackButton.jsx';
import Card from '../../components/ui/Card.jsx';
import ErrorPage from '../../components/ui/ErrorPage.jsx';
import PageHeader from '../../components/ui/PageHeader.jsx';
import NewProposalForm from './NewProposalForm.jsx';
import { useNewProposalPage } from './useNewProposalPage.js';

const NewProposalPage = ({ isEdit = false }) => {
  const { state } = useNewProposalPage({ isEdit });

  if (state.isLoading) {
    return (
      <div className="flex min-h-loading justify-center py-20">
        <Loader2 aria-hidden="true" className="animate-spin text-accent" size={48} />
      </div>
    );
  }

  if (state.isNotFound) return <div className="min-h-loading"><ErrorPage /></div>;

  if (state.redirectTo) return <Navigate to={state.redirectTo} replace />;

  const { category, proposal } = state;

  return (
    <div className="min-h-loading">
      <BackButton />
      <div className="mx-auto flex w-full max-w-3xl flex-col items-center py-8 px-4 sm:px-6 lg:px-8">
        <Card className="w-full p-6 sm:p-10">
          <div className="mb-8">
            <PageHeader
              kicker={category.name}
              title={isEdit ? 'Editar' : 'Crear'}
              highlight={isEdit ? 'propuesta' : 'nueva propuesta'}
              subtitle={`Ayuda a expandir el universo de ${category.name} proponiendo nuevos ítems. Un administrador revisará tu idea para validarla.`}
            />
          </div>

          <NewProposalForm category={category} initialData={proposal} isEdit={isEdit} />

          {!isEdit && (
            <Card className="mt-8">
              <h2 className="mb-1 flex items-center gap-2 font-display text-h3 text-ink">
                <Star size={18} aria-hidden="true" className="text-kudos" />
                ¡Gana kudos extra!
              </h2>
              <p className="text-small text-ink-muted">
                Por cada propuesta que un administrador acepte, se sumarán kudos a tu contador.
              </p>
            </Card>
          )}
        </Card>
      </div>
    </div>
  );
};

export default NewProposalPage;
