<?php
/**
 * Automatische Hilfe-Abschnitte aus feature_changelog.php
 */
declare(strict_types=1);

require_once __DIR__ . '/feature_changelog.php';

/** @return list<array{href:string,label:string}> */
function help_auto_nav_items(): array
{
    $items = [];
    foreach (feature_changelog_help_sections() as $section) {
        $help = $section['help'];
        $num = (int) ($help['section_number'] ?? 0);
        $label = trim((string) ($help['nav_label'] ?? $section['feature']['title'] ?? ''));
        $items[] = [
            'href' => '#' . (string) ($help['anchor'] ?? ''),
            'label' => ($num > 0 ? $num . '. ' : '') . $label,
        ];
    }
    $items[] = [
        'href' => '#neuerungen',
        'label' => help_changelog_section_number() . '. Neuerungen (auto)',
    ];
    return $items;
}

function help_changelog_section_number(): int
{
    $max = 18;
    foreach (feature_changelog_help_sections() as $section) {
        $max = max($max, (int) ($section['help']['section_number'] ?? 0));
    }
    return $max + 1;
}

function help_tipps_section_number(): int
{
    return help_changelog_section_number() + 1;
}

/** @param callable(string): string $helpAsset */
function help_render_auto_sections(callable $helpAsset): void
{
    foreach (feature_changelog_help_sections() as $section) {
        help_render_feature_section($section);
    }
}

/** @param array<string,mixed> $section */
function help_render_feature_section(array $section): void
{
    $feature = $section['feature'];
    $help = $section['help'];
    $num = (int) ($help['section_number'] ?? 0);
    $anchor = (string) ($help['anchor'] ?? '');
    $title = (string) ($feature['title'] ?? '');
    ?>
    <section id="<?php echo htmlspecialchars($anchor, ENT_QUOTES, 'UTF-8'); ?>">
        <h2><?php echo (int) $num; ?>) <?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?></h2>
        <?php help_render_blocks($help['blocks'] ?? []); ?>
    </section>
    <?php
}

/** @param list<array<string,mixed>> $blocks */
function help_render_blocks(array $blocks): void
{
    foreach ($blocks as $block) {
        if (!is_array($block)) {
            continue;
        }
        $type = (string) ($block['type'] ?? 'p');
        switch ($type) {
            case 'h4':
                echo '<h4>' . htmlspecialchars((string) ($block['text'] ?? ''), ENT_QUOTES, 'UTF-8') . '</h4>';
                break;
            case 'h5':
                echo '<h5>' . htmlspecialchars((string) ($block['text'] ?? ''), ENT_QUOTES, 'UTF-8') . '</h5>';
                break;
            case 'hint':
                echo '<p class="hint" style="margin-top:0;">' . htmlspecialchars((string) ($block['text'] ?? ''), ENT_QUOTES, 'UTF-8') . '</p>';
                break;
            case 'p':
                echo '<p>' . htmlspecialchars((string) ($block['text'] ?? ''), ENT_QUOTES, 'UTF-8') . '</p>';
                break;
            case 'ol':
                echo '<ol>';
                foreach ((array) ($block['items'] ?? []) as $item) {
                    echo '<li>' . htmlspecialchars((string) $item, ENT_QUOTES, 'UTF-8') . '</li>';
                }
                echo '</ol>';
                break;
            case 'ul':
                echo '<ul>';
                foreach ((array) ($block['items'] ?? []) as $item) {
                    echo '<li>' . htmlspecialchars((string) $item, ENT_QUOTES, 'UTF-8') . '</li>';
                }
                echo '</ul>';
                break;
        }
    }
}

/** @param callable(string): string $helpAsset */
function help_render_changelog_section(callable $helpAsset): void
{
    $sectionNum = help_changelog_section_number();
    require_once __DIR__ . '/version.php';
    ?>
    <section id="neuerungen">
        <h2><?php echo (int) $sectionNum; ?>) Neuerungen &amp; Änderungsprotokoll</h2>
        <p class="hint" style="margin-top:0;">
            Automatisch generiert aus <code>includes/feature_changelog.php</code>.
            Stand: Version <?php echo htmlspecialchars(CRM_RELEASE_VERSION, ENT_QUOTES, 'UTF-8'); ?>.
        </p>
        <?php foreach (feature_changelog_catalog() as $version => $release): ?>
            <h4>Version <?php echo htmlspecialchars((string) $version, ENT_QUOTES, 'UTF-8'); ?>
                <?php if (!empty($release['date'])): ?>
                    <span class="hint">(<?php echo htmlspecialchars(date('d.m.Y', strtotime((string) $release['date'])), ENT_QUOTES, 'UTF-8'); ?>)</span>
                <?php endif; ?>
                — <?php echo htmlspecialchars((string) ($release['title'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
            </h4>
            <ul>
                <?php foreach ($release['features'] as $feature): ?>
                <li>
                    <strong><?php echo htmlspecialchars((string) ($feature['title'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></strong>:
                    <?php echo htmlspecialchars((string) ($feature['summary'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                    <?php
                    $help = $feature['help'] ?? [];
                    if (is_array($help) && !empty($help['hint'])) {
                        echo ' — ' . htmlspecialchars((string) $help['hint'], ENT_QUOTES, 'UTF-8');
                    } elseif (is_array($help) && !empty($help['anchor'])) {
                        echo ' — <a href="#' . htmlspecialchars((string) $help['anchor'], ENT_QUOTES, 'UTF-8') . '">zur Anleitung</a>';
                    }
                    ?>
                </li>
                <?php endforeach; ?>
            </ul>
        <?php endforeach; ?>
    </section>
    <?php
}

function help_section_update_callout(string $anchor): string
{
    $hints = feature_changelog_section_hints();
    if (empty($hints[$anchor])) {
        return '';
    }
    return '<p class="hint"><strong>Neu:</strong> ' . htmlspecialchars($hints[$anchor], ENT_QUOTES, 'UTF-8') . '</p>';
}
