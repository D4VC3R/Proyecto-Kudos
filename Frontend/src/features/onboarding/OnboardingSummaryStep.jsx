import { Compass } from 'lucide-react';
import Button from '../../components/ui/Button.jsx';
import LinkCard from '../../components/ui/LinkCard.jsx';
import PageSection from '../../components/ui/PageSection.jsx';
import { resolveCategoryIcon } from '../../lib/categoryIcons.js';
import { useOnboardingSummary } from './useOnboardingSummary.js';

const LIST_CLASS = 'grid gap-2 md:grid-cols-2';

// Último paso: dónde está cada cosa, con los nombres y los grupos de la navegación.
const OnboardingSummaryStep = ({ onFinish }) => {
  const { chosenCategories, groups } = useOnboardingSummary();

  return (
    <div className="flex flex-col gap-10">
      <PageSection id="onboarding-catalog" title="Títulos">
        <ul className={LIST_CLASS}>
          <li>
            <LinkCard to="/descubrir" icon={Compass} title="Descubrir" text="Valora de uno en uno los que aún no has valorado" />
          </li>
          {chosenCategories.map((category) => (
            <li key={category.id}>
              <LinkCard
                to={`/${category.slug}`}
                icon={resolveCategoryIcon(category)}
                title={category.name}
                text="Los destacados, el ranking y todo el catálogo"
              />
            </li>
          ))}
        </ul>
      </PageSection>

      <PageSection id="onboarding-my-kudos" title="Mi Kudos">
        <p className="max-w-reading text-ink">
          Lo demás está en este menú: en el ordenador, al pulsar tu nombre, arriba a la derecha; en el móvil, en la barra de
          abajo.
        </p>
        {groups.map(({ title, items }) => (
          <div key={title} className="flex flex-col gap-2">
            <h3 className="font-display text-h3 text-ink">{title}</h3>
            <ul className={LIST_CLASS}>
              {items.map(({ to, icon, label, text }) => (
                <li key={to}>
                  <LinkCard to={to} icon={icon} title={label} text={text} />
                </li>
              ))}
            </ul>
          </div>
        ))}
      </PageSection>

      <Button onClick={onFinish} size="lg" isFullWidth>Terminar</Button>
    </div>
  );
};

export default OnboardingSummaryStep;
