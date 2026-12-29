import ItemThumb from '../items/ItemThumb.jsx';

// La miniatura de un título del archivo, que aún no es un ítem.
const ImportCover = ({ name, category, thumb }) => (
  <ItemThumb item={{ name, category: { slug: category }, images: [{ variants: { thumb } }] }} />
);

export default ImportCover;
