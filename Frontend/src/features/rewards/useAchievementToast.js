import { createElement, useEffect, useRef } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import toast from 'react-hot-toast';
import { useNotifications } from '../notifications/useNotificationQueries.js';
import { USER_KEYS } from '../profile/useUserQueries.js';
import AchievementToast from './AchievementToast.jsx';
import { getLatestDate, getNewAchievements } from './achievements.js';

const TOAST_DURATION = 6000;

/**
 * Celebra los niveles y las insignias que llegan con la web abierta. Una insignia puede ganarse por lo que hace otra
 * persona o en segundo plano, así que no se sabe por la respuesta de una acción, sino por los avisos de la campana.
 * `isPaused` lo retrasa mientras un modal taparía el toast.
 */
export const useAchievementToast = ({ isPaused }) => {
  const queryClient = useQueryClient();
  // Los pide la campana, que solo está con sesión.
  const { data: response } = useNotifications({ enabled: false });
  const notifications = response?.data;
  // Fecha del último aviso ya visto: los que había al entrar no se celebran.
  const seenUntil = useRef(null);

  useEffect(() => {
    if (!notifications) {
      seenUntil.current = null;
      return;
    }
    if (seenUntil.current !== null && isPaused) return;

    const achievements = seenUntil.current === null ? [] : getNewAchievements(notifications, seenUntil.current);
    seenUntil.current = getLatestDate(notifications, seenUntil.current ?? '');
    if (achievements.length === 0) return;

    toast(createElement(AchievementToast, { notifications: achievements }), { duration: TOAST_DURATION });
    queryClient.invalidateQueries({ queryKey: USER_KEYS.profile });
  }, [notifications, isPaused, queryClient]);
};
