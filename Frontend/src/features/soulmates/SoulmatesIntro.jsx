import { useForm } from 'react-hook-form';
import { Calendar } from 'lucide-react';
// Componentes
import Button from '../../components/ui/Button.jsx';
import Card from '../../components/ui/Card.jsx';
import FormErrorAnnouncer from '../../components/ui/FormErrorAnnouncer.jsx';
import Input from '../../components/ui/Input.jsx';
import SoulmatesNotice from './SoulmatesNotice.jsx';
// Hooks
import { useToggleSoulmates } from './useSoulmateMutations.js';

/**
 * Qué es «Almas gemelas», qué verán los demás y el formulario para activarla.
 *
 * @param {object} props
 * @param {string | null} props.birthdate Fecha de nacimiento del perfil (`Y-m-d`).
 * @param {'h2' | 'h3'} [props.titleAs] Nivel de sus títulos.
 */
const SoulmatesIntro = ({ birthdate, titleAs: Title = 'h2' }) => {
  const { register, handleSubmit, setError, formState: { errors, submitCount } } = useForm({
    defaultValues: { birthdate: birthdate ?? '' },
  });
  const { mutate: activate, isPending } = useToggleSoulmates({ setError });

  return (
    <Card className="flex max-w-reading flex-col gap-6 p-6 md:p-8">
      <div className="flex flex-col gap-2">
        <Title className="font-display text-h3 text-ink">Cómo funciona</Title>
        <p className="text-ink">
          Comparamos tus votos con los de otras personas y te enseñamos a las que más coinciden contigo, si también lo han
          activado: vuestra afinidad en cada categoría y algunos títulos que os han gustado a los dos.
        </p>
        <p className="text-ink">Ahora está desactivado: no apareces ante nadie.</p>
      </div>

      <SoulmatesNotice titleAs={Title} />

      {/* Sin `noValidate`: el navegador avisa de una fecha vacía o a medio escribir. */}
      <form
        onSubmit={handleSubmit((data) => activate({ ...data, soulmates_enabled: true }))}
        className="flex flex-col items-start gap-5"
      >
        <Input
          label="Fecha de nacimiento"
          type="date"
          icon={Calendar}
          autoComplete="bday"
          required
          registration={register('birthdate')}
          error={errors.birthdate}
          hint="No se la enseñamos a nadie. Sirve para que menores y mayores de edad no aparezcan entre sí."
          disabled={isPending}
          className="w-full"
          inputClassName="max-w-60"
        />
        <Button type="submit" isLoading={isPending}>Activar «Almas gemelas»</Button>
        <FormErrorAnnouncer errors={errors} submitCount={submitCount} />
      </form>
    </Card>
  );
};

export default SoulmatesIntro;
