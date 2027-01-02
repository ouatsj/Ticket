<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<?php
$h = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
$base = 'convoyeurs/' . $ekey;
$id = (int) $a->id_arret;
$sans_remise = (float) $a->montant_remis <= 0;
$en_attente = $a->statut === 'en_attente';
$autorisees = array();
foreach (explode(',', $a->gares_autorisees) as $g) {
    $autorisees[] = isset($noms_gares[$g]) ? $noms_gares[$g] : $g;
}
$recap = array();
foreach ($tickets as $t) {
    if ($t->statut !== 'vendu') {
        continue;
    }
    $k = $t->libelle_destination . '|' . $t->prix;
    if (!isset($recap[$k])) {
        $recap[$k] = array('dest' => $t->libelle_destination, 'prix' => (float) $t->prix, 'nb' => 0, 'total' => 0.0);
    }
    $recap[$k]['nb']++;
    $recap[$k]['total'] += (float) $t->prix;
}
$select_gare = function () use ($gares_possibles, $h) {
    if (count($gares_possibles) < 2) {
        return '';
    }
    $html = '<select name="gare" class="form-control form-control-sm mb-2">';
    foreach ($gares_possibles as $g) {
        $html .= '<option value="' . $h($g->gare) . '">Gare : ' . $h($g->garenom) . '</option>';
    }

    return $html . '</select>';
};
?>
<div class="main-content container-fluid">
  <?php $this->load->view('beagle/pages/_convoyeur/_entete', array('titre' => 'Arrêt convoyeur n°' . $id, 'actif' => 'arrets', 'icone' => 'fa-cash-register')); ?>

  <div class="row">
    <div class="col-lg-7">
      <div class="card">
        <div class="card-header d-flex justify-content-between">
          <span><?= $h($a->last_name . ' ' . $a->first_name); ?> — <?= $h($a->telephone); ?></span>
          <span class="badge badge-<?= $a->statut === 'solde' ? 'success' : ($a->statut === 'manquant' ? 'danger' : ($a->statut === 'en_attente' ? 'warning' : 'secondary')); ?>"><?= $h(convoyeur_statut_libelle($a->statut)); ?></span>
        </div>
        <div class="card-body">
          <div class="row small mb-3">
            <div class="col-6">Départ : <strong><?= $h($a->code_progr); ?></strong> (<?= $a->date_depart ? $h(date('d/m/Y', strtotime($a->date_depart))) : ''; ?>)</div>
            <div class="col-6">Ligne : <strong><?= $h($a->nom_ligne); ?></strong></div>
            <div class="col-6">Terminal : <?= $h($a->code_terminal); ?></div>
            <div class="col-6">Arrêté le <?= $h(date('d/m/Y H:i', strtotime($a->arrete_le))); ?></div>
            <div class="col-6">Compagnie : <?= $h($a->nom_compagnie); ?></div>
            <div class="col-6">Validable à : <?= $h(implode(', ', $autorisees)); ?></div>
          </div>
          <table class="table table-sm table-bordered">
            <thead class="thead-light"><tr><th>Destination</th><th class="text-right">Prix</th><th class="text-right">Nombre</th><th class="text-right">Total</th></tr></thead>
            <tbody>
            <?php foreach ($recap as $r): ?>
              <tr><td><?= $h($r['dest']); ?></td><td class="text-right"><?= convoyeur_fcfa($r['prix']); ?></td><td class="text-right"><?= (int) $r['nb']; ?></td><td class="text-right"><?= convoyeur_fcfa($r['total']); ?></td></tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot>
              <tr class="font-weight-bold"><td colspan="2">Montant dû</td><td class="text-right"><?= (int) $a->nb_tickets; ?></td><td class="text-right"><?= convoyeur_fcfa($a->montant_du); ?></td></tr>
              <tr><td colspan="3">Remis</td><td class="text-right"><?= convoyeur_fcfa($a->montant_remis); ?></td></tr>
              <?php if ((float) $a->surplus > 0): ?><tr class="text-success"><td colspan="3">Surplus</td><td class="text-right"><?= convoyeur_fcfa($a->surplus); ?></td></tr><?php endif; ?>
              <?php if ((float) $a->reste_du > 0): ?><tr class="text-danger font-weight-bold"><td colspan="3">Reste dû</td><td class="text-right"><?= convoyeur_fcfa($a->reste_du); ?></td></tr><?php endif; ?>
              <?php if ($a->statut === 'cloture'): ?><tr class="text-secondary"><td colspan="3">Manquant clôturé (<?= $h($a->motif_cloture); ?>)</td><td class="text-right"><?= convoyeur_fcfa($a->montant_cloture); ?></td></tr><?php endif; ?>
            </tfoot>
          </table>
          <?php if ($a->statut === 'rejete'): ?>
            <div class="alert alert-secondary small">Rejeté le <?= $h(date('d/m/Y H:i', strtotime($a->rejete_le))); ?> : <?= $h($a->motif_rejet); ?></div>
          <?php endif; ?>
        </div>
      </div>

      <div class="card">
        <div class="card-header">Tickets (<?= count($tickets); ?>)</div>
        <div class="card-body p-0">
          <div class="table-responsive" style="max-height:420px;overflow:auto;">
            <table class="table table-sm mb-0">
              <thead class="thead-light"><tr><th>N° ticket</th><th>Vendu le</th><th>Destination</th><th class="text-right">Prix</th><th>État</th><th></th></tr></thead>
              <tbody>
              <?php foreach ($tickets as $t): ?>
                <tr class="<?= $t->statut === 'annule' ? 'text-muted' : ''; ?>">
                  <td class="text-nowrap"><?= $h($t->numero_ticket); ?><?= (int) $t->reimpressions > 0 ? ' <span class="badge badge-info" title="Réimpressions">R' . (int) $t->reimpressions . '</span>' : ''; ?></td>
                  <td class="text-nowrap"><?= $h(date('d/m H:i', strtotime($t->vendu_le))); ?></td>
                  <td><?= $h($t->libelle_destination); ?></td>
                  <td class="text-right"><?= convoyeur_fcfa($t->prix); ?></td>
                  <td><?= $t->statut === 'annule' ? '<span class="badge badge-secondary" title="' . $h($t->motif_annulation) . '">Annulé</span>' : 'Vendu'; ?></td>
                  <td class="text-right">
                    <?php if ($t->statut === 'vendu' && $en_attente && $sans_remise && !empty($peut_rejeter)): ?>
                      <?= form_open($base . '/annuler_ticket/' . (int) $t->id_ticket, array('class' => 'form-inline justify-content-end', 'onsubmit' => "return confirm('Annuler ce ticket ?');")); ?>
                        <input type="hidden" name="id_arret" value="<?= $id; ?>">
                        <input type="text" name="motif" class="form-control form-control-sm mr-1" style="width:140px;" placeholder="Motif" required maxlength="255">
                        <button class="btn btn-sm btn-outline-danger" type="submit">Annuler</button>
                      <?= form_close(); ?>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>

    <div class="col-lg-5">
      <?php if ($en_attente && $peut_valider): ?>
        <div class="card card-border-color card-border-color-success">
          <div class="card-header">Recevoir l'argent du convoyeur</div>
          <div class="card-body">
            <?= form_open($base . '/remise/' . $id, array('onsubmit' => "return confirm('Valider cette remise ? Elle sera portée en recette.');")); ?>
              <?= $select_gare(); ?>
              <div class="form-group">
                <label>Montant réellement remis (dû : <?= convoyeur_fcfa($a->montant_du); ?>)</label>
                <input type="number" name="montant" min="0" step="1" class="form-control form-control-lg" required value="<?= (int) round((float) $a->montant_du); ?>" id="conv-montant">
              </div>
              <div class="custom-control custom-checkbox mb-2">
                <input type="checkbox" class="custom-control-input" id="conv-manquant" name="manquant" value="1">
                <label class="custom-control-label" for="conv-manquant">Manquant (le montant remis est inférieur au dû)</label>
              </div>
              <div id="conv-ecart" class="small mb-2"></div>
              <p class="small text-muted mb-2">Le montant remis entre dans votre recette.</p>
              <button class="btn btn-success btn-block" type="submit"><i class="fas fa-check mr-1"></i>Valider la remise</button>
            <?= form_close(); ?>
          </div>
        </div>
        <?php if ($sans_remise && !empty($peut_rejeter)): ?>
          <div class="card">
            <div class="card-header">Rejeter l'arrêt</div>
            <div class="card-body">
              <p class="small text-muted">Les tickets redeviennent non arrêtés : le convoyeur devra refaire son arrêt depuis l'application.</p>
              <?= form_open($base . '/rejeter/' . $id, array('onsubmit' => "return confirm('Rejeter cet arrêt ?');")); ?>
                <?= $select_gare(); ?>
                <textarea name="motif" class="form-control form-control-sm mb-2" rows="2" required maxlength="255" placeholder="Motif du rejet (obligatoire)"></textarea>
                <button class="btn btn-outline-danger btn-sm" type="submit">Rejeter</button>
              <?= form_close(); ?>
            </div>
          </div>
        <?php endif; ?>
      <?php endif; ?>

      <?php if ($a->statut === 'manquant'): ?>
        <?php if ($peut_valider): ?>
          <div class="card card-border-color card-border-color-danger">
            <div class="card-header">Encaisser le solde du manquant</div>
            <div class="card-body">
              <?= form_open($base . '/remise/' . $id, array('onsubmit' => "return confirm('Encaisser ce montant ? Il sera porté en recette.');")); ?>
                <?= $select_gare(); ?>
                <div class="form-group">
                  <label>Montant encaissé (reste dû : <?= convoyeur_fcfa($a->reste_du); ?>)</label>
                  <input type="number" name="montant" min="1" max="<?= (int) ceil((float) $a->reste_du); ?>" step="1" class="form-control" required value="<?= (int) round((float) $a->reste_du); ?>">
                </div>
                <button class="btn btn-danger btn-block" type="submit">Encaisser</button>
              <?= form_close(); ?>
            </div>
          </div>
        <?php endif; ?>
        <?php if ($peut_cloturer): ?>
          <div class="card">
            <div class="card-header">Clôturer le manquant</div>
            <div class="card-body">
              <p class="small text-muted">Définitif : le reste dû (<?= convoyeur_fcfa($a->reste_du); ?>) est abandonné et le convoyeur est débloqué. La clôture reste visible dans les états.</p>
              <?= form_open($base . '/cloturer/' . $id, array('onsubmit' => "return confirm('Clôturer définitivement ce manquant ?');")); ?>
                <textarea name="motif" class="form-control form-control-sm mb-2" rows="2" required maxlength="255" placeholder="Motif (obligatoire)"></textarea>
                <button class="btn btn-outline-dark btn-sm" type="submit">Clôturer</button>
              <?= form_close(); ?>
            </div>
          </div>
        <?php endif; ?>
      <?php endif; ?>

      <div class="card">
        <div class="card-header">Remises</div>
        <div class="card-body p-0">
          <?php if (!$remises): ?>
            <p class="p-3 text-muted small mb-0">Aucune remise.</p>
          <?php else: ?>
            <table class="table table-sm mb-0">
              <tbody>
              <?php foreach ($remises as $r): ?>
                <tr>
                  <td class="text-nowrap small"><?= $h(date('d/m/Y H:i', strtotime($r->remis_le))); ?></td>
                  <td class="small"><?= $r->type === 'initiale' ? 'Remise' : 'Solde manquant'; ?><div class="text-muted"><?= $h($r->garenom); ?> · <?= $h(trim($r->last_name . ' ' . $r->first_name)); ?></div></td>
                  <td class="text-right font-weight-bold"><?= convoyeur_fcfa($r->montant); ?></td>
                  <td class="small text-muted"><?= $r->id_recette ? 'Recette #' . (int) $r->id_recette : ''; ?></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          <?php endif; ?>
        </div>
      </div>
      <a href="<?= site_url($base . '/arrets'); ?>" class="btn btn-secondary btn-sm"><i class="fas fa-arrow-left mr-1"></i>Retour aux arrêts</a>
    </div>
  </div>
</div>
<?php if ($en_attente && $peut_valider): ?>
<script>
(function () {
  var du = <?= json_encode((float) $a->montant_du); ?>;
  var inp = document.getElementById('conv-montant');
  var box = document.getElementById('conv-manquant');
  var out = document.getElementById('conv-ecart');
  function fmt(n) { return Math.round(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ' F'; }
  function maj() {
    var v = parseFloat(inp.value || '0');
    var d = v - du;
    if (d < -0.009) {
      out.className = 'small mb-2 text-danger';
      out.textContent = 'Manquant de ' + fmt(-d) + ' : cochez « Manquant ». Le reste restera dû et bloquera ses prochains départs.';
    } else if (d > 0.009) {
      out.className = 'small mb-2 text-success';
      out.textContent = 'Surplus de ' + fmt(d) + ' : tout part en recette.';
    } else {
      out.className = 'small mb-2 text-muted';
      out.textContent = 'Montant exact.';
    }
    box.parentNode.style.display = d < -0.009 || box.checked ? '' : 'none';
  }
  inp.addEventListener('input', maj);
  maj();
})();
</script>
<?php endif; ?>
