import Checkbox from '../../components/ui/Checkbox.jsx';

// Casillas `platform` con las plataformas de vídeo, para el formulario que las guarda.
const PlatformsFieldset = ({ providers, selectedIds }) => (
  <>
    <p className="text-small text-ink-muted">
      Marca las que usas y, al explorar películas y series, podrás ver solo lo que está en ellas por suscripción o
      gratis. Solo lo ves tú.
    </p>

    <fieldset>
      <legend className="sr-only">Plataformas que usas</legend>
      <div className="grid gap-x-6 gap-y-4 sm:grid-cols-2 lg:grid-cols-3">
        {providers.map(({ id, name }) => (
          <Checkbox key={id} label={name} name="platform" value={id} defaultChecked={selectedIds.includes(id)} />
        ))}
      </div>
    </fieldset>
  </>
);

export default PlatformsFieldset;
