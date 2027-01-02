<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<?php $h = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }; ?>
<div class="main-content container-fluid">
  <?php $this->load->view('beagle/pages/_convoyeur/_entete', array('titre' => 'Accès mobile du convoyeur', 'actif' => 'index', 'icone' => 'fa-mobile-alt')); ?>
  <?php if (!empty($info)): ?>
    <div class="alert alert-info"><?= $h($info); ?></div>
  <?php endif; ?>
  <div class="row">
    <div class="col-md-6 col-lg-5">
      <div class="card card-border-color card-border-color-primary">
        <div class="card-header"><?= $h($compte->last_name . ' ' . $compte->first_name); ?> — <?= $h($compte->garenom); ?></div>
        <div class="card-body">
          <p class="text-muted small">Le convoyeur se connecte à l'application mobile avec ce numéro et le mot de passe provisoire, puis choisit son mot de passe personnel.</p>
          <?= form_open('convoyeurs/' . $ekey . '/finaliser/' . (int) $compte->cpuser_id); ?>
            <div class="form-group">
              <label>Téléphone</label>
              <input type="tel" name="telephone" class="form-control" required value="<?= $h($compte->telephone !== null ? $compte->telephone : $compte->phone); ?>">
            </div>
            <div class="form-group">
              <label>Mot de passe provisoire</label>
              <input type="text" name="mdp" class="form-control" minlength="6" autocomplete="off" placeholder="Laisser vide pour le générer">
            </div>
            <button type="submit" class="btn btn-primary"><i class="fas fa-check mr-1"></i>Enregistrer</button>
            <a href="<?= site_url('convoyeurs/' . $ekey); ?>" class="btn btn-secondary">Annuler</a>
          <?= form_close(); ?>
        </div>
      </div>
    </div>
  </div>
</div>
