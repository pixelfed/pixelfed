<?php

namespace App\Http\Controllers\Api\V1Dot2;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\YearReview;
use App\Services\YearReview\YearReviewPresenter;
use App\Services\YearReview\YearReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class YearReviewsController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $this->viewer($request, 'read');

        return $this->json(YearReviewService::years((int) $user->profile_id));
    }

    public function show(Request $request, string $year): JsonResponse
    {
        $user = $this->viewer($request, 'read');
        $review = YearReviewService::find((int) $user->profile_id, (int) $year);

        if (! $review) {
            abort_unless(YearReviewService::openYear() === (int) $year, 404, 'This year is not open.');

            return $this->json(YearReviewPresenter::none((int) $year));
        }

        return $this->present(YearReviewService::refreshIfOld($review));
    }

    public function store(Request $request, string $year): JsonResponse
    {
        $user = $this->viewer($request, 'write');

        if ($request->input('timezone') === 'Asia/Calcutta') {
            $request->merge(['timezone' => 'Asia/Kolkata']);
        }

        $data = $this->validate($request, [
            'timezone' => 'sometimes|nullable|string|max:64|timezone:all_with_bc',
        ]);

        abort_unless(YearReviewService::openYear() === (int) $year, 404, 'This year is not open.');

        return $this->present(YearReviewService::start((int) $user->profile_id, (int) $year, $data['timezone'] ?? null));
    }

    public function destroy(Request $request, string $year): JsonResponse
    {
        $user = $this->viewer($request, 'write');

        $this->review($user, $year)->delete();

        return $this->json(['deleted' => true]);
    }

    public function photo(Request $request, string $year, string $id): Response
    {
        $user = $this->viewer($request, 'read');
        $image = (new YearReviewPresenter($this->review($user, $year)))->image((int) $id);

        abort_if($image === null, 404, 'This photo could not be loaded.');

        return response($image['bytes'], 200, [
            'Content-Type' => $image['mime'],
            'Cache-Control' => 'private, max-age=600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function hide(Request $request, string $year, string $id): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $review = $this->review($user, $year);

        abort_unless(YearReviewService::hide($review, (int) $id), 404, 'This photo is not in your story.');

        return $this->present($review);
    }

    public function unhide(Request $request, string $year, string $id): JsonResponse
    {
        $user = $this->viewer($request, 'write');
        $review = $this->review($user, $year);

        abort_unless(YearReviewService::unhide($review, (int) $id), 404, 'This photo is not hidden.');

        return $this->present($review);
    }

    private function review(User $user, string $year): YearReview
    {
        $review = YearReviewService::find((int) $user->profile_id, (int) $year);

        abort_if($review === null, 404, 'Record not found');

        return $review;
    }

    private function present(YearReview $review): JsonResponse
    {
        return $this->json((new YearReviewPresenter($review))->toArray(), $review->isRunning() ? 202 : 200);
    }

    private function viewer(Request $request, string $scope): User
    {
        $user = $request->user();

        abort_if(! $user instanceof User || ! $user->profile_id || $user->status, 403);
        abort_unless(YearReviewService::enabled(), 404, 'Every Color is turned off on this server.');

        if ($user->token() && ! $user->tokenCan($scope)) {
            abort(403, 'Missing required scope: '.$scope);
        }

        return $user;
    }

    private function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
