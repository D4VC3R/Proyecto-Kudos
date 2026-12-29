import { Link, useLocation } from 'react-router-dom';
import Button from '../../components/ui/Button.jsx';
import PageHeader from '../../components/ui/PageHeader.jsx';
import PageSection from '../../components/ui/PageSection.jsx';
import { useDocumentMeta } from '../../hooks/useDocumentMeta.js';
import { buildAuthLinkState } from '../../lib/authRedirect.js';
import { GUIDE_DESCRIPTION, GUIDE_TITLE } from '../../lib/site.js';
import { selectIsAuthenticated, useSessionStore } from '../../store/useSessionStore.js';
import { usePushPublicKey } from '../notifications/usePush.js';
import { getProfileTabPath, getSettingsPath } from '../profile/profileTabs.js';

// Las cifras son las de `Backend/config/{kudos,dna,affinity}.php`: si cambian allí, cambian aquí.
const SECTIONS = [
  {
    id: 'votar',
    title: 'Votar y descubrir',
    paragraphs: [
      'Pon una nota de 0 a 100 a las películas, series, videojuegos y destinos que conozcas. Con las notas de todos sale la media de cada título y cuáles son los mejores de su categoría.',
      '«Descubrir» te enseña títulos de uno en uno: puedes valorarlos, guardarlos en tu wishlist o marcar «No me interesa» para que no te vuelvan a salir ahí.',
    ],
    links: [{ label: 'Descubrir títulos', to: '/descubrir' }],
  },
  {
    id: 'kudos',
    title: 'Kudos y niveles',
    paragraphs: [
      'Los kudos son los puntos que ganas al participar. No se gastan ni se pierden, y volver a valorar el mismo título no da más.',
    ],
    facts: [
      'Valorar un título por primera vez: 2 kudos, y 5 más si lo tenías en tu wishlist.',
      'Estrenarte en una categoría: 50.',
      'Escribir una reseña: 20.',
      'Conectar con alguien: 25 para cada uno.',
      'Completar tu perfil con foto y biografía: 100.',
      'Tu primera importación de notas: 200.',
      'Que se acepte un título que has propuesto: 1.000.',
    ],
    closing: 'Hay más al llegar a 10, 50, 100 o más votos, al publicar listas y por entrar varios días seguidos. Con ellos subes de nivel: Espectador, Aficionado (500), Entendido (2.500), Crítico (10.000) y Leyenda (50.000). El ranking ordena a todo el mundo por sus kudos.',
    links: [{ label: 'Tus kudos', to: '/tus-kudos' }, { label: 'Ranking', to: '/ranking' }],
  },
  {
    id: 'adn',
    title: 'Tu ADN cultural',
    paragraphs: [
      'Es el resumen de tus gustos: tus géneros, tu década y si puntúas más alto o más bajo que los demás. Se calcula con tus notas y aparece cuando has valorado 10 títulos.',
    ],
    links: [{ label: 'Tu ADN', to: getProfileTabPath('dna') }],
  },
  {
    id: 'almas-gemelas',
    title: 'Almas gemelas',
    paragraphs: [
      'Compara tus notas con las de otras personas y te dice con quién coincides más. Hacen falta al menos 5 títulos valorados por los dos.',
      'Está desactivado hasta que tú lo actives, y solo salen personas que también lo han activado. Pide tu fecha de nacimiento, que no se enseña a nadie: quien tiene de 14 a 17 años y los adultos no se ven entre sí.',
    ],
    links: [{ label: 'Ver tus almas gemelas', to: '/almas-gemelas' }],
  },
  {
    id: 'conexiones',
    title: 'Conexiones y mensajes',
    paragraphs: [
      'Si te interesa una de tus almas gemelas, pulsa «Conectar». Solo se entera si también quiere conectar contigo: entonces quedáis conectados y podéis escribiros. Nadie más puede mandarte mensajes.',
      'Puedes romper una conexión o bloquear a alguien cuando quieras, y no se le avisa.',
    ],
    links: [{ label: 'Tus conexiones', to: '/conexiones' }, { label: 'Mensajes', to: '/mensajes' }],
  },
  {
    id: 'importar',
    title: 'Importar tus notas',
    paragraphs: [
      'Si ya puntúas en IMDb, Letterboxd o TMDB, trae tus notas en vez de empezar de cero. También vale un archivo CSV de otra web, con hasta 10.000 filas. Antes de guardar nada ves lo que hemos encontrado y desmarcas lo que no quieras.',
      'Importar no cambia las notas que ya tengas en Kudos, y lo que venga sin nota va a tu wishlist. Los títulos importados no dan kudos uno a uno: la recompensa es la de tu primera importación.',
    ],
    links: [{ label: 'Importar notas', to: '/importar' }],
  },
  {
    id: 'listas',
    title: 'Listas y wishlist',
    paragraphs: [
      'La wishlist es lo que tienes pendiente. Solo la ves tú; con tus conexiones puedes compartir las coincidencias, si lo activáis los dos.',
      'Las listas son selecciones tuyas, de hasta 100 títulos cada una. Nacen privadas, y puedes hacerlas públicas o visibles solo para quien tenga el enlace.',
    ],
    links: [{ label: 'Tu wishlist', to: '/wishlist' }, { label: 'Mis listas', to: '/mis-listas' }],
  },
  {
    id: 'privacidad',
    title: 'Qué ven los demás de ti',
    paragraphs: [
      'Donde participas se ve siempre tu nombre de usuario y, si la has puesto, tu foto: en el ranking, con tus kudos y tu nivel; en tus comentarios, y en tus reseñas, con tu nota. En los títulos que propongas sale tu nombre.',
      'El resto lo decides tú, y empieza desactivado: el perfil público (con tu biografía, tus insignias, tus mejores notas, tus reseñas y tus listas públicas; quien te siga verá también tus valoraciones nuevas), tu ADN dentro de él y que tus conexiones vean tus notas. En «Almas gemelas» se ven tu foto, vuestra afinidad y algunos títulos en los que coincidís.',
      'Si creas un enlace para comparar gustos, quien lo abra verá tu nombre, tu foto y cuántos títulos has valorado. Con su cuenta verá también vuestra afinidad y algunos títulos que has valorado, con tu nota en los que coincidís o discrepáis.',
      'Tu correo, tu ciudad y tu fecha de nacimiento no se enseñan nunca.',
    ],
    links: [
      { label: 'Elegir qué compartes', to: getSettingsPath('sharing') },
      { label: 'Política de privacidad', to: '/privacidad' },
    ],
  },
];

// Solo si el servidor las envía, y eso lo dice a quien ha entrado. Va la última: llega tarde y no mueve las demás.
const PUSH_SECTION = {
  id: 'notificaciones',
  title: 'Notificaciones',
  paragraphs: [
    'Kudos puede avisarte en tu móvil o tu ordenador, aunque esté cerrado, cuando conectas con alguien, cuando te escribe una de tus conexiones y cuando se estrena algo que tienes pendiente. De un mensaje, el aviso dice quién es, no lo que pone.',
    'Se activan en cada dispositivo y eliges de qué te avisamos. Al cerrar sesión se desactivan. Si la sesión caduca, suelen volver a activarse cuando entras con la misma cuenta, y en «Ajustes» puedes comprobarlo. En el iPhone y el iPad solo funcionan con Kudos instalado, desde iOS 16.4.',
  ],
  links: [{ label: 'Activar las notificaciones', to: getSettingsPath('notifications') }],
};

// Explica Kudos a quien aún no tiene cuenta y a quien quiere saber qué hace cada función.
const HowItWorksPage = () => {
  const location = useLocation();
  const isAuthenticated = useSessionStore(selectIsAuthenticated);
  const { data: publicKey } = usePushPublicKey({ enabled: isAuthenticated });
  useDocumentMeta({ title: GUIDE_TITLE, description: GUIDE_DESCRIPTION });

  return (
    <div className="flex w-full flex-col gap-12">
      <PageHeader
        title="Cómo funciona"
        highlight="Kudos"
        subtitle="Puntúa lo que ves, juegas y visitas, encuentra qué viene después y conoce a gente con tus gustos."
      />

      {(publicKey ? [...SECTIONS, PUSH_SECTION] : SECTIONS).map(({ id, title, paragraphs, facts, closing, links }) => (
        <PageSection key={id} id={id} title={title}>
          <div className="flex max-w-prose flex-col gap-3 text-body leading-relaxed text-ink">
            {paragraphs.map((text) => <p key={text}>{text}</p>)}
            {facts && (
              <ul className="list-disc space-y-1 pl-5">
                {facts.map((text) => <li key={text}>{text}</li>)}
              </ul>
            )}
            {closing && <p>{closing}</p>}
          </div>
          <div className="flex flex-wrap gap-2">
            {links.map(({ label, to }) => (
              <Button key={to} as={Link} to={to} variant="secondary">{label}</Button>
            ))}
          </div>
        </PageSection>
      ))}

      {!isAuthenticated && (
        <PageSection id="crear-cuenta" title="Empieza a votar">
          <p className="max-w-prose text-ink">
            El catálogo y el ranking se ven sin cuenta. Para votar y lo demás necesitas una, y tener 14 años o más.
          </p>
          <Button as={Link} to="/register" state={buildAuthLinkState(location)} className="self-start">Crear cuenta</Button>
        </PageSection>
      )}
    </div>
  );
};

export default HowItWorksPage;
