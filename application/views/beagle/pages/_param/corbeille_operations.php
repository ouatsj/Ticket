<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<?php
$ekey = isset($ekey) ? $ekey : (isset($this->session->company->ekey) ? $this->session->company->ekey : '');
$items = isset($items) && is_array($items) ? $items : array();
$filtre_type = isset($filtre_type) ? (string) $filtre_type : '';
$totaux = isset($totaux) && is_array($totaux) ? $totaux : array('all' => 0, 'recette' => 0, 'depense' => 0, 'depot' => 0, 'versement' => 0);

$badges = array(
    'recette' => array('label' => 'Recette', 'cls' => 'badge-success'),
    'depense' => array('label' => 'Dépense', 'cls' => 'badge-danger'),
    'depot' => array('label' => 'Dépôt', 'cls' => 'badge-primary'),
    'versement' => array('label' => 'Versement', 'cls' => 'badge-warning'),
);

$sommeAffichee = 0.0;
foreach ($items as $it) {
    $sommeAffichee += (float) $it->montant;
}
?>
<div class="main-content container-fluid">
  <div class="row mb-3">
    <div class="col-12 d-flex flex-wrap align-items-center justify-content-between">
      <div>
        <h3 class="mb-1"><i class="fas fa-trash-restore text-danger mr-2"></i>Corbeille des opérations supprimées</h3>
        <p class="text-muted mb-0">
          Opérations supprimées par les agents autorisés (invisible pour eux). Vous pouvez <strong>valider la suppression totale</strong> (nettoyage définitif de la base) ou <strong>annuler</strong> pour remettre l’opération dans le compte de l’agent.
        </p>
      </div>
      <div class="mt-2 mt-md-0">
        <a href="<?= site_url('gares/' . $ekey); ?>" class="btn btn-secondary btn-sm">
          <i class="fas fa-arrow-left mr-1"></i>Retour
        </a>
        <?php if (!empty($items)): ?>
          <?= form_open('corbeille/' . $ekey . '/vider', array('style' => 'display:inline')); ?>
            <input type="hidden" name="type" value="<?= htmlspecialchars($filtre_type, ENT_QUOTES, 'UTF-8'); ?>">
            <button type="submit" class="btn btn-danger btn-sm ml-1"
                    onclick="return confirm('Valider définitivement toutes les suppressions affichées ? Elles seront nettoyées de la base sans possibilité de restauration.');">
              <i class="fas fa-check-double mr-1"></i>Tout valider (<?= count($items); ?>)
            </button>
          <?= form_close(); ?>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <?php if ($this->session->flashdata('success')): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
      <?= htmlspecialchars((string) $this->session->flashdata('success'), ENT_QUOTES, 'UTF-8'); ?>
      <button type="button" class="close" data-dismiss="alert">&times;</button>
    </div>
  <?php endif; ?>
  <?php if ($this->session->flashdata('error')): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
      <?= htmlspecialchars((string) $this->session->flashdata('error'), ENT_QUOTES, 'UTF-8'); ?>
      <button type="button" class="close" data-dismiss="alert">&times;</button>
    </div>
  <?php endif; ?>

  <div class="card card-border-color card-border-color-danger mb-3">
    <div class="card-body py-2 d-flex flex-wrap align-items-center justify-content-between">
      <div class="btn-group btn-group-sm" role="group">
        <a href="<?= site_url('corbeille/' . $ekey); ?>" class="btn <?= $filtre_type === '' ? 'btn-dark' : 'btn-outline-secondary'; ?>">
          Tous <span class="badge badge-light ml-1"><?= (int) $totaux['all']; ?></span>
        </a>
        <a href="<?= site_url('corbeille/' . $ekey . '?type=recette'); ?>" class="btn <?= $filtre_type === 'recette' ? 'btn-success' : 'btn-outline-success'; ?>">
          Recettes <span class="badge badge-light ml-1"><?= (int) $totaux['recette']; ?></span>
        </a>
        <a href="<?= site_url('corbeille/' . $ekey . '?type=depense'); ?>" class="btn <?= $filtre_type === 'depense' ? 'btn-danger' : 'btn-outline-danger'; ?>">
          Dépenses <span class="badge badge-light ml-1"><?= (int) $totaux['depense']; ?></span>
        </a>
        <a href="<?= site_url('corbeille/' . $ekey . '?type=depot'); ?>" class="btn <?= $filtre_type === 'depot' ? 'btn-primary' : 'btn-outline-primary'; ?>">
          Dépôts <span class="badge badge-light ml-1"><?= (int) $totaux['depot']; ?></span>
        </a>
        <a href="<?= site_url('corbeille/' . $ekey . '?type=versement'); ?>" class="btn <?= $filtre_type === 'versement' ? 'btn-warning' : 'btn-outline-warning'; ?>">
          Versements <span class="badge badge-light ml-1"><?= (int) $totaux['versement']; ?></span>
        </a>
      </div>
      <div class="font-weight-bold text-dark mt-2 mt-md-0">
        Total affiché : <?= number_format($sommeAffichee, 0, ',', ' '); ?> FCFA
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-body p-0">
      <?php if (empty($items)): ?>
        <div class="p-4 text-center text-muted">
          <i class="fas fa-check-circle fa-2x text-success mb-2"></i>
          <p class="mb-0">Aucune opération en attente dans la corbeille.</p>
        </div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-striped table-hover table-sm mb-0">
            <thead class="thead-light">
              <tr>
                <th>Supprimé le</th>
                <th>Agent</th>
                <th>Type</th>
                <th>Date op.</th>
                <th>Caisse / Compagnie</th>
                <th>Détails / Libellé</th>
                <th class="text-right">Montant</th>
                <th class="text-right" style="min-width: 220px;">Décision Admin</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($items as $it): ?>
                <?php
                  $t = (string) $it->type_op;
                  $b = isset($badges[$t]) ? $badges[$t] : array('label' => $t, 'cls' => 'badge-secondary');
                  $dtDel = !empty($it->deleted_at) ? date('d/m/Y H:i', strtotime($it->deleted_at)) : '—';
                  $dtOp = !empty($it->date_op) ? date('d/m/Y', strtotime($it->date_op)) : '—';
                  $caisseLabel = !empty($it->nom_caisse) ? $it->nom_caisse : ('Caisse #' . (int) $it->idcaisse);
                  $compLabel = !empty($it->nom_compagnie) ? $it->nom_compagnie : (!empty($it->compkey) ? ('#' . (int) $it->compkey) : '');
                ?>
                <tr>
                  <td class="text-nowrap"><?= htmlspecialchars($dtDel, ENT_QUOTES, 'UTF-8'); ?></td>
                  <td>
                    <strong><?= htmlspecialchars((string) $it->deleted_by_nom, ENT_QUOTES, 'UTF-8'); ?></strong>
                    <div class="small text-muted">Rôle #<?= (int) $it->deleted_by_roleattribut; ?></div>
                  </td>
                  <td>
                    <span class="badge <?= $b['cls']; ?>"><?= htmlspecialchars($b['label'], ENT_QUOTES, 'UTF-8'); ?></span>
                    <div class="small text-muted">#<?= (int) $it->id_origine; ?></div>
                  </td>
                  <td class="text-nowrap"><?= htmlspecialchars($dtOp, ENT_QUOTES, 'UTF-8'); ?></td>
                  <td>
                    <?= htmlspecialchars($caisseLabel, ENT_QUOTES, 'UTF-8'); ?>
                    <?php if ($compLabel !== ''): ?>
                      <div class="small text-muted"><?= htmlspecialchars($compLabel, ENT_QUOTES, 'UTF-8'); ?></div>
                    <?php endif; ?>
                  </td>
                  <td style="max-width: 300px; word-break: break-word;">
                    <?= htmlspecialchars((string) $it->libelle !== '' ? (string) $it->libelle : '—', ENT_QUOTES, 'UTF-8'); ?>
                  </td>
                  <td class="text-right text-nowrap font-weight-bold">
                    <?= number_format((float) $it->montant, 0, ',', ' '); ?> F
                  </td>
                  <td class="text-right text-nowrap">
                    <?= form_open('corbeille/' . $ekey . '/restaurer/' . (int) $it->id, array('style' => 'display:inline')); ?>
                      <input type="hidden" name="type" value="<?= htmlspecialchars($filtre_type, ENT_QUOTES, 'UTF-8'); ?>">
                      <button type="submit" class="btn btn-sm btn-outline-success"
                              title="Annuler la suppression et restaurer dans le compte"
                              onclick="return confirm('Annuler cette suppression et remettre l’opération dans le compte de l’agent ?');">
                        <i class="fas fa-undo mr-1"></i>Annuler
                      </button>
                    <?= form_close(); ?>

                    <?= form_open('corbeille/' . $ekey . '/valider/' . (int) $it->id, array('style' => 'display:inline')); ?>
                      <input type="hidden" name="type" value="<?= htmlspecialchars($filtre_type, ENT_QUOTES, 'UTF-8'); ?>">
                      <button type="submit" class="btn btn-sm btn-danger ml-1"
                              title="Valider la suppression définitive"
                              onclick="return confirm('Valider la suppression TOTALE ? L’opération sera définitivement nettoyée de la base de données.');">
                        <i class="fas fa-trash mr-1"></i>Valider
                      </button>
                    <?= form_close(); ?>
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
