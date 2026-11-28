<?php
/**
 * CMS-Inhaltsblöcke (Page Builder light)
 */
declare(strict_types=1);

require_once __DIR__ . '/../../db/database.php';

class WebsiteBlocks
{
    public const TYPES = ['text', 'image_text', 'gallery', 'faq', 'cta', 'snippet', 'form', 'references'];

    /** @return list<array<string,mixed>> */
    public static function parseJson(?string $json): array
    {
        if ($json === null || trim($json) === '') {
            return [];
        }
        $data = json_decode($json, true);
        if (!is_array($data)) {
            return [];
        }
        $out = [];
        foreach ($data as $block) {
            if (!is_array($block) || empty($block['type'])) {
                continue;
            }
            if (!in_array($block['type'], self::TYPES, true)) {
                continue;
            }
            $out[] = $block;
        }
        return $out;
    }

    /** @param list<array<string,mixed>> $blocks */
    public static function blocksToHtml(array $blocks, string $locale = 'de'): string
    {
        $html = '';
        foreach ($blocks as $b) {
            $html .= self::blockToHtml($b, $locale);
        }
        return $html;
    }

    /** @param array<string,mixed> $b */
    public static function blockToHtml(array $b, string $locale = 'de'): string
    {
        $type = (string) ($b['type'] ?? '');
        switch ($type) {
            case 'text':
                return '<div class="pl-cms-block pl-cms-block--text">' . (string) ($b['html'] ?? '') . '</div>';
            case 'image_text':
                $img = htmlspecialchars((string) ($b['image'] ?? ''), ENT_QUOTES, 'UTF-8');
                $title = htmlspecialchars((string) ($b['title'] ?? ''), ENT_QUOTES, 'UTF-8');
                $text = (string) ($b['text'] ?? '');
                $pos = ($b['image_position'] ?? 'left') === 'right' ? 'right' : 'left';
                $imgTag = $img !== '' ? '<img src="' . $img . '" alt="" class="pl-cms-block__img" loading="lazy">' : '';
                return '<div class="pl-cms-block pl-cms-block--image-text pl-cms-block--' . $pos . '">'
                    . $imgTag . '<div><h3>' . $title . '</h3>' . $text . '</div></div>';
            case 'gallery':
                $imgs = is_array($b['images'] ?? null) ? $b['images'] : [];
                $cells = '';
                foreach ($imgs as $u) {
                    $u = htmlspecialchars(trim((string) $u), ENT_QUOTES, 'UTF-8');
                    if ($u === '') {
                        continue;
                    }
                    $cells .= '<figure class="pl-cms-gallery__item"><img src="' . $u . '" alt="" loading="lazy"></figure>';
                }
                return '<div class="pl-cms-block pl-cms-block--gallery"><div class="pl-cms-gallery">' . $cells . '</div></div>';
            case 'faq':
                $items = is_array($b['items'] ?? null) ? $b['items'] : [];
                $rows = '';
                foreach ($items as $it) {
                    if (!is_array($it)) {
                        continue;
                    }
                    $q = htmlspecialchars((string) ($it['q'] ?? ''), ENT_QUOTES, 'UTF-8');
                    $a = (string) ($it['a'] ?? '');
                    $rows .= '<details class="pl-cms-faq__item"><summary>' . $q . '</summary><div>' . $a . '</div></details>';
                }
                return '<div class="pl-cms-block pl-cms-block--faq">' . $rows . '</div>';
            case 'cta':
                $title = htmlspecialchars((string) ($b['title'] ?? ''), ENT_QUOTES, 'UTF-8');
                $text = htmlspecialchars((string) ($b['text'] ?? ''), ENT_QUOTES, 'UTF-8');
                $label = htmlspecialchars((string) ($b['button_label'] ?? 'Mehr'), ENT_QUOTES, 'UTF-8');
                $href = htmlspecialchars((string) ($b['button_href'] ?? '#'), ENT_QUOTES, 'UTF-8');
                return '<div class="pl-cms-block pl-cms-block--cta"><h3>' . $title . '</h3><p>' . $text
                    . '</p><a class="pl-btn pl-btn--primary" href="' . $href . '">' . $label . '</a></div>';
            case 'snippet':
                require_once __DIR__ . '/website.class.php';
                $slug = trim((string) ($b['snippet_slug'] ?? ''));
                $sn = $slug !== '' ? WebsiteCms::getSnippetBySlug($slug) : null;
                return $sn ? '<div class="pl-cms-block pl-cms-block--snippet">' . (string) ($sn['content_html'] ?? '') . '</div>' : '';
            case 'form':
                $slug = htmlspecialchars(trim((string) ($b['form_slug'] ?? 'kontakt')), ENT_QUOTES, 'UTF-8');
                return '<div class="pl-cms-block pl-cms-block--form" data-cms-form="' . $slug . '"></div>';
            case 'references':
                require_once __DIR__ . '/website.class.php';
                $limit = max(1, min(24, (int) ($b['limit'] ?? 6)));
                $refs = WebsiteCms::getPublicReferences($limit, $locale);
                if ($refs === []) {
                    return '';
                }
                $cards = '';
                foreach ($refs as $r) {
                    $name = htmlspecialchars((string) ($r['title'] ?? ''), ENT_QUOTES, 'UTF-8');
                    $desc = htmlspecialchars((string) ($r['excerpt'] ?? ''), ENT_QUOTES, 'UTF-8');
                    $href = htmlspecialchars((string) ($r['href'] ?? '#'), ENT_QUOTES, 'UTF-8');
                    $img = htmlspecialchars((string) ($r['image'] ?? $r['featured_image'] ?? ''), ENT_QUOTES, 'UTF-8');
                    $imgTag = $img !== '' ? '<img src="' . $img . '" alt="" class="pl-cms-ref__img" loading="lazy">' : '';
                    $cards .= '<article class="pl-cms-ref"><a href="' . $href . '">' . $imgTag . '<h4>' . $name . '</h4><p>' . $desc . '</p></a></article>';
                }
                return '<div class="pl-cms-block pl-cms-block--references"><div class="pl-cms-ref-grid">' . $cards . '</div></div>';
        }
        return '';
    }
}
