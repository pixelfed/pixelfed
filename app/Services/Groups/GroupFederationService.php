<?php

namespace App\Services\Groups;

use App\Federation\ActivityBuilders\GroupActivityBuilder;
use App\Jobs\Federation\DeliverGroupActivity;
use App\Jobs\GroupsPipeline\GroupCompatFanoutPipeline;
use App\Jobs\GroupsPipeline\PrivateGroupFanoutPipeline;
use App\Models\Group;
use App\Models\GroupBlock;
use App\Models\GroupComment;
use App\Models\GroupLike;
use App\Models\GroupMember;
use App\Models\GroupPost;
use App\Models\Instance;
use App\Models\Profile;
use App\Services\ActivityPubFanoutService;
use App\Services\ActorKeyService;
use App\Services\GroupService;
use App\Util\ActivityPub\KeyPair;
use Illuminate\Support\Facades\Log;
use Throwable;

class GroupFederationService
{
    const MODERATOR_ROLES = ['founder', 'admin', 'moderator'];

    const REMOTE_POSTING = ['members', 'anyone'];

    public static function enabled(): bool
    {
        return self::local() || self::remote();
    }

    public static function local(): bool
    {
        return GroupService::enabled()
            && GroupService::federationEnabled()
            && (bool) config_cache('federation.activitypub.enabled');
    }

    public static function remote(): bool
    {
        return GroupService::enabled()
            && GroupService::remoteFederationEnabled()
            && (bool) config_cache('federation.activitypub.enabled');
    }

    public static function federates(?Group $group): bool
    {
        return $group !== null
            && self::local()
            && (bool) $group->local
            && (bool) $group->activitypub
            && ! $group->local_only
            && $group->status === null
            && $group->deleted_at === null
            && (bool) $group->slug;
    }

    public static function sharesContent(?Group $group): bool
    {
        return self::federates($group);
    }

    public static function remotePosting(Group $group): string
    {
        $metadata = is_array($group->metadata) ? $group->metadata : [];
        $value = $metadata['remote_posting'] ?? null;

        return is_string($value) && in_array($value, self::REMOTE_POSTING, true) ? $value : self::REMOTE_POSTING[0];
    }

    public static function blocks(Group $group, Profile $actor): bool
    {
        if (GroupService::isBlocked($group->id, $actor->id)) {
            return true;
        }

        return $actor->domain !== null && self::blocksDomain($group, $actor->domain);
    }

    public static function blocksDomain(Group $group, string $domain): bool
    {
        $instance = Instance::whereDomain(strtolower($domain))->value('id');

        return $instance !== null && GroupBlock::whereGroupId($group->id)
            ->whereIsUser(false)
            ->whereInstanceId($instance)
            ->exists();
    }

    public static function allows(Group $group, Profile $actor, string $ability): bool
    {
        if (! self::sharesContent($group) || $actor->domain === null || self::blocks($group, $actor)) {
            return false;
        }

        $member = GroupMember::whereGroupId($group->id)
            ->whereProfileId($actor->id)
            ->whereJoinRequest(false)
            ->exists();

        $open = $ability !== 'post' && GroupApiService::opensInteractions($group);

        if (! $member && ($group->is_private || (self::remotePosting($group) !== 'anyone' && ! $open))) {
            return false;
        }

        if ($group->is_private && ! GroupPrivacyService::keepsPrivate($actor->domain)) {
            return false;
        }

        return match ($ability) {
            'post' => (bool) GroupService::canPost($group->id, $actor->id),
            'comment' => (bool) GroupService::canComment($group->id, $actor->id),
            'like' => (bool) GroupService::canLike($group->id, $actor->id),
            default => false,
        };
    }

    public static function moderates(Group $group, Profile $actor): bool
    {
        if (! self::federates($group) || $actor->domain === null || self::blocks($group, $actor)) {
            return false;
        }

        return GroupMember::whereGroupId($group->id)
            ->whereProfileId($actor->id)
            ->whereJoinRequest(false)
            ->whereIn('role', self::MODERATOR_ROLES)
            ->exists();
    }

    public static function ensureKeys(Group $group): Group
    {
        if ($group->private_key) {
            return $group;
        }

        $pair = KeyPair::generate();

        Group::query()->whereKey($group->id)
            ->whereNull('private_key')
            ->update([
                'private_key' => $pair['private'],
                'public_key' => $pair['public'],
            ]);

        $fresh = Group::withTrashed()->find($group->id);

        if ($fresh) {
            $group->private_key = $fresh->private_key;
            $group->public_key = $fresh->public_key;
            ActorKeyService::flushLocal($group);
        }

        return $group;
    }

    public static function actor(Group $group): array
    {
        self::ensureKeys($group);
        GroupHandleService::ensure($group);

        $id = GroupActivityBuilder::groupUrl($group);
        $metadata = is_array($group->metadata) ? $group->metadata : [];
        $description = GroupApiService::plain($group->description);

        $actor = [
            '@context' => GroupActivityBuilder::CONTEXT,
            'id' => $id,
            'type' => 'Group',
            'preferredUsername' => $group->slug,
            'name' => $group->name,
            'summary' => $description ? GroupActivityBuilder::html($group, $description) : '',
            'source' => [
                'content' => (string) $description,
                'mediaType' => 'text/markdown',
            ],
            'url' => $id,
            'inbox' => $id.'/inbox',
            'outbox' => $id.'/outbox',
            'followers' => $id.'/followers',
            'featured' => $id.'/featured',
            'moderators' => $id.'/moderators',
            'wall' => $id.'/wall',
            'accessType' => $group->is_private ? 'closed' : 'open',
            'attributedTo' => $id.'/moderators',
            'postingRestrictedToMods' => false,
            'manuallyApprovesFollowers' => (bool) $group->is_private,
            'discoverable' => (bool) $group->discoverable,
            'sensitive' => (bool) $group->is_nsfw,
            'endpoints' => [
                'sharedInbox' => config('app.url').'/f/inbox',
            ],
            'publicKey' => [
                'id' => $group->keyId(),
                'owner' => $id,
                'publicKeyPem' => $group->public_key,
            ],
            'published' => $group->created_at?->toAtomString(),
            'updated' => $group->updated_at?->toAtomString(),
        ];

        foreach (['avatar' => 'icon', 'header' => 'image'] as $kind => $property) {
            if (isset($metadata[$kind]['url']) && is_string($metadata[$kind]['url'])) {
                $actor[$property] = [
                    'type' => 'Image',
                    'url' => $metadata[$kind]['url'],
                ];
            }
        }

        return ActorKeyService::decorateActor($actor, $group);
    }

    public static function webfinger(Group $group): array
    {
        $id = GroupActivityBuilder::groupUrl($group);

        return [
            'subject' => 'acct:'.GroupHandleService::acct($group),
            'aliases' => [$id],
            'links' => [
                [
                    'rel' => 'http://webfinger.net/rel/profile-page',
                    'type' => 'text/html',
                    'href' => $id,
                ],
                [
                    'rel' => 'self',
                    'type' => 'application/activity+json',
                    'href' => $id,
                    'properties' => [
                        'https://www.w3.org/ns/activitystreams#type' => 'Group',
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function moderatorUrls(Group $group): array
    {
        $ids = GroupMember::whereGroupId($group->id)
            ->whereJoinRequest(false)
            ->whereIn('role', self::MODERATOR_ROLES)
            ->orderByRaw("CASE role WHEN 'founder' THEN 0 WHEN 'admin' THEN 1 ELSE 2 END")
            ->orderBy('id')
            ->pluck('profile_id');

        return Profile::query()->whereIn('id', $ids->all())
            ->whereNull('status')
            ->get()
            ->sortBy(fn (Profile $profile) => $ids->search($profile->id))
            ->map(fn (Profile $profile) => (string) $profile->permalink())
            ->values()
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public static function memberInboxes(Group $group): array
    {
        $ids = GroupMember::whereGroupId($group->id)
            ->whereLocalProfile(false)
            ->whereJoinRequest(false)
            ->pluck('profile_id');

        if ($ids->isEmpty()) {
            return [];
        }

        return Profile::query()->whereIn('id', $ids->all())
            ->whereNotNull('domain')
            ->whereNull('status')
            ->get(['id', 'sharedInbox', 'inbox_url'])
            ->map(fn (Profile $profile) => $profile->sharedInbox ?: $profile->inbox_url)
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public static function audience(Group $group): array
    {
        return $group->is_private ? GroupPrivacyService::inboxes($group) : self::memberInboxes($group);
    }

    public static function hasRemoteMembers(Group $group): bool
    {
        return GroupMember::whereGroupId($group->id)
            ->whereLocalProfile(false)
            ->whereJoinRequest(false)
            ->exists();
    }

    public static function deliver(Group $group, array $activity, array $inboxes): void
    {
        $inboxes = array_values(array_unique(array_filter($inboxes, fn ($inbox) => is_string($inbox) && $inbox !== '')));

        if ($inboxes === []) {
            return;
        }

        self::ensureKeys($group);

        foreach (array_chunk($inboxes, ActivityPubFanoutService::chunkSize()) as $chunk) {
            DeliverGroupActivity::dispatch((int) $group->id, $activity, $chunk)
                ->onQueue(ActivityPubFanoutService::queue());
        }
    }

    public static function announce(Group $group, array $activity, array $extra = []): void
    {
        if (! self::sharesContent($group)) {
            return;
        }

        $announce = GroupActivityBuilder::announce($group, $activity);

        if ($group->is_private) {
            PrivateGroupFanoutPipeline::dispatch((int) $group->id, $announce, array_values($extra))
                ->onQueue(ActivityPubFanoutService::queue());

            return;
        }

        self::deliver($group, $announce, [...self::memberInboxes($group), ...$extra]);
    }

    public static function relay(Group $group, array $activity, Profile $sender, ?Profile $recipient = null): void
    {
        self::safely(function () use ($group, $activity, $sender, $recipient) {
            if (! self::sharesContent($group)) {
                return;
            }

            $inboxes = self::audience($group);

            if ($recipient && ! $group->is_private && $recipient->domain !== null && $recipient->status === null) {
                $inboxes[] = $recipient->sharedInbox ?: $recipient->inbox_url;
            }

            $origin = strtolower((string) $sender->domain);
            $inboxes = array_values(array_filter(
                $inboxes,
                fn ($inbox) => is_string($inbox) && strtolower((string) parse_url($inbox, PHP_URL_HOST)) !== $origin
            ));

            self::deliver($group, GroupActivityBuilder::announce($group, $activity), $inboxes);
        });
    }

    public static function answerFollow(Group $group, Profile $follower, string $type, array $follow): void
    {
        if (! self::federates($group) || $follower->domain === null) {
            return;
        }

        self::deliver(
            $group,
            GroupActivityBuilder::answer($group, $type, $follow),
            [$follower->inbox_url ?: $follower->sharedInbox]
        );
    }

    public static function followFor(Group $group, GroupMember $member, Profile $follower): array
    {
        return [
            'id' => $member->activity_id ?: GroupActivityBuilder::groupUrl($group, '#follows/'.$member->id),
            'type' => 'Follow',
            'actor' => (string) $follower->permalink(),
            'object' => GroupActivityBuilder::groupUrl($group),
        ];
    }

    public static function memberApproved(GroupMember $member): void
    {
        self::answerMember($member, 'Accept');
    }

    public static function memberRejected(GroupMember $member): void
    {
        self::answerMember($member, 'Reject');
    }

    public static function memberRemoved(GroupMember $member): void
    {
        self::answerMember($member, 'Reject');
    }

    public static function actorUpdated(Group $group): void
    {
        self::safely(function () use ($group) {
            if (! self::federates($group) || ! self::hasRemoteMembers($group)) {
                return;
            }

            self::deliver($group, GroupActivityBuilder::updateGroup($group, self::actor($group)), self::memberInboxes($group));
        });
    }

    public static function postCreated(Group $group, GroupPost $post): void
    {
        self::safely(function () use ($group, $post) {
            if (! $author = self::localAuthor($post->profile_id)) {
                return;
            }

            $page = GroupActivityBuilder::page($group, $post->fresh() ?? $post, $author);
            self::publish($group, $author, GroupActivityBuilder::create($page), self::outsiders($group, $page));
            self::shareNewPost($group, $page);
        });
    }

    /**
     * @param  array<string, mixed>  $object
     */
    public static function shareNewPost(Group $group, array $object): void
    {
        if (! $group->local || ! self::sharesContent($group)) {
            return;
        }

        GroupCompatFanoutPipeline::dispatch((int) $group->id, $object)->onQueue(ActivityPubFanoutService::queue());
    }

    public static function postUpdated(Group $group, GroupPost $post): void
    {
        self::safely(function () use ($group, $post) {
            if (! $author = self::localAuthor($post->profile_id)) {
                return;
            }

            $page = GroupActivityBuilder::page($group, $post->fresh() ?? $post, $author);
            self::publish($group, $author, GroupActivityBuilder::update($page), self::outsiders($group, $page));
        });
    }

    public static function commentCreated(Group $group, GroupComment $comment): void
    {
        self::safely(function () use ($group, $comment) {
            if (! $author = self::localAuthor($comment->profile_id)) {
                return;
            }

            $note = GroupActivityBuilder::note($group, $comment->fresh() ?? $comment, $author);
            self::publish($group, $author, GroupActivityBuilder::create($note), self::outsiders($group, $note));
        });
    }

    public static function commentUpdated(Group $group, GroupComment $comment): void
    {
        self::safely(function () use ($group, $comment) {
            if (! $author = self::localAuthor($comment->profile_id)) {
                return;
            }

            $note = GroupActivityBuilder::note($group, $comment->fresh() ?? $comment, $author);
            self::publish($group, $author, GroupActivityBuilder::update($note), self::outsiders($group, $note));
        });
    }

    /**
     * @param  array<string, mixed>  $activity
     * @param  array<int, string>  $extra
     */
    protected static function publish(Group $group, Profile $author, array $activity, array $extra = []): void
    {
        $extra = $group->is_private ? [] : $extra;

        if (GroupRemoteService::isRemote($group)) {
            GroupRemoteService::send($group, $author, $activity, $extra);

            return;
        }

        if (self::sharesContent($group)) {
            self::announce($group, $activity, $extra);
        }
    }

    public static function postDeleted(Group $group, GroupPost $post, int $actorId): void
    {
        self::deleted($group, GroupActivityBuilder::postObjectId($group, $post), $actorId, (int) $post->profile_id !== $actorId);
    }

    public static function commentDeleted(Group $group, GroupComment $comment, int $actorId): void
    {
        self::deleted($group, GroupActivityBuilder::commentObjectId($group, $comment), $actorId, (int) $comment->profile_id !== $actorId);
    }

    public static function pinned(Group $group, GroupPost $post, int $actorId, bool $pinned): void
    {
        self::moderated($group, $actorId, fn (Profile $actor) => GroupActivityBuilder::feature($group, GroupActivityBuilder::postObjectId($group, $post), $actor, $pinned));
    }

    public static function locked(Group $group, GroupPost $post, int $actorId, bool $locked): void
    {
        self::moderated($group, $actorId, function (Profile $actor) use ($group, $post, $locked) {
            $lock = GroupActivityBuilder::lock($group, GroupActivityBuilder::postObjectId($group, $post), $actor);

            return $locked ? $lock : GroupActivityBuilder::undo($group, $lock, $actor);
        });
    }

    public static function blocked(Group $group, Profile $target, int $actorId, bool $removeData, ?string $reason): void
    {
        if ($target->domain === null) {
            return;
        }

        self::moderated(
            $group,
            $actorId,
            fn (Profile $actor) => GroupActivityBuilder::block($group, $target, $actor, $removeData, $reason),
            [$target->sharedInbox ?: $target->inbox_url]
        );
    }

    public static function unblocked(Group $group, Profile $target, int $actorId): void
    {
        if ($target->domain === null) {
            return;
        }

        self::moderated(
            $group,
            $actorId,
            fn (Profile $actor) => GroupActivityBuilder::undo($group, GroupActivityBuilder::block($group, $target, $actor, false, null), $actor),
            [$target->sharedInbox ?: $target->inbox_url]
        );
    }

    public static function moderatorChanged(Group $group, GroupMember $member, int $actorId, bool $added): void
    {
        self::safely(function () use ($group, $member, $actorId, $added) {
            $profile = Profile::query()->whereNull('status')->find($member->profile_id);

            if (! $profile) {
                return;
            }

            self::moderated($group, $actorId, fn (Profile $actor) => GroupActivityBuilder::moderator($group, $profile, $actor, $added));
        });
    }

    public static function liked(Group $group, GroupLike $like): void
    {
        self::safely(function () use ($group, $like) {
            if (! $actor = self::localAuthor($like->profile_id)) {
                return;
            }

            self::publish($group, $actor, GroupActivityBuilder::like($group, $like, self::likedObject($group, $like), $actor), self::likedAuthor($group, $like));
        });
    }

    public static function unliked(Group $group, GroupLike $like): void
    {
        self::safely(function () use ($group, $like) {
            if (! $actor = self::localAuthor($like->profile_id)) {
                return;
            }

            $activity = GroupActivityBuilder::like($group, $like, self::likedObject($group, $like), $actor);
            self::publish($group, $actor, GroupActivityBuilder::undo($group, $activity, $actor), self::likedAuthor($group, $like));
        });
    }

    protected static function deleted(Group $group, string $objectId, int $actorId, bool $removal = false): void
    {
        self::safely(function () use ($group, $objectId, $actorId, $removal) {
            if (! $actor = self::localAuthor($actorId)) {
                return;
            }

            if (GroupRemoteService::isRemote($group)) {
                if (! $removal) {
                    GroupRemoteService::send($group, $actor, GroupActivityBuilder::delete($group, $objectId, $actor));
                }

                return;
            }

            if (self::sharesContent($group)) {
                self::announce($group, GroupActivityBuilder::delete($group, $objectId, $actor, $removal ? '' : null));
            }
        });
    }

    /**
     * @param  callable(Profile): array<string, mixed>  $build
     * @param  array<int, string|null>  $extra
     */
    protected static function moderated(Group $group, int $actorId, callable $build, array $extra = []): void
    {
        self::safely(function () use ($group, $actorId, $build, $extra) {
            if (! self::sharesContent($group) || ! $actor = self::localAuthor($actorId)) {
                return;
            }

            self::announce($group, $build($actor), array_values(array_filter($extra)));
        });
    }

    protected static function answerMember(GroupMember $member, string $type): void
    {
        self::safely(function () use ($member, $type) {
            if ($member->local_profile) {
                return;
            }

            $group = Group::query()->find($member->group_id);
            $follower = Profile::query()->find($member->profile_id);

            if (! $group || ! $follower || $follower->domain === null) {
                return;
            }

            self::answerFollow($group, $follower, $type, self::followFor($group, $member, $follower));
        });
    }

    protected static function likedObject(Group $group, GroupLike $like): string
    {
        if ($like->comment_id) {
            $comment = GroupComment::query()->where('group_id', $group->id)->find($like->comment_id);

            return $comment
                ? GroupActivityBuilder::commentObjectId($group, $comment)
                : GroupActivityBuilder::commentUrl($group, $like->comment_id);
        }

        $post = GroupPost::query()->where('group_id', $group->id)->find($like->status_id);

        return $post
            ? GroupActivityBuilder::postObjectId($group, $post)
            : GroupActivityBuilder::postUrl($group, (int) $like->status_id);
    }

    /**
     * @return array<int, string>
     */
    protected static function likedAuthor(Group $group, GroupLike $like): array
    {
        if (GroupDialectService::style($group) === GroupDialectService::THREAD) {
            return [];
        }

        $item = $like->comment_id
            ? GroupComment::query()->where('group_id', $group->id)->find($like->comment_id)
            : GroupPost::query()->where('group_id', $group->id)->find($like->status_id);
        $author = $item ? Profile::query()->whereNotNull('domain')->whereNull('status')->find($item->profile_id) : null;
        $inbox = $author ? ($author->sharedInbox ?: $author->inbox_url) : null;

        return is_string($inbox) && $inbox !== '' ? [$inbox] : [];
    }

    /**
     * @return array<int, string>
     */
    protected static function outsiders(Group $group, array $object): array
    {
        $urls = array_values(array_filter((array) ($object['cc'] ?? []), fn ($url) => is_string($url) && $url !== GroupActivityBuilder::groupUrl($group)));

        if ($urls === []) {
            return [];
        }

        return Profile::query()->whereIn('remote_url', $urls)
            ->whereNotNull('domain')
            ->whereNull('status')
            ->get(['id', 'sharedInbox', 'inbox_url'])
            ->map(fn (Profile $profile) => $profile->sharedInbox ?: $profile->inbox_url)
            ->filter()
            ->values()
            ->all();
    }

    protected static function localAuthor(?int $profileId): ?Profile
    {
        if (! $profileId) {
            return null;
        }

        $profile = Profile::query()->find($profileId);

        return $profile && $profile->domain === null ? $profile : null;
    }

    protected static function safely(callable $callback): void
    {
        try {
            $callback();
        } catch (Throwable $e) {
            Log::warning('GroupFederationService: unable to federate group activity', [
                'exception' => $e::class,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
