#!/usr/bin/env php
<?php
/**
 * Migration additive : jetons et terminaux de l'application Android agent bagage.
 * N'altère aucune table métier existante.
 * Usage: php scripts/db/migrate_bagage_mobile.php
 */
define('BASEPATH', dirname(__DIR__, 2) . '/system/');
define('ENVIRONMENT', getenv('CI_ENV') ?: 'production');

require __DIR__ . '/_bootstrap.php';

$mysqli = db_script_connect($argv ?? []);

$statements = array(
    'bagage_terminaux' => "CREATE TABLE IF NOT EXISTS bagage_terminaux (
  id_terminal INT UNSIGNED NOT NULL AUTO_INCREMENT,
  ekey INT NOT NULL,
  device_id VARCHAR(80) NOT NULL,
  code_terminal VARCHAR(12) NOT NULL,
  actif TINYINT(1) NOT NULL DEFAULT 1,
  dernier_cpuser INT NULL DEFAULT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id_terminal),
  UNIQUE KEY uq_bagterm_device (ekey, device_id),
  UNIQUE KEY uq_bagterm_code (code_terminal)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    'bagage_jetons' => "CREATE TABLE IF NOT EXISTS bagage_jetons (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  cpuser_id INT NOT NULL,
  id_terminal INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expire_le DATETIME NOT NULL,
  revoque TINYINT(1) NOT NULL DEFAULT 0,
  idgare VARCHAR(50) NULL DEFAULT NULL,
  idsousgare INT NULL DEFAULT NULL,
  roleattribut INT NULL DEFAULT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_bagjet_hash (token_hash),
  KEY idx_bagjet_user (cpuser_id),
  KEY idx_bagjet_terminal (id_terminal)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
);

foreach ($statements as $table => $sql) {
    if (!$mysqli->query($sql)) {
        fwrite(STDERR, "ERREUR {$table}: {$mysqli->error}\n");
        exit(1);
    }
    echo "OK table {$table}\n";
}

echo "Terminé.\n";
