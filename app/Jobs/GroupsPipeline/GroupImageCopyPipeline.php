<?php

namespace App\Jobs\GroupsPipeline;

use App\Services\Groups\GroupImageCopyService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class GroupImageCopyPipeline implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $tries = 2;

    public $timeout = 120;

    public $uniqueFor = 900;

    public function __construct(protected string $kind, protected int $groupId, protected int $itemId = 0) {}

    public function uniqueId(): string
    {
        return $this->kind.':'.$this->groupId.':'.$this->itemId;
    }

    public function kind(): string
    {
        return $this->kind;
    }

    public function groupId(): int
    {
        return $this->groupId;
    }

    public function itemId(): int
    {
        return $this->itemId;
    }

    public function handle(): void
    {
        GroupImageCopyService::copy($this->kind, $this->groupId, $this->itemId);
    }
}
