<?php
declare(strict_types=1);

require_once __DIR__ . '/../../db/database.php';
require_once __DIR__ . '/../customers/customer.class.php';
require_once __DIR__ . '/field_app.class.php';

class FieldCustomerContext {

    public static function build(int $customerId, int $userId, string $role): array {
        if (!FieldApp::userCanAccessCustomer($userId, $role, $customerId)) {
            return ['success' => false, 'message' => 'Kein Zugriff auf diesen Kunden.'];
        }
        $customer = Customer::getById($customerId);
        if (!$customer) {
            return ['success' => false, 'message' => 'Kunde nicht gefunden.'];
        }

        $name = FieldApp::customerDisplayName($customer);
        $address = trim(implode(', ', array_filter([
            trim((string) ($customer['street'] ?? '')),
            trim(((string) ($customer['zip_code'] ?? '')) . ' ' . ((string) ($customer['city'] ?? ''))),
        ])));

        $overview = [
            'customer_number' => (string) ($customer['customer_number'] ?? ''),
            'name' => $name,
            'salutation' => (string) ($customer['salutation'] ?? ''),
            'contact_person' => trim((string) ($customer['first_name'] ?? '') . ' ' . (string) ($customer['last_name'] ?? '')),
            'email' => (string) ($customer['email'] ?? ''),
            'phone' => (string) ($customer['phone'] ?? ''),
            'mobile' => (string) ($customer['mobile'] ?? ''),
            'address' => $address,
            'status' => (string) ($customer['status'] ?? ''),
            'assigned_to' => trim((string) ($customer['assigned_first_name'] ?? '') . ' ' . (string) ($customer['assigned_last_name'] ?? '')),
        ];

        $contacts = [];
        foreach (Customer::getContacts($customerId) as $contact) {
            if (array_key_exists('is_active', $contact) && (int) $contact['is_active'] === 0) {
                continue;
            }
            $contacts[] = [
                'name' => trim((string) ($contact['first_name'] ?? '') . ' ' . (string) ($contact['last_name'] ?? '')),
                'role' => (string) ($contact['position'] ?? $contact['role'] ?? ''),
                'phone' => (string) ($contact['phone'] ?? ''),
                'email' => (string) ($contact['email'] ?? ''),
            ];
        }

        $notes = [];
        foreach (array_slice(Customer::getNotes($customerId), 0, 10) as $note) {
            $notes[] = [
                'date' => !empty($note['created_at']) ? date('d.m.Y H:i', strtotime((string) $note['created_at'])) : '',
                'user' => trim((string) ($note['first_name'] ?? '') . ' ' . (string) ($note['last_name'] ?? '')),
                'text' => (string) ($note['note'] ?? ''),
            ];
        }

        $projects = [];
        foreach (FieldApp::getProjectsForUser($userId, $role) as $project) {
            if ((int) ($project['customer_id'] ?? 0) !== $customerId) {
                continue;
            }
            $projects[] = [
                'id' => (int) $project['id'],
                'label' => FieldApp::projectDisplayName($project),
                'status' => (string) ($project['status'] ?? ''),
                'project_address' => (string) ($project['project_address'] ?? ''),
            ];
        }

        return [
            'success' => true,
            'customer_id' => $customerId,
            'overview' => $overview,
            'contacts' => $contacts,
            'notes' => $notes,
            'projects' => $projects,
        ];
    }
}
