<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Services\AppContentService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SaveAppContentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::ADMIN;
    }

    public function rules(): array
    {
        $notificationRules = [
            'content.notifications' => ['required', 'array:'.implode(',', array_keys(config('app_content.defaults.notifications')))],
        ];

        foreach (array_keys(config('app_content.defaults.notifications')) as $event) {
            $notificationRules["content.notifications.{$event}"] = ['required', 'array:title,body'];
            $notificationRules["content.notifications.{$event}.title"] = ['required', 'string', 'max:100'];
            $notificationRules["content.notifications.{$event}.body"] = ['required', 'string', 'max:500'];
        }

        return array_merge([
            'version' => ['required', 'integer', 'min:1'],
            'content' => ['required', 'array:onboarding,home,help,legal,notifications,feature_flags'],
            'content.onboarding' => ['required', 'array:slides'],
            'content.onboarding.slides' => ['required', 'array', 'min:1', 'max:3'],
            'content.onboarding.slides.*' => ['required', 'array:id,title,description,icon,image_asset_id,image_alt'],
            'content.onboarding.slides.*.id' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9][a-z0-9_-]*$/', 'distinct'],
            'content.onboarding.slides.*.title' => ['required', 'string', 'max:100'],
            'content.onboarding.slides.*.description' => ['required', 'string', 'max:400'],
            'content.onboarding.slides.*.icon' => ['nullable', 'in:depot,price,proof'],
            'content.onboarding.slides.*.image_asset_id' => ['nullable', 'uuid'],
            'content.onboarding.slides.*.image_alt' => ['nullable', 'string', 'max:160'],
            'content.home' => ['required', 'array:announcement'],
            'content.home.announcement' => ['required', 'array:enabled,title,body,image_asset_id,image_alt'],
            'content.home.announcement.enabled' => ['required', 'boolean'],
            'content.home.announcement.title' => ['nullable', 'string', 'max:100'],
            'content.home.announcement.body' => ['nullable', 'string', 'max:400'],
            'content.home.announcement.image_asset_id' => ['nullable', 'uuid'],
            'content.home.announcement.image_alt' => ['nullable', 'string', 'max:160'],
            'content.help' => ['required', 'array:faqs,contact'],
            'content.help.faqs' => ['present', 'array', 'max:20'],
            'content.help.faqs.*' => ['required', 'array:question,answer'],
            'content.help.faqs.*.question' => ['required', 'string', 'max:160'],
            'content.help.faqs.*.answer' => ['required', 'string', 'max:1200'],
            'content.help.contact' => ['required', 'array:phone,email,whatsapp_url'],
            'content.help.contact.phone' => ['nullable', 'string', 'max:32'],
            'content.help.contact.email' => ['nullable', 'email', 'max:255'],
            'content.help.contact.whatsapp_url' => ['nullable', 'url', 'regex:/^https:\/\/(wa\.me|api\.whatsapp\.com)\//i', 'max:255'],
            'content.legal' => ['required', 'array:terms,privacy'],
            'content.legal.terms' => ['required', 'array:title,body'],
            'content.legal.terms.title' => ['required', 'string', 'max:100'],
            'content.legal.terms.body' => ['nullable', 'string', 'max:20000'],
            'content.legal.privacy' => ['required', 'array:title,body'],
            'content.legal.privacy.title' => ['required', 'string', 'max:100'],
            'content.legal.privacy.body' => ['nullable', 'string', 'max:20000'],
            'content.feature_flags' => ['required', 'array:home_announcements,help_center,legal_pages'],
            'content.feature_flags.home_announcements' => ['required', 'boolean'],
            'content.feature_flags.help_center' => ['required', 'boolean'],
            'content.feature_flags.legal_pages' => ['required', 'boolean'],
        ], $notificationRules);
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $content = $this->input('content');
                $state = app(AppContentService::class)->state();

                foreach ($content['onboarding']['slides'] as $index => $slide) {
                    $this->validateImageReference($validator, $state, $slide, "content.onboarding.slides.{$index}");

                    if (blank($slide['icon'] ?? null) && blank($slide['image_asset_id'] ?? null)) {
                        $validator->errors()->add("content.onboarding.slides.{$index}.image_asset_id", 'Choose an illustration or upload an image.');
                    }
                }

                $this->validateImageReference(
                    $validator,
                    $state,
                    $content['home']['announcement'],
                    'content.home.announcement',
                );

                foreach (config('app_content.notification_placeholders') as $event => $allowedTokens) {
                    foreach (['title', 'body'] as $field) {
                        preg_match_all('/\{([a-z][a-z0-9_]*)\}/', $content['notifications'][$event][$field], $matches);

                        foreach ($matches[1] as $token) {
                            if (! in_array($token, $allowedTokens, true)) {
                                $validator->errors()->add(
                                    "content.notifications.{$event}.{$field}",
                                    "The {$token} placeholder is not allowed for this notification.",
                                );
                            }
                        }
                    }
                }

                if ($content['home']['announcement']['enabled']
                    && (blank($content['home']['announcement']['title']) || blank($content['home']['announcement']['body']))) {
                    $validator->errors()->add('content.home.announcement.title', 'An enabled announcement needs a title and body.');
                }
            },
        ];
    }

    private function validateImageReference(Validator $validator, array $state, array $fields, string $prefix): void
    {
        $assetId = $fields['image_asset_id'] ?? null;

        if ($assetId !== null && ! app(AppContentService::class)->hasAsset($state, $assetId)) {
            $validator->errors()->add("{$prefix}.image_asset_id", 'Upload this image again before saving.');
        }

        if ($assetId !== null && blank($fields['image_alt'] ?? null)) {
            $validator->errors()->add("{$prefix}.image_alt", 'Add alternative text for this image.');
        }
    }
}
