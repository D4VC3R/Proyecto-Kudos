import { ShieldAlert } from 'lucide-react';
import FeedbackState from '../../components/ui/FeedbackState.jsx';
import Pagination from '../../components/ui/Pagination.jsx';

/**
 * Resultados de una sección: carga, error, vacío o la tabla con su paginación.
 *
 * @param {object} props
 * @param {object} props.query Resultado de `useQuery`.
 * @param {Array} [props.rows] Filas ya filtradas, si la API devuelve la lista entera.
 * @param {(rows: Array) => React.ReactNode} props.children Pinta la tabla.
 */
const AdminResults = ({ query, rows = query.data?.data, icon, loadingText, errorText, emptyText, onPageChange, children }) => {
  if (query.isLoading) return <FeedbackState icon={icon} isLoading titleAs="h3" title={loadingText}/>;
  if (query.isError) {
    return <FeedbackState icon={ShieldAlert} titleAs="h3" title="Error" description={errorText} iconColorClass="bg-danger/10 text-danger"/>;
  }
  if (!rows?.length) return <FeedbackState icon={icon} titleAs="h3" title="Sin resultados" description={emptyText}/>;

  return (
    <div className="flex flex-col gap-4">
      {children(rows)}
      <Pagination meta={query.data.meta} onPageChange={onPageChange}/>
    </div>
  );
};

export default AdminResults;
