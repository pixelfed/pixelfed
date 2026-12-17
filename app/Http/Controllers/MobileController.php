<?php

namespace App\Http\Controllers;

use App\Services\SitePageService;
use Illuminate\Contracts\View\View;

class MobileController extends Controller
{
    public function terms(): View
    {
        return $this->page('terms');
    }

    public function privacy(): View
    {
        return $this->page('privacy');
    }

    protected function page(string $key): View
    {
        $page = SitePageService::get($key);

        abort_unless($page, 404);

        return view('mobile.page', ['page' => $page]);
    }
}
