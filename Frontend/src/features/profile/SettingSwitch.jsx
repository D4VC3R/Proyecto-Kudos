import { useState } from 'react';
import Switch from '../../components/ui/Switch.jsx';
import { useUpdateProfile } from './useUserMutations.js';
import { useProfile } from './useUserQueries.js';

/**
 * Interruptor de un ajuste del perfil. Se guarda al cambiarlo y, si falla, vuelve a donde estaba. No sale hasta que se
 * sabe cómo está.
 *
 * @param {object} props
 * @param {string} props.setting Campo del perfil en la API.
 */
const SettingSwitch = ({ setting, label, description }) => {
  const { data: profile } = useProfile();
  // Lo que se está guardando, o null.
  const [unsaved, setUnsaved] = useState(null);
  const { mutate: updateProfile } = useUpdateProfile({
    successMessage: ({ data }) => `Has ${data[setting] ? 'activado' : 'desactivado'} «${label}».`,
  });

  if (!profile) return null;

  const handleChange = (event) => {
    // Sin desactivarlo mientras se guarda: perdería el foco.
    if (unsaved !== null) return;
    setUnsaved(event.target.checked);
    updateProfile({ [setting]: event.target.checked }, { onSettled: () => setUnsaved(null) });
  };

  return <Switch label={label} description={description} checked={unsaved ?? profile[setting]} onChange={handleChange} />;
};

export default SettingSwitch;
