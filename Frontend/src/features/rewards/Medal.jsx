import clsx from 'clsx';
import {
  Award, BookmarkCheck, CalendarCheck, ChevronsUp, Gem, Globe, HeartHandshake, ListChecks, PenLine, Shapes,
} from 'lucide-react';
import { twMerge } from '../../lib/twMerge.js';

// Por clave de insignia, y `level` para el aviso de un nivel nuevo.
const ICONS = {
  all_rounder: Shapes,
  globetrotter: Globe,
  fine_pen: PenLine,
  curator: ListChecks,
  treasure_hunter: Gem,
  promise_kept: BookmarkCheck,
  soulmate: HeartHandshake,
  constant: CalendarCheck,
  level: ChevronsUp,
};

// Medalla decorativa de una insignia o de un nivel: siempre va junto a su nombre. Sin conseguir, en gris y a trazos.
const Medal = ({ name, isEarned = true, className }) => {
  // La API puede traer una insignia posterior a esta versión de la web.
  const Icon = ICONS[name] ?? Award;

  return (
    <span
      aria-hidden="true"
      className={twMerge(clsx(
        'grid h-12 w-12 shrink-0 place-items-center rounded-full',
        isEarned ? 'bg-kudos text-on-kudos' : 'border-2 border-dashed border-line-strong text-ink-muted',
        className,
      ))}
    >
      <Icon size={22} />
    </span>
  );
};

export default Medal;
