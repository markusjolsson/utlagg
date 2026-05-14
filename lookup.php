<?php
// lookup.php – Slå upp person och returnera maskerade bankuppgifter
require_once __DIR__ . '/people.php';

header('Content-Type: application/json; charset=utf-8');

$namn = $_GET['namn'] ?? $_POST['namn'] ?? '';

if (!$namn) {
    echo json_encode(['found' => false]);
    exit;
}

$person = findPerson($namn);

if ($person) {
    echo json_encode([
        'found'      => true,
        'name'       => $person['name'],
        'bank'       => $person['bank'],
        'clearingnr' => maskClearing($person['clearingnr']),
        'kontonr'    => maskKontonr($person['kontonr']),
    ]);
} else {
    echo json_encode(['found' => false]);
}
