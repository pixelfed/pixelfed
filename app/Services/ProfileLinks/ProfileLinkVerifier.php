<?php

namespace App\Services\ProfileLinks;

use App\Models\Profile;
use App\Models\ProfileField;
use App\Services\LinkPreviews\LinkPreviewResult;
use App\Services\ProfileFieldService;
use Illuminate\Support\Carbon;

class ProfileLinkVerifier
{
    public const NO_LINK_BACK = 'no_link_back';

    public const UNREACHABLE = 'unreachable';

    public const BLOCKED = 'blocked';

    public function __construct(protected RelMeFetcher $fetcher, protected RelMeParser $parser) {}

    public function verify(Profile $profile, array $extraTargets = [], ?Carbon $staleBefore = null): int
    {
        $targets = ProfileFieldService::targets($profile, $extraTargets);
        $checked = 0;

        $fields = ProfileField::query()
            ->where('profile_id', $profile->id)
            ->whereNotNull('url')
            ->get();

        foreach ($fields as $field) {
            if ($field->checked_at !== null && ! ($staleBefore && $field->checked_at->lt($staleBefore))) {
                continue;
            }

            [$verified, $error] = $this->check($field->url, $targets);
            $url = $field->url;

            ProfileField::query()
                ->whereKey($field->id)
                ->where('url', $url)
                ->update([
                    'checked_at' => now(),
                    'verified_at' => $verified ? ($field->verified_at ?? now()) : ($error === self::UNREACHABLE ? $field->verified_at : null),
                    'check_error' => $error,
                    'updated_at' => now(),
                ]);

            $checked++;
        }

        if ($checked) {
            ProfileFieldService::forget((int) $profile->id);
        }

        return $checked;
    }

    public function check(string $url, array $targets): array
    {
        if ($targets === []) {
            return [false, self::NO_LINK_BACK];
        }

        $page = $this->fetcher->page($url);

        if (is_string($page)) {
            return [false, in_array($page, [LinkPreviewResult::BLOCKED_HOST, LinkPreviewResult::INVALID_URL], true) ? self::BLOCKED : self::UNREACHABLE];
        }

        if ($page['status'] < 200 || $page['status'] >= 300) {
            return [false, self::UNREACHABLE];
        }

        $mime = strtolower(trim(explode(';', (string) $page['type'])[0]));

        if (! in_array($mime, ['text/html', 'application/xhtml+xml'], true)) {
            return [false, self::NO_LINK_BACK];
        }

        foreach ($this->parser->links($page['body'], $page['url'], $page['type']) as $link) {
            $key = ProfileFieldService::matchKey($link);

            if ($key !== null && in_array($key, $targets, true)) {
                return [true, null];
            }
        }

        return [false, self::NO_LINK_BACK];
    }
}
