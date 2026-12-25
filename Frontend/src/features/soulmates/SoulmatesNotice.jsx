import { Link } from 'react-router-dom';
import Button from '../../components/ui/Button.jsx';

/** Qué ven los demás de quien activa «Almas gemelas». Aviso aprobado por el titular: se publica literal. */
const SoulmatesNotice = ({ titleAs: Title = 'h2' }) => (
  <div className="flex flex-col gap-2">
    <Title className="font-display text-h3 text-ink">Qué verán los demás</Title>
    <p className="text-ink">
      Otras personas con gustos parecidos verán tu nombre de usuario, tu avatar, vuestra afinidad y algunos títulos en
      los que coincidís. Si tu perfil es público, también verán tu biografía y un enlace a tu perfil. No verán el resto
      de tus votos ni tu wishlist. Puedes desactivarlo cuando quieras.
    </p>
    <p className="text-small text-ink-muted">
      Más información en la <Button as={Link} to="/privacidad" variant="link">política de privacidad</Button>.
    </p>
  </div>
);

export default SoulmatesNotice;
