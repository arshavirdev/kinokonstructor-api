<?php

namespace App\Service\Resources;

use App\Models\Region;
use App\Models\Resource;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Companies and cinemas from the lists of proficinema.com. They have no pages of their own:
 * everything the site knows about a company is in its row of the list.
 */
class ProficinemaScraper
{
    public const BASE_URL = 'https://www.proficinema.com/database/';

    /** Category of the site => lists of the source, as in the client's file "Ресурсы.docx". */
    public const SOURCES = [
        'Кинокомпания' => ['studies/list.php?ID=147', 'services/list.php?ID=178', 'services/list.php?ID=170'],
        'Кинопрокат' => ['studies/list.php?ID=153'],
        'Некоммерческая организация' => ['studies/list.php?ID=142'],
        'Кинотеатр' => ['cinemas/'],
        'Локация' => ['services/list.php?ID=167'],
        'Кинооборудование' => ['services/list.php?ID=161'],
        'Оборудование для кинотеатров' => [
            'equipment/list.php?ID=2101',
            'equipment/list.php?ID=1525',
            'equipment/list.php?ID=188',
            'equipment/list.php?ID=1527',
            'equipment/list.php?ID=1526',
        ],
        'Киноеда' => ['services/list.php?ID=172'],
        'Кастинг' => ['services/list.php?ID=163'],
        'Грим/костюм' => ['services/list.php?ID=1532', 'services/list.php?ID=169'],
        'Киномаркетинг' => ['services/list.php?ID=1531'],
        'Кинотранспорт' => ['services/list.php?ID=165'],
        'Финансы/юристы' => ['services/list.php?ID=2111'],
        'Трюковые съемки' => ['services/list.php?ID=162'],
        'Другое' => ['services/list.php?ID=164'],
    ];

    private const MAX_PAGES = 100;
    private const ATTEMPTS = 3;

    public function __construct(private HttpClientInterface $client, private int $delayMs = 500)
    {
    }

    /**
     * Reads every list. Nothing is written to the database.
     *
     * @param callable(string $category, string $url, int $count): void|null $onList
     * @return array<int, array{title: string, website: ?string, address: ?string, phone: ?string, category: string[], source_url: string}>
     */
    public function collect(?callable $onList = null): array
    {
        $items = [];
        foreach (self::SOURCES as $category => $paths) {
            foreach ($paths as $path) {
                $rows = $this->readList(self::BASE_URL . $path);
                foreach ($rows as $row) {
                    $items[] = $row + ['category' => [$category]];
                }
                $onList && $onList($category, self::BASE_URL . $path, count($rows));
            }
        }

        return $this->merge($items);
    }

    /**
     * Adds new cards and refreshes the ones collected before. Fields edited by hand are kept, cards deleted by hand
     * do not come back, and cards that have left the source stay on the site.
     *
     * @return array{created: int, updated: int, unchanged: int, deleted_by_hand: int, missing: int}
     */
    public function save(array $items, int $ownerId): array
    {
        $regions = Region::pluck('id', 'label')->all();

        return DB::transaction(function () use ($items, $ownerId, $regions) {
            $items = collect($items)->keyBy(fn ($item) => self::key($item));
            $cards = Resource::whereNotNull('source_key')->get()->keyBy('source_key');
            $deleted = DB::table('deleted_resource_sources')->pluck('source_key')->flip();
            $moved = $this->findMoved($items->diffKeys($cards)->diffKeys($deleted), $cards->diffKeys($items));
            $result = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'deleted_by_hand' => 0,
                'missing' => $cards->diffKeys($items)->count() - count($moved)];

            foreach ($items as $key => $item) {
                if (isset($deleted[$key])) {
                    $result['deleted_by_hand']++;
                    continue;
                }

                $region = $regions[RegionByAddress::find($item['address'])] ?? null;
                $data = [
                    'website' => $item['website'],
                    'address' => $item['address'],
                    'phone' => $item['phone'],
                    'category' => $item['category'],
                    'region_ids' => $region ? [$region] : [],
                ];

                $card = $cards[$key] ?? $moved[$key] ?? null;
                if (!$card) {
                    (new Resource())->forceFill([
                        ...$data,
                        'title' => $item['title'],
                        'short_description' => '',
                        'description' => '',
                        'owner_id' => $ownerId,
                        'parameters' => [],
                        'company' => [],
                        'source_url' => $item['source_url'],
                        'source_key' => $key,
                        'source_data' => $data,
                    ])->save();
                    $result['created']++;
                    continue;
                }

                $changed = false;
                foreach ($data as $field => $value) {
                    $before = $card->source_data[$field] ?? null;
                    if ($value !== $before && $card->$field === $before) {
                        $card->$field = $value;
                        $changed = true;
                    }
                }
                $card->forceFill(['source_key' => $key]);
                // jsonb does not keep the order of keys, so compare without it.
                if ($card->source_data != $data) {
                    $card->source_data = $data;
                }
                $card->save();
                $result[$changed ? 'updated' : 'unchanged']++;
            }

            return $result;
        });
    }

    /**
     * The key of a card holds the address. When one card of a name has left a list and one of the same name
     * has appeared in it, that is the same company at a new address.
     *
     * @return array<string, Resource> new key => card
     */
    private function findMoved(Collection $newItems, Collection $lostCards): array
    {
        $name = fn ($row) => $row['source_url'] . '|' . self::normalize($row['title']);
        $lost = $lostCards->groupBy($name);
        $moved = [];
        foreach ($newItems->groupBy($name, true) as $group => $items) {
            if ($items->count() === 1 && ($lost[$group] ?? collect())->count() === 1) {
                $moved[$items->keys()->first()] = $lost[$group]->first();
            }
        }

        return $moved;
    }

    private function readList(string $url): array
    {
        $rows = [];
        $first = null;

        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            $html = $this->fetch($page === 1 ? $url : $url . (str_contains($url, '?') ? '&' : '?') . "PAGEN_1=$page");
            $pageRows = $this->parse($html, $url);
            if (!$pageRows) {
                throw new RuntimeException("No companies found at $url, page $page: the layout of the source may have changed");
            }
            // There is no error after the last page: the source shows the first one again.
            if ($page > 1 && $pageRows === $first) {
                return $rows;
            }

            $first ??= $pageRows;
            $rows = [...$rows, ...$pageRows];
            if (!str_contains($html, 'PAGEN_1=')) {
                return $rows;
            }
        }

        throw new RuntimeException("More than " . self::MAX_PAGES . " pages at $url");
    }

    private function parse(string $html, string $sourceUrl): array
    {
        $rows = [];
        $crawler = new Crawler();
        $crawler->addHtmlContent($html, 'UTF-8');

        foreach ($crawler->filter('#item_list > .section') as $node) {
            $section = new Crawler($node);
            $title = $this->text($section->filter('.company .name'));
            if ($title === null) {
                continue;
            }

            $website = null;
            $phones = [];
            // The lists differ in columns, and the cinemas keep the site and the phone in one of them:
            // a link is told from a phone by its look.
            foreach ($section->filter('.contact a, .street a') as $link) {
                $text = $this->clean($link->textContent);
                if ($text === '') {
                    continue;
                }
                if ($site = $this->website($text)) {
                    $website ??= $site;
                } elseif (preg_match('/\d.*\d.*\d/u', $text)) {
                    $phones[] = $text;
                }
            }

            $rows[] = [
                'title' => mb_substr($title, 0, 255),
                'website' => $website,
                'address' => $this->text($section->filter('.street')),
                'phone' => $phones ? mb_substr(implode(', ', array_unique($phones)), 0, 255) : null,
                'source_url' => $sourceUrl,
            ];
        }

        return $rows;
    }

    private function website(string $text): ?string
    {
        $text = preg_replace('/\s+/u', '', $text);
        if (!preg_match('~^(https?://)?((?:[\p{L}\d_-]+\.)+\p{L}[\p{L}\d-]+)(:\d+)?([/?#].*)?$~ui', $text, $match)) {
            return null;
        }

        $url = ($match[1] ?: 'http://') . substr($text, strlen($match[1]));

        return mb_strlen($url) <= 255 ? $url : null;
    }

    /** The same company in several lists becomes one card with several categories. */
    private function merge(array $items): array
    {
        $merged = [];
        $seen = [];

        foreach ($items as $item) {
            $keys = [];
            foreach (['address', 'phone'] as $field) {
                if (self::normalize($item[$field]) !== '') {
                    $keys[] = $field . '|' . self::normalize($item['title']) . '|' . self::normalize($item[$field]);
                }
            }
            $keys = $keys ?: ['title|' . self::normalize($item['title'])];

            $index = null;
            foreach ($keys as $key) {
                $match = $seen[$key] ?? null;
                // Cinemas of one chain share a phone, so within a list only the address tells a repeat.
                if ($match !== null && str_starts_with($key, 'phone|') && array_intersect($merged[$match]['category'], $item['category'])) {
                    continue;
                }
                $index ??= $match;
            }
            if ($index === null) {
                $merged[] = $item;
                $index = array_key_last($merged);
            } else {
                $merged[$index]['category'] = array_values(array_unique([...$merged[$index]['category'], ...$item['category']]));
                foreach (['website', 'address', 'phone'] as $field) {
                    $merged[$index][$field] ??= $item[$field];
                }
            }
            foreach ($keys as $key) {
                $seen[$key] ??= $index;
            }
        }

        return $merged;
    }

    private static function key(array $item): string
    {
        return sha1(self::normalize($item['title']) . '|' . self::normalize($item['address'] ?? $item['phone']));
    }

    private static function normalize(?string $text): string
    {
        return preg_replace('/[^\p{L}\d]+/u', '', mb_strtolower($text ?? ''));
    }

    private function text(Crawler $nodes): ?string
    {
        $text = $nodes->count() ? $this->clean($nodes->first()->text('', false)) : '';

        return $text === '' ? null : $text;
    }

    private function clean(string $text): string
    {
        $text = preg_replace('/[\s\x{00A0}]+/u', ' ', $text);

        return trim(preg_replace('/ ,/u', ',', $text));
    }

    private function fetch(string $url): string
    {
        for ($attempt = 1; ; $attempt++) {
            usleep($this->delayMs * 1000);
            try {
                return $this->client->request('GET', $url, [
                    'timeout' => 30,
                    'headers' => ['User-Agent' => 'Mozilla/5.0'],
                ])->getContent();
            } catch (ExceptionInterface $e) {
                if ($attempt === self::ATTEMPTS) {
                    throw new RuntimeException("Failed to read $url: " . $e->getMessage(), 0, $e);
                }
            }
        }
    }
}
