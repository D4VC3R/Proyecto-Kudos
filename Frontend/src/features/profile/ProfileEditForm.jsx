import React, {useState} from 'react';
import {zodResolver} from '@hookform/resolvers/zod';
import {Save, MapPin, Calendar, AtSign, Lock, Mail, Image as ImageIcon} from 'lucide-react';
import {getAgeGroup} from './ageGroup.js';
import {profileSchema, USERNAME_FORMAT} from '../../lib/schemas';
import {WISHLIST_MATCHES_LABEL, WISHLIST_MATCHES_NOTICE} from '../connections/watchTogether.js';
//  Componentes
import Card from '../../components/ui/Card.jsx';
import Input from '../../components/ui/Input.jsx';
import Textarea from '../../components/ui/Textarea.jsx';
import Checkbox from '../../components/ui/Checkbox.jsx';
import Button from '../../components/ui/Button.jsx';
import ConfirmModal from '../../components/ui/ConfirmModal.jsx';
import FormErrorAnnouncer from '../../components/ui/FormErrorAnnouncer.jsx';
// Hooks
import {useForm} from 'react-hook-form';
import {useUpdateProfile} from './useUserMutations';

// El campo de fecha nativo usa el idioma del navegador; debajo se repite en español.
const BIRTHDATE_FORMAT = new Intl.DateTimeFormat('es-ES', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' });
const formatBirthdate = (value) => {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(value ?? '')) return null;
  const date = new Date(`${value}T00:00:00Z`);
  return Number.isNaN(date.getTime()) ? null : BIRTHDATE_FORMAT.format(date);
};

const ProfileEditForm = ({profile}) => {
  const {register, handleSubmit, setError, watch, formState: {errors, submitCount}} = useForm({
    resolver: zodResolver(profileSchema),
    defaultValues: {
      avatar: '',
      biography: profile?.biography || '',
      city: profile?.city || '',
      birthdate: profile?.birthdate || '',
      email: profile?.email || '',
      username: profile?.username || '',
      is_public: Boolean(profile?.is_public),
      show_dna: Boolean(profile?.show_dna),
      wishlist_matches_enabled: Boolean(profile?.wishlist_matches_enabled),
      ratings_visible_to_connections: Boolean(profile?.ratings_visible_to_connections),
    }
  });

  const updateProfile = useUpdateProfile({setError});
  const {isPending} = updateProfile;
  // Los datos que esperan confirmación, o null.
  const [unconfirmed, setUnconfirmed] = useState(null);

  const birthdateText = formatBirthdate(watch('birthdate'));

  // Los dos sirven para iniciar sesión: la API pide la contraseña si cambian, sin distinguir mayúsculas.
  const [email, username] = watch(['email', 'username']);
  const changesLogin = email.trim().toLowerCase() !== (profile?.email ?? '')
    || username.trim().toLowerCase() !== (profile?.username ?? '');

  const onSubmit = (data) => {
    const payload = {
      ...data,
      avatar: data.avatar || null,
      biography: data.biography || null,
      city: data.city || null,
      birthdate: data.birthdate || null,
      email: data.email || null,
      is_public: data.is_public,
    };

    // La API desactiva «Almas gemelas» en los dos casos. Con menos de 14 años no guarda nada: no hay qué confirmar.
    const ageGroup = getAgeGroup(payload.birthdate);
    const changesAgeGroup = ageGroup !== null && ageGroup !== getAgeGroup(profile?.birthdate);
    if (profile?.soulmates_enabled && (!payload.birthdate || changesAgeGroup)) {
      setUnconfirmed(payload);
    } else {
      updateProfile.mutate(payload);
    }
  };

  return (
    <Card className="w-full flex-1 p-6 md:p-8">
      <h2 className="font-display text-h2 text-ink mb-6">
        Editar perfil
      </h2>

      {/* Sin `noValidate`: una fecha a medio borrar llega vacía con `validity.badInput`, Zod la acepta como
          «sin fecha» y se borraría la guardada; la validación nativa para el envío. */}
      <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-5">
        <Input
          label="URL del avatar"
          type="url"
          icon={ImageIcon}
          placeholder="https://ejemplo.com/avatar.jpg"
          registration={register('avatar')}
          error={errors.avatar}
          disabled={isPending}
        />

        <Textarea
          label="Biografía"
          rows={4}
          placeholder="Cuéntanos un poco sobre ti..."
          registration={register('biography')}
          error={errors.biography}
          disabled={isPending}
        />

        <div className="grid grid-cols-1 md:grid-cols-2 gap-5">
          <Input
            label="Ciudad"
            type="text"
            icon={MapPin}
            placeholder="Ej. Madrid"
            registration={register('city')}
            error={errors.city}
            disabled={isPending}
          />

          <div>
            <Input
              label="Fecha de nacimiento"
              type="date"
              icon={Calendar}
              registration={register('birthdate')}
              error={errors.birthdate}
              hint="Si la borras, o si pasas de menor a mayor de edad o al revés, se desactiva «Almas gemelas» y se rompen tus conexiones. Entre menor y mayor de edad solo puedes cambiar una vez."
              disabled={isPending}
            />
            {birthdateText && (
              <p data-birthdate-hint className="mt-1 text-caption text-ink-muted">{birthdateText}</p>
            )}
          </div>
        </div>

        <Input
          label="Correo electrónico (opcional)"
          type="email"
          icon={Mail}
          autoComplete="email"
          autoCorrect="off"
          autoCapitalize="none"
          spellCheck={false}
          registration={register('email')}
          error={errors.email}
          hint="Solo lo ves tú y la administración. No enviamos correos: sirve para iniciar sesión con él."
          disabled={isPending}
        />

        <h3 className="font-display text-h3 text-ink">Perfil público</h3>

        <Input
          label="Nombre de usuario"
          type="text"
          icon={AtSign}
          placeholder="tu_nombre"
          autoComplete="nickname"
          autoCorrect="off"
          autoCapitalize="none"
          spellCheck={false}
          registration={register('username')}
          error={errors.username}
          hint={USERNAME_FORMAT}
          disabled={isPending}
        />

        <Checkbox
          label="Hacer público mi perfil"
          description="Cualquiera podrá ver en /u/tu_nombre tu avatar, tu biografía, tus mejores notas por categoría, tus listas públicas, tus reseñas y cuántos seguidores tienes. Quien te siga verá también tus valoraciones nuevas. Tu correo, tu ciudad y tu fecha de nacimiento nunca se muestran."
          registration={register('is_public')}
          error={errors.is_public}
          disabled={isPending}
        />

        <Checkbox
          label="Mostrar mi ADN"
          description="Si tu perfil es público, enseñará también tu reparto por categoría, tus géneros favoritos, tu década preferida, tu nota media frente a la de la comunidad y tu opinión más a contracorriente."
          registration={register('show_dna')}
          error={errors.show_dna}
          disabled={isPending}
        />

        <h3 className="font-display text-h3 text-ink">Conexiones</h3>

        <Checkbox
          label={WISHLIST_MATCHES_LABEL}
          description={WISHLIST_MATCHES_NOTICE}
          registration={register('wishlist_matches_enabled')}
          error={errors.wishlist_matches_enabled}
          disabled={isPending}
        />

        <Checkbox
          label="Mis conexiones pueden ver mis notas"
          description="En la ficha de cada título que hayas valorado, tus conexiones verán tu nombre y tu nota."
          registration={register('ratings_visible_to_connections')}
          error={errors.ratings_visible_to_connections}
          disabled={isPending}
        />

        {changesLogin && (
          <Input
            label="Contraseña actual"
            type="password"
            icon={Lock}
            autoComplete="current-password"
            registration={register('password', {shouldUnregister: true})}
            error={errors.password}
            hint="Hace falta para cambiar el correo o el nombre de usuario."
            disabled={isPending}
          />
        )}

        <div className="flex justify-end mt-4 pt-4 border-t border-line">
          <Button
            type="submit"
            isLoading={isPending}
            variant="primary"
            icon={Save}
          >
            Guardar cambios
          </Button>
        </div>

        <FormErrorAnnouncer errors={errors} submitCount={submitCount} />
      </form>

      <ConfirmModal
        isOpen={unconfirmed !== null}
        onClose={() => setUnconfirmed(null)}
        title="¿Guardar y desactivar «Almas gemelas»?"
        confirmText="Guardar y desactivar"
        actionStyle="danger"
        mutation={updateProfile}
        variables={unconfirmed}
      >
        {unconfirmed?.birthdate
          ? 'Con esta fecha pasas de menor a mayor de edad, o al revés, y eso solo se puede cambiar una vez.'
          : 'Sin tu fecha de nacimiento no puedes usar «Almas gemelas».'}
        {' '}Dejarás de aparecer ante otras personas y se romperán tus conexiones. Si lo activas de nuevo, tendréis que volver a
        conectar. No se lo diremos a nadie.
      </ConfirmModal>
    </Card>
  );
};

export default ProfileEditForm;