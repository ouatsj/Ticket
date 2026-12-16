<?php defined('BASEPATH') OR exit('No direct script access allowed');

if (!function_exists('ticket_impression_prix')) {
    /**
     * Prix affiché sur le ticket : prix réellement encaissé (prixvente), pas le tarif catalogue.
     */
    function ticket_impression_prix($row, $fallback = 0)
    {
        if (!$row || !is_object($row)) {
            return $fallback;
        }
        if (isset($row->prixvente) && $row->prixvente !== null && $row->prixvente !== '') {
            return (float) $row->prixvente;
        }
        if (isset($row->prix) && $row->prix !== null && $row->prix !== '') {
            return (float) $row->prix;
        }
        return $fallback;
    }
}

if (!function_exists('ticket_est_gratuit')) {
    /**
     * True si le montant encaissé est nul (0, "0", "0.00", 0.0, …).
     * Remplace les tests fragiles === '0.00' des vues ticket.
     */
    function ticket_est_gratuit($prixvente)
    {
        if ($prixvente === null || $prixvente === '') {
            return false;
        }
        return abs((float) $prixvente) < 0.005;
    }
}

if (!function_exists('ticket_libelle_prix')) {
    /**
     * Libellé d'impression : TICKET GRATUIT si 0 F, sinon montant FCFA.
     *
     * @param mixed $prixvente
     * @param int|float $multiplicateur 2 pour aller-retour (prix × 2)
     * @param string $suffix Ex. FCFA
     */
    function ticket_libelle_prix($prixvente, $multiplicateur = 1, $suffix = 'FCFA')
    {
        if (ticket_est_gratuit($prixvente)) {
            return 'TICKET GRATUIT';
        }
        $m = (float) $multiplicateur;
        if ($m < 1) {
            $m = 1;
        }
        return number_format((float) $prixvente * $m, 0, '', ' ') . $suffix;
    }
}

if (!function_exists('ticket_prix_catalogue_rows')) {
    /**
     * Tarifs catalogue actifs pour une ligne_heure + typetarif + gare de départ.
     * Même règles que Tarifications_model::pri (actif_taf=1, datefin valide).
     *
     * @return array
     */
    function ticket_prix_catalogue_rows($ekey, $ligne_heure_id, $typetarif, $gare_depart)
    {
        if ($ekey === '' || $ligne_heure_id === '' || $ligne_heure_id === null || $gare_depart === '' || $gare_depart === null) {
            return array();
        }

        $CI =& get_instance();
        $key = function_exists('mdate') ? mdate('%Y-%m-%d', now()) : date('Y-m-d');
        $ekey = $CI->db->escape_str($ekey);
        $th = $CI->db->escape_str($ligne_heure_id);
        $tf = $CI->db->escape_str($typetarif);
        $gid = $CI->db->escape_str($gare_depart);

        $sql = "SELECT tf.prix, tf.typeclient_id, tf.typetarif_id, tf.id_garedepart
            FROM tarification tf
            JOIN type_client tc ON tf.typeclient_id = tc.idtyp
            JOIN tarifs t ON tf.typetarif_id = t.id_tarifs
            JOIN gare_exp ex ON tf.id_garedepart = ex.code_gaexp
            JOIN ligne_heure lh ON tf.ligne_heure_id = lh.id_ligneheure
            JOIN heures h ON lh.heure_identif = h.id_heure
            JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
            JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
            JOIN entreprise e ON c.id_entrep = e.id_entreprise
            WHERE e.ekey = '{$ekey}'
              AND tf.ligne_heure_id = '{$th}'
              AND ex.code_gaexp = '{$gid}'
              AND t.datefin >= '{$key}'
              AND h.h_active = 1
              AND tf.actif_taf = 1
              AND tf.typetarif_id = '{$tf}'
            ORDER BY CASE WHEN tf.typeclient_id = 1 THEN 0 ELSE 1 END, tf.prix ASC";

        $q = $CI->db->query($sql);
        return $q ? $q->result() : array();
    }
}

if (!function_exists('ticket_prix_gare_ligne')) {
    /**
     * Gare d'expédition catalogue de la ligne (gaexp_lg), fallback si gare programme absente.
     */
    function ticket_prix_gare_ligne($ligne_heure_id)
    {
        if ($ligne_heure_id === '' || $ligne_heure_id === null) {
            return null;
        }
        $CI =& get_instance();
        $th = $CI->db->escape_str($ligne_heure_id);
        $row = $CI->db->query(
            "SELECT lg.gaexp_lg
             FROM ligne_heure lh
             JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
             WHERE lh.id_ligneheure = '{$th}'
             LIMIT 1"
        )->row();

        return ($row && !empty($row->gaexp_lg)) ? $row->gaexp_lg : null;
    }
}

if (!function_exists('ticket_prix_depuis_programme')) {
    /**
     * Force le prix vente selon le programme + gare du programme (pas la gare de session).
     * - Si le prix POST correspond déjà à un tarif catalogue valide → on le conserve
     *   (réduction élève/étudiant/etc. toujours possible).
     * - Sinon → on force le tarif Adulte (typeclient 1) ou le premier tarif trouvé.
     * - Si aucun tarif → on garde le prix POST (ne casse pas les cas limites).
     *
     * @param string      $code_pro
     * @param mixed       $prix_poste
     * @param string|null $gare_depart  override optionnel (sinon programme.gareidentif puis gaexp_lg)
     * @return float|string
     */
    function ticket_prix_depuis_programme($code_pro, $prix_poste, $gare_depart = null)
    {
        if ($code_pro === null || $code_pro === '') {
            return $prix_poste;
        }

        $CI =& get_instance();
        $ekey = null;
        if (isset($CI->session) && isset($CI->session->company) && !empty($CI->session->company->ekey)) {
            $ekey = $CI->session->company->ekey;
        }
        if ($ekey === null) {
            return $prix_poste;
        }

        $cp = $CI->db->escape_str($code_pro);
        $prog = $CI->db->query(
            "SELECT pr.code_progr, pr.id_heur, pr.typetarif, pr.gareidentif, lg.gaexp_lg
             FROM programme pr
             LEFT JOIN ligne_heure lh ON lh.id_ligneheure = pr.id_heur
             LEFT JOIN lignes lg ON lg.ident_ligne = lh.ligne_id
             WHERE pr.code_progr = '{$cp}'
             LIMIT 1"
        )->row();

        if (!$prog || empty($prog->id_heur)) {
            return $prix_poste;
        }

        $tf = ($prog->typetarif !== null && $prog->typetarif !== '') ? $prog->typetarif : 1;
        $gares = array();
        if ($gare_depart !== null && $gare_depart !== '') {
            $gares[] = $gare_depart;
        }
        if (!empty($prog->gareidentif)) {
            $gares[] = $prog->gareidentif;
        }
        if (!empty($prog->gaexp_lg)) {
            $gares[] = $prog->gaexp_lg;
        }
        $gares = array_values(array_unique($gares));

        $rows = array();
        foreach ($gares as $gid) {
            $rows = ticket_prix_catalogue_rows($ekey, $prog->id_heur, $tf, $gid);
            if (!empty($rows)) {
                break;
            }
        }

        if (empty($rows)) {
            return $prix_poste;
        }

        $prix_poste_f = round((float) $prix_poste, 2);
        $valides = array();
        $adulte = null;
        foreach ($rows as $row) {
            $p = round((float) $row->prix, 2);
            $valides[$p] = true;
            if ((int) $row->typeclient_id === 1 && $adulte === null) {
                $adulte = $p;
            }
        }

        if ($prix_poste !== null && $prix_poste !== '' && isset($valides[$prix_poste_f])) {
            return $prix_poste_f;
        }

        if ($adulte !== null) {
            return $adulte;
        }

        return round((float) $rows[0]->prix, 2);
    }
}

if (!function_exists('passager_confirmation_statuts_gratuits')) {
    /**
     * Règle métier ancrée : toute confirmation est non facturable / toujours gratuite (0 F).
     * Statuts concernés (retour, externe, carte, catégorie).
     *
     * @return string[]
     */
    function passager_confirmation_statuts_gratuits()
    {
        return array('confirm', 'catconfirm', 'confirmcarte');
    }
}

if (!function_exists('passager_est_confirmation_gratuite')) {
    /**
     * @param mixed $statut
     * @return bool
     */
    function passager_est_confirmation_gratuite($statut)
    {
        return in_array(trim((string) $statut), passager_confirmation_statuts_gratuits(), true);
    }
}

if (!function_exists('passager_sql_confirmation_statuts_in')) {
    /**
     * Liste SQL quotée pour IN (...) — confirmation gratuite.
     *
     * @return string ex. 'confirm','catconfirm','confirmcarte'
     */
    function passager_sql_confirmation_statuts_in()
    {
        return "'" . implode("','", passager_confirmation_statuts_gratuits()) . "'";
    }
}

if (!function_exists('passager_appliquer_confirmation_gratuite')) {
    /**
     * Ancre métier : confirmation = prixvente 0 (jamais catalogue / jamais caisse).
     * À appeler sur tout create/update passager.
     *
     * @param array      $data
     * @param mixed|null $statut_existant statut déjà en base (update partiel)
     * @return array
     */
    function passager_appliquer_confirmation_gratuite(array $data, $statut_existant = null)
    {
        $stat = null;
        if (array_key_exists('statut_confirme', $data)
            && $data['statut_confirme'] !== null
            && trim((string) $data['statut_confirme']) !== ''
        ) {
            $stat = $data['statut_confirme'];
        } elseif ($statut_existant !== null && trim((string) $statut_existant) !== '') {
            $stat = $statut_existant;
        }
        if (passager_est_confirmation_gratuite($stat)) {
            $data['prixvente'] = 0;
        }
        return $data;
    }
}

if (!function_exists('passager_sql_hors_confirmation_vente')) {
    /**
     * Fragment SQL : exclure toute confirmation des totaux / caisses vente.
     *
     * @param string $alias alias table passager ('' = sans alias)
     * @return string
     */
    function passager_sql_hors_confirmation_vente($alias = 'p')
    {
        $list = passager_sql_confirmation_statuts_in();
        $col = ($alias === '' || $alias === null) ? 'statut_confirme' : $alias . '.statut_confirme';
        return " AND COALESCE({$col}, '') NOT IN ({$list}) ";
    }
}

if (!function_exists('passager_sql_hors_clone_report')) {
    /**
     * Fragment SQL : exclure les clones émis au report (hors CA / jamais encaissés).
     * Aligné arrêt de compte : statutvente=2 = REPROG_STATUTVENTE_HORS_CA.
     * Les origines reportées (statutvente 0/1 + repor) restent dans les totaux vente.
     *
     * @param string $alias alias table passager ('' = sans alias)
     * @return string
     */
    function passager_sql_hors_clone_report($alias = 'p')
    {
        $col = ($alias === '' || $alias === null) ? 'statutvente' : $alias . '.statutvente';
        return " AND IFNULL({$col}, 0) <> 2 ";
    }
}

if (!function_exists('passager_appliquer_clone_report_hors_ca')) {
    /**
     * Clone de report (statutvente=2) : jamais d’encaissement — forcer prixvente=0.
     * Empêche tout total guichet / état basé sur SUM(prixvente) de recompter le report.
     *
     * @param array $data
     * @param mixed $statutvente_existant si update partiel sans statutvente dans $data
     * @return array
     */
    function passager_appliquer_clone_report_hors_ca(array $data, $statutvente_existant = null)
    {
        $sv = null;
        if (array_key_exists('statutvente', $data) && $data['statutvente'] !== null && $data['statutvente'] !== '') {
            $sv = (int) $data['statutvente'];
        } elseif ($statutvente_existant !== null && $statutvente_existant !== '') {
            $sv = (int) $statutvente_existant;
        }
        if ($sv === 2) {
            $data['prixvente'] = 0;
        }
        return $data;
    }
}

if (!function_exists('passager_sql_est_confirmation')) {
    /**
     * Fragment SQL : uniquement les lignes confirmation (gratuites).
     *
     * @param string $alias
     * @return string
     */
    function passager_sql_est_confirmation($alias = 'p')
    {
        $list = passager_sql_confirmation_statuts_in();
        $col = ($alias === '' || $alias === null) ? 'statut_confirme' : $alias . '.statut_confirme';
        return " AND {$col} IN ({$list}) ";
    }
}

if (!function_exists('ticket_impression_prix_row')) {
    function ticket_impression_prix_row($row)
    {
        if (!$row || !is_object($row)) {
            return $row;
        }
        // Confirmation : toujours 0 F sur le ticket imprimé.
        if (isset($row->statut_confirme)
            && function_exists('passager_est_confirmation_gratuite')
            && passager_est_confirmation_gratuite($row->statut_confirme)
        ) {
            $row->prixvente = 0;
            $row->prix = 0;
            return $row;
        }
        if (isset($row->prixvente) && $row->prixvente !== null && $row->prixvente !== '') {
            $row->prix = (float) $row->prixvente;
        }
        return $row;
    }
}

if (!function_exists('ticket_impression_prix_rows')) {
    function ticket_impression_prix_rows($rows)
    {
        if (!$rows) {
            return $rows;
        }
        foreach ($rows as $row) {
            ticket_impression_prix_row($row);
        }
        return $rows;
    }
}

if (!function_exists('ticket_destination_label')) {
    /**
     * Libellé destination ticket : escale (nom_dest_vente) si présente, sinon terminus.
     *
     * @param object|array|null $row
     * @param string            $fallback
     * @return string
     */
    function ticket_destination_label($row, $fallback = '')
    {
        if (is_array($row)) {
            $row = (object) $row;
        }
        if (!$row || !is_object($row)) {
            return (string) $fallback;
        }

        if (!empty($row->nom_dest_vente)) {
            return (string) $row->nom_dest_vente;
        }
        if (!empty($row->nom_gadest)) {
            return (string) $row->nom_gadest;
        }
        if (!empty($row->arrivee_escale)) {
            return (string) $row->arrivee_escale;
        }

        return (string) $fallback;
    }
}

if (!function_exists('ticket_rapport_nom_ligne_sql')) {
    /**
     * Expression SQL nom_ligne pour rapports : OD escale (ex. BOBO-BOROMO) si vente partielle,
     * sinon ligne catalogue parent (ex. BOBO-OUAGA).
     *
     * Prérequis JOINs : passager p, gare_exp ex (parent), lignes lg.
     *
     * @param string $p  alias passager
     * @param string $ex alias gare_exp
     * @param string $lg alias lignes
     * @return array{select:string,group:string}
     */
    function ticket_rapport_nom_ligne_sql($p = 'p', $ex = 'ex', $lg = 'lg')
    {
        $p = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $p);
        $ex = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $ex);
        $lg = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $lg);
        if ($p === '') {
            $p = 'p';
        }
        if ($ex === '') {
            $ex = 'ex';
        }
        if ($lg === '') {
            $lg = 'lg';
        }

        $hasLigne = true;
        $hasNomDest = true;
        $hasEscale = true;
        if (function_exists('get_instance')) {
            $CI =& get_instance();
            if (isset($CI->db) && is_object($CI->db)) {
                static $colCache = array();
                foreach (array('lignetineraire_vendu' => &$hasLigne, 'nom_dest_vente' => &$hasNomDest, 'id_escale_vente' => &$hasEscale) as $col => &$flag) {
                    if (!isset($colCache[$col])) {
                        $q = $CI->db->query("SHOW COLUMNS FROM passager LIKE " . $CI->db->escape($col));
                        $colCache[$col] = ($q && method_exists($q, 'num_rows') && $q->num_rows() > 0);
                    }
                    $flag = (bool) $colCache[$col];
                }
                unset($flag);
            }
        }

        // Nom figé à la vente. S'il manque, une destination d'escale déjà enregistrée
        // (ex. TOUSSIANA sur le car BOBO-BANFORA) donne BOBO-TOUSSIANA.
        $fige = $hasLigne ? "NULLIF(TRIM({$p}.lignetineraire_vendu), '')" : 'NULL';
        $reconstruit = 'NULL';
        if ($hasNomDest && $hasEscale) {
            $reconstruit = "IF(IFNULL({$p}.id_escale_vente, 0) > 0 AND NULLIF(TRIM({$p}.nom_dest_vente), '') IS NOT NULL AND NULLIF(TRIM({$ex}.nom_gaep), '') IS NOT NULL, CONCAT(TRIM({$ex}.nom_gaep), '-', TRIM({$p}.nom_dest_vente)), NULL)";
        }
        $expr = "COALESCE({$fige}, {$reconstruit}, {$lg}.nom_ligne)";

        return array(
            'select' => "{$expr} AS nom_ligne",
            'group' => $expr,
        );
    }
}

if (!function_exists('ticket_axe_label')) {
    /**
     * Libellé d'axe (ex. BOBO-BOROMO) : escale vendue / lignetineraire, sinon ligne parent.
     *
     * @param object|array|null $row
     * @param string            $fallback
     * @return string
     */
    function ticket_axe_label($row, $fallback = '')
    {
        if (is_array($row)) {
            $row = (object) $row;
        }
        if (!$row || !is_object($row)) {
            return (string) $fallback;
        }

        $ligneItin = isset($row->lignetineraire_vendu) ? trim((string) $row->lignetineraire_vendu) : '';
        if ($ligneItin !== '') {
            return $ligneItin;
        }

        $destVente = isset($row->nom_dest_vente) ? trim((string) $row->nom_dest_vente) : '';
        if ($destVente !== '') {
            // Préférer le préfixe de nom_ligne (ex. BOBO) pour coller à l'affichage habituel.
            if (!empty($row->nom_ligne) && strpos((string) $row->nom_ligne, '-') !== false) {
                $parts = explode('-', (string) $row->nom_ligne, 2);
                return trim($parts[0]) . '-' . $destVente;
            }
            if (!empty($row->nom_gaep)) {
                return trim((string) $row->nom_gaep) . '-' . $destVente;
            }
            return $destVente;
        }

        if (!empty($row->nom_ligne)) {
            return (string) $row->nom_ligne;
        }

        $depart = !empty($row->nom_gaep) ? trim((string) $row->nom_gaep) : '';
        $dest = ticket_destination_label($row, '');
        if ($depart !== '' && $dest !== '') {
            return $depart . '-' . $dest;
        }

        return (string) $fallback;
    }
}

if (!function_exists('ticket_sg_label')) {
    /**
     * Nom de sous-gare pour ticket : getgar si présent, sinon la ligne passager.
     *
     * @param object|null $ressougare
     * @param object|null $item
     * @return string
     */
    function ticket_sg_label($ressougare, $item = null)
    {
        if (is_object($ressougare) && !empty($ressougare->nomsousgare)) {
            return (string) $ressougare->nomsousgare;
        }
        if (is_object($item) && !empty($item->nomsousgare)) {
            return (string) $item->nomsousgare;
        }
        return '';
    }
}

if (!function_exists('ticket_nbus_gare_codes')) {
    /**
     * Codes gare pour découper depart_code (plus longs d'abord). Inclut WUA12.
     *
     * @return string[]
     */
    function ticket_nbus_gare_codes()
    {
        static $codes = null;
        if (is_array($codes)) {
            return $codes;
        }
        $codes = array('WUA12', 'OUA12');
        $CI =& get_instance();
        if ($CI && isset($CI->db)) {
            try {
                $rows = $CI->db->query(
                    "SELECT DISTINCT gareidentif AS g FROM programme
                     WHERE gareidentif IS NOT NULL AND gareidentif <> ''
                     UNION
                     SELECT DISTINCT code_gaexp AS g FROM gare_exp
                     WHERE code_gaexp IS NOT NULL AND code_gaexp <> ''"
                )->result();
                foreach ($rows as $r) {
                    $g = trim((string) $r->g);
                    if ($g !== '') {
                        $codes[] = $g;
                    }
                }
            } catch (Exception $e) {
                // ignore
            }
        }
        $codes = array_values(array_unique($codes));
        usort($codes, function ($a, $b) {
            return strlen($b) - strlen($a);
        });
        return $codes;
    }
}

if (!function_exists('ticket_nbus_from_depart_code')) {
    /**
     * N° BUS = suffixe de depart_code après le code gare embarqué.
     * Identique pour principal / dérivé / suite (même depart_code partagé).
     *
     * @param string $depart_code
     * @param string $gareidentif gare locale (prioritaire si elle matche)
     * @return string
     */
    function ticket_nbus_from_depart_code($depart_code, $gareidentif = '')
    {
        $dep = trim((string) $depart_code);
        if ($dep === '') {
            return '';
        }

        $extract = function ($gid, $hay) {
            $gid = trim((string) $gid);
            $hay = (string) $hay;
            if ($gid === '' || $hay === '') {
                return '';
            }
            if ($gid === 'OUA12' || strtoupper($gid) === 'WUA12') {
                if (stripos($hay, 'WUA12') !== false) {
                    $parts = explode('WUA12', $hay, 2);
                    return isset($parts[1]) ? (string) $parts[1] : '';
                }
                if (strlen($hay) > 3) {
                    $cx = 'O' . substr($hay, 3);
                    $parts = explode('OUA12', $cx, 2);
                    if (isset($parts[1]) && $parts[1] !== '') {
                        return (string) $parts[1];
                    }
                }
                return '';
            }
            if (strpos($hay, $gid) === false) {
                return '';
            }
            $parts = explode($gid, $hay, 2);
            return isset($parts[1]) ? (string) $parts[1] : '';
        };

        $gid = trim((string) $gareidentif);
        $n = $extract($gid, $dep);
        if ($n !== '') {
            return $n;
        }

        // Suite/dérivé : depart_code du principal (autre gare).
        foreach (ticket_nbus_gare_codes() as $g) {
            if ($gid !== '' && strcasecmp($g, $gid) === 0) {
                continue;
            }
            $n = $extract($g, $dep);
            if ($n !== '') {
                return $n;
            }
        }

        return '';
    }
}

if (!function_exists('ticket_nbus_from_item')) {
    /**
     * @param object|array|null $item
     * @return string
     */
    function ticket_nbus_from_item($item)
    {
        if (is_array($item)) {
            $dep = isset($item['depart_code']) ? $item['depart_code'] : '';
            $gids = array(
                isset($item['gareidentif']) ? $item['gareidentif'] : '',
                isset($item['code_gaexp']) ? $item['code_gaexp'] : '',
                isset($item['gaexp_lg']) ? $item['gaexp_lg'] : '',
                isset($item['gareprinceid']) ? $item['gareprinceid'] : '',
            );
        } elseif (is_object($item)) {
            $dep = isset($item->depart_code) ? $item->depart_code : '';
            $gids = array(
                isset($item->gareidentif) ? $item->gareidentif : '',
                isset($item->code_gaexp) ? $item->code_gaexp : '',
                isset($item->gaexp_lg) ? $item->gaexp_lg : '',
                isset($item->gareprinceid) ? $item->gareprinceid : '',
            );
        } else {
            return '';
        }
        $seen = array();
        foreach ($gids as $gid) {
            $gid = trim((string) $gid);
            if ($gid === '' || isset($seen[$gid])) {
                continue;
            }
            $seen[$gid] = true;
            $n = ticket_nbus_from_depart_code($dep, $gid);
            if ($n !== '') {
                return $n;
            }
        }
        return ticket_nbus_from_depart_code($dep, '');
    }
}

if (!function_exists('ticket_print_ctx')) {
    /**
     * Heure / sous-gare / n° bus pour une vue ticket. Ne lève jamais sur getgar null.
     *
     * @param object|null $item
     * @param object|null $bus_stop
     * @return array{ok:bool,heures:string,sg_label:string,day:string,nge:string,nbus:string,dtoday:string}
     */
    function ticket_print_ctx($item, $bus_stop = null)
    {
        $out = array(
            'ok' => false,
            'heures' => '',
            'sg_label' => '',
            'day' => '',
            'nge' => '',
            'nbus' => '',
            'dtoday' => '',
        );
        if (!$item || !is_object($item)) {
            return $out;
        }
        $out['ok'] = true;
        $out['heures'] = isset($item->heure) ? (string) $item->heure : '';
        $out['sg_label'] = isset($item->nomsousgare) ? (string) $item->nomsousgare : '';

        $CI =& get_instance();
        $ressougare = null;
        if (isset($CI->m_entreprises) && isset($CI->m_gare_depart)
            && isset($CI->session->company->ekey)
            && !empty($item->departclient_idgare)
            && !empty($item->ident_ligne)
            && !empty($item->id_ligneheure)
        ) {
            $ent = $CI->m_entreprises->get_key($CI->session->company->ekey);
            if ($ent) {
                $gare_ref = '';
                if (is_object($bus_stop) && !empty($bus_stop->idengare)) {
                    $gare_ref = $bus_stop->idengare;
                } elseif (!empty($item->code_gaexp)) {
                    $gare_ref = $item->code_gaexp;
                }
                if ($gare_ref !== '') {
                    $ressougare = $CI->m_gare_depart->getgar(
                        $ent->id_entreprise,
                        $gare_ref,
                        $item->departclient_idgare,
                        $item->ident_ligne,
                        $item->id_ligneheure
                    );
                }
            }
        }

        if (is_object($ressougare) && !empty($ressougare->possitiongare) && $out['heures'] !== '') {
            $g = explode(':', $out['heures']);
            if (isset($g[0], $g[1])) {
                $base = ((int) $g[0] * 60) + (int) $g[1];
                $delta = isset($ressougare->minutetemps) ? (int) $ressougare->minutetemps : 0;
                if ($ressougare->possitiongare === 'Avant') {
                    $gt = $base - $delta;
                } else {
                    $gt = $base + $delta;
                }
                if ($gt < 0) {
                    $gt += 24 * 60;
                }
                $heur = ($gt / 60);
                $secondes = (int) round($gt % 60);
                $out['heures'] = sprintf('%02d:%02d', $heur, $secondes);
            }
        }
        $out['sg_label'] = ticket_sg_label($ressougare, $item);

        if (!empty($item->code_progr)) {
            $out['nge'] = substr((string) $item->code_progr, 6, 6);
        }

        $gid = isset($item->gareidentif) ? (string) $item->gareidentif : '';
        $dep = isset($item->depart_code) ? (string) $item->depart_code : '';
        $out['nbus'] = ticket_nbus_from_depart_code($dep, $gid);

        if (!empty($item->date_progr)) {
            $dat = explode('-', (string) $item->date_progr);
            if (count($dat) >= 3) {
                $out['day'] = $dat[2] . '-' . $dat[1] . '-' . $dat[0];
            }
        }

        $dats = (date('H') === '00') ? '01:00:00' : date('H:i:s');
        $key = function_exists('mdate') ? mdate('%Y-%m-%d', now()) : date('Y-m-d');
        $out['dtoday'] = $key . ' à ' . $dats;

        return $out;
    }
}

if (!function_exists('ticket_est_reporte')) {
    /**
     * Ticket issu d’une reprogrammation (non reprogrammable à nouveau).
     *
     * @param object|array|null $item
     * @return bool
     */
    function ticket_est_reporte($item)
    {
        if (is_array($item)) {
            $st = isset($item['statut_reprog']) ? $item['statut_reprog'] : null;
        } elseif (is_object($item)) {
            $st = isset($item->statut_reprog) ? $item->statut_reprog : null;
        } else {
            return false;
        }
        return (string) $st === 'repor';
    }
}

if (!function_exists('ticket_agent_nom')) {
    /**
     * Nom agent pour la ligne d'émission ticket.
     * Priorité : agent courant (conex / session) puis username stocké sur le passager.
     *
     * @param object|null $item
     * @param object|null $conex
     * @return string
     */
    function ticket_agent_nom($item = null, $conex = null)
    {
        if ($conex && is_object($conex) && !empty($conex->username)) {
            return trim((string) $conex->username);
        }
        $CI =& get_instance();
        if ($CI && !empty($CI->session->agent) && !empty($CI->session->agent->username)) {
            return trim((string) $CI->session->agent->username);
        }
        if ($item && is_object($item) && !empty($item->username)) {
            return trim((string) $item->username);
        }
        return '';
    }
}

if (!function_exists('ticket_emis_datetime')) {
    /**
     * Horodatage d'émission « YYYY-MM-DD à HH:MM:SS » (locale serveur).
     *
     * @param string|null $dtoday déjà formaté éventuel
     * @return string
     */
    function ticket_emis_datetime($dtoday = null)
    {
        $dtoday = trim((string) $dtoday);
        if ($dtoday !== '') {
            // « YYYY-MM-DD HH:MM:SS » → « YYYY-MM-DD à HH:MM:SS »
            if (preg_match('/^(\d{4}-\d{2}-\d{2})\s+(\d{1,2}:\d{2}(?::\d{2})?)$/', $dtoday, $m)) {
                return $m[1] . ' à ' . $m[2];
            }
            return $dtoday;
        }
        $tim = date('H');
        $dats = ($tim === '00') ? '01:00:00' : date('H:i:s');
        return mdate('%Y-%m-%d', now()) . ' à ' . $dats;
    }
}

if (!function_exists('ticket_emis_texte')) {
    /**
     * Texte « émis par NOM le DATE à HEURE » (+ suffixe optionnel).
     *
     * @param object|null $item
     * @param string|null $dtoday
     * @param object|null $conex
     * @param string $suffix
     * @return string
     */
    function ticket_emis_texte($item = null, $dtoday = null, $conex = null, $suffix = '')
    {
        $nom = ticket_agent_nom($item, $conex);
        $when = ticket_emis_datetime($dtoday);
        $suffix = trim((string) $suffix);
        if ($nom !== '') {
            $txt = 'émis par ' . $nom . ' le ' . $when;
        } else {
            $txt = 'émis : ' . $when;
        }
        if ($suffix !== '') {
            $txt .= ' ' . $suffix;
        }
        return $txt;
    }
}

if (!function_exists('ticket_emis_html')) {
    /**
     * Ligne HTML « émis par … le … à … » (+ NON REPROGRAMMABLE / CONFIRMER…).
     *
     * @param object|null $item
     * @param string|null $dtoday
     * @param string $fontSize
     * @param object|null $conex
     * @param string $extra_suffix CONFIRMER, etc.
     * @return string HTML <tr>…
     */
    function ticket_emis_html($item, $dtoday, $fontSize = '15px', $conex = null, $extra_suffix = '')
    {
        $suffix = '';
        if (ticket_est_reporte($item)) {
            $suffix = 'NON REPROGRAMMABLE';
        }
        $extra_suffix = trim((string) $extra_suffix);
        if ($extra_suffix !== '') {
            $suffix = trim($suffix . ' ' . $extra_suffix);
        }
        $texte = ticket_emis_texte($item, $dtoday, $conex, $suffix);
        $fs = htmlspecialchars((string) $fontSize, ENT_QUOTES, 'UTF-8');
        return '<tr><td style="font-size: ' . $fs . ';">'
            . htmlspecialchars($texte, ENT_QUOTES, 'UTF-8')
            . '</td></tr>';
    }
}

if (!function_exists('ticket_stub_non_reprog_html')) {
    /**
     * Ligne stub « NON REPROGRAMMABLE » (vide si ticket encore reprogrammable).
     *
     * @param object|null $item
     * @return string
     */
    function ticket_stub_non_reprog_html($item)
    {
        if (!ticket_est_reporte($item)) {
            return '';
        }
        return '<tr><td>NON REPROGRAMMABLE</td></tr>';
    }
}

if (!function_exists('ticket_heure_hhmm')) {
    /**
     * Formate une heure DB (H:i:s ou H:i) en HH:MM pour l'impression.
     *
     * @param mixed $heure
     * @return string
     */
    function ticket_heure_hhmm($heure)
    {
        if ($heure === null || $heure === '') {
            return '';
        }
        $parts = explode(':', (string) $heure);
        if (count($parts) < 2) {
            return (string) $heure;
        }
        return sprintf('%02d:%02d', (int) $parts[0], (int) $parts[1]);
    }
}

if (!function_exists('ticket_heure_depart_affiche')) {
    /**
     * Heure de départ affichée sur ticket (avec décalage sous-gare si connu).
     * Si aucune position : heure programme brute — ne jamais laisser vide.
     *
     * @param mixed $heure_raw heures.heure
     * @param object|null $ressougare résultat getgar()
     * @return string HH:MM
     */
    function ticket_heure_depart_affiche($heure_raw, $ressougare = null)
    {
        $fallback = ticket_heure_hhmm($heure_raw);
        if ($fallback === '') {
            return '';
        }
        if (!$ressougare || empty($ressougare->possitiongare)) {
            return $fallback;
        }

        $parts = explode(':', (string) $heure_raw);
        $base = ((int) $parts[0] * 60) + (int) $parts[1];
        $delta = isset($ressougare->minutetemps) ? (int) $ressougare->minutetemps : 0;
        $pos = (string) $ressougare->possitiongare;

        if ($pos === 'Avant') {
            $gt = $base - $delta;
        } else {
            // Maintenant / Apres / autre
            $gt = $base + $delta;
        }
        if ($gt < 0) {
            $gt = 0;
        }
        return sprintf('%02d:%02d', (int) floor($gt / 60), (int) ($gt % 60));
    }
}

if (!function_exists('ticket_heure_depart_pour_item')) {
    /**
     * Heure de départ affichée pour un passager (liste confirmation / états),
     * avec décalage position sous-gare (Avant / Maintenant / Après).
     *
     * @param object      $item
     * @param object|null $bus_stop sous-gare de session (idengare préféré)
     * @return string HH:MM
     */
    function ticket_heure_depart_pour_item($item, $bus_stop = null)
    {
        $heureRaw = (is_object($item) && isset($item->heure)) ? $item->heure : '';
        $fallback = ticket_heure_hhmm($heureRaw);
        if ($fallback === '' || !is_object($item)) {
            return $fallback;
        }

        $idsg = isset($item->departclient_idgare) ? $item->departclient_idgare : null;
        $idl = isset($item->ident_ligne) ? $item->ident_ligne : null;
        $idh = isset($item->id_ligneheure) ? $item->id_ligneheure : null;
        if ($idsg === null || $idsg === '' || $idl === null || $idl === '' || $idh === null || $idh === '') {
            return $fallback;
        }

        $CI =& get_instance();
        if (!isset($CI->m_gare_depart)) {
            $CI->load->model('Gare_depart_model', 'm_gare_depart');
        }

        $entId = 0;
        if (isset($CI->session->company->id_entreprise)) {
            $entId = (int) $CI->session->company->id_entreprise;
        } elseif (isset($CI->entreprise->id_entreprise)) {
            $entId = (int) $CI->entreprise->id_entreprise;
        }
        if ($entId <= 0) {
            return $fallback;
        }

        $gareRef = '';
        if (is_object($bus_stop) && !empty($bus_stop->idengare)) {
            $gareRef = (string) $bus_stop->idengare;
        } elseif (!empty($item->idengare)) {
            $gareRef = (string) $item->idengare;
        } elseif (!empty($item->code_gaexp)) {
            $gareRef = (string) $item->code_gaexp;
        }
        if ($gareRef === '') {
            return $fallback;
        }

        $ressougare = $CI->m_gare_depart->getgar($entId, $gareRef, $idsg, $idl, $idh);
        return ticket_heure_depart_affiche($heureRaw, $ressougare);
    }
}

if (!function_exists('ticket_code_for_leg')) {
    /**
     * Code ticket imprimable par jambe transit.
     * Jambe 1 = code de base ; jambe 2 = base+'B' (bis) ; 3 = 'C' ; 4 = 'D'.
     *
     * @param string $base
     * @param int $legIndex 1-based
     * @return string
     */
    function ticket_code_for_leg($base, $legIndex = 1)
    {
        $base = trim((string) $base);
        $legIndex = (int) $legIndex;
        if ($base === '' || $legIndex <= 1) {
            return $base;
        }
        // Déjà suffixé : ne pas doubler.
        if (preg_match('/[B-D]$/i', $base)) {
            return $base;
        }
        $map = array(2 => 'B', 3 => 'C', 4 => 'D');
        $suf = isset($map[$legIndex]) ? $map[$legIndex] : ('L' . $legIndex);
        return $base . $suf;
    }
}

if (!function_exists('ticket_parse_code_leg')) {
    /**
     * Décode un code bis : "7855-3835B" → base=7855-3835, leg=2.
     *
     * @param string $code
     * @return array{base:string,leg:int,suffix:string}|null
     */
    function ticket_parse_code_leg($code)
    {
        $code = trim((string) $code);
        if ($code === '' || !preg_match('/^(.+)([BbCcDd])$/u', $code, $m)) {
            return null;
        }
        $suf = strtoupper($m[2]);
        $map = array('B' => 2, 'C' => 3, 'D' => 4);
        if (!isset($map[$suf])) {
            return null;
        }
        return array(
            'base' => $m[1],
            'leg' => $map[$suf],
            'suffix' => $suf,
        );
    }
}
