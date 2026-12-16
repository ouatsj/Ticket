<?php defined('BASEPATH') OR exit('No direct script access allowed');

$__role = isset($this->session->agent->userole) ? (string) $this->session->agent->userole : '';
$__peut_repositionner = in_array($__role, array('1', '2', '4', '5', '6', '8', '15', '18'), true);

if (!isset($historiquesrepro_direct) || !is_array($historiquesrepro_direct)) {
    $historiquesrepro_direct = array();
}
if (!isset($historiquesrepro_multi) || !is_array($historiquesrepro_multi)) {
    $historiquesrepro_multi = array();
}
if (empty($historiquesrepro_direct) && empty($historiquesrepro_multi) && !empty($historiquesrepro)) {
    foreach ($historiquesrepro as $__row) {
        if (!empty($__row->est_multi_reprog)) {
            $historiquesrepro_multi[] = $__row;
        } else {
            $historiquesrepro_direct[] = $__row;
        }
    }
}
$__n_direct = count($historiquesrepro_direct);
$__n_multi = count($historiquesrepro_multi);
$__ticket_url = site_url(
    "confirmation/listeventegratuit/{$this->session->company->ekey}/{$conex->roleattribut}/{$bus_stop->idengare}/{$bus_stop->idsousgare}"
);
?>
<div class="row">
    <p class="mt-0 mb-2 ml-4">
        <a href="<?= site_url("historique_passagers/{$this->session->company->ekey}/{$conex->roleattribut}/{$bus_stop->idengare}/{$bus_stop->idsousgare}"); ?>" class="btn btn-space btn-secondary">
            <i class="fas fa-arrow-circle-left text-info"></i>&nbsp;RETOUR&nbsp;
        </a>
        <a href="<?= htmlspecialchars($__ticket_url, ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-space btn-primary">
            <i class="fas fa-print text-white"></i>&nbsp;TICKET (file réimpression)&nbsp;
        </a>
    </p>
</div>
<?php if ($this->session->flashdata('sale_error')): ?>
    <div class="row">
        <div class="col-12 px-4">
            <div class="alert alert-danger"><?= htmlspecialchars($this->session->flashdata('sale_error')); ?></div>
        </div>
    </div>
<?php endif; ?>
<?php if ($this->session->flashdata('sale_success')): ?>
    <div class="row">
        <div class="col-12 px-4">
            <div class="alert alert-success"><?= htmlspecialchars($this->session->flashdata('sale_success')); ?></div>
        </div>
    </div>
<?php endif; ?>
<div class="row">
    <div class="col-12">
        <div class="card card-table">
            <div class="card-header">
                <div class="title">
                    État reprogrammation
                    <?php if (!empty($bus_stop->nomsousgare)): ?>
                        — <?= htmlspecialchars((string) $bus_stop->nomsousgare); ?>
                        <span class="text-muted font-weight-normal">(sous-gare de facturation)</span>
                    <?php endif; ?>
                    <?php if (!empty($tri_debut) && !empty($tri_fin)): ?>
                        <span class="text-muted font-weight-normal">
                            · du <?= htmlspecialchars((string) $tri_debut); ?>
                            au <?= htmlspecialchars((string) $tri_fin); ?>
                        </span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="card-body">
                <p class="small text-muted mb-2">
                    <strong>Repositionner</strong> envoie le report dans la file <em>TICKET</em> du guichet
                    pour <strong>une seule</strong> réimpression (vues EPSON guichet).
                </p>
                <div class="row align-items-end mb-3">
                    <div class="col-md-8 col-sm-9">
                        <label for="filtre-tri-reprog">Recherche instantanée</label>
                        <input type="search"
                               id="filtre-tri-reprog"
                               class="form-control form-control-sm"
                               placeholder="Nom, téléphone, code ticket, siège, report, groupe TR…"
                               autocomplete="off"
                               autofocus>
                    </div>
                    <div class="col-md-4 col-sm-3 mt-2 mt-md-0">
                        <span class="text-muted small d-block" id="filtre-tri-reprog-count"></span>
                    </div>
                </div>
                <style>
                    #triRepTabs.nav-tabs { border-bottom: 2px solid #dee2e6; }
                    #triRepTabs .nav-link {
                        color: #5a5c69; background: #f1f3f5; border: 1px solid #dee2e6;
                        border-bottom: none; margin-right: 4px; border-radius: 4px 4px 0 0;
                        font-weight: 600; padding: 0.55rem 1rem;
                    }
                    #triRepTabs .nav-link:hover { background: #e9ecef; color: #343a40; }
                    #triRepTabs .nav-link.active {
                        background: #4285f4; border-color: #4285f4; color: #fff !important;
                    }
                    #triRepTabs .nav-link.active .badge {
                        background: #fff !important; color: #4285f4 !important;
                    }
                    #triRepTabs .nav-link .badge { margin-left: 0.35rem; }
                </style>
                <ul class="nav nav-tabs nav-tabs-classic mb-3" id="triRepTabs" role="tablist">
                    <li class="nav-item">
                        <a class="nav-link active" id="tab-rep-direct" data-toggle="tab" href="#pane-rep-direct" role="tab">
                            Direct
                            <span class="badge badge-primary"><?= (int) $__n_direct; ?></span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" id="tab-rep-multi" data-toggle="tab" href="#pane-rep-multi" role="tab">
                            Multi-jambes
                            <span class="badge badge-info"><?= (int) $__n_multi; ?></span>
                        </a>
                    </li>
                </ul>
                <div class="tab-content">
                    <div class="tab-pane fade show active" id="pane-rep-direct" role="tabpanel">
                        <p class="small text-muted mb-2">Reports à une jambe — réimpression via TICKET (EPSON guichet).</p>
                        <div class="table-responsive noSwipe">
                        <table class="table table-striped table-borderless" id="table-rep-direct">
                            <thead>
                            <tr>
                                <th>N° siège</th>
                                <th>Code</th>
                                <th>Client / Contact</th>
                                <th>N° cni ou passport / Date / Lieu</th>
                                <th>Départ / Heure / Axe</th>
                                <th>Prix</th>
                                <th>Action</th>
                            </tr>
                            </thead>
                            <tbody class="no-border-x">
                            <?php
                                $historiquesrepro = $historiquesrepro_direct;
                                $__rep_print_mode = 'direct';
                                include APPPATH . 'views/beagle/pages/_historique/_tri_reppassager_rows.php';
                            ?>
                            </tbody>
                        </table>
                        </div>
                        <p class="text-muted filtre-tri-vide d-none mb-0">Aucun report direct pour cette recherche.</p>
                        <?php if ($__n_direct === 0): ?>
                            <p class="text-muted mb-0" id="rep-direct-empty">Aucun report direct sur cette période.</p>
                        <?php endif; ?>
                    </div>
                    <div class="tab-pane fade" id="pane-rep-multi" role="tabpanel">
                        <p class="small text-muted mb-2">
                            Reports multi-correspondances — Repositionner remet toutes les jambes du voyage en file TICKET (1 fois).
                        </p>
                        <div class="table-responsive noSwipe">
                        <table class="table table-striped table-borderless" id="table-rep-multi">
                            <thead>
                            <tr>
                                <th>Groupe</th>
                                <th>N° siège</th>
                                <th>Code</th>
                                <th>Client / Contact</th>
                                <th>N° cni ou passport / Date / Lieu</th>
                                <th>Départ / Heure / Axe</th>
                                <th>Prix</th>
                                <th>Action</th>
                            </tr>
                            </thead>
                            <tbody class="no-border-x">
                            <?php
                                $historiquesrepro = $historiquesrepro_multi;
                                $__rep_print_mode = 'multi';
                                include APPPATH . 'views/beagle/pages/_historique/_tri_reppassager_rows.php';
                            ?>
                            </tbody>
                        </table>
                        </div>
                        <p class="text-muted filtre-tri-vide d-none mb-0">Aucun report multi-jambes pour cette recherche.</p>
                        <?php if ($__n_multi === 0): ?>
                            <p class="text-muted mb-0" id="rep-multi-empty">Aucun report multi-jambes sur cette période.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<script>
(function () {
    var input = document.getElementById('filtre-tri-reprog');
    var countEl = document.getElementById('filtre-tri-reprog-count');
    if (!input) { return; }

    var cache = null;
    var timer = null;

    function buildCache() {
        cache = [];
        var panes = document.querySelectorAll('#pane-rep-direct, #pane-rep-multi');
        for (var p = 0; p < panes.length; p++) {
            var rows = panes[p].querySelectorAll('tbody tr[data-search]');
            for (var i = 0; i < rows.length; i++) {
                cache.push({
                    row: rows[i],
                    pane: panes[p],
                    hay: (rows[i].getAttribute('data-search') || '').toLowerCase()
                });
            }
        }
    }

    function filterPaneEmpty(pane, q, visible) {
        var emptyMsg = pane.querySelector('.filtre-tri-vide');
        if (emptyMsg) {
            emptyMsg.classList.toggle('d-none', !(q && visible === 0));
        }
    }

    function applyFilter() {
        if (!cache) { buildCache(); }
        var q = (input.value || '').toLowerCase().trim();
        var visibleByPane = {};
        var totalByPane = {};
        for (var i = 0; i < cache.length; i++) {
            var item = cache[i];
            var pid = item.pane.id || 'p';
            if (!totalByPane[pid]) {
                totalByPane[pid] = 0;
                visibleByPane[pid] = 0;
            }
            totalByPane[pid]++;
            var show = !q || item.hay.indexOf(q) !== -1;
            item.row.style.display = show ? '' : 'none';
            if (show) { visibleByPane[pid]++; }
        }
        var panes = document.querySelectorAll('#pane-rep-direct, #pane-rep-multi');
        for (var p = 0; p < panes.length; p++) {
            var id = panes[p].id || 'p';
            filterPaneEmpty(panes[p], q, visibleByPane[id] || 0);
        }
        var active = document.querySelector('#pane-rep-direct.active, #pane-rep-multi.active')
            || document.querySelector('#pane-rep-direct');
        if (countEl && active) {
            var aid = active.id || 'p';
            var vis = visibleByPane[aid] || 0;
            var tot = totalByPane[aid] || 0;
            countEl.textContent = q ? (vis + ' / ' + tot + ' résultat(s)') : (tot + ' report(s)');
        }
        // Badges onglets
        var bDirect = document.querySelector('#tab-rep-direct .badge');
        var bMulti = document.querySelector('#tab-rep-multi .badge');
        if (bDirect) {
            bDirect.textContent = String(q ? (visibleByPane['pane-rep-direct'] || 0) : (totalByPane['pane-rep-direct'] || 0));
        }
        if (bMulti) {
            bMulti.textContent = String(q ? (visibleByPane['pane-rep-multi'] || 0) : (totalByPane['pane-rep-multi'] || 0));
        }
    }

    function scheduleFilter() {
        if (timer) { clearTimeout(timer); }
        timer = setTimeout(function () {
            timer = null;
            if (window.requestAnimationFrame) {
                window.requestAnimationFrame(applyFilter);
            } else {
                applyFilter();
            }
        }, 180);
    }

    input.addEventListener('input', scheduleFilter);
    input.addEventListener('search', scheduleFilter);
    var tabLinks = document.querySelectorAll('#triRepTabs a[data-toggle="tab"]');
    for (var t = 0; t < tabLinks.length; t++) {
        tabLinks[t].addEventListener('shown.bs.tab', applyFilter);
        if (window.jQuery) {
            window.jQuery(tabLinks[t]).on('shown.bs.tab', applyFilter);
        }
    }
    applyFilter();
})();
</script>
