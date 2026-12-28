import Card from '../../components/ui/Card.jsx';
import SharingSwitch from './SharingSwitch.jsx';

/** Tarjeta con interruptores de lo que se comparte, por su clave en `SHARING_SETTINGS`. */
const SharingSwitches = ({ settings }) => (
  <Card className="divide-y divide-line px-6 py-2 md:px-8">
    {settings.map((setting) => (
      <div key={setting} className="py-4">
        <SharingSwitch setting={setting} />
      </div>
    ))}
  </Card>
);

export default SharingSwitches;
