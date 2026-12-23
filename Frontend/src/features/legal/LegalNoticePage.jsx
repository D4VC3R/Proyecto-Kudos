import LegalPageLayout from './LegalPageLayout.jsx';
import LegalSection from './LegalSection.jsx';
import LegalLink from './LegalLink.jsx';
import LegalContactEmail from './LegalContactEmail.jsx';

// Aviso legal, texto aprobado el 2026-11-01.
const LegalNoticePage = () => {
  return (
    <LegalPageLayout title="Aviso legal">
      <LegalSection title="1. Titular">
        <p>David Cerdán Valero.</p>
        <p className="mt-2">Dominio: kudos.dcerdan.es</p>
      </LegalSection>

      <LegalSection title="2. Qué es Kudos">
        <p>
          Proyecto sin ánimo de lucro, Proyecto Final del ciclo de Desarrollo de Aplicaciones Web (IES Paco Mollà). No
          hay publicidad, afiliados ni funciones de pago.
        </p>
      </LegalSection>

      <LegalSection title="3. Contacto">
        <p>
          Punto de contacto: <LegalContactEmail/>. Sirve para
          notificar contenido ilegal (además del botón «Reportar» de comentarios, reseñas y listas, disponible para
          usuarios registrados) y para reclamar una decisión de moderación.
        </p>
      </LegalSection>

      <LegalSection title="4. Contenido de los usuarios y moderación">
        <p>
          Cada usuario es responsable de lo que publica. Los reportes se revisan en una cola de moderación; si se oculta
          o se borra contenido, el autor recibe una notificación con el motivo y cómo reclamar.
        </p>
      </LegalSection>

      <LegalSection title="5. Propiedad intelectual y fuentes de datos">
        <ul className="list-disc pl-5">
          <li>
            Datos de películas y series de TMDB. <span lang="en">This website uses TMDB and the TMDB APIs but is not
            endorsed, certified, or otherwise approved by TMDB.</span>{' '}
            Esta web usa TMDB y sus API, pero TMDB no la respalda, certifica ni aprueba.
          </li>
          <li>
            Descripciones de Wikipedia bajo licencia{' '}
            <LegalLink href="https://creativecommons.org/licenses/by-sa/4.0/deed.es">CC BY-SA 4.0</LegalLink>.
          </li>
          <li>Las portadas son © de sus titulares y se muestran solo para ilustrar las fichas.</li>
          <li>
            El código fuente se publica bajo licencia MIT en{' '}
            <LegalLink href="https://github.com/D4VC3R/Proyecto-Kudos">github.com/D4VC3R/Proyecto-Kudos</LegalLink>.
          </li>
        </ul>
      </LegalSection>

      <LegalSection title="6. Responsabilidad y legislación aplicable">
        <p>
          Kudos se ofrece «tal cual», sin garantías de disponibilidad continua ni de que los datos de las fuentes
          externas o el contenido de los usuarios sean exactos o estén completos; el titular no responde de los daños
          derivados de su uso, salvo en los casos en que la ley no permita excluir esa responsabilidad. Este aviso se
          rige por la legislación española. Cuando el usuario sea consumidor, serán competentes los juzgados y
          tribunales de su domicilio.
        </p>
      </LegalSection>

      <p className="text-small text-ink-muted">
        Última actualización: 1 de noviembre de 2026.
      </p>
    </LegalPageLayout>
  );
};

export default LegalNoticePage;
