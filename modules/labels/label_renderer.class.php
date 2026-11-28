<?php
/**
 * Etiketten-Rendering: Platzhalter, Barcode-Werte, PDF/ZPL
 */

require_once __DIR__ . '/label_template.class.php';
require_once __DIR__ . '/../settings/settings.class.php';
require_once __DIR__ . '/drivers/pdf_label_driver.php';
require_once __DIR__ . '/drivers/zpl_label_driver.php';

class LabelRenderer
{
    public static function loadArticles(array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        return db()->fetchAll(
            "SELECT a.*, ac.name AS category_name
             FROM articles a
             LEFT JOIN article_categories ac ON ac.id = a.category_id
             WHERE a.id IN ($placeholders)
             ORDER BY FIELD(a.id, " . implode(',', $ids) . ")",
            $ids
        );
    }

    /**
     * @param list<int|string> $ids Wenn gesetzt, nur diese Artikel (z. B. aus Artikelansicht).
     * @return list<array<string,mixed>>
     */
    public static function searchArticlesForPrint(string $q, int $limit = 100, array $ids = []): array
    {
        $q = trim($q);
        $params = [];
        $where = '1=1';
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids !== []) {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $where .= " AND a.id IN ({$placeholders})";
            $params = array_merge($params, $ids);
            $limit = max(count($ids), min(200, $limit));
        }
        if ($q !== '') {
            $where .= ' AND (a.name LIKE ? OR a.article_number LIKE ? OR a.barcode LIKE ?)';
            $like = '%' . $q . '%';
            $params = array_merge($params, [$like, $like, $like]);
        }
        return db()->fetchAll(
            "SELECT a.id, a.article_number, a.name, a.barcode, a.selling_price, a.tax_rate, a.unit
             FROM articles a
             WHERE {$where}
             ORDER BY a.name ASC
             LIMIT " . max(1, min(200, $limit)),
            $params
        );
    }

    public static function resolveBarcodeValue(array $article, string $source = 'auto'): string
    {
        $barcode = trim((string)($article['barcode'] ?? ''));
        $articleNumber = trim((string)($article['article_number'] ?? ''));
        if ($source === 'barcode') {
            return $barcode !== '' ? $barcode : $articleNumber;
        }
        if ($source === 'article_number') {
            return $articleNumber;
        }
        return $barcode !== '' ? $barcode : $articleNumber;
    }

    public static function barcodeType(string $value): string
    {
        $digits = preg_replace('/\D/', '', $value);
        if (strlen($digits) === 13) {
            return 'EAN13';
        }
        if (strlen($digits) === 8) {
            return 'EAN8';
        }
        return 'C128';
    }

    public static function resolveQrValue(array $article, string $source = 'article_number', int $quantity = 1): string
    {
        switch ($source) {
            case 'barcode':
                return self::resolveBarcodeValue($article, 'barcode');
            case 'json':
                return json_encode([
                    'article_number' => $article['article_number'] ?? '',
                    'barcode' => $article['barcode'] ?? '',
                    'name' => $article['name'] ?? '',
                    'price' => (float)($article['selling_price'] ?? 0),
                    'quantity' => $quantity,
                ], JSON_UNESCAPED_UNICODE);
            case 'article_number':
            default:
                return trim((string)($article['article_number'] ?? ''));
        }
    }

    public static function articleNetPrice(array $article): float
    {
        return (float)($article['selling_price'] ?? 0);
    }

    public static function articleTaxRate(array $article): float
    {
        $rate = (float)($article['tax_rate'] ?? 0);
        if ($rate <= 0) {
            $rate = (float)(Settings::get('default_tax_rate') ?? 20);
        }
        return $rate;
    }

    public static function articleGrossPrice(array $article): float
    {
        $net = self::articleNetPrice($article);
        $tax = self::articleTaxRate($article);
        return round($net * (1 + $tax / 100), 2);
    }

    public static function formatPrice(float $amount): string
    {
        return number_format($amount, 2, ',', '.');
    }

    public static function isRetailPriceElement(array $el): bool
    {
        if (!empty($el['retailPrice'])) {
            return true;
        }
        $content = trim((string)($el['content'] ?? ''));
        if ($content === '{selling_price_label}') {
            return true;
        }
        return (bool)preg_match('/^\{selling_price\}(\s*€)?$/u', $content);
    }

    public static function retailPriceTexts(array $article): array
    {
        $gross = self::formatPrice(self::articleGrossPrice($article));
        $net = self::formatPrice(self::articleNetPrice($article));
        return [
            'gross' => $gross . ' €',
            'net' => '(' . $net . ' € netto)',
        ];
    }

    public static function replacePlaceholders(string $text, array $article, int $quantity = 1): string
    {
        $company = Settings::getCompanyData();
        $netPrice = self::articleNetPrice($article);
        $grossPrice = self::articleGrossPrice($article);
        $netFormatted = self::formatPrice($netPrice);
        $grossFormatted = self::formatPrice($grossPrice);
        $map = [
            '{article_number}' => (string)($article['article_number'] ?? ''),
            '{name}' => (string)($article['name'] ?? ''),
            '{description}' => (string)($article['description'] ?? ''),
            '{barcode}' => (string)($article['barcode'] ?? ''),
            '{selling_price}' => $grossFormatted,
            '{selling_price_net}' => $netFormatted,
            '{selling_price_gross}' => $grossFormatted,
            '{selling_price_label}' => $grossFormatted . ' €' . "\n" . '(' . $netFormatted . ' € netto)',
            '{purchase_price}' => number_format((float)($article['purchase_price'] ?? 0), 2, ',', '.'),
            '{unit}' => (string)($article['unit'] ?? ''),
            '{storage_location}' => (string)($article['storage_location'] ?? ''),
            '{category}' => (string)($article['category_name'] ?? $article['article_category_display'] ?? ''),
            '{company_name}' => (string)($company['company_name'] ?? ''),
            '{print_date}' => date('d.m.Y'),
            '{quantity}' => (string)$quantity,
        ];
        return strtr($text, $map);
    }

    public static function renderPdf(array $template, array $articles, int $copies = 1, bool $inline = false): void
    {
        PdfLabelDriver::output($template, $articles, $copies, $inline);
    }

    public static function renderZpl(array $template, array $articles, int $copies = 1): string
    {
        return ZplLabelDriver::render($template, $articles, $copies);
    }
}
