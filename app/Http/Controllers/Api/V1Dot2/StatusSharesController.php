<?php

namespace App\Http\Controllers\Api\V1Dot2;

use App\Http\Controllers\Api\V1Dot2\Concerns\ListsStatusPeople;
use App\Http\Controllers\Controller;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StatusSharesController extends Controller
{
    use ListsStatusPeople;

    public function index(Request $request, string $id): JsonResponse
    {
        return $this->people($request, $id, 'status-shares', fn (int $statusId): Builder => DB::table('statuses as r')
            ->where('r.reblog_of_id', $statusId)
            ->whereNull('r.deleted_at'));
    }
}
