import ItemHeading from '../items/ItemHeading.jsx';
import AnimatedItem from '../../components/ui/AnimatedItem.jsx';
import VoteItemAbout from './VoteItemAbout.jsx';
import VoteItemImage from './VoteItemImage.jsx';

// Votación de un título tras otro, en «Descubrir» y en el onboarding: el título con su imagen y lo que ayuda a
// reconocerlo, y la columna de la nota (`children`).
const VoteCard = ({ item, headingAs, children }) => (
  <div className="grid gap-6 rounded-md border border-line bg-surface p-4 md:grid-cols-rate md:p-6 lg:grid-cols-rate-lg lg:gap-y-4 xl:gap-x-8">
    {/* En el móvil van uno al lado del otro, para que el dial quede más arriba. El alto no depende de la imagen ni
        del nombre: al cambiar de título, el dial sigue en su sitio. */}
    <div key={item.id} className="flex min-h-40 min-w-0 flex-row-reverse justify-end gap-4 md:flex-col md:justify-start lg:contents">
      <AnimatedItem className="min-w-0 lg:col-span-2">
        <ItemHeading item={item} as={headingAs} className="text-h2 max-md:line-clamp-4" />
      </AnimatedItem>
      <AnimatedItem className="h-40 max-w-1/2 shrink-0 md:h-90 md:max-w-full lg:max-w-60 xl:max-w-110">
        <VoteItemImage item={item} />
      </AnimatedItem>
    </div>

    {/* Fuera de lo que se anima: si se montara de nuevo con cada ítem, perdería el foco. */}
    <div className="min-w-0 border-line md:border-l md:pl-6 lg:col-start-3 lg:row-span-2 lg:row-start-1 xl:pl-8">
      <div className="mx-auto max-w-sm">{children}</div>
    </div>

    <AnimatedItem key={`about-${item.id}`} className="min-w-0 md:col-span-2 lg:col-span-1 lg:col-start-2 lg:row-start-2">
      <VoteItemAbout item={item} />
    </AnimatedItem>
  </div>
);

export default VoteCard;
