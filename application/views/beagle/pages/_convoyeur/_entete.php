<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<?php
$ekey = isset($ekey) ? $ekey : '';
$titre = isset($titre) ? $titre : '';
$icone = isset($icone) ? $icone : 'fa-bus';
$actif = isset($actif) ? $actif : '';
$role_menu = isset($this->session->agent->userole) ? (string) $this->session->agent->userole : '';
$this->load->helper('convoyeur');
$menus = convoyeur_menus();
$visibles = $ekey !== '' ? convoyeur_menus_visibles($ekey, $role_menu) : array();
if ($ekey !== '' && !in_array('arrets', $visibles, true)
    && isset($this->session->agent->cpuser_id)
    && convoyeur_peut_cloturer($ekey, $this->session->agent->cpuser_id, $role_menu)) {
    $visibles[] = 'arrets';
}
$h = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
?>
<div class="row mb-3">
  <div class="col-12 d-flex flex-wrap align-items-center justify-content-between">
    <h3 class="mb-2"><i class="fas <?= $h($icone); ?> text-primary mr-2"></i><?= $h($titre); ?></h3>
    <div class="btn-group btn-group-sm mb-2" role="group">
      <?php foreach ($visibles as $menu): ?>
        <a href="<?= site_url(convoyeur_menu_url($ekey, $menu)); ?>" class="btn <?= $menu === $actif ? 'btn-primary' : 'btn-outline-primary'; ?>"><?= $h($menus[$menu]); ?></a>
      <?php endforeach; ?>
    </div>
  </div>
</div>
<?php foreach (array('success' => 'success', 'error' => 'danger') as $flash => $cls): ?>
  <?php $msg = $this->session->flashdata($flash); if ($msg): ?>
    <div class="alert alert-<?= $cls; ?> alert-dismissible fade show" role="alert">
      <?= $h($msg); ?>
      <button type="button" class="close" data-dismiss="alert">&times;</button>
    </div>
  <?php endif; ?>
<?php endforeach; ?>
<?php if (!empty($mdp_affiche)): ?>
  <div class="alert alert-warning">
    <i class="fas fa-key mr-1"></i>Mot de passe provisoire à transmettre au convoyeur :
    <strong style="font-size:1.3em;letter-spacing:2px;"><?= $h($mdp_affiche); ?></strong>
    <div class="small">Il ne sera plus affiché. Le convoyeur choisira son mot de passe personnel à la première connexion.</div>
  </div>
<?php endif; ?>
