<?php

namespace App\Console\Commands\FixBugs;

use App\Models\GatedComment;
use App\Models\GatedConversation;
use App\Services\Federation\GatedRemoteService;
use App\Services\GatedConversationService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

#[Signature('fix:protected-comments {--dry-run : Only count the comments, change nothing}')]
#[Description('Sign protected and Circle comments made before comments were signed, so they show up again')]
class FixProtectedComments extends Command
{
    public function handle(): int
    {
        $here = $this->unsigned(true);
        $elsewhere = $this->unsigned(false);
        $waiting = $this->waiting();

        $this->line($here->count().' unsigned comments on posts here.');
        $this->line($elsewhere->count().' unsigned comments from people here on posts from other servers.');
        $this->line($waiting->count().' signed comments still waiting for an answer from another server.');

        if ($this->option('dry-run')) {
            return self::SUCCESS;
        }

        $waiting->eachById(fn (GatedComment $gated) => GatedRemoteService::forgetRequest($gated));
        $this->refreshPosts();

        [$signed, $failed] = $this->sign($here);
        $this->info("Signed {$signed} comments on posts here.");

        $failed += $this->sign($elsewhere)[1];
        $sent = GatedRemoteService::resendUnsent();
        $this->info("Sent {$sent} comments to other servers. They show up again once those servers confirm them, which can take over an hour.");

        if ($failed) {
            $this->error("Could not sign {$failed} comments.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function refreshPosts(): void
    {
        GatedConversation::query()
            ->whereNotNull('container_url')
            ->whereNull('audience->published')
            ->whereIn('id', $this->comments(false)->select('conversation_id'))
            ->eachById(fn (GatedConversation $conversation) => rescue(fn () => GatedRemoteService::sync($conversation)));
    }

    private function sign(Builder $query): array
    {
        $signed = 0;
        $failed = 0;

        $query->chunkById(200, function ($rows) use (&$signed, &$failed) {
            foreach ($rows as $gated) {
                try {
                    $signed += (int) GatedConversationService::signUnsigned($gated);
                } catch (Throwable $e) {
                    $failed++;
                    $this->warn("Comment {$gated->status_id}: {$e->getMessage()}");
                }
            }
        });

        return [$signed, $failed];
    }

    private function unsigned(bool $here): Builder
    {
        return $this->comments($here)
            ->whereNull('verified_at')
            ->where(function (Builder $query) use ($here) {
                $query->where(fn (Builder $q) => $q
                    ->whereIn('state', [GatedComment::STATE_PENDING, GatedComment::STATE_ADMITTED])
                    ->where('conversation_sequence', 0));

                if (! $here) {
                    $query->orWhere(fn (Builder $q) => $q
                        ->where('state', GatedComment::STATE_REMOVED)
                        ->whereNull('event_at'));
                }
            });
    }

    private function waiting(): Builder
    {
        return $this->comments(false)
            ->where('state', GatedComment::STATE_PENDING)
            ->where('comment_revision', '>', 1)
            ->whereNotNull('verified_at')
            ->whereNull('authorization_url');
    }

    private function comments(bool $here): Builder
    {
        $conversations = GatedConversation::query()->select('id');

        return GatedComment::query()
            ->whereIn('conversation_id', $here ? $conversations->whereNull('container_url') : $conversations->whereNotNull('container_url'))
            ->whereHas('status', fn (Builder $query) => $query->where('local', true)->whereHas('profile', fn (Builder $q) => $q->whereNull('status')));
    }
}
