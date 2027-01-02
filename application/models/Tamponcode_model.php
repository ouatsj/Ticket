<?php defined('BASEPATH') OR exit('No direct script access allowed');

    class Tamponcode_model extends CI_Model
    {
        protected $table = 'tamponcode';

        /** Dernier tamponcod effectivement réservé. */
        public $last_tamponcod = null;

        /**
         * Un retour reste confirmable pendant 30 jours après la date de vente,
         * y compris quand ces 30 jours traversent le 1er janvier.
         */
        const RETOUR_CONFIRM_JOURS = 30;
        
        public function __construct()
        {
            parent::__construct();
        }

        public function exists($tamponcod)
        {
            $tamponcod = trim((string) $tamponcod);
            if ($tamponcod === '') {
                return false;
            }
            return (int) $this->db->where('tamponcod', $tamponcod)
                ->count_all_results($this->table) > 0;
        }

        /** True si un passager utilise déjà ce code comme code_passager. */
        public function is_linked($tamponcod)
        {
            $tamponcod = trim((string) $tamponcod);
            if ($tamponcod === '') {
                return false;
            }
            $code = $this->db->escape($tamponcod);
            $n = (int) $this->db->query(
                "SELECT COUNT(*) AS n FROM passager WHERE code_passager = {$code}"
            )->row()->n;
            return $n > 0;
        }

        /** Code libre : réutilise un orphelin, sinon suffixe R1, R2… */
        public function allocate($preferred)
        {
            $preferred = trim((string) $preferred);
            if ($preferred === '') {
                $preferred = 'P' . date('ymdHis') . mt_rand(10, 99);
            }

            $code = $preferred;
            for ($i = 0; $i < 40; $i++) {
                if (!$this->exists($code)) {
                    return $code;
                }
                if (!$this->is_linked($code)) {
                    return $code;
                }
                $code = $preferred . 'R' . ($i + 1);
            }

            return $preferred . 'R' . substr(str_replace('.', '', uniqid('', true)), -8);
        }

        /**
         * Réserve un tamponcod unique.
         *
         * @param string $preferred
         * @param string|null $tamponcodtr
         * @return string
         */
        public function reserve($preferred, $tamponcodtr = null)
        {
            $code = $this->allocate($preferred);
            $this->last_tamponcod = $code;

            $row = array('tamponcod' => $code);
            if ($tamponcodtr !== null && $tamponcodtr !== '') {
                $row['tamponcodtr'] = $tamponcodtr;
            }

            if ($this->exists($code)) {
                if ($tamponcodtr !== null && $tamponcodtr !== '') {
                    $this->db->where('tamponcod', $code)
                        ->update($this->table, array('tamponcodtr' => $tamponcodtr));
                }
                return $code;
            }

            $ok = $this->db->insert($this->table, $row);
            if (!$ok) {
                $code = $this->allocate($preferred . 'R' . mt_rand(100, 999));
                $this->last_tamponcod = $code;
                $row['tamponcod'] = $code;
                if (!$this->exists($code)) {
                    $this->db->insert($this->table, $row);
                } elseif ($tamponcodtr !== null && $tamponcodtr !== '') {
                    $this->db->where('tamponcod', $code)
                        ->update($this->table, array('tamponcodtr' => $tamponcodtr));
                }
            }

            return $code;
        }
        
        public function create(array $data)
        {
            $preferred = isset($data['tamponcod']) ? $data['tamponcod'] : '';
            $tr = isset($data['tamponcodtr']) ? $data['tamponcodtr'] : null;
            $code = $this->reserve($preferred, $tr);
            $data['tamponcod'] = $code;
            return $code;
        }
            
                
        public function update($tamponcod, array $data)
        {
            return $this->db->where('tamponcod', $tamponcod)
            ->update($this->table, $data);
        }

        public function del($id)
        {
            return $this->db->where('tamponcod', $id)->delete($this->table);
        }


        /**
         * Collision code_ticket (ex. même mmjj+compteur d’une année sur l’autre) :
         * garde le passager le plus récent, archive les plus anciens (actif_pas / tampon).
         *
         * @param string $code_ticket
         * @return int nombre d’anciens archivés
         */
        public function archive_older_code_ticket_duplicates($code_ticket)
        {
            $code_ticket = trim((string) $code_ticket);
            if ($code_ticket === '') {
                return 0;
            }
            $codeEsc = $this->db->escape($code_ticket);
            $rows = $this->db->query(
                "SELECT p.code_passager, p.datep_create, p.date_emis, p.createpas_at
                 FROM passager p
                 WHERE BINARY p.code_ticket = {$codeEsc}
                 AND p.actif_pas = 0
                 AND p.code_ticket != 'R'
                 ORDER BY p.datep_create DESC, p.date_emis DESC, p.createpas_at DESC, p.code_passager DESC"
            )->result();
            if (count($rows) < 2) {
                return 0;
            }
            $keep = $rows[0]->code_passager;
            $archived = 0;
            for ($i = 1; $i < count($rows); $i++) {
                $old = (string) $rows[$i]->code_passager;
                if ($old === '' || $old === $keep) {
                    continue;
                }
                // Même journée de vente (transit multi-jambes) : ne pas archiver.
                if ((string) $rows[$i]->datep_create === (string) $rows[0]->datep_create) {
                    continue;
                }
                $this->db->where('code_passager', $old)
                    ->where('code_ticket', $code_ticket)
                    ->update('passager', array(
                        'actif_pas' => 1,
                        'is_valdtick' => 1,
                    ));
                $this->db->where('tamponcod', $old)
                    ->update($this->table, array('actif_tamp' => 1));
                $archived++;
            }
            return $archived;
        }

        //verif reprog

        public function verifirep($cid, $code)
        {
                $gid = $this->session->agent->guser;
                $encour = date("Y");
                $this->archive_older_code_ticket_duplicates($code);
                return $this->db->query("SELECT * FROM tamponcode ctp
                    JOIN passager p ON p.code_passager = ctp.tamponcod 
					LEFT JOIN non_passager np ON ctp.tamponcod = np.code_non_pass
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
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
                    AND BINARY p.code_ticket = '$code'
                    AND ex.code_gaexp = '$gid'
                    AND ctp.actif_tamp = 0
                    AND p.actif_pas = 0
                    AND (p.statut_reprog IS NULL OR p.statut_reprog = '' OR p.statut_reprog != 'repor')
                    AND BINARY ctp.tamponcod NOT IN (SELECT code_tick_tamp FROM report WHERE actifrep = 0)
                    ORDER BY p.datep_create DESC, pr.date_progr ASC, h.heure ASC, p.code_passager ASC
                    LIMIT 1")->row();
        }

        public function verifireptra($cid, $code)
        {
                $encour = date("Y");
                $cidEsc = $this->db->escape($cid);
                $codeEsc = $this->db->escape($code);
                // Collision année N / N+1 (même mmjj+compteur) : garder le récent.
                $this->archive_older_code_ticket_duplicates($code);
                // Compagnie ticket = arrivée (id_compaga), comme Passager_model — pas la cie départ.
                // non_passager : rattacher le retour confirmé via codeticket = code_ticket.
                // Récent d’abord (datep_create DESC), puis 1ʳᵉ jambe transit (date_progr ASC).
                return $this->db->query("SELECT
                    ctp.*,
                    p.*,
                    np.code_non_pass,
                    np.codeticket AS np_codeticket,
                    np.prixretour,
                    np.id_ligne_pass,
                    np.nom_ligne AS np_nom_ligne,
                    cl.nom_client, cl.prenom_client, cl.contact_client, cl.num_CNIB, cl.date_delivre, cl.lieu_delivre,
                    pr.code_progr, pr.date_progr, pr.typetarif, pr.categori, pr.gareidentif, pr.intervalle1, pr.intervalle2,
                    lh.id_ligneheure, lh.ligne_id, lh.heure_identif,
                    h.heure,
                    lg.ident_ligne, lg.nom_ligne, lg.gaexp_lg, lg.gadest_lg,
                    ex.nom_gaep, ga.nom_gadest,
                    ga.id_compaga,
                    ca.nom_compagnie AS nom_compagnie,
                    ca.cle_compagnie AS cle_compagnie_arrivee,
                    ex.id_compagd,
                    cd.nom_compagnie AS nom_compagnie_depart,
                    cd.cle_compagnie AS cle_compagnie_depart
                FROM tamponcode ctp
                    JOIN passager p ON p.code_passager = ctp.tamponcod
                    LEFT JOIN non_passager np ON BINARY np.codeticket = BINARY p.code_ticket
                        AND (np.actif_nonp = 0 OR np.actif_nonp IS NULL)
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest ga ON lg.gadest_lg = ga.code_gadest
                    JOIN compagnies ca ON ga.id_compaga = ca.cle_compagnie
                    JOIN compagnies cd ON ex.id_compagd = cd.cle_compagnie
                    JOIN entreprise e ON ca.id_entrep = e.id_entreprise
                    WHERE e.ekey = {$cidEsc}
                    AND BINARY p.code_ticket = {$codeEsc}
                    AND ctp.actif_tamp = 0
                    AND p.actif_pas = 0
                    AND (p.statut_reprog IS NULL OR p.statut_reprog = '' OR p.statut_reprog != 'repor')
                    AND BINARY ctp.tamponcod NOT IN (SELECT code_tick_tamp FROM report WHERE actifrep = 0)
                    ORDER BY p.datep_create DESC, pr.date_progr ASC, h.heure ASC, p.code_passager ASC
                    LIMIT 1")->row();
        }

        /**
         * Vente encore dans la fenêtre de confirmation, quel que soit le passage d’année.
         *
         * @param string $alias
         * @return string
         */
        protected function _sql_retour_dans_fenetre($alias = 'np')
        {
            $jours = (int) self::RETOUR_CONFIRM_JOURS;
            return " AND {$alias}.datevente >= DATE_SUB(CURDATE(), INTERVAL {$jours} DAY)"
                . " AND {$alias}.datevente <= CURDATE()";
        }

        /**
         * Confirmation rattachée à cette vente. Une confirmation antérieure
         * appartient à une réutilisation plus ancienne du même codeticket.
         *
         * @param string $alias
         * @return string
         */
        protected function _sql_retour_pas_encore_confirme($alias = 'np')
        {
            return " AND NOT EXISTS (
                    SELECT 1 FROM passager p
                    WHERE (
                        BINARY p.code_passager = BINARY {$alias}.code_non_pass
                        OR BINARY p.code_ticket = BINARY {$alias}.codeticket
                      )
                      AND p.actif_pas = 0
                      AND p.statut_confirme = 'confirm'
                      AND DATE(p.datep_create) >= {$alias}.datevente
                 )";
        }

        /**
         * Retour vendu (non_passager) pas encore confirmé → non reprogrammable.
         *
         * @param string $cid
         * @param string $code code ticket retour (codeticket)
         * @return object|null
         */
        public function verif_retour_non_confirme($cid, $code)
        {
            $code = trim((string) $code);
            if ($code === '') {
                return null;
            }
            $cidEsc = $this->db->escape($cid);
            $codeEsc = $this->db->escape($code);
            $fenetre = $this->_sql_retour_dans_fenetre('np');
            $pasConfirme = $this->_sql_retour_pas_encore_confirme('np');
            return $this->db->query(
                "SELECT np.codeticket, np.code_non_pass, np.prixretour, np.id_ligne_pass, np.nom_ligne
                 FROM non_passager np
                 JOIN lignes lg ON np.id_ligne_pass = lg.ident_ligne
                 JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                 JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                 JOIN entreprise e ON c.id_entrep = e.id_entreprise
                 WHERE e.ekey = {$cidEsc}
                 AND BINARY np.codeticket = {$codeEsc}
                 AND (np.actif_nonp = 0 OR np.actif_nonp IS NULL)
                 {$fenetre}
                 {$pasConfirme}
                 ORDER BY np.datevente DESC, np.creatednp_at DESC
                 LIMIT 1"
            )->row();
        }

        /**
         * Lookup confirmation unifiée : retour aller-retour non encore confirmé + client + OD.
         *
         * @param string $cid ekey
         * @param string $code codeticket retour
         * @return object|null
         */
        public function lookup_retour_confirm($cid, $code)
        {
            $code = trim((string) $code);
            if ($code === '') {
                return null;
            }
            $cidEsc = $this->db->escape($cid);
            $codeEsc = $this->db->escape($code);
            // 30 jours après la vente, y compris au passage d’année.
            // L’année civile seule masquait un retour de décembre dès le 1er janvier.
            $fenetre = $this->_sql_retour_dans_fenetre('np');
            $pasConfirme = $this->_sql_retour_pas_encore_confirme('np');
            return $this->db->query(
                "SELECT np.codeticket, np.code_non_pass, np.prixretour, np.id_ligne_pass, np.nom_ligne AS np_nom_ligne,
                        np.id_client_npass, np.cptus, np.sousgareidentif, np.datevente, np.creatednp_at,
                        cl.id_client, cl.nom_client, cl.prenom_client, cl.contact_client,
                        cl.num_CNIB, cl.date_delivre, cl.lieu_delivre, cl.type_client,
                        lg.ident_ligne, lg.nom_ligne, lg.gaexp_lg, lg.gadest_lg,
                        ex.id_villegd AS ville_depart_retour,
                        ex.code_gaexp AS gaexp_retour,
                        ga.code_gadest AS gadest_retour, ga.id_compaga, ga.id_villega AS ville_dest_retour,
                        ca.nom_compagnie AS nom_compagnie_arrivee
                 FROM non_passager np
                 JOIN lignes lg ON np.id_ligne_pass = lg.ident_ligne
                 JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                 JOIN gare_dest ga ON lg.gadest_lg = ga.code_gadest
                 JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                 JOIN compagnies ca ON ga.id_compaga = ca.cle_compagnie
                 JOIN entreprise e ON c.id_entrep = e.id_entreprise
                 LEFT JOIN client cl ON cl.id_client = np.id_client_npass
                 WHERE e.ekey = {$cidEsc}
                 AND BINARY np.codeticket = {$codeEsc}
                 AND (np.actif_nonp = 0 OR np.actif_nonp IS NULL)
                 {$fenetre}
                 {$pasConfirme}
                 ORDER BY np.datevente DESC, np.creatednp_at DESC, np.code_non_pass DESC
                 LIMIT 1"
            )->row();
        }

        /**
         * Dernière vente retour de ce code, même hors fenêtre ou déjà confirmée.
         * Sert à expliquer un refus de confirmation.
         *
         * @param string $cid ekey
         * @param string $code codeticket retour
         * @return object|null
         */
        public function fiche_retour_confirm($cid, $code)
        {
            $code = trim((string) $code);
            if ($code === '') {
                return null;
            }
            $cidEsc = $this->db->escape($cid);
            $codeEsc = $this->db->escape($code);
            $jours = (int) self::RETOUR_CONFIRM_JOURS;
            $row = $this->db->query(
                "SELECT np.codeticket, np.code_non_pass, np.datevente, np.actif_nonp,
                        CASE
                            WHEN np.datevente >= DATE_SUB(CURDATE(), INTERVAL {$jours} DAY)
                             AND np.datevente <= CURDATE()
                            THEN 1 ELSE 0
                        END AS dans_fenetre
                 FROM non_passager np
                 JOIN lignes lg ON np.id_ligne_pass = lg.ident_ligne
                 JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                 JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                 JOIN entreprise e ON c.id_entrep = e.id_entreprise
                 WHERE e.ekey = {$cidEsc}
                   AND BINARY np.codeticket = {$codeEsc}
                 ORDER BY np.datevente DESC, np.creatednp_at DESC, np.code_non_pass DESC
                 LIMIT 1"
            )->row();
            if (!$row) {
                return null;
            }
            $codeNpEsc = $this->db->escape($row->code_non_pass);
            $dateEsc = $this->db->escape($row->datevente);
            $conf = $this->db->query(
                "SELECT p.datep_create
                 FROM passager p
                 WHERE (
                        BINARY p.code_ticket = {$codeEsc}
                        OR BINARY p.code_passager = {$codeNpEsc}
                   )
                   AND p.actif_pas = 0
                   AND p.statut_confirme = 'confirm'
                   AND DATE(p.datep_create) >= {$dateEsc}
                 ORDER BY p.datep_create DESC
                 LIMIT 1"
            )->row();
            $row->date_confirmation = ($conf && !empty($conf->datep_create))
                ? (string) $conf->datep_create
                : '';
            return $row;
        }

        /**
         * Frères retour d’une même vente A/R transit.
         * Même client et même instant, plus les jambes décalées de quelques secondes
         * (réseau lent à l’enregistrement) si l’itinéraire se poursuit.
         * Chaîne ordonnée départ→arrivée (ex. BANFORA-BOBO puis BOBO-OUAGA).
         *
         * @return object[]
         */
        public function lookup_freres_retour_confirm($cid, $code)
        {
            $seed = $this->lookup_retour_confirm($cid, $code);
            if (!$seed || empty($seed->id_client_npass) || !isset($seed->creatednp_at)) {
                return $seed ? array($seed) : array();
            }
            $cidEsc = $this->db->escape($cid);
            $clientId = (int) $seed->id_client_npass;
            $created = (int) $seed->creatednp_at;
            $cptus = isset($seed->cptus) ? (int) $seed->cptus : 0;
            $dateEsc = $this->db->escape(isset($seed->datevente) ? $seed->datevente : '');
            $sgSql = '';
            if (isset($seed->sousgareidentif) && $seed->sousgareidentif !== null && $seed->sousgareidentif !== '') {
                $sgSql = ' AND np.sousgareidentif = ' . (int) $seed->sousgareidentif;
            }
            // 5 s entre deux jambes ; 15 s depuis le code saisi pour une chaîne lente.
            $ecartJambe = 5;
            $portee = 15;
            $fenetre = $this->_sql_retour_dans_fenetre('np');
            $pasConfirme = $this->_sql_retour_pas_encore_confirme('np');
            $rows = $this->db->query(
                "SELECT np.codeticket, np.code_non_pass, np.prixretour, np.id_ligne_pass, np.nom_ligne AS np_nom_ligne,
                        np.id_client_npass, np.cptus, np.sousgareidentif, np.datevente, np.creatednp_at,
                        cl.id_client, cl.nom_client, cl.prenom_client, cl.contact_client,
                        cl.num_CNIB, cl.date_delivre, cl.lieu_delivre, cl.type_client,
                        lg.ident_ligne, lg.nom_ligne, lg.gaexp_lg, lg.gadest_lg,
                        ex.id_villegd AS ville_depart_retour,
                        ex.code_gaexp AS gaexp_retour,
                        ga.code_gadest AS gadest_retour, ga.id_compaga, ga.id_villega AS ville_dest_retour,
                        ca.nom_compagnie AS nom_compagnie_arrivee
                 FROM non_passager np
                 JOIN lignes lg ON np.id_ligne_pass = lg.ident_ligne
                 JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                 JOIN gare_dest ga ON lg.gadest_lg = ga.code_gadest
                 JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                 JOIN compagnies ca ON ga.id_compaga = ca.cle_compagnie
                 JOIN entreprise e ON c.id_entrep = e.id_entreprise
                 LEFT JOIN client cl ON cl.id_client = np.id_client_npass
                 WHERE e.ekey = {$cidEsc}
                   AND np.id_client_npass = {$clientId}
                   AND (np.actif_nonp = 0 OR np.actif_nonp IS NULL)
                   {$fenetre}
                   AND (
                        np.creatednp_at = {$created}
                        OR (
                            np.datevente = {$dateEsc}
                            AND np.cptus = {$cptus}
                            {$sgSql}
                            AND ABS(np.creatednp_at - {$created}) <= {$portee}
                        )
                   )
                   {$pasConfirme}
                 ORDER BY np.code_non_pass ASC"
            )->result();
            if (count($rows) <= 1) {
                return $rows ? $rows : array($seed);
            }
            $rows = $this->_freres_elargir_ecart_reseau($rows, $created, $ecartJambe);
            if (count($rows) <= 1) {
                return $rows ? $rows : array($seed);
            }
            return $this->_ordonner_jambes_retour_aller($rows);
        }

        /**
         * Garde l’instant exact, puis ajoute les jambes à ±5 s dont la ville enchaîne.
         *
         * @param object[] $rows
         * @param int $created
         * @param int $ecartJambe
         * @return object[]
         */
        protected function _freres_elargir_ecart_reseau(array $rows, $created, $ecartJambe)
        {
            $created = (int) $created;
            $ecartJambe = (int) $ecartJambe;
            $groupe = array();
            $proches = array();
            foreach ($rows as $r) {
                if ((int) $r->creatednp_at === $created) {
                    $groupe[] = $r;
                } else {
                    $proches[] = $r;
                }
            }
            if (empty($groupe) && !empty($rows)) {
                $groupe[] = $rows[0];
            }
            $guard = 0;
            do {
                $ajoute = false;
                $guard++;
                foreach ($proches as $k => $r) {
                    $t = (int) $r->creatednp_at;
                    foreach ($groupe as $g) {
                        if (abs($t - (int) $g->creatednp_at) > $ecartJambe) {
                            continue;
                        }
                        if (!$this->_freres_villes_enchainees($g, $r)) {
                            continue;
                        }
                        $groupe[] = $r;
                        unset($proches[$k]);
                        $ajoute = true;
                        break;
                    }
                }
            } while ($ajoute && $guard < 8);

            return $groupe;
        }

        /**
         * Deux jambes s’enchaînent si l’arrivée de l’une est le départ de l’autre.
         *
         * @param object $a
         * @param object $b
         * @return bool
         */
        protected function _freres_villes_enchainees($a, $b)
        {
            $depA = isset($a->ville_depart_retour) ? (int) $a->ville_depart_retour : 0;
            $dstA = isset($a->ville_dest_retour) ? (int) $a->ville_dest_retour : 0;
            $depB = isset($b->ville_depart_retour) ? (int) $b->ville_depart_retour : 0;
            $dstB = isset($b->ville_dest_retour) ? (int) $b->ville_dest_retour : 0;
            if ($dstA > 0 && $dstA === $depB) {
                return true;
            }
            if ($dstB > 0 && $dstB === $depA) {
                return true;
            }
            return false;
        }

        /**
         * Ordonne les jambes aller par continuité de ville (départ → hub → terminus).
         *
         * @param object[] $rows
         * @return object[]
         */
        protected function _ordonner_jambes_retour_aller(array $rows)
        {
            if (count($rows) <= 1) {
                return $rows;
            }
            $byDep = array();
            $destVilles = array();
            foreach ($rows as $r) {
                $dep = isset($r->ville_depart_retour) ? (int) $r->ville_depart_retour : 0;
                $dst = isset($r->ville_dest_retour) ? (int) $r->ville_dest_retour : 0;
                if (!isset($byDep[$dep])) {
                    $byDep[$dep] = array();
                }
                $byDep[$dep][] = $r;
                if ($dst > 0) {
                    $destVilles[$dst] = true;
                }
            }
            $start = null;
            foreach ($rows as $r) {
                $dep = isset($r->ville_depart_retour) ? (int) $r->ville_depart_retour : 0;
                if ($dep > 0 && empty($destVilles[$dep])) {
                    $start = $r;
                    break;
                }
            }
            if (!$start) {
                $start = $rows[0];
            }
            $ordered = array($start);
            $used = array(spl_object_hash($start) => true);
            $guard = 0;
            while (count($ordered) < count($rows) && $guard < 8) {
                $guard++;
                $last = $ordered[count($ordered) - 1];
                $need = isset($last->ville_dest_retour) ? (int) $last->ville_dest_retour : -1;
                $next = null;
                if ($need > 0 && !empty($byDep[$need])) {
                    foreach ($byDep[$need] as $cand) {
                        $h = spl_object_hash($cand);
                        if (empty($used[$h])) {
                            $next = $cand;
                            break;
                        }
                    }
                }
                if (!$next) {
                    foreach ($rows as $cand) {
                        $h = spl_object_hash($cand);
                        if (empty($used[$h])) {
                            $next = $cand;
                            break;
                        }
                    }
                }
                if (!$next) {
                    break;
                }
                $ordered[] = $next;
                $used[spl_object_hash($next)] = true;
            }
            return $ordered;
        }

        public function verifirecu($cid, $gid, $code)
        {
                
            return $this->db->query("SELECT * FROM tamponcode ctp
                JOIN passager p ON p.code_passager = ctp.tamponcod 
                LEFT JOIN non_passager np ON ctp.tamponcod = np.code_non_pass
                JOIN client cl ON p.id_client_pass = cl.id_client
                JOIN programme pr ON p.code_pro = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN heures h ON lh.heure_identif = h.id_heure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND ex.code_gaexp = '$gid'
                AND BINARY p.code_ticket = '$code'
                AND ctp.recuactif = 0")->row();
        }

        public function verifirepadmin($cid, $code)
        {
                // Aligné sur verifireptra (même SELECT / JOINs) : lookup par tamponcod.
                // Pas de JOIN tarification obligatoire (sinon « Autre code » échoue hors tarif actif).
                // Pas de filtre gare ici : contrôle gare / any-gare dans Reprogrammes::lookup_unifie.
                $cidEsc = $this->db->escape($cid);
                $codeEsc = $this->db->escape(trim((string) $code));
                return $this->db->query("SELECT
                    ctp.*,
                    p.*,
                    np.code_non_pass,
                    np.codeticket AS np_codeticket,
                    np.prixretour,
                    np.id_ligne_pass,
                    np.nom_ligne AS np_nom_ligne,
                    cl.nom_client, cl.prenom_client, cl.contact_client, cl.num_CNIB, cl.date_delivre, cl.lieu_delivre,
                    pr.code_progr, pr.date_progr, pr.typetarif, pr.categori, pr.gareidentif, pr.intervalle1, pr.intervalle2,
                    lh.id_ligneheure, lh.ligne_id, lh.heure_identif,
                    h.heure,
                    lg.ident_ligne, lg.nom_ligne, lg.gaexp_lg, lg.gadest_lg,
                    ex.nom_gaep, ga.nom_gadest,
                    ga.id_compaga,
                    ca.nom_compagnie AS nom_compagnie,
                    ca.cle_compagnie AS cle_compagnie_arrivee,
                    ex.id_compagd,
                    cd.nom_compagnie AS nom_compagnie_depart,
                    cd.cle_compagnie AS cle_compagnie_depart
                FROM tamponcode ctp
                    JOIN passager p ON p.code_passager = ctp.tamponcod
                    LEFT JOIN non_passager np ON BINARY np.codeticket = BINARY p.code_ticket
                        AND (np.actif_nonp = 0 OR np.actif_nonp IS NULL)
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN programme pr ON p.code_pro = pr.code_progr
                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                    JOIN heures h ON lh.heure_identif = h.id_heure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                    JOIN tarifs t ON pr.typetarif = t.id_tarifs
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest ga ON lg.gadest_lg = ga.code_gadest
                    JOIN compagnies ca ON ga.id_compaga = ca.cle_compagnie
                    JOIN compagnies cd ON ex.id_compagd = cd.cle_compagnie
                    JOIN entreprise e ON ca.id_entrep = e.id_entreprise
                    WHERE e.ekey = {$cidEsc}
                    AND BINARY ctp.tamponcod = {$codeEsc}
                    AND ctp.actif_tamp = 0
                    AND p.actif_pas = 0
                    AND (p.statut_reprog IS NULL OR p.statut_reprog = '' OR p.statut_reprog != 'repor')
                    AND BINARY ctp.tamponcod NOT IN (SELECT code_tick_tamp FROM report WHERE actifrep = 0)")->row();
        }

        public function verifireprt($cid, $gid, $code, $u)
        {
                $tday = mdate("%Y-%m-%d", now('UTC'));

            return $this->db->query("SELECT * FROM tamponcode ctp
                JOIN passager p ON p.code_passager = ctp.tamponcod
                JOIN client cl ON p.id_client_pass = cl.id_client
                JOIN type_client tcl ON cl.type_client = tcl.nom_type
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
                AND BINARY p.code_ticket = '$code'
                AND ex.code_gaexp = '$gid'
                AND p.idcptuser = '$u'
                AND ctp.actif_tamp = 0
                AND p.datep_create = '$tday'
                AND p.actif_pas = 0")->result();
        }
        //verif confirmation
        public function verificonf($cid, $code)
        {

                return $this->db->query("SELECT * FROM tamponcode ctp
                    JOIN passager p ON p.code_passager = ctp.tamponcod 
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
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
                    AND p.code_ticket = '$code'
                    AND ctp.actif_tamp = 0
                    AND p.actif_pas = 0")->row();
        }

        public function verifconftran($cid, $code)
        {
            $gd = $this->session->agent->guser;
            
            return $this->db->query("SELECT * FROM tamponcode ctp
                JOIN non_passager np ON np.code_non_pass = ctp.tamponcod 
                JOIN client cl ON np.id_client_npass = cl.id_client
                JOIN type_client tcl ON cl.type_client = tcl.nom_type
                JOIN lignes lg ON np.id_ligne_pass = lg.ident_ligne 
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND BINARY np.codeticket = '$code'
                AND ctp.actif_tamp = 0
                AND BINARY np.codeticket NOT IN (SELECT code_ticket FROM passager WHERE actif_pas = 0)")->row();
        }
        public function verificdretour($cid, $code)
        {
            return $this->db->query("SELECT * FROM tamponcode ctp
            JOIN passager p ON p.code_passager = ctp.tamponcod 
            JOIN client cl ON p.id_client_pass = cl.id_client
            JOIN type_client tcl ON cl.type_client = tcl.nom_type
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
            AND p.code_passager = '$code'
            AND ctp.actif_tamp = 0
            AND p.actif_pas = 0")->row();
        }
        //verif confirmation carte
        public function verificarte($code)
        {
                return $this->db->query("SELECT * FROM carte_passager cv
                    JOIN client cl ON cv.idcarte_client = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    WHERE cv.num_carte = '$code'")->row();
        }
        
        public function verifirepgare($cid, $code)
        {
            $encour = date("Y");
                return $this->db->query("SELECT * FROM tamponcode ctp
                    JOIN passager p ON p.code_passager = ctp.tamponcod
					LEFT JOIN non_passager np ON ctp.tamponcod = np.code_non_pass
                    JOIN client cl ON p.id_client_pass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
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
                    OR BINARY p.code_ticket = '$code'
                    OR BINARY ctp.tamponcod = '$code'
                    AND ctp.actif_tamp = 0
                    AND p.actif_pas = 0
                    AND BINARY ctp.tamponcod NOT IN (SELECT code_tick_tamp FROM report WHERE actifrep = 0)")->row();
        }

        public function verifconf($cid, $code)
        {
            $gd = $this->session->agent->guser;
            $encour = date("Y");
                return $this->db->query("SELECT * FROM tamponcode ctp
                    JOIN non_passager np ON np.code_non_pass = ctp.tamponcod 
                    JOIN client cl ON np.id_client_npass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN lignes lg ON np.id_ligne_pass = lg.ident_ligne 
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND BINARY np.codeticket = '$code'
                    AND ctp.actif_tamp = 0
                    AND dest.idgaresdest = '$gd'
                    AND BINARY np.codeticket NOT IN (SELECT code_ticket FROM passager WHERE actif_pas = 0)")->row();
        }

        public function verifconfirme($cid, $code)
        {
            $gd = $this->session->agent->guser;
            $encour = date("Y");
                return $this->db->query("SELECT * FROM tamponcode ctp
                    JOIN non_passager np ON np.code_non_pass = ctp.tamponcod 
                    JOIN client cl ON np.id_client_npass = cl.id_client
                    JOIN type_client tcl ON cl.type_client = tcl.nom_type
                    JOIN lignes lg ON np.id_ligne_pass = lg.ident_ligne 
                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND BINARY ctp.tamponcod = '$code'
                    AND dest.idgaresdest = '$gd'
                    AND ctp.actif_tamp = 0
                    AND BINARY np.codeticket NOT IN (SELECT code_ticket FROM passager WHERE actif_pas = 0)")->row();
        }
    }
    /** Tamponcode_model.php **/
    /** application/models/Tamponcode_model.php **/
