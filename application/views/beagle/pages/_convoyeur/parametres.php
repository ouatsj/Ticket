<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<?php
$h = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
$deja = array();
foreach ($autorises as $a) {
    $deja[(int) $a->cpuser_id] = true;
}
?>
<div class="main-content container-fluid">
  <?php $this->load->view('beagle/pages/_convoyeur/_entete', array('titre' => 'Paramètres convoyeur', 'actif' => 'parametres', 'icone' => 'fa-sliders-h')); ?>
  <div class="row">
    <div class="col-lg-5">
      <div class="card">
        <div class="card-header">Plafonds hors ligne et alertes</div>
        <div class="card-body">
          <?= form_open('convoyeurs/' . $ekey . '/parametres'); ?>
            <div class="form-group">
              <label>Nombre maximum de tickets par départ chargé</label>
              <input type="number" min="1" max="2000" name="plafond_tickets" class="form-control" value="<?= (int) $params['plafond_tickets']; ?>">
            </div>
            <div class="form-group">
              <label>Durée de validité du chargement (heures)</label>
              <input type="number" min="1" max="96" name="plafond_heures" class="form-control" value="<?= (int) $params['plafond_heures']; ?>">
              <small class="text-muted">Passé ce délai, la vente hors ligne est bloquée sur le terminal.</small>
            </div>
            <div class="form-group">
              <label>Alerte si l'arrêt n'est pas fait après (heures)</label>
              <input type="number" min="1" max="240" name="alerte_arret_heures" class="form-control" value="<?= (int) $params['alerte_arret_heures']; ?>">
            </div>
            <button type="submit" class="btn btn-primary"><i class="fas fa-save mr-1"></i>Enregistrer</button>
          <?= form_close(); ?>
        </div>
      </div>
    </div>
    <div class="col-lg-7">
      <div class="card">
        <div class="card-header">Utilisateurs autorisés à clôturer un manquant</div>
        <div class="card-body">
          <p class="text-muted small">L'administrateur peut toujours clôturer. La clôture est définitive, exige un motif et reste visible dans les états.</p>
          <?php if ($autorises): ?>
            <table class="table table-sm">
              <tbody>
              <?php foreach ($autorises as $a): ?>
                <tr>
                  <td><?= $h($a->last_name . ' ' . $a->first_name); ?> <span class="text-muted small"><?= $h($a->username); ?></span></td>
                  <td class="text-right">
                    <?= form_open('convoyeurs/' . $ekey . '/autoriser', array('class' => 'd-inline')); ?>
                      <input type="hidden" name="cpuser_id" value="<?= (int) $a->cpuser_id; ?>">
                      <input type="hidden" name="oui" value="0">
                      <button class="btn btn-sm btn-outline-danger" type="submit">Retirer</button>
                    <?= form_close(); ?>
                  </td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          <?php endif; ?>
          <?= form_open('convoyeurs/' . $ekey . '/autoriser', array('class' => 'form-inline')); ?>
            <input type="hidden" name="oui" value="1">
            <select name="cpuser_id" class="form-control form-control-sm mr-2" style="min-width:260px;" required>
              <option value="">— Ajouter un utilisateur —</option>
              <?php foreach ($comptes_web as $c): if (isset($deja[(int) $c->cpuser_id])) { continue; } ?>
                <option value="<?= (int) $c->cpuser_id; ?>"><?= $h($c->last_name . ' ' . $c->first_name . ' (' . $c->username . ')'); ?></option>
              <?php endforeach; ?>
            </select>
            <button class="btn btn-sm btn-primary" type="submit">Autoriser</button>
          <?= form_close(); ?>
        </div>
      </div>
    </div>
  </div>
</div>
