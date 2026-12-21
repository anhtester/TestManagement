import { router } from '@inertiajs/react';
import { createElement, useEffect } from 'react';
import { toast } from 'sonner';
import CodeText from '@/components/code-text';
import type { FlashToast } from '@/types/ui';

export function useFlashToast(): void {
    useEffect(() => {
        return router.on('flash', (event) => {
            const flash = (event as CustomEvent).detail?.flash;
            const data = flash?.toast as FlashToast | undefined;

            if (!data) {
                return;
            }

            toast[data.type](createElement(CodeText, { text: data.message }));
        });
    }, []);
}
