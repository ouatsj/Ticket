<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<?php
$h = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
$menus_reglables = isset($menus_reglables) && is_array($menus_reglables) ? $menus_reglables : array();
$profils_menus = isset($profils_menus) && is_array($profils_menus) ? $profils_menus : array();
$matrice_menus = isset($matrice_menus) && is_array($matrice_menus) ? $matrice_menus : array();
?>
<div class="main-content container-fluid">
  <?php $this->load->view('beagle/pages/_convoyeur/_entete', array('titre' => 'Permissions convoyeur', 'actif' => 'permissions', 'icone' => 'fa-user-shield')); ?>
  <div class="card">
    <div class="card-header">Menus visibles par profil</div>
    <div class="card-body">
      <p class="text-muted small mb-3">L'administrateur voit toujours tous les menus. Cochez les menus que chaque profil peut ouvrir.</p>
      <?= form_open('convoyeurs/' . $ekey . '/permissions'); ?>
        <div class="table-responsive">
          <table class="table table-sm mb-3">
            <thead class="thead-light">
              <tr>
                <th>Profil</th>
                <?php foreach ($menus_reglables as $cle => $libelle): ?>
                  <th class="text-center"><?= $h($libelle); ?></th>
                <?php endforeach; ?>
              </tr>
            </thead>
            <tbody>
              <tr>
                <td>Administrateur</td>
                <?php foreach ($menus_reglables as $cle => $libelle): ?>
                  <td class="text-center"><input type="checkbox" checked disabled aria-label="Administrateur, <?= $h($libelle); ?>"></td>
                <?php endforeach; ?>
              </tr>
              <?php foreach ($profils_menus as $role => $libelle): ?>
                <tr>
                  <td><?= $h($libelle); ?></td>
                  <?php foreach ($menus_reglables as $cle => $libelle_menu): ?>
                    <?php $coche = !empty($matrice_menus[$role][$cle]); ?>
                    <td class="text-center">
                      <input type="checkbox" name="menus[<?= $h($role); ?>][<?= $h($cle); ?>]" value="1" <?= $coche ? 'checked' : ''; ?> aria-label="<?= $h($libelle . ', ' . $libelle_menu); ?>">
                    </td>
                  <?php endforeach; ?>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-save mr-1"></i>Enregistrer les permissions</button>
      <?= form_close(); ?>
    </div>
  </div>
</div>
