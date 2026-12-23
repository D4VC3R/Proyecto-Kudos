import React from 'react';
import { Link } from 'react-router-dom';
import { useForm } from 'react-hook-form';
import { Calendar } from 'lucide-react';
// Componentes
import Button from '../../components/ui/Button.jsx';
import Card from '../../components/ui/Card.jsx';
import FormErrorAnnouncer from '../../components/ui/FormErrorAnnouncer.jsx';
import Input from '../../components/ui/Input.jsx';
// Hooks
import { useToggleSoulmates } from './useSoulmateMutations.js';

/**
 * Qué es «Almas gemelas», qué verán los demás y el formulario para activarla.
 *
 * @param {object} props
 * @param {string | null} props.birthdate Fecha de nacimiento del perfil (`Y-m-d`).
 */
const SoulmatesIntro = ({ birthdate }) => {
  const { register, handleSubmit, setError, formState: { errors, submitCount } } = useForm({
    defaultValues: { birthdate: birthdate ?? '' },
  });
  const { mutate: activate, isPending } = useToggleSoulmates({ setError });

  return (
    <Card className="flex max-w-reading flex-col gap-6 p-6 md:p-8">
      <div className="flex flex-col gap-2">
        <h2 className="font-display text-h3 text-ink">Cómo funciona</h2>
        <p className="text-ink">
          Comparamos tus votos con los de otras personas y te enseñamos a las que más coinciden contigo, si también lo han
          activado: vuestra afinidad en cada categoría y algunos títulos que os han gustado a los dos.
        </p>
        <p className="text-ink">Ahora está desactivado: no apareces ante nadie.</p>
      </div>

      {/* Aviso aprobado por el titular: se publica literal. */}
      <div className="flex flex-col gap-2">
        <h2 className="font-display text-h3 text-ink">Qué verán los demás</h2>
        <p className="text-ink">
          Otras personas con gustos parecidos verán tu nombre de usuario, tu avatar, vuestra afinidad y algunos títulos en
          los que coincidís. Si tu perfil es público, también verán tu biografía y un enlace a tu perfil. No verán el resto
          de tus votos ni tu wishlist. Puedes desactivarlo cuando quieras.
        </p>
        <p className="text-small text-ink-muted">
          Más información en la <Button as={Link} to="/privacidad" variant="link">política de privacidad</Button>.
        </p>
      </div>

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
