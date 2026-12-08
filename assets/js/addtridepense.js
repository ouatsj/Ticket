document.addEventListener('DOMContentLoaded', () => {

    document.querySelectorAll('.addtridepense').forEach(function (e) {
        var title = document.querySelector('h3#depTitle');
        if (title) {
            title.innerHTML = `TRI DEPENSES`;
        }

        var gpinf = document.querySelector('#dtype');
        var typo = document.querySelector('#gtype');
        var gnom = document.querySelector('#gnom');
        var root = (typeof APP_ROOT !== 'undefined') ? APP_ROOT : '';

        function resetSelect(select, placeholder) {
            if (!select) {
                return;
            }
            select.options.length = 0;
            var keep = document.createElement('option');
            keep.value = '';
            keep.textContent = placeholder || '';
            select.appendChild(keep);
            select.selectedIndex = 0;
        }

        function parseList(raw) {
            try {
                var text = (raw || '').trim();
                if (!text || (text.charAt(0) !== '[' && text.charAt(0) !== '{')) {
                    return [];
                }
                var data = JSON.parse(text);
                if (Array.isArray(data)) {
                    return data;
                }
                if (data && typeof data === 'object') {
                    return Object.keys(data).map(function (k) { return data[k]; });
                }
            } catch (err) {
                return [];
            }
            return [];
        }

        if (gpinf !== null) {
            gpinf.onchange = () => {
                resetSelect(typo, 'choississez genre');
                resetSelect(gnom, 'choississez nom');

                var verificationtypinfo = String(gpinf.options[gpinf.selectedIndex].value || '').trim();
                if (!verificationtypinfo) {
                    return;
                }

                var httpInfostypinfo = window.XMLHttpRequest
                    ? new XMLHttpRequest()
                    : new ActiveXObject('Microsoft.XMLHTTP');

                // Query string : évite Facture%20 / accents cassés en segment d'URL.
                httpInfostypinfo.open(
                    'GET',
                    window.location.origin + root + '/depenses/listegenre?ty=' + encodeURIComponent(verificationtypinfo),
                    true
                );
                httpInfostypinfo.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
                httpInfostypinfo.setRequestHeader('Accept', 'application/json');
                httpInfostypinfo.onload = () => {
                    if (!typo) {
                        return;
                    }
                    resetSelect(typo, 'choississez genre');
                    var list = parseList(httpInfostypinfo.responseText);
                    for (var i = 0; i < list.length; i++) {
                        if (!list[i] || list[i].genre_depens == null) {
                            continue;
                        }
                        var label = String(list[i].genre_depens).trim();
                        if (!label) {
                            continue;
                        }
                        var opt = document.createElement('option');
                        opt.value = label;
                        opt.textContent = label;
                        typo.appendChild(opt);
                    }
                };
                httpInfostypinfo.onerror = function () {
                    resetSelect(typo, 'choississez genre');
                };
                httpInfostypinfo.send();
            };
        }

        if (typo !== null) {
            typo.onchange = () => {
                resetSelect(gnom, 'choississez nom');

                var idcaissEl = document.querySelector('#idcaiss');
                var idcaid = idcaissEl ? String(idcaissEl.value || '').trim() : '';
                var typedepchoisi = gpinf
                    ? String(gpinf.options[gpinf.selectedIndex].value || '').trim()
                    : '';
                var ficationtypinfo = String(typo.options[typo.selectedIndex].value || '').trim();

                if (!idcaid || !typedepchoisi || !ficationtypinfo) {
                    return;
                }

                var Infostypinfo = window.XMLHttpRequest
                    ? new XMLHttpRequest()
                    : new ActiveXObject('Microsoft.XMLHTTP');

                var form = document.querySelector('#dpForm');
                var sgEl = form ? form.querySelector('[name="sousgareconnect"]') : null;
                var opsEl = form ? form.querySelector('[name="escale_ops"]') : null;
                var qs = [
                    'ica=' + encodeURIComponent(idcaid),
                    'type=' + encodeURIComponent(typedepchoisi),
                    'genre=' + encodeURIComponent(ficationtypinfo)
                ];
                if (opsEl && opsEl.value) {
                    qs.push('escale_ops=' + encodeURIComponent(opsEl.value));
                } else if (sgEl && sgEl.value) {
                    qs.push('sousgare=' + encodeURIComponent(sgEl.value));
                }

                Infostypinfo.open(
                    'GET',
                    window.location.origin + root + '/depenses/listenom?' + qs.join('&'),
                    true
                );
                Infostypinfo.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
                Infostypinfo.setRequestHeader('Accept', 'application/json');
                Infostypinfo.onload = () => {
                    if (!gnom) {
                        return;
                    }
                    resetSelect(gnom, 'choississez nom');
                    var list = parseList(Infostypinfo.responseText);
                    for (var i = 0; i < list.length; i++) {
                        if (!list[i] || list[i].nom_perso == null) {
                            continue;
                        }
                        var label = String(list[i].nom_perso).trim();
                        if (!label) {
                            continue;
                        }
                        var opt = document.createElement('option');
                        opt.value = label;
                        opt.textContent = label;
                        gnom.appendChild(opt);
                    }
                };
                Infostypinfo.onerror = function () {
                    resetSelect(gnom, 'choississez nom');
                };
                Infostypinfo.send();
            };
        }

        e.onclick = function () {
            var listedepense = document.querySelector('#dpForm');
            if (listedepense) {
                listedepense.setAttribute(
                    'action',
                    root + '/Rapport/depense/' + e.dataset.cle_compagnie
                );
            }
        };
    });
});
