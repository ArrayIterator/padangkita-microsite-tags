<?php

declare(strict_types=1);

namespace Padangkita\MicrositeTags;

final class Presets
{
    public static function all(): array
    {
        return [
            'stock-market-analyst' => [
                'label' => 'Stock Market Analyst',
                'hero_title' => 'Stock Market Analyst',
                'eyebrow' => 'Markets',
                'description' => 'Earnings, IPOs, dividends and the moves that matter, explained without the noise.',
                'ticker' => true,
                'disclaimer' => true,
                'sections' => [
                    ['title' => 'Latest market stories', 'subtag' => '', 'layout' => 'lead-grid', 'count' => 7, 'order' => 'hot'],
                    ['title' => 'Earnings', 'subtag' => 'earnings', 'layout' => 'grid', 'count' => 6, 'order' => 'latest'],
                    ['title' => 'IPOs and listings', 'subtag' => 'ipo', 'layout' => 'list-thumb', 'count' => 5, 'order' => 'latest'],
                    ['title' => 'Dividends and ETFs', 'subtag' => 'dividend', 'layout' => 'list-thumb', 'count' => 5, 'order' => 'latest'],
                    ['title' => 'Investing basics', 'subtag' => 'investing', 'layout' => 'list-text', 'count' => 6, 'order' => 'latest'],
                ],
            ],
            'generic' => [
                'label' => 'Generic microsite',
                'hero_title' => '',
                'eyebrow' => 'Microsite',
                'description' => '',
                'ticker' => false,
                'disclaimer' => false,
                'sections' => [
                    ['title' => 'Latest stories', 'subtag' => '', 'layout' => 'lead-grid', 'count' => 7, 'order' => 'hot'],
                    ['title' => 'More to read', 'subtag' => '', 'layout' => 'grid', 'count' => 9, 'order' => 'latest'],
                ],
            ],
            'games' => [
                'label' => 'Games hub',
                'hero_title' => 'Games',
                'eyebrow' => 'Play',
                'description' => 'Guides, releases and the games worth your time.',
                'ticker' => false,
                'disclaimer' => false,
                'sections' => [
                    ['title' => 'Latest in games', 'subtag' => '', 'layout' => 'lead-grid', 'count' => 7, 'order' => 'hot'],
                    ['title' => 'Guides and tips', 'subtag' => 'guides', 'layout' => 'grid', 'count' => 6, 'order' => 'latest'],
                ],
            ],
            'football' => [
                'label' => 'Football hub',
                'hero_title' => 'Football',
                'eyebrow' => 'Livescore',
                'description' => 'Live scores, fixtures, results and the stories behind the matches.',
                'ticker' => false,
                'disclaimer' => false,
                'livescore' => 'eng.1',
                'sections' => [
                    ['title' => 'Latest football stories', 'subtag' => '', 'layout' => 'lead-grid', 'count' => 7, 'order' => 'hot'],
                    ['title' => 'More to read', 'subtag' => '', 'layout' => 'grid', 'count' => 9, 'order' => 'latest'],
                ],
            ],
            'drama' => [
                'label' => 'Drama hub',
                'hero_title' => 'Drama',
                'eyebrow' => 'Watch',
                'description' => 'Short drama picks and where to watch them legally.',
                'ticker' => false,
                'disclaimer' => false,
                'sections' => [
                    ['title' => 'Latest drama picks', 'subtag' => '', 'layout' => 'lead-grid', 'count' => 7, 'order' => 'hot'],
                    ['title' => 'More to watch', 'subtag' => '', 'layout' => 'grid', 'count' => 9, 'order' => 'latest'],
                ],
            ],
        ];
    }

    public static function content(string $preset, string $tagSlug, string $heroTitle): string
    {
        $data = self::all()[$preset] ?? self::all()['generic'];
        $blocks = [];
        $blocks[] = self::block('padangkita/microsite-hero', [
            'eyebrow' => $data['eyebrow'],
            'title' => $heroTitle !== '' ? $heroTitle : $data['hero_title'],
            'description' => $data['description'],
            'accent' => 'primary',
        ]);
        if (!empty($data['livescore'])) {
            $blocks[] = self::block('padangkita/microsite-livescore', [
                'title' => '',
                'leagueSlug' => $data['livescore'],
                'mode' => 'today',
                'limit' => 10,
                'refreshInterval' => 30,
                'showLogo' => true,
            ]);
        }
        if ($data['ticker']) {
            $blocks[] = self::block('padangkita/microsite-ticker', ['symbols' => Blocks::DEFAULT_SYMBOLS]);
        }
        foreach ($data['sections'] as $index => $section) {
            $blocks[] = self::block('padangkita/microsite-article-list', [
                'uid' => 'section-' . ($index + 1),
                'heading' => $section['title'],
                'tagSlug' => $tagSlug,
                'subtagSlug' => $section['subtag'],
                'layout' => $section['layout'],
                'count' => $section['count'],
                'order' => $section['order'],
                'showImage' => $section['layout'] !== 'list-text',
                'showExcerpt' => in_array($section['layout'], ['lead-grid', 'grid'], true),
                'showDate' => true,
                'showAuthor' => false,
                'pagination' => $index === 0 ? 'load-more' : 'none',
                'manualIds' => '',
            ]);
        }
        if ($data['disclaimer']) {
            $blocks[] = self::block('padangkita/microsite-disclaimer', ['text' => Blocks::DEFAULT_DISCLAIMER]);
        }
        return implode("\n\n", $blocks);
    }

    private static function block(string $name, array $attrs): string
    {
        return '<!-- wp:' . $name . ' ' . wp_json_encode($attrs) . ' /-->';
    }
}
