<?php
declare(strict_types=1);

function trockenlegung_bootstrap(): void
{
    require_once __DIR__ . '/../../auth.php';
    require_once __DIR__ . '/../../../db/database.php';
    require_once __DIR__ . '/../trockenlegung.service.class.php';

    initDatabase();
    Auth::requireLogin();

    if (!TrockenlegungService::tablesReady()) {
        header('Location: ../../update_database.php');
        exit;
    }
}

function trockenlegung_user_id(): int
{
    return (int) ($_SESSION['user_id'] ?? 0);
}

function dry_h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
