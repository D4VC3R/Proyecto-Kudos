import SettingSwitch from './SettingSwitch.jsx';
import { SHARING_SETTINGS } from './sharingSettings.js';

/**
 * Interruptor de algo que se comparte, con lo que verán los demás.
 *
 * @param {object} props
 * @param {keyof typeof SHARING_SETTINGS} props.setting
 */
const SharingSwitch = ({ setting }) => <SettingSwitch setting={setting} {...SHARING_SETTINGS[setting]} />;

export default SharingSwitch;
