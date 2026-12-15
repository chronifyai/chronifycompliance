<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_chronifycompliance\local;

/**
 * Messages written in the rich text editor (notifications, nudge sequences, prepared messages), made safe to send.
 *
 * Everything typed is untrusted. clean() keeps only the formatting the editor makes (paragraphs, bold, italic, links,
 * lists, headings, quotes, line breaks): first through Moodle's HTML Purifier, then through a list of the tags and the one
 * attribute (a link's address) that may stay. A link may only go to https, http or mailto, or be a placeholder that the
 * plugin fills with an address of this site. fill() puts the values of placeholders into the cleaned page structure as
 * text, never into the HTML source, so a course called "><script> stays words; the result is cleaned again before it
 * goes out. Hostile cases are in tests/local/richtext_test.php.
 *
 * @package    local_chronifycompliance
 * @copyright  2026 ChronifyAI, LLC {@link https://compliance.chronifyai.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class richtext {
    /** @var string[] Tags that stay. */
    public const TAGS = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'a', 'ul', 'ol', 'li', 'h2', 'h3', 'h4', 'blockquote',
        'hr'];
    /** @var string[] How a link may start. */
    public const SCHEMES = ['https:', 'http:', 'mailto:'];
    /** @var string The address placeholders stand in while the purifier reads the text. */
    private const SLOT = 'https://placeholder.invalid/lcc/';
    /** @var string A placeholder token: letters, digits and underscores in braces. */
    private const TOKEN = '/\{([a-z][a-z0-9_]{0,40})\}/';

    /**
     * Only the allowed tags, each link's address checked, every other attribute removed.
     *
     * @param string $html
     * @return string
     */
    public static function clean(string $html): string {
        if (trim($html) === '') {
            return '';
        }
        // A link to a placeholder ({link}) is an address the purifier would not keep: it stands in as a safe one.
        $html = preg_replace_callback(
            '/href\s*=\s*(["\'])\s*\{([a-z][a-z0-9_]{0,40})\}\s*\1/i',
            fn($m) => 'href="' . self::SLOT . strtolower($m[2]) . '"',
            $html
        );
        $html = purify_html($html, ['allowid' => false]);
        $dom = self::load($html);
        if (!$dom) {
            return '';
        }
        $root = $dom->documentElement;
        self::keep($root);
        self::drop_empty($root);
        // Line breaks the editor puts between blocks are not part of the message.
        $out = preg_replace('~\s*(</?(?:p|h2|h3|h4|ul|ol|li|blockquote)>|<hr>|<hr />)\s*~i', '$1', self::save($dom));
        // The stand-in addresses become their placeholders again.
        return preg_replace_callback(
            '~' . preg_quote(self::SLOT, '~') . '([a-z][a-z0-9_]{0,40})~',
            fn($m) => '{' . $m[1] . '}',
            $out
        );
    }

    /**
     * The cleaned text with its placeholders filled: values into the text as words, and addresses into links whose whole
     * address is a placeholder named in $links. Cleaned again afterwards.
     *
     * @param string $html Cleaned with clean().
     * @param array $values Placeholder => value.
     * @param string[] $links Placeholders that are addresses (only these may be a link's address).
     * @return string
     */
    public static function fill(string $html, array $values, array $links = ['link']): string {
        $html = self::clean($html);
        if ($html === '') {
            return '';
        }
        // Placeholder addresses stand in as safe ones again, so the page structure can be read.
        $html = preg_replace('~href="\{([a-z][a-z0-9_]{0,40})\}"~', 'href="' . self::SLOT . '$1"', $html);
        $dom = self::load($html);
        if (!$dom) {
            return '';
        }
        $xpath = new \DOMXPath($dom);
        foreach (iterator_to_array($xpath->query('//text()')) as $node) {
            $node->nodeValue = preg_replace_callback(self::TOKEN, fn($m) => array_key_exists($m[1], $values)
                && is_scalar($values[$m[1]]) ? (string) $values[$m[1]] : $m[0], $node->nodeValue);
        }
        foreach (iterator_to_array($xpath->query('//a[@href]')) as $a) {
            $href = $a->getAttribute('href');
            if (str_starts_with($href, self::SLOT)) {
                $key = substr($href, strlen(self::SLOT));
                $url = in_array($key, $links, true) ? (string) ($values[$key] ?? '') : '';
                if (self::safe_url($url)) {
                    $a->setAttribute('href', $url);
                } else {
                    // Not an address this text may link to: the words stay, the link goes.
                    self::unwrap($a);
                }
            }
        }
        return self::clean(self::save($dom));
    }

    /**
     * Placeholders a text uses, in the text and in its links.
     *
     * @param string $html
     * @return string[]
     */
    public static function tokens(string $html): array {
        preg_match_all(self::TOKEN, $html, $m);
        return array_values(array_unique($m[1]));
    }

    /**
     * An old plain text message as HTML: paragraphs at blank lines, line breaks kept, a placeholder address on its own
     * made a link.
     *
     * @param string $text
     * @param string[] $links Placeholders that are addresses.
     * @return string
     */
    public static function from_plain(string $text, array $links = ['link']): string {
        $paragraphs = preg_split("/\n\s*\n/", trim(str_replace("\r\n", "\n", $text)));
        $out = [];
        foreach ($paragraphs as $p) {
            $p = nl2br(s($p), false);
            foreach ($links as $key) {
                $p = str_replace('{' . $key . '}', '<a href="{' . $key . '}">{' . $key . '}</a>', $p);
            }
            $out[] = '<p>' . str_replace("\n", '', $p) . '</p>';
        }
        return self::clean(implode('', $out));
    }

    /**
     * The plain text part of an email, from cleaned HTML: links written out with their address.
     *
     * @param string $html
     * @return string
     */
    public static function to_text(string $html): string {
        return trim(html_to_text($html, 0, true));
    }

    /**
     * A subject line: one line of plain text, so nobody can add email headers.
     *
     * @param string $subject
     * @return string
     */
    public static function subject(string $subject): string {
        return trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', strip_tags($subject)));
    }

    /**
     * Whether an address may be a link's: https, http or mailto, after undoing any character codes.
     *
     * @param string $url
     * @return bool
     */
    public static function safe_url(string $url): bool {
        $plain = html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $plain = strtolower(preg_replace('/[\x00-\x20\x7F]+/', '', rawurldecode($plain)));
        foreach (self::SCHEMES as $scheme) {
            if (str_starts_with($plain, $scheme)) {
                return $scheme !== 'mailto:' || clean_param(substr($plain, 7), PARAM_EMAIL) !== '';
            }
        }
        return false;
    }

    /**
     * Remove blocks and emphasis with no words in them (the empty paragraphs an editor leaves behind).
     *
     * @param \DOMNode $node
     */
    private static function drop_empty(\DOMNode $node): void {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if (!$child instanceof \DOMElement) {
                continue;
            }
            self::drop_empty($child);
            $blank = trim(str_replace("\u{00A0}", ' ', $child->textContent)) === '';
            $blocks = ['p', 'h2', 'h3', 'h4', 'li', 'ul', 'ol', 'blockquote', 'strong', 'b', 'em', 'i', 'u', 's'];
            if ($blank && in_array($child->nodeName, $blocks, true)) {
                $child->parentNode->removeChild($child);
            }
        }
    }

    /**
     * Keep the allowed tags and attributes below a node; anything else is removed, its words kept unless it is a tag
     * whose content is never words (scripts, styles, forms and the like).
     *
     * @param \DOMNode $node
     */
    private static function keep(\DOMNode $node): void {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof \DOMText) {
                continue;
            }
            if (!$child instanceof \DOMElement) {
                // Comments, processing instructions and the like.
                $node->removeChild($child);
                continue;
            }
            $tag = strtolower($child->nodeName);
            if (
                in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'form', 'input', 'button',
                    'select', 'textarea', 'template', 'noscript', 'meta', 'link', 'base', 'head', 'title', 'frame',
                    'frameset', 'video', 'audio', 'source', 'img', 'picture', 'canvas'], true)
            ) {
                $node->removeChild($child);
                continue;
            }
            self::keep($child);
            if (!in_array($tag, self::TAGS, true)) {
                self::unwrap($child);
                continue;
            }
            foreach (iterator_to_array($child->attributes) as $attr) {
                $keep = $tag === 'a' && strtolower($attr->name) === 'href'
                    && (str_starts_with($attr->value, self::SLOT) || self::safe_url($attr->value));
                if (!$keep) {
                    $child->removeAttribute($attr->name);
                }
            }
            if ($tag === 'a' && !$child->hasAttribute('href')) {
                self::unwrap($child);
            }
        }
    }

    /**
     * Replace an element by its children.
     *
     * @param \DOMElement $element
     */
    private static function unwrap(\DOMElement $element): void {
        $parent = $element->parentNode;
        while ($element->firstChild) {
            $parent->insertBefore($element->firstChild, $element);
        }
        $parent->removeChild($element);
    }

    /**
     * Read an HTML fragment, in UTF-8, inside one wrapping element.
     *
     * @param string $html
     * @return \DOMDocument|null
     */
    private static function load(string $html): ?\DOMDocument {
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $ok = $dom->loadHTML(
            '<?xml encoding="UTF-8"?><div>' . $html . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (!$ok) {
            return null;
        }
        foreach (iterator_to_array($dom->childNodes) as $child) {
            if ($child->nodeType === XML_PI_NODE) {
                $dom->removeChild($child);
            }
        }
        return $dom->documentElement ? $dom : null;
    }

    /**
     * The fragment inside the wrapping element, as HTML.
     *
     * @param \DOMDocument $dom
     * @return string
     */
    private static function save(\DOMDocument $dom): string {
        $out = '';
        foreach ($dom->documentElement->childNodes as $child) {
            $out .= $dom->saveHTML($child);
        }
        return trim($out);
    }
}
