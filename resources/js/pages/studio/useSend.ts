import { useT } from '@/lib/i18n';
import { router } from '@inertiajs/react';
import { useState } from 'react';

/**
 * One small change on Digital Studio (a status, a note, taking a request). The page stays where it is, and a failure
 * stays next to the control that caused it. Returning false stops Inertia from showing the raw error page.
 */
export function useSend() {
    const t = useT();
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const send = (method: 'put' | 'post', url: string, data: Record<string, string | number | null> = {}, onSuccess?: () => void) => {
        const failed = () => {
            setError(t('studio.errors.save_failed'));
            return false;
        };

        router[method](url, data, {
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                setBusy(true);
                setError(null);
            },
            onSuccess,
            onError: (errors) => setError(Object.values(errors)[0] ?? t('studio.errors.save_failed')),
            onHttpException: failed,
            onNetworkError: failed,
            onFinish: () => setBusy(false),
        });
    };

    return { busy, error, send };
}
