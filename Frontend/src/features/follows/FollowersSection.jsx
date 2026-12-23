import React, { useState } from 'react';
import { UserCircle } from 'lucide-react';
// Componentes
import Button from '../../components/ui/Button.jsx';
import Pagination from '../../components/ui/Pagination.jsx';
import SectionHead from '../../components/ui/SectionHead.jsx';
import StorageImage from '../../components/ui/StorageImage.jsx';
import UserLink from '../../components/ui/UserLink.jsx';
// Hooks
import { useRemovableList } from '../../hooks/useRemovableList.js';
import { useRemoveFollower } from './useFollowMutations.js';
import { useFollowers } from './useFollowQueries.js';

// Quién sigue al dueño del perfil. Solo la ve él.
const FollowersSection = () => {
  const [page, setPage] = useState(1);
  const { data: response, isPlaceholderData, isError } = useFollowers(page);
  const { contentRef, markRemoved } = useRemovableList({ response, isPlaceholderData, page, setPage });
  const { mutate: removeFollower, isPending: isRemoving, variables: removingId } = useRemoveFollower();
  const followers = response?.data;

  return (
    <section aria-labelledby="profile-followers" className="flex flex-col gap-4">
      <SectionHead id="profile-followers" title="Tus seguidores" />
      <p className="text-small text-ink-muted">Solo tú ves esta lista. Si quitas a alguien, no se lo decimos.</p>
      <div ref={contentRef} tabIndex={-1} className="focus:outline-hidden">
        {isError && <p role="alert" className="text-small text-danger">No se ha podido cargar la lista. Recarga la página.</p>}
        {followers?.length === 0 && <p className="text-small text-ink">Todavía no te sigue nadie.</p>}
        {followers?.length > 0 && (
          <ul className="flex flex-col divide-y divide-line">
            {followers.map((follower) => (
              <li key={follower.id} className="flex items-center gap-3 py-3">
                <div className="h-10 w-10 shrink-0 overflow-hidden rounded-full bg-line text-ink-muted">
                  <StorageImage src={follower.avatar} alt="" className="h-full w-full" fallbackIcon={UserCircle} />
                </div>
                <span className="min-w-0 flex-1 wrap-break-word text-small font-semibold text-ink">
                  <UserLink username={follower.username}>{follower.name}</UserLink>
                </span>
                <Button
                  variant="secondary"
                  aria-label={`Quitar a ${follower.name} de tus seguidores`}
                  isLoading={isRemoving && removingId === follower.id}
                  onClick={() => removeFollower(follower.id, { onSuccess: () => markRemoved(follower) })}
                >
                  Quitar
                </Button>
              </li>
            ))}
          </ul>
        )}
        <Pagination meta={response?.meta} onPageChange={setPage} />
      </div>
    </section>
  );
};

export default FollowersSection;
