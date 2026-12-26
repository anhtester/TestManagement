<?php

namespace App\Support;

/** Thiết bị mobile ghi thành một dòng ở ô device của lần chạy; cùng dạng với resources/js/lib/device.ts. */
class MobileDevice
{
    /** Dịch vụ cho thuê thiết bị nhận ra được; nơi khác thì người khai tự gõ tên */
    public const CLOUDS = ['BrowserStack', 'Sauce Labs', 'LambdaTest', 'Applitools'];

    /** @return array<string, list<mixed>> */
    public static function rules(string $prefix): array
    {
        return [
            $prefix => ['nullable', 'array', 'list', 'max:20'],
            "{$prefix}.*.os" => ['required', 'in:Android,iOS'],
            "{$prefix}.*.version" => ['nullable', 'string', 'max:20'],
            "{$prefix}.*.name" => ['required', 'string', 'max:100'],
            "{$prefix}.*.kind" => ['nullable', 'in:virtual,real'],
            "{$prefix}.*.cloud" => ['nullable', 'string', 'max:40'],
        ];
    }

    /** @param  array{os: string, name: string, version?: string|null, kind?: string|null, cloud?: string|null}  $device */
    public static function label(array $device): string
    {
        return implode(' · ', array_filter([
            $device['name'], trim($device['os'].' '.($device['version'] ?? '')),
            match ($device['kind'] ?? null) {
                'real' => 'Real Device', 'virtual' => $device['os'] === 'iOS' ? 'Simulator' : 'Emulator', default => ''
            },
            $device['cloud'] ?? '',
        ], fn (string $part): bool => $part !== ''));
    }
}
