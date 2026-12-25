import { Link } from 'react-router-dom';
import { Compass } from 'lucide-react';
import { resolveCategoryIcon } from '../../lib/categoryIcons.js';
import { formatTitles } from '../../lib/text.js';
import Button from '../../components/ui/Button.jsx';
import Card from '../../components/ui/Card.jsx';
import FeedbackState from '../../components/ui/FeedbackState.jsx';
import SectionHead from '../../components/ui/SectionHead.jsx';
import DnaSection, { FavoriteDecade, RatedGroups } from './DnaSection.jsx';
import OwnerOnlyNote from './OwnerOnlyNote.jsx';
import { getFavoriteSections } from './ownDna.js';

/** Vista de una categoría en «Mi ADN»: una entrada de `by_category`. */
const CategoryDna = ({ category, rated, missing, decade, favorites }) => {
  if (missing > 0) {
    return (
      <FeedbackState
        icon={resolveCategoryIcon(category)}
        titleAs="h2"
        title={`${missing === 1 ? 'Te falta' : 'Te faltan'} ${formatTitles(missing)} para tu ADN de ${category.name}`}
        description="Valora los que ya conoces y verás aquí tus favoritos."
      >
        <Button as={Link} to={`/${category.slug}/descubrir`} icon={Compass}>Descubrir en {category.name}</Button>
      </FeedbackState>
    );
  }

  const sections = getFavoriteSections(favorites);

  return (
    <>
      <SectionHead title={`Tu ADN de ${category.name}`} />
      <p className="text-small text-ink-muted">Sale de los {formatTitles(rated)} que has valorado.</p>
      <OwnerOnlyNote>Solo lo ves tú.</OwnerOnlyNote>
      {sections.length > 0 || decade ? (
        <Card className="grid gap-8 p-6 md:grid-cols-2">
          {sections.map(({ key, title, groups }) => (
            <DnaSection key={key} title={title}><RatedGroups groups={groups} /></DnaSection>
          ))}
          {decade && <FavoriteDecade {...decade} />}
        </Card>
      ) : (
        <p className="text-ink">Aún no destaca nada en tus notas. Cuantos más títulos valores, más claro se verá.</p>
      )}
    </>
  );
};

export default CategoryDna;
