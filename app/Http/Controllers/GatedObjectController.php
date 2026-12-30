<?php

namespace App\Http\Controllers;

use App\Models\Circle;
use App\Models\GatedComment;
use App\Models\GatedConversation;
use App\Models\Profile;
use App\Models\Status;
use App\Services\AccountService;
use App\Services\ActivityPubSignedFetchService;
use App\Services\CircleService;
use App\Services\Federation\CircleFederationService;
use App\Services\Federation\GatedFederationService;
use App\Services\Federation\ThreadCollectionService;
use App\Services\GatedConversationService;
use App\Services\UserFilterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GatedObjectController extends Controller
{
    public function object(Request $request, string $username, string $id): JsonResponse
    {
        $signer = $this->signer($request);
        $owner = $this->owner($username);
        $status = ctype_digit($id) ? Status::query()->whereNull('reblog_of_id')->whereNull('uri')->find($id) : null;

        abort_unless($status && (int) $status->profile_id === (int) $owner->id, 404);

        if (GatedConversationService::isComment($status)) {
            $gated = GatedComment::query()->where('status_id', $status->id)->first();
            $conversation = $gated ? GatedConversation::query()->find($gated->conversation_id) : null;

            abort_unless($gated && $conversation && $gated->hasSignedRevision(), 404);

            $root = $conversation->isLocal()
                ? $this->commentRoot($conversation, $gated, $signer)
                : $this->remoteCommentRoot($conversation, $gated, $status, $signer);

            return $this->json($gated->payload);
        }

        $conversation = GatedConversation::query()->where('status_id', $status->id)->first();
        $root = $conversation ? $this->root($conversation) : null;

        abort_unless($root && (int) $root->id === (int) $status->id && ! $owner->is_private, 404);
        $this->guard($conversation, $signer);

        return $this->json(GatedFederationService::document(GatedFederationService::rootObject($root, $conversation)));
    }

    public function container(Request $request, string $username, string $id): JsonResponse
    {
        $signer = $this->signer($request);
        $owner = $this->owner($username);

        $retry = ThreadCollectionService::throttle($signer->domain, $request->ip());

        if ($retry !== null) {
            abort(429, 'Too many requests', ['Retry-After' => (string) $retry]);
        }

        return DB::transaction(fn () => $this->collection($request, $owner, $signer, $id));
    }

    private function collection(Request $request, Profile $owner, Profile $signer, string $id): JsonResponse
    {
        $conversation = ctype_digit($id) ? GatedConversation::query()->where('status_id', $id)->sharedLock()->first() : null;
        $root = $conversation ? $this->root($conversation) : null;

        abort_unless($root && (int) $root->profile_id === (int) $owner->id && ! $owner->is_private, 404);
        $this->guard($conversation, $signer);

        $base = GatedFederationService::containerUrl($root);
        $admitted = GatedComment::query()
            ->where('conversation_id', $conversation->id)
            ->where('state', GatedComment::STATE_ADMITTED)
            ->whereNotNull('verified_at')
            ->where('conversation_sequence', '>', 0);
        $total = (clone $admitted)->count();
        $last = max(1, (int) ceil($total / GatedFederationService::PAGE_SIZE));
        $number = $request->query('page');

        $page = function (int $n) use ($admitted, $base, $last, $conversation): array {
            $items = (clone $admitted)
                ->orderByDesc('conversation_sequence')
                ->orderByDesc('id')
                ->offset(($n - 1) * GatedFederationService::PAGE_SIZE)
                ->limit(GatedFederationService::PAGE_SIZE)
                ->get()
                ->map(function (GatedComment $gated) {
                    abort_unless($gated->hasSignedRevision(), 503);

                    return $gated->payload;
                })
                ->all();

            $page = [
                'id' => $base.'?page='.$n,
                'type' => 'OrderedCollectionPage',
                'partOf' => $base,
                'conversationSequence' => $conversation->conversation_sequence,
                'orderedItems' => $items,
            ];

            if ($n > 1) {
                $page['prev'] = $base.'?page='.($n - 1);
            }

            if ($n < $last) {
                $page['next'] = $base.'?page='.($n + 1);
            }

            return $page;
        };

        if ($number !== null) {
            abort_unless(is_string($number) && ctype_digit($number) && (int) $number >= 1 && (int) $number <= $last, 404);

            return $this->json(GatedFederationService::document($page((int) $number), GatedFederationService::RELAY_CONTEXT));
        }

        return $this->json(GatedFederationService::document([
            'id' => $base,
            'type' => 'OrderedCollection',
            'attributedTo' => $owner->permalink(),
            'gatedPost' => $root->url(),
            'conversationSequence' => $conversation->conversation_sequence,
            'totalItems' => $total,
            'first' => $page(1),
        ], GatedFederationService::RELAY_CONTEXT));
    }

    public function stamp(Request $request, string $username, string $id, string $revision): JsonResponse
    {
        $signer = $this->signer($request);
        $owner = $this->owner($username);
        $gated = ctype_digit($id) ? GatedComment::query()->find($id) : null;
        $conversation = $gated ? GatedConversation::query()->find($gated->conversation_id) : null;
        $root = $conversation ? $this->root($conversation) : null;

        abort_unless($root && (int) $root->profile_id === (int) $owner->id && ! $owner->is_private, 404);
        $this->guard($conversation, $signer);

        abort_if(in_array($gated->state, [GatedComment::STATE_REMOVED, GatedComment::STATE_WITHDRAWN], true), 410);
        abort_unless($gated->isAdmitted() && $gated->hasSignedRevision()
            && (string) $gated->comment_revision === $revision
            && $gated->authorization_url === GatedFederationService::stampUrl($gated, $owner), 404);

        return $this->json(GatedFederationService::stampObject($gated, $root, $owner));
    }

    public function circle(Request $request, string $username, string $id): JsonResponse
    {
        $signer = $this->signer($request);
        $owner = $this->owner($username);
        $circle = ctype_digit($id) ? Circle::query()->whereNull('remote_url')->where('profile_id', $owner->id)->find((int) $id) : null;

        abort_unless($circle && CircleFederationService::servesTo($circle->id, (int) $owner->id, $signer), 404);

        return $this->json(CircleFederationService::collection($circle));
    }

    private function commentRoot(GatedConversation $conversation, GatedComment $gated, Profile $signer): Status
    {
        $root = $this->root($conversation);

        abort_unless($gated->isAdmitted() && $root && ! $root->profile?->is_private && $root->scope !== CircleService::SCOPE, 404);
        $this->guard($conversation, $signer);

        return $root;
    }

    private function remoteCommentRoot(GatedConversation $conversation, GatedComment $gated, Status $comment, Profile $signer): Status
    {
        $root = Status::query()->find($conversation->status_id);
        $owner = Profile::query()->find($conversation->profile_id);
        $fromOwner = $owner && $owner->domain && (int) $signer->id === (int) $owner->id && $signer->remote_url === $owner->remote_url;

        abort_unless($root && ($gated->isAdmitted() || ($gated->isPending() && $fromOwner)), 404);
        abort_if($gated->isAdmitted() && $gated->verified_at->lt(now()->subHour()), 404);
        abort_if(! $fromOwner && ! in_array(GatedFederationService::PUBLIC,
            [...(array) ($conversation->audience['to'] ?? []), ...(array) ($conversation->audience['cc'] ?? [])], true), 404);
        abort_if(
            AccountService::blocksDomain($comment->profile_id, (string) $signer->domain)
                || in_array((string) $signer->id, array_map('strval', (array) UserFilterService::blocks($comment->profile_id)), true),
            404
        );

        return $root;
    }

    private function signer(Request $request): Profile
    {
        abort_unless(GatedFederationService::enabled(), 404);

        $signer = ActivityPubSignedFetchService::verify($request, true);

        abort_unless((bool) $signer, 401, 'Request not signed');

        return $signer;
    }

    private function owner(string $username): Profile
    {
        $owner = Profile::query()->whereNull('domain')->where('username', $username)->first();

        abort_unless((bool) $owner, 404);

        if ($owner->status !== null) {
            ProfileController::accountCheck($owner);
        }

        return $owner;
    }

    private function root(GatedConversation $conversation): ?Status
    {
        if (! $conversation->isLocal()) {
            return null;
        }

        $root = Status::query()->whereNull('uri')->whereNull('reblog_of_id')->find($conversation->status_id);

        return $root && GatedConversationService::isRootScope($root->scope) && ! $root->local_only ? $root : null;
    }

    private function guard(GatedConversation $conversation, Profile $signer): void
    {
        abort_if(GatedConversationService::blocked(GatedConversationService::present($conversation), $signer), 404);
        abort_if(Status::query()->whereKey($conversation->status_id)->value('scope') === CircleService::SCOPE
            && ! CircleService::isMember($conversation->circle_id, (int) $signer->id), 404);
    }

    private function json(array $data): JsonResponse
    {
        return response()->json($data, 200, [
            'Content-Type' => 'application/activity+json',
            'Cache-Control' => 'private, no-store',
            'Vary' => 'Accept, Signature',
        ], JSON_UNESCAPED_SLASHES);
    }
}
