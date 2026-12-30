<?php

namespace App\Http\Controllers;

use App\Models\Place;
use App\Services\WebUiMeta;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PlaceController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function show(Request $request, string $id, string $slug): RedirectResponse|View
    {
        $place = Place::query()->findOrFail((int) $id);

        abort_if($place->status === Place::HIDDEN, 404);

        if ($place->status === Place::MERGED && $place->merged_into) {
            $target = Place::query()->where('status', Place::APPROVED)->findOrFail($place->merged_into);

            return redirect('/discover/places/'.$target->id.'/'.$target->slug, 301);
        }

        if ($place->slug !== $slug) {
            return redirect('/discover/places/'.$place->id.'/'.$place->slug, 301);
        }

        return view('webui', ['meta' => WebUiMeta::place($place)]);
    }
}
