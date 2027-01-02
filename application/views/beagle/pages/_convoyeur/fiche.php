<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<?php
$h = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
$id = (int) $compte->cpuser_id;
$base = 'convoyeurs/' . $ekey;
$bloque = $compte->bloque_jusqua !== null && strtotime($compte->bloque_jusqua) > time();
$validations = array('' => 'Non affectée', 'depart' => 'Gare de départ', 'arrivee' => 'Gare d\'arrivée', 'les_deux' => 'Les deux gares');
?>
<div class="main-content container-fluid">
  <?php $this->load->view('beagle/pages/_convoyeur/_entete', array(
      'titre' => $compte->last_name . ' ' . $compte->first_name, 'actif' => 'index', 'icone' => 'fa-user-tie')); ?>

  <div class="row">
    <div class="col-lg-4">
      <div class="card">
        <div class="card-header">Compte</div>
        <div class="card-body">
          <dl class="mb-3">
            <dt>Téléphone de connexion</dt><dd><?= $h($compte->telephone); ?></dd>
            <dt>WhatsApp</dt><dd><?= $h($compte->phone2); ?></dd>
            <dt>Gare de rattachement</dt><dd><?= $h($compte->garenom); ?></dd>
            <dt>Dernière connexion</dt><dd><?= $compte->derniere_connexion ? $h(date('d/m/Y H:i', strtotime($compte->derniere_connexion))) : '—'; ?></dd>
            <dt>État</dt>
            <dd>
              <?php if ((int) $compte->activer !== 0): ?><span class="badge badge-secondary">Désactivé</span>
              <?php elseif ($bloque): ?><span class="badge badge-danger">Bloqué jusqu'à <?= $h(date('H:i', strtotime($compte->bloque_jusqua))); ?></span>
              <?php elseif ((int) $compte->mdp_a_changer === 1): ?><span class="badge badge-info">Mot de passe personnel à choisir</span>
              <?php else: ?><span class="badge badge-success">Actif</span><?php endif; ?>
            </dd>
          </dl>
          <?php if ($statut['bloque']): ?>
            <div class="alert alert-danger small py-2"><?= $h($statut['motif']); ?></div>
          <?php endif; ?>

          <?= form_open($base . '/reinitialiser/' . $id, array('class' => 'mb-2')); ?>
            <div class="input-group input-group-sm">
              <input type="text" name="mdp" class="form-control" minlength="6" autocomplete="off" placeholder="Nouveau provisoire (vide = généré)">
              <div class="input-group-append">
                <button class="btn btn-warning" type="submit" onclick="return confirm('Réinitialiser le mot de passe ? Le convoyeur sera déconnecté.');">Réinitialiser</button>
              </div>
            </div>
          <?= form_close(); ?>

          <?php if ($bloque || (int) $compte->echecs > 0): ?>
            <?= form_open($base . '/debloquer/' . $id, array('class' => 'd-inline')); ?>
              <button class="btn btn-sm btn-outline-danger" type="submit">Débloquer la connexion</button>
            <?= form_close(); ?>
          <?php endif; ?>

          <?= form_open($base . '/activer/' . $id, array('class' => 'd-inline')); ?>
            <?php if ((int) $compte->activer !== 0): ?>
              <input type="hidden" name="actif" value="1">
              <button class="btn btn-sm btn-success" type="submit">Activer le compte</button>
            <?php else: ?>
              <input type="hidden" name="actif" value="0">
              <button class="btn btn-sm btn-outline-secondary" type="submit" onclick="return confirm('Désactiver ce convoyeur ?');">Désactiver</button>
            <?php endif; ?>
          <?= form_close(); ?>
          <a class="btn btn-sm btn-link" href="<?= site_url($base . '/finaliser/' . $id); ?>">Changer le téléphone</a>
        </div>
      </div>
    </div>

    <div class="col-lg-8">
      <div class="card">
        <div class="card-header">Lignes desservies et gare de validation de l'arrêt</div>
        <div class="card-body p-0">
          <?= form_open($base . '/lignes/' . $id); ?>
            <div class="table-responsive" style="max-height:420px;overflow:auto;">
              <table class="table table-sm mb-0">
                <thead class="thead-light"><tr><th>Ligne</th><th>Départ</th><th>Arrivée</th><th style="width:190px;">Arrêt validé à</th></tr></thead>
                <tbody>
                <?php foreach ($lignes as $l): $v = isset($affectees[(string) $l->ident_ligne]) ? $affectees[(string) $l->ident_ligne] : ''; ?>
                  <tr class="<?= $v !== '' ? 'table-success' : ''; ?>">
                    <td><?= $h($l->nom_ligne); ?></td>
                    <td><?= $h($l->gare_depart); ?></td>
                    <td><?= $h($l->gare_arrivee); ?></td>
                    <td>
                      <select name="validation[<?= $h($l->ident_ligne); ?>]" class="form-control form-control-sm">
                        <?php foreach ($validations as $k => $lib): ?>
                          <option value="<?= $k; ?>" <?= $k === $v ? 'selected' : ''; ?>><?= $h($lib); ?></option>
                        <?php endforeach; ?>
                      </select>
                    </td>
                  </tr>
                <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <div class="p-2 text-right border-top">
              <button class="btn btn-primary btn-sm" type="submit"><i class="fas fa-save mr-1"></i>Enregistrer l'affectation</button>
            </div>
          <?= form_close(); ?>
        </div>
      </div>

      <div class="card">
        <div class="card-header">Arrêts de compte</div>
        <div class="card-body p-0">
          <?php if (!$arrets): ?>
            <p class="p-3 text-muted mb-0">Aucun arrêt.</p>
          <?php else: ?>
            <table class="table table-sm mb-0">
              <thead class="thead-light"><tr><th>Arrêté le</th><th>Départ</th><th class="text-right">Dû</th><th class="text-right">Remis</th><th class="text-right">Reste</th><th>Statut</th></tr></thead>
              <tbody>
              <?php foreach (array_slice($arrets, 0, 30) as $a): ?>
                <tr>
                  <td><a href="<?= site_url($base . '/arret/' . (int) $a->id_arret); ?>"><?= $h(date('d/m/Y H:i', strtotime($a->arrete_le))); ?></a></td>
                  <td><?= $h($a->code_progr); ?></td>
                  <td class="text-right"><?= convoyeur_fcfa($a->montant_du); ?></td>
                  <td class="text-right"><?= convoyeur_fcfa($a->montant_remis); ?></td>
                  <td class="text-right"><?= convoyeur_fcfa($a->reste_du); ?></td>
                  <td><?= $h(convoyeur_statut_libelle($a->statut)); ?></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</div>
