<?php

namespace App\Mail\Concerns;

use App\Models\User;
use App\Services\Email\EmailPreferenceService;
use App\Util\Localization\Localization;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Headers;

trait SentInBulk
{
    protected function unsubscribeUrl(string $list): string
    {
        return EmailPreferenceService::unsubscribeUrl((int) $this->user->id, $list);
    }

    protected function unsubscribeHeaders(string $list): Headers
    {
        return new Headers(text: [
            'List-Unsubscribe' => '<'.$this->unsubscribeUrl($list).'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }

    protected function bulkFrom(): ?Address
    {
        $address = config('instance.emails.from');

        return filled($address) ? new Address((string) $address, (string) config('mail.from.name')) : null;
    }

    protected function useLanguageOf(User $user): void
    {
        $locale = Localization::normalizeLocale($user->language);

        if (in_array($locale, Localization::languages(), true)) {
            $this->locale($locale);
        }
    }
}
