<?php

namespace App\Http\Requests;

use App\Ingest\JsonDocument;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** Khung của một lô ghi qua API. Lỗi ở từng dòng do JsonDocument báo theo dòng, không làm hỏng cả lô. */
class PushRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // quyền do middleware token và IngestService kiểm
    }

    protected function prepareForValidation(): void
    {
        $kb = (int) config('ingest.api.max_kb');
        abort_if(strlen((string) $this->getContent()) > $kb * 1024, 413, __('api.too_large', ['kb' => $kb]));
        abort_unless($this->isJson(), 415, __('api.json_only'));
    }

    /** @return array<string, mixed> */
    public function validationData(): array
    {
        return [...$this->payload(), 'idempotency_key' => $this->idempotencyKey()];
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'agent' => ['nullable', 'string', 'max:50'],
            'model' => ['nullable', 'string', 'max:100'],
            'modules' => ['array', 'list', 'max:50'],
            'modules.*.prefix' => ['required', 'string', 'max:30', 'regex:/^[A-Z][A-Z0-9]*$/'],
            'modules.*.name' => ['nullable', 'string', 'max:255'],
            'modules.*.folder' => ['nullable', 'string', 'max:100'],
            'stories' => ['array', 'list'],
            'requirements' => ['array', 'list'],
            'test_cases' => ['array', 'list'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $unknown = array_diff(array_keys($this->payload()), ['agent', 'model', 'modules', ...JsonDocument::LISTS]);
            $rows = array_sum(array_map(fn ($list) => count($this->payload()[$list] ?? []), JsonDocument::LISTS));

            if ($unknown !== []) {
                $validator->errors()->add('body', __('ingest.unknown_field', ['fields' => implode(', ', $unknown)]));
            } elseif ($rows === 0) {
                $validator->errors()->add('body', __('api.empty'));
            } elseif ($rows > config('ingest.api.max_rows')) {
                $validator->errors()->add('body', __('api.too_many_rows', ['max' => config('ingest.api.max_rows'), 'count' => $rows]));
            }
        }];
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        // lấy từ JSON gốc: validated() bỏ mất trường lạ trong từng dòng, mà trường lạ phải báo lỗi
        return $this->json()->all();
    }

    public function idempotencyKey(): ?string
    {
        $key = $this->header('Idempotency-Key');

        return is_string($key) && trim($key) !== '' ? trim($key) : null;
    }
}
