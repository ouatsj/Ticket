document.addEventListener('DOMContentLoaded', () => {
    window.__reprogState = {
        rows: [],
        hasTransit: false,
        transitHours: [],
        chemins: [],
        transitChemins: [],
        uniqueTransit: null,
        itinerairesExpanded: false,
        etapes: [],
        segData: {},
        mode: 'direct', // direct | transit
        gaexp: '',
        gadest: '',
        axe: '',
        nom_ligne: '',
        axesOd: [],
        sgid: '0',
        gid: '',
        prix: '',
        prix2: '',
        prixLegs: {},
        id_escale: '',
        exclude: '',
        tarif: '1',
        isTransitTicket: false,
        isRetourConfirme: false,
        nbrJambes: 1,
        jambesExpected: [],
        legsVerified: {},
        lookup1Done: false,
        lookup2Done: false,
        tamponcodtr: '',
        hubCasEMsg: '',
        jambeIsolee: 0,
        nomLigneOd: '',
        nom_gaep: '',
        nom_gadest: '',
        dest_escale: '',
        multiMode: false,
        transitChemins: [],
        _multiAutoTried: false,
        _forceMultiLoad: false
    };

    function __reprogQ(id) { return document.getElementById(id); }

    function __reprogSetVal(id, val) {
        var el = __reprogQ(id);
        if (el) el.value = val == null ? '' : val;
        return el;
    }

    function __reprogAllowPrixDiff() {
        // Report gratuit : écart de prix correspondances autorisé pour tous les rôles.
        return true;
    }

    function __reprogHhmm(h) {
        if (h == null || h === '') return '';
        var s = String(h).trim();
        var m = s.match(/(\d{1,2}):(\d{2})/);
        if (!m) return s.slice(0, 5);
        return (m[1].length === 1 ? '0' + m[1] : m[1]) + ':' + m[2];
    }

    function __reprogRowsArray(rows) {
        if (!rows) return [];
        if (Array.isArray(rows)) return rows;
        var out = [];
        Object.keys(rows).forEach(function (k) {
            if (rows[k] && typeof rows[k] === 'object') out.push(rows[k]);
        });
        return out;
    }

    function __reprogNormalizeEtapes(etapes) {
        if (!etapes) return [];
        if (Array.isArray(etapes)) return etapes.filter(Boolean);
        return Object.keys(etapes).map(function (k) { return etapes[k]; }).filter(Boolean);
    }

    function __reprogResetSelect(sel, placeholder) {
        if (!sel || !sel.tagName || String(sel.tagName).toUpperCase() !== 'SELECT' || !sel.options) {
            return;
        }
        while (sel.options.length) {
            sel.remove(0);
        }
        var opt = document.createElement('option');
        opt.value = '';
        opt.textContent = placeholder || '—';
        sel.add(opt);
    }

    function __reprogUiCie(idx) { return __reprogQ('reprog_ui_cie_' + idx); }
    function __reprogUiLigne(idx) { return __reprogQ('reprog_ui_ligne_' + idx); }
    function __reprogUiHeure(idx) { return __reprogQ('reprog_ui_heure_' + idx); }
    function __reprogUiSiege(idx) { return __reprogQ('reprog_ui_siege_' + idx); }

    function __reprogXhrGet(url, cb) {
        // Préférer jQuery (timeout fiable) ; sinon XHR + abort manuel.
        if (window.jQuery && typeof jQuery.ajax === 'function') {
            jQuery.ajax({
                url: url,
                method: 'GET',
                dataType: 'json',
                timeout: 12000,
                cache: false
            }).done(function (data) {
                try { cb(data, null); } catch (e1) {}
            }).fail(function (xhr, status) {
                var err = status || 'erreur';
                if (xhr && xhr.status) err = 'HTTP ' + xhr.status + ' / ' + err;
                try { cb(null, err); } catch (e2) {}
            });
            return;
        }
        var http = window.XMLHttpRequest ? new XMLHttpRequest() : new ActiveXObject('Microsoft.XMLHTTP');
        var done = false;
        var tid = null;
        function finish(data, err) {
            if (done) return;
            done = true;
            if (tid) clearTimeout(tid);
            try { cb(data, err || null); } catch (e2) {}
        }
        try {
            http.open('GET', url, true);
            if ('timeout' in http) http.timeout = 12000;
            tid = setTimeout(function () {
                try { http.abort(); } catch (eA) {}
                finish(null, 'Délai dépassé');
            }, 12000);
            http.onreadystatechange = function () {
                if (http.readyState !== 4) return;
                var data = null;
                var err = null;
                if (http.status && http.status >= 400) {
                    err = 'HTTP ' + http.status;
                } else {
                    try { data = JSON.parse(http.responseText); } catch (e) {
                        err = 'JSON invalide';
                        data = null;
                    }
                }
                finish(data, err);
            };
            http.onerror = function () { finish(null, 'Réseau'); };
            http.send();
        } catch (e3) {
            finish(null, String(e3 && e3.message ? e3.message : e3));
        }
    }

    function __reprogSetPost(progValue, compaga, siege) {
        var postH = __reprogQ('heuredepart_post_unifie');
        var postC = __reprogQ('compgcfunifie');
        var postS = __reprogQ('numsiege_post_unifie');
        if (postH) postH.value = progValue || '';
        if (postC) postC.value = compaga || '';
        if (postS && siege != null) postS.value = siege;
        if (progValue) {
            var parts = String(progValue).split('/');
            if (parts[0] && __reprogQ('programrepunifie')) {
                __reprogQ('programrepunifie').value = parts[0];
            }
        }
    }

    /**
     * Aligne ligne + compagnie POST sur le programme choisi (évite remap CMT←VIP).
     * @param {HTMLOptionElement|null} opt
     * @param {object|null} row
     * @param {string} [cieName]
     */
    function __reprogSyncDirectProgMeta(opt, row, cieName) {
        var ident = '';
        var nomLigne = '';
        var compaga = '';
        var cieLbl = cieName || '';
        if (opt) {
            ident = opt.getAttribute('data-ident-ligne') || '';
            nomLigne = opt.getAttribute('data-ligne') || '';
            compaga = opt.getAttribute('data-compaga') || '';
        }
        if (row) {
            if (!ident) ident = String(row.ident_ligne || row.ligne_id || '');
            if (!nomLigne) nomLigne = String(row.nom_ligne || '');
            if (!compaga) {
                compaga = String(row.id_compaga || row.cle_compagnie_arrivee || '');
            }
            if (!cieLbl) cieLbl = __reprogCieName(row) || '';
        }
        if (nomLigne) __reprogSetVal('replignunifie', nomLigne);
        if (ident) __reprogSetVal('idreplignunifie', ident);
        if (compaga) __reprogSetVal('compgcfunifie', compaga);
        __reprogUpdateCieCibleLabel(cieLbl, compaga);
    }

    /** Affiche la compagnie cible du report (pas seulement celle d’achat). */
    function __reprogUpdateCieCibleLabel(cieCibleName, compagaCible) {
        var el = __reprogQ('compagnieclpunifie');
        if (!el) return;
        var origName = (window.__reprogState && window.__reprogState.cieOrigName) || '';
        var origId = '';
        var idEl = __reprogQ('id_compaga_unifie');
        if (idEl) origId = String(idEl.value || '');
        var cible = String(cieCibleName || '').trim();
        var cid = String(compagaCible || '').trim();
        if (!cible && !cid) return;
        if (cible) {
            if (origName && origName !== cible) {
                el.textContent = 'COMPAGNIE: ' + cible + ' (report ← ' + origName + ')';
            } else if (origId && cid && origId !== cid && origName) {
                el.textContent = 'COMPAGNIE: ' + cible + ' (report ← ' + origName + ')';
            } else {
                el.textContent = 'COMPAGNIE: ' + cible;
            }
        } else if (cid && origId && cid !== origId) {
            el.textContent = 'COMPAGNIE: #' + cid + ' (changement depuis #' + origId + ')';
        }
    }

    function __reprogFindRowByProgVal(progVal, dateYmd) {
        var rows = dateYmd
            ? __reprogFilterByDate(dateYmd)
            : __reprogRowsArray(window.__reprogState.rows);
        for (var i = 0; i < rows.length; i++) {
            var pv = String(rows[i].code_progr) + '/' + String(rows[i].id_ligneheure || '')
                + '/' + String(rows[i].typetarif || '');
            if (pv === progVal) return rows[i];
        }
        var codeOnly = String(progVal || '').split('/')[0];
        if (!codeOnly) return null;
        for (var j = 0; j < rows.length; j++) {
            if (String(rows[j].code_progr) === codeOnly) return rows[j];
        }
        return null;
    }

    function __reprogClearSegPosts() {
        var modeEl = __reprogQ('reprog_mode_unifie');
        var nbrEl = __reprogQ('reprog_nbr_seg_unifie');
        if (modeEl) modeEl.value = 'direct';
        if (nbrEl) nbrEl.value = '0';
        for (var i = 0; i < 4; i++) {
            ['prog', 'ligne_id', 'siege', 'compaga', 'cat', 'prix'].forEach(function (k) {
                var el = __reprogQ('reprog_seg_' + k + '_' + i);
                if (el) el.value = '';
            });
        }
    }

    function __reprogSyncSegPost(idx) {
        var heureSel = __reprogUiHeure(idx);
        var cieSel = __reprogUiCie(idx);
        var siegeSel = __reprogUiSiege(idx);
        var seg = window.__reprogState.segData[idx];
        if (!cieSel || cieSel.value === '' || !seg || !heureSel || !heureSel.value) {
            ['prog', 'ligne_id', 'siege', 'compaga', 'cat', 'prix'].forEach(function (k) {
                var el = __reprogQ('reprog_seg_' + k + '_' + idx);
                if (el) el.value = '';
            });
            seg && (seg.selectedRow = null);
            return null;
        }
        var row = seg.selectedRow;
        if (!row || !row.code_progr) {
            row = __reprogSegHourRow(seg, cieSel, heureSel);
            seg.selectedRow = row;
        }
        if (!row || !row.code_progr) return null;
        var progVal = row.code_progr + '/' + (row.id_ligneheure || '') + '/'
            + (row.typetarif || __reprogSegTarif(idx) || '1');
        var elP = __reprogQ('reprog_seg_prog_' + idx);
        var elL = __reprogQ('reprog_seg_ligne_id_' + idx);
        var elS = __reprogQ('reprog_seg_siege_' + idx);
        var elC = __reprogQ('reprog_seg_compaga_' + idx);
        var elCat = __reprogQ('reprog_seg_cat_' + idx);
        var elPx = __reprogQ('reprog_seg_prix_' + idx);
        if (elP) elP.value = progVal;
        if (elL) {
            // Programme live prime sur la ligne CMT d’étape (VIP BOB1-BAM53 ≠ BOB1-BAM6).
            elL.value = String(row.ident_ligne || row.ligne_id || seg.ligneId || '');
            if (row.ident_ligne || row.ligne_id) {
                seg.ligneId = String(row.ident_ligne || row.ligne_id);
            }
        }
        if (elS) elS.value = siegeSel ? (siegeSel.value || '') : '';
        if (elC) {
            elC.value = (row.id_compaga || row.cle_compagnie_arrivee
                || __reprogRowCieKey(row) || cieSel.value || '');
        }
        if (elCat) elCat.value = row.categori || '';
        if (elPx) elPx.value = (row.prix != null ? row.prix : '');
        return {
            prog: progVal,
            siege: elS ? elS.value : '',
            compaga: elC ? elC.value : '',
            prix: __reprogNumPrix(row.prix),
            row: row
        };
    }

    function __reprogNumPrix(v) {
        if (v == null || v === '') return 0;
        var n = parseFloat(String(v).replace(/\s/g, '').replace(',', '.'));
        return isNaN(n) ? 0 : n;
    }

    function __reprogPrixRef() {
        var st = window.__reprogState;
        var total = __reprogNumPrix(st.prix);
        if (st.isTransitTicket) {
            Object.keys(st.prixLegs || {}).forEach(function (k) {
                if (String(k) === '1') return;
                total += __reprogNumPrix(st.prixLegs[k]);
            });
            if (!Object.keys(st.prixLegs || {}).length && st.lookup2Done) {
                total += __reprogNumPrix(st.prix2);
            }
        }
        return Math.round(total * 100) / 100;
    }

    function __reprogUpdatePrixSum() {
        var box = __reprogQ('corr_prix_sum_unifie');
        if (!box) return;
        var etapes = window.__reprogState.etapes || [];
        if (etapes.length < 2) {
            box.style.display = 'none';
            return;
        }
        var sum = 0;
        var complete = true;
        for (var i = 0; i < etapes.length; i++) {
            var synced = __reprogSyncSegPost(i);
            if (!synced || !synced.row) {
                complete = false;
                continue;
            }
            sum += synced.prix;
        }
        sum = Math.round(sum * 100) / 100;
        var ref = __reprogPrixRef();
        box.style.display = 'block';
        if (!complete) {
            box.className = 'small mb-0 mt-2 text-muted';
            box.textContent = 'Prix segments (en cours) : ' + sum + ' — ticket vérifié : ' + ref;
            return;
        }
        var ok = Math.abs(sum - ref) < 0.05;
        var allowDiff = __reprogAllowPrixDiff();
        if (allowDiff && !ok) {
            box.className = 'small mb-0 mt-2 text-muted';
            box.textContent = 'Report gratuit — somme segments ' + sum
                + ' (ticket d’origine ' + ref + ') : non facturé à l’agent.';
            return true;
        }
        box.className = 'small mb-0 mt-2 ' + (ok ? 'text-success' : 'text-muted');
        box.textContent = ok
            ? ('Somme segments ' + sum + ' = ticket ' + ref + ' (report gratuit)')
            : ('Somme segments ' + sum + ' / ticket ' + ref + ' (report gratuit, OK)');
        return true;
    }

    function __reprogPrepareTransitSubmit() {
        var etapes = window.__reprogState.etapes || [];
        var n = etapes.length;
        if (n < 2) return { ok: false, msg: 'Itinéraire invalide.' };
        if (window.__reprogState.isTransitTicket && !__reprogAllLegsVerified()) {
            return { ok: false, msg: 'Vérifiez tous les codes du ticket transit avant de reporter.' };
        }
        __reprogQ('reprog_mode_unifie').value = 'transit';
        __reprogQ('reprog_nbr_seg_unifie').value = String(n);
        var first = null;
        for (var i = 0; i < n; i++) {
            var synced = __reprogSyncSegPost(i);
            if (!synced || !synced.prog || !synced.siege) {
                return {
                    ok: false,
                    msg: 'Complétez compagnie, ligne, heure et siège pour la correspondance ' + (i + 1) + '.'
                };
            }
            if (i === 0) first = synced;
        }
        var ref = __reprogPrixRef();
        var refEl = __reprogQ('prixventeunifie_ref');
        if (refEl) refEl.value = String(ref);
        var pxEl = __reprogQ('prixventeunifie');
        if (pxEl) pxEl.value = String(ref);
        if (first) {
            __reprogSetPost(first.prog, first.compaga, first.siege);
            if (first.row) {
                __reprogQ('catreprogrammeunifie').value = first.row.categori || '';
            }
        }
        return { ok: true };
    }

    function __reprogAllLegsVerified() {
        var st = window.__reprogState;
        if (!st.isTransitTicket) return true;
        var n = st.nbrJambes || 1;
        if (n < 2) return true;
        for (var i = 1; i <= n; i++) {
            if (!st.legsVerified[i]) return false;
        }
        return true;
    }

    function __reprogResetChoix() {
        __reprogResetSelect(__reprogQ('heuredepartpunifie'), "Choisissez l'heure");
        __reprogResetSelect(__reprogQ('compagniepunifie'), 'Choisissez la compagnie');
        __reprogResetSelect(__reprogQ('numsiegepunifie'), 'Choisissez le siège');
        __reprogHideDirect();
        __reprogHideCorr();
        __reprogSetPost('', '', '');
        __reprogClearSegPosts();
        window.__reprogState.chemins = [];
        window.__reprogState.etapes = [];
        window.__reprogState.segData = {};
        window.__reprogState.mode = 'direct';
    }

    function __reprogHideDirect() {
        var w = __reprogQ('reprog_direct_wrap');
        if (w) w.style.display = 'none';
    }

    function __reprogShowDirect() {
        var w = __reprogQ('reprog_direct_wrap');
        if (w) w.style.display = 'block';
        var c = __reprogQ('corr_unifie_wrap');
        if (c) c.style.display = 'none';
        window.__reprogState.mode = 'direct';
    }

    function __reprogHideCorr() {
        var w = __reprogQ('corr_unifie_wrap');
        if (w) w.style.display = 'none';
        __reprogResetSelect(__reprogQ('corr_unifie_select'), "Choisissez l'itinéraire de correspondance");
        var segs = __reprogQ('corr_segments_unifie');
        if (segs) segs.innerHTML = '';
        var msg = __reprogQ('corr_unifie_msg');
        if (msg) msg.textContent = '';
        window.__reprogState.uniqueTransit = null;
        window.__reprogState.itinerairesExpanded = false;
        __reprogSetPlusItinVisible(false);
    }

    function __reprogShowCorrPanel() {
        var w = __reprogQ('corr_unifie_wrap');
        if (w) w.style.display = 'block';
        window.__reprogState.mode = 'transit';
    }

    function __reprogResetUi() {
        ['nomclpunifie', 'prenomclpunifie', 'contactclpunifie', 'refclpunifie',
            'directionclpunifie', 'escaleclpunifie', 'codeclpunifie', 'heureclpunifie', 'compagnieclpunifie',
            'prixclpunifie', 'code2clpunifie'
        ].forEach(function (id) {
            var el = __reprogQ(id);
            if (el) {
                el.innerHTML = '';
                if (id === 'code2clpunifie' || id === 'escaleclpunifie') el.style.display = 'none';
            }
        });
        var infos = __reprogQ('reprog_infos_wrap');
        if (infos) infos.style.display = 'none';
        var wrap = __reprogQ('reprog_choix_wrap');
        if (wrap) wrap.style.display = 'none';
        var extra = __reprogQ('reprog_codes_extra_wrap');
        if (extra) {
            extra.innerHTML = '';
            extra.style.display = 'none';
        }
        var det = __reprogQ('reprog_transit_detect_msg');
        if (det) {
            det.style.display = 'none';
            det.textContent = '';
        }
        var resume = __reprogQ('reprog_od_resume');
        if (resume) {
            resume.style.display = 'none';
            resume.textContent = '';
        }
        [2, 3, 4].forEach(function (li) {
            ['passerpunifie', 'codeticketsunifie', 'codeclient_ticket_unifie', 'prixventeunifie'].forEach(function (pref) {
                var el = __reprogQ(pref + li);
                if (el) el.value = '';
            });
        });
        ['prixventeunifie_ref', 'id_escale_vente_reprog', 'code_gadest_vente_reprog', 'nom_dest_vente_reprog'].forEach(function (id) {
            var el = __reprogQ(id);
            if (el) el.value = '';
        });
        var isTr = __reprogQ('reprog_is_transit_ticket');
        if (isTr) isTr.value = '0';
        var nOrig = __reprogQ('reprog_nbr_jambes_origine');
        if (nOrig) nOrig.value = '1';
        __reprogResetChoix();
        window.__reprogState.rows = [];
        window.__reprogState.hasTransit = false;
        window.__reprogState.transitHours = [];
        window.__reprogState.nom_ligne = '';
        window.__reprogState.axesOd = [];
        window.__reprogState.prix = '';
        window.__reprogState.prix2 = '';
        window.__reprogState.prixLegs = {};
        window.__reprogState.id_escale = '';
        window.__reprogState.lookup1Done = false;
        window.__reprogState.lookup2Done = false;
        window.__reprogState.hubCasEMsg = '';
        window.__reprogState.jambeIsolee = 0;
        window.__reprogState.nomLigneOd = '';
        window.__reprogState._multiAutoTried = false;
        window.__reprogState._forceMultiLoad = false;
        window.__reprogState.multiMode = false;
        window.__reprogState.transitChemins = [];
        var multiCb = __reprogQ('reprog_allow_multi');
        if (multiCb) multiCb.checked = false;
        var multiWrap = __reprogQ('reprog_allow_multi_wrap');
        if (multiWrap) {
            multiWrap.style.display = 'none';
            multiWrap.hidden = true;
        }
        var isoEl = __reprogQ('reprog_jambe_isolee');
        if (isoEl) isoEl.value = '0';
        var scopeWrap = __reprogQ('reprog_jambe_scope_wrap');
        if (scopeWrap) scopeWrap.style.display = 'none';
        var casE = __reprogQ('reprog_hub_cas_e_msg');
        if (casE) { casE.style.display = 'none'; casE.textContent = ''; }
        window.__reprogState.tamponcodtr = '';
        window.__reprogState.isTransitTicket = false;
        window.__reprogState.isRetourConfirme = false;
        window.__reprogState.nbrJambes = 1;
        window.__reprogState.jambesExpected = [];
        window.__reprogState.legsVerified = {};
    }

    function __reprogCanOpenChoix() {
        var st = window.__reprogState;
        if (!st.lookup1Done) return false;
        if (st.isTransitTicket && !__reprogAllLegsVerified()) return false;
        return true;
    }

    function __reprogOpenChoixIfReady(dateEl) {
        if (!__reprogCanOpenChoix()) return;
        var ref = __reprogPrixRef();
        var refEl = __reprogQ('prixventeunifie_ref');
        if (refEl) refEl.value = String(ref);
        var px = __reprogQ('prixventeunifie');
        if (px) px.value = String(ref);
        var prixCl = __reprogQ('prixclpunifie');
        if (prixCl) {
            var nJ = window.__reprogState.nbrJambes || 1;
            prixCl.textContent = window.__reprogState.isTransitTicket
                ? ('PRIX TOTAL (' + nJ + ' jambes): ' + ref)
                : ('PRIX: ' + ref);
        }

        // Résumé OD avant choix date / itinéraires.
        var st = window.__reprogState;
        if (!__reprogEnsureNomLigne()) {
            var boxN = __reprogQ('smspunifie');
            var errN = __reprogQ('erreurSmspunifie');
            if (boxN) boxN.style.display = 'block';
            if (errN) errN.textContent = 'Nom de ligne introuvable sur ce ticket : report impossible.';
            return;
        }
        var resume = __reprogQ('reprog_od_resume');
        if (resume) {
            var escHint = '';
            var escNom = (__reprogQ('nom_dest_vente_reprog') || {}).value || st.dest_escale || '';
            if (escNom || st.id_escale) {
                escHint = ' — destination ticket : escale ' + (escNom || 'escale')
                    + ' sur ligne ' + (st.nom_ligne || '—') + ' (conservée)';
            }
            resume.style.display = 'block';
            resume.textContent = (st.isRetourConfirme ? 'Retour confirmé à reporter : ' : 'Parcours à reporter : ')
                + (st.nom_ligne || ((st.gaexp || '—') + ' → ' + (st.gadest || '—')))
                + (st.isTransitTicket && !(parseInt((__reprogQ('reprog_jambe_isolee') || {}).value, 10) > 0)
                    ? (' (transit ' + (st.nbrJambes || '') + ' jambes)')
                    : ' (direct)')
                + escHint
                + '. Ligne commerciale conservée (pas de bascule hub Banfora ↔ Niangoloko).'
                + ' Choisissez une date : heures directs de la gare de report. '
                + 'Case « Multi / correspondances » pour un transit (itinéraire après l’heure).';
        }
        var casE = __reprogQ('reprog_hub_cas_e_msg');
        if (casE) {
            if (st.hubCasEMsg) {
                casE.style.display = 'block';
                casE.textContent = st.hubCasEMsg;
            } else {
                casE.style.display = 'none';
                casE.textContent = '';
            }
        }

        __reprogQ('reprog_choix_wrap').style.display = 'block';
        __reprogSetAncreVisible(false);
        var today = __reprogQ('actueldaterepunifie').value || '';
        if (dateEl) {
            dateEl.min = today;
            dateEl.value = today;
        }
        window.__reprogState.gid = __reprogResolveGareReport();
        var gaReport = window.__reprogState.gid || window.__reprogState.gaexp || '';
        // Chargement : départs gare de report — filtre STRICT nom_ligne (toutes compagnies).
        // Pas de codes gadest/axes dans la recherche programme.
        var qs = [
            'nom_ligne=' + encodeURIComponent(String(window.__reprogState.nom_ligne))
        ];
        if (window.__reprogState.id_escale) {
            qs.push('id_escale=' + encodeURIComponent(String(window.__reprogState.id_escale)));
        }
        if (gaReport) {
            qs.push('gare=' + encodeURIComponent(String(gaReport)));
        }
        __reprogXhrGet(
            window.location.origin + APP_ROOT
                + '/reprogrammes/heures_unifie/'
                + encodeURIComponent(gaReport) + '/'
                + '0/'
                + encodeURIComponent(window.__reprogState.exclude || '0')
                + (qs.length ? ('?' + qs.join('&')) : ''),
            function (data2) {
                window.__reprogState.rows = __reprogRowsArray(data2);
                __reprogOnDateChange();
            }
        );
    }

    function __reprogLookupMode() {
        var modal = __reprogQ('repro-unifie-0');
        var allowTampon = modal && modal.getAttribute('data-allow-tampon') === '1';
        var tamponCb = __reprogQ('mode_tampon_unifie');
        return (allowTampon && tamponCb && tamponCb.checked) ? 'tampon' : 'ticket';
    }

    function __reprogBuildExtraCodeFields(nbrJambes, jambes, verifiedCode) {
        var wrap = __reprogQ('reprog_codes_extra_wrap');
        if (!wrap) return;
        wrap.innerHTML = '';
        if (!nbrJambes || nbrJambes < 2) {
            wrap.style.display = 'none';
            return;
        }
        wrap.style.display = 'block';
        var used = {};
        var baseCode = String(verifiedCode || '').trim();
        used[baseCode.toUpperCase()] = 1;
        var hints = [];
        (jambes || []).forEach(function (j) {
            if (!j) return;
            var ct = String(j.code_ticket || '').trim();
            if (ct && !used[ct.toUpperCase()]) {
                hints.push(ct);
                used[ct.toUpperCase()] = 1;
            }
        });
        // Règle métier : si le 2ᵉ code ressemble au 1ᵉʳ (même code_ticket, cas
        // direct→report transit / confirm transit), proposer base+B / +C / +D.
        // Codes déjà distincts en base : préremplir le vrai code de la jambe (pas +B).
        var bisMap = { 2: 'B', 3: 'C', 4: 'D' };
        var hintIdx = 0;
        for (var leg = 2; leg <= nbrJambes; leg++) {
            var row = document.createElement('div');
            row.className = 'form-row align-items-end reprog-leg-row';
            row.id = 'reprog_leg_row_' + leg;
            var hint = hints[hintIdx] || '';
            var hintIsDistinct = !!hint;
            if (hint) hintIdx++;
            if (!hint && baseCode && bisMap[leg]) {
                hint = baseCode + bisMap[leg];
            }
            var labelExtra = hintIsDistinct
                ? ('code jambe : ' + hint)
                : ('1er code + ' + (bisMap[leg] || 'B'));
            var ph = hint
                ? (hintIsDistinct ? ('ex. ' + hint) : ('ex. ' + hint + ' (1er code + ' + (bisMap[leg] || 'B') + ')'))
                : ('Code de la ' + leg + 'ᵉ jambe');
            row.innerHTML =
                '<div class="form-group col-md-6 mb-2">'
                + '<label class="small mb-0">' + leg + '<sup>e</sup> code (jambe transit) — '
                + labelExtra + '</label>'
                + '<input class="form-control form-control-sm" type="text" id="code_lookup_leg_' + leg
                + '" autocomplete="off" placeholder="' + String(ph).replace(/"/g, '&quot;') + '"'
                + (hint ? (' value="' + String(hint).replace(/"/g, '&quot;') + '"') : '') + '>'
                + '</div>'
                + '<div class="form-group col-md-6 mb-2">'
                + '<span class="btn btn-outline-success btn-sm btn-block" type="button" id="reprogrammer_infos_leg_'
                + leg + '">Vérifier le ' + leg + '<sup>e</sup> code</span>'
                + '<p class="small text-success mb-0 mt-1" id="reprog_leg_ok_' + leg + '" style="display:none">Vérifié</p>'
                + '</div>';
            wrap.appendChild(row);
            (function (legNum) {
                var btn = __reprogQ('reprogrammer_infos_leg_' + legNum);
                if (btn) {
                    btn.onclick = function () {
                        __reprogVerifyExtraLeg(legNum);
                    };
                }
            })(leg);
        }
    }

    /** Compose BOBO-OUAGA + OUAGA-MANGA → BOBO-MANGA (même règle PHP, suffixes cie retirés). */
    function __reprogStripCieSuffix(s) {
        s = String(s || '').trim().toUpperCase();
        if (!s) return '';
        var sufs = ['VIPSD', 'VIP', 'CMTSD', 'CMT', 'CIT', 'CBT', 'ORD', 'EXPRESS', 'STD', 'RAKIETA'];
        var i;
        for (i = 0; i < sufs.length; i++) {
            s = s.replace(new RegExp('_' + sufs[i] + '(?=_|$)', 'g'), '');
        }
        var parts = s.split('-');
        for (i = 0; i < parts.length; i++) {
            var p = String(parts[i] || '').trim();
            var j;
            for (j = 0; j < sufs.length; j++) {
                var suf = sufs[j];
                if (p.length > suf.length && p.slice(-suf.length) === suf) {
                    p = p.slice(0, -suf.length);
                    break;
                }
            }
            parts[i] = p.replace(/_+$/, '');
        }
        return parts.filter(Boolean).join('-').replace(/[_-]+$/, '');
    }

    function __reprogComposeNomLigne(a, b) {
        a = String(a || '').trim();
        b = String(b || '').trim();
        if (!a || !b) return '';
        var p = a.indexOf('-');
        var left = p >= 0 ? a.slice(0, p) : a;
        var p2 = b.lastIndexOf('-');
        var right = p2 >= 0 ? b.slice(p2 + 1) : b;
        left = __reprogStripCieSuffix(left);
        right = __reprogStripCieSuffix(right);
        return (left && right) ? (left + '-' + right) : '';
    }

    /**
     * Tous les cas de report (direct / transit / retour / escale) : nom_ligne obligatoire.
     * Remplit st.nom_ligne depuis lookup, OD transit, ou composition des jambes.
     */
    function __reprogEnsureNomLigne(donnees) {
        var st = window.__reprogState;
        var n = String(st.nom_ligne || '').trim();
        if (!n && donnees) {
            n = String(
                donnees.nom_ligne_od
                || donnees.nom_ligne_parent
                || donnees.nom_ligne
                || donnees.ligne_retour
                || donnees.ligne
                || ''
            ).trim();
        } else if (donnees && donnees.nom_ligne_parent) {
            var parent = String(donnees.nom_ligne_parent).trim();
            var escNom = String(donnees.nom_dest_vente || st.dest_escale || '').trim();
            if (parent && escNom && n && n.indexOf(escNom) !== -1 && n !== parent) {
                n = parent;
            }
        }
        if (!n) {
            var jambes = st.jambesExpected || [];
            if (jambes.length >= 2) {
                n = __reprogComposeNomLigne(
                    (jambes[0] || {}).nom_ligne,
                    (jambes[jambes.length - 1] || {}).nom_ligne
                );
            }
        }
        st.nom_ligne = n;
        return n;
    }

    /** Vraie vente escale (pas le simple libellé d’arrivée d’une jambe). */
    function __reprogIsRealEscale(j) {
        if (!j) return false;
        var idEsc = j.id_escale_vente != null ? String(j.id_escale_vente).trim() : '';
        if (idEsc && idEsc !== '0') return true;
        var codeEsc = String(j.code_gadest_vente || '').trim();
        var gd = String(j.gadest_lg || '').trim();
        if (codeEsc && gd && codeEsc.toUpperCase() !== gd.toUpperCase()) return true;
        var nom = String(j.nom_dest_vente || '').trim();
        if (nom && codeEsc) return true;
        return false;
    }

    function __reprogApplyOdFromLegs() {
        var st = window.__reprogState;
        var jambes = st.jambesExpected || [];
        if (!jambes.length) return;
        var first = jambes[0] || {};
        var last = jambes[jambes.length - 1] || {};
        // OD = noms de gares (BANFORA → OUAGA) ; codes gardés pour les API programmes.
        var ga = first.gaexp_lg || st.gaexp || '';
        var gd = last.gadest_lg || st.gadest || '';
        var nomDep = String(first.nom_gaep || st.nom_gaep || '').trim();
        var nomArr = String(last.nom_gadest || st.nom_gadest || '').trim();
        var realEsc = __reprogIsRealEscale(last);
        var destEscLabel = realEsc
            ? String(last.nom_dest_vente || last.dest_affiche || last.code_gadest_vente || '').trim()
            : '';
        if (realEsc) {
            if (__reprogQ('id_escale_vente_reprog') && last.id_escale_vente) {
                __reprogQ('id_escale_vente_reprog').value = String(last.id_escale_vente);
                st.id_escale = String(last.id_escale_vente);
            }
            if (__reprogQ('code_gadest_vente_reprog')) {
                __reprogQ('code_gadest_vente_reprog').value = last.code_gadest_vente || '';
            }
            if (__reprogQ('nom_dest_vente_reprog')) {
                __reprogQ('nom_dest_vente_reprog').value = last.nom_dest_vente || destEscLabel || '';
            }
            st.dest_escale = destEscLabel || st.dest_escale || '';
        } else {
            st.id_escale = '';
            st.dest_escale = '';
            if (__reprogQ('id_escale_vente_reprog')) __reprogQ('id_escale_vente_reprog').value = '';
            if (__reprogQ('code_gadest_vente_reprog')) __reprogQ('code_gadest_vente_reprog').value = '';
            if (__reprogQ('nom_dest_vente_reprog')) __reprogQ('nom_dest_vente_reprog').value = '';
        }
        // Nom de ligne = catalogue serveur en priorité (jamais coller gares brutes).
        if (jambes.length >= 2) {
            if (!st.nom_ligne || !st.nomLigneOd) {
                var byNames = (nomDep && nomArr)
                    ? (__reprogStripCieSuffix(nomDep) + '-' + __reprogStripCieSuffix(nomArr))
                    : '';
                var composed = byNames || __reprogComposeNomLigne(first.nom_ligne, last.nom_ligne);
                if (composed && !st.nom_ligne) {
                    st.nom_ligne = composed;
                    st.nomLigneOd = composed;
                }
            }
        } else if (!st.nom_ligne) {
            st.nom_ligne = (nomDep && nomArr)
                ? (__reprogStripCieSuffix(nomDep) + '-' + __reprogStripCieSuffix(nomArr))
                : __reprogComposeNomLigne(first.nom_ligne, last.nom_ligne);
        }
        st.nom_gaep = __reprogStripCieSuffix(nomDep) || st.nom_gaep || '';
        st.nom_gadest = __reprogStripCieSuffix(nomArr) || st.nom_gadest || '';
        if (__reprogQ('replignunifie') && st.nom_ligne) {
            __reprogQ('replignunifie').value = st.nom_ligne;
        }
        if (ga && gd) {
            st.gaexp = ga;
            st.gadest = gd;
            st.axe = ga + '-' + gd;
            if (__reprogQ('gaexp_unifie')) __reprogQ('gaexp_unifie').value = ga;
            if (__reprogQ('gadest_unifie')) __reprogQ('gadest_unifie').value = gd;
            if (__reprogQ('axe_unifie')) __reprogQ('axe_unifie').value = st.axe;
            var dirEl = __reprogQ('directionclpunifie');
            if (dirEl) {
                var left = st.nom_gaep || nomDep || ga;
                var right = realEsc && destEscLabel ? ('escale ' + destEscLabel) : (st.nom_gadest || nomArr || gd);
                dirEl.textContent = 'DIRECTION: ' + left + ' → ' + right
                    + (st.nom_ligne ? (' — ' + st.nom_ligne) : '')
                    + ' (transit ' + (st.nbrJambes || jambes.length) + ' jambes)';
            }
        }
    }

    function __reprogApplyOdGlobale(donnees) {
        if (!donnees) return;
        var st = window.__reprogState;
        if (donnees.gaexp_od) st.gaexp = String(donnees.gaexp_od);
        // Prefer parent terminus; never keep escale code as gadest.
        var codeEsc = String(donnees.code_gadest_vente || '').trim();
        var gdOd = donnees.gadest_od ? String(donnees.gadest_od).trim() : '';
        var gdParent = donnees.gadest_lg ? String(donnees.gadest_lg).trim() : '';
        if (gdOd && codeEsc && gdOd.toUpperCase() === codeEsc.toUpperCase() && gdParent) {
            st.gadest = gdParent;
        } else if (gdOd) {
            st.gadest = gdOd;
        } else if (gdParent) {
            st.gadest = gdParent;
        }
        if (donnees.nom_gaep_od) st.nom_gaep = __reprogStripCieSuffix(donnees.nom_gaep_od);
        else if (donnees.nom_gaep) st.nom_gaep = __reprogStripCieSuffix(donnees.nom_gaep);
        if (donnees.nom_gadest_od) st.nom_gadest = __reprogStripCieSuffix(donnees.nom_gadest_od);
        else if (donnees.nom_gadest) st.nom_gadest = __reprogStripCieSuffix(donnees.nom_gadest);
        if (donnees.axe_od && st.gaexp && st.gadest) st.axe = st.gaexp + '-' + st.gadest;
        else if (donnees.axe_od) st.axe = String(donnees.axe_od);
        else if (st.gaexp && st.gadest) st.axe = st.gaexp + '-' + st.gadest;
        // Nom de ligne = catalogue serveur (nom_ligne_od), jamais composition gares.
        if (donnees.nom_ligne_od) {
            st.nom_ligne = String(donnees.nom_ligne_od).trim();
        } else if (donnees.nom_ligne_parent) {
            st.nom_ligne = String(donnees.nom_ligne_parent).trim();
        } else if (donnees.nom_ligne) {
            st.nom_ligne = String(donnees.nom_ligne).trim();
        } else if (st.nom_gaep && st.nom_gadest) {
            st.nom_ligne = st.nom_gaep + '-' + st.nom_gadest;
        }
        if (Array.isArray(donnees.axes_od)) {
            st.axesOd = donnees.axes_od.map(function (a) { return String(a || '').trim(); }).filter(Boolean);
        }
        __reprogEnsureNomLigne(donnees);
        if (__reprogQ('gaexp_unifie')) __reprogQ('gaexp_unifie').value = st.gaexp || '';
        if (__reprogQ('gadest_unifie')) __reprogQ('gadest_unifie').value = st.gadest || '';
        if (__reprogQ('axe_unifie')) __reprogQ('axe_unifie').value = st.axe || '';
        if (__reprogQ('replignunifie') && st.nom_ligne) {
            __reprogQ('replignunifie').value = st.nom_ligne;
        }
    }

    function __reprogAxesQuery() {
        // Reprog : ne jamais filtrer le catalogue par codes d’axes
        // (plusieurs codes = même gare → confusion). Le nom_ligne suffit.
        return '';
    }

    function __reprogVerifyExtraLeg(legNum) {
        var dateEl = __reprogQ('datereprog_unifie');
        var input = __reprogQ('code_lookup_leg_' + legNum);
        var cocl = String((input && input.value) || '').trim();
        if (__reprogQ('smspunifie')) __reprogQ('smspunifie').style.display = 'none';
        if (!window.__reprogState.lookup1Done) {
            alert('Vérifiez d’abord le 1er code.');
            return;
        }
        if (!cocl) {
            alert('Saisissez le ' + legNum + 'ᵉ code.');
            return;
        }
        var code1 = String((__reprogQ('code_lookup_unifie') || {}).value || '').trim();
        if (cocl === code1
            || cocl === String((__reprogQ('codeclient_ticket_unifie') || {}).value || '').trim()
            || cocl === String((__reprogQ('codeticketsunifie') || {}).value || '').trim()) {
            alert('Ce code doit être différent du 1er.');
            return;
        }
        for (var prev = 2; prev < legNum; prev++) {
            if (!window.__reprogState.legsVerified[prev]) {
                alert('Vérifiez d’abord le ' + prev + 'ᵉ code.');
                return;
            }
            var prevVal = String((__reprogQ('code_lookup_leg_' + prev) || {}).value || '').trim();
            if (cocl === prevVal) {
                alert('Code déjà utilisé pour une autre jambe.');
                return;
            }
        }

        __reprogXhrGet(
            window.location.origin + APP_ROOT
                + '/reprogrammes/lookup_unifie?mode=' + encodeURIComponent(__reprogLookupMode())
                + '&code=' + encodeURIComponent(cocl)
                + __reprogSessionGareParam(),
            function (d2) {
                if (__reprogLookupRefused(d2, legNum + 'ᵉ code invalide ou non reprogrammable.')) {
                    return;
                }
                var tr1 = String(window.__reprogState.tamponcodtr || '');
                var tr2 = String(d2.tamponcodtr || '');
                var cl1 = String((__reprogQ('client_idpunifie') || {}).value || '');
                var cl2 = String(d2.id_client_pass || '');
                var sameTr = tr1 && tr2 && tr1 === tr2;
                var sameCl = cl1 && cl2 && cl1 === cl2;
                if (!sameTr && !sameCl) {
                    if (__reprogQ('smspunifie')) __reprogQ('smspunifie').style.display = 'block';
                    if (__reprogQ('erreurSmspunifie')) {
                        __reprogQ('erreurSmspunifie').textContent =
                            'Ce code n’appartient pas au même ticket transit (lien / client).';
                    }
                    return;
                }
                var pass1 = String((__reprogQ('passerpunifie') || {}).value || '');
                var tamp1 = String((__reprogQ('codeticketsunifie') || {}).value || '');
                // Ancre 1ʳᵉ jambe attendue (évite faux « même billet » si le 1er lookup
                // avait renvoyé une jambe N par erreur avant le correctif serveur).
                var j0 = (window.__reprogState.jambesExpected || [])[0];
                if (j0) {
                    if (j0.code_passager) pass1 = String(j0.code_passager);
                    if (j0.tamponcod) tamp1 = String(j0.tamponcod);
                }
                if (String(d2.tamponcod || '') === tamp1
                    || String(d2.code_passager || '') === pass1) {
                    alert('Ce code correspond au même billet que le 1er.');
                    return;
                }

                var elPass = __reprogQ('passerpunifie' + legNum);
                var elTamp = __reprogQ('codeticketsunifie' + legNum);
                var elTick = __reprogQ('codeclient_ticket_unifie' + legNum);
                var elPrix = __reprogQ('prixventeunifie' + legNum);
                if (elPass) elPass.value = d2.code_passager || '';
                if (elTamp) elTamp.value = d2.tamponcod || '';
                if (elTick) elTick.value = d2.code_ticket || '';
                if (elPrix) elPrix.value = d2.prixvente != null ? d2.prixvente : '';
                window.__reprogState.prixLegs[legNum] = d2.prixvente != null ? String(d2.prixvente) : '0';
                if (legNum === 2) {
                    window.__reprogState.prix2 = window.__reprogState.prixLegs[2];
                }
                window.__reprogState.legsVerified[legNum] = true;
                window.__reprogState.lookup2Done = __reprogAllLegsVerified();

                var okEl = __reprogQ('reprog_leg_ok_' + legNum);
                if (okEl) {
                    okEl.style.display = 'block';
                    okEl.textContent = 'OK — ' + (d2.code_ticket || '') + ' / '
                        + (d2.nom_ligne || '') + ' ' + (d2.heure || '');
                }
                var infoExtra = __reprogQ('code2clpunifie');
                if (infoExtra) {
                    infoExtra.style.display = 'block';
                    var parts = [];
                    for (var i = 2; i <= (window.__reprogState.nbrJambes || 2); i++) {
                        if (!window.__reprogState.legsVerified[i]) continue;
                        parts.push(i + 'ᵉ: ' + ((__reprogQ('codeclient_ticket_unifie' + i) || {}).value || ''));
                    }
                    infoExtra.textContent = parts.join(' | ');
                }

                __reprogApplyOdFromLegs();
                // Ne pas écraser l’OD globale avec la ligne de la jambe vérifiée :
                // l’arrivée reste celle de la dernière jambe attendue (jambesExpected).
                if (__reprogAllLegsVerified()) {
                    if (__reprogQ('smspunifie')) __reprogQ('smspunifie').style.display = 'none';
                    __reprogOpenChoixIfReady(dateEl);
                } else {
                    if (__reprogQ('smspunifie')) __reprogQ('smspunifie').style.display = 'block';
                    if (__reprogQ('erreurSmspunifie')) {
                        __reprogQ('erreurSmspunifie').textContent =
                            'Code ' + legNum + ' OK. Vérifiez les codes restants.';
                    }
                }
            }
        );
    }

    function __reprogFilterByDate(dateYmd) {
        var d = String(dateYmd || '').slice(0, 10);
        return __reprogRowsArray(window.__reprogState.rows).filter(function (r) {
            return r && String(r.date_progr || '').slice(0, 10) === d;
        });
    }

    function __reprogFillCompagnies(dateYmd, hhmm, chemins) {
        var sel = __reprogQ('compagniepunifie');
        __reprogResetSelect(sel, 'Choisissez la compagnie');
        __reprogResetSelect(__reprogQ('numsiegepunifie'), 'Choisissez le siège');
        var hh = __reprogHhmm(hhmm);
        var matches = __reprogFilterByDate(dateYmd).filter(function (r) {
            return __reprogHhmm(r.heure) === hh;
        });
        var seen = {};
        matches.forEach(function (row) {
            var cieKey = __reprogRowCieKey(row);
            var key = cieKey + '|' + String(row.code_progr || '');
            if (seen[key]) return;
            seen[key] = 1;
            var opt = document.createElement('option');
            opt.value = row.code_progr + '/' + row.id_ligneheure + '/' + row.typetarif;
            opt.setAttribute('data-compaga', row.id_compaga || '');
            opt.setAttribute('data-cie-key', cieKey);
            opt.setAttribute('data-kind', 'direct');
            opt.setAttribute('data-ligne', row.nom_ligne || '');
            opt.setAttribute('data-heure', __reprogHhmm(row.heure));
            opt.setAttribute('data-date', String(row.date_progr || dateYmd).slice(0, 10));
            opt.textContent = (__reprogCieName(row) || 'Compagnie')
                + ' — direct ' + __reprogHhmm(row.heure);
            sel.add(opt);
        });

        // Compagnies issues des 1ers segments de correspondance (heure sans départ OD).
        var cieSeen = {};
        matches.forEach(function (row) {
            cieSeen[__reprogRowCieKey(row)] = 1;
        });
        __reprogRowsArray(chemins).forEach(function (ch) {
            var etapes = __reprogNormalizeEtapes(ch.etapes || ch.legs);
            if (etapes.length < 2) return;
            var e0 = etapes[0] || {};
            var cieKey = __reprogEtapeCieKey(e0);
            var name = e0.nom_compagnie_arrivee || e0.nom_compagnie || cieKey || 'Correspondance';
            var dedupe = cieKey || name;
            if (!dedupe || cieSeen[dedupe]) return;
            cieSeen[dedupe] = 1;
            var optT = document.createElement('option');
            optT.value = 'corr:' + dedupe;
            optT.setAttribute('data-compaga', cieKey);
            optT.setAttribute('data-cie-key', cieKey);
            optT.setAttribute('data-kind', 'corr');
            optT.textContent = name + ' — correspondance';
            sel.add(optT);
        });

        return matches.length;
    }

    function __reprogCheminsMulti(chemins) {
        return __reprogRowsArray(chemins).filter(function (ch) {
            return __reprogNormalizeEtapes(ch.etapes || ch.legs).length >= 2;
        });
    }

    function __reprogDirectMatchesForCie(dateYmd, hhmm, cieKey, progValue) {
        var hh = __reprogHhmm(hhmm);
        return __reprogFilterByDate(dateYmd).filter(function (r) {
            if (__reprogHhmm(r.heure) !== hh) return false;
            if (progValue && String(r.code_progr + '/' + r.id_ligneheure + '/' + r.typetarif) === String(progValue)) {
                return true;
            }
            if (cieKey && __reprogRowCieKey(r) === String(cieKey)) return true;
            return false;
        });
    }

    function __reprogSetDirectInfo(text) {
        var el = __reprogQ('reprog_direct_info');
        if (el) el.textContent = text || '';
    }

    function __reprogShowDirectExclusive() {
        __reprogHideCorr();
        __reprogShowDirect();
        __reprogQ('reprog_mode_unifie').value = 'direct';
        __reprogQ('reprog_nbr_seg_unifie').value = '0';
        __reprogClearSegPosts();
    }

    function __reprogShowCorrExclusive(chemins, message) {
        __reprogHideDirect();
        __reprogSetDirectInfo('');
        __reprogSetPost('', '', '');
        __reprogFillItineraireSelect(chemins, message);
    }

    /** Affiche l’itinéraire multi sans masquer Heure/siège directs (case Multi). */
    function __reprogShowCorrAlongside(chemins, message) {
        __reprogFillItineraireSelect(chemins, message);
    }

    function __reprogEtapePreferCode(etape) {
        if (!etape) return '';
        return String(
            etape._graphe_code_progr || etape._code_progr || etape.code_progr || ''
        );
    }

    function __reprogLoadSiegesDirect(progValue) {
        var siegeSel = __reprogQ('numsiegepunifie');
        __reprogResetSelect(siegeSel, 'Choisissez le siège');
        var errBox = __reprogQ('erreursiegunifie');
        var errTxt = __reprogQ('erreurSiegeunifie');
        function showErr(msg) {
            if (errBox) errBox.style.display = msg ? 'block' : 'none';
            if (errTxt) errTxt.textContent = msg || '';
        }
        showErr('');
        if (!progValue) return;
        var parts = String(progValue).split('/');
        var selh = parts[0];
        if (!selh) return;
        __reprogQ('programrepunifie').value = selh;

        var root = (typeof APP_ROOT !== 'undefined' && APP_ROOT) ? APP_ROOT : '';
        window.__reprogState._directSiegeLoadId = (window.__reprogState._directSiegeLoadId || 0) + 1;
        var loadId = window.__reprogState._directSiegeLoadId;

        function fillDirectSieges(dattas, err) {
            if (window.__reprogState._directSiegeLoadId !== loadId) return;
            var live = __reprogQ('numsiegepunifie');
            if (!live) return;
            __reprogResetSelect(live, 'Choisissez le siège');
            if (err) {
                showErr('Erreur chargement sièges (' + err + ').');
                return;
            }
            var n = 0;
            __reprogRowsArray(dattas).forEach(function (s) {
                if (!s || s.siege_num == null || s.siege_num === '') return;
                var optS = document.createElement('option');
                optS.value = s.siege_num;
                optS.textContent = s.siege_num;
                live.add(optS);
                n++;
            });
            if (n === 0) {
                showErr('Aucun siège disponible pour ce départ.');
            }
        }

        function loadWithIntervals(i1, i2) {
            if (i1 === '' || i1 == null || i2 === '' || i2 == null) {
                showErr('Intervalles de sièges manquants pour ce programme.');
                return;
            }
            __reprogXhrGet(
                window.location.origin + root + '/programmes/siegdisponibletrans/'
                    + encodeURIComponent(selh) + '/'
                    + encodeURIComponent(i1) + '/'
                    + encodeURIComponent(i2),
                fillDirectSieges
            );
        }

        // Intervalles déjà connus dans heures_unifie → sièges tout de suite.
        var fromRows = __reprogRowsArray(window.__reprogState.rows).filter(function (r) {
            return r && String(r.code_progr) === String(selh);
        })[0];
        if (fromRows && fromRows.intervalle1 != null && fromRows.intervalle2 != null
            && fromRows.intervalle1 !== '' && fromRows.intervalle2 !== '') {
            __reprogSetVal('placevenduunifie', fromRows.intervalle1);
            __reprogSetVal('dplacevenduunifie', fromRows.intervalle2);
            if (fromRows.nom_ligne) __reprogSetVal('replignunifie', fromRows.nom_ligne);
            if (fromRows.heure) __reprogSetVal('repherunifie', fromRows.heure);
            if (fromRows.date_progr) __reprogSetVal('datereprogrammeunifie', fromRows.date_progr);
            if (fromRows.categori) __reprogSetVal('catreprogrammeunifie', fromRows.categori);
            if (fromRows.ident_ligne || fromRows.ligne_id) {
                __reprogSetVal('idreplignunifie', fromRows.ident_ligne || fromRows.ligne_id);
            }
            if (fromRows.id_compaga) __reprogSetVal('compgcfunifie', fromRows.id_compaga);
            __reprogUpdateCieCibleLabel(__reprogCieName(fromRows), fromRows.id_compaga || '');
            loadWithIntervals(fromRows.intervalle1, fromRows.intervalle2);
            return;
        }

        __reprogXhrGet(
            window.location.origin + root + '/reprogrammes/siegdispo/' + encodeURIComponent(selh),
            function (data, errMeta) {
                if (window.__reprogState._directSiegeLoadId !== loadId) return;
                var rows = __reprogRowsArray(data);
                if (!rows.length) {
                    showErr(errMeta
                        ? ('Programme introuvable (' + errMeta + ').')
                        : 'Programme introuvable pour charger les sièges.');
                    return;
                }
                var meta = rows[0];
                var i1 = meta.intervalle1;
                var i2 = meta.intervalle2;
                __reprogSetVal('placevenduunifie', i1 != null ? i1 : '');
                __reprogSetVal('dplacevenduunifie', i2 != null ? i2 : '');
                __reprogSetVal('replignunifie', meta.nom_ligne || '');
                __reprogSetVal('repherunifie', meta.heure || '');
                __reprogSetVal('datereprogrammeunifie', meta.date_progr || '');
                __reprogSetVal('catreprogrammeunifie', meta.categori || '');
                __reprogSetVal('idreplignunifie', meta.ident_ligne || meta.ligne_id || '');
                if (meta.id_compaga) __reprogSetVal('compgcfunifie', meta.id_compaga);
                __reprogUpdateCieCibleLabel(
                    meta.nom_compagnie_arrivee || meta.nom_compagnie || '',
                    meta.id_compaga || ''
                );
                loadWithIntervals(i1, i2);
            }
        );
    }

    function __reprogLoadTransitHours(dateYmd, cb) {
        var st = window.__reprogState;
        if (!st.axe) {
            st.hasTransit = false;
            st.transitHours = [];
            if (cb) cb();
            return;
        }
        var url = window.location.origin + APP_ROOT
            + '/programmes/verifheuresvente/'
            + encodeURIComponent(st.axe) + '/'
            + encodeURIComponent(dateYmd) + '/'
            + encodeURIComponent(st.sgid || '0');
        __reprogXhrGet(url, function (payload) {
            st.hasTransit = !!(payload && payload.has_transit);
            st.transitHours = (payload && payload.heures) ? payload.heures : [];
            if (cb) cb(payload);
        });
    }

    function __reprogSessionGareParam() {
        var g = __reprogResolveGareReport();
        return g ? ('&gare=' + encodeURIComponent(g)) : '';
    }

    function __reprogResolveGareReport() {
        // Gare de session = origine du ticket (contrôle serveur).
        var gCodeEl = document.querySelector('input[name="gareconnect_code"]');
        if (gCodeEl && gCodeEl.value) {
            return String(gCodeEl.value).trim();
        }
        var gEl = document.querySelector('input[name="gareconnect"]');
        if (gEl && gEl.value) {
            return String(gEl.value).trim();
        }
        var st = window.__reprogState;
        return (st.gaexp && String(st.gaexp).trim()) || '';
    }

    /** Nom métier de la gare de report (session), pas le départ du ticket. */
    function __reprogGareReportNom() {
        var nEl = document.querySelector('input[name="gareconnect_nom"]');
        var n = nEl ? String(nEl.value || '').trim() : '';
        if (n) return __reprogStripCieSuffix(n);
        var st = window.__reprogState;
        var gid = __reprogResolveGareReport();
        if (gid && st.gaexp && gid === String(st.gaexp).trim() && st.nom_gaep) {
            return __reprogStripCieSuffix(st.nom_gaep);
        }
        return '';
    }

    /**
     * Ligne recherche transit : gare de REPORT → terminus parent (noms).
     * L’escale n’est jamais une OD catalogue (OUAHIGOUYA-SIKASSO inactive).
     * Ex. Banfora + Ouaga → BANFORA-OUAGA ; escale Sikasso → BANFORA-BAMAKO.
     */
    function __reprogNomLigneReportVersDest() {
        var st = window.__reprogState;
        var reportNom = __reprogGareReportNom();
        var t = __reprogDestTargets();
        var ticketNom = String(st.nom_ligne || st.nomLigneOd || t.nomLigne || '').trim();
        var originNom = __reprogStripCieSuffix(st.nom_gaep || '');
        var dest = t.destNom || '';
        var escNom = t.escNom || '';
        // Ligne catalogue parent (jamais l’OD escale inactive OUAHIGOUYA-SIKASSO).
        var parentNom = String(st.nomLigneOd || ticketNom || '').trim();
        if (escNom && parentNom && parentNom.indexOf(escNom) !== -1 && dest) {
            parentNom = (originNom || reportNom || '') ? ((originNom || reportNom) + '-' + dest) : parentNom;
        }
        // Même gare que le départ du ticket : conserver la ligne commerciale parent.
        if (parentNom && reportNom && originNom && reportNom === originNom) {
            return parentNom;
        }
        if (reportNom && dest) {
            return reportNom + '-' + dest;
        }
        return parentNom || ticketNom;
    }

    /** Query commune verifchemins reprog : ligne parent + escale éventuelle. */
    function __reprogVerifcheminsQuery(nomLigne) {
        var st = window.__reprogState;
        var nom = String(nomLigne || __reprogNomLigneReportVersDest() || st.nom_ligne || '').trim();
        var qs = 'reprog=1';
        if (nom) qs += '&nom_ligne=' + encodeURIComponent(nom);
        if (st.id_escale) qs += '&id_escale=' + encodeURIComponent(String(st.id_escale));
        if (st.gid) qs += '&gare=' + encodeURIComponent(String(st.gid));
        return qs;
    }

    // Alias historique
    function __reprogResolveGareDepart() {
        return __reprogResolveGareReport();
    }

    function __reprogAxeDepuisGareReport() {
        var st = window.__reprogState;
        var gare = __reprogResolveGareReport();
        var dest = (st.gadest && String(st.gadest).trim()) || '';
        if (gare && dest) {
            return gare + '-' + dest;
        }
        return st.axe || '';
    }

    function __reprogEtapeCodeGaexp(et) {
        if (!et) return '';
        return String(
            et.code_gaexp || et.gaexp_lg || et.gaexp || et.depart_code || ''
        ).trim();
    }

    function __reprogEtapeCodeGadest(et) {
        if (!et) return '';
        return String(
            et.code_gadest || et.gadest_lg || et.gadest || et.arrive_code || ''
        ).trim();
    }

    /** Rejette les chemins contre-sens ou qui n’atteignent pas la destination ticket. */
    function __reprogCheminSensOk(ch) {
        var st = window.__reprogState;
        // Gare d’opération = report (session) en multi ; sinon départ ticket.
        var gareNom = __reprogStripCieSuffix(
            (st.multiMode ? __reprogGareReportNom() : '') || st.nom_gaep || ''
        );
        var destNom = __reprogStripCieSuffix(st.nom_gadest || '');
        var escNom = __reprogStripCieSuffix(
            st.dest_escale
            || ((__reprogQ('nom_dest_vente_reprog') || {}).value || '')
            || ''
        );
        var et = __reprogNormalizeEtapes(ch && (ch.etapes || ch.legs));
        if (!et.length) return false;
        var first = et[0];
        var last = et[et.length - 1];
        var firstDepNom = __reprogStripCieSuffix(
            (first && (first.nom_gaep || first.depart_itine || first.depart || '')) || ''
        );
        var firstArrNom = __reprogStripCieSuffix(
            (first && (first.nom_gadest || first.arrive_itine || first.arrivee || '')) || ''
        );
        var lastNom = __reprogStripCieSuffix(
            (last && (last.nom_gadest || last.arrive_itine || last.arrivee || '')) || ''
        );
        // Contre-sens : 1ʳᵉ jambe part de la destination (terminus ou escale).
        if (destNom && firstDepNom && firstDepNom === destNom) return false;
        if (escNom && firstDepNom && firstDepNom === escNom) return false;
        // Contre-sens / boucle : 1ʳᵉ jambe arrive à la gare de report.
        if (gareNom && firstArrNom && firstArrNom === gareNom) return false;
        // Dernière jambe ne doit pas revenir à la gare de report.
        if (gareNom && lastNom && lastNom === gareNom && et.length >= 2) return false;
        // Atteindre destination : nom terminus OU nom escale.
        // Repli nom_ligne (hub_lie sans nom_gadest : BOBO-OUAGA → OUAGA).
        if (destNom || escNom) {
            if (destNom && lastNom && lastNom === destNom) return true;
            if (escNom && lastNom && lastNom === escNom) return true;
            var lnLast = __reprogStripCieSuffix(
                (last && (last.nom_ligne || last.nom_itineraires)) || ''
            );
            if (!lnLast && first) {
                lnLast = __reprogStripCieSuffix(first.nom_ligne || first.nom_itineraires || '');
            }
            if (destNom && lnLast && lnLast.slice(-(destNom.length + 1)) === '-' + destNom) {
                return true;
            }
            if (escNom && lnLast && lnLast.slice(-(escNom.length + 1)) === '-' + escNom) {
                return true;
            }
            if (!lastNom && !lnLast) return false;
            return false;
        }
        return true;
    }

    function __reprogNeedsItineraireSelect() {
        var st = window.__reprogState;
        var iso = parseInt(st.jambeIsolee, 10) || 0;
        // Report global d’un transit : l’itinéraire (direct ou multi) est obligatoire.
        // Le « périmètre » ne fait que choisir quelles jambes ; il ne remplace pas l’itinéraire.
        return !!(st.isTransitTicket && iso <= 0 && (st.nbrJambes || 0) >= 2);
    }

    function __reprogFetchChemins(dateYmd, hhmm, after, forceEvenIfDirect, nomLigneOverride) {
        var st = window.__reprogState;
        st.gid = __reprogResolveGareReport();
        var nomSearch = String(nomLigneOverride || '').trim();
        if (!nomSearch) {
            if (st.multiMode) {
                nomSearch = __reprogNomLigneReportVersDest() || String(st.nom_ligne || '').trim();
            } else {
                nomSearch = String(st.nom_ligne || '').trim();
            }
        }
        if (!nomSearch) {
            if (!__reprogEnsureNomLigne()) {
                if (typeof after === 'function') after([]);
                return;
            }
            nomSearch = String(st.nom_ligne || '').trim();
        }
        var hasDirectDate = __reprogFilterByDate(dateYmd).some(function (r) {
            if (!r) return false;
            if (String(r.slot_kind || '') === 'multi') return false;
            if (r.is_od_direct === false || r.is_od_direct === 0 || r.is_od_direct === '0') return false;
            return !!r.code_progr;
        });
        if (hasDirectDate && !forceEvenIfDirect) {
            st.chemins = [];
            if (after) after([]);
            return;
        }
        var axeSearch = __reprogAxeDepuisGareReport() || st.axe;
        var force = (forceEvenIfDirect || !hasDirectDate) ? '1' : '0';
        var url = window.location.origin + APP_ROOT
            + '/programmes/verifchemins/'
            + encodeURIComponent(axeSearch) + '/'
            + encodeURIComponent(dateYmd) + '/'
            + '0/' + force + '?' + __reprogVerifcheminsQuery(nomSearch);
        var hh = __reprogHhmm(hhmm);
        if (hh) {
            url += '&heure=' + encodeURIComponent(hh);
        }
        __reprogXhrGet(url, function (payload) {
            var chemins = [];
            if (payload) {
                if (Array.isArray(payload.chemins)) chemins = payload.chemins;
                else if (Array.isArray(payload)) chemins = payload;
                else if (payload.chemins) chemins = __reprogRowsArray(payload.chemins);
            }
            function prioR(c) {
                if (!c) return -1;
                if (typeof c.priority === 'number') return c.priority;
                var s = c.source || '';
                if (s === 'hub_lie') return 100;
                if (s === 'programmes') return 80;
                if (s === 'programmes_aval') return 70;
                if (s === 'graphe_gare' || s === 'gare_composition') return 60;
                if (s === 'graphe') return 40;
                if (s === 'declaratif' || s === 'graphe_declaratif') return 20;
                return 30;
            }
            var allowOneLeg = !!forceEvenIfDirect || !!st.multiMode;
            chemins = chemins.filter(function (c) {
                if (!c) return false;
                if (c.source === 'declaratif') return false;
                var et = __reprogNormalizeEtapes(c.etapes || c.legs);
                if (!et.length) return false;
                if (!allowOneLeg && et.length < 2) return false;
                return __reprogCheminSensOk(c) && __reprogCheminAtteintDest(c);
            });
            chemins.sort(function (a, b) {
                var pa = prioR(a);
                var pb = prioR(b);
                if (pa !== pb) return pb - pa;
                var na = (a.nb_jambes || (__reprogNormalizeEtapes(a.etapes || a.legs).length) || 99);
                var nb = (b.nb_jambes || (__reprogNormalizeEtapes(b.etapes || b.legs).length) || 99);
                if (na !== nb) return na - nb;
                return (b.score || 0) - (a.score || 0);
            });
            st.chemins = chemins;
            if (after) after(chemins);
        });
    }

    function __reprogDirectKey(et0) {
        if (!et0) return '';
        var cp = et0.code_progr || et0._code_progr || et0._graphe_code_progr || '';
        if (cp) return 'p:' + String(cp);
        var lh = et0.id_ligneheure || et0._id_ligneheure || et0.id_heur || '';
        if (lh) return 'h:' + String(lh);
        return '';
    }

    function __reprogDirectsAsChemins(dateYmd) {
        return __reprogFilterByDate(dateYmd).filter(function (row) {
            if (!row || !row.code_progr) return false;
            var kind = String(row.slot_kind || '').trim();
            if (kind === 'multi') return false;
            if (row.is_od_direct === false || row.is_od_direct === 0 || row.is_od_direct === '0') {
                return false;
            }
            return true;
        }).map(function (row, idx) {
            var hh = __reprogHhmm(row.heure);
            var cie = __reprogCieName(row) || 'Compagnie';
            var nom = row.nom_ligne || '';
            return {
                source: 'direct',
                id: 'direct-' + idx + '-' + (row.code_progr || ''),
                label: (nom ? (nom + ' — ') : 'Direct — ') + cie + ' — ' + hh + ' (1 jambe)',
                etapes: [{
                    code_itineraires: row.ident_ligne || row.ligne_id || '',
                    nom_ligne: nom,
                    nom_itineraires: nom,
                    code_gaexp: row.gaexp_lg || '',
                    gaexp_lg: row.gaexp_lg || '',
                    id_compaga: row.id_compaga || '',
                    heure: row.heure || hh,
                    code_gadest: row.code_gadest || row.gadest_lg || '',
                    gadest_lg: row.gadest_lg || '',
                    typetarif: row.typetarif,
                    categori: row.categori || '',
                    code_progr: row.code_progr || '',
                    _code_progr: row.code_progr || '',
                    _id_ligneheure: row.id_ligneheure || '',
                    id_ligneheure: row.id_ligneheure || '',
                    intervalle1: row.intervalle1,
                    intervalle2: row.intervalle2,
                    date_progr: row.date_progr || dateYmd,
                    prix: row.prix
                }]
            };
        });
    }

    function __reprogMergeItineraires(directs, chemins, allowBoth) {
        // Double choix report : directs + correspondances (allowBoth=true).
        // Les directs issus de heures_unifie (source=direct / 1 jambe) sont
        // déjà filtrés par nom_ligne côté serveur.
        var out = [];
        var seenDirectKey = {};
        var directList = __reprogRowsArray(directs).filter(function (ch) {
            if (!ch) return false;
            var et = __reprogNormalizeEtapes(ch.etapes || ch.legs);
            if (ch.source === 'direct' || et.length === 1) return true;
            return __reprogCheminSensOk(ch);
        });
        directList.forEach(function (ch) {
            var et = __reprogNormalizeEtapes(ch.etapes || ch.legs);
            var k = et.length === 1 ? __reprogDirectKey(et[0]) : '';
            if (k) seenDirectKey[k] = true;
            out.push(ch);
        });
        if (out.length > 0 && !allowBoth) {
            return out;
        }
        __reprogRowsArray(chemins).forEach(function (ch) {
            if (!ch) return;
            if (ch.source === 'declaratif') return;
            if (!__reprogCheminSensOk(ch)) return;
            var et = __reprogNormalizeEtapes(ch.etapes || ch.legs);
            if (et.length === 1) {
                var k = __reprogDirectKey(et[0]);
                if (k && seenDirectKey[k]) return;
                if (!k && out.length) return;
                if (k) seenDirectKey[k] = true;
                out.push(ch);
                return;
            }
            if (et.length >= 2) {
                out.push(ch);
            }
        });
        return out;
    }

    function __reprogAllowMultiChecked() {
        var el = __reprogQ('reprog_allow_multi');
        return !!(el && el.checked);
    }

    function __reprogSyncAllowMultiWrap(hasDirect, hasMultiSlots) {
        var wrap = __reprogQ('reprog_allow_multi_wrap');
        var cb = __reprogQ('reprog_allow_multi');
        if (!wrap) return;
        // Visible dès qu’il y a des directs : cocher active le transit directionnel.
        var show = !!(hasDirect && (hasMultiSlots || hasDirect));
        wrap.style.display = show ? '' : 'none';
        wrap.hidden = !show;
        wrap.setAttribute('aria-hidden', show ? 'false' : 'true');
        if (!show && cb) {
            cb.checked = false;
            cb.tabIndex = -1;
        } else if (cb) {
            cb.tabIndex = 0;
        }
    }

    /** Destination ticket (noms) après vérif codes — pas de codes gare. */
    function __reprogDestTargets() {
        var st = window.__reprogState;
        return {
            destNom: __reprogStripCieSuffix(st.nom_gadest || ''),
            escNom: __reprogStripCieSuffix(
                st.dest_escale
                || ((__reprogQ('nom_dest_vente_reprog') || {}).value || '')
                || ''
            ),
            nomLigne: String(st.nom_ligne || st.nomLigneOd || '').trim()
        };
    }

    function __reprogEtapeArrNom(et) {
        if (!et) return '';
        return __reprogStripCieSuffix(
            et.nom_gadest || et.arrive_itine || et.arrivee || ''
        );
    }

    function __reprogEtapeDepNom(et) {
        if (!et) return '';
        return __reprogStripCieSuffix(
            et.nom_gaep || et.depart_itine || et.depart || ''
        );
    }

    function __reprogEtapeHeureStr(et) {
        if (!et) return '';
        return __reprogHhmm(et.heure || et._graphe_heure || et.heure_depart || '');
    }

    function __reprogCheminAtteintDest(ch) {
        var t = __reprogDestTargets();
        var et = __reprogNormalizeEtapes(ch && (ch.etapes || ch.legs));
        if (!et.length) return false;
        var last = et[et.length - 1];
        var lastNom = __reprogEtapeArrNom(last);
        if (t.destNom && lastNom && lastNom === t.destNom) return true;
        if (t.escNom && lastNom && lastNom === t.escNom) return true;
        // Repli : nom de ligne se termine par la destination (BANFORA-OUAGA → OUAGA).
        var ln = __reprogStripCieSuffix(
            (last && (last.nom_ligne || last.nom_itineraires)) || (ch && ch.label) || ''
        );
        if (!ln && et[0]) {
            ln = __reprogStripCieSuffix(et[0].nom_ligne || et[0].nom_itineraires || '');
        }
        if (ln && t.destNom && ln.slice(-(t.destNom.length + 1)) === '-' + t.destNom) return true;
        if (ln && t.escNom && ln.slice(-(t.escNom.length + 1)) === '-' + t.escNom) return true;
        return false;
    }

    /**
     * Transit vers la destination du ticket (direction vérifiée).
     * Multi coché : priorise les multi-jambes (ex. Banfora→Bobo→Ouaga).
     * 1 jambe acceptée si elle part de la gare de report et atteint la dest
     * (même si nom_ligne = ticket, ex. report Banfora sur billet BANFORA-OUAGA).
     */
    function __reprogFilterTransitVersDest(chemins) {
        var t = __reprogDestTargets();
        var st = window.__reprogState;
        var reportNom = __reprogGareReportNom();
        return __reprogRowsArray(chemins).filter(function (ch) {
            if (!ch || ch.source === 'declaratif') return false;
            if (!__reprogCheminSensOk(ch)) return false;
            if (!__reprogCheminAtteintDest(ch)) return false;
            var et = __reprogNormalizeEtapes(ch.etapes || ch.legs);
            if (et.length >= 2) return true;
            if (et.length === 1) {
                // Mode multi : on garde aussi un direct report→dest s’il existe
                // (complète les correspondances via hub, ne les remplace pas).
                if (st.multiMode) {
                    var dep = __reprogEtapeDepNom(et[0]);
                    if (reportNom && dep && dep !== reportNom) return false;
                    return true;
                }
                var ln = __reprogStripCieSuffix(
                    et[0].nom_ligne || et[0].nom_itineraires || ''
                );
                var ticketNom = __reprogStripCieSuffix(t.nomLigne);
                return !!(ln && ticketNom && ln !== ticketNom);
            }
            return false;
        });
    }

    function __reprogTransitPrio(ch) {
        if (!ch) return -1;
        if (typeof ch.priority === 'number') return ch.priority;
        var s = ch.source || '';
        if (s === 'hub_lie') return 100;
        if (s === 'programmes') return 80;
        if (s === 'programmes_aval') return 70;
        if (s === 'graphe_gare' || s === 'gare_composition') return 60;
        if (s === 'graphe') return 40;
        return 30;
    }

    /** Un seul itinéraire transit (meilleur pour l’heure / la date). */
    function __reprogPickUniqueTransit(chemins, hhmm) {
        var hh = __reprogHhmm(hhmm || '');
        var list = __reprogRowsArray(chemins).filter(function (ch) {
            if (!ch) return false;
            if (!hh) return true;
            var et = __reprogNormalizeEtapes(ch.etapes || ch.legs);
            return __reprogEtapeHeureStr(et[0]) === hh;
        });
        list.sort(function (a, b) {
            var pa = __reprogTransitPrio(a);
            var pb = __reprogTransitPrio(b);
            if (pa !== pb) return pb - pa;
            var na = __reprogNormalizeEtapes(a.etapes || a.legs).length || 99;
            var nb = __reprogNormalizeEtapes(b.etapes || b.legs).length || 99;
            if (na !== nb) return na - nb;
            return (b.score || 0) - (a.score || 0);
        });
        return list.length ? list[0] : null;
    }

    /** Clé 1ʳᵉ jambe = programme de départ (gare de report) ou heure. */
    function __reprogFirstLegKey(ch) {
        var et = __reprogNormalizeEtapes(ch && (ch.etapes || ch.legs));
        if (!et.length) return '';
        var e0 = et[0];
        var cp = String(e0.code_progr || e0._code_progr || e0._graphe_code_progr || '').trim();
        if (cp) return 'p:' + cp;
        var hh = __reprogEtapeHeureStr(e0);
        var ln = __reprogStripCieSuffix(e0.nom_ligne || e0.nom_itineraires || '');
        return hh ? ('h:' + hh + '|' + ln) : '';
    }

    function __reprogFirstLegHour(ch) {
        var et = __reprogNormalizeEtapes(ch && (ch.etapes || ch.legs));
        return et.length ? __reprogEtapeHeureStr(et[0]) : '';
    }

    function __reprogFirstLegCode(ch) {
        var et = __reprogNormalizeEtapes(ch && (ch.etapes || ch.legs));
        if (!et.length) return '';
        return String(et[0].code_progr || et[0]._code_progr || et[0]._graphe_code_progr || '').trim();
    }

    /**
     * Même ancre de départ gare de report : même programme 1ʳᵉ jambe, sinon même heure.
     * (Les chemins à + de segments partent souvent du même créneau, pas du même code_progr.)
     */
    function __reprogSameDepartAncre(baseCh, ch) {
        var hhB = __reprogFirstLegHour(baseCh);
        var hhC = __reprogFirstLegHour(ch);
        if (!hhB || !hhC || hhB !== hhC) return false;
        var cpB = __reprogFirstLegCode(baseCh);
        var cpC = __reprogFirstLegCode(ch);
        if (cpB && cpC && cpB === cpC) return true;
        // Même heure depuis la gare de report (créneau choisi) suffit.
        return true;
    }

    function __reprogCheminSig(ch) {
        var et = __reprogNormalizeEtapes(ch && (ch.etapes || ch.legs));
        return et.map(function (e) {
            return (e.code_progr || e._code_progr || e.nom_ligne || e.nom_itineraires || '')
                + '@' + __reprogEtapeHeureStr(e);
        }).join('>');
    }

    function __reprogSetPlusItinVisible(show) {
        var btn = __reprogQ('corr_unifie_plus');
        var hint = __reprogQ('corr_unifie_plus_hint');
        if (btn) {
            btn.style.display = show ? 'inline-block' : 'none';
            btn.disabled = false;
        }
        if (hint) hint.style.display = show ? 'block' : 'none';
    }

    /**
     * Autres chemins : même créneau / programme de départ gare de report,
     * plus de segments (pool = transitChemins déjà filtrés dest / sens).
     */
    function __reprogAltTransitsPlusSeg(baseCh) {
        var st = window.__reprogState || {};
        var baseN = __reprogNormalizeEtapes(baseCh && (baseCh.etapes || baseCh.legs)).length || 0;
        if (baseN < 1) return [];
        var baseSig = __reprogCheminSig(baseCh);
        var pool = __reprogRowsArray(st.transitChemins);
        if (!pool.length) pool = __reprogRowsArray(st.chemins);
        return pool.filter(function (ch) {
            if (!ch || !__reprogCheminSensOk(ch)) return false;
            if (!__reprogSameDepartAncre(baseCh, ch)) return false;
            var n = __reprogNormalizeEtapes(ch.etapes || ch.legs).length || 0;
            if (n <= baseN) return false;
            if (__reprogCheminSig(ch) === baseSig) return false;
            return true;
        }).sort(function (a, b) {
            var na = __reprogNormalizeEtapes(a.etapes || a.legs).length || 99;
            var nb = __reprogNormalizeEtapes(b.etapes || b.legs).length || 99;
            if (na !== nb) return na - nb;
            // Préférer même code_progr 1ʳᵉ jambe
            var cpB = __reprogFirstLegCode(baseCh);
            var aSame = cpB && __reprogFirstLegCode(a) === cpB ? 0 : 1;
            var bSame = cpB && __reprogFirstLegCode(b) === cpB ? 0 : 1;
            if (aSame !== bSame) return aSame - bSame;
            return (__reprogTransitPrio(b) || 0) - (__reprogTransitPrio(a) || 0);
        });
    }

    function __reprogRefreshPlusItinBtn() {
        var st = window.__reprogState || {};
        if (st.itinerairesExpanded) {
            __reprogSetPlusItinVisible(false);
            return;
        }
        var wrap = __reprogQ('corr_unifie_wrap');
        var wrapVisible = !!(wrap && wrap.style.display !== 'none');
        var base = st.uniqueTransit;
        if (!base) {
            var sel = __reprogQ('corr_unifie_select');
            if (sel && sel.value !== '' && st.chemins && st.chemins[parseInt(sel.value, 10)]) {
                base = st.chemins[parseInt(sel.value, 10)];
            }
        }
        // Toujours visible dès qu’un itinéraire transit est proposé (multi),
        // même s’il n’y a pas encore d’alt connue — le clic raffraîchit / informe.
        var show = !!(wrapVisible && base && (st.mode === 'transit' || st.multiMode));
        __reprogSetPlusItinVisible(show);
        var btn = __reprogQ('corr_unifie_plus');
        if (btn && show) {
            var nAlt = __reprogAltTransitsPlusSeg(base).length;
            btn.title = nAlt > 0
                ? ('Charger ' + nAlt + ' autre(s) itinéraire(s) avec plus de segments')
                : 'Chercher un itinéraire avec plus de segments (même départ gare de report)';
        }
    }

    /** Charge dans le select les itinéraires à plus de segments (même départ). */
    function __reprogOnPlusItineraire() {
        var st = window.__reprogState || {};
        var sel = __reprogQ('corr_unifie_select');
        var msg = __reprogQ('corr_unifie_msg');
        var base = st.uniqueTransit;
        if (!base && sel && sel.value !== '' && st.chemins) {
            base = st.chemins[parseInt(sel.value, 10)];
        }
        if (!base) return;

        function applyMerged(alts) {
            if (!alts || !alts.length) {
                if (msg) {
                    msg.textContent = 'Aucun itinéraire avec plus de segments trouvé '
                        + '(autres heures aux gares de correspondance → destination).';
                }
                __reprogRefreshPlusItinBtn();
                return;
            }
            // Dédupliquer
            var seen = {};
            var clean = [];
            alts.forEach(function (ch) {
                var sig = __reprogCheminSig(ch);
                if (!sig || seen[sig]) return;
                seen[sig] = 1;
                clean.push(ch);
            });
            var merged = [base].concat(clean);
            st.itinerairesExpanded = true;
            st.uniqueTransit = base;
            st.transitChemins = (st.transitChemins || []).concat(clean);
            __reprogFillItineraireSelect(
                merged,
                'Itinéraires à plus de segments — même départ gare de report, '
                    + 'via d’autres heures aux correspondances'
            );
            if (sel) {
                sel.selectedIndex = 1;
                __reprogFireChange(sel);
            }
            __reprogSetPlusItinVisible(false);
        }

        if (msg) {
            msg.textContent = 'Recherche d’itinéraires à plus de segments '
                + '(autres heures aux gares de correspondance)…';
        }
        var dateEl = __reprogQ('datereprog_unifie');
        var dateYmd = dateEl ? dateEl.value : '';

        // 1) Alts déjà en mémoire (même créneau, + de segs)
        var mem = __reprogAltTransitsPlusSeg(base);
        // 2) Construire via hubs : 1ʳᵉ jambe figée, autres heures à la 1ʳᵉ corr. ≠ direct dest
        __reprogBuildLongerViaCorrespondances(base, dateYmd, function (built) {
            var all = mem.concat(__reprogRowsArray(built));
            applyMerged(all);
        });
    }

    function __reprogFetchHeuresGare(gaCode, nomLigne, dateYmd, multi, cb) {
        if (!gaCode || !nomLigne || !dateYmd) {
            if (typeof cb === 'function') cb([]);
            return;
        }
        var qs = [
            'nom_ligne=' + encodeURIComponent(String(nomLigne)),
            'date=' + encodeURIComponent(String(dateYmd).slice(0, 10)),
            'gare=' + encodeURIComponent(String(gaCode))
        ];
        if (multi) qs.push('multi=1');
        __reprogXhrGet(
            window.location.origin + APP_ROOT
                + '/reprogrammes/heures_unifie/'
                + encodeURIComponent(String(gaCode)) + '/0/0?'
                + qs.join('&'),
            function (payload) {
                if (typeof cb === 'function') cb(__reprogRowsArray(payload));
            }
        );
    }

    function __reprogRowToEtape(row, dateYmd, depNomFallback) {
        if (!row) return null;
        var hh = __reprogHhmm(row.heure);
        var d = String(row.date_progr || dateYmd || '').slice(0, 10);
        var ln = __reprogStripCieSuffix(row.nom_ligne || '');
        return {
            code_itineraires: row.ident_ligne || row.ligne_id || '',
            nom_ligne: ln,
            nom_itineraires: ln,
            code_gaexp: row.gaexp_lg || '',
            gaexp_lg: row.gaexp_lg || '',
            nom_gaep: row.nom_gaep || depNomFallback || '',
            id_compaga: row.id_compaga || '',
            heure: row.heure || hh,
            code_gadest: row.gadest_lg || row.code_gadest || '',
            gadest_lg: row.gadest_lg || '',
            nom_gadest: row.nom_gadest || '',
            nom_compagnie_arrivee: row.nom_compagnie_arrivee || __reprogCieName(row) || '',
            typetarif: row.typetarif,
            categori: row.categori || '',
            code_progr: row.code_progr || '',
            _code_progr: row.code_progr || '',
            _id_ligneheure: row.id_ligneheure || '',
            id_ligneheure: row.id_ligneheure || '',
            intervalle1: row.intervalle1,
            intervalle2: row.intervalle2,
            date_progr: d,
            _graphe_date_progr: d
        };
    }

    /** Minutes depuis minuit pour comparer enchaînement des jambes. */
    function __reprogHhmmToMin(hhmm) {
        var h = __reprogHhmm(hhmm || '');
        if (!h || h.indexOf(':') < 0) return -1;
        var p = h.split(':');
        return (parseInt(p[0], 10) || 0) * 60 + (parseInt(p[1], 10) || 0);
    }

    /** True si heureB est au moins margeMin après heureA (même jour ; sinon dateB > dateA). */
    function __reprogHeureApres(hhA, dateA, hhB, dateB, margeMin) {
        margeMin = typeof margeMin === 'number' ? margeMin : 30;
        var dA = String(dateA || '').slice(0, 10);
        var dB = String(dateB || '').slice(0, 10);
        if (dA && dB && dB > dA) return true;
        if (dA && dB && dB < dA) return false;
        var mA = __reprogHhmmToMin(hhA);
        var mB = __reprogHhmmToMin(hhB);
        if (mA < 0 || mB < 0) return true;
        return mB >= mA + margeMin;
    }

    function __reprogRowAtteintDest(row, destNom, escNom) {
        if (!row) return false;
        var arr = __reprogStripCieSuffix(row.nom_gadest || '');
        var ln = __reprogStripCieSuffix(row.nom_ligne || '');
        if (destNom && arr && arr === destNom) return true;
        if (escNom && arr && arr === escNom) return true;
        if (destNom && ln && ln.slice(-(destNom.length + 1)) === '-' + destNom) return true;
        if (escNom && ln && ln.slice(-(escNom.length + 1)) === '-' + escNom) return true;
        return false;
    }

    /**
     * Construit des chemins plus longs : 1ʳᵉ jambe = départ gare de report figé,
     * puis à la 1ʳᵉ gare de correspondance d’autres heures (≠ direct destination)
     * vers une 2ᵉ correspondance, puis suite vers la destination.
     */
    function __reprogBuildLongerViaCorrespondances(baseCh, dateYmd, done) {
        var et = __reprogNormalizeEtapes(baseCh && (baseCh.etapes || baseCh.legs));
        var baseN = et.length;
        if (!et.length || !dateYmd) {
            if (typeof done === 'function') done([]);
            return;
        }
        var leg0 = et[0];
        var hubGare = String(leg0.code_gadest || leg0.gadest_lg || '').trim();
        var hubNom = __reprogEtapeArrNom(leg0);
        // Repli nom_ligne 1ʳᵉ jambe : BANFORA-BOBO → BOBO
        if (!hubNom) {
            var ln0 = __reprogStripCieSuffix(leg0.nom_ligne || leg0.nom_itineraires || '');
            if (ln0.indexOf('-') !== -1) {
                hubNom = __reprogStripCieSuffix(ln0.split('-').slice(1).join('-'));
            }
        }
        var t = __reprogDestTargets();
        // Itinéraire = terminus parent ; l’escale reste le libellé passager.
        var destNom = t.destNom || t.escNom || '';
        var escNom = t.escNom || '';
        var reportNom = __reprogGareReportNom();
        var hh0 = __reprogEtapeHeureStr(leg0);
        var date0 = String(leg0.date_progr || leg0._graphe_date_progr || dateYmd).slice(0, 10);

        if (!hubGare || !hubNom || !destNom) {
            if (typeof done === 'function') done([]);
            return;
        }

        var hubOd = hubNom + '-' + destNom;

        // Cas 1 jambe (direct report→dest) : chercher Report→Hub→Dest (+ segs)
        // en partant des programmes multi de la gare de report.
        if (baseN <= 1 || (destNom && hubNom === destNom)) {
            var reportGare = __reprogResolveGareReport() || String(leg0.code_gaexp || leg0.gaexp_lg || '').trim();
            var reportOd = (reportNom || __reprogEtapeDepNom(leg0) || '') + '-' + destNom;
            if (!reportGare || !reportOd || reportOd.charAt(0) === '-') {
                if (typeof done === 'function') done([]);
                return;
            }
            __reprogFetchHeuresGare(reportGare, reportOd, dateYmd, true, function (rowsRep) {
                var versHub = __reprogRowsArray(rowsRep).filter(function (row) {
                    if (!row || !row.code_progr) return false;
                    if (__reprogRowAtteintDest(row, destNom, escNom)) return false;
                    var arr = __reprogStripCieSuffix(row.nom_gadest || '');
                    if (reportNom && arr === reportNom) return false;
                    return true;
                }).slice(0, 12);
                if (!versHub.length) {
                    if (typeof done === 'function') done([]);
                    return;
                }
                var alts1 = [];
                var pending1 = versHub.length;
                function oneDone1() {
                    pending1 -= 1;
                    if (pending1 > 0) return;
                    var longer = alts1.filter(function (ch) {
                        var n = __reprogNormalizeEtapes(ch.etapes || ch.legs).length;
                        return n > baseN && __reprogCheminSensOk(ch) && __reprogCheminAtteintDest(ch);
                    });
                    if (typeof done === 'function') done(longer);
                }
                versHub.forEach(function (rowH) {
                    var hGare = String(rowH.gadest_lg || rowH.code_gadest || '').trim();
                    var hNom = __reprogStripCieSuffix(rowH.nom_gadest || '');
                    var legA = __reprogRowToEtape(rowH, dateYmd, reportNom);
                    if (!hGare || !hNom || !legA) {
                        oneDone1();
                        return;
                    }
                    __reprogFetchHeuresGare(hGare, hNom + '-' + destNom, dateYmd, true, function (rowsD) {
                        var destR = __reprogRowsArray(rowsD).filter(function (r) {
                            if (!__reprogRowAtteintDest(r, destNom, escNom)) return false;
                            return __reprogHeureApres(
                                __reprogEtapeHeureStr(legA),
                                legA.date_progr,
                                r.heure,
                                r.date_progr || dateYmd,
                                20
                            );
                        })[0];
                        if (destR) {
                            var legB = __reprogRowToEtape(destR, dateYmd, hNom);
                            if (legB) {
                                alts1.push({
                                    source: 'plus_correspondances',
                                    priority: 75,
                                    id: 'plus1-' + (legA.code_progr || '') + '-' + (legB.code_progr || ''),
                                    label: 'Transit — ' + (legA.nom_ligne || '') + ' → ' + (legB.nom_ligne || '') + ' (2 segments)',
                                    nb_jambes: 2,
                                    etapes: [legA, legB]
                                });
                            }
                        }
                        oneDone1();
                    });
                });
            });
            return;
        }

        __reprogFetchHeuresGare(hubGare, hubOd, dateYmd, true, function (rowsHub) {
            // Programmes hub ≠ direct vers dest = vers une 2ᵉ correspondance
            var versHub2 = __reprogRowsArray(rowsHub).filter(function (row) {
                if (!row || !row.code_progr) return false;
                if (__reprogRowAtteintDest(row, destNom, escNom)) return false;
                var arr = __reprogStripCieSuffix(row.nom_gadest || '');
                if (reportNom && arr && arr === reportNom) return false;
                if (hubNom && arr && arr === hubNom) return false;
                // Enchaînement horaire après le départ report (ou après heure 1ʳᵉ jambe)
                var dR = String(row.date_progr || dateYmd).slice(0, 10);
                if (!__reprogHeureApres(hh0, date0, row.heure, dR, 20)) return false;
                return true;
            });

            // Limiter pour ne pas saturer l’UI
            versHub2 = versHub2.slice(0, 12);
            if (!versHub2.length) {
                if (typeof done === 'function') done([]);
                return;
            }

            var alts = [];
            var pending = versHub2.length;

            function oneDone() {
                pending -= 1;
                if (pending > 0) return;
                // Ne garder que plus long que la proposition
                var longer = alts.filter(function (ch) {
                    var n = __reprogNormalizeEtapes(ch.etapes || ch.legs).length;
                    return n > baseN && __reprogCheminSensOk(ch) && __reprogCheminAtteintDest(ch);
                });
                longer.sort(function (a, b) {
                    var na = __reprogNormalizeEtapes(a.etapes || a.legs).length;
                    var nb = __reprogNormalizeEtapes(b.etapes || b.legs).length;
                    return na - nb;
                });
                if (typeof done === 'function') done(longer);
            }

            versHub2.forEach(function (rowHub2) {
                var hub2Gare = String(rowHub2.gadest_lg || rowHub2.code_gadest || '').trim();
                var hub2Nom = __reprogStripCieSuffix(rowHub2.nom_gadest || '');
                if (!hub2Nom) {
                    var lnH = __reprogStripCieSuffix(rowHub2.nom_ligne || '');
                    if (lnH.indexOf('-') !== -1) {
                        hub2Nom = __reprogStripCieSuffix(lnH.split('-').slice(1).join('-'));
                    }
                }
                var leg1 = __reprogRowToEtape(rowHub2, dateYmd, hubNom);
                if (!hub2Gare || !hub2Nom || !leg1) {
                    oneDone();
                    return;
                }

                var od2 = hub2Nom + '-' + destNom;
                var hh1 = __reprogEtapeHeureStr(leg1);
                var date1 = String(leg1.date_progr || dateYmd).slice(0, 10);

                __reprogFetchHeuresGare(hub2Gare, od2, dateYmd, true, function (rowsDest) {
                    var destLegs = __reprogRowsArray(rowsDest).filter(function (r) {
                        if (!r || !r.code_progr) return false;
                        if (!__reprogRowAtteintDest(r, destNom, escNom)) return false;
                        var dR = String(r.date_progr || dateYmd).slice(0, 10);
                        return __reprogHeureApres(hh1, date1, r.heure, dR, 20);
                    });

                    // Préférer directs OD ; sinon premier multi qui atteint dest
                    destLegs.sort(function (a, b) {
                        var aD = __reprogRowAtteintDest(a, destNom, escNom) ? 0 : 1;
                        var bD = __reprogRowAtteintDest(b, destNom, escNom) ? 0 : 1;
                        if (aD !== bD) return aD - bD;
                        return __reprogHhmmToMin(a.heure) - __reprogHhmmToMin(b.heure);
                    });

                    // Une suite suffisante par hub2 (évite explosion)
                    var r2 = destLegs[0];
                    if (r2) {
                        var leg2 = __reprogRowToEtape(r2, dateYmd, hub2Nom);
                        if (leg2) {
                            var legsLab = [
                                leg0.nom_ligne || leg0.nom_itineraires || '',
                                leg1.nom_ligne || '',
                                leg2.nom_ligne || ''
                            ].filter(Boolean);
                            alts.push({
                                source: 'plus_correspondances',
                                priority: 75,
                                id: 'plus-' + (leg0.code_progr || '') + '-' + (leg1.code_progr || '') + '-' + (leg2.code_progr || ''),
                                label: 'Transit — ' + legsLab.join(' → ') + ' (3 segments)',
                                nb_jambes: 3,
                                etapes: [leg0, leg1, leg2]
                            });
                        }
                    }
                    oneDone();
                });
            });
        });
    }

    /**
     * Heures multi = 1 option par programme 1ʳᵉ jambe (comme la vente),
     * pas une seule entrée par HH:MM.
     */
    function __reprogFillHeuresDepuisChemins(dateYmd, chemins) {
        var sel = __reprogQ('heuredepartpunifie');
        __reprogResetSelect(sel, "Choisissez l'heure");
        if (!sel) return 0;

        var rows = [];
        var seen = {};
        __reprogRowsArray(chemins).forEach(function (ch) {
            var et = __reprogNormalizeEtapes(ch.etapes || ch.legs);
            if (!et.length) return;
            var e0 = et[0];
            var hh = __reprogEtapeHeureStr(e0);
            var cp = String(e0.code_progr || e0._code_progr || e0._graphe_code_progr || '');
            if (!hh) return;
            var key = cp ? ('p:' + cp) : ('h:' + hh + '|' + (e0.nom_ligne || e0.nom_itineraires || ''));
            if (seen[key]) {
                if (et.length > seen[key].nSeg) seen[key].nSeg = et.length;
                return;
            }
            var rowH = {
                hh: hh,
                code_progr: cp,
                id_ligneheure: e0.id_ligneheure || e0._id_ligneheure || '',
                typetarif: e0.typetarif || '',
                nom_ligne: e0.nom_ligne || e0.nom_itineraires || '',
                cie: e0.nom_compagnie_arrivee || e0.nom_compagnie || '',
                nSeg: et.length,
                id_compaga: e0.id_compaga || '',
                date_progr: String(e0.date_progr || e0._graphe_date_progr || dateYmd || '').slice(0, 10),
                ch: ch
            };
            seen[key] = rowH;
            rows.push(rowH);
        });
        rows.sort(function (a, b) {
            if (a.hh !== b.hh) return a.hh < b.hh ? -1 : 1;
            return String(a.nom_ligne).localeCompare(String(b.nom_ligne))
                || String(a.code_progr).localeCompare(String(b.code_progr));
        });

        var countByHhLigne = {};
        rows.forEach(function (r) {
            var k = r.hh + '|' + r.nom_ligne;
            countByHhLigne[k] = (countByHhLigne[k] || 0) + 1;
        });
        var idxByHhLigne = {};

        rows.forEach(function (r) {
            var k = r.hh + '|' + r.nom_ligne;
            idxByHhLigne[k] = (idxByHhLigne[k] || 0) + 1;
            var ord = idxByHhLigne[k];
            var multiSame = (countByHhLigne[k] || 0) > 1;
            var opt = document.createElement('option');
            // value = programme si connu, sinon HH (compat change handler).
            opt.value = r.code_progr
                ? (r.code_progr + '/' + r.id_ligneheure + '/' + r.typetarif)
                : r.hh;
            opt.setAttribute('data-kind', 'multi');
            opt.setAttribute('data-heure', r.hh);
            opt.setAttribute('data-date', r.date_progr || String(dateYmd || '').slice(0, 10));
            opt.setAttribute('data-compaga', r.id_compaga || '');
            if (r.code_progr) opt.setAttribute('data-code-progr', r.code_progr);
            var parts = [r.hh];
            if (multiSame) parts.push(__reprogOrdinalFr(ord));
            parts.push('Transit');
            if (r.nom_ligne) parts.push(r.nom_ligne);
            if (r.nSeg > 1) parts.push(r.nSeg + ' seg.');
            if (r.cie) parts.push(r.cie);
            opt.textContent = parts.join(' — ');
            sel.add(opt);
        });
        return rows.length;
    }

    function __reprogSyntheticLeg2(hubNom, destNom) {
        hubNom = __reprogStripCieSuffix(hubNom || '');
        destNom = __reprogStripCieSuffix(destNom || '');
        if (!hubNom || !destNom) return null;
        var ln = hubNom + '-' + destNom;
        return {
            nom_ligne: ln,
            nom_itineraires: ln,
            nom_gaep: hubNom,
            depart_itine: hubNom,
            nom_gadest: destNom,
            arrive_itine: destNom
        };
    }

    /**
     * À partir des programmes multi de la gare (BANFORA-BOBO, BANFORA-NIANGOLOKO…),
     * fabrique des chemins 2 jambes vers la dest (via hub).
     * Ne dépend plus d’un seul modèle hub_lie : synthétise hub→dest si besoin.
     */
    function __reprogExpandHeuresViaHub(dateYmd, heuresRows, chemins) {
        var list = __reprogRowsArray(chemins).slice();
        var destOk = __reprogDestTargets();
        // Expand vers le terminus parent (BAMAKO), pas vers l’escale (SIKASSO).
        var destNom = destOk.destNom || destOk.escNom || '';
        var reportNom = __reprogGareReportNom();

        // Hubs connus = arrivée 1ʳᵉ jambe des chemins 2 jambes qui atteignent déjà la dest.
        // Un 3 jambes (Ouaga→Bobo→Bamako) ne doit pas figer hub→Bobo : l’expand
        // reconstruirait un trajet qui n’arrive pas au terminus et le filtre dest viderait les heures.
        var hubLeg2 = {}; // hubNom → etape leg2
        function __reprogLeg2AtteintDest(leg2) {
            if (!leg2) return false;
            var lastNom = __reprogEtapeArrNom(leg2);
            if (destOk.destNom && lastNom && lastNom === destOk.destNom) return true;
            if (destOk.escNom && lastNom && lastNom === destOk.escNom) return true;
            var ln = __reprogStripCieSuffix(leg2.nom_ligne || leg2.nom_itineraires || '');
            if (ln && destOk.destNom && ln.slice(-(destOk.destNom.length + 1)) === '-' + destOk.destNom) {
                return true;
            }
            if (ln && destOk.escNom && ln.slice(-(destOk.escNom.length + 1)) === '-' + destOk.escNom) {
                return true;
            }
            return false;
        }
        list.forEach(function (ch) {
            var et = __reprogNormalizeEtapes(ch.etapes || ch.legs);
            if (et.length !== 2 || !__reprogCheminAtteintDest(ch)) return;
            var hub = __reprogEtapeArrNom(et[0])
                || __reprogStripCieSuffix((String(et[0].nom_ligne || '').split('-')[1] || ''));
            if (!hub || !__reprogLeg2AtteintDest(et[1])) return;
            if (!hubLeg2[hub] || !__reprogLeg2AtteintDest(hubLeg2[hub])) {
                hubLeg2[hub] = et[1];
            }
        });

        // Compléter les hubs depuis les lignes multi (ex. BANFORA-BOBO → hub BOBO).
        __reprogRowsArray(heuresRows).forEach(function (row) {
            if (!row) return;
            var d = String(row.date_progr || dateYmd || '').slice(0, 10);
            if (dateYmd && d && d !== String(dateYmd).slice(0, 10)) return;
            var arrNom = __reprogStripCieSuffix(row.nom_gadest || '');
            var ln = __reprogStripCieSuffix(row.nom_ligne || '');
            var hub = arrNom;
            if (!hub && ln && ln.indexOf('-') !== -1) {
                hub = __reprogStripCieSuffix(ln.split('-').slice(1).join('-'));
            }
            if (!hub || !destNom || hub === destNom) return;
            if (reportNom && hub === reportNom) return;
            // Direct OD (BANFORA-OUAGA) : pas un hub.
            if (ln && destNom && ln.slice(-(destNom.length + 1)) === '-' + destNom) return;
            if (!hubLeg2[hub]) {
                hubLeg2[hub] = __reprogSyntheticLeg2(hub, destNom);
            }
        });

        var seenCp = {};
        list.forEach(function (ch) {
            var et = __reprogNormalizeEtapes(ch.etapes || ch.legs);
            var cp = et[0] && (et[0].code_progr || et[0]._graphe_code_progr);
            if (cp) seenCp[String(cp)] = 1;
        });

        __reprogRowsArray(heuresRows).forEach(function (row, idx) {
            if (!row || !row.code_progr) return;
            var d = String(row.date_progr || dateYmd || '').slice(0, 10);
            if (dateYmd && d && d !== String(dateYmd).slice(0, 10)) return;
            if (seenCp[String(row.code_progr)]) return;

            var kind = String(row.slot_kind || '').trim();
            var isMulti = kind === 'multi'
                || row.is_od_direct === false
                || row.is_od_direct === 0
                || row.is_od_direct === '0';
            var arrNom = __reprogStripCieSuffix(row.nom_gadest || '');
            var ln = __reprogStripCieSuffix(row.nom_ligne || '');
            var isOdDirect = !!(destNom && ln && ln.slice(-(destNom.length + 1)) === '-' + destNom);

            // Direct OD 1 jambe vers dest : garder tel quel (ajouté via fromHeures).
            if (isOdDirect && !isMulti) {
                return;
            }

            var hub = arrNom;
            if (!hub && ln && ln.indexOf('-') !== -1) {
                hub = __reprogStripCieSuffix(ln.split('-').slice(1).join('-'));
            }
            if (!hub || hub === destNom || (reportNom && hub === reportNom)) return;
            var leg2 = hubLeg2[hub];
            if (!leg2) {
                leg2 = __reprogSyntheticLeg2(hub, destNom);
                if (leg2) hubLeg2[hub] = leg2;
            }
            if (!leg2) return;

            var hh = __reprogHhmm(row.heure);
            var e1 = {
                code_itineraires: row.ident_ligne || row.ligne_id || '',
                nom_ligne: ln,
                nom_itineraires: ln,
                code_gaexp: row.gaexp_lg || '',
                gaexp_lg: row.gaexp_lg || '',
                nom_gaep: row.nom_gaep || reportNom || '',
                id_compaga: row.id_compaga || '',
                heure: row.heure || hh,
                code_gadest: row.gadest_lg || row.code_gadest || '',
                gadest_lg: row.gadest_lg || '',
                nom_gadest: row.nom_gadest || hub,
                nom_compagnie_arrivee: row.nom_compagnie_arrivee || __reprogCieName(row) || '',
                typetarif: row.typetarif,
                categori: row.categori || '',
                code_progr: row.code_progr || '',
                _code_progr: row.code_progr || '',
                _id_ligneheure: row.id_ligneheure || '',
                id_ligneheure: row.id_ligneheure || '',
                date_progr: d,
                _graphe_date_progr: d
            };
            var e2 = {};
            Object.keys(leg2).forEach(function (k) { e2[k] = leg2[k]; });
            list.push({
                source: 'programmes',
                priority: 80,
                id: 'rep-viahub-' + idx + '-' + (row.code_progr || ''),
                label: ln + ' → ' + (e2.nom_ligne || e2.nom_itineraires || '') + ' (via ' + hub + ')',
                nb_jambes: 2,
                etapes: [e1, e2]
            });
            seenCp[String(row.code_progr)] = 1;
        });
        return list;
    }

    /**
     * Même source que la vente : verifchemins pour cette heure.
     * Pas de direct → le champ Itinéraire liste les chemins de 2 jambes ou plus
     * qui atteignent la destination. On ne fabrique pas un trajet à 2 jambes.
     */
    function __reprogPresentItinerairesHeure(list, hhmm, codePref, dateYmd, destLabel) {
        var hh = __reprogHhmm(hhmm || '');
        var st = window.__reprogState;
        var axe = __reprogAxeDepuisGareReport() || st.axe || '';
        var box = __reprogQ('smspunifie');
        var err = __reprogQ('erreurSmspunifie');
        if (!axe || axe.indexOf('-') < 0 || !dateYmd) {
            if (box) box.style.display = 'block';
            if (err) err.textContent = 'Direction de report introuvable pour charger les itinéraires.';
            return;
        }
        if (box) box.style.display = 'block';
        if (err) err.textContent = 'Recherche des itinéraires de correspondance…';

        var sgEl = document.querySelector('input[name="sousgareconnect"]');
        var sg = (sgEl && String(sgEl.value || '').trim() !== '') ? String(sgEl.value).trim() : '0';
        var nomItin = __reprogNomLigneReportVersDest() || String(st.nom_ligne || '').trim();
        var url = window.location.origin + APP_ROOT
            + '/programmes/verifchemins/'
            + encodeURIComponent(axe) + '/'
            + encodeURIComponent(dateYmd) + '/'
            + encodeURIComponent(sg) + '/1?'
            + __reprogVerifcheminsQuery(nomItin);
        if (hh) {
            url += '&heure=' + encodeURIComponent(hh);
        }

        __reprogXhrGet(url, function (payload) {
            var chemins = [];
            if (payload && payload.mode !== 'direct' && payload.mode !== 'none') {
                if (Array.isArray(payload.chemins)) chemins = payload.chemins;
                else if (payload.chemins) chemins = __reprogRowsArray(payload.chemins);
            }
            chemins = __reprogRowsArray(chemins).filter(function (ch) {
                if (!ch || ch.source === 'direct' || ch.source === 'declaratif') return false;
                var et = __reprogNormalizeEtapes(ch.etapes || ch.legs);
                var n = parseInt(ch.nb_jambes, 10) || et.length;
                if (n < 2 || et.length < 2) return false;
                var h0 = __reprogEtapeHeureStr(et[0]);
                if (hh && h0 && h0 !== hh) return false;
                return __reprogCheminSensOk(ch) && __reprogCheminAtteintDest(ch);
            });
            var seen = {};
            chemins = chemins.filter(function (ch) {
                var sig = __reprogCheminSig(ch);
                if (!sig || seen[sig]) return false;
                seen[sig] = 1;
                return true;
            });
            chemins.sort(function (a, b) {
                var na = __reprogNormalizeEtapes(a.etapes || a.legs).length || 99;
                var nb = __reprogNormalizeEtapes(b.etapes || b.legs).length || 99;
                if (na !== nb) return na - nb;
                return (__reprogTransitPrio(b) || 0) - (__reprogTransitPrio(a) || 0);
            });
            if (!chemins.length) {
                __reprogHideCorr();
                if (box) box.style.display = 'block';
                if (err) {
                    err.textContent = 'Pas de départ direct à ' + (hh || 'cette heure')
                        + (destLabel ? (' vers ' + destLabel) : '')
                        + ' — aucune correspondance qui atteint la destination.';
                }
                return;
            }
            window.__reprogState.mode = 'transit';
            window.__reprogState.uniqueTransit = null;
            window.__reprogState.itinerairesExpanded = true;
            window.__reprogState.transitChemins = chemins;
            if (__reprogQ('reprog_mode_unifie')) {
                __reprogQ('reprog_mode_unifie').value = 'transit';
            }
            __reprogShowCorrExclusive(
                chemins,
                'Pas de direct à ' + (hh || 'cette heure')
                    + (destLabel ? (' vers ' + destLabel) : '')
                    + ' — choisissez l’itinéraire de correspondance ('
                    + chemins.length + ' choix, 2 jambes ou plus).'
            );
            __reprogSetPlusItinVisible(false);
            if (box) box.style.display = 'none';
        });
    }

    function __reprogApplyUniqueTransit(ch, msg) {
        if (!ch) return;
        window.__reprogState.mode = 'transit';
        window.__reprogState.uniqueTransit = ch;
        window.__reprogState.itinerairesExpanded = false;
        if (__reprogQ('reprog_mode_unifie')) {
            __reprogQ('reprog_mode_unifie').value = 'transit';
        }
        __reprogShowCorrExclusive([ch], msg || 'Itinéraire transit proposé (direction ticket)');
        __reprogRefreshPlusItinBtn();
    }

    /**
     * Chemins 1 jambe à partir des programmes heures_unifie.
     * Multi coché : uniquement les directs OD vers la dest (pas BANFORA-BOBO),
     * sinon l’expand via hub les marque « déjà vus » et ils disparaissent du select.
     */
    function __reprogRowsAsOneLegChemins(rows, dateYmd, odOnly) {
        var destNom = '';
        if (odOnly) {
            var t = __reprogDestTargets();
            destNom = t.destNom || t.escNom || '';
        }
        return __reprogRowsArray(rows).filter(function (row) {
            if (!row || !row.code_progr) return false;
            if (!odOnly) return true;
            var kind = String(row.slot_kind || '').trim();
            var isMulti = kind === 'multi'
                || row.is_od_direct === false
                || row.is_od_direct === 0
                || row.is_od_direct === '0';
            if (isMulti) return false;
            if (!destNom) return true;
            var ln = __reprogStripCieSuffix(row.nom_ligne || '');
            var arr = __reprogStripCieSuffix(row.nom_gadest || '');
            return (arr && arr === destNom)
                || (ln && ln.slice(-(destNom.length + 1)) === '-' + destNom);
        }).map(function (row, idx) {
            var hh = __reprogHhmm(row.heure);
            var nom = row.nom_ligne || '';
            var cie = __reprogCieName(row) || '';
            return {
                source: 'programmes',
                id: 'rep-leg1-' + idx + '-' + (row.code_progr || ''),
                label: (nom ? (nom + ' — ') : '') + (cie ? (cie + ' — ') : '') + hh,
                nb_jambes: 1,
                etapes: [{
                    code_itineraires: row.ident_ligne || row.ligne_id || '',
                    nom_ligne: nom,
                    nom_itineraires: nom,
                    code_gaexp: row.gaexp_lg || '',
                    gaexp_lg: row.gaexp_lg || '',
                    nom_gaep: row.nom_gaep || __reprogGareReportNom() || '',
                    id_compaga: row.id_compaga || '',
                    heure: row.heure || hh,
                    code_gadest: row.gadest_lg || row.code_gadest || '',
                    gadest_lg: row.gadest_lg || '',
                    nom_gadest: row.nom_gadest || '',
                    nom_compagnie_arrivee: row.nom_compagnie_arrivee || cie,
                    typetarif: row.typetarif,
                    categori: row.categori || '',
                    code_progr: row.code_progr || '',
                    _code_progr: row.code_progr || '',
                    _id_ligneheure: row.id_ligneheure || '',
                    id_ligneheure: row.id_ligneheure || '',
                    intervalle1: row.intervalle1,
                    intervalle2: row.intervalle2,
                    date_progr: row.date_progr || dateYmd,
                    _graphe_date_progr: String(row.date_progr || dateYmd || '').slice(0, 10)
                }]
            };
        });
    }

    /**
     * Active le transit depuis la GARE DE REPORT vers la destination du ticket.
     * Ex. Banfora → Ouaga (BANFORA-OUAGA), pas BOBO-OUAGA du billet d’origine.
     */
    function __reprogLoadMultiTransitForDate(dateYmd, preferHh, deferApply) {
        var st = window.__reprogState;
        var t = __reprogDestTargets();
        var destLabel = t.escNom || t.destNom || 'destination';
        var nomReport = __reprogNomLigneReportVersDest();
        var reportNom = __reprogGareReportNom();
        var gaReport = __reprogResolveGareReport();
        st.multiMode = true;
        st.gid = gaReport;
        __reprogHideDirect();
        __reprogSetAncreVisible(true);

        if (!nomReport || !gaReport) {
            var box0 = __reprogQ('smspunifie');
            var err0 = __reprogQ('erreurSmspunifie');
            if (box0) box0.style.display = 'block';
            if (err0) {
                err0.textContent = 'Impossible de composer la direction de report (« '
                    + (reportNom || '?') + ' » → « ' + destLabel + ' »).';
            }
            return;
        }

        function finishWithList(list) {
            list = __reprogFilterTransitVersDest(list);
            // Ne garder que les départs du jour sélectionné (1ʳᵉ jambe).
            list = list.filter(function (ch) {
                var et = __reprogNormalizeEtapes(ch.etapes || ch.legs);
                if (!et.length) return false;
                var d = String(
                    et[0].date_progr || et[0]._graphe_date_progr || dateYmd || ''
                ).slice(0, 10);
                return !dateYmd || !d || d === String(dateYmd).slice(0, 10);
            });
            // Multi : préférer les correspondances (≥2 jambes) s’il y en a.
            var multiLegs = list.filter(function (ch) {
                return __reprogNormalizeEtapes(ch.etapes || ch.legs).length >= 2;
            });
            if (multiLegs.length) {
                list = multiLegs;
            }
            // Aujourd’hui : masquer les heures déjà passées (marge 60 min, comme vente).
            var today = '';
            try {
                var nowEl = __reprogQ('actueldaterepunifie');
                today = nowEl ? String(nowEl.value || '').slice(0, 10) : '';
            } catch (eT) { today = ''; }
            if (!today) {
                var n = new Date();
                var mm = n.getMonth() + 1;
                var dd = n.getDate();
                today = n.getFullYear() + '-'
                    + (mm < 10 ? '0' : '') + mm + '-'
                    + (dd < 10 ? '0' : '') + dd;
            }
            if (dateYmd && String(dateYmd).slice(0, 10) === today) {
                var now = new Date();
                var minHH = now.getHours() * 60 + now.getMinutes() - 60;
                if (minHH < 0) minHH = 0;
                var upcoming = list.filter(function (ch) {
                    var et = __reprogNormalizeEtapes(ch.etapes || ch.legs);
                    var hh = __reprogEtapeHeureStr(et[0]);
                    if (!hh) return true;
                    var parts = hh.split(':');
                    var m = (parseInt(parts[0], 10) || 0) * 60 + (parseInt(parts[1], 10) || 0);
                    return m >= minHH;
                });
                // Si tout est passé, garder la liste (report J même jour tardif).
                if (upcoming.length) list = upcoming;
            }
            // Dédupliquer par signature heures+lignes
            var seen = {};
            list = list.filter(function (ch) {
                var et = __reprogNormalizeEtapes(ch.etapes || ch.legs);
                var sig = et.map(function (e) {
                    return (e.code_progr || e.nom_ligne || '') + '@' + __reprogEtapeHeureStr(e);
                }).join('>');
                if (!sig || seen[sig]) return false;
                seen[sig] = 1;
                return true;
            });
            st.transitChemins = list;
            if (!list.length) {
                __reprogHideCorr();
                __reprogResetSelect(__reprogQ('heuredepartpunifie'), "Choisissez l'heure");
                var box = __reprogQ('smspunifie');
                var err = __reprogQ('erreurSmspunifie');
                if (box) box.style.display = 'block';
                if (err) {
                    err.textContent = 'Aucun départ / transit depuis '
                        + (reportNom || 'cette gare') + ' vers ' + destLabel
                        + ' le ' + dateYmd
                        + ' (direction du ticket vérifié).';
                }
                return;
            }
            if (__reprogQ('smspunifie')) __reprogQ('smspunifie').style.display = 'none';
            __reprogFillHeuresDepuisChemins(dateYmd, list);
            if (deferApply && !preferHh) {
                var boxH = __reprogQ('smspunifie');
                var errH = __reprogQ('erreurSmspunifie');
                if (boxH) boxH.style.display = 'block';
                if (errH) {
                    errH.textContent = 'Choisissez une heure pour le transit vers '
                        + destLabel + ' le ' + dateYmd + '.';
                }
                return;
            }
            var codePrefLoad = '';
            var heureSelLoad = __reprogQ('heuredepartpunifie');
            if (heureSelLoad && heureSelLoad.selectedIndex > 0) {
                var optLoad = heureSelLoad.options[heureSelLoad.selectedIndex];
                codePrefLoad = optLoad ? (optLoad.getAttribute('data-code-progr') || '') : '';
            }
            __reprogPresentItinerairesHeure(
                list,
                preferHh || '',
                codePrefLoad,
                dateYmd,
                destLabel
            );
        }

        // 1) Programmes gare report → terminus parent + multi (ex. BANFORA-BOBO).
        // Pas d’id_escale ici : la 1ʳᵉ jambe (OUAHIGOUYA-OUAGA) ne porte pas l’escale.
        var qs = [
            'nom_ligne=' + encodeURIComponent(nomReport),
            'date=' + encodeURIComponent(String(dateYmd || '').slice(0, 10)),
            'gare=' + encodeURIComponent(String(gaReport)),
            'multi=1'
        ];
        __reprogXhrGet(
            window.location.origin + APP_ROOT
                + '/reprogrammes/heures_unifie/'
                + encodeURIComponent(gaReport) + '/0/0?'
                + qs.join('&'),
            function (heuresPayload) {
                // Garder les programmes multi en mémoire (comme la vente).
                st.rows = __reprogRowsArray(heuresPayload);
                // Directs OD seulement en 1 jambe — les multi (BANFORA-BOBO…)
                // passent par expand → 2 jambes via hub de correspondance.
                var fromHeures = __reprogRowsAsOneLegChemins(heuresPayload, dateYmd, true);
                __reprogFetchChemins(dateYmd, preferHh || '', function (chemins) {
                    var merged = __reprogMergeItineraires(fromHeures, chemins, true);
                    merged = __reprogExpandHeuresViaHub(dateYmd, heuresPayload, merged);
                    finishWithList(merged);
                }, true, nomReport);
            }
        );
    }

    function __reprogSetAncreVisible(show) {
        var h = __reprogQ('reprog_ancre_heure_wrap');
        // Compagnie / « départ » retiré : on n’affiche que Heure.
        var c = __reprogQ('reprog_cie_ancre_wrap');
        if (h) h.style.display = show ? '' : 'none';
        if (c) {
            c.style.display = 'none';
            c.setAttribute('hidden', 'hidden');
        }
    }

    function __reprogOrdinalFr(n) {
        var i = parseInt(n, 10) || 0;
        if (i <= 1) return '1er';
        return i + 'ème';
    }

    function __reprogHubLabel(row) {
        if (!row) return 'normal';
        var lab = String(row.hub_label || '').trim();
        if (lab) return lab;
        var role = String(row.hub_role || '').trim();
        if (role === 'derive') return 'dérivé';
        if (role === 'suite') return 'hub/suite';
        if (role === 'principal') return 'hub/principal';
        return 'normal';
    }

    /**
     * Remplit le select Heure : 1 option = 1 programme de la date.
     * Même HH:MM → 1ER, 2ème… + mention normal / hub|dérivé.
     */
    function __reprogFillHeuresForDate(dateYmd, mode) {
        var sel = __reprogQ('heuredepartpunifie');
        __reprogResetSelect(sel, "Choisissez l'heure");
        __reprogHideDirect();
        __reprogHideCorr();
        if (!sel) return 0;

        var multiOnly = mode === true || mode === 'multi';
        var directOnly = mode === false || mode === 'direct';

        var purchaseCie = '';
        var idCieEl = __reprogQ('id_compaga_unifie');
        if (idCieEl) purchaseCie = String(idCieEl.value || '');

        var seenProg = {};
        var rows = __reprogFilterByDate(dateYmd).filter(function (row) {
            if (!row || !row.code_progr) return false;
            var kind = String(row.slot_kind || '').trim();
            var isMulti = kind === 'multi'
                || row.is_od_direct === false
                || row.is_od_direct === 0
                || row.is_od_direct === '0';
            if (multiOnly) {
                if (!isMulti) return false;
            } else if (directOnly) {
                if (isMulti) return false;
            }
            var k = String(row.code_progr);
            if (seenProg[k]) return false;
            seenProg[k] = 1;
            return true;
        });

        var countByCie = {};
        rows.forEach(function (row) {
            var ck = __reprogRowCieKey(row) || '_';
            countByCie[ck] = (countByCie[ck] || 0) + 1;
        });
        // Tri : heure, puis cie la plus fournie le jour J, puis cie ≠ ticket d’origine.
        rows.sort(function (a, b) {
            var ha = __reprogHhmm(a.heure);
            var hb = __reprogHhmm(b.heure);
            if (ha !== hb) return ha < hb ? -1 : 1;
            var ca = __reprogRowCieKey(a) || '';
            var cb = __reprogRowCieKey(b) || '';
            var na = countByCie[ca] || 0;
            var nb = countByCie[cb] || 0;
            if (na !== nb) return nb - na;
            if (purchaseCie) {
                var aBuy = ca === purchaseCie ? 1 : 0;
                var bBuy = cb === purchaseCie ? 1 : 0;
                if (aBuy !== bBuy) return aBuy - bBuy;
            }
            return String(a.code_progr || '').localeCompare(String(b.code_progr || ''));
        });

        var countByHh = {};
        rows.forEach(function (row) {
            var hh = __reprogHhmm(row.heure);
            if (!hh) return;
            countByHh[hh] = (countByHh[hh] || 0) + 1;
        });
        var idxByHh = {};

        rows.forEach(function (row) {
            var hh = __reprogHhmm(row.heure);
            if (!hh || !row.code_progr) return;
            idxByHh[hh] = (idxByHh[hh] || 0) + 1;
            var ord = idxByHh[hh];
            var multi = (countByHh[hh] || 0) > 1;
            var hub = __reprogHubLabel(row);
            var cie = __reprogCieName(row) || 'Compagnie';
            var ligne = row.nom_ligne || '';
            var kindRow = String(row.slot_kind || '').trim();
            var isMultiRow = kindRow === 'multi'
                || row.is_od_direct === false
                || row.is_od_direct === 0
                || row.is_od_direct === '0';
            var progVal = String(row.code_progr) + '/'
                + String(row.id_ligneheure || '') + '/'
                + String(row.typetarif || '');
            var opt = document.createElement('option');
            opt.value = progVal;
            opt.setAttribute('data-kind', isMultiRow ? 'multi' : 'direct');
            opt.setAttribute('data-heure', hh);
            opt.setAttribute('data-date', String(row.date_progr || dateYmd).slice(0, 10));
            opt.setAttribute('data-compaga', row.id_compaga || '');
            opt.setAttribute('data-cie-key', __reprogRowCieKey(row));
            opt.setAttribute('data-ligne', ligne);
            opt.setAttribute('data-ident-ligne', String(row.ident_ligne || row.ligne_id || ''));
            opt.setAttribute('data-hub-role', row.hub_role || '');
            opt.setAttribute('data-hub-label', hub);
            opt.setAttribute('data-has-prog', '1');
            var parts = [hh];
            if (multi) {
                parts.push(__reprogOrdinalFr(ord));
            }
            parts.push(cie);
            parts.push(hub);
            if (ligne) parts.push(ligne);
            opt.textContent = parts.join(' — ');
            sel.add(opt);
        });

        // Ne pas laisser afficher la cie/heure d’origine du ticket comme si c’était le choix.
        if (rows.length) {
            var orig = (window.__reprogState && window.__reprogState.cieOrigName) || '';
            var elCie = __reprogQ('compagnieclpunifie');
            if (elCie) {
                elCie.textContent = orig
                    ? ('COMPAGNIE ticket: ' + orig + ' — choisissez un départ ci-dessous')
                    : 'Choisissez un départ (heure + compagnie) ci-dessous';
            }
        } else {
            __reprogSetVal('compgcfunifie', '');
            __reprogSetVal('programrepunifie', '');
        }

        return rows.length;
    }

    function __reprogFillItineraireSelect(chemins, message) {
        var sel = __reprogQ('corr_unifie_select');
        var msg = __reprogQ('corr_unifie_msg');
        var segs = __reprogQ('corr_segments_unifie');
        if (segs) segs.innerHTML = '';
        __reprogResetSelect(sel, "Choisissez l'itinéraire de correspondance");
        if (msg) msg.textContent = message || '';

        // Toujours aligner st.chemins sur la liste affichée (sinon OnCorrChange
        // lit un vieux résultat verifchemins → mauvais 1er segment / sièges vides).
        chemins = __reprogRowsArray(chemins);
        window.__reprogState.chemins = chemins;

        var purchaseCie = '';
        var idCieEl = __reprogQ('id_compaga_unifie');
        if (idCieEl) purchaseCie = String(idCieEl.value || '');

        // Tri : itinéraires dont la cie d’arrivée ≠ cie d’achat en tête
        // (ex. VIP Bobo-Bamako avant CMT quand le ticket est CMT).
        var indexed = [];
        chemins.forEach(function (ch, idx) {
            indexed.push({ ch: ch, idx: idx });
        });
        indexed.sort(function (a, b) {
            var ca = __reprogCieFromEtapes(__reprogNormalizeEtapes(a.ch.etapes || a.ch.legs));
            var cb = __reprogCieFromEtapes(__reprogNormalizeEtapes(b.ch.etapes || b.ch.legs));
            var aAlt = ca && purchaseCie && ca.id && ca.id !== purchaseCie ? 0 : 1;
            var bAlt = cb && purchaseCie && cb.id && cb.id !== purchaseCie ? 0 : 1;
            if (aAlt !== bAlt) return aAlt - bAlt;
            return a.idx - b.idx;
        });

        indexed.forEach(function (item) {
            var ch = item.ch;
            var idx = item.idx;
            var etapes = __reprogNormalizeEtapes(ch.etapes || ch.legs);
            var nSeg = etapes.length;
            var isDirect = ch.source === 'direct' || nSeg === 1;
            var label = ch.label || ch.nom || ch.resume || '';
            if (isDirect) {
                if (!label || label.indexOf('Direct') !== 0) {
                    var cieD = '';
                    if (etapes[0]) {
                        cieD = etapes[0].nom_compagnie_arrivee || etapes[0].nom_compagnie || '';
                    }
                    var hhD = etapes[0] ? __reprogHhmm(etapes[0].heure) : '';
                    var nomD = (etapes[0] && (etapes[0].nom_ligne || etapes[0].nom_itineraires)) || '';
                    label = 'Direct — '
                        + (nomD ? (nomD + ' — ') : '')
                        + (cieD ? (cieD + ' — ') : '')
                        + (hhD || '')
                        + ' (1 jambe)';
                }
            } else {
                var legs = etapes.map(function (e) {
                    return e.nom_itineraires || e.nom_ligne || '';
                }).filter(Boolean);
                label = 'Transit — '
                    + (legs.length ? legs.join(' → ') : (label || ('Itinéraire ' + (idx + 1))))
                    + ' (' + nSeg + ' segment' + (nSeg > 1 ? 's' : '') + ')';
            }
            // Mention compagnie(s) pour distinguer CMT vs VIP dans la liste.
            var cies = [];
            etapes.forEach(function (e) {
                var n = e.nom_compagnie_arrivee || e.nom_compagnie || '';
                if (n && cies.indexOf(n) === -1) cies.push(n);
            });
            if (cies.length && label.indexOf(cies[0]) === -1) {
                label += ' — ' + cies.join('/');
            }
            var opt = document.createElement('option');
            opt.value = String(idx);
            opt.textContent = label;
            sel.add(opt);
        });
        __reprogShowCorrPanel();
        // Un seul itinéraire (cas multi typique) : sélectionner et charger les segments.
        var nOpts = sel.options.length - 1;
        if (nOpts === 1) {
            sel.selectedIndex = 1;
            __reprogFireChange(sel);
        }
        if (!window.__reprogState.itinerairesExpanded) {
            __reprogRefreshPlusItinBtn();
        }
    }

    function __reprogCieName(row) {
        // Compagnie = gare d’arrivée (comme vente / tickets).
        return row.nom_compagnie_arrivee || row.nom_compagnie || row.nom_compagnie_depart || '';
    }

    function __reprogRowCieKey(row) {
        if (!row) return '';
        return String(
            row.id_compaga || row.cle_compagnie_arrivee || row.cle_compagnie
            || row.id_compagd || row.cle_compagnie_depart
            || row.nom_compagnie_arrivee || row.nom_compagnie || ''
        );
    }

    function __reprogCieLabel(row) {
        var n = __reprogCieName(row);
        if (n) return n + (row.categori ? (' / ' + row.categori) : '');
        var k = __reprogRowCieKey(row);
        return (k || 'Compagnie') + (row.categori ? (' / ' + row.categori) : '');
    }

    function __reprogLigneId(etape) {
        return etape.code_itineraires || etape.ligne_id
            || etape.code_ligne || etape.ligne || etape.ident_ligne || '';
    }

    function __reprogEtapeHeure(etape) {
        if (!etape) return '';
        return __reprogHhmm(
            etape.heure || etape._graphe_heure || etape.heure_depart || ''
        );
    }

    function __reprogEtapeCieKey(etape) {
        if (!etape) return '';
        // Compagnie d’arrivée du segment (id_compaga).
        return String(etape.id_compaga || etape.cle_compagnie || etape.id_compagd || '');
    }

    function __reprogEtapeGadest(etape) {
        if (!etape) return '';
        return String(etape.code_gadest || etape.gadest_lg || etape.gadest || '');
    }

    function __reprogFireChange(el) {
        if (!el) return;
        if (typeof el.onchange === 'function') {
            el.onchange();
            return;
        }
        try {
            el.dispatchEvent(new Event('change', { bubbles: true }));
        } catch (e) {
            var ev;
            if (document.createEvent) {
                ev = document.createEvent('HTMLEvents');
                ev.initEvent('change', true, false);
                el.dispatchEvent(ev);
            }
        }
    }

    function __reprogEtapeOdLabel(etape, idx, total) {
        if (!etape) return '';
        var dep = etape.depart_itine || etape.nom_gaep || etape.code_gaexp
            || etape.gaexp_lg || etape.gaexp || '';
        var arr = etape.arrive_itine || etape.nom_gadest || etape.code_gadest
            || etape.gadest_lg || etape.gadest || '';
        // Dernier segment : destination ticket = escale déjà vendue (si présente).
        if (total > 0 && idx === total - 1) {
            var escNom = (__reprogQ('nom_dest_vente_reprog') || {}).value || '';
            var escId = (__reprogQ('id_escale_vente_reprog') || {}).value || '';
            if (escId || escNom) {
                arr = (escNom || arr) + ' (escale)';
            }
        }
        if (dep && arr) return dep + ' → ' + arr;
        if (arr) return '→ ' + arr;
        if (dep) return dep + ' → …';
        return '';
    }

    function __reprogBuildSegments(etapes) {
        var box = __reprogQ('corr_segments_unifie');
        if (!box) return;
        box.innerHTML = '';
        window.__reprogState.etapes = etapes;
        window.__reprogState.segData = {};
        var prixBox = __reprogQ('corr_prix_sum_unifie');
        if (prixBox) {
            prixBox.style.display = 'none';
            prixBox.textContent = '';
        }

        etapes.forEach(function (etape, idx) {
            var ligneId = __reprogLigneId(etape);
            var ligneNom = etape.nom_itineraires || etape.nom_ligne || ligneId || ('Segment ' + (idx + 1));
            var odLabel = __reprogEtapeOdLabel(etape, idx, etapes.length);
            var dateDef = (__reprogQ('datereprog_unifie') || {}).value || '';
            // Correspondance graphe : chaque jambe peut être J+1 (day_offset / date programme).
            if (etape && (etape.date_progr || etape._graphe_date_progr)) {
                dateDef = String(etape.date_progr || etape._graphe_date_progr).slice(0, 10);
            } else if (etape && etape._graphe_day_offset && dateDef) {
                var off = parseInt(etape._graphe_day_offset, 10) || 0;
                if (off > 0) {
                    var dParts = String(dateDef).split('-');
                    if (dParts.length === 3) {
                        var dObj = new Date(
                            parseInt(dParts[0], 10),
                            parseInt(dParts[1], 10) - 1,
                            parseInt(dParts[2], 10) + off
                        );
                        var mm = String(dObj.getMonth() + 1);
                        var dd = String(dObj.getDate());
                        if (mm.length < 2) mm = '0' + mm;
                        if (dd.length < 2) dd = '0' + dd;
                        dateDef = dObj.getFullYear() + '-' + mm + '-' + dd;
                    }
                }
            }
            var wrap = document.createElement('div');
            wrap.className = 'reprog-seg';
            wrap.id = 'reprog_seg_' + idx;
            // Compagnie d’abord, puis la ligne de cette compagnie, puis date · heure · siège.
            wrap.innerHTML =
                '<h6>Correspondance ' + (idx + 1) + ' — ' + ligneNom
                + (odLabel ? (' <span class="text-muted font-weight-normal">(' + odLabel + ')</span>') : '')
                + '</h6>'
                + (odLabel
                    ? ('<p class="small text-muted mb-2" id="reprog_seg_od_' + idx + '">OD : ' + odLabel + '</p>')
                    : '')
                + '<div class="form-row">'
                + '<div class="form-group col-md-6 col-lg-3 mb-2">'
                + '<label class="small mb-0">Compagnie</label>'
                + '<select class="form-control form-control-sm" id="reprog_ui_cie_' + idx + '">'
                + '<option value="">Choisissez la compagnie</option></select>'
                + '</div>'
                + '<div class="form-group col-md-6 col-lg-3 mb-2">'
                + '<label class="small mb-0">Ligne</label>'
                + '<select class="form-control form-control-sm" id="reprog_ui_ligne_' + idx + '">'
                + '<option value="">Choisissez la ligne</option></select>'
                + '</div>'
                + '<div class="form-group col-md-6 col-lg-2 mb-2">'
                + '<label class="small mb-0">Date</label>'
                + '<input class="form-control form-control-sm" type="date" id="reprog_ui_date_' + idx + '" value="'
                + String(dateDef).replace(/"/g, '&quot;') + '">'
                + '</div>'
                + '<div class="form-group col-md-6 col-lg-2 mb-2">'
                + '<label class="small mb-0">Heure</label>'
                + '<select class="form-control form-control-sm" id="reprog_ui_heure_' + idx + '">'
                + '<option value="">Choisissez l\'heure</option></select>'
                + '</div>'
                + '<div class="form-group col-md-6 col-lg-2 mb-2">'
                + '<label class="small mb-0">Siège</label>'
                + '<select class="form-control form-control-sm" id="reprog_ui_siege_' + idx + '">'
                + '<option value="">Choisissez le siège</option></select>'
                + '</div>'
                + '</div>'
                + '<p class="text-danger small mb-0" id="reprog_seg_err_' + idx + '" style="display:none"></p>';
            box.appendChild(wrap);

            window.__reprogState.segData[idx] = {
                etape: etape,
                ligneId: ligneId,
                rows: [],
                byCie: {},
                byCieHour: {},
                selectedRow: null
            };

            var dateSeg = __reprogQ('reprog_ui_date_' + idx);
            if (dateSeg) {
                dateSeg.onchange = function () {
                    __reprogLoadSegmentCompanies(idx);
                };
            }
            __reprogLoadSegmentCompanies(idx);
        });
    }

    function __reprogSegErr(idx, msg) {
        var el = __reprogQ('reprog_seg_err_' + idx);
        if (!el) return;
        if (!msg) {
            el.style.display = 'none';
            el.textContent = '';
            return;
        }
        el.style.display = 'block';
        el.textContent = msg;
    }

    /**
     * Périmètre report retiré : toujours report global (OD des codes vérifiés).
     * Ne plus proposer « jambe isolée » — ça réécrivait l’itinéraire (ex. Banfora-Bobo
     * au lieu de Banfora-Ouaga) et faussait les directs.
     */
    function __reprogFillJambeScope(nbrJambes, jambes) {
        var wrap = __reprogQ('reprog_jambe_scope_wrap');
        var sel = __reprogQ('reprog_jambe_scope');
        var hid = __reprogQ('reprog_jambe_isolee');
        if (wrap) wrap.style.display = 'none';
        if (sel) {
            sel.innerHTML = '';
            var opt0 = document.createElement('option');
            opt0.value = '0';
            opt0.textContent = 'Toutes les jambes (report global)';
            sel.appendChild(opt0);
            sel.value = '0';
            sel.onchange = null;
        }
        if (hid) hid.value = '0';
        window.__reprogState.jambeIsolee = 0;
    }

    function __reprogApplyJambeScope(iso) {
        var st = window.__reprogState;
        var hid = __reprogQ('reprog_jambe_isolee');
        iso = parseInt(iso, 10) || 0;
        if (hid) hid.value = String(iso);
        st.jambeIsolee = iso;
        if (!st.nomLigneOd && st.nom_ligne) {
            st.nomLigneOd = st.nom_ligne;
        }
        if (iso >= 1 && st.jambesExpected && st.jambesExpected[iso - 1]) {
            var j = st.jambesExpected[iso - 1];
            if (j.nom_ligne) {
                st.nom_ligne = String(j.nom_ligne).trim();
            }
            // Remplir les champs commit avec cette jambe (isolee 2+ → champs principaux).
            if (j.code_passager) __reprogSetVal('passerpunifie', j.code_passager);
            if (j.code_ticket) __reprogSetVal('codeclient_ticket_unifie', j.code_ticket);
            if (j.tamponcod) __reprogSetVal('codeticketsunifie', j.tamponcod);
            if (j.prixvente != null) __reprogSetVal('prixventeunifie', j.prixvente);
            if (__reprogQ('replignunifie') && st.nom_ligne) {
                __reprogQ('replignunifie').value = st.nom_ligne;
            }
            st.isTransitTicket = false;
            var hidTr = __reprogQ('reprog_is_transit_ticket');
            if (hidTr) hidTr.value = '0';
            st.lookup2Done = true;
        } else {
            if (st.nomLigneOd) {
                st.nom_ligne = st.nomLigneOd;
            }
            var n = st.nbrJambes || 1;
            st.isTransitTicket = n >= 2;
            var hidTr2 = __reprogQ('reprog_is_transit_ticket');
            if (hidTr2) hidTr2.value = st.isTransitTicket ? '1' : '0';
            if (st.isTransitTicket) {
                st.lookup2Done = __reprogAllLegsVerified();
            }
        }
        __reprogResetChoix();
        var dateEl = __reprogQ('datereprog_unifie');
        if (!st.isTransitTicket || st.lookup2Done) {
            if (typeof __reprogOpenChoixIfReady === 'function') {
                __reprogOpenChoixIfReady(dateEl);
            }
        }
    }

    function __reprogSegTarif(idx) {
        if (idx != null && idx !== '') {
            var seg = window.__reprogState.segData[idx];
            if (seg && seg.etape) {
                var tfE = seg.etape.typetarif || seg.etape._typetarif || seg.etape._graphe_typetarif;
                if (tfE != null && String(tfE).trim() !== '' && String(tfE) !== '0') {
                    return String(tfE).trim();
                }
            }
            if (seg && seg.selectedRow && seg.selectedRow.typetarif != null
                && String(seg.selectedRow.typetarif).trim() !== ''
                && String(seg.selectedRow.typetarif) !== '0') {
                return String(seg.selectedRow.typetarif).trim();
            }
            // P3 : pas de filtre forcé au tarif ticket — laisse seg_progs lister le segment.
            return '';
        }
        var st = window.__reprogState;
        var tf = st.tarif != null ? String(st.tarif).trim() : '';
        if (tf === '' || tf === '0') return '1';
        return tf;
    }

    function __reprogIndexSegRows(seg, rows, tarif, fromChemin) {
        rows = __reprogRowsArray(rows);
        if (fromChemin && tarif) {
            var filtered = rows.filter(function (r) {
                if (r.typetarif == null || r.typetarif === '') return true;
                return String(r.typetarif) === String(tarif);
            });
            if (filtered.length) rows = filtered;
        }
        seg.rows = rows;
        seg.byCie = {};
        seg.byCieHour = {};
        rows.forEach(function (r) {
            if (!r || !r.code_progr) return;
            var cie = __reprogRowCieKey(r);
            if (!cie) cie = '_';
            var hh = __reprogHhmm(r.heure);
            if (!hh) return;
            if (!seg.byCie[cie]) seg.byCie[cie] = { key: cie, label: __reprogCieLabel(r), rows: [] };
            seg.byCie[cie].rows.push(r);
            if (!seg.byCieHour[cie]) seg.byCieHour[cie] = {};
            if (!seg.byCieHour[cie][hh]) seg.byCieHour[cie][hh] = [];
            seg.byCieHour[cie][hh].push(r);
        });
        return Object.keys(seg.byCie);
    }

    function __reprogLoadSegmentCompanies(idx) {
        var st = window.__reprogState;
        var seg = st.segData[idx];
        if (!seg || !seg.ligneId) {
            __reprogSegErr(idx, 'Ligne du segment introuvable.');
            return;
        }
        var dateYmd = (__reprogQ('reprog_ui_date_' + idx) || {}).value
            || (__reprogQ('datereprog_unifie') || {}).value || '';
        if (!dateYmd) {
            __reprogSegErr(idx, 'Choisissez d’abord une date pour ce segment.');
            return;
        }
        var tarif = __reprogSegTarif(idx);
        var root = (typeof APP_ROOT !== 'undefined' && APP_ROOT != null) ? APP_ROOT : '';
        var lignePath = encodeURIComponent(String(seg.ligneId));
        var datePath = encodeURIComponent(String(dateYmd));
        // Hint gadest volontairement omis : BAM6 (CMT) ≠ BAM53 (VIP) en id_villega ;
        // le backend élargit déjà aux jumelles OD (BOBO-BAMAKO*).
        var urlSeg = window.location.origin + root
            + '/reprogrammes/seg_progs/' + lignePath + '/' + datePath;
        if (tarif) {
            urlSeg += '/' + encodeURIComponent(tarif);
        }

        function fillCompanies(rows, fromChemin) {
            var jour = String(dateYmd || '').slice(0, 10);
            rows = __reprogRowsArray(rows).filter(function (r) {
                return r && String(r.date_progr || '').slice(0, 10) === jour;
            });
            // Ne jamais réinjecter un code CMT fantôme hors listing live (sinon cie figée).
            var preferCode = __reprogEtapePreferCode(seg.etape);
            var preferInLive = false;
            if (preferCode) {
                for (var pi = 0; pi < rows.length; pi++) {
                    if (rows[pi] && String(rows[pi].code_progr) === preferCode) {
                        preferInLive = true;
                        break;
                    }
                }
            }

            var cieKeys = __reprogIndexSegRows(seg, rows, tarif, fromChemin);
            var cieSel = __reprogUiCie(idx);
            var heureSel = __reprogUiHeure(idx);
            var siegeSel = __reprogUiSiege(idx);
            if (!cieSel) {
                __reprogSegErr(idx, 'Champ compagnie introuvable.');
                return;
            }
            __reprogResetSelect(cieSel, 'Choisissez');
            __reprogResetSelect(heureSel, "Choisissez l'heure");
            __reprogResetSelect(siegeSel, 'Choisissez le siège');
            seg.selectedRow = null;

            if (!cieKeys.length) {
                __reprogSegErr(idx, 'Aucune compagnie / programme pour « '
                    + seg.ligneId + ' » le ' + dateYmd + ' (tarif ' + tarif + ').');
                return;
            }
            __reprogSegErr(idx, '');
            // Plus de départs d’abord ; à égalité, cie ≠ achat avant cie d’achat.
            cieKeys.sort(function (a, b) {
                var na = (seg.byCie[a] && seg.byCie[a].rows) ? seg.byCie[a].rows.length : 0;
                var nb = (seg.byCie[b] && seg.byCie[b].rows) ? seg.byCie[b].rows.length : 0;
                if (na !== nb) return nb - na;
                var purchaseCieSort = '';
                var idCieSort = __reprogQ('id_compaga_unifie');
                if (idCieSort) purchaseCieSort = String(idCieSort.value || '');
                if (purchaseCieSort) {
                    var aBuy = a === purchaseCieSort ? 1 : 0;
                    var bBuy = b === purchaseCieSort ? 1 : 0;
                    if (aBuy !== bBuy) return aBuy - bBuy;
                }
                return String(a).localeCompare(String(b));
            });
            cieKeys.forEach(function (k) {
                var info = seg.byCie[k];
                var opt = document.createElement('option');
                opt.value = k;
                opt.textContent = (info && info.label) ? info.label : k;
                cieSel.add(opt);
            });

            cieSel.onchange = function () { __reprogOnSegCie(idx); };
            if (heureSel) heureSel.onchange = function () { __reprogOnSegHeure(idx); };
            if (siegeSel) siegeSel.onchange = function () { __reprogOnSegSiege(idx); };

            // Auto-select : ne coller JAMAIS sur la cie d’achat (CMT) s’il existe
            // une autre cie avec des programmes le jour J (ex. VIP depuis Bobo).
            var purchaseCie = '';
            var idCieEl = __reprogQ('id_compaga_unifie');
            if (idCieEl) purchaseCie = String(idCieEl.value || '');

            var prefCie = '';
            if (preferInLive && preferCode && seg.rows) {
                for (var rj = 0; rj < seg.rows.length; rj++) {
                    if (seg.rows[rj] && String(seg.rows[rj].code_progr) === preferCode) {
                        var ck = __reprogRowCieKey(seg.rows[rj]);
                        if (ck && seg.byCie[ck]) {
                            prefCie = ck;
                        }
                        break;
                    }
                }
            }
            // Segment 0 + programme multi choisi : forcer cette cie (ne pas basculer
            // sur une autre cie « ≠ achat » qui n’a pas l’heure sélectionnée).
            var forcePrefCie = (idx === 0 && !!prefCie && !!preferCode);
            // Si le code graphe est la cie d’achat mais qu’une autre cie a des départs → l’ignorer.
            if (!forcePrefCie && prefCie && purchaseCie && prefCie === purchaseCie) {
                var othersLive = cieKeys.filter(function (k) {
                    return k && k !== purchaseCie;
                });
                if (othersLive.length) {
                    prefCie = '';
                }
            }
            if (!forcePrefCie && prefCie && cieKeys.length > 1 && seg.byCie[prefCie]) {
                var nPref = (seg.byCie[prefCie].rows || []).length;
                var nTop = (seg.byCie[cieKeys[0]].rows || []).length;
                if (nTop > nPref) {
                    prefCie = cieKeys[0];
                }
            }

            var nonPurchase = cieKeys.filter(function (k) {
                return k && (!purchaseCie || k !== purchaseCie);
            });
            if (forcePrefCie && seg.byCie[prefCie]) {
                cieSel.value = prefCie;
            } else if (prefCie && seg.byCie[prefCie] && (!purchaseCie || prefCie !== purchaseCie || !nonPurchase.length)) {
                cieSel.value = prefCie;
            } else if (nonPurchase.length >= 1) {
                // VIP (ou autre) en tête parmi les cie ≠ achat.
                cieSel.value = nonPurchase[0];
            } else if (cieKeys.length >= 1) {
                cieSel.value = cieKeys[0];
            }
            if (cieSel.value) {
                try {
                    __reprogFireChange(cieSel);
                } catch (eCie) {
                    __reprogSegErr(idx, 'Erreur après compagnie: '
                        + (eCie && eCie.message ? eCie.message : eCie));
                }
            }
        }

        __reprogSegErr(idx, 'Chargement des compagnies…');
        // Endpoint dédié léger (évite programmes/chemin qui peut bloquer).
        // Ne plus appeler /programmes/chemin (JOIN tarification trop lourd).
        __reprogXhrGet(urlSeg, function (dataSeg, errSeg) {
            try {
                var rows = __reprogRowsArray(dataSeg);
                // Ne jamais injecter le code ticket d’origine s’il n’est pas dans les programmes live.
                if (rows.length) {
                    fillCompanies(rows, false);
                    return;
                }
                __reprogSegErr(idx, 'Aucune compagnie pour « ' + seg.ligneId
                    + ' » le ' + dateYmd
                    + (errSeg ? (' (' + errSeg + ')') : '')
                    + '. Vérifiez programmes actifs sur cette ligne.');
            } catch (eFill) {
                // Afficher compagnies même en cas d’erreur partielle plus bas.
                __reprogSegErr(idx, 'Erreur affichage compagnies: '
                    + (eFill && eFill.message ? eFill.message : eFill));
            }
        });
    }

    function __reprogSegHourRow(seg, cieSel, heureSel) {
        if (!seg || !cieSel || !heureSel || !heureSel.value) return null;
        var opt = (heureSel.selectedIndex >= 0) ? heureSel.options[heureSel.selectedIndex] : null;
        var code = opt ? String(opt.getAttribute('data-code-progr') || '') : '';
        var hh = opt ? String(opt.getAttribute('data-heure') || '') : '';
        var map = (seg.byCieHour && cieSel.value && seg.byCieHour[cieSel.value]) || {};
        if (code) {
            var keys = Object.keys(map);
            for (var i = 0; i < keys.length; i++) {
                var list = map[keys[i]] || [];
                for (var j = 0; j < list.length; j++) {
                    if (list[j] && String(list[j].code_progr) === code) return list[j];
                }
            }
        }
        var bucket = (hh && map[hh]) ? map[hh] : (map[heureSel.value] || []);
        return bucket.length ? bucket[0] : null;
    }

    function __reprogSelectSegHour(heureSel, preferCode, prefHh) {
        if (!heureSel) return false;
        var i;
        if (preferCode) {
            for (i = 0; i < heureSel.options.length; i++) {
                if (String(heureSel.options[i].getAttribute('data-code-progr') || '') === String(preferCode)) {
                    heureSel.selectedIndex = i;
                    return true;
                }
            }
        }
        if (prefHh) {
            for (i = 0; i < heureSel.options.length; i++) {
                if (String(heureSel.options[i].getAttribute('data-heure') || '') === String(prefHh)) {
                    heureSel.selectedIndex = i;
                    return true;
                }
            }
        }
        return false;
    }

    function __reprogOnSegCie(idx) {
        var seg = window.__reprogState.segData[idx];
        var cieSel = __reprogUiCie(idx);
        var ligneSel = __reprogUiLigne(idx);
        var heureSel = __reprogUiHeure(idx);
        var siegeSel = __reprogUiSiege(idx);
        __reprogResetSelect(ligneSel, 'Choisissez la ligne');
        __reprogResetSelect(heureSel, "Choisissez l'heure");
        __reprogResetSelect(siegeSel, 'Choisissez le siège');
        if (!seg) return;
        seg.selectedRow = null;
        __reprogSyncSegPost(idx);
        __reprogUpdatePrixSum();
        if (!cieSel || !cieSel.value) return;
        if (!heureSel) {
            __reprogSegErr(idx, 'Champ heure introuvable sur ce segment.');
            return;
        }

        // Afficher la cie choisie — jambe 0 ou dernière jambe (destination VIP).
        var nSeg = (window.__reprogState.etapes || []).length;
        var isDestLeg = (idx === 0 && nSeg <= 1) || (nSeg > 1 && idx === nSeg - 1);
        if (isDestLeg && seg.byCie && seg.byCie[cieSel.value]) {
            var cieInfo = seg.byCie[cieSel.value];
            var cieLab = (cieInfo && cieInfo.label) ? String(cieInfo.label).split(' / ')[0] : cieSel.value;
            __reprogUpdateCieCibleLabel(cieLab, cieSel.value);
            __reprogSetVal('compgcfunifie', cieSel.value);
        } else if (idx === 0 && seg.byCie && seg.byCie[cieSel.value]) {
            var cieInfo0 = seg.byCie[cieSel.value];
            var cieLab0 = (cieInfo0 && cieInfo0.label) ? String(cieInfo0.label).split(' / ')[0] : cieSel.value;
            __reprogUpdateCieCibleLabel(cieLab0, cieSel.value);
            __reprogSetVal('compgcfunifie', cieSel.value);
        }

        // Compagnie choisie → lignes de cette compagnie (avant l’heure).
        var infoLines = (seg.byCie && seg.byCie[cieSel.value]) ? seg.byCie[cieSel.value] : null;
        var cieRows = (infoLines && infoLines.rows) ? infoLines.rows : [];
        var seenLn = {};
        var lines = [];
        cieRows.forEach(function (r) {
            var id = __reprogRowLigneId(r);
            var nom = String((r && (r.nom_ligne || r.nom_itineraires)) || id || '').trim();
            var key = id || nom;
            if (!key || seenLn[key]) return;
            seenLn[key] = 1;
            lines.push({ id: key, nom: nom || key });
        });
        lines.sort(function (a, b) {
            return String(a.nom).localeCompare(String(b.nom));
        });
        if (!ligneSel) {
            __reprogSegErr(idx, 'Champ ligne introuvable.');
            return;
        }
        lines.forEach(function (ln) {
            var optL = document.createElement('option');
            optL.value = ln.id;
            optL.textContent = ln.nom;
            ligneSel.add(optL);
        });
        ligneSel.onchange = function () { __reprogOnSegLigne(idx); };
        if (!lines.length) {
            __reprogSegErr(idx, 'Aucune ligne pour cette compagnie.');
            return;
        }
        var prefId = String(__reprogLigneId(seg.etape) || '');
        var prefNom = seg.etape
            ? __reprogStripCieSuffix(seg.etape.nom_ligne || seg.etape.nom_itineraires || '')
            : '';
        var pick = '';
        if (prefId) {
            lines.some(function (ln) {
                if (ln.id === prefId) { pick = ln.id; return true; }
                return false;
            });
        }
        if (!pick && prefNom) {
            lines.some(function (ln) {
                if (__reprogStripCieSuffix(ln.nom) === prefNom) { pick = ln.id; return true; }
                return false;
            });
        }
        if (!pick && lines.length === 1) pick = lines[0].id;
        if (pick) {
            ligneSel.value = pick;
            __reprogOnSegLigne(idx);
            return;
        }
        __reprogSegErr(idx, 'Choisissez la ligne de cette compagnie.');
    }

    function __reprogRowLigneId(r) {
        if (!r) return '';
        return String(r.ident_ligne || r.ligne_id || r.code_itineraires || '').trim();
    }

    /** Heures du segment : seulement la ligne choisie après la compagnie. */
    function __reprogOnSegLigne(idx) {
        var seg = window.__reprogState.segData[idx];
        var cieSel = __reprogUiCie(idx);
        var ligneSel = __reprogUiLigne(idx);
        var heureSel = __reprogUiHeure(idx);
        var siegeSel = __reprogUiSiege(idx);
        __reprogResetSelect(heureSel, "Choisissez l'heure");
        __reprogResetSelect(siegeSel, 'Choisissez le siège');
        if (!seg) return;
        seg.selectedRow = null;
        __reprogSyncSegPost(idx);
        __reprogUpdatePrixSum();
        if (!cieSel || !cieSel.value || !ligneSel || !ligneSel.value || !heureSel) return;

        var want = String(ligneSel.value);
        seg.ligneId = want;
        var cieRows = (seg.byCie && seg.byCie[cieSel.value] && seg.byCie[cieSel.value].rows)
            ? seg.byCie[cieSel.value].rows
            : [];
        var rows = cieRows.filter(function (r) {
            var id = __reprogRowLigneId(r);
            var nom = String((r && r.nom_ligne) || '');
            return id === want || nom === want;
        });
        var hoursMap = {};
        rows.forEach(function (r) {
            if (!r || !r.code_progr) return;
            var hh = __reprogHhmm(r.heure);
            if (!hh) return;
            if (!hoursMap[hh]) hoursMap[hh] = [];
            hoursMap[hh].push(r);
        });
        var hours = Object.keys(hoursMap).sort();
        if (!hours.length) {
            __reprogSegErr(idx, 'Aucune heure pour cette compagnie sur la ligne.');
            return;
        }
        __reprogSegErr(idx, '');
        if (heureSel) heureSel.onchange = function () { __reprogOnSegHeure(idx); };
        if (siegeSel) siegeSel.onchange = function () { __reprogOnSegSiege(idx); };
        var flat = [];
        hours.forEach(function (hh) {
            var list = (hoursMap[hh] || []).slice();
            list.sort(function (a, b) {
                return String((a && a.code_progr) || '').localeCompare(String((b && b.code_progr) || ''));
            });
            list.forEach(function (r) {
                if (r && r.code_progr) flat.push({ hh: hh, row: r });
            });
        });
        var countByHh = {};
        flat.forEach(function (it) {
            countByHh[it.hh] = (countByHh[it.hh] || 0) + 1;
        });
        var idxByHh = {};
        flat.forEach(function (it) {
            idxByHh[it.hh] = (idxByHh[it.hh] || 0) + 1;
            var ord = idxByHh[it.hh];
            var opt = document.createElement('option');
            opt.value = it.hh + '|' + String(it.row.code_progr);
            opt.setAttribute('data-heure', it.hh);
            opt.setAttribute('data-code-progr', String(it.row.code_progr));
            var label = it.hh;
            if ((countByHh[it.hh] || 0) > 1) {
                label += ' — ' + __reprogOrdinalFr(ord);
            }
            opt.textContent = label;
            heureSel.add(opt);
        });

        var pref = __reprogEtapeHeure(seg.etape);
        var preferCode = __reprogEtapePreferCode(seg.etape);
        if (idx === 0) {
            var anchor = __reprogQ('heuredepartpunifie');
            var optA = (anchor && anchor.selectedIndex >= 0)
                ? anchor.options[anchor.selectedIndex]
                : null;
            if (optA) {
                var codeA = optA.getAttribute('data-code-progr') || '';
                if (codeA) preferCode = codeA;
                var hhA = optA.getAttribute('data-heure') || '';
                if (hhA) pref = __reprogHhmm(hhA);
            }
            if ((!pref || !hoursMap[pref]) && anchor && anchor.value
                && String(anchor.value).indexOf('/') !== -1) {
                var codeFromVal = String(anchor.value).split('/')[0];
                if (codeFromVal) preferCode = preferCode || codeFromVal;
            }
        }
        if (preferCode) {
            for (var hi = 0; hi < hours.length; hi++) {
                var cand = hoursMap[hours[hi]] || [];
                for (var cj = 0; cj < cand.length; cj++) {
                    if (cand[cj] && String(cand[cj].code_progr) === preferCode) {
                        pref = hours[hi];
                        hi = hours.length;
                        break;
                    }
                }
            }
        }
        if (!pref || !hoursMap[pref]) {
            var anchor2 = __reprogQ('heuredepartpunifie');
            var opt2 = (anchor2 && anchor2.selectedIndex >= 0)
                ? anchor2.options[anchor2.selectedIndex]
                : null;
            pref = opt2
                ? __reprogHhmm(opt2.getAttribute('data-heure') || '')
                : '';
        }
        if (!__reprogSelectSegHour(heureSel, preferCode, pref) && flat.length === 1) {
            heureSel.selectedIndex = 1;
        }
        if (heureSel.value) {
            try {
                __reprogFireChange(heureSel);
            } catch (eHeure) {
                __reprogSegErr(idx, 'Erreur chargement sièges: '
                    + (eHeure && eHeure.message ? eHeure.message : eHeure));
            }
        } else {
            __reprogSegErr(idx, 'Choisissez l\'heure de la correspondance.');
        }
    }

    function __reprogOnSegHeure(idx) {
        var seg = window.__reprogState.segData[idx];
        var cieSel = __reprogUiCie(idx);
        var heureSel = __reprogUiHeure(idx);
        var siegeSel = __reprogUiSiege(idx);
        __reprogResetSelect(siegeSel, 'Choisissez le siège');
        if (!seg) return;
        seg.selectedRow = null;
        if (!cieSel || !cieSel.value || !heureSel || !heureSel.value) {
            __reprogSyncSegPost(idx);
            __reprogUpdatePrixSum();
            return;
        }

        var row = __reprogSegHourRow(seg, cieSel, heureSel);
        if (!row || !row.code_progr) {
            __reprogSegErr(idx, 'Aucun départ pour cette compagnie / heure.');
            __reprogSyncSegPost(idx);
            __reprogUpdatePrixSum();
            return;
        }
        seg.selectedRow = row;
        seg.siegeLoadId = (seg.siegeLoadId || 0) + 1;
        var loadId = seg.siegeLoadId;
        __reprogSegErr(idx, 'Chargement des sièges…');

        var i1 = row.intervalle1 != null && row.intervalle1 !== '' ? row.intervalle1 : '';
        var i2 = row.intervalle2 != null && row.intervalle2 !== '' ? row.intervalle2 : '';
        var compaga = row.id_compaga || row.cle_compagnie_arrivee || __reprogRowCieKey(row);
        var root = (typeof APP_ROOT !== 'undefined' && APP_ROOT) ? APP_ROOT : '';

        if (idx === 0) {
            var progVal = row.code_progr + '/' + (row.id_ligneheure || '') + '/'
                + (row.typetarif || __reprogSegTarif(idx) || '1');
            __reprogSetPost(progVal, compaga, '');
            __reprogSetVal('replignunifie', row.nom_ligne || '');
            __reprogSetVal('repherunifie', row.heure || '');
            __reprogSetVal('datereprogrammeunifie', row.date_progr || '');
            __reprogSetVal('catreprogrammeunifie', row.categori || '');
            __reprogSetVal('idreplignunifie', row.ident_ligne || row.ligne_id || '');
            __reprogSetVal('placevenduunifie', i1);
            __reprogSetVal('dplacevenduunifie', i2);
            __reprogUpdateCieCibleLabel(__reprogCieName(row), compaga);
        }
        // Dernière jambe correspondance : compagnie cible = cie du programme live (VIP).
        var nEt = (window.__reprogState.etapes || []).length;
        if (nEt > 1 && idx === nEt - 1) {
            __reprogUpdateCieCibleLabel(__reprogCieName(row), compaga);
            if (compaga) __reprogSetVal('compgcfunifie', String(compaga));
            // Aligner aussi la ligne POST sur la jumelle live (BOB1-BAM53 vs BOB1-BAM6).
            if (row.ident_ligne || row.ligne_id) {
                var elLigne = __reprogQ('reprog_seg_ligne_id_' + idx);
                if (elLigne) elLigne.value = String(row.ident_ligne || row.ligne_id);
                if (window.__reprogState.segData[idx]) {
                    window.__reprogState.segData[idx].ligneId = String(
                        row.ident_ligne || row.ligne_id || window.__reprogState.segData[idx].ligneId || ''
                    );
                }
            }
        }
        __reprogSyncSegPost(idx);
        __reprogUpdatePrixSum();

        function fillSieges(dattas, err) {
            if (seg.siegeLoadId !== loadId) return;
            if (err) {
                __reprogSegErr(idx, 'Erreur chargement sièges (' + err + ').');
                return;
            }
            var liveSel = __reprogUiSiege(idx);
            if (!liveSel) return;
            // Re-reset au cas où une réponse concurrente a touché le select.
            if (liveSel !== siegeSel) {
                __reprogResetSelect(liveSel, 'Choisissez le siège');
                siegeSel = liveSel;
            }
            var n = 0;
            __reprogRowsArray(dattas).forEach(function (s) {
                if (!s || s.siege_num == null || s.siege_num === '') return;
                var o = document.createElement('option');
                o.value = s.siege_num;
                o.textContent = s.siege_num;
                siegeSel.add(o);
                n++;
            });
            if (n === 0) {
                __reprogSegErr(idx, 'Aucun siège disponible pour ce départ.');
            } else {
                __reprogSegErr(idx, '');
            }
        }

        function loadSiegesWithIntervals(db, fn) {
            if (seg.siegeLoadId !== loadId) return;
            if (db === '' || fn === '' || db == null || fn == null) {
                __reprogSegErr(idx, 'Intervalles de sièges manquants pour ce programme.');
                return;
            }
            __reprogXhrGet(
                window.location.origin + root
                    + '/programmes/siegdisponibletrans/'
                    + encodeURIComponent(row.code_progr) + '/'
                    + encodeURIComponent(db) + '/'
                    + encodeURIComponent(fn),
                fillSieges
            );
        }

        // Comme la vente : charger les sièges dès que les intervalles sont connus
        // (ne pas attendre siegdispotrans — évite file d’attente session / timeout).
        if (i1 !== '' && i1 != null && i2 !== '' && i2 != null) {
            loadSiegesWithIntervals(i1, i2);
        }

        __reprogXhrGet(
            window.location.origin + root
                + '/programmes/siegdispotrans/'
                + encodeURIComponent(row.code_progr),
            function (meta, errMeta) {
                if (seg.siegeLoadId !== loadId) return;
                var metas = __reprogRowsArray(meta);
                if (metas.length) {
                    var m = metas[0];
                    var hadIntervals = (i1 !== '' && i1 != null && i2 !== '' && i2 != null);
                    if ((i1 === '' || i1 == null) && m.intervalle1 != null) i1 = m.intervalle1;
                    if ((i2 === '' || i2 == null) && m.intervalle2 != null) i2 = m.intervalle2;
                    if (m.prix != null && (row.prix == null || row.prix === '')) {
                        row.prix = m.prix;
                    }
                    if (m.categori) row.categori = m.categori;
                    if (idx === 0) {
                        if (m.categori) __reprogSetVal('catreprogrammeunifie', m.categori);
                        __reprogSetVal('placevenduunifie', i1);
                        __reprogSetVal('dplacevenduunifie', i2);
                    }
                    __reprogSyncSegPost(idx);
                    __reprogUpdatePrixSum();
                    // Intervalles seulement via meta → charger maintenant.
                    if (!hadIntervals) {
                        loadSiegesWithIntervals(i1, i2);
                    }
                } else if (i1 === '' || i1 == null || i2 === '' || i2 == null) {
                    __reprogSegErr(idx, errMeta
                        ? ('Intervalles sièges introuvables (' + errMeta + ').')
                        : 'Intervalles de sièges manquants pour ce programme.');
                }
            }
        );
    }

    function __reprogOnSegSiege(idx) {
        __reprogSyncSegPost(idx);
        __reprogUpdatePrixSum();
        if (idx !== 0) return;
        var siegeSel = __reprogUiSiege(idx);
        if (!siegeSel) return;
        var postS = __reprogQ('numsiege_post_unifie');
        if (postS) postS.value = siegeSel.value || '';

        var prog = (__reprogQ('programrepunifie') || {}).value || '';
        var siege = siegeSel.value;
        if (!prog || !siege) return;
        var root = (typeof APP_ROOT !== 'undefined' && APP_ROOT) ? APP_ROOT : '';
        __reprogXhrGet(
            window.location.origin + root + '/programmes/verifisieges/'
                + encodeURIComponent(prog) + '/' + encodeURIComponent(siege),
            function (donsieg) {
                if (donsieg == '' || donsieg === null) {
                    __reprogXhrGet(
                        window.location.origin + root + '/programmes/creersiege/'
                            + encodeURIComponent(prog) + '/' + encodeURIComponent(siege),
                        function (dongrep) {
                            var rows = __reprogRowsArray(dongrep);
                            if (rows.length) {
                                __reprogQ('idtamporepunifie').value = rows[0].idtamp || '';
                                __reprogQ('siegselectrepunifie').value = rows[0].numsieg || '';
                            }
                        }
                    );
                } else {
                    siegeSel.value = '';
                    if (postS) postS.value = '';
                    __reprogSyncSegPost(idx);
                    __reprogUpdatePrixSum();
                    alert('Siège déjà réservé sur ce segment.');
                }
            }
        );
    }

    function __reprogOnDateChange() {
        var dateEl = __reprogQ('datereprog_unifie');
        var dateYmd = dateEl ? dateEl.value : '';
        __reprogResetSelect(__reprogQ('heuredepartpunifie'), "Choisissez l'heure");
        __reprogResetSelect(__reprogQ('compagniepunifie'), 'Choisissez la compagnie');
        __reprogResetSelect(__reprogQ('numsiegepunifie'), 'Choisissez le siège');
        __reprogHideDirect();
        __reprogHideCorr();
        __reprogSetPost('', '', '');
        __reprogClearSegPosts();
        __reprogSetDirectInfo('');
        // Heure visible dès qu’une date est choisie (remplie après reload programmes).
        __reprogSetAncreVisible(!!dateYmd);
        window.__reprogState._multiAutoTried = false;
        window.__reprogState._forceMultiLoad = false;
        window.__reprogState.multiMode = false;
        if (__reprogQ('smspunifie')) __reprogQ('smspunifie').style.display = 'none';
        if (!dateYmd) return;

        var st = window.__reprogState;
        if (!__reprogEnsureNomLigne()) {
            var boxA = __reprogQ('smspunifie');
            var errA = __reprogQ('erreurSmspunifie');
            if (boxA) boxA.style.display = 'block';
            if (errA) errA.textContent = 'Nom de ligne introuvable : impossible de charger les itinéraires.';
            return;
        }
        if (!st.gid) {
            st.gid = __reprogResolveGareReport();
        }
        if (!st.gid) {
            var boxG = __reprogQ('smspunifie');
            var errG = __reprogQ('erreurSmspunifie');
            if (boxG) boxG.style.display = 'block';
            if (errG) errG.textContent = 'Gare de session introuvable : impossible de charger les itinéraires.';
            return;
        }
        // Recharger les directs pour la date (nom ligne + gare report, toutes compagnies).
        __reprogReloadHeuresThenDate(dateYmd);
    }

    function __reprogReloadHeuresThenDate(dateYmd) {
        var st = window.__reprogState;
        if (!__reprogEnsureNomLigne()) {
            var box = __reprogQ('smspunifie');
            var err = __reprogQ('erreurSmspunifie');
            if (box) box.style.display = 'block';
            if (err) err.textContent = 'Nom de ligne introuvable : report impossible.';
            return;
        }
        st.gid = __reprogResolveGareReport();
        var gaReport = st.gid || st.gaexp || '';
        var wantMulti = __reprogAllowMultiChecked() || !!st._forceMultiLoad;
        var qs = [
            'nom_ligne=' + encodeURIComponent(String(st.nom_ligne)),
            'date=' + encodeURIComponent(String(dateYmd || '').slice(0, 10))
        ];
        if (st.id_escale) qs.push('id_escale=' + encodeURIComponent(String(st.id_escale)));
        if (gaReport) qs.push('gare=' + encodeURIComponent(String(gaReport)));
        if (wantMulti) qs.push('multi=1');
        __reprogXhrGet(
            window.location.origin + APP_ROOT
                + '/reprogrammes/heures_unifie/'
                + encodeURIComponent(gaReport) + '/'
                + '0/'
                + encodeURIComponent(st.exclude || '0')
                + (qs.length ? ('?' + qs.join('&')) : ''),
            function (data2) {
                st.rows = __reprogRowsArray(data2);
                __reprogOnDateChangeAfterRows(dateYmd);
            }
        );
    }

    function __reprogOnDateChangeAfterRows(dateYmd) {
        var st = window.__reprogState;
        var allForDay = __reprogFilterByDate(dateYmd);
        var directRows = allForDay.filter(function (r) {
            return r && String(r.slot_kind || '') !== 'multi'
                && !(r.is_od_direct === false || r.is_od_direct === 0 || r.is_od_direct === '0');
        });
        var hasDirect = directRows.length > 0;
        var allowMulti = __reprogAllowMultiChecked();
        var odLabel = st.nom_ligne || st.axe || '—';

        // Case Multi visible dès qu’il y a des directs (sinon transit auto).
        __reprogSyncAllowMultiWrap(hasDirect, true);
        if (__reprogQ('smspunifie')) __reprogQ('smspunifie').style.display = 'none';

        if (st.nom_ligne && __reprogQ('replignunifie')) {
            __reprogQ('replignunifie').value = st.nom_ligne;
        }

        st.transitChemins = [];
        __reprogHideDirect();
        __reprogHideCorr();
        __reprogSetAncreVisible(true);

        // Case Multi cochée (ou aucun direct) → heures de transit, pas d’itinéraire tant que l’heure n’est pas choisie.
        if (allowMulti || !hasDirect) {
            st.multiMode = true;
            st._forceMultiLoad = false;
            __reprogLoadMultiTransitForDate(dateYmd, '', true);
            return;
        }

        // Mode direct par défaut : heures programmes OD de la gare de report → siège (pas d’itinéraire).
        st.multiMode = false;
        st._forceMultiLoad = false;
        var nHeures = __reprogFillHeuresForDate(dateYmd, false);
        var box = __reprogQ('smspunifie');
        var err = __reprogQ('erreurSmspunifie');
        if (!nHeures) {
            if (box) box.style.display = 'block';
            if (err) {
                err.textContent = 'Aucun départ direct programme pour ' + odLabel
                    + ' le ' + dateYmd
                    + '. Cochez « Multi / correspondances » pour un transit.';
            }
            return;
        }
        if (box) box.style.display = 'block';
        if (err) {
            err.textContent = 'Direct : choisissez une heure pour ' + odLabel
                + ' le ' + dateYmd + ' (siège ensuite). '
                + 'Sinon cochez « Multi / correspondances ».';
        }
    }

    function wantMultiAlready(st) {
        return !!(st && (st._forceMultiLoad || __reprogAllowMultiChecked()));
    }

    function __reprogOnHeureChange() {
        var dateEl = __reprogQ('datereprog_unifie');
        var heureSel = __reprogQ('heuredepartpunifie');
        var dateYmd = dateEl ? dateEl.value : '';
        __reprogSetPost('', '', '');
        __reprogHideDirect();
        __reprogHideCorr();
        __reprogSetDirectInfo('');
        __reprogResetSelect(__reprogQ('numsiegepunifie'), 'Choisissez le siège');
        if (__reprogQ('smspunifie')) __reprogQ('smspunifie').style.display = 'none';

        if (!heureSel || !dateYmd || !heureSel.value) return;

        var opt = heureSel.options[heureSel.selectedIndex];
        var kind = opt ? (opt.getAttribute('data-kind') || '') : '';
        var progVal = heureSel.value;
        var isProg = progVal.indexOf('/') !== -1 && kind !== 'corr' && kind !== 'multi';
        // Multi uniquement si case cochée (ou heure déjà marquée transit).
        var multiMode = !!(window.__reprogState.multiMode
            || __reprogAllowMultiChecked()
            || kind === 'multi'
            || kind === 'corr');

        // Multi : l’heure choisie sélectionne l’itinéraire transit (champ Itinéraire visible).
        if (multiMode) {
            var hhMulti = opt
                ? (opt.getAttribute('data-heure') || __reprogHhmm(progVal))
                : __reprogHhmm(progVal);
            var st = window.__reprogState;
            var odLabel = st.nom_ligne || st.axe || '—';
            var t = __reprogDestTargets();

            function applyFromList(list) {
                var codePref = opt ? (opt.getAttribute('data-code-progr') || '') : '';
                __reprogPresentItinerairesHeure(
                    list,
                    hhMulti,
                    codePref,
                    dateYmd,
                    t.escNom || t.destNom || odLabel
                );
            }

            if (st.transitChemins && st.transitChemins.length) {
                applyFromList(st.transitChemins);
                return;
            }
            __reprogLoadMultiTransitForDate(dateYmd, hhMulti);
            return;
        }

        if (isProg) {
            var matchRow = __reprogFindRowByProgVal(progVal, dateYmd);
            var compaga = opt ? (opt.getAttribute('data-compaga') || '') : '';
            if (!compaga && matchRow) {
                compaga = String(matchRow.id_compaga || matchRow.cle_compagnie_arrivee || '');
            }
            var hh = opt ? (opt.getAttribute('data-heure') || __reprogHhmm(progVal)) : '';
            var ligne = opt ? (opt.getAttribute('data-ligne') || '') : '';
            if (!ligne && matchRow) ligne = String(matchRow.nom_ligne || '');
            var hub = opt ? (opt.getAttribute('data-hub-label') || 'normal') : 'normal';
            var cieKey = opt ? (opt.getAttribute('data-cie-key') || '') : '';
            var identL = opt ? (opt.getAttribute('data-ident-ligne') || '') : '';
            if (!identL && matchRow) {
                identL = String(matchRow.ident_ligne || matchRow.ligne_id || '');
            }
            window.__reprogState.mode = 'direct';
            __reprogShowDirectExclusive();
            __reprogSetPost(progVal, compaga, '');
            // Ligne + cie cible = programme choisi (jamais la ligne d’achat CMT).
            __reprogSyncDirectProgMeta(opt, matchRow, matchRow ? __reprogCieName(matchRow) : '');
            // Remplir aussi le select compagnie caché (submit legacy).
            var cieSel = __reprogQ('compagniepunifie');
            if (cieSel) {
                __reprogResetSelect(cieSel, 'Choisissez la compagnie');
                var o = document.createElement('option');
                o.value = progVal;
                o.setAttribute('data-compaga', compaga);
                o.setAttribute('data-cie-key', cieKey);
                o.setAttribute('data-kind', 'direct');
                o.setAttribute('data-ligne', ligne);
                o.setAttribute('data-ident-ligne', identL);
                o.setAttribute('data-heure', hh);
                o.selected = true;
                o.textContent = progVal;
                cieSel.add(o);
            }
            var cieName = matchRow ? (__reprogCieName(matchRow) || '') : '';
            __reprogSetDirectInfo(
                (ligne ? (ligne + ' — ') : '')
                + (cieName ? (cieName + ' — ') : '')
                + hh + ' — ' + hub
            );
            __reprogLoadSiegesDirect(progVal);
            return;
        }

        // Repli HH:MM : transit ancré à cette heure.
        var hhOnly = __reprogHhmm(progVal);
        __reprogLoadMultiTransitForDate(dateYmd, hhOnly);
    }

    function __reprogOnCompagnieChange() {
        var cieSel = __reprogQ('compagniepunifie');
        var dateEl = __reprogQ('datereprog_unifie');
        var heureSel = __reprogQ('heuredepartpunifie');
        var dateYmd = dateEl ? dateEl.value : '';
        var hh = heureSel ? __reprogHhmm(heureSel.value) : '';

        __reprogResetSelect(__reprogQ('numsiegepunifie'), 'Choisissez le siège');
        __reprogSetDirectInfo('');
        if (__reprogQ('smspunifie')) __reprogQ('smspunifie').style.display = 'none';

        if (!cieSel || !cieSel.value || !dateYmd || !hh) {
            __reprogSetPost('', '', '');
            __reprogHideDirect();
            __reprogHideCorr();
            return;
        }

        var opt = cieSel.options[cieSel.selectedIndex];
        var kind = opt ? (opt.getAttribute('data-kind') || 'direct') : 'direct';
        var cieKey = opt ? (opt.getAttribute('data-cie-key') || opt.getAttribute('data-compaga') || '') : '';
        var compaga = opt ? (opt.getAttribute('data-compaga') || '') : '';
        var multi = __reprogCheminsMulti(window.__reprogState.chemins);

        // Direct pour cette compagnie → ligne + date + heure + siège (exclusif).
        if (kind === 'direct' && cieSel.value.indexOf('corr:') !== 0) {
            var directs = __reprogDirectMatchesForCie(dateYmd, hh, cieKey, cieSel.value);
            if (directs.length) {
                __reprogShowDirectExclusive();
                __reprogSetPost(cieSel.value, compaga, '');
                window.__reprogState.mode = 'direct';
                var ligne = opt.getAttribute('data-ligne') || directs[0].nom_ligne || '';
                var dAff = opt.getAttribute('data-date') || dateYmd;
                var hAff = opt.getAttribute('data-heure') || hh;
                __reprogSetDirectInfo(
                    'Ligne : ' + ligne + ' — Date : ' + dAff + ' — Heure : ' + hAff
                );
                __reprogLoadSiegesDirect(cieSel.value);
                return;
            }
        }

        // Sinon correspondances multi-segments.
        if (multi.length) {
            var filtered = multi;
            if (cieKey) {
                var pref = multi.filter(function (ch) {
                    var e0 = __reprogNormalizeEtapes(ch.etapes || ch.legs)[0] || {};
                    return __reprogEtapeCieKey(e0) === String(cieKey);
                });
                if (pref.length) filtered = pref;
            }
            __reprogShowCorrExclusive(
                filtered,
                'Choisissez un itinéraire, puis compagnie / heure / siège pour chaque segment.'
            );
            return;
        }

        __reprogHideDirect();
        __reprogHideCorr();
        __reprogSetPost('', '', '');
        var box = __reprogQ('smspunifie');
        var err = __reprogQ('erreurSmspunifie');
        if (box) box.style.display = 'block';
        if (err) err.textContent = 'Aucun itinéraire disponible pour cette compagnie.';
    }

    function __reprogOnSiegeDirectChange() {
        var siegeSel = __reprogQ('numsiegepunifie');
        var postS = __reprogQ('numsiege_post_unifie');
        if (postS) postS.value = siegeSel ? (siegeSel.value || '') : '';
        if (!siegeSel || !siegeSel.value) return;
        var prog = (__reprogQ('programrepunifie') || {}).value || '';
        __reprogXhrGet(
            window.location.origin + APP_ROOT + '/programmes/verifisieges/'
                + encodeURIComponent(prog) + '/' + encodeURIComponent(siegeSel.value),
            function (donsieg) {
                var errBox = __reprogQ('erreursiegunifie');
                if (donsieg == '' || donsieg === null) {
                    if (errBox) errBox.style.display = 'none';
                    __reprogXhrGet(
                        window.location.origin + APP_ROOT + '/programmes/creersiege/'
                            + encodeURIComponent(prog) + '/' + encodeURIComponent(siegeSel.value),
                        function (dongrep) {
                            var rows = __reprogRowsArray(dongrep);
                            if (rows.length) {
                                __reprogQ('idtamporepunifie').value = rows[0].idtamp || '';
                                __reprogQ('siegselectrepunifie').value = rows[0].numsieg || '';
                            }
                        }
                    );
                } else {
                    siegeSel.value = '';
                    if (postS) postS.value = '';
                    if (errBox) errBox.style.display = 'block';
                    var err = __reprogQ('erreurSiegeunifie');
                    if (err) err.textContent = 'Siège déjà réservé.';
                }
            }
        );
    }

    function __reprogOnCorrChange() {
        var sel = __reprogQ('corr_unifie_select');
        var segs = __reprogQ('corr_segments_unifie');
        if (!sel || sel.value === '') {
            if (segs) segs.innerHTML = '';
            return;
        }
        var ch = window.__reprogState.chemins[parseInt(sel.value, 10)];
        if (!ch) return;
        var etapes = __reprogNormalizeEtapes(ch.etapes || ch.legs);
        if (!etapes.length) {
            if (segs) segs.innerHTML = '<p class="text-danger small">Itinéraire sans segments.</p>';
            return;
        }
        // Afficher tout de suite la cie d’arrivée de l’itinéraire (VIP), pas celle d’achat.
        var cieItin = __reprogCieFromEtapes(etapes);
        if (cieItin) {
            __reprogUpdateCieCibleLabel(cieItin.name || '', cieItin.id || '');
            if (cieItin.id) __reprogSetVal('compgcfunifie', cieItin.id);
        }
        __reprogHideDirect();
        __reprogClearSegPosts();
        if (etapes.length >= 2) {
            window.__reprogState.mode = 'transit';
            __reprogQ('reprog_mode_unifie').value = 'transit';
            __reprogQ('reprog_nbr_seg_unifie').value = String(etapes.length);
        } else {
            // Un seul segment (direct) : même UI segment, commit en mode direct.
            window.__reprogState.mode = 'direct';
            __reprogQ('reprog_mode_unifie').value = 'direct';
            __reprogQ('reprog_nbr_seg_unifie').value = '0';
        }
        __reprogBuildSegments(etapes);
    }

    /** Compagnie d’arrivée préférée d’un itinéraire (dernière jambe, sinon 1ʳᵉ). */
    function __reprogCieFromEtapes(etapes) {
        var list = __reprogNormalizeEtapes(etapes);
        if (!list.length) return null;
        for (var i = list.length - 1; i >= 0; i--) {
            var e = list[i];
            var name = e.nom_compagnie_arrivee || e.nom_compagnie || '';
            var id = String(e.id_compaga || e.cle_compagnie_arrivee || e.cle_compagnie || '');
            if (name || id) {
                return { name: String(name || ''), id: id };
            }
        }
        return null;
    }

    function __reprogLookupRefused(donnees, fallbackMsg) {
        if (!donnees || typeof donnees !== 'object') {
            if (__reprogQ('smspunifie')) __reprogQ('smspunifie').style.display = 'block';
            if (__reprogQ('erreurSmspunifie')) {
                __reprogQ('erreurSmspunifie').textContent =
                    fallbackMsg || 'Cet ticket ne peut pas être reprogrammé ici.';
            }
            return true;
        }
        if (donnees.ok === false || donnees.error === 'gare_refuse') {
            if (__reprogQ('smspunifie')) __reprogQ('smspunifie').style.display = 'block';
            if (__reprogQ('erreurSmspunifie')) {
                __reprogQ('erreurSmspunifie').textContent = donnees.reason
                    || 'Reprogrammation refusée pour ce ticket.';
            }
            return true;
        }
        if (donnees.error === 'retour_non_confirme') {
            if (__reprogQ('smspunifie')) __reprogQ('smspunifie').style.display = 'block';
            if (__reprogQ('erreurSmspunifie')) {
                __reprogQ('erreurSmspunifie').textContent = donnees.reason
                    || 'Ce retour n’est pas encore confirmé. Confirmez-le avant de le reprogrammer.';
            }
            return true;
        }
        if (!donnees.code_passager && !donnees.code_ticket) {
            if (__reprogQ('smspunifie')) __reprogQ('smspunifie').style.display = 'block';
            if (__reprogQ('erreurSmspunifie')) {
                __reprogQ('erreurSmspunifie').textContent =
                    fallbackMsg || 'Cet ticket ne peut pas être reprogrammé ici.';
            }
            return true;
        }
        return false;
    }

    document.querySelectorAll('.addreprog_unifie').forEach(function (btn) {
        var title = __reprogQ('rTitleUnifie');
        if (title) title.textContent = 'REPROGRAMMATION';

        var dateEl = __reprogQ('datereprog_unifie');
        if (dateEl) dateEl.onchange = __reprogOnDateChange;
        var reprogAllowMultiEl = __reprogQ('reprog_allow_multi');
        if (reprogAllowMultiEl && !reprogAllowMultiEl.dataset.bound) {
            reprogAllowMultiEl.dataset.bound = '1';
            reprogAllowMultiEl.addEventListener('change', function () {
                var d = __reprogQ('datereprog_unifie');
                var ymd = d ? d.value : '';
                if (!ymd) return;
                window.__reprogState._multiAutoTried = false;
                window.__reprogState.transitChemins = [];
                __reprogHideDirect();
                __reprogHideCorr();
                __reprogResetSelect(__reprogQ('heuredepartpunifie'), "Choisissez l'heure");
                if (__reprogAllowMultiChecked()) {
                    // Charge les heures de transit ; l’itinéraire apparaît après choix de l’heure.
                    window.__reprogState.multiMode = true;
                    __reprogLoadMultiTransitForDate(ymd, '', true);
                } else {
                    // Retour directs : heures OD gare de report, pas d’itinéraire.
                    window.__reprogState.multiMode = false;
                    __reprogReloadHeuresThenDate(ymd);
                }
            });
        }
        var heurdep = __reprogQ('heuredepartpunifie');
        if (heurdep) heurdep.onchange = __reprogOnHeureChange;
        var cieSel = __reprogQ('compagniepunifie');
        if (cieSel) cieSel.onchange = __reprogOnCompagnieChange;
        var siegeDirect = __reprogQ('numsiegepunifie');
        if (siegeDirect) siegeDirect.onchange = __reprogOnSiegeDirectChange;
        var corrSel = __reprogQ('corr_unifie_select');
        if (corrSel) corrSel.onchange = __reprogOnCorrChange;
        var plusItin = __reprogQ('corr_unifie_plus');
        if (plusItin) plusItin.onclick = __reprogOnPlusItineraire;

        var infos = __reprogQ('reprogrammer_infos_unifie');
        if (infos) {
            infos.onclick = function () {
                var cocl = String((__reprogQ('code_lookup_unifie') || {}).value || '').trim();
                var mode = __reprogLookupMode();

                __reprogResetUi();
                if (__reprogQ('smspunifie')) __reprogQ('smspunifie').style.display = 'none';
                if (__reprogQ('billetrepunifie')) __reprogQ('billetrepunifie').style.display = 'none';

                if (!cocl) {
                    if (__reprogQ('smspunifie')) __reprogQ('smspunifie').style.display = 'block';
                    if (__reprogQ('erreurSmspunifie')) {
                        __reprogQ('erreurSmspunifie').textContent = 'Saisissez un code ticket.';
                    }
                    return;
                }

                __reprogXhrGet(
                    window.location.origin + APP_ROOT
                        + '/reprogrammes/lookup_unifie?mode=' + encodeURIComponent(mode)
                        + '&code=' + encodeURIComponent(cocl)
                        + __reprogSessionGareParam(),
                    function (donnees) {
                        if (__reprogLookupRefused(donnees, 'Cet ticket ne peut pas être reprogrammé ici.')) {
                            return;
                        }

                        var infosWrap = __reprogQ('reprog_infos_wrap');
                        if (infosWrap) infosWrap.style.display = 'grid';
                        __reprogQ('nomclpunifie').textContent = 'NOM: ' + (donnees.nom_client || '');
                        __reprogQ('prenomclpunifie').textContent = 'PRENOM: ' + (donnees.prenom_client || '');
                        __reprogQ('contactclpunifie').textContent = 'CONTACT: ' + (donnees.contact_client || '');
                        __reprogQ('refclpunifie').textContent = 'CNIB: ' + (donnees.num_CNIB || '');
                        var destEsc = donnees.nom_dest_vente || '';
                        var codeEscVente = String(donnees.code_gadest_vente || '').trim();
                        var gdParent = String(donnees.gadest_lg || donnees.gadest_od || '').trim();
                        var isEsc = parseInt(donnees.est_escale_vente, 10) === 1
                            || (donnees.id_escale_vente && String(donnees.id_escale_vente) !== '0')
                            || (codeEscVente !== '' && gdParent !== ''
                                && codeEscVente.toUpperCase() !== gdParent.toUpperCase());
                        if (!destEsc && isEsc) {
                            destEsc = donnees.dest_affiche || codeEscVente || '';
                        }
                        var nomDep = String(donnees.nom_gaep_od || donnees.nom_gaep || '').trim();
                        var nomArr = String(donnees.nom_gadest_od || donnees.nom_gadest || '').trim();
                        var ligneParent = donnees.nom_ligne_od || donnees.nom_ligne_parent || donnees.nom_ligne || '';
                        if (nomDep && nomArr && !ligneParent) {
                            ligneParent = __reprogStripCieSuffix(nomDep) + '-' + __reprogStripCieSuffix(nomArr);
                        }
                        if (parseInt(donnees.est_transit, 10) === 1 && donnees.direction_affiche) {
                            __reprogQ('directionclpunifie').textContent = 'DIRECTION: ' + donnees.direction_affiche;
                        } else if (isEsc && donnees.direction_affiche) {
                            __reprogQ('directionclpunifie').textContent = 'DIRECTION: ' + donnees.direction_affiche;
                        } else if (isEsc) {
                            __reprogQ('directionclpunifie').textContent =
                                'DIRECTION: ' + (__reprogStripCieSuffix(nomDep) || donnees.gaexp_lg || '') + ' → escale ' + destEsc
                                + (ligneParent ? (' (ligne ' + ligneParent + ')') : '');
                        } else {
                            __reprogQ('directionclpunifie').textContent =
                                'DIRECTION: ' + (__reprogStripCieSuffix(nomDep) || donnees.gaexp_lg || '') + ' → '
                                + (__reprogStripCieSuffix(nomArr) || donnees.gadest_lg || '')
                                + (ligneParent ? (' — ' + ligneParent) : '');
                        }
                        if (__reprogQ('escaleclpunifie')) {
                            __reprogQ('escaleclpunifie').textContent = isEsc
                                ? ('DESTINATION TICKET: escale ' + destEsc
                                    + (ligneParent ? (' sur ' + ligneParent) : '')
                                    + ' (conservée — pas le terminus)')
                                : '';
                            __reprogQ('escaleclpunifie').style.display = isEsc ? '' : 'none';
                        }
                        __reprogQ('codeclpunifie').textContent =
                            'TICKET: ' + (donnees.code_ticket || '') + ' / PASS: ' + (donnees.code_passager || '');
                        __reprogQ('heureclpunifie').textContent =
                            'TICKET (origine): ' + (donnees.heure || '') + ' — SIÈGE: ' + (donnees.num_siege_categorie || '')
                            + ' — DATE: ' + (donnees.date_progr || '');
                        var cieArr = donnees.nom_compagnie || '';
                        var cieDep = donnees.nom_compagnie_depart || '';
                        window.__reprogState.cieOrigName = cieArr || '';
                        __reprogQ('compagnieclpunifie').textContent = cieArr
                            ? ('COMPAGNIE ticket: ' + cieArr + (cieDep && cieDep !== cieArr ? ' (dép. ' + cieDep + ')' : '')
                                + ' — choisissez un départ après la date')
                            : '';
                        __reprogQ('prixclpunifie').textContent =
                            'PRIX: ' + (donnees.prixvente != null ? donnees.prixvente : '')
                            + (parseInt(donnees.est_retour, 10) === 1
                                ? (donnees.prix_source === 'prixretour' ? ' (retour)' : ' — RETOUR CONFIRMÉ')
                                : '');

                        __reprogQ('passerpunifie').value = donnees.code_passager || '';
                        __reprogQ('idclpasseridunifie').value = donnees.ligne_id || '';
                        __reprogQ('client_idpunifie').value = donnees.id_client_pass || '';
                        __reprogQ('pasnompunifie').value = donnees.nom_client || '';
                        __reprogQ('pasprenompunifie').value = donnees.prenom_client || '';
                        __reprogQ('pascontactpunifie').value = donnees.contact_client || '';
                        __reprogQ('pascnibpunifie').value = donnees.num_CNIB || '';
                        __reprogQ('pasdatepunifie').value = donnees.date_delivre || '';
                        __reprogQ('nsiegepunifie').value = donnees.num_siege_categorie || '';
                        __reprogQ('delivrelieunifie').value = donnees.lieu_delivre || '';
                        __reprogQ('depoldunifie').value = donnees.code_pro || '';
                        __reprogQ('id_compaga_unifie').value = donnees.id_compaga || '';
                        __reprogQ('codeidunifie').value = donnees.code_passager || '';
                        __reprogQ('codeticketsunifie').value = donnees.tamponcod || '';
                        __reprogQ('lgcodeticketsunifie').value = donnees.tamponcodtr || '';
                        __reprogQ('codenonpunifie').value = donnees.code_non_pass || '';
                        __reprogQ('statconfunifie').value = donnees.statut_confirme || '';
                        __reprogQ('statrepunifie').value = donnees.statut_reprog || '';
                        __reprogQ('programrepunifie').value = donnees.code_progr || '';
                        __reprogQ('depgidunifie').value = donnees.gaexp_lg || '';
                        __reprogQ('dateventerepunifie').value = donnees.datep_create || '';
                        __reprogQ('gareidentifunifie').value = donnees.gareidentif || '';
                        __reprogQ('departclientidgareunifie').value = donnees.departclient_idgare || '';
                        // Préférer la saisie : JSON_NUMERIC_CHECK legacy transformait
                        // 1118765E296 → 1.118765e+302 (String() ne récupère pas le code).
                        (function () {
                            var typed = String((__reprogQ('code_lookup_unifie') || {}).value || '').trim();
                            var raw = donnees.code_ticket;
                            var ct = (raw != null && raw !== '') ? String(raw).trim() : '';
                            if (!ct || /e[+-]\d+$/i.test(ct)) {
                                ct = typed;
                            }
                            __reprogQ('codeclient_ticket_unifie').value = ct;
                        })();
                        __reprogQ('prixventeunifie').value = donnees.prixvente != null ? donnees.prixvente : '';
                        __reprogQ('gaexp_unifie').value = donnees.gaexp_lg || '';
                        __reprogQ('gadest_unifie').value = donnees.gadest_lg || '';
                        __reprogQ('axe_unifie').value = (donnees.gaexp_lg || '') + '-' + (donnees.gadest_lg || '');
                        if (__reprogQ('id_escale_vente_reprog')) {
                            __reprogQ('id_escale_vente_reprog').value = isEsc && donnees.id_escale_vente
                                ? String(donnees.id_escale_vente) : '';
                        }
                        if (__reprogQ('code_gadest_vente_reprog')) {
                            __reprogQ('code_gadest_vente_reprog').value = isEsc
                                ? (donnees.code_gadest_vente || '') : '';
                        }
                        if (__reprogQ('nom_dest_vente_reprog')) {
                            __reprogQ('nom_dest_vente_reprog').value = isEsc
                                ? (donnees.nom_dest_vente || destEsc || '') : '';
                        }

                        window.__reprogState.gaexp = donnees.gaexp_lg || '';
                        // Terminus de la ligne PARENT (ex. ABI41), jamais le code escale (FER44).
                        window.__reprogState.gadest = donnees.gadest_lg || donnees.gadest_od || '';
                        window.__reprogState.nom_gaep = __reprogStripCieSuffix(donnees.nom_gaep_od || donnees.nom_gaep || '');
                        window.__reprogState.nom_gadest = __reprogStripCieSuffix(donnees.nom_gadest_od || donnees.nom_gadest || '');
                        window.__reprogState.axe = (window.__reprogState.gaexp || '') + '-' + (window.__reprogState.gadest || '');
                        // Éviter String(...).trim() minifié en String(x.trim(), y) (casse le bundle guichet).
                        var nomLigneCat = donnees.nom_ligne_od
                            || donnees.nom_ligne_parent
                            || donnees.nom_ligne
                            || donnees.ligne_retour
                            || (window.__reprogState.nom_gaep && window.__reprogState.nom_gadest
                                ? (window.__reprogState.nom_gaep + '-' + window.__reprogState.nom_gadest)
                                : '')
                            || '';
                        window.__reprogState.nom_ligne = String(nomLigneCat).trim();
                        window.__reprogState.axesOd = [];
                        window.__reprogState.exclude = donnees.code_progr || '';
                        window.__reprogState.prix = donnees.prixvente != null ? String(donnees.prixvente) : '';
                        window.__reprogState.prixLegs = { 1: window.__reprogState.prix };
                        window.__reprogState.id_escale = isEsc && donnees.id_escale_vente
                            ? String(donnees.id_escale_vente) : '';
                        window.__reprogState.dest_escale = isEsc ? (destEsc || '') : '';
                        window.__reprogState.tarif = (donnees.typetarif != null && String(donnees.typetarif).trim() !== '')
                            ? String(donnees.typetarif).trim()
                            : '1';
                        if (__reprogQ('gadest_unifie')) {
                            __reprogQ('gadest_unifie').value = window.__reprogState.gadest || '';
                        }
                        if (__reprogQ('axe_unifie')) {
                            __reprogQ('axe_unifie').value = window.__reprogState.axe || '';
                        }
                        window.__reprogState.tamponcodtr = donnees.tamponcodtr || '';
                        window.__reprogState.lookup1Done = true;
                        window.__reprogState.legsVerified = { 1: true };
                        window.__reprogState.isRetourConfirme = parseInt(donnees.est_retour, 10) === 1;
                        var sgEl = document.querySelector('input[name=sousgareconnect]');
                        window.__reprogState.sgid = (sgEl && sgEl.value) ? sgEl.value : '0';
                        // Gare de départ provisoire (rafraîchie après OD transit ci-dessous).
                        if (donnees.gareidentif && !window.__reprogState.gaexp) {
                            window.__reprogState.gaexp = String(donnees.gareidentif);
                        }
                        window.__reprogState.gid = __reprogResolveGareDepart();

                        var days = (new Date(__reprogQ('actueldaterepunifie').value).getTime()
                            - new Date(__reprogQ('dateventerepunifie').value).getTime()) / (1000 * 3600 * 24);
                        if (days >= 31) {
                            __reprogQ('billetrepunifie').style.display = 'block';
                            __reprogQ('billetSmsrepunifie').textContent =
                                'Billet non valable, la durée de validité est dépassée.';
                            return;
                        }

                        var nbrJ = parseInt(donnees.nbr_jambes, 10) || 1;
                        var estTr = parseInt(donnees.est_transit, 10) === 1 || nbrJ >= 2;
                        if (nbrJ > 4) nbrJ = 4;
                        window.__reprogState.isTransitTicket = estTr;
                        window.__reprogState.nbrJambes = estTr ? nbrJ : 1;
                        window.__reprogState.jambesExpected = Array.isArray(donnees.jambes) ? donnees.jambes : [];
                        var hidTr = __reprogQ('reprog_is_transit_ticket');
                        if (hidTr) hidTr.value = estTr ? '1' : '0';
                        var nOrig = __reprogQ('reprog_nbr_jambes_origine');
                        if (nOrig) nOrig.value = String(window.__reprogState.nbrJambes);
                        window.__reprogState.lookup2Done = !estTr;

                        // Transit : OD globale (1ʳᵉ départ → dernière arrivée), pas la ligne du code saisi.
                        if (estTr) {
                            __reprogApplyOdGlobale(donnees);
                            __reprogApplyOdFromLegs();
                        }
                        __reprogEnsureNomLigne(donnees);
                        window.__reprogState.nomLigneOd = window.__reprogState.nom_ligne || '';
                        // Hub cas E : ne jamais écraser le nom_ligne d’un ticket escale
                        // (sinon BOBO-ABIDJANCIT → BANFORA-ABIDJANCIT → 2 segments).
                        if (parseInt(donnees.hub_cas_e, 10) === 1 && !window.__reprogState.id_escale) {
                            window.__reprogState.hubCasEMsg = donnees.hub_cas_e_msg
                                || 'Ticket réeligné sur le tronçon hub (prix cohérent).';
                            if (donnees.hub_cas_e_nom_ligne) {
                                window.__reprogState.nom_ligne = String(donnees.hub_cas_e_nom_ligne).trim();
                                window.__reprogState.nomLigneOd = window.__reprogState.nom_ligne;
                            }
                            if (__reprogQ('replignunifie') && window.__reprogState.nom_ligne) {
                                __reprogQ('replignunifie').value = window.__reprogState.nom_ligne;
                            }
                        } else {
                            window.__reprogState.hubCasEMsg = '';
                        }
                        // Ancre programmes = gare qui reporte (session), pas gareidentif ticket.
                        window.__reprogState.gid = __reprogResolveGareReport();
                        if (!window.__reprogState.gid && donnees.gareidentif) {
                            window.__reprogState.gid = String(donnees.gareidentif);
                        }

                        var kindLabel = window.__reprogState.isRetourConfirme
                            ? 'Retour confirmé'
                            : 'Ticket';
                        var det = __reprogQ('reprog_transit_detect_msg');
                        if (det) {
                            var odLbl = window.__reprogState.nom_ligne || window.__reprogState.axe || '';
                            if (!window.__reprogState.nom_ligne) {
                                det.style.display = 'block';
                                det.className = 'small text-danger mb-1';
                                det.textContent = 'Nom de ligne manquant sur ce ticket — report bloqué.';
                            } else if (estTr) {
                                det.style.display = 'block';
                                det.className = 'small text-info mb-1';
                                det.textContent = kindLabel + ' vendu en transit ('
                                    + window.__reprogState.nbrJambes
                                    + ' codes). Recherche sur OD '
                                    + odLbl
                                    + (window.__reprogState.axe ? (' (' + window.__reprogState.axe + ')') : '')
                                    + ' — les directs sont proposés en priorité s’ils existent.';
                            } else if (window.__reprogState.isRetourConfirme) {
                                det.style.display = 'block';
                                det.className = 'small text-info mb-1';
                                det.textContent = 'Retour confirmé détecté — ligne '
                                    + (odLbl || (window.__reprogState.axe || ''))
                                    + '. Choisissez une date puis un itinéraire.';
                            } else {
                                det.style.display = 'block';
                                det.className = 'small text-muted mb-1';
                                det.textContent = 'Ticket direct détecté'
                                    + (odLbl ? (' — ' + odLbl) : '') + '.';
                            }
                        }

                        if (!window.__reprogState.nom_ligne) {
                            if (__reprogQ('smspunifie')) __reprogQ('smspunifie').style.display = 'block';
                            if (__reprogQ('erreurSmspunifie')) {
                                __reprogQ('erreurSmspunifie').textContent =
                                    'Nom de ligne introuvable : report impossible.';
                            }
                            return;
                        }

                        if (estTr) {
                            __reprogFillJambeScope(
                                window.__reprogState.nbrJambes,
                                window.__reprogState.jambesExpected
                            );
                            __reprogBuildExtraCodeFields(
                                window.__reprogState.nbrJambes,
                                window.__reprogState.jambesExpected,
                                donnees.code_ticket || cocl
                            );
                            if (__reprogQ('smspunifie')) __reprogQ('smspunifie').style.display = 'block';
                            if (__reprogQ('erreurSmspunifie')) {
                                var baseCt = String(donnees.code_ticket || cocl || '').trim();
                                var otherCodes = [];
                                (window.__reprogState.jambesExpected || []).forEach(function (j) {
                                    var ct = j && String(j.code_ticket || '').trim();
                                    if (ct && ct.toUpperCase() !== baseCt.toUpperCase()
                                        && otherCodes.indexOf(ct) < 0) {
                                        otherCodes.push(ct);
                                    }
                                });
                                if (otherCodes.length) {
                                    __reprogQ('erreurSmspunifie').textContent =
                                        '1er code OK. Vérifiez le(s) code(s) des autres jambes : '
                                        + otherCodes.join(', ') + '.';
                                } else {
                                    var bisHint = baseCt + 'B';
                                    __reprogQ('erreurSmspunifie').textContent =
                                        '1er code OK. Pour la 2ᵉ jambe, saisissez le même code + B (ex. '
                                        + bisHint + ')'
                                        + (window.__reprogState.nbrJambes > 2
                                            ? ' ; 3ᵉ = +C, 4ᵉ = +D.'
                                            : '.');
                                }
                            }
                            return;
                        }

                        __reprogFillJambeScope(1, null);
                        __reprogOpenChoixIfReady(dateEl);
                    }
                );
            };
        }

        var resetBtn = __reprogQ('reseunifie');
        if (resetBtn) {
            resetBtn.onclick = function () {
                var idtap = (__reprogQ('idtamporepunifie') || {}).value || '';
                var sieg = (__reprogQ('siegselectrepunifie') || {}).value || '';
                if (!idtap) return;
                __reprogXhrGet(
                    window.location.origin + APP_ROOT + '/programmes/deltamponsieg/'
                        + encodeURIComponent(idtap) + '/' + encodeURIComponent(sieg),
                    function () {}
                );
            };
        }

        // Ouverture modal : fixer l’action du formulaire (ne pas préparer le POST ici).
        btn.addEventListener('click', function () {
            var form = __reprogQ('rFormUnifie');
            if (form && btn.dataset.cle_compagnie) {
                form.setAttribute(
                    'action',
                    APP_ROOT + '/Reprogrammes/updatetransit/' + btn.dataset.cle_compagnie
                );
            }
        });
    });

    // Submit : un seul listener (évite les doublons si plusieurs boutons toolbar).
    (function () {
        var formEl = __reprogQ('rFormUnifie');
        if (!formEl || formEl.getAttribute('data-reprog-submit-bound') === '1') {
            return;
        }
        formEl.setAttribute('data-reprog-submit-bound', '1');
        formEl.addEventListener('submit', function (ev) {
            // Anti double-clic EPSON (multi-jambes) : un 2ᵉ POST annulait souvent
            // la navigation vers l’impression au profit du refus « déjà reprogrammé ».
            if (formEl.dataset.reprogSubmitting === '1') {
                ev.preventDefault();
                return false;
            }
            if (window.__reprogState.isTransitTicket && !__reprogAllLegsVerified()) {
                ev.preventDefault();
                alert('Ticket transit : vérifiez tous les codes avant de reporter.');
                return false;
            }
            var etapes = window.__reprogState.etapes || [];

            // Multi-segments (correspondances)
            if (window.__reprogState.mode === 'transit' && etapes.length >= 2) {
                var prep = __reprogPrepareTransitSubmit();
                if (!prep.ok) {
                    ev.preventDefault();
                    alert(prep.msg || 'Itinéraire incomplet.');
                    return false;
                }
                formEl.dataset.reprogSubmitting = '1';
                // Garder epsontransit dans le POST même si le bouton est désactivé.
                if (!formEl.querySelector('input[name="epsontransit"][data-reprog-epson-mirror="1"]')) {
                    var mirror = document.createElement('input');
                    mirror.type = 'hidden';
                    mirror.name = 'epsontransit';
                    mirror.value = 'EPSON';
                    mirror.setAttribute('data-reprog-epson-mirror', '1');
                    formEl.appendChild(mirror);
                }
                var epsonBtn = __reprogQ('reprog_submit_epson');
                if (epsonBtn) {
                    epsonBtn.disabled = true;
                }
                return true;
            }

            // Itinéraire à 1 segment (direct via liste) : posts classiques.
            if (etapes.length === 1 && window.__reprogState.segData
                && window.__reprogState.segData[0]) {
                var synced = __reprogSyncSegPost(0);
                if (!synced || !synced.prog || !synced.siege) {
                    ev.preventDefault();
                    alert('Complétez compagnie, heure et siège du segment.');
                    return false;
                }
                __reprogClearSegPosts();
                __reprogQ('reprog_mode_unifie').value = 'direct';
                __reprogQ('reprog_nbr_seg_unifie').value = '0';
                __reprogSetPost(synced.prog, synced.compaga, synced.siege);
                if (synced.row) {
                    __reprogQ('catreprogrammeunifie').value = synced.row.categori || '';
                    if (synced.row.nom_ligne) {
                        __reprogSetVal('replignunifie', synced.row.nom_ligne);
                    }
                    if (synced.row.ident_ligne || synced.row.ligne_id) {
                        __reprogSetVal('idreplignunifie', synced.row.ident_ligne || synced.row.ligne_id);
                    }
                }
                // Transit → direct : poster le prix TOTAL des jambes vérifiées.
                if (window.__reprogState.isTransitTicket) {
                    var totD = __reprogPrixRef();
                    __reprogSetVal('prixventeunifie', totD);
                    __reprogSetVal('prixventeunifie_ref', totD);
                }
                return true;
            }

            __reprogClearSegPosts();
            __reprogQ('reprog_mode_unifie').value = 'direct';
            var heureSel = __reprogQ('heuredepartpunifie');
            var cie = __reprogQ('compagniepunifie');
            var sie = __reprogQ('numsiegepunifie');
            var progVal = '';
            var compaga = '';
            var oMeta = null;
            if (heureSel && heureSel.value && String(heureSel.value).indexOf('/') !== -1) {
                progVal = heureSel.value;
                oMeta = heureSel.options[heureSel.selectedIndex];
                compaga = oMeta ? (oMeta.getAttribute('data-compaga') || '') : '';
            } else if (cie && cie.value && cie.value.indexOf('corr:') !== 0) {
                progVal = cie.value;
                oMeta = cie.options[cie.selectedIndex];
                compaga = oMeta ? (oMeta.getAttribute('data-compaga') || '') : '';
            }
            if (!progVal || !sie || !sie.value) {
                ev.preventDefault();
                alert('Choisissez l\'heure (départ programme) et le siège.');
                return false;
            }
            var dateElSub = __reprogQ('datereprog_unifie');
            var rowSub = __reprogFindRowByProgVal(
                progVal,
                dateElSub ? dateElSub.value : ''
            );
            if (!compaga && rowSub) {
                compaga = String(rowSub.id_compaga || rowSub.cle_compagnie_arrivee || '');
            }
            // Resync ligne/cie du programme choisi avant POST (anti remap hub autre cie).
            __reprogSyncDirectProgMeta(
                oMeta,
                rowSub,
                rowSub ? __reprogCieName(rowSub) : ''
            );
            if (rowSub && (rowSub.id_compaga || rowSub.cle_compagnie_arrivee)) {
                compaga = String(rowSub.id_compaga || rowSub.cle_compagnie_arrivee);
            } else if (oMeta && oMeta.getAttribute('data-compaga')) {
                compaga = oMeta.getAttribute('data-compaga') || compaga;
            }
            __reprogSetPost(progVal, compaga, sie.value);
            if (window.__reprogState.isTransitTicket) {
                var tot = __reprogPrixRef();
                __reprogSetVal('prixventeunifie', tot);
                __reprogSetVal('prixventeunifie_ref', tot);
            }
            return true;
        });
    })();
});
