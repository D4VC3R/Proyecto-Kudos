import PageHeader from '../../components/ui/PageHeader.jsx';

const NewProposalHeader = ({ categoryName }) => {
  return (
    <div className="mb-8">
      <PageHeader
        kicker={categoryName}
        title="Crear"
        highlight="nueva propuesta"
        subtitle={`Ayuda a expandir el universo de ${categoryName} proponiendo nuevos ítems. Un administrador revisará tu idea para validarla.`}
      />
    </div>
  );
};

export default NewProposalHeader;
