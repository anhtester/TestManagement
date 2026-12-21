import type { ComboboxOption } from '@/components/ui/combobox';

type Someone = {
    id: number;
    name: string;
    email?: string;
    avatar?: string | null;
    roles?: string[];
};

/** Vai trò · email: để biết đúng người khi tên ngắn hoặc trùng nhau */
export function personNote(
    person: Someone,
    t: (key: string) => string,
): string {
    return [
        ...(person.roles ?? []).map((role) => t(`roles.${role}`)),
        person.email,
    ]
        .filter(Boolean)
        .join(' · ');
}

/** Một người trong ô chọn: ảnh, tên, dòng phụ là vai trò và email */
export function personOption(
    person: Someone,
    t: (key: string) => string,
): ComboboxOption {
    return {
        value: String(person.id),
        label: person.name,
        note: personNote(person, t),
        avatar: person.avatar ?? null,
    };
}
