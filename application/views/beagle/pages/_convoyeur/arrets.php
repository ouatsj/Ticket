<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<?php
$h = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
$base = 'convoyeurs/' . $ekey;
$onglets = array(
    'attente' => array('En attente', 'btn-warning', isset($nb['attente']) ? $nb['attente'] : 0),
    'manquants' => array('Manquants à solder', 'btn-danger', isset($nb['manquants']) ? $nb['manquants'] : 0),
    'historique' => array('Historique', 'btn-secondary', null),
);
$noms_gares = array();
foreach ($gares_chef as $g) {
    $noms_gares[] = $g->garenom;
}
?>
<div class="main-content container-fluid">
  <?php $this->load->view('beagle/pages/_convoyeur/_entete', array('titre' => 'Recette convoyeur', 'actif' => 'arrets', 'icone' => 'fa-cash-register')); ?>
  <?php if ($noms_gares): ?>
    <p class="text-muted mb-2">Arrêts de vos gares : <strong><?= $h(implode(', ', $noms_gares)); ?></strong></p>
  <?php endif; ?>
  <?php if (!convoyeur_peut_valider($this->session->agent->userole)): ?>
    <p class="text-muted mb-2">Le chef guichet, le caissier ou l'administrateur valide la remise. Le montant entre dans la recette de celui qui valide.</p>
  <?php else: ?>
    <p class="text-muted mb-2">La validation porte le montant remis dans votre recette.</p>
  <?php endif; ?>

  <div class="d-flex flex-wrap align-items-center justify-content-between mb-3">
    <div class="btn-group btn-group-sm">
      <?php foreach ($onglets as $k => $o): ?>
        <a href="<?= site_url($base . '/arrets?onglet=' . $k); ?>" class="btn <?= $k === $onglet ? $o[1] : 'btn-outline-secondary'; ?>">
          <?= $h($o[0]); ?><?php if ($o[2] !== null): ?> <span class="badge badge-light ml-1"><?= (int) $o[2]; ?></span><?php endif; ?>
        </a>
      <?php endforeach; ?>
    </div>
    <?php if ($onglet === 'historique'): ?>
      <form method="get" class="form-inline">
        <input type="hidden" name="onglet" value="historique">
        <input type="date" name="du" value="<?= $h($du); ?>" class="form-control form-control-sm mr-1">
        <input type="date" name="au" value="<?= $h($au); ?>" class="form-control form-control-sm mr-1">
        <button class="btn btn-sm btn-primary" type="submit">Filtrer</button>
      </form>
    <?php endif; ?>
  </div>

  <div class="card">
    <div class="card-body p-0">
      <?php if (!$liste): ?>
        <p class="p-4 text-center text-muted mb-0">Aucun arrêt dans cette rubrique.</p>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-sm table-hover mb-0">
            <thead class="thead-light">
              <tr><th>Arrêté le</th><th>Convoyeur</th><th>Départ</th><th>Ligne</th><th class="text-right">Tickets</th>
                  <th class="text-right">Dû</th><th class="text-right">Remis</th><th class="text-right">Reste</th><th>Statut</th><th></th></tr>
            </thead>
            <tbody>
            <?php foreach ($liste as $a): ?>
              <tr>
                <td class="text-nowrap"><?= $h(date('d/m/Y H:i', strtotime($a->arrete_le))); ?></td>
                <td><strong><?= $h($a->last_name . ' ' . $a->first_name); ?></strong><div class="small text-muted"><?= $h($a->telephone); ?> · <?= $h($a->code_terminal); ?></div></td>
                <td><?= $h($a->code_progr); ?><div class="small text-muted"><?= $a->date_depart ? $h(date('d/m/Y', strtotime($a->date_depart))) : ''; ?></div></td>
                <td><?= $h($a->nom_ligne); ?></td>
                <td class="text-right"><?= (int) $a->nb_tickets; ?></td>
                <td class="text-right font-weight-bold"><?= convoyeur_fcfa($a->montant_du); ?></td>
                <td class="text-right"><?= convoyeur_fcfa($a->montant_remis); ?></td>
                <td class="text-right <?= (float) $a->reste_du > 0 ? 'text-danger font-weight-bold' : ''; ?>"><?= convoyeur_fcfa($a->reste_du); ?></td>
                <td><?= $h(convoyeur_statut_libelle($a->statut)); ?></td>
                <td class="text-right"><a class="btn btn-sm btn-primary" href="<?= site_url($base . '/arret/' . (int) $a->id_arret); ?>">Ouvrir</a></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>
