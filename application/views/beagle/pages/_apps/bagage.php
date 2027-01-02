<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<?php
$h = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
$apk = isset($apk) && is_array($apk) ? $apk : array();
$taille = (int) (isset($apk['taille']) ? $apk['taille'] : 0);
$tailleAff = $taille <= 0 ? '—' : ($taille >= 1048576
    ? number_format($taille / 1048576, 1, ',', ' ') . ' Mo'
    : number_format($taille / 1024, 0, ',', ' ') . ' Ko');
?>
<div class="main-content container-fluid">
  <div class="row mb-3">
    <div class="col-12 d-flex flex-wrap align-items-center justify-content-between">
      <h3 class="mb-2"><i class="fas fa-suitcase text-success mr-2"></i>Rakieta Bagage</h3>
      <div>
        <a href="<?= site_url('bagage/pilote'); ?>" class="btn btn-secondary btn-sm mb-2">Pilote</a>
        <a href="<?= site_url('home/applications'); ?>" class="btn btn-secondary btn-sm mb-2">Applications Android</a>
      </div>
    </div>
  </div>
  <div class="card">
    <div class="card-body">
      <p>Application de l'agent bagage, rôle 12. À installer sur le terminal de gare, en parallèle du guichet web. Le téléchargement principal est l'onglet Agent bagage de la page Applications Android. Une fois ouverte, l'application détecte toute seule une version plus récente et propose de l'installer.</p>
      <dl class="row mb-3">
        <dt class="col-sm-3">Version</dt>
        <dd class="col-sm-9"><?= !empty($apk['version']) ? $h($apk['version']) : '—'; ?></dd>
        <dt class="col-sm-3">Taille</dt>
        <dd class="col-sm-9"><?= $h($tailleAff); ?></dd>
        <dt class="col-sm-3">Publiée le</dt>
        <dd class="col-sm-9"><?= !empty($apk['publie']) ? $h($apk['publie']) : '—'; ?></dd>
        <dt class="col-sm-3">SHA-256</dt>
        <dd class="col-sm-9"><code><?= !empty($apk['sha256']) ? $h($apk['sha256']) : '—'; ?></code></dd>
      </dl>
      <?php if (!empty($apk['notes'])): ?>
        <div class="alert alert-info"><?= $h($apk['notes']); ?></div>
      <?php endif; ?>
      <?php if (!empty($apk['disponible'])): ?>
        <a class="btn btn-success" href="<?= site_url('bagage/application/telecharger'); ?>">Télécharger l'APK</a>
      <?php else: ?>
        <div class="alert alert-warning mb-0">L'APK n'est pas encore publié sur ce serveur.</div>
      <?php endif; ?>
    </div>
  </div>
</div>
