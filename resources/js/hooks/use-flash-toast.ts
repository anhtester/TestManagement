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

            const { undo, link } = data;
            toast[data.type](
                createElement(CodeText, { text: data.message }),
                undo
                    ? {
                          // đủ lâu để kịp đọc rồi bấm
                          duration: 10000,
                          action: {
                              label: undo.label,
                              onClick: () =>
                                  router.post(
                                      undo.url,
                                      {},
                                      { preserveScroll: true },
                                  ),
                          },
                      }
                    : link
                      ? {
                            action: {
                                label: link.label,
                                onClick: () => router.visit(link.url),
                            },
                        }
                      : undefined,
            );
        });
    }, []);
}
