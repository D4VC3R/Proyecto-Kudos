import { Download } from 'lucide-react';
import Button from '../../components/ui/Button.jsx';
import Card from '../../components/ui/Card.jsx';

// Sección «Instalar Kudos» de «Ajustes». `method` y `onInstall` son los de `useInstall`.
const InstallCard = ({ method, onInstall }) => (
  <Card className="flex flex-col gap-4 p-6 md:p-8">
    <p className="text-small text-ink-muted">
      Abre Kudos desde tu pantalla de inicio o tu lista de aplicaciones, en su propia ventana. Necesita conexión a
      internet, como en el navegador.
    </p>
    {method === 'prompt' ? (
      <div>
        <Button variant="secondary" icon={Download} onClick={onInstall}>
          Instalar Kudos
        </Button>
      </div>
    ) : (
      <p className="text-small text-ink">
        En el iPhone y el iPad, abre el menú «Compartir» del navegador y elige «Añadir a pantalla de inicio».
      </p>
    )}
  </Card>
);

export default InstallCard;
