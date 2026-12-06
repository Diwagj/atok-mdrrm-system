<?php
// These lookups are shared by the staff household pages.

require_once __DIR__ . '/../includes/session.php';

$user = requireRole('staff');
const REASONS = ['Monitored', 'Affected', 'Monitored and affected'];
const VULNERABILITY = ['Not assessed', 'No additional need identified', 'Additional assistance needed'];

function householdId(): int
{
    $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

    if (!$id || $id < 1) {
        http_response_code(400);
        exit('Invalid household.');
    }
    return $id;
}

function findHousehold(int $id, bool $lock = false): array
{
    global $pdo;
    $sql = 'SELECT * FROM households WHERE archived_at IS NULL AND id=?';
    $query = $pdo->prepare($lock ? $sql . ' FOR UPDATE' : $sql);
    $query->execute([$id]);
    $household = $query->fetch();

    if (!$household) {
        http_response_code(404);
        exit('Household not found.');
    }
    return $household;
}

function memberAge(?string $birthDate): string
{
    if (!$birthDate) return '';
    $zone = new DateTimeZone('Asia/Manila');
    $birth = new DateTimeImmutable($birthDate, $zone);
    $age = $birth->diff(new DateTimeImmutable('today', $zone));
    if ($age->y === 0) return 'Under 1 year';
    return $age->y === 1 ? '1 year' : $age->y . ' years';
}
