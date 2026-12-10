<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * The shapes a proposal is built from.
 *
 * A proposal's `sections` column is an ordered list of
 * {key, type, data}. Two section types exist:
 *
 * - `cover`: the dark title sheet (eyebrow, client logo, title, subtitle, the
 *   prepared-by / client / date row).
 * - `section`: one numbered heading ("01 Executive Summary") and a list of
 *   blocks. `new_page` starts a fresh A4 sheet before it -- that is how the
 *   Print Bazzar design's 22 pages are reproduced without storing pages.
 *
 * Block types are the patterns the Print Bazzar design actually uses, so the
 * document renders the way the design does rather than as generic markdown.
 *
 * The editor (resources/js/proposal-editor.js) works on this same stored
 * shape and posts it back whole; normalizeSections() is run on every save and
 * every read, so it is the one gate on what is kept -- and a view never
 * guards against a missing key.
 */
class ProposalBlocks
{
    public const SECTION_TYPES = [
        'cover' => 'Cover',
        'section' => 'Numbered section',
    ];

    public const BLOCK_TYPES = [
        'paragraph' => 'Paragraph',
        'subheading' => 'Subheading',
        'list' => 'List',
        'table' => 'Table',
        'callout' => 'Callout box',
        'cards' => 'Cards grid',
        'flow' => 'Flow of steps',
        'chips' => 'Pills',
        'note' => 'Tagged note',
        'legend' => 'How-to-read legend',
        'total' => 'Total bar',
        'stack' => 'Technology stack',
        'architecture' => 'Architecture layers',
        'swimlane' => 'Swimlane flow map',
        'chart' => 'Chart',
        'image' => 'Picture',
        // Made for the slide-deck format (Proposal::FORMAT_DECK), where they
        // are interactive; the A4 document and the PDF draw a still version.
        'stats' => 'Big numbers',
        'video' => 'Video',
        'problems' => 'Problem picker',
        'tabs' => 'Tabbed list',
        'packages' => 'Packages',
        'compare' => 'Compare table',
        'payment_plan' => 'Payment plan',
        'checklist' => 'Next steps and decision',
    ];

    /** The block types made for the slide deck (see BLOCK_TYPES). */
    public const DECK_BLOCK_TYPES = ['stats', 'video', 'problems', 'tabs', 'packages', 'compare', 'payment_plan', 'checklist'];

    /** Uploaded or portfolio videos a proposal may play. */
    public const VIDEO_EXTENSIONS = ['mp4', 'webm', 'mov', 'm4v'];

    /** How a section sits in the deck: alternate automatically, or forced. */
    public const THEMES = ['auto', 'dark', 'light'];

    /** The three tags the design uses to mark who a statement belongs to. */
    public const TAGS = [
        'requirement' => 'Client Requirement',
        'recommendation' => 'Proposed Recommendation',
        'optional' => 'Optional / Future',
    ];

    /** Logos bundled under public/images/proposals/tech/{key}.svg. */
    public const TECH_LOGOS = ['livewire', 'laravel', 'mysql', 'razorpay', 'flutter'];

    /* ------------------------------------------------------------------ */
    /*  Normalising stored JSON */
    /* ------------------------------------------------------------------ */

    /**
     * @param  array<int, mixed>  $sections
     * @return list<array{key: string, type: string, data: array<string, mixed>}>
     */
    public static function normalizeSections(array $sections): array
    {
        $out = [];
        $seen = [];

        foreach ($sections as $section) {
            if (! is_array($section)) {
                continue;
            }

            $type = array_key_exists($section['type'] ?? null, self::SECTION_TYPES) ? $section['type'] : 'section';
            $key = self::cleanKey($section['key'] ?? null);

            // A duplicated key would make two sections share one comment
            // thread; the second one gets a fresh key instead.
            if ($key === null || isset($seen[$key])) {
                $key = self::newKey();
            }
            $seen[$key] = true;

            $data = is_array($section['data'] ?? null) ? $section['data'] : [];

            $out[] = [
                'key' => $key,
                'type' => $type,
                'data' => $type === 'cover' ? self::normalizeCover($data) : self::normalizeSection($data),
            ];
        }

        return $out;
    }

    public static function newKey(): string
    {
        return 's-'.Str::lower(Str::random(8));
    }

    private static function cleanKey(mixed $key): ?string
    {
        if (! is_string($key)) {
            return null;
        }

        $key = Str::limit(preg_replace('/[^a-z0-9\-]/', '', Str::lower($key)), 60, '');

        return $key === '' ? null : $key;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalizeCover(array $data): array
    {
        return [
            'eyebrow' => self::str($data['eyebrow'] ?? 'Project Proposal'),
            'brand' => in_array($data['brand'] ?? null, ['app_studio', 'production'], true) ? $data['brand'] : 'app_studio',
            'prepared_for_label' => self::str($data['prepared_for_label'] ?? 'Prepared for'),
            'client_logo' => self::logoPath($data['client_logo'] ?? null),
            'title' => self::str($data['title'] ?? ''),
            'subtitle' => self::str($data['subtitle'] ?? ''),
            'prepared_by' => self::str($data['prepared_by'] ?? 'Chakra App Studio'),
            'client_name' => self::str($data['client_name'] ?? ''),
            'date_label' => self::str($data['date_label'] ?? ''),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalizeSection(array $data): array
    {
        $blocks = [];
        foreach ((array) ($data['blocks'] ?? []) as $block) {
            if (is_array($block) && array_key_exists($block['type'] ?? null, self::BLOCK_TYPES)) {
                $blocks[] = self::normalizeBlock($block);
            }
        }

        return [
            'number' => self::str($data['number'] ?? '', 8),
            'title' => self::str($data['title'] ?? ''),
            'new_page' => (bool) ($data['new_page'] ?? false),
            // Deck-only: the big statement under the eyebrow (**word** is
            // picked out in the accent colour), one line of lede under it,
            // and whether the slide is dark or light.
            'headline' => self::str($data['headline'] ?? '', 300),
            'lede' => self::str($data['lede'] ?? '', 1000),
            'theme' => self::oneOf($data['theme'] ?? null, self::THEMES),
            'blocks' => $blocks,
        ];
    }

    /**
     * @param  array<string, mixed>  $b
     * @return array<string, mixed>
     */
    public static function normalizeBlock(array $b): array
    {
        $type = $b['type'];

        return ['type' => $type] + match ($type) {
            'paragraph' => [
                'text' => self::str($b['text'] ?? '', 5000),
                'tone' => self::oneOf($b['tone'] ?? null, ['default', 'muted', 'fine']),
            ],
            'subheading' => ['text' => self::str($b['text'] ?? '')],
            'list' => [
                'items' => self::strList($b['items'] ?? []),
                'ordered' => (bool) ($b['ordered'] ?? false),
                'boxed' => (bool) ($b['boxed'] ?? false),
            ],
            'table' => [
                'header' => self::strList($b['header'] ?? [], keepEmpty: true),
                'rows' => array_values(array_map(
                    fn ($row) => self::strList(is_array($row) ? $row : [], keepEmpty: true),
                    array_filter((array) ($b['rows'] ?? []), 'is_array')
                )),
                'first_col_bold' => (bool) ($b['first_col_bold'] ?? false),
                'last_col_right' => (bool) ($b['last_col_right'] ?? false),
                'last_row_bold' => (bool) ($b['last_row_bold'] ?? false),
                'first_col_width' => max(0, min(60, (int) ($b['first_col_width'] ?? 0))),
            ],
            'callout' => [
                'text' => self::str($b['text'] ?? '', 2000),
                'tone' => self::oneOf($b['tone'] ?? null, ['brand', 'gray', 'outline']),
            ],
            'cards' => [
                'items' => array_values(array_map(fn ($i) => [
                    'label' => self::str($i['label'] ?? ''),
                    'text' => self::str($i['text'] ?? '', 1000),
                ], array_filter((array) ($b['items'] ?? []), 'is_array'))),
                'columns' => max(1, min(4, (int) ($b['columns'] ?? 2))),
                'variant' => self::oneOf($b['variant'] ?? null, ['labelled', 'plain', 'stat']),
            ],
            'flow' => [
                'steps' => self::strList($b['steps'] ?? []),
                'tone' => self::oneOf($b['tone'] ?? null, ['light', 'dark', 'line']),
                'numbered' => (bool) ($b['numbered'] ?? false),
                'columns' => max(0, min(10, (int) ($b['columns'] ?? 0))),
            ],
            'chips' => ['items' => self::strList($b['items'] ?? [])],
            'note' => [
                'tag' => self::oneOf($b['tag'] ?? null, array_keys(self::TAGS), 'recommendation'),
                'text' => self::str($b['text'] ?? '', 2000),
            ],
            'legend' => [
                'title' => self::str($b['title'] ?? 'How to read this proposal'),
                'items' => array_values(array_map(fn ($i) => [
                    'tag' => self::oneOf($i['tag'] ?? null, array_keys(self::TAGS), 'requirement'),
                    'label' => self::str($i['label'] ?? ''),
                    'note' => self::str($i['note'] ?? ''),
                ], array_filter((array) ($b['items'] ?? []), 'is_array'))),
            ],
            'total' => [
                'label' => self::str($b['label'] ?? ''),
                'value' => self::str($b['value'] ?? ''),
            ],
            'stack' => [
                'items' => array_values(array_map(fn ($i) => [
                    'category' => self::str($i['category'] ?? ''),
                    'name' => self::str($i['name'] ?? ''),
                    'logo' => in_array($i['logo'] ?? null, self::TECH_LOGOS, true) ? $i['logo'] : '',
                ], array_filter((array) ($b['items'] ?? []), 'is_array'))),
            ],
            'architecture' => [
                'layers' => array_values(array_map(fn ($l) => [
                    'label' => self::str($l['label'] ?? ''),
                    'style' => self::oneOf($l['style'] ?? null, ['light', 'dark', 'outline']),
                    'columns' => max(1, min(6, (int) ($l['columns'] ?? 4))),
                    'items' => array_values(array_map(fn ($i) => [
                        'text' => self::str($i['text'] ?? ''),
                        'dashed' => (bool) ($i['dashed'] ?? false),
                    ], array_filter((array) ($l['items'] ?? []), 'is_array'))),
                ], array_filter((array) ($b['layers'] ?? []), 'is_array'))),
            ],
            'swimlane' => [
                'lanes' => array_pad(array_slice(self::strList($b['lanes'] ?? [], keepEmpty: true), 0, 3), 3, ''),
                'rows' => array_values(array_map(
                    fn ($row) => array_pad(array_slice(array_values(array_map(fn ($c) => [
                        'text' => self::str(is_array($c) ? ($c['text'] ?? '') : ''),
                        'loop' => is_array($c) && (bool) ($c['loop'] ?? false),
                    ], (array) $row)), 0, 3), 3, ['text' => '', 'loop' => false]),
                    array_filter((array) ($b['rows'] ?? []), 'is_array')
                )),
                'legend' => (bool) ($b['legend'] ?? true),
            ],
            'chart' => [
                'title' => self::str($b['title'] ?? ''),
                'kind' => self::oneOf($b['kind'] ?? null, ['bar', 'donut', 'funnel']),
                'items' => array_values(array_map(fn ($i) => [
                    'label' => self::str($i['label'] ?? ''),
                    'value' => max(0.0, (float) ($i['value'] ?? 0)),
                ], array_filter((array) ($b['items'] ?? []), 'is_array'))),
                'suffix' => self::str($b['suffix'] ?? '', 12),
                'caption' => self::str($b['caption'] ?? '', 500),
            ],
            'image' => [
                'path' => self::imagePath($b['path'] ?? null),
                'caption' => self::str($b['caption'] ?? '', 500),
                'size' => self::oneOf($b['size'] ?? null, ['full', 'medium']),
            ],
            'stats' => [
                'items' => array_values(array_map(fn ($i) => [
                    'value' => self::str($i['value'] ?? '', 40),
                    'label' => self::str($i['label'] ?? '', 200),
                ], array_filter((array) ($b['items'] ?? []), 'is_array'))),
                'caption' => self::str($b['caption'] ?? '', 500),
            ],
            'video' => [
                'path' => self::videoPath($b['path'] ?? null),
                'url' => self::url($b['url'] ?? null),
                'poster' => self::posterPath($b['poster'] ?? null),
                'title' => self::str($b['title'] ?? '', 200),
                'caption' => self::str($b['caption'] ?? '', 500),
                'shape' => self::oneOf($b['shape'] ?? null, ['portrait', 'landscape', 'square']),
            ],
            'problems' => [
                'prompt' => self::str($b['prompt'] ?? '', 300),
                'items' => array_values(array_map(fn ($i) => [
                    'title' => self::str($i['title'] ?? '', 200),
                    'text' => self::str($i['text'] ?? '', 1000),
                    'fix' => self::str($i['fix'] ?? '', 1000),
                    'points_to' => max(0, min(9, (int) ($i['points_to'] ?? 0))),
                ], array_filter((array) ($b['items'] ?? []), 'is_array'))),
            ],
            'tabs' => [
                'items' => array_values(array_map(fn ($i) => [
                    'label' => self::str($i['label'] ?? '', 120),
                    'title' => self::str($i['title'] ?? '', 200),
                    'text' => self::str($i['text'] ?? '', 2000),
                    'footnote' => self::str($i['footnote'] ?? '', 300),
                ], array_filter((array) ($b['items'] ?? []), 'is_array'))),
            ],
            'packages' => [
                'items' => array_values(array_map(fn ($i) => [
                    'name' => self::str($i['name'] ?? '', 120),
                    'tagline' => self::str($i['tagline'] ?? '', 300),
                    'price' => self::str($i['price'] ?? '', 80),
                    'delivery' => self::str($i['delivery'] ?? '', 120),
                    'maintenance' => self::str($i['maintenance'] ?? '', 160),
                    'features' => self::strList($i['features'] ?? []),
                    'schedule' => array_values(array_map(fn ($r) => [
                        'label' => self::str($r['label'] ?? '', 120),
                        'percent' => max(0, min(100, (int) ($r['percent'] ?? 0))),
                        'amount' => self::amount($r['amount'] ?? ''),
                    ], array_filter((array) ($i['schedule'] ?? []), 'is_array'))),
                    'maintenance_amount' => self::amount($i['maintenance_amount'] ?? ''),
                    'milestones' => array_values(array_map(fn ($m) => [
                        'when' => self::str($m['when'] ?? '', 80),
                        'title' => self::str($m['title'] ?? '', 200),
                        'text' => self::str($m['text'] ?? '', 500),
                    ], array_filter((array) ($i['milestones'] ?? []), 'is_array'))),
                ], array_filter((array) ($b['items'] ?? []), 'is_array'))),
                'note' => self::str($b['note'] ?? '', 500),
            ],
            'compare' => [
                'header' => self::strList($b['header'] ?? [], keepEmpty: true),
                'rows' => array_values(array_map(
                    fn ($row) => self::strList(is_array($row) ? $row : [], keepEmpty: true),
                    array_filter((array) ($b['rows'] ?? []), 'is_array')
                )),
                'diff_toggle' => (bool) ($b['diff_toggle'] ?? true),
            ],
            'payment_plan' => [
                'gst_rate' => max(0, min(28, (int) ($b['gst_rate'] ?? 18))),
                'caption' => self::str($b['caption'] ?? '', 500),
            ],
            'checklist' => [
                'items' => self::strList($b['items'] ?? []),
                'button' => self::str($b['button'] ?? 'Go ahead with {package}', 120),
                'message' => self::str($b['message'] ?? '', 2000),
                'signoff' => self::str($b['signoff'] ?? '', 120),
            ],
        };
    }

    /**
     * A chart's bar lengths as a share of its largest value, so the drawing
     * scales to whatever the numbers are -- and an all-zero chart draws
     * empty bars rather than dividing by nothing.
     *
     * @param  array<int, array{label: string, value: float}>  $items
     * @return list<array{label: string, value: float, share: float, percent: float}>
     */
    public static function chartRows(array $items): array
    {
        $max = max([0.0, ...array_column($items, 'value')]);
        $sum = array_sum(array_column($items, 'value'));

        return array_values(array_map(fn ($i) => $i + [
            'share' => $max > 0 ? $i['value'] / $max : 0.0,
            'percent' => $sum > 0 ? $i['value'] / $sum * 100 : 0.0,
        ], $items));
    }

    /** A number the way a proposal reader expects it: no ".0" on a whole one. */
    public static function chartValue(float $value, string $suffix = ''): string
    {
        $text = floor($value) == $value ? number_format($value) : number_format($value, 1);

        return $text.$suffix;
    }

    /**
     * The picture a PDF can actually draw.
     *
     * DomPDF's SVG support is thin, so an SVG picture keeps a rasterised PNG
     * beside it with the same name; the PDF uses that when it exists and the
     * web page keeps the crisp SVG.
     */
    public static function pdfImagePath(string $path): string
    {
        if (str_ends_with(Str::lower($path), '.svg')) {
            $png = substr($path, 0, -4).'.png';

            if (is_file(public_path($png))) {
                return $png;
            }
        }

        return $path;
    }

    /* ------------------------------------------------------------------ */
    /*  Rendering helpers */
    /* ------------------------------------------------------------------ */

    /**
     * Escape, then allow the three inline marks the design uses:
     * **bold**, [ok]green bold[/ok] and [warn]amber bold[/warn].
     * Escaped first, so nothing a staff member types becomes live markup.
     */
    public static function inline(?string $text): string
    {
        $html = e((string) $text);

        $html = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $html);
        $html = preg_replace('/\[ok\](.+?)\[\/ok\]/s', '<strong class="cp-ok">$1</strong>', $html);
        $html = preg_replace('/\[warn\](.+?)\[\/warn\]/s', '<strong class="cp-warn">$1</strong>', $html);

        return $html;
    }

    /**
     * A paragraph block's text split on blank lines, so one block can carry
     * several paragraphs.
     *
     * @return list<string>
     */
    public static function paragraphs(?string $text): array
    {
        return array_values(array_filter(
            array_map('trim', preg_split('/\R\s*\R/', (string) $text)),
            fn ($p) => $p !== ''
        ));
    }

    /**
     * Group sections into sheets: the cover is always its own sheet, and a
     * section with new_page starts a new one.
     *
     * @param  list<array{key: string, type: string, data: array<string, mixed>}>  $sections
     * @return list<array{cover: bool, sections: list<array<string, mixed>>}>
     */
    public static function sheets(array $sections): array
    {
        $sheets = [];

        foreach ($sections as $section) {
            if ($section['type'] === 'cover') {
                $sheets[] = ['cover' => true, 'sections' => [$section]];

                continue;
            }

            $last = array_key_last($sheets);
            if ($last === null || $sheets[$last]['cover'] || $section['data']['new_page']) {
                $sheets[] = ['cover' => false, 'sections' => []];
                $last = array_key_last($sheets);
            }

            $sheets[$last]['sections'][] = $section;
        }

        return $sheets;
    }

    /**
     * Where a video block plays from: the uploaded / portfolio file, or an
     * embeddable player for a link (YouTube, Vimeo, Instagram, Google
     * Drive). A link no player understands is shown as a "Watch" button.
     *
     * @param  array<string, mixed>  $block
     * @return array{kind: 'file'|'embed'|'link'|'none', src: string}
     */
    public static function videoSource(array $block): array
    {
        if (($block['path'] ?? '') !== '') {
            return ['kind' => 'file', 'src' => asset($block['path'])];
        }

        $url = (string) ($block['url'] ?? '');
        if ($url === '') {
            return ['kind' => 'none', 'src' => ''];
        }

        $patterns = [
            '~(?:youtube\.com/(?:watch\?(?:.*&)?v=|shorts/|embed/|live/)|youtu\.be/)([A-Za-z0-9_-]{6,20})~' => 'https://www.youtube-nocookie.com/embed/%s?rel=0&playsinline=1',
            '~vimeo\.com/(?:video/)?(\d{5,12})~' => 'https://player.vimeo.com/video/%s',
            '~instagram\.com/(?:[A-Za-z0-9_.]+/)?(?:reel|reels|p|tv)/([A-Za-z0-9_-]{5,40})~' => 'https://www.instagram.com/p/%s/embed',
            '~drive\.google\.com/(?:file/d/|open\?id=)([A-Za-z0-9_-]{10,80})~' => 'https://drive.google.com/file/d/%s/preview',
        ];

        foreach ($patterns as $pattern => $embed) {
            if (preg_match($pattern, $url, $m)) {
                return ['kind' => 'embed', 'src' => sprintf($embed, $m[1])];
            }
        }

        if (preg_match('/\.(mp4|webm|m4v|mov)(\?|$)/i', $url)) {
            return ['kind' => 'file', 'src' => $url];
        }

        return ['kind' => 'link', 'src' => $url];
    }

    /**
     * The deck headline with **word** picked out in the accent colour --
     * escaped first, like inline(), so nothing typed becomes markup.
     */
    public static function headline(?string $text): string
    {
        return preg_replace('/\*\*(.+?)\*\*/s', '<em>$1</em>', e((string) $text));
    }

    /**
     * A schedule amount as rupees: "25500" or a range "7500-9000", with an
     * optional multiplier (GST).
     */
    public static function rupees(string $amount, float $times = 1.0): string
    {
        if ($amount === '') {
            return '';
        }

        $fmt = fn (string $n) => '₹'.self::indian((int) round(((float) $n) * $times));

        return implode('–', array_map($fmt, explode('-', $amount)));
    }

    /** 1234567 as 12,34,567 -- the grouping an Indian reader expects. */
    public static function indian(int $n): string
    {
        $s = (string) abs($n);
        if (strlen($s) > 3) {
            $last = substr($s, -3);
            $rest = substr($s, 0, -3);
            $s = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest).','.$last;
        }

        return ($n < 0 ? '-' : '').$s;
    }

    /**
     * The packages block of a deck, if it has one: the payment plan, the
     * compare table and the decision all read from it.
     *
     * @param  list<array<string, mixed>>  $sections
     * @return list<array<string, mixed>>
     */
    public static function packagesOf(array $sections): array
    {
        foreach ($sections as $section) {
            foreach ($section['data']['blocks'] ?? [] as $block) {
                if ($block['type'] === 'packages') {
                    return $block['items'];
                }
            }
        }

        return [];
    }

    public static function techLogoPath(string $key): ?string
    {
        $path = 'images/proposals/tech/'.$key.'.svg';

        return in_array($key, self::TECH_LOGOS, true) && is_file(public_path($path)) ? $path : null;
    }

    /* ------------------------------------------------------------------ */
    /*  Small normalisers */
    /* ------------------------------------------------------------------ */

    private static function str(mixed $value, int $max = 500): string
    {
        return is_scalar($value) ? Str::limit(trim((string) $value), $max, '') : '';
    }

    /** @return list<string> */
    private static function strList(mixed $items, bool $keepEmpty = false): array
    {
        $out = array_map(fn ($i) => self::str($i, 1000), array_values((array) $items));

        return $keepEmpty ? $out : array_values(array_filter($out, fn ($i) => $i !== ''));
    }

    /** @param list<string> $allowed */
    private static function oneOf(mixed $value, array $allowed, ?string $default = null): string
    {
        return in_array($value, $allowed, true) ? $value : ($default ?? $allowed[0]);
    }

    /**
     * A cover logo must be a file under public/ that this app put there --
     * bundled proposal art or an upload -- never an arbitrary path or URL.
     */
    private static function logoPath(mixed $path): ?string
    {
        if (! is_string($path) || $path === '' || str_contains($path, '..')) {
            return null;
        }

        return str_starts_with($path, 'images/proposals/') || str_starts_with($path, 'uploads/proposals/') ? $path : null;
    }

    /**
     * Same two roots as the cover logo, for the same reason: a proposal is
     * read by people outside the studio, so it may only point at pictures
     * made for proposals -- never at a client's receipts or a staff photo
     * that happens to live elsewhere under public/.
     */
    private static function imagePath(mixed $path): string
    {
        $path = self::logoPath($path);

        return $path !== null && preg_match('/\.(svg|png|jpe?g|webp)$/i', $path) ? $path : '';
    }

    /**
     * A video file this app stored: a proposal upload, or a portfolio video
     * (already made to be shown to prospects). Nothing else under public/.
     */
    private static function videoPath(mixed $path): string
    {
        if (! is_string($path) || $path === '' || str_contains($path, '..')) {
            return '';
        }

        $allowed = str_starts_with($path, 'uploads/proposals/') || str_starts_with($path, 'uploads/portfolio/');

        return $allowed && preg_match('/\.('.implode('|', self::VIDEO_EXTENSIONS).')$/i', $path) ? $path : '';
    }

    /** A video's still: proposal art, or a portfolio thumbnail. */
    private static function posterPath(mixed $path): string
    {
        if (is_string($path) && str_starts_with($path, 'uploads/portfolio/') && ! str_contains($path, '..')
            && preg_match('/\.(png|jpe?g|webp)$/i', $path)) {
            return $path;
        }

        return self::imagePath($path);
    }

    /** An http(s) link, or nothing -- never javascript: or a data: URL. */
    private static function url(mixed $url): string
    {
        if (! is_string($url)) {
            return '';
        }

        $url = trim($url);

        return preg_match('~^https?://[^\s<>"]+$~i', $url) && strlen($url) <= 1000 ? $url : '';
    }

    /** "25500", "25,500" or "7500-9000" kept as plain digits; anything else is dropped. */
    private static function amount(mixed $value): string
    {
        if (! is_scalar($value)) {
            return '';
        }

        $clean = preg_replace('/[₹,\s]/u', '', (string) $value);
        $clean = str_replace('–', '-', $clean);

        return preg_match('/^\d{1,9}(-\d{1,9})?$/', $clean) ? $clean : '';
    }
}
