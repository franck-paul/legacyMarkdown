<?php

/**
 * @brief legacyMarkdown, a plugin for Dotclear 2
 *
 * @package Dotclear
 * @subpackage Plugins
 *
 * @author Franck Paul and contributors
 *
 * @copyright Franck Paul contact@open-time.net
 * @copyright GPL-2.0 https://www.gnu.org/licenses/gpl-2.0.html
 */

declare(strict_types=1);

namespace Dotclear\Plugin\legacyMarkdown;

use Dotclear\Helper\Html\WikiToHtml;
use Michelf\MarkdownExtra;

/**
 * Convertit une chaîne au format Wiki (Dotclear) vers Markdown Extra en privilégiant la syntaxe Markdown Extra native,
 * avec fallback HTML pour ce qui ne peut être exprimé en Markdown Extra.
 *
 * On reprend le parser de WikiToHtml mais en adaptant la sortie produite en Markdown Extra plutôt que HTML.
 */
class WikiToMarkdownExtra
{
    /** @var array<string, mixed> */
    private array $opt = [];

    /** @var array<string, string> */
    private array $acronyms = [];

    /** @var string[] */
    private array $footnotes = [];

    private int $detailsCount = 0;

    /** @var string[] */
    private array $macros = [];

    /** @var array<string, callable> */
    private array $functions = [];

    /** @var array<string, array{string, string}> */
    private array $tags = [];

    /** @var string[] */
    private array $openTags = [];

    /** @var string[] */
    private array $closeTags = [];

    /** @var string[] */
    private array $allTags = [];

    /** @var string[] */
    private array $escapeTable = [];

    private string $tagPattern = '';

    private const MACRO_PREFIX = 'WIKI2MDMACRO';

    private const MACRO_SUFFIX = 'END';

    public function __construct()
    {
        $this->setOpt('active_title', 1);
        $this->setOpt('active_setext_title', 0);
        $this->setOpt('active_hr', 1);
        $this->setOpt('active_lists', 1);
        $this->setOpt('active_defl', 1);
        $this->setOpt('active_quote', 1);
        $this->setOpt('active_pre', 1);
        $this->setOpt('active_empty', 1);
        $this->setOpt('active_auto_urls', 0);
        $this->setOpt('active_antispam', 0);
        $this->setOpt('active_urls', 1);
        $this->setOpt('active_auto_img', 1);
        $this->setOpt('active_img', 1);
        $this->setOpt('active_anchor', 1);
        $this->setOpt('active_em', 1);
        $this->setOpt('active_strong', 1);
        $this->setOpt('active_br', 1);
        $this->setOpt('active_q', 1);
        $this->setOpt('active_code', 1);
        $this->setOpt('active_acronym', 1);
        $this->setOpt('active_ins', 1);
        $this->setOpt('active_del', 1);
        $this->setOpt('active_inline_html', 1);
        $this->setOpt('active_footnotes', 1);
        $this->setOpt('active_wikiwords', 0);
        $this->setOpt('active_macros', 1);
        $this->setOpt('active_mark', 1);
        $this->setOpt('active_aside', 1);
        $this->setOpt('active_sup', 1);
        $this->setOpt('active_sub', 1);
        $this->setOpt('active_i', 1);
        $this->setOpt('active_span', 1);
        $this->setOpt('active_details', 1);
        $this->setOpt('active_fr_syntax', 1);
        $this->setOpt('parse_pre', 1);
        $this->setOpt('first_title_level', 3);
        $this->setOpt('words_pattern', '((?<![A-Za-z0-9])([A-Z][a-z]+){2,}(?![A-Za-z0-9]))');
        $this->setOpt('auto_url_pattern', '%(?<![\[\|])(http://|https://|ftp://|news:)([^"\s\)!]+)%msu');
        $this->setOpt('acronyms_file', __DIR__ . '/acronyms.txt');

        $this->acronyms = $this->loadAcronyms();

        $this->registerFunction('macro:html', fn (string $content): string => $content);
        $this->registerFunction('macro:md', static fn (string $content, string $firstLine): string => $content);

        // Special plugin hljs
        $this->registerFunction(
            'macro:hljs',
            static function (string $content, string $firstLine): string {
                $parts    = preg_split('/\s+/', trim($firstLine), 2) ?: [];
                $language = trim($parts[1] ?? '');
                $fence    = $language !== '' ? '```language-' . $language : '```';
                $code     = trim($content, "\r\n");

                return $fence . "\n" . $code . "\n```";
            }
        );
        $this->registerFunction(
            'macro:code',
            static function (string $content, string $firstLine): string {
                $parts    = preg_split('/\s+/', trim($firstLine), 2) ?: [];
                $language = trim($parts[1] ?? '');
                $fence    = $language !== '' ? '```language-' . $language : '```';
                $code     = trim($content, "\r\n");

                return $fence . "\n" . $code . "\n```";
            }
        );
    }

    /**
     * @param mixed $value
     */
    public function setOpt(string $option, $value): void
    {
        $this->opt[$option] = $value;

        if ($option === 'acronyms_file' && is_string($value) && is_file($value)) {
            $this->acronyms = [...$this->acronyms, ...$this->loadAcronyms()];
        }
    }

    public function getOpt(string $option): mixed
    {
        return $this->opt[$option] ?? false;
    }

    public function registerFunction(string $name, callable $callback): void
    {
        $this->functions[$name] = $callback;
    }

    /**
     * Convertit une chaîne Wiki complète en Markdown Extra.
     */
    public function transform(string $wiki): string
    {
        $this->initTags();
        $this->footnotes = [];
        $this->macros    = [];

        $text = str_replace(["\r\n", "\r"], "\n", $wiki);

        if ((bool) $this->getOpt('active_macros')) {
            $text = (string) preg_replace_callback('#^///(.*?)///($|\n)#ms', $this->captureMacro(...), $text);
        }

        $firstTitleLevel = $this->getOpt('first_title_level');
        if (is_numeric($firstTitleLevel) && $firstTitleLevel > 4) {
            $this->setOpt('first_title_level', 4);
        }

        if ((bool) $this->getOpt('active_setext_title') && (bool) $this->getOpt('active_title')) {
            $text = (string) preg_replace('/^(.*)\n[=]{5,}$/m', '!!!$1', $text);
            $text = (string) preg_replace('/^(.*)\n[-]{5,}$/m', '!!$1', $text);
        }

        if ((bool) $this->getOpt('active_wikiwords') && is_string($this->getOpt('words_pattern'))) {
            $text = (string) preg_replace('/' . $this->getOpt('words_pattern') . '/msu', '¶¶¶$1¶¶¶', $text);
        }

        if ((bool) $this->getOpt('active_auto_urls')) {
            $activeUrls = (bool) $this->getOpt('active_urls');
            $this->setOpt('active_urls', 1);
            $this->initTags();

            if (!$activeUrls && isset($this->tags['a'])) {
                $text = (string) preg_replace(
                    '%(?<!\\\\)([' . preg_quote(implode('', $this->tags['a']), '%') . '])%msU',
                    '\\\$1',
                    $text
                );
            }

            $tree = preg_split($this->tagPattern, $text, -1, PREG_SPLIT_DELIM_CAPTURE);
            if (is_array($tree) && is_string($this->getOpt('auto_url_pattern'))) {
                foreach ($tree as &$leaf) {
                    $leaf = (string) preg_replace($this->getOpt('auto_url_pattern'), '[$1$2]', $leaf);
                }
                unset($leaf);
                $text = implode('', $tree);
            }
        }

        $lines   = explode("\n", $text);
        $lines[] = '';

        $md = $this->parseBlocks($lines);

        if ((bool) $this->getOpt('active_br')) {
            $md = (string) preg_replace('/(?<!\\\\)%%%/', "  \n", $md);
        }

        if ((bool) $this->getOpt('active_wikiwords') && is_string($this->getOpt('words_pattern'))) {
            $md = (string) preg_replace('/¶¶¶' . $this->getOpt('words_pattern') . '¶¶¶/msu', '$1', $md);
        }

        if ((bool) $this->getOpt('active_macros')) {
            $pattern = '/^' . preg_quote(self::MACRO_PREFIX, '/') . '(\d+)' . preg_quote(self::MACRO_SUFFIX, '/') . '$/m';
            $md      = (string) preg_replace_callback($pattern, $this->expandMacro(...), $md);
        }

        if ($this->footnotes !== []) {
            $notesBlock = [];
            $index      = 0;
            foreach ($this->footnotes as $noteContent) {
                $num          = ++$index;
                $notesBlock[] = '[^' . $num . ']: ' . $noteContent;
            }
            $md .= "\n\n" . implode("\n\n", $notesBlock);
        }

        if ($this->acronyms !== []) {
            $abbrLines = [];
            foreach ($this->acronyms as $abbr => $desc) {
                if ($desc !== '') {
                    $abbrLines[] = '*[' . $abbr . ']: ' . $desc;
                }
            }
            if ($abbrLines !== []) {
                $md .= "\n\n" . implode("\n", $abbrLines);
            }
        }

        return preg_replace("/\n{3,}/", "\n\n", trim($md)) . "\n";
    }

    private function initTags(): void
    {
        // Tags Wiki
        $this->tags = [
            'em'     => ["''", "''"],
            'strong' => ['__', '__'],
            'abbr'   => ['??', '??'],
            'a'      => ['[', ']'],
            'img'    => ['((', '))'],
            'q'      => ['{{', '}}'],
            'code'   => ['@@', '@@'],
            'anchor' => ['~', '~'],
            'del'    => ['--', '--'],
            'ins'    => ['++', '++'],
            'inline' => ['``', '``'],
            'note'   => ['$$', '$$'],
            'word'   => ['¶¶¶', '¶¶¶'],
            'mark'   => ['""', '""'],
            'sup'    => ['^', '^'],
            'sub'    => [',,', ',,'],
            'i'      => ['££', '££'],
            'span'   => [';;', ';;'],
        ];

        $map = [
            'active_urls'        => 'a',
            'active_img'         => 'img',
            'active_anchor'      => 'anchor',
            'active_em'          => 'em',
            'active_strong'      => 'strong',
            'active_q'           => 'q',
            'active_code'        => 'code',
            'active_acronym'     => 'abbr',
            'active_ins'         => 'ins',
            'active_del'         => 'del',
            'active_inline_html' => 'inline',
            'active_footnotes'   => 'note',
            'active_wikiwords'   => 'word',
            'active_mark'        => 'mark',
            'active_sup'         => 'sup',
            'active_sub'         => 'sub',
            'active_i'           => 'i',
            'active_span'        => 'span',
        ];

        foreach ($map as $opt => $tag) {
            if (!(bool) $this->getOpt($opt)) {
                unset($this->tags[$tag]);
            }
        }

        $this->openTags  = [];
        $this->closeTags = [];
        $all             = [];

        foreach ($this->tags as $name => [$open, $close]) {
            $this->openTags[$name]  = $open;
            $this->closeTags[$name] = $close;
            $all[]                  = $open;
            $all[]                  = $close;
        }

        $this->allTags     = array_values(array_unique($all));
        $this->escapeTable = array_map(static fn (string $t): string => '\\' . $t, $this->allTags);

        $quoted           = array_map(static fn (string $t): string => preg_quote($t, '/'), $this->allTags);
        $this->tagPattern = '/(?<!\\\\)(' . implode('|', $quoted) . ')/';
    }

    /**
     * @param string[] $lines
     */
    private function parseBlocks(array $lines): string
    {
        $out            = '';
        $type           = null;
        $mode           = null;
        $attr           = null;
        $inDetails      = false;
        $detailsSummary = '';
        $detailsBody    = [];
        $detailsAttr    = null;

        $preBuffer = [];
        $preAttr   = null;

        $count = count($lines);
        for ($i = 0; $i < $count; $i++) {
            $prevType = $type;
            $prevMode = $mode;

            $line = $this->parseLine($lines[$i], $prevType, $prevMode, $type, $mode, $attr);

            if ($type !== 'pre') {
                $out .= $this->flushPre($preBuffer, $preAttr);
            }

            if ($type === 'details') {
                if ($mode === '1') {
                    if ($inDetails) {
                        $out .= $this->renderDetailsFallback($detailsSummary, $detailsBody, $detailsAttr) . "\n\n";
                    }
                    $inDetails      = true;
                    $detailsSummary = (string) $line;
                    $detailsBody    = [];
                    $detailsAttr    = $attr;

                    continue;
                }

                if ($mode === '0' && $inDetails) {
                    $out .= $this->renderDetailsFallback($detailsSummary, $detailsBody, $detailsAttr) . "\n\n";
                    $inDetails      = false;
                    $detailsSummary = '';
                    $detailsBody    = [];
                    $detailsAttr    = null;
                    $type           = null;
                    $mode           = null;

                    continue;
                }
            }

            if ($inDetails) {
                $detailsBody[] = $lines[$i];

                continue;
            }

            if ($line === false) {
                if ($prevType !== null) {
                    $out .= "\n\n";
                }
                $type = null;
                $mode = null;
                $attr = null;

                continue;
            }

            if ($type === 'pre') {
                if ($preBuffer === []) {
                    $preAttr = $attr;
                }
                $preBuffer[] = $line;

                continue;
            }

            $processedLine = $this->inlineWalk($line);
            if ((bool) $this->getOpt('active_fr_syntax') && $type !== 'hr') {
                $processedLine = (string) preg_replace('%[ ]+\\\\([:?!;\x{00BB}](\s|$))%u', '&nbsp;$1', $processedLine);
                $processedLine = (string) preg_replace('%[ ]+([:?!;\x{00BB}](\s|$))%u', '&nbsp;$1', $processedLine);
                $processedLine = (string) preg_replace('%(\x{00AB})[ ]+%u', '$1&nbsp;', $processedLine);
            }
            $out .= $this->formatBlockLine($type, $mode, $prevType, $prevMode, $processedLine, $attr);
        }

        $out .= $this->flushPre($preBuffer, $preAttr);

        if ($inDetails) {
            $out .= $this->renderDetailsFallback($detailsSummary, $detailsBody, $detailsAttr) . "\n\n";
        }

        return $out;
    }

    /**
     * @param string[] $preBuffer
     */
    private function flushPre(array &$preBuffer, ?string &$preAttr): string
    {
        if ($preBuffer === []) {
            return '';
        }

        $wikiLines = [];
        foreach ($preBuffer as $index => $line) {
            $wikiLine = ' ' . $line;
            if ($index === 0 && $preAttr !== null) {
                $wikiLine .= '§§' . $preAttr . '§§';
            }
            $wikiLines[] = $wikiLine;
        }

        $wikiToHtml = new WikiToHtml();
        $wikiToHtml->setOpts($this->opt);
        foreach ($this->functions as $name => $callback) {
            $wikiToHtml->registerFunction($name, $callback);
        }
        $output    = "\n" . $wikiToHtml->transform(implode("\n", $wikiLines)) . "\n\n";
        $preBuffer = [];
        $preAttr   = null;

        return $output;
    }

    private function parseLine(
        string $rawLine,
        ?string $prevType,
        ?string $prevMode,
        ?string &$type,
        ?string &$mode,
        ?string &$attr
    ): false|string {
        $type = null;
        $mode = null;
        $attr = null;

        if ($rawLine === '') {
            return false;
        }

        if ((bool) $this->getOpt('active_empty') && preg_match('/^øøø(.*)$/', $rawLine, $m) === 1) {
            $type = 'empty';

            return trim($m[1]);
        }

        if ((bool) $this->getOpt('active_title') && preg_match('/^([!]{1,4})(.*?)(?:§§(.*)§§)?$/', $rawLine, $m) === 1) {
            $type = 'title';
            $mode = (string) strlen($m[1]);
            $attr = $m[3] ?? null;

            return trim($m[2]);
        }

        if ((bool) $this->getOpt('active_hr') && preg_match('/^[-]{4}[- ]*?(?:§§(.*)§§)?$/', $rawLine, $m) === 1) {
            $type = 'hr';
            $attr = $m[1] ?? null;

            return '';
        }

        if ((bool) $this->getOpt('active_quote') && preg_match('/^(>|;:)(.*?)(?:§§(.*)§§)?$/', $rawLine, $m) === 1) {
            $type = 'blockquote';
            $mode = $m[1];
            $attr = $m[3] ?? null;

            return trim($m[2]);
        }

        if ((bool) $this->getOpt('active_lists') && preg_match('/^([*#]+)(.*?)(?:§§(.*)§§)?$/', $rawLine, $m) === 1) {
            $candidateMode = $m[1];
            $valid         = true;
            $dl            = $prevType !== 'list' ? 0 : strlen((string) $prevMode);
            $d             = strlen($candidateMode);
            $delta         = $d - $dl;

            if ($delta < 0 && !str_starts_with((string) $prevMode, $candidateMode)) {
                $valid = false;
            }
            if ($delta > 0 && $prevType === 'list' && !str_starts_with($candidateMode, (string) $prevMode)) {
                $valid = false;
            }
            if ($delta === 0 && $prevType === 'list' && $candidateMode !== $prevMode) {
                $valid = false;
            }
            if ($delta > 1) {
                $valid = false;
            }

            if ($valid) {
                $type = 'list';
                $mode = $candidateMode;
                $attr = $m[3] ?? null;

                return trim($m[2]);
            }

            $type = 'p';

            return '<br>' . $rawLine;
        }

        if ((bool) $this->getOpt('active_defl') && preg_match('/^([=|:]) (.*?)(?:§§(.*)§§)?$/', $rawLine, $m) === 1) {
            $type = 'defl';
            $mode = $m[1];
            $attr = $m[3] ?? null;

            return trim($m[2]);
        }

        if ((bool) $this->getOpt('active_pre') && preg_match('/^[ ](.*?)(?:§§(.*)§§)?$/', $rawLine, $m) === 1) {
            $type = 'pre';
            $attr = isset($m[2]) ? trim($m[2]) : null;

            return $m[1];
        }

        if ((bool) $this->getOpt('active_aside') && preg_match('/^\)(.*?)(?:§§(.*)§§)?$/', $rawLine, $m) === 1) {
            $type = 'aside';
            $attr = $m[2] ?? null;

            return trim($m[1]);
        }

        if ((bool) $this->getOpt('active_details') && preg_match('/^\|(.*?)(?:§§(.*)§§)?$/', $rawLine, $m) === 1) {
            $type    = 'details';
            $summary = trim($m[1]);
            $mode    = $summary === '' ? '0' : '1';
            $attr    = $m[2] ?? null;

            return $summary;
        }

        $type = 'p';
        $line = $rawLine;
        if (preg_match('/^(.*?)(?:§§(.*)§§)?$/', $line, $m) === 1) {
            $line = $m[1];
            $attr = $m[2] ?? null;
        }

        return trim($line);
    }

    private function formatBlockLine(
        ?string $type,
        ?string $mode,
        ?string $prevType,
        ?string $prevMode,
        string $line,
        ?string $attr
    ): string {
        [$attrChild, $attrParent] = $this->splitBlockAttr($attr);
        $extraChild               = $this->toMarkdownExtraAttr($attrChild);
        $prefix                   = '';

        if ($prevType !== null && ($prevType !== $type || ($type === 'title' && $mode !== $prevMode))) {
            $prefix .= "\n";
        }

        if ($type === 'empty') {
            return $prefix . ($line !== '' ? $line . "\n" : '');
        }

        if ($type === 'title') {
            $fl     = is_numeric($this->getOpt('first_title_level')) ? (int) $this->getOpt('first_title_level') : 3;
            $level  = max(1, min(6, ($fl + 3) - (int) $mode));
            $hashes = str_repeat('#', $level);

            if ($extraChild !== '') {
                return $prefix . $hashes . ' ' . $line . ' ' . $extraChild . "\n";
            }
            if ($attrChild !== '') {
                return $prefix . '<h' . $level . ' ' . $attrChild . '>' . $line . '</h' . $level . ">\n";
            }

            return $prefix . $hashes . ' ' . $line . "\n";
        }

        if ($type === 'hr') {
            if ($attrChild !== '') {
                return $prefix . '<hr ' . $attrChild . ">\n";
            }

            return $prefix . "---\n";
        }

        if ($type === 'blockquote') {
            if ($attrChild !== '') {
                return $prefix . '<blockquote ' . $attrChild . '><p>' . $line . "</p></blockquote>\n";
            }

            return $prefix . '> ' . $line . "\n";
        }

        if ($type === 'aside') {
            $a = $attrChild !== '' ? ' ' . $attrChild : '';

            return $prefix . '<aside' . $a . '><p>' . $line . "</p></aside>\n";
        }

        if ($type === 'list') {
            $markers = (string) $mode;
            $depth   = strlen($markers);
            $last    = substr($markers, -1);
            $indent  = str_repeat('    ', max(0, $depth - 1));
            $bullet  = $last === '#' ? '1. ' : '* ';

            if ($attrChild !== '' || $attrParent !== '') {
                $liAttr = $attrChild !== '' ? ' ' . $attrChild : '';

                return $prefix . $indent . '<li' . $liAttr . '>' . $line . "</li>\n";
            }

            return $prefix . $indent . $bullet . $line . "\n";
        }

        if ($type === 'defl') {
            if ($attrChild !== '') {
                $tag = $mode === '=' ? 'dt' : 'dd';

                return $prefix . '<' . $tag . ' ' . $attrChild . '>' . $line . '</' . $tag . ">\n";
            }
            if ($mode === '=') {
                return $prefix . $line . "\n";
            }

            return $prefix . ':   ' . $line . "\n";
        }

        if ($attrChild !== '') {
            return $prefix . '<p ' . $attrChild . '>' . $line . "</p>\n";
        }

        return $prefix . $line . "\n";
    }

    private function toMarkdownExtraAttr(string $htmlAttr): string
    {
        $htmlAttr = trim($htmlAttr);
        if ($htmlAttr === '') {
            return '';
        }

        $count = preg_match_all('/([a-zA-Z_:][-a-zA-Z0-9_:.]*)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|(\S+))/', $htmlAttr, $matches, PREG_SET_ORDER);
        if ($count === false || $count === 0) {
            return '';
        }

        $tokens = [];
        foreach ($matches as $m) {
            $name  = strtolower($m[1]);
            $value = $m[2] ?? '';
            if ($value === '') {
                $value = $m[3] ?? '';
            }
            if ($value === '') {
                $value = $m[4] ?? '';
            }

            if ($name === 'id' && preg_match('/^[A-Za-z][-_:a-zA-Z0-9]*$/', $value) === 1) {
                $tokens[] = '#' . $value;
            } elseif ($name === 'class') {
                foreach (preg_split('/\s+/', trim($value)) ?: [] as $cls) {
                    if ($cls !== '' && preg_match('/^[-_a-zA-Z0-9]+$/', $cls) === 1) {
                        $tokens[] = '.' . $cls;
                    } else {
                        return '';
                    }
                }
            } elseif (preg_match('/^[-_:a-zA-Z0-9]+$/', $name) === 1 && preg_match('/^[-_:a-zA-Z0-9.,\/]+$/', $value) === 1) {
                $tokens[] = $name . '=' . $value;
            } else {
                return '';
            }
        }

        return $tokens !== [] ? '{' . implode(' ', $tokens) . '}' : '';
    }

    /**
     * @param string[] $bodyLines
     */
    private function renderDetailsFallback(string $summary, array $bodyLines, ?string $attr): string
    {
        [$attrChild]                 = $this->splitBlockAttr($attr);
        $a                           = $attrChild !== '' ? ' ' . $attrChild : '';
        $detailsId                   = ++$this->detailsCount;
        $renderer                    = clone $this;
        $summaryMarkdown             = $renderer->transform($summary);
        $summaryParser               = new MarkdownExtra();
        $summaryParser->fn_id_prefix = 'wiki-details-' . $detailsId . '-summary.';

        $summaryHtml = trim($summaryParser->transform($summaryMarkdown));
        $summaryTail = '';
        if (preg_match('/\A<p>(.*?)<\/p>(.*)\z/s', $summaryHtml, $matches) === 1) {
            $summaryHtml = $matches[1];
            $summaryTail = trim($matches[2]);
        }

        $innerMarkdown             = $renderer->transform(implode("\n", $bodyLines));
        $innerParser               = new MarkdownExtra();
        $innerParser->fn_id_prefix = 'wiki-details-' . $detailsId . '-body.';

        $inner              = trim($innerParser->transform($innerMarkdown));
        $this->detailsCount = max($this->detailsCount, $renderer->detailsCount);

        return "<details$a>\n<summary>$summaryHtml</summary>\n\n" . $inner
            . ($summaryTail !== '' ? "\n" . $summaryTail : '') . "\n</details>";
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function splitBlockAttr(?string $attr): array
    {
        if ($attr === null || trim($attr) === '') {
            return ['', ''];
        }
        $parts = $this->splitPipeAttr($attr);

        return [trim($parts[0] ?? ''), trim($parts[1] ?? '')];
    }

    /**
     * @param string[]|null $allowOnly
     */
    private function inlineWalk(string $str, ?array $allowOnly = null): string
    {
        if ($this->tagPattern === '' || $this->allTags === []) {
            return $this->escapeMarkdownText($str);
        }

        $tree = preg_split($this->tagPattern, $str, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (!is_array($tree)) {
            return $str;
        }

        $out   = '';
        $count = count($tree);

        for ($i = 0; $i < $count; $i++) {
            $token = $tree[$i];
            $tag   = array_search($token, $this->openTags, true);

            if (is_string($tag) && ($allowOnly === null || in_array($tag, $allowOnly, true))) {
                $closeToken = $this->closeTags[$tag];
                $closeIdx   = null;

                for ($j = $i + 1; $j < $count; $j++) {
                    if ($tree[$j] === $closeToken) {
                        $closeIdx = $j;

                        break;
                    }
                }

                if ($closeIdx !== null) {
                    $innerParts = [];
                    $inlineAttr = '';

                    for ($k = $i + 1; $k < $closeIdx; $k++) {
                        $part = $tree[$k];
                        if (preg_match('/^(.*?)(?:§(.*)§)$/', $part, $m) === 1) {
                            $part = $m[1];
                            $inlineAttr .= ($inlineAttr !== '' ? ' ' : '') . trim($m[2]);
                        }
                        $innerParts[] = $part;
                    }

                    $innerRaw = implode('', $innerParts);
                    $out .= $this->convertInlineTag($tag, $innerRaw, $inlineAttr);
                    $i = $closeIdx;

                    continue;
                }
            }

            $out .= $this->escapeMarkdownText($token);
        }

        return $out;
    }

    private function escapeMarkdownText(string $text): string
    {
        $text = str_replace($this->escapeTable, $this->allTags, $text);
        $text = htmlspecialchars($text, ENT_NOQUOTES);

        return (string) preg_replace('/([\\\\`*_{}\[\]()#+\-.!|>])/', '\\\\$1', $text);
    }

    private function convertInlineTag(string $tag, string $inner, string $attr): string
    {
        $hasAttr = trim($attr) !== '';
        $a       = $hasAttr ? ' ' . trim($attr) : '';

        return match ($tag) {
            'em' => $hasAttr
                ? '<em' . $a . '>' . $this->inlineWalk($inner) . '</em>'
                : '*' . $this->inlineWalk($inner) . '*',

            'strong' => $hasAttr
                ? '<strong' . $a . '>' . $this->inlineWalk($inner) . '</strong>'
                : '**' . $this->inlineWalk($inner) . '**',

            'code' => '<code' . $a . '>' . htmlspecialchars($inner, ENT_NOQUOTES) . '</code>',

            'inline' => str_replace(['&gt;', '&lt;'], ['>', '<'], $inner),

            'a' => $this->convertLink($inner, $attr),

            'img' => $this->convertImage($inner, $attr),

            'abbr' => $this->convertAcronym($inner, $attr),

            'note' => $this->convertFootnote($inner),

            'anchor' => '<a id="' . htmlspecialchars(trim($inner), ENT_QUOTES) . '"' . $a . '></a>',

            'mark' => '<mark' . $a . '>' . $this->inlineWalk($inner) . '</mark>',

            'del' => '<del' . $a . '>' . $this->inlineWalk($inner) . '</del>',

            'ins' => '<ins' . $a . '>' . $this->inlineWalk($inner) . '</ins>',

            'sup' => '<sup' . $a . '>' . $this->inlineWalk($inner) . '</sup>',

            'sub' => '<sub' . $a . '>' . $this->inlineWalk($inner) . '</sub>',

            'q' => $this->convertQuote($inner, $attr),

            'i' => $this->convertForeignText($inner, $attr),

            'span' => '<span' . $a . '>' . $this->inlineWalk($inner) . '</span>',

            'word' => $this->convertWikiWord($inner),

            default => $this->inlineWalk($inner),
        };
    }

    private function convertWikiWord(string $word): string
    {
        if (isset($this->functions['wikiword'])) {
            $result = call_user_func($this->functions['wikiword'], $word);
            if (is_string($result)) {
                return $result;
            }
        }

        return $word;
    }

    private function convertLink(string $raw, string $extraAttr): string
    {
        $parts   = $this->splitPipeAttr($raw);
        $noImage = false;

        if (count($parts) === 1) {
            $url   = trim($parts[0] ?? '');
            $label = strlen($url) > 35 ? substr($url, 0, 35) . '...' : $url;
            $lang  = '';
            $title = $url;
        } else {
            $label = $this->inlineWalk(
                $parts[0],
                ['abbr', 'img', 'em', 'strong', 'i', 'code', 'del', 'ins', 'mark', 'sup', 'sub', 'span']
            );
            $url     = trim($parts[1] ?? '');
            $lang    = trim($parts[2] ?? '');
            $title   = trim($parts[3] ?? '');
            $noImage = isset($parts[4]) && $parts[4] !== '' && (bool) $parts[4];
        }

        foreach ($this->functions as $k => $cb) {
            if (str_starts_with($k, 'url:') && str_starts_with($url, substr($k, 4))) {
                $res = call_user_func($cb, $url, $label);
                if (is_array($res)) {
                    $url   = isset($res['url'])     && is_string($res['url']) ? $res['url'] : $url;
                    $label = isset($res['content']) && is_string($res['content']) ? $res['content'] : $label;
                    $lang  = isset($res['lang'])    && is_string($res['lang']) ? $res['lang'] : $lang;
                    $title = isset($res['title'])   && is_string($res['title']) ? $res['title'] : $title;
                }

                break;
            }
        }

        if (preg_match('/^javascript:/i', $url) === 1) {
            $url = '#';
        }

        if (!$noImage && (bool) $this->getOpt('active_auto_img') && preg_match('/\.(gif|jpe?g|png|webp|avif)$/i', $url) === 1) {
            return $this->formatMarkdownImage($url, count($parts) > 1 ? $label : '', $title, $extraAttr);
        }

        $mdExtraAttr = $extraAttr !== '' ? $this->toMarkdownExtraAttr($extraAttr) : '';
        if ($extraAttr !== '' && $mdExtraAttr === '') {
            $attrs = ' href="' . htmlspecialchars($url, ENT_QUOTES) . '"';
            if ($lang !== '') {
                $attrs .= ' hreflang="' . htmlspecialchars($lang, ENT_QUOTES) . '"';
            }
            if ($title !== '') {
                $attrs .= ' title="' . htmlspecialchars($title, ENT_QUOTES) . '"';
            }
            $attrs .= ' ' . trim($extraAttr);

            return '<a' . $attrs . '>' . $label . '</a>';
        }

        $titlePart = $title !== '' ? ' "' . str_replace('"', '\"', $title) . '"' : '';
        $suffix    = $mdExtraAttr;

        return '[' . $label . '](' . $url . $titlePart . ')' . $suffix;
    }

    private function convertImage(string $raw, string $extraAttr): string
    {
        $parts   = $this->splitPipeAttr($raw);
        $url     = trim($parts[0] ?? '');
        $alt     = trim($parts[1] ?? '');
        $align   = strtoupper(trim($parts[2] ?? ''));
        $title   = trim($parts[3] ?? '');
        $caption = trim($parts[4] ?? '');

        $alignStyle = match ($align) {
            'G', 'L' => 'float:left;margin-right:1em;',
            'D', 'R' => 'float:right;margin-left:1em;',
            'C'      => 'display:block;margin:0 auto;',
            default  => '',
        };

        if ($caption !== '' || $alignStyle !== '') {
            $imgAttrs = ' src="' . htmlspecialchars($url, ENT_QUOTES) . '" alt="' . htmlspecialchars($alt, ENT_QUOTES) . '"';
            if ($title !== '') {
                $imgAttrs .= ' title="' . htmlspecialchars($title, ENT_QUOTES) . '"';
            }
            if ($caption === '') {
                $imgAttrs .= ' style="' . $alignStyle . '"';
            }
            if ($caption === '' && trim($extraAttr) !== '') {
                $imgAttrs .= ' ' . trim($extraAttr);
            }

            $imgHtml = '<img' . $imgAttrs . '>';
            if ($caption !== '') {
                $figAttr = $alignStyle !== '' ? ' style="' . $alignStyle . '"' : '';
                if (trim($extraAttr) !== '') {
                    $figAttr .= ' ' . trim($extraAttr);
                }

                return '<figure' . $figAttr . '>' . $imgHtml . '<figcaption>' . $this->inlineWalk($caption) . '</figcaption></figure>';
            }

            return $imgHtml;
        }

        return $this->formatMarkdownImage($url, $alt, $title, $extraAttr);
    }

    private function formatMarkdownImage(string $url, string $alt, string $title, string $extraAttr): string
    {
        $mdExtraAttr = $extraAttr !== '' ? $this->toMarkdownExtraAttr($extraAttr) : '';
        if ($extraAttr !== '' && $mdExtraAttr === '') {
            $t = $title !== '' ? ' title="' . htmlspecialchars($title, ENT_QUOTES) . '"' : '';

            return '<img src="' . htmlspecialchars($url, ENT_QUOTES) . '" alt="' . htmlspecialchars($alt, ENT_QUOTES) . '"' . $t . ' ' . trim($extraAttr) . '>';
        }
        $titlePart = $title !== '' ? ' "' . str_replace('"', '\"', $title) . '"' : '';
        $suffix    = $mdExtraAttr;

        return '![' . $alt . '](' . $url . $titlePart . ')' . $suffix;
    }

    private function convertAcronym(string $raw, string $extraAttr): string
    {
        $parts = $this->splitPipeAttr($raw);
        $abbr  = trim($parts[0] ?? '');
        $title = trim($parts[1] ?? '');
        $lang  = trim($parts[2] ?? '');

        if ($title !== '' && !isset($this->acronyms[$abbr])) {
            $this->acronyms[$abbr] = $title;
        }

        if ($lang !== '' || trim($extraAttr) !== '') {
            $attrs = '';
            if ($title !== '') {
                $attrs .= ' title="' . htmlspecialchars($title, ENT_QUOTES) . '"';
            }
            if ($lang !== '') {
                $attrs .= ' lang="' . htmlspecialchars($lang, ENT_QUOTES) . '"';
            }
            if (trim($extraAttr) !== '') {
                $attrs .= ' ' . trim($extraAttr);
            }

            return '<abbr' . $attrs . '>' . $abbr . '</abbr>';
        }

        return $abbr;
    }

    private function convertFootnote(string $raw): string
    {
        $this->footnotes[] = $this->inlineWalk($raw);

        return '[^' . count($this->footnotes) . ']';
    }

    private function convertQuote(string $raw, string $extraAttr): string
    {
        $parts   = $this->splitPipeAttr($raw);
        $content = $this->inlineWalk($parts[0] ?? '');
        $lang    = trim($parts[1] ?? '');
        $cite    = trim($parts[2] ?? '');

        $attrs = '';
        if ($lang !== '') {
            $attrs .= ' lang="' . htmlspecialchars($lang, ENT_QUOTES) . '"';
        }
        if ($cite !== '') {
            $attrs .= ' cite="' . htmlspecialchars($cite, ENT_QUOTES) . '"';
        }
        if (trim($extraAttr) !== '') {
            $attrs .= ' ' . trim($extraAttr);
        }

        return '<q' . $attrs . '>' . $content . '</q>';
    }

    private function convertForeignText(string $raw, string $extraAttr): string
    {
        $parts   = $this->splitPipeAttr($raw);
        $content = $this->inlineWalk($parts[0] ?? '');
        $lang    = trim($parts[1] ?? '');

        $attrs = '';
        if ($lang !== '') {
            $attrs .= ' lang="' . htmlspecialchars($lang, ENT_QUOTES) . '"';
        }
        if (trim($extraAttr) !== '') {
            $attrs .= ' ' . trim($extraAttr);
        }

        return '<i' . $attrs . '>' . $content . '</i>';
    }

    /**
     * @return string[]
     */
    private function splitPipeAttr(string $str): array
    {
        $parts = preg_split('/(?<!\\\\)\|/', $str);
        if (!is_array($parts)) {
            return [$str];
        }

        return array_map(static fn (string $p): string => str_replace('\|', '|', $p), $parts);
    }

    /**
     * @param string[] $matches
     */
    private function captureMacro(array $matches): string
    {
        $this->macros[] = str_replace('\"', '"', $matches[1]);

        return 'øøø' . self::MACRO_PREFIX . (count($this->macros) - 1) . self::MACRO_SUFFIX;
    }

    /**
     * @param string[] $matches
     */
    private function expandMacro(array $matches): string
    {
        $id = (int) $matches[1];
        if (!isset($this->macros[$id])) {
            return '';
        }

        $content   = str_replace("\r", '', $this->macros[$id]);
        $lines     = explode("\n", $content);
        $firstLine = trim($lines[0]);
        $firstWord = $firstLine;

        if ($firstLine !== '') {
            $spacePos = strpos($firstLine, ' ');
            if ($spacePos !== false) {
                $firstWord = substr($firstLine, 0, $spacePos);
            }
            $body = implode("\n", array_slice($lines, 1));
        } else {
            $body = implode("\n", array_slice($lines, 1));
        }

        if ($firstWord !== '' && isset($this->functions['macro:' . $firstWord])) {
            $result = call_user_func($this->functions['macro:' . $firstWord], $body, $firstLine);
            if (is_string($result)) {
                return $result;
            }
        }

        return "~~~\n" . $content . "\n~~~";
    }

    /**
     * @return array<string, string>
     */
    private function loadAcronyms(): array
    {
        $res  = [];
        $file = $this->getOpt('acronyms_file');
        if (is_string($file) && $file !== '' && is_file($file)) {
            $lines = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if (is_array($lines)) {
                foreach ($lines as $line) {
                    $line = trim($line);
                    $pos  = strpos($line, ':');
                    if ($pos !== false) {
                        $k = trim(substr($line, 0, $pos));
                        $v = trim(substr($line, $pos + 1));
                        if ($k !== '') {
                            $res[$k] = $v;
                        }
                    }
                }
            }
        }

        return $res;
    }
}
