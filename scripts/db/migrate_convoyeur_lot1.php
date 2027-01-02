#!/usr/bin/env php
<?php
/**
 * Migration additive convoyeur (lot 1) : tables du bloc « CONVOYEUR LOT 1 »
 * de migrate_prod_additive_p0_p1.sql + profil 22 dans user_roles.
 * Usage: php scripts/db/migrate_convoyeur_lot1.php
 */
define('BASEPATH', dirname(__DIR__, 2) . '/system/');
define('ENVIRONMENT', getenv('CI_ENV') ?: 'production');

require __DIR__ . '/_bootstrap.php';

$mysqli = db_script_connect($argv ?? []);

$sqlFile = __DIR__ . '/migrate_prod_additive_p0_p1.sql';
$sql = file_get_contents($sqlFile);
$start = strpos($sql, '-- >>> CONVOYEUR LOT 1 (début)');
$end = strpos($sql, '-- <<< CONVOYEUR LOT 1 (fin)');
if ($start === false || $end === false || $end <= $start) {
    fwrite(STDERR, "ERREUR: bloc CONVOYEUR LOT 1 introuvable dans {$sqlFile}\n");
    exit(1);
}
$block = substr($sql, $start, $end - $start);
$lines = array();
foreach (explode("\n", $block) as $line) {
    if (preg_match('/^\s*--/', $line)) {
        continue;
    }
    $lines[] = $line;
}
foreach (array_filter(array_map('trim', explode(';', implode("\n", $lines)))) as $stmt) {
    if (!preg_match('/CREATE TABLE IF NOT EXISTS\s+(\w+)/i', $stmt, $m)) {
        continue;
    }
    if (!$mysqli->query($stmt)) {
        fwrite(STDERR, "ERREUR {$m[1]}: {$mysqli->error}\n");
        exit(1);
    }
    echo "OK table {$m[1]}\n";
}

$res = $mysqli->query('SELECT id_rols, type_rols FROM user_roles WHERE id_rols = 22');
$row = $res ? $res->fetch_assoc() : null;
if ($row) {
    echo "OK profil 22 existant ({$row['type_rols']})\n";
} else {
    $stmt = $mysqli->prepare('INSERT INTO user_roles (id_rols, type_rols, created_at) VALUES (22, ?, ?)');
    $label = 'Convoyeur';
    $now = time();
    $stmt->bind_param('si', $label, $now);
    if (!$stmt->execute()) {
        fwrite(STDERR, "ERREUR profil 22: {$stmt->error}\n");
        exit(1);
    }
    echo "Ajouté: profil 22 Convoyeur\n";
}

echo "Terminé.\n";
