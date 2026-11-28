<?php
/**
 * POS AJAX API
 */
require_once __DIR__ . '/../../modules/auth.php';
require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../../includes/License.php';
require_once __DIR__ . '/pos.service.class.php';
require_once __DIR__ . '/pos_settings.class.php';
require_once __DIR__ . '/hellocash_client.class.php';

header('Content-Type: application/json; charset=utf-8');
initDatabase();
Auth::requireLogin();
License::enforceModule('pos');

if (!PosSettings::isConfigured()) {
    http_response_code(503);
    echo json_encode(['success' => false, 'message' => 'HelloCash nicht konfiguriert.']);
    exit;
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}

try {
    switch ($action) {
        case 'search':
            $q = trim((string) ($input['q'] ?? ''));
            $servicesOnly = isset($input['services_only']) ? (bool) $input['services_only'] : null;
            echo json_encode(['success' => true, 'articles' => PosService::searchArticles($q, 80, $servicesOnly)]);
            break;

        case 'barcode':
            $code = trim((string) ($input['code'] ?? ''));
            $article = PosService::findByBarcode($code);
            echo json_encode(['success' => (bool) $article, 'article' => $article]);
            break;

        case 'customers':
            $q = trim((string) ($input['q'] ?? ''));
            echo json_encode(['success' => true, 'customers' => PosService::searchCustomers($q)]);
            break;

        case 'checkout':
            $cart = $input['cart'] ?? [];
            $payment = trim((string) ($input['payment_method'] ?? 'cash'));
            $discount = (float) ($input['discount_percent'] ?? 0);
            $customerId = !empty($input['customer_id']) ? (int) $input['customer_id'] : null;
            $voucherAmount = (float) ($input['voucher_amount'] ?? 0);
            $voucherCode = trim((string) ($input['voucher_code'] ?? ''));
            echo json_encode(PosService::checkout(
                is_array($cart) ? $cart : [],
                $payment,
                $discount,
                $customerId,
                $voucherAmount,
                $voucherCode
            ));
            break;

        case 'storno':
            $receiptId = (int) ($input['receipt_id'] ?? 0);
            $reason = trim((string) ($input['reason'] ?? ''));
            echo json_encode(PosService::storno($receiptId, $reason));
            break;

        case 'payment_methods':
            $client = new HelloCashClient();
            $res = $client->getPaymentMethods();
            echo json_encode(['success' => empty($res['error']), 'data' => $res, 'message' => $res['error'] ?? '']);
            break;

        case 'session_open':
            echo json_encode(PosService::openSession((float) ($input['opening_balance'] ?? 0)));
            break;

        case 'session_close':
            echo json_encode(PosService::closeSession(
                isset($input['closing_balance']) ? (float) $input['closing_balance'] : null,
                trim((string) ($input['notes'] ?? ''))
            ));
            break;

        case 'day_summary':
            echo json_encode(['success' => true, 'summary' => PosService::getDaySummary($input['date'] ?? null)]);
            break;

        case 'receipt_pdf':
            $hcId = (int) ($input['hellocash_id'] ?? 0);
            if ($hcId <= 0) {
                echo json_encode(['success' => false, 'message' => 'Keine Beleg-ID.']);
                break;
            }
            $client = new HelloCashClient();
            $pdf = $client->getInvoicePdf($hcId);
            echo json_encode(['success' => empty($pdf['error']), 'data' => $pdf, 'message' => $pdf['error'] ?? '']);
            break;

        case 'process_queue':
            echo json_encode(PosService::processOfflineQueue((int) ($input['max'] ?? 10)));
            break;

        case 'voucher_lookup':
            require_once __DIR__ . '/pos_voucher.class.php';
            $code = trim((string) ($input['code'] ?? ''));
            $v = PosVoucher::findByCode($code);
            if (!$v) {
                echo json_encode(['success' => false, 'message' => 'Gutschein nicht gefunden.']);
                break;
            }
            echo json_encode(['success' => true, 'voucher' => [
                'code' => $v['code'],
                'balance' => (float) $v['balance'],
                'status' => $v['status'],
            ]]);
            break;

        case 'voucher_redeem':
            require_once __DIR__ . '/pos_voucher.class.php';
            $code = trim((string) ($input['code'] ?? ''));
            $amount = (float) ($input['amount'] ?? 0);
            echo json_encode(PosVoucher::redeem($code, $amount));
            break;

        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Unbekannte Aktion: ' . $action]);
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
