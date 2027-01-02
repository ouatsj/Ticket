<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<?php
$this->load->helper('convoyeur');
$CI =& get_instance();
if (!isset($CI->m_convoyeur)) {
    $CI->load->model('Convoyeur_model', 'm_convoyeur');
}
$role_conv = isset($this->session->agent->userole) ? (string) $this->session->agent->userole : '';
$gare_conv = '';
if (isset($gare_convoyeur) && (string) $gare_convoyeur !== '') {
    $gare_conv = (string) $gare_convoyeur;
} elseif (isset($bus_stop->idengare) && (string) $bus_stop->idengare !== '') {
    $gare_conv = (string) $bus_stop->idengare;
} elseif (isset($gare_stop->idengare) && (string) $gare_stop->idengare !== '') {
    $gare_conv = (string) $gare_stop->idengare;
}
$ekey_conv = isset($this->session->company->ekey) ? $this->session->company->ekey : '';
if (!convoyeur_tables_pretes() || $ekey_conv === '' || !convoyeur_menu_visible($ekey_conv, $role_conv, 'arrets') || $gare_conv === '') {
    return;
}
$ekey_conv = $this->session->company->ekey;
$attente = $CI->m_convoyeur->arrets($ekey_conv, array('en_attente'), $gare_conv);
$manquants = $CI->m_convoyeur->arrets($ekey_conv, array('manquant'), $gare_conv);
$peut_valider = convoyeur_peut_valider($role_conv);
$ra_conv = isset($this->session->agent->roleattribut) ? (int) $this->session->agent->roleattribut : 0;
$mes_remises = ($peut_valider && $ra_conv > 0)
    ? $CI->m_convoyeur->remises_validateur($ekey_conv, $ra_conv)
    : array();
$h = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
?>
<div class="row">
  <div class="col-12">
    <div class="card">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="fas fa-shuttle-van text-primary mr-1"></i> Arrêt convoyeur</span>
        <a class="btn btn-sm btn-outline-primary" href="<?= site_url('convoyeurs/' . $ekey_conv . '/arrets'); ?>">Voir tous les arrêts</a>
      </div>
      <div class="card-body p-0">
        <?php if (!$attente && !$manquants): ?>
          <p class="p-3 mb-0 text-muted">Aucun arrêt convoyeur en attente pour cette gare.</p>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table table-sm table-hover mb-0">
              <thead class="thead-light">
                <tr>
                  <th>Arrêté le</th><th>Convoyeur</th><th>Départ</th>
                  <th class="text-right">Dû</th><th class="text-right">Reste</th><th>Statut</th><th></th>
                </tr>
              </thead>
              <tbody>
              <?php foreach (array_merge($attente, $manquants) as $a): ?>
                <tr>
                  <td class="text-nowrap"><?= $h(date('d/m/Y H:i', strtotime($a->arrete_le))); ?></td>
                  <td><?= $h(trim($a->last_name . ' ' . $a->first_name)); ?></td>
                  <td><?= $h($a->code_progr); ?><div class="small text-muted"><?= $h($a->nom_ligne); ?></div></td>
                  <td class="text-right font-weight-bold"><?= convoyeur_fcfa($a->montant_du); ?></td>
                  <td class="text-right"><?= convoyeur_fcfa($a->statut === 'manquant' ? $a->reste_du : $a->montant_du); ?></td>
                  <td><?= $h(convoyeur_statut_libelle($a->statut)); ?></td>
                  <td class="text-right">
                    <a class="btn btn-sm btn-primary" href="<?= site_url('convoyeurs/' . $ekey_conv . '/arret/' . (int) $a->id_arret); ?>">
                      <?= $peut_valider ? 'Valider' : 'Voir'; ?>
                    </a>
                  </td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php if (!$peut_valider): ?>
            <p class="px-3 py-2 mb-0 small text-muted">Le chef guichet, le caissier ou l'administrateur valide la remise. Le montant entre dans la recette de celui qui valide.</p>
          <?php else: ?>
            <p class="px-3 py-2 mb-0 small text-muted">La validation porte le montant remis dans votre recette.</p>
          <?php endif; ?>
        <?php endif; ?>
        <?php if ($mes_remises): ?>
          <div class="border-top">
            <p class="px-3 pt-2 mb-1 small font-weight-bold">Remises portées dans votre recette</p>
            <div class="table-responsive">
              <table class="table table-sm mb-0">
                <tbody>
                <?php foreach ($mes_remises as $rm): ?>
                  <tr>
                    <td class="text-nowrap small"><?= $h(date('d/m/Y H:i', strtotime($rm->remis_le))); ?></td>
                    <td class="small"><?= $h($rm->code_progr); ?><div class="text-muted"><?= $h($rm->garenom); ?></div></td>
                    <td class="text-right font-weight-bold"><?= convoyeur_fcfa($rm->montant); ?></td>
                    <td class="small text-muted"><?= $rm->id_recette ? 'Recette #' . (int) $rm->id_recette : ''; ?></td>
                    <td class="text-right"><a class="btn btn-sm btn-outline-secondary" href="<?= site_url('convoyeurs/' . $ekey_conv . '/arret/' . (int) $rm->id_arret); ?>">Voir</a></td>
                  </tr>
                <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>
