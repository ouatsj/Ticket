<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<?php
$h = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
$etat = function ($t) {
    if ((int) $t->actif === 1) {
        return array('Validé', 'badge-success');
    }
    return array('En attente de validation', 'badge-warning');
};
?>
<div class="main-content container-fluid">
  <?php $this->load->view('beagle/pages/_convoyeur/_entete', array('titre' => 'Terminaux mobiles', 'actif' => 'terminaux', 'icone' => 'fa-mobile-alt')); ?>
  <p class="text-muted">À la fin de l'installation, le terminal apparaît ici en attente de validation. L'administrateur le valide. Ensuite seulement, un utilisateur peut se connecter. Le code du terminal entre dans la numérotation des tickets.</p>
  <div class="card">
    <div class="card-body p-0">
      <?php if (!$terminaux): ?>
        <p class="p-4 text-muted mb-0">Aucun terminal enregistré.</p>
      <?php else: ?>
        <div class="table-responsive">
        <table class="table table-sm table-hover mb-0">
          <thead class="thead-light">
            <tr>
              <th>Code</th><th>Appareil</th><th>Dernier utilisateur</th><th>Dernière synchro</th>
              <th class="text-right">Tickets</th><th>État</th><th style="width:420px;">Libellé</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($terminaux as $t): ?>
            <?php $e = $etat($t); ?>
            <tr class="<?= (int) $t->actif === 1 ? '' : 'table-warning'; ?>">
              <td><strong><?= $h($t->code_terminal); ?></strong></td>
              <td class="small text-muted" style="max-width:200px;word-break:break-all;"><?= $h($t->device_id); ?></td>
              <td><?= $h(trim($t->last_name . ' ' . $t->first_name)); ?></td>
              <td><?= $t->derniere_synchro ? $h(date('d/m/Y H:i', strtotime($t->derniere_synchro))) : '—'; ?></td>
              <td class="text-right"><?= (int) $t->nb_tickets; ?></td>
              <td class="text-nowrap">
                <span class="badge <?= $e[1]; ?>"><?= $h($e[0]); ?></span>
                <a class="btn btn-sm btn-outline-secondary ml-1" href="<?= site_url('convoyeurs/' . $ekey . '/terminal/' . (int) $t->id_terminal); ?>">Détail</a>
              </td>
              <td>
                <?= form_open('convoyeurs/' . $ekey . '/terminal/' . (int) $t->id_terminal, array('class' => 'form-inline')); ?>
                  <input type="text" name="libelle" class="form-control form-control-sm mr-1" style="width:150px;" maxlength="100"
                         value="<?= $h($t->libelle); ?>" placeholder="Ex. Sunmi bus 12">
                  <?php if ((int) $t->actif === 1): ?>
                    <input type="hidden" name="actif" value="1">
                    <button class="btn btn-sm btn-outline-primary mr-1" type="submit">Renommer</button>
                    <button class="btn btn-sm btn-outline-danger mr-1" type="submit" name="actif" value="0"
                            onclick="return confirm('Désactiver ce terminal ? Les sessions ouvertes seront coupées.');">Désactiver</button>
                  <?php else: ?>
                    <button class="btn btn-sm btn-success mr-1" type="submit" name="actif" value="1">Valider</button>
                  <?php endif; ?>
                <?= form_close(); ?>
                <?= form_open('convoyeurs/' . $ekey . '/terminal_supprimer/' . (int) $t->id_terminal, array('class' => 'form-inline d-inline')); ?>
                  <button class="btn btn-sm btn-danger" type="submit"
                          onclick="return confirm('Supprimer ce terminal ? À utiliser s\'il n\'est plus utilisé ou s\'il est en panne.');">Supprimer</button>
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
