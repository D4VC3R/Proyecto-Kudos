import { useState } from 'react';
import clsx from 'clsx';
import AttributeChips from '../items/AttributeChips.jsx';
import { hasText } from '../../lib/text.js';

// Lo que ayuda a reconocer el título: sus géneros o su lugar, la descripción y más imágenes. En escritorio va junto a la
// imagen y mide lo mismo de alto.
const OnboardingItemAbout = ({ item }) => {
  const [failed, setFailed] = useState(() => new Set());
  const hasDescription = hasText(item.description);
  // Sin descripción, las imágenes ocupan su sitio: hasta cuatro, que llenan la columna.
  const stills = (item.gallery ?? []).filter(({ thumb }) => !failed.has(thumb)).slice(0, hasDescription ? 3 : 4);

  return (
    <div className="flex h-full flex-col gap-4 *:first:mt-0">
      {/* Sin la categoría no enlazan a Explorar, que sacaría del onboarding. */}
      <AttributeChips schema={item.category?.attribute_schema} attributes={item.attributes} />
      {hasDescription && (
        <p className={clsx('max-w-prose whitespace-pre-line text-ink', stills.length > 0 ? 'lg:line-clamp-8' : 'lg:line-clamp-12')}>
          {item.description}
        </p>
      )}
      {stills.length > 0 && (
        <ul className={clsx('grid gap-3', hasDescription ? 'mt-auto grid-cols-3' : 'min-h-0 flex-1 auto-rows-fr grid-cols-2')}>
          {stills.map(({ thumb }, index) => (
            <li key={thumb} className={clsx('min-h-0', !hasDescription && 'last:odd:col-span-2')}>
              <img
                src={thumb}
                alt={`${item.name}, imagen ${index + 1} de ${stills.length}`}
                loading="lazy"
                decoding="async"
                onError={() => setFailed((prev) => new Set(prev).add(thumb))}
                className={clsx('aspect-video w-full rounded-md border border-line bg-line object-cover', !hasDescription && 'lg:aspect-auto lg:h-full')}
              />
            </li>
          ))}
        </ul>
      )}
    </div>
  );
};

export default OnboardingItemAbout;
