import React from 'react';
import {useLegalPage} from '../../hooks/pages/useLegalPage';
import LegalPageLayout from '../../components/legal/LegalPageLayout.jsx';
import {LEGAL_H2, LEGAL_LINK} from '../../components/legal/legalStyles.js';
import LegalContactEmail from '../../components/legal/LegalContactEmail.jsx';


// Política de privacidad, texto aprobado el 2026-11-01 (la §7, el 2026-12-01; la cuenta, el perfil, la actividad y las importaciones de la §2, «Almas gemelas» y los mensajes privados de la §3, los mensajes de la §5 y «Almas gemelas» de la §9, el 2026-12-22; la afinidad y las notas que ven tus conexiones de la §3 y el consentimiento de la §4, el 2026-12-23). Los datos que completa el titular fuera del código van como <LegalPending>.
const PrivacyPage = () => {
  const {state} = useLegalPage();
  const email = <LegalContactEmail email={state.contactEmail} isLoading={state.isLoading}/>;

  return (
    <LegalPageLayout title="Política de privacidad">
      <section>
        <h2 className={LEGAL_H2}>1. Responsable del tratamiento</h2>
        <p>David Cerdán Valero.</p>
        <p className="mt-2">Contacto: {email}</p>
      </section>

      <section>
        <h2 className={LEGAL_H2}>2. Qué datos tratamos</h2>
        <ul className="list-disc pl-5">
          <li>
            Datos de la cuenta: nombre de usuario, contraseña y código de recuperación (los dos guardados
            con <i>hash</i>) y la fecha en que aceptaste esta política. No pedimos correo electrónico.
          </li>
          <li>
            Datos del perfil que decidas rellenar: correo electrónico, avatar, biografía, ciudad, fecha de nacimiento e
            intereses. El correo solo lo ves tú y la administración. No enviamos correos: sirve para iniciar sesión con
            él y para identificarte si nos escribes.
          </li>
          <li>
            Tu actividad: votos y valoraciones, <i>wishlist</i>, comentarios y reseñas, listas, kudos, reportes que envíes,
            notificaciones, conexiones, mensajes privados, personas a las que sigues o bloqueas y valoraciones que importes
            de otros servicios.
          </li>
          <li>
            Importaciones: si subes un archivo, lo leemos para copiar tus notas y no lo guardamos. Si conectas tu cuenta
            de TMDB, leemos tus notas y tu lista de pendientes una sola vez y después retiramos el permiso. El detalle de
            la importación se borra al terminar o, si la dejas a medias, a los 7 días.
          </li>
          <li>
            Datos técnicos: la dirección IP, que aparece en los registros (<i>logs</i>) del servidor y se usa para limitar
            el número de peticiones.
          </li>
        </ul>
      </section>

      <section>
        <h2 className={LEGAL_H2}>3. Para qué los usamos</h2>
        <p>
          Para prestar el servicio (cuenta, votaciones, rankings, recomendaciones a partir de tus votos y notificaciones
          dentro de la aplicación), moderar el contenido (reportes) y mantener la seguridad. No hay publicidad, no
          vendemos tus datos y no usamos analítica de terceros.
        </p>
        <p className="mt-2">
          Comparamos tus valoraciones con las de otras personas para calcular vuestra afinidad. La usamos para
          recomendarte títulos, sin decirte nunca de quién vienen, y para enseñarte en cada ficha la nota media de las
          personas afines a ti. Esa media es aproximada, solo aparece si han valorado el título 5 o más y no dice quiénes
          ni cuántas son. Tus notas cuentan de la misma forma en la media que ven otras personas.
        </p>
        <p className="mt-2">
          Solo apareces ante otras personas en «Almas gemelas» si lo activas, y puedes desactivarlo cuando quieras.
        </p>
        <p className="mt-2">
          Tus conexiones solo ven tus notas, con tu nombre, si activas «Mis conexiones pueden ver mis notas», y puedes
          desactivarlo cuando quieras.
        </p>
        <p className="mt-2">
          La administración solo lee los mensajes privados que alguien reporta, con los inmediatamente anteriores y
          posteriores para entender el contexto.
        </p>
      </section>

      <section>
        <h2 className={LEGAL_H2}>4. Base legal</h2>
        <p>
          Para tu cuenta y tu actividad, la ejecución del servicio que solicitas al registrarte (art. 6.1.b RGPD). Para
          los registros (<i>logs</i>) del servidor y los límites de peticiones, el interés legítimo (art. 6.1.f RGPD) en
          la seguridad del servicio y la prevención de abusos.
        </p>
        <p className="mt-2">
          Para «Almas gemelas», «Qué vemos juntos», enseñar tus notas a tus conexiones y los enlaces de comparación, tu
          consentimiento (art. 6.1.a RGPD), que puedes retirar en cualquier momento.
        </p>
      </section>

      <section>
        <h2 className={LEGAL_H2}>5. Cuánto tiempo los conservamos</h2>
        <p>
          Mientras tu cuenta exista. Puedes pedir que se suprima escribiendo al correo de contacto ({email}).
        </p>
        <ul className="mt-2 list-disc pl-5">
          <li>
            Registros del servidor: se rotan por tamaño (hasta 3 ficheros de 10 MB), así que solo se conservan los más
            recientes.
          </li>
          <li>
            Notificaciones dentro de la app, contadas desde que se envían: las leídas, 90 días; las no leídas, 180 días;
            los avisos de que hemos retirado u ocultado un contenido tuyo, leídos o no, 12 meses, para que puedas
            reclamar.
          </li>
          <li>
            Mensajes privados: mientras exista la conexión. Si uno de los dos la rompe, la conversación deja de verse y se
            borra a los 30 días. Si borras tu cuenta, la otra persona conserva la conversación, sin tu nombre ni tu
            avatar, hasta que la borre o borre su cuenta.
          </li>
          <li>Mensajes reportados: la copia que acompaña al reporte, 12 meses.</li>
          <li>Registro de auditoría de moderación (acciones sobre reportes): 30 días.</li>
          <li>Copias de seguridad (base de datos e imágenes): 7 días.</li>
        </ul>
      </section>

      <section>
        <h2 className={LEGAL_H2}>6. Encargados del tratamiento</h2>
        <p>
          Vercel (alojamiento de la web) y OVH (servidor de la API y de la base de datos). No cedemos tus datos a
          terceros. Vercel, que aloja el frontend, tiene sede en EE. UU., por lo que su tratamiento puede implicar una
          transferencia internacional de datos; se ampara en las garantías del Marco de Privacidad de Datos UE-EE. UU.
          y, en su caso, en las cláusulas contractuales tipo de la Comisión Europea.
        </p>
      </section>

      <section>
        <h2 className={LEGAL_H2}>7. Servicios de terceros que carga tu navegador</h2>
        <p>
          Al abrir la ficha de un destino, tu navegador descarga el mapa (las teselas) directamente de los servidores de
          la Fundación OpenStreetMap (<code>tile.openstreetmap.org</code>), que reciben tu dirección IP y los datos
          técnicos de cualquier petición web (navegador y página de origen). Solo ocurre en las fichas con mapa. La
          Fundación OpenStreetMap, con sede en el Reino Unido (país con decisión de adecuación de la Comisión Europea),
          trata esos datos según su{' '}
          <a
            href="https://osmfoundation.org/wiki/Privacy_Policy"
            target="_blank"
            rel="noopener noreferrer"
            className={LEGAL_LINK}
          >
            política de privacidad
          </a>.
        </p>
        <p className="mt-2">
          La tipografía de la web se sirve desde nuestro propio servidor: no se contacta con Google ni con otros
          proveedores de fuentes.
        </p>
      </section>

      <section>
        <h2 className={LEGAL_H2}>8. Tus derechos</h2>
        <p>
          Puedes ejercer los derechos de acceso, rectificación, supresión, oposición, limitación y portabilidad
          escribiendo al correo de contacto ({email}). También puedes reclamar ante la{' '}
          <a
            href="https://www.aepd.es"
            target="_blank"
            rel="noopener noreferrer"
            className={LEGAL_LINK}
          >
            Agencia Española de Protección de Datos
          </a>.
        </p>
      </section>

      <section>
        <h2 className={LEGAL_H2}>9. Edad mínima</h2>
        <p>Para registrarte debes tener 14 años o más (edad de consentimiento digital en España).</p>
        <p className="mt-2">
          Para usar «Almas gemelas» pedimos la fecha de nacimiento. Las personas de 14 a 17 años y las adultas no aparecen
          entre sí ni pueden conectar.
        </p>
      </section>

      <section>
        <h2 className={LEGAL_H2}>10. Cookies y almacenamiento local</h2>
        <p>
          No usamos cookies de terceros ni analítica. Usamos solo cookies propias y técnicas, necesarias para que la web
          funcione, por lo que no requieren tu consentimiento:
        </p>
        <ul className="mt-2 list-disc pl-5">
          <li>
            <strong>Sesión</strong> (<code>kudos-session</code>): te mantiene conectado y caduca a las 2 horas sin
            actividad.
          </li>
          <li>
            <strong><code>XSRF-TOKEN</code></strong>: protege los formularios frente a peticiones falsificadas. Caduca
            con la sesión.
          </li>
          <li>
            <strong>Recordarme</strong> (<code>remember_web_…</code>): solo si marcas «Recordarme» al iniciar sesión;
            dura 30 días.
          </li>
        </ul>
        <p className="mt-2">
          Mientras dura la sesión, el servidor guarda tu dirección IP y el tipo de navegador para gestionarla y por
          seguridad, también si no has iniciado sesión.
        </p>
        <p className="mt-2">
          En el almacenamiento local del navegador (<code>localStorage</code>) guardamos tus datos básicos de usuario,
          para mostrar la interfaz, y el tema que elijas.
        </p>
      </section>

      <p className="text-small text-ink-muted">
        Última actualización: 23 de diciembre de 2026.
      </p>
    </LegalPageLayout>
  );
};

export default PrivacyPage;
