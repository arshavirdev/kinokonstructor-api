<?php

namespace Tests\Unit;

use App\Service\Resources\ProficinemaScraper;
use App\Service\Resources\RegionByAddress;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class ProficinemaScraperTest extends TestCase
{
    public function test_reads_pages_until_the_first_one_repeats_and_joins_categories(): void
    {
        $client = new MockHttpClient(function (string $method, string $url) {
            if (str_ends_with($url, 'cinemas/') || str_contains($url, 'cinemas/?PAGEN_1=3')) {
                return new MockResponse($this->page($this->row('Мир', '<a>http://mir.ru</a><a>+7(495) 111-11-11</a>', ['г. Москва, ул.Мира, д.1']), true));
            }
            if (str_contains($url, 'cinemas/?PAGEN_1=2')) {
                return new MockResponse($this->page($this->row('Мир', '<a href="http://+7">+7(81153) 3-03-03</a><a href="tel:."></a>', ['г. Псков , ул.Мира, д.2'])
                    . $this->row('Мир', '<a>+7(81153) 3-03-03</a>', ['г. Остров, ул.Мира, д.3'])
                    . $this->row('Мир', '', ['г. Остров, ул. Мира, д. 3']), true));
            }
            if (str_ends_with($url, 'ID=147') || str_ends_with($url, 'ID=153')) {
                return new MockResponse($this->page($this->row('Парадиз &amp; Ко', '<a>+7 (495) 222-22-22</a>', ['Россия, г.Москва', '<a href="http://www.paradis.ru">www.paradis.ru</a>'])));
            }
            preg_match('/ID=(\d+)/', $url, $id);
            return new MockResponse($this->page($this->row("Компания $id[1]", '<a href="tel:"></a>', ['Россия', ''])));
        });

        $items = collect((new ProficinemaScraper($client, 0))->collect());

        $joined = $items->where('title', 'Парадиз & Ко')->values();
        $this->assertCount(1, $joined);
        $this->assertSame(['Кинокомпания', 'Кинопрокат'], $joined[0]['category']);
        $this->assertSame('http://www.paradis.ru', $joined[0]['website']);
        $this->assertSame('Россия, г.Москва', $joined[0]['address']);

        // Cinemas of one name are different cards, even with a common phone, unless the address is the same.
        $cinemas = $items->where('title', 'Мир')->values();
        $this->assertCount(3, $cinemas);
        $this->assertSame(['http://mir.ru', '+7(495) 111-11-11'], [$cinemas[0]['website'], $cinemas[0]['phone']]);
        $this->assertSame([null, '+7(81153) 3-03-03'], [$cinemas[1]['website'], $cinemas[1]['phone']]);
        $this->assertSame('г. Псков, ул.Мира, д.2', $cinemas[1]['address']);

        $this->assertNull($items->firstWhere('title', 'Компания 164')['phone']);
    }

    public function test_an_empty_list_is_an_error(): void
    {
        $this->expectException(RuntimeException::class);
        (new ProficinemaScraper(new MockHttpClient(fn () => new MockResponse($this->page(''))), 0))->collect();
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('addresses')]
    public function test_finds_the_region(?string $address, ?string $region): void
    {
        $this->assertSame($region, RegionByAddress::find($address));
    }

    public static function addresses(): array
    {
        return [
            ['Россия, г.Москва, ул.Рязанская, д.1', 'Москва'],
            ['г. Москва ул.Солянка, д.1', 'Москва'],
            ['Россия, Московская обл, деревня Островцы', 'Московская область'],
            ['Россия, Башкортостан, г. Уфа, ул. Высотная', 'Республика Башкортостан'],
            ['Россия, Республика Карелия, пос. Х', 'Республика Карелия'],
            ['г. Ростов - на- Дону, пр-т Космонавтов', 'Ростовская область'],
            ['г. Комсомольск-на Амуре, пр. Мира', 'Хабаровский край'],
            ['г. Железногорск (Курская область), ул.Ленина', 'Курская область'],
            ['г. Железногорск, ул.Ленина', null],
            ['г. Орёл, ул.50-летия Белгородской области', 'Орловская область'],
            ['Украина, г.Киев, ул.Московская', null],
            ['Республика Беларусь', null],
            ['ул.Республиканская, д.1', null],
            [null, null],
        ];
    }

    private function page(string $rows, bool $paged = false): string
    {
        return '<html><body>' . ($paged ? '<a href="?PAGEN_1=2">2</a>' : '')
            . '<div class="sections" id="item_list">' . $rows . '</div><div class="section"><div class="name">Меню</div></div></body></html>';
    }

    private function row(string $name, string $contact, array $streets): string
    {
        $columns = implode('', array_map(fn ($street) => "<div class=\"column\"><div class=\"street\">$street</div></div>", $streets));

        return "<div class=\"section\"><div class=\"contact\">$contact</div>$columns"
            . "<div class=\"company\"><div class=\"name\"> $name </div></div></div>";
    }
}
