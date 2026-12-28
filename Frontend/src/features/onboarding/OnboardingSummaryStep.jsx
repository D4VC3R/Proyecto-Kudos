import { Link } from 'react-router-dom';
import { Compass, Trophy } from 'lucide-react';
import Button from '../../components/ui/Button.jsx';
import PageSection from '../../components/ui/PageSection.jsx';
import { resolveCategoryIcon } from '../../lib/categoryIcons.js';
import { useOnboardingSummary } from './useOnboardingSummary.js';

const Links = ({ items }) => (
  <ul className="flex flex-wrap gap-2">
    {items.map(({ to, icon, label }) => (
      <li key={to}>
        <Button as={Link} to={to} variant="secondary" icon={icon}>{label}</Button>
      </li>
    ))}
  </ul>
);

// Último paso: dónde está cada cosa, con los nombres y los grupos de la navegación.
const OnboardingSummaryStep = ({ onFinish }) => {
  const { categories, groups } = useOnboardingSummary();

  return (
    <div className="flex flex-col gap-10">
      <PageSection id="onboarding-catalog" title="Títulos">
        <p className="max-w-reading text-ink">
          En la portada están todas las temáticas, cada una con sus destacados y su catálogo. En «Descubrir» valoras títulos
          de uno en uno, y en «Ranking» ves quién suma más kudos.
        </p>
        <Links
          items={[
            { to: '/descubrir', icon: Compass, label: 'Descubrir' },
            { to: '/ranking', icon: Trophy, label: 'Ranking' },
            ...categories.map((category) => ({
              to: `/${category.slug}`, icon: resolveCategoryIcon(category), label: category.name,
            })),
          ]}
        />
      </PageSection>

      <PageSection id="onboarding-my-kudos" title="Mi Kudos">
        <p className="max-w-reading text-ink">
          Lo demás está en este menú: en el ordenador, al pulsar tu nombre, arriba a la derecha; en el móvil, en la barra de
          abajo.
        </p>
        {groups.map(({ title, text, items }) => (
          <div key={title} className="mt-2 flex flex-col gap-2">
            <h3 className="font-display text-h3 text-ink">{title}</h3>
            <p className="max-w-reading text-ink-muted">{text}</p>
            <Links items={items} />
          </div>
        ))}
      </PageSection>

      <p className="max-w-reading text-ink">
        Qué hace cada cosa, qué pide y qué ven los demás está en{' '}
        <Button as={Link} to="/como-funciona" variant="link">Cómo funciona</Button>.
      </p>

      <Button onClick={onFinish} size="lg" isFullWidth>Terminar</Button>
    </div>
  );
};

export default OnboardingSummaryStep;
