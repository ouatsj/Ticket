<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<?php
$h = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
$ekey_form = isset($ekey_form) ? $ekey_form : $this->session->company->ekey;
$lignes_convoyeur = isset($lignes_convoyeur) ? $lignes_convoyeur : array();
$retour_form = isset($retour_form) ? $retour_form : 'utilisateurs';
$modal_id = isset($modal_id) ? $modal_id : 'modal-creer-convoyeur';
?>
<div class="modal-container colored-header colored-header-success custom-width modal-effect-7"
     id="<?= $h($modal_id); ?>" style="perspective: none;">
  <div class="modal-content">
    <div class="modal-header modal-header-colored">
      <h3 class="modal-title">NOUVEAU CONVOYEUR</h3>
      <button class="close modal-close" type="button" data-dismiss="modal" aria-hidden="true">
        <span class="mdi mdi-close text-white"></span>
      </button>
    </div>
    <?= form_open('convoyeurs/' . $ekey_form . '/creer', array('class' => 'modal-body form')); ?>
      <input type="hidden" name="retour" value="<?= $h($retour_form); ?>">
      <p class="small text-muted">Le convoyeur se connecte sur l'application mobile avec son téléphone. Il ne pourra charger que les départs des lignes cochées.</p>
      <div class="form-group row">
        <label class="col-12 col-sm-4 col-form-label text-left text-sm-right">Nom</label>
        <div class="col-12 col-sm-8">
          <input type="text" name="nom" class="form-control form-control-sm" required maxlength="60" autocomplete="off">
        </div>
      </div>
      <div class="form-group row">
        <label class="col-12 col-sm-4 col-form-label text-left text-sm-right">Prénom(s)</label>
        <div class="col-12 col-sm-8">
          <input type="text" name="prenom" class="form-control form-control-sm" required maxlength="60" autocomplete="off">
        </div>
      </div>
      <div class="form-group row">
        <label class="col-12 col-sm-4 col-form-label text-left text-sm-right">Téléphone de connexion</label>
        <div class="col-12 col-sm-8">
          <input type="tel" name="telephone" class="form-control form-control-sm" required placeholder="70 00 00 00" autocomplete="off">
        </div>
      </div>
      <div class="form-group row">
        <label class="col-12 col-sm-4 col-form-label text-left text-sm-right">Numéro WhatsApp</label>
        <div class="col-12 col-sm-8">
          <input type="tel" name="whatsapp" class="form-control form-control-sm" required placeholder="70 00 00 00" autocomplete="off">
        </div>
      </div>
      <div class="form-group row">
        <label class="col-12 col-sm-4 col-form-label text-left text-sm-right">Mot de passe provisoire</label>
        <div class="col-12 col-sm-8">
          <input type="text" name="mdp" class="form-control form-control-sm" minlength="6" autocomplete="off"
                 placeholder="Laisser vide pour le générer">
        </div>
      </div>
      <div class="form-group row">
        <label class="col-12 col-sm-4 col-form-label text-left text-sm-right">Lignes affectées</label>
        <div class="col-12 col-sm-8">
          <?php if (!$lignes_convoyeur): ?>
            <p class="text-danger small mb-0">Aucune ligne active. Créez d'abord les lignes de l'entreprise.</p>
          <?php else: ?>
            <div class="border rounded p-2" style="max-height:220px;overflow:auto;">
              <?php foreach ($lignes_convoyeur as $l): ?>
                <div class="custom-control custom-checkbox">
                  <input class="custom-control-input" type="checkbox" name="lignes[]"
                         id="cv-ligne-<?= $h($l->ident_ligne); ?>"
                         value="<?= $h($l->ident_ligne); ?>">
                  <label class="custom-control-label" for="cv-ligne-<?= $h($l->ident_ligne); ?>">
                    <?= $h($l->nom_ligne); ?>
                    <span class="text-muted small"><?= $h($l->gare_depart); ?> → <?= $h($l->gare_arrivee); ?></span>
                  </label>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
      <div class="modal-footer">
        <button class="btn btn-secondary modal-close" type="button" data-dismiss="modal">
          <i class="icon icon-left mdi mdi-undo"></i>&nbsp;ANNULER&nbsp;
        </button>
        <button class="btn btn-success" type="submit" <?= $lignes_convoyeur ? '' : 'disabled'; ?>>
          <i class="icon icon-left mdi mdi-check-all"></i>&nbsp;CRÉER&nbsp;
        </button>
      </div>
    <?= form_close(); ?>
  </div>
</div>
