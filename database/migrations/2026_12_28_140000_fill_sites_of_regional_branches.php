<?php

use App\Models\RegionalBranch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The sites sent by the client on 2026-12-28. The Sverdlovsk branch came without one. */
return new class extends Migration
{
    /** Branch id => [its region, site]. The region guards against another branch having this id in other databases. */
    private const SITES = [
        14 => [2, 'https://unikino.spb.ru/category/news/'],
        33 => [7, 'https://barnaul.press/news/tag/%D0%BA%D0%B8%D0%BD%D0%BE/'],
        35 => [9, 'https://29.ru/text/culture/'],
        36 => [18, 'https://moe-online.ru/news/culture/cinema-news'],
        37 => [24, 'https://38doc.ru/novosti/'],
        26 => [26, 'https://www.newkaliningrad.ru/afisha/cinema/news/'],
        13 => [44, 'https://vmnews.ru/novosti/kino'],
        28 => [48, 'https://vk.ru/unikinonsk'],
        29 => [52, 'https://russia58.ru/metki/kino/'],
        16 => [5, 'https://adigeatoday.ru/post/culture/'],
        21 => [11, 'https://www.bashinform.ru/rubric/culture'],
        22 => [14, 'https://vtinform.com/news/tags.php?tags=%D0%BA%D0%B8%D0%BD%D0%BE'],
        23 => [19, 'https://дро-ск.рф/stati'],
        24 => [23, 'https://gazetaingush.ru/kino'],
        27 => [86, 'https://vk.ru/club91691518'],
        15 => [88, 'https://ysia.ru/tag/yakutskoe-kino/'],
        25 => [90, 'https://alaniatv.ru/category/kultura/'],
        19 => [57, 'https://vk.ru/club229152736'],
        11 => [58, 'https://vk.ru/unikino63'],
        34 => [59, 'https://om-saratov.ru/tags/%D0%9A%D0%B8%D0%BD%D0%BE'],
    ];

    public function up()
    {
        DB::transaction(function () {
            // The Novosibirsk branch was entered under the Novgorod region.
            $novosibirsk = RegionalBranch::find(28);
            if ($novosibirsk?->city === 'Новосибирск' && array_map('intval', $novosibirsk->region_ids) === [47]) {
                $novosibirsk->update(['region_ids' => [48]]);
            }

            foreach (self::SITES as $id => [$region, $site]) {
                $branch = RegionalBranch::with('contacts')->find($id);
                $contact = $branch?->contacts->first();
                // A site that somebody has already filled in stays.
                if (!$contact || !in_array($region, array_map('intval', $branch->region_ids), true) || array_filter($contact->website ?? [])) {
                    continue;
                }
                $contact->update(['website' => [$site]]);
            }
        });
    }

    public function down()
    {
        // The sites can be edited by hand afterwards, so there is nothing safe to undo.
    }
};
