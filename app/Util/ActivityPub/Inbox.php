<?php

namespace App\Util\ActivityPub;

use App\Federation\Handlers\GatedInboxHandler;
use App\Federation\Handlers\GroupInboxHandler;
use App\Services\Federation\CircleFederationService;
use App\Services\Federation\GatedLikeService;
use App\Util\ActivityPub\Inbox\HandlesAnnouncements;
use App\Util\ActivityPub\Inbox\HandlesBlocks;
use App\Util\ActivityPub\Inbox\HandlesCollections;
use App\Util\ActivityPub\Inbox\HandlesCreates;
use App\Util\ActivityPub\Inbox\HandlesDeletes;
use App\Util\ActivityPub\Inbox\HandlesFeatureRequests;
use App\Util\ActivityPub\Inbox\HandlesFlags;
use App\Util\ActivityPub\Inbox\HandlesFollows;
use App\Util\ActivityPub\Inbox\HandlesLikes;
use App\Util\ActivityPub\Inbox\HandlesMoves;
use App\Util\ActivityPub\Inbox\HandlesQuoteAnswers;
use App\Util\ActivityPub\Inbox\HandlesQuoteRequests;
use App\Util\ActivityPub\Inbox\HandlesReplyApprovals;
use App\Util\ActivityPub\Inbox\HandlesStarterKits;
use App\Util\ActivityPub\Inbox\HandlesStories;
use App\Util\ActivityPub\Inbox\HandlesUndos;
use App\Util\ActivityPub\Inbox\HandlesUpdates;
use App\Util\ActivityPub\Inbox\InboxHelpers;
use App\Util\ActivityPub\Validator\Accept as AcceptValidator;
use App\Util\ActivityPub\Validator\Announce as AnnounceValidator;
use App\Util\ActivityPub\Validator\FeatureRequestValidator;
use App\Util\ActivityPub\Validator\Follow as FollowValidator;
use App\Util\ActivityPub\Validator\Like as LikeValidator;
use App\Util\ActivityPub\Validator\MoveValidator;
use App\Util\ActivityPub\Validator\QuoteRequestValidator;
use App\Util\ActivityPub\Validator\RejectValidator;
use Illuminate\Support\Facades\Log;

class Inbox
{
    use HandlesAnnouncements;
    use HandlesBlocks;
    use HandlesCollections;
    use HandlesCreates;
    use HandlesDeletes;
    use HandlesFeatureRequests;
    use HandlesFlags;
    use HandlesFollows;
    use HandlesLikes;
    use HandlesMoves;
    use HandlesQuoteAnswers;
    use HandlesQuoteRequests;
    use HandlesReplyApprovals;
    use HandlesStarterKits;
    use HandlesStories;
    use HandlesUndos;
    use HandlesUpdates;
    use InboxHelpers;

    protected $headers;

    protected $profile;

    protected $payload;

    protected $logger;

    public function __construct($headers, $profile, $payload)
    {
        $this->headers = $headers;
        $this->profile = $profile;
        $this->payload = $payload;
    }

    public function handle()
    {
        $this->handleVerb();
    }

    public function handleVerb()
    {
        $verb = (string) $this->payload['type'];

        if (($verb === 'Announce' || ($verb === 'Undo' && is_string($this->payload['object'] ?? null)))
            && GatedLikeService::process($this->payload, fn () => $this->signingProfile())) {
            return;
        }

        if (GatedInboxHandler::process($this->payload, fn () => $this->signingProfile())) {
            return;
        }

        if (CircleFederationService::process($this->payload, fn () => $this->signingProfile())) {
            return;
        }

        if (GroupInboxHandler::process($this->payload)) {
            return;
        }

        switch ($verb) {
            case 'Add':
                $this->handleAddActivity();
                break;

            case 'Remove':
                $this->handleRemoveActivity();
                break;

            case 'Block':
                $this->handleBlockActivity();
                break;

            case 'Create':
                $this->handleCreateActivity();
                break;

            case 'Follow':
                if (FollowValidator::validate($this->payload) == false) {
                    return;
                }
                $this->handleFollowActivity();
                break;

            case 'Announce':
                if (AnnounceValidator::validate($this->payload) == false) {
                    return;
                }
                $this->handleAnnounceActivity();
                break;

            case 'Accept':
                if ($this->handleStarterKitAnswer(true)) {
                    break;
                }
                if ($this->handleQuoteAnswer(true)) {
                    break;
                }
                if (AcceptValidator::validate($this->payload) == false) {
                    return;
                }
                $this->handleAcceptActivity();
                break;

            case 'Delete':
                $this->handleDeleteActivity();
                break;

            case 'ApproveReply':
                $this->handleApproveReplyActivity();
                break;

            case 'Like':
                if (LikeValidator::validate($this->payload) == false) {
                    return;
                }
                $this->handleLikeActivity();
                break;

            case 'Reject':
                if ($this->handleStarterKitAnswer(false)) {
                    break;
                }
                if ($this->handleQuoteAnswer(false)) {
                    break;
                }
                if (RejectValidator::validate($this->payload) == false) {
                    return;
                }
                $this->handleRejectActivity();
                break;

            case 'Undo':
                $this->handleUndoActivity();
                break;

            case 'View':
                $this->handleViewActivity();
                break;

            case 'Story:Reaction':
                $this->handleStoryReactionActivity();
                break;

            case 'Story:Reply':
                $this->handleStoryReplyActivity();
                break;

            case 'Story:Vote':
                $this->handleStoryVoteActivity();
                break;

            case 'Story:PollResults':
                $this->handleStoryPollResultsActivity();
                break;

            case 'Flag':
                $this->handleFlagActivity();
                break;

            case 'FeatureRequest':
                if (FeatureRequestValidator::validate($this->payload) == false) {
                    return;
                }
                $this->handleFeatureRequestActivity();
                break;

            case 'QuoteRequest':
                if (QuoteRequestValidator::validate($this->payload) == false) {
                    return;
                }
                $this->handleQuoteRequestActivity();
                break;

            case 'Update':
                $this->handleUpdateActivity();
                break;

            case 'Move':
                if (MoveValidator::validate($this->payload) == false) {
                    Log::info('[AP][INBOX][MOVE] VALIDATE_FAILURE '.json_encode($this->payload));

                    return;
                }
                $this->handleMoveActivity();
                break;

            default:
                break;
        }
    }

    public function verifyNoteAttachment()
    {
        $activity = $this->payload['object'];

        if (
            isset($activity['inReplyTo']) &&
            ! empty($activity['inReplyTo']) &&
            Helpers::validateUrl($activity['inReplyTo'])
        ) {
            return true;
        }

        return Helpers::verifyAttachments($activity);
    }

    public function actorFirstOrCreate($actorUrl)
    {
        return Helpers::profileFetch($actorUrl);
    }
}
