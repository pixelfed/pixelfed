<?php

namespace App\Transformer\Api;

use App\Models\Circle;
use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\DmMessage;
use App\Models\FeatureAuthorization;
use App\Models\MediaTag;
use App\Models\ModLog;
use App\Models\Newsroom;
use App\Models\Notification;
use App\Models\StarterKit;
use App\Models\StarterKitItem;
use App\Models\Status;
use App\Models\StoryShare;
use App\Services\AccountService;
use App\Services\CircleService;
use App\Services\CollectionService;
use App\Services\DirectMessageLikeService;
use App\Services\GatedConversationService;
use App\Services\RelationshipService;
use App\Services\RemoteStarterKitService;
use App\Services\StarterKitModerationService;
use App\Services\StatusService;
use App\Services\StoryShareService;
use Illuminate\Support\Str;
use League\Fractal;

class NotificationTransformer extends Fractal\TransformerAbstract
{
    public function transform(Notification $notification): array
    {
        $res = [
            'id' => (string) $notification->id,
            'type' => $this->replaceTypeVerb($notification->action),
            'created_at' => (string) str_replace('+00:00', 'Z', $notification->created_at->format(DATE_RFC3339_EXTENDED)),
        ];

        $n = $notification;

        if ($n->actor_id) {
            $res['account'] = AccountService::get($n->actor_id);
            if ($n->profile_id != $n->actor_id) {
                // Recipient -> actor, so clients can seed the follow button for the actor.
                $res['relationship'] = RelationshipService::get($n->profile_id, $n->actor_id);
            }
        }

        if ($n->item_id && in_array($n->item_type, ['App\Status', Status::class])) {
            $res['status'] = StatusService::get($n->item_id, false)
                ?? GatedConversationService::viewableComment($n->item_id, (int) $n->profile_id)
                ?? CircleService::viewable($n->item_id, (int) $n->profile_id);
        }

        if ($n->item_id && $n->item_type === Circle::class) {
            $circle = CircleService::circle($n->item_id);

            if ($circle) {
                $res['circle'] = [
                    'id' => (string) $circle['id'],
                    'name' => $circle['name'],
                ];
            }
        }

        // Lets a client open the right conversation from the notification
        if ($n->item_id && $n->item_type == DmMessage::class) {
            $message = DmMessage::find($n->item_id);
            if ($message) {
                $res['direct'] = [
                    'conversation_id' => (string) $message->conversation_id,
                    'message_id' => (string) $message->id,
                ];

                if ($n->action === DirectMessageLikeService::ACTION) {
                    $res['direct']['text'] = Str::limit(trim((string) $message->body), 120);
                    $res['direct']['media'] = $message->media()->exists();
                }
            }
        }

        if ($n->item_id && $n->item_type == ModLog::class) {
            $ml = $n->item;
            if ($ml && $ml->object_uid) {
                $res['modlog'] = [
                    'id' => $ml->object_uid,
                    'url' => url('/i/admin/users/'.$ml->object_uid),
                ];
            }
        }

        if ($n->item_id && $n->item_type === Newsroom::class) {
            $post = Newsroom::query()->find($n->item_id);
            if ($post && $post->published_at && ! $post->published_at->isFuture()) {
                $res['newsroom'] = [
                    'id' => (string) $post->id,
                    'title' => (string) $post->title,
                    'url' => $post->permalink(),
                ];
            }
        }

        if ($n->item_id && $n->item_type === CollectionItem::class) {
            $item = CollectionItem::query()->find($n->item_id);
            $collection = $item ? Collection::query()->find($item->collection_id) : null;

            if ($item && $collection) {
                $res['status'] = StatusService::get($item->object_id, false);
                $res['collection'] = [
                    'id' => (string) $collection->id,
                    'title' => $collection->title,
                    'url' => $collection->url(),
                    'remote' => $collection->uri !== null,
                    'domain' => $collection->uri !== null ? parse_url($collection->uri, PHP_URL_HOST) : null,
                    'sensitive' => (bool) $collection->is_nsfw,
                    'previews' => CollectionService::covers($collection, 4),
                ];
            }
        }

        if ($n->item_id && $n->item_type === StarterKitItem::class) {
            $item = StarterKitItem::query()->find($n->item_id);
            $kit = $item ? StarterKit::query()->find($item->starter_kit_id) : null;

            if ($item && $kit && $item->isAccepted()) {
                $faces = StarterKitItem::query()
                    ->where('starter_kit_id', $kit->id)
                    ->where('state', StarterKitItem::STATE_ACCEPTED)
                    ->orderBy('position')
                    ->limit(4)
                    ->pluck('profile_id')
                    ->map(fn ($id) => AccountService::get($id, true))
                    ->filter()
                    ->map(fn (array $account) => ['id' => (string) $account['id'], 'avatar' => $account['avatar'] ?? null])
                    ->values()
                    ->all();

                $res['starter_kit'] = [
                    'id' => (string) $kit->id,
                    'name' => $kit->name,
                    'url' => $kit->url(),
                    'item_id' => (string) $item->id,
                    'faces' => $faces,
                ];
            }
        }

        if ($n->item_id && $n->item_type === FeatureAuthorization::class && $n->action === 'starter_kit') {
            $remoteKit = $this->remoteKit((int) $n->item_id);

            if ($remoteKit !== null) {
                $res['starter_kit'] = $remoteKit;
            }
        }

        if ($n->item_id && $n->item_type === StarterKit::class && in_array($n->action, StarterKitModerationService::ACTIONS, true)) {
            $staff = StarterKitModerationService::present($n);

            if ($staff) {
                $res['starter_kit_staff'] = $staff;
            }
        }

        if ($n->item_id && $n->item_type === StoryShare::class) {
            $share = StoryShareService::present($n);

            if ($share) {
                $res['status'] = StatusService::get($share['status_id'], false);
                $res['story_share'] = $share;
            }
        }

        if ($n->item_id && in_array($n->item_type, ['App\MediaTag', MediaTag::class])) {
            $ml = $n->item;
            if ($ml && $ml->tagged_username) {
                $np = StatusService::get($ml->status_id, false);
                if ($np && isset($np['id'])) {
                    $res['tagged'] = [
                        'username' => $ml->tagged_username,
                        'post_url' => $np['url'],
                        'status_id' => $ml->status_id,
                        'profile_id' => $ml->profile_id,
                    ];
                }
            }
        }

        return $res;
    }

    public function replaceTypeVerb($verb)
    {
        $verbs = [
            'dm' => 'direct',
            'dm.like' => 'direct_like',
            'follow' => 'follow',
            'mention' => 'mention',
            'reblog' => 'share',
            'share' => 'share',
            'like' => 'favourite',
            'comment' => 'comment',
            'admin.user.modlog.comment' => 'modlog',
            'tagged' => 'tagged',
            'story:react' => 'story:react',
            'story:comment' => 'story:comment',
            'story:share' => 'story_share',
            'starter_kit:hidden' => 'starter_kit_staff',
            'starter_kit:sensitive' => 'starter_kit_staff',
            'starter_kit:removed' => 'starter_kit_staff',
            'starter_kit:picked' => 'starter_kit_staff',
        ];

        if (! isset($verbs[$verb])) {
            return $verb;
        }

        return $verbs[$verb];
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function remoteKit(int $authId): ?array
    {
        $auth = FeatureAuthorization::query()->find($authId);

        if (! $auth || ! $auth->isApproved()) {
            return null;
        }

        $kit = StarterKit::query()->with('profile')->where('uri', $auth->collection_url)->first();
        $kit = $kit && RemoteStarterKitService::available($kit) && ! $kit->hidden_at ? $kit : null;
        $faces = [];

        if ($kit) {
            $faces = StarterKitItem::query()
                ->where('starter_kit_id', $kit->id)
                ->where('state', StarterKitItem::STATE_ACCEPTED)
                ->orderBy('position')
                ->limit(4)
                ->pluck('profile_id')
                ->map(fn ($id) => AccountService::get($id, true))
                ->filter()
                ->map(fn (array $account) => ['id' => (string) $account['id'], 'avatar' => $account['avatar'] ?? null])
                ->values()
                ->all();
        }

        return [
            'id' => $kit ? (string) $kit->id : null,
            'name' => $kit ? $kit->name : ($auth->collection_name ?: 'Untitled'),
            'url' => $kit ? $kit->url() : $auth->collection_url,
            'item_id' => null,
            'faces' => $faces,
            'remote' => true,
            'domain' => parse_url($auth->collection_url, PHP_URL_HOST) ?: null,
            'remote_url' => $kit ? ($kit->remote_url ?? $auth->collection_url) : $auth->collection_url,
            'feature_id' => (string) $auth->id,
        ];
    }
}
