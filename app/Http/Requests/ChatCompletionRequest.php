<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class ChatCompletionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'model' => ['nullable', 'string', 'max:150'],
            'messages' => ['required', 'array', 'min:1'],
            'messages.*.role' => ['required', 'string', 'in:system,developer,user,assistant,tool'],
            'messages.*.content' => ['required'],
            'temperature' => ['nullable', 'numeric', 'min:0', 'max:2'],
            'top_p' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'max_tokens' => ['nullable', 'integer', 'min:1', 'max:128000'],
            'max_completion_tokens' => ['nullable', 'integer', 'min:1', 'max:128000'],
            'presence_penalty' => ['nullable', 'numeric', 'min:-2', 'max:2'],
            'frequency_penalty' => ['nullable', 'numeric', 'min:-2', 'max:2'],
            'reasoning_effort' => ['nullable', 'string', 'in:low,medium,high'],
            'stream' => ['nullable', 'boolean'],
            'stop' => ['nullable'],
            'seed' => ['nullable', 'integer'],
            'response_format' => ['nullable', 'array'],
            'tools' => ['nullable', 'array'],
            'tool_choice' => ['nullable'],
            'user' => ['nullable', 'string', 'max:128'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'error' => [
                'message' => $validator->errors()->first(),
                'type' => 'invalid_request_error',
                'param' => array_key_first($validator->errors()->toArray()),
                'code' => 'validation_error',
                'details' => $validator->errors()->toArray(),
            ],
        ], 422));
    }
}
