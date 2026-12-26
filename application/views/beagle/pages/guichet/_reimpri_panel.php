<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Panneau réimpression embarqué dans le Guichet.
 * Aperçu ticket INLINE (pas de navigation vers pdfepsonescalrp → page blanche).
 */
$this->load->helper(array('url_safe', 'ticket_escale_libre_print', 'ticket_prix'));

$tickets = !empty($reimpri_tickets) && is_array($reimpri_tickets) ? $reimpri_tickets : array();
$bags = !empty($reimpri_bagages) && is_array($reimpri_bagages) ? $reimpri_bagages : array();
$cours = !empty($reimpri_courriers) && is_array($reimpri_courriers) ? $reimpri_courriers : array();
$tab = !empty($reimpri_tab) ? (string) $reimpri_tab : 'ticket';
if (!in_array($tab, array('ticket', 'bagage', 'courrier'), true)) {
    $tab = 'ticket';
}
$ekey = !empty($this->session->company->ekey) ? $this->session->company->ekey : '';
$ra = !empty($reimpri_ra) ? (int) $reimpri_ra : ((!empty($conex->roleattribut)) ? (int) $conex->roleattribut : 0);
$gare = !empty($reimpri_gare) ? (string) $reimpri_gare : ((!empty($bus_stop->idengare)) ? (string) $bus_stop->idengare : '');
$sg = isset($reimpri_sg) ? (int) $reimpri_sg : ((!empty($bus_stop->idsousgare)) ? (int) $bus_stop->idsousgare : 0);
$n_tickets = isset($reimpri_count_tickets) ? (int) $reimpri_count_tickets : count($tickets);
$n_bags = isset($reimpri_count_bagages) ? (int) $reimpri_count_bagages : count($bags);
$n_cours = isset($reimpri_count_courriers) ? (int) $reimpri_count_courriers : count($cours);
$base = !empty($reimpri_base_url) ? (string) $reimpri_base_url : '#';
$back = !empty($reimpri_back_url) ? (string) $reimpri_back_url : '#';
$preview = !empty($reimpri_preview) ? $reimpri_preview : null;
?>
<style>
.rp-panel { margin:0.75rem 0 1rem; padding:0.75rem; border:2px solid #0d6efd; border-radius:10px; background:#fff; color:#0f172a; }
.rp-panel h2 { margin:0 0 0.5rem; font-size:1.15rem; font-weight:800; color:#0f172a; }
.rp-sum { margin:0 0 0.65rem; padding:0.45rem 0.6rem; border-radius:8px; background:#ecfdf5; border:1px solid #6ee7b7; color:#065f46; font-weight:700; }
.rp-tabs { display:-webkit-box; display:-ms-flexbox; display:flex; margin:0 0 0.65rem; }
.rp-tabs a { -webkit-box-flex:1; -ms-flex:1; flex:1; min-height:48px; margin:0 0.15rem; padding:0.5rem 0.25rem; text-align:center; text-decoration:none; font-weight:700; color:#334155; background:#f1f5f9; border:1px solid #cbd5e1; border-radius:8px; }
.rp-tabs a.is-on { background:#0d6efd; color:#fff; border-color:#0d6efd; }
.rp-hint { margin:0 0 0.65rem; padding:0.45rem 0.6rem; border-radius:8px; background:#fff7ed; border:1px solid #fed7aa; color:#9a3412; font-size:0.85rem; }
.rp-empty { padding:0.75rem; border:1px dashed #cbd5e1; border-radius:8px; color:#475569; background:#f8fafc; }
.rp-row { display:-webkit-box; display:-ms-flexbox; display:flex; margin:0 0 0.5rem; min-height:58px; }
.rp-btn { -webkit-box-flex:1; -ms-flex:1; flex:1; display:block; padding:0.7rem 0.8rem; text-decoration:none; background:#fff; color:#0f172a !important; border:1px solid #cbd5e1; border-right:0; border-radius:8px 0 0 8px; font-weight:700; }
.rp-btn span { display:block; font-size:0.8rem; font-weight:600; color:#64748b; margin-top:0.1rem; }
.rp-btn.is-on { background:#dbeafe; border-color:#2563eb; }
.rp-del { -webkit-box-flex:0; -ms-flex:0 0 48px; flex:0 0 48px; display:-webkit-box; display:-ms-flexbox; display:flex; -webkit-box-align:center; -ms-flex-align:center; align-items:center; -webkit-box-pack:center; -ms-flex-pack:center; justify-content:center; background:#b91c1c; color:#fff !important; text-decoration:none; border-radius:0 8px 8px 0; font-weight:800; }
.rp-back { display:inline-block; margin:0 0 0.65rem; padding:0.55rem 0.9rem; background:#475569; color:#fff !important; text-decoration:none; border-radius:8px; font-weight:700; }
.rp-preview { margin:0.75rem 0; padding:0.75rem; border:2px solid #0f172a; border-radius:10px; background:#f8fafc; }
.rp-preview h3 { margin:0 0 0.5rem; font-size:1.05rem; font-weight:800; }
.rp-preview-actions { text-align:center; margin:0 0 0.75rem; }
.rp-preview-actions button, .rp-preview-actions a {
    display:inline-block; min-height:48px; margin:4px; padding:12px 18px; font-size:18px; font-weight:800;
    border:0; border-radius:8px; text-decoration:none; color:#fff !important; cursor:pointer; vertical-align:middle;
}
.rp-print-btn { background:#2563eb; }
.rp-close-btn { background:#475569; line-height:24px; }
#rpTicketPrint {
    box-sizing:border-box; width:80mm; max-width:100%; margin:0 auto; padding:2mm;
    background:#fff; color:#000; text-align:center; border:1px solid #94a3b8;
    font-family:Arial, Helvetica, sans-serif; line-height:1.25;
}
#rpTicketPrint .t-logo { display:block; width:78mm; max-width:100%; height:auto; max-height:22mm; margin:0 auto 1mm; }
#rpTicketPrint .t-company { font-size:11pt; font-weight:700; margin:0 0 0.6mm; }
#rpTicketPrint .t-od { font-size:14pt; font-weight:700; margin:0 0 0.6mm; }
#rpTicketPrint .t-passager, #rpTicketPrint .t-tel { font-size:12pt; font-weight:700; margin:0 0 0.4mm; }
#rpTicketPrint .t-prix { font-size:14pt; font-weight:800; margin:1mm 0; }
#rpTicketPrint .t-code { font-size:11pt; font-weight:700; margin:0 0 0.6mm; }
#rpTicketPrint .t-emis { font-size:8pt; margin:1mm 0 0; }
#rpTicketPrint img.ticket-barcode { display:block; max-width:100%; height:auto; margin:0 auto; }
@media print {
    body * { visibility: hidden !important; }
    #rpTicketPrint, #rpTicketPrint * { visibility: visible !important; }
    #rpTicketPrint {
        position: absolute !important; left: 0 !important; top: 0 !important;
        margin: 0 !important; border: 0 !important; width: 80mm !important;
    }
}
</style>
<div class="rp-panel" id="reimpri-panel">
    <a class="rp-back" href="<?= htmlspecialchars($back, ENT_QUOTES, 'UTF-8'); ?>">← Menu Guichet</a>
    <h2>Réimpression</h2>
    <p class="rp-sum"><?= (int) $n_tickets; ?> ticket(s) · <?= (int) $n_bags; ?> bagage(s) · <?= (int) $n_cours; ?> courrier(s)</p>
    <div class="rp-tabs">
        <a href="<?= htmlspecialchars($base . '&reimpri_tab=ticket', ENT_QUOTES, 'UTF-8'); ?>" class="<?= $tab === 'ticket' ? 'is-on' : ''; ?>">Tickets (<?= (int) $n_tickets; ?>)</a>
        <a href="<?= htmlspecialchars($base . '&reimpri_tab=bagage', ENT_QUOTES, 'UTF-8'); ?>" class="<?= $tab === 'bagage' ? 'is-on' : ''; ?>">Bagage (<?= (int) $n_bags; ?>)</a>
        <a href="<?= htmlspecialchars($base . '&reimpri_tab=courrier', ENT_QUOTES, 'UTF-8'); ?>" class="<?= $tab === 'courrier' ? 'is-on' : ''; ?>">Courrier (<?= (int) $n_cours; ?>)</a>
    </div>

    <?php if ($tab === 'ticket'): ?>
        <p class="rp-hint">Tickets repositionnés par le chef. Cliquez pour voir l’aperçu, puis IMPRIMER.</p>

        <?php if ($preview):
            $od = trim(preg_replace('/^\[LIBRE\]\s*/i', '', (string) (isset($preview->quartier_escal) ? $preview->quartier_escal : '')));
            if ($od === '' && !empty($preview->nom_ligne)) {
                $od = (string) $preview->nom_ligne;
            }
            $od = ticket_escale_libre_pos_text($od, true);
            $passager = ticket_escale_libre_pos_text(
                trim((isset($preview->nom_client) ? $preview->nom_client : '') . ' ' . (isset($preview->prenom_client) ? $preview->prenom_client : '')),
                true
            );
            $compagnie = !empty($preview->nom_compagnie)
                ? ticket_escale_libre_pos_text((string) $preview->nom_compagnie, true)
                : '';
            $tel = !empty($preview->contact_client)
                ? ticket_escale_libre_pos_text((string) $preview->contact_client, false)
                : '';
            $code = (string) $preview->idclescal;
            $prix_val = isset($preview->prixescal) ? $preview->prixescal : 0;
            $prix = number_format((float) $prix_val, 0, '', ' ');
            $emis_raw = (!empty($preview->dateheureescal) && $preview->dateheureescal !== '0000-00-00 00:00:00')
                ? (string) $preview->dateheureescal
                : mdate('%Y-%m-%d %H:%i:%s', now('UTC'));
            $emis = ticket_emis_texte($preview, $emis_raw, isset($conex) ? $conex : null);
            $logo = !empty($preview->logo) ? site_url($preview->logo) : '';
            $tf = !empty($preview->typtarifesc) ? $preview->typtarifesc : '0';
            $lh = !empty($preview->id_lgeheur) ? $preview->id_lgeheur : (!empty($preview->id_ligneheure) ? $preview->id_ligneheure : '0');
            $consume = site_url(
                'ventescales/pdfepsonescalrp/' . $ekey . '/' . rawurlencode($code) . '/'
                . rawurlencode($tf) . '/' . rawurlencode($lh) . '/' . rawurlencode($gare) . '/'
                . $ra . '/' . $sg . '?consume=1'
            );
        ?>
            <div class="rp-preview" id="rpPreviewBox">
                <h3>Aperçu ticket</h3>
                <div class="rp-preview-actions">
                    <button type="button" class="rp-print-btn" id="rpBtnPrint">IMPRIMER</button>
                    <a class="rp-close-btn" href="<?= htmlspecialchars($base . '&reimpri_tab=ticket', ENT_QUOTES, 'UTF-8'); ?>">Fermer</a>
                </div>
                <div id="rpTicketPrint">
                    <?php if ($logo !== ''): ?>
                        <img class="t-logo" src="<?= htmlspecialchars($logo, ENT_QUOTES, 'UTF-8'); ?>" alt="">
                    <?php endif; ?>
                    <?php if ($compagnie !== ''): ?>
                        <div class="t-company"><?= htmlspecialchars($compagnie, ENT_QUOTES, 'UTF-8'); ?></div>
                    <?php endif; ?>
                    <div class="t-od"><?= htmlspecialchars($od, ENT_QUOTES, 'UTF-8'); ?></div>
                    <div class="t-passager"><?= htmlspecialchars($passager, ENT_QUOTES, 'UTF-8'); ?></div>
                    <?php if ($tel !== ''): ?>
                        <div class="t-tel"><?= htmlspecialchars($tel, ENT_QUOTES, 'UTF-8'); ?></div>
                    <?php endif; ?>
                    <div class="t-prix"><?= $prix; ?> FCFA</div>
                    <div class="t-code"><?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8'); ?></div>
                    <?= ticket_barcode_img($code, 280, 40); ?>
                    <div class="t-emis"><?= htmlspecialchars($emis, ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
            </div>
            <script type="text/javascript">
            (function () {
                var btn = document.getElementById('rpBtnPrint');
                var consumeUrl = <?= json_encode($consume); ?>;
                var backUrl = <?= json_encode($base . '&reimpri_tab=ticket'); ?>;
                if (!btn) return;
                btn.onclick = function () {
                    try { window.print(); } catch (e) {}
                    /* Marque reimpr=0 sans afficher la page d’impression. */
                    try {
                        var img = new Image();
                        img.src = consumeUrl + (consumeUrl.indexOf('?') >= 0 ? '&' : '?') + '_=' + Date.now();
                    } catch (e2) {}
                    setTimeout(function () {
                        try { location.replace(backUrl); } catch (e3) { location.href = backUrl; }
                    }, 2200);
                    return false;
                };
                try {
                    var box = document.getElementById('rpPreviewBox');
                    if (box && box.scrollIntoView) box.scrollIntoView(true);
                } catch (e4) {}
            })();
            </script>
        <?php endif; ?>

        <?php if (!$tickets): ?>
            <p class="rp-empty">Aucun ticket autorisé à réimprimer.</p>
        <?php else: ?>
            <?php foreach ($tickets as $item):
                $od = trim(preg_replace('/^\[LIBRE\]\s*/i', '', (string) (isset($item->quartier_escal) ? $item->quartier_escal : '')));
                if ($od === '' && !empty($item->nom_ligne)) {
                    $od = (string) $item->nom_ligne;
                }
                $who = trim((isset($item->nom_client) ? $item->nom_client : '') . ' ' . (isset($item->prenom_client) ? $item->prenom_client : ''));
                $href = $base . '&reimpri_tab=ticket&preview=' . rawurlencode($item->idclescal);
                $del = site_url('ventescales/supprimescal/' . $ekey . '/' . rawurlencode($item->idclescal) . '/' . $ra . '/' . rawurlencode($gare) . '/' . $sg);
                $isOn = $preview && (string) $preview->idclescal === (string) $item->idclescal;
            ?>
                <div class="rp-row">
                    <a class="rp-btn<?= $isOn ? ' is-on' : ''; ?>" href="<?= htmlspecialchars($href, ENT_QUOTES, 'UTF-8'); ?>">
                        <?= htmlspecialchars($item->idclescal, ENT_QUOTES, 'UTF-8'); ?>
                        <span><?= htmlspecialchars(trim($who . ($od !== '' ? (' · ' . $od) : '')), ENT_QUOTES, 'UTF-8'); ?> · Aperçu</span>
                    </a>
                    <a class="rp-del" href="<?= htmlspecialchars($del, ENT_QUOTES, 'UTF-8'); ?>" onclick="return confirm('Supprimer ce ticket ?');">X</a>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    <?php elseif ($tab === 'bagage'): ?>
        <p class="rp-hint">Bagages du jour.</p>
        <?php if (!$bags): ?>
            <p class="rp-empty">Aucun bagage à réimprimer.</p>
        <?php else: ?>
            <?php foreach ($bags as $b):
                $print = site_url('historique_passagers/pdfepsonbagesc/' . $ekey . '/' . $b->id_bagageesc . '/' . rawurlencode($gare) . '/' . $ra . '/' . $sg);
            ?>
                <div class="rp-row">
                    <a class="rp-btn" href="<?= htmlspecialchars($print, ENT_QUOTES, 'UTF-8'); ?>">
                        <?= htmlspecialchars(isset($b->codebagesc) ? $b->codebagesc : ('#' . $b->id_bagageesc), ENT_QUOTES, 'UTF-8'); ?>
                        <span><?= number_format((float) $b->prix_bagageesc, 0, '', ' '); ?> F</span>
                    </a>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    <?php else: ?>
        <p class="rp-hint">Courriers du jour.</p>
        <?php if (!$cours): ?>
            <p class="rp-empty">Aucun courrier à réimprimer.</p>
        <?php else: ?>
            <?php foreach ($cours as $c):
                $ex = !empty($c->expditid) ? $c->expditid : '0';
                $re = !empty($c->receptid) ? $c->receptid : '0';
                $tc = !empty($c->type_client) ? $c->type_client : 'Adulte';
                $dp = !empty($c->departcolisesc) ? $c->departcolisesc : '0';
                $print = site_url('historiquesescal/reditpdfesc/' . $ekey . '/' . $c->courrierexpidesc . '/' . rawurlencode($dp) . '/' . rawurlencode($ex) . '/' . rawurlencode($re) . '/' . rawurlencode($tc) . '/' . rawurlencode($gare) . '/' . $ra . '/' . $sg);
            ?>
                <div class="rp-row">
                    <a class="rp-btn" href="<?= htmlspecialchars($print, ENT_QUOTES, 'UTF-8'); ?>">
                        <?= htmlspecialchars($c->num_couresc, ENT_QUOTES, 'UTF-8'); ?>
                        <span><?= number_format((float) $c->prixcolisesc, 0, '', ' '); ?> F</span>
                    </a>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    <?php endif; ?>
</div>
