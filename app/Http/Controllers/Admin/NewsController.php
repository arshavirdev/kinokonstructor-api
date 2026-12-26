<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Service\StrapiService;

class NewsController extends Controller
{
    /**
     * The news are kept in Strapi. Its key stays on the server.
     */
    public function destroy(int $news, StrapiService $strapi)
    {
        abort_unless(auth()->user()->isAdmin(), 403);
        abort_unless($strapi->deleteNews($news), 404);

        return response()->json(['success' => true]);
    }
}
