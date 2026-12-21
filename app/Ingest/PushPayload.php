<?php

namespace App\Ingest;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Khung của một lô ghi, dùng chung cho REST API và MCP. Lỗi ở từng dòng do JsonDocument báo theo dòng. */
class PushPayload
{
    /** @return array<string, list<string>> */
    public static function rules(): array
    {
        return [
            'agent' => ['nullable', 'string', 'max:50'],
            'model' => ['nullable', 'string', 'max:100'],
            'modules' => ['array', 'list', 'max:50'],
            'modules.*.prefix' => ['required', 'string', 'max:30', 'regex:/^[A-Z][A-Z0-9]*$/'],
            'modules.*.name' => ['nullable', 'string', 'max:255'],
            'modules.*.folder' => ['nullable', 'string', 'max:100'],
            ...array_fill_keys(array_keys(JsonDocument::LISTS), ['array', 'list']),
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * Vấn đề của cả lô (trường lạ, lô trống, quá nhiều dòng), null nếu nhận được.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function problem(array $payload): ?string
    {
        $lists = array_keys(JsonDocument::LISTS);
        $unknown = array_diff(array_keys($payload), ['agent', 'model', 'modules', ...$lists]);
        $rows = array_sum(array_map(fn (string $list) => count($payload[$list] ?? []), $lists));
        $max = (int) config('ingest.api.max_rows');

        return match (true) {
            $unknown !== [] => (string) __('ingest.unknown_field', ['fields' => implode(', ', $unknown)]),
            $rows === 0 => (string) __('api.empty'),
            $rows > $max => (string) __('api.too_many_rows', ['max' => $max, 'count' => $rows]),
            default => null,
        };
    }

    /**
     * Kiểm cả khung, dùng khi không đi qua PushRequest.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function validate(array $payload, ?string $key = null): void
    {
        $kb = (int) config('ingest.api.max_kb');
        $fail = fn (string $message) => throw ValidationException::withMessages(['body' => $message]);

        if (strlen((string) json_encode($payload)) > $kb * 1024) {
            $fail(__('api.too_large', ['kb' => $kb]));
        }

        Validator::validate([...$payload, 'idempotency_key' => $key], self::rules());

        if ($problem = self::problem($payload)) {
            $fail($problem);
        }
    }
}
