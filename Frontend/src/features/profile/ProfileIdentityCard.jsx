import clsx from 'clsx';
import { User as UserIcon } from 'lucide-react';
import { twMerge } from '../../lib/twMerge.js';
import { hasText } from '../../lib/text.js';
import Card from '../../components/ui/Card.jsx';
import Chip from '../../components/ui/Chip.jsx';
import KudosBadge from '../../components/ui/KudosBadge.jsx';
import StorageImage from '../../components/ui/StorageImage.jsx';
import LevelProgress from '../rewards/LevelProgress.jsx';

// La misma tarjeta en /profile y en el perfil público, donde el nombre es el h1.
const ProfileIdentityCard = ({ username, avatar, biography, email, level, nextLevel, kudos, isAdmin, headingAs: Heading = 'h2', className, children }) => (
  <Card data-identity-card className={twMerge(clsx('flex flex-col gap-4 p-6', className))}>
    <div className="flex min-w-0 items-center gap-4">
      <div className="h-20 w-20 shrink-0 overflow-hidden rounded-full border border-line bg-canvas text-ink-muted">
        <StorageImage src={avatar} alt="" className="h-full w-full" fallbackIcon={UserIcon} />
      </div>
      <div className="min-w-0">
        <Heading className="wrap-break-word font-display text-h2 text-ink">{username}</Heading>
        {level && <Chip className="mt-1.5 text-ink">Nivel {level.number} · {level.name}</Chip>}
      </div>
    </div>

    {email && <p className="text-small text-ink-muted break-all">{email}</p>}

    {(kudos != null || isAdmin) && (
      <div className="flex flex-wrap items-center gap-2">
        {kudos != null && <KudosBadge value={kudos} size="lg" />}
        {isAdmin && <Chip>Admin</Chip>}
      </div>
    )}

    <LevelProgress nextLevel={nextLevel} />

    {hasText(biography) && <p className="whitespace-pre-line text-ink">{biography}</p>}

    {children && <div className="relative flex flex-wrap items-center gap-3">{children}</div>}
  </Card>
);

export default ProfileIdentityCard;
