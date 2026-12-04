<?php

namespace App\Support\Legal;

use Illuminate\Support\Str;
use InvalidArgumentException;
use League\CommonMark\GithubFlavoredMarkdownConverter;

/**
 * PB-65: the three legal documents, as versioned content. Each version is a Markdown file in
 * resources/legal ({slug}-{version}.md), never edited once published: a change is a new file and
 * a new entry here, and users accept the new version. CURRENT names the version in force and the
 * date it took effect.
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
        self::PRIVACY => ['title' => 'Privacy Policy', 'path' => '/privacy', 'version' => '1.0', 'effective' => '2026-12-05'],
        self::RISK => ['title' => 'Risk Disclosure', 'path' => '/risk-disclosure', 'version' => '1.0', 'effective' => '2026-12-05'],
    ];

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
        return self::CURRENT[$slug] ?? throw new InvalidArgumentException("Unknown legal document \"{$slug}\".");
    }

    /**
     * The document in force, rendered: its metadata, the HTML body and its table of contents.
     *
     * @return array{slug: string, title: string, version: string, effective: string, html: string, contents: list<array{id: string, title: string}>}
     */
    public static function render(string $slug): array
    {
        $meta = self::meta($slug);
        $markdown = file_get_contents(resource_path("legal/{$slug}-{$meta['version']}.md"));

        // Second-level headings make the table of contents; each gets an id to link to.
        $contents = [];
        $markdown = preg_replace_callback('/^## (.+)$/m', function (array $match) use (&$contents) {
            $id = Str::slug($match[1]);
            $contents[] = ['id' => $id, 'title' => $match[1]];

            return "## {$match[1]} {#{$id}}";
        }, $markdown);

        $converter = new GithubFlavoredMarkdownConverter(['html_input' => 'strip', 'allow_unsafe_links' => false]);
        $html = (string) $converter->convert($markdown);
        // CommonMark has no heading-attribute syntax by default: turn "Title {#id}" into an id.
        $html = preg_replace('/<h2>(.+?) \{#([a-z0-9-]+)\}<\/h2>/', '<h2 id="$2">$1</h2>', $html);

        return [
            'slug' => $slug,
            'title' => $meta['title'],
            'version' => $meta['version'],
            'effective' => $meta['effective'],
            'html' => $html,
            'contents' => $contents,
        ];
    }

    /**
     * Links to every document, for the footer, registration, the menu and Settings.
     *
     * @return list<array{slug: string, title: string, url: string, version: string, effective: string}>
     */
    public static function links(): array
    {
        return array_map(fn (string $slug) => [
            'slug' => $slug,
            'title' => self::CURRENT[$slug]['title'],
            'url' => self::CURRENT[$slug]['path'],
            'version' => self::CURRENT[$slug]['version'],
            'effective' => self::CURRENT[$slug]['effective'],
        ], array_keys(self::CURRENT));
    }
}
