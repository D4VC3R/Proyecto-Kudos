import PageSection from '../../components/ui/PageSection.jsx';
import ItemRow from './ItemRow.jsx';
import RowArrows from './RowArrows.jsx';
import { useScrollRow } from '../../hooks/useScrollRow.js';

// Sección con una sola fila (novedades, mejor valorados, similares…), con sus flechas junto al título.
const ItemRowSection = ({ id, title, items, priority = false }) => {
  // `ref` no puede ir en el spread de las flechas: React lo trataría como el ref del componente.
  const { ref, ...arrows } = useScrollRow(items.length);

  return (
    <PageSection id={id} title={title} tools={<RowArrows controls={`${id}-row`} {...arrows} />}>
      <ItemRow id={`${id}-row`} labelledBy={id} rowRef={ref} items={items} priority={priority} />
    </PageSection>
  );
};

export default ItemRowSection;
