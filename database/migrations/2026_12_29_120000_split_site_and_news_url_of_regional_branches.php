<?php

use App\Models\RegionalBranch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The site of a branch used to hold the address of its news. Now they are two fields, and the site is a domain. */
return new class extends Migration
{
    /** Address sent by the client => where the news really come from. Null: it cannot be read and has no replacement. */
    private const NEWS = [
        'https://vk.ru/unikino63' => 'https://volga.news/cinema',
        'https://vk.ru/club91691518' => 'https://crimea.ria.ru/kino/',
        'https://vk.ru/unikinonsk' => 'https://infopro54.ru/tag/kino/',
        'https://vk.ru/club229152736' => null,
        'https://vtinform.com/news/tags.php?tags=%D0%BA%D0%B8%D0%BD%D0%BE' => 'https://www.baikal-daily.ru/tags/?tags=%20%EA%E8%ED%EE',
        'https://unikino.spb.ru/category/news/' => 'https://peterburg2.ru/news/type/kino/',
        'https://moe-online.ru/news/culture/cinema-news' => 'https://culturavrn.ru/cinematv',
    ];

    /** Sites of the branches themselves, known by a page of theirs. */
    private const DOMAINS = [
        'https://unikino.spb.ru/category/news/' => 'https://unikino.spb.ru',
        'https://дро-ск.рф/stati' => 'https://дро-ск.рф',
    ];

    /** Groups of the branches that are not among their social networks yet. */
    private const SOCIALS = ['https://vk.ru/club91691518' => 'https://vk.com/club91691518'];

    public function up()
    {
        Schema::table('regional_branches', function (Blueprint $table) {
            $table->text('news_url')->nullable();
        });

        DB::transaction(function () {
            foreach (RegionalBranch::with('contacts')->get() as $branch) {
                // No site is shown until somebody turns it on.
                $branch->privacy_hide = array_values(array_unique([...($branch->privacy_hide ?? []), 'website']));

                $contact = $branch->contacts->first();
                $site = trim($contact?->website[0] ?? '');
                if ($site !== '' && !preg_match(RegionalBranch::DOMAIN, $site)) {
                    $branch->news_url = array_key_exists($site, self::NEWS) ? self::NEWS[$site] : $site;
                    $contact->website = isset(self::DOMAINS[$site]) ? [self::DOMAINS[$site]] : [];
                    $social = self::SOCIALS[$site] ?? null;
                    if ($social && !in_array($social, array_map('trim', $contact->socials ?? []), true)) {
                        $contact->socials = [...($contact->socials ?? []), $social];
                    }
                    $contact->save();
                }
                $branch->save();
            }
        });
    }

    public function down()
    {
        // The addresses go back to the only field there was. Those replaced above are not restored.
        DB::transaction(function () {
            foreach (RegionalBranch::with('contacts')->whereNotNull('news_url')->get() as $branch) {
                $branch->contacts->first()?->update(['website' => [$branch->news_url]]);
            }
        });
        Schema::table('regional_branches', function (Blueprint $table) {
            $table->dropColumn('news_url');
        });
    }
};
