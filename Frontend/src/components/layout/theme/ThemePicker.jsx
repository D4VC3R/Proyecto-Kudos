import { useId } from 'react';
import { Moon, Sun } from 'lucide-react';
import { twMerge } from '../../../lib/twMerge.js';
import { useTheme } from './useTheme.js';
import { centerOf, runThemeTransition } from './themeTransition.js';
import { ICON_BUTTON } from '../../ui/styles.js';

// Acento y lienzo claros de cada paleta, para su muestra. Van aquí y no en el CSS porque son colores de otra
// paleta distinta de la que está activa.
const PALETTE_OPTIONS = [
  { value: 'azulejo', label: 'Azulejo', accent: '#2342C2', canvas: '#F5F7FB' },
  { value: 'original', label: 'Original', accent: '#B93815', canvas: '#FAF7F2' },
  { value: 'taquilla', label: 'Taquilla', accent: '#17694C', canvas: '#F3F6F3' },
  { value: 'videoclub', label: 'Videoclub', accent: '#B0175F', canvas: '#FAF7FA' },
];

const MODE_OPTIONS = [
  { value: 'light', label: 'Claro', icon: Sun },
  { value: 'dark', label: 'Oscuro', icon: Moon },
];

const OPTION = twMerge(ICON_BUTTON, 'h-11 w-11 aria-checked:border-ink');

const Swatch = ({ canvas, accent }) => (
  <span
    aria-hidden="true"
    className="h-5 w-5 rounded-full border border-line-strong"
    style={{ background: `linear-gradient(135deg, ${canvas} 0 50%, ${accent} 50%)` }}
  />
);

// Selector de paleta y de modo, en el pie: dos grupos de radios que se manejan con las flechas del teclado.
const ThemePicker = () => {
  const { palette, mode, isDark, setPalette, setMode } = useTheme();
  // Quien no ha elegido modo ve el de su dispositivo: se marca ese.
  const shownMode = isDark ? 'dark' : 'light';
  const titleId = useId();

  const choosePalette = (value) => {
    if (value !== palette) runThemeTransition('palette', () => setPalette(value));
  };
  const chooseMode = (value, e) => {
    if (value !== mode) runThemeTransition('theme', () => setMode(value), centerOf(e.currentTarget));
  };

  // Radios agrupados: ↓/→ pasa al siguiente y ↑/← al anterior (en círculo); Inicio y Fin, a los extremos.
  const handleGroupKeyDown = (e) => {
    const radios = [...e.currentTarget.querySelectorAll('[role="radio"]')];
    const index = radios.indexOf(document.activeElement);
    if (index === -1) return;

    let target;
    if (e.key === 'ArrowRight' || e.key === 'ArrowDown') target = (index + 1) % radios.length;
    else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') target = (index - 1 + radios.length) % radios.length;
    else if (e.key === 'Home') target = 0;
    else if (e.key === 'End') target = radios.length - 1;
    else return;

    e.preventDefault();
    radios[target].focus();
    radios[target].click();
  };

  const optionProps = (checked, label) => ({
    type: 'button',
    role: 'radio',
    'aria-label': label,
    title: label,
    'aria-checked': checked,
    // Solo el activo entra por Tab; entre los demás se pasa con las flechas.
    tabIndex: checked ? 0 : -1,
    className: OPTION,
  });

  // El foco va a los radios, no al grupo: las flechas se escuchan en él porque burbujean.
  const groupProps = { role: 'radiogroup', onKeyDown: handleGroupKeyDown };

  return (
    <div className="flex flex-wrap items-center gap-x-2">
      <p id={titleId} className="text-caption font-semibold uppercase tracking-wider text-kicker">Tema</p>

      <div className="flex">
        <div {...groupProps} aria-labelledby={titleId} className="flex">
          {PALETTE_OPTIONS.map(({ value, label, accent, canvas }) => (
            <button key={value} {...optionProps(palette === value, label)} onClick={() => choosePalette(value)}>
              <Swatch canvas={canvas} accent={accent} />
            </button>
          ))}
        </div>
        <div {...groupProps} aria-label="Modo" className="ml-2 flex border-l border-line pl-2">
          {MODE_OPTIONS.map(({ value, label, icon: Icon }) => (
            <button key={value} {...optionProps(shownMode === value, label)} onClick={(e) => chooseMode(value, e)}>
              <Icon size={20} aria-hidden="true" />
            </button>
          ))}
        </div>
      </div>
    </div>
  );
};

export default ThemePicker;
