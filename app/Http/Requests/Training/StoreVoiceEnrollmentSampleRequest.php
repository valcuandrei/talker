<?php

namespace App\Http\Requests\Training;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rules\File;

class StoreVoiceEnrollmentSampleRequest extends FormRequest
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
                'required',
                File::types(['wav', 'mp3', 'm4a', 'webm', 'ogg', 'mp4', 'mpeg'])->max(25 * 1024),
            ],
            'name' => ['nullable', 'string', 'max:255'],
            'voice_profile_id' => ['nullable', 'integer', 'exists:voice_profiles,id'],
        ];
    }

    /**
     * @return array{audio: UploadedFile, name: string|null, voice_profile_id: int|null}
     */
    public function enrollmentPayload(): array
    {
        $validated = $this->validated();

        return [
            'audio' => $this->file('audio'),
            'name' => $validated['name'] ?? null,
            'voice_profile_id' => $validated['voice_profile_id'] ?? null,
        ];
    }
}
