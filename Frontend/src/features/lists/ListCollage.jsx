import ItemThumb from '../items/ItemThumb.jsx';

// Pósters del collage de la tarjeta.
const COLLAGE_SIZE = 4;

// Collage con los primeros pósters de una lista, a partir de sus entradas. Sin ellas pinta los huecos vacíos para que la tarjeta no cambie de alto.
// Todo son `span` para que pueda ir dentro de un `<a>`.
const ListCollage = ({ entries = [] }) => (
  <span className="grid grid-cols-4 gap-1.5" aria-hidden="true">
    {entries.length === 0
      ? Array.from({ length: COLLAGE_SIZE }, (_, index) => (
        <span key={index} className="block aspect-poster rounded border border-line bg-surface" />
      ))
      : entries.slice(0, COLLAGE_SIZE).map(({ item }) => <ItemThumb key={item.id} item={item} className="aspect-poster rounded" />)}
  </span>
);

export default ListCollage;
