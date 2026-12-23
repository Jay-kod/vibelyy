<?php

namespace App\Http\Requests\Installation;

use Illuminate\Foundation\Http\FormRequest;

class ReportAppInstallationRequest extends FormRequest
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
            'installation_id' => ['required', 'uuid'],
            'platform' => ['required', 'string', 'in:android,ios,web'],
            'app_version' => ['required', 'string', 'max:32'],
        ];
    }
}
