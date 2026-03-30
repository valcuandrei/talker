<?php

namespace App\Http\Requests\Training;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rules\File;

class TrainingChatRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'audio' => [
                'nullable',
                'required_without:typed_message',
                File::types(['wav', 'mp3', 'm4a', 'webm', 'ogg', 'mp4', 'mpeg'])->max(25 * 1024),
            ],
            'typed_message' => ['nullable', 'required_without:audio', 'string', 'not_regex:/^\s*$/'],
            'session_id' => ['nullable', 'integer', 'exists:chat_sessions,id'],
            'subject' => ['nullable', 'string', 'max:255'],
            'language_id' => ['nullable', 'integer', 'exists:languages,id'],
            'context_profile_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array{
     *     audio: UploadedFile|null,
     *     typed_message: string|null,
     *     session_id: int|null,
     *     subject: string|null,
     *     language_id: int|null,
     *     context_profile_id: int|null
     * }
     */
    public function conversationPayload(): array
    {
        $validated = $this->validated();

        return [
            'audio' => $this->file('audio'),
            'typed_message' => $validated['typed_message'] ?? null,
            'session_id' => $validated['session_id'] ?? null,
            'subject' => $validated['subject'] ?? null,
            'language_id' => $validated['language_id'] ?? null,
            'context_profile_id' => $validated['context_profile_id'] ?? null,
        ];
    }
}
