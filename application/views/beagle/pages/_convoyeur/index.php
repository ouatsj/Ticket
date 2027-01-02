<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<?php
$h = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
$nb_retards = count($alertes['retards']);
$nb_trous = count($alertes['trous']);
$escales_sans_prix = isset($escales_sans_prix) ? $escales_sans_prix : array();
?>
<div class="main-content container-fluid">
  <?php $this->load->view('beagle/pages/_convoyeur/_entete', array('titre' => 'Convoyeurs', 'actif' => 'index', 'icone' => 'fa-user-tie')); ?>

  <?php if ($nb_retards || $nb_trous || $terminaux_attente || $escales_sans_prix): ?>
    <div class="alert alert-warning">
      <?php if ($nb_retards): ?>
        <div><i class="fas fa-clock mr-1"></i><?= $nb_retards; ?> départ(s) chargé(s) sans arrêt de compte dans le délai.</div>
      <?php endif; ?>
      <?php if ($nb_trous): ?>
        <div><i class="fas fa-exclamation-triangle mr-1"></i><?= $nb_trous; ?> trou(s) de numérotation détecté(s).</div>
      <?php endif; ?>
      <?php if ($escales_sans_prix): ?>
        <div><i class="fas fa-map-marker-alt mr-1"></i><?= count($escales_sans_prix); ?> escale(s) sans prix : le convoyeur ne peut pas les vendre.
          <?php
          $noms = array();
          foreach (array_slice($escales_sans_prix, 0, 8) as $esc) {
              $noms[] = trim(($esc->nom_ligne ? $esc->nom_ligne . ' / ' : '') . $esc->nom_escale);
          }
          echo $h(implode(', ', $noms));
          if (count($escales_sans_prix) > 8) {
              echo '…';
          }
          ?>
        </div>
      <?php endif; ?>
      <?php if ($terminaux_attente): ?>
        <div><i class="fas fa-mobile-alt mr-1"></i><?= (int) $terminaux_attente; ?> terminal(aux) en attente d'activation.
          <a href="<?= site_url('convoyeurs/' . $ekey . '/terminaux'); ?>">Voir</a></div>
      <?php endif; ?>
      <a href="<?= site_url('convoyeurs/' . $ekey . '/journal'); ?>" class="small">Détail dans le journal</a>
    </div>
  <?php endif; ?>

  <?php $this->load->view('beagle/pages/_users/_creer_convoyeur', array(
      'ekey_form' => $ekey,
      'lignes_convoyeur' => isset($lignes) ? $lignes : array(),
      'retour_form' => 'convoyeurs',
  )); ?>

  <?php $apk_convoyeur = is_file(FCPATH . 'assets/convoyeur/app/rakieta-convoyeur.apk'); ?>
  <div class="row">
    <div class="<?= $apk_convoyeur ? 'col-lg-8' : 'col-lg-12'; ?>">
      <div class="card">
        <div class="card-header d-flex align-items-center justify-content-between">
          <span>Comptes convoyeur (<?= count($comptes); ?>)</span>
          <button type="button" class="btn btn-primary btn-sm md-trigger" data-modal="modal-creer-convoyeur">
            <i class="fas fa-plus mr-1"></i>Nouveau convoyeur
          </button>
        </div>
        <div class="card-body p-0">
          <?php if (!$comptes): ?>
            <p class="p-4 text-muted mb-0">Aucun convoyeur. Créez le premier compte avec le bouton Nouveau convoyeur.</p>
          <?php else: ?>
            <div class="table-responsive">
              <table class="table table-sm table-hover mb-0">
                <thead class="thead-light">
                  <tr><th>Nom</th><th>Téléphone</th><th>Gare</th><th>État</th><th>Situation</th><th></th></tr>
                </thead>
                <tbody>
                <?php foreach ($comptes as $c): $s = $statuts[$c->cpuser_id]; ?>
                  <tr>
                    <td><strong><?= $h($c->last_name . ' ' . $c->first_name); ?></strong></td>
                    <td><?= $c->telephone !== null ? $h($c->telephone) : '<span class="badge badge-warning">Accès mobile à configurer</span>'; ?></td>
                    <td><?= $h($c->garenom); ?></td>
                    <td>
                      <?php if ((int) $c->activer !== 0): ?>
                        <span class="badge badge-secondary">Désactivé</span>
                      <?php elseif ($c->bloque_jusqua !== null && strtotime($c->bloque_jusqua) > time()): ?>
                        <span class="badge badge-danger">Bloqué</span>
                      <?php elseif ((int) $c->mdp_a_changer === 1): ?>
                        <span class="badge badge-info">Mot de passe à choisir</span>
                      <?php else: ?>
                        <span class="badge badge-success">Actif</span>
                      <?php endif; ?>
                    </td>
                    <td class="small">
                      <?php if ($s['bloque']): ?>
                        <span class="text-danger"><?= $h($s['motif']); ?></span>
                      <?php else: ?>
                        <span class="text-muted">À jour</span>
                      <?php endif; ?>
                    </td>
                    <td class="text-right">
                      <a class="btn btn-sm btn-outline-primary" href="<?= site_url('convoyeurs/' . $ekey . '/fiche/' . (int) $c->cpuser_id); ?>">Fiche</a>
                    </td>
                  </tr>
                <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <?php if ($apk_convoyeur): ?>
    <div class="col-lg-4">
      <div class="card">
        <div class="card-header">Application mobile</div>
        <div class="card-body">
          <p class="small text-muted mb-2">À installer sur le terminal Sunmi du convoyeur. Au premier lancement, le terminal apparaît dans « Terminaux » en attente d'activation.</p>
          <a href="<?= site_url('home/applications'); ?>" class="btn btn-secondary btn-sm btn-block">
            <i class="fas fa-mobile-alt mr-1"></i>Applications Android
          </a>
        </div>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>
