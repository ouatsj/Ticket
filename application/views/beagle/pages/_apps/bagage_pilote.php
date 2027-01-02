<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<?php
$h = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
$lignes = isset($lignes) && is_array($lignes) ? $lignes : array();
$date = isset($date_pilote) ? (string) $date_pilote : '';
?>
<div class="main-content container-fluid">
  <div class="row mb-3">
    <div class="col-12 d-flex flex-wrap align-items-center justify-content-between">
      <h3 class="mb-2">Pilote bagage</h3>
      <a href="<?= site_url('bagage/application'); ?>" class="btn btn-secondary btn-sm mb-2">Application</a>
    </div>
  </div>
  <p>Reçus, bordereaux et arrêts du jour, lus dans les mêmes tables que le guichet. Un reçu fait sur le terminal doit apparaître ici et sur l'écran web de l'agent.</p>
  <form method="get" action="<?= site_url('bagage/pilote'); ?>" class="form-inline mb-3">
    <label class="mr-2" for="date-pilote">Date</label>
    <input class="form-control form-control-sm mr-2" type="date" id="date-pilote" name="date" value="<?= $h($date); ?>">
    <button class="btn btn-primary btn-sm" type="submit">Afficher</button>
  </form>
  <div class="card">
    <div class="table-responsive">
      <table class="table table-sm table-hover mb-0">
        <thead class="thead-light">
          <tr>
            <th>Agent</th>
            <th>Gare</th>
            <th>Reçus</th>
            <th>Montant reçus</th>
            <th>Bordereaux</th>
            <th>Lignes d'arrêt</th>
            <th>Montant arrêté</th>
            <th>En attente chef</th>
          </tr>
        </thead>
        <tbody>
        <?php if (!$lignes): ?>
          <tr><td colspan="8" class="text-muted">Aucun agent bagage.</td></tr>
        <?php endif; ?>
        <?php foreach ($lignes as $l): ?>
          <tr>
            <td><?= $h($l['agent']); ?><div class="small text-muted"><?= $h($l['username']); ?></div></td>
            <td><?= $h($l['gare']); ?></td>
            <td><?= (int) $l['recus']; ?></td>
            <td><?= number_format((float) $l['montant_recus'], 0, '', ' '); ?></td>
            <td><?= (int) $l['bordereaux']; ?></td>
            <td><?= (int) $l['arrets']; ?></td>
            <td><?= number_format((float) $l['montant_arrets'], 0, '', ' '); ?></td>
            <td><?= (int) $l['en_attente_chef']; ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
