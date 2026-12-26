<?php defined('BASEPATH') OR exit('No direct script access allowed');

    class Passager_model extends CI_Model
    {
        protected $table = 'passager';
        

        /**
         * Hors COUNT/SUM vente : confirmations toujours gratuites (comptconf/rapportconf).
         */
        protected function sql_hors_confirm_vente($alias = 'p')
        {
            if (!function_exists('passager_sql_hors_confirmation_vente')) {
                $this->load->helper('ticket_prix');
            }
            return passager_sql_hors_confirmation_vente($alias);
        }

        /**
         * Hors COUNT/SUM vente : clones de report (statutvente=2), jamais encaissés.
         * Même règle monétaire que l’arrêt de compte.
         */
        protected function sql_hors_clone_report($alias = 'p')
        {
            if (!function_exists('passager_sql_hors_clone_report')) {
                $this->load->helper('ticket_prix');
            }
            return passager_sql_hors_clone_report($alias);
        }

        public function __construct()
        {
            parent::__construct();
            $this->load->helper('etat_lettres');
            $this->load->helper('archive_annee');
            $this->_ensure_ligne_vendue_columns();
        }

        /**
         * Requêtes d’états : lit live + archive (vues v_*) après archivage annuel.
         * Ne pas utiliser pour vente / reprog (rester sur passager live).
         */
        protected function query_etat($sql, $binds = false)
        {
            return $this->db->query(archive_annee_sql_etat($sql), $binds);
        }

        /**
         * Colonnes qui gardent la ligne telle qu'elle était à la vente.
         */
        private function _ensure_ligne_vendue_columns()
        {
            static $done = false;
            if ($done) {
                return;
            }
            $done = true;
            $prev = $this->db->db_debug;
            $this->db->db_debug = false;
            if (!$this->passager_column_exists('ident_ligne_vendu')) {
                $this->db->query("ALTER TABLE passager ADD COLUMN ident_ligne_vendu VARCHAR(30) NULL");
            }
            if (!$this->passager_column_exists('code_gaexp_vendu')) {
                $this->db->query("ALTER TABLE passager ADD COLUMN code_gaexp_vendu VARCHAR(20) NULL");
            }
            $this->db->db_debug = $prev;
        }

        /**
         * Copie identifiant, nom et gare de départ de la ligne au moment de l'insert.
         */
        protected function _figer_ligne_vendue(array $data)
        {
            if (empty($data['code_pro'])) {
                return $data;
            }
            $row = $this->db->query(
                "SELECT lg.ident_ligne, lg.nom_ligne, lg.gaexp_lg, ge.nom_gaep
                 FROM programme pr
                 JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                 JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                 LEFT JOIN gare_exp ge ON lg.gaexp_lg = ge.code_gaexp
                 WHERE pr.code_progr = ?
                 LIMIT 1",
                array($data['code_pro'])
            )->row();
            if (!$row) {
                return $data;
            }
            if (!isset($data['ident_ligne_vendu']) || trim((string) $data['ident_ligne_vendu']) === '') {
                $data['ident_ligne_vendu'] = $row->ident_ligne;
            }
            if (!isset($data['code_gaexp_vendu']) || trim((string) $data['code_gaexp_vendu']) === '') {
                $data['code_gaexp_vendu'] = $row->gaexp_lg;
            }
            if (!isset($data['lignetineraire_vendu']) || trim((string) $data['lignetineraire_vendu']) === '') {
                $dest = isset($data['nom_dest_vente']) ? trim((string) $data['nom_dest_vente']) : '';
                $origine = isset($row->nom_gaep) ? trim((string) $row->nom_gaep) : '';
                if ($dest !== '' && $origine !== '') {
                    $data['lignetineraire_vendu'] = $origine . '-' . $dest;
                } else {
                    $data['lignetineraire_vendu'] = $row->nom_ligne;
                }
            }
            return $data;
        }

        private function normalize_ticket_prix_row($row)
        {
            $row = ticket_impression_prix_row($row);
            $out = $this->apply_nom_ligne_escale_display($row);
            return is_array($out) && count($out) === 1 ? $out[0] : $out;
        }

        /**
         * Fragment SQL : exclure les tickets à reporter (section Rattrapage séparée).
         */
        private function sql_exclure_rattrapage_arret()
        {
            static $has = null;
            if ($has === null) {
                $has = $this->db->field_exists('flag_rattrapage_arret', 'passager');
            }
            return $has ? ' AND IFNULL(p.flag_rattrapage_arret, 0) = 0' : '';
        }

        /**
         * Fragment SQL : uniquement tickets rattrapage.
         */
        private function sql_seulement_rattrapage_arret()
        {
            static $has = null;
            if ($has === null) {
                $has = $this->db->field_exists('flag_rattrapage_arret', 'passager');
            }
            return $has ? ' AND IFNULL(p.flag_rattrapage_arret, 0) = 1' : ' AND 1=0';
        }

        private function normalize_ticket_prix_rows($rows)
        {
            $rows = ticket_impression_prix_rows($rows);
            return $this->apply_nom_ligne_escale_display($rows);
        }

        /**
         * Remplace nom_ligne parent par libellé escale (ex. BOBO-PENI) si vente escale.
         * Couvre les SELECT * / listes détail où nom_dest_vente est disponible.
         *
         * @param array|object|null $rows
         * @return array|object|null
         */
        private function apply_nom_ligne_escale_display($rows)
        {
            if ($rows === null || $rows === false) {
                return $rows;
            }
            if (!function_exists('ticket_axe_label')) {
                $CI =& get_instance();
                if (isset($CI->load)) {
                    $CI->load->helper('ticket_prix');
                }
            }
            if (!function_exists('ticket_axe_label')) {
                return $rows;
            }
            $list = is_array($rows) ? $rows : array($rows);
            foreach ($list as $row) {
                if (!is_object($row)) {
                    continue;
                }
                $hasEsc = (isset($row->nom_dest_vente) && trim((string) $row->nom_dest_vente) !== '')
                    || (isset($row->lignetineraire_vendu) && trim((string) $row->lignetineraire_vendu) !== '')
                    || (!empty($row->id_escale_vente) && (int) $row->id_escale_vente > 0);
                if (!$hasEsc) {
                    continue;
                }
                $fallback = isset($row->nom_ligne) ? (string) $row->nom_ligne : '';
                $label = ticket_axe_label($row, $fallback);
                if ($label !== '') {
                    $row->nom_ligne = $label;
                }
            }
            return $rows;
        }

        /**
         * Phase B — sous-gare du guichet vendeur (distincte du départ de jambe).
         * Remplie depuis POST sousgareconnect* si absente du tableau.
         */
        protected function _bind_idsousgare_vente(array $data)
        {
            if (isset($data['idsousgare_vente']) && $data['idsousgare_vente'] !== '' && $data['idsousgare_vente'] !== null) {
                $data['idsousgare_vente'] = (int) $data['idsousgare_vente'];
                return $data;
            }
            $CI =& get_instance();
            if (!isset($CI->input)) {
                return $data;
            }
            foreach (array('sousgareconnect', 'sousgareconnectmob', 'sousgareconnectstp', 'retsousgareconnect') as $key) {
                $v = $CI->input->post($key);
                if ($v !== false && $v !== null && trim((string) $v) !== '') {
                    $data['idsousgare_vente'] = (int) $v;
                    return $data;
                }
            }
            return $data;
        }

        /**
         * Filtre SQL arrêt multi-SG : lieu de vente, avec repli historique (NULL = phase A gare).
         */
        protected function _sql_scope_idsousgare_vente($alias, $sg)
        {
            $alias = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $alias);
            $sg = (int) $sg;
            return " AND (
                {$alias}.idsousgare_vente = {$sg}
                OR {$alias}.idsousgare_vente IS NULL
            )";
        }

        /**
         * Sous-gare de facturation stricte (idsousgare_vente),
         * repli départ ticket si ancienne ligne sans idsousgare_vente.
         */
        protected function _sql_scope_facturation_sousgare($alias, $sg)
        {
            $alias = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $alias);
            if ($sg === null || $sg === '' || $sg === false) {
                return '';
            }
            $sgEsc = $this->db->escape($sg);
            return " AND (
                ({$alias}.idsousgare_vente IS NOT NULL AND {$alias}.idsousgare_vente <> 0 AND {$alias}.idsousgare_vente = {$sgEsc})
                OR (({$alias}.idsousgare_vente IS NULL OR {$alias}.idsousgare_vente = 0) AND {$alias}.departclient_idgare = {$sgEsc})
            )";
        }

        /** Filtre tampon du jour (évite scan complet de passager ~2,5 M lignes). */
        private function _tampon_passager_jour_sql()
        {
            $today = mdate('%Y-%m-%d', now('UTC'));

            return "AND p.datep_create >= '{$today}' AND ctp.actif_tamp = 0";
        }

        
        /**
         * Colonne passager optionnelle (migration escale / OD final).
         */
        private function passager_column_exists($column)
        {
            static $cache = array();
            $column = (string) $column;
            if (!isset($cache[$column])) {
                $col = $this->db->escape_str($column);
                $q = $this->db->query("SHOW COLUMNS FROM passager LIKE '{$col}'");
                $cache[$column] = ($q && method_exists($q, 'num_rows') && $q->num_rows() > 0);
            }
            return (bool) $cache[$column];
        }

        /**
         * Expression SQL nom_ligne pour rapports caisse (compatible schéma partiel).
         *
         * @return array{select:string,group:string}
         */
        protected function rapport_nom_ligne_sql()
        {
            if (!function_exists('ticket_rapport_nom_ligne_sql')) {
                $this->load->helper('ticket_prix');
            }
            if (function_exists('ticket_rapport_nom_ligne_sql')) {
                return ticket_rapport_nom_ligne_sql('p', 'ex', 'lg');
            }

            // Repli si helper indisponible.
            $hasLigne = $this->passager_column_exists('lignetineraire_vendu');
            $hasNomDest = $this->passager_column_exists('nom_dest_vente');
            $hasEscale = $this->passager_column_exists('id_escale_vente');
            $fige = $hasLigne ? "NULLIF(TRIM(p.lignetineraire_vendu), '')" : 'NULL';
            $reconstruit = 'NULL';
            if ($hasNomDest && $hasEscale) {
                $reconstruit = "IF(IFNULL(p.id_escale_vente, 0) > 0 AND NULLIF(TRIM(p.nom_dest_vente), '') IS NOT NULL AND NULLIF(TRIM(ex.nom_gaep), '') IS NOT NULL, CONCAT(TRIM(ex.nom_gaep), '-', TRIM(p.nom_dest_vente)), NULL)";
            }
            $expr = "COALESCE({$fige}, {$reconstruit}, lg.nom_ligne)";

            return array(
                'select' => "{$expr} AS nom_ligne",
                'group' => $expr,
            );
        }

        public function create(array $data)
        {
            $data = roleattribut_guard_apply_to_data($data, array('idcptuser'));
            $pricing = null;
            $CI =& get_instance();
            $data = $this->_bind_idsousgare_vente($data);

            // Vente escale : persister destination partielle + prix escale (évite terminus parent).
            if (!isset($CI->sale_svc)) {
                $CI->load->library('sale_passager_service', null, 'sale_svc');
            }

            // addpassagerfi = canal AUTRES VENTE (prix saisi au guichet).
            // Ne jamais écraser par le tarif catalogue, même si sales_price_controls
            // est désactivé (cas prod : ticket.rakietabus.com).
            $isAddpassagerfi = isset($CI->router)
                && strtolower((string) $CI->router->fetch_method()) === 'addpassagerfi';
            // Capturer le prix saisi avant l'enrichissement escale (qui, hors FI,
            // peut encore poser le tarif catalogue).
            $fiPrixSaisi = ($isAddpassagerfi && array_key_exists('prixvente', $data))
                ? $data['prixvente']
                : null;

            if (isset($CI->sale_svc) && method_exists($CI->sale_svc, 'enrich_passager_escale')) {
                $data = $CI->sale_svc->enrich_passager_escale($data);
            }
            if ($isAddpassagerfi && $fiPrixSaisi !== null) {
                $data['prixvente'] = $fiPrixSaisi;
            }
            $isEscaleSale = !empty($data['id_escale_vente']);

            $needsSiegeGuard = !empty($data['code_pro']) && !empty($data['num_siege_categorie']);
            $ticketPre = isset($data['code_ticket']) ? (string) $data['code_ticket'] : '';
            $isReservation = ($ticketPre === 'R');

            if ($isAddpassagerfi && array_key_exists('prixvente', $data)) {
                $rawPrice = $data['prixvente'];
                if (sales_price_controls_enabled() && isset($data['code_pro'])) {
                    // Essai / contrôles actifs : validation + snapshot.
                    $motif = trim((string) $this->input->post('prix_libre_motif'));
                    if ($motif === '') {
                        $motif = 'Autre vente';
                    }
                    $authType = strtolower(trim((string) $this->input->post('type_autorisation_prix')));
                    if ($authType === '') {
                        $authType = 'divers';
                    }
                    $zeroConfirmed = $this->input->post('confirmation_zero') === '1'
                        || (is_numeric($rawPrice) && abs((float) $rawPrice) < 0.005);

                    $pricing = sales_price_validate_or_fail(
                        $data['code_pro'],
                        $rawPrice,
                        array(
                            'autre_vente' => true,
                            'reason' => $motif,
                            'authorization_type' => $authType,
                            'card_number' => $this->input->post('numero_carte_voyage'),
                            'zero_confirmed' => $zeroConfirmed,
                        )
                    );
                    $data['prixvente'] = $pricing['sold_price'];
                } else {
                    // Prod / hors contrôles : conserver le prix saisi tel quel.
                    $freePrice = trim((string) $rawPrice);
                    if ($freePrice === '' || !is_numeric($freePrice) || (float) $freePrice < 0) {
                        show_error('Le prix libre doit être un montant positif ou égal à zéro.', 400);
                        return 0;
                    }
                    $data['prixvente'] = round((float) $freePrice, 2);
                }
            } elseif (
                !$isEscaleSale
                && isset($data['code_pro'])
                && array_key_exists('prixvente', $data)
                && function_exists('ticket_prix_depuis_programme')
                && !(
                    function_exists('passager_est_confirmation_gratuite')
                    && isset($data['statut_confirme'])
                    && passager_est_confirmation_gratuite($data['statut_confirme'])
                )
            ) {
                // Vente normale : prix catalogue du programme.
                // Vente escale : prix déjà fixé via itineraire_escales.prix_escale.
                // Confirmation : jamais ici (forcé 0 juste après).
                $data['prixvente'] = ticket_prix_depuis_programme($data['code_pro'], $data['prixvente']);
            }

            // Règle métier ancrée : confirmation = toujours 0 F / non facturable.
            if (!function_exists('passager_appliquer_confirmation_gratuite')) {
                $CI->load->helper('ticket_prix');
            }
            $data = passager_appliquer_confirmation_gratuite($data);
            // Clone report (statutvente=2) : hors CA — prix 0 pour ne jamais gonfler les totaux.
            if (!function_exists('passager_appliquer_clone_report_hors_ca')) {
                $CI->load->helper('ticket_prix');
            }
            $data = passager_appliquer_clone_report_hors_ca($data);

            $this->db->trans_start();

            if ($needsSiegeGuard && !$isReservation) {
                $assert = $CI->sale_svc->assert_siege_vendable(
                    $data['code_pro'],
                    (int) $data['num_siege_categorie'],
                    array(
                        'lock' => true,
                        'allow_tampon' => true,
                    )
                );
                if (empty($assert['ok'])) {
                    $this->db->trans_rollback();
                    if (function_exists('log_message')) {
                        log_message(
                            'error',
                            'Passager_model::create siège refusé (' . $assert['code'] . '): ' . $assert['reason']
                        );
                    }
                    return false;
                }
            }

            $ok = $this->db->insert($this->table, $this->_figer_ligne_vendue($data));
            $insertId = $this->db->insert_id();

            if (!$ok && $needsSiegeGuard && !$isReservation
                && method_exists($CI->sale_svc, 'insert_failed_duplicate_siege')
                && $CI->sale_svc->insert_failed_duplicate_siege()) {
                $this->db->trans_rollback();
                if (function_exists('log_message')) {
                    log_message('error', 'Passager_model::create doublon siège (contrainte UNIQUE).');
                }
                return false;
            }

            $this->db->trans_complete();
            if ($this->db->trans_status() === false || !$ok) {
                return false;
            }

            if ($ok && $pricing) {
                sales_price_snapshot_record($data, $pricing);
            }
            if ($ok && !empty($data['code_pro'])) {
                $ticket = isset($data['code_ticket']) ? (string) $data['code_ticket'] : '';
                if ($ticket !== 'R') {
                    if (!isset($CI->m_programme_reconduction)) {
                        $CI->load->model('Programme_reconduction_model', 'm_programme_reconduction');
                    }
                    $CI->m_programme_reconduction->apres_vente($data['code_pro']);
                }
            }
            // Phase 1 : journal confirmation (création) — jamais bloquant.
            if ($ok) {
                $this->_historique_modif_ticket_safe_log('create', '', '', array(), $data);
                if (function_exists('guichet_totaux_cache_invalidate_from_row')) {
                    guichet_totaux_cache_invalidate_from_row($data);
                }
            }
            return $insertId;
        }
        
        public function update($code_passager, $code_ticket, array $data)
        {
            $multiClause = array('code_passager' => $code_passager, 'code_ticket' => $code_ticket);

            if (function_exists('ticket_close_flags_normalize_passager')) {
                $data = ticket_close_flags_normalize_passager($data);
            }

            $before = array();
            $type = null;
            if (function_exists('historique_modif_ticket_detect_write_type')) {
                $type = historique_modif_ticket_detect_write_type($data);
            }
            if ($type !== null && function_exists('historique_modif_ticket_row_passager')) {
                try {
                    $before = historique_modif_ticket_row_passager($this->db, $code_passager, $code_ticket);
                } catch (Throwable $e) {
                    $before = array();
                    if (function_exists('log_message')) {
                        log_message('error', 'Passager_model historique before: ' . $e->getMessage());
                    }
                }
            }

            // Confirmation : forcer 0 F même sur update partiel (prix / statut).
            if (!function_exists('passager_appliquer_confirmation_gratuite')) {
                $this->load->helper('ticket_prix');
            }
            $statutAvant = null;
            if (!empty($before['statut_confirme'])) {
                $statutAvant = $before['statut_confirme'];
            } elseif (
                array_key_exists('prixvente', $data)
                || (isset($data['statut_confirme']) && passager_est_confirmation_gratuite($data['statut_confirme']))
            ) {
                $rowStat = $this->db->query(
                    'SELECT statut_confirme FROM passager WHERE code_passager = ? AND code_ticket = ? LIMIT 1',
                    array($code_passager, $code_ticket)
                )->row();
                if ($rowStat) {
                    $statutAvant = $rowStat->statut_confirme;
                }
            }
            $data = passager_appliquer_confirmation_gratuite($data, $statutAvant);

            // Clone report hors CA : forcer 0 F (création ou update partiel).
            $svAvant = null;
            if (isset($before['statutvente']) && $before['statutvente'] !== null && $before['statutvente'] !== '') {
                $svAvant = $before['statutvente'];
            } elseif (!array_key_exists('statutvente', $data) && array_key_exists('prixvente', $data)) {
                $rowSv = $this->db->query(
                    'SELECT statutvente FROM passager WHERE code_passager = ? AND code_ticket = ? LIMIT 1',
                    array($code_passager, $code_ticket)
                )->row();
                if ($rowSv) {
                    $svAvant = $rowSv->statutvente;
                }
            }
            $data = passager_appliquer_clone_report_hors_ca($data, $svAvant);

            $CI =& get_instance();
            $siegeTxStarted = false;
            $assignsSiege = array_key_exists('num_siege_categorie', $data)
                && $data['num_siege_categorie'] !== null
                && $data['num_siege_categorie'] !== ''
                && (int) $data['num_siege_categorie'] > 0;
            if ($assignsSiege) {
                if (!isset($CI->sale_svc)) {
                    $CI->load->library('sale_passager_service', null, 'sale_svc');
                }
                $codePro = isset($data['code_pro']) ? trim((string) $data['code_pro']) : '';
                if ($codePro === '' && !empty($before['code_pro'])) {
                    $codePro = trim((string) $before['code_pro']);
                }
                $curSiege = null;
                if ($codePro === '' || empty($before)) {
                    $curSiege = $this->db->query(
                        "SELECT code_pro, num_siege_categorie FROM passager WHERE code_passager = ? AND code_ticket = ? LIMIT 1",
                        array($code_passager, $code_ticket)
                    )->row();
                    if ($codePro === '' && $curSiege && !empty($curSiege->code_pro)) {
                        $codePro = trim((string) $curSiege->code_pro);
                    }
                }
                // Même siège déjà tenu par cette ligne (ex. validation / confirmation R) : ne pas re-asserter.
                $sameSeatHeld = false;
                $existingSeat = null;
                if (!empty($before['num_siege_categorie'])) {
                    $existingSeat = (int) $before['num_siege_categorie'];
                } elseif ($curSiege && isset($curSiege->num_siege_categorie)) {
                    $existingSeat = (int) $curSiege->num_siege_categorie;
                }
                if ($existingSeat !== null && $existingSeat === (int) $data['num_siege_categorie']) {
                    $sameSeatHeld = true;
                }
                if ($codePro !== '' && !$sameSeatHeld) {
                    $this->db->trans_start();
                    $siegeTxStarted = true;
                    $assert = $CI->sale_svc->assert_siege_vendable(
                        $codePro,
                        (int) $data['num_siege_categorie'],
                        array(
                            'lock' => true,
                            'allow_tampon' => true,
                        )
                    );
                    if (empty($assert['ok'])) {
                        $this->db->trans_rollback();
                        return false;
                    }
                }
            }

            $ok = $this->db->where($multiClause)->update($this->table, $data);

            if ($siegeTxStarted) {
                if (!$ok && method_exists($CI->sale_svc, 'insert_failed_duplicate_siege')
                    && $CI->sale_svc->insert_failed_duplicate_siege()) {
                    $this->db->trans_rollback();
                    return false;
                }
                $this->db->trans_complete();
                if ($this->db->trans_status() === false) {
                    return false;
                }
            }

            if ($ok && $type !== null) {
                $this->_historique_modif_ticket_safe_log(
                    'update',
                    (string) $code_passager,
                    (string) $code_ticket,
                    is_array($before) ? $before : array(),
                    $data
                );
            }

            if ($ok && function_exists('guichet_totaux_cache_invalidate_from_row')) {
                guichet_totaux_cache_invalidate_from_row($data, is_array($before) ? $before : array());
            }

            return $ok;
        }

        /**
         * Journal Phase 1 (reprog / confirmation) — isolé du flux métier.
         *
         * @param string $mode
         * @param string $code_passager
         * @param string $code_ticket
         * @param array $before
         * @param array $data
         * @return void
         */
        private function _historique_modif_ticket_safe_log($mode, $code_passager, $code_ticket, array $before, array $data)
        {
            try {
                if (!function_exists('historique_modif_ticket_detect_write_type')
                    || !function_exists('historique_modif_ticket_try_log_passager_write')
                ) {
                    return;
                }
                $type = historique_modif_ticket_detect_write_type($data);
                if ($type === null) {
                    return;
                }
                if ($code_passager === '' && isset($data['code_passager'])) {
                    $code_passager = (string) $data['code_passager'];
                }
                if ($code_ticket === '' && isset($data['code_ticket'])) {
                    $code_ticket = (string) $data['code_ticket'];
                }
                if ($code_passager === '') {
                    return;
                }
                historique_modif_ticket_try_log_passager_write(
                    $this->db,
                    $type,
                    $code_passager,
                    $code_ticket,
                    $before,
                    $data,
                    array(
                        'meta' => array('source' => 'passager_' . $mode),
                    )
                );
            } catch (Throwable $e) {
                if (function_exists('log_message')) {
                    log_message('error', 'Passager_model _historique_modif_ticket_safe_log: ' . $e->getMessage());
                }
            }
        }

        public function del($id, $idtick)
        {
            $multiClause = array('code_passager' => $id, 'code_ticket' => $idtick);
            return $this->db->where($multiClause)->delete($this->table);
        }

        /**
         * Codes passager du même voyage multi-jambes (tamponcodtr), sinon le code seul.
         *
         * @param string $code_passager
         * @return string[]
         */
        public function codes_jambes_voyage($code_passager)
        {
            $code = trim((string) $code_passager);
            if ($code === '') {
                return array();
            }
            $row = $this->db->query(
                "SELECT TRIM(IFNULL(tamponcodtr, '')) AS tr
                 FROM tamponcode WHERE tamponcod = ? LIMIT 1",
                array($code)
            )->row();
            $tr = ($row && isset($row->tr)) ? trim((string) $row->tr) : '';
            if ($tr === '') {
                return array($code);
            }
            $rows = $this->db->query(
                "SELECT tamponcod FROM tamponcode
                 WHERE tamponcodtr = ?
                 ORDER BY tamponcod ASC",
                array($tr)
            )->result();
            $out = array();
            foreach ($rows as $r) {
                $c = isset($r->tamponcod) ? trim((string) $r->tamponcod) : '';
                if ($c !== '') {
                    $out[$c] = $c;
                }
            }
            if (empty($out)) {
                $out[$code] = $code;
            }
            return array_values($out);
        }

        /**
         * Libère le n° de siège (NULL) sur toutes les jambes du voyage.
         * Ne supprime pas le ticket.
         *
         * @return array{ok:bool,error?:string,codes?:string[],affected?:int}
         */
        public function liberer_siege_voyage($code_passager, $code_ticket = null)
        {
            $code = trim((string) $code_passager);
            if ($code === '') {
                return array('ok' => false, 'error' => 'code_manquant');
            }
            if ($code_ticket !== null && trim((string) $code_ticket) !== '') {
                $exists = $this->db->query(
                    "SELECT code_passager FROM passager
                     WHERE code_passager = ? AND code_ticket = ? LIMIT 1",
                    array($code, trim((string) $code_ticket))
                )->row();
                if (!$exists) {
                    return array('ok' => false, 'error' => 'ticket_introuvable');
                }
            }
            $codes = $this->codes_jambes_voyage($code);
            if (empty($codes)) {
                return array('ok' => false, 'error' => 'ticket_introuvable');
            }
            $esc = array();
            foreach ($codes as $c) {
                $esc[] = $this->db->escape($c);
            }
            $this->db->query(
                "UPDATE passager
                 SET num_siege_categorie = NULL
                 WHERE code_passager IN (" . implode(',', $esc) . ")
                   AND actif_pas = 0"
            );
            return array(
                'ok' => true,
                'codes' => $codes,
                'affected' => (int) $this->db->affected_rows(),
            );
        }

        /**
         * Suppression intégrale d'un ticket et de toutes ses jambes (passager + tampon).
         *
         * @return array{ok:bool,error?:string,codes?:string[],deleted?:int}
         */
        public function supprimer_ticket_voyage($code_passager, $code_ticket = null)
        {
            $code = trim((string) $code_passager);
            if ($code === '') {
                return array('ok' => false, 'error' => 'code_manquant');
            }
            if ($code_ticket !== null && trim((string) $code_ticket) !== '') {
                $exists = $this->db->query(
                    "SELECT code_passager FROM passager
                     WHERE code_passager = ? AND code_ticket = ? LIMIT 1",
                    array($code, trim((string) $code_ticket))
                )->row();
                if (!$exists) {
                    return array('ok' => false, 'error' => 'ticket_introuvable');
                }
            }
            $codes = $this->codes_jambes_voyage($code);
            if (empty($codes)) {
                return array('ok' => false, 'error' => 'ticket_introuvable');
            }
            $esc = array();
            foreach ($codes as $c) {
                $esc[] = $this->db->escape($c);
            }
            $in = implode(',', $esc);
            $this->db->trans_begin();
            $this->db->query("DELETE FROM passager WHERE code_passager IN ({$in})");
            $deleted = (int) $this->db->affected_rows();
            $this->db->query("DELETE FROM tamponcode WHERE tamponcod IN ({$in})");
            if ($this->db->trans_status() === FALSE) {
                $this->db->trans_rollback();
                return array('ok' => false, 'error' => 'echec_suppression');
            }
            $this->db->trans_commit();
            return array('ok' => true, 'codes' => $codes, 'deleted' => $deleted);
        }

        public function get($cid, $p_id, $tf, $t = FALSE)
        {
            if ($t === FALSE) {
                $this->load->helper('app_cache');
                $today = mdate('%Y-%m-%d', now('UTC'));
                $cache_key = 'tampon_passagers_' . $cid . '_' . $today;

                return app_cache_remember($cache_key, 120, function () use ($cid) {
                    $jour = $this->_tampon_passager_jour_sql();
                    $rows = $this->db->query(
                        "SELECT * FROM passager p
                        JOIN tamponcode ctp ON p.code_passager = ctp.tamponcod
                        JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                        JOIN client cl ON p.id_client_pass = cl.id_client
                        JOIN type_client tcl ON cl.type_client = tcl.nom_type
                        JOIN programme pr ON p.code_pro = pr.code_progr
                        JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                        JOIN heures h ON lh.heure_identif = h.id_heure
                        JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                        JOIN tarifs t ON pr.typetarif = t.id_tarifs
                        JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                        JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                        JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                        JOIN entreprise e ON c.id_entrep = e.id_entreprise
                        WHERE e.ekey = '{$cid}'
                        AND p.num_siege_categorie IS NOT NULL
                        AND h.h_active = 1
                        AND lh.actif_lh = 1
                        AND p.actif_pas = 0
                        {$jour}")->result();

                    return $this->normalize_ticket_prix_rows($rows);
                });
            } else
                $row = $this->db->query(
                    "SELECT * FROM tamponcode ctp
                    JOIN passager p ON p.code_passager = ctp.tamponcod 
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    LEFT JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN tarification tf ON tf.typetarif_id = t.id_tarifs AND tf.ligne_heure_id = lh.id_ligneheure
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND p.num_siege_categorie IS NOT NULL
                    AND ctp.tamponcod = '$p_id'
                    AND lh.id_ligneheure = '$t'
                    AND h.h_active = 1
                    AND lh.actif_lh = 1
                    AND p.actif_pas = 0
                    AND t.id_tarifs = '$tf'")->row(); return $this->normalize_ticket_prix_row($row);
        }


        public function gettr($cid, $p_id)
        {
           
            $rows = $this->db->query(
                "SELECT * FROM tamponcode ctp
                JOIN passager p ON p.code_passager = ctp.tamponcod
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN utilisateurs u ON cu.userlog_id = u.uid 
                JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                JOIN client cl ON p.id_client_pass = cl.id_client
                LEFT JOIN type_client tcl ON cl.type_client = tcl.nom_type
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN heures h ON lh.heure_identif = h.id_heure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN entreprise e ON u.cle_comp = e.ekey
                WHERE e.ekey = '$cid'
                AND p.num_siege_categorie IS NOT NULL
                AND ctp.tamponcodtr = '$p_id'
                AND p.actif_pas = 0")->result(); return $this->normalize_ticket_prix_rows($rows);        }

        public function grecu($cid, $cdtp)
        {
            $row = $this->db->query(
            "SELECT * FROM tamponcode ctp
            JOIN passager p ON p.code_passager = ctp.tamponcod 
            JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
            JOIN client cl ON p.id_client_pass = cl.id_client
            LEFT JOIN type_client tcl ON cl.type_client = tcl.nom_type
            JOIN programme pr ON p.code_pro = pr.code_progr
            JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
            JOIN heures h ON lh.heure_identif = h.id_heure
            JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
            JOIN tarifs t ON pr.typetarif = t.id_tarifs
            JOIN tarification tf ON tf.typetarif_id = t.id_tarifs AND tf.ligne_heure_id = lh.id_ligneheure
            JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
            JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
            JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
            JOIN entreprise e ON c.id_entrep = e.id_entreprise
            WHERE e.ekey = '$cid'
            AND p.num_siege_categorie IS NOT NULL
            AND ctp.tamponcod = '$cdtp'
            AND ctp.recuactif = 1")->row(); return $this->normalize_ticket_prix_row($row);
        }

        public function grecus($cid, $gd)
        {
            $rows = $this->db->query(
            "SELECT * FROM tamponcode ctp
            JOIN passager p ON p.code_passager = ctp.tamponcod 
            JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
            JOIN client cl ON p.id_client_pass = cl.id_client
            LEFT JOIN non_passager np ON ctp.tamponcod = np.code_non_pass
            JOIN programme pr ON p.code_pro = pr.code_progr
            JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
            JOIN heures h ON lh.heure_identif = h.id_heure
            JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
            JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
            JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
            JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
            JOIN entreprise e ON c.id_entrep = e.id_entreprise
            WHERE e.ekey = '$cid'
            AND ex.code_gaexp = '$gd'
            AND p.num_siege_categorie IS NOT NULL
            AND ctp.recuactif = 1")->result(); return $this->normalize_ticket_prix_rows($rows);        }

        //verification code pour enregistrer bagages

        /**
         * Pour la facturation bagages avec ticket : si le ticket a été vendu sur une destination escale
         * (ex. Ouaga-Boromo sur un programme Ouaga-Bobo), remplace la ligne / destination parente par
         * la ligne et la destination escale correspondantes.
         */
        private function _apply_escale_bagage_row($row)
        {
            if (!is_object($row)) {
                return $row;
            }
            $idEsc = !empty($row->id_escale_vente) ? (int) $row->id_escale_vente : 0;
            $nomDestVente = isset($row->nom_dest_vente) ? trim((string) $row->nom_dest_vente) : '';
            if ($idEsc <= 0 && $nomDestVente === '') {
                return $row;
            }
            if ($idEsc > 0) {
                $gaexp = isset($row->gaexp_lg) ? trim((string) $row->gaexp_lg) : '';
                $esc = $this->db->query(
                    "SELECT ie.code_gadest, ie.nom_escale,
                            d.code_gadest AS dest_code, d.nom_gadest AS dest_nom,
                            d.idgaresdest AS dest_idgaresdest, d.id_compaga AS dest_id_compaga,
                            lg_esc.ident_ligne AS esc_ident_ligne, lg_esc.nom_ligne AS esc_nom_ligne
                     FROM itineraire_escales ie
                     LEFT JOIN gare_dest d ON d.code_gadest = ie.code_gadest
                     LEFT JOIN lignes lg_esc ON lg_esc.ident_ligne = CONCAT(?, '-', ie.code_gadest)
                     WHERE ie.id_escale = ?
                     LIMIT 1",
                    array($gaexp, $idEsc)
                )->row();
                if ($esc) {
                    $nomAff = $nomDestVente !== '' ? $nomDestVente : (!empty($esc->dest_nom) ? trim((string) $esc->dest_nom) : trim((string) $esc->nom_escale));
                    if ($nomAff !== '') {
                        $row->nom_gadest = $nomAff;
                    }
                    if (!empty($esc->esc_ident_ligne)) {
                        $row->ident_ligne = $esc->esc_ident_ligne;
                        if (!empty($esc->esc_nom_ligne)) {
                            $row->nom_ligne = $esc->esc_nom_ligne;
                        }
                        if (!empty($esc->dest_code)) {
                            $row->code_gadest = $esc->dest_code;
                            $row->gadest_lg = $esc->dest_code;
                        }
                        if (!empty($esc->dest_idgaresdest)) {
                            $row->idgaresdest = $esc->dest_idgaresdest;
                        }
                        if (!empty($esc->dest_id_compaga)) {
                            $row->id_compaga = $esc->dest_id_compaga;
                        }
                    }
                    return $row;
                }
            }
            if ($nomDestVente !== '') {
                $row->nom_gadest = $nomDestVente;
            }
            return $row;
        }

        private function _apply_escale_bagage_rows($rows)
        {
            if (!is_array($rows)) {
                return $rows;
            }
            foreach ($rows as $r) {
                $this->_apply_escale_bagage_row($r);
            }
            return $rows;
        }

        public function verifcodbag($cid, $cod, $gd, $sg)
        {
            $row = $this->db->query(
            "SELECT * FROM tamponcode ctp
            JOIN passager p ON p.code_passager = ctp.tamponcod 
            JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
            JOIN client cl ON p.id_client_pass = cl.id_client
            LEFT JOIN non_passager np ON ctp.tamponcod = np.code_non_pass
            JOIN programme pr ON p.code_pro = pr.code_progr
            JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
            JOIN heures h ON lh.heure_identif = h.id_heure
            JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
            JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
            JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
            JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
            JOIN entreprise e ON c.id_entrep = e.id_entreprise
            WHERE e.ekey = '$cid'
            AND ex.code_gaexp = '$gd'
            AND BINARY p.code_ticket = '$cod'
            AND p.num_siege_categorie IS NOT NULL
            AND sg.idsousgare = '$sg'
            AND p.actif_pas = 0")->row(); return $this->_apply_escale_bagage_row($this->normalize_ticket_prix_row($row));
        }
        
        public function verifcodbagt($cid, $cod)
        {
            $cod = trim((string) $cod);
            if ($cod === '') {
                return array();
            }

            $this->load->helper('app_cache');
            $cache_key = 'verifcodbagt_v2_' . $cid . '_' . md5($cod);

            return app_cache_remember($cache_key, 60, function () use ($cid, $cod) {
                $rows = $this->db->query(
                "SELECT * FROM tamponcode ctp
                JOIN passager p ON p.code_passager = ctp.tamponcod 
                JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                JOIN client cl ON p.id_client_pass = cl.id_client
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN heures h ON lh.heure_identif = h.id_heure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE ctp.tamponcodtr = " . $this->db->escape($cod) . "
                AND e.ekey = " . $this->db->escape($cid) . "
                AND p.num_siege_categorie IS NOT NULL
                AND p.actif_pas = 0
                ORDER BY CAST(
                    LEFT(
                        SUBSTRING(p.code_passager,7),
                    CASE
                        WHEN LOCATE('A', SUBSTRING(p.code_passager,7)) > 0 THEN LOCATE('A', SUBSTRING(p.code_passager,7)) - 1
                        WHEN LOCATE('B', SUBSTRING(p.code_passager,7)) > 0 THEN LOCATE('B', SUBSTRING(p.code_passager,7)) - 1
                        WHEN LOCATE('C', SUBSTRING(p.code_passager,7)) > 0 THEN LOCATE('C', SUBSTRING(p.code_passager,7)) - 1
                        WHEN LOCATE('D', SUBSTRING(p.code_passager,7)) > 0 THEN LOCATE('D', SUBSTRING(p.code_passager,7)) - 1
                        WHEN LOCATE('E', SUBSTRING(p.code_passager,7)) > 0 THEN LOCATE('E', SUBSTRING(p.code_passager,7)) - 1
                        WHEN LOCATE('F', SUBSTRING(p.code_passager,7)) > 0 THEN LOCATE('F', SUBSTRING(p.code_passager,7)) - 1
                        WHEN LOCATE('G', SUBSTRING(p.code_passager,7)) > 0 THEN LOCATE('G', SUBSTRING(p.code_passager,7)) - 1
                        WHEN LOCATE('H', SUBSTRING(p.code_passager,7)) > 0 THEN LOCATE('H', SUBSTRING(p.code_passager,7)) - 1
                        WHEN LOCATE('I', SUBSTRING(p.code_passager,7)) > 0 THEN LOCATE('I', SUBSTRING(p.code_passager,7)) - 1
                        WHEN LOCATE('J', SUBSTRING(p.code_passager,7)) > 0 THEN LOCATE('J', SUBSTRING(p.code_passager,7)) - 1
                        WHEN LOCATE('K', SUBSTRING(p.code_passager,7)) > 0 THEN LOCATE('K', SUBSTRING(p.code_passager,7)) - 1
                        WHEN LOCATE('L', SUBSTRING(p.code_passager,7)) > 0 THEN LOCATE('L', SUBSTRING(p.code_passager,7)) - 1
                        WHEN LOCATE('M', SUBSTRING(p.code_passager,7)) > 0 THEN LOCATE('M', SUBSTRING(p.code_passager,7)) - 1
                     WHEN LOCATE('N', SUBSTRING(p.code_passager,7)) > 0 THEN LOCATE('N', SUBSTRING(p.code_passager,7)) - 1
                        WHEN LOCATE('O', SUBSTRING(p.code_passager,7)) > 0 THEN LOCATE('O', SUBSTRING(p.code_passager,7)) - 1
                        ELSE LENGTH(SUBSTRING(p.code_passager,7))
                    END
                    ) AS UNSIGNED
                ) ASC")->result();

                return $this->_apply_escale_bagage_rows($this->normalize_ticket_prix_rows($rows));
            });
        }

        public function verifcodbagt2($cid, $cod)
        {
            $cod = trim((string) $cod);
            if ($cod === '') {
                return array();
            }

            $this->load->helper('app_cache');
            $cache_key = 'verifcodbagt2_v2_' . $cid . '_' . md5($cod);

            return app_cache_remember($cache_key, 60, function () use ($cid, $cod) {
                $rows = $this->db->query(
                "SELECT * FROM tamponcode ctp
                JOIN passager p ON p.code_passager = ctp.tamponcod 
                JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                JOIN client cl ON p.id_client_pass = cl.id_client
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN heures h ON lh.heure_identif = h.id_heure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE ctp.tamponcodtr = " . $this->db->escape($cod) . "
                AND e.ekey = " . $this->db->escape($cid) . "
                AND p.prixvente IS NULL
                AND p.num_siege_categorie IS NOT NULL
                AND p.actif_pas = 0
                ORDER BY ctp.tamponcodtr DESC LIMIT 1")->result();

                return $this->_apply_escale_bagage_rows($this->normalize_ticket_prix_rows($rows));
            });
        }
        
        public function get1($cid, $p_id, $gid)
        {
                $row = $this->db->query(
                    "SELECT * FROM tamponcode ctp
                    JOIN passager p ON p.code_passager = ctp.tamponcod 
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN tarification tf ON tf.typetarif_id = t.id_tarifs AND tf.ligne_heure_id = lh.id_ligneheure
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND ex.code_gaexp = '$gid'
                    AND p.num_siege_categorie IS NOT NULL
                    AND ctp.tamponcod = '$p_id'
                    AND h.h_active = 1
                    AND p.actif_pas = 0")->row(); return $this->normalize_ticket_prix_row($row);
        }

        public function getad($cid, $p_id, $tf, $t = FALSE)
        {
            if ($t === FALSE) {
                $this->load->helper('app_cache');
                $today = mdate('%Y-%m-%d', now('UTC'));
                $cache_key = 'tampon_passagers_ad_' . $cid . '_' . $today;

                return app_cache_remember($cache_key, 120, function () use ($cid) {
                    $jour = $this->_tampon_passager_jour_sql();
                    $rows = $this->db->query(
                        "SELECT * FROM passager p
                        JOIN tamponcode ctp ON p.code_passager = ctp.tamponcod
                        JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                        JOIN client cl ON p.id_client_pass = cl.id_client
                        JOIN type_client tcl ON cl.type_client = tcl.nom_type
                        JOIN programme pr ON p.code_pro = pr.code_progr
                        JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                        JOIN heures h ON lh.heure_identif = h.id_heure
                        JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                        JOIN tarifs t ON pr.typetarif = t.id_tarifs
                        JOIN tarification tf ON tf.typetarif_id = t.id_tarifs AND tf.ligne_heure_id = lh.id_ligneheure
                        JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                        JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                        JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                        JOIN entreprise e ON c.id_entrep = e.id_entreprise
                        WHERE e.ekey = '{$cid}'
                        AND p.num_siege_categorie IS NOT NULL
                        AND h.h_active = 1
                        AND lh.actif_lh = 1
                        AND p.actif_pas = 0
                        {$jour}")->result();

                    return $this->normalize_ticket_prix_rows($rows);
                });
            } else
                $row = $this->db->query(
                    "SELECT * FROM tamponcode ctp
                    JOIN passager p ON p.code_passager = ctp.tamponcod 
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN tarification tf ON tf.typetarif_id = t.id_tarifs AND tf.ligne_heure_id = lh.id_ligneheure
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND p.num_siege_categorie IS NOT NULL
                    AND ctp.tamponcod = '$p_id'
                    AND lh.id_ligneheure = '$t'
                    AND h.h_active = 1
                    AND p.actif_pas = 0
                    AND t.id_tarifs = '$tf'")->row(); return $this->normalize_ticket_prix_row($row);
        }

        public function get2($cid, $p_id, $gid)
        {
                $row = $this->db->query(
                    "SELECT * FROM tamponcode ctp
                    JOIN passager p ON p.code_passager = ctp.tamponcod 
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN tarification tf ON tf.typetarif_id = t.id_tarifs AND tf.ligne_heure_id = lh.id_ligneheure
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND ex.code_gaexp = '$gid'
                    AND ctp.tamponcod = '$p_id'
                    AND h.h_active = 1
                    AND p.actif_pas = 0")->row(); return $this->normalize_ticket_prix_row($row);
        }

        public function getad2($cid, $p_id, $tf, $t)
        {
           
                $row = $this->db->query(
                    "SELECT * FROM tamponcode ctp
                    JOIN passager p ON p.code_passager = ctp.tamponcod 
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN tarification tf ON tf.typetarif_id = t.id_tarifs AND tf.ligne_heure_id = lh.id_ligneheure
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND ctp.tamponcod = '$p_id'
                    AND lh.id_ligneheure = '$t'
                    AND t.id_tarifs = '$tf'
                    AND h.h_active = 1
                    AND p.actif_pas = 0")->row(); return $this->normalize_ticket_prix_row($row);
        }
        public function get1ad($cid, $p_id)
        {
                $row = $this->db->query(
                    "SELECT * FROM tamponcode ctp
                    JOIN passager p ON p.code_passager = ctp.tamponcod 
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN tarification tf ON tf.typetarif_id = t.id_tarifs AND tf.ligne_heure_id = lh.id_ligneheure
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND p.num_siege_categorie IS NOT NULL
                    AND ctp.tamponcod = '$p_id'
                    AND h.h_active = 1
                    AND p.actif_pas = 0")->row(); return $this->normalize_ticket_prix_row($row);
        }
        public function getdayad($cid, $p_id = FALSE, $t = FALSE)
        {
            $today = mdate("%Y-%m-%d", now());
            if ($p_id === FALSE AND $t === FALSE) {
                $this->load->helper('app_cache');
                $cache_key = 'getdayad_' . $cid . '_' . $today;

                return app_cache_remember($cache_key, 120, function () use ($cid, $today) {
                    $rows = $this->db->query(
                        "SELECT * FROM passager p
                        JOIN tamponcode ctp ON p.code_passager = ctp.tamponcod
                        JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                        LEFT JOIN non_passager np ON ctp.tamponcod = np.code_non_pass
                        JOIN client cl ON p.id_client_pass = cl.id_client
                        JOIN type_client tcl ON cl.type_client = tcl.nom_type
                        JOIN programme pr ON p.code_pro = pr.code_progr
                        JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                        JOIN heures h ON lh.heure_identif = h.id_heure
                        JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                        JOIN tarifs t ON pr.typetarif = t.id_tarifs
                        JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                        JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                        JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                        JOIN entreprise e ON c.id_entrep = e.id_entreprise
                        WHERE e.ekey = " . $this->db->escape($cid) . "
                        AND p.datep_create = " . $this->db->escape($today) . "
                        AND p.statut_code IS NOT NULL
                        AND p.statut_confirme IS NULL
                        AND p.statut_reprog IS NULL
                        AND h.h_active = 1
                        AND ctp.is_activecode = 0
                        AND p.actif_pas = 0")->result();

                    return $this->normalize_ticket_prix_rows($rows);
                });
            }

            $row = $this->db->query(
                    "SELECT * FROM tamponcode ctp
                    JOIN passager p ON p.code_passager = ctp.tamponcod
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                    LEFT JOIN non_passager np ON ctp.tamponcod = np.code_non_pass
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = " . $this->db->escape($cid) . "
                    AND p.datep_create = " . $this->db->escape($today) . "
                    AND ctp.tamponcod = " . $this->db->escape($p_id) . "
                    AND p.statut_code IS NOT NULL
                    AND p.statut_confirme IS NULL
                    AND p.statut_reprog IS NULL
                    AND h.h_active = 1
                    AND ctp.is_activecode = 0
                    AND p.actif_pas = 0")->row();

            return $this->normalize_ticket_prix_row($row);
        }
        
		public function getday($cid, $gid, $p_id = FALSE, $t = FALSE)
        {
            $today = mdate("%Y-%m-%d", now());
            if ($p_id === FALSE AND $t === FALSE) {
                $this->load->helper('app_cache');
                $cache_key = 'getday_' . $cid . '_' . $gid . '_' . $today;

                return app_cache_remember($cache_key, 120, function () use ($cid, $gid, $today) {
                    $rows = $this->db->query(
                        "SELECT * FROM passager p
                        JOIN tamponcode ctp ON p.code_passager = ctp.tamponcod
                        JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                        LEFT JOIN non_passager np ON ctp.tamponcod = np.code_non_pass
                        JOIN client cl ON p.id_client_pass = cl.id_client
                        JOIN type_client tcl ON cl.type_client = tcl.nom_type
                        JOIN programme pr ON p.code_pro = pr.code_progr
                        JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                        JOIN heures h ON lh.heure_identif = h.id_heure
                        JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                        JOIN tarifs t ON pr.typetarif = t.id_tarifs
                        JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                        JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                        JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                        JOIN entreprise e ON c.id_entrep = e.id_entreprise
                        WHERE e.ekey = " . $this->db->escape($cid) . "
                        AND p.datep_create = " . $this->db->escape($today) . "
                        AND ex.code_gaexp = " . $this->db->escape($gid) . "
                        AND p.statut_code IS NOT NULL
                        AND p.statut_confirme IS NULL
                        AND p.statut_reprog IS NULL
                        AND h.h_active = 1
                        AND ctp.is_activecode = 0
                        AND p.actif_pas = 0")->result();

                    return $this->normalize_ticket_prix_rows($rows);
                });
            }

            $row = $this->db->query(
                    "SELECT * FROM tamponcode ctp
                    JOIN passager p ON p.code_passager = ctp.tamponcod
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                    LEFT JOIN non_passager np ON ctp.tamponcod = np.code_non_pass
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = " . $this->db->escape($cid) . "
                    AND p.datep_create = " . $this->db->escape($today) . "
                    AND ctp.tamponcod = " . $this->db->escape($p_id) . "
                    AND p.statut_code IS NOT NULL
                    AND p.statut_confirme IS NULL
                    AND p.statut_reprog IS NULL
                    AND h.h_active = 1
                    AND ctp.is_activecode = 0
                    AND ex.code_gaexp = " . $this->db->escape($gid) . "
                    AND p.actif_pas = 0")->row();

            return $this->normalize_ticket_prix_row($row);
        }
        //historique passager par heure
        public function reporpass($cid, $cp, $gd, $d1, $d2, $lg = FALSE, $hr = FALSE)
        {
            $nomLine = $this->rapport_nom_ligne_sql();

            if($lg === '' AND $hr === ''){
                $rows = $this->db->query(
                "SELECT COUNT(code_passager) AS nbr, pr.date_progr, {$nomLine['select']}, h.heure FROM passager p
                JOIN client cl ON p.id_client_pass = cl.id_client
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN heures h ON lh.heure_identif = h.id_heure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND pr.date_progr BETWEEN '$d1' AND '$d2'
                AND p.statut_code = 'vendu'
                AND p.statut_confirme IS NULL
                AND p.statut_reprog IS NULL
                AND c.cle_compagnie ='$cp'
                AND ex.code_gaexp = '$gd'
                GROUP BY p.code_pro, {$nomLine['group']}, pr.date_progr, h.heure
                ORDER BY pr.date_progr, {$nomLine['group']}, h.heure ASC")->result(); return $this->normalize_ticket_prix_rows($rows);
            }

            if($hr === ''){
                $rows = $this->db->query(
                "SELECT COUNT(code_passager) AS nbr, pr.date_progr, {$nomLine['select']}, h.heure FROM passager p
                JOIN client cl ON p.id_client_pass = cl.id_client
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN heures h ON lh.heure_identif = h.id_heure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND pr.date_progr BETWEEN '$d1' AND '$d2'
                AND p.statut_code = 'vendu'
                AND p.statut_confirme IS NULL
                AND p.statut_reprog IS NULL
                AND c.cle_compagnie ='$cp'
                AND ex.code_gaexp = '$gd'
                AND COALESCE(NULLIF(TRIM(p.ident_ligne_vendu), ''), lg.ident_ligne) = '$lg'
                GROUP BY p.code_pro, {$nomLine['group']}, pr.date_progr, h.heure
                ORDER BY pr.date_progr, {$nomLine['group']}, h.heure ASC")->result(); return $this->normalize_ticket_prix_rows($rows);
            }

            else{
                $rows = $this->db->query(
                "SELECT COUNT(code_passager) AS nbr, pr.date_progr, {$nomLine['select']}, h.heure FROM passager p
                JOIN client cl ON p.id_client_pass = cl.id_client
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN heures h ON lh.heure_identif = h.id_heure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND pr.date_progr BETWEEN '$d1' AND '$d2'
                AND p.statut_code = 'vendu'
                AND p.statut_confirme IS NULL
                AND p.statut_reprog IS NULL
                AND c.cle_compagnie ='$cp'
                AND ex.code_gaexp = '$gd'
                AND COALESCE(NULLIF(TRIM(p.ident_ligne_vendu), ''), lg.ident_ligne) = '$lg'
                AND h.id_heure = '$hr'
                GROUP BY p.code_pro, {$nomLine['group']}, pr.date_progr, h.heure
                ORDER BY pr.date_progr, {$nomLine['group']}, h.heure ASC")->result(); return $this->normalize_ticket_prix_rows($rows);            }
            
        }

        //exo passager

        public function exopass($cid, $cp, $d1, $d2, $gd)
        {
            // Même périmètre métier que EXERCICE / BROUILLARD / MANIFEST (ticket_etats + exclusions statut).
            $filtreLettres = etat_filtre_lettres('p.verifpassager', 'p.datep_create', $cp, 'ticket_etats', $d1, $d2);
            $statutExo = "AND p.prixvente IS NOT NULL
                    AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                    AND p.statut_code = 'vendu'
                    AND IFNULL(p.statutvente, 0) <> 2";
            if ($gd === '') {
                $rows = $this->query_etat(
                "SELECT * FROM passager p
                    LEFT JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND dest.id_compaga = '$cp'
                    AND p.datep_create >= '$d1' AND p.datep_create < DATE_ADD('$d2', INTERVAL 1 DAY)
                    {$filtreLettres}
                    {$statutExo}")->result();
                return $this->normalize_ticket_prix_rows($rows);
            }

            $rows = $this->query_etat(
                "SELECT * FROM passager p
                    LEFT JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND dest.id_compaga = '$cp'
                    AND p.datep_create >= '$d1' AND p.datep_create < DATE_ADD('$d2', INTERVAL 1 DAY)
                    AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gd' OR gx_lv.garesid = '$gd' LIMIT 1)
                    {$filtreLettres}
                    {$statutExo}")->result();
            return $this->normalize_ticket_prix_rows($rows);
        }

        public function exopassglob($cid, $cp, $d1, $d2, $gd)
        {
           
                $rows = $this->query_etat(
                    "SELECT * FROM passager p
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND c.cle_compagnie ='$cp'
                    AND pr.date_progr BETWEEN '$d1' AND '$d2'
                    AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gd' OR gx_lv.garesid = '$gd' LIMIT 1)
                    AND p.statut_code = 'vendu'")->result(); return $this->normalize_ticket_prix_rows($rows);            
        }

        public function allday($cid, $datedb, $datef, $gid)
        {
                $rows = $this->db->query(
                    "SELECT * FROM tamponcode ctp
                    JOIN passager p ON p.code_passager = ctp.tamponcod
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                    LEFT JOIN non_passager np ON ctp.tamponcod = np.code_non_pass
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND p.datep_create BETWEEN '$datedb' AND '$datef'
                    AND p.statut_code = 'vendu'
                    AND p.statut_confirme IS NULL
                    AND p.statut_reprog IS NULL
                    AND h.h_active = 1
                    AND p.actif_pas = 0
                    AND ex.code_gaexp = '$gid'")->result(); return $this->normalize_ticket_prix_rows($rows);        }
		public function alldayad($cid, $datedb, $datef)
        {
                $rows = $this->db->query(
                    "SELECT * FROM tamponcode ctp
                    JOIN passager p ON p.code_passager = ctp.tamponcod
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                    LEFT JOIN non_passager np ON ctp.tamponcod = np.code_non_pass
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND p.datep_create BETWEEN '$datedb' AND '$datef'
                    AND p.statut_code ='vendu'
                    AND p.statut_confirme IS NULL
                    AND p.statut_reprog IS NULL
                    AND h.h_active = 1
                    AND p.actif_pas = 0")->result(); return $this->normalize_ticket_prix_rows($rows);        }
        /**
         * Colonnes utiles pour Tri passager (évite SELECT * sur ~14 JOINs).
         * gare_vente_princeid = gare du guichet vendeur (pas la gare de départ de jambe).
         */
        protected function _tri_passager_select_cols()
        {
            return "p.code_passager, p.code_ticket, p.code_pro, p.num_siege_categorie, p.prixvente,
                    p.datep_create, p.departclient_idgare, p.id_client_pass, p.quart,
                    p.nom_dest_vente, p.lignetineraire_vendu, p.id_escale_vente, p.statut_code, p.idsousgare_vente, p.idcptuser,
                    p.num_cat,
                    ctp.tamponcod, ctp.tamponcodtr, ctp.is_activecode,
                    cl.id_client, cl.nom_client, cl.prenom_client, cl.contact_client,
                    cl.num_CNIB, cl.date_delivre, cl.lieu_delivre, cl.type_client,
                    pr.date_progr, pr.typetarif,
                    lh.id_ligneheure, lh.ligne_id,
                    h.heure,
                    lg.nom_ligne, lg.ident_ligne, lg.gadest_lg,
                    ex.nom_gaep,
                    dest.nom_gadest, dest.code_gadest,
                    np.prixretour, np.codeticket,
                    sg.idsousgare, sg.nomsousgare, sg.gareprinceid,
                    COALESCE(sgv.gareprinceid, ul.guser, sg.gareprinceid) AS gare_vente_princeid";
        }

        /**
         * Plafond d'affichage Tri passager (évite timeout / freeze navigateur).
         */
        protected function _tri_passager_row_limit()
        {
            return 1200;
        }

        /**
         * Filtre texte optionnel (nom, téléphone, code…).
         *
         * @return array{0:string,1:array} SQL fragment + params
         */
        protected function _tri_passager_search_sql($q)
        {
            $q = trim((string) $q);
            if ($q === '') {
                return array('', array());
            }
            // Limiter la longueur pour éviter des LIKE pathologiques.
            if (function_exists('mb_substr')) {
                $q = mb_substr($q, 0, 64);
            } else {
                $q = substr($q, 0, 64);
            }
            $like = '%' . $this->db->escape_like_str($q) . '%';
            $sql = " AND (
                p.code_passager LIKE ? ESCAPE '!'
                OR p.code_ticket LIKE ? ESCAPE '!'
                OR ctp.tamponcod LIKE ? ESCAPE '!'
                OR IFNULL(ctp.tamponcodtr, '') LIKE ? ESCAPE '!'
                OR cl.nom_client LIKE ? ESCAPE '!'
                OR cl.prenom_client LIKE ? ESCAPE '!'
                OR cl.contact_client LIKE ? ESCAPE '!'
                OR IFNULL(cl.num_CNIB, '') LIKE ? ESCAPE '!'
                OR p.num_siege_categorie LIKE ? ESCAPE '!'
            )";
            return array($sql, array($like, $like, $like, $like, $like, $like, $like, $like, $like));
        }

        /**
         * Jointures communes Tri passager + lieu de vente (agent / idsousgare_vente).
         */
        protected function _tri_passager_from_sql()
        {
            return "FROM passager p
                JOIN tamponcode ctp ON p.code_passager = ctp.tamponcod
                JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                LEFT JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                LEFT JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                LEFT JOIN sousgare sgv ON p.idsousgare_vente = sgv.idsousgare
                LEFT JOIN non_passager np ON ctp.tamponcod = np.code_non_pass
                JOIN client cl ON p.id_client_pass = cl.id_client
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN heures h ON lh.heure_identif = h.id_heure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise";
        }

        /**
         * code_gaexp (commercial) ou idengare → lieu physique (garesid / ul.guser).
         */
        protected function _resolve_garesid($gid)
        {
            $gid = trim((string) $gid);
            if ($gid === '' || $gid === '0') {
                return '';
            }
            $byCode = $this->db->query(
                "SELECT garesid FROM gare_exp WHERE code_gaexp = ? LIMIT 1",
                array($gid)
            )->row();
            if ($byCode && trim((string) $byCode->garesid) !== '') {
                return trim((string) $byCode->garesid);
            }
            return $gid;
        }

        /**
         * Expression SQL : lieu physique de vente
         * (sous-gare vente → gare login agent → départ legacy).
         * sgv/sg.gareprinceid = code_gaexp ; ul.guser = idengare.
         */
        protected function _sql_vente_physique_expr($sgvAlias = 'sgv', $ulAlias = 'ul', $sgAlias = 'sg')
        {
            $sgvAlias = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $sgvAlias);
            $ulAlias = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $ulAlias);
            $sgAlias = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $sgAlias);
            return "COALESCE(
                (SELECT ge_v.garesid FROM gare_exp ge_v WHERE ge_v.code_gaexp = {$sgvAlias}.gareprinceid LIMIT 1),
                {$ulAlias}.guser,
                (SELECT ge_d.garesid FROM gare_exp ge_d WHERE ge_d.code_gaexp = {$sgAlias}.gareprinceid LIMIT 1)
            )";
        }

        /**
         * Scope gare du tri = lieu physique où l’agent a vendu
         * (idsousgare_vente → sinon gare login agent → sinon gare départ legacy).
         * Le paramètre lié (?) doit être un garesid / idengare (appeler _resolve_garesid).
         */
        protected function _tri_passager_vente_scope_sql($pAlias = 'p', $sgvAlias = 'sgv', $ulAlias = 'ul', $sgAlias = 'sg')
        {
            $expr = $this->_sql_vente_physique_expr($sgvAlias, $ulAlias, $sgAlias);
            return " AND {$expr} = ? ";
        }

        /**
         * États ticket : gare = lieu où le ticket a été vendu
         * (sous-gare de vente, sinon gare de l'agent, sinon départ enregistré).
         * Le nom et l'axe restent la ligne figée sur la vente.
         */
        protected function _sql_etat_join_sgv()
        {
            return " LEFT JOIN sousgare sgv ON p.idsousgare_vente = sgv.idsousgare ";
        }

        protected function _resolve_code_gaexp($gid)
        {
            $gid = trim((string) $gid);
            if ($gid === '' || $gid === '0') {
                return '';
            }
            $byCode = $this->db->query(
                "SELECT code_gaexp FROM gare_exp WHERE code_gaexp = ? LIMIT 1",
                array($gid)
            )->row();
            if ($byCode && trim((string) $byCode->code_gaexp) !== '') {
                return trim((string) $byCode->code_gaexp);
            }
            $byId = $this->db->query(
                "SELECT code_gaexp FROM gare_exp WHERE garesid = ? LIMIT 1",
                array($gid)
            )->row();
            if ($byId && trim((string) $byId->code_gaexp) !== '') {
                return trim((string) $byId->code_gaexp);
            }
            return $gid;
        }

        /** Clause AND lieu de vente = garesid de la gare choisie. */
        protected function _sql_etat_vente_gare($gid)
        {
            $phys = $this->_resolve_garesid($gid);
            if ($phys === '') {
                return '';
            }
            $g = $this->db->escape($phys);
            $expr = $this->_sql_vente_physique_expr('sgv', 'ul', 'sg');
            return " AND {$expr} = {$g} ";
        }

        protected function _etat_us_filter($us)
        {
            if ($us === FALSE || $us === null || $us === '' || $us === '0') {
                return FALSE;
            }
            if (is_array($us)) {
                $clean = array();
                foreach ($us as $v) {
                    $v = trim((string) $v);
                    $slashPos = strpos($v, '/');
                    if ($slashPos !== false) {
                        $v = trim(substr($v, 0, $slashPos));
                    }
                    if ($v !== '' && $v !== '0') {
                        $clean[] = $v;
                    }
                }
                return empty($clean) ? FALSE : array_values(array_unique($clean));
            }
            $v = trim((string) $us);
            $slashPos = strpos($v, '/');
            if ($slashPos !== false) {
                $v = trim(substr($v, 0, $slashPos));
            }
            if ($v === '' || $v === '0') {
                return FALSE;
            }
            return $v;
        }

        /**
         * Un roleattribut → tous les roleattribut du même compte_user
         * (un opérateur peut avoir plusieurs attributions).
         * Règle option B : filtre opérateur = compte entier, pas un seul roleattribut.
         * Ne pas restreindre à l’égalité simple sans revue métier.
         *
         * @return array|false
         */
        protected function _expand_roleattributs_vendeur($idvd)
        {
            $idvd = $this->_etat_us_filter($idvd);
            if ($idvd === FALSE) {
                return FALSE;
            }
            if (is_array($idvd)) {
                $seed = $idvd;
            } else {
                $seed = array($idvd);
            }
            $out = $seed;
            foreach ($seed as $ra) {
                $rows = $this->db->query(
                    "SELECT DISTINCT ar2.roleattribut
                    FROM attributions_role ar
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN user_login ul2 ON ul2.uid_usercpte = ul.uid_usercpte
                    JOIN attributions_role ar2 ON ar2.idgestcompte = ul2.uid_login
                    WHERE ar.roleattribut = ?",
                    array($ra)
                )->result();
                if (is_array($rows)) {
                    foreach ($rows as $r) {
                        if (isset($r->roleattribut) && (string) $r->roleattribut !== '') {
                            $out[] = (string) $r->roleattribut;
                        }
                    }
                }
            }
            $out = array_values(array_unique($out));
            return empty($out) ? FALSE : $out;
        }

        /** Clause SQL filtre vendeur (tous roleattribut du compte). */
        public function sql_filtre_vendeur($idvd, $arAlias = 'ar')
        {
            return $this->_sql_etat_vendeur_in($idvd, $arAlias);
        }

        protected function _sql_etat_vendeur_in($idvd, $arAlias = 'ar')
        {
            $ras = $this->_expand_roleattributs_vendeur($idvd);
            if ($ras === FALSE) {
                return '';
            }
            $esc = array();
            foreach ($ras as $ra) {
                $esc[] = $this->db->escape($ra);
            }
            return ' AND ' . $arAlias . '.roleattribut IN (' . implode(',', $esc) . ') ';
        }

        /**
         * Guichetiers / opérateurs ayant réellement travaillé dans la gare
         * (lieu physique vendeur) sur l’intervalle [du, au].
         *
         * @param string $mode ticket|op|all|bagage|courrier
         * @param string|null $comp cle_compagnie destination (optionnel)
         * @return array
         */
        public function operateurs_actifs_periode($ekey, $gid, $du, $au, $mode = 'ticket', $comp = null)
        {
            $du = trim((string) $du);
            $au = trim((string) $au);
            if ($du === '' || $au === '') {
                return array();
            }

            $mode = strtolower(trim((string) $mode));
            if ($mode === 'bagage') {
                return $this->_operateurs_actifs_bagage($ekey, $gid, $du, $au, $comp);
            }
            if ($mode === 'courrier') {
                return $this->_operateurs_actifs_courrier($ekey, $gid, $du, $au, $comp);
            }

            $CI =& get_instance();
            if (!isset($CI->m_gare_depart)) {
                $CI->load->model('Gare_depart_model', 'm_gare_depart');
            }
            $lieu = $CI->m_gare_depart->resolve_lieu($gid);
            $phys = $lieu['phys'] !== '' ? $lieu['phys'] : $this->_resolve_garesid($gid);
            if ($phys === '') {
                return array();
            }

            $roles = '6, 5, 10, 12, 17';
            if ($mode === 'op') {
                $roles = '6, 5, 10, 17';
            } elseif ($mode === 'ticket') {
                $roles = '6, 10, 12, 17';
            }

            $venteGare = $this->_sql_etat_vente_gare($phys);
            $joinSgv = $this->_sql_etat_join_sgv();

            $compSql = '';
            $params = array($ekey, $du, $au);
            $comp = trim((string) $comp);
            if ($comp !== '' && $comp !== '0') {
                $compSql = ' AND (dest.id_compaga = ? OR EXISTS (
                    SELECT 1 FROM gare_exp ge_lg WHERE ge_lg.code_gaexp = lg.gaexp_lg AND ge_lg.id_compagd = ?
                )) ';
                $params[] = $comp;
                $params[] = $comp;
            }

            $rows = $this->db->query(
                "SELECT DISTINCT ar.roleattribut,
                        u.first_name,
                        u.last_name,
                        COALESCE(
                            NULLIF(TRIM(CONCAT(IFNULL(u.first_name,''), ' ', IFNULL(u.last_name,''))), ''),
                            NULLIF(TRIM(cu.username), ''),
                            ar.roleattribut
                        ) AS username
                FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                {$joinSgv}
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = ?
                AND p.datep_create >= ? AND p.datep_create < DATE_ADD(?, INTERVAL 1 DAY)
                AND p.statut_code = 'vendu'
                AND p.prixvente IS NOT NULL
                AND ar.userole IN ({$roles})
                {$venteGare}
                {$compSql}
                ORDER BY username ASC",
                $params
            )->result();
            return is_array($rows) ? $rows : array();
        }

        /**
         * Opérateurs ayant facturé des bagages (direct + escal) sur [du, au]
         * à la gare de facturation (idgarebag / idgarebagesc / ligne),
         * pas l’affectation courante ul.guser.
         */
        protected function _operateurs_actifs_bagage($ekey, $gid, $du, $au, $comp = null)
        {
            $CI =& get_instance();
            if (!isset($CI->m_gare_depart)) {
                $CI->load->model('Gare_depart_model', 'm_gare_depart');
            }
            $lieu = $CI->m_gare_depart->resolve_lieu($gid);
            $codes = is_array($lieu['codes']) ? $lieu['codes'] : array();
            if (!empty($lieu['phys'])) {
                $codes[] = $lieu['phys'];
            }
            $gidTrim = trim((string) $gid);
            if ($gidTrim !== '') {
                $codes[] = $gidTrim;
            }
            $codes = array_values(array_unique(array_filter(array_map('strval', $codes))));
            if (empty($codes)) {
                return array();
            }
            $inPh = implode(',', array_fill(0, count($codes), '?'));

            $label = "COALESCE(
                NULLIF(TRIM(CONCAT(IFNULL(u.first_name,''), ' ', IFNULL(u.last_name,''))), ''),
                NULLIF(TRIM(cu.username), ''),
                ar.roleattribut
            ) AS username";

            $comp = trim((string) $comp);
            $compSql = '';
            $compJoinBag = '';
            $compJoinEsc = '';
            if ($comp !== '' && $comp !== '0') {
                // Compagnie via ligne directe ou via programme (même logique que les états).
                $compJoinBag = "
                    LEFT JOIN lignes lg_b ON bg.lgidbagage = lg_b.ident_ligne
                    LEFT JOIN programme pr_b ON bg.progidbagage = pr_b.code_progr
                    LEFT JOIN ligne_heure lh_b ON pr_b.id_heur = lh_b.id_ligneheure
                    LEFT JOIN lignes lg_bp ON lh_b.ligne_id = lg_bp.ident_ligne
                    LEFT JOIN gare_dest dest_b ON COALESCE(lg_b.gadest_lg, lg_bp.gadest_lg) = dest_b.code_gadest
                ";
                // Escal : ligne via id_lgeheuresc.
                $compJoinEsc = "
                    LEFT JOIN ligne_heure lh_e ON bg.id_lgeheuresc = lh_e.id_ligneheure
                    LEFT JOIN lignes lg_e ON lh_e.ligne_id = lg_e.ident_ligne
                    LEFT JOIN gare_dest dest_e ON lg_e.gadest_lg = dest_e.code_gadest
                ";
                $compSql = ' AND dest_%s.id_compaga = ? ';
            }

            // Gare = facturation (idgare*) OU départ ligne (lg.gaexp_lg).
            $gareBag = " AND (
                bg.idgarebag IN ({$inPh})
                OR EXISTS (
                    SELECT 1 FROM lignes lgx
                    WHERE lgx.ident_ligne = bg.lgidbagage
                    AND lgx.gaexp_lg IN ({$inPh})
                )
            ) ";
            $gareEsc = " AND (
                bg.idgarebagesc IN ({$inPh})
                OR EXISTS (
                    SELECT 1
                    FROM ligne_heure lhx
                    JOIN lignes lgx ON lhx.ligne_id = lgx.ident_ligne
                    WHERE lhx.id_ligneheure = bg.id_lgeheuresc
                    AND lgx.gaexp_lg IN ({$inPh})
                )
            ) ";

            $paramsBag = array($ekey, $du, $au);
            foreach ($codes as $c) {
                $paramsBag[] = $c;
            }
            foreach ($codes as $c) {
                $paramsBag[] = $c;
            }
            $compSqlBag = '';
            if ($comp !== '' && $comp !== '0') {
                $compSqlBag = sprintf($compSql, 'b');
                $paramsBag[] = $comp;
            }

            $paramsEsc = array($ekey, $du, $au);
            foreach ($codes as $c) {
                $paramsEsc[] = $c;
            }
            foreach ($codes as $c) {
                $paramsEsc[] = $c;
            }
            $compSqlEsc = '';
            if ($comp !== '' && $comp !== '0') {
                $compSqlEsc = sprintf($compSql, 'e');
                $paramsEsc[] = $comp;
            }

            $sql = "
                SELECT DISTINCT ar.roleattribut, u.first_name, u.last_name, {$label}
                FROM bagages bg
                JOIN attributions_role ar ON bg.idoperabagage = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN entreprise e ON u.cle_comp = e.ekey
                {$compJoinBag}
                WHERE e.ekey = ?
                AND bg.date_create >= ? AND bg.date_create < DATE_ADD(?, INTERVAL 1 DAY)
                AND bg.prix_bagage IS NOT NULL
                AND IFNULL(bg.annulebag, 0) = 0
                {$gareBag}
                {$compSqlBag}
                UNION
                SELECT DISTINCT ar.roleattribut, u.first_name, u.last_name, {$label}
                FROM bagagesesc bg
                JOIN attributions_role ar ON bg.idoperabagageesc = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN entreprise e ON u.cle_comp = e.ekey
                {$compJoinEsc}
                WHERE e.ekey = ?
                AND bg.date_createesc >= ? AND bg.date_createesc < DATE_ADD(?, INTERVAL 1 DAY)
                AND bg.prix_bagageesc IS NOT NULL
                AND IFNULL(bg.annulebagesc, 0) = 0
                {$gareEsc}
                {$compSqlEsc}
                ORDER BY username ASC
            ";
            $params = array_merge($paramsBag, $paramsEsc);
            $rows = $this->db->query($sql, $params)->result();
            return is_array($rows) ? $rows : array();
        }

        /**
         * Opérateurs ayant saisi des courriers (direct + escal) sur [du, au]
         * à la gare d’émission (sous-gare départ / gaexp ligne), pas ul.guser.
         */
        protected function _operateurs_actifs_courrier($ekey, $gid, $du, $au, $comp = null)
        {
            $CI =& get_instance();
            if (!isset($CI->m_gare_depart)) {
                $CI->load->model('Gare_depart_model', 'm_gare_depart');
            }
            $lieu = $CI->m_gare_depart->resolve_lieu($gid);
            $codes = is_array($lieu['codes']) ? $lieu['codes'] : array();
            if (!empty($lieu['phys'])) {
                $codes[] = $lieu['phys'];
            }
            $gidTrim = trim((string) $gid);
            if ($gidTrim !== '') {
                $codes[] = $gidTrim;
            }
            $codes = array_values(array_unique(array_filter(array_map('strval', $codes))));
            if (empty($codes)) {
                return array();
            }
            $inPh = implode(',', array_fill(0, count($codes), '?'));

            $label = "COALESCE(
                NULLIF(TRIM(CONCAT(IFNULL(u.first_name,''), ' ', IFNULL(u.last_name,''))), ''),
                NULLIF(TRIM(cu.username), ''),
                ar.roleattribut
            ) AS username";

            $comp = trim((string) $comp);
            $compSql = '';
            $compJoin = '';
            $compJoinEsc = '';
            if ($comp !== '' && $comp !== '0') {
                $compJoin = "
                    LEFT JOIN code_courriers cd ON ce.id_codecourrier = cd.codecolisid
                    LEFT JOIN lignes lg ON cd.idlignes = lg.ident_ligne
                    LEFT JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                ";
                $compJoinEsc = "
                    LEFT JOIN code_courriers cd ON es.id_codecourrieresc = cd.codecolisid
                    LEFT JOIN lignes lg ON cd.idlignes = lg.ident_ligne
                    LEFT JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                ";
                $compSql = ' AND dest.id_compaga = ? ';
            }

            // Émission = sous-gare départ (gareprinceid) OU gaexp de la ligne du colis.
            $gareCe = " AND (
                sg.gareprinceid IN ({$inPh})
                OR EXISTS (
                    SELECT 1 FROM gare_exp ge
                    WHERE ge.code_gaexp = sg.gareprinceid
                    AND (ge.garesid IN ({$inPh}) OR ge.code_gaexp IN ({$inPh}))
                )
                OR EXISTS (
                    SELECT 1 FROM code_courriers cdx
                    JOIN lignes lgx ON cdx.idlignes = lgx.ident_ligne
                    WHERE cdx.codecolisid = ce.id_codecourrier
                    AND lgx.gaexp_lg IN ({$inPh})
                )
            ) ";
            $gareEs = " AND (
                sg.gareprinceid IN ({$inPh})
                OR EXISTS (
                    SELECT 1 FROM gare_exp ge
                    WHERE ge.code_gaexp = sg.gareprinceid
                    AND (ge.garesid IN ({$inPh}) OR ge.code_gaexp IN ({$inPh}))
                )
                OR EXISTS (
                    SELECT 1 FROM code_courriers cdx
                    JOIN lignes lgx ON cdx.idlignes = lgx.ident_ligne
                    WHERE cdx.codecolisid = es.id_codecourrieresc
                    AND lgx.gaexp_lg IN ({$inPh})
                )
            ) ";

            $paramsCe = array($ekey, $du, $au);
            foreach ($codes as $c) { $paramsCe[] = $c; }
            foreach ($codes as $c) { $paramsCe[] = $c; }
            foreach ($codes as $c) { $paramsCe[] = $c; }
            foreach ($codes as $c) { $paramsCe[] = $c; }
            if ($comp !== '' && $comp !== '0') {
                $paramsCe[] = $comp;
            }

            $paramsEs = array($ekey, $du, $au);
            foreach ($codes as $c) { $paramsEs[] = $c; }
            foreach ($codes as $c) { $paramsEs[] = $c; }
            foreach ($codes as $c) { $paramsEs[] = $c; }
            foreach ($codes as $c) { $paramsEs[] = $c; }
            if ($comp !== '' && $comp !== '0') {
                $paramsEs[] = $comp;
            }

            $sql = "
                SELECT DISTINCT ar.roleattribut, u.first_name, u.last_name, {$label}
                FROM courriers_exp ce
                JOIN attributions_role ar ON ce.idoperateur = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN entreprise e ON u.cle_comp = e.ekey
                JOIN sousgare sg ON ce.courrierdepartgare = sg.idsousgare
                {$compJoin}
                WHERE e.ekey = ?
                AND ce.dateenvoi >= ? AND ce.dateenvoi < DATE_ADD(?, INTERVAL 1 DAY)
                {$gareCe}
                {$compSql}
                UNION
                SELECT DISTINCT ar.roleattribut, u.first_name, u.last_name, {$label}
                FROM courriers_expesc es
                JOIN attributions_role ar ON es.idoperateuresc = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN entreprise e ON u.cle_comp = e.ekey
                JOIN sousgare sg ON es.courrierdepartgareesc = sg.idsousgare
                {$compJoinEsc}
                WHERE e.ekey = ?
                AND es.dateenvoiesc >= ? AND es.dateenvoiesc < DATE_ADD(?, INTERVAL 1 DAY)
                {$gareEs}
                {$compSql}
                ORDER BY username ASC
            ";
            $rows = $this->db->query($sql, array_merge($paramsCe, $paramsEs))->result();
            return is_array($rows) ? $rows : array();
        }

        public function alldayarch($cid, $datedb, $datef, $gid, $q = '', $limit = null, $sg = null)
        {
            // Guichet : tickets facturés dans la sous-gare de session (idsousgare_vente).
            $gid = $this->_resolve_garesid($gid);
            if ($limit === null) {
                $limit = $this->_tri_passager_row_limit();
            }
            $limit = max(1, (int) $limit);
            list($searchSql, $searchParams) = $this->_tri_passager_search_sql($q);
            $cols = $this->_tri_passager_select_cols();
            $fetch = $limit + 1;
            $venteScope0 = $this->_tri_passager_vente_scope_sql('p0', 'sgv0', 'ul0', 'sg0');
            $venteScope = $this->_tri_passager_vente_scope_sql('p', 'sgv', 'ul', 'sg');
            $sgScope0 = $this->_sql_scope_facturation_sousgare('p0', $sg);
            $sgScope = $this->_sql_scope_facturation_sousgare('p', $sg);

            // Préfiltre indexé sur la gare de vente (évite de tronquer avant le filtre gare).
            $preJoin = ' LEFT JOIN attributions_role ar0 ON p0.idcptuser = ar0.roleattribut
                         LEFT JOIN user_login ul0 ON ar0.idgestcompte = ul0.uid_login
                         LEFT JOIN sousgare sgv0 ON p0.idsousgare_vente = sgv0.idsousgare ';
            $preWhere = '';
            $preParams = array($datedb, $datef);
            if ($q !== '') {
                $preJoin .= ' JOIN client cl0 ON p0.id_client_pass = cl0.id_client
                             JOIN tamponcode ctp0 ON p0.code_passager = ctp0.tamponcod';
                // Réutiliser la même logique LIKE, alias cl0/ctp0/p0.
                $likeSql = str_replace(
                    array('p.', 'cl.', 'ctp.'),
                    array('p0.', 'cl0.', 'ctp0.'),
                    $searchSql
                );
                $preWhere .= $likeSql;
                $preParams = array_merge($preParams, $searchParams);
            }
            $preParams[] = $gid;
            $preParams[] = $fetch;

            $params = array_merge($preParams, array($cid, $datedb, $datef, $gid));
            $qdb = $this->db->query(
                "SELECT {$cols}
                FROM (
                    SELECT p0.code_passager
                    FROM passager p0
                    JOIN sousgare sg0 ON p0.departclient_idgare = sg0.idsousgare
                    {$preJoin}
                    WHERE p0.datep_create BETWEEN ? AND ?
                    AND p0.statut_code = 'vendu'
                    AND p0.statut_confirme IS NULL
                    AND p0.statut_reprog IS NULL
                    {$preWhere}
                    {$venteScope0}
                    {$sgScope0}
                    ORDER BY p0.datep_create DESC, p0.code_passager DESC
                    LIMIT ?
                ) filt
                JOIN passager p ON p.code_passager = filt.code_passager
                JOIN tamponcode ctp ON p.code_passager = ctp.tamponcod
                JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                LEFT JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                LEFT JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                LEFT JOIN sousgare sgv ON p.idsousgare_vente = sgv.idsousgare
                LEFT JOIN non_passager np ON ctp.tamponcod = np.code_non_pass
                JOIN client cl ON p.id_client_pass = cl.id_client
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN heures h ON lh.heure_identif = h.id_heure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = ?
                AND p.datep_create BETWEEN ? AND ?
                {$venteScope}
                {$sgScope}
                ORDER BY p.datep_create DESC, p.code_passager DESC",
                $params
            );
            if (!$qdb) {
                return array('rows' => array(), 'truncated' => false, 'limit' => $limit);
            }
            $rows = $this->normalize_ticket_prix_rows($qdb->result());
            $truncated = count($rows) > $limit;
            if ($truncated) {
                $rows = array_slice($rows, 0, $limit);
            }
            // Expansion transit : jambes facturées dans la même sous-gare.
            $rows = $this->_tri_expand_transit_jambes($cid, $rows, $datedb, $datef, $gid, $sg);
            $rows = $this->_tri_annotate_nbr_jambes($rows);
            $rows = $this->_tri_filter_scope_rows($rows, $datedb, $datef, $gid, $sg);
            return array('rows' => $rows, 'truncated' => $truncated, 'limit' => $limit);
        }

        /**
         * Admin / chef : même périmètre que le guichet (dates + gare du tri).
         * Conservé pour compat ; délègue à alldayarch.
         */
		public function alldayarchad($cid, $datedb, $datef, $q = '', $limit = null, $gid = null)
        {
            if ($gid === null || $gid === '' || $gid === false) {
                // Sans gare : comportement legacy compagnie entière, toujours borné aux dates.
                if ($limit === null) {
                    $limit = $this->_tri_passager_row_limit();
                }
                $limit = max(1, (int) $limit);
                list($searchSql, $searchParams) = $this->_tri_passager_search_sql($q);
                $cols = $this->_tri_passager_select_cols();
                $fetch = $limit + 1;
                $preJoin = '';
                $preWhere = '';
                $preParams = array($datedb, $datef);
                if ($q !== '') {
                    $preJoin = ' JOIN client cl0 ON p0.id_client_pass = cl0.id_client
                                 JOIN tamponcode ctp0 ON p0.code_passager = ctp0.tamponcod';
                    $likeSql = str_replace(
                        array('p.', 'cl.', 'ctp.'),
                        array('p0.', 'cl0.', 'ctp0.'),
                        $searchSql
                    );
                    $preWhere .= $likeSql;
                    $preParams = array_merge($preParams, $searchParams);
                }
                $preParams[] = $fetch;
                $params = array_merge($preParams, array($cid));
                $qdb = $this->db->query(
                    "SELECT {$cols}
                    FROM (
                        SELECT p0.code_passager
                        FROM passager p0
                        {$preJoin}
                        WHERE p0.datep_create BETWEEN ? AND ?
                        AND p0.statut_code = 'vendu'
                        AND p0.statut_confirme IS NULL
                        AND p0.statut_reprog IS NULL
                        {$preWhere}
                        ORDER BY p0.datep_create DESC, p0.code_passager DESC
                        LIMIT ?
                    ) filt
                    JOIN passager p ON p.code_passager = filt.code_passager
                    JOIN tamponcode ctp ON p.code_passager = ctp.tamponcod
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                    LEFT JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                    LEFT JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    LEFT JOIN sousgare sgv ON p.idsousgare_vente = sgv.idsousgare
                    LEFT JOIN non_passager np ON ctp.tamponcod = np.code_non_pass
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = ?
                    AND p.datep_create BETWEEN ? AND ?
                    ORDER BY p.datep_create DESC, p.code_passager DESC",
                    array_merge($params, array($datedb, $datef))
                );
                if (!$qdb) {
                    return array('rows' => array(), 'truncated' => false, 'limit' => $limit);
                }
                $rows = $this->normalize_ticket_prix_rows($qdb->result());
                $truncated = count($rows) > $limit;
                if ($truncated) {
                    $rows = array_slice($rows, 0, $limit);
                }
                $rows = $this->_tri_expand_transit_jambes($cid, $rows, $datedb, $datef, null);
                $rows = $this->_tri_annotate_nbr_jambes($rows);
                $rows = $this->_tri_filter_scope_rows($rows, $datedb, $datef, null);
                return array('rows' => $rows, 'truncated' => $truncated, 'limit' => $limit);
            }
            return $this->alldayarch($cid, $datedb, $datef, $gid, $q, $limit);
        }

        /**
         * Filet final : dates + gare (+ sous-gare de facturation si fournie).
         *
         * @param object[] $rows
         * @return object[]
         */
        protected function _tri_filter_scope_rows(array $rows, $datedb, $datef, $gid = null, $sg = null)
        {
            $datedb = substr(trim((string) $datedb), 0, 10);
            $datef = substr(trim((string) $datef), 0, 10);
            $gid = ($gid === null || $gid === '' || $gid === false) ? null : (string) $gid;
            $sg = ($sg === null || $sg === '' || $sg === false) ? null : (string) $sg;
            $out = array();
            foreach ($rows as $r) {
                $dc = isset($r->datep_create) ? substr((string) $r->datep_create, 0, 10) : '';
                if ($datedb !== '' && $datef !== '' && $dc !== '' && ($dc < $datedb || $dc > $datef)) {
                    continue;
                }
                if ($gid !== null) {
                    $gp = '';
                    if (isset($r->gare_vente_princeid) && (string) $r->gare_vente_princeid !== '') {
                        $gp = (string) $r->gare_vente_princeid;
                    } elseif (isset($r->gareprinceid)) {
                        $gp = (string) $r->gareprinceid;
                    }
                    if ($gp !== '' && $gp !== $gid) {
                        continue;
                    }
                }
                if ($sg !== null) {
                    $sgv = isset($r->idsousgare_vente) ? trim((string) $r->idsousgare_vente) : '';
                    if ($sgv !== '' && $sgv !== '0') {
                        if ($sgv !== $sg) {
                            continue;
                        }
                    } else {
                        $dep = isset($r->departclient_idgare) ? trim((string) $r->departclient_idgare) : '';
                        if ($dep !== '' && $dep !== $sg) {
                            continue;
                        }
                    }
                }
                $out[] = $r;
            }
            return $out;
        }

        /**
         * Pour un voyage transit vu sur la gare : détecter le transit via le nombre
         * global de jambes, puis charger les autres jambes vendues depuis la même gare
         * (lieu de vente agent), même si le départ de jambe est ailleurs.
         *
         * @param object[] $rows
         * @return object[]
         */
        protected function _tri_expand_transit_jambes($cid, array $rows, $datedb = null, $datef = null, $gid = null, $sg = null)
        {
            if (empty($rows)) {
                return $rows;
            }
            $trCodes = array();
            foreach ($rows as $r) {
                $tr = isset($r->tamponcodtr) ? trim((string) $r->tamponcodtr) : '';
                if ($tr !== '') {
                    $trCodes[$tr] = true;
                }
            }
            if (empty($trCodes)) {
                return $rows;
            }
            $inTr = array();
            foreach (array_keys($trCodes) as $tr) {
                $inTr[] = $this->db->escape($tr);
            }

            // Comptage GLOBAL des jambes (sans filtre date/gare) : un transit reste
            // transit même si une seule jambe est visible sur la gare du tri.
            $counts = $this->db->query(
                "SELECT ctp.tamponcodtr, COUNT(DISTINCT p.code_passager) AS nbr
                 FROM tamponcode ctp
                 JOIN passager p ON p.code_passager = ctp.tamponcod
                 JOIN programme pr ON p.code_pro = pr.code_progr
                 JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                 JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                 JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                 JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                 JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                 JOIN entreprise e ON c.id_entrep = e.id_entreprise
                 WHERE e.ekey = ?
                 AND ctp.tamponcodtr IN (" . implode(',', $inTr) . ")
                 AND p.statut_code = 'vendu'
                 AND p.statut_confirme IS NULL
                 AND (p.statut_reprog IS NULL OR p.statut_reprog = '')
                 GROUP BY ctp.tamponcodtr",
                array($cid)
            )->result();
            $transitTr = array();
            $nbrByTr = array();
            foreach ($counts as $c) {
                $nbrByTr[(string) $c->tamponcodtr] = (int) $c->nbr;
                if ((int) $c->nbr >= 2) {
                    $transitTr[] = $this->db->escape((string) $c->tamponcodtr);
                }
            }
            // Annoter déjà le flag transit même sans expansion.
            foreach ($rows as $r) {
                $tr = isset($r->tamponcodtr) ? trim((string) $r->tamponcodtr) : '';
                if ($tr !== '' && isset($nbrByTr[$tr])) {
                    $r->nbr_jambes = $nbrByTr[$tr];
                    $r->est_transit = ($nbrByTr[$tr] >= 2) ? 1 : 0;
                }
            }
            if (empty($transitTr)) {
                return $rows;
            }

            $seen = array();
            foreach ($rows as $r) {
                if (!empty($r->code_passager)) {
                    $seen[(string) $r->code_passager] = true;
                }
            }

            $cols = $this->_tri_passager_select_cols();
            $from = $this->_tri_passager_from_sql();
            $extraParams = array($cid);
            $extraSql = '';
            if ($datedb !== null && $datedb !== '' && $datef !== null && $datef !== '') {
                $extraSql .= ' AND p.datep_create BETWEEN ? AND ? ';
                $extraParams[] = $datedb;
                $extraParams[] = $datef;
            }
            if ($gid !== null && $gid !== '' && $gid !== false) {
                $extraSql .= $this->_tri_passager_vente_scope_sql('p', 'sgv', 'ul', 'sg');
                $extraParams[] = $this->_resolve_garesid($gid);
            }
            $extraSql .= $this->_sql_scope_facturation_sousgare('p', $sg);
            $q = $this->db->query(
                "SELECT {$cols}
                {$from}
                WHERE e.ekey = ?
                AND ctp.tamponcodtr IN (" . implode(',', $transitTr) . ")
                AND p.statut_code = 'vendu'
                AND p.statut_confirme IS NULL
                AND (p.statut_reprog IS NULL OR p.statut_reprog = '')
                {$extraSql}",
                $extraParams
            );
            if ($q) {
                $extra = $this->normalize_ticket_prix_rows($q->result());
                foreach ($extra as $r) {
                    $cp = isset($r->code_passager) ? (string) $r->code_passager : '';
                    if ($cp !== '' && !isset($seen[$cp])) {
                        $tr = isset($r->tamponcodtr) ? trim((string) $r->tamponcodtr) : '';
                        if ($tr !== '' && isset($nbrByTr[$tr])) {
                            $r->nbr_jambes = $nbrByTr[$tr];
                            $r->est_transit = ($nbrByTr[$tr] >= 2) ? 1 : 0;
                        }
                        $rows[] = $r;
                        $seen[$cp] = true;
                    }
                }
            }
            return $rows;
        }

        /**
         * Annoter nbr_jambes / est_transit et trier (voyage, date, heure).
         * Conserve le nbr_jambes global déjà posé par l’expansion transit
         * (sinon un transit multi-gares avec 1 jambe visible serait classé « direct »).
         *
         * @param object[] $rows
         * @return object[]
         */
        protected function _tri_annotate_nbr_jambes(array $rows)
        {
            $byTr = array();
            foreach ($rows as $r) {
                $tr = isset($r->tamponcodtr) ? trim((string) $r->tamponcodtr) : '';
                if ($tr === '') {
                    $tr = isset($r->tamponcod) ? ('solo:' . $r->tamponcod) : ('id:' . spl_object_hash($r));
                }
                if (!isset($byTr[$tr])) {
                    $byTr[$tr] = 0;
                }
                $byTr[$tr]++;
            }
            foreach ($rows as $r) {
                $tr = isset($r->tamponcodtr) ? trim((string) $r->tamponcodtr) : '';
                if ($tr === '') {
                    $tr = isset($r->tamponcod) ? ('solo:' . $r->tamponcod) : ('id:' . spl_object_hash($r));
                }
                $localN = isset($byTr[$tr]) ? (int) $byTr[$tr] : 1;
                $knownN = isset($r->nbr_jambes) ? (int) $r->nbr_jambes : 0;
                $n = max($localN, $knownN, 1);
                $r->nbr_jambes = $n;
                $r->est_transit = ($n >= 2) ? 1 : 0;
            }
            usort($rows, function ($a, $b) {
                $trA = isset($a->tamponcodtr) ? (string) $a->tamponcodtr : '';
                $trB = isset($b->tamponcodtr) ? (string) $b->tamponcodtr : '';
                if ($trA !== $trB) {
                    return strcmp($trA, $trB);
                }
                $dA = isset($a->date_progr) ? (string) $a->date_progr : '';
                $dB = isset($b->date_progr) ? (string) $b->date_progr : '';
                if ($dA !== $dB) {
                    return strcmp($dA, $dB);
                }
                $hA = isset($a->heure) ? (string) $a->heure : '';
                $hB = isset($b->heure) ? (string) $b->heure : '';
                return strcmp($hA, $hB);
            });
            // Numéro de jambe dans le voyage (1..N) après tri chronologique.
            $seq = array();
            foreach ($rows as $r) {
                $tr = isset($r->tamponcodtr) ? trim((string) $r->tamponcodtr) : '';
                if ($tr === '') {
                    $r->num_jambe = 1;
                    continue;
                }
                if (!isset($seq[$tr])) {
                    $seq[$tr] = 0;
                }
                $seq[$tr]++;
                $r->num_jambe = $seq[$tr];
            }
            return $rows;
        }

        //passager reprogrammer
        public function trireparch($cid, $datedb, $datef, $gid)
        {
                $rows = $this->db->query(
                    "SELECT * FROM report rp
                    JOIN tamponcode tp ON rp.code_tick_tamp = tp.tamponcod
                    JOIN passager p ON p.code_passager = tp.tamponcod
                    JOIN attributions_role ar ON rp.idcpuserconect = ar.roleattribut
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                    JOIN gares g ON ul.guser = g.idengare 
                    LEFT JOIN non_passager np ON tp.tamponcod = np.code_non_pass
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND rp.date BETWEEN '$datedb' AND '$datef'
                    AND p.statut_reprog ='repor'
                    AND ex.code_gaexp = '$gid'
                    AND h.h_active = 1
                    AND p.actif_pas = 0
                    AND ul.guser = '$gid'
                    AND tp.actif_tamp = 0")->result(); return $this->normalize_ticket_prix_rows($rows);        }

        /*public function trirep($cid, $datedb, $datef, $gid)
        {
                $rows = $this->db->query(
                    "SELECT * FROM report rp
                    JOIN tamponcode tp ON rp.code_tick_tamp = tp.tamponcod
                    JOIN passager p ON p.code_passager = tp.tamponcod
                    JOIN attributions_role ar ON rp.idcpuserconect = ar.roleattribut
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                    JOIN gares g ON ul.guser = g.idengare
                    LEFT JOIN non_passager np ON tp.tamponcod = np.code_non_pass
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND rp.date BETWEEN '$datedb' AND '$datef'
                    AND p.statut_reprog ='repor'
                    AND h.h_active = 1
                    AND ex.code_gaexp = '$gid'
                    AND ul.guser = '$gid'
                    AND tp.actif_tamp = 0
                    AND p.actif_pas =0")->result(); return $this->normalize_ticket_prix_rows($rows);        }*/
        

        /**
         * État reprogrammation : borné à la sous-gare de facturation (idsousgare_vente).
         * @param string|int|null $sg idsousgare courante ; null = pas de filtre SG (compat).
         */
        public function trirep($cid, $datedb, $datef, $gid, $sg = null)
        {
                $cidEsc = $this->db->escape($cid);
                $dbEsc = $this->db->escape($datedb);
                $dfEsc = $this->db->escape($datef);
                $sgSql = $this->_sql_scope_facturation_sousgare('p', $sg);
                $rows = $this->db->query(
                    "SELECT * FROM report rp
                    JOIN tamponcode tp ON rp.code_tick_tamp = tp.tamponcod
                    JOIN passager p ON p.code_passager = tp.tamponcod
                    LEFT JOIN non_passager np ON tp.tamponcod = np.code_non_pass
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = {$cidEsc}
                    AND rp.date BETWEEN {$dbEsc} AND {$dfEsc}
                    AND p.statut_reprog ='repor'
                    AND h.h_active = 1
                    AND tp.actif_tamp = 0
                    AND p.actif_pas = 0
                    {$sgSql}")->result();
                return $this->normalize_ticket_prix_rows($rows);
        }

        //passager reprogrammer (admin) — aussi filtré par sous-gare de session si fournie
        public function trireparchad($cid, $datedb, $datef, $sg = null)
        {
                $cidEsc = $this->db->escape($cid);
                $dbEsc = $this->db->escape($datedb);
                $dfEsc = $this->db->escape($datef);
                $sgSql = $this->_sql_scope_facturation_sousgare('p', $sg);
                $rows = $this->db->query(
                    "SELECT * FROM report rp
                    JOIN tamponcode tp ON rp.code_tick_tamp = tp.tamponcod
                    JOIN passager p ON p.code_passager = tp.tamponcod 
                    JOIN attributions_role ar ON rp.idcpuserconect = ar.roleattribut
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                    JOIN gares g ON ul.guser = g.idengare
                    LEFT JOIN non_passager np ON tp.tamponcod = np.code_non_pass
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = {$cidEsc}
                    AND rp.date BETWEEN {$dbEsc} AND {$dfEsc}
                    AND p.statut_reprog ='repor'
                    {$sgSql}")->result();
                return $this->normalize_ticket_prix_rows($rows);
        }

        public function trirepad($cid, $datedb, $datef)
        {
                $rows = $this->db->query(
                    "SELECT * FROM report rp
                    JOIN tamponcode tp ON rp.code_tick_tamp = tp.tamponcod
                    JOIN passager p ON p.code_passager = tp.tamponcod
                    JOIN attributions_role ar ON rp.idcpuserconect = ar.roleattribut
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                    JOIN gares g ON ul.guser = g.idengare 
                    LEFT JOIN non_passager np ON tp.tamponcod = np.code_non_pass
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND rp.date BETWEEN '$datedb' AND '$datef'
                    AND p.statut_reprog ='repor'
                    AND h.h_active = 1
                    AND p.actif_pas =0")->result(); return $this->normalize_ticket_prix_rows($rows);        }
        public function siegepasse($cid, $dt, $dep_aid = FALSE)
        {
            
                $rows = $this->db->query(
                    "SELECT * FROM passager p
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN tarification tf ON tf.ligne_heure_id = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND pr.date_progr = '$dt'
                    AND pr.code_progr = '$dep_aid'
                    AND h.h_active = 1
                    AND p.actif_pas = 0")->result(); return $this->normalize_ticket_prix_rows($rows);        }
       

        public function verifiersiege($cid, $cdp, $num_sieg){
            $num = (int) $num_sieg;
            if ($num <= 0 || trim((string) $cdp) === '') {
                return null;
            }

            $CI =& get_instance();
            if (!isset($CI->sale_svc)) {
                $CI->load->library('sale_passager_service', null, 'sale_svc');
            }

            $etat = $CI->sale_svc->etat_siege_vente($cdp, $num);
            if (!empty($etat['ok'])) {
                return null;
            }

            $row = (object) $etat;
            $row->siege_refus_code = $etat['code'];
            $row->siege_refus_reason = $etat['reason'];
            return $this->normalize_ticket_prix_row($row);
        }

        /**
         * État structuré siège (API JSON).
         *
         * @param string $cid
         * @param string $cdp
         * @param int|string $num_sieg
         * @return array
         */
        public function verifiersiege_etat($cid, $cdp, $num_sieg)
        {
            $CI =& get_instance();
            if (!isset($CI->sale_svc)) {
                $CI->load->library('sale_passager_service', null, 'sale_svc');
            }
            return $CI->sale_svc->etat_siege_vente($cdp, (int) $num_sieg);
        }

        //report
        public function passereport($cid, $gid, $cdreport, $tf, $cnp, $hr)
        {
                // LEFT JOIN tarification : l'impression report ne doit pas échouer
                // si le catalogue tarifaire manque (prix = prixvente via normalize).
                $row = $this->db->query(
                    "SELECT * FROM report rp
                    JOIN tamponcode tp ON rp.code_tick_tamp = tp.tamponcod
                    JOIN passager p ON p.code_passager = tp.tamponcod
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    LEFT JOIN tarification tf ON tf.typetarif_id = t.id_tarifs AND tf.ligne_heure_id = lh.id_ligneheure
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND rp.code_report = '$cdreport'
                    AND ex.code_gaexp = '$gid'
                    AND p.code_ticket = '$cnp'
                    AND h.h_active = 1
                    AND lh.actif_lh = 1
                    AND p.actif_pas = 0
					AND lh.id_ligneheure = '$hr'
                    AND t.id_tarifs = '$tf'")->row(); return $this->normalize_ticket_prix_row($row);
        }
        //report
        public function passereport1ad($cid, $cdreport, $cnp, $hr)
        {
                $row = $this->db->query(
                    "SELECT * FROM report rp
                    JOIN tamponcode tp ON rp.code_tick_tamp = tp.tamponcod
                    JOIN passager p ON p.code_passager = tp.tamponcod
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    LEFT JOIN tarification tf ON tf.typetarif_id = t.id_tarifs AND tf.ligne_heure_id = lh.id_ligneheure
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND rp.code_report = '$cdreport'
                    AND h.h_active = 1
                    AND lh.actif_lh = 1
                    AND p.code_ticket = '$cnp'
                    AND p.actif_pas = 0")->row(); return $this->normalize_ticket_prix_row($row);
        }
        //passager confirmer
        public function getconfirmead($cid, $gid, $p_id = FALSE)
        {
            
            $det = date('H:i:s', time('H:i:s')-3600);
            $key = mdate("%Y-%m-%d", now());
            $today = $key.' '. $det;
            if ($p_id === FALSE) {
                $rows = $this->db->query(
                    "SELECT * FROM tamponcode ctp
                    JOIN passager p ON p.code_passager = ctp.tamponcod
                    JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                    JOIN gares g ON ul.guser = g.idengare
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN categorie ct ON pr.categori = ct.categorie
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN tarification tf ON tf.ligne_heure_id = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND p.date_emis >= '$today'
                    AND p.reimprime = 0
                    AND p.statut_confirme = 'confirm'
                    AND p.actif_pas = 0")->result(); return $this->normalize_ticket_prix_rows($rows);            } else
                $row = $this->db->query(
                    "SELECT * FROM tamponcode ctp
                    JOIN passager p ON p.code_passager = ctp.tamponcod
                    JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                    JOIN gares g ON ul.guser = g.idengare
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN categorie ct ON pr.categori = ct.categorie
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN tarification tf ON tf.ligne_heure_id = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND p.date_emis >= '$today'
                    AND ctp.tamponcod = '$p_id'
                    AND ex.code_gaexp = '$gid'
                    AND p.reimprime = 0
                    AND p.statut_confirme = 'confirm'
                    AND p.actif_pas = 0")->row(); return $this->normalize_ticket_prix_row($row);
        }
     
        //
        public function passeconfirme($cid, $cdconf, $tf, $h, $gid)
        {
            $row = $this->db->query("SELECT * FROM tamponcode ctp
                    JOIN passager p ON p.code_passager = ctp.tamponcod
                    JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                    JOIN gares g ON ul.guser = g.idengare
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    LEFT JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN tarification tf ON tf.ligne_heure_id = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND ctp.tamponcod = '$cdconf'
                    AND p.reimprime = 0
                    AND p.statut_confirme = 'confirm'
					AND tf.ligne_heure_id = '$h'
                    AND t.id_tarifs = '$tf'
                    AND ul.guser = '$gid'
                    AND p.actif_pas = 0")->row(); return $this->normalize_ticket_prix_row($row);
        }

        public function passeconfirmer($cid, $cdconf, $gid)
        {
            $row = $this->db->query("SELECT * FROM tamponcode ctp
                    JOIN passager p ON p.code_passager = ctp.tamponcod
                    JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                    JOIN gares g ON ul.guser = g.idengare
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    LEFT JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND ctp.tamponcod = '$cdconf'
                    AND p.statut_confirme = 'confirm'
                    AND ul.guser = '$gid'
                    AND p.actif_pas = 0")->row(); return $this->normalize_ticket_prix_row($row);
        }

        public function etats($cid, $d1, $d2, $gid, $us = FALSE, $st = FALSE)
        {
            $us = $this->_etat_us_filter($us);
            $venteGare = $this->_sql_etat_vente_gare($gid);
            $joinSgv = $this->_sql_etat_join_sgv();
            $extra = '';
            if ($st !== FALSE && $st !== null && $st !== '') {
                $stEsc = $this->db->escape($st);
                $extra .= " AND p.statut_reprog = {$stEsc}";
            }
            if ($us !== FALSE) {
                $usEsc = $this->db->escape($us);
                $extra .= " AND ar.roleattribut = {$usEsc}";
            }
            $cidEsc = $this->db->escape($cid);
            $d1Esc = $this->db->escape($d1);
            $d2Esc = $this->db->escape($d2);
            $rows = $this->query_etat(
                "SELECT p.*, ar.*, ul.*, cu.*, g.*, sg.*, cl.*, tcl.*, pr.*, lh.*, h.*, lg.*, ex.*, dest.*, c.*, e.*,
                        ctp.tamponcod, ctp.tamponcodtr
                    FROM passager p
                    JOIN tamponcode ctp ON p.code_passager = ctp.tamponcod
                    JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                    JOIN gares g ON ul.guser = g.idengare
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                    {$joinSgv}
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = {$cidEsc}
                    AND p.datep_create >= {$d1Esc} AND p.datep_create < DATE_ADD({$d2Esc}, INTERVAL 1 DAY)
                    {$venteGare}
                    {$extra}
                    ORDER BY lg.nom_ligne, p.datep_create, h.heure, p.code_passager"
            )->result();
            return $this->normalize_ticket_prix_rows($rows);
        }

        public function etatsc($cid, $d1, $d2, $gid, $us = FALSE, $st = FALSE)
        {
            $us = $this->_etat_us_filter($us);
            $venteGare = $this->_sql_etat_vente_gare($gid);
            $joinSgv = $this->_sql_etat_join_sgv();
            $extra = '';
            if ($st !== FALSE && $st !== null && $st !== '') {
                $stEsc = $this->db->escape($st);
                $extra .= " AND p.statut_confirme = {$stEsc}";
            }
            if ($us !== FALSE) {
                $usEsc = $this->db->escape($us);
                $extra .= " AND ar.roleattribut = {$usEsc}";
            }
            $cidEsc = $this->db->escape($cid);
            $d1Esc = $this->db->escape($d1);
            $d2Esc = $this->db->escape($d2);
            $rows = $this->query_etat(
                "SELECT p.*, ar.*, ul.*, cu.*, g.*, sg.*, cl.*, tcl.*, pr.*, lh.*, h.*, lg.*, ex.*, dest.*, c.*, e.*,
                        ctp.tamponcod, ctp.tamponcodtr
                    FROM passager p
                    JOIN tamponcode ctp ON p.code_passager = ctp.tamponcod
                    JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                    JOIN gares g ON ul.guser = g.idengare
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                    {$joinSgv}
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = {$cidEsc}
                    AND p.datep_create >= {$d1Esc} AND p.datep_create < DATE_ADD({$d2Esc}, INTERVAL 1 DAY)
                    {$venteGare}
                    {$extra}
                    ORDER BY lg.nom_ligne, p.datep_create, h.heure, p.code_passager"
            )->result();
            return $this->normalize_ticket_prix_rows($rows);
        }

        public function etats1($cid, $d1, $d2, $gid, $us = FALSE)
        {
            $us = $this->_etat_us_filter($us);
            $venteGare = $this->_sql_etat_vente_gare($gid);
            $joinSgv = $this->_sql_etat_join_sgv();
            $extra = '';
            if ($us !== FALSE) {
                $usEsc = $this->db->escape($us);
                $extra .= " AND ar.roleattribut = {$usEsc}";
            }
            $cidEsc = $this->db->escape($cid);
            $d1Esc = $this->db->escape($d1);
            $d2Esc = $this->db->escape($d2);
            $rows = $this->query_etat(
                "SELECT p.*, ar.*, ul.*, cu.*, g.*, sg.*, cl.*, tcl.*, pr.*, lh.*, h.*, lg.*, ex.*, dest.*, c.*, e.*,
                        ctp.tamponcod, ctp.tamponcodtr
                    FROM passager p
                    JOIN tamponcode ctp ON p.code_passager = ctp.tamponcod
                    JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                    JOIN gares g ON ul.guser = g.idengare
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                    {$joinSgv}
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = {$cidEsc}
                    AND p.datep_create >= {$d1Esc} AND p.datep_create < DATE_ADD({$d2Esc}, INTERVAL 1 DAY)
                    {$venteGare}
                    AND p.statut_confirme IS NULL
                    AND p.statut_reprog IS NULL
                    {$extra}
                    ORDER BY lg.nom_ligne, p.datep_create, h.heure, p.code_passager"
            )->result();
            return $this->normalize_ticket_prix_rows($rows);
        }
        public function passeconfirmead($cid, $cdconf, $tf, $h)
        {
            $row = $this->db->query("SELECT * FROM tamponcode ctp
                    JOIN passager p ON p.code_passager = ctp.tamponcod
                    JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                    JOIN gares g ON ul.guser = g.idengare
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    LEFT JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN tarification tf ON tf.ligne_heure_id = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND ctp.tamponcod = '$cdconf'
                    AND p.reimprime = 0
                    AND p.statut_confirme = 'confirm'
                    AND tf.ligne_heure_id = '$h'
                    AND t.id_tarifs = '$tf'
                    AND p.actif_pas = 0")->row(); return $this->normalize_ticket_prix_row($row);
        }

        public function passeconfirmerad($cid, $cdconf)
        {
            $row = $this->db->query("SELECT * FROM tamponcode ctp
                    JOIN passager p ON p.code_passager = ctp.tamponcod
                    JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                    JOIN gares g ON ul.guser = g.idengare
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    LEFT JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND ctp.tamponcod = '$cdconf'
                    AND p.statut_confirme = 'confirm'
                    AND p.actif_pas = 0")->row(); return $this->normalize_ticket_prix_row($row);
        }
        //passager reprogramme
        public function getreprogramme($cid, $gid, $p_id = FALSE)
        {
            if ($p_id === FALSE) {
                $rows = $this->db->query(
                    "SELECT * FROM tamponcode ctp
                    JOIN passager p ON p.code_passager = ctp.tamponcod
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN categorie ct ON pr.categori = ct.categorie
                    JOIN siege_categorie sc ON p.num_siege_categorie = sc.siege_num
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN tarification tf ON tf.ligne_heure_id = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND p.num_siege_categorie IS NOT NULL
                    AND p.statut_reprog IS NOT NULL
                    AND h.h_active = 1
                    AND ex.code_gaexp = '$gid'
                    AND p.actif_pas = 0")->result(); return $this->normalize_ticket_prix_rows($rows);            } else
                $row = $this->db->query(
                    "SELECT * FROM tamponcode ctp
                    JOIN passager p ON p.code_passager = ctp.tamponcod
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN categorie ct ON pr.categori = ct.categorie
                    JOIN siege_categorie sc ON p.num_siege_categorie = sc.siege_num
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN tarification tf ON tf.ligne_heure_id = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND ctp.tamponcod = '$p_id'
                    AND p.num_siege_categorie IS NOT NULL
                    AND p.statut_reprog IS NOT NULL
                    AND h.h_active = 1
                    AND ex.code_gaexp = '$gid'
                    AND p.actif_pas = 0")->row(); return $this->normalize_ticket_prix_row($row);
        }
		
		//
		public function passereportad($cid, $cdreport, $tf, $cnp, $hr)
        {
                $row = $this->db->query(
                    "SELECT * FROM report rp
                    JOIN tamponcode tp ON rp.code_tick_tamp = tp.tamponcod
                    JOIN passager p ON p.code_passager = tp.tamponcod
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    LEFT JOIN tarification tf ON tf.typetarif_id = t.id_tarifs AND tf.ligne_heure_id = lh.id_ligneheure
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND rp.code_report = '$cdreport'
                    AND h.h_active = 1
                    AND p.code_ticket = '$cnp'
                    AND p.actif_pas = 0
					AND lh.id_ligneheure = '$hr'
                    AND t.id_tarifs = '$tf'")->row(); return $this->normalize_ticket_prix_row($row);
        }
        //report
        public function passereport1($cid, $cdreport, $tf, $cnp, $hr, $gid)
        {
                $row = $this->db->query(
                    "SELECT * FROM report rp
                    JOIN tamponcode tp ON rp.code_tick_tamp = tp.tamponcod
                    JOIN passager p ON p.code_passager = tp.tamponcod
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    LEFT JOIN tarification tf ON tf.typetarif_id = t.id_tarifs AND tf.ligne_heure_id = lh.id_ligneheure 
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND rp.code_report = '$cdreport'
                    AND ex.code_gaexp = '$gid'
                    AND lh.id_ligneheure = '$hr'
                    AND p.code_ticket = '$cnp'
                    AND h.h_active = 1
                    AND p.actif_pas = 0
                    AND t.id_tarifs = '$tf'")->row(); return $this->normalize_ticket_prix_row($row);
        }
        //passager confirmer
        public function getconfirme($cid, $gid, $p_id = FALSE)
        {
            $det = date('H:i:s', time('H:i:s')-3600);
            $key = mdate("%Y-%m-%d", now());
            $today = $key.' '. $det;
            if ($p_id === FALSE) {
                $rows = $this->db->query(
                    "SELECT * FROM tamponcode ctp
                    JOIN passager p ON p.code_passager = ctp.tamponcod
                    JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                    JOIN gares g ON ul.guser = g.idengare
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN categorie ct ON pr.categori = ct.categorie
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN tarification tf ON tf.ligne_heure_id = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND p.date_emis >= '$today'
                    AND ex.code_gaexp = '$gid'
                    AND p.reimprime = 0
                    AND p.statut_confirme = 'confirm'
                    AND p.actif_pas = 0")->result(); return $this->normalize_ticket_prix_rows($rows);            } else
                $row = $this->db->query(
                    "SELECT * FROM tamponcode ctp
                    JOIN passager p ON p.code_passager = ctp.tamponcod
                    JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                    JOIN gares g ON ul.guser = g.idengare
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN categorie ct ON pr.categori = ct.categorie
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN tarification tf ON tf.ligne_heure_id = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND p.date_emis >= '$today'
                    AND ctp.tamponcod = '$p_id'
                    AND ex.code_gaexp = '$gid'
                    AND p.reimprime = 0
                    AND p.statut_confirme = 'confirm'
                    AND p.actif_pas = 0")->row(); return $this->normalize_ticket_prix_row($row);
        }
        
        //passager reprogramme
        public function getreprogrammead($cid, $p_id = FALSE)
        {
            if ($p_id === FALSE) {
                $rows = $this->db->query(
                    "SELECT * FROM tamponcode ctp
                    JOIN passager p ON p.code_passager = ctp.tamponcod
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN categorie ct ON pr.categori = ct.categorie
                    JOIN siege_categorie sc ON p.num_siege_categorie = sc.siege_num
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN tarification tf ON tf.ligne_heure_id = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND p.num_siege_categorie IS NOT NULL
                    AND p.statut_reprog IS NOT NULL
                    AND h.h_active = 1
                    AND p.actif_pas = 0")->result(); return $this->normalize_ticket_prix_rows($rows);            } else
                $row = $this->db->query(
                    "SELECT * FROM tamponcode ctp
                    JOIN passager p ON p.code_passager = ctp.tamponcod
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN categorie ct ON pr.categori = ct.categorie
                    JOIN siege_categorie sc ON p.num_siege_categorie = sc.siege_num
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN tarification tf ON tf.ligne_heure_id = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND ctp.tamponcod = '$p_id'
                    AND p.num_siege_categorie IS NOT NULL
                    AND p.statut_reprog IS NOT NULL
                    AND h.h_active = 1
                    AND p.actif_pas = 0")->row(); return $this->normalize_ticket_prix_row($row);
        }
     
        public function getreserve($cid, $gid, $p_id = FALSE)
        {
            if ($p_id === FALSE) {
                $rows = $this->db->query(
                    "SELECT * FROM passager p
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN categorie ct ON pr.categori = ct.categorie
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND p.code_ticket = 'R'
                    AND ex.code_gaexp = '$gid'
                    AND h.h_active = 1
                    AND p.actif_pas = 0
                    AND p.num_siege_categorie IS NOT NULL")->result(); return $this->normalize_ticket_prix_rows($rows);            } else
                $row = $this->db->query(
                    "SELECT * FROM passager p
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN categorie ct ON pr.categori = ct.categorie
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND p.code_ticket = 'R'
                    AND ex.code_gaexp = '$gid'
                    AND h.h_active = 1
                    AND p.num_siege_categorie IS NOT NULL
                    AND p.actif_pas = 0
                    AND p.code_passager = '$p_id'")->row(); return $this->normalize_ticket_prix_row($row);
        }

        public function getreservead($cid, $p_id = FALSE)
        {
            if ($p_id === FALSE) {
                $rows = $this->db->query(
                    "SELECT * FROM passager p
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN categorie ct ON pr.categori = ct.categorie
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND p.code_ticket = 'R'
                    AND h.h_active = 1
                    AND p.actif_pas = 0
                    AND p.num_siege_categorie IS NOT NULL")->result(); return $this->normalize_ticket_prix_rows($rows);            } else
                $row = $this->db->query(
                    "SELECT * FROM passager p
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN categorie ct ON pr.categori = ct.categorie
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND p.code_ticket = 'R'
                    AND h.h_active = 1
                    AND p.num_siege_categorie IS NOT NULL
                    AND p.actif_pas = 0
                    AND p.code_passager = '$p_id'")->row(); return $this->normalize_ticket_prix_row($row);
        }
        //voir liste chef guichet
        public function voirliste($cid, $p, $h, $dt, $gid)
        {

                $rows = $this->db->query(
                    "SELECT * FROM passager p
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND pr.date_progr = '$dt'
                    AND pr.depart_code = '$p'
                    AND lh.heure_identif = '$h'
                    AND p.code_ticket != 'R'
                    AND ex.code_gaexp = '$gid'
                    AND p.num_siege_categorie IS NOT NULL
                    AND p.actif_pas = 0
                    ORDER BY p.num_siege_categorie")->result(); return $this->normalize_ticket_prix_rows($rows);        }
        
        public function liste1($cid, $cddepart, $h, $dt, $gid, $tout = FALSE)
        {
            if ($tout === '') {
                $rows = $this->query_etat(
                    "SELECT * FROM passager p
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND pr.date_progr = '$dt'
                    AND pr.depart_code = '$cddepart'
                    AND lh.heure_identif = '$h'
                    AND p.code_ticket != 'R'
                    AND ex.code_gaexp = '$gid'
                    AND p.num_siege_categorie IS NOT NULL
                    AND p.actif_pas = 0
                    ORDER BY p.num_siege_categorie ASC")->result(); return $this->normalize_ticket_prix_rows($rows);            }
            else if($tout === 'larle'){
                $rows = $this->query_etat(
                    "SELECT * FROM passager p
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND pr.date_progr = '$dt'
                    AND pr.depart_code = '$cddepart'
                    AND lh.heure_identif = '$h'
                    AND p.code_ticket != 'R'
                    AND ex.code_gaexp = '$gid'
                    AND p.quart = '$tout'
                    AND p.num_siege_categorie IS NOT NULL
                    AND p.actif_pas = 0
                    ORDER BY p.num_siege_categorie ASC")->result(); return $this->normalize_ticket_prix_rows($rows);            }
            else{
                $rows = $this->query_etat(
                    "SELECT * FROM passager p
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND pr.date_progr = '$dt'
                    AND pr.depart_code = '$cddepart'
                    AND lh.heure_identif = '$h'
                    AND p.code_ticket != 'R'
                    AND ex.code_gaexp = '$gid'
                    AND p.quart != 'Larle'
                    AND p.num_siege_categorie IS NOT NULL
                    AND p.actif_pas = 0
                    ORDER BY p.num_siege_categorie ASC")->result(); return $this->normalize_ticket_prix_rows($rows);            }
        }

        public function liste($cid, $cddepart, $h, $dt, $gid)
        {
            
                $rows = $this->query_etat(
                    "SELECT * FROM passager p
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND pr.date_progr = '$dt'
                    AND pr.depart_code = '$cddepart'
                    AND lh.heure_identif = '$h'
                    AND p.code_ticket != 'R'
                    AND ex.code_gaexp = '$gid'
                    AND p.num_siege_categorie IS NOT NULL
                    AND p.actif_pas = 0
                    ORDER BY p.num_siege_categorie ASC")->result(); return $this->normalize_ticket_prix_rows($rows);            
        }
        public function prognotin($cid, $cddepart, $h, $dt, $p, $gid)
        {
                $row = $this->db->query(
                    "SELECT * FROM tirage_liste tg
                    JOIN programme pr ON tg.cod_programme = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND pr.date_progr = '$dt'
                    AND pr.depart_code = '$cddepart'
                    AND lh.heure_identif = '$h'
                    AND ex.code_gaexp = '$gid'
                    AND tg.cod_programme = '$p'")->row(); return $this->normalize_ticket_prix_row($row);
        }

        public function listeupdate($cid, $gid)
        {
                $today = mdate("%Y-%m-%d", now());
                $rows = $this->query_etat(
                    "SELECT * FROM tirage_liste tg
                    JOIN programme pr ON tg.cod_programme = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND pr.date_progr >= '$today'
                    AND tg.datedepart_bus >= '$today'
                    AND ex.code_gaexp = '$gid'
                    ORDER BY h.heure ASC")->result(); return $this->normalize_ticket_prix_rows($rows);        }

        public function voirlistead($cid, $p, $h, $dt)
        {
            $rows = $this->db->query(
                "SELECT * FROM passager p
                JOIN client cl ON p.id_client_pass = cl.id_client
                JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN heures h ON lh.heure_identif = h.id_heure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                JOIN tarifs t ON pr.typetarif = t.id_tarifs
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND pr.date_progr = '$dt'
                AND pr.depart_code = '$p'
                AND lh.heure_identif = '$h'
                AND p.code_ticket != 'R'
                AND p.num_siege_categorie IS NOT NULL
                AND p.actif_pas = 0
                ORDER BY p.num_siege_categorie")->result(); return $this->normalize_ticket_prix_rows($rows);        }
        
        public function listead1($cid, $cddepart, $h, $dt, $tout = FALSE)
        {
            if ($tout === '') {
                $rows = $this->query_etat(
                    "SELECT * FROM passager p
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND pr.date_progr = '$dt'
                    AND pr.depart_code = '$cddepart'
                    AND lh.heure_identif = '$h'
                    AND p.code_ticket != 'R'
                    AND p.num_siege_categorie IS NOT NULL
                    AND p.actif_pas = 0
                    ORDER BY p.num_siege_categorie ASC")->result(); return $this->normalize_ticket_prix_rows($rows);            }
            else if($tout === 'larle'){
                $rows = $this->query_etat(
                    "SELECT * FROM passager p
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND pr.date_progr = '$dt'
                    AND pr.depart_code = '$cddepart'
                    AND lh.heure_identif = '$h'
                    AND p.code_ticket != 'R'
                    AND p.quart = '$tout'
                    AND p.num_siege_categorie IS NOT NULL
                    AND p.actif_pas = 0
                    ORDER BY p.num_siege_categorie ASC")->result(); return $this->normalize_ticket_prix_rows($rows);            }
            else
            {
                $rows = $this->query_etat(
                    "SELECT * FROM passager p
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND pr.date_progr = '$dt'
                    AND pr.depart_code = '$cddepart'
                    AND lh.heure_identif = '$h'
                    AND p.code_ticket != 'R'
                    AND p.quart != 'Larle'
                    AND p.num_siege_categorie IS NOT NULL
                    AND p.actif_pas = 0
                    ORDER BY p.num_siege_categorie ASC")->result(); return $this->normalize_ticket_prix_rows($rows);            }
        }

        public function listead($cid, $cddepart, $h, $dt)
        {
            
                $rows = $this->query_etat(
                    "SELECT * FROM passager p
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND pr.date_progr = '$dt'
                    AND pr.depart_code = '$cddepart'
                    AND lh.heure_identif = '$h'
                    AND p.code_ticket != 'R'
                    AND p.num_siege_categorie IS NOT NULL
                    AND p.actif_pas = 0
                    ORDER BY p.num_siege_categorie ASC")->result(); return $this->normalize_ticket_prix_rows($rows);            
        }
        public function prognotinad($cid, $cddepart, $h, $dt, $p)
        {
            $row = $this->db->query(
                "SELECT * FROM tirage_liste tg
                JOIN programme pr ON tg.cod_programme = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN heures h ON lh.heure_identif = h.id_heure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND pr.date_progr = '$dt'
                AND pr.depart_code = '$cddepart'
                AND lh.heure_identif = '$h'
                AND tg.cod_programme = '$p'")->row(); return $this->normalize_ticket_prix_row($row);
        }

        public function listeupdatead($cid)
        {
            $today = mdate("%Y-%m-%d", now());
            $rows = $this->query_etat(
                "SELECT * FROM tirage_liste tg
                JOIN programme pr ON tg.cod_programme = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN heures h ON lh.heure_identif = h.id_heure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND pr.date_progr >= '$today'
                AND tg.datedepart_bus >= '$today'
                ORDER BY h.heure ASC")->result(); return $this->normalize_ticket_prix_rows($rows);        }

        public function listedate($cid, $d, $f, $gid)
        {
            $today = mdate("%Y-%m-%d", now());
            $rows = $this->query_etat(
                "SELECT * FROM tirage_liste tg
                JOIN programme pr ON tg.cod_programme = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN heures h ON lh.heure_identif = h.id_heure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND tg.datedepart_bus BETWEEN'$d' AND '$f'
                AND ex.code_gaexp = '$gid'
                ORDER BY h.heure ASC")->result(); return $this->normalize_ticket_prix_rows($rows);        }
        public function listepasse($cid, $ligne, $h, $dt, $gid)
        {
                $rows = $this->query_etat(
                    "SELECT * FROM passager p
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND pr.date_progr = '$dt'
                    AND lh.ligne_id = '$ligne'
                    AND lh.heure_identif = '$h'
                    AND p.code_ticket != 'R'
                    AND ex.code_gaexp = '$gid'
                    AND p.num_siege_categorie IS NOT NULL
                    AND p.actif_pas = 0
                    ORDER BY p.num_siege_categorie")->result(); return $this->normalize_ticket_prix_rows($rows);        }

        public function listedatead($cid, $d, $f)
        {
            $today = mdate("%Y-%m-%d", now());
            $rows = $this->query_etat(
                "SELECT * FROM tirage_liste tg
                JOIN programme pr ON tg.cod_programme = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN heures h ON lh.heure_identif = h.id_heure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND tg.datedepart_bus BETWEEN'$d' AND '$f'
                ORDER BY h.heure ASC")->result(); return $this->normalize_ticket_prix_rows($rows);        }
        public function listepassead($cid, $ligne, $h, $dt)
        {
            $rows = $this->query_etat(
                "SELECT * FROM passager p
                JOIN client cl ON p.id_client_pass = cl.id_client
                JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN heures h ON lh.heure_identif = h.id_heure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                JOIN tarifs t ON pr.typetarif = t.id_tarifs
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND pr.date_progr = '$dt'
                AND lh.ligne_id = '$ligne'
                AND lh.heure_identif = '$h'
                AND p.code_ticket != 'R'
                AND p.num_siege_categorie IS NOT NULL
                AND p.actif_pas = 0
                ORDER BY p.num_siege_categorie")->result(); return $this->normalize_ticket_prix_rows($rows);        }

        //nb passagers aller et montant
        public function compte($cd, $idcox, $g)
        {
            // Pas de filtre session (is_conect / activeattrib) : lisible après arrêt / déconnexion.
            $today = mdate("%Y-%m-%d", now('UTC'));

            $today1 = date("Y-m-d", strtotime("-1 day"));

            $row = $this->db->query("SELECT COUNT(code_passager) AS cd, SUM(prixvente) AS total FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cd'
                AND p.datep_create <= '$today'
                AND ar.roleattribut = '$idcox'
                AND ul.guser = '$g'
                AND p.statutvente = 0
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND cu.date_conect <= '$today'
                GROUP BY p.idcptuser")->row(); return $this->normalize_ticket_prix_row($row);
        }

        public function compteur($cd, $idcox, $g)
        {
            // $cd / $g volontairement non utilisés : cumul agent toutes gares.
            $today = mdate("%Y-%m-%d", now('UTC'));
            
            // Même périmètre monétaire que l'arrêt : ventes ouvertes + origines reportées
            // (actif_pas=1 / repor). Clones report (statutvente=2) exclus.
            $row = $this->db->query("SELECT SUM(prixvente) AS total FROM passager p
                WHERE p.idcptuser = '$idcox'
                AND p.statut_code = 'vendu'
                AND p.statutvente = 0
                AND IFNULL(p.is_valdtick, 0) = 0
                AND p.datep_create <= '$today'
                AND p.prixvente IS NOT NULL
                AND p.prixvente > 0
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND (
                    IFNULL(p.actif_pas, 0) = 0
                    OR (
                        IFNULL(p.actif_pas, 0) = 1
                        AND IFNULL(p.statut_reprog, '') = 'repor'
                    )
                )")->row(); return $this->normalize_ticket_prix_row($row);
        }
        public function comptegroup($cd, $idcox, $g)
        {
            // Pas de filtre session (is_conect / activeattrib) : lisible après arrêt / déconnexion.
            $today = mdate("%Y-%m-%d", now('UTC'));
            $today1 = date("Y-m-d", strtotime("-1 day"));

            $rows = $this->db->query("SELECT COUNT(code_passager) AS cd, SUM(prixvente) AS total, c.nom_compagnie, dest.id_compaga, p.departclient_idgare FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cd'
                AND p.datep_create <='$today'
                AND ar.roleattribut = '$idcox'
                AND ul.guser = '$g'
                AND p.statutvente = 0
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND cu.date_conect <= '$today'
                GROUP BY p.idcptuser, dest.id_compaga, c.nom_compagnie, p.departclient_idgare")->result(); return $this->normalize_ticket_prix_rows($rows);        }

        public function compteurcd($cd, $idcox, $g)
        {
            $today = mdate("%Y-%m-%d", now('UTC'));

            // Aligné sur compteur / arrêt : origines reportées (actif_pas=1 + repor) incluses.
            $row = $this->db->query("SELECT SUM(prixvente) AS total FROM passager p
                WHERE p.idcptuser = '$idcox'
                AND p.statut_code = 'vendu'
                AND p.statutvente = 0
                AND IFNULL(p.is_valdtick, 0) = 0
                AND p.datep_create < '$today'
                AND p.prixvente IS NOT NULL
                AND p.prixvente > 0
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND (
                    IFNULL(p.actif_pas, 0) = 0
                    OR (
                        IFNULL(p.actif_pas, 0) = 1
                        AND IFNULL(p.statut_reprog, '') = 'repor'
                    )
                )")->row(); return $this->normalize_ticket_prix_row($row);
        }
		public function comptes($cd, $idcox, $g, $sg)
        {
            // Pas de filtre session (is_conect / activeattrib) : lisible après arrêt / déconnexion.
            $today = mdate("%Y-%m-%d", now('UTC'));
            $today1 = date("Y-m-d", strtotime("-1 day"));
            $row = $this->db->query("SELECT COUNT(code_passager) AS cd, SUM(prixvente) AS total FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cd'
                AND p.datep_create <='$today'
                AND ar.roleattribut = '$idcox'
                AND ul.guser = '$g'
				AND p.departclient_idgare= '$sg'
                AND p.statutvente = 0
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND cu.date_conect <= '$today'
                GROUP BY p.idcptuser")->row(); return $this->normalize_ticket_prix_row($row);
        }

        public function comptegroups($cd, $idcox, $g, $sg)
        {
            // Pas de filtre session (is_conect / activeattrib) : lisible après arrêt / déconnexion.
            $today = mdate("%Y-%m-%d", now('UTC'));
            $today1 = date("Y-m-d", strtotime("-1 day"));
            $rows = $this->db->query("SELECT COUNT(code_passager) AS cd, SUM(prixvente) AS total, c.nom_compagnie, dest.id_compaga, p.departclient_idgare FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cd'
                AND p.datep_create <='$today'
                AND ar.roleattribut = '$idcox'
                AND ul.guser = '$g'
				AND p.departclient_idgare= '$sg'
                AND p.statutvente = 0
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND cu.date_conect <= '$today'
                GROUP BY p.idcptuser, dest.id_compaga, c.nom_compagnie, p.departclient_idgare")->result(); return $this->normalize_ticket_prix_rows($rows);        }
        public function comptegroupsbis($cd, $idcox, $g, $sg, $cpg)
        {
            // Pas de filtre session (is_conect / activeattrib) : lisible après arrêt / déconnexion.
            $today = mdate("%Y-%m-%d", now('UTC'));
            $today1 = date("Y-m-d", strtotime("-1 day"));
            $exRat = $this->sql_exclure_rattrapage_arret();
            
                $rows = $this->db->query("SELECT COUNT(code_passager) AS cd, SUM(prixvente) AS total, c.nom_compagnie, dest.id_compaga, p.departclient_idgare FROM passager p
                    JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                    JOIN gares g ON ul.guser = g.idengare
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cd'
                    AND p.datep_create <='$today'
                    AND ar.roleattribut = '$idcox'
                    AND dest.id_compaga = '$cpg'
                    AND ul.guser = '$g'
                    AND (
                        p.idsousgare_vente = '$sg'
                        OR p.idsousgare_vente IS NULL
                    )
                            AND p.statutvente = 0
                    {$exRat}
                    AND p.prixvente IS NOT NULL
                    AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                    AND p.statut_code = 'vendu'
                    AND cu.date_conect <= '$today'
                    GROUP BY p.idcptuser, dest.id_compaga, c.nom_compagnie, p.departclient_idgare")->result(); return $this->normalize_ticket_prix_rows($rows);            
        }
        public function comptebis($cd, $idcox, $g, $cpg)
        {
            // Pas de filtre session (is_conect / activeattrib) : lisible après arrêt / déconnexion.
            $today = mdate("%Y-%m-%d", now('UTC'));

            $today1 = date("Y-m-d", strtotime("-1 day"));

                $row = $this->db->query("SELECT COUNT(code_passager) AS cd, SUM(prixvente) AS total FROM passager p
                    JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                    JOIN gares g ON ul.guser = g.idengare
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cd'
                    AND p.datep_create <= '$today'
                    AND ar.roleattribut = '$idcox'
                    AND dest.id_compaga !='$cpg'
                    AND ul.guser = '$g'
                            AND p.statutvente = 0
                    AND p.prixvente IS NOT NULL
                    AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                    AND p.statut_code = 'vendu'
                    AND cu.date_conect <= '$today'
                    GROUP BY p.idcptuser")->row(); return $this->normalize_ticket_prix_row($row);    
        }
        public function comptegroupbis($cd, $idcox, $g, $cpg)
        {
            // Pas de filtre session (is_conect / activeattrib) : lisible après arrêt / déconnexion.
            $today = mdate("%Y-%m-%d", now('UTC'));
            $today1 = date("Y-m-d", strtotime("-1 day"));
            $exRat = $this->sql_exclure_rattrapage_arret();
            
                $rows = $this->db->query("SELECT COUNT(code_passager) AS cd, SUM(prixvente) AS total, c.nom_compagnie, dest.id_compaga, p.departclient_idgare FROM passager p
                    JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                    JOIN gares g ON ul.guser = g.idengare
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cd'
                    AND p.datep_create <='$today'
                    AND ar.roleattribut = '$idcox'
                    AND dest.id_compaga !='$cpg'
                    AND ul.guser = '$g'
                            AND p.statutvente = 0
                    {$exRat}
                    AND p.prixvente IS NOT NULL
                    AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                    AND p.statut_code = 'vendu'
                    AND cu.date_conect <= '$today'
                    GROUP BY p.idcptuser, dest.id_compaga, c.nom_compagnie, p.departclient_idgare")->result(); return $this->normalize_ticket_prix_rows($rows);        }

        public function comptegroupetranstr($cd, $idcox, $g, $sg, $cpg)
        {
            // Pas de filtre session (is_conect / activeattrib) : lisible après arrêt / déconnexion.
            $today = mdate("%Y-%m-%d", now('UTC'));
            $exRat = $this->sql_exclure_rattrapage_arret();
            
                $rows = $this->db->query("SELECT COUNT(code_passager) AS cd, SUM(prixvente) AS total, SUM(prixretour) AS totalr, c.nom_compagnie, dest.id_compaga, p.departclient_idgare FROM passager p
                    LEFT JOIN non_passager np ON p.code_passager = np.code_non_pass
                    JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                    JOIN gares g ON ul.guser = g.idengare
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cd'
                    AND p.datep_create <='$today'
                    AND ar.roleattribut = '$idcox'
                    AND dest.id_compaga = '$cpg'
                    AND ul.guser = '$g'
                            AND p.statutvente = 0
                    {$exRat}
                    AND p.prixvente IS NOT NULL
                    AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                    AND p.statut_code = 'vendu'
                    AND cu.date_conect <= '$today'
                    AND (
                        (
                            p.idsousgare_vente = '$sg'
                            AND p.departclient_idgare NOT IN (
                                SELECT s.idsousgare FROM sousgare s
                                JOIN gare_exp ge ON s.gareprinceid = ge.code_gaexp
                                WHERE ge.garesid = COALESCE(
                                    (SELECT garesid FROM gare_exp WHERE code_gaexp = '$g' LIMIT 1),
                                    '$g'
                                )
                            )
                        )
                        OR (
                            p.idsousgare_vente IS NULL
                            AND p.departclient_idgare NOT IN (
                                SELECT s.idsousgare FROM sousgare s
                                JOIN gare_exp ge ON s.gareprinceid = ge.code_gaexp
                                WHERE ge.garesid = COALESCE(
                                    (SELECT garesid FROM gare_exp WHERE code_gaexp = '$g' LIMIT 1),
                                    '$g'
                                )
                            )
                        )
                    )
                    GROUP BY p.idcptuser, dest.id_compaga, c.nom_compagnie, p.departclient_idgare")->result(); return $this->normalize_ticket_prix_rows($rows);
        }
        
        public function comptegroupeptranstr($cd, $idcox, $g, $sg, $cpg)
        {
            // Pas de filtre session (is_conect / activeattrib) : lisible après arrêt / déconnexion.
            $today = mdate("%Y-%m-%d", now('UTC'));
            $exRat = $this->sql_exclure_rattrapage_arret();
            
                $rows = $this->db->query("SELECT COUNT(code_passager) AS cd, SUM(prixvente) AS total, SUM(prixretour) AS totalr, c.nom_compagnie, dest.id_compaga, p.departclient_idgare FROM passager p
                    LEFT JOIN non_passager np ON p.code_passager = np.code_non_pass
                    JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                    JOIN gares g ON ul.guser = g.idengare
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cd'
                    AND p.datep_create <='$today'
                    AND ar.roleattribut = '$idcox'
                    AND dest.id_compaga = '$cpg'
                    AND ul.guser = '$g'
                            AND p.statutvente = 0
                    {$exRat}
                    AND p.prixvente IS NOT NULL
                    AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                    AND p.statut_code = 'vendu'
                    AND cu.date_conect <= '$today'
                    AND (
                        p.idsousgare_vente = '$sg'
                        OR (
                            p.idsousgare_vente IS NULL
                            AND (
                                p.departclient_idgare IN (
                                    SELECT s.idsousgare FROM sousgare s
                                JOIN gare_exp ge ON s.gareprinceid = ge.code_gaexp
                                WHERE ge.garesid = COALESCE(
                                    (SELECT garesid FROM gare_exp WHERE code_gaexp = '$g' LIMIT 1),
                                    '$g'
                                )
                                )
                                OR p.departclient_idgare = '$sg'
                            )
                        )
                    )
                    GROUP BY p.idcptuser, dest.id_compaga, c.nom_compagnie, p.departclient_idgare")->result(); return $this->normalize_ticket_prix_rows($rows);
        }
        public function comptegroupbisinter($cd, $idcox, $g, $cpg)
        {
            // Pas de filtre session (is_conect / activeattrib) : lisible après arrêt / déconnexion.
            $today = mdate("%Y-%m-%d", now('UTC'));
            $exRat = $this->sql_exclure_rattrapage_arret();
            
                $rows = $this->db->query("SELECT COUNT(code_passager) AS cd, SUM(prixvente) AS total, SUM(prixretour) AS totalr, c.nom_compagnie, dest.id_compaga, p.departclient_idgare FROM passager p
                    LEFT JOIN non_passager np ON p.code_passager = np.code_non_pass
                    JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                    JOIN gares g ON ul.guser = g.idengare
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cd'
                    AND p.datep_create <='$today'
                    AND ar.roleattribut = '$idcox'
                    AND dest.id_compaga !='$cpg'
                    AND ul.guser = '$g'
                            AND p.statutvente = 0
                    {$exRat}
                    AND p.prixvente IS NOT NULL
                    AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                    AND p.statut_code = 'vendu'
                    AND cu.date_conect <= '$today'
                    GROUP BY p.idcptuser, dest.id_compaga, c.nom_compagnie, p.departclient_idgare")->result(); return $this->normalize_ticket_prix_rows($rows);        }
        public function comptegroupb($cd, $idcox, $g, $cpg)
        {
            // Pas de filtre session (is_conect / activeattrib) : lisible après arrêt / déconnexion.
            $today = mdate("%Y-%m-%d", now('UTC'));
            $today1 = date("Y-m-d", strtotime("-1 day"));
            $exRat = $this->sql_exclure_rattrapage_arret();
            
                $rows = $this->db->query("SELECT COUNT(code_passager) AS cd, SUM(prixvente) AS total, c.nom_compagnie, dest.id_compaga, p.departclient_idgare FROM passager p
                    JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                    JOIN gares g ON ul.guser = g.idengare
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cd'
                    AND p.datep_create <='$today'
                    AND ar.roleattribut = '$idcox'
                    AND dest.id_compaga = '$cpg'
                    AND ul.guser = '$g'
                            AND p.statutvente = 0
                    {$exRat}
                    AND p.prixvente IS NOT NULL
                    AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                    AND p.statut_code = 'vendu'
                    AND cu.date_conect <= '$today'
                    GROUP BY p.idcptuser, dest.id_compaga, c.nom_compagnie, p.departclient_idgare")->result(); return $this->normalize_ticket_prix_rows($rows);        }

        /**
         * Tickets ouverts marqués rattrapage — affichés à part à l'arrêt (montant inclus dans compte()).
         */
        public function comptegroup_rattrapage($cd, $idcox, $g)
        {
            // Pas de filtre session (is_conect / activeattrib) : lisible après arrêt / déconnexion.
            $today = mdate('%Y-%m-%d', now('UTC'));
            $onlyRat = $this->sql_seulement_rattrapage_arret();

            $rows = $this->db->query("SELECT COUNT(code_passager) AS cd, SUM(prixvente) AS total, c.nom_compagnie, dest.id_compaga, p.departclient_idgare
                FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cd'
                AND p.datep_create <= '$today'
                AND ar.roleattribut = '$idcox'
                AND ul.guser = '$g'
                AND p.statutvente = 0
                {$onlyRat}
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND cu.date_conect <= '$today'
                GROUP BY p.idcptuser, dest.id_compaga, c.nom_compagnie, p.departclient_idgare")->result();
            return $this->normalize_ticket_prix_rows($rows);
        }

        public function comptesbis($cd, $idcox, $g, $sg, $cpg)
        {
            // Pas de filtre session (is_conect / activeattrib) : lisible après arrêt / déconnexion.
            $today = mdate("%Y-%m-%d", now('UTC'));
            $today1 = date("Y-m-d", strtotime("-1 day"));
            
                $row = $this->db->query("SELECT COUNT(code_passager) AS cd, SUM(prixvente) AS total FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cd'
                AND p.datep_create <='$today'
                AND ar.roleattribut = '$idcox'
                AND ul.guser = '$g'
                AND dest.id_compaga ='$cpg'
                AND p.departclient_idgare= '$sg'
                AND p.statutvente = 0
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND cu.date_conect <= '$today'
                GROUP BY p.idcptuser")->row(); return $this->normalize_ticket_prix_row($row);
        }

        public function coptb($cd, $idcox, $g, $cpg)
        {
            $today = mdate("%Y-%m-%d", now('UTC'));
            
                $row = $this->db->query("SELECT COUNT(code_passager) AS cd, SUM(prixvente) AS total, ex.id_compagd FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cd'
                AND p.datep_create <= '$today'
                AND ar.roleattribut = '$idcox'
                AND ul.guser = '$g'
                AND dest.id_compaga = '$cpg'
                AND cu.is_conect = 1
                AND ar.activeattrib = 1
                AND cu.date_conect <= '$today'
                AND p.actif_pas = 0
                GROUP BY p.idcptuser")->row(); return $this->normalize_ticket_prix_row($row);
        }
        /**
         * Passagers vendus par ligne (fenêtre récente) — dashboard admin sous-gare.
         * Filtre datep_create pour exploiter l’index (évite le scan full-table ~7s).
         *
         * @param string $cd ekey entreprise
         * @param int $days fenêtre en jours (défaut 30)
         * @return array
         */
        public function totalpassager($cd, $days = 30)
        {
            $this->load->helper('app_cache');
            $days = (int) $days;
            if ($days < 1) {
                $days = 30;
            }
            if ($days > 366) {
                $days = 366;
            }
            $cache_key = 'totalpassager_escale_v2_' . $cd . '_d' . $days;

            return app_cache_remember($cache_key, 600, function () use ($cd, $days) {
                $cdEsc = $this->db->escape($cd);
                $nomLine = $this->rapport_nom_ligne_sql();
                // Sous-requête filtrée sur date : utilise idx_passager_datep_create.
                // Colonnes escale incluses pour agréger BOBO-BOROMO ≠ BOBO-OUAGA.
                $rows = $this->db->query(
                    "SELECT COUNT(p.code_passager) AS cod, {$nomLine['select']}
                    FROM (
                        SELECT code_passager, code_pro, nom_dest_vente, lignetineraire_vendu, id_escale_vente
                        FROM passager
                        WHERE datep_create >= DATE_SUB(CURDATE(), INTERVAL {$days} DAY)
                          AND statut_code = 'vendu'
                          AND actif_pas = 0
                          AND prixvente IS NOT NULL
                          AND COALESCE(statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                    ) p
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = {$cdEsc}
                    GROUP BY {$nomLine['group']}
                    ORDER BY cod DESC, nom_ligne ASC"
                )->result();

                return is_array($rows) ? $rows : array();
            });
        }
        //pass repro
        public function comptrep($cd, $idcox, $g)
        {
            // Pas de filtre session (is_conect / activeattrib) : lisible après arrêt / déconnexion.
            $today = mdate("%Y-%m-%d", now('UTC'));
            $today1 = date("Y-m-d", strtotime("-1 day"));
            $row = $this->db->query("SELECT COUNT(code_passager) AS cd FROM passager p
                JOIN tamponcode tp ON p.code_passager = tp.tamponcod 
                JOIN report rp ON rp.code_tick_tamp = tp.tamponcod
                JOIN attributions_role ar ON rp.idcpuserconect = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cd'
                AND rp.date <= '$today'
                AND ar.roleattribut = '$idcox'
                AND ul.guser = '$g'
                AND rp.statutreport = 0
                AND p.statut_reprog ='repor'
                AND cu.date_conect <= '$today'
                AND p.actif_pas = 0
                AND rp.actifrep = 0
                GROUP BY rp.statutreport")->row(); return $this->normalize_ticket_prix_row($row);
        }
        //pass confirm
        public function comptconf($cd, $idcox, $g)
        {
            // Pas de filtre session (is_conect / activeattrib) : lisible après arrêt / déconnexion.
            $today1 = date("Y-m-d", strtotime("-1 day"));
            $today = mdate("%Y-%m-%d", now('UTC'));
            
            $row = $this->db->query("SELECT COUNT(code_passager) AS cd FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cd'
                AND p.datep_create <= '$today'
                AND ar.roleattribut = '$idcox'
                AND ul.guser = '$g'
                AND p.statutvente = 0
                AND p.statut_confirme IN ('confirm','catconfirm','confirmcarte')
                AND (p.prixvente IS NULL OR p.prixvente = 0)
                AND cu.date_conect <= '$today'
                AND p.actif_pas = 0
                GROUP BY p.idcptuser")->row(); return $this->normalize_ticket_prix_row($row);
        }

        //rapport journalier — même périmètre monétaire que l'envoi chef (idcptuser + gare).
        public function rapportaller($cd, $idcox, $comp, $g, $sg = null)
        {
            $today = mdate("%Y-%m-%d", now('UTC'));
            $exRat = $this->sql_exclure_rattrapage_arret();
            // $sg ignoré : total rapport = total envoyé chef (toutes sous-gares de la gare).
            // Pas de filtre activeattrib : le rapport doit sortir après arrêt / déconnexion.

            $nomLine = $this->rapport_nom_ligne_sql();
            $nomLineSelect = $nomLine['select'];
            $nomLineGroup = $nomLine['group'];

            $rows = $this->db->query(
                "SELECT COUNT(code_passager) AS cd, SUM(prixvente) AS total,
                {$nomLineSelect},
                p.prixvente, dest.id_compaga, ar.roleattribut FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = ?
                AND p.datep_create = ?
                AND ar.roleattribut = ?
                AND ul.guser = ?
                AND p.statutvente = 1
                {$exRat}
                AND p.is_valdtick = 0
                AND dest.id_compaga = ?
                AND p.prixvente IS NOT NULL
                AND p.prixvente > 0
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                GROUP BY {$nomLineGroup}, p.prixvente, dest.id_compaga, ar.roleattribut",
                array($cd, $today, (int) $idcox, $g, (int) $comp)
            )->result();
            return $this->normalize_ticket_prix_rows($rows);
        }

        /**
         * Tickets du vendeur déjà reportés (statut_reprog=repor) mais toujours
         * dans son encaissement (report gratuit — ne pas les retirer du total).
         *
         * @param int|null $comp compagnie (null = toutes compagnies de la gare)
         * @param int|null $statutvente 0 avant arrêt, 1 après, null = 0 ou 1
         * @return object{cd:int,total:float}
         */
        public function totaux_repor_inclus_vendeur($cd, $idcox, $comp, $g, $statutvente = null)
        {
            $today = mdate('%Y-%m-%d', now('UTC'));
            $exRat = $this->sql_exclure_rattrapage_arret();
            $svSql = '';
            $params = array($cd, $today, (int) $idcox, $g);
            if ($statutvente === null || $statutvente === '') {
                $svSql = ' AND p.statutvente IN (0, 1) ';
            } else {
                $svSql = ' AND p.statutvente = ? ';
                $params[] = (int) $statutvente;
            }
            $compSql = '';
            if ($comp !== null && $comp !== '') {
                $compSql = ' AND dest.id_compaga = ? ';
                $params[] = (int) $comp;
            }

            $row = $this->db->query(
                "SELECT COUNT(p.code_passager) AS cd, COALESCE(SUM(p.prixvente), 0) AS total
                FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = ?
                AND p.datep_create = ?
                AND ar.roleattribut = ?
                AND ul.guser = ?
                {$svSql}
                {$exRat}
                AND p.statut_reprog = 'repor'
                {$compSql}
                AND p.prixvente IS NOT NULL
                AND p.prixvente > 0
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND (
                    IFNULL(p.actif_pas, 0) = 0
                    OR (
                        IFNULL(p.actif_pas, 0) = 1
                        AND IFNULL(p.statut_reprog, '') = 'repor'
                    )
                )",
                $params
            )->row();

            if (!$row) {
                return (object) array('cd' => 0, 'total' => 0);
            }
            $row->cd = (int) $row->cd;
            $row->total = (float) $row->total;
            return $row;
        }

        /**
         * Rapport EPSON — section « Antérieur oublié » :
         * tickets jours précédents encore non validés chef, et/ou flag rattrapage.
         * Même périmètre identifiant que l'envoi chef (complément du jour).
         */
        public function rapportaller_rattrapage($cd, $idcox, $comp, $g, $sg = null)
        {
            $today = mdate('%Y-%m-%d', now('UTC'));
            $hasFlag = $this->db->field_exists('flag_rattrapage_arret', 'passager');
            $anterieurSql = $hasFlag
                ? " AND (p.datep_create < ? OR IFNULL(p.flag_rattrapage_arret, 0) = 1) "
                : " AND p.datep_create < ? ";

            $nomLine = $this->rapport_nom_ligne_sql();
            $nomLineSelect = $nomLine['select'];
            $nomLineGroup = $nomLine['group'];

            $rows = $this->db->query(
                "SELECT COUNT(code_passager) AS cd, SUM(prixvente) AS total,
                {$nomLineSelect},
                p.prixvente, dest.id_compaga, ar.roleattribut FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = ?
                AND p.datep_create <= ?
                AND ar.roleattribut = ?
                AND ul.guser = ?
                AND p.statutvente = 1
                {$anterieurSql}
                AND p.is_valdtick = 0
                AND dest.id_compaga = ?
                AND p.prixvente IS NOT NULL
                AND p.prixvente > 0
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                GROUP BY {$nomLineGroup}, p.prixvente, dest.id_compaga, ar.roleattribut",
                array($cd, $today, (int) $idcox, $g, $today, (int) $comp)
            )->result();
            return $this->normalize_ticket_prix_rows($rows);
        }

        public function rapportrep($cd, $idcox, $comp, $g)
        {
            $today = mdate("%Y-%m-%d", now('UTC'));

            $nomLine = $this->rapport_nom_ligne_sql();
            $nomLineSelect = $nomLine['select'];
            $nomLineGroup = $nomLine['group'];

            // Ops report du jour (non facturables) — la vente d'origine reste dans la recette.
            // statutreport 0 ou 1 : lisible avant/après clôture d'arrêt.
            $rows = $this->db->query(
                "SELECT COUNT(DISTINCT p.code_passager) AS cdrep,
                {$nomLineSelect},
                ar.roleattribut FROM passager p
                JOIN tamponcode tp ON p.code_passager = tp.tamponcod
                JOIN report rp ON rp.code_tick_tamp = tp.tamponcod
                JOIN attributions_role ar ON rp.idcpuserconect = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = ?
                AND rp.date = ?
                AND ar.roleattribut = ?
                AND ul.guser = ?
                AND rp.statutreport IN (0, 1)
                AND IFNULL(rp.actifrep, 0) = 0
                AND p.statut_reprog = 'repor'
                AND dest.id_compaga = ?
                GROUP BY ar.roleattribut, {$nomLineGroup}",
                array($cd, $today, (int) $idcox, $g, (int) $comp)
            )->result();
            return $this->normalize_ticket_prix_rows($rows);
        }
        //pass confirm
        public function rapportconf($cd, $idcox, $comp, $g)
        {
            $today = mdate("%Y-%m-%d", now('UTC'));

            $nomLine = $this->rapport_nom_ligne_sql();
            $nomLineSelect = $nomLine['select'];
            $nomLineGroup = $nomLine['group'];

            // Confirmations du jour (non facturables, prixvente 0).
            // statutvente 0 ou 1 : lisible avant/après clôture d'arrêt.
            $rows = $this->db->query(
                "SELECT COUNT(code_passager) AS cdconf,
                {$nomLineSelect},
                ar.roleattribut FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = ?
                AND p.datep_create = ?
                AND ar.roleattribut = ?
                AND ul.guser = ?
                AND p.statutvente IN (0, 1)
                AND p.statut_confirme IN ('confirm','catconfirm','confirmcarte')
                AND p.is_valdtick = 0
                AND (p.prixvente IS NULL OR p.prixvente = 0)
                AND IFNULL(p.actif_pas, 0) = 0
                AND dest.id_compaga = ?
                GROUP BY ar.roleattribut, {$nomLineGroup}",
                array($cd, $today, (int) $idcox, $g, (int) $comp)
            )->result();
            return $this->normalize_ticket_prix_rows($rows);
        }
        
        //etat des ventes
        public function vente($cid, $datedb, $datef, $gid)
        {
                $rows = $this->db->query(
                    "SELECT * FROM tamponcode ctp
                    JOIN passager p ON p.code_passager = ctp.tamponcod
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND p.datep_create BETWEEN '$datedb' AND '$datef'
                    AND p.statut_code = 'vendu'
                    AND ex.code_gaexp = '$gid'")->result(); return $this->normalize_ticket_prix_rows($rows);        }

        /*public function triconf($cid, $datedb, $datef, $gid)
        {
                $rows = $this->db->query(
                    "SELECT * FROM tamponcode ctp
                    JOIN passager p ON p.code_passager = ctp.tamponcod
                    JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                    JOIN gares g ON ul.guser = g.idengare
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND p.datep_create BETWEEN '$datedb' AND '$datef'
                    AND p.statut_confirme = 'confirm'
                    AND ex.code_gaexp = '$gid'
                    AND h.h_active = 1
                    AND p.actif_pas = 0
                    AND ul.guser = '$gid'                
                    AND ctp.actif_tamp = 0")->result(); return $this->normalize_ticket_prix_rows($rows);        }*/

        //etat general
        public function etatgeneral($cid, $datedb, $datef)
        {
                $rows = $this->query_etat(
                    "SELECT * FROM tamponcode ctp
                    JOIN passager p ON p.code_passager = ctp.tamponcod
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND p.datep_create BETWEEN '$datedb' AND '$datef'
                    AND ex.code_gaexp = '$gid'")->result(); return $this->normalize_ticket_prix_rows($rows);        }

        //etat confirmation
        /*public function triconfarch($cid, $datedb, $datef, $gid, $sg)
        {
                $rows = $this->query_etat(
                    "SELECT * FROM tamponcode ctp
                    JOIN passager p ON p.code_passager = ctp.tamponcod
                    JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND p.datep_create BETWEEN '$datedb' AND '$datef'
                    AND p.statut_confirme = 'confirm'
                    AND ex.code_gaexp = '$gid'
                    AND h.h_active = 1
                    AND p.actif_pas = 0
                    AND p.departclient_idgare = '$sg'
                    AND ctp.actif_tamp = 0")->result(); return $this->normalize_ticket_prix_rows($rows);        }*/

        /**
         * Confirmations : annoter direct/transit + ramener toutes les jambes d’un voyage confirmé
         * (même tamponcodtr) pour réimpression Epson de chaque ticket.
         *
         * @param object[] $rows
         * @return object[]
         */
        protected function _conf_annotate_and_expand_transit($cid, array $rows, $sg = null)
        {
            if (empty($rows)) {
                return $rows;
            }
            $trCodes = array();
            foreach ($rows as $r) {
                $tr = isset($r->tamponcodtr) ? trim((string) $r->tamponcodtr) : '';
                if ($tr !== '') {
                    $trCodes[$tr] = true;
                }
            }
            if (empty($trCodes)) {
                foreach ($rows as $r) {
                    $r->nbr_jambes = 1;
                    $r->est_transit = 0;
                    $r->num_jambe = 1;
                }
                return $rows;
            }
            $inTr = array();
            foreach (array_keys($trCodes) as $tr) {
                $inTr[] = $this->db->escape($tr);
            }
            $counts = $this->db->query(
                "SELECT ctp.tamponcodtr, COUNT(DISTINCT p.code_passager) AS nbr
                 FROM tamponcode ctp
                 JOIN passager p ON p.code_passager = ctp.tamponcod
                 JOIN programme pr ON p.code_pro = pr.code_progr
                 JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                 JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                 JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                 JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                 JOIN entreprise e ON c.id_entrep = e.id_entreprise
                 WHERE e.ekey = ?
                 AND ctp.tamponcodtr IN (" . implode(',', $inTr) . ")
                 AND p.statut_confirme = 'confirm'
                 AND p.actif_pas = 0
                 AND ctp.actif_tamp = 0
                 GROUP BY ctp.tamponcodtr",
                array($cid)
            )->result();
            $nbrByTr = array();
            $transitTr = array();
            foreach ($counts as $c) {
                $nbrByTr[(string) $c->tamponcodtr] = (int) $c->nbr;
                if ((int) $c->nbr >= 2) {
                    $transitTr[] = $this->db->escape((string) $c->tamponcodtr);
                }
            }
            foreach ($rows as $r) {
                $tr = isset($r->tamponcodtr) ? trim((string) $r->tamponcodtr) : '';
                if ($tr !== '' && isset($nbrByTr[$tr])) {
                    $r->nbr_jambes = $nbrByTr[$tr];
                    $r->est_transit = ($nbrByTr[$tr] >= 2) ? 1 : 0;
                } else {
                    $r->nbr_jambes = 1;
                    $r->est_transit = 0;
                }
            }
            if (!empty($transitTr)) {
                $seen = array();
                foreach ($rows as $r) {
                    if (!empty($r->code_passager)) {
                        $seen[(string) $r->code_passager] = true;
                    }
                }
                $sgSql = $this->_sql_scope_facturation_sousgare('p', $sg);
                $extra = $this->db->query(
                    "SELECT * FROM tamponcode ctp
                    JOIN passager p ON p.code_passager = ctp.tamponcod
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = ?
                    AND ctp.tamponcodtr IN (" . implode(',', $transitTr) . ")
                    AND p.statut_confirme = 'confirm'
                    AND h.h_active = 1
                    AND p.actif_pas = 0
                    AND ctp.actif_tamp = 0
                    {$sgSql}",
                    array($cid)
                )->result();
                $extra = $this->normalize_ticket_prix_rows($extra);
                foreach ($extra as $r) {
                    $cp = isset($r->code_passager) ? (string) $r->code_passager : '';
                    if ($cp === '' || isset($seen[$cp])) {
                        continue;
                    }
                    $tr = isset($r->tamponcodtr) ? trim((string) $r->tamponcodtr) : '';
                    if ($tr !== '' && isset($nbrByTr[$tr])) {
                        $r->nbr_jambes = $nbrByTr[$tr];
                        $r->est_transit = ($nbrByTr[$tr] >= 2) ? 1 : 0;
                    }
                    $rows[] = $r;
                    $seen[$cp] = true;
                }
            }
            return $this->_tri_annotate_nbr_jambes($rows);
        }

        public function triconfarch($cid, $datedb, $datef, $gid, $sg = FALSE)
        {
                // Sous-gare de facturation (idsousgare_vente) ; sans $sg : gare agent (legacy).
                $cidEsc = $this->db->escape($cid);
                $dbEsc = $this->db->escape($datedb);
                $dfEsc = $this->db->escape($datef);
                $gidEsc = $this->db->escape($gid);
                $sgSql = $this->_sql_scope_facturation_sousgare('p', $sg);
                $gareSql = ($sgSql === '')
                    ? " AND ul.guser = {$gidEsc} "
                    : '';
                $rows = $this->db->query(
                    "SELECT * FROM tamponcode ctp
                    JOIN passager p ON p.code_passager = ctp.tamponcod
                    JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = {$cidEsc}
                    AND p.datep_create BETWEEN {$dbEsc} AND {$dfEsc}
                    AND p.statut_confirme = 'confirm'
                    {$gareSql}
                    {$sgSql}
                    AND h.h_active = 1
                    AND p.actif_pas = 0
                    AND ctp.actif_tamp = 0")->result();
                $rows = $this->normalize_ticket_prix_rows($rows);
                return $this->_conf_annotate_and_expand_transit($cid, $rows, $sg);
        }

        public function triconf($cid, $datedb, $datef, $gid, $sg = FALSE)
        {
                // Sous-gare de facturation (idsousgare_vente) ; sans $sg : gare agent (legacy).
                $cidEsc = $this->db->escape($cid);
                $dbEsc = $this->db->escape($datedb);
                $dfEsc = $this->db->escape($datef);
                $gidEsc = $this->db->escape($gid);
                $sgSql = $this->_sql_scope_facturation_sousgare('p', $sg);
                $gareSql = ($sgSql === '')
                    ? " AND ul.guser = {$gidEsc} "
                    : '';
                $rows = $this->db->query(
                    "SELECT * FROM tamponcode ctp
                    JOIN passager p ON p.code_passager = ctp.tamponcod
                    JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = {$cidEsc}
                    AND p.datep_create BETWEEN {$dbEsc} AND {$dfEsc}
                    AND p.statut_confirme = 'confirm'
                    {$gareSql}
                    {$sgSql}
                    AND h.h_active = 1
                    AND p.actif_pas = 0
                    AND ctp.actif_tamp = 0")->result();
                $rows = $this->normalize_ticket_prix_rows($rows);
                return $this->_conf_annotate_and_expand_transit($cid, $rows, $sg);
        }
        
        public function ventead($cid, $datedb, $datef)
        {
                $rows = $this->db->query(
                    "SELECT * FROM tamponcode ctp
                    JOIN passager p ON p.code_passager = ctp.tamponcod
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND p.datep_create BETWEEN '$datedb' AND '$datef'
                    AND p.statut_code = 'vendu'")->result(); return $this->normalize_ticket_prix_rows($rows);        }

        //etat general
        public function etatgeneralad($cid, $datedb, $datef)
        {
                $rows = $this->query_etat(
                    "SELECT * FROM tamponcode ctp
                    JOIN passager p ON p.code_passager = ctp.tamponcod
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND p.datep_create BETWEEN '$datedb' AND '$datef'")->result(); return $this->normalize_ticket_prix_rows($rows);        }

        //etat confirmation
        public function triconfarchad($cid, $datedb, $datef)
        {
                $rows = $this->db->query(
                    "SELECT * FROM tamponcode ctp
                    JOIN passager p ON p.code_passager = ctp.tamponcod
                    JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                    JOIN gares g ON ul.guser = g.idengare
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND p.datep_create BETWEEN '$datedb' AND '$datef'
                    AND p.statut_confirme ='confirm'")->result(); return $this->normalize_ticket_prix_rows($rows);        }
        public function triconfad($cid, $datedb, $datef)
        {
                $rows = $this->query_etat(
                    "SELECT * FROM tamponcode ctp
                    JOIN passager p ON p.code_passager = ctp.tamponcod
                    JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                    JOIN gares g ON ul.guser = g.idengare
                    JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND p.datep_create BETWEEN '$datedb' AND '$datef'
                    AND p.statut_confirme ='confirm'
                    AND p.actif_pas = 0")->result(); return $this->normalize_ticket_prix_rows($rows);        }
        
        // tri versement vendeuse
    public function versefiltre($key, $gid, $db, $df, $cp, $idvd = FALSE)
    {
            $nomLine = $this->rapport_nom_ligne_sql();
            $venteGare = $this->_sql_etat_vente_gare($gid);
            $joinSgv = $this->_sql_etat_join_sgv();
            $vendeurSql = $this->_sql_etat_vendeur_in($idvd);
            $horsClone = $this->sql_hors_clone_report('p');

            $rows = $this->query_etat("SELECT SUM(prixvente) AS total, lg.ident_ligne, dest.id_compaga, {$nomLine['select']}, p.prixvente, cu.username FROM passager p
            JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
            JOIN user_login ul ON ar.idgestcompte = ul.uid_login
            JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
            JOIN gares g ON ul.guser = g.idengare
            JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
            {$joinSgv}
            JOIN programme pr ON p.code_pro = pr.code_progr
            JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
            JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
            JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
            JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
            JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
            JOIN entreprise e ON c.id_entrep = e.id_entreprise
            WHERE e.ekey = '$key'
            AND p.datep_create >= '$db' AND p.datep_create < DATE_ADD('$df', INTERVAL 1 DAY)
            AND dest.id_compaga = '$cp'
            {$vendeurSql}
            AND p.prixvente IS NOT NULL
            AND p.statut_code = 'vendu'
            AND p.actif_pas = 0
            {$horsClone}
            {$venteGare}
            GROUP BY {$nomLine['group']}, dest.id_compaga, p.prixvente, cu.username")->result();
            return $this->normalize_ticket_prix_rows($rows);
    }

    public function versefiltreadmin($key, $gid, $db, $df, $cp, $idvd = FALSE)
    {
            $nomLine = $this->rapport_nom_ligne_sql();
            $venteGare = $this->_sql_etat_vente_gare($gid);
            $joinSgv = $this->_sql_etat_join_sgv();
            $vendeurSql = $this->_sql_etat_vendeur_in($idvd);
            $horsClone = $this->sql_hors_clone_report('p');

            $rows = $this->query_etat("SELECT SUM(prixvente) AS total, lg.ident_ligne, dest.id_compaga, {$nomLine['select']}, p.prixvente, cu.username FROM passager p
            JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
            JOIN user_login ul ON ar.idgestcompte = ul.uid_login
            JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
            JOIN gares g ON ul.guser = g.idengare
            JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
            {$joinSgv}
            JOIN programme pr ON p.code_pro = pr.code_progr
            JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
            JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
            JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
            JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
            JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
            JOIN entreprise e ON c.id_entrep = e.id_entreprise
            WHERE e.ekey = '$key'
            AND p.datep_create >= '$db' AND p.datep_create < DATE_ADD('$df', INTERVAL 1 DAY)
            AND dest.id_compaga = '$cp'
            {$vendeurSql}
            AND p.prixvente IS NOT NULL
            AND p.statut_code = 'vendu'
            {$horsClone}
            {$venteGare}
            GROUP BY {$nomLine['group']}, dest.id_compaga, p.prixvente, cu.username")->result();
            return $this->normalize_ticket_prix_rows($rows);
    }

    public function versefiltreadminsg($key, $gid, $db, $df, $cp, $sg, $idvd = FALSE)
    {
            $nomLine = $this->rapport_nom_ligne_sql();
            $venteGare = $this->_sql_etat_vente_gare($gid);
            $joinSgv = $this->_sql_etat_join_sgv();
            $vendeurSql = $this->_sql_etat_vendeur_in($idvd);
            $horsClone = $this->sql_hors_clone_report('p');
            $sgEsc = $this->db->escape($sg);
            // Sous-gare du guichet vendeur (pas départ de jambe).
            $sgScope = " AND (p.idsousgare_vente = {$sgEsc} OR (p.idsousgare_vente IS NULL AND p.departclient_idgare = {$sgEsc})) ";

            $rows = $this->query_etat("SELECT SUM(prixvente) AS total, lg.ident_ligne, dest.id_compaga, {$nomLine['select']}, p.prixvente, cu.username FROM passager p
            JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
            JOIN user_login ul ON ar.idgestcompte = ul.uid_login
            JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
            JOIN gares g ON ul.guser = g.idengare
            JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
            {$joinSgv}
            JOIN programme pr ON p.code_pro = pr.code_progr
            JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
            JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
            JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
            JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
            JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
            JOIN entreprise e ON c.id_entrep = e.id_entreprise
            WHERE e.ekey = '$key'
            AND p.datep_create >= '$db' AND p.datep_create < DATE_ADD('$df', INTERVAL 1 DAY)
            AND dest.id_compaga = '$cp'
            {$vendeurSql}
            AND p.prixvente IS NOT NULL
            AND p.statut_code = 'vendu'
            {$horsClone}
            {$venteGare}
            {$sgScope}
            GROUP BY {$nomLine['group']}, dest.id_compaga, p.prixvente, cu.username")->result();
            return $this->normalize_ticket_prix_rows($rows);
    }

    public function versfiltre($key, $gid, $db, $df, $cp, $use)
    {
            $nomLine = $this->rapport_nom_ligne_sql();
            $horsClone = $this->sql_hors_clone_report('p');

            $rows = $this->db->query("SELECT SUM(prixvente) AS total, lg.ident_ligne, dest.id_compaga, {$nomLine['select']}, p.prixvente, cu.username, p.datep_create FROM passager p
            JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
            JOIN user_login ul ON ar.idgestcompte = ul.uid_login
            JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
            JOIN gares g ON ul.guser = g.idengare
            JOIN programme pr ON p.code_pro = pr.code_progr
            JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
            JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
            JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
            JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
            JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
            JOIN entreprise e ON c.id_entrep = e.id_entreprise
            WHERE e.ekey = '$key'
            AND p.datep_create >= '$db' AND p.datep_create < DATE_ADD('$df', INTERVAL 1 DAY)
            AND dest.id_compaga = '$cp'
            AND p.prixvente IS NOT NULL
            AND p.statut_code = 'vendu'
            {$horsClone}
            AND ar.roleattribut = '$use'
            AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
            GROUP BY {$nomLine['group']}, dest.id_compaga, p.prixvente, cu.username, p.datep_create")->result(); return $this->normalize_ticket_prix_rows($rows);        
            
    }
    //report admin — gare = lieu de vente, opérateur = tous roleattribut du compte
    public function listereport($cid, $cp, $gid, $dt1, $dt2, $acl = FALSE, $algn = FALSE, $familleLettres = null)
    {
        $filtreLettres = ($familleLettres === null || $familleLettres === '') ? '' : etat_filtre_lettres('p.verifpassager', 'p.datep_create', $cp, $familleLettres, $dt1, $dt2);
            $nomLine = $this->rapport_nom_ligne_sql();
            $venteGare = $this->_sql_etat_vente_gare($gid);
            $joinSgv = $this->_sql_etat_join_sgv();
            $extra = $this->_sql_etat_vendeur_in($acl);
            if ($algn !== FALSE && $algn !== null && $algn !== '') {
                $extra .= ' AND COALESCE(NULLIF(TRIM(p.ident_ligne_vendu), \'\'), lg.ident_ligne) = ' . $this->db->escape($algn);
            }

            $rows = $this->query_etat(
                "SELECT COUNT(code_passager) AS codepassager, SUM(prixvente) AS total, {$nomLine['select']}, p.prixvente FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                {$joinSgv}
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = " . $this->db->escape($cid) . "
                AND p.datep_create >= " . $this->db->escape($dt1) . " AND p.datep_create < DATE_ADD(" . $this->db->escape($dt2) . ", INTERVAL 1 DAY)
                AND dest.id_compaga = " . $this->db->escape($cp) . "
                {$venteGare}
                {$extra}
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND IFNULL(p.statutvente, 0) <> 2
                {$filtreLettres} GROUP BY {$nomLine['group']}, p.prixvente")->result();
            return $this->normalize_ticket_prix_rows($rows);
    }
    
    public function listereportcpt($cid, $cp, $gid, $dt1, $dt2, $acl = FALSE, $algn = FALSE)
    {
        $filtreLettres = etat_filtre_lettres('p.verifpassager', 'p.datep_create', $cp, 'ticket_etats', $dt1, $dt2);
            $nomLine = $this->rapport_nom_ligne_sql();

        
        if ($acl === '' AND $algn === '') {
            $rows = $this->query_etat(
                "SELECT COUNT(code_passager) AS codepassager, SUM(prixvente) AS total, {$nomLine['select']}, p.prixvente FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                {$filtreLettres}
                AND dest.id_compaga = '$cp'
                AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND IFNULL(p.statutvente, 0) <> 2
                GROUP BY {$nomLine['group']}, p.prixvente")->result(); return $this->normalize_ticket_prix_rows($rows);        }
        elseif($algn === '')
        {
            $rows = $this->query_etat("SELECT COUNT(code_passager) AS codepassager, SUM(prixvente) AS total, u.first_name, u.last_name, dest.id_compaga, {$nomLine['select']}, p.prixvente, ar.roleattribut FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND dest.id_compaga = '$cp'
                {$filtreLettres}
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND IFNULL(p.statutvente, 0) <> 2
                AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
                AND ar.roleattribut = '$acl'
                GROUP BY ar.roleattribut, u.first_name, dest.id_compaga, u.last_name, {$nomLine['group']}, p.prixvente")->result(); return $this->normalize_ticket_prix_rows($rows);        }
            $rows = $this->query_etat(
                "SELECT COUNT(code_passager) AS codepassager, SUM(prixvente) AS total, u.first_name, u.last_name, dest.id_compaga, {$nomLine['select']}, p.prixvente, ar.roleattribut FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND dest.id_compaga = '$cp'
                {$filtreLettres}
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND IFNULL(p.statutvente, 0) <> 2
                AND ar.roleattribut = '$acl'
                AND COALESCE(NULLIF(TRIM(p.ident_ligne_vendu), ''), lg.ident_ligne) = '$algn'
                AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
                GROUP BY ar.roleattribut, dest.id_compaga, u.first_name, u.last_name, {$nomLine['group']}, p.prixvente")->result(); return $this->normalize_ticket_prix_rows($rows);    }

    public function listereportverscpt($cid, $cp, $gid, $dt1, $dt2, $acl = FALSE)
    {
        
        if ($acl === '') {
            $rows = $this->db->query(
                "SELECT COUNT(code_passager) AS codepassager, SUM(prixvente) AS total, dest.id_compaga, p.datep_create FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND p.verifpassager IN('A', 'C', 'D')
                AND dest.id_compaga = '$cp'
                AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND IFNULL(p.statutvente, 0) <> 2
                GROUP BY dest.id_compaga, p.datep_create")->result(); return $this->normalize_ticket_prix_rows($rows);        }
        
            $rows = $this->db->query(
                "SELECT COUNT(code_passager) AS codepassager, SUM(prixvente) AS total, dest.id_compaga, p.datep_create FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND p.verifpassager IN('A', 'C', 'D')
                AND dest.id_compaga = '$cp'
                AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
                AND ar.roleattribut = '$acl'
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND IFNULL(p.statutvente, 0) <> 2
                GROUP BY dest.id_compaga, p.datep_create")->result(); return $this->normalize_ticket_prix_rows($rows);    }

    public function listereportverscptgl($cid, $cp, $gid, $dt1, $dt2, $acl = FALSE, $algn = FALSE)
    {
            $venteGare = $this->_sql_etat_vente_gare($gid);
            $joinSgv = $this->_sql_etat_join_sgv();
            $extra = $this->_sql_etat_vendeur_in($acl);
            if ($algn !== FALSE && $algn !== null && $algn !== '') {
                $extra .= " AND COALESCE(NULLIF(TRIM(p.ident_ligne_vendu), ''), lg.ident_ligne) = " . $this->db->escape($algn);
            }

            $rows = $this->db->query(
                "SELECT COUNT(code_passager) AS codepassager, SUM(prixvente) AS total, dest.id_compaga, p.datep_create FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                {$joinSgv}
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND dest.id_compaga = '$cp'
                {$venteGare}
                {$extra}
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND IFNULL(p.statutvente, 0) <> 2
                GROUP BY dest.id_compaga, p.datep_create")->result();
            return $this->normalize_ticket_prix_rows($rows);
    }

    public function listereportverscptgle($cid, $cp, $dt1, $dt2, $gid = FALSE, $acl = FALSE)
    {
        $filtreLettres = etat_filtre_lettres('p.verifpassager', 'p.datep_create', $cp, 'ticket_etats', $dt1, $dt2);
        
        if ($gid === '' AND $acl === '') {
            $rows = $this->db->query(
                "SELECT SUM(prixvente) AS total, dest.id_compaga, p.datep_create FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND dest.id_compaga = '$cp'
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND IFNULL(p.statutvente, 0) <> 2
                {$filtreLettres} GROUP BY dest.id_compaga, p.datep_create")->result(); return $this->normalize_ticket_prix_rows($rows);        }
        elseif($acl === '')
        {
            $rows = $this->db->query("SELECT SUM(prixvente) AS total, dest.id_compaga, p.datep_create FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND dest.id_compaga = '$cp'
                AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND IFNULL(p.statutvente, 0) <> 2
                {$filtreLettres} GROUP BY dest.id_compaga, p.datep_create")->result(); return $this->normalize_ticket_prix_rows($rows);        }
            $rows = $this->db->query(
                "SELECT SUM(prixvente) AS total, dest.id_compaga, p.datep_create FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND dest.id_compaga = '$cp'
                AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
                AND ar.roleattribut = '$acl'
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND IFNULL(p.statutvente, 0) <> 2
                {$filtreLettres} GROUP BY dest.id_compaga, p.datep_create")->result(); return $this->normalize_ticket_prix_rows($rows);    }
    
    public function listereportverscptglexo($cid, $cp, $dt1, $dt2, $gid = FALSE, $acl = FALSE)
    {
        $filtreLettres = etat_filtre_lettres('p.verifpassager', 'p.datep_create', $cp, 'ticket_etats', $dt1, $dt2);
            $venteGare = ($gid !== FALSE && $gid !== null && trim((string) $gid) !== '')
                ? $this->_sql_etat_vente_gare($gid)
                : '';
            $joinSgv = $this->_sql_etat_join_sgv();
            $vendeurSql = $this->_sql_etat_vendeur_in($acl);

            $rows = $this->db->query(
                "SELECT SUM(prixvente) AS total, dest.id_compaga, p.datep_create FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                {$joinSgv}
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = " . $this->db->escape($cid) . "
                AND p.datep_create >= " . $this->db->escape($dt1) . " AND p.datep_create < DATE_ADD(" . $this->db->escape($dt2) . ", INTERVAL 1 DAY)
                {$filtreLettres}
                AND dest.id_compaga = " . $this->db->escape($cp) . "
                {$venteGare}
                {$vendeurSql}
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND IFNULL(p.statutvente, 0) <> 2
                GROUP BY dest.id_compaga, p.datep_create")->result();
            return $this->normalize_ticket_prix_rows($rows);
    }

    public function listereportcptadmin($cid, $cp, $gid, $dt1, $dt2, $acl = FALSE, $algn = FALSE)
    {
        $filtreLettres = etat_filtre_lettres('p.verifpassager', 'p.datep_create', $cp, 'ticket_etats', $dt1, $dt2);
            $nomLine = $this->rapport_nom_ligne_sql();

        
        if ($acl === '' AND $algn === '') {
            $rows = $this->query_etat(
                "SELECT COUNT(code_passager) AS codepassager, SUM(prixvente) AS total, {$nomLine['select']}, p.prixvente FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                {$filtreLettres}
                AND dest.id_compaga = '$cp'
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND IFNULL(p.statutvente, 0) <> 2
                AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
                GROUP BY {$nomLine['group']}, p.prixvente")->result(); return $this->normalize_ticket_prix_rows($rows);        }
        elseif($algn === '')
        {
            $rows = $this->query_etat("SELECT COUNT(code_passager) AS codepassager, SUM(prixvente) AS total, {$nomLine['select']}, p.prixvente FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                {$filtreLettres}
                AND dest.id_compaga = '$cp'
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND IFNULL(p.statutvente, 0) <> 2
                AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
                AND ar.roleattribut = '$acl'
                GROUP BY {$nomLine['group']}, p.prixvente")->result(); return $this->normalize_ticket_prix_rows($rows);        }
            $rows = $this->query_etat(
                "SELECT COUNT(code_passager) AS codepassager, SUM(prixvente) AS total, {$nomLine['select']}, p.prixvente FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                {$filtreLettres}
                AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND IFNULL(p.statutvente, 0) <> 2
                AND ar.roleattribut = '$acl'
                AND COALESCE(NULLIF(TRIM(p.ident_ligne_vendu), ''), lg.ident_ligne) = '$algn'
                GROUP BY {$nomLine['group']}, p.prixvente")->result(); return $this->normalize_ticket_prix_rows($rows);    }
    //report ticket admin
    /*public function reporticket($cid, $gid, $dt1, $dt2, $cp, $algn = FALSE)
    {
            $nomLine = $this->rapport_nom_ligne_sql();

        
        if ($algn === '') 
        {
            $rows = $this->query_etat(
                "SELECT COUNT(code_passager) AS codepassager, SUM(prixvente) AS total, {$nomLine['select']}, dest.id_compaga, p.prixvente FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND dest.id_compaga = '$cp'
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND IFNULL(p.statutvente, 0) <> 2
                AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
                GROUP BY {$nomLine['group']}, dest.id_compaga, p.prixvente")->result(); return $this->normalize_ticket_prix_rows($rows);        }
            $rows = $this->query_etat(
                "SELECT COUNT(code_passager) AS codepassager, SUM(prixvente) AS total, {$nomLine['select']}, dest.id_compaga, p.prixvente FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND dest.id_compaga = '$cp'
                AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND IFNULL(p.statutvente, 0) <> 2
                AND COALESCE(NULLIF(TRIM(p.ident_ligne_vendu), ''), lg.ident_ligne) = '$algn'
                GROUP BY {$nomLine['group']}, dest.id_compaga, p.prixvente")->result(); return $this->normalize_ticket_prix_rows($rows);    }*/

    public function reporticket($cid, $gid, $dt1, $dt2, $cp, $algn = FALSE, $sg = FALSE, $familleLettres = null)
    {
        $filtreLettres = ($familleLettres === null || $familleLettres === '') ? '' : etat_filtre_lettres('p.verifpassager', 'p.datep_create', $cp, $familleLettres, $dt1, $dt2);
            $nomLine = $this->rapport_nom_ligne_sql();
            $venteGare = $this->_sql_etat_vente_gare($gid);
            $joinSgv = $this->_sql_etat_join_sgv();

            $sgNorm = ($sg === FALSE || $sg === null) ? '' : trim((string) $sg);
            $sgSql = '';
            if ($sgNorm !== '' && $sgNorm !== '0') {
                $sgEsc = $this->db->escape($sgNorm);
                $sgSql = " AND (p.idsousgare_vente = {$sgEsc} OR (p.idsousgare_vente IS NULL AND p.departclient_idgare = {$sgEsc})) ";
            }
            $extra = '';
            if ($algn !== FALSE && $algn !== null && trim((string) $algn) !== '') {
                $extra .= ' AND COALESCE(NULLIF(TRIM(p.ident_ligne_vendu), \'\'), lg.ident_ligne) = ' . $this->db->escape($algn);
            }

            $rows = $this->query_etat(
                "SELECT 
                    COUNT(p.code_passager) AS codepassager,
                    SUM(p.prixvente) AS total, {$nomLine['select']}, p.prixvente
                FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare
                {$joinSgv}
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = " . $this->db->escape($cid) . "
                AND p.datep_create >= " . $this->db->escape($dt1) . " AND p.datep_create < DATE_ADD(" . $this->db->escape($dt2) . ", INTERVAL 1 DAY)
                AND dest.id_compaga = " . $this->db->escape($cp) . "
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND IFNULL(p.statutvente, 0) <> 2
                {$venteGare}
                {$extra}
                {$sgSql}
                {$filtreLettres} GROUP BY {$nomLine['group']}, p.prixvente")->result();
            return $this->normalize_ticket_prix_rows($rows);
    }

    public function reporticketgr($cid, $gid, $dt1, $dt2, $cp, $algn = FALSE)
    {
        $filtreLettres = etat_filtre_lettres('p.verifpassager', 'p.datep_create', $cp, 'ticket_etats', $dt1, $dt2);
        
        if ($algn === '') 
        {
            $rows = $this->query_etat(
                "SELECT * FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND dest.id_compaga = '$cp'
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND IFNULL(p.statutvente, 0) <> 2
                AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1){$filtreLettres}")->result(); return $this->normalize_ticket_prix_rows($rows);        }
            $rows = $this->query_etat(
                "SELECT * FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND dest.id_compaga = '$cp'
                AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND IFNULL(p.statutvente, 0) <> 2
                AND COALESCE(NULLIF(TRIM(p.ident_ligne_vendu), ''), lg.ident_ligne) = '$algn'{$filtreLettres}")->result(); return $this->normalize_ticket_prix_rows($rows);    }

    //report comptable
    /**
     * État DECLARER : même périmètre que RECAP EX (reporticketcpt) + déjà déclarés (exop = 1).
     */
    public function reporticketcptd($cid, $gid, $dt1, $dt2, $cp, $algn = FALSE)
    {
        $filtreLettres = etat_filtre_lettres('p.verifpassager', 'p.datep_create', $cp, 'ticket_etats', $dt1, $dt2);
        $nomLine = $this->rapport_nom_ligne_sql();

        if ($algn === '')
        {
            $rows = $this->query_etat(
                "SELECT 
                    COUNT(p.code_passager) AS codepassager,
                    SUM(p.prixvente) AS total, {$nomLine['select']}, p.prixvente
                FROM passager p
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND dest.id_compaga = '$cp'
                {$filtreLettres}
                AND p.exop = 1
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND IFNULL(p.statutvente, 0) <> 2
                AND EXISTS (
                  SELECT 1 FROM user_login ul
                  WHERE ul.uid_login = (
                      SELECT ar.idgestcompte
                      FROM attributions_role ar
                      WHERE ar.roleattribut = p.idcptuser
                      LIMIT 1
                  )
                  AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
                )
                GROUP BY {$nomLine['group']}, p.prixvente")->result(); return $this->normalize_ticket_prix_rows($rows);        }
            $rows = $this->query_etat(
                "SELECT 
                    COUNT(p.code_passager) AS codepassager,
                    SUM(p.prixvente) AS total, {$nomLine['select']}, p.prixvente
                FROM passager p
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND dest.id_compaga = '$cp'
                {$filtreLettres}
                AND p.exop = 1
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND IFNULL(p.statutvente, 0) <> 2
                AND COALESCE(NULLIF(TRIM(p.ident_ligne_vendu), ''), lg.ident_ligne) = '$algn'
                AND EXISTS (
                  SELECT 1 FROM user_login ul
                  WHERE ul.uid_login = (
                      SELECT ar.idgestcompte
                      FROM attributions_role ar
                      WHERE ar.roleattribut = p.idcptuser
                      LIMIT 1
                  )
                  AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
                 )
                GROUP BY {$nomLine['group']}, p.prixvente")->result(); return $this->normalize_ticket_prix_rows($rows);    }
    
    /*public function reporticketcptadmin($cid, $gid, $dt1, $dt2, $cp, $algn = FALSE)
    {
            $nomLine = $this->rapport_nom_ligne_sql();

        
        if ($algn === '') 
        {
            $rows = $this->query_etat(
                "SELECT COUNT(code_passager) AS codepassager, SUM(prixvente) AS total, {$nomLine['select']}, p.prixvente FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND dest.id_compaga = '$cp'
                AND p.verifpassager IN('A', 'C', 'D')
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND IFNULL(p.statutvente, 0) <> 2
                AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
                GROUP BY {$nomLine['group']}, p.prixvente")->result(); return $this->normalize_ticket_prix_rows($rows);        }
            $rows = $this->query_etat(
                "SELECT COUNT(code_passager) AS codepassager, SUM(prixvente) AS total, {$nomLine['select']}, p.prixvente FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND p.verifpassager IN('A', 'C', 'D')
                AND dest.id_compaga = '$cp'
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND IFNULL(p.statutvente, 0) <> 2
                AND COALESCE(NULLIF(TRIM(p.ident_ligne_vendu), ''), lg.ident_ligne) = '$algn'
                AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
                GROUP BY {$nomLine['group']}, p.prixvente")->result(); return $this->normalize_ticket_prix_rows($rows);    }*/

    public function reporticketcptadmin($cid, $gid, $dt1, $dt2, $cp, $algn = FALSE)
    {
        $filtreLettres = etat_filtre_lettres('p.verifpassager', 'p.datep_create', $cp, 'ticket_etats', $dt1, $dt2);
            $nomLine = $this->rapport_nom_ligne_sql();

        
        if ($algn === '') 
        {
            $rows = $this->query_etat(
                "SELECT 
                    COUNT(p.code_passager) AS codepassager,
                    SUM(p.prixvente) AS total,
                    {$nomLine['select']}, p.prixvente
                FROM passager p
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND dest.id_compaga = '$cp'
                {$filtreLettres}
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND IFNULL(p.statutvente, 0) <> 2
                AND EXISTS (
                  SELECT 1 FROM user_login ul
                  WHERE ul.uid_login = (
                      SELECT ar.idgestcompte
                      FROM attributions_role ar
                      WHERE ar.roleattribut = p.idcptuser
                      LIMIT 1
                  )
                AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
                )
                GROUP BY {$nomLine['group']}, p.prixvente")->result(); return $this->normalize_ticket_prix_rows($rows);        }
            $rows = $this->query_etat(
                "SELECT 
                    COUNT(p.code_passager) AS codepassager,
                    SUM(p.prixvente) AS total, {$nomLine['select']}, p.prixvente
                FROM passager p
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND dest.id_compaga = '$cp'
                {$filtreLettres}
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND IFNULL(p.statutvente, 0) <> 2
                AND COALESCE(NULLIF(TRIM(p.ident_ligne_vendu), ''), lg.ident_ligne) = '$algn'
                AND EXISTS (
                  SELECT 1 FROM user_login ul
                  WHERE ul.uid_login = (
                      SELECT ar.idgestcompte
                      FROM attributions_role ar
                      WHERE ar.roleattribut = p.idcptuser
                      LIMIT 1
                  )
                  AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
                 )
                GROUP BY {$nomLine['group']}, p.prixvente")->result(); return $this->normalize_ticket_prix_rows($rows);    }

    public function reporticketcpt($cid, $gid, $dt1, $dt2, $cp, $algn = FALSE)
    {
        $filtreLettres = etat_filtre_lettres('p.verifpassager', 'p.datep_create', $cp, 'ticket_etats', $dt1, $dt2);
            $nomLine = $this->rapport_nom_ligne_sql();

        
        if ($algn === '') 
        {
            $rows = $this->query_etat(
                "SELECT 
                    COUNT(p.code_passager) AS codepassager,
                    SUM(p.prixvente) AS total, {$nomLine['select']}, p.prixvente
                FROM passager p
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND dest.id_compaga = '$cp'
                {$filtreLettres}
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND IFNULL(p.statutvente, 0) <> 2
                AND EXISTS (
                  SELECT 1 FROM user_login ul
                  WHERE ul.uid_login = (
                      SELECT ar.idgestcompte
                      FROM attributions_role ar
                      WHERE ar.roleattribut = p.idcptuser
                      LIMIT 1
                  )
                  AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
                )
                GROUP BY {$nomLine['group']}, p.prixvente")->result(); return $this->normalize_ticket_prix_rows($rows);        }
            $rows = $this->query_etat(
                "SELECT 
                    COUNT(p.code_passager) AS codepassager,
                    SUM(p.prixvente) AS total, {$nomLine['select']}, p.prixvente
                FROM passager p
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND dest.id_compaga = '$cp'
                {$filtreLettres}
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND IFNULL(p.statutvente, 0) <> 2
                AND COALESCE(NULLIF(TRIM(p.ident_ligne_vendu), ''), lg.ident_ligne) = '$algn'
                AND EXISTS (
                  SELECT 1 FROM user_login ul
                  WHERE ul.uid_login = (
                      SELECT ar.idgestcompte
                      FROM attributions_role ar
                      WHERE ar.roleattribut = p.idcptuser
                      LIMIT 1
                  )
                  AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
                 )
                GROUP BY {$nomLine['group']}, p.prixvente")->result(); return $this->normalize_ticket_prix_rows($rows);    }

    /*public function reporticketcpt($cid, $gid, $dt1, $dt2, $cp, $algn = FALSE)
    {
            $nomLine = $this->rapport_nom_ligne_sql();

        
        if ($algn === '') 
        {
            $rows = $this->query_etat(
                "SELECT COUNT(code_passager) AS codepassager, SUM(prixvente) AS total, {$nomLine['select']}, p.prixvente FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND dest.id_compaga = '$cp'
                AND p.verifpassager IN('A', 'C', 'D')
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND IFNULL(p.statutvente, 0) <> 2
                AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
                GROUP BY {$nomLine['group']}, p.prixvente")->result(); return $this->normalize_ticket_prix_rows($rows);        }
            $rows = $this->query_etat(
                "SELECT COUNT(code_passager) AS codepassager, SUM(prixvente) AS total, {$nomLine['select']}, p.prixvente FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND p.verifpassager IN('A', 'C', 'D')
                AND dest.id_compaga = '$cp'
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND IFNULL(p.statutvente, 0) <> 2
                AND COALESCE(NULLIF(TRIM(p.ident_ligne_vendu), ''), lg.ident_ligne) = '$algn'
                AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
                GROUP BY {$nomLine['group']}, p.prixvente")->result(); return $this->normalize_ticket_prix_rows($rows);    }*/

    /**
     * DECLARATION : mêmes tickets que RECAP EX (reporticketcpt), non encore déclarés.
     */
    public function reporticketcptgr($cid, $gid, $dt1, $dt2, $cp, $algn = FALSE)
    {
        $filtreLettres = etat_filtre_lettres('p.verifpassager', 'p.datep_create', $cp, 'ticket_etats', $dt1, $dt2);

        if ($algn === '')
        {
            $rows = $this->query_etat(
                "SELECT p.* FROM passager p
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND dest.id_compaga = '$cp'
                {$filtreLettres}
                AND IFNULL(p.exop, 0) = 0
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND IFNULL(p.statutvente, 0) <> 2
                AND EXISTS (
                  SELECT 1 FROM user_login ul
                  WHERE ul.uid_login = (
                      SELECT ar.idgestcompte
                      FROM attributions_role ar
                      WHERE ar.roleattribut = p.idcptuser
                      LIMIT 1
                  )
                  AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
                )")->result(); return $this->normalize_ticket_prix_rows($rows);        }
            $rows = $this->query_etat(
                "SELECT p.* FROM passager p
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND dest.id_compaga = '$cp'
                {$filtreLettres}
                AND IFNULL(p.exop, 0) = 0
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND IFNULL(p.statutvente, 0) <> 2
                AND COALESCE(NULLIF(TRIM(p.ident_ligne_vendu), ''), lg.ident_ligne) = '$algn'
                AND EXISTS (
                  SELECT 1 FROM user_login ul
                  WHERE ul.uid_login = (
                      SELECT ar.idgestcompte
                      FROM attributions_role ar
                      WHERE ar.roleattribut = p.idcptuser
                      LIMIT 1
                  )
                  AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
                )")->result(); return $this->normalize_ticket_prix_rows($rows);    }
    public function nifestad($cid, $gid, $dt1, $dt2, $cp, $algn = FALSE)
    {
            $nomLine = $this->rapport_nom_ligne_sql();

        
        if ($algn === '') 
        {
            $rows = $this->query_etat(
                "SELECT COUNT(code_passager) AS codepassager, SUM(prixvente) AS total, {$nomLine['select']}, dest.id_compaga, p.prixvente, h.heure FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN heures h ON lh.heure_identif = h.id_heure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND dest.id_compaga = '$cp'
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
                AND p.statut_code = 'vendu'
                GROUP BY {$nomLine['group']}, dest.id_compaga, p.prixvente, h.id_heure
                ORDER BY heure ASC")->result(); return $this->normalize_ticket_prix_rows($rows);        }
            $rows = $this->query_etat(
                "SELECT COUNT(code_passager) AS codepassager, SUM(prixvente) AS total, {$nomLine['select']}, dest.id_compaga, p.prixvente, h.heure FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN heures h ON lh.heure_identif = h.id_heure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND dest.id_compaga = '$cp'
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
                AND COALESCE(NULLIF(TRIM(p.ident_ligne_vendu), ''), lg.ident_ligne) = '$algn'
                GROUP BY {$nomLine['group']}, dest.id_compaga, p.prixvente, h.id_heure
                ORDER BY heure ASC")->result(); return $this->normalize_ticket_prix_rows($rows);    }

    public function nifesthebad($cid, $gid, $dt1, $dt2, $cp, $algn = FALSE)
    {
        $filtreLettres = etat_filtre_lettres('p.verifpassager', 'p.datep_create', $cp, 'ticket_etats', $dt1, $dt2);
            $nomLine = $this->rapport_nom_ligne_sql();

        
        if ($algn === '') 
        {
            $rows = $this->db->query(
                "SELECT COUNT(code_passager) AS codepassager, SUM(prixvente) AS total, {$nomLine['select']}, dest.id_compaga, p.prixvente, p.datep_create FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND dest.id_compaga = '$cp'
                AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                {$filtreLettres} GROUP BY {$nomLine['group']}, dest.id_compaga, p.prixvente, p.datep_create
                ORDER BY p.datep_create, nom_ligne ASC")->result(); return $this->normalize_ticket_prix_rows($rows);        }
            $rows = $this->db->query(
                "SELECT COUNT(code_passager) AS codepassager, SUM(prixvente) AS total, {$nomLine['select']}, dest.id_compaga, p.prixvente, p.datep_create FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND dest.id_compaga = '$cp'
                AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND COALESCE(NULLIF(TRIM(p.ident_ligne_vendu), ''), lg.ident_ligne) = '$algn'
                {$filtreLettres} GROUP BY {$nomLine['group']}, dest.id_compaga, p.prixvente, p.datep_create
                ORDER BY p.datep_create, nom_ligne ASC")->result(); return $this->normalize_ticket_prix_rows($rows);    }

    
    public function nifestcptadmin($cid, $gid, $dt1, $dt2, $cp, $algn = FALSE)
    {
            $nomLine = $this->rapport_nom_ligne_sql();

        
        if ($algn === '')
        {
            $rows = $this->query_etat(
                "SELECT COUNT(code_passager) AS codepassager, SUM(prixvente) AS total, {$nomLine['select']}, p.prixvente, h.heure FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN heures h ON lh.heure_identif = h.id_heure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND dest.id_compaga = '$cp'
                AND p.verifpassager IN('A', 'C', 'D')
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
                GROUP BY {$nomLine['group']}, p.prixvente, h.id_heure
                ORDER BY heure ASC")->result(); return $this->normalize_ticket_prix_rows($rows);        }
            $rows = $this->query_etat(
                "SELECT COUNT(code_passager) AS codepassager, SUM(prixvente) AS total, {$nomLine['select']}, p.prixvente, h.heure FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN heures h ON lh.heure_identif = h.id_heure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND p.verifpassager IN('A', 'C', 'D')
                AND dest.id_compaga = '$cp'
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND COALESCE(NULLIF(TRIM(p.ident_ligne_vendu), ''), lg.ident_ligne) = '$algn'
                AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
                GROUP BY {$nomLine['group']}, p.prixvente, h.id_heure
                ORDER BY heure ASC")->result(); return $this->normalize_ticket_prix_rows($rows);    }

    public function nifesthebcptadmin($cid, $gid, $dt1, $dt2, $cp, $algn = FALSE)
    {
        $filtreLettres = etat_filtre_lettres('p.verifpassager', 'p.datep_create', $cp, 'ticket_etats', $dt1, $dt2);
            $nomLine = $this->rapport_nom_ligne_sql();

        
        if ($algn === '') 
        {
            $rows = $this->db->query(
                "SELECT COUNT(code_passager) AS codepassager, SUM(prixvente) AS total, {$nomLine['select']}, p.prixvente, p.datep_create FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND dest.id_compaga = '$cp'
                {$filtreLettres}
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
                GROUP BY {$nomLine['group']}, p.prixvente, p.datep_create
                ORDER BY p.datep_create, nom_ligne ASC")->result(); return $this->normalize_ticket_prix_rows($rows);        }
            $rows = $this->db->query(
                "SELECT COUNT(code_passager) AS codepassager, SUM(prixvente) AS total, {$nomLine['select']}, p.prixvente, p.datep_create FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                {$filtreLettres}
                AND dest.id_compaga = '$cp'
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND COALESCE(NULLIF(TRIM(p.ident_ligne_vendu), ''), lg.ident_ligne) = '$algn'
                AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
                GROUP BY {$nomLine['group']}, p.prixvente, p.datep_create
                ORDER BY p.datep_create, nom_ligne ASC")->result(); return $this->normalize_ticket_prix_rows($rows);    }
    public function nifest($cid, $gid, $dt1, $dt2, $cp, $algn = FALSE)
    {
            $nomLine = $this->rapport_nom_ligne_sql();

        
        if ($algn === '') 
        {
            $rows = $this->query_etat(
                "SELECT COUNT(code_passager) AS codepassager, SUM(prixvente) AS total, {$nomLine['select']}, p.prixvente, h.heure FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN heures h ON lh.heure_identif = h.id_heure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND dest.id_compaga = '$cp'
                AND p.verifpassager IN('A', 'C', 'D')
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
                GROUP BY {$nomLine['group']}, p.prixvente, h.id_heure
                ORDER BY heure ASC")->result(); return $this->normalize_ticket_prix_rows($rows);        }
            $rows = $this->query_etat(
                "SELECT COUNT(code_passager) AS codepassager, SUM(prixvente) AS total, {$nomLine['select']}, p.prixvente, h.heure FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND p.verifpassager IN('A', 'C', 'D')
                AND dest.id_compaga = '$cp'
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND COALESCE(NULLIF(TRIM(p.ident_ligne_vendu), ''), lg.ident_ligne) = '$algn'
                AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
                GROUP BY {$nomLine['group']}, p.prixvente, h.id_heure
                ORDER BY heure ASC")->result(); return $this->normalize_ticket_prix_rows($rows);    }

    public function nifestheb($cid, $gid, $dt1, $dt2, $cp, $algn = FALSE)
    {
        $filtreLettres = etat_filtre_lettres('p.verifpassager', 'p.datep_create', $cp, 'ticket_etats', $dt1, $dt2);
            $nomLine = $this->rapport_nom_ligne_sql();

        
        if ($algn === '') 
        {
            $rows = $this->db->query(
                "SELECT COUNT(code_passager) AS codepassager, SUM(prixvente) AS total, {$nomLine['select']}, p.prixvente, p.datep_create FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND dest.id_compaga = '$cp'
                {$filtreLettres}
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
                GROUP BY {$nomLine['group']}, p.prixvente, p.datep_create
                ORDER BY p.datep_create, nom_ligne ASC")->result(); return $this->normalize_ticket_prix_rows($rows);        }
            $rows = $this->db->query(
                "SELECT COUNT(code_passager) AS codepassager, SUM(prixvente) AS total, {$nomLine['select']}, p.prixvente, p.datep_create FROM passager p
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                {$filtreLettres}
                AND dest.id_compaga = '$cp'
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND COALESCE(NULLIF(TRIM(p.ident_ligne_vendu), ''), lg.ident_ligne) = '$algn'
                AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
                GROUP BY {$nomLine['group']}, p.prixvente, p.datep_create
                ORDER BY p.datep_create, nom_ligne ASC")->result(); return $this->normalize_ticket_prix_rows($rows);    }
    //vente du jour par vendeur
    public function ventejour($cd, $gid, $idcox, $dd, $fd)
    {
            $today = mdate("%Y-%m-%d", now('UTC'));

            $rows = $this->query_etat("SELECT * FROM tamponcode ctp
                JOIN passager p ON p.code_passager = ctp.tamponcod 
                JOIN client cl ON p.id_client_pass = cl.id_client
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cd'
                AND p.datep_create >= '$dd' AND p.datep_create < DATE_ADD('$fd', INTERVAL 1 DAY)
                AND ar.roleattribut = '$idcox'
                AND COALESCE(
 (SELECT ge_v.garesid FROM sousgare sg_lv JOIN gare_exp ge_v ON ge_v.code_gaexp = sg_lv.gareprinceid WHERE sg_lv.idsousgare = p.idsousgare_vente LIMIT 1),
 (SELECT ulx.guser FROM attributions_role arx JOIN user_login ulx ON arx.idgestcompte = ulx.uid_login WHERE arx.roleattribut = p.idcptuser LIMIT 1),
 (SELECT ge_d.garesid FROM sousgare sg_ld JOIN gare_exp ge_d ON ge_d.code_gaexp = sg_ld.gareprinceid WHERE sg_ld.idsousgare = p.departclient_idgare LIMIT 1)
) = (SELECT gx_lv.garesid FROM gare_exp gx_lv WHERE gx_lv.code_gaexp = '$gid' OR gx_lv.garesid = '$gid' LIMIT 1)
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND p.actif_pas = 0
                GROUP BY p.idcptuser, dest.id_compaga, ctp.tamponcod, c.id_compagnie, p.code_ticket
                ORDER BY p.num_siege_categorie ASC")->result(); return $this->normalize_ticket_prix_rows($rows);    }

    //
    public function dayad($cid, $p_id = FALSE, $t = FALSE)
    {
        $today = mdate("%Y-%m-%d", now());
        if ($p_id === FALSE AND $t === FALSE) {
            $rows = $this->query_etat(
                "SELECT * FROM tamponcode ctp
                JOIN passager p ON p.code_passager = ctp.tamponcod
                JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                LEFT JOIN non_passager np ON np.code_non_pass = ctp.tamponcod 
                JOIN client cl ON p.id_client_pass = cl.id_client
                JOIN type_client tcl ON cl.type_client = tcl.nom_type
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN heures h ON lh.heure_identif = h.id_heure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                JOIN tarifs t ON pr.typetarif = t.id_tarifs
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create ='$today'
                AND p.statut_code IS NOT NULL
                AND p.statut_confirme IS NULL
                AND p.num_siege_categorie IS NOT NULL
                AND p.actif_pas = 0
                AND p.statut_reprog IS NULL")->result(); return $this->normalize_ticket_prix_rows($rows);        } else
            $row = $this->query_etat(
                "SELECT * FROM tamponcode ctp
                JOIN passager p ON p.code_passager = ctp.tamponcod
                JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                LEFT JOIN non_passager np ON np.code_non_pass = ctp.tamponcod 
                JOIN client cl ON p.id_client_pass = cl.id_client
                JOIN type_client tcl ON cl.type_client = tcl.nom_type
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN heures h ON lh.heure_identif = h.id_heure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                JOIN tarifs t ON pr.typetarif = t.id_tarifs
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create ='$today'
                AND p.code_passager = '$p_id'
                AND p.statut_code IS NOT NULL
                AND p.statut_confirme IS NULL
                AND p.num_siege_categorie IS NOT NULL
                AND p.actif_pas = 0
                AND p.statut_reprog IS NULL")->row(); return $this->normalize_ticket_prix_row($row);
    }

    public function day($cid, $gid, $p_id = FALSE, $t = FALSE)
    {
        $today = mdate("%Y-%m-%d", now());
        if ($p_id === FALSE AND $t === FALSE) {
            $rows = $this->query_etat(
                "SELECT * FROM tamponcode ctp
                JOIN passager p ON p.code_passager = ctp.tamponcod
                JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                LEFT JOIN non_passager np ON np.code_non_pass = ctp.tamponcod 
                JOIN client cl ON p.id_client_pass = cl.id_client
                JOIN type_client tcl ON cl.type_client = tcl.nom_type
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN heures h ON lh.heure_identif = h.id_heure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                JOIN tarifs t ON pr.typetarif = t.id_tarifs
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create ='$today'
                AND p.statut_code IS NOT NULL
                AND p.statut_confirme IS NULL
                AND p.num_siege_categorie IS NOT NULL
                AND p.actif_pas = 0
                AND ex.code_gaexp = '$gid'
                AND p.statut_reprog IS NULL")->result(); return $this->normalize_ticket_prix_rows($rows);        } else
            $row = $this->query_etat(
                "SELECT * FROM tamponcode ctp
                JOIN passager p ON p.code_passager = ctp.tamponcod
                JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                LEFT JOIN non_passager np ON np.code_non_pass = ctp.tamponcod 
                JOIN client cl ON p.id_client_pass = cl.id_client
                JOIN type_client tcl ON cl.type_client = tcl.nom_type
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN heures h ON lh.heure_identif = h.id_heure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                JOIN tarifs t ON pr.typetarif = t.id_tarifs
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.datep_create ='$today'
                AND p.code_passager = '$p_id'
                AND ex.code_gaexp = '$gid'
                AND p.statut_code IS NOT NULL
                AND p.statut_confirme IS NULL
                AND p.num_siege_categorie IS NOT NULL
                AND p.actif_pas = 0
                AND p.statut_reprog IS NULL")->row(); return $this->normalize_ticket_prix_row($row);
    }
    //ticket fidelite

    public function reduction($cid, $p_id = FALSE, $t = FALSE)
    {
        if ($p_id === FALSE AND $t === FALSE) {
            $rows = $this->query_etat(
                "SELECT * FROM tamponcode ctp
                JOIN passager p ON p.code_passager = ctp.tamponcod
                JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                JOIN client cl ON p.id_client_pass = cl.id_client
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN heures h ON lh.heure_identif = h.id_heure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.actif_pas = 0
                AND p.num_siege_categorie IS NOT NULL")->result(); return $this->normalize_ticket_prix_rows($rows);        } else
            $row = $this->query_etat(
                "SELECT * FROM tamponcode ctp
                JOIN passager p ON p.code_passager = ctp.tamponcod
                JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                JOIN client cl ON p.id_client_pass = cl.id_client
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN heures h ON lh.heure_identif = h.id_heure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.actif_pas = 0
                AND p.num_siege_categorie IS NOT NULL
                AND ctp.tamponcod = '$p_id'")->row(); return $this->normalize_ticket_prix_row($row);
    }

    public function reductad($cid, $p_id = FALSE, $t = FALSE, $p = FALSE)
    {
        if ($t === FALSE AND $p === FALSE) {
            $rows = $this->query_etat(
                "SELECT * FROM tamponcode ctp
                JOIN passager p ON p.code_passager = ctp.tamponcod
                JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                JOIN client cl ON p.id_client_pass = cl.id_client
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN heures h ON lh.heure_identif = h.id_heure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.actif_pas = 0
                AND ctp.tamponcod = '$p_id'
                AND p.num_siege_categorie IS NOT NULL")->result(); return $this->normalize_ticket_prix_rows($rows);        } else
            $row = $this->query_etat(
                "SELECT * FROM tamponcode ctp
                JOIN passager p ON p.code_passager = ctp.tamponcod
                JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                JOIN client cl ON p.id_client_pass = cl.id_client
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN heures h ON lh.heure_identif = h.id_heure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.actif_pas = 0
                AND p.num_siege_categorie IS NOT NULL
                AND ctp.tamponcod = '$p_id'
                AND lh.id_ligneheure = '$t'")->row(); return $this->normalize_ticket_prix_row($row);
    }

    public function reduct($cid, $p_id = FALSE, $t = FALSE, $p = FALSE)
    {
        if ($t === FALSE AND $p === FALSE) {
            $rows = $this->query_etat(
                "SELECT * FROM tamponcode ctp
                JOIN passager p ON p.code_passager = ctp.tamponcod
                JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                JOIN client cl ON p.id_client_pass = cl.id_client
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN heures h ON lh.heure_identif = h.id_heure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.actif_pas = 0
                AND ctp.tamponcod = '$p_id'
                AND p.num_siege_categorie IS NOT NULL")->result(); return $this->normalize_ticket_prix_rows($rows);        } else
            $row = $this->query_etat(
                "SELECT * FROM tamponcode ctp
                JOIN passager p ON p.code_passager = ctp.tamponcod
                JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                JOIN client cl ON p.id_client_pass = cl.id_client
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN heures h ON lh.heure_identif = h.id_heure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND p.actif_pas = 0
                AND p.num_siege_categorie IS NOT NULL
                AND ctp.tamponcod = '$p_id'
                AND lh.id_ligneheure = '$t'")->row(); return $this->normalize_ticket_prix_row($row);
    }

    public function histovente($cid, $gid, $dt1, $dt2, $acl, $cp = FALSE, $algn = FALSE)
    {
            $nomLine = $this->rapport_nom_ligne_sql();

        
        if ($cp === '' AND $algn === '') {
            $rows = $this->query_etat(
                "SELECT ctp.tamponcod, p.code_passager, p.code_ticket, cl.nom_client, cl.prenom_client, cl.contact_client, {$nomLine['select']}, p.datep_create, h.heure, pr.dateheure_prog FROM tamponcode ctp
                JOIN passager p ON p.code_passager = ctp.tamponcod
                JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                LEFT JOIN non_passager np ON np.code_non_pass = ctp.tamponcod 
                JOIN client cl ON p.id_client_pass = cl.id_client
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN heures h ON lh.heure_identif = h.id_heure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = $cid
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND ex.code_gaexp = '$gid'
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND ar.roleattribut = '$acl'
                AND p.verifpassager IN('A', 'C', 'D')
                ORDER BY datep_create ASC")->result(); return $this->normalize_ticket_prix_rows($rows);        }
        elseif($algn === '')
        {
            $rows = $this->query_etat("SELECT ctp.tamponcod, p.code_passager, p.code_ticket, cl.nom_client, cl.prenom_client, cl.contact_client, {$nomLine['select']}, p.datep_create, h.heure, pr.dateheure_prog FROM tamponcode ctp
                JOIN passager p ON p.code_passager = ctp.tamponcod
                JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                LEFT JOIN non_passager np ON np.code_non_pass = ctp.tamponcod 
                JOIN client cl ON p.id_client_pass = cl.id_client
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN heures h ON lh.heure_identif = h.id_heure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = $cid
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND ex.code_gaexp = '$gid'
                AND dest.id_compaga = '$cp'
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND ar.roleattribut = '$acl'
                AND p.verifpassager IN('A', 'C', 'D')
                ORDER BY datep_create ASC")->result(); return $this->normalize_ticket_prix_rows($rows);        }
            $rows = $this->query_etat(
                "SELECT ctp.tamponcod, p.code_passager, p.code_ticket, cl.nom_client, cl.prenom_client, cl.contact_client, {$nomLine['select']}, p.datep_create, h.heure, pr.dateheure_prog FROM tamponcode ctp
                JOIN passager p ON p.code_passager = ctp.tamponcod
                JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                LEFT JOIN non_passager np ON np.code_non_pass = ctp.tamponcod 
                JOIN client cl ON p.id_client_pass = cl.id_client
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN heures h ON lh.heure_identif = h.id_heure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = $cid
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND ex.code_gaexp = '$gid'
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND ar.roleattribut = '$acl'
                AND dest.id_compaga = '$cp'
                AND COALESCE(NULLIF(TRIM(p.ident_ligne_vendu), ''), lg.ident_ligne) = '$algn'
                AND p.verifpassager IN('A', 'C', 'D')
                ORDER BY datep_create ASC")->result(); return $this->normalize_ticket_prix_rows($rows);    }

    public function histoventeadmin($cid, $gid, $dt1, $dt2, $acl, $cp = FALSE, $algn = FALSE)
    {
            $nomLine = $this->rapport_nom_ligne_sql();

        
        if ($cp === '' AND $algn === '') {
            $rows = $this->query_etat(
                "SELECT ctp.tamponcod, p.code_passager, p.code_ticket, cl.nom_client, cl.prenom_client, cl.contact_client, {$nomLine['select']}, p.datep_create, h.heure, pr.dateheure_prog FROM tamponcode ctp
                JOIN passager p ON p.code_passager = ctp.tamponcod
                JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                LEFT JOIN non_passager np ON np.code_non_pass = ctp.tamponcod 
                JOIN client cl ON p.id_client_pass = cl.id_client
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN heures h ON lh.heure_identif = h.id_heure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = $cid
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND ex.code_gaexp = '$gid'
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND ar.roleattribut = '$acl'
                ORDER BY datep_create ASC")->result(); return $this->normalize_ticket_prix_rows($rows);        }
        elseif($algn === '')
        {
            $rows = $this->query_etat("SELECT ctp.tamponcod, p.code_passager, p.code_ticket, cl.nom_client, cl.prenom_client, cl.contact_client, {$nomLine['select']}, p.datep_create, h.heure, pr.dateheure_prog FROM tamponcode ctp
                JOIN passager p ON p.code_passager = ctp.tamponcod
                JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                LEFT JOIN non_passager np ON np.code_non_pass = ctp.tamponcod 
                JOIN client cl ON p.id_client_pass = cl.id_client
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN heures h ON lh.heure_identif = h.id_heure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = $cid
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND ex.code_gaexp = '$gid'
                AND dest.id_compaga = '$cp'
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND ar.roleattribut = '$acl'
                ORDER BY datep_create ASC")->result(); return $this->normalize_ticket_prix_rows($rows);        }
            $rows = $this->query_etat(
                "SELECT ctp.tamponcod, p.code_passager, p.code_ticket, cl.nom_client, cl.prenom_client, cl.contact_client, {$nomLine['select']}, p.datep_create, h.heure, pr.dateheure_prog FROM tamponcode ctp
                JOIN passager p ON p.code_passager = ctp.tamponcod
                JOIN sousgare sg ON p.departclient_idgare = sg.idsousgare 
                LEFT JOIN non_passager np ON np.code_non_pass = ctp.tamponcod 
                JOIN client cl ON p.id_client_pass = cl.id_client
                JOIN attributions_role ar ON p.idcptuser = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN gares g ON ul.guser = g.idengare
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN heures h ON lh.heure_identif = h.id_heure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = $cid
                AND p.datep_create >= '$dt1' AND p.datep_create < DATE_ADD('$dt2', INTERVAL 1 DAY)
                AND ex.code_gaexp = '$gid'
                AND p.prixvente IS NOT NULL
                AND COALESCE(p.statut_confirme, '') NOT IN ('confirm','catconfirm','confirmcarte')
                AND p.statut_code = 'vendu'
                AND ar.roleattribut = '$acl'
                AND dest.id_compaga = '$cp'
                AND COALESCE(NULLIF(TRIM(p.ident_ligne_vendu), ''), lg.ident_ligne) = '$algn'
                ORDER BY datep_create ASC")->result(); return $this->normalize_ticket_prix_rows($rows);    }
}
    /** Passager_model.php **/
    /** application/models/Passager_model.php **/
