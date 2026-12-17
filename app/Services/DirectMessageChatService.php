<?php

namespace App\Services;

use App\Models\DmConversation;
use App\Models\DmMessage;
use App\Models\Profile;
use App\Services\Groups\GroupPrivacyService;
use Illuminate\Support\Collection;

class DirectMessageChatService
{
    public const SOFTWARE = ['lemmy', 'piefed'];

    public const NAMES = ['lemmy' => 'Lemmy', 'piefed' => 'PieFed'];

    /**
     * @param  Collection<int, Profile>  $others
     */
    public function partner(DmConversation $conversation, Collection $others, bool $lookup = true): ?Profile
    {
        if ($conversation->isGroup() || $others->count() !== 1) {
            return null;
        }

        $recipient = $others->first();

        if (! $recipient instanceof Profile || $recipient->domain === null || $recipient->status !== null) {
            return null;
        }

        $last = DmMessage::query()
            ->where('conversation_id', $conversation->id)
            ->where('profile_id', $recipient->id)
            ->whereNotNull('ap_type')
            ->orderByDesc('id')
            ->value('ap_type');

        if ($last !== null) {
            return $last === 'ChatMessage' ? $recipient : null;
        }

        return in_array($this->software($recipient, $lookup), self::SOFTWARE, true) ? $recipient : null;
    }

    public function software(Profile $profile, bool $lookup = true): ?string
    {
        $domain = strtolower((string) $profile->domain);

        if ($domain === '') {
            return null;
        }

        $name = InstanceService::software($domain) ?: GroupPrivacyService::cachedSoftware($domain);

        if (! $name && $lookup) {
            $name = GroupPrivacyService::software($domain)['name'] ?? null;
        }

        return is_string($name) && $name !== '' ? strtolower($name) : null;
    }

    public static function name(?string $software): ?string
    {
        return $software === null ? null : (self::NAMES[$software] ?? ucfirst($software));
    }
}
