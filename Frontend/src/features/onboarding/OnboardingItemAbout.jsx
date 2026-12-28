import { useState } from 'react';
import clsx from 'clsx';
import AttributeChips from '../items/AttributeChips.jsx';
import { hasText } from '../../lib/text.js';

// Lo que ayuda a reconocer el título: sus géneros o su lugar, la descripción y más imágenes. En escritorio va junto a la
// imagen y mide lo mismo de alto.
const OnboardingItemAbout = ({ item }) => {
  const [failed, setFailed] = useState(() => new Set());
  const stills = (item.gallery ?? []).filter(({ thumb }) => !failed.has(thumb)).slice(0, 2);

  return (
    <div className="flex h-full flex-col gap-4 *:first:mt-0">
      {/* Sin la categoría no enlazan a Explorar, que sacaría del onboarding. */}
      <AttributeChips schema={item.category?.attribute_schema} attributes={item.attributes} />
      {hasText(item.description) && (
        <p className={clsx('max-w-prose whitespace-pre-line text-ink', stills.length > 0 ? 'lg:line-clamp-7' : 'lg:line-clamp-12')}>
          {item.description}
        </p>
      )}
      {stills.length > 0 && (
        <ul className="mt-auto grid grid-cols-2 gap-3">
          {stills.map(({ thumb }, index) => (
            <li key={thumb}>
              <img
                src={thumb}
                alt={`${item.name}, imagen ${index + 1} de ${stills.length}`}
                loading="lazy"
                decoding="async"
                onError={() => setFailed((prev) => new Set(prev).add(thumb))}
                className="aspect-video w-full rounded-md border border-line bg-line object-cover"
              />
            </li>
          ))}
        </ul>
      )}
    </div>
  );
};

export default OnboardingItemAbout;
