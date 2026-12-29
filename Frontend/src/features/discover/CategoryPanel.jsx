import { Link } from 'react-router-dom';
import StorageImage from '../../components/ui/StorageImage.jsx';
import ItemThumb from '../items/ItemThumb.jsx';
import { buildItemSrcSet } from '../items/imageSources.js';
import { resolveCategoryIcon } from '../../lib/categoryIcons.js';
import { formatCount, getStorageUrl } from '../../lib/formatters.js';

// Cómo se componen las carátulas de cada categoría (`styles/discover.css`); las demás van como una mano de cartas.
const SCENES = {
  peliculas: 'posters',
  series: 'stairs',
  videojuegos: 'fighters',
  destinos: 'postcard',
};

const CategoryPanel = ({ category }) => {
  const { name, slug, items_count: itemsCount, covers = [] } = category;
  const scene = SCENES[slug] ?? 'hand';
  const Icon = resolveCategoryIcon(category);
  const icon = <Icon className="discover-icon" strokeWidth={0.75} aria-hidden="true" />;

  const renderScene = () => {
    if (covers.length === 0) return icon;
    if (scene === 'postcard') {
      const photo = covers[0].images[0];
      return (
        <>
          <StorageImage
            src={photo?.variants?.banner}
            srcSet={buildItemSrcSet(photo, getStorageUrl)}
            sizes="(min-width: 75rem) 42rem, (min-width: 48rem) 60vw, 100vw"
            alt=""
            // Es la imagen más grande de la página: que no espere a las carátulas.
            loading="eager"
            fetchPriority="high"
            className="discover-photo absolute inset-0 h-full w-full"
            fallback={icon}
          />
          <span aria-hidden="true" className="discover-stamp font-display text-h3 md:text-h2">
            {covers[0].name}
          </span>
        </>
      );
    }
    return (
      <span className="discover-covers">
        {covers.map((item, index) => (
          <span key={item.id} style={{ '--i': index }} className="discover-cover motion-safe:animate-rise">
            <ItemThumb item={{ ...item, category }} className="" />
          </span>
        ))}
      </span>
    );
  };

  return (
    <li className="discover-panel">
      <Link to={`/${slug}/descubrir`} data-scene={scene} className="discover-link">
        <span className="discover-label">
          <span className="block font-display text-panel">{name}</span>
          <span className="mt-1 block text-small">
            {itemsCount === 1 ? '1 ficha' : `${formatCount(itemsCount)} fichas`}
          </span>
        </span>
        {renderScene()}
      </Link>
    </li>
  );
};

export default CategoryPanel;
