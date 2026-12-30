<?php

namespace App\Http\Controllers\Api\V1Dot2\Concerns;

use App\Services\AccountService;
use App\Services\Federation\FederationPolicy;
use App\Services\PublicContentService;
use App\Services\UserFilterService;
use App\Support\CursorToken;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

trait ListsStatusPeople
{
    use ViewsStatuses;

    private const PEOPLE_SCAN = 60;

    private const PEOPLE_PASSES = 4;

    private const PEOPLE_CURSOR_TTL = 3600;

    /**
     * @param  Closure(int): Builder  $source
     */
    private function people(Request $request, string $id, string $kind, Closure $source): JsonResponse
    {
        $this->validate($request, [
            'q' => 'sometimes|nullable|string|max:100',
            'limit' => 'sometimes|integer|min:1|max:40',
            'cursor' => 'sometimes|nullable|string|max:1000',
        ]);

        $viewer = $this->optionalViewer($request);

        abort_if(! $viewer && PublicContentService::restricted(), 403, 'This server requires an account');

        $pid = $viewer ? (int) $viewer->profile_id : null;
        $status = $pid ? $this->viewableStatus($id, $pid) : PublicContentService::status($id);

        if ($status === null) {
            abort(404, 'Record not found');
        }

        $term = $this->searchTerm($request->input('q'));

        abort_if(
            $viewer === null && $term !== '',
            401,
            'Authentication is required to search '.str_replace('status-', '', $kind).'.'
        );

        $limit = (int) $request->input('limit', 40);
        $ctx = hash('sha256', implode('|', [$kind, $status['id'], $term, $pid ?? 'guest']));
        $boundary = null;

        if ($request->filled('cursor')) {
            $decoded = (string) CursorToken::decode((string) $request->input('cursor'), $ctx)['cursor'];
            abort_unless(ctype_digit($decoded), 400, 'Invalid cursor.');
            $boundary = (int) $decoded;
        }

        [$data, $next] = $this->collectPeople($source((int) $status['id']), $term, $limit, $boundary, $pid);

        return response()->json([
            'data' => $data,
            'meta' => [
                'next_cursor' => $next !== null ? CursorToken::encode((string) $next, $ctx, 0, self::PEOPLE_CURSOR_TTL) : null,
            ],
        ], 200, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @return array{0: array<int, array<string, mixed>>, 1: int|null}
     */
    private function collectPeople(Builder $source, string $term, int $limit, ?int $boundary, ?int $pid): array
    {
        $filters = $pid ? array_map('intval', UserFilterService::filters($pid)) : [];
        $domains = $pid ? UserFilterService::domainBlocks($pid) : [];
        $banned = FederationPolicy::bannedDomains();
        $federates = FederationPolicy::accountGate();
        $data = [];

        for ($pass = 0; $pass < self::PEOPLE_PASSES; $pass++) {
            $rows = (clone $source)
                ->select(['r.id', 'r.profile_id'])
                ->when($boundary !== null, fn (Builder $q) => $q->where('r.id', '<', $boundary))
                ->when($filters, fn (Builder $q) => $q->whereNotIn('r.profile_id', $filters))
                ->when($term !== '', fn (Builder $q) => $this->matching($q, $term))
                ->orderByDesc('r.id')
                ->limit(self::PEOPLE_SCAN)
                ->get()
                ->values();

            foreach ($rows as $index => $row) {
                $boundary = (int) $row->id;
                $account = $this->presentPerson((int) $row->profile_id, $pid, $domains, $banned, $federates);

                if ($account === null) {
                    continue;
                }

                $data[] = $account;

                if (count($data) >= $limit) {
                    $more = $index < $rows->count() - 1 || $rows->count() >= self::PEOPLE_SCAN;

                    return [$data, $more ? $boundary : null];
                }
            }

            if ($rows->count() < self::PEOPLE_SCAN) {
                return [$data, null];
            }
        }

        return [$data, $boundary];
    }

    private function matching(Builder $query, string $term): Builder
    {
        $escaped = addcslashes($term, '%_\\');

        return $query
            ->join('profiles', 'profiles.id', '=', 'r.profile_id')
            ->where(function (Builder $q) use ($escaped) {
                $q->where('profiles.username', 'like', $escaped.'%')
                    ->orWhere('profiles.username', 'like', '@'.$escaped.'%')
                    ->orWhere('profiles.name', 'like', '%'.$escaped.'%');
            });
    }

    private function searchTerm(mixed $input): string
    {
        $term = trim(is_string($input) ? $input : '');

        return ltrim($term, '@');
    }

    /**
     * @param  array<int, string>  $domains
     * @param  array<int, string>  $banned
     * @return array<string, mixed>|null
     */
    private function presentPerson(int $profileId, ?int $pid, array $domains, array $banned, Closure $federates): ?array
    {
        $account = $pid === null
            ? PublicContentService::account($profileId)
            : AccountService::get($profileId, true);

        if (! is_array($account) || ! isset($account['id'])) {
            return null;
        }

        $host = parse_url((string) ($account['url'] ?? ''), PHP_URL_HOST);

        if ($host && (in_array($host, $banned, true) || in_array($host, $domains, true))) {
            return null;
        }

        return $federates($account) ? $account : null;
    }
}
