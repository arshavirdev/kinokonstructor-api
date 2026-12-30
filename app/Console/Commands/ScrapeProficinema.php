<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Service\Resources\ProficinemaScraper;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpClient\HttpClient;

class ScrapeProficinema extends Command
{
    protected $signature = 'resources:scrape-proficinema {--dry-run : Read the lists without changing the site}';

    protected $description = 'Add companies and cinemas from proficinema.com to the resources and refresh their contacts';

    public function handle()
    {
        $owner = User::where('email', 'admin@киноконструктор.рф')->first() ?? User::find(1);
        if (!$owner?->profile) {
            $this->error('There is no administrator profile to own the cards.');
            return self::FAILURE;
        }

        $scraper = new ProficinemaScraper(HttpClient::create());

        try {
            // Everything is read before the first card is saved, so a failure leaves the site as it was.
            $items = $scraper->collect(
                fn ($category, $url, $count) => $this->line(sprintf('%5d  %s  %s', $count, $category, $url))
            );
        } catch (\RuntimeException $e) {
            Log::error('resources:scrape-proficinema: ' . $e->getMessage());
            $this->error($e->getMessage() . '. Nothing was changed.');
            return self::FAILURE;
        }

        $this->info(count($items) . ' cards after joining repeats.');
        if ($this->option('dry-run')) {
            return self::SUCCESS;
        }

        $result = $scraper->save($items, $owner->profile->id);
        $summary = "Added: {$result['created']}, updated: {$result['updated']}, unchanged: {$result['unchanged']}, "
            . "deleted by hand and skipped: {$result['deleted_by_hand']}, no longer in the source: {$result['missing']}.";
        Log::info('resources:scrape-proficinema: ' . $summary);
        $this->info($summary);

        return self::SUCCESS;
    }
}
