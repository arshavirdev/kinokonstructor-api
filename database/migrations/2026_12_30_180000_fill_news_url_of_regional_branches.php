<?php

use App\Models\RegionalBranch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Where the aggregator takes the news of the branches that had no source yet. Its rules are in `config/branches.json`. */
return new class extends Migration
{
    /** Branch id => [its region, address]. The region guards against another branch having this id in other databases. */
    private const NEWS = [
        10 => [91, 'https://ugra.aif.ru/culture'],
        12 => [73, 'https://ulpravda.ru/rubrics/cilture'],
        18 => [78, 'https://www.grozny-inform.ru/news/culture/'],
        20 => [61, 'https://filmofond.ru/news/'],
        31 => [36, 'https://kuban24.tv/item/tag/semki-filma'],
        32 => [37, 'https://filmcommission.ru/category/novosti'],
        38 => [64, 'https://stapravda.ru/cinema'],
    ];

    public function up()
    {
        DB::transaction(function () {
            foreach (self::NEWS as $id => [$region, $url]) {
                $branch = RegionalBranch::find($id);
                // An address that somebody has already filled in stays.
                if ($branch && !trim($branch->news_url ?? '') && in_array($region, array_map('intval', $branch->region_ids ?? []), true)) {
                    $branch->update(['news_url' => $url]);
                }
            }
        });
    }

    public function down()
    {
        // The addresses can be edited by hand afterwards, so there is nothing safe to undo.
    }
};
