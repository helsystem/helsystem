<?php
/**
 * Script to update firmen table with Lexware recurring template data
 * Updates: hat_vertrag=1, mtl_netto with the monthly net amounts
 */

require_once __DIR__ . '/inc/db.php';

$lexwareData = [
    'Dental-Soul MVZ GbR' => ['mtl_netto' => 2821.11, 'hat_vertrag' => 1],
    'Canini GmbH' => ['mtl_netto' => 1343.00, 'hat_vertrag' => 1],
    'BaG Bartels & Bartels GbR' => ['mtl_netto' => 687.00, 'hat_vertrag' => 1],
    'CC Dental Design' => ['mtl_netto' => 46.69, 'hat_vertrag' => 1],
];

$updated = 0;
$errors = [];

foreach ($lexwareData as $firmenname => $data) {
    $stmt = $pdo->prepare('UPDATE firmen SET hat_vertrag = ?, mtl_netto = ? WHERE firmenname = ?');
    $stmt->execute([$data['hat_vertrag'], $data['mtl_netto'], $firmenname]);
    $count = $stmt->rowCount();
    if ($count > 0) {
        echo "Updated: $firmenname => {$data['mtl_netto']} EUR\n";
        $updated += $count;
    } else {
        echo "Not found in DB: $firmenname\n";
        $errors[] = $firmenname;
    }
}

echo "\nTotal updated: $updated records\n";
if ($errors) {
    echo "Not matched: " . implode(', ', $errors) . "\n";
}