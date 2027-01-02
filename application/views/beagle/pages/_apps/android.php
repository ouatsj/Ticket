<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<?php
$h = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
$apps = isset($applications) && is_array($applications) ? $applications : array();
$premier = '';
foreach ($apps as $id => $app) {
    $premier = $id;
    break;
}
$taille = function ($octets) {
    $octets = (int) $octets;
    if ($octets <= 0) {
        return '—';
    }
    if ($octets >= 1048576) {
        return number_format($octets / 1048576, 1, ',', ' ') . ' Mo';
    }
    return number_format($octets / 1024, 0, ',', ' ') . ' Ko';
};
$date_pub = function ($iso, $mtime) {
    if ($iso !== '') {
        $t = strtotime($iso);
        if ($t) {
            return date('d/m/Y H:i', $t);
        }
    }
    return $mtime ? date('d/m/Y H:i', (int) $mtime) : '—';
};
?>
<div class="main-content container-fluid">
  <div class="row mb-3">
    <div class="col-12 d-flex flex-wrap align-items-center justify-content-between">
      <h3 class="mb-2"><i class="fas fa-mobile-alt text-success mr-2"></i>Applications Android</h3>
      <a href="<?= site_url('home/main'); ?>" class="btn btn-secondary btn-sm mb-2">
        <i class="fas fa-arrow-left mr-1"></i>Retour à l'accueil
      </a>
    </div>
  </div>

  <?php if (!$apps): ?>
    <div class="alert alert-warning">Aucune application Android n'est configurée.</div>
  <?php else: ?>
    <div class="card">
      <div class="card-header p-0 border-bottom-0">
        <ul class="nav nav-tabs" role="tablist">
          <?php foreach ($apps as $id => $app): ?>
            <li class="nav-item">
              <a class="nav-link<?= $id === $premier ? ' active' : ''; ?>"
                 data-toggle="tab"
                 href="#app-<?= $h($id); ?>"
                 role="tab"
                 aria-selected="<?= $id === $premier ? 'true' : 'false'; ?>">
                <i class="fas <?= $h($app['icone']); ?> mr-1"></i><?= $h($app['nom']); ?>
              </a>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
      <div class="card-body">
        <div class="tab-content">
          <?php foreach ($apps as $id => $app): ?>
            <div class="tab-pane fade<?= $id === $premier ? ' show active' : ''; ?>" id="app-<?= $h($id); ?>" role="tabpanel">
              <h4 class="mb-1"><?= $h($app['nom']); ?></h4>
              <p class="text-muted"><?= $h($app['sous_titre']); ?></p>
              <p><?= $h($app['description']); ?></p>

              <dl class="row mb-3">
                <dt class="col-sm-3">Version</dt>
                <dd class="col-sm-9"><?= $app['version'] !== '' ? $h($app['version']) : '—'; ?></dd>
                <dt class="col-sm-3">Taille</dt>
                <dd class="col-sm-9"><?= $h($taille($app['taille'])); ?></dd>
                <dt class="col-sm-3">Publiée le</dt>
                <dd class="col-sm-9"><?= $h($date_pub($app['publie'], $app['modifie'])); ?></dd>
                <dt class="col-sm-3">Fichier</dt>
                <dd class="col-sm-9"><code><?= $h($app['fichier']); ?></code></dd>
              </dl>

              <?php if ($app['notes'] !== ''): ?>
                <div class="alert alert-info"><?= $h($app['notes']); ?></div>
              <?php endif; ?>

              <?php if (!empty($app['disponible'])): ?>
                <a class="btn btn-success"
                   href="<?= site_url('home/download_apk/' . rawurlencode($id)); ?>">
                  <i class="fas fa-download mr-1"></i>Télécharger l'APK
                </a>
              <?php else: ?>
                <div class="alert alert-warning mb-0">Le fichier APK n'est pas encore publié sur ce serveur.</div>
              <?php endif; ?>

              <ol class="mt-4 mb-0 pl-3 text-muted small">
                <li>Téléchargez le fichier sur le téléphone ou le terminal Android.</li>
                <li>Autorisez l'installation d'applications hors Play Store si Android le demande.</li>
                <li>Ouvrez le fichier téléchargé et validez l'installation.</li>
              </ol>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  <?php endif; ?>
</div>
