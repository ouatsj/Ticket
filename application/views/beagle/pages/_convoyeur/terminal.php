<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<?php
$h = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
$valide = (int) $terminal->actif === 1;
?>
<div class="main-content container-fluid">
  <?php $this->load->view('beagle/pages/_convoyeur/_entete', array('titre' => 'Terminal ' . $terminal->code_terminal, 'actif' => 'terminaux', 'icone' => 'fa-mobile-alt')); ?>
  <p>
    <a href="<?= site_url('convoyeurs/' . $ekey . '/terminaux'); ?>" class="btn btn-secondary btn-sm"><i class="fas fa-arrow-left mr-1"></i>Retour aux terminaux</a>
  </p>
  <div class="card mb-3">
    <div class="card-body">
      <dl class="row mb-0">
        <dt class="col-sm-3">Code</dt><dd class="col-sm-9"><strong><?= $h($terminal->code_terminal); ?></strong></dd>
        <dt class="col-sm-3">État</dt>
        <dd class="col-sm-9">
          <?php if ($valide): ?>
            <span class="badge badge-success">Validé</span> Un utilisateur peut se connecter.
          <?php else: ?>
            <span class="badge badge-warning">En attente de validation</span> Aucun utilisateur ne peut se connecter tant que l'administrateur n'a pas validé ce terminal.
          <?php endif; ?>
        </dd>
        <dt class="col-sm-3">Libellé</dt><dd class="col-sm-9"><?= $terminal->libelle ? $h($terminal->libelle) : '—'; ?></dd>
        <dt class="col-sm-3">Appareil</dt><dd class="col-sm-9 small"><?= $h($terminal->device_id); ?></dd>
        <dt class="col-sm-3">Enregistré le</dt><dd class="col-sm-9"><?= $h(date('d/m/Y H:i', strtotime($terminal->created_at))); ?></dd>
      </dl>
    </div>
  </div>
  <div class="card">
    <div class="card-header">Utilisateurs connectés sur cet appareil</div>
    <div class="card-body p-0">
      <?php if (!$connexions): ?>
        <p class="p-4 text-muted mb-0">Aucun utilisateur ne s'est encore connecté sur ce terminal.</p>
      <?php else: ?>
        <table class="table table-sm table-hover mb-0">
          <thead class="thead-light">
            <tr><th>Utilisateur</th><th>Téléphone</th><th>Première connexion</th><th>Dernière connexion</th><th class="text-right">Connexions</th></tr>
          </thead>
          <tbody>
          <?php foreach ($connexions as $c): ?>
            <tr>
              <td><?= $h(trim($c->last_name . ' ' . $c->first_name)); ?></td>
              <td><?= $h($c->telephone); ?></td>
              <td><?= $h(date('d/m/Y H:i', strtotime($c->premiere))); ?></td>
              <td><?= $h(date('d/m/Y H:i', strtotime($c->derniere))); ?></td>
              <td class="text-right"><?= (int) $c->nb; ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>
  </div>
</div>
