import { useState } from 'react';
import FilterSelect from '@/components/filter-select';
import { useJson } from '@/hooks/use-json';

type Option = { key: string; title: string | null };

/** Bộ lọc theo REQ ID: chỉ tải danh sách mã khi mở ô, chọn được theo cả tên */
export default function RequirementFilter({
    project,
    value,
    onChange,
}: {
    project: string;
    value: string;
    onChange: (value: string) => void;
}) {
    const [opened, setOpened] = useState(false);
    const { data, failed } = useJson<Option[]>(
        opened ? `/projects/${project}/requirements/options?linked=1` : null,
    );
    // chưa tải thì vẫn hiện mã đang lọc
    const list = data ?? (value ? [{ key: value, title: null }] : []);

    return (
        <FilterSelect
            id="f-req"
            searchable
            label="REQ ID"
            value={value}
            options={list.map((r) => ({
                value: r.key,
                label: r.key,
                note: r.title ?? undefined,
            }))}
            loading={opened && data === null && !failed}
            onOpen={() => setOpened(true)}
            onChange={onChange}
        />
    );
}
