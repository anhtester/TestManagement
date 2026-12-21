<?php

namespace App\Http\Requests;

use App\Ingest\PushPayload;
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
        return PushPayload::rules();
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($problem = PushPayload::problem($this->payload())) {
                $validator->errors()->add('body', $problem);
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
