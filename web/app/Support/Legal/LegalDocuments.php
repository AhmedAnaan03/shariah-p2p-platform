<?php

namespace App\Support\Legal;

use Illuminate\Support\Str;
use InvalidArgumentException;
use League\CommonMark\GithubFlavoredMarkdownConverter;

/**
 * PB-65: the three legal documents, as versioned content. Each version is a Markdown file in
 * resources/legal ({slug}-{version}.md), never edited once published: a change is a new file and
 * a new entry here. CURRENT names the version in force and the date it took effect. A user who
 * accepted an earlier version of a document is asked to accept the new one on their next page
 * (RequireCurrentLegalAcceptance).
 *
 * The page renders the file to HTML on the server (league/commonmark, which Laravel already
 * ships), with an id on every second-level heading for the table of contents. The files are
 * written by us, not users, and raw HTML in them is stripped anyway.
 */
final class LegalDocuments
{
    public const TERMS = 'terms';

    public const PRIVACY = 'privacy';

    public const RISK = 'risk_disclosure';

    /** slug => [title, URL path, version in force, effective date] */
    public const CURRENT = [
        self::TERMS => ['title' => 'Terms of Use', 'path' => '/terms', 'version' => '1.0', 'effective' => '2026-12-05'],
        // PB-69: 1.2 adds the date of birth and age check, and the automatic credit report checks.
        self::PRIVACY => ['title' => 'Privacy Policy', 'path' => '/privacy', 'version' => '1.2', 'effective' => '2026-12-09'],
        self::RISK => ['title' => 'Risk Disclosure', 'path' => '/risk-disclosure', 'version' => '1.1', 'effective' => '2026-12-08'],
    ];

    /**
     * Tests only: pretend a newer version is in force (slug => [version, effective]), to check
     * that users are asked to accept it. reset() puts CURRENT back.
     *
     * @var array<string, array{version: string, effective: string}>
     */
    private static array $published = [];

    /** @param  array<string, array{version: string, effective: string}>  $versions */
    public static function publishForTesting(array $versions): void
    {
        self::$published = $versions;
    }

    public static function reset(): void
    {
        self::$published = [];
    }

    /**
     * Every document in force: CURRENT, with any version published for a test.
     *
     * @return array<string, array{title: string, path: string, version: string, effective: string}>
     */
    public static function all(): array
    {
        return array_replace_recursive(self::CURRENT, self::$published);
    }

    /** The documents agreed to when registering. */
    public const AT_REGISTRATION = [self::TERMS, self::PRIVACY];

    public static function version(string $slug): string
    {
        return self::meta($slug)['version'];
    }

    /**
     * @return array{title: string, path: string, version: string, effective: string}
     */
    public static function meta(string $slug): array
    {
        return self::all()[$slug] ?? throw new InvalidArgumentException("Unknown legal document \"{$slug}\".");
    }

    /**
     * The document in force, rendered for its page:
     *
     *   notice    the opening "academic prototype" paragraph, shown as an Alert: its bold first
     *             sentence as the title, the rest as the body;
     *   glance    the bullets under "## At a glance" (Privacy Policy, Risk Disclosure), shown as a
     *             summary card; they repeat the full text and say nothing it doesn't;
     *   sections  one per remaining second-level heading: its id (for the anchor link and the table
     *             of contents), title and HTML;
     *   contents  the sections' ids and titles, for the table of contents;
     *   text      the whole document as plain text, for tests and searches.
     *
     * @return array{slug: string, title: string, version: string, effective: string, notice: ?array{title: string, body: string}, glance: list<string>, sections: list<array{id: string, title: string, html: string}>, contents: list<array{id: string, title: string}>, text: string}
     */
    public static function render(string $slug): array
    {
        $meta = self::meta($slug);
        $markdown = trim(file_get_contents(resource_path("legal/{$slug}-{$meta['version']}.md")));
        $converter = new GithubFlavoredMarkdownConverter(['html_input' => 'strip', 'allow_unsafe_links' => false]);

        // Split on second-level headings: the part before the first is the opening notice.
        $parts = preg_split('/^## (.+)$/m', $markdown, -1, PREG_SPLIT_DELIM_CAPTURE);
        $intro = trim(array_shift($parts));
        $notice = preg_match('/^\*\*(.+?)\*\*\s*(.*)$/s', $intro, $match) ? ['title' => $match[1], 'body' => trim($match[2])] : null;

        $glance = [];
        $sections = [];
        for ($i = 0; $i < count($parts); $i += 2) {
            [$title, $body] = [trim($parts[$i]), trim($parts[$i + 1] ?? '')];
            if ($title === 'At a glance') {
                preg_match_all('/^- (.+)$/m', $body, $bullets);
                $glance = $bullets[1];

                continue;
            }
            $id = Str::slug($title);
            $html = (string) $converter->convert($body);
            // Third-level headings, if a document has any, get an id too.
            $html = preg_replace_callback('/<h3>(.+?)<\/h3>/', fn (array $h) => '<h3 id="'.$id.'-'.Str::slug(strip_tags($h[1])).'">'.$h[1].'</h3>', $html);
            $sections[] = ['id' => $id, 'title' => $title, 'html' => $html];
        }

        $text = trim(implode("\n\n", [
            $notice === null ? $intro : "{$notice['title']} {$notice['body']}",
            ...($glance === [] ? [] : ['At a glance', ...$glance]),
            ...array_map(fn (array $section) => $section['title']."\n".html_entity_decode(strip_tags($section['html']), ENT_QUOTES | ENT_HTML5), $sections),
        ]));

        return [
            'slug' => $slug,
            'title' => $meta['title'],
            'version' => $meta['version'],
            'effective' => $meta['effective'],
            'notice' => $notice,
            'glance' => $glance,
            'sections' => $sections,
            'contents' => array_map(fn (array $section) => ['id' => $section['id'], 'title' => $section['title']], $sections),
            'text' => $text,
        ];
    }

    /**
     * One line on what each document is for, for the "Other documents" card.
     */
    public const DESCRIPTIONS = [
        self::TERMS => 'How the platform works, and what you agree to',
        self::PRIVACY => 'What we collect, who sees it and how long we keep it',
        self::RISK => 'What could go wrong when you invest',
    ];

    /**
     * Links to every document, for the footer, registration, the menu and Settings.
     *
     * @return list<array{slug: string, title: string, url: string, version: string, effective: string, description: ?string}>
     */
    public static function links(): array
    {
        return array_map(fn (string $slug, array $meta) => [
            'slug' => $slug,
            'title' => $meta['title'],
            'url' => $meta['path'],
            'version' => $meta['version'],
            'effective' => $meta['effective'],
            'description' => self::DESCRIPTIONS[$slug] ?? null,
        ], array_keys(self::all()), self::all());
    }
}
