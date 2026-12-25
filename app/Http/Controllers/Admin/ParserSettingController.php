<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ParserSetting;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ParserSettingController extends Controller
{
    /**
     * Read by the admin page and by the aggregator before each run.
     */
    public function index()
    {
        return response()->json(['data' => ParserSetting::forAll()]);
    }

    public function update(Request $request, string $module)
    {
        abort_unless(array_key_exists($module, ParserSetting::DEFAULTS), 404);

        $data = $request->validate([
            'mode' => ['required', Rule::in(ParserSetting::MODES)],
            'count' => 'required|integer|min:1|max:1000',
            'days' => 'required|integer|min:1|max:3650',
        ]);

        ParserSetting::updateOrCreate(['module' => $module], $data);

        return response()->json(['data' => ParserSetting::forAll()]);
    }
}
