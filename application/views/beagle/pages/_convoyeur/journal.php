<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<?php
$h = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
$actions = array(
    '' => 'Toutes les actions',
    'compte_cree' => 'Compte créé', 'compte_finalise' => 'Accès mobile configuré', 'mdp_reinitialise' => 'Mot de passe réinitialisé',
    'mdp_personnel_defini' => 'Mot de passe personnel choisi', 'connexion_echec' => 'Connexion échouée', 'compte_debloque' => 'Connexion débloquée',
    'compte_active' => 'Compte activé', 'compte_desactive' => 'Compte désactivé', 'affectation_modifiee' => 'Affectation modifiée',
    'terminal_demande' => 'Nouveau terminal', 'terminal_active' => 'Terminal activé', 'terminal_valide' => 'Terminal validé',
    'terminal_desactive' => 'Terminal désactivé', 'terminal_supprime' => 'Terminal supprimé', 'connexion_ok' => 'Connexion réussie',
    'depart_charge' => 'Départ chargé', 'reimpression' => 'Réimpression', 'arret_cree' => 'Arrêt de compte', 'arret_valide' => 'Remise validée',
    'manquant_encaisse' => 'Solde de manquant', 'arret_rejete' => 'Arrêt rejeté', 'ticket_annule' => 'Ticket annulé',
    'manquant_cloture' => 'Manquant clôturé', 'parametres_modifies' => 'Paramètres modifiés',
    'menus_modifies' => 'Menus convoyeur modifiés',
    'cloture_autorisation_ajoutee' => 'Autorisation de clôture ajoutée', 'cloture_autorisation_retiree' => 'Autorisation de clôture retirée',
);
?>
<div class="main-content container-fluid">
  <?php $this->load->view('beagle/pages/_convoyeur/_entete', array('titre' => 'Journal et alertes', 'actif' => 'journal', 'icone' => 'fa-history')); ?>

  <?php if ($alertes['retards'] || $alertes['trous']): ?>
    <div class="card card-border-color card-border-color-warning">
      <div class="card-header">Alertes</div>
      <div class="card-body p-0">
        <table class="table table-sm mb-0">
          <tbody>
          <?php foreach ($alertes['retards'] as $r): ?>
            <tr>
              <td><span class="badge badge-warning">Arrêt non fait</span></td>
              <td><?= $h($r->last_name . ' ' . $r->first_name); ?> (<?= $h($r->telephone); ?>)</td>
              <td>Départ <?= $h($r->code_progr); ?> chargé le <?= $h(date('d/m/Y H:i', strtotime($r->charge_le))); ?></td>
              <td><?= (int) $r->nb; ?> ticket(s) non arrêté(s)</td>
            </tr>
          <?php endforeach; ?>
          <?php foreach ($alertes['trous'] as $t): ?>
            <tr>
              <td><span class="badge badge-danger">Numérotation</span></td>
              <td>Terminal <?= $h($t->code_terminal); ?></td>
              <td>Journée <?= $h($t->jour); ?></td>
              <td><?= (int) $t->nb; ?> ticket(s) reçu(s) pour un numéro maximum de <?= (int) $t->maxi; ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>

  <form method="get" class="form-inline mb-3">
    <input type="date" name="du" value="<?= $h($du); ?>" class="form-control form-control-sm mr-1">
    <input type="date" name="au" value="<?= $h($au); ?>" class="form-control form-control-sm mr-1">
    <select name="action" class="form-control form-control-sm mr-1">
      <?php foreach ($actions as $k => $lib): ?>
        <option value="<?= $k; ?>" <?= $k === $action ? 'selected' : ''; ?>><?= $h($lib); ?></option>
      <?php endforeach; ?>
    </select>
    <select name="convoyeur" class="form-control form-control-sm mr-1">
      <option value="0">Tous les convoyeurs</option>
      <?php foreach ($comptes as $c): ?>
        <option value="<?= (int) $c->cpuser_id; ?>" <?= (int) $c->cpuser_id === (int) $convoyeur ? 'selected' : ''; ?>><?= $h($c->last_name . ' ' . $c->first_name); ?></option>
      <?php endforeach; ?>
    </select>
    <button class="btn btn-sm btn-primary" type="submit">Filtrer</button>
  </form>

  <div class="card">
    <div class="card-body p-0">
      <table class="table table-sm table-striped mb-0">
        <thead class="thead-light"><tr><th>Date</th><th>Action</th><th>Convoyeur</th><th>Objet</th><th class="text-right">Montant</th><th>Motif / détails</th><th>Auteur</th></tr></thead>
        <tbody>
        <?php if (!$lignes): ?>
          <tr><td colspan="7" class="text-center text-muted p-3">Aucune entrée sur la période.</td></tr>
        <?php endif; ?>
        <?php foreach ($lignes as $j): ?>
          <tr>
            <td class="text-nowrap"><?= $h(date('d/m/Y H:i', strtotime($j->cree_le))); ?></td>
            <td><?= $h(isset($actions[$j->action]) ? $actions[$j->action] : $j->action); ?></td>
            <td><?= $h(trim($j->cible_nom . ' ' . $j->cible_prenom)); ?></td>
            <td class="small"><?= $h($j->objet . ($j->objet_id !== null ? ' #' . $j->objet_id : '')); ?></td>
            <td class="text-right"><?= $j->montant !== null ? convoyeur_fcfa($j->montant) : ''; ?></td>
            <td class="small" style="max-width:320px;word-break:break-word;"><?= $h($j->motif ?: $j->details); ?></td>
            <td class="small"><?= $h(trim($j->auteur_nom . ' ' . $j->auteur_prenom)); ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
