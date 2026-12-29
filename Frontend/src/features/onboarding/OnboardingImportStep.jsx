import { Link } from 'react-router-dom';
import Button from '../../components/ui/Button.jsx';
import Card from '../../components/ui/Card.jsx';
import { IMPORT_SERVICES, isImportActive } from '../imports/imports.js';
import { useImports } from '../imports/useImportQueries.js';
import { useProfileDna } from '../profile/useUserQueries.js';
import { formatTitles } from '../../lib/text.js';

const SERVICE_NAMES = new Intl.ListFormat('es').format(
  IMPORT_SERVICES.filter(({ hasTemplate }) => !hasTemplate).map(({ name }) => name),
);

// Paso de importar: lleva a la página de importar notas, que al terminar o al dejarlo devuelve aquí.
const OnboardingImportStep = ({ onNext }) => {
  const { data: imports = [] } = useImports();
  // Al terminar una importación se vuelve a pedir: dice si hace falta la votación rápida.
  const { data: dna, isFetching: isCheckingDna } = useProfileDna();

  const isActive = isImportActive(imports[0]);
  const imported = imports.reduce((sum, { counts }) => sum + counts.imported, 0);
  const next = () => onNext(dna?.missing === 0);

  const getLinkText = () => {
    if (isActive) return 'Seguir con la importación';
    return imported > 0 ? 'Importar más notas' : 'Importar mis notas';
  };

  return (
    <div className="flex flex-col gap-6">
      <Card className="flex flex-col items-start gap-4 p-6 md:p-8">
        {imported > 0 && <p className="font-semibold text-ink">Ya has importado {formatTitles(imported)}.</p>}
        <p className="text-ink">
          Puedes traerlas de {SERVICE_NAMES}, o de cualquier archivo CSV con el título y la nota. En la página de importar
          te decimos cómo se hace en cada sitio.
        </p>
        <p className="text-ink">Con ellas ya sabremos qué recomendarte, y puedes añadir más en cualquier momento.</p>
        <Button as={Link} to="/importar" variant={imported > 0 && !isActive ? 'secondary' : 'primary'}>{getLinkText()}</Button>
      </Card>

      {imported > 0 ? (
        <Button onClick={next} size="lg" isFullWidth isLoading={isCheckingDna}>Continuar</Button>
      ) : (
        <Button onClick={next} variant="ghost" isFullWidth>Saltar</Button>
      )}
    </div>
  );
};

export default OnboardingImportStep;
