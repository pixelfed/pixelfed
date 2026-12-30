<?php

namespace App\Http\Controllers\Api\V1Dot2\Admin;

use App\Models\Media;
use App\Models\MediaBlocklist;
use App\Models\Status;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BlockedMediaController extends AdminApiController
{
    private const PER_PAGE = 30;

    public function index(Request $request): JsonResponse
    {
        $this->staff($request, 'posts');

        $data = $request->validate([
            'page' => 'sometimes|integer|min:1|max:1000',
        ]);

        $page = (int) ($data['page'] ?? 1);
        $rows = MediaBlocklist::query()
            ->whereNotNull('sha256')
            ->orderByDesc('id')
            ->skip(($page - 1) * self::PER_PAGE)
            ->take(self::PER_PAGE + 1)
            ->get();

        return $this->json([
            'data' => $rows->take(self::PER_PAGE)->map(fn (MediaBlocklist $row) => $this->present($row))->values()->all(),
            'meta' => ['page' => $page, 'per_page' => self::PER_PAGE, 'has_more' => $rows->count() > self::PER_PAGE],
            'total' => MediaBlocklist::query()->whereNotNull('sha256')->count(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $actor = $this->staff($request, 'posts', true);

        $data = $request->validate([
            'hash' => ['required', 'string', 'regex:/^[A-Fa-f0-9]{64}$/'],
            'name' => 'sometimes|nullable|string|max:120',
            'note' => 'sometimes|nullable|string|max:500',
        ], [
            'hash.regex' => 'Enter the 64 character SHA-256 hash of the file.',
        ]);

        $hash = strtolower($data['hash']);

        if (MediaBlocklist::query()->where('sha256', $hash)->exists()) {
            return $this->json(['message' => 'That image is already blocked.', 'errors' => ['hash' => ['That image is already blocked.']]], 422);
        }

        $row = $this->block($hash, $data['name'] ?? null, $data['note'] ?? null, (string) $actor->username, null);
        $this->audit($actor, 'media.block', 'media_blocklist', (int) $row->id, ['hash' => $hash]);

        return $this->json($this->present($row), 201);
    }

    public function destroy(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'posts', true);

        $row = MediaBlocklist::query()->findOrFail((int) $id);
        $hash = (string) $row->sha256;
        $row->delete();

        $this->audit($actor, 'media.unblock', 'media_blocklist', (int) $id, ['hash' => $hash]);

        return $this->json(['removed' => true]);
    }

    public function blockPost(Request $request, $id): JsonResponse
    {
        $actor = $this->staff($request, 'posts', true);

        $data = $request->validate([
            'note' => 'sometimes|nullable|string|max:500',
        ]);

        abort_unless(is_numeric($id), 404);
        $status = Status::query()->findOrFail((int) $id);

        if ($status->profile?->user?->is_admin) {
            return $this->json(['message' => 'Posts by admins cannot be moderated here.'], 422);
        }

        $hashes = self::hashesFor($status);

        if ($hashes === []) {
            return $this->json(['message' => 'This post has no images we can block.'], 422);
        }

        $existing = MediaBlocklist::query()->whereIn('sha256', $hashes)->pluck('sha256')->all();
        $added = 0;

        foreach (array_diff($hashes, $existing) as $hash) {
            $this->block($hash, 'From post '.$status->id, $data['note'] ?? null, (string) $actor->username, (string) $status->id);
            $added++;
        }

        if ($added) {
            $this->audit($actor, 'media.block_post', 'status', (int) $status->id, ['count' => $added]);
        }

        return $this->json(['blocked' => $added, 'media_hashes' => self::summary($status)]);
    }

    /**
     * @return list<string>
     */
    public static function hashesFor(Status $status): array
    {
        return Media::query()
            ->where('status_id', $status->id)
            ->whereNotNull('original_sha256')
            ->pluck('original_sha256')
            ->map(fn ($hash) => strtolower((string) $hash))
            ->filter(fn (string $hash) => preg_match('/^[a-f0-9]{64}$/', $hash) === 1)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return array{total: int, blocked: int}
     */
    public static function summary(Status $status): array
    {
        $hashes = self::hashesFor($status);

        return [
            'total' => count($hashes),
            'blocked' => $hashes ? MediaBlocklist::query()->whereIn('sha256', $hashes)->where('active', true)->count() : 0,
        ];
    }

    private function block(string $hash, ?string $name, ?string $note, string $by, ?string $statusId): MediaBlocklist
    {
        $row = new MediaBlocklist;
        $row->sha256 = $hash;
        $row->name = $name !== null && trim($name) !== '' ? trim(strip_tags($name)) : null;
        $row->description = $note !== null && trim($note) !== '' ? trim(strip_tags($note)) : null;
        $row->active = 1;
        $row->metadata = (string) json_encode(array_filter(['by' => $by, 'status_id' => $statusId]), JSON_UNESCAPED_SLASHES);
        $row->save();

        return $row;
    }

    /**
     * @return array<string, mixed>
     */
    private function present(MediaBlocklist $row): array
    {
        $meta = json_decode((string) $row->metadata, true);
        $meta = is_array($meta) ? $meta : [];

        return [
            'id' => (string) $row->id,
            'hash' => (string) $row->sha256,
            'name' => $row->name,
            'note' => $row->description,
            'active' => (bool) $row->active,
            'by' => isset($meta['by']) && is_string($meta['by']) ? $meta['by'] : null,
            'post_id' => isset($meta['status_id']) && is_scalar($meta['status_id']) ? (string) $meta['status_id'] : null,
            'created_at' => $row->created_at?->toIso8601String(),
        ];
    }
}
