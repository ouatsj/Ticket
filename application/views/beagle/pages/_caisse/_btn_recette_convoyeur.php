<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<?php
$this->load->helper('convoyeur');
$gare_conv = isset($gare_convoyeur) ? $gare_convoyeur : (isset($bus_stop->idengare) ? $bus_stop->idengare : null);
$role_conv = isset($this->session->agent->userole) ? (string) $this->session->agent->userole : '';
$ekey_btn = isset($this->session->company->ekey) ? $this->session->company->ekey : '';
if (!convoyeur_tables_pretes() || $ekey_btn === '' || !convoyeur_menu_visible($ekey_btn, $role_conv, 'arrets')) {
    return;
}
$nb_conv = convoyeur_nb_arrets_gare($this->session->company->ekey, $gare_conv);
if ($nb_conv === null) {
    return;
}
?>
<a href="<?= site_url('convoyeurs/' . $this->session->company->ekey . '/arrets'); ?>" class="btn btn-secondary btn-space">
    <i class="fas fa-shuttle-van text-primary"></i>&nbsp;ARRÊT CONVOYEUR<?php if ($nb_conv > 0): ?>&nbsp;<span class="badge badge-danger"><?= (int) $nb_conv; ?></span><?php endif; ?>&nbsp;
</a>
