import StorageImage from '../../components/ui/StorageImage.jsx';
import ItemPlaceholder from '../items/ItemPlaceholder.jsx';
import { buildItemSrcSet } from '../items/imageSources.js';
import { getStorageUrl } from '../../lib/formatters.js';

const DEFAULT_RATIO = 2 / 3;

// Imagen del título que se valora. Manda el alto, que pone quien la usa, y el ancho sale de su proporción hasta el máximo:
// una vertical se ve entera, y una apaisada pierde los lados en lugar de dejar un hueco debajo.
const OnboardingItemImage = ({ item }) => {
  const image = item.images?.[0];
  const { banner, thumb } = image?.variants ?? {};
  const aspectRatio = image?.meta?.aspect_ratio || DEFAULT_RATIO;

  return (
    <div className="h-full max-w-full overflow-hidden rounded-md border border-line bg-line" style={{ aspectRatio }}>
      <StorageImage
        src={banner || thumb}
        srcSet={buildItemSrcSet(image, getStorageUrl)}
        // El ancho sin recortar: el alto (360 px y, en el móvil, 160) por la proporción.
        sizes={`(min-width: 768px) ${Math.round(360 * aspectRatio)}px, ${Math.round(160 * aspectRatio)}px`}
        alt={item.name}
        loading="eager"
        fetchPriority="high"
        className="h-full w-full"
        fallback={<ItemPlaceholder name={item.name} category={item.category} variant="banner" decorative className="h-full w-full" />}
      />
    </div>
  );
};

export default OnboardingItemImage;
