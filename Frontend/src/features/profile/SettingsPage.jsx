// Componentes
import Card from '../../components/ui/Card.jsx';
import FadeUp from '../../components/ui/FadeUp.jsx';
import FeedbackState from '../../components/ui/FeedbackState.jsx';
import SectionHead from '../../components/ui/SectionHead.jsx';
import SoulmatesSetting from '../soulmates/SoulmatesSetting.jsx';
import PlatformsForm from './PlatformsForm.jsx';
import PrivacySection from './PrivacySection.jsx';
import SharingSwitch from './SharingSwitch.jsx';
import { SHARING_SETTINGS } from './sharingSettings.js';
// Hooks
import { useSettingsPage } from './useSettingsPage.js';

const Section = ({ id, title, children }) => (
  <section id={id} tabIndex={-1} aria-labelledby={`${id}-title`} className="flex scroll-mt-20 flex-col gap-4 focus:outline-hidden">
    <SectionHead id={`${id}-title`} title={title} />
    {children}
  </section>
);

// Pestaña «Ajustes» del perfil: todo lo que se comparte y lo que se puede hacer con los datos.
const SettingsPage = () => {
  const { state } = useSettingsPage();

  if (state.isLoading) return <FeedbackState isLoading />;

  return (
    <FadeUp className="flex flex-col gap-10">
      <Section id="sharing" title="Qué comparto">
        <Card className="divide-y divide-line px-6 py-2 md:px-8">
          {Object.keys(SHARING_SETTINGS).map((setting) => (
            <div key={setting} className="py-4">
              <SharingSwitch setting={setting} />
            </div>
          ))}
        </Card>
      </Section>

      <Section id="soulmates" title="Almas gemelas">
        <SoulmatesSetting profile={state.profile} />
      </Section>

      <Section id="platforms" title="Mis plataformas">
        <PlatformsForm profile={state.profile} />
      </Section>

      <Section id="privacy" title="Privacidad y datos">
        <PrivacySection />
      </Section>
    </FadeUp>
  );
};

export default SettingsPage;
