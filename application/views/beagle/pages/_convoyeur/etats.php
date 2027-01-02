<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<?php
$h = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
$base = 'convoyeurs/' . $ekey;
$types = array('recettes' => 'Recettes', 'versements' => 'Versements', 'manquants' => 'Manquants');
$qs = 'type=' . rawurlencode($type) . '&du=' . rawurlencode($du) . '&au=' . rawurlencode($au) . '&convoyeur=' . (int) $convoyeur;
$total = 0.0;
$total2 = 0.0;
?>
<div class="main-content container-fluid">
  <?php $this->load->view('beagle/pages/_convoyeur/_entete', array('titre' => 'États convoyeur', 'actif' => 'etats', 'icone' => 'fa-chart-bar')); ?>

  <div class="d-flex flex-wrap align-items-center justify-content-between mb-3">
    <div class="btn-group btn-group-sm mb-2">
      <?php foreach ($types as $k => $lib): ?>
        <a class="btn <?= $k === $type ? 'btn-primary' : 'btn-outline-primary'; ?>"
           href="<?= site_url($base . '/etats?type=' . $k . '&du=' . rawurlencode($du) . '&au=' . rawurlencode($au) . '&convoyeur=' . (int) $convoyeur); ?>"><?= $h($lib); ?></a>
      <?php endforeach; ?>
    </div>
    <form method="get" class="form-inline mb-2">
      <input type="hidden" name="type" value="<?= $h($type); ?>">
      <input type="date" name="du" value="<?= $h($du); ?>" class="form-control form-control-sm mr-1">
      <input type="date" name="au" value="<?= $h($au); ?>" class="form-control form-control-sm mr-1">
      <select name="convoyeur" class="form-control form-control-sm mr-1">
        <option value="0">Tous les convoyeurs</option>
        <?php foreach ($comptes as $c): ?>
          <option value="<?= (int) $c->cpuser_id; ?>" <?= (int) $c->cpuser_id === (int) $convoyeur ? 'selected' : ''; ?>><?= $h($c->last_name . ' ' . $c->first_name); ?></option>
        <?php endforeach; ?>
      </select>
      <button class="btn btn-sm btn-primary mr-1" type="submit">Afficher</button>
      <a class="btn btn-sm btn-outline-success" href="<?= site_url($base . '/etats?' . $qs . '&export=csv'); ?>"><i class="fas fa-file-csv mr-1"></i>Exporter</a>
    </form>
  </div>

  <div class="card">
    <div class="card-body p-0">
      <div class="table-responsive">
      <?php if ($type === 'recettes'): ?>
        <table class="table table-sm table-striped mb-0">
          <thead class="thead-light"><tr><th>Convoyeur</th><th>Date</th><th>Départ</th><th>Ligne</th><th>Destination</th><th class="text-right">Prix</th><th class="text-right">Nb</th><th class="text-right">Total</th><th>Arrêt</th></tr></thead>
          <tbody>
          <?php foreach ($lignes as $l): $total += (float) $l->total; $total2 += (int) $l->nb; ?>
            <tr>
              <td><?= $h($l->last_name . ' ' . $l->first_name); ?></td>
              <td class="text-nowrap"><?= $h(date('d/m/Y', strtotime($l->date_depart))); ?></td>
              <td><?= $h($l->code_progr); ?></td>
              <td><?= $h($l->nom_ligne); ?></td>
              <td><?= $h($l->libelle_destination); ?></td>
              <td class="text-right"><?= convoyeur_fcfa($l->prix); ?></td>
              <td class="text-right"><?= (int) $l->nb; ?></td>
              <td class="text-right"><?= convoyeur_fcfa($l->total); ?></td>
              <td class="small"><?= $l->statut_arret ? $h(convoyeur_statut_libelle($l->statut_arret)) : '<span class="text-warning">Non arrêté</span>'; ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
          <tfoot><tr class="font-weight-bold"><td colspan="6">Total</td><td class="text-right"><?= (int) $total2; ?></td><td class="text-right"><?= convoyeur_fcfa($total); ?></td><td></td></tr></tfoot>
        </table>
      <?php elseif ($type === 'versements'): ?>
        <table class="table table-sm table-striped mb-0">
          <thead class="thead-light"><tr><th>Date</th><th>Convoyeur</th><th>Départ</th><th>Type</th><th class="text-right">Montant</th><th>Gare</th><th>Chef</th><th>Recette</th><th>Statut arrêt</th></tr></thead>
          <tbody>
          <?php foreach ($lignes as $l): $total += (float) $l->montant; ?>
            <tr>
              <td class="text-nowrap"><?= $h(date('d/m/Y H:i', strtotime($l->remis_le))); ?></td>
              <td><?= $h($l->conv_nom . ' ' . $l->conv_prenom); ?></td>
              <td><?= $h($l->code_progr); ?></td>
              <td><?= $l->type === 'initiale' ? 'Remise' : 'Solde manquant'; ?><?= (int) $l->manquant_coche ? ' <span class="badge badge-danger">Manquant</span>' : ''; ?></td>
              <td class="text-right"><?= convoyeur_fcfa($l->montant); ?></td>
              <td><?= $h($l->garenom); ?></td>
              <td><?= $h(trim($l->chef_nom . ' ' . $l->chef_prenom)); ?></td>
              <td class="small"><?= $l->id_recette ? '#' . (int) $l->id_recette : ''; ?></td>
              <td class="small"><?= $h(convoyeur_statut_libelle($l->statut)); ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
          <tfoot><tr class="font-weight-bold"><td colspan="4">Total versé</td><td class="text-right"><?= convoyeur_fcfa($total); ?></td><td colspan="4"></td></tr></tfoot>
        </table>
      <?php else: ?>
        <table class="table table-sm table-striped mb-0">
          <thead class="thead-light"><tr><th>Arrêté le</th><th>Convoyeur</th><th>Départ</th><th class="text-right">Dû</th><th class="text-right">Remis</th><th class="text-right">Reste dû</th><th class="text-right">Clôturé</th><th>Statut</th><th>Motif de clôture</th></tr></thead>
          <tbody>
          <?php foreach ($lignes as $l): $total += (float) $l->reste_du; $total2 += (float) $l->montant_cloture; ?>
            <tr>
              <td class="text-nowrap"><a href="<?= site_url($base . '/arret/' . (int) $l->id_arret); ?>"><?= $h(date('d/m/Y H:i', strtotime($l->arrete_le))); ?></a></td>
              <td><?= $h($l->last_name . ' ' . $l->first_name); ?></td>
              <td><?= $h($l->code_progr); ?></td>
              <td class="text-right"><?= convoyeur_fcfa($l->montant_du); ?></td>
              <td class="text-right"><?= convoyeur_fcfa($l->montant_remis); ?></td>
              <td class="text-right text-danger"><?= convoyeur_fcfa($l->reste_du); ?></td>
              <td class="text-right"><?= (float) $l->montant_cloture > 0 ? convoyeur_fcfa($l->montant_cloture) : ''; ?></td>
              <td><?= $h(convoyeur_statut_libelle($l->statut)); ?></td>
              <td class="small"><?= $h($l->motif_cloture); ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
          <tfoot><tr class="font-weight-bold"><td colspan="5">Totaux</td><td class="text-right text-danger"><?= convoyeur_fcfa($total); ?></td><td class="text-right"><?= convoyeur_fcfa($total2); ?></td><td colspan="2"></td></tr></tfoot>
        </table>
      <?php endif; ?>
      <?php if (!$lignes): ?>
        <p class="p-4 text-center text-muted mb-0">Aucune donnée sur la période.</p>
      <?php endif; ?>
      </div>
    </div>
  </div>
</div>
