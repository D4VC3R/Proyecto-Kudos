import LegalLink from './LegalLink.jsx';
import { useLegalInfo } from './useLegalQueries.js';

// Correo de contacto legal (LEGAL_CONTACT_EMAIL, vía GET /api/legal). Si no está configurado, queda un aviso a la vista.
const LegalContactEmail = () => {
  const { data, isLoading } = useLegalInfo();
  const email = data?.contact_email;

  if (isLoading) return <span>…</span>;
  if (email) return <LegalLink href={`mailto:${email}`}>{email}</LegalLink>;

  return (
    <mark className="rounded-sm bg-warning/15 px-1 font-semibold text-ink ring-1 ring-inset ring-warning/40">
      [Pendiente: correo de contacto legal (LEGAL_CONTACT_EMAIL)]
    </mark>
  );
};

export default LegalContactEmail;
