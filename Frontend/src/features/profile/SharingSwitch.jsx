import { useState } from 'react';
import Switch from '../../components/ui/Switch.jsx';
import { SHARING_SETTINGS } from './sharingSettings.js';
import { useUpdateProfile } from './useUserMutations.js';
import { useProfile } from './useUserQueries.js';

/**
 * Interruptor de algo que se comparte. Se guarda al cambiarlo y, si falla, vuelve a donde estaba. No sale hasta que se
 * sabe cómo está.
 *
 * @param {object} props
 * @param {keyof typeof SHARING_SETTINGS} props.setting
 */
const SharingSwitch = ({ setting }) => {
  const { label, description } = SHARING_SETTINGS[setting];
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

export default SharingSwitch;
