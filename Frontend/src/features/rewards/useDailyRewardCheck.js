import { useEffect, useState, useRef } from 'react';
import { useNotifications } from '../notifications/useNotificationQueries.js';
import { useClaimDailyReward } from '../profile/useUserMutations.js';
import { useSessionStore } from '../../store/useSessionStore.js';

const useDailyRewardCheck = () => {
  const [rewardData, setRewardData] = useState(null);
  // Al cerrar se conservan los datos: el modal sigue montado y cerrado, para que se vea su animación de salida en
  // lugar de desaparecer de golpe al desmontarse.
  const [isRewardOpen, setIsRewardOpen] = useState(false);

  const user = useSessionStore((state) => state.user);
  // El modal taparía el código de recuperación que tiene que guardar quien acaba de registrarse.
  const hasUnsavedCode = useSessionStore((state) => state.recoveryCode !== null);
  const { mutateAsync: claimDailyReward } = useClaimDailyReward();
  // La recompensa puede traer un nivel o una insignia, y `useAchievementToast` solo celebra lo que no estaba en la
  // primera lista de avisos: se cobra cuando ya ha llegado, o ha fallado.
  const { isFetched: areNotificationsFetched } = useNotifications({ enabled: false });

  // Candado ligado al ID del usuario para evitar llamadas duplicadas en la misma sesión
  const checkedUserId = useRef(null);

  useEffect(() => {
    if (!user?.id || !areNotificationsFetched || hasUnsavedCode) return;

    const isAlreadyCheckedInSession = checkedUserId.current === user.id;
    const todayClientDate = new Date().toLocaleDateString('en-CA');
    const hasClaimedToday = user.last_login_streak_date === todayClientDate;

    if (isAlreadyCheckedInSession || hasClaimedToday) return;

    checkedUserId.current = user.id;

    // La respuesta se trata en la promesa de mutateAsync y no en los callbacks de mutate: esos solo se ejecutan si el
    // observador de useMutation sigue suscrito, y el doble montaje de StrictMode lo da de baja antes de la respuesta.
    claimDailyReward().then(
      ({ data, meta }) => {
        if (data?.status === 'claimed') {
          setRewardData({
            kudos: meta.kudos_awarded,
            baseKudos: meta.base_kudos,
            multiplier: meta.multiplier,
            streak: data.streak,
            isNewRecord: meta.is_new_record,
            isCritical: meta.is_critical
          });
          setIsRewardOpen(true);
        }
      },
      () => {
        // El toast de error ya lo muestra useBaseMutation; se suelta el candado para poder reintentar.
        checkedUserId.current = null;
      }
    );

  }, [user?.id, user?.last_login_streak_date, areNotificationsFetched, hasUnsavedCode, claimDailyReward]);

  const closeRewardModal = () => setIsRewardOpen(false);

  return { rewardData, isRewardOpen, closeRewardModal };
};

export default useDailyRewardCheck;
