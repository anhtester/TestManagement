import {
    KeyboardSensor,
    MouseSensor,
    TouchSensor,
    useSensor,
    useSensors,
} from '@dnd-kit/core';
import type { Announcements, UniqueIdentifier } from '@dnd-kit/core';
import { sortableKeyboardCoordinates } from '@dnd-kit/sortable';
import { useT } from '@/lib/i18n';

/** Kéo bằng chuột, chạm giữ, hoặc bàn phím; kèm lời đọc cho trình đọc màn hình theo ngôn ngữ đang dùng */
export function useTicketDrag(name: (id: UniqueIdentifier) => string) {
    const t = useT();
    const sensors = useSensors(
        // đi quá vài điểm ảnh mới là kéo, để bấm vào thẻ vẫn mở ticket
        useSensor(MouseSensor, { activationConstraint: { distance: 6 } }),
        // chạm giữ, để vuốt cuộn trang bình thường
        useSensor(TouchSensor, {
            activationConstraint: { delay: 220, tolerance: 8 },
        }),
        useSensor(KeyboardSensor, {
            coordinateGetter: sortableKeyboardCoordinates,
        }),
    );
    const say =
        (key: string) =>
        ({
            active,
            over,
        }: {
            active: { id: UniqueIdentifier };
            over?: { id: UniqueIdentifier } | null;
        }) =>
            over === null
                ? undefined
                : t(key, {
                      key: name(active.id),
                      over: over ? name(over.id) : '',
                  });
    const announcements: Announcements = {
        onDragStart: say('tickets.drag_start'),
        onDragOver: say('tickets.drag_over'),
        onDragEnd: say('tickets.drag_end'),
        onDragCancel: say('tickets.drag_cancel'),
    };

    return {
        sensors,
        accessibility: {
            announcements,
            screenReaderInstructions: { draggable: t('tickets.drag_help') },
        },
    };
}
