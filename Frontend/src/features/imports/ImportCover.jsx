import StorageImage from '../../components/ui/StorageImage.jsx';
import ItemPlaceholder from '../items/ItemPlaceholder.jsx';

const ImportCover = ({ name, category, thumb }) => (
  <span className="block aspect-poster w-12 shrink-0 overflow-hidden rounded-sm border border-line">
    <StorageImage
      src={thumb}
      alt=""
      width={200}
      height={300}
      className="h-full w-full"
      fallback={<ItemPlaceholder name={name} category={{ slug: category }} variant="thumb" decorative className="h-full w-full" />}
    />
  </span>
);

export default ImportCover;
