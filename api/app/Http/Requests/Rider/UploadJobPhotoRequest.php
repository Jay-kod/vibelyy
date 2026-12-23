<?php

namespace App\Http\Requests\Rider;

use App\Enums\PhotoType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class UploadJobPhotoRequest extends FormRequest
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
            'type' => ['required', new Enum(PhotoType::class)],
            'photo' => ['required', 'file', 'image', 'max:10240'],
        ];
    }
}
