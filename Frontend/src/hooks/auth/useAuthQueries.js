import { useQuery } from '@tanstack/react-query';
import axiosClient from '../../core/axiosClient.js';
import { isTrustedVerifyUrl } from '../../lib/verifyEmail.js';

export const useVerifyEmail = (verifyUrl) => {
    const isTrusted = isTrustedVerifyUrl(verifyUrl, import.meta.env.VITE_API_URL, window.location.origin);

    return useQuery({
        queryKey: ['verifyEmail', verifyUrl],
        queryFn: () => axiosClient.get(verifyUrl),
        enabled: isTrusted,
        retry: false,
        staleTime: Infinity,
    });
};