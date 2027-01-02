#!/usr/bin/env php
<?php
/**
 * Lookup confirmation retour : fenêtre glissante, pas l’année civile seule.
 * Lecture seule. Usage : php scripts/tests/retour_confirm_fenetre_test.php
 */

$root = dirname(__DIR__, 2);
require $root . '/scripts/db/_bootstrap.php';
require $root . '/scripts/tests/_reprog_ci_harness.php';

$mysqli = db_script_connect($argv);
$ci = reprog_test_boot_ci($mysqli);
$ci->load->model('Tamponcode_model', 'm_tamponcode');
$model = $ci->m_tamponcode;

$fail = 0;
function expect($ok, $label)
{
    global $fail;
    echo ($ok ? 'OK  ' : 'FAIL') . ' ' . $label . "\n";
    if (!$ok) {
        $fail++;
    }
}

$ek = $mysqli->query('SELECT ekey FROM entreprise LIMIT 1');
$ekey = $ek ? (string) $ek->fetch_assoc()['ekey'] : '';
expect($ekey !== '', 'ekey entreprise');

$jours = (int) Tamponcode_model::RETOUR_CONFIRM_JOURS;
expect($jours === 30, 'fenetre 30 jours');

function one_code(mysqli $db, $sql)
{
    $res = $db->query($sql);
    if (!$res) {
        return null;
    }
    $row = $res->fetch_assoc();
    return $row ? $row : null;
}

$ouvert = one_code($mysqli, "SELECT np.codeticket, np.datevente
    FROM non_passager np
    WHERE np.datevente >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
      AND np.datevente < DATE_FORMAT(CURDATE(), '%Y-01-01')
      AND (np.actif_nonp = 0 OR np.actif_nonp IS NULL)
      AND NOT EXISTS (
        SELECT 1 FROM passager p
        WHERE BINARY p.code_ticket = BINARY np.codeticket
          AND p.actif_pas = 0 AND p.statut_confirme = 'confirm'
          AND DATE(p.datep_create) >= np.datevente
      )
    ORDER BY np.datevente DESC
    LIMIT 1");

if ($ouvert) {
    $row = $model->lookup_retour_confirm($ekey, $ouvert['codeticket']);
    expect($row && (string) $row->datevente === (string) $ouvert['datevente'], 'lookup retour fin annee precedente');
    $pending = $model->verif_retour_non_confirme($ekey, $ouvert['codeticket']);
    expect($pending !== null, 'verif retour non confirme fin annee precedente');
    $freres = $model->lookup_freres_retour_confirm($ekey, $ouvert['codeticket']);
    expect(is_array($freres) && count($freres) >= 1, 'freres retour fin annee precedente');
} else {
    expect(false, 'aucun retour non confirme de fin d annee precedente dans la fenetre');
}

$confirme = one_code($mysqli, "SELECT np.codeticket
    FROM non_passager np
    WHERE np.datevente >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
      AND np.datevente <= CURDATE()
      AND (np.actif_nonp = 0 OR np.actif_nonp IS NULL)
      AND EXISTS (
        SELECT 1 FROM passager p
        WHERE BINARY p.code_ticket = BINARY np.codeticket
          AND p.actif_pas = 0 AND p.statut_confirme = 'confirm'
          AND DATE(p.datep_create) >= np.datevente
      )
    ORDER BY np.datevente DESC
    LIMIT 1");

if ($confirme) {
    $row = $model->lookup_retour_confirm($ekey, $confirme['codeticket']);
    expect($row === null, 'lookup refuse un retour deja confirme');
} else {
    expect(false, 'aucun retour deja confirme dans la fenetre');
}

$vieux = one_code($mysqli, "SELECT np.codeticket
    FROM non_passager np
    WHERE np.datevente < DATE_SUB(CURDATE(), INTERVAL 30 DAY)
      AND np.datevente >= DATE_SUB(CURDATE(), INTERVAL 200 DAY)
      AND (np.actif_nonp = 0 OR np.actif_nonp IS NULL)
      AND NOT EXISTS (
        SELECT 1 FROM passager p
        WHERE BINARY p.code_ticket = BINARY np.codeticket
          AND p.actif_pas = 0 AND p.statut_confirme = 'confirm'
          AND DATE(p.datep_create) >= np.datevente
      )
    ORDER BY np.datevente DESC
    LIMIT 1");

if ($vieux) {
    $row = $model->lookup_retour_confirm($ekey, $vieux['codeticket']);
    expect($row === null, 'lookup ignore un retour hors fenetre');
} else {
    echo "SKIP lookup hors fenetre : aucun cas\n";
}

$reutilise = one_code($mysqli, "SELECT np.codeticket, np.datevente
    FROM non_passager np
    WHERE np.datevente >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
      AND np.datevente <= CURDATE()
      AND (np.actif_nonp = 0 OR np.actif_nonp IS NULL)
      AND EXISTS (
        SELECT 1 FROM passager p
        WHERE BINARY p.code_ticket = BINARY np.codeticket
          AND p.actif_pas = 0 AND p.statut_confirme = 'confirm'
          AND DATE(p.datep_create) < np.datevente
      )
      AND NOT EXISTS (
        SELECT 1 FROM passager p
        WHERE BINARY p.code_ticket = BINARY np.codeticket
          AND p.actif_pas = 0 AND p.statut_confirme = 'confirm'
          AND DATE(p.datep_create) >= np.datevente
      )
    ORDER BY np.datevente DESC
    LIMIT 1");

if ($reutilise) {
    $row = $model->lookup_retour_confirm($ekey, $reutilise['codeticket']);
    expect($row && (string) $row->datevente === (string) $reutilise['datevente'], 'lookup ignore une confirmation anterieure du meme code');
} else {
    echo "SKIP code reutilise : aucun cas\n";
}

expect($model->fiche_retour_confirm($ekey, 'CODE-INEXISTANT-XYZ') === null, 'fiche code inconnu');

if ($confirme) {
    $fiche = $model->fiche_retour_confirm($ekey, $confirme['codeticket']);
    expect($fiche && $fiche->date_confirmation !== '', 'fiche indique la date de confirmation');
}

if ($vieux) {
    $fiche = $model->fiche_retour_confirm($ekey, $vieux['codeticket']);
    expect($fiche && (int) $fiche->dans_fenetre === 0 && $fiche->date_confirmation === '', 'fiche indique un retour hors delai');
}

if ($ouvert) {
    $fiche = $model->fiche_retour_confirm($ekey, $ouvert['codeticket']);
    expect($fiche && (int) $fiche->dans_fenetre === 1 && $fiche->date_confirmation === '', 'fiche retour encore confirmable');
}

exit($fail > 0 ? 1 : 0);
