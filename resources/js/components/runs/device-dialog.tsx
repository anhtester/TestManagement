import { Plus } from 'lucide-react';
import { useState } from 'react';
import CodeText from '@/components/code-text';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { CLOUDS, deviceLabel, kindName } from '@/lib/device';
import type { Device } from '@/lib/device';
import { useT } from '@/lib/i18n';

const EMPTY: Device = {
    os: 'Android',
    version: '',
    name: '',
    kind: 'virtual',
    cloud: '',
};

/** Khai tay một thiết bị mobile: Android / iOS, phiên bản, máy ảo hay máy thật, chạy ở máy này hay trên device cloud */
export default function DeviceDialog({
    onAdd,
}: {
    onAdd: (label: string) => void;
}) {
    const t = useT();
    const [open, setOpen] = useState(false);
    const [device, setDevice] = useState<Device>(EMPTY);
    const set = (next: Partial<Device>) =>
        setDevice((d) => ({ ...d, ...next }));
    const ready = device.name.trim() !== '' && device.version.trim() !== '';
    const add = () => {
        if (ready) {
            onAdd(deviceLabel(device));
            setDevice(EMPTY);
            setOpen(false);
        }
    };
    const onEnter = (e: React.KeyboardEvent) => {
        // hộp nằm trong form tạo lần chạy: Enter chỉ thêm thiết bị, không gửi cả form
        if (e.key === 'Enter') {
            e.preventDefault();
            add();
        }
    };

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    className="justify-self-start"
                    data-test="add-device"
                >
                    <Plus />
                    {t('devices.add')}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>{t('devices.add')}</DialogTitle>
                <DialogDescription>
                    <CodeText text={t('devices.help')} />
                </DialogDescription>
                <div className="grid items-start gap-5 sm:grid-cols-2">
                    <div className="field">
                        <Label htmlFor="device-os">{t('devices.os')}</Label>
                        <Combobox
                            id="device-os"
                            value={device.os}
                            options={['Android', 'iOS'].map((value) => ({
                                value,
                                label: value,
                            }))}
                            onChange={(os) => set({ os: os as Device['os'] })}
                        />
                    </div>
                    <div className="field">
                        <Label htmlFor="device-version">
                            {t('devices.version')}
                        </Label>
                        <Input
                            id="device-version"
                            maxLength={20}
                            value={device.version}
                            placeholder={device.os === 'iOS' ? '27.0' : '17'}
                            onChange={(e) => set({ version: e.target.value })}
                            onKeyDown={onEnter}
                        />
                    </div>
                    <div className="field sm:col-span-2">
                        <Label htmlFor="device-name">{t('devices.name')}</Label>
                        <Input
                            id="device-name"
                            maxLength={100}
                            value={device.name}
                            placeholder={
                                device.os === 'iOS'
                                    ? 'iPhone 17 Pro Max'
                                    : 'Pixel 10 Pro XL'
                            }
                            onChange={(e) =>
                                // dấu · ngăn các phần khi lưu thành một dòng
                                set({ name: e.target.value.replace(/·/g, ' ') })
                            }
                            onKeyDown={onEnter}
                        />
                    </div>
                    <div className="field">
                        <Label htmlFor="device-kind">{t('devices.kind')}</Label>
                        <Combobox
                            id="device-kind"
                            value={device.kind ?? 'virtual'}
                            options={(['virtual', 'real'] as const).map(
                                (value) => ({
                                    value,
                                    label: kindName(device.os, value),
                                }),
                            )}
                            onChange={(kind) =>
                                set({ kind: kind as Device['kind'] })
                            }
                        />
                    </div>
                    <div className="field">
                        <Label htmlFor="device-cloud">
                            {t('devices.place')}
                        </Label>
                        <Combobox
                            id="device-cloud"
                            value={device.cloud}
                            options={[
                                { value: '', label: t('devices.place_local') },
                                ...CLOUDS.map((value) => ({
                                    value,
                                    label: value,
                                })),
                            ]}
                            onChange={(cloud) =>
                                // máy trên cloud mặc định là máy thật, vẫn đổi lại được
                                set({
                                    cloud,
                                    ...(cloud ? { kind: 'real' } : {}),
                                })
                            }
                        />
                    </div>
                </div>
                <DialogFooter className="gap-2">
                    <Button
                        type="button"
                        variant="neutral"
                        onClick={() => setOpen(false)}
                    >
                        {t('common.cancel')}
                    </Button>
                    <Button
                        type="button"
                        disabled={!ready}
                        data-test="save-device"
                        onClick={add}
                    >
                        <Plus />
                        {t('devices.save')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
