<?php defined('BASEPATH') OR exit('No direct script access allowed');

    class Reprogrammes extends MY_Controller
    {
        public $property = array(
            'title' => 'Reprogrammation',
            'UPDATE_SUCCESS' => FALSE,
            'INSERT_SUCCESS' => FALSE,
        );
        public $company;
        public $reprogramme;
        
        public function __construct()
        {
            parent::__construct();
            setlocale(LC_TIME, 'fr_FR', 'fra');
            $this->property['pagetitle'] = utf8_encode(strftime("%d %b %G", now()));
        }

        /**
         * Admin + chef guichet : reprogrammation depuis n’importe quelle gare.
         */
        protected function _reprog_roles_any_gare()
        {
            $role = isset($this->session->agent->userole) ? (string) $this->session->agent->userole : '';
            return in_array($role, array('1', '2', '5', '15'), true);
        }

        /**
         * Codes gare liés à la vente / départ du ticket (pour contrôle d’accès).
         *
         * @param object $row
         * @return string[]
         */
        protected function _reprog_ticket_vente_gare_codes($row)
        {
            $codes = array();
            if (!empty($row->gareidentif)) {
                $codes[] = trim((string) $row->gareidentif);
            }
            if (!empty($row->gaexp_lg)) {
                $codes[] = trim((string) $row->gaexp_lg);
            }
            if (!empty($row->departclient_idgare)) {
                $sg = $this->db->query(
                    "SELECT gareprinceid FROM sousgare WHERE idsousgare = ? LIMIT 1",
                    array((int) $row->departclient_idgare)
                )->row();
                if ($sg && !empty($sg->gareprinceid)) {
                    $codes[] = trim((string) $sg->gareprinceid);
                }
            }
            $out = array();
            foreach ($codes as $c) {
                if ($c !== '' && !in_array($c, $out, true)) {
                    $out[] = $c;
                }
            }
            return $out;
        }

        /**
         * Code gare d’origine du ticket (1ʳᵉ jambe si transit).
         *
         * @param object $row
         * @return string
         */
        protected function _reprog_ticket_origine_code($row)
        {
            if (!$row || !is_object($row)) {
                return '';
            }
            if (!empty($row->gaexp_od)) {
                return trim((string) $row->gaexp_od);
            }
            if (!empty($row->jambes) && is_array($row->jambes)) {
                $first = $row->jambes[0];
                if (is_array($first) && !empty($first['gaexp_lg'])) {
                    return trim((string) $first['gaexp_lg']);
                }
            }
            // Gare de vente (ticket direct / escale) avant le seul code ligne.
            if (!empty($row->code_gaexp_vendu)) {
                return trim((string) $row->code_gaexp_vendu);
            }
            if (!empty($row->gaexp_lg)) {
                return trim((string) $row->gaexp_lg);
            }
            return '';
        }

        /**
         * Normalise un libellé de lieu pour comparaison (OUAGAESCAL ≈ OUAGA).
         *
         * @param string $lieu
         * @return string
         */
        protected function _reprog_lieu_canon($lieu)
        {
            $lieu = strtoupper(trim((string) $lieu));
            if ($lieu === '') {
                return '';
            }
            // Variantes courantes du même lieu physique.
            $lieu = preg_replace('/\s+/', '', $lieu);
            $lieu = preg_replace('/(ESCAL|ESCALE|GARE)$/', '', $lieu);
            return rtrim((string) $lieu, '_-');
        }

        /**
         * Code + lieu (nom sans suffixe compagnie) d’une gare de session ou d’un départ.
         *
         * @param string $gare code_gaexp ou idengare
         * @return array{code:string,lieu:string}
         */
        protected function _reprog_lieu_cle($gare)
        {
            if (!isset($this->m_programme)) {
                $this->load->model('Programme_model', 'm_programme');
            }
            $code = $this->m_programme->normalize_gareidentif($gare);
            if ($code === '') {
                return array('code' => '', 'lieu' => '');
            }
            $row = $this->db->query(
                'SELECT code_gaexp, nom_gaep FROM gare_exp WHERE code_gaexp = ? LIMIT 1',
                array($code)
            )->row();
            $outCode = ($row && !empty($row->code_gaexp)) ? trim((string) $row->code_gaexp) : $code;
            $nom = ($row && !empty($row->nom_gaep)) ? (string) $row->nom_gaep : '';
            // Fallback : gares hors gare_exp (ex. OUA45/OUA46 « OUAGA » multi-cie).
            if ($nom === '') {
                $g = $this->db->query(
                    'SELECT idengare, garenom FROM gares WHERE idengare = ? OR garenom = ? LIMIT 1',
                    array($code, $code)
                )->row();
                if ($g) {
                    if (!empty($g->idengare)) {
                        $outCode = trim((string) $g->idengare);
                    }
                    if (!empty($g->garenom)) {
                        $nom = (string) $g->garenom;
                    }
                }
            }
            $lieu = $this->_reprog_lieu_canon(
                $this->m_programme->strip_cie_suffix_php($nom)
            );
            return array('code' => strtoupper($outCode), 'lieu' => $lieu);
        }

        /**
         * Même origine : code identique, ou même lieu (BOB1 et BOB_VIP = Bobo).
         *
         * @param string $ticketGare
         * @param string $sessionGare
         * @return bool
         */
        protected function _reprog_meme_origine($ticketGare, $sessionGare)
        {
            $a = $this->_reprog_lieu_cle($ticketGare);
            $b = $this->_reprog_lieu_cle($sessionGare);
            if ($a['code'] !== '' && $b['code'] !== '' && $a['code'] === $b['code']) {
                return true;
            }
            return $a['lieu'] !== '' && $b['lieu'] !== '' && $a['lieu'] === $b['lieu'];
        }

        /**
         * Gare de la page ouverte (session guichet).
         *
         * @param string|null $override
         * @return string
         */
        protected function _reprog_session_gare_code($override = null)
        {
            $posted = trim((string) $this->input->get_post('gareconnect_code'));
            if ($posted !== '') {
                return $posted;
            }
            $gare = trim((string) $this->input->get_post('gare'));
            if ($gare !== '') {
                return $gare;
            }
            $over = trim((string) $override);
            if ($over !== '') {
                return $over;
            }
            $connect = trim((string) $this->input->get_post('gareconnect'));
            if ($connect !== '') {
                return $connect;
            }
            if (isset($this->session->agent->guser) && trim((string) $this->session->agent->guser) !== '') {
                return trim((string) $this->session->agent->guser);
            }
            return '';
        }

        /**
         * La gare de session doit être l’origine du ticket.
         *
         * @param object $row
         * @param string|null $sessionGareOverride
         * @return bool
         */
        protected function _reprog_may_reprog_ticket($row, $sessionGareOverride = null)
        {
            if (!$row) {
                return false;
            }
            // Override déjà résolu (ex. garde commit) : ne pas le réécraser par un POST stale.
            $over = trim((string) $sessionGareOverride);
            $session = ($over !== '')
                ? $over
                : $this->_reprog_session_gare_code();
            $origin = $this->_reprog_ticket_origine_code($row);
            return $this->_reprog_meme_origine($origin, $session);
        }

        /**
         * Refuse l’enregistrement si la gare ouverte n’est pas l’origine du ticket.
         */
        protected function _reprog_guard_gare_commit_or_refuse($gidc, $iduser, $sgid)
        {
            $session = $this->_reprog_session_gare_code($gidc);
            $ticket = trim((string) $this->input->post('codeclienttransit'));
            // Contre JSON_NUMERIC_CHECK legacy : 1118765E296 → "1.118765E+302".
            if ($ticket !== '' && (stripos($ticket, 'E+') !== false || stripos($ticket, 'E-') !== false)) {
                $fallback = trim((string) $this->input->post('code_lookup_unifie'));
                if ($fallback === '') {
                    $fallback = trim((string) $this->input->get_post('code'));
                }
                $ticket = ($fallback !== ''
                    && stripos($fallback, 'E+') === false
                    && stripos($fallback, 'E-') === false)
                    ? $fallback
                    : '';
            }
            $row = null;
            if ($ticket !== '' && isset($this->m_tamponcode)) {
                $row = $this->m_tamponcode->verifireptra($this->session->company->ekey, $ticket);
                if (!$row) {
                    $row = $this->m_tamponcode->verifirepadmin($this->session->company->ekey, $ticket);
                }
            }
            if ($row) {
                $row = $this->_reprog_enrich_transit_meta($row);
                $row = $this->_reprog_normalize_escale_od($row);
            }
            if ($row && $this->_reprog_may_reprog_ticket($row, $session)) {
                return true;
            }
            $msg = 'La reprogrammation se fait dans la gare d\'origine du ticket.';
            if ($ticket === '' || !$row) {
                $msg = 'Code ticket introuvable ou invalide pour la reprogrammation. '
                    . 'Revérifiez le code (évitez les codes du type 123E456 mal interprétés).';
            } else {
                $originCode = $this->_reprog_ticket_origine_code($row);
                $originMeta = $this->_reprog_lieu_cle($originCode);
                $sessionMeta = $this->_reprog_lieu_cle($session);
                $originLabel = $originMeta['lieu'] !== '' ? $originMeta['lieu'] : $originCode;
                $sessionLabel = $sessionMeta['lieu'] !== '' ? $sessionMeta['lieu']
                    : ($session !== '' ? $session : 'gare non détectée');
                $msg = 'La reprogrammation se fait dans la gare d\'origine du ticket'
                    . ' (origine : ' . $originLabel
                    . ' — vous êtes sur : ' . $sessionLabel . ').';
            }
            $this->_reprog_refuse_redirect($gidc, $iduser, $sgid, $msg);
            return false;
        }

        /**
         * Pré-contrôle siège (stock partagé, bloqués, quota).
         *
         * @param string $code_pro
         * @param int|string $num_siege
         * @return object|null
         */
        protected function _sale_siege_occupe_legacy($code_pro, $num_siege)
        {
            if (!isset($this->sale_svc)) {
                $this->load->library('sale_passager_service', null, 'sale_svc');
            }
            return $this->sale_svc->occupe_legacy_row($code_pro, $num_siege);
        }

        protected function _sale_sieges_sont_libres(array $pairs)
        {
            if (!isset($this->sale_svc)) {
                $this->load->library('sale_passager_service', null, 'sale_svc');
            }
            return $this->sale_svc->sieges_sont_vendables($pairs, array('allow_tampon' => true));
        }

        /**
         * Verrouille la ligne passager d’origine dans la transaction active
         * (anti double-clic concurrent) et vérifie qu’elle n’a pas déjà été reportée.
         */
        protected function _reprog_lock_origine_non_reporte($cdpa)
        {
            $code = trim((string) $cdpa);
            if ($code === '') {
                return true;
            }
            $row = $this->db->query(
                "SELECT statut_reprog FROM passager WHERE code_passager = ? LIMIT 1 FOR UPDATE",
                array($code)
            )->row();
            if ($row && isset($row->statut_reprog) && (string) $row->statut_reprog === 'repor') {
                return false;
            }
            return true;
        }

        /**
         * Vérifie de façon atomique (dans une transaction active) que chaque
         * couple (code_pro, num_siege) est libre avec verrou FOR UPDATE.
         */
        protected function _reprog_lock_and_check_sieges_libres(array $pairs)
        {
            foreach ($pairs as $pair) {
                if (!is_array($pair) || count($pair) < 2) {
                    return false;
                }
                $cp = trim((string) $pair[0]);
                $sg = trim((string) $pair[1]);
                if ($cp === '' || $sg === '') {
                    return false;
                }
                $busy = $this->db->query(
                    "SELECT code_passager FROM passager
                     WHERE code_pro = ? AND num_siege_categorie = ? AND IFNULL(actif_pas, 0) = 0
                     LIMIT 1 FOR UPDATE",
                    array($cp, $sg)
                )->row();
                if ($busy) {
                    return false;
                }
            }
            return $this->_sale_sieges_sont_libres($pairs);
        }

        /**
         * Génère un code_report unique garanti sans collision (COUNT + boucle).
         */
        protected function _reprog_next_code_report($reg, $usen, $iduser, $today)
        {
            $repors = $this->db->query(
                "SELECT COUNT(code_report) AS id FROM report r WHERE r.date = ?",
                array($today)
            )->row();
            $seq = ($repors ? (int) $repors->id : 0) + 1;
            $ymd = mdate('%y%m%d', now('UTC'));
            do {
                $codrep = $reg . $ymd . $seq . $usen . $iduser;
                $exists = $this->db->query(
                    "SELECT 1 FROM report WHERE code_report = ? LIMIT 1",
                    array($codrep)
                )->row();
                if (!$exists) {
                    return $codrep;
                }
                $seq++;
            } while ($seq < 1000000);
            return $reg . $ymd . uniqid() . $usen . $iduser;
        }

        /**
         * Génère un couple (code_passager, code_ticket) unique garanti sans collision.
         */
        protected function _reprog_next_passager_codes($gidc, $usen, $iduser, $today)
        {
            $passecompter = $this->db->query(
                "SELECT COUNT(code_passager) AS id FROM passager p
                 WHERE p.datep_create = ? AND p.idcptuser = ? AND p.code_ticket != 'R' AND p.statut_code = 'vendu'",
                array($today, $iduser)
            )->row();
            $passecompt = $this->db->query(
                "SELECT COUNT(code_passager) AS id FROM passager p WHERE p.datep_create = ?",
                array($today)
            )->row();
            $seqPas = ($passecompter ? (int) $passecompter->id : 0) + 1;
            $seqTck = ($passecompt ? (int) $passecompt->id : 0) + 1;
            $ymd = mdate('%y%m%d', now('UTC'));
            $md = mdate('%m%d', now('UTC'));

            do {
                $tampon = $ymd . $seqPas . $gidc . $usen . $iduser;
                $exP = $this->db->query(
                    "SELECT 1 FROM passager WHERE code_passager = ? LIMIT 1",
                    array($tampon)
                )->row();
                $exT = $exP ? true : (bool) $this->db->query(
                    "SELECT 1 FROM tamponcode WHERE tamponcod = ? LIMIT 1",
                    array($tampon)
                )->row();
                if (!$exP && !$exT) {
                    break;
                }
                $seqPas++;
            } while ($seqPas < 1000000);

            do {
                $cdtick = $md . $seqTck . $usen . $iduser;
                $exC = $this->db->query(
                    "SELECT 1 FROM passager WHERE BINARY code_ticket = ? LIMIT 1",
                    array($cdtick)
                )->row();
                if (!$exC) {
                    break;
                }
                $seqTck++;
            } while ($seqTck < 1000000);

            return array($tampon, $cdtick);
        }

        protected function _sale_siegepassager_json($code_pro, $num_siege)
        {
            if (!isset($this->sale_svc)) {
                $this->load->library('sale_passager_service', null, 'sale_svc');
            }
            return $this->sale_svc->siegepassager_payload($code_pro, $num_siege);
        }

        /**
         * Oriente un code_progr vers la ligne métier du segment (hub dérivé/suite).
         * Même logique que la vente (_sale_orient_transit_code_progr).
         *
         * @param string      $code_progr
         * @param string|null $ligne_id
         * @return string
         */
        protected function _reprog_orient_code_progr($code_progr, $ligne_id = null)
        {
            $code = trim((string) $code_progr);
            $ligne = trim((string) $ligne_id);
            if ($code === '' || $ligne === '') {
                return $code;
            }
            if (!isset($this->m_programme_correspondance)) {
                $this->load->model('Programme_correspondance_model', 'm_programme_correspondance');
            }
            return $this->m_programme_correspondance->orienter_code_progr_vers_ligne($code, $ligne);
        }

        /**
         * Ligne catalogue depuis un id_ligneheure (secours si POST sans ligne_id).
         *
         * @param string|int $id_ligneheure
         * @return string
         */
        protected function _reprog_ligne_from_id_lh($id_ligneheure)
        {
            $id = (int) $id_ligneheure;
            if ($id <= 0) {
                return '';
            }
            $row = $this->db->query(
                "SELECT ligne_id FROM ligne_heure WHERE id_ligneheure = ? LIMIT 1",
                array($id)
            )->row();
            return ($row && !empty($row->ligne_id)) ? trim((string) $row->ligne_id) : '';
        }

        /**
         * Après orientation : vérifie que le programme porte bien la ligne cible.
         *
         * @param string $code_progr
         * @param string $ligne_id
         * @return bool
         */
        protected function _reprog_code_matches_ligne($code_progr, $ligne_id)
        {
            $code = trim((string) $code_progr);
            $ligne = trim((string) $ligne_id);
            if ($code === '' || $ligne === '') {
                return $code !== '';
            }
            $row = $this->db->query(
                "SELECT lh.ligne_id FROM programme pr
                 JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                 WHERE pr.code_progr = ?
                 LIMIT 1",
                array($code)
            )->row();
            return $row && (string) $row->ligne_id === $ligne;
        }

        /**
         * Applique l’orientation hub sur une liste de programmes (seg_progs / miroir chemintr).
         *
         * @param array  $rows
         * @param string $ligne
         * @param string $ekey
         * @return array
         */
        protected function _reprog_orient_prog_rows($rows, $ligne, $ekey)
        {
            if (!is_array($rows) || empty($rows)) {
                return $rows;
            }
            $ligne = trim((string) $ligne);
            if ($ligne === '') {
                return $rows;
            }
            if (!isset($this->m_programme_correspondance)) {
                $this->load->model('Programme_correspondance_model', 'm_programme_correspondance');
            }
            foreach ($rows as $row) {
                if (!is_object($row) || empty($row->code_progr)) {
                    continue;
                }
                $oriented = $this->m_programme_correspondance->orienter_code_progr_vers_ligne(
                    $row->code_progr,
                    $ligne
                );
                if ($oriented === '' || $oriented === (string) $row->code_progr) {
                    continue;
                }
                $det = $this->m_programme_correspondance->prog_detail($ekey, $oriented);
                if (!$det) {
                    continue;
                }
                $row->code_progr = $oriented;
                if (isset($det->intervalle1)) {
                    $row->intervalle1 = $det->intervalle1;
                }
                if (isset($det->intervalle2)) {
                    $row->intervalle2 = $det->intervalle2;
                }
                if (isset($det->nom_ligne)) {
                    $row->nom_ligne = $det->nom_ligne;
                }
                if (isset($det->ligne_id)) {
                    $row->ident_ligne = $det->ligne_id;
                    $row->ligne_id = $det->ligne_id;
                }
                if (isset($det->id_ligneheure)) {
                    $row->id_ligneheure = $det->id_ligneheure;
                }
                if (isset($det->typetarif)) {
                    $row->typetarif = $det->typetarif;
                }
                if (isset($det->categori)) {
                    $row->categori = $det->categori;
                }
                if (!empty($row->id_ligneheure) && !empty($row->typetarif)) {
                    $px = $this->db->query(
                        "SELECT tf.prix FROM tarification tf
                         WHERE tf.ligne_heure_id = ?
                           AND tf.typetarif_id = ?
                           AND tf.actif_taf = 1
                         ORDER BY tf.typeclient_id ASC
                         LIMIT 1",
                        array($row->id_ligneheure, $row->typetarif)
                    )->row();
                    if ($px) {
                        $row->prix = $px->prix;
                    }
                }
            }
            return $rows;
        }

        /**
         * Oriente un segment POST et resynchronise id_lh / typetarif / prix.
         * @return bool false si ligne cible fournie mais code impossible à aligner
         */
        protected function _reprog_orient_seg_fields(array &$seg)
        {
            $ligne = isset($seg['ligne_id']) ? trim((string) $seg['ligne_id']) : '';
            if ($ligne === '' && !empty($seg['id_ligneheure'])) {
                $ligne = $this->_reprog_ligne_from_id_lh($seg['id_ligneheure']);
                $seg['ligne_id'] = $ligne;
            }
            if ($ligne === '') {
                return true;
            }
            $avant = $seg['code_progr'];
            $code = $this->_reprog_orient_code_progr($avant, $ligne);
            if ($code === '') {
                return false;
            }
            if (!$this->_reprog_code_matches_ligne($code, $ligne)) {
                return false;
            }
            $seg['code_progr'] = $code;
            if ($code !== $avant && !empty($seg['siege'])) {
                $this->db->where('codepro', $avant)
                    ->where('numsieg', $seg['siege'])
                    ->update('tampon_siege', array('codepro' => $code));
            }
            if (!isset($this->m_programme_correspondance)) {
                $this->load->model('Programme_correspondance_model', 'm_programme_correspondance');
            }
            $ekey = isset($this->session->company->ekey) ? (string) $this->session->company->ekey : '';
            $det = ($ekey !== '') ? $this->m_programme_correspondance->prog_detail($ekey, $code) : null;
            if ($det) {
                if (!empty($det->id_ligneheure)) {
                    $seg['id_ligneheure'] = (string) $det->id_ligneheure;
                }
                if (isset($det->typetarif) && trim((string) $det->typetarif) !== '') {
                    $seg['typetarif'] = (string) $det->typetarif;
                }
                if (!empty($det->nom_ligne)) {
                    $seg['nom_ligne'] = (string) $det->nom_ligne;
                }
                if ($seg['prix'] === '' && !empty($det->id_ligneheure) && !empty($det->typetarif)) {
                    $px = $this->db->query(
                        "SELECT tf.prix FROM tarification tf
                         WHERE tf.ligne_heure_id = ?
                           AND tf.typetarif_id = ?
                           AND tf.actif_taf = 1
                         ORDER BY tf.typeclient_id ASC
                         LIMIT 1",
                        array($det->id_ligneheure, $det->typetarif)
                    )->row();
                    if ($px) {
                        $seg['prix'] = $px->prix;
                    }
                }
            }
            return true;
        }

        /**
         * Oriente le code_pro direct (heuredeparttransit) vers idrpligntransit.
         * Met à jour $code et $idLh si besoin. @return bool
         *
         * Changement de compagnie (CMT→VIP…) : on conserve le programme choisi —
         * pas de remap hub vers la ligne d’origine (sinon cie figée à l’achat).
         */
        protected function _reprog_orient_direct_code(&$code, &$idLh)
        {
            $code = trim((string) $code);
            $idLh = trim((string) $idLh);

            $cieOrig = trim((string) $this->input->post('trid_compaga'));
            $cieCible = trim((string) $this->input->post('compgcftranst'));
            if ($cieOrig !== '' && $cieCible !== '' && (string) $cieOrig !== (string) $cieCible) {
                // Faire confiance au code_pro sélectionné ; resync idLh depuis ce code.
                $natLh = $this->_reprog_id_lh_of_code($code);
                if ($natLh !== '') {
                    $idLh = $natLh;
                }
                return true;
            }

            $ligne = trim((string) $this->input->post('idrpligntransit'));
            if ($ligne === '') {
                $ligne = $this->_reprog_ligne_from_id_lh($idLh);
            }
            // Si la ligne POST ne correspond pas au programme choisi, prioriser la ligne native
            // du code (évite remap VIP→CMT quand idrpligntransit est stale).
            $ligneNat = $this->_reprog_ligne_of_code($code);
            if ($ligneNat !== '' && $ligne !== '' && $ligneNat !== $ligne) {
                $ligne = $ligneNat;
            }
            if ($ligne === '' || $code === '') {
                return true;
            }
            $oriented = $this->_reprog_orient_code_progr($code, $ligne);
            if ($oriented === '' || !$this->_reprog_code_matches_ligne($oriented, $ligne)) {
                return false;
            }
            if ($oriented === $code) {
                return true;
            }
            $code = $oriented;
            if (!isset($this->m_programme_correspondance)) {
                $this->load->model('Programme_correspondance_model', 'm_programme_correspondance');
            }
            $ekey = isset($this->session->company->ekey) ? (string) $this->session->company->ekey : '';
            $det = ($ekey !== '') ? $this->m_programme_correspondance->prog_detail($ekey, $oriented) : null;
            if ($det && !empty($det->id_ligneheure)) {
                $idLh = (string) $det->id_ligneheure;
            }
            return true;
        }

        /**
         * id_ligneheure natif d'un programme.
         */
        protected function _reprog_id_lh_of_code($code_progr)
        {
            $code = trim((string) $code_progr);
            if ($code === '') {
                return '';
            }
            $row = $this->db->query(
                "SELECT pr.id_heur FROM programme pr WHERE pr.code_progr = ? LIMIT 1",
                array($code)
            )->row();
            return ($row && !empty($row->id_heur)) ? trim((string) $row->id_heur) : '';
        }

        /**
         * ligne_id native d'un programme.
         */
        protected function _reprog_ligne_of_code($code_progr)
        {
            $code = trim((string) $code_progr);
            if ($code === '') {
                return '';
            }
            $row = $this->db->query(
                "SELECT lh.ligne_id FROM programme pr
                 JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                 WHERE pr.code_progr = ?
                 LIMIT 1",
                array($code)
            )->row();
            return ($row && !empty($row->ligne_id)) ? trim((string) $row->ligne_id) : '';
        }

        /**
         * Nom de ligne catalogue d'un programme.
         */
        protected function _reprog_nom_ligne_of_code($code_progr)
        {
            $code = trim((string) $code_progr);
            if ($code === '') {
                return '';
            }
            $row = $this->db->query(
                "SELECT lg.nom_ligne FROM programme pr
                 JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                 JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                 WHERE pr.code_progr = ?
                 LIMIT 1",
                array($code)
            )->row();
            return ($row && !empty($row->nom_ligne)) ? trim((string) $row->nom_ligne) : '';
        }

        /**
         * Variantes multi-cie : OUAGA-BOBO ↔ OUAGA-BOBO_VIP / _CMT (même OD métier).
         */
        protected function _reprog_noms_ligne_equivalents($a, $b)
        {
            $a = trim((string) $a);
            $b = trim((string) $b);
            if ($a === '' || $b === '') {
                return $a === $b;
            }
            if (strcasecmp($a, $b) === 0) {
                return true;
            }
            $au = strtoupper($a);
            $bu = strtoupper($b);
            if (strpos($bu, $au . '_') === 0 || strpos($au, $bu . '_') === 0) {
                return true;
            }
            $strip = function ($n) {
                return preg_replace('/_(VIP|CMT|ORD|EXPRESS|STD)$/i', '', $n);
            };
            return strcasecmp($strip($au), $strip($bu)) === 0;
        }

        /**
         * P1 métier : interdiction de changer de produit hub (ex. Banfora ↔ Niangoloko).
         * La ligne commerciale du ticket est conservée (variantes _VIP/_CMT acceptées).
         *
         * @param string $code_progr
         * @param string $nomTicket
         * @return bool
         */
        protected function _reprog_assert_ligne_conservee($code_progr, $nomTicket)
        {
            $nomTicket = trim((string) $nomTicket);
            if ($nomTicket === '') {
                $nomTicket = trim((string) $this->input->post('repligntransit'));
            }
            if ($nomTicket === '') {
                return true;
            }
            $nomProg = $this->_reprog_nom_ligne_of_code($code_progr);
            if ($nomProg === '') {
                return true;
            }
            return $this->_reprog_noms_ligne_equivalents($nomProg, $nomTicket);
        }

        /**
         * Prix catalogue approximatif d'un programme (1er tarif actif).
         */
        protected function _reprog_prix_catalogue_code($code_progr)
        {
            $code = trim((string) $code_progr);
            if ($code === '') {
                return null;
            }
            $row = $this->db->query(
                "SELECT tf.prix FROM programme pr
                 JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                 JOIN tarification tf ON tf.ligne_heure_id = lh.id_ligneheure
                   AND tf.typetarif_id = pr.typetarif
                   AND tf.actif_taf = 1
                 WHERE pr.code_progr = ?
                 ORDER BY tf.typeclient_id ASC
                 LIMIT 1",
                array($code)
            )->row();
            return $row ? (float) $row->prix : null;
        }

        /**
         * P2 cas E : ticket sur principal hub mais prix ≈ dérivé/suite → aligner lookup
         * sur le tronçon cohérent (ligne + code suggéré) pour le report.
         *
         * Ne s’applique PAS aux tickets escale : le prix (ex. 19000 Bouaké) est un
         * tronçon tarifaire sur la ligne parent, pas un passage sur dérivé/suite hub
         * (sinon BOBO-ABIDJANCIT → BANFORA-ABIDJANCIT et l’UI propose 2 segments).
         */
        protected function _reprog_enrich_hub_cas_e($out)
        {
            if (!$out || !is_object($out) || !empty($out->est_transit)) {
                return $out;
            }
            // Escale = destination partielle sur la ligne parent : garder le nom_ligne parent.
            // Sinon prix escale (ex. 19000) paraît « plus proche » du suite hub (23000)
            // que du terminus (25000) → réécriture vers BANFORA-ABIDJANCIT → 2 segments.
            if (!empty($out->est_escale_vente)
                || (isset($out->id_escale_vente) && (int) $out->id_escale_vente > 0)
                || (isset($out->code_gadest_vente) && trim((string) $out->code_gadest_vente) !== '')
                || (isset($out->nom_dest_vente) && trim((string) $out->nom_dest_vente) !== '')
            ) {
                return $out;
            }
            $code = '';
            if (!empty($out->code_progr)) {
                $code = trim((string) $out->code_progr);
            } elseif (!empty($out->code_pro)) {
                $code = trim((string) $out->code_pro);
            }
            if ($code === '') {
                return $out;
            }
            if (!isset($this->m_programme_correspondance)) {
                $this->load->model('Programme_correspondance_model', 'm_programme_correspondance');
            }
            $lien = $this->m_programme_correspondance->get_by_any_code($code);
            if (!$lien || empty($lien->code_progr_principal)) {
                return $out;
            }
            $principal = trim((string) $lien->code_progr_principal);
            if ($code !== $principal) {
                return $out; // déjà sur dérivé/suite
            }
            $prixVente = isset($out->prixvente) ? (float) $out->prixvente : null;
            if ($prixVente === null || $prixVente <= 0) {
                return $out;
            }
            $prixPrinc = $this->_reprog_prix_catalogue_code($principal);
            $candidats = array();
            if (!empty($lien->code_progr_derive)) {
                $candidats['derive'] = trim((string) $lien->code_progr_derive);
            }
            if (!empty($lien->code_progr_suite)) {
                $candidats['suite'] = trim((string) $lien->code_progr_suite);
            }
            $bestCode = null;
            $bestRole = null;
            $bestDiff = null;
            foreach ($candidats as $role => $cCand) {
                $px = $this->_reprog_prix_catalogue_code($cCand);
                if ($px === null) {
                    continue;
                }
                $diff = abs($prixVente - $px);
                $diffPrinc = ($prixPrinc !== null) ? abs($prixVente - $prixPrinc) : null;
                // Prix vente plus proche du tronçon que du principal (ou égalité stricte tronçon).
                if ($diff <= 1 || ($diffPrinc !== null && $diff + 0.01 < $diffPrinc)) {
                    if ($bestDiff === null || $diff < $bestDiff) {
                        $bestDiff = $diff;
                        $bestCode = $cCand;
                        $bestRole = $role;
                    }
                }
            }
            if ($bestCode === null) {
                return $out;
            }
            $ekey = isset($this->session->company->ekey) ? (string) $this->session->company->ekey : '';
            $det = ($ekey !== '') ? $this->m_programme_correspondance->prog_detail($ekey, $bestCode) : null;
            if (!$det) {
                return $out;
            }
            $out->hub_cas_e = 1;
            $out->hub_cas_e_role = $bestRole;
            $out->hub_cas_e_from = $code;
            $out->code_progr_origine_hub = $code;
            $out->code_progr = $bestCode;
            $out->code_pro = $bestCode;
            if (!empty($det->nom_ligne)) {
                $out->nom_ligne = $det->nom_ligne;
                $out->hub_cas_e_nom_ligne = $det->nom_ligne;
            }
            if (!empty($det->ligne_id)) {
                $out->ident_ligne = $det->ligne_id;
                $out->ligne_id = $det->ligne_id;
            }
            if (!empty($det->id_ligneheure)) {
                $out->id_ligneheure = $det->id_ligneheure;
            }
            if (isset($det->typetarif)) {
                $out->typetarif = $det->typetarif;
            }
            $out->hub_cas_e_msg = 'Ticket réeligné sur le tronçon hub (« '
                . (isset($det->nom_ligne) ? $det->nom_ligne : $bestCode)
                . ' ») : le prix correspondait à ce segment, pas au principal.';
            return $out;
        }

        /**
         * Périmètre / jambe isolée retiré : toujours report global (OD des codes vérifiés).
         * Ignore toute valeur POST legacy de reprog_jambe_isolee.
         */
        protected function _reprog_apply_jambe_isolee_post()
        {
            $_POST['reprog_jambe_isolee'] = '0';
        }

        /**
         * Transit → départ direct unique : agrège les jambes vérifiées
         * (codes tickets, prix total, OD / destination finale) sur le billet unique.
         *
         * @return array champs passager à merger (peut être vide)
         */
        protected function _reprog_fields_transit_collapse_direct()
        {
            if ((string) $this->input->post('reprog_is_transit_ticket') !== '1') {
                return array();
            }
            $mode = strtolower(trim((string) $this->input->post('reprog_mode')));
            if ($mode === 'transit') {
                // Multi-segments : chaque jambe a déjà son prix / code.
                return array();
            }

            $nOrig = (int) $this->input->post('reprog_nbr_jambes_origine');
            if ($nOrig < 2) {
                $nOrig = 2;
            }
            if ($nOrig > 4) {
                $nOrig = 4;
            }

            // Collecte des passagers distincts (POST + fratrie tamponcodtr).
            $wanted = array(); // code_passager => code_ticket hint
            for ($i = 1; $i <= $nOrig; $i++) {
                $sfx = ($i === 1) ? '' : (($i === 2) ? '2' : (string) $i);
                $cdpa = trim((string) $this->input->post('passeridtransit' . $sfx));
                $cdpt = trim((string) $this->input->post('codeclienttransit' . $sfx));
                if ($cdpa === '' && $cdpt === '') {
                    continue;
                }
                $key = ($cdpa !== '') ? $cdpa : ('t:' . $cdpt);
                if (!isset($wanted[$key])) {
                    $wanted[$key] = array('passager' => $cdpa, 'ticket' => $cdpt);
                }
            }

            // Fratrie transit via tampon (source de vérité si POST incomplet / doublé).
            $tampTr = trim((string) $this->input->post('lgecodeticketstransit'));
            if ($tampTr === '') {
                $tampTr = trim((string) $this->input->post('codeticketsclienttransit'));
            }
            $principalTamp = trim((string) $this->input->post('codeticketsclienttransit'));
            if ($principalTamp !== '') {
                $trRow = $this->db->query(
                    "SELECT tamponcodtr FROM tamponcode
                     WHERE tamponcod = ?
                     LIMIT 1",
                    array($principalTamp)
                )->row();
                if ($trRow && !empty($trRow->tamponcodtr)) {
                    $tampTr = trim((string) $trRow->tamponcodtr);
                }
            }
            if ($tampTr !== '') {
                $sibs = $this->db->query(
                    "SELECT ctp.tamponcod, p.code_passager, p.code_ticket
                     FROM tamponcode ctp
                     JOIN passager p ON p.code_passager = ctp.tamponcod
                     WHERE ctp.tamponcodtr = ?
                       AND ctp.actif_tamp = 0
                       AND p.actif_pas = 0
                     ORDER BY p.code_passager ASC
                     LIMIT 4",
                    array($tampTr)
                )->result();
                foreach ($sibs as $sib) {
                    $pa = isset($sib->code_passager) ? trim((string) $sib->code_passager) : '';
                    if ($pa === '' || isset($wanted[$pa])) {
                        continue;
                    }
                    $wanted[$pa] = array(
                        'passager' => $pa,
                        'ticket' => isset($sib->code_ticket) ? trim((string) $sib->code_ticket) : '',
                    );
                }
            }

            $codes = array();
            $total = 0.0;
            $firstRow = null;
            $lastRow = null;
            $seenPassager = array();

            foreach ($wanted as $w) {
                $cdpa = isset($w['passager']) ? trim((string) $w['passager']) : '';
                $cdpt = isset($w['ticket']) ? trim((string) $w['ticket']) : '';
                if ($cdpa === '' && $cdpt === '') {
                    continue;
                }
                $row = null;
                if ($cdpa !== '' && $cdpt !== '') {
                    $row = $this->db->query(
                        "SELECT p.code_ticket, p.code_passager, p.prixvente,
                                lg.nom_ligne, lg.gaexp_lg, lg.gadest_lg, ga.nom_gadest,
                                ge.nom_gaep
                         FROM passager p
                         JOIN programme pr ON p.code_pro = pr.code_progr
                         JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                         JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                         JOIN gare_dest ga ON lg.gadest_lg = ga.code_gadest
                         JOIN gare_exp ge ON lg.gaexp_lg = ge.code_gaexp
                         WHERE p.code_passager = ?
                           AND BINARY p.code_ticket = ?
                         LIMIT 1",
                        array($cdpa, $cdpt)
                    )->row();
                }
                if (!$row && $cdpa !== '') {
                    $row = $this->db->query(
                        "SELECT p.code_ticket, p.code_passager, p.prixvente,
                                lg.nom_ligne, lg.gaexp_lg, lg.gadest_lg, ga.nom_gadest,
                                ge.nom_gaep
                         FROM passager p
                         JOIN programme pr ON p.code_pro = pr.code_progr
                         JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                         JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                         JOIN gare_dest ga ON lg.gadest_lg = ga.code_gadest
                         JOIN gare_exp ge ON lg.gaexp_lg = ge.code_gaexp
                         WHERE p.code_passager = ?
                         LIMIT 1",
                        array($cdpa)
                    )->row();
                }
                if (!$row && $cdpt !== '') {
                    $row = $this->db->query(
                        "SELECT p.code_ticket, p.code_passager, p.prixvente,
                                lg.nom_ligne, lg.gaexp_lg, lg.gadest_lg, ga.nom_gadest,
                                ge.nom_gaep
                         FROM passager p
                         JOIN programme pr ON p.code_pro = pr.code_progr
                         JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                         JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                         JOIN gare_dest ga ON lg.gadest_lg = ga.code_gadest
                         JOIN gare_exp ge ON lg.gaexp_lg = ge.code_gaexp
                         WHERE BINARY p.code_ticket = ?
                         LIMIT 1",
                        array($cdpt)
                    )->row();
                }
                if (!$row) {
                    // Ne jamais additionner prixventeunifie (souvent = total JS) comme prix d'une jambe.
                    continue;
                }
                $paKey = trim((string) $row->code_passager);
                if ($paKey !== '' && isset($seenPassager[$paKey])) {
                    continue;
                }
                if ($paKey !== '') {
                    $seenPassager[$paKey] = true;
                }
                if (!empty($row->code_ticket)) {
                    $codes[] = trim((string) $row->code_ticket);
                }
                if (isset($row->prixvente) && $row->prixvente !== null && $row->prixvente !== '') {
                    $total += (float) $row->prixvente;
                }
                if ($firstRow === null) {
                    $firstRow = $row;
                }
                $lastRow = $row;
            }

            // Dédupliquer codes en gardant l'ordre.
            $uniq = array();
            $codesClean = array();
            foreach ($codes as $c) {
                if ($c === '' || isset($uniq[$c])) {
                    continue;
                }
                $uniq[$c] = true;
                $codesClean[] = $c;
            }

            // Secours : total POST ref (JS) si lecture DB incomplète.
            if ($total <= 0) {
                $ref = $this->input->post('prixventeunifie_ref');
                if ($ref !== false && $ref !== null && trim((string) $ref) !== '') {
                    $total = (float) $ref;
                }
            }

            $fields = array();
            if ($total > 0) {
                $fields['prixvente'] = round($total, 2);
            }

            $hasItine = $this->db->query("SHOW COLUMNS FROM passager LIKE 'itinecode_vendu'")->num_rows() > 0;
            $hasLigneOd = $this->db->query("SHOW COLUMNS FROM passager LIKE 'lignetineraire_vendu'")->num_rows() > 0;
            if ($hasItine && count($codesClean) >= 1) {
                $fields['itinecode_vendu'] = implode('+', $codesClean);
            }
            if ($hasLigneOd) {
                $nomOd = trim((string) $this->input->post('repligntransit'));
                if ($nomOd === '' && $firstRow && $lastRow) {
                    if (!isset($this->m_programme)) {
                        $this->load->model('Programme_model', 'm_programme');
                    }
                    if (isset($this->m_programme)) {
                        $nomOd = $this->m_programme->composer_nom_ligne_od(
                            isset($firstRow->nom_ligne) ? $firstRow->nom_ligne : '',
                            isset($lastRow->nom_ligne) ? $lastRow->nom_ligne : ''
                        );
                    }
                }
                if ($nomOd === '' && $firstRow && $lastRow) {
                    $dep = isset($firstRow->nom_gaep) ? trim((string) $firstRow->nom_gaep) : '';
                    $arr = isset($lastRow->nom_gadest) ? trim((string) $lastRow->nom_gadest) : '';
                    if ($dep !== '' && $arr !== '') {
                        $nomOd = $dep . '-' . $arr;
                    }
                }
                if ($nomOd === '' && $lastRow && !empty($lastRow->nom_ligne)) {
                    $nomOd = trim((string) $lastRow->nom_ligne);
                }
                if ($nomOd !== '') {
                    $fields['lignetineraire_vendu'] = $nomOd;
                }
            }

            // Destination finale : escale préservée, sinon arrivée de la dernière jambe vérifiée.
            $escaleId = (int) $this->input->post('id_escale_vente_reprog');
            $hasNomDest = $this->db->query("SHOW COLUMNS FROM passager LIKE 'nom_dest_vente'")->num_rows() > 0;
            $hasCodeDest = $this->db->query("SHOW COLUMNS FROM passager LIKE 'code_gadest_vente'")->num_rows() > 0;
            if ($escaleId > 0) {
                $nomEsc = trim((string) $this->input->post('nom_dest_vente_reprog'));
                $codeEsc = trim((string) $this->input->post('code_gadest_vente_reprog'));
                if ($nomEsc !== '' && $hasNomDest) {
                    $fields['nom_dest_vente'] = $nomEsc;
                }
                if ($codeEsc !== '' && $hasCodeDest) {
                    $fields['code_gadest_vente'] = $codeEsc;
                }
                if ($this->db->query("SHOW COLUMNS FROM passager LIKE 'id_escale_vente'")->num_rows() > 0) {
                    $fields['id_escale_vente'] = $escaleId;
                }
            } elseif ($lastRow) {
                $nomFin = isset($lastRow->nom_gadest) ? trim((string) $lastRow->nom_gadest) : '';
                $codeFin = isset($lastRow->gadest_lg) ? trim((string) $lastRow->gadest_lg) : '';
                if ($nomFin === '') {
                    $nomFin = trim((string) $this->input->post('nom_dest_vente_reprog'));
                }
                if ($codeFin === '') {
                    $codeFin = trim((string) $this->input->post('code_gadest_vente_reprog'));
                }
                if ($nomFin !== '' && $hasNomDest) {
                    $fields['nom_dest_vente'] = $nomFin;
                }
                if ($codeFin !== '' && $hasCodeDest) {
                    $fields['code_gadest_vente'] = $codeFin;
                }
            }

            return $fields;
        }

        /**
         * True si le ticket a déjà été reprogrammé (report actif ou statut_reprog).
         *
         * @param string $tamponcod
         * @param string|null $code_passager
         * @param string|null $code_ticket
         * @return bool
         */
        protected function _reprog_deja_effectuee($tamponcod, $code_passager = null, $code_ticket = null)
        {
            $tamp = trim((string) $tamponcod);
            if ($tamp !== '') {
                $row = $this->db->query(
                    "SELECT COUNT(*) AS n FROM report
                     WHERE BINARY code_tick_tamp = " . $this->db->escape($tamp) . "
                     AND actifrep = 0"
                )->row();
                if ($row && (int) $row->n > 0) {
                    return true;
                }
                // Tampon = code_passager : bloquer aussi si statut déjà repor (jambes correspondance).
                $pasT = $this->db->query(
                    "SELECT statut_reprog FROM passager
                     WHERE code_passager = " . $this->db->escape($tamp) . "
                     LIMIT 1"
                )->row();
                if ($pasT && isset($pasT->statut_reprog) && (string) $pasT->statut_reprog === 'repor') {
                    return true;
                }
            }

            $cdpa = trim((string) $code_passager);
            $cdpt = trim((string) $code_ticket);
            if ($cdpa !== '' && $cdpt !== '') {
                $pas = $this->db->query(
                    "SELECT statut_reprog FROM passager
                     WHERE code_passager = " . $this->db->escape($cdpa) . "
                     AND BINARY code_ticket = " . $this->db->escape($cdpt) . "
                     LIMIT 1"
                )->row();
                if ($pas && isset($pas->statut_reprog) && (string) $pas->statut_reprog === 'repor') {
                    return true;
                }
            } elseif ($cdpa !== '') {
                $pas = $this->db->query(
                    "SELECT statut_reprog FROM passager
                     WHERE code_passager = " . $this->db->escape($cdpa) . "
                     LIMIT 1"
                )->row();
                if ($pas && isset($pas->statut_reprog) && (string) $pas->statut_reprog === 'repor') {
                    return true;
                }
            }

            return false;
        }

        /**
         * Refuse une 2ᵉ reprogrammation et renvoie à l’accueil sous-gare.
         * Comportement inchangé pour le report direct / contrôles gare.
         */
        protected function _reprog_refuse_redirect($gidc, $iduser, $sgid, $message = null)
        {
            if ($message === null || $message === '') {
                $message = 'Ce ticket a déjà été reprogrammé (une seule reprogrammation autorisée).';
            }
            if (isset($this->session) && method_exists($this->session, 'set_flashdata')) {
                $this->session->set_flashdata('reprog_error', $message);
            }
            redirect(
                'gares/' . $this->session->company->ekey
                . '/gTc/' . $gidc
                . '/compte/' . $iduser
                . '/' . $sgid
                . '/' . mdate('%d/%m/%Y', now('UTC'))
            );
        }

        /**
         * Refus multi-jambes uniquement : si le report vient d’être commit
         * (double-POST / 503), renvoyer vers l’impression de CE report.
         * Sinon refus classique vers l’accueil — sans toucher au report direct.
         */
        protected function _reprog_refuse_or_reprint_multiseg($gidc, $iduser, $sgid, $cdpa_old = null)
        {
            if ($cdpa_old === null) {
                $cdpa_old = $this->input->post('passeridtransit');
            }
            if ($this->_reprog_try_redirect_print_multi_recent($gidc, $iduser, $sgid, $cdpa_old)) {
                return;
            }
            $this->_reprog_refuse_redirect($gidc, $iduser, $sgid);
        }

        /**
         * Mémorise l’URL d’impression multi juste après commit (anti double-POST).
         */
        protected function _reprog_remember_print_url($url, $cdpa_old)
        {
            if (!isset($this->session) || !method_exists($this->session, 'set_userdata')) {
                return;
            }
            $this->session->set_userdata('reprog_print_pending', array(
                'url' => (string) $url,
                'at' => (int) now('UTC'),
                'old' => trim((string) $cdpa_old),
                'client' => trim((string) $this->input->post('client_idtransit')),
            ));
        }

        /**
         * Construit l’URL d’impression EPSON multi-jambes.
         */
        protected function _reprog_build_print_url_multiseg(array $created, $gidc, $iduser, $sgid)
        {
            $tf = isset($created[0]['typetarif']) ? $created[0]['typetarif'] : '1';
            $base = 'Historique_Passagers/';
            $tail = '/' . $gidc . '/' . $iduser . '/' . $sgid;
            $ek = $this->session->company->ekey;
            $n = count($created);
            if ($n === 2) {
                return $base . 'editpdfepsontrans/' . $ek
                    . '/' . $created[0]['tampon'] . '/' . $tf . '/' . $created[0]['id_ligneheure']
                    . '/' . $created[1]['tampon'] . '/' . $created[1]['id_ligneheure']
                    . $tail;
            }
            if ($n === 3) {
                return $base . 'editpdfepsontrans2/' . $ek
                    . '/' . $created[0]['tampon'] . '/' . $tf . '/' . $created[0]['id_ligneheure']
                    . '/' . $created[1]['tampon'] . '/' . $created[1]['id_ligneheure']
                    . '/' . $created[2]['tampon'] . '/' . $created[2]['id_ligneheure']
                    . $tail;
            }
            if ($n >= 4) {
                return $base . 'editpdfepsontrans3/' . $ek
                    . '/' . $created[0]['tampon'] . '/' . $tf . '/' . $created[0]['id_ligneheure']
                    . '/' . $created[1]['tampon'] . '/' . $created[1]['id_ligneheure']
                    . '/' . $created[2]['tampon'] . '/' . $created[2]['id_ligneheure']
                    . '/' . $created[3]['tampon'] . '/' . $created[3]['id_ligneheure']
                    . $tail;
            }
            return null;
        }

        /**
         * Récupération impression multi : uniquement le report lié au ticket d’origine
         * (session pending exacte, ou legs TR du même client &lt; 3 min).
         * @return bool true si redirect effectué
         */
        protected function _reprog_try_redirect_print_multi_recent($gidc, $iduser, $sgid, $cdpa_old = '')
        {
            $nowTs = (int) now('UTC');
            $cdpa_old = trim((string) $cdpa_old);
            $clientId = trim((string) $this->input->post('client_idtransit'));
            // Fenêtre courte : double-clic / retry immédiat uniquement.
            $maxAge = 180;

            if (isset($this->session) && method_exists($this->session, 'userdata')) {
                $pending = $this->session->userdata('reprog_print_pending');
                if (is_array($pending)
                    && !empty($pending['url'])
                    && isset($pending['at'])
                    && ($nowTs - (int) $pending['at']) <= $maxAge
                ) {
                    $pendingOld = isset($pending['old']) ? trim((string) $pending['old']) : '';
                    // Strict : même ticket d’origine (évite de réimprimer un autre report).
                    if ($cdpa_old !== '' && $pendingOld !== '' && $pendingOld === $cdpa_old) {
                        if (method_exists($this->session, 'unset_userdata')) {
                            $this->session->unset_userdata('reprog_print_pending');
                        }
                        if (function_exists('session_release_lock')) {
                            session_release_lock();
                        }
                        redirect($pending['url']);
                        return true;
                    }
                }
            }

            // Repli DB (ex. 503 après commit) : même agent + même client + multi TR récent.
            if ($cdpa_old === '' || $clientId === '' || $iduser === null || $iduser === '') {
                return false;
            }
            $usen = '';
            if (isset($this->session->agent->username)) {
                $usen = substr((string) $this->session->agent->username, 0, 1);
            }
            if ($usen === '') {
                return false;
            }
            $pref = mdate('%y%m%d', now('UTC')) . 'TR' . $usen . $iduser;
            $trRow = $this->db->query(
                "SELECT ctp.tamponcodtr
                 FROM tamponcode ctp
                 JOIN passager p ON p.code_passager = ctp.tamponcod
                 WHERE ctp.tamponcodtr LIKE " . $this->db->escape($pref . '%') . "
                 AND p.idcptuser = " . $this->db->escape($iduser) . "
                 AND p.id_client_pass = " . $this->db->escape($clientId) . "
                 AND p.statut_reprog = 'repor'
                 AND p.actif_pas = 0
                 AND p.createpas_at >= " . (int) ($nowTs - $maxAge) . "
                 ORDER BY p.createpas_at DESC
                 LIMIT 1"
            )->row();
            if (!$trRow || empty($trRow->tamponcodtr)) {
                return false;
            }
            $legs = $this->db->query(
                "SELECT ctp.tamponcod AS tampon, pr.typetarif, lh.id_ligneheure
                 FROM tamponcode ctp
                 JOIN passager p ON p.code_passager = ctp.tamponcod
                 JOIN programme pr ON p.code_pro = pr.code_progr
                 JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                 WHERE ctp.tamponcodtr = " . $this->db->escape($trRow->tamponcodtr) . "
                 AND p.actif_pas = 0
                 AND p.id_client_pass = " . $this->db->escape($clientId) . "
                 ORDER BY p.createpas_at ASC, ctp.tamponcod ASC"
            )->result_array();
            if (!is_array($legs) || count($legs) < 2) {
                return false;
            }
            $url = $this->_reprog_build_print_url_multiseg($legs, $gidc, $iduser, $sgid);
            if ($url === null || $url === '') {
                return false;
            }
            if (function_exists('session_release_lock')) {
                session_release_lock();
            }
            redirect($url);
            return true;
        }

        /**
         * Parse les segments transit postés par le modal unifié.
         * @return array|null|false null=pas multi, false=incomplet, array=OK
         */
        protected function _reprog_parse_multiseg()
        {
            $mode = strtolower(trim((string) $this->input->post('reprog_mode')));
            $n = (int) $this->input->post('reprog_nbr_seg');
            if ($mode !== 'transit' || $n < 2) {
                return null;
            }
            if ($n > 4) {
                $n = 4;
            }
            $segs = array();
            for ($i = 0; $i < $n; $i++) {
                $prog = trim((string) $this->input->post('reprog_seg_prog_' . $i));
                $siege = trim((string) $this->input->post('reprog_seg_siege_' . $i));
                if ($prog === '' || $siege === '' || strpos($prog, '/') === false) {
                    return false;
                }
                $parts = explode('/', $prog);
                $ligneId = trim((string) $this->input->post('reprog_seg_ligne_id_' . $i));
                $segs[] = array(
                    'code_progr' => isset($parts[0]) ? trim($parts[0]) : '',
                    'id_ligneheure' => isset($parts[1]) ? trim($parts[1]) : '',
                    'typetarif' => (isset($parts[2]) && $parts[2] !== '') ? trim($parts[2]) : '1',
                    'siege' => $siege,
                    'compaga' => trim((string) $this->input->post('reprog_seg_compaga_' . $i)),
                    'cat' => trim((string) $this->input->post('reprog_seg_cat_' . $i)),
                    'prix' => trim((string) $this->input->post('reprog_seg_prix_' . $i)),
                    'ligne_id' => $ligneId,
                );
                if ($segs[$i]['code_progr'] === '') {
                    return false;
                }
                // Hub : aligner code_pro sur la ligne du segment (dérivé/suite).
                if (!$this->_reprog_orient_seg_fields($segs[$i])) {
                    return false;
                }
            }
            return $segs;
        }

        /**
         * Billets nouvellement émis au report : hors encaissement agent (CA / arrêt).
         * 0 = à arrêter, 1 = arrêté, 2 = report gratuit (jamais facturé à l’agent).
         */
        const REPROG_STATUTVENTE_HORS_CA = 2;

        /**
         * Ticket transit N codes : traite les jambes d’origine 2..N (POST).
         * - Mode transit (nouvelle multi) : désactive (actif_pas) comme avant.
         *   La vente d’origine reste dans l’arrêt.
         * - Mode direct (collapse) : la vente est déjà sur la jambe conservée.
         *   Les autres jambes sortent du compte (statutvente=2, prix 0), siège libéré,
         *   ligne et tampon gardés pour l’historique.
         */
        protected function _reprog_invalidate_transit_leg2_if_needed()
        {
            if ((string) $this->input->post('reprog_is_transit_ticket') !== '1') {
                return;
            }

            $nOrig = (int) $this->input->post('reprog_nbr_jambes_origine');
            if ($nOrig < 2) {
                $nOrig = 2;
            }
            if ($nOrig > 4) {
                $nOrig = 4;
            }
            for ($i = 2; $i <= $nOrig; $i++) {
                $suffix = ($i === 2) ? '2' : (string) $i;
                $cdpa = $this->input->post('passeridtransit' . $suffix);
                $cdpt = $this->input->post('codeclienttransit' . $suffix);
                if (!$cdpa || !$cdpt) {
                    continue;
                }
                // Conserver prixvente et statutvente des jambes d’origine :
                // en Transit → Direct, la jambe 1 conserve son propre prix partiel,
                // donc écraser les jambes 2..N à prixvente=0 / statutvente=2 ferait
                // disparaître leur montant du CA, des états et de l’arrêt de compte.
                // actif_pas=1 + statut_reprog='repor' libère siège/embarquement tout
                // en gardant la vente comptabilisée (cf. arret_compte_complet_helper).
                $upd = array(
                    'num_siege_categorie' => null,
                    'actif_pas' => 1,
                    'statut_reprog' => 'repor',
                );
                $this->m_passager->update($cdpa, $cdpt, $upd);
                $tamp = $this->input->post('codeticketsclienttransit' . $suffix);
                if ($tamp) {
                    $this->m_tamponcode->update($tamp, array('actif_tamp' => 1));
                }
            }
        }

        /**
         * Résumé d’une jambe pour détection transit (lookup).
         */
        protected function _reprog_jambe_summary($row)
        {
            if (!$row || !is_object($row)) {
                return null;
            }
            $dest = '';
            if (function_exists('ticket_destination_label')) {
                $dest = ticket_destination_label($row, isset($row->gadest_lg) ? $row->gadest_lg : '');
            } else {
                $dest = !empty($row->nom_dest_vente) ? $row->nom_dest_vente
                    : (isset($row->gadest_lg) ? $row->gadest_lg : '');
            }
            return array(
                'code_ticket' => isset($row->code_ticket) ? (string) $row->code_ticket : '',
                'code_passager' => isset($row->code_passager) ? (string) $row->code_passager : '',
                'tamponcod' => isset($row->tamponcod) ? (string) $row->tamponcod : '',
                'gaexp_lg' => isset($row->gaexp_lg) ? (string) $row->gaexp_lg : '',
                'gadest_lg' => isset($row->gadest_lg) ? (string) $row->gadest_lg : '',
                'nom_gaep' => isset($row->nom_gaep) ? (string) $row->nom_gaep : '',
                'nom_gadest' => isset($row->nom_gadest) ? (string) $row->nom_gadest : '',
                'dest_affiche' => (string) $dest,
                'heure' => isset($row->heure) ? (string) $row->heure : '',
                'date_progr' => isset($row->date_progr) ? (string) $row->date_progr : '',
                'prixvente' => isset($row->prixvente) ? $row->prixvente : null,
                'nom_ligne' => isset($row->nom_ligne) ? (string) $row->nom_ligne : '',
                'nom_compagnie' => isset($row->nom_compagnie) ? (string) $row->nom_compagnie : '',
                'id_escale_vente' => isset($row->id_escale_vente) ? $row->id_escale_vente : null,
                'nom_dest_vente' => isset($row->nom_dest_vente) ? (string) $row->nom_dest_vente : '',
                'code_gadest_vente' => isset($row->code_gadest_vente) ? (string) $row->code_gadest_vente : '',
            );
        }

        /**
         * Enrichit un lookup : ticket retour confirmé (prixretour, flag, axe programme = retour).
         */
        protected function _reprog_enrich_retour_meta($out)
        {
            if (!$out || !is_object($out)) {
                return $out;
            }
            $out->est_retour = 0;
            $stat = isset($out->statut_confirme) ? trim((string) $out->statut_confirme) : '';
            $hasNp = !empty($out->np_codeticket) || !empty($out->prixretour) || !empty($out->code_non_pass);
            // Retour confirmé : passager confirmé rattaché à non_passager.codeticket.
            if ($stat === 'confirm' && $hasNp) {
                $out->est_retour = 1;
                $pv = isset($out->prixvente) ? trim((string) $out->prixvente) : '';
                $pr = isset($out->prixretour) ? trim((string) $out->prixretour) : '';
                if (($pv === '' || $pv === null) && $pr !== '') {
                    $out->prixvente = $out->prixretour;
                    $out->prix_source = 'prixretour';
                } else {
                    $out->prix_source = 'prixvente';
                }
                $out->axe_retour = (isset($out->gaexp_lg) ? $out->gaexp_lg : '')
                    . '-' . (isset($out->gadest_lg) ? $out->gadest_lg : '');
                $out->ligne_retour = isset($out->nom_ligne) ? (string) $out->nom_ligne : '';
            }
            return $out;
        }

        /**
         * Après lookup : détecte ticket transit via tamponcodtr et liste les jambes actives.
         */
        protected function _reprog_enrich_transit_meta($out)
        {
            if (!$out || !is_object($out)) {
                return $out;
            }
            $out->est_transit = 0;
            $out->nbr_jambes = 1;
            $out->jambes = array();
            $sum = $this->_reprog_jambe_summary($out);
            if ($sum) {
                $out->jambes[] = $sum;
            }

            $tr = isset($out->tamponcodtr) ? trim((string) $out->tamponcodtr) : '';
            if ($tr === '') {
                return $out;
            }

            $ek = $this->db->escape($this->session->company->ekey);
            $trEsc = $this->db->escape($tr);
            $retourSql = '';
            if (!empty($out->est_retour)) {
                // Retour confirmé transit : uniquement les jambes confirmées.
                $retourSql = " AND p.statut_confirme = 'confirm' ";
            }
            $rows = $this->db->query(
                "SELECT ctp.tamponcod, ctp.tamponcodtr,
                        p.code_passager, p.code_ticket, p.prixvente, p.id_escale_vente,
                        p.nom_dest_vente, p.code_gadest_vente, p.statut_confirme,
                        h.heure, pr.date_progr, lg.nom_ligne, lg.gaexp_lg, lg.gadest_lg,
                        ge.nom_gaep, ga.nom_gadest,
                        ca.nom_compagnie AS nom_compagnie
                 FROM tamponcode ctp
                 JOIN passager p ON p.code_passager = ctp.tamponcod
                 JOIN programme pr ON p.code_pro = pr.code_progr
                 JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                 JOIN heures h ON lh.heure_identif = h.id_heure
                 JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                 JOIN gare_exp ge ON lg.gaexp_lg = ge.code_gaexp
                 JOIN gare_dest ga ON lg.gadest_lg = ga.code_gadest
                 JOIN compagnies ca ON ga.id_compaga = ca.cle_compagnie
                 JOIN entreprise e ON ca.id_entrep = e.id_entreprise
                 WHERE e.ekey = {$ek}
                 AND ctp.tamponcodtr = {$trEsc}
                 AND ctp.actif_tamp = 0
                 AND p.actif_pas = 0
                 AND (p.statut_reprog IS NULL OR p.statut_reprog = '' OR p.statut_reprog != 'repor')
                 {$retourSql}
                 ORDER BY pr.date_progr ASC, h.heure ASC, p.code_passager ASC"
            )->result();

            if (count($rows) < 2) {
                return $out;
            }

            $out->est_transit = 1;
            $out->nbr_jambes = min(4, count($rows));
            $out->jambes = array();
            $n = 0;
            foreach ($rows as $r) {
                if ($n >= 4) {
                    break;
                }
                $js = $this->_reprog_jambe_summary($r);
                if ($js) {
                    $out->jambes[] = $js;
                    $n++;
                }
            }
            $out->nbr_jambes = count($out->jambes);

            // OD métier = noms de gares (BANFORA → OUAGA), pas les seuls codes BAN3/OUA2.
            // Ne jamais utiliser code_gadest_vente (escale) comme gadest.
            if ($out->nbr_jambes >= 2) {
                $first = $out->jambes[0];
                $last = $out->jambes[$out->nbr_jambes - 1];
                $gaOd = isset($first['gaexp_lg']) ? (string) $first['gaexp_lg'] : '';
                $gdOd = isset($last['gadest_lg']) ? (string) $last['gadest_lg'] : '';
                $nomDep = isset($first['nom_gaep']) ? trim((string) $first['nom_gaep']) : '';
                $nomArr = isset($last['nom_gadest']) ? trim((string) $last['nom_gadest']) : '';
                if (!isset($this->m_programme)) {
                    $this->load->model('Programme_model', 'm_programme');
                }
                // Nom de ligne : garder / résoudre le libellé catalogue (BOBO-ABIDJAN_CIT),
                // jamais coller « BOBO-ABIDJANCIT » depuis les noms de gares bruts.
                $nomParGares = '';
                if ($nomDep !== '' && $nomArr !== '') {
                    $nomParGares = $this->m_programme->normalize_nom_ligne_od(
                        $this->m_programme->strip_cie_suffix_php($nomDep)
                        . '-'
                        . $this->m_programme->strip_cie_suffix_php($nomArr)
                    );
                }
                $od = $this->m_programme->od_metier_globale(
                    $gaOd,
                    $gdOd,
                    $this->session->company->ekey,
                    isset($first['nom_ligne']) ? $first['nom_ligne'] : null,
                    isset($last['nom_ligne']) ? $last['nom_ligne'] : null
                );
                if ($nomParGares !== '') {
                    $resolved = $this->m_programme->resolve_nom_ligne_catalogue(
                        $nomParGares,
                        $this->session->company->ekey,
                        $gaOd,
                        $gdOd
                    );
                    $byNom = $this->m_programme->axes_par_nom_ligne(
                        $resolved !== '' ? $resolved : $nomParGares,
                        $this->session->company->ekey,
                        $gaOd,
                        $gdOd
                    );
                    if (empty($od['nom_ligne']) && $resolved !== '') {
                        $od['nom_ligne'] = $resolved;
                    } elseif (!empty($od['nom_ligne'])) {
                        // Aligner sur catalogue si composition foireuse (…ABIDJANCIT).
                        $canon = $this->m_programme->resolve_nom_ligne_catalogue(
                            $od['nom_ligne'],
                            $this->session->company->ekey,
                            $gaOd,
                            $gdOd
                        );
                        if ($canon !== '') {
                            $od['nom_ligne'] = $canon;
                        }
                    }
                    if (!empty($byNom)) {
                        $od['axes'] = $byNom;
                    }
                }
                $out->gaexp_od = $od['gaexp'];
                $out->gadest_od = $od['gadest'];
                $out->axe_od = $od['axe'];
                $out->nom_ligne_od = $od['nom_ligne'];
                $out->axes_od = $od['axes'];
                $depDisp = $this->m_programme->strip_cie_suffix_php($nomDep);
                $arrDisp = $this->m_programme->strip_cie_suffix_php($nomArr);
                $out->nom_gaep_od = $depDisp !== '' ? $depDisp : $nomDep;
                $out->nom_gadest_od = $arrDisp !== '' ? $arrDisp : $nomArr;
                if ($out->nom_gaep_od !== '' && $out->nom_gadest_od !== '') {
                    $ligneDisp = !empty($od['nom_ligne']) ? (string) $od['nom_ligne'] : '';
                    $out->direction_affiche = $out->nom_gaep_od . ' → ' . $out->nom_gadest_od
                        . ($ligneDisp !== '' ? (' — ' . $ligneDisp) : '')
                        . ' (transit ' . $out->nbr_jambes . ' jambes)';
                }
            }

            return $out;
        }

        /**
         * Ticket vendu à une escale : garder la ligne PARENT (ex. OUAGA-ABIDJAN_CIT),
         * jamais inventer une ligne « OUAGA-FEREKE_CIT » à partir du code escale.
         *
         * @param object $out
         * @return object
         */
        protected function _reprog_normalize_escale_od($out)
        {
            if (!$out || !is_object($out)) {
                return $out;
            }
            $idEsc = isset($out->id_escale_vente) ? (int) $out->id_escale_vente : 0;
            $codeEsc = isset($out->code_gadest_vente) ? trim((string) $out->code_gadest_vente) : '';
            $nomEsc = isset($out->nom_dest_vente) ? trim((string) $out->nom_dest_vente) : '';
            $hasEsc = ($idEsc > 0 || $codeEsc !== '' || $nomEsc !== '');
            $out->est_escale_vente = $hasEsc ? 1 : 0;
            if (!$hasEsc) {
                return $out;
            }

            if (!isset($this->m_itineraire_escale)) {
                $this->load->model('Itineraire_escale_model', 'm_itineraire_escale');
            }

            $parentNom = isset($out->nom_ligne) ? trim((string) $out->nom_ligne) : '';
            $parentGa = isset($out->gaexp_lg) ? trim((string) $out->gaexp_lg) : '';
            $parentGd = isset($out->gadest_lg) ? trim((string) $out->gadest_lg) : '';
            $parentIdent = isset($out->ident_ligne) ? trim((string) $out->ident_ligne)
                : (isset($out->ligne_id) ? trim((string) $out->ligne_id) : '');

            $escRow = null;
            $cid = isset($this->session->company->id_entreprise)
                ? (int) $this->session->company->id_entreprise
                : 0;
            if ($idEsc > 0 && $cid > 0) {
                $escRow = $this->m_itineraire_escale->get($cid, $idEsc);
            }
            if (!$escRow && $idEsc > 0) {
                $escRow = $this->db->query(
                    "SELECT ie.*, parent.nom_ligne AS nom_ligne_parent, parent.gaexp_lg,
                            parent.gadest_lg AS gadest_parent, parent.ident_ligne AS id_lignes
                     FROM itineraire_escales ie
                     JOIN lignes parent ON parent.ident_ligne = ie.id_lignes
                     WHERE ie.id_escale = ?
                     LIMIT 1",
                    array($idEsc)
                )->row();
            }

            if ($escRow) {
                if (!empty($escRow->nom_ligne_parent)) {
                    $parentNom = trim((string) $escRow->nom_ligne_parent);
                }
                if (!empty($escRow->gaexp_lg)) {
                    $parentGa = trim((string) $escRow->gaexp_lg);
                }
                if (!empty($escRow->gadest_parent)) {
                    $parentGd = trim((string) $escRow->gadest_parent);
                }
                if (!empty($escRow->id_lignes)) {
                    $parentIdent = trim((string) $escRow->id_lignes);
                }
                if ($codeEsc === '' && !empty($escRow->code_gadest)) {
                    $codeEsc = trim((string) $escRow->code_gadest);
                    $out->code_gadest_vente = $codeEsc;
                }
                if ($nomEsc === '' && !empty($escRow->nom_escale)) {
                    $nomEsc = trim((string) $escRow->nom_escale);
                    $out->nom_dest_vente = $nomEsc;
                }
                if ($idEsc <= 0 && !empty($escRow->id_escale)) {
                    $idEsc = (int) $escRow->id_escale;
                    $out->id_escale_vente = $idEsc;
                }
            }

            // Si nom_ligne a été réécrit façon ticket_axe_label (OUAGA-FEREKE_CIT),
            // le remplacer par le vrai parent quand on le connaît.
            if ($parentNom !== '' && $nomEsc !== '') {
                $fake = '';
                if (strpos($parentNom, '-') !== false) {
                    $parts = explode('-', $parentNom, 2);
                    $fake = trim($parts[0]) . '-' . $nomEsc;
                }
                $current = isset($out->nom_ligne) ? trim((string) $out->nom_ligne) : '';
                if ($fake !== '' && strcasecmp($current, $fake) === 0 && strcasecmp($current, $parentNom) !== 0) {
                    // current est le faux libellé escale — on restaure le parent ci-dessous.
                } elseif ($current !== '' && strcasecmp($current, $parentNom) !== 0
                    && stripos($current, $nomEsc) !== false
                    && stripos($parentNom, 'ABIDJAN') !== false
                ) {
                    // ex. current=OUAGA-FEREKE_CIT alors que parent=OUAGA-ABIDJAN_CIT
                }
            }

            if ($parentNom !== '') {
                $out->nom_ligne = $parentNom;
                $out->nom_ligne_parent = $parentNom;
            }
            if ($parentGa !== '') {
                $out->gaexp_lg = $parentGa;
            }
            if ($parentGd !== '') {
                $out->gadest_lg = $parentGd;
                // gadest_od doit rester le terminus parent, jamais le code escale.
                if (!empty($out->gadest_od) && $codeEsc !== ''
                    && strcasecmp(trim((string) $out->gadest_od), $codeEsc) === 0
                ) {
                    $out->gadest_od = $parentGd;
                }
                if (empty($out->gadest_od)) {
                    $out->gadest_od = $parentGd;
                }
            }
            if ($parentIdent !== '') {
                $out->ident_ligne = $parentIdent;
            }
            if (!empty($out->nom_ligne_od)) {
                $odNom = trim((string) $out->nom_ligne_od);
                if ($nomEsc !== '' && stripos($odNom, $nomEsc) !== false
                    && $parentNom !== '' && strcasecmp($odNom, $parentNom) !== 0
                ) {
                    $out->nom_ligne_od = $parentNom;
                }
            }

            $destAff = $nomEsc !== '' ? $nomEsc : $codeEsc;
            if ($destAff === '' && function_exists('ticket_destination_label')) {
                $destAff = ticket_destination_label($out, $parentGd);
            }
            $out->dest_affiche = $destAff !== '' ? $destAff : (isset($out->dest_affiche) ? $out->dest_affiche : '');
            // Ne pas écraser une OD transit déjà calculée par noms de gares.
            if (empty($out->est_transit) || empty($out->direction_affiche)) {
                $out->direction_affiche = trim(
                    ($parentGa !== '' ? $parentGa : '—')
                    . ' → escale ' . ($destAff !== '' ? $destAff : '—')
                    . ($parentNom !== '' ? (' (ligne ' . $parentNom . ')') : '')
                );
            }

            return $out;
        }

        /**
         * Après report : rattacher l'escale déjà vendue au nouveau programme (destination ticket = escale),
         * avec repli sur le ticket d'origine en base si les champs POST escale sont vides,
         * et mise à jour de lignetineraire_vendu en {DEPART}-{ESCALE}.
         */
        protected function _reprog_apply_preserved_escale($code_passager, $code_ticket, $code_pro, $code_passager_origine = null)
        {
            $idEsc = (int) $this->input->post('id_escale_vente_reprog');
            $codeG = trim((string) $this->input->post('code_gadest_vente_reprog'));
            $nomD = trim((string) $this->input->post('nom_dest_vente_reprog'));

            // Repli fiable sur la ligne passager d'origine en base si le POST est vide.
            if ($idEsc <= 0 && $codeG === '' && $nomD === '') {
                $srcCode = trim((string) ($code_passager_origine !== null && $code_passager_origine !== '' ? $code_passager_origine : $code_passager));
                if ($srcCode !== '') {
                    $srcRow = $this->db->query(
                        "SELECT id_escale_vente, code_gadest_vente, nom_dest_vente
                         FROM passager WHERE code_passager = ? LIMIT 1",
                        array($srcCode)
                    )->row();
                    if ($srcRow) {
                        $idEsc = isset($srcRow->id_escale_vente) ? (int) $srcRow->id_escale_vente : 0;
                        $codeG = isset($srcRow->code_gadest_vente) ? trim((string) $srcRow->code_gadest_vente) : '';
                        $nomD = isset($srcRow->nom_dest_vente) ? trim((string) $srcRow->nom_dest_vente) : '';
                    }
                }
            }

            if ($idEsc <= 0 && $codeG === '' && $nomD === '') {
                return;
            }
            if (!isset($this->sale_svc)) {
                $this->load->library('sale_passager_service', null, 'sale_svc');
            }
            $fields = $this->sale_svc->preserve_escale_on_programme(
                $code_pro,
                $idEsc,
                $codeG,
                $nomD,
                false
            );
            if (!empty($fields)) {
                // Mettre à jour lignetineraire_vendu avec l'escale (ex. BOBO-SIKASSO et non BOBO-BAMAKO).
                $escDestLabel = !empty($fields['nom_dest_vente']) ? trim((string) $fields['nom_dest_vente']) : $nomD;
                if ($escDestLabel !== '') {
                    $gaRow = $this->db->query(
                        "SELECT ex.nom_gaep
                         FROM programme pr
                         JOIN ligne_heure lh ON lh.id_ligneheure = pr.id_heur
                         JOIN lignes lg ON lg.ident_ligne = lh.ligne_id
                         JOIN gare_exp ex ON ex.code_gaexp = lg.gaexp_lg
                         WHERE pr.code_progr = ?
                         LIMIT 1",
                        array($code_pro)
                    )->row();
                    if ($gaRow && !empty($gaRow->nom_gaep)) {
                        $fields['lignetineraire_vendu'] = trim((string) $gaRow->nom_gaep) . '-' . $escDestLabel;
                    }
                }
                $this->m_passager->update($code_passager, $code_ticket, $fields);
            }
        }

        /**
         * Reprogrammation multi-correspondances : désactive l’ancien billet,
         * crée N passagers liés (tamponcodtr), imprime via editpdfepsontrans*.
         */
        protected function _reprog_commit_multiseg_epson(array $segs)
        {
            $today = mdate('%Y-%m-%d', now('UTC'));
            $gidc = $this->input->post('gareconnect');
            $sgid = $this->input->post('sousgareconnect');
            $iduser = roleattribut_guard_post_hint($this->company->ekey);
            $usen = substr($this->session->agent->username, 0, 1);
            $reg = $gidc;

            $cdpa_old = $this->input->post('passeridtransit');
            $cdpt_old = $this->input->post('codeclienttransit');
            $client_id = $this->input->post('client_idtransit');
            $sgidtr = $this->input->post('departclientidgaretr');
            if ($sgidtr === null || $sgidtr === '') {
                $sgidtr = $sgid;
            }
            $prix_base = $this->input->post('prixventeunifie');
            if ($prix_base === null || $prix_base === false) {
                $prix_base = '';
            }
            // Reprogrammation gratuite : prix segments informatifs (impression), hors CA agent.
            // Guichetier autorisé sur correspondances sans égalité de somme.

            if ($this->_reprog_deja_effectuee($this->input->post('codeticketsclienttransit'), $cdpa_old, $cdpt_old)) {
                $this->_reprog_refuse_or_reprint_multiseg($gidc, $iduser, $sgid, $cdpa_old);
                return;
            }
            $is_tr_ticket = ((string) $this->input->post('reprog_is_transit_ticket') === '1');
            if ($is_tr_ticket) {
                $nOrigChk = (int) $this->input->post('reprog_nbr_jambes_origine');
                if ($nOrigChk < 2) {
                    $nOrigChk = 2;
                }
                if ($nOrigChk > 4) {
                    $nOrigChk = 4;
                }
                for ($ii = 2; $ii <= $nOrigChk; $ii++) {
                    $sfx = ($ii === 2) ? '2' : (string) $ii;
                    $cdpaX = $this->input->post('passeridtransit' . $sfx);
                    $cdptX = $this->input->post('codeclienttransit' . $sfx);
                    if ($cdpaX && $cdptX
                        && $this->_reprog_deja_effectuee(
                            $this->input->post('codeticketsclienttransit' . $sfx),
                            $cdpaX,
                            $cdptX
                        )
                    ) {
                        $this->_reprog_refuse_or_reprint_multiseg($gidc, $iduser, $sgid, $cdpa_old);
                        return;
                    }
                }
            }

            $pairs = array();
            foreach ($segs as $s) {
                $pairs[] = array($s['code_progr'], $s['siege']);
            }
            $this->db->trans_begin();
            if (!$this->_reprog_lock_origine_non_reporte($cdpa_old)) {
                $this->db->trans_rollback();
                $this->_reprog_refuse_or_reprint_multiseg($gidc, $iduser, $sgid, $cdpa_old);
                return;
            }
            if (!$this->_reprog_lock_and_check_sieges_libres($pairs)) {
                $this->db->trans_rollback();
                if (isset($this->session) && method_exists($this->session, 'set_flashdata')) {
                    $this->session->set_flashdata(
                        'reprog_error',
                        'Un ou plusieurs sièges de correspondance ne sont plus disponibles.'
                    );
                }
                redirect(
                    'gares/' . $this->session->company->ekey
                    . '/gTc/' . $gidc . '/compte/' . $iduser . '/' . $sgid . '/'
                    . mdate('%d/%m/%Y', now('UTC'))
                );
                return;
            }

            $codrep = $this->_reprog_next_code_report($reg, $usen, $iduser, $today);

            $tampo_pref = mdate('%y%m%d', now('UTC')) . 'TR' . $usen . $iduser;
            $tampo = $this->m_tamponcodetr->create(array('codtampon' => $tampo_pref));

            $this->m_passager->update($cdpa_old, $cdpt_old, array(
                'num_siege_categorie' => null,
                'actif_pas' => 1,
                'statut_reprog' => 'repor',
            ));
            $old_tamp = $this->input->post('codeticketsclienttransit');
            if ($old_tamp) {
                $this->m_tamponcode->update($old_tamp, array('actif_tamp' => 1));
            }
            // Jambes 2..N d’un ticket transit d’origine
            if ($is_tr_ticket) {
                $this->_reprog_invalidate_transit_leg2_if_needed();
            }

            $created = array();
            $escaleIdPost = (int) $this->input->post('id_escale_vente_reprog');
            $escaleCodePost = trim((string) $this->input->post('code_gadest_vente_reprog'));
            $escaleNomPost = trim((string) $this->input->post('nom_dest_vente_reprog'));
            $lastSegIdx = count($segs) - 1;
            $si = -1;
            foreach ($segs as $s) {
                $si++;
                list($tampon, $cdtick) = $this->_reprog_next_passager_codes($gidc, $usen, $iduser, $today);

                $this->m_tamponcode->create(array(
                    'tamponcod' => $tampon,
                    'tamponcodtr' => $tampo,
                ));

                $cat = $s['cat'];
                if ($cat === '') {
                    $meta = $this->m_programme->indexprog($this->session->company->ekey, $s['code_progr']);
                    if (!empty($meta) && isset($meta[0]->categori)) {
                        $cat = $meta[0]->categori;
                    }
                }
                // Chaque jambe conserve son prix programme ; la somme a été contrôlée (= ticket vérifié).
                $prix = ($s['prix'] !== '') ? $s['prix'] : $prix_base;

                if (!isset($this->sale_svc)) {
                    $this->load->library('sale_passager_service', null, 'sale_svc');
                }
                // Jambe 1 : SG ticket/guichet si compatible ; suite : SG du gaexp de la jambe.
                $sgLegPref = ($si === 0) ? $sgidtr : '';
                $sgLeg = $this->sale_svc->resolve_depart_sousgare($s['code_progr'], $sgLegPref);
                if ($sgLeg === '') {
                    $sgLeg = $sgidtr;
                }
                $quartLeg = $this->sale_svc->resolve_dest_quartier($s['code_progr'], 'Marche');
                if ($quartLeg === null || $quartLeg === '') {
                    $quartLeg = 'Marche';
                }

                $nomLigneSeg = trim((string) $this->_reprog_nom_ligne_of_code($s['code_progr']));
                $pas = array(
                    'code_passager' => $tampon,
                    'code_ticket' => $cdtick,
                    'idcptuser' => $iduser,
                    'id_client_pass' => $client_id,
                    'code_pro' => $s['code_progr'],
                    'departclient_idgare' => $sgLeg,
                    'num_siege_categorie' => $s['siege'],
                    'num_cat' => $cat,
                    'statut_reprog' => 'repor',
                    'statut_code' => 'vendu',
                    // Hors encaissement agent (report gratuit, même multi-compagnie).
                    'statutvente' => self::REPROG_STATUTVENTE_HORS_CA,
                    // Prix 0 : ne jamais gonfler vente / arrêt (ticket imprimé = GRATUIT).
                    'prixvente' => 0,
                    'quart' => $quartLeg,
                    'createpas_at' => now('UTC'),
                    'datep_create' => mdate('%Y-%m-%d', now('UTC')),
                );
                if ($nomLigneSeg !== '') {
                    $pas['lignetineraire_vendu'] = $nomLigneSeg;
                }
                $statConf = trim((string) $this->input->post('statconfirmtransit'));
                if ($statConf === 'confirm') {
                    $pas['statut_confirme'] = 'confirm';
                }
                $this->m_passager->create($pas);
                // Dernière jambe : préserver l'escale déjà vendue (POST ou repli billet d'origine + lignetineraire_vendu).
                if ($si === $lastSegIdx) {
                    $this->_reprog_apply_preserved_escale($tampon, $cdtick, $s['code_progr'], $cdpa_old);
                }

                $rowTs = $this->db->query(
                    "SELECT * FROM tampon_siege t WHERE t.codepro = "
                    . $this->db->escape($s['code_progr'])
                    . " AND t.numsieg = " . $this->db->escape($s['siege'])
                )->row();
                if ($rowTs && isset($rowTs->idtamp)) {
                    $this->m_tampon_siege->del($rowTs->idtamp, array(
                        'codepro' => $s['code_progr'],
                        'numsieg' => $s['siege'],
                    ));
                }

                $created[] = array(
                    'tampon' => $tampon,
                    'typetarif' => $s['typetarif'],
                    'id_ligneheure' => $s['id_ligneheure'],
                );
            }

            $this->m_report->create(array(
                'code_report' => $codrep,
                'code_tick_tamp' => $created[0]['tampon'],
                'idcpuserconect' => $iduser,
                'date' => mdate('%Y/%m/%d', now('UTC')),
            ));
            // Chaque jambe = non reprogrammable (report + statut_reprog déjà 'repor').
            for ($ri = 1; $ri < count($created); $ri++) {
                $this->m_report->create(array(
                    'code_report' => $codrep . 'S' . $ri,
                    'code_tick_tamp' => $created[$ri]['tampon'],
                    'idcpuserconect' => $iduser,
                    'date' => mdate('%Y/%m/%d', now('UTC')),
                ));
            }

            if ($this->db->trans_status() === FALSE) {
                $this->db->trans_rollback();
                if (isset($this->session) && method_exists($this->session, 'set_flashdata')) {
                    $this->session->set_flashdata(
                        'reprog_error',
                        'Erreur technique lors de l’enregistrement du report multi-segments. Aucune donnée n’a été modifiée.'
                    );
                }
                redirect(
                    'gares/' . $this->session->company->ekey
                    . '/gTc/' . $gidc . '/compte/' . $iduser . '/' . $sgid . '/'
                    . mdate('%d/%m/%Y', now('UTC'))
                );
                return;
            }
            $this->db->trans_commit();

            $this->property['UPDATE_SUCCESS'] = true;
            $printUrl = $this->_reprog_build_print_url_multiseg($created, $gidc, $iduser, $sgid);
            if ($printUrl === null || $printUrl === '') {
                if (isset($this->session) && method_exists($this->session, 'set_flashdata')) {
                    $this->session->set_flashdata(
                        'reprog_error',
                        'Report enregistré mais impression multi impossible (segments manquants).'
                    );
                }
                redirect(
                    'gares/' . $this->session->company->ekey
                    . '/gTc/' . $gidc . '/compte/' . $iduser . '/' . $sgid . '/'
                    . mdate('%d/%m/%Y', now('UTC'))
                );
                return;
            }
            // Double-clic / retry : le 2ᵉ POST pourra retrouver cette URL au lieu de l’accueil.
            $this->_reprog_remember_print_url($printUrl, $cdpa_old);
            if (function_exists('session_release_lock')) {
                session_release_lock();
            }
            redirect($printUrl);
        }

        /**
         *
         */

        /**
         * Programmes d’une correspondance (ligne + date) pour le modal reprog unifié.
         * GET /reprogrammes/seg_progs/{ligne}/{date}/{tarif?}
         */
        public function seg_progs($ligne, $date, $tarif = null)
        {
            $ekey = $this->session->company->ekey;
            session_release_lock();
            $ligne = rawurldecode((string) $ligne);
            $date = rawurldecode((string) $date);
            if ($tarif === null || $tarif === '' || $tarif === '0') {
                $tarif = $this->input->get('tarif');
            }
            if ($tarif === false || $tarif === null || trim((string) $tarif) === '') {
                $tarif = null;
            }
            $cie = $this->input->get('cie');
            if ($cie === false || $cie === null || trim((string) $cie) === '') {
                $cie = $this->input->get('compaga');
            }
            if ($cie === false || $cie === null || trim((string) $cie) === '') {
                $cie = null;
            }
            $gadest = $this->input->get('gadest');
            if ($gadest === false || $gadest === null || trim((string) $gadest) === '') {
                $gadest = null;
            }
            $rows = $this->m_programme->getch_seg_reprog($ekey, $ligne, $date, $tarif, null, $gadest, true);
            // Si filtre tarif trop strict → retenter sans tarif (multi-cie conservé).
            if (empty($rows) && $tarif !== null) {
                $rows = $this->m_programme->getch_seg_reprog($ekey, $ligne, $date, null, null, $gadest, true);
            }
            // Ne pas retenter sans destination : ça réintroduit des programmes hors sens.
            // Ne PAS réorienter tout le listing vers la ligne CMT demandée :
            // sinon les programmes VIP sont remappés vers CMT (cie figée).
            // Orientation hub unitaire : uniquement si une seule ligne_id dans le résultat.
            $ligneIds = array();
            foreach ($rows as $r) {
                if (is_object($r) && !empty($r->ident_ligne)) {
                    $ligneIds[trim((string) $r->ident_ligne)] = true;
                }
            }
            if (count($ligneIds) === 1 && isset($ligneIds[$ligne])) {
                $rows = $this->_reprog_orient_prog_rows($rows, $ligne, $ekey);
            }
            return $this->load->view('beagle/pages/_programme/json', array('json' => $rows));
        }

        public function siegdispo($cd)
        {
            $ekey = $this->session->company->ekey;
            session_release_lock();
            $outcd = $this->m_programme->indexprog($ekey, $cd);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $outcd));
        }

        public function siegepassager($d, $prog_id)
        {
            return $this->load->view('beagle/pages/_programme/json', array(
                'json' => $this->_sale_siegepassager_json($d, $prog_id),
            ), FALSE);
        }
        //information du client repro pour vendeuse
        public function adminverifcodecl($code)
        {
            $out = $this->m_tamponcode->verifirepadmin($this->session->company->ekey, $code);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $out));
        }

        public function verifcodecl($code)
        {
            session_release_lock();
            $out = $this->m_tamponcode->verifirep($this->session->company->ekey, $code);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $out));
        }

        public function verifcodetransit($code)
        {
            $outr = $this->m_tamponcode->verifireptra($this->session->company->ekey, $code);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $outr));
        }

        /**
         * Lookup unifié : code billet (tous) ou tamponcod (admin / chef seulement).
         * GET ?mode=ticket|tampon&code=...
         */
        public function lookup_unifie()
        {
            session_release_lock();
            $mode = strtolower(trim((string) $this->input->get_post('mode')));
            $code = trim((string) $this->input->get_post('code'));
            if ($code === '') {
                return $this->load->view('beagle/pages/_programme/json', array('json' => null));
            }

            $role = isset($this->session->agent->userole) ? (string) $this->session->agent->userole : '';
            $allow_tampon = in_array($role, array('1', '2', '5', '15'), true);

            if ($mode === 'tampon') {
                if (!$allow_tampon) {
                    return $this->output->set_status_header(403)
                        ->set_content_type('application/json')
                        ->set_output(json_encode(null));
                }
                // Admin/chef : lookup tampon sans filtre gare (garde any-gare ci-dessous).
                $out = $this->m_tamponcode->verifirepadmin($this->session->company->ekey, $code);
            } else {
                // Ticket : entreprise entière puis garde gare de vente.
                $out = $this->m_tamponcode->verifireptra($this->session->company->ekey, $code);
                // Code bis (ex. 7855-3835B) : résoudre la Nᵉ jambe du transit si pas encore en base.
                if (!$out) {
                    $out = $this->_reprog_lookup_code_bis($code);
                }
            }

            // Retour vendu mais pas encore confirmé → non reprogrammable.
            if (!$out && $mode !== 'tampon') {
                $npPending = $this->m_tamponcode->verif_retour_non_confirme(
                    $this->session->company->ekey,
                    $code
                );
                if ($npPending) {
                    return $this->load->view('beagle/pages/_programme/json', array(
                        'json' => array(
                            'ok' => false,
                            'error' => 'retour_non_confirme',
                            'reason' => 'Ce retour n’est pas encore confirmé. Confirmez-le avant de le reprogrammer.',
                        ),
                    ));
                }
            }

            if (!$out) {
                return $this->load->view('beagle/pages/_programme/json', array('json' => null));
            }
            if (is_object($out)) {
                $out->ok = true;
                // Préserver les codes alphanumériques (ex. 1118765E296) face à tout encodeur numérique.
                if (isset($out->code_ticket)) {
                    $out->code_ticket = (string) $out->code_ticket;
                }
                if (isset($out->code_passager)) {
                    $out->code_passager = (string) $out->code_passager;
                }
                if (isset($out->tamponcod)) {
                    $out->tamponcod = (string) $out->tamponcod;
                }
                $out = $this->_reprog_normalize_escale_od($out);
                if (empty($out->dest_affiche)) {
                    if (function_exists('ticket_destination_label')) {
                        $out->dest_affiche = ticket_destination_label($out, isset($out->gadest_lg) ? $out->gadest_lg : '');
                    } else {
                        $out->dest_affiche = !empty($out->nom_dest_vente) ? $out->nom_dest_vente : (isset($out->gadest_lg) ? $out->gadest_lg : '');
                    }
                }
                $out = $this->_reprog_enrich_retour_meta($out);
                $out = $this->_reprog_enrich_transit_meta($out);
                // Transit multi-jambes même code_ticket : ancrer l’identité sur la 1ʳᵉ jambe
                // (sinon verifireptra peut renvoyer la 2ᵉ et le JS refuse …B comme « même billet »).
                $out = $this->_reprog_anchor_first_jambe($out);
                // Re-normaliser après enrich transit (évite gadest_od = code escale).
                $out = $this->_reprog_normalize_escale_od($out);
                $out = $this->_reprog_ensure_nom_ligne($out);
                // P2 : principal hub + prix tronçon → aligner sur dérivé/suite avant listing.
                $out = $this->_reprog_enrich_hub_cas_e($out);
                if (!empty($out->hub_cas_e)) {
                    $out = $this->_reprog_ensure_nom_ligne($out);
                }
            }
            if (is_object($out) && !$this->_reprog_may_reprog_ticket($out)) {
                $originCode = $this->_reprog_ticket_origine_code($out);
                $originMeta = $this->_reprog_lieu_cle($originCode);
                $sessionCode = $this->_reprog_session_gare_code();
                $sessionMeta = $this->_reprog_lieu_cle($sessionCode);
                $originLabel = $originMeta['lieu'] !== '' ? $originMeta['lieu'] : $originCode;
                $sessionLabel = $sessionMeta['lieu'] !== '' ? $sessionMeta['lieu']
                    : ($sessionCode !== '' ? $sessionCode : 'gare non détectée');
                return $this->load->view('beagle/pages/_programme/json', array(
                    'json' => array(
                        'ok' => false,
                        'error' => 'gare_refuse',
                        'reason' => 'La reprogrammation se fait dans la gare d\'origine du ticket'
                            . ' (origine : ' . $originLabel
                            . ' — vous êtes sur : ' . $sessionLabel . ').',
                        'origin_gare' => $originCode,
                        'session_gare' => $sessionCode,
                    ),
                ));
            }

            return $this->load->view('beagle/pages/_programme/json', array('json' => $out));
        }

        /**
         * Si le lookup a touché une jambe N>1 alors que le code saisi est le code de base
         * (même code_ticket sur toutes les jambes), ré-ancre code_passager/tampon sur la 1ʳᵉ.
         *
         * @param object $out
         * @return object
         */
        protected function _reprog_anchor_first_jambe($out)
        {
            if (!$out || !is_object($out) || empty($out->est_transit) || empty($out->jambes[0])) {
                return $out;
            }
            $first = $out->jambes[0];
            $firstPass = isset($first['code_passager']) ? trim((string) $first['code_passager']) : '';
            $firstTamp = isset($first['tamponcod']) ? trim((string) $first['tamponcod']) : $firstPass;
            $firstTicket = isset($first['code_ticket']) ? trim((string) $first['code_ticket']) : '';
            $curPass = isset($out->code_passager) ? trim((string) $out->code_passager) : '';
            $curTicket = isset($out->code_ticket) ? trim((string) $out->code_ticket) : '';
            if ($firstPass === '' || strcasecmp($curPass, $firstPass) === 0) {
                return $out;
            }
            // Codes distincts par jambe (ex. 1113N15A158 + 1113N14A158) : ne pas ré-ancrer,
            // sinon le 2ᵉ code est renvoyé comme la 1ʳᵉ jambe → refus JS « même billet ».
            if ($curTicket !== '' && $firstTicket !== '' && strcasecmp($curTicket, $firstTicket) !== 0) {
                return $out;
            }
            // Lookup bis explicite (…B/C/D) : la jambe N est voulue.
            $lookupCode = trim((string) $this->input->get_post('code'));
            if (!function_exists('ticket_parse_code_leg')) {
                $this->load->helper('ticket_prix');
            }
            $parsed = function_exists('ticket_parse_code_leg') ? ticket_parse_code_leg($lookupCode) : null;
            if ($parsed && (int) $parsed['leg'] >= 2) {
                return $out;
            }
            $ekey = $this->session->company->ekey;
            $role = isset($this->session->agent->userole) ? (string) $this->session->agent->userole : '';
            $anchored = null;
            if (in_array($role, array('1', '2', '5', '15'), true) && $firstTamp !== '') {
                $anchored = $this->m_tamponcode->verifirepadmin($ekey, $firstTamp);
            }
            if (!$anchored && $firstPass !== '') {
                $anchored = $this->db->query(
                    "SELECT ctp.*, p.*,
                            cl.nom_client, cl.prenom_client, cl.contact_client, cl.num_CNIB, cl.date_delivre, cl.lieu_delivre,
                            pr.code_progr, pr.date_progr, pr.typetarif, pr.categori, pr.gareidentif,
                            h.heure, lg.ident_ligne, lg.nom_ligne, lg.gaexp_lg, lg.gadest_lg,
                            ex.nom_gaep, ga.nom_gadest, ga.id_compaga,
                            ca.nom_compagnie AS nom_compagnie
                     FROM tamponcode ctp
                     JOIN passager p ON p.code_passager = ctp.tamponcod
                     JOIN client cl ON p.id_client_pass = cl.id_client
                     JOIN programme pr ON p.code_pro = pr.code_progr
                     JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                     JOIN heures h ON lh.heure_identif = h.id_heure
                     JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                     JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                     JOIN gare_dest ga ON lg.gadest_lg = ga.code_gadest
                     JOIN compagnies ca ON ga.id_compaga = ca.cle_compagnie
                     JOIN entreprise e ON ca.id_entrep = e.id_entreprise
                     WHERE e.ekey = ?
                       AND p.code_passager = ?
                       AND ctp.actif_tamp = 0
                       AND p.actif_pas = 0
                     LIMIT 1",
                    array($ekey, $firstPass)
                )->row();
            }
            if (!$anchored) {
                // Au minimum aligner les clés d’identité pour le JS.
                $out->code_passager = $firstPass;
                if ($firstTamp !== '') {
                    $out->tamponcod = $firstTamp;
                }
                if (!empty($first['code_ticket'])) {
                    $out->code_ticket = $first['code_ticket'];
                }
                if (!empty($first['gaexp_lg'])) {
                    $out->gaexp_lg = $first['gaexp_lg'];
                }
                return $out;
            }
            // Conserver le meta transit déjà calculé.
            $anchored->ok = true;
            $anchored->est_transit = $out->est_transit;
            $anchored->nbr_jambes = $out->nbr_jambes;
            $anchored->jambes = $out->jambes;
            if (isset($out->gaexp_od)) {
                $anchored->gaexp_od = $out->gaexp_od;
            }
            if (isset($out->gadest_od)) {
                $anchored->gadest_od = $out->gadest_od;
            }
            if (isset($out->nom_ligne_od)) {
                $anchored->nom_ligne_od = $out->nom_ligne_od;
            }
            if (isset($out->nom_gaep_od)) {
                $anchored->nom_gaep_od = $out->nom_gaep_od;
            }
            if (isset($out->nom_gadest_od)) {
                $anchored->nom_gadest_od = $out->nom_gadest_od;
            }
            if (isset($out->direction_affiche)) {
                $anchored->direction_affiche = $out->direction_affiche;
            }
            if (isset($out->axe_od)) {
                $anchored->axe_od = $out->axe_od;
            }
            if (isset($out->axes_od)) {
                $anchored->axes_od = $out->axes_od;
            }
            if (isset($out->est_retour)) {
                $anchored->est_retour = $out->est_retour;
            }
            return $anchored;
        }

        /**
         * Résout un code ticket bis (suffixe B/C/D) vers la jambe transit correspondante.
         * Ex. 7855-3835B → 2ᵉ jambe du groupe tamponcodtr du ticket 7855-3835.
         *
         * @param string $code
         * @return object|null
         */
        protected function _reprog_lookup_code_bis($code)
        {
            if (!function_exists('ticket_parse_code_leg')) {
                $this->load->helper('ticket_prix');
            }
            $parsed = ticket_parse_code_leg($code);
            if (!$parsed || (int) $parsed['leg'] < 2) {
                return null;
            }
            $ekey = $this->session->company->ekey;
            $baseOut = $this->m_tamponcode->verifireptra($ekey, $parsed['base']);
            // BINARY : si casse différente (ex. S vs s), retenter sans BINARY.
            if (!$baseOut && $parsed['base'] !== '') {
                $baseOut = $this->db->query(
                    "SELECT ctp.*, p.*,
                            cl.nom_client, cl.prenom_client, cl.contact_client,
                            pr.code_progr, pr.date_progr, pr.typetarif, pr.categori, pr.gareidentif,
                            h.heure, lg.ident_ligne, lg.nom_ligne, lg.gaexp_lg, lg.gadest_lg,
                            ex.nom_gaep, ga.nom_gadest, ga.id_compaga,
                            ca.nom_compagnie AS nom_compagnie
                     FROM tamponcode ctp
                     JOIN passager p ON p.code_passager = ctp.tamponcod
                     JOIN client cl ON p.id_client_pass = cl.id_client
                     JOIN programme pr ON p.code_pro = pr.code_progr
                     JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                     JOIN heures h ON lh.heure_identif = h.id_heure
                     JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                     JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                     JOIN gare_dest ga ON lg.gadest_lg = ga.code_gadest
                     JOIN compagnies ca ON ga.id_compaga = ca.cle_compagnie
                     JOIN entreprise e ON ca.id_entrep = e.id_entreprise
                     WHERE e.ekey = ?
                       AND LOWER(p.code_ticket) = LOWER(?)
                       AND ctp.actif_tamp = 0
                       AND p.actif_pas = 0
                       AND (p.statut_reprog IS NULL OR p.statut_reprog = '' OR p.statut_reprog != 'repor')
                     ORDER BY p.datep_create DESC, pr.date_progr ASC, h.heure ASC, p.code_passager ASC
                     LIMIT 1",
                    array($ekey, $parsed['base'])
                )->row();
            }
            if (!$baseOut) {
                return null;
            }
            $baseOut = $this->_reprog_enrich_transit_meta($baseOut);
            $idx = ((int) $parsed['leg']) - 1;
            if (empty($baseOut->jambes) || !isset($baseOut->jambes[$idx])) {
                return null;
            }
            $jambe = $baseOut->jambes[$idx];
            $wantedBis = $parsed['base'] . $parsed['suffix']; // ex. 1112N18s41B
            // Si la jambe a déjà un code_ticket distinct (ex. …B), lookup direct.
            $ct = isset($jambe['code_ticket']) ? trim((string) $jambe['code_ticket']) : '';
            if ($ct !== '' && strcasecmp($ct, $parsed['base']) !== 0) {
                $direct = $this->m_tamponcode->verifireptra($ekey, $ct);
                if ($direct) {
                    return $direct;
                }
                // Code saisi = …B mais jambe déjà en …B (casse) : accepter.
                if (strcasecmp($ct, $wantedBis) === 0) {
                    $direct = $this->m_tamponcode->verifireptra($ekey, $wantedBis);
                    if ($direct) {
                        return $direct;
                    }
                }
            }
            // Sinon : même code_ticket partagé (direct→transit) → jambe via tampon, puis persister B.
            $tamp = isset($jambe['tamponcod']) ? trim((string) $jambe['tamponcod']) : '';
            if ($tamp === '' && !empty($jambe['code_passager'])) {
                $tamp = trim((string) $jambe['code_passager']);
            }
            if ($tamp === '') {
                return null;
            }
            $role = isset($this->session->agent->userole) ? (string) $this->session->agent->userole : '';
            $row = null;
            if (in_array($role, array('1', '2', '5', '15'), true)) {
                $row = $this->m_tamponcode->verifirepadmin($ekey, $tamp);
            }
            if (!$row) {
                // Fallback : même requête ticket mais filtrée sur code_passager de la jambe.
                $row = $this->db->query(
                    "SELECT ctp.*, p.*,
                            cl.nom_client, cl.prenom_client, cl.contact_client,
                            pr.code_progr, pr.date_progr, pr.typetarif, pr.categori, pr.gareidentif,
                            h.heure, lg.ident_ligne, lg.nom_ligne, lg.gaexp_lg, lg.gadest_lg,
                            ex.nom_gaep, ga.nom_gadest
                     FROM tamponcode ctp
                     JOIN passager p ON p.code_passager = ctp.tamponcod
                     JOIN client cl ON p.id_client_pass = cl.id_client
                     JOIN programme pr ON p.code_pro = pr.code_progr
                     JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                     JOIN heures h ON lh.heure_identif = h.id_heure
                     JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                     JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                     JOIN gare_dest ga ON lg.gadest_lg = ga.code_gadest
                     JOIN compagnies ca ON ga.id_compaga = ca.cle_compagnie
                     JOIN entreprise e ON ca.id_entrep = e.id_entreprise
                     WHERE e.ekey = ?
                       AND p.code_passager = ?
                       AND ctp.actif_tamp = 0
                       AND p.actif_pas = 0
                     LIMIT 1",
                    array($ekey, $tamp)
                )->row();
            }
            if (!$row) {
                return null;
            }
            // Règle métier : 2ᵉ code ressemble au 1ᵉʳ → on ajoute B (et on l’écrit en base).
            $this->_reprog_persist_shared_code_bis($row, $parsed['base'], $wantedBis);
            return $row;
        }

        /**
         * Ticket transit à code partagé : enregistre le suffixe B/C/D sur la jambe N
         * pour que le prochain lookup reconnaisse directement le 2ᵉ code.
         *
         * @param object $row
         * @param string $base
         * @param string $wantedBis
         */
        protected function _reprog_persist_shared_code_bis($row, $base, $wantedBis)
        {
            if (!$row || !is_object($row)) {
                return;
            }
            $base = trim((string) $base);
            $wantedBis = trim((string) $wantedBis);
            $cur = isset($row->code_ticket) ? trim((string) $row->code_ticket) : '';
            $pass = isset($row->code_passager) ? trim((string) $row->code_passager) : '';
            if ($base === '' || $wantedBis === '' || $pass === '' || $cur === '') {
                return;
            }
            // Déjà suffixé, ou code déjà distinct : ne rien écrire.
            if (strcasecmp($cur, $wantedBis) === 0 || strcasecmp($cur, $base) !== 0) {
                if (strcasecmp($cur, $wantedBis) === 0) {
                    $row->code_ticket = $wantedBis;
                }
                return;
            }
            // Collision : un autre passager a déjà ce code bis.
            $clash = $this->db->query(
                "SELECT code_passager FROM passager
                 WHERE BINARY code_ticket = ? AND code_passager != ? AND actif_pas = 0
                 LIMIT 1",
                array($wantedBis, $pass)
            )->row();
            if ($clash) {
                return;
            }
            $this->db->query(
                "UPDATE passager SET code_ticket = ?
                 WHERE code_passager = ? AND BINARY code_ticket = ? AND actif_pas = 0
                 LIMIT 1",
                array($wantedBis, $pass, $cur)
            );
            if ($this->db->affected_rows() > 0) {
                $row->code_ticket = $wantedBis;
            }
        }

        /**
         * Garantit un nom_ligne pour tous les cas de report (direct, transit, retour, escale).
         * Sans nom, le chargement des itinéraires est refusé côté heures/verifchemins.
         */
        protected function _reprog_ensure_nom_ligne($out)
        {
            if (!$out || !is_object($out)) {
                return $out;
            }
            if (!isset($this->m_programme)) {
                $this->load->model('Programme_model', 'm_programme');
            }

            $nom = isset($out->nom_ligne) ? trim((string) $out->nom_ligne) : '';
            if ($nom === '' && !empty($out->ligne_retour)) {
                $nom = trim((string) $out->ligne_retour);
            }
            if ($nom === '' && !empty($out->nom_ligne_od)) {
                $nom = trim((string) $out->nom_ligne_od);
            }
            if ($nom === '' && !empty($out->jambes) && is_array($out->jambes) && count($out->jambes) >= 2) {
                $first = $out->jambes[0];
                $last = $out->jambes[count($out->jambes) - 1];
                // Priorité : noms de gares normalisés, puis composition des noms de lignes.
                $nd = isset($first['nom_gaep']) ? trim((string) $first['nom_gaep']) : '';
                $na = isset($last['nom_gadest']) ? trim((string) $last['nom_gadest']) : '';
                if ($nd !== '' && $na !== '') {
                    $nom = $this->m_programme->normalize_nom_ligne_od(
                        $this->m_programme->strip_cie_suffix_php($nd)
                        . '-'
                        . $this->m_programme->strip_cie_suffix_php($na)
                    );
                }
                if ($nom === '') {
                    $nom = $this->m_programme->composer_nom_ligne_od(
                        isset($first['nom_ligne']) ? $first['nom_ligne'] : '',
                        isset($last['nom_ligne']) ? $last['nom_ligne'] : ''
                    );
                }
                $gaJ = isset($first['gaexp_lg']) ? (string) $first['gaexp_lg'] : '';
                $gdJ = isset($last['gadest_lg']) ? (string) $last['gadest_lg'] : '';
                if ($nom !== '') {
                    $canon = $this->m_programme->resolve_nom_ligne_catalogue(
                        $nom,
                        $this->session->company->ekey,
                        $gaJ !== '' ? $gaJ : null,
                        $gdJ !== '' ? $gdJ : null
                    );
                    if ($canon !== '') {
                        $nom = $canon;
                    }
                }
            }
            if ($nom === '') {
                $ga = !empty($out->gaexp_od) ? trim((string) $out->gaexp_od)
                    : (isset($out->gaexp_lg) ? trim((string) $out->gaexp_lg) : '');
                $gd = !empty($out->gadest_od) ? trim((string) $out->gadest_od)
                    : (isset($out->gadest_lg) ? trim((string) $out->gadest_lg) : '');
                // Escale : ne jamais résoudre OD avec le code escale (FER44) → fausse ligne.
                $codeEsc = isset($out->code_gadest_vente) ? trim((string) $out->code_gadest_vente) : '';
                if ($codeEsc !== '' && strcasecmp($gd, $codeEsc) === 0
                    && isset($out->gadest_lg) && trim((string) $out->gadest_lg) !== ''
                    && strcasecmp(trim((string) $out->gadest_lg), $codeEsc) !== 0
                ) {
                    $gd = trim((string) $out->gadest_lg);
                }
                if ($ga !== '' && $gd !== '' && ($codeEsc === '' || strcasecmp($gd, $codeEsc) !== 0)) {
                    $od = $this->m_programme->od_metier_globale(
                        $ga,
                        $gd,
                        $this->session->company->ekey
                    );
                    $nom = isset($od['nom_ligne']) ? trim((string) $od['nom_ligne']) : '';
                    if ($nom !== '' && empty($out->nom_ligne_od) && !empty($out->est_transit)) {
                        $out->nom_ligne_od = $nom;
                        if (!empty($od['axes'])) {
                            $out->axes_od = $od['axes'];
                        }
                    }
                }
            }
            // Ticket escale : préférer nom_ligne_parent si le nom courant ressemble à un faux axe escale.
            if (!empty($out->est_escale_vente) && !empty($out->nom_ligne_parent)) {
                $parent = trim((string) $out->nom_ligne_parent);
                $nomEsc = isset($out->nom_dest_vente) ? trim((string) $out->nom_dest_vente) : '';
                if ($parent !== '' && ($nom === '' || ($nomEsc !== '' && stripos($nom, $nomEsc) !== false && strcasecmp($nom, $parent) !== 0))) {
                    $nom = $parent;
                }
            }
            if ($nom !== '') {
                // Toujours tenter le libellé catalogue (évite BOBO-ABIDJANCIT en recherche).
                $gaR = !empty($out->gaexp_od) ? trim((string) $out->gaexp_od)
                    : (isset($out->gaexp_lg) ? trim((string) $out->gaexp_lg) : '');
                $gdR = !empty($out->gadest_od) ? trim((string) $out->gadest_od)
                    : (isset($out->gadest_lg) ? trim((string) $out->gadest_lg) : '');
                $canon = $this->m_programme->resolve_nom_ligne_catalogue(
                    $nom,
                    $this->session->company->ekey,
                    $gaR !== '' ? $gaR : null,
                    $gdR !== '' ? $gdR : null
                );
                if ($canon !== '') {
                    $nom = $canon;
                }
                $out->nom_ligne = $nom;
                if (!empty($out->est_transit) && (empty($out->nom_ligne_od) || trim((string) $out->nom_ligne_od) === '')) {
                    $out->nom_ligne_od = $nom;
                }
                if (!empty($out->est_retour) && (empty($out->ligne_retour) || trim((string) $out->ligne_retour) === '')) {
                    $out->ligne_retour = $nom;
                }
            }
            return $out;
        }

        /**
         * Heures unifiées même OD. GET id_escale= si ticket escale.
         * Report : toutes compagnies / tous prix — ancré sur la gare de report uniquement.
         * Exige nom_ligne (pas de recherche par codes seuls).
         */
        public function heures_unifie($gaexp, $gadest = '', $exclude = '')
        {
            session_release_lock();
            // Segment URL vide (ex. …/BOB1/OUA2/) → CI n’envoie pas le 3ᵉ arg.
            if ($exclude === null || $exclude === '' || $exclude === '-' || $exclude === '0') {
                $exclude = '';
            }
            $id_escale = (int) $this->input->get_post('id_escale');
            $gare = trim((string) $this->input->get_post('gare'));
            if ($gare === '') {
                $gare = trim((string) $this->input->get_post('gareconnect_code'));
            }
            if ($gare === '') {
                $gare = trim((string) $this->input->get_post('gareconnect'));
            }
            // Gare de départ métier = OD ticket si rien d’envoyé.
            if ($gare === '') {
                $gare = trim((string) $gaexp);
            }
            if ($gare !== '') {
                $gare = $this->m_programme->normalize_gareidentif($gare);
            }
            // Listing reprog : pas de filtre sous-gare (tous départs de la ville).
            $sg = null;
            $nom_ligne = trim((string) $this->input->get_post('nom_ligne'));
            if ($nom_ligne === '') {
                return $this->load->view('beagle/pages/_programme/json', array('json' => array()));
            }
            $axesRaw = trim((string) $this->input->get_post('axes'));
            $axes = array();
            if ($axesRaw !== '') {
                foreach (preg_split('/[,\s]+/', $axesRaw) as $ax) {
                    $ax = trim((string) $ax);
                    if ($ax !== '') {
                        $axes[] = $ax;
                    }
                }
            }
            $dateFilter = trim((string) $this->input->get_post('date'));
            if ($dateFilter !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFilter)) {
                $dateFilter = '';
            }

            $rows = $this->m_programme->heurereprog_unifie(
                $this->session->company->ekey,
                $gaexp,
                // Reprog : ne pas filtrer le catalogue par code gadest (escale ≠ terminus).
                // L’OD est portée par nom_ligne (+ escale id si fourni).
                '',
                $exclude,
                null,
                $id_escale > 0 ? $id_escale : null,
                $gare !== '' ? $gare : null,
                $sg,
                $nom_ligne,
                // Jamais de filtre axes/codes quand on a un nom_ligne.
                null,
                $dateFilter !== '' ? $dateFilter : null
            );
            // Enrichissement hub/dérivé pour le select Heure (1ER / 2ème + libellé).
            $rows = $this->_reprog_enrich_heures_hub_labels($rows);
            foreach ($rows as $r) {
                if (is_object($r)) {
                    $r->slot_kind = 'direct';
                    $r->is_od_direct = TRUE;
                }
            }

            // Multi / correspondances : autres programmes de la gare (hors OD) + dérivé / hub.
            $wantMulti = (string) $this->input->get_post('multi') === '1';
            if ($wantMulti && $gare !== '' && $dateFilter !== '') {
                $exclLignes = array();
                if (!empty($axes)) {
                    foreach ($axes as $ax) {
                        $ax = trim((string) $ax);
                        if ($ax !== '') {
                            $exclLignes[] = $ax;
                        }
                    }
                }
                foreach ($this->m_programme->axes_par_nom_ligne($nom_ligne) as $ax) {
                    $ax = trim((string) $ax);
                    if ($ax !== '') {
                        $exclLignes[] = $ax;
                    }
                }
                foreach ($rows as $r) {
                    if (is_object($r) && !empty($r->ident_ligne)) {
                        $exclLignes[] = (string) $r->ident_ligne;
                    }
                }
                $date2 = date('Y-m-d', strtotime($dateFilter . ' +1 day'));
                $multiRows = $this->m_programme->programmes_multi_gare(
                    $this->session->company->ekey,
                    $gare,
                    $dateFilter,
                    $exclLignes,
                    null,
                    $date2
                );
                $seen = array();
                foreach ($rows as $r) {
                    if (is_object($r) && !empty($r->code_progr)) {
                        $seen[(string) $r->code_progr] = TRUE;
                    }
                }
                foreach ($multiRows as $mr) {
                    $code = isset($mr->code_progr) ? trim((string) $mr->code_progr) : '';
                    if ($code === '' || isset($seen[$code])) {
                        continue;
                    }
                    $seen[$code] = TRUE;
                    $rows[] = $mr;
                }
            }

            return $this->load->view('beagle/pages/_programme/json', array('json' => $rows));
        }

        /**
         * Ajoute hub_role / hub_label sur chaque programme (normal | derive | suite | principal).
         *
         * @param array|object[] $rows
         * @return array
         */
        protected function _reprog_enrich_heures_hub_labels($rows)
        {
            if (!is_array($rows) || empty($rows)) {
                return is_array($rows) ? $rows : array();
            }
            if (!isset($this->m_programme_correspondance)) {
                $this->load->model('Programme_correspondance_model', 'm_programme_correspondance');
            }
            $codes = array();
            foreach ($rows as $r) {
                if (is_object($r) && !empty($r->code_progr)) {
                    $codes[] = (string) $r->code_progr;
                } elseif (is_array($r) && !empty($r['code_progr'])) {
                    $codes[] = (string) $r['code_progr'];
                }
            }
            $index = $this->m_programme_correspondance->index_for_codes($codes);
            $out = array();
            foreach ($rows as $r) {
                $obj = is_object($r) ? $r : (object) $r;
                $code = isset($obj->code_progr) ? (string) $obj->code_progr : '';
                $role = '';
                if ($code !== '' && isset($index[$code]['role'])) {
                    $role = (string) $index[$code]['role'];
                }
                $obj->hub_role = $role;
                if ($role === 'derive') {
                    $obj->hub_label = 'dérivé';
                } elseif ($role === 'suite') {
                    $obj->hub_label = 'hub/suite';
                } elseif ($role === 'principal') {
                    $obj->hub_label = 'hub/principal';
                } else {
                    $obj->hub_label = 'normal';
                }
                $out[] = $obj;
            }
            return $out;
        }
        
        public function verifretcodecl($gid, $codert, $u)
        {
            $outrt = $this->m_tamponcode->verifireprt($this->session->company->ekey, $gid, $codert, $u);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $outrt));
        }

        public function verifcoderecu($gd, $cod)
        {
            $outrecu = $this->m_tamponcode->verifirecu($this->session->company->ekey, $gd, $cod);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $outrecu));
        }

        public function verifcoderetour($coder)
        {
            $outr = $this->m_tamponcode->verificdretour($this->session->company->ekey, $coder);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $outr));
        }

		public function verifcodeclgare($code)
        {
            $outs = $this->m_tamponcode->verifirepgare($this->session->company->ekey, $code);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $outs));
        }
        //heure reprog
        public function hdepartprepro($axedp, $hcl, $lgh)
        {
            $outph = $this->m_programme->heurereprog($this->session->company->ekey, $axedp, $hcl, $lgh);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $outph));
        }

        //verification code pour enregistrer bagages
        public function codeclientverif($cod, $gd, $sgd)
        {
            $outbag = $this->m_passager->verifcodbag($this->session->company->ekey, $cod, $gd, $sgd);

            return $this->load->view('beagle/pages/_tarif/json', array('json' => $outbag));
        }
        public function verifinfos($n)
        {

            $contcl = $this->m_client->infocl($n);
            return $this->load->view('beagle/pages/_tarif/json', array('json' => $contcl));
        }

        public function codeclientveriftr($cod = '')
        {
            if ($cod === '' || $cod === 'undefined') {
                return $this->load->view('beagle/pages/_programme/json', array('json' => null));
            }
            $outbagt = $this->m_passager->verifcodbagt($this->session->company->ekey, $cod);

            return $this->load->view('beagle/pages/_programme/json', array('json' => $outbagt));
        }

        public function codeclientveriftr2($cod2 = '')
        {
            if ($cod2 === '' || $cod2 === 'undefined') {
                return $this->load->view('beagle/pages/_programme/json', array('json' => null));
            }
            $outbagt2 = $this->m_passager->verifcodbagt2($this->session->company->ekey, $cod2);

            return $this->load->view('beagle/pages/_programme/json', array('json' => $outbagt2));
        }

        public function verifprog($axe, $dt)
        {
            
            $outh = $this->m_programme->getchcour($this->session->company->ekey, $axe, $dt);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $outh));
            
        }
        public function hdepartpreprotr($axedp, $hcl)
        {
            $outpht = $this->m_programme->heurereprogtr($this->session->company->ekey, $axedp, $hcl);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $outpht));
        }

        public function hdepartpreprotrt($axedp, $cpg, $hcl)
        {
            $outpht = $this->m_programme->heurereprogtrt($this->session->company->ekey, $axedp, $cpg, $hcl);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $outpht));
        }
        public function verifconfquart($axe)
        {
            $qous= $this->m_quartier->qartligne($this->session->company->ekey, $axe);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $qous));
        }

        public function verifdepartcourrier($axe, $dt)
        {
            $outverfis = $this->m_programme->timeconf($this->session->company->ekey, $axe, $dt);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $outverfis));
        }

        public function codeclientverifesc($cod, $gd, $sgd)
        {
            $id_lignes = null;
            if (!function_exists('role17_forced_escale')) {
                $this->load->helper('role17_context');
            }
            if (function_exists('role17_is_agent') && role17_is_agent()) {
                $roleattribut = null;
                if (!empty($this->session->agent->roleattribut)) {
                    $roleattribut = $this->session->agent->roleattribut;
                } elseif (!empty($this->session->userdata('conex')->roleattribut)) {
                    $roleattribut = $this->session->userdata('conex')->roleattribut;
                }
                $forced = role17_forced_escale($roleattribut, $gd);
                if (!$forced) {
                    $forced = role17_forced_escale(null, $gd);
                }
                if ($forced && !empty($forced['id_lignes'])) {
                    $id_lignes = $forced['id_lignes'];
                }
            }
            $outbagesc = $this->m_escalclients->verifcodbag(
                $this->session->company->ekey,
                $cod,
                $gd,
                $sgd,
                $id_lignes
            );

            return $this->load->view('beagle/pages/_tarif/json', array('json' => $outbagesc));
        }
       
        public function updatetransit($ckey)
        {
            $this->company = $this->m_entreprises->get_key($ckey);

            // P3 : jambe isolée — remap passager cible + forcer report direct (sans invalider les autres).
            $this->_reprog_apply_jambe_isolee_post();

            $today = mdate("%Y-%m-%d", now('UTC'));
            $imprimeordinaire = $this->input->post('ordinairetransit');
            $imprimeepson = $this->input->post('epsontransit');
            $gidc = $this->input->post('gareconnect');
            $sgid = $this->input->post('sousgareconnect');
            $idcmpt = $this->input->post('compconnected');
            $iduser_gate = roleattribut_guard_post_hint($this->company->ekey);
            if (!$this->_reprog_guard_gare_commit_or_refuse($gidc, $iduser_gate, $sgid)) {
                return;
            }

            // Multi-segments : EPSON uniquement (ORDINAIRE désactivé dans le modal unifié).
            $multiseg_probe = $this->_reprog_parse_multiseg();
            if ($multiseg_probe === false
                || (is_array($multiseg_probe) && count($multiseg_probe) >= 2 && !$imprimeepson)
            ) {
                $iduser = roleattribut_guard_post_hint($this->company->ekey);
                if (isset($this->session) && method_exists($this->session, 'set_flashdata')) {
                    $msg = ($multiseg_probe === false)
                        ? 'Itinéraire incomplet ou programme hors ligne (hub) : renseignez compagnie, heure et siège pour chaque correspondance.'
                        : 'Impression multi-correspondances : utilisez EPSON.';
                    $this->session->set_flashdata('reprog_error', $msg);
                }
                redirect(
                    'gares/' . $this->session->company->ekey
                    . '/gTc/' . $gidc . '/compte/' . $iduser . '/' . $sgid . '/'
                    . mdate('%d/%m/%Y', now('UTC'))
                );
                return;
            }

            if($imprimeepson)
            {
                if (is_array($multiseg_probe) && count($multiseg_probe) >= 2) {
                    $this->_reprog_commit_multiseg_epson($multiseg_probe);
                    return;
                }

                $iduser = roleattribut_guard_post_hint($this->company->ekey);
                $usen = substr($this->session->agent->username, 0, 1);           
                $reg = $this->input->post('gareconnect');

                $codet = $this->input->post('rpcodetransit');
                
                $gidctr = $this->input->post('gareidentiftrans');

                $sgidtr = $this->input->post('departclientidgaretr');
                
                $cderep = strpos($this->input->post('heuredeparttransit'), '/');
                $dpclient = substr($this->input->post('heuredeparttransit'), 0, $cderep);
                $hrp = substr($this->input->post('heuredeparttransit'), $cderep + 1, strlen($this->input->post('heuredeparttransit')));
                $cderep1 = strpos($hrp, '/');
                $dpclient1 = substr($hrp, 0, $cderep1);
                $hrp1 = substr($hrp, $cderep1 + 1, strlen($hrp));

                $dpclientAvant = $dpclient;
                // Hub : aligner code_pro sur la ligne postée (dérivé/suite).
                if (!$this->_reprog_orient_direct_code($dpclient, $dpclient1)) {
                    if (isset($this->session) && method_exists($this->session, 'set_flashdata')) {
                        $this->session->set_flashdata(
                            'reprog_error',
                            'Programme incompatible avec la ligne du report (hub/dérivé). Resélectionnez l\'heure.'
                        );
                    }
                    redirect(
                        'gares/' . $this->session->company->ekey
                        . '/gTc/' . $gidc . '/compte/' . $iduser . '/' . $sgid . '/'
                        . mdate('%d/%m/%Y', now('UTC'))
                    );
                    return;
                }

                $p_sieg = $this->input->post('numsiegetransit');
                // Siège 00 / vide / 0 : invalide (l'impression affiche "00" via str_pad).
                $p_sieg_int = (int) $p_sieg;
                if ($p_sieg === null || trim((string) $p_sieg) === '' || $p_sieg_int <= 0) {
                    if (isset($this->session) && method_exists($this->session, 'set_flashdata')) {
                        $this->session->set_flashdata(
                            'reprog_error',
                            'Report refusé : choisissez un siège valide (le siège 00 n\'existe pas).'
                        );
                    }
                    redirect(
                        'gares/' . $this->session->company->ekey
                        . '/gTc/' . $gidc . '/compte/' . $iduser . '/' . $sgid . '/'
                        . mdate('%d/%m/%Y', now('UTC'))
                    );
                    return;
                }
                $p_sieg = (string) $p_sieg_int;
                if ($dpclientAvant !== $dpclient && $p_sieg) {
                    $this->db->where('codepro', $dpclientAvant)
                        ->where('numsieg', $p_sieg)
                        ->update('tampon_siege', array('codepro' => $dpclient));
                }

                // P1 : interdiction Banfora ↔ Niangoloko (ligne commerciale conservée).
                $nomConserve = trim((string) $this->input->post('repligntransit'));
                if (!$this->_reprog_assert_ligne_conservee($dpclient, $nomConserve)) {
                    if (isset($this->session) && method_exists($this->session, 'set_flashdata')) {
                        $this->session->set_flashdata(
                            'reprog_error',
                            'Report refusé : la ligne du ticket est conservée (pas de bascule hub Banfora ↔ Niangoloko). '
                            . 'Choisissez un départ sur « ' . $nomConserve . ' ».'
                        );
                    }
                    redirect(
                        'gares/' . $this->session->company->ekey
                        . '/gTc/' . $gidc . '/compte/' . $iduser . '/' . $sgid . '/'
                        . mdate('%d/%m/%Y', now('UTC'))
                    );
                    return;
                }

                $ct = $this->input->post('catreprogramtransit');
                $cdpa = $this->input->post('passeridtransit');
                $cdpt = $this->input->post('codeclienttransit');

                $cdpa1 = $this->input->post('passeridtransit');
                $cdpt1 = $this->input->post('codeclienttransit');
                
                $rt = 'repor';
                $codnonpass = $this->input->post('codenonpassagertransit');
                if ($codnonpass === false || trim((string) $codnonpass) === '' || $codnonpass === 'null') {
                    $codnonpass = null;
                }
                $conf = $this->input->post('statconfirmtransit');
                $repr = $this->input->post('statreprotransit');
                if ($this->_reprog_deja_effectuee($this->input->post('codeticketsclienttransit'), $cdpa, $cdpt)) {
                    $this->_reprog_refuse_redirect($gidc, $iduser, $sgid);
                    return;
                }
                if ((string) $this->input->post('reprog_is_transit_ticket') === '1') {
                    $nOrigChk = (int) $this->input->post('reprog_nbr_jambes_origine');
                    if ($nOrigChk < 2) {
                        $nOrigChk = 2;
                    }
                    if ($nOrigChk > 4) {
                        $nOrigChk = 4;
                    }
                    for ($ii = 2; $ii <= $nOrigChk; $ii++) {
                        $sfx = ($ii === 2) ? '2' : (string) $ii;
                        $cdpa2chk = $this->input->post('passeridtransit' . $sfx);
                        $cdpt2chk = $this->input->post('codeclienttransit' . $sfx);
                        if ($cdpa2chk && $cdpt2chk
                            && $this->_reprog_deja_effectuee(
                                $this->input->post('codeticketsclienttransit' . $sfx),
                                $cdpa2chk,
                                $cdpt2chk
                            )
                        ) {
                            $this->_reprog_refuse_redirect($gidc, $iduser, $sgid);
                            return;
                        }
                    }
                }
                if($this->input->post('numsiegetransit')!= '')
                {
                    $this->db->trans_begin();
                    if (!$this->_reprog_lock_origine_non_reporte($cdpa)) {
                        $this->db->trans_rollback();
                        $this->_reprog_refuse_redirect($gidc, $iduser, $sgid);
                        return;
                    }

                        if ($this->_reprog_lock_and_check_sieges_libres(array(array($dpclient, $p_sieg))))
                        {
                            $codrep = $this->_reprog_next_code_report($reg, $usen, $iduser, $today);

                            $cdrpo = $this->input->post('compgcftranst');

                             $pcdrpo = $this->input->post('trid_compaga');

                             
                            if($pcdrpo == $cdrpo)
                            {

                                $passagerarray = array(
                                    'id_client_pass' => $this->input->post('client_idtransit'),
                                    'code_pro' => $dpclient,
                                    'num_siege_categorie' => $this->input->post('numsiegetransit'),
                                    'num_cat' => $this->input->post('catreprogramtransit'),
                                    'statut_reprog' => 'repor',
                                );
                                // Transit → direct : codes / OD pour l’historique.
                                // Le prix et la ligne vendue restent ceux de la vente déjà comptée.
                                $collapse = $this->_reprog_fields_transit_collapse_direct();
                                if (!empty($collapse)) {
                                    unset($collapse['prixvente'], $collapse['lignetineraire_vendu']);
                                    $passagerarray = array_merge($passagerarray, $collapse);
                                }

                                    $passrid = $this->m_passager->update($cdpa, $cdpt, $passagerarray);

                                if ($passrid != FALSE) {
                                    $this->_reprog_apply_preserved_escale($cdpa, $cdpt, $dpclient, $cdpa);
                
                                    $this->property['UPDATE_SUCCESS'] = TRUE;
                                    $arrayrep = array(
                                        'code_report' => $codrep,
                                        'code_tick_tamp' => $this->input->post('codeticketsclienttransit'),
                                        'idcpuserconect' => $iduser,
                                        'date' => mdate("%Y/%m/%d", now('UTC')),
                                    );
                                    $arraycoderep = $this->m_report->create($arrayrep);
                                    $this->_reprog_invalidate_transit_leg2_if_needed();
                                }

                            }
                            if($pcdrpo != $cdrpo)
                            {
                                list($tamponrp, $cdtickrp) = $this->_reprog_next_passager_codes($gidc, $usen, $iduser, $today);

                                    $antamponrp = $this->input->post('lgecodeticketstransit');

                                    $cdpt = $cdtickrp;
                                
                                    $arraycodetamponrp = array(
                                        'tamponcod' => $tamponrp,
                                        'tamponcodtr' => $antamponrp,
                                    );
                                        
                                    $this->m_tamponcode->create($arraycodetamponrp);

                                        $nomLigneCie = trim((string) $this->_reprog_nom_ligne_of_code($dpclient));
                                        if ($nomLigneCie === '') {
                                            $nomLigneCie = trim((string) $this->input->post('repligntransit'));
                                        }
                                        $pasarray = array(
                                            'code_passager' => $tamponrp,
                                            'code_ticket' => $cdtickrp,
                                            'idcptuser' => $iduser,
                                            'id_client_pass' => $this->input->post('client_idtransit'),
                                            'code_pro' => $dpclient,
                                            'departclient_idgare' => $sgidtr,
                                            'num_siege_categorie' => $this->input->post('numsiegetransit'),
                                            'num_cat' => $this->input->post('catreprogramtransit'),
                                            'statut_reprog' => 'repor',
                                            'statut_code' => 'vendu',
                                            // Hors encaissement agent (changement de compagnie = report gratuit).
                                            'statutvente' => self::REPROG_STATUTVENTE_HORS_CA,
                                            // Prix 0 : hors CA — ne jamais gonfler les totaux guichet.
                                            'prixvente' => 0,
                                            'quart' => 'Marche',
                                            'createpas_at' => now('UTC'),
                                            'datep_create' => mdate("%Y-%m-%d", now('UTC')),
                                        );
                                        if ($nomLigneCie !== '') {
                                            $pasarray['lignetineraire_vendu'] = $nomLigneCie;
                                        }
                                        $statConfCie = trim((string) $this->input->post('statconfirmtransit'));
                                        if ($statConfCie === 'confirm') {
                                            $pasarray['statut_confirme'] = 'confirm';
                                        }
                                        // Transit → direct : champs siège / programme uniquement (pas de prix CA).
                                        $collapseCie = $this->_reprog_fields_transit_collapse_direct();
                                        if (!empty($collapseCie)) {
                                            unset($collapseCie['prixvente']);
                                            $pasarray = array_merge($pasarray, $collapseCie);
                                            $pasarray['prixvente'] = 0;
                                            $pasarray['statutvente'] = self::REPROG_STATUTVENTE_HORS_CA;
                                        }
                                    $passrid = $this->m_passager->create($pasarray);
                                    if ($passrid !== FALSE) {
                                        $this->_reprog_apply_preserved_escale($tamponrp, $cdtickrp, $dpclient, $cdpa1);
                                    }
                                    
                                        $arrayrep = array(
                                            'code_report' => $codrep,
                                            'code_tick_tamp' => $tamponrp,
                                            'idcpuserconect' => $iduser,
                                            'date' => mdate("%Y/%m/%d", now('UTC')),
                                        );
                                        
                                    $arraycoderep = $this->m_report->create($arrayrep);

                                    $passagerarray1 = array(
                                        'num_siege_categorie' => NULL,
                                        'actif_pas' => 1,
                                        'statut_reprog' => 'repor',
                                    );

                                    $passrid1 = $this->m_passager->update($cdpa1, $cdpt1, $passagerarray1);

                                    $arraycodetamponrp1 = array(
                                        'actif_tamp' => 1,
                                    );
                                    
                                    $this->m_tamponcode->update($cdpa1, $arraycodetamponrp1);
                                    $this->_reprog_invalidate_transit_leg2_if_needed();
                            }
                            
                            /*if($pcdrpo != $cdrpo){

                                if($codnonpass !== null){
                                    $passecompterrp = $this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE p.datep_create = '$today' AND p.idcptuser = '$iduser' AND p.code_ticket !='R' AND p.statut_code = 'vendu'")->row();
                                    
                                    $passecomptrp = $this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE p.datep_create = '$today'")->row();

                                    $comptnp = $this->db->query("SELECT COUNT(code_non_pass) AS id FROM non_passager np WHERE np.datevente = '$today' AND np.cptus = '$iduser'")->row();

                                    $compnp = $this->db->query("SELECT COUNT(code_non_pass) AS id FROM non_passager np WHERE np.datevente = '$today'")->row();
                                        $idemt = 'N';

                                    $cpastick = mdate("%m%d", now('UTC')).($passecomptrp->id + 1).$usen.$iduser;
                                        
                                    $cdnpas = mdate("%m%d", now('UTC')).$idemt.($compnp->id + 1).$usen.$iduser; 
                                        
                                    $tpcdpas = mdate("%y%m%d", now('UTC')).($passecompterrp->id + 1).$gidc.$usen.$iduser;

                                    $antamponrp = $this->input->post('lgecodetickbagsanstr');

                                    $arraycodetamponrp = array(
                                        'tamponcod' => $tpcdpas,
                                        'tamponcodtr' => $antamponrp,
                                    );
                                    
                                    $this->m_tamponcode->create($arraycodetamponrp);
                                   
                                    $pasarray = array(
                                        'code_passager' => $tpcdpas,
                                        'code_ticket' => $cpastick,
                                        'idcptuser' => $iduser,
                                        'id_client_pass' => $this->input->post('client_idtransit'),
                                        'code_pro' => $dpclient,
                                        'departclient_idgare' => $sgidtr,
                                        'num_siege_categorie' => $this->input->post('numsiegetransit'),
                                        'num_cat' => $this->input->post('catreprogramtransit'),
                                        'statut_reprog' => 'repor',
                                        'statut_code' => 'vendu',
                                        'quart' => 'Marche',
                                        'createpas_at' => now('UTC'),
                                        'datep_create' => mdate("%Y-%m-%d", now('UTC')),
                                    );
                                    $passrid = $this->m_passager->create($pasarray);

                                    $nonarray = array(
                                        'code_non_pass' => $tpcdpas,
                                        'codeticket' => $cdnpas,
                                        'cptus' => $iduser,
                                        'sousgareidentif' => $sgidtr,
                                        'id_client_npass' => $this->input->post('client_idtransit'),
                                        'id_ligne_pass' => $this->input->post('idrpligntransit'),
                                        'nom_ligne' => $this->input->post('repligntransit'),
                                        'datevente' => mdate("%Y/%m/%d", now('UTC')),
                                        'creatednp_at' => now('UTC'),
                                    );
                                    $nonrid = $this->m_non_passager->create($nonarray);

                                    $codnonpass = $cdnpas;
                                    $cdpt = $cpastick;
                                    
                                        $arrayrep = array(
                                            'code_report' => $codrep,
                                            'code_tick_tamp' => $tpcdpas,
                                            'idcpuserconect' => $iduser,
                                            'date' => mdate("%Y/%m/%d", now('UTC')),
                                        );
                                        
                                    $arraycoderep = $this->m_report->create($arrayrep);
                        
                                    $passagerarray1 = array(
                                        'num_siege_categorie' => NULL,
                                        'actif_pas' => 1,
                                        'statut_reprog' => 'repor',
                                    );

                                    $passrid1 = $this->m_passager->update($cdpa1, $cdpt1, $passagerarray1);

                                    $arraycodetamponrp1 = array(
                                        'actif_tamp' => 1,
                                    );
                                    
                                    $this->m_tamponcode->update($cdpa1, $arraycodetamponrp1);
                                }
                            }*/
                                
                                        $cp = $dpclient;
                                        $d = $this->input->post('numsiegetransit');

                                        $results = $this->db->query("SELECT * FROM tampon_siege t WHERE t.codepro = '$cp' AND t.numsieg = '$d'")->row();
                                                
                                        $delarray = array(
                                            'codepro' => $dpclient,
                                            'numsieg' => $this->input->post('numsiegetransit'),
                                        );
                                        
                                    if ($results && isset($results->idtamp)) {
                                        $this->m_tampon_siege->del($results->idtamp, $delarray);
                                    }

                                if ($this->db->trans_status() === FALSE) {
                                    $this->db->trans_rollback();
                                    if (isset($this->session) && method_exists($this->session, 'set_flashdata')) {
                                        $this->session->set_flashdata(
                                            'reprog_error',
                                            'Erreur technique lors de l’enregistrement du report. Aucune donnée n’a été modifiée.'
                                        );
                                    }
                                    redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gidc.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
                                    return;
                                }
                                $this->db->trans_commit();

                                // Purge des réservations expirées hors transaction du report.
                                $dte = date('H:i', time() + 3600);
                                $result = $this->db->query("SELECT p.code_passager, p.code_ticket, p.code_pro, pr.code_progr, pr.id_heur, lh.heure_identif, h.heure, pr.date_progr FROM passager p
                                    JOIN programme pr ON p.code_pro = pr.code_progr
                                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                                    JOIN heures h ON lh.heure_identif = h.id_heure
                                    WHERE h.heure <= '$dte' AND pr.date_progr = '$today' AND p.code_ticket = 'R'")->result();
                                foreach ($result as $rew) {
                                    $pasarrays = array(
                                        'num_siege_categorie' => NULL,
                                        'prixvente' => NULL,
                                        'num_cat' => NULL,
                                    );
                                    $this->m_passager->update($rew->code_passager, $rew->code_ticket, $pasarrays);
                                }

                                if ($codnonpass === null || $codnonpass === '' || $codnonpass === 'null' || $conf == 'confirm') {
                                     
                                    redirect('Historique_Passagers/editepsonreporttr/' . $this->session->company->ekey.'/'. $gidc . '/' . $codrep.'/'. $hrp1. '/' .$cdpt.'/' . $dpclient1.'/'.$iduser.'/'.$sgid.'/'.$gidctr.'/'.$sgidtr);
                                }
                                else
                                {                     
                                   
                                    redirect('Historique_Passagers/editepsonreportartr/' . $this->session->company->ekey.'/'. $gidc.'/' . $codrep .'/'. $hrp1.'/' .$codnonpass. '/' .$cdpt. '/' . $dpclient1.'/'.$iduser.'/'.$sgid.'/'.$gidctr.'/'.$sgidtr);
                                }
                        }
                        else
                        {
                            $this->db->trans_rollback();
                            if (isset($this->session) && method_exists($this->session, 'set_flashdata')) {
                                $this->session->set_flashdata(
                                    'reprog_error',
                                    'Ce siège vient d’être attribué à un autre passager. Veuillez choisir un autre siège.'
                                );
                            }
                            redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gidc.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
                        }   
                }
                else
                {
                    redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gidc.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
                }  
            }
                    
        }
        public function recuclient($ckey)
        {
            $this->company = $this->m_entreprises->get_key($ckey);
            $this->company = $this->m_entreprises->get_key($ckey);
            $today = mdate("%Y-%m-%d", now('UTC'));
            $gidc = $this->input->post('gareconnectrecu');
            $sgid = $this->input->post('sousgareconnectrecu');
            $idcmpt = $this->input->post('compconnectedrecu');
        
            $iduser = roleattribut_guard_post_hint($this->company->ekey, 'gareconnect', 'userconnectedrecu');
            
            $cdtamp = $this->input->post('codetamponrecu');
            $npas = $this->input->post('passnomrecu');
            $prpas = $this->input->post('passprenomrecu');
            $lignerecu = $this->input->post('passaxerecu');
            $prixrecu = $this->input->post('pventerecu');
            $cdtck = $this->input->post('passeridrecu');
            $codnonpass = $this->input->post('codenonpassagerrecu');

            $td = mdate("%y%m%d", now('UTC'));

            $rec = $this->db->query("SELECT COUNT(idrecup) AS id FROM recupassager re WHERE re.datecreatrecu = '$td'")->row();

            $codrec = $gidc.mdate("%y%m%d", now('UTC')).($rec->id + 1);
            
                $recuarray = array(
                    'recuactif' => 1,
                );
                $passrecu = $this->m_tamponcode->update($cdtamp, $recuarray);

                if ($passrecu != FALSE) {
                
                    $this->property['UPDATE_SUCCESS'] = TRUE;

                    $arrayrecu = array(
                        'numrecu' => $codrec,
                        'operaidrecu' => $iduser,
                        'idtampcodpass' => $this->input->post('codetamponrecu'),
                        'nomsociete' => $this->input->post('structurenom'),
                        'datecreatrecu' => mdate("%Y/%m/%d", now('UTC')),
                    );
                    $this->m_recupassager->create($arrayrecu);

                }
                else
                {
                    $recuarray = array(
                        'recuactif' => 0,
                    );
                    $passrecu = $this->m_tamponcode->update($cdtamp, $recuarray);
                }

                if($codnonpass == "null"){
                        
                    redirect('Historique_Passagers/editrecus/' . $this->session->company->ekey.'/' .$cdtamp.'/'.$cdtck.'/'.$gidc.'/'.$iduser.'/'.$sgid);      
                }
                else
                {                     
                                
                    redirect('Historique_Passagers/editrecusar/' . $this->session->company->ekey.'/' .$cdtamp.'/'.$codnonpass.'/'. $gidc.'/'.$iduser.'/'.$sgid);          
                }            
        }

        public function savebag($ckey){

            $this->company = $this->m_entreprises->get_key($ckey);

            $gid = $this->input->post('gareconnectbagsans');
            $sgid = $this->input->post('sousgareconnectbagsans');
            $iduser = roleattribut_guard_post_hint($this->company->ekey, 'gareconnect', 'userconnectedbagsans');
            if ($msg = compte_arret_guard_sale('bagage', $iduser, $gid)) {
                compte_arret_redirect_guichet($iduser, $gid, $sgid, $msg);
                return;
            }

            $cd = (int)$this->input->post('idcompagad');

            $today = mdate("%Y-%m-%d", now('UTC'));

            $cid = (int)$this->session->company->ekey;

            $bagepson = $this->input->post('epsonbagsans');
            $idcmpt = $this->input->post('compconnectedbagsans');

            $garec = $this->db->query("SELECT gr.codegares FROM gares gr WHERE gr.idengare = '$gid'")->row();
            
            $nugd = $garec->codegares;

                /*$lettre = $garec->codegares;

                $numeo = ord($lettre) - 64;
                $nugd = $numeo;*/

            $lgcd = $this->input->post('lgcodetickbagsans');

            $lgcdtr = $this->input->post('lgecodetickbagsanstr');

            $cdcd = (string) $this->input->post('codeticketbags');

            $ch = $this->input->post('types_bagsans');

            $chr = implode(",", $ch);

            $quart3 = $this->input->post('quartpasses');

            
            $arcod1 = strpos($this->input->post('lignespasses'), '/');
            $arcod2 = substr($this->input->post('lignespasses'), 0, $arcod1);

            $arcod3 = substr($this->input->post('lignespasses'), $arcod1 + 1, strlen($this->input->post('lignespasses')));

            $arcode1 = strpos($arcod2, '-');
            $arcode2 = substr($arcod2, 0, $arcode1);

            $arcode3 = substr($arcod2, $arcode1 + 1, strlen($arcod2));

                $arecomp = $this->db->query("SELECT d.id_compaga FROM gare_dest d WHERE d.code_gadest = '$arcode3'")->row();
                    
            
            if($arcod3 == NULL)
            {

                $argde = '';
            }
            else
            {

                $aregid = $this->db->query("SELECT d.idgaresdest FROM gare_dest d WHERE d.code_gadest = '$arcode3'")->row();

                $argde = ($aregid && !empty($aregid->idgaresdest)) ? $aregid->idgaresdest : $arcod3;
                if ($argde !== '') {
                    $quartar = $this->db->query("SELECT g.codegares FROM gares g WHERE g.idengare = '$argde'")->row();
                }
            }
            
            if($quart3 == NULL)
            {
                $sargde = '';
            }

            else
            {

                $quart3 = $this->input->post('quartpasses');

                $aregid = $this->db->query("SELECT d.idgaresdest FROM gare_dest d WHERE d.code_gadest = '$arcode3'")->row();
                $gareDestId = ($aregid && !empty($aregid->idgaresdest)) ? $aregid->idgaresdest : $argde;

                $sousgar_id = $gareDestId !== ''
                    ? $this->db->query("SELECT sg.idsousgare FROM sousgare sg WHERE sg.gareprinceid = '$gareDestId'
                            AND sg.nomsousgare = '$quart3'")->row()
                    : null;

                $sargde = $sousgar_id ? $sousgar_id->idsousgare : '';
            }


            

            if($this->input->post('passcontactbagsans') != NULL AND $this->input->post('cprclientbagsans') != NULL AND $this->input->post('progcodbagsans') != NULL AND $this->input->post('siegebagasans') != NULL AND $this->input->post('buscodebagsans') != NULL AND $this->input->post('codetickbagsans') != NULL AND $this->input->post('types_bagsans') != NULL AND $this->input->post('naturebagagesans') != NULL AND $this->input->post('nombrebagsans') != NULL AND $this->input->post('fraisbagsans') != NULL)
            {
                $nbrs = $this->input->post('nombrebagsans');

                if($nbrs === '' OR $nbrs === '0' OR $nbrs === '-1'){

                    $nbres = '1';

                }else
                {
                    $nbres = $this->input->post('nombrebagsans');
                }

                    
                    $cd = (int)$this->input->post('idcompagad');

                    $today = mdate("%Y-%m-%d", now('UTC'));

                    $cid = (int)$this->session->company->ekey;

                    $aenc = date("y");

                    $annee = date("Y");

                    $codecptr = $this->m_bagage->next_id_bagage($idcmpt, $nugd, $aenc);

                    $derniercrn = $this->db->query("SELECT b.couleurcarnet FROM bagages b
                        INNER JOIN lignes lg ON b.lgidbagage = lg.ident_ligne 
                        JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                        JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                        JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                        JOIN entreprise e ON c.id_entrep = e.id_entreprise
                        WHERE e.ekey = '$cid'
                        AND dest.id_compaga = '$cd'
                        AND b.idgarebag = '$gid'
                        AND b.date_create = '$today'
                        ORDER BY b.lastbag_update DESC LIMIT 1")->row();
                        
                        if($bagepson)
                        {
                                                  
                            $argupgab = array(
                                'id_bagage' => $codecptr,
                                'idoperabagage' => (int)$iduser,
                                'lgidbagage' => $gid. '-' .$arcode3,
                                'clientbag' => (int)$this->input->post('cprclientbagsans'),
                                'idgarebag' => $gid,
                                'idsgarebag' => (int)$sgid,
                                'gidarrbag' => $argde,
                                'sgidarrbag' => (int)$sargde,
                                'quartarr_bg' => $this->input->post('quartpasses'),
                                'codebag' => $this->input->post('lgecodetickbagsanstr'),
                                'contactexpedi' => $this->input->post('passcontactbagsans'),
                                'genrebagage' => 'sans_suivi',
                                'typebagages' => $chr,
                                'nombrebagage' => (int)$nbres,
                                'contenubagage' => $this->input->post('naturebagagesans'),
                                'valeurbagage' => (double)$this->input->post('valeurbagagesans'),
                                'prix_bagage' => (double)$this->input->post('fraisbagsans'),
                                'transistbag' => 'pas_transit',
                                'date_create' => mdate("%Y-%m-%d", now('UTC')),
                            );
                    if($arcode3 != NULL AND $lgcdtr != NULL AND $gid != $argde)
                    {
                        $this->m_bagage->create($argupgab);
                        
                        
                    
                        if($derniercrn == NULL)
                        {
                            $this->db->query("UPDATE bagages SET couleurcarnet = 'A' WHERE id_bagage = '$codecptr'");
                        }

                        else
                        {
                            if($derniercrn->couleurcarnet == 'A')
                            {       
                                $this->db->query("UPDATE bagages SET couleurcarnet = 'B' WHERE id_bagage = '$codecptr'");
                            }
                            elseif($derniercrn->couleurcarnet == 'B')
                            {        
                                $this->db->query("UPDATE bagages SET couleurcarnet = 'C' WHERE id_bagage = '$codecptr'");
                            }
                            elseif ($derniercrn->couleurcarnet == 'C')
                            {       
                                $this->db->query("UPDATE bagages SET couleurcarnet = 'D' WHERE id_bagage = '$codecptr'");
                            }
                            elseif ($derniercrn->couleurcarnet == 'D')
                            {  
                                $this->db->query("UPDATE bagages SET couleurcarnet = 'E' WHERE id_bagage = '$codecptr'");
                            }

                            else
                            {       
                                $this->db->query("UPDATE bagages SET couleurcarnet = 'A' WHERE id_bagage = '$codecptr'");
                            }
                        }
                     
                        if($this->session->agent->userole === '1' OR $this->session->agent->userole === '12' OR $this->session->agent->userole === '10')
                        {
                            redirect('Historique_Passagers/bagsave/'.$this->session->company->ekey.'/'.$codecptr.'/'.$gid.'/'.$iduser.'/'.$sgid);
                        }else
                        {

                            redirect('Historique_Passagers/bagsaveguich/'.$this->session->company->ekey.'/'.$codecptr.'/'.$gid.'/'.$iduser.'/'.$sgid);
                        }

                    }else{
                        redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
                    }

                }
            }              
            else
            {
                redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
            }
        }

        ///enregistrement bagage avec ticket non facturable

        public function savebagnfact($ckey){

            $this->company = $this->m_entreprises->get_key($ckey);

            $gid = $this->input->post('gareconnectbagsansn');
            $sgid = $this->input->post('sousgareconnectbagsansn');
            $iduser = roleattribut_guard_post_hint($this->company->ekey, 'gareconnect', 'userconnectedbagsansn');
            if ($msg = compte_arret_guard_sale('bagage', $iduser, $gid)) {
                compte_arret_redirect_guichet($iduser, $gid, $sgid, $msg);
                return;
            }

            $today = mdate("%Y-%m-%d", now('UTC'));

            $bagepson = $this->input->post('epsonbagsansn');
            $idcmpt = $this->input->post('compconnectedbagsansn');
                //strval();

            $garec = $this->db->query("SELECT gr.codegares FROM gares gr WHERE gr.idengare = '$gid'")->row();

            $nugd = $garec->codegares;

                /*$lettre = $garec->codegares;

                $numeo = ord($lettre) - 64;
                $nugd = $numeo;*/



            $lgcd = $this->input->post('lgcodetickbagsansntr');

            $cdcd = (string) $this->input->post('codetickbagsansn');

            $chs = $this->input->post('types_bagsansn');

            $chrn = implode(",",$chs);

            $quart3 = $this->input->post('quartpassesn');

            
            $arcod1 = strpos($this->input->post('lignespassesn'), '/');
            $arcod2 = substr($this->input->post('lignespassesn'), 0, $arcod1);

            $arcod3 = substr($this->input->post('lignespassesn'), $arcod1 + 1, strlen($this->input->post('lignespassesn')));

            $arcode1 = strpos($arcod2, '-');
            $arcode2 = substr($arcod2, 0, $arcode1);

            $arcode3 = substr($arcod2, $arcode1 + 1, strlen($arcod2));

            $aenc = date("y");

            $annee = date("Y");

            $codecptr = $this->m_bagage->next_id_bagage($idcmpt, $nugd, $aenc);
            
            if($arcod3 == NULL)
            {

                $argde = '';

            }
            else
            {

                    $aregid = $this->db->query("SELECT d.idgaresdest FROM gare_dest d WHERE d.code_gadest = '$arcode3'")->row();

                    $quartar = $this->db->query("SELECT g.codegares FROM gares g WHERE g.idengare = '$aregid->idgaresdest'")->row();

                    $argde = $aregid->idgaresdest;
            }
            
            if($quart3 == NULL)
            {
                $sargde = '';
            }
            else
            {

                $quart3 = $this->input->post('quartpassesn');

                $aregid = $this->db->query("SELECT d.idgaresdest FROM gare_dest d WHERE d.code_gadest = '$arcode3'")->row();

                $sousgar_id = $this->db->query("SELECT sg.idsousgare FROM sousgare sg WHERE sg.gareprinceid = '$aregid->idgaresdest'
                            AND sg.nomsousgare = '$quart3'")->row();

                $sargde = $sousgar_id->idsousgare;
            }

            if($this->input->post('passcontactbagsansn') != NULL AND $this->input->post('cprclientbagsansn') != NULL AND $this->input->post('progcodbagsansn') != NULL AND $this->input->post('siegebagasansn') != NULL AND $this->input->post('buscodebagsansn') != NULL AND $this->input->post('codetickbagsansn') != NULL AND $this->input->post('types_bagsansn') != NULL AND $this->input->post('naturebagagesansn') != NULL AND $this->input->post('nombrebagsansn') != NULL)
            {
                $nbrs = $this->input->post('nombrebagsansn');

                if($nbrs === '' OR $nbrs === '0' OR $nbrs === '-1'){

                    $nbres = '1';

                }else
                {
                    $nbres = $this->input->post('nombrebagsansn');;
                }

                
                if($bagepson)
                {
                      
                    $argupgab = array(
                        'id_bagage' => $codecptr,
                        'idoperabagage' => (int)$iduser,
                        'lgidbagage' => $gid. '-' .$arcode3,
                        'clientbag' => (int)$this->input->post('cprclientbagsansn'),
                        'idgarebag' => $gid,
                        'idsgarebag' => (int)$sgid,
                        'gidarrbag' => $argde,
                        'sgidarrbag' => (int)$sargde,
                        'quartarr_bg' => $this->input->post('quartpassesn'),
                        'codebag' => $this->input->post('lgcodetickbagsansntr'),
                        'contactexpedi' => $this->input->post('passcontactbagsansn'),
                        'genrebagage' => 'save',
                        'typebagages' => $chrn,
                        'nombrebagage' => (int)$nbres,
                        'contenubagage' => $this->input->post('naturebagagesansn'),
                        'valeurbagage' => (double)$this->input->post('valeurbagagesansn'),
                        'transistbag' => 'pas_transit',
                        'date_create' => mdate("%Y-%m-%d", now('UTC')),
                    );

                    if($arcode3 != NULL AND $lgcd != NULL AND $gid != $argde)
                    {
                        $this->m_bagage->create($argupgab);
                        
                    
                        if($this->session->agent->userole === '1' OR $this->session->agent->userole === '12' OR $this->session->agent->userole === '10')
                        {
                            redirect('Historique_Passagers/bagnfsave/'.$this->session->company->ekey.'/'.$codecptr.'/'.$gid.'/'.$iduser.'/'.$sgid);
                        }else{

                            redirect('Historique_Passagers/bagsavenfguich/'.$this->session->company->ekey.'/'.$codecptr.'/'.$gid.'/'.$iduser.'/'.$sgid);
                        }

                    }else{
                        redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
                    }
                }

                
            }        
                        
            else
            {
                redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
            }
        }
        
        ///enregistrement bagage envoi

        public function savebagsuivi($ckey){

            $this->company = $this->m_entreprises->get_key($ckey);

            $gid = $this->input->post('gareconnectbag');
            $sgid = $this->input->post('sousgareconnectbag');
            $iduser = roleattribut_guard_post_hint($this->company->ekey, 'gareconnect', 'userconnectedbag');
            if ($msg = compte_arret_guard_sale('bagage', $iduser, $gid)) {
                compte_arret_redirect_guichet($iduser, $gid, $sgid, $msg);
                return;
            }

            $today = mdate("%Y-%m-%d", now('UTC'));
            $imprimeepson = $this->input->post('epsonbag');
            $idcmpt = $this->input->post('compconnectedbag');
            $usen = substr($this->session->agent->username, 0, 1);


            $garec = $this->db->query("SELECT gr.codegares FROM gares gr WHERE gr.idengare = '$gid'")->row();

            $nugd = $garec->codegares;

                /*$lettre = $garec->codegares;

                $numeo = ord($lettre) - 64;
                $nugd = $numeo;*/

            $ches = $this->input->post('types_bagage');

            $chrnf = implode(",",$ches);

            $depgd = strpos($this->input->post('deparcourrierbag'), '/');
            $reg = substr($this->input->post('deparcourrierbag'), 0, $depgd);
            $dpgdp = substr($this->input->post('deparcourrierbag'), $depgd + 1, strlen($this->input->post('deparcourrierbag')));

            $depgd1 = strpos($dpgdp, '/');
            $reg1 = substr($dpgdp, 0, $depgd1);
            $dpgdp1 = substr($dpgdp, $depgd1 + 1, strlen($dpgdp));

            $argd = strpos($this->input->post('lignebag'), '/');
            $arreg = substr($this->input->post('lignebag'), 0, $argd);
            $argdp = substr($this->input->post('lignebag'), $argd + 1, strlen($this->input->post('lignebag')));
                
            $argd1 = strpos($argdp, '/');
            $arreg2 = substr($argdp, 0, $argd1);
            $argdp3 = substr($argdp, $argd1 + 1, strlen($argdp));

            $arcod1 = strpos($arreg, '-');
            $arcod2 = substr($arreg, 0, $arcod1);

            $arcod3 = substr($arreg, $arcod1 + 1, strlen($arreg));

            $arecomp = $this->db->query("SELECT d.id_compaga FROM gare_dest d WHERE d.code_gadest = '$arreg2'")->row();

                $cid = (int)$this->session->company->ekey;

                $cd = (int)$arecomp->id_compaga;               


            $quart3 = $this->input->post('quartconfirmebag');
           
            $rcl = $this->input->post('cprclientbag');
            $rcp = $this->input->post('cpprclientbag');
            $tycl = $this->input->post('typemobbag');

            $aenc = date("y");

            $annee = date("Y");

            $codecptr = $this->m_bagage->next_id_bagage($idcmpt, $nugd, $aenc);

            if($this->input->post('lignebag') != NULL AND $this->input->post('expclient_contactbag') != NULL AND $this->input->post('rclient_contactbag') != NULL AND $this->input->post('types_bagage') != NULL AND $this->input->post('naturebagage') != NULL AND $this->input->post('nombrebag') != NULL AND $this->input->post('fraisbag') != NULL)
            {
                    $nbrs = $this->input->post('nombrebag');

                    if($nbrs === '' OR $nbrs === '0' OR $nbrs === '-1'){

                        $nbres = '1';

                    }else
                    {
                        $nbres = $this->input->post('nombrebag');;
                    }
                    

                    if($this->input->post('clientcompbag') != '' AND $this->input->post('rclientbag') != '' AND $this->input->post('prclientbag') != '')
                    {
                        $argen = array(
                            'nom_client' => $this->input->post('rclientbag'),
                            'prenom_client' => $this->input->post('prclientbag'),
                            'contact_client' => $this->input->post('rclient_contactbag'),
                            'date_delivre' => mdate("%Y/%m/%d", now('UTC')),
                            'datedoc' => mdate("%Y/%m/%d", now('UTC')),
                        );
                        
                        $this->m_client->update((int)$this->input->post('clientcompbag'), $argen);

                
                            $today = mdate("%Y-%m-%d", now('UTC'));
                                            
                                           
                            $passecompt = $this->db->query("SELECT COUNT(b.id_bagage) AS id FROM bagages b WHERE b.date_create = '$today' AND b.idoperabagage = '$iduser'")->row();
                                
                                    
                                   if($arcod3 == NULL)
                                    {

                                        $argde = '';

                                    }
                                    else
                                    {

                                            $aregid = $this->db->query("SELECT d.idgaresdest FROM gare_dest d WHERE d.code_gadest = '$arcod3'")->row();

                                            $quartar = $this->db->query("SELECT g.codegares FROM gares g WHERE g.idengare = '$aregid->idgaresdest'")->row();

                                            $argde = $aregid->idgaresdest;
                                    }
                                    
                                        $derniercrn = $this->db->query("SELECT b.couleurcarnet FROM bagages b
                                            INNER JOIN lignes lg ON b.lgidbagage = lg.ident_ligne 
                                            JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                                            JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                                            JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                                            JOIN entreprise e ON c.id_entrep = e.id_entreprise
                                            WHERE e.ekey = '$cid'
                                            AND dest.id_compaga = '$cd'
                                            AND b.idgarebag = '$gid'
                                            AND b.date_create = '$today'
                                            ORDER BY b.lastbag_update DESC LIMIT 1")->row();

                                    if($quart3 == NULL)
                                    {
                                        $sargde = '';
                                    }
                                    else
                                    {

                                        $quart3;

                                        $aregid = $this->db->query("SELECT d.idgaresdest FROM gare_dest d WHERE d.code_gadest = '$arcod3'")->row();

                                        $sousgar_id = $this->db->query("SELECT sg.idsousgare FROM sousgare sg WHERE sg.gareprinceid = '$aregid->idgaresdest'
                                            AND sg.nomsousgare = '$quart3'")->row();

                                        $sargde = $sousgar_id->idsousgare;

                                    }

                                    $cdbag = mdate("%m%d", now('UTC')).($passecompt->id + 1).$gid.$sgid.$iduser.$usen;

                                            $tr = 'pas_transit';

                                            $cid = (int)$this->session->company->ekey;
                                            $cd = (int)$arecomp->id_compaga;

                                            $argupgab = array(
                                                'id_bagage' => $codecptr,
                                                'idoperabagage' => (int)$iduser,
                                                'lgidbagage' => $arreg,
                                                'clientbag' => (int)$this->input->post('clientcompbag'),
                                                'idgarebag' => $reg,
                                                'idsgarebag' => (int)$reg1,
                                                'gidarrbag' => $argde,
                                                'sgidarrbag' => (int)$sargde,
                                                'quartarr_bg' => $quart3,
                                                'codebag' => (string) $cdbag,
                                                'contactexpedi' => $this->input->post('expclient_contactbag'),
                                                'genrebagage' => 'suivi',
                                                'typebagages' => $chrnf,
                                                'nombrebagage' => (int)$nbres,
                                                'contenubagage' => $this->input->post('naturebagage'),
                                                'valeurbagage' => (double)$this->input->post('valeurbagage'),
                                                'prix_bagage' => (double)$this->input->post('fraisbag'),
                                                'transistbag' => $tr,
                                                'date_create' => mdate("%Y-%m-%d", now('UTC')),
                                            );
                                    

                                            $this->m_bagage->create($argupgab);

                                           
                                            if($derniercrn == NULL)
                                            {
                                                            
                                                $this->db->query("UPDATE bagages SET couleurcarnet = 'A' WHERE id_bagage = '$codecptr'");
                                            }

                                            else
                                            {
                                                if($derniercrn->couleurcarnet == 'A')
                                                {
                                                                
                                                    $this->db->query("UPDATE bagages SET couleurcarnet = 'B' WHERE id_bagage = '$codecptr'");
                                                }
                                                elseif($derniercrn->couleurcarnet == 'B')
                                                {
                                                                
                                                    $this->db->query("UPDATE bagages SET couleurcarnet = 'C' WHERE id_bagage = '$codecptr'");
                                                }
                                                elseif ($derniercrn->couleurcarnet == 'C')
                                                {
                                                                
                                                    $this->db->query("UPDATE bagages SET couleurcarnet = 'D' WHERE id_bagage = '$codecptr'");
                                                }
                                                elseif ($derniercrn->couleurcarnet == 'D')
                                                {
                                                                
                                                    $this->db->query("UPDATE bagages SET couleurcarnet = 'E' WHERE id_bagage = '$codecptr'");
                                                }

                                                else
                                                {
                                                                
                                                    $this->db->query("UPDATE bagages SET couleurcarnet = 'A' WHERE id_bagage = '$codecptr'");
                                                }

            
                                            }
                                                
                                            if($imprimeepson)
                                            {
                                                
                                                
                                                if($this->session->agent->userole === '1' OR $this->session->agent->userole === '12' OR $this->session->agent->userole === '10')
                                                {
                                                    redirect('Historique_Passagers/spdfepsonbagsuivi/'.$this->session->company->ekey.'/'.$codecptr.'/'.$gid.'/'.$iduser.'/'.$sgid);
                                                }else{

                                                    redirect('Historique_Passagers/spdfepsonbagsuivig/'.$this->session->company->ekey.'/'.$codecptr.'/'.$gid.'/'.$iduser.'/'.$sgid);
                                                }

                                            }
                                    
                    }
                    if($rcl != $this->input->post('rclientbag') AND $rcp != $this->input->post('prclientbag'))
                    {
                            $argen = array(
                                'type_client' => 'Adulte',
                                'nom_client' => $this->input->post('rclientbag'),
                                'prenom_client' => $this->input->post('prclientbag'),
                                'contact_client' => $this->input->post('rclient_contactbag'),
                                'date_delivre' => mdate("%Y/%m/%d", now('UTC')),
                                'datedoc' => mdate("%Y/%m/%d", now('UTC')),
                            );
                            
                            $cld = $this->m_client->create($argen);

                    
                            $today = mdate("%Y-%m-%d", now('UTC'));
                                            
                                           
                            $passecompt = $this->db->query("SELECT COUNT(b.id_bagage) AS id FROM bagages b WHERE b.date_create = '$today' AND b.idoperabagage = '$iduser'")->row();
                                
                                    
                                   if($arcod3 == NULL)
                                    {

                                        $argde = '';

                                    }
                                    else
                                    {

                                            $aregid = $this->db->query("SELECT d.idgaresdest FROM gare_dest d WHERE d.code_gadest = '$arcod3'")->row();

                                            $quartar = $this->db->query("SELECT g.codegares FROM gares g WHERE g.idengare = '$aregid->idgaresdest'")->row();

                                            $argde = $aregid->idgaresdest;
                                    }
                                    
                                    if($quart3 == NULL)
                                    {
                                        $sargde = '';
                                    }
                                    else
                                    {

                                        $quart3;
                                        
                                       
                                        $aregid = $this->db->query("SELECT d.idgaresdest FROM gare_dest d WHERE d.code_gadest = '$arcod3'")->row();

                                        $sousgar_id = $this->db->query("SELECT sg.idsousgare FROM sousgare sg WHERE sg.gareprinceid = '$aregid->idgaresdest'
                                            AND sg.nomsousgare = '$quart3'")->row();

                                        $sargde = $sousgar_id->idsousgare;
                                    }

                                    $derniercrn = $this->db->query("SELECT b.couleurcarnet FROM bagages b
                                        INNER JOIN lignes lg ON b.lgidbagage = lg.ident_ligne 
                                        JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                                        JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                                        JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                                        JOIN entreprise e ON c.id_entrep = e.id_entreprise
                                        WHERE e.ekey = '$cid'
                                        AND dest.id_compaga = '$cd'
                                        AND b.idgarebag = '$gid'
                                        AND b.date_create = '$today'
                                        ORDER BY b.lastbag_update DESC LIMIT 1")->row();
                                    
                                    $cdbag = mdate("%m%d", now('UTC')).($passecompt->id + 1).$gid.$sgid.$iduser.$usen;

                                   
                                        $tr = 'pas_transit';

                                        $argupgab = array(
                                            'id_bagage' => $codecptr,
                                            'idoperabagage' => (int)$iduser,
                                            'lgidbagage' => $arreg,
                                            'clientbag' => $cld,
                                            'idgarebag' => $reg,
                                            'idsgarebag' => (int)$reg1,
                                            'gidarrbag' => $argde,
                                            'sgidarrbag' => (int)$sargde,
                                            'quartarr_bg' => $quart3,
                                            'codebag' => (string) $cdbag,
                                            'contactexpedi' => $this->input->post('expclient_contactbag'),
                                            'genrebagage' => 'suivi',
                                            'typebagages' => $chrnf,
                                            'nombrebagage' => (int)$nbres,
                                            'contenubagage' => $this->input->post('naturebagage'),
                                            'valeurbagage' => (double)$this->input->post('valeurbagage'),
                                            'prix_bagage' => (double)$this->input->post('fraisbag'),
                                            'transistbag' => $tr,
                                            'date_create' => mdate("%Y-%m-%d", now('UTC')),
                                        );
                                

                                        $this->m_bagage->create($argupgab);
                                       

                                        if ($derniercrn == NULL)
                                        {
                                                        
                                            $this->db->query("UPDATE bagages SET couleurcarnet = 'A' WHERE id_bagage = '$codecptr'");
                                        }

                                        else
                                        {
                                            if ($derniercrn->couleurcarnet == 'A')
                                            {
                                                            
                                                $this->db->query("UPDATE bagages SET couleurcarnet = 'B' WHERE id_bagage = '$codecptr'");
                                            }
                                            elseif ($derniercrn->couleurcarnet == 'B')
                                            {
                                                            
                                                $this->db->query("UPDATE bagages SET couleurcarnet = 'C' WHERE id_bagage = '$codecptr'");
                                            }
                                            elseif ($derniercrn->couleurcarnet == 'C')
                                            {
                                                            
                                                $this->db->query("UPDATE bagages SET couleurcarnet = 'D' WHERE id_bagage = '$codecptr'");
                                            }
                                            elseif ($derniercrn->couleurcarnet == 'D')
                                            {
                                                            
                                                $this->db->query("UPDATE bagages SET couleurcarnet = 'E' WHERE id_bagage = '$codecptr'");
                                            }

                                            else
                                            {
                                                            
                                                $this->db->query("UPDATE bagages SET couleurcarnet = 'A' WHERE id_bagage = '$codecptr'");
                                            }
                                        }

                                        
                                        if($imprimeepson)
                                        {
                                            
                                            
                                            if($this->session->agent->userole === '1' OR $this->session->agent->userole === '12' OR $this->session->agent->userole === '10')
                                            {
                                                redirect('Historique_Passagers/spdfepsonbagsuivi/'.$this->session->company->ekey.'/'.$codecptr.'/'.$gid.'/'.$iduser.'/'.$sgid);
                                            }else{

                                                redirect('Historique_Passagers/spdfepsonbagsuivig/'.$this->session->company->ekey.'/'.$codecptr.'/'.$gid.'/'.$iduser.'/'.$sgid);
                                           }

                                        }        
                    } 
            }
            else
            {
                redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
            }
        }

        public function autresave($ckey){

            $this->company = $this->m_entreprises->get_key($ckey);
            $today = mdate("%Y-%m-%d", now('UTC'));
            $imprimeepson = $this->input->post('auepson');
            $gid = $this->input->post('augareconnect');
            $sgid = $this->input->post('ausousgareconnect');
            $idcmpt = $this->input->post('aucompconnected');
            $iduser = roleattribut_guard_post_hint($this->company->ekey, 'gareconnect', 'auuserconnected');
            $usen = substr($this->session->agent->username, 0, 1);

            $garec = $this->db->query("SELECT gr.codegares FROM gares gr WHERE gr.idengare = '$gid'")->row();

            $nugd = $garec->codegares;

                /*$lettre = $garec->codegares;

                $numeo = ord($lettre) - 64;
                $nugd = $numeo;*/
                
            $ches = $this->input->post('autypes_bagsans');

            $chrnf = implode(",",$ches);

            $depgd = strpos($this->input->post('audepargare'), '/');
            $reg = substr($this->input->post('audepargare'), 0, $depgd);
            $dpgdp = substr($this->input->post('audepargare'), $depgd + 1, strlen($this->input->post('audepargare')));

            $depgd1 = strpos($dpgdp, '/');
            $reg1 = substr($dpgdp, 0, $depgd1);
            $dpgdp1 = substr($dpgdp, $depgd1 + 1, strlen($dpgdp));

            $argd = strpos($this->input->post('auaxeconfirme'), '/');
            $arreg = substr($this->input->post('auaxeconfirme'), 0, $argd);
            $argdp = substr($this->input->post('auaxeconfirme'), $argd + 1, strlen($this->input->post('auaxeconfirme')));
                
            $argd1 = strpos($argdp, '/');
            $arreg2 = substr($argdp, 0, $argd1);
            $argdp3 = substr($argdp, $argd1 + 1, strlen($argdp));

            $arcod1 = strpos($arreg, '-');
            $arcod2 = substr($arreg, 0, $arcod1);

            $arcod3 = substr($arreg, $arcod1 + 1, strlen($arreg));

            $arecomp = $this->db->query("SELECT d.id_compaga FROM gare_dest d WHERE d.code_gadest = '$arreg2'")->row();


            $quart3 = $this->input->post('auquartconfirmebag');

            $rcl = $this->input->post('aucppasnompconf');
            $rcp = $this->input->post('aucppasprenompconf');


            if($this->input->post('auaxeconfirme') != NULL AND $this->input->post('aurcfclient_contact') != NULL AND $this->input->post('autypes_bagsans') != NULL AND $this->input->post('aunaturebagagesans') != NULL AND $this->input->post('aunombrebagsans') != NULL AND $this->input->post('aufraisbagsans') != NULL)
            {
                    $nbrs = $this->input->post('aunombrebagsans');

                    if($nbrs === '' OR $nbrs === '0' OR $nbrs === '-1'){

                        $nbres = '1';

                    }else
                    {
                        $nbres = $this->input->post('aunombrebagsans');;
                    }
                    

                    if($this->input->post('auclientconfirme') != '' AND $rcl === $this->input->post('aurcfclient') AND $rcp === $this->input->post('auprcfclient'))
                    {
                        $argen = array(
                            'nom_client' => $this->input->post('aurcfclient'),
                            'prenom_client' => $this->input->post('auprcfclient'),
                            'contact_client' => $this->input->post('aurcfclient_contact'),
                            'num_CNIB' => $this->input->post('cnibcf'),
                            'date_delivre' => $this->input->post('aucfdate_cnib'),
                            'datedoc' => mdate("%Y/%m/%d", now('UTC')),
                        );
                        
                        $this->m_client->update((int)$this->input->post('auclientconfirme'), $argen);

                    
                            $today = mdate("%Y-%m-%d", now('UTC'));
                                            
                            $aenc = date("y");

                            $annee = date("Y");


                            $codecptr = $this->m_bagage->next_id_bagage($idcmpt, $nugd, $aenc);

                            $passecompt = $this->db->query("SELECT COUNT(b.id_bagage) AS id FROM bagages b WHERE b.date_create = '$today' AND b.idoperabagage = '$iduser'")->row();
                                
                                    
                                   if($arcod3 == NULL)
                                    {
                                        $argde = '';
                                    }
                                    else
                                    {

                                        $aregid = $this->db->query("SELECT d.idgaresdest FROM gare_dest d WHERE d.code_gadest = '$arcod3'")->row();

                                        $quartar = $this->db->query("SELECT g.codegares FROM gares g WHERE g.idengare = '$aregid->idgaresdest'")->row();

                                        $argde = $aregid->idgaresdest;
                                    }
                                    
                                    if($quart3 == NULL)
                                    {
                                        $sargde = '';
                                    }
                                    else
                                    {
                                        $aregid = $this->db->query("SELECT d.idgaresdest FROM gare_dest d WHERE d.code_gadest = '$arcod3'")->row();

                                        $sousgar_id = $this->db->query("SELECT sg.idsousgare FROM sousgare sg WHERE sg.gareprinceid = '$aregid->idgaresdest'
                                            AND sg.nomsousgare = '$quart3'")->row();

                                        $sargde = $sousgar_id->idsousgare;
                                    }

                                    $cdbag = mdate("%m%d", now('UTC')).($passecompt->id + 1).$gid.$sgid.$iduser.$usen;

                                    
                                        $tr = 'pas_transit';

                                        $cid = (int)$this->session->company->ekey;
                                        $cd = (int)$arecomp->id_compaga;
                                        
                                        $derniercrn = $this->db->query("SELECT b.couleurcarnet FROM bagages b
                                            INNER JOIN lignes lg ON b.lgidbagage = lg.ident_ligne 
                                            JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                                            JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                                            JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                                            JOIN entreprise e ON c.id_entrep = e.id_entreprise
                                            WHERE e.ekey = '$cid'
                                            AND dest.id_compaga = '$cd'
                                            AND b.idgarebag = '$gid'
                                            AND b.date_create = '$today'
                                            ORDER BY b.lastbag_update DESC LIMIT 1")->row();

                                        $argupgab = array(
                                            'id_bagage' => $codecptr,
                                            'idoperabagage' => (int)$iduser,
                                            'lgidbagage' => $arreg,
                                            'clientbag' => (int)$this->input->post('auclientconfirme'),
                                            'idgarebag' => $reg,
                                            'idsgarebag' => (int)$reg1,
                                            'gidarrbag' => $argde,
                                            'sgidarrbag' => (int)$sargde,
                                            'quartarr_bg' => $quart3,
                                            'codebag' => (string) $cdbag,
                                            'contactexpedi' => $this->input->post('aurcfclient_contact'),
                                            'genrebagage' => 'sans_suivi',
                                            'typebagages' => $chrnf,
                                            'nombrebagage' => (int)$nbres,
                                            'contenubagage' => $this->input->post('aunaturebagagesans'),
                                            'valeurbagage' => (double)$this->input->post('auvaleurbagagesans'),
                                            'prix_bagage' => (double)$this->input->post('aufraisbagsans'),
                                            'transistbag' => $tr,
                                            'date_create' => mdate("%Y-%m-%d", now('UTC')),
                                        );
                                

                                        $this->m_bagage->create($argupgab);

                                        if($derniercrn == NULL)
                                        {
                                                        
                                            $this->db->query("UPDATE bagages SET couleurcarnet = 'A' WHERE id_bagage = '$codecptr'");
                                        }

                                        else
                                        {
                                            if($derniercrn->couleurcarnet == 'A')
                                            {
                                                            
                                                $this->db->query("UPDATE bagages SET couleurcarnet = 'B' WHERE id_bagage = '$codecptr'");
                                            }
                                            elseif($derniercrn->couleurcarnet == 'B')
                                            {
                                                            
                                                $this->db->query("UPDATE bagages SET couleurcarnet = 'C' WHERE id_bagage = '$codecptr'");
                                            }
                                            elseif ($derniercrn->couleurcarnet == 'C')
                                            {
                                                            
                                                $this->db->query("UPDATE bagages SET couleurcarnet = 'D' WHERE id_bagage = '$codecptr'");
                                            }
                                            elseif ($derniercrn->couleurcarnet == 'D')
                                            {
                                                            
                                                $this->db->query("UPDATE bagages SET couleurcarnet = 'E' WHERE id_bagage = '$codecptr'");
                                            }

                                            else
                                            {
                                                            
                                                $this->db->query("UPDATE bagages SET couleurcarnet = 'A' WHERE id_bagage = '$codecptr'");
                                            }
                                        }
                                        if($imprimeepson)
                                        {
                                            
                                           if($this->session->agent->userole === '1' OR $this->session->agent->userole === '12' OR $this->session->agent->userole === '10')
                                            {
                                                //redirect('Historique_Passagers/pdfepsonbagsuivitrans/'.$this->session->company->ekey.'/'.$idbag.'/'.$idbag1.'/'.$gid.'/'.$reg.'/'.$iduser.'/'.$sgid);

                                                redirect('Historique_Passagers/saupdfepsonbagsuivi/'.$this->session->company->ekey.'/'.$codecptr.'/'.$gid.'/'.$iduser.'/'.$sgid);
                                            }else{

                                                //redirect('Historique_Passagers/pdfepsonbagsuivitransg/'.$this->session->company->ekey.'/'.$idbag.'/'.$idbag1.'/'.$gid.'/'.$reg.'/'.$iduser.'/'.$sgid);
                                                redirect('Historique_Passagers/saupdfepsonbagsuivig/'.$this->session->company->ekey.'/'.$codecptr.'/'.$gid.'/'.$iduser.'/'.$sgid);
                                            }
                                        }   
                    }
                    if($rcl != $this->input->post('aurcfclient') AND $rcp != $this->input->post('auprcfclient'))
                    {
                            $argen = array(
                                'type_client' => 'Adulte',
                                'nom_client' => $this->input->post('aurcfclient'),
                                'prenom_client' => $this->input->post('auprcfclient'),
                                'contact_client' => $this->input->post('aurcfclient_contact'),
                                'num_CNIB' => $this->input->post('cnibcf'),
                                'date_delivre' => $this->input->post('aucfdate_cnib'),
                                'datedoc' => mdate("%Y/%m/%d", now('UTC')),
                            );
                            
                            $cld = $this->m_client->create($argen);

                    
                            $today = mdate("%Y-%m-%d", now('UTC'));
                                            
                            $aenc = date("y");

                            $annee = date("Y");


                            $codecptr = $this->m_bagage->next_id_bagage($idcmpt, $nugd, $aenc);               
                            $passecompt = $this->db->query("SELECT COUNT(b.id_bagage) AS id FROM bagages b WHERE b.date_create = '$today' AND b.idoperabagage = '$iduser'")->row();
                                
                                    
                                   if($arcod3 == NULL)
                                    {
                                        $argde = '';
                                    }
                                    else
                                    {

                                        $aregid = $this->db->query("SELECT d.idgaresdest FROM gare_dest d WHERE d.code_gadest = '$arcod3'")->row();

                                        $quartar = $this->db->query("SELECT g.codegares FROM gares g WHERE g.idengare = '$aregid->idgaresdest'")->row();

                                        $argde = $aregid->idgaresdest;
                                    }
                                    
                                    if($quart3 == NULL)
                                    {
                                        $sargde = '';
                                    }
                                    else
                                    {
                                        $aregid = $this->db->query("SELECT d.idgaresdest FROM gare_dest d WHERE d.code_gadest = '$arcod3'")->row();

                                        $sousgar_id = $this->db->query("SELECT sg.idsousgare FROM sousgare sg WHERE sg.gareprinceid = '$aregid->idgaresdest'
                                            AND sg.nomsousgare = '$quart3'")->row();

                                        $sargde = $sousgar_id->idsousgare;
                                    }

                                    $derniercrn = $this->db->query("SELECT b.couleurcarnet FROM bagages b
                                    INNER JOIN lignes lg ON b.lgidbagage = lg.ident_ligne 
                                    JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                                    WHERE e.ekey = '$cid'
                                    AND dest.id_compaga = '$cd'
                                    AND b.idgarebag = '$gid'
                                    AND b.date_create = '$today'
                                    ORDER BY b.lastbag_update DESC LIMIT 1")->row();
                                    
                                    $cdbag = mdate("%m%d", now('UTC')).($passecompt->id + 1).$gid.$sgid.$iduser.$usen;

                                    
                                        $tr = 'pas_transit';

                                        $argupgab = array(
                                            'id_bagage' => $codecptr,
                                            'idoperabagage' => (int)$iduser,
                                            'lgidbagage' => $arreg,
                                            'clientbag' => $cld,
                                            'idgarebag' => $reg,
                                            'idsgarebag' => (int)$reg1,
                                            'gidarrbag' => $argde,
                                            'sgidarrbag' => (int)$sargde,
                                            'quartarr_bg' => $quart3,
                                            'codebag' => (string) $cdbag,
                                            'contactexpedi' => $this->input->post('aurcfclient_contact'),
                                            'genrebagage' => 'sans_suivi',
                                            'typebagages' => $chrnf,
                                            'nombrebagage' => (int)$nbres,
                                            'contenubagage' => $this->input->post('aunaturebagagesans'),
                                            'valeurbagage' => (double)$this->input->post('auvaleurbagagesans'),
                                            'prix_bagage' => (double)$this->input->post('aufraisbagsans'),
                                            'transistbag' => $tr,
                                            'date_create' => mdate("%Y-%m-%d", now('UTC')),
                                        );
                                

                                        $this->m_bagage->create($argupgab);
                                       
                                       
                                        if ($derniercrn == NULL)
                                        {
                                                        
                                            $this->db->query("UPDATE bagages SET couleurcarnet = 'A' WHERE id_bagage = '$codecptr'");
                                        }

                                        else
                                        {
                                            if ($derniercrn->couleurcarnet == 'A')
                                            {
                                                            
                                                $this->db->query("UPDATE bagages SET couleurcarnet = 'B' WHERE id_bagage = '$codecptr'");
                                            }
                                            elseif ($derniercrn->couleurcarnet == 'B')
                                            {
                                                            
                                                $this->db->query("UPDATE bagages SET couleurcarnet = 'C' WHERE id_bagage = '$codecptr'");
                                            }
                                            elseif ($derniercrn->couleurcarnet == 'C')
                                            {
                                                            
                                                $this->db->query("UPDATE bagages SET couleurcarnet = 'D' WHERE id_bagage = '$codecptr'");
                                            }
                                            elseif ($derniercrn->couleurcarnet == 'D')
                                            {
                                                            
                                                $this->db->query("UPDATE bagages SET couleurcarnet = 'E' WHERE id_bagage = '$codecptr'");
                                            }

                                            else
                                            {
                                                            
                                                $this->db->query("UPDATE bagages SET couleurcarnet = 'A' WHERE id_bagage = '$codecptr'");
                                            }
                                        }
                                        
                                        if($imprimeepson)
                                        {
                                            
                                            if($this->session->agent->userole === '1' OR $this->session->agent->userole === '12' OR $this->session->agent->userole === '10')
                                            {
                                                redirect('Historique_Passagers/saupdfepsonbagsuivi/'.$this->session->company->ekey.'/'.$codecptr.'/'.$gid.'/'.$iduser.'/'.$sgid);
                                            }else{

                                                redirect('Historique_Passagers/saupdfepsonbagsuivig/'.$this->session->company->ekey.'/'.$codecptr.'/'.$gid.'/'.$iduser.'/'.$sgid);
                                            }

                                        }
                    }
            }
            else
            {
                redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
            }
        }
        

        public function retour($ckey)
        {
            $this->company = $this->m_entreprises->get_key($ckey);
                $gid = $this->input->post('retgareconnects');
                $sgid = $this->input->post('retsousgareconnect');
                $idcmpt = $this->input->post('retcompconnected');
                $iduser = roleattribut_guard_post_hint($this->company->ekey, 'gareconnect', 'retuserconnecteds');

                $usrets= $this->input->post('usrets');
                $retsgds = $this->input->post('retsgds');

                $cid = $this->session->company->ekey;

                $cd = $this->input->post('compcd');
                $reg = $this->input->post('retgareconnects');

                $usen = substr($this->session->agent->username, 0, 1);
                $today = mdate("%Y-%m-%d", now('UTC'));

                $retimprimeepson = $this->input->post('retepson');

                if($this->input->post('retcodeclient') != NULL AND $this->input->post('retnomprenomcl') != NULL)
                {
                    if($retimprimeepson)
                    { 
                            $compnp = $this->db->query("SELECT COUNT(code_non_pass) AS id FROM non_passager np WHERE np.datevente = '$today'")->row();
                            $idemt = 'N';

                            $cdnpas = mdate("%m%d", now('UTC')).$idemt.($compnp->id + 1).$usen.$iduser; 
                            $derniernp = $this->db->query("SELECT np.verifnonpassager FROM non_passager np 
                            JOIN lignes lg ON np.id_ligne_pass = lg.ident_ligne 
                            JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                            JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                            JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                            JOIN entreprise e ON c.id_entrep = e.id_entreprise
                            WHERE e.ekey = '$cid'
                            AND dest.id_compaga ='$cd'
                            AND ex.code_gaexp = '$reg'
                            AND np.datevente = '$today' ORDER BY datenp_create DESC LIMIT 1")->row();

                            $tpcdpas1 = $this->input->post('retcodetickets');
                            $tpcdpas = $this->input->post('retcodeclient');
                            
                            $nonarray = array(
                                'code_non_pass' => $this->input->post('retcodetickets'),
                                'codeticket' => $cdnpas,
                                'cptus' => $usrets,
                                'sousgareidentif' => $retsgds,
                                'id_client_npass' => $this->input->post('retcles'),
                                'id_ligne_pass' => $this->input->post('retligneids'),
                                'nom_ligne' => $this->input->post('retnomlignes'),
                                'prixretour' => $this->input->post('retprixvents'),
                                'datevente' => mdate("%Y/%m/%d", now('UTC')),
                                'creatednp_at' => now('UTC'),
                            );

                            $nonclid = $this->m_non_passager->create($nonarray);


                                if ($derniernp == NULL)
                                {
                                                
                                    $this->db->query("UPDATE non_passager SET verifnonpassager = 'A' WHERE code_non_pass = '$tpcdpas1' AND codeticket = '$cdnpas'");
                                }
                                else
                                {
                                    if ($derniernp->verifnonpassager == 'A')
                                    {
                                                    
                                        $this->db->query("UPDATE non_passager SET verifnonpassager = 'B' WHERE code_non_pass = '$tpcdpas1' AND codeticket = '$cdnpas'");
                                    }
                                    elseif ($derniernp->verifnonpassager == 'B')
                                    {
                                                    
                                        $this->db->query("UPDATE non_passager SET verifnonpassager = 'C' WHERE code_non_pass = '$tpcdpas1' AND codeticket = '$cdnpas'");
                                    }
                                    elseif($derniernp->verifnonpassager == 'C')
                                    {
                                        $this->db->query("UPDATE non_passager SET verifnonpassager = 'D' WHERE code_non_pass = '$tpcdpas1' AND codeticket = '$cdnpas'");
                                    }
                                    elseif($derniernp->verifnonpassager == 'D')
                                    {
                                        $this->db->query("UPDATE non_passager SET verifnonpassager = 'E' WHERE code_non_pass = '$tpcdpas1' AND codeticket = '$cdnpas'");
                                    }
                                    else
                                    {
                                        $this->db->query("UPDATE non_passager SET verifnonpassager = 'A' WHERE code_non_pass = '$tpcdpas1' AND codeticket = '$cdnpas'");
                                    }
                                }

                                redirect('Historique_Passagers/epretour/' . $this->session->company->ekey . '/' . $tpcdpas1.'/'.$gid.'/'.$iduser. '/'.$sgid);   
                                
                    }
                }

                else
                {
                    redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
                }
                
        }

        public function savebagesc($ckey){

            $this->company = $this->m_entreprises->get_key($ckey);

            $gid = $this->input->post('gareconnectescalbag');
            if ($gid === null || $gid === '') {
                $gid = $this->input->post('gareconnect');
            }
            $sgid = $this->input->post('sousgareconnectescalbag');
            if ($sgid === null || $sgid === '') {
                $sgid = $this->input->post('sousgareconnect');
            }
            $iduser = roleattribut_guard_post_hint(
                $this->company->ekey,
                array('gareconnectescalbag', 'gareconnect'),
                array('userconnectedescalbag', 'userconnected')
            );

            $bagage_back = 'confirmation/bagageescales/' . $this->company->ekey . '/'
                . $iduser . '/' . $gid . '/' . $sgid;

            if ($msg = compte_arret_guard_sale('bagage', $iduser, $gid)) {
                compte_arret_redirect_guichet($iduser, $gid, $sgid, $msg);
                return;
            }

            $bagepsonesc = $this->input->post('epsonbagsansesc');
            $idcmpt = $this->input->post('compconnectedescalbag');

            // Rôle 17 : bagage uniquement sur l'itinéraire de l'escale liée au compte.
            if (function_exists('role17_is_agent') && role17_is_agent()) {
                if (!function_exists('role17_forced_escale')) {
                    $this->load->helper('role17_context');
                }
                $forced = role17_forced_escale($iduser, $gid);
                $ligne_post = trim((string) $this->input->post('lignedepaescalbag'));
                $ligne_forced = $forced && !empty($forced['id_lignes'])
                    ? (string) $forced['id_lignes']
                    : '';
                if ($ligne_forced === '' || $ligne_post === '' || (string) $ligne_post !== (string) $ligne_forced) {
                    $this->session->set_flashdata(
                        'error',
                        'Bagage refusé : le ticket doit appartenir à l’itinéraire de votre escale affectée.'
                    );
                    redirect($bagage_back);
                    return;
                }
            }

            if (!function_exists('role17_guard_frais_expedition')) {
                $this->load->helper('role17_context');
            }
            if (!role17_guard_frais_expedition(
                $iduser,
                $gid,
                $sgid,
                $bagage_back,
                'fraisbagsansesc',
                500
            )) {
                return;
            }

            $ch = $this->input->post('types_bagsansesc');
            $chr = is_array($ch) ? implode(',', $ch) : (string) $ch;

            $quart3 = trim((string) $this->input->post('quartpassesesc'));
            $ligneRaw = trim((string) $this->input->post('lignedepaescalbag'));
            $cid = (int) $this->session->company->ekey;
            $cd = 0;
            $arcod3 = null;
            $argde = '';
            $sargde = '';

            // Format legacy : CODEEXP-CODEDEST
            if ($ligneRaw !== '' && strpos($ligneRaw, '-') !== false) {
                $arcod1 = strpos($ligneRaw, '-');
                $arcod3 = substr($ligneRaw, $arcod1 + 1);
                $arecomp = $this->db->query(
                    'SELECT d.id_compaga, d.idgaresdest FROM gare_dest d WHERE d.code_gadest = ? LIMIT 1',
                    array($arcod3)
                )->row();
                if ($arecomp) {
                    $cd = (int) $arecomp->id_compaga;
                    $argde = $arecomp->idgaresdest;
                }
            } elseif ($ligneRaw !== '' && ctype_digit($ligneRaw)) {
                // Format r17 : ident_ligne numérique (posté après vérif ticket).
                $ligRow = $this->db->query(
                    'SELECT lg.ident_ligne, lg.gadest_lg, dest.id_compaga, dest.idgaresdest, dest.code_gadest
                     FROM lignes lg
                     JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                     WHERE lg.ident_ligne = ?
                     LIMIT 1',
                    array((int) $ligneRaw)
                )->row();
                if ($ligRow) {
                    $cd = (int) $ligRow->id_compaga;
                    $argde = $ligRow->idgaresdest;
                    $arcod3 = $ligRow->code_gadest;
                }
            }

            // Fallback : id_compaga rempli côté formulaire après vérif ticket.
            if ($cd <= 0) {
                $cd = (int) $this->input->post('idcompagadescbag');
            }
            if ($cd <= 0) {
                $this->session->set_flashdata(
                    'error',
                    'Bagage refusé : itinéraire / destination introuvable. Revérifiez le code ticket.'
                );
                redirect($bagage_back);
                return;
            }

            if ($argde === '' && $arcod3) {
                $aregid = $this->db->query(
                    'SELECT d.idgaresdest FROM gare_dest d WHERE d.code_gadest = ? LIMIT 1',
                    array($arcod3)
                )->row();
                if ($aregid) {
                    $argde = $aregid->idgaresdest;
                }
            }

            if ($quart3 !== '' && $argde !== '') {
                $quartClean = preg_replace('/^\[LIBRE\]\s*/i', '', $quart3);
                $sousgar_id = $this->db->query(
                    'SELECT sg.idsousgare FROM sousgare sg
                     WHERE sg.gareprinceid = ?
                     AND (sg.nomsousgare = ? OR sg.nomsousgare = ?)
                     LIMIT 1',
                    array($argde, $quart3, $quartClean)
                )->row();
                if ($sousgar_id) {
                    $sargde = $sousgar_id->idsousgare;
                }
            }

            $codeTicket = $this->input->post('codeticketbagsesc');
            if ($codeTicket === null || $codeTicket === '') {
                $codeTicket = $this->input->post('codetickbagsansesc');
            }

            $fields_ok = (
                $this->input->post('passcontactbagsansescbg') != null
                && $this->input->post('nclientescalbag') != null
                && $this->input->post('cpprclientescalbag') != null
                && $this->input->post('idlgeheurescalbag') != null
                && $codeTicket != null && $codeTicket !== ''
                && $this->input->post('types_bagsansesc') != null
                && $this->input->post('naturebagagesansesc') != null
                && $this->input->post('nombrebagsansesc') != null
                && $this->input->post('fraisbagsansesc') != null
            );

            if ($fields_ok)
            {
                $nbrs = $this->input->post('nombrebagsansesc');

                if ($nbrs === '' OR $nbrs === '0' OR $nbrs === '-1') {
                    $nbres = '1';
                } else {
                    $nbres = $this->input->post('nombrebagsansesc');
                }

                // Carnet : ne pas exiger gaexp_lg = gare escale (souvent ≠ origine ligne).
                // Le code enregistré est celui du lieu d'escale, pas la gare d'affiliation.
                $this->load->helper('role17_context');
                $gare_lieu = function_exists('role17_code_gaexp_for_roleattribut')
                    ? role17_code_gaexp_for_roleattribut($iduser)
                    : '';
                if ($gare_lieu === '') {
                    $gare_lieu = $gid;
                }
                $derniercrnesc = $this->db->query(
                    "SELECT be.couleurcarnetesc FROM bagagesesc be
                    JOIN ligne_heure lh ON be.id_lgeheuresc = lh.id_ligneheure
                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                    JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                    JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = ?
                    AND dest.id_compaga = ?
                    AND be.idgarebagesc = ?
                    ORDER BY be.lastbag_updateesc DESC LIMIT 1",
                    array($cid, $cd, $gare_lieu)
                )->row();

                if ($bagepsonesc)
                {
                    $argupgabesc = array(
                        'idoperabagageesc' => $iduser,
                        'id_lgeheuresc' => $this->input->post('idlgeheurescalbag'),
                        'clientbagesc' => $this->input->post('cprclientescalbag'),
                        'idgarebagesc' => $gare_lieu,
                        'idsgarebagesc' => $sgid,
                        'gidarrbagesc' => $argde,
                        'sgidarrbagesc' => $sargde,
                        'codebagesc' => $codeTicket,
                        'contactexpediesc' => $this->input->post('passcontactbagsansescbg'),
                        'genrebagageesc' => 'sans_suivi',
                        'typebagagesesc' => $chr,
                        'nombrebagageesc' => $nbres,
                        'contenubagageesc' => $this->input->post('naturebagagesansesc'),
                        'valeurbagageesc' => $this->input->post('valeurbagagesansesc'),
                        'prix_bagageesc' => $this->input->post('fraisbagsansesc'),
                        'transistbagesc' => 'pas_transit',
                        'date_createesc' => mdate("%Y-%m-%d", now('UTC')),
                    );

                    $idbagesc = $this->m_bagageesc->create($argupgabesc);

                    if (!$idbagesc) {
                        $this->session->set_flashdata('error', 'Enregistrement bagage échoué — réessayez.');
                        redirect($bagage_back);
                        return;
                    }

                    if ($derniercrnesc == NULL)
                    {
                        $this->db->query("UPDATE bagagesesc SET couleurcarnetesc = 'A' WHERE id_bagageesc = '$idbagesc' AND prix_bagageesc != '0.00'");
                    }
                    else
                    {
                        if ($derniercrnesc->couleurcarnetesc == 'A')
                        {
                            $this->db->query("UPDATE bagagesesc SET couleurcarnetesc = 'B' WHERE id_bagageesc = '$idbagesc' AND prix_bagageesc != '0.00'");
                        }
                        elseif ($derniercrnesc->couleurcarnetesc == 'B')
                        {
                            $this->db->query("UPDATE bagagesesc SET couleurcarnetesc = 'C' WHERE id_bagageesc = '$idbagesc' AND prix_bagageesc != '0.00'");
                        }
                        elseif ($derniercrnesc->couleurcarnetesc == 'C')
                        {
                            $this->db->query("UPDATE bagagesesc SET couleurcarnetesc = 'D' WHERE id_bagageesc = '$idbagesc' AND prix_bagageesc != '0.00'");
                        }
                        elseif ($derniercrnesc->couleurcarnetesc == 'D')
                        {
                            $this->db->query("UPDATE bagagesesc SET couleurcarnetesc = 'E' WHERE id_bagageesc = '$idbagesc' AND prix_bagageesc != '0.00'");
                        }
                        else
                        {
                            $this->db->query("UPDATE bagagesesc SET couleurcarnetesc = 'A' WHERE id_bagageesc = '$idbagesc' AND prix_bagageesc != '0.00'");
                        }
                    }

                    redirect('Historique_Passagers/pdfepsonbagesc/'.$this->session->company->ekey.'/'.$idbagesc.'/'.$gid.'/'.$iduser.'/'.$sgid);
                    return;
                }

                $this->session->set_flashdata('error', 'Impression non demandée — relancez FACTURER.');
                redirect($bagage_back);
                return;
            }

            $this->session->set_flashdata(
                'error',
                'Bagage incomplet : vérifiez le code ticket, le type, le contenu, le nombre et les frais (≥ 500).'
            );
            redirect($bagage_back);
        }


        /**
         * Sous-gare d’arrivée courrier escale.
         * Rôle 17 : escale choisie, sinon sous-gare principale de la gare CBT.
         */
        protected function _r17_arrivee_sousgare($aregid, $quartNom, $codeGadest)
        {
            $idGare = ($aregid && !empty($aregid->idgaresdest)) ? (string) $aregid->idgaresdest : '';
            if (function_exists('role17_is_agent') && role17_is_agent() && $idGare !== '') {
                $princ = $this->db->query(
                    "SELECT idsousgare FROM sousgare WHERE gareprinceid = ? ORDER BY idsousgare ASC LIMIT 1",
                    array($idGare)
                )->row();
                if ($princ) {
                    return $princ;
                }
            }
            $quartNom = $this->db->escape_str((string) $quartNom);
            $idEsc = $this->db->escape_str($idGare);
            return $this->db->query(
                "SELECT sg.idsousgare FROM sousgare sg WHERE sg.gareprinceid = '{$idEsc}' AND sg.nomsousgare = '{$quartNom}'"
            )->row();
        }

        public function addordesc($ckey)
        {
            $cid = $this->session->company->ekey;

            $this->company = $this->m_entreprises->get_key($ckey);
            $iduser = $this->input->post('userconnect');
            $sgid = $this->input->post('sousgareconnect');
            $gid = $this->input->post('gareattribuer');
            if ($msg = compte_arret_guard_sale('courrier', $iduser, $gid)) {
                compte_arret_redirect_guichet($iduser, $gid, $sgid, $msg);
                return;
            }

            if (!role17_guard_courrier_destination(
                $iduser,
                $gid,
                $sgid,
                'confirmation/courrierescales/' . $this->company->ekey . '/' . $iduser . '/' . $gid . '/' . $sgid
            )) {
                return;
            }

            if (!role17_guard_frais_expedition(
                $iduser,
                $gid,
                $sgid,
                'confirmation/courrierescales/' . $this->company->ekey . '/' . $iduser . '/' . $gid . '/' . $sgid,
                'fraisexesc',
                500
            )) {
                return;
            }

            $deparRaw = trim((string) $this->input->post('deparcourrieresc'));
            if ($deparRaw === '' || strpos($deparRaw, '/') === false) {
                $this->session->set_flashdata(
                    'error',
                    'Expédition (gare de départ) manquante — rouvrez le formulaire courrier.'
                );
                redirect(
                    'confirmation/courrierescales/' . $this->company->ekey . '/'
                    . $iduser . '/' . $gid . '/' . $sgid
                );
                return;
            }

            $imprimepson = $this->input->post('epsonesc');
            $idcmpt = $this->input->post('compconnected');
            $usen = substr($this->session->agent->username, 0, 1);

            if($this->input->post('heuredpcouresc') != NULL AND $this->input->post('quartconfirmeesc') != NULL AND $this->input->post('datedepartesc') != NULL AND $this->input->post('types_couresc') != NULL AND $this->input->post('naturecolesc') != NULL OR $this->input->post('persopassdestesc') != NULL OR $this->input->post('compagniepassdestesc') != NULL)
            {
                $nbrs = $this->input->post('nombrecolesc');

                if($nbrs === '' OR $nbrs === '0' OR $nbrs === '-1'){

                    $nbres = '1';

                }else
                {
                    $nbres = $this->input->post('nombrecolesc');
                }

                
                $depgd = strpos($this->input->post('deparcourrieresc'), '/');
                $reg = substr($this->input->post('deparcourrieresc'), 0, $depgd);
                $dpgdp = substr($this->input->post('deparcourrieresc'), $depgd + 1, strlen($this->input->post('deparcourrieresc')));

                $depgd1 = strpos($dpgdp, '/');
                $reg1 = substr($dpgdp, 0, $depgd1);
                $dpgdp1 = substr($dpgdp, $depgd1 + 1, strlen($dpgdp));

                
                $argd = strpos($this->input->post('arricouresc'), '/');
                $arreg = substr($this->input->post('arricouresc'), 0, $argd);
                $argdp = substr($this->input->post('arricouresc'), $argd + 1, strlen($this->input->post('arricouresc')));
                
                $argd1 = strpos($argdp, '/');
                $arreg2 = substr($argdp, 0, $argd1);
                $argdp3 = substr($argdp, $argd1 + 1, strlen($argdp));

                // Escale choisie : arrivée = cette escale (gare de l’escale sur la ligne), pas la sous-gare.
                if (function_exists('role17_is_agent') && role17_is_agent()) {
                    if (!function_exists('role17_escale_code_gadest')) {
                        $this->load->helper('role17_context');
                    }
                    $escCode = role17_escale_code_gadest($this->input->post('escale_arr_esc'), $arreg);
                    if ($escCode !== '') {
                        $arreg = $escCode;
                    }
                }

                // Rôle 17 : ligne attribuée (évite BOR-BOB inventé qui casse le reçu).
                if (!function_exists('role17_courrier_idlignes')) {
                    $this->load->helper('role17_context');
                }
                $id_lignes_code = role17_courrier_idlignes($iduser, $gid, $reg . '-' . $arreg);

                $arecomp = $this->db->query("SELECT d.id_compaga FROM gare_dest d WHERE d.code_gadest = '$arreg'")->row();

                if (!$arecomp || empty($arecomp->id_compaga)) {
                    $this->session->set_flashdata(
                        'error',
                        'Destination invalide pour le courrier — choisissez une arrivée de votre itinéraire.'
                    );
                    redirect(
                        'confirmation/courrierescales/' . $this->company->ekey . '/'
                        . $iduser . '/' . $gid . '/' . $sgid
                    );
                    return;
                }

                $cd = $arecomp->id_compaga;
                
                $typecl = strpos($this->input->post('type_persoesc'), '/');
                $typeclid = substr($this->input->post('type_persoesc'), 0, $typecl);
                $idtypecl = substr($this->input->post('type_persoesc'), $typecl + 1, strlen($this->input->post('type_persoesc')));
                
                $natu = strpos($this->input->post('types_couresc'), '/');
                $natid = substr($this->input->post('types_couresc'), 0, $natu);
                $nat = substr($this->input->post('types_couresc'), $natu + 1, strlen($this->input->post('types_couresc')));
                
                $natu1 = strpos($nat, '/');
                $natid1 = substr($nat, 0, $natu1);
                $nat1 = substr($nat, $natu1 + 1, strlen($nat));

                $quart1 = strpos($this->input->post('quartconfirmeesc'), '/');
                $quart2 = substr($this->input->post('quartconfirmeesc'), 0, $quart1);
                $quart3 = substr($this->input->post('quartconfirmeesc'), $quart1 + 1, strlen($this->input->post('quartconfirmeesc')));
               

                $rcl = $this->input->post('cprclientexpesc');
                $rcp = $this->input->post('cpprclientexpesc');
                $rcn = $this->input->post('cpcnibexpesc');
                $rcd = $this->input->post('cpdate_cnibexpesc');
                $rl = $this->input->post('cplieudelivrexpesc');
                $tycl = $this->input->post('clientypeexpesc');
                
                $rcldest = $this->input->post('cprclientdestesc');
                $rcpdest = $this->input->post('cpprclientdestesc');
                
                $tycldest = $this->input->post('clientypedestesc');
                $typcldest = $this->input->post('typeclientsesc');


                    if($this->input->post('clientpasscompesc') != '' AND $rcl === $this->input->post('nomexpesc') AND $rcp === $this->input->post('prenomexpesc') AND $rcn === $this->input->post('cnibesc') AND $tycl === $idtypecl AND $rcd === $this->input->post('date_cnibesc') AND $rl === $this->input->post('lieuetabesc') AND $this->input->post('clientcompassdestesc') != '' AND $rcldest === $this->input->post('nomdestesc') AND $rcpdest === $this->input->post('prenomdestesc'))
                    {
                        $argex = array(
                            'nom_client' => $this->input->post('nomexpesc'),
                            'type_client' => $idtypecl,
                            'prenom_client' => $this->input->post('prenomexpesc'),
                            'contact_client' => $this->input->post('contact_expesc'),
                            'num_CNIB' => $this->input->post('cnibesc'),
                            'date_delivre' => $this->input->post('date_cnibesc'),
                            'lieu_delivre' => $this->input->post('lieuetabesc'),
                            'datedoc' => mdate("%Y/%m/%d", now('UTC')),
                        );
                            $this->m_client->update($this->input->post('clientpasscompesc'), $argex);

                            $argc = array(
                                'clientexpedit' => $this->input->post('clientpasscompesc'),
                                'dateexpedition' => $this->input->post('datedepartesc'),
                            );
                            
                            $exp = $this->m_expediteur->create($argc);
                      
                            $argd = array(
                                'nom_client' => $this->input->post('nomdestesc'),
                                'type_client' => $this->input->post('typeclientsesc'),
                                'prenom_client' => $this->input->post('prenomdestesc'),
                                'contact_client' => $this->input->post('contact_destesc'),
                                'date_delivre' => $this->input->post('date_cnibdestesc'),
                                'datedoc' => mdate("%Y/%m/%d", now('UTC')),
                            );

                            $this->m_client->update($this->input->post('clientcompassdestesc'), $argd);

                            
                            $argd1 = array(
                                'client_recept' => $this->input->post('clientcompassdestesc'),
                            );
                            
                            $dest = $this->m_recepteur->create($argd1);

                            if ($exp != NULL AND $dest != NULL) 

                        //insertion des données dans la table courriers
                        $coarray = array(
                            'expditid' => $exp,
                            'receptid' => $dest, 
                        );
                        $colis = $this->m_expedition_reception->create($coarray);
                        
                        // Get the auto generated CODE
                        $carray = array(
                            'idlignes' => $id_lignes_code,
                            'exprecepident' => $colis,
                            'valeurscoli'=> $this->input->post('valeur1esc'),
                            'naturecoli' => $natid1,
                            'nombrecolis' => $nbres,
                        
                        );
                        $codecol = $this->m_code_courrier->create($carray);

                        $today = mdate("%Y-%m-%d", now('UTC'));
                        
                       
                        $passecompter = $this->db->query("SELECT COUNT(courrierexpidesc) AS id FROM courriers_expesc xp WHERE xp.dateenvoiesc = '$today' AND xp.idoperateuresc = '$iduser'")->row();
                        $passecompt = $this->db->query("SELECT COUNT(courrierexpidesc) AS id FROM courriers_expesc xp WHERE xp.dateenvoiesc = '$today'")->row();

                       
                        $derniercr = $this->db->query("SELECT xp.verifcouresc FROM courriers_expesc xp
                                JOIN ligne_heure lh ON xp.departcolisesc = lh.id_ligneheure
                                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                                WHERE e.ekey = '$cid'
                                AND dest.id_compaga ='$cd'
                                AND ex.code_gaexp = '$gid'
                                ORDER BY dateemis_recuesc DESC LIMIT 1")->row();
                        
                        $aregid = $this->db->query("SELECT d.idgaresdest, d.code_gadest FROM gare_dest d WHERE d.code_gadest = '$arreg' LIMIT 1")->row();

                        if (!$aregid || empty($aregid->idgaresdest)) {
                            $this->session->set_flashdata(
                                'error',
                                'Gare d’arrivée introuvable pour cette destination.'
                            );
                            redirect(
                                'confirmation/courrierescales/' . $this->company->ekey . '/'
                                . $iduser . '/' . $gid . '/' . $sgid
                            );
                            return;
                        }

                        $quartar = $this->db->query("SELECT g.codegares FROM gares g WHERE g.idengare = '$aregid->idgaresdest'")->row();

                        $sousgar_id = $this->_r17_arrivee_sousgare($aregid, $quart3, $arreg);
                        $sousgare_arr_id = ($sousgar_id && !empty($sousgar_id->idsousgare))
                            ? $sousgar_id->idsousgare
                            : $sgid;

                            $argare_ar = (!empty($quartar) && !empty($quartar->codegares)) ? $quartar->codegares : '';
                        $codcour = $argdp3.$dpgdp1.mdate("%y%m%d", now('UTC')).($passecompter->id + 1).$argare_ar.$quart2.(($__lieu = role17_code_gaexp_for_roleattribut($iduser)) !== '' ? $__lieu : $gid).$usen.$iduser.$nat1;
                        $cdcour = $dpgdp1.mdate("%m%d", now('UTC')).($passecompt->id + 1).$argare_ar.$quart2.$nat1;

                                    $tr = 'pas_transit';

                                    $arraycours = array(
                                        'courrierexpidesc' => $codcour,
                                        'num_couresc' => $cdcour,
                                        'departcolisesc' => $this->input->post('heuredpcouresc'),
                                        'id_codecourrieresc' => $codecol,
                                        'idoperateuresc' => $iduser,
                                        'courrierdepartgareesc' => $reg1,
                                        'quartier_courrieresc' => $quart3,
                                        'garearrivecolisesc'=> (!empty($aregid->code_gadest) ? $aregid->code_gadest : $arreg),
                                        'sousgarearrividesc' => $sousgare_arr_id,
                                        'dateenvoiesc' => mdate("%Y-%m-%d", now('UTC')),
                                        'prixcolisesc' => $this->input->post('fraisexesc'),
                                        'naturecourrieresc' => $this->input->post('naturecolesc'),
                                        'statuscourrieresc' => $tr,                     
                                        'dateenvoicour_atesc' => now('UTC'),
                                    );
                                    
                                    $this->m_courrier_expedieresc->create($arraycours);

                                    $cdcourdp = $this->input->post('heuredpcouresc');

                                        
                                        if ($derniercr == NULL)
                                        {
                                                        
                                            $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'A' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                        }

                                        else
                                        {
                                            if ($derniercr->verifcouresc == 'A')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'B' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                            elseif ($derniercr->verifcouresc == 'B')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'C' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                            elseif ($derniercr->verifcouresc == 'C')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'D' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                            elseif ($derniercr->verifcouresc == 'D')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'E' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }

                                            else
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'A' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                        }
                                        if($imprimepson)
                                        {
                                            redirect('Historiquesescal/editpdfesc/'.$this->session->company->ekey.'/'.$codcour.'/'.$exp.'/'.$dest.'/'.$idtypecl.'/'.$typcldest.'/'. $gid.'/'. $iduser.'/'. $sgid);
                                        }

                                     
                            
                                
                    }

                    
                    if($this->input->post('clientpasscompesc') === '' AND $rcl != $this->input->post('nomexpesc') AND $rcp != $this->input->post('prenomexpesc') AND $rcn != $this->input->post('cnibesc') AND $tycl != $idtypecl AND $rcd != $this->input->post('date_cnibesc') AND $rl != $this->input->post('lieuetabesc') AND $this->input->post('clientcompassdestesc') === '' AND $rcldest != $this->input->post('nomdestesc') AND $rcpdest != $this->input->post('prenomdestesc'))
                    {


                        $argex = array(
                            'nom_client' => $this->input->post('nomexpesc'),
                            'type_client' => $idtypecl,
                            'prenom_client' => $this->input->post('prenomexpesc'),
                            'contact_client' => $this->input->post('contact_expesc'),
                            'num_CNIB' => $this->input->post('cnibesc'),
                            'date_delivre' => $this->input->post('date_cnibesc'),
                            'lieu_delivre' => $this->input->post('lieuetabesc'),
                            'datedoc' => mdate("%Y/%m/%d", now('UTC')),
                        );
                        $clcour = $this->m_client->create($argex);

                        $argc = array(
                            'clientexpedit' => $clcour,
                            'dateexpedition' => $this->input->post('datedepartesc'),
                        );
                            
                            $exp = $this->m_expediteur->create($argc);

                        $argd = array(
                            'nom_client' => $this->input->post('nomdestesc'),
                            'type_client' => $this->input->post('typeclientsesc'),
                            'prenom_client' => $this->input->post('prenomdestesc'),
                            'contact_client' => $this->input->post('contact_destesc'),
                            'date_delivre' => $this->input->post('date_cnibdestesc'),
                            'datedoc' => mdate("%Y/%m/%d", now('UTC')),
                        );

                            
                            $cldest = $this->m_client->create($argd);

                            
                            $argd1 = array(
                                'client_recept' => $cldest,
                            );
                            
                            $dest = $this->m_recepteur->create($argd1);

                        if ($exp != NULL AND $dest != NULL) 

                        //insertion des données dans la table courriers
                        $coarray = array(
                            'expditid' => $exp,
                            'receptid' => $dest, 
                        );
                        $colis = $this->m_expedition_reception->create($coarray);
                        
                        // Get the auto generated CODE
                        $carray = array(
                            'idlignes' => $id_lignes_code,
                            'exprecepident' => $colis,
                            'valeurscoli'=> $this->input->post('valeur1esc'),
                            'naturecoli' => $natid1,
                            'nombrecolis' => $nbres,
                        
                        );
                        $codecol = $this->m_code_courrier->create($carray);

                        $today = mdate("%Y-%m-%d", now('UTC'));
                        
                       
                        $passecompter = $this->db->query("SELECT COUNT(courrierexpidesc) AS id FROM courriers_expesc xp WHERE xp.dateenvoiesc = '$today' AND xp.idoperateuresc = '$iduser'")->row();
                        $passecompt = $this->db->query("SELECT COUNT(courrierexpidesc) AS id FROM courriers_expesc xp WHERE xp.dateenvoiesc = '$today'")->row();


                        $derniercr = $this->db->query("SELECT xp.verifcouresc FROM courriers_expesc xp
                                JOIN ligne_heure lh ON xp.departcolisesc = lh.id_ligneheure
                                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                                WHERE e.ekey = '$cid'
                                AND dest.id_compaga ='$cd'
                                AND ex.code_gaexp = '$gid' 
                                ORDER BY dateemis_recuesc DESC LIMIT 1")->row();

                        $aregid = $this->db->query("SELECT d.idgaresdest, d.code_gadest FROM gare_dest d WHERE d.code_gadest = '$arreg' LIMIT 1")->row();

                        $quartar = $this->db->query("SELECT g.codegares FROM gares g WHERE g.idengare = '$aregid->idgaresdest'")->row();

                        $sousgar_id = $this->_r17_arrivee_sousgare($aregid, $quart3, $arreg);

                            $argare_ar = $quartar->codegares;
                        $codcour = $argdp3.$dpgdp1.mdate("%y%m%d", now('UTC')).($passecompter->id + 1).$argare_ar.$quart2.(($__lieu = role17_code_gaexp_for_roleattribut($iduser)) !== '' ? $__lieu : $gid).$usen.$iduser.$nat1;
                        $cdcour = $dpgdp1.mdate("%m%d", now('UTC')).($passecompt->id + 1).$argare_ar.$quart2.$nat1;

                                    $tr = 'pas_transit';

                                    $arraycours = array(
                                        'courrierexpidesc' => $codcour,
                                        'num_couresc' => $cdcour,
                                        'departcolisesc' => $this->input->post('heuredpcouresc'),
                                        'id_codecourrieresc' => $codecol,
                                        'idoperateuresc' => $iduser,
                                        'courrierdepartgareesc' => $reg1,
                                        'quartier_courrieresc' => $quart3,
                                        'garearrivecolisesc'=> (!empty($aregid->code_gadest) ? $aregid->code_gadest : $arreg),
                                        'sousgarearrividesc' => (($sousgar_id && !empty($sousgar_id->idsousgare)) ? $sousgar_id->idsousgare : $sgid),
                                        'dateenvoiesc' => mdate("%Y-%m-%d", now('UTC')),
                                        'prixcolisesc' => $this->input->post('fraisexesc'),
                                        'naturecourrieresc' => $this->input->post('naturecolesc'),
                                        'statuscourrieresc' => $tr,                     
                                        'dateenvoicour_atesc' => now('UTC'),
                                    
                                    );
                                    
                                    $this->m_courrier_expedieresc->create($arraycours);

                                    $cdcourdp = $this->input->post('heuredpcouresc');
                                        
                                        if ($derniercr == NULL)
                                        {
                                                        
                                            $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'A' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                        }

                                        else
                                        {
                                            if ($derniercr->verifcouresc == 'A')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'B' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                            elseif ($derniercr->verifcouresc == 'B')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'C' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                            elseif ($derniercr->verifcouresc == 'C')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'D' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                            elseif ($derniercr->verifcouresc == 'D')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'E' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }

                                            else
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'A' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                        }
                            
                                        if($imprimepson)
                                        {
                                            redirect('Historiquesescal/editpdfesc/'.$this->session->company->ekey.'/'.$codcour.'/'.$exp.'/'.$dest.'/'.$idtypecl.'/'.$typcldest.'/'. $gid.'/'. $iduser.'/'. $sgid); 
                                        }

                                
                                
                    }

                    if($this->input->post('clientpasscompesc') != '' AND $rcl === $this->input->post('nomexpesc') AND $rcp === $this->input->post('prenomexpesc') AND $rcn === $this->input->post('cnibesc') AND $tycl === $idtypecl AND $rcd === $this->input->post('date_cnibesc') AND $rl === $this->input->post('lieuetabesc') AND $this->input->post('clientcompassdestesc') === '' AND $rcldest != $this->input->post('nomdestesc') AND $rcpdest != $this->input->post('prenomdestesc')) 
                    {
                        
                        $argex = array(
                            'nom_client' => $this->input->post('nomexpesc'),
                            'type_client' => $idtypecl,
                            'prenom_client' => $this->input->post('prenomexpesc'),
                            'contact_client' => $this->input->post('contact_expesc'),
                            'num_CNIB' => $this->input->post('cnibesc'),
                            'date_delivre' => $this->input->post('date_cnibesc'),
                            'lieu_delivre' => $this->input->post('lieuetabesc'),
                            'datedoc' => mdate("%Y/%m/%d", now('UTC')),
                        );
                            $this->m_client->update($this->input->post('clientpasscompesc'), $argex);

                            $argc = array(
                                'clientexpedit' => $this->input->post('clientpasscompesc'),
                                'dateexpedition' => $this->input->post('datedepartesc'),
                            );
                            
                            $exp = $this->m_expediteur->create($argc);
                            
                            $argd = array(
                            'nom_client' => $this->input->post('nomdestesc'),
                            'type_client' => $this->input->post('typeclientsesc'),
                            'prenom_client' => $this->input->post('prenomdestesc'),
                            'contact_client' => $this->input->post('contact_destesc'),
                            'date_delivre' => $this->input->post('date_cnibdestesc'),
                            'datedoc' => mdate("%Y/%m/%d", now('UTC')),
                        );

                            
                            $cldest = $this->m_client->create($argd);

                            
                            $argd1 = array(
                                'client_recept' => $cldest,
                            );
                            
                            $dest = $this->m_recepteur->create($argd1);
                      
                            if ($exp != NULL AND $dest != NULL) 

                        //insertion des données dans la table courriers
                        $coarray = array(
                            'expditid' => $exp,
                            'receptid' => $dest, 
                        );
                        $colis = $this->m_expedition_reception->create($coarray);
                        
                        // Get the auto generated CODE
                        $carray = array(
                            'idlignes' => $id_lignes_code,
                            'exprecepident' => $colis,
                            'valeurscoli'=> $this->input->post('valeur1esc'),
                            'naturecoli' => $natid1,
                            'nombrecolis' => $nbres,
                        
                        );
                        $codecol = $this->m_code_courrier->create($carray);

                        $today = mdate("%Y-%m-%d", now('UTC'));
                        
                       
                        $passecompter = $this->db->query("SELECT COUNT(courrierexpidesc) AS id FROM courriers_expesc xp WHERE xp.dateenvoiesc = '$today' AND xp.idoperateuresc = '$iduser'")->row();
                        $passecompt = $this->db->query("SELECT COUNT(courrierexpid) AS id FROM courriers_expesc xp WHERE xp.dateenvoiesc = '$today'")->row();


                        $derniercr = $this->db->query("SELECT xp.verifcouresc FROM courriers_expesc xp
                                JOIN ligne_heure lh ON xp.departcolisesc = lh.id_ligneheure
                                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                                WHERE e.ekey = '$cid'
                                AND dest.id_compaga ='$cd'
                                AND ex.code_gaexp = '$gid'
                                ORDER BY dateemis_recuesc DESC LIMIT 1")->row();

                        $aregid = $this->db->query("SELECT d.idgaresdest, d.code_gadest FROM gare_dest d WHERE d.code_gadest = '$arreg' LIMIT 1")->row();

                        $quartar = $this->db->query("SELECT g.codegares FROM gares g WHERE g.idengare = '$aregid->idgaresdest'")->row();

                        $sousgar_id = $this->_r17_arrivee_sousgare($aregid, $quart3, $arreg);

                            $argare_ar = $quartar->codegares;
                        $codcour = $argdp3.$dpgdp1.mdate("%y%m%d", now('UTC')).($passecompter->id + 1).$argare_ar.$quart2.(($__lieu = role17_code_gaexp_for_roleattribut($iduser)) !== '' ? $__lieu : $gid).$usen.$iduser.$nat1;
                        $cdcour = $dpgdp1.mdate("%m%d", now('UTC')).($passecompt->id + 1).$argare_ar.$quart2.$nat1;

                                    $tr = 'pas_transit';

                                    $arraycours = array(
                                        'courrierexpidesc' => $codcour,
                                        'num_couresc' => $cdcour,
                                        'departcolisesc' => $this->input->post('heuredpcouresc'),
                                        'id_codecourrieresc' => $codecol,
                                        'idoperateuresc' => $iduser,
                                        'courrierdepartgareesc' => $reg1,
                                        'quartier_courrieresc' => $quart3,
                                        'garearrivecolisesc'=> (!empty($aregid->code_gadest) ? $aregid->code_gadest : $arreg),
                                        'sousgarearrividesc' => (($sousgar_id && !empty($sousgar_id->idsousgare)) ? $sousgar_id->idsousgare : $sgid),
                                        'dateenvoiesc' => mdate("%Y-%m-%d", now('UTC')),
                                        'prixcolisesc' => $this->input->post('fraisexesc'),
                                        'naturecourrieresc' => $this->input->post('naturecolesc'),
                                        'statuscourrieresc' => $tr,                     
                                        'dateenvoicour_atesc' => now('UTC'),
                                    
                                    );
                                    
                                    $this->m_courrier_expedieresc->create($arraycours);

                                    $cdcourdp = $this->input->post('heuredpcouresc');
                                        
                                    if ($derniercr == NULL)
                                        {
                                                        
                                            $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'A' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                        }

                                        else
                                        {
                                            if ($derniercr->verifcouresc == 'A')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'B' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                            elseif ($derniercr->verifcouresc == 'B')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'C' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                            elseif ($derniercr->verifcouresc == 'C')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'D' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                            elseif ($derniercr->verifcouresc == 'D')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'E' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }

                                            else
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'A' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                        }

                            
                                    if($imprimepson)
                                    {
                                        redirect('Historiquesescal/editpdfesc/'.$this->session->company->ekey.'/'.$codcour.'/'.$exp.'/'.$dest.'/'.$idtypecl.'/'.$typcldest.'/'. $gid.'/'. $iduser.'/'. $sgid); 
                                    }

                                   
                               
                                
                    }
                    
                    if($this->input->post('clientpasscompesc') === '' AND $rcl != $this->input->post('nomexpesc') AND $rcp != $this->input->post('prenomexpesc') AND $rcn != $this->input->post('cnibesc') AND $tycl != $idtypecl AND $rcd != $this->input->post('date_cnibesc') AND $rl != $this->input->post('lieuetabesc') AND $this->input->post('clientcompassdestesc') != '' AND $rcldest === $this->input->post('nomdestesc') AND $rcpdest === $this->input->post('prenomdestesc'))
                    {
                        $argex = array(
                            'nom_client' => $this->input->post('nomexpesc'),
                            'type_client' => $idtypecl,
                            'prenom_client' => $this->input->post('prenomexpesc'),
                            'contact_client' => $this->input->post('contact_expesc'),
                            'num_CNIB' => $this->input->post('cnibesc'),
                            'date_delivre' => $this->input->post('date_cnibesc'),
                            'lieu_delivre' => $this->input->post('lieuetabesc'),
                            'datedoc' => mdate("%Y/%m/%d", now('UTC')),
                        );
                        $clcour = $this->m_client->create($argex);

                        $argc = array(
                            'clientexpedit' => $clcour,
                            'dateexpedition' => $this->input->post('datedepartesc'),
                        );
                            
                            $exp = $this->m_expediteur->create($argc);

                            $argd = array(
                                'nom_client' => $this->input->post('nomdestesc'),
                                'type_client' => $this->input->post('typeclientsesc'),
                                'prenom_client' => $this->input->post('prenomdestesc'),
                                'contact_client' => $this->input->post('contact_destesc'),
                                'date_delivre' => $this->input->post('date_cnibdestesc'),
                                'datedoc' => mdate("%Y/%m/%d", now('UTC')),
                            );

                            $this->m_client->update($this->input->post('clientcompassdestesc'), $argd);

                            
                            $argd1 = array(
                                'client_recept' => $this->input->post('clientcompassdestesc'),
                            );
                            
                            $dest = $this->m_recepteur->create($argd1);
                            if ($exp != NULL AND $dest != NULL) 

                        //insertion des données dans la table courriers
                        $coarray = array(
                            'expditid' => $exp,
                            'receptid' => $dest, 
                        );
                        $colis = $this->m_expedition_reception->create($coarray);
                        
                        // Get the auto generated CODE
                        $carray = array(
                            'idlignes' => $id_lignes_code,
                            'exprecepident' => $colis,
                            'valeurscoli'=> $this->input->post('valeur1esc'),
                            'naturecoli' => $natid1,
                            'nombrecolis' => $nbres,
                        
                        );
                        $codecol = $this->m_code_courrier->create($carray);

                        $today = mdate("%Y-%m-%d", now('UTC'));
                        
                       
                        $passecompter = $this->db->query("SELECT COUNT(courrierexpidesc) AS id FROM courriers_expesc xp WHERE xp.dateenvoiesc = '$today' AND xp.idoperateuresc = '$iduser'")->row();
                        $passecompt = $this->db->query("SELECT COUNT(courrierexpidesc) AS id FROM courriers_expesc xp WHERE xp.dateenvoiesc = '$today'")->row();


                        $derniercr = $this->db->query("SELECT xp.verifcouresc FROM courriers_expesc xp
                                JOIN ligne_heure lh ON xp.departcolisesc = lh.id_ligneheure
                                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                                WHERE e.ekey = '$cid'
                                AND dest.id_compaga ='$cd'
                                AND ex.code_gaexp = '$gid'
                                ORDER BY dateemis_recuesc DESC LIMIT 1")->row();

                        $aregid = $this->db->query("SELECT d.idgaresdest, d.code_gadest FROM gare_dest d WHERE d.code_gadest = '$arreg' LIMIT 1")->row();

                        $quartar = $this->db->query("SELECT g.codegares FROM gares g WHERE g.idengare = '$aregid->idgaresdest'")->row();

                        $sousgar_id = $this->_r17_arrivee_sousgare($aregid, $quart3, $arreg);

                            $argare_ar = $quartar->codegares;
                        $codcour = $argdp3.$dpgdp1.mdate("%y%m%d", now('UTC')).($passecompter->id + 1).$argare_ar.$quart2.(($__lieu = role17_code_gaexp_for_roleattribut($iduser)) !== '' ? $__lieu : $gid).$usen.$iduser.$nat1;
                        $cdcour = $dpgdp1.mdate("%m%d", now('UTC')).($passecompt->id + 1).$argare_ar.$quart2.$nat1;
                                
                                    $tr = 'pas_transit';

                                    $arraycours = array(
                                        'courrierexpidesc' => $codcour,
                                        'num_couresc' => $cdcour,
                                        'departcolisesc' => $this->input->post('heuredpcouresc'),
                                        'id_codecourrieresc' => $codecol,
                                        'idoperateuresc' => $iduser,
                                        'courrierdepartgareesc' => $reg1,
                                        'quartier_courrieresc' => $quart3,
                                        'garearrivecolisesc'=> (!empty($aregid->code_gadest) ? $aregid->code_gadest : $arreg),
                                        'sousgarearrividesc' => (($sousgar_id && !empty($sousgar_id->idsousgare)) ? $sousgar_id->idsousgare : $sgid),
                                        'dateenvoiesc' => mdate("%Y-%m-%d", now('UTC')),
                                        'prixcolisesc' => $this->input->post('fraisexesc'),
                                        'naturecourrieresc' => $this->input->post('naturecolesc'),
                                        'statuscourrieresc' => $tr,                     
                                        'dateenvoicour_atesc' => now('UTC'),
                                    
                                    );
                                    
                                    $this->m_courrier_expedieresc->create($arraycours);

                                    $cdcourdp = $this->input->post('heuredpcouresc');
                                    if ($derniercr == NULL)
                                        {
                                                        
                                            $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'A' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                        }

                                        else
                                        {
                                            if ($derniercr->verifcouresc == 'A')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'B' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                            elseif ($derniercr->verifcouresc == 'B')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'C' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                            elseif ($derniercr->verifcouresc == 'C')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'D' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                            elseif ($derniercr->verifcouresc == 'D')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'E' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }

                                            else
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'A' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                        }
                            
                                        if($imprimepson)
                                        {
                                            redirect('Historiquesescal/editpdfesc/'.$this->session->company->ekey.'/'.$codcour.'/'.$exp.'/'.$dest.'/'.$idtypecl.'/'.$typcldest.'/'. $gid.'/'. $iduser.'/'. $sgid); 
                                        }

                                
                                
                    }



                    if($this->input->post('clientpasscompesc') != '' AND $this->input->post('persopassdestesc') != '') 
                    {
                        
                        $argex = array(
                            'nom_client' => $this->input->post('nomexpesc'),
                            'type_client' => $idtypecl,
                            'prenom_client' => $this->input->post('prenomexpesc'),
                            'contact_client' => $this->input->post('contact_expesc'),
                            'num_CNIB' => $this->input->post('cnibesc'),
                            'date_delivre' => $this->input->post('date_cnibesc'),
                            'lieu_delivre' => $this->input->post('lieuetabesc'),
                            'datedoc' => mdate("%Y/%m/%d", now('UTC')),
                        );
                            $this->m_client->update($this->input->post('clientpasscompesc'), $argex);

                            $argc = array(
                                'clientexpedit' => $this->input->post('clientpasscompesc'),
                                'dateexpedition' => $this->input->post('datedepartesc'),
                            );
                            
                            $exp = $this->m_expediteur->create($argc);
                            
                            
                            
                            $argd1 = array(
                                'persorecep' => $this->input->post('persopassdestesc'),
                            );
                            
                            $dest = $this->m_recepteur->create($argd1);
                      
                            if ($exp != NULL AND $dest != NULL) 

                        //insertion des données dans la table courriers
                        $coarray = array(
                            'expditid' => $exp,
                            'receptid' => $dest, 
                        );
                        $colis = $this->m_expedition_reception->create($coarray);
                        
                        // Get the auto generated CODE
                        $carray = array(
                            'idlignes' => $id_lignes_code,
                            'exprecepident' => $colis,
                            'valeurscoli'=> $this->input->post('valeur1esc'),
                            'naturecoli' => $natid1,
                            'nombrecolis' => $nbres,
                        
                        );
                        $codecol = $this->m_code_courrier->create($carray);

                        $today = mdate("%Y-%m-%d", now('UTC'));
                        
                       
                        $passecompter = $this->db->query("SELECT COUNT(courrierexpidesc) AS id FROM courriers_expesc xp WHERE xp.dateenvoiesc = '$today' AND xp.idoperateuresc = '$iduser'")->row();
                        $passecompt = $this->db->query("SELECT COUNT(courrierexpidesc) AS id FROM courriers_expesc xp WHERE xp.dateenvoiesc = '$today'")->row();


                        $derniercr = $this->db->query("SELECT xp.verifcouresc FROM courriers_expesc xp
                                JOIN ligne_heure lh ON xp.departcolisesc = lh.id_ligneheure
                                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                                WHERE e.ekey = '$cid'
                                AND dest.id_compaga ='$cd'
                                AND ex.code_gaexp = '$gid'
                                 ORDER BY dateemis_recuesc DESC LIMIT 1")->row();

                        $aregid = $this->db->query("SELECT d.idgaresdest, d.code_gadest FROM gare_dest d WHERE d.code_gadest = '$arreg' LIMIT 1")->row();

                        $quartar = $this->db->query("SELECT g.codegares FROM gares g WHERE g.idengare = '$aregid->idgaresdest'")->row();

                        $sousgar_id = $this->_r17_arrivee_sousgare($aregid, $quart3, $arreg);

                            $argare_ar = $quartar->codegares;
                        $codcour = $argdp3.$dpgdp1.mdate("%y%m%d", now('UTC')).($passecompter->id + 1).$argare_ar.$quart2.(($__lieu = role17_code_gaexp_for_roleattribut($iduser)) !== '' ? $__lieu : $gid).$usen.$iduser.$nat1;
                        $cdcour = $dpgdp1.mdate("%m%d", now('UTC')).($passecompt->id + 1).$argare_ar.$quart2.$nat1;

                                
                               
                                    $tr = 'pas_transit';

                                    $arraycours = array(
                                        'courrierexpidesc' => $codcour,
                                        'num_couresc' => $cdcour,
                                        'departcolisesc' => $this->input->post('heuredpcouresc'),
                                        'id_codecourrieresc' => $codecol,
                                        'idoperateuresc' => $iduser,
                                        'courrierdepartgareesc' => $reg1,
                                        'quartier_courrieresc' => $quart3,
                                        'garearrivecolisesc'=> (!empty($aregid->code_gadest) ? $aregid->code_gadest : $arreg),
                                        'sousgarearrividesc' => (($sousgar_id && !empty($sousgar_id->idsousgare)) ? $sousgar_id->idsousgare : $sgid),
                                        'dateenvoiesc' => mdate("%Y-%m-%d", now('UTC')),
                                        'prixcolisesc' => $this->input->post('fraisexesc'),
                                        'naturecourrieresc' => $this->input->post('naturecolesc'),
                                        'statuscourrieresc' => $tr,                     
                                        'dateenvoicour_atesc' => now('UTC'),
                                    
                                    );
                                    
                                    $this->m_courrier_expedieresc->create($arraycours);

                                    $cdcourdp = $this->input->post('heuredpcouresc');
                                        if ($derniercr == NULL)
                                        {
                                                        
                                            $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'A' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                        }

                                        else
                                        {
                                            if ($derniercr->verifcouresc == 'A')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'B' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                            elseif ($derniercr->verifcouresc == 'B')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'C' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                            elseif ($derniercr->verifcouresc == 'C')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'D' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                            elseif ($derniercr->verifcouresc == 'D')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'E' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }

                                            else
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'A' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                        }

                            
                                    if($imprimepson)
                                    {
                                        redirect('Historiquesescal/editpdfesc/'.$this->session->company->ekey.'/'.$codcour.'/'.$exp.'/'.$dest.'/'.$idtypecl.'/'.$typcldest.'/'. $gid.'/'. $iduser.'/'. $sgid); 
                                    }

                                
                    }

                    if($this->input->post('clientpasscompesc') === '' AND $rcl != $this->input->post('nomexpesc') AND $rcp != $this->input->post('prenomexpesc') AND $rcn != $this->input->post('cnibesc') AND $tycl != $idtypecl AND $rcd != $this->input->post('date_cnibesc') AND $rl != $this->input->post('lieuetabesc') AND $this->input->post('persopassdestesc') != '')
                    {
                        $argex = array(
                            'nom_client' => $this->input->post('nomexpesc'),
                            'type_client' => $idtypecl,
                            'prenom_client' => $this->input->post('prenomexpesc'),
                            'contact_client' => $this->input->post('contact_expesc'),
                            'num_CNIB' => $this->input->post('cnibesc'),
                            'date_delivre' => $this->input->post('date_cnibesc'),
                            'lieu_delivre' => $this->input->post('lieuetabesc'),
                            'datedoc' => mdate("%Y/%m/%d", now('UTC')),
                        );
                        $clcour = $this->m_client->create($argex);

                        $argc = array(
                            'clientexpedit' => $clcour,
                            'dateexpedition' => $this->input->post('datedepartesc'),
                        );
                            
                            $exp = $this->m_expediteur->create($argc);

                            $argd1 = array(
                                'persorecep' => $this->input->post('persopassdestesc'),
                            );
                            
                            $dest = $this->m_recepteur->create($argd1);                         
                            if ($exp != NULL AND $dest != NULL) 

                        //insertion des données dans la table courriers
                        $coarray = array(
                            'expditid' => $exp,
                            'receptid' => $dest, 
                        );
                        $colis = $this->m_expedition_reception->create($coarray);
                        
                        // Get the auto generated CODE
                        $carray = array(
                            'idlignes' => $id_lignes_code,
                            'exprecepident' => $colis,
                            'valeurscoli'=> $this->input->post('valeur1esc'),
                            'naturecoli' => $natid1,
                            'nombrecolis' => $nbres,
                        
                        );
                        $codecol = $this->m_code_courrier->create($carray);

                        $today = mdate("%Y-%m-%d", now('UTC'));
                        
                       
                        $passecompter = $this->db->query("SELECT COUNT(courrierexpidesc) AS id FROM courriers_expesc xp WHERE xp.dateenvoiesc = '$today' AND xp.idoperateuresc = '$iduser'")->row();
                        $passecompt = $this->db->query("SELECT COUNT(courrierexpidesc) AS id FROM courriers_expesc xp WHERE xp.dateenvoiesc = '$today'")->row();

                        

                        $derniercr = $this->db->query("SELECT xp.verifcouresc FROM courriers_expesc xp
                                JOIN ligne_heure lh ON xp.departcolisesc = lh.id_ligneheure
                                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                                WHERE e.ekey = '$cid'
                                AND dest.id_compaga ='$cd'
                                AND ex.code_gaexp = '$gid'
                                 ORDER BY dateemis_recuesc DESC LIMIT 1")->row();

                        $aregid = $this->db->query("SELECT d.idgaresdest, d.code_gadest FROM gare_dest d WHERE d.code_gadest = '$arreg' LIMIT 1")->row();

                        $quartar = $this->db->query("SELECT g.codegares FROM gares g WHERE g.idengare = '$aregid->idgaresdest'")->row();

                        $sousgar_id = $this->_r17_arrivee_sousgare($aregid, $quart3, $arreg);

                            $argare_ar = $quartar->codegares;

                        $codcour = $argdp3.$dpgdp1.mdate("%y%m%d", now('UTC')).($passecompter->id + 1).$argare_ar.$quart2.(($__lieu = role17_code_gaexp_for_roleattribut($iduser)) !== '' ? $__lieu : $gid).$usen.$iduser.$nat1;

                        $cdcour = $dpgdp1.mdate("%m%d", now('UTC')).($passecompt->id + 1).$argare_ar.$quart2.$nat1;

                                    $tr = 'pas_transit';

                                    $arraycours = array(
                                        'courrierexpidesc' => $codcour,
                                        'num_couresc' => $cdcour,
                                        'departcolisesc' => $this->input->post('heuredpcouresc'),
                                        'id_codecourrieresc' => $codecol,
                                        'idoperateuresc' => $iduser,
                                        'courrierdepartgareesc' => $reg1,
                                        'quartier_courrieresc' => $quart3,
                                        'garearrivecolisesc'=> (!empty($aregid->code_gadest) ? $aregid->code_gadest : $arreg),
                                        'sousgarearrividesc' => (($sousgar_id && !empty($sousgar_id->idsousgare)) ? $sousgar_id->idsousgare : $sgid),
                                        'dateenvoiesc' => mdate("%Y-%m-%d", now('UTC')),
                                        'prixcolisesc' => $this->input->post('fraisexesc'),
                                        'naturecourrieresc' => $this->input->post('naturecolesc'),
                                        'statuscourrieresc' => $tr,                     
                                        'dateenvoicour_atesc' => now('UTC'),
                                    
                                    );
                                    
                                    $this->m_courrier_expedieresc->create($arraycours);

                                    $cdcourdp = $this->input->post('heuredpcouresc');
                                        if ($derniercr == NULL)
                                        {
                                                        
                                            $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'A' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                        }

                                        else
                                        {
                                            if ($derniercr->verifcouresc == 'A')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'B' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                            elseif ($derniercr->verifcouresc == 'B')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'C' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                            elseif ($derniercr->verifcouresc == 'C')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'D' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                            elseif ($derniercr->verifcouresc == 'D')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'E' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }

                                            else
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'A' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                        }

                            
                                    if($imprimepson)
                                    {
                                        redirect('Historiquesescal/editpdfesc/'.$this->session->company->ekey.'/'.$codcour.'/'.$exp.'/'.$dest.'/'.$idtypecl.'/'.$typcldest.'/'. $gid.'/'. $iduser.'/'. $sgid); 
                                    }

                                
                                
                    }

                    if($this->input->post('clientpasscompesc') != '' AND $this->input->post('clientcompassdestesc') != '')
                    {
                        $argex = array(
                            'nom_client' => $this->input->post('nomexpesc'),
                            'type_client' => $idtypecl,
                            'prenom_client' => $this->input->post('prenomexpesc'),
                            'contact_client' => $this->input->post('contact_expesc'),
                            'num_CNIB' => $this->input->post('cnibesc'),
                            'date_delivre' => $this->input->post('date_cnibesc'),
                            'lieu_delivre' => $this->input->post('lieuetabesc'),
                            'datedoc' => mdate("%Y/%m/%d", now('UTC')),
                        );
                            $this->m_client->update($this->input->post('clientpasscompesc'), $argex);

                            $argc = array(
                                'clientexpedit' => $this->input->post('clientpasscompesc'),
                                'dateexpedition' => $this->input->post('datedepartesc'),
                            );
                            
                            $exp = $this->m_expediteur->create($argc);
                      
                            $argd = array(
                                'nom_client' => $this->input->post('nomdestesc'),
                                'type_client' => $this->input->post('typeclientsesc'),
                                'prenom_client' => $this->input->post('prenomdestesc'),
                                'contact_client' => $this->input->post('contact_destesc'),
                                'date_delivre' => $this->input->post('date_cnibdestesc'),
                                'datedoc' => mdate("%Y/%m/%d", now('UTC')),
                            );

                            $this->m_client->update($this->input->post('clientcompassdestesc'), $argd);

                            
                            $argd1 = array(
                                'client_recept' => $this->input->post('clientcompassdestesc'),
                            );
                            
                            $dest = $this->m_recepteur->create($argd1);

                            if ($exp != NULL AND $dest != NULL) 

                        //insertion des données dans la table courriers
                        $coarray = array(
                            'expditid' => $exp,
                            'receptid' => $dest, 
                        );
                        $colis = $this->m_expedition_reception->create($coarray);
                        
                        // Get the auto generated CODE
                        $carray = array(
                            'idlignes' => $id_lignes_code,
                            'exprecepident' => $colis,
                            'valeurscoli'=> $this->input->post('valeur1esc'),
                            'naturecoli' => $natid1,
                            'nombrecolis' => $nbres,
                        
                        );
                        $codecol = $this->m_code_courrier->create($carray);

                        $today = mdate("%Y-%m-%d", now('UTC'));
                        
                       
                        $passecompter = $this->db->query("SELECT COUNT(courrierexpidesc) AS id FROM courriers_expesc xp WHERE xp.dateenvoiesc = '$today' AND xp.idoperateuresc = '$iduser'")->row();
                        $passecompt = $this->db->query("SELECT COUNT(courrierexpidesc) AS id FROM courriers_expesc xp WHERE xp.dateenvoiesc = '$today'")->row();


                        $derniercr = $this->db->query("SELECT xp.verifcouresc FROM courriers_expesc xp
                                JOIN ligne_heure lh ON xp.departcolisesc = lh.id_ligneheure
                                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                                WHERE e.ekey = '$cid'
                                AND dest.id_compaga ='$cd'
                                AND ex.code_gaexp = '$gid'
                                 ORDER BY dateemis_recuesc DESC LIMIT 1")->row();

                        $aregid = $this->db->query("SELECT d.idgaresdest, d.code_gadest FROM gare_dest d WHERE d.code_gadest = '$arreg' LIMIT 1")->row();

                        $quartar = $this->db->query("SELECT g.codegares FROM gares g WHERE g.idengare = '$aregid->idgaresdest'")->row();

                        $sousgar_id = $this->_r17_arrivee_sousgare($aregid, $quart3, $arreg);

                            $argare_ar = $quartar->codegares;
                        $codcour = $argdp3.$dpgdp1.mdate("%y%m%d", now('UTC')).($passecompter->id + 1).$argare_ar.$quart2.(($__lieu = role17_code_gaexp_for_roleattribut($iduser)) !== '' ? $__lieu : $gid).$usen.$iduser.$nat1;
                        $cdcour = $dpgdp1.mdate("%m%d", now('UTC')).($passecompt->id + 1).$argare_ar.$quart2.$nat1;

                                    $tr = 'pas_transit';

                                    $arraycours = array(
                                        'courrierexpidesc' => $codcour,
                                        'num_couresc' => $cdcour,
                                        'departcolisesc' => $this->input->post('heuredpcouresc'),
                                        'id_codecourrieresc' => $codecol,
                                        'idoperateuresc' => $iduser,
                                        'courrierdepartgareesc' => $reg1,
                                        'quartier_courrieresc' => $quart3,
                                        'garearrivecolisesc'=> (!empty($aregid->code_gadest) ? $aregid->code_gadest : $arreg),
                                        'sousgarearrividesc' => (($sousgar_id && !empty($sousgar_id->idsousgare)) ? $sousgar_id->idsousgare : $sgid),
                                        'dateenvoiesc' => mdate("%Y-%m-%d", now('UTC')),
                                        'prixcolisesc' => $this->input->post('fraisexesc'),
                                        'naturecourrieresc' => $this->input->post('naturecolesc'),
                                        'statuscourrieresc' => $tr,                     
                                        'dateenvoicour_atesc' => now('UTC'),
                                    
                                    );
                                    
                                    $this->m_courrier_expedieresc->create($arraycours);

                                    $cdcourdp = $this->input->post('heuredpcouresc');
                                        if ($derniercr == NULL)
                                        {
                                                        
                                            $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'A' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                        }

                                        else
                                        {
                                            if ($derniercr->verifcouresc == 'A')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'B' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                            elseif ($derniercr->verifcouresc == 'B')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'C' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                            elseif ($derniercr->verifcouresc == 'C')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'D' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                            elseif ($derniercr->verifcouresc == 'D')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'E' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }

                                            else
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'A' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                        }

                            
                                    if($imprimepson)
                                    {
                                        redirect('Historiquesescal/editpdfesc/'.$this->session->company->ekey.'/'.$codcour.'/'.$exp.'/'.$dest.'/'.$idtypecl.'/'.$typcldest.'/'. $gid.'/'. $iduser.'/'. $sgid); 
                                    }

                                
                    }
                    if($this->input->post('clientpasscompesc') === '' AND $this->input->post('persopassdestesc') != '')
                    {
                        $argex = array(
                            'nom_client' => $this->input->post('nomexpesc'),
                            'type_client' => $idtypecl,
                            'prenom_client' => $this->input->post('prenomexpesc'),
                            'contact_client' => $this->input->post('contact_expesc'),
                            'num_CNIB' => $this->input->post('cnibesc'),
                            'date_delivre' => $this->input->post('date_cnibesc'),
                            'lieu_delivre' => $this->input->post('lieuetabesc'),
                            'datedoc' => mdate("%Y/%m/%d", now('UTC')),
                        );
                        $clcour = $this->m_client->create($argex);

                        $argc = array(
                            'clientexpedit' => $clcour,
                            'dateexpedition' => $this->input->post('datedepartesc'),
                        );
                            
                            $exp = $this->m_expediteur->create($argc);

                            $argd1 = array(
                                'persorecep' => $this->input->post('persopassdestesc'),
                            );
                            
                            $dest = $this->m_recepteur->create($argd1);                         
                            if ($exp != NULL AND $dest != NULL) 

                        //insertion des données dans la table courriers
                        $coarray = array(
                            'expditid' => $exp,
                            'receptid' => $dest, 
                        );
                        $colis = $this->m_expedition_reception->create($coarray);
                        
                        // Get the auto generated CODE
                        $carray = array(
                            'idlignes' => $id_lignes_code,
                            'exprecepident' => $colis,
                            'valeurscoli'=> $this->input->post('valeur1esc'),
                            'naturecoli' => $natid1,
                            'nombrecolis' => $nbres,
                        
                        );
                        $codecol = $this->m_code_courrier->create($carray);

                        $today = mdate("%Y-%m-%d", now('UTC'));
                        
                       
                        $passecompter = $this->db->query("SELECT COUNT(courrierexpidesc) AS id FROM courriers_expesc xp WHERE xp.dateenvoiesc = '$today' AND xp.idoperateuresc = '$iduser'")->row();
                        $passecompt = $this->db->query("SELECT COUNT(courrierexpidesc) AS id FROM courriers_expesc xp WHERE xp.dateenvoiesc = '$today'")->row();


                        $derniercr = $this->db->query("SELECT xp.verifcouresc FROM courriers_expesc xp
                                JOIN ligne_heure lh ON xp.departcolisesc = lh.id_ligneheure
                                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                                WHERE e.ekey = '$cid'
                                AND dest.id_compaga ='$cd'
                                AND ex.code_gaexp = '$gid'
                                 ORDER BY dateemis_recuesc DESC LIMIT 1")->row();

                        $aregid = $this->db->query("SELECT d.idgaresdest, d.code_gadest FROM gare_dest d WHERE d.code_gadest = '$arreg' LIMIT 1")->row();

                        $quartar = $this->db->query("SELECT g.codegares FROM gares g WHERE g.idengare = '$aregid->idgaresdest'")->row();

                        $sousgar_id = $this->_r17_arrivee_sousgare($aregid, $quart3, $arreg);

                            $argare_ar = $quartar->codegares;
                        $codcour = $argdp3.$dpgdp1.mdate("%y%m%d", now('UTC')).($passecompter->id + 1).$argare_ar.$quart2.(($__lieu = role17_code_gaexp_for_roleattribut($iduser)) !== '' ? $__lieu : $gid).$usen.$iduser.$nat1;
                        $cdcour = $dpgdp1.mdate("%m%d", now('UTC')).($passecompt->id + 1).$argare_ar.$quart2.$nat1;

                            
                                    $tr = 'pas_transit';

                                    $arraycours = array(
                                        'courrierexpidesc' => $codcour,
                                        'num_couresc' => $cdcour,
                                        'departcolisesc' => $this->input->post('heuredpcouresc'),
                                        'id_codecourrieresc' => $codecol,
                                        'idoperateuresc' => $iduser,
                                        'courrierdepartgareesc' => $reg1,
                                        'quartier_courrieresc' => $quart3,
                                        'garearrivecolisesc'=> (!empty($aregid->code_gadest) ? $aregid->code_gadest : $arreg),
                                        'sousgarearrividesc' => (($sousgar_id && !empty($sousgar_id->idsousgare)) ? $sousgar_id->idsousgare : $sgid),
                                        'dateenvoiesc' => mdate("%Y-%m-%d", now('UTC')),
                                        'prixcolisesc' => $this->input->post('fraisexesc'),
                                        'naturecourrieresc' => $this->input->post('naturecolesc'),
                                        'statuscourrieresc' => $tr,                     
                                        'dateenvoicour_atesc' => now('UTC'),
                                    );
                                    
                                    $this->m_courrier_expedieresc->create($arraycours);

                                    $cdcourdp = $this->input->post('heuredpcouresc');
                                        if ($derniercr == NULL)
                                        {
                                                        
                                            $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'A' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                        }

                                        else
                                        {
                                            if ($derniercr->verifcouresc == 'A')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'B' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                            elseif ($derniercr->verifcouresc == 'B')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'C' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                            elseif ($derniercr->verifcouresc == 'C')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'D' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                            elseif ($derniercr->verifcouresc == 'D')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'E' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }

                                            else
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'A' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                        }
                                        if($imprimepson)
                                        {
                                            redirect('Historiquesescal/editpdfesc/'.$this->session->company->ekey.'/'.$codcour.'/'.$exp.'/'.$dest.'/'.$idtypecl.'/'.$typcldest.'/'. $gid.'/'. $iduser.'/'. $sgid); 
                                        }

                            
                    }
                    
                    if($this->input->post('clientpasscompesc') != '' AND $this->input->post('clientcompassdestesc') === '') 
                    {
                        
                        $argex = array(
                            'nom_client' => $this->input->post('nomexpesc'),
                            'type_client' => $idtypecl,
                            'prenom_client' => $this->input->post('prenomexpesc'),
                            'contact_client' => $this->input->post('contact_expesc'),
                            'num_CNIB' => $this->input->post('cnibesc'),
                            'date_delivre' => $this->input->post('date_cnibesc'),
                            'lieu_delivre' => $this->input->post('lieuetabesc'),
                            'datedoc' => mdate("%Y/%m/%d", now('UTC')),
                        );
                            $this->m_client->update($this->input->post('clientpasscompesc'), $argex);

                            $argc = array(
                                'clientexpedit' => $this->input->post('clientpasscompesc'),
                                'dateexpedition' => $this->input->post('datedepartesc'),
                            );
                            
                            $exp = $this->m_expediteur->create($argc);
                            
                            $argd = array(
                            'nom_client' => $this->input->post('nomdestesc'),
                            'type_client' => $this->input->post('typeclientsesc'),
                            'prenom_client' => $this->input->post('prenomdestesc'),
                            'contact_client' => $this->input->post('contact_destesc'),
                            'date_delivre' => $this->input->post('date_cnibdestesc'),
                            'datedoc' => mdate("%Y/%m/%d", now('UTC')),
                        );

                            
                            $cldest = $this->m_client->create($argd);

                            
                            $argd1 = array(
                                'client_recept' => $cldest,
                            );
                            
                            $dest = $this->m_recepteur->create($argd1);
                      
                            if ($exp != NULL AND $dest != NULL) 

                        //insertion des données dans la table courriers
                        $coarray = array(
                            'expditid' => $exp,
                            'receptid' => $dest, 
                        );
                        $colis = $this->m_expedition_reception->create($coarray);
                        
                        // Get the auto generated CODE
                        $carray = array(
                            'idlignes' => $id_lignes_code,
                            'exprecepident' => $colis,
                            'valeurscoli'=> $this->input->post('valeur1esc'),
                            'naturecoli' => $natid1,
                            'nombrecolis' => $nbres,
                        
                        );
                        $codecol = $this->m_code_courrier->create($carray);

                        $today = mdate("%Y-%m-%d", now('UTC'));
                        
                       
                        $passecompter = $this->db->query("SELECT COUNT(courrierexpidesc) AS id FROM courriers_expesc xp WHERE xp.dateenvoiesc = '$today' AND xp.idoperateuresc = '$iduser'")->row();
                        $passecompt = $this->db->query("SELECT COUNT(courrierexpidesc) AS id FROM courriers_expesc xp WHERE xp.dateenvoiesc = '$today'")->row();

                        

                        $derniercr = $this->db->query("SELECT xp.verifcouresc FROM courriers_expesc xp
                                JOIN ligne_heure lh ON xp.departcolisesc = lh.id_ligneheure
                                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                                WHERE e.ekey = '$cid'
                                AND dest.id_compaga ='$cd'
                                AND ex.code_gaexp = '$gid'
                                 ORDER BY dateemis_recuesc DESC LIMIT 1")->row();

                        $aregid = $this->db->query("SELECT d.idgaresdest, d.code_gadest FROM gare_dest d WHERE d.code_gadest = '$arreg' LIMIT 1")->row();

                        $quartar = $this->db->query("SELECT g.codegares FROM gares g WHERE g.idengare = '$aregid->idgaresdest'")->row();

                        $sousgar_id = $this->_r17_arrivee_sousgare($aregid, $quart3, $arreg);

                            $argare_ar = $quartar->codegares;
                        $codcour = $argdp3.$dpgdp1.mdate("%y%m%d", now('UTC')).($passecompter->id + 1).$argare_ar.$quart2.(($__lieu = role17_code_gaexp_for_roleattribut($iduser)) !== '' ? $__lieu : $gid).$usen.$iduser.$nat1;
                        $cdcour = $dpgdp1.mdate("%m%d", now('UTC')).($passecompt->id + 1).$argare_ar.$quart2.$nat1;

                                    $tr = 'pas_transit';

                                    $arraycours = array(
                                        'courrierexpidesc' => $codcour,
                                        'num_couresc' => $cdcour,
                                        'departcolisesc' => $this->input->post('heuredpcouresc'),
                                        'id_codecourrieresc' => $codecol,
                                        'idoperateuresc' => $iduser,
                                        'courrierdepartgareesc' => $reg1,
                                        'quartier_courrieresc' => $quart3,
                                        'garearrivecolisesc'=> (!empty($aregid->code_gadest) ? $aregid->code_gadest : $arreg),
                                        'sousgarearrividesc' => (($sousgar_id && !empty($sousgar_id->idsousgare)) ? $sousgar_id->idsousgare : $sgid),
                                        'dateenvoiesc' => mdate("%Y-%m-%d", now('UTC')),
                                        'prixcolisesc' => $this->input->post('fraisexesc'),
                                        'naturecourrieresc' => $this->input->post('naturecolesc'),
                                        'statuscourrieresc' => $tr,                     
                                        'dateenvoicour_atesc' => now('UTC'),
                                    );
                                    
                                    $this->m_courrier_expedieresc->create($arraycours);

                                    $cdcourdp = $this->input->post('heuredpcouresc');
                                        if ($derniercr == NULL)
                                        {
                                                        
                                            $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'A' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                        }

                                        else
                                        {
                                            if ($derniercr->verifcouresc == 'A')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'B' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                            elseif ($derniercr->verifcouresc == 'B')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'C' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                            elseif ($derniercr->verifcouresc == 'C')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'D' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                            elseif ($derniercr->verifcouresc == 'D')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'E' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }

                                            else
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'A' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                        }

                                        if($imprimepson)
                                        {
                                            redirect('Historiquesescal/editpdfesc/'.$this->session->company->ekey.'/'.$codcour.'/'.$exp.'/'.$dest.'/'.$idtypecl.'/'.$typcldest.'/'. $gid.'/'. $iduser.'/'. $sgid); 
                                        }

                                
                    }


                    if($this->input->post('clientpasscompesc') === '' AND $this->input->post('clientcompassdestesc') === '')
                    {
                        $argex = array(
                            'nom_client' => $this->input->post('nomexpesc'),
                            'type_client' => $idtypecl,
                            'prenom_client' => $this->input->post('prenomexpesc'),
                            'contact_client' => $this->input->post('contact_expesc'),
                            'num_CNIB' => $this->input->post('cnibesc'),
                            'date_delivre' => $this->input->post('date_cnibesc'),
                            'lieu_delivre' => $this->input->post('lieuetabesc'),
                            'datedoc' => mdate("%Y/%m/%d", now('UTC')),
                        );
                        $clcour = $this->m_client->create($argex);

                        $argc = array(
                            'clientexpedit' => $clcour,
                            'dateexpedition' => $this->input->post('datedepartesc'),
                        );
                            
                            $exp = $this->m_expediteur->create($argc);

                        $argd = array(
                            'nom_client' => $this->input->post('nomdestesc'),
                            'type_client' => $this->input->post('typeclientsesc'),
                            'prenom_client' => $this->input->post('prenomdestesc'),
                            'contact_client' => $this->input->post('contact_destesc'),
                            'date_delivre' => mdate("%Y/%m/%d", now('UTC')),
                            'datedoc' => mdate("%Y/%m/%d", now('UTC')),
                        );

                            
                            $cldest = $this->m_client->create($argd);

                            
                            $argd1 = array(
                                'client_recept' => $cldest,
                            );
                            
                            $dest = $this->m_recepteur->create($argd1);

                        if ($exp != NULL AND $dest != NULL) 

                        //insertion des données dans la table courriers
                        $coarray = array(
                            'expditid' => $exp,
                            'receptid' => $dest, 
                        );
                        $colis = $this->m_expedition_reception->create($coarray);
                        
                        // Get the auto generated CODE
                        $carray = array(
                            'idlignes' => $id_lignes_code,
                            'exprecepident' => $colis,
                            'valeurscoli'=> $this->input->post('valeur1'),
                            'naturecoli' => $natid1,
                            'nombrecolis' => $nbres,
                        
                        );
                        $codecol = $this->m_code_courrier->create($carray);

                        $today = mdate("%Y-%m-%d", now('UTC'));
                        
                       
                        $passecompter = $this->db->query("SELECT COUNT(courrierexpidesc) AS id FROM courriers_expesc xp WHERE xp.dateenvoiesc = '$today' AND xp.idoperateuresc = '$iduser'")->row();
                        $passecompt = $this->db->query("SELECT COUNT(courrierexpidesc) AS id FROM courriers_expesc xp WHERE xp.dateenvoiesc = '$today'")->row();

                        

                        $derniercr = $this->db->query("SELECT xp.verifcouresc FROM courriers_expesc xp
                                JOIN ligne_heure lh ON xp.departcolisesc = lh.id_ligneheure
                                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                                WHERE e.ekey = '$cid'
                                AND dest.id_compaga ='$cd'
                                AND ex.code_gaexp = '$gid'
                                 ORDER BY dateemis_recuesc DESC LIMIT 1")->row();

                        $aregid = $this->db->query("SELECT d.idgaresdest, d.code_gadest FROM gare_dest d WHERE d.code_gadest = '$arreg' LIMIT 1")->row();

                        $quartar = $this->db->query("SELECT g.codegares FROM gares g WHERE g.idengare = '$aregid->idgaresdest'")->row();

                        $sousgar_id = $this->_r17_arrivee_sousgare($aregid, $quart3, $arreg);

                            $argare_ar = $quartar->codegares;
                        $codcour = $argdp3.$dpgdp1.mdate("%y%m%d", now('UTC')).($passecompter->id + 1).$argare_ar.$quart2.(($__lieu = role17_code_gaexp_for_roleattribut($iduser)) !== '' ? $__lieu : $gid).$usen.$iduser.$nat1;
                        $cdcour = $dpgdp1.mdate("%m%d", now('UTC')).($passecompt->id + 1).$argare_ar.$quart2.$nat1;

                               $tr = 'pas_transit';

                                    $arraycours = array(
                                        'courrierexpidesc' => $codcour,
                                        'num_couresc' => $cdcour,
                                        'departcolisesc' => $this->input->post('heuredpcouresc'),
                                        'id_codecourrieresc' => $codecol,
                                        'idoperateuresc' => $iduser,
                                        'courrierdepartgareesc' => $reg1,
                                        'quartier_courrieresc' => $quart3,
                                        'garearrivecolisesc'=> (!empty($aregid->code_gadest) ? $aregid->code_gadest : $arreg),
                                        'sousgarearrividesc' => (($sousgar_id && !empty($sousgar_id->idsousgare)) ? $sousgar_id->idsousgare : $sgid),
                                        'dateenvoiesc' => mdate("%Y-%m-%d", now('UTC')),
                                        'prixcolisesc' => $this->input->post('fraisexesc'),
                                        'naturecourrieresc' => $this->input->post('naturecolesc'),
                                        'statuscourrieresc' => $tr,                     
                                        'dateenvoicour_atesc' => now('UTC'),
                                    
                                    );
                                    
                                    $this->m_courrier_expedieresc->create($arraycours);

                                    $cdcourdp = $this->input->post('heuredpcouresc');
                                        if ($derniercr == NULL)
                                        {
                                                        
                                            $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'A' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                        }

                                        else
                                        {
                                            if ($derniercr->verifcouresc == 'A')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'B' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                            elseif ($derniercr->verifcouresc == 'B')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'C' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                            elseif ($derniercr->verifcouresc == 'C')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'D' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                            elseif ($derniercr->verifcouresc == 'D')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'E' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }

                                            else
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'A' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                        }
                                        if($imprimepson)
                                        {
                                            redirect('Historiquesescal/editpdfesc/'.$this->session->company->ekey.'/'.$codcour.'/'.$exp.'/'.$dest.'/'.$idtypecl.'/'.$typcldest.'/'. $gid.'/'. $iduser.'/'. $sgid); 
                                        }

                                
                    }
                
                    if($this->input->post('clientpasscompesc') === '' AND $this->input->post('clientcompassdestesc') != '')
                    {
                        $argex = array(
                            'nom_client' => $this->input->post('nomexpesc'),
                            'type_client' => $idtypecl,
                            'prenom_client' => $this->input->post('prenomexpesc'),
                            'contact_client' => $this->input->post('contact_expesc'),
                            'num_CNIB' => $this->input->post('cnibesc'),
                            'date_delivre' => $this->input->post('date_cnibesc'),
                            'lieu_delivre' => $this->input->post('lieuetabesc'),
                            'datedoc' => mdate("%Y/%m/%d", now('UTC')),
                        );
                        $clcour = $this->m_client->create($argex);

                        $argc = array(
                            'clientexpedit' => $clcour,
                            'dateexpedition' => $this->input->post('datedepartesc'),
                        );
                            
                            $exp = $this->m_expediteur->create($argc);

                            $argd = array(
                                'nom_client' => $this->input->post('nomdestesc'),
                                'type_client' => $this->input->post('typeclientsesc'),
                                'prenom_client' => $this->input->post('prenomdestesc'),
                                'contact_client' => $this->input->post('contact_destesc'),
                                'date_delivre' => $this->input->post('date_cnibdestesc'),
                                'datedoc' => mdate("%Y/%m/%d", now('UTC')),
                            );

                            $this->m_client->update($this->input->post('clientcompassdestesc'), $argd);

                            
                            $argd1 = array(
                                'client_recept' => $this->input->post('clientcompassdestesc'),
                            );
                            
                            $dest = $this->m_recepteur->create($argd1);
                            if ($exp != NULL AND $dest != NULL) 

                        //insertion des données dans la table courriers
                        $coarray = array(
                            'expditid' => $exp,
                            'receptid' => $dest, 
                        );
                        $colis = $this->m_expedition_reception->create($coarray);
                        
                        // Get the auto generated CODE
                        $carray = array(
                            'idlignes' => $id_lignes_code,
                            'exprecepident' => $colis,
                            'valeurscoli'=> $this->input->post('valeur1'),
                            'naturecoli' => $natid1,
                            'nombrecolis' => $nbres,
                        
                        );
                        $codecol = $this->m_code_courrier->create($carray);

                        $today = mdate("%Y-%m-%d", now('UTC'));
                        
                       
                        $passecompter = $this->db->query("SELECT COUNT(courrierexpidesc) AS id FROM courriers_expesc xp WHERE xp.dateenvoiesc = '$today' AND xp.idoperateuresc = '$iduser'")->row();
                        $passecompt = $this->db->query("SELECT COUNT(courrierexpidesc) AS id FROM courriers_expesc xp WHERE xp.dateenvoiesc = '$today'")->row();

                        

                        $derniercr = $this->db->query("SELECT xp.verifcouresc FROM courriers_expesc xp
                                JOIN ligne_heure lh ON xp.departcolisesc = lh.id_ligneheure
                                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                                WHERE e.ekey = '$cid'
                                AND dest.id_compaga ='$cd'
                                AND ex.code_gaexp = '$gid'
                                 ORDER BY dateemis_recuesc DESC LIMIT 1")->row();

                        $aregid = $this->db->query("SELECT d.idgaresdest, d.code_gadest FROM gare_dest d WHERE d.code_gadest = '$arreg' LIMIT 1")->row();

                        $quartar = $this->db->query("SELECT g.codegares FROM gares g WHERE g.idengare = '$aregid->idgaresdest'")->row();

                        $sousgar_id = $this->_r17_arrivee_sousgare($aregid, $quart3, $arreg);

                            $argare_ar = $quartar->codegares;
                        $codcour = $argdp3.$dpgdp1.mdate("%y%m%d", now('UTC')).($passecompter->id + 1).$argare_ar.$quart2.(($__lieu = role17_code_gaexp_for_roleattribut($iduser)) !== '' ? $__lieu : $gid).$usen.$iduser.$nat1;
                        $cdcour = $dpgdp1.mdate("%m%d", now('UTC')).($passecompt->id + 1).$argare_ar.$quart2.$nat1;

                                
                                    $tr = 'pas_transit';

                                    $arraycours = array(
                                        'courrierexpidesc' => $codcour,
                                        'num_couresc' => $cdcour,
                                        'departcolisesc' => $this->input->post('heuredpcouresc'),
                                        'id_codecourrieresc' => $codecol,
                                        'idoperateuresc' => $iduser,
                                        'courrierdepartgareesc' => $reg1,
                                        'quartier_courrieresc' => $quart3,
                                        'garearrivecolisesc'=> (!empty($aregid->code_gadest) ? $aregid->code_gadest : $arreg),
                                        'sousgarearrividesc' => (($sousgar_id && !empty($sousgar_id->idsousgare)) ? $sousgar_id->idsousgare : $sgid),
                                        'dateenvoiesc' => mdate("%Y-%m-%d", now('UTC')),
                                        'prixcolisesc' => $this->input->post('fraisexesc'),
                                        'naturecourrieresc' => $this->input->post('naturecolesc'),
                                        'statuscourrieresc' => $tr,                     
                                        'dateenvoicour_atesc' => now('UTC'),
                                    );
                                    
                                    $this->m_courrier_expedieresc->create($arraycours);

                                    $cdcourdp = $this->input->post('heuredpcouresc');
                                        if ($derniercr == NULL)
                                        {
                                                        
                                            $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'A' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                        }

                                        else
                                        {
                                            if ($derniercr->verifcouresc == 'A')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'B' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                            elseif ($derniercr->verifcouresc == 'B')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'C' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                            elseif ($derniercr->verifcouresc == 'C')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'D' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                            elseif ($derniercr->verifcouresc == 'D')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'E' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }

                                            else
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'A' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                        }
                                        if($imprimepson)
                                        {
                                            redirect('Historiquesescal/editpdfesc/'.$this->session->company->ekey.'/'.$codcour.'/'.$exp.'/'.$dest.'/'.$idtypecl.'/'.$typcldest.'/'. $gid.'/'. $iduser.'/'. $sgid); 
                                        }
                                
                    }

            }
            else
            {
               redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
            }
            
        }

        public function addpersoesc($ckey)
        {
            
            $this->company = $this->m_entreprises->get_key($ckey);
            $iduser = $this->input->post('userconnectperso');
            $sgid = $this->input->post('sousgareconnectperso');
            $gid = $this->input->post('gareattribuerperso');
            if ($msg = compte_arret_guard_sale('courrier', $iduser, $gid)) {
                compte_arret_redirect_guichet($iduser, $gid, $sgid, $msg);
                return;
            }

            if (!role17_guard_courrier_destination(
                $iduser,
                $gid,
                $sgid,
                'confirmation/courrierpersoescal/' . $this->company->ekey . '/' . $iduser . '/' . $gid . '/' . $sgid,
                'arricourpersoesc'
            )) {
                return;
            }

            $imprimepson = $this->input->post('epsonesc');
            $idcmpt = $this->input->post('compconnectedperso');
            $usen = substr($this->session->agent->username, 0, 1);

            if($this->input->post('heuredpcourpersoesc') != NULL AND $this->input->post('quartconfirmepersoesc') != NULL AND $this->input->post('datedepartpersoesc') != NULL AND $this->input->post('types_courpersoesc') != NULL AND $this->input->post('naturecolpersoesc') != NULL OR $this->input->post('persopassdestpersoesc') != NULL OR $this->input->post('compagniepassdestpersoesc') != NULL)
            {

                $nbrsp = $this->input->post('nombrecolpersoesc');

                if($nbrsp === '' OR $nbrsp === '0' OR $nbrsp === '-1'){

                    $nbresp = '1';

                }else
                {
                    $nbresp = $this->input->post('nombrecolpersoesc');
                }
                
                
                $depgd = strpos($this->input->post('deparcourrierpersoesc'), '/');
                $reg = substr($this->input->post('deparcourrierpersoesc'), 0, $depgd);
                $dpgdp = substr($this->input->post('deparcourrierpersoesc'), $depgd + 1, strlen($this->input->post('deparcourrierpersoesc')));

                $depgd1 = strpos($dpgdp, '/');
                $reg1 = substr($dpgdp, 0, $depgd1);
                $dpgdp1 = substr($dpgdp, $depgd1 + 1, strlen($dpgdp));

                
                $argd = strpos($this->input->post('arricourpersoesc'), '/');
                $arreg = substr($this->input->post('arricourpersoesc'), 0, $argd);
                $argdp = substr($this->input->post('arricourpersoesc'), $argd + 1, strlen($this->input->post('arricourpersoesc')));

                if (!function_exists('role17_courrier_idlignes')) {
                    $this->load->helper('role17_context');
                }
                $id_lignes_code = role17_courrier_idlignes($iduser, $gid, $reg . '-' . $arreg);
                
                $argd1 = strpos($argdp, '/');
                $arreg2 = substr($argdp, 0, $argd1);
                $argdp3 = substr($argdp, $argd1 + 1, strlen($argdp));

                
                $typecl = strpos($this->input->post('type_persopersoesc'), '/');
                $typeclid = substr($this->input->post('type_persopersoesc'), 0, $typecl);
                $idtypecl = substr($this->input->post('type_persopersoesc'), $typecl + 1, strlen($this->input->post('type_persopersoesc')));
                
                $natu = strpos($this->input->post('types_courpersoesc'), '/');
                $natid = substr($this->input->post('types_courpersoesc'), 0, $natu);
                $nat = substr($this->input->post('types_courpersoesc'), $natu + 1, strlen($this->input->post('types_courpersoesc')));
                
                $natu1 = strpos($nat, '/');
                $natid1 = substr($nat, 0, $natu1);
                $nat1 = substr($nat, $natu1 + 1, strlen($nat));

                $quart1 = strpos($this->input->post('quartconfirmepersoesc'), '/');
                $quart2 = substr($this->input->post('quartconfirmepersoesc'), 0, $quart1);
                $quart3 = substr($this->input->post('quartconfirmepersoesc'), $quart1 + 1, strlen($this->input->post('quartconfirmepersoesc')));
                
               
                $rcl = $this->input->post('cprclientexppersoesc');
                $rcp = $this->input->post('cpprclientexppersoesc');
                $rcn = $this->input->post('cpcnibexppersoesc');
                $rcd = $this->input->post('cpdate_cnibexppersoesc');
                $rl = $this->input->post('cplieudelivrexppersoesc');
                $tycl = $this->input->post('clientypeexppersoesc');
                
                $rcldest = $this->input->post('cprclientdestpersoesc');
                $rcpdest = $this->input->post('cpprclientdestpersoesc');
                
                $tyctdest = $this->input->post('clientcontpersoesc');
                $typcldest = $this->input->post('typeclientspersoesc');


                    if($this->input->post('persopasscomppersoesc') != '' AND $this->input->post('persopassdestpersoesc') != '')
                    {
                        $argc = array(
                            'persoexp' => $this->input->post('persopasscomppersoesc'),
                            'dateexpedition' => $this->input->post('datedepartpersoesc'),
                        );
                        
                        $exp = $this->m_expediteur->create($argc);

                        $argd = array(
                            'persorecep' => $this->input->post('persopassdestpersoesc'),
                        );
                        
                        $dest = $this->m_recepteur->create($argd);

                            if ($exp != NULL AND $dest != NULL) 

                        //insertion des données dans la table courriers
                        $coarray = array(
                            'expditid' => $exp,
                            'receptid' => $dest, 
                        );
                        $colis = $this->m_expedition_reception->create($coarray);
                        
                        // Get the auto generated CODE
                        $carray = array(
                            'idlignes' => $id_lignes_code,
                            'exprecepident' => $colis,
                            'valeurscoli'=> $this->input->post('valeur1persoesc'),
                            'naturecoli' => $natid1,
                            'nombrecolis' => $nbresp,
                        
                        );
                        $codecol = $this->m_code_courrier->create($carray);

                        $today = mdate("%Y-%m-%d", now('UTC'));
                        
                       
                        $passecompter = $this->db->query("SELECT COUNT(courrierexpidesc) AS id FROM courriers_expesc xp WHERE xp.dateenvoiesc = '$today' AND xp.idoperateuresc = '$iduser'")->row();

                        $passecompt = $this->db->query("SELECT COUNT(courrierexpidesc) AS id FROM courriers_expesc xp WHERE xp.dateenvoiesc = '$today'")->row();

                        $aregid = $this->db->query("SELECT d.idgaresdest, d.code_gadest FROM gare_dest d WHERE d.code_gadest = '$arreg' LIMIT 1")->row();

                        $quartar = $this->db->query("SELECT g.codegares FROM gares g WHERE g.idengare = '$aregid->idgaresdest'")->row();

                       
                        $sousgar_id = $this->db->query("SELECT sg.idsousgare FROM sousgare sg WHERE sg.gareprinceid = '$aregid->idgaresdest' AND sg.nomsousgare = '$quart3'")->row();

                            $argare_ar = $quartar->codegares;
                        $codcour = $argdp3.$dpgdp1.mdate("%y%m%d", now('UTC')).($passecompter->id + 1).$argare_ar.$quart2.(($__lieu = role17_code_gaexp_for_roleattribut($iduser)) !== '' ? $__lieu : $gid).$usen.$iduser.$nat1;
                        $cdcour = $dpgdp1.mdate("%m%d", now('UTC')).($passecompt->id + 1).$argare_ar.$quart2.$nat1;


                                  $tr = 'pas_transit';

                                    $arraycours = array(
                                        'courrierexpidesc' => $codcour,
                                        'num_couresc' => $cdcour,
                                        'departcolisesc' => $this->input->post('heuredpcourpersoesc'),
                                        'id_codecourrieresc' => $codecol,
                                        'idoperateuresc' => $iduser,
                                        'courrierdepartgareesc' => $reg1,
                                        'quartier_courrieresc' => $quart3,
                                        'garearrivecolisesc'=> (!empty($aregid->code_gadest) ? $aregid->code_gadest : $arreg),
                                        'sousgarearrividesc' => (($sousgar_id && !empty($sousgar_id->idsousgare)) ? $sousgar_id->idsousgare : $sgid),
                                        'dateenvoiesc' => mdate("%Y-%m-%d", now('UTC')),
                                        'prixcolisesc' => $this->input->post('fraisexpersoesc'),
                                        'naturecourrieresc' => $this->input->post('naturecolpersoesc'),
                                        'statuscourrieresc' => $tr,                     
                                        'dateenvoicour_atesc' => now('UTC'),
                                    
                                    );
                            
                                    
                                    $this->m_courrier_expedieresc->create($arraycours);

                                    $cdcourdp = $this->input->post('heuredpcourpersoesc');
                                
                                    
                                    if($imprimepson)
                                    {
                                        redirect('Historiquesescal/editpdfesc/'.$this->session->company->ekey.'/'.$codcour.'/'.$exp.'/'.$dest.'/'.$idtypecl.'/'.$typcldest.'/'. $gid.'/'. $iduser.'/'. $sgid); 
                                    }

                    }
                    
                    if($this->input->post('persopasscomppersoesc') != '' AND $this->input->post('clientcompassdestpersoesc') != '')
                    {
                        $argc = array(
                            'persoexp' => $this->input->post('persopasscomppersoesc'),
                            'dateexpedition' => $this->input->post('datedepartpersoesc'),
                        );
                        
                        $exp = $this->m_expediteur->create($argc);

                            
                            $argd1 = array(
                                'client_recept' => $this->input->post('clientcompassdestpersoesc'),
                            );
                            
                            $dest = $this->m_recepteur->create($argd1);
                            if ($exp != NULL AND $dest != NULL) 

                        //insertion des données dans la table courriers
                        $coarray = array(
                            'expditid' => $exp,
                            'receptid' => $dest, 
                        );
                        $colis = $this->m_expedition_reception->create($coarray);
                        
                        // Get the auto generated CODE
                        $carray = array(
                            'idlignes' => $id_lignes_code,
                            'exprecepident' => $colis,
                            'valeurscoli'=> $this->input->post('valeur1persoesc'),
                            'naturecoli' => $natid1,
                            'nombrecolis' => $nbresp,
                        
                        );
                        $codecol = $this->m_code_courrier->create($carray);

                        $today = mdate("%Y-%m-%d", now('UTC'));
                        
                       
                        $passecompter = $this->db->query("SELECT COUNT(courrierexpidesc) AS id FROM courriers_expesc xp WHERE xp.dateenvoiesc = '$today' AND xp.idoperateuresc = '$iduser'")->row();
                        $passecompt = $this->db->query("SELECT COUNT(courrierexpidesc) AS id FROM courriers_expesc xp WHERE xp.dateenvoiesc = '$today'")->row();

                       
                        $aregid = $this->db->query("SELECT d.idgaresdest, d.code_gadest FROM gare_dest d WHERE d.code_gadest = '$arreg' LIMIT 1")->row();

                        $quartar = $this->db->query("SELECT g.codegares FROM gares g WHERE g.idengare = '$aregid->idgaresdest'")->row();

                        $sousgar_id = $this->db->query("SELECT sg.idsousgare FROM sousgare sg WHERE sg.gareprinceid = '$aregid->idgaresdest' AND sg.nomsousgare = '$quart3'")->row();

                            $argare_ar = $quartar->codegares;
                        $codcour = $argdp3.$dpgdp1.mdate("%y%m%d", now('UTC')).($passecompter->id + 1).$argare_ar.$quart2.(($__lieu = role17_code_gaexp_for_roleattribut($iduser)) !== '' ? $__lieu : $gid).$usen.$iduser.$nat1;
                        $cdcour = $dpgdp1.mdate("%m%d", now('UTC')).($passecompt->id + 1).$argare_ar.$quart2.$nat1;

                                    $tr = 'pas_transit';

                                    $arraycours = array(
                                        'courrierexpidesc' => $codcour,
                                        'num_couresc' => $cdcour,
                                        'departcolisesc' => $this->input->post('heuredpcourpersoesc'),
                                        'id_codecourrieresc' => $codecol,
                                        'idoperateuresc' => $iduser,
                                        'courrierdepartgareesc' => $reg1,
                                        'quartier_courrieresc' => $quart3,
                                        'garearrivecolisesc'=> (!empty($aregid->code_gadest) ? $aregid->code_gadest : $arreg),
                                        'sousgarearrividesc' => (($sousgar_id && !empty($sousgar_id->idsousgare)) ? $sousgar_id->idsousgare : $sgid),
                                        'dateenvoiesc' => mdate("%Y-%m-%d", now('UTC')),
                                        'prixcolisesc' => $this->input->post('fraisexpersoesc'),
                                        'naturecourrieresc' => $this->input->post('naturecolpersoesc'),
                                        'statuscourrieresc' => $tr,                     
                                        'dateenvoicour_atesc' => now('UTC'),
                                    );
                                    
                                    $this->m_courrier_expedieresc->create($arraycours);

                                    $cdcourdp = $this->input->post('heuredpcourpersoesc');
                                
                                    if($imprimepson)
                                    {
                                        redirect('Historiquesescal/editpdfesc/'.$this->session->company->ekey.'/'.$codcour.'/'.$exp.'/'.$dest.'/'.$idtypecl.'/'.$typcldest.'/'. $gid.'/'. $iduser.'/'. $sgid); 
                                    }

                    }

                    if($this->input->post('persopasscomppersoesc') != '' AND $this->input->post('persopassdestpartoesc') != '')
                    {
                        $argc = array(
                            'persoexp' => $this->input->post('persopasscomppersoesc'),
                            'dateexpedition' => $this->input->post('datedepartpersoesc'),
                        );
                        
                        $exp = $this->m_expediteur->create($argc);

                            $argd = array(
                                'nom_client' => $this->input->post('nomdestpersoesc'),
                                'type_client' => $this->input->post('typeclientspersoesc'),
                                'prenom_client' => $this->input->post('prenomdestpersoesc'),
                                'contact_client' => $this->input->post('contact_destpersoesc'),
                                'date_delivre' => $this->input->post('date_cnibdestpersoesc'),
                                'datedoc' => mdate("%Y/%m/%d", now('UTC')),
                            );

                            $this->m_client->update($this->input->post('clientcompassdestpersoesc'), $argd);

                            
                            $argd1 = array(
                                'client_recept' => $this->input->post('clientcompassdestpersoesc'),
                            );
                            
                            $dest = $this->m_recepteur->create($argd1);
                            if ($exp != NULL AND $dest != NULL) 

                        //insertion des données dans la table courriers
                        $coarray = array(
                            'expditid' => $exp,
                            'receptid' => $dest, 
                        );
                        $colis = $this->m_expedition_reception->create($coarray);
                        
                        // Get the auto generated CODE
                        $carray = array(
                            'idlignes' => $id_lignes_code,
                            'exprecepident' => $colis,
                            'valeurscoli'=> $this->input->post('valeur1persoesc'),
                            'naturecoli' => $natid1,
                            'nombrecolis' => $nbresp,
                        
                        );
                        $codecol = $this->m_code_courrier->create($carray);

                        $today = mdate("%Y-%m-%d", now('UTC'));
                        
                       
                        $passecompter = $this->db->query("SELECT COUNT(courrierexpidesc) AS id FROM courriers_expesc xp WHERE xp.dateenvoiesc = '$today' AND xp.idoperateuresc = '$iduser'")->row();
                        
                        $passecompt = $this->db->query("SELECT COUNT(courrierexpidesc) AS id FROM courriers_expesc xp WHERE xp.dateenvoiesc = '$today'")->row();

                            
                        $aregid = $this->db->query("SELECT d.idgaresdest, d.code_gadest FROM gare_dest d WHERE d.code_gadest = '$arreg' LIMIT 1")->row();

                        $quartar = $this->db->query("SELECT g.codegares FROM gares g WHERE g.idengare = '$aregid->idgaresdest'")->row();

                        $sousgar_id = $this->db->query("SELECT sg.idsousgare FROM sousgare sg WHERE sg.gareprinceid = '$aregid->idgaresdest' AND sg.nomsousgare = '$quart3'")->row();

                            $argare_ar = $quartar->codegares;
                        $codcour = $argdp3.$dpgdp1.mdate("%y%m%d", now('UTC')).($passecompter->id + 1).$argare_ar.$quart2.(($__lieu = role17_code_gaexp_for_roleattribut($iduser)) !== '' ? $__lieu : $gid).$usen.$iduser.$nat1;
                        $cdcour = $dpgdp1.mdate("%m%d", now('UTC')).($passecompt->id + 1).$argare_ar.$quart2.$nat1;

                                    $tr = 'pas_transit';

                                    $arraycours = array(
                                        'courrierexpidesc' => $codcour,
                                        'num_couresc' => $cdcour,
                                        'departcolisesc' => $this->input->post('heuredpcourpersoesc'),
                                        'id_codecourrieresc' => $codecol,
                                        'idoperateuresc' => $iduser,
                                        'courrierdepartgareesc' => $reg1,
                                        'quartier_courrieresc' => $quart3,
                                        'garearrivecolisesc'=> (!empty($aregid->code_gadest) ? $aregid->code_gadest : $arreg),
                                        'sousgarearrividesc' => (($sousgar_id && !empty($sousgar_id->idsousgare)) ? $sousgar_id->idsousgare : $sgid),
                                        'dateenvoiesc' => mdate("%Y-%m-%d", now('UTC')),
                                        'prixcolisesc' => $this->input->post('fraisexpersoesc'),
                                        'naturecourrieresc' => $this->input->post('naturecolpersoesc'),
                                        'statuscourrieresc' => $tr,                     
                                        'dateenvoicour_atesc' => now('UTC'),
                                    
                                    );
                                    
                                    $this->m_courrier_expedieresc->create($arraycours);

                                    $cdcourdp = $this->input->post('heuredpcourpersoesc');
                                    
                                    if($imprimepson)
                                    {
                                        redirect('Historiquesescal/editpdfesc/'.$this->session->company->ekey.'/'.$codcour.'/'.$exp.'/'.$dest.'/'.$idtypecl.'/'.$typcldest.'/'. $gid.'/'. $iduser.'/'. $sgid); 
                                    }

                    }

                    //personnel adulte
                    if($this->input->post('persopasscomppersoesc') != '' AND $this->input->post('clientcompassdestpersoesc') === '')
                    {


                        $argc = array(
                            'persoexp' => $this->input->post('persopasscomppersoesc'),
                            'dateexpedition' => $this->input->post('datedepartpersoesc'),
                        );
                        
                        $exp = $this->m_expediteur->create($argc);


                        $argd = array(
                            'nom_client' => $this->input->post('nomdestpersoesc'),
                            'type_client' => $this->input->post('typeclientspersoesc'),
                            'prenom_client' => $this->input->post('prenomdestpersoesc'),
                            'contact_client' => $this->input->post('contact_destpersoesc'),
                            'date_delivre' => $this->input->post('date_cnibdestpersoesc'),
                            'datedoc' => mdate("%Y/%m/%d", now('UTC')),
                        );

                            
                            $cldest = $this->m_client->create($argd);

                            
                            $argd1 = array(
                                'client_recept' => $cldest,
                            );
                            
                            $dest = $this->m_recepteur->create($argd1);

                        if ($exp != NULL AND $dest != NULL) 

                        //insertion des données dans la table courriers
                        $coarray = array(
                            'expditid' => $exp,
                            'receptid' => $dest, 
                        );
                        $colis = $this->m_expedition_reception->create($coarray);
                        
                        // Get the auto generated CODE
                        $carray = array(
                            'idlignes' => $id_lignes_code,
                            'exprecepident' => $colis,
                            'valeurscoli'=> $this->input->post('valeur1persoesc'),
                            'naturecoli' => $natid1,
                            'nombrecolis' => $nbresp,
                        
                        );
                        $codecol = $this->m_code_courrier->create($carray);

                        $today = mdate("%Y-%m-%d", now('UTC'));
                        
                       
                        $passecompter = $this->db->query("SELECT COUNT(courrierexpidesc) AS id FROM courriers_expesc xp WHERE xp.dateenvoiesc = '$today' AND xp.idoperateuresc = '$iduser'")->row();
                        $passecompt = $this->db->query("SELECT COUNT(courrierexpidesc) AS id FROM courriers_expesc xp WHERE xp.dateenvoiesc = '$today'")->row();

                            
                        $aregid = $this->db->query("SELECT d.idgaresdest, d.code_gadest FROM gare_dest d WHERE d.code_gadest = '$arreg' LIMIT 1")->row();

                        $quartar = $this->db->query("SELECT g.codegares FROM gares g WHERE g.idengare = '$aregid->idgaresdest'")->row();

                        $sousgar_id = $this->db->query("SELECT sg.idsousgare FROM sousgare sg WHERE sg.gareprinceid = '$aregid->idgaresdest' AND sg.nomsousgare = '$quart3'")->row();


                            $argare_ar = $quartar->codegares;
                        $codcour = $argdp3.$dpgdp1.mdate("%y%m%d", now('UTC')).($passecompter->id + 1).$argare_ar.$quart2.(($__lieu = role17_code_gaexp_for_roleattribut($iduser)) !== '' ? $__lieu : $gid).$usen.$iduser.$nat1;
                        $cdcour = $dpgdp1.mdate("%m%d", now('UTC')).($passecompt->id + 1).$argare_ar.$quart2.$nat1;


                                
                                    $tr = 'pas_transit';

                                    $arraycours = array(
                                        'courrierexpidesc' => $codcour,
                                        'num_couresc' => $cdcour,
                                        'departcolisesc' => $this->input->post('heuredpcourpersoesc'),
                                        'id_codecourrieresc' => $codecol,
                                        'idoperateuresc' => $iduser,
                                        'courrierdepartgareesc' => $reg1,
                                        'quartier_courrieresc' => $quart3,
                                        'garearrivecolisesc'=> (!empty($aregid->code_gadest) ? $aregid->code_gadest : $arreg),
                                        'sousgarearrividesc' => (($sousgar_id && !empty($sousgar_id->idsousgare)) ? $sousgar_id->idsousgare : $sgid),
                                        'dateenvoiesc' => mdate("%Y-%m-%d", now('UTC')),
                                        'prixcolisesc' => $this->input->post('fraisexpersoesc'),
                                        'naturecourrieresc' => $this->input->post('naturecolpersoesc'),
                                        'statuscourrieresc' => $tr,                     
                                        'dateenvoicour_atesc' => now('UTC'),
                                    
                                    );
                                    
                                    $this->m_courrier_expedieresc->create($arraycours);
                                    
                                    $cdcourdp = $this->input->post('heuredpcourpersoesc');
                                    
                                    if($imprimepson)
                                    {
                                        redirect('Historiquesescal/editpdfesc/'.$this->session->company->ekey.'/'.$codcour.'/'.$exp.'/'.$dest.'/'.$idtypecl.'/'.$typcldest.'/'. $gid.'/'. $iduser.'/'. $sgid); 
                                    }

                                                    
                    }

            }
            else
            {
               redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));

            }
            
        }

        public function addpartoesc($ckey)
        {
            
            $this->company = $this->m_entreprises->get_key($ckey);

            $cid = $this->session->company->ekey;

            $iduser = $this->input->post('userconnectparto');
            $sgid = $this->input->post('sousgareconnectparto');
            $gid = $this->input->post('gareattribuerparto');
            if ($msg = compte_arret_guard_sale('courrier', $iduser, $gid)) {
                compte_arret_redirect_guichet($iduser, $gid, $sgid, $msg);
                return;
            }

            if (!role17_guard_courrier_destination(
                $iduser,
                $gid,
                $sgid,
                'confirmation/courrierpartoescal/' . $this->company->ekey . '/' . $iduser . '/' . $gid . '/' . $sgid,
                'arricourpartoesc'
            )) {
                return;
            }

            if (!role17_guard_frais_expedition(
                $iduser,
                $gid,
                $sgid,
                'confirmation/courrierpartoescal/' . $this->company->ekey . '/' . $iduser . '/' . $gid . '/' . $sgid,
                'fraisexpartoesc',
                500
            )) {
                return;
            }

            $imprimepson = $this->input->post('epsonesc');
            $idcmpt = $this->input->post('compconnectedparto');
            $usen = substr($this->session->agent->username, 0, 1);

            if($this->input->post('heuredpcourpartoesc') != NULL AND $this->input->post('quartconfirmepartoesc') != NULL AND $this->input->post('datedepartpartoesc') != NULL AND $this->input->post('types_courpartoesc') != NULL AND $this->input->post('naturecolpartoesc') != NULL OR $this->input->post('persopassdestpartoesc') != NULL OR $this->input->post('compagniepassdestpartoesc') != NULL)
            
            {

                $nbrspa = $this->input->post('nombrecolpartoesc');

                if($nbrspa === '' OR $nbrspa === '0' OR $nbrspa === '-1'){

                    $nbrespa = '1';

                }else
                {
                    $nbrespa = $this->input->post('nombrecolpartoesc');
                }
                
                $depgd = strpos($this->input->post('deparcourrierpartoesc'), '/');
                $reg = substr($this->input->post('deparcourrierpartoesc'), 0, $depgd);
                $dpgdp = substr($this->input->post('deparcourrierpartoesc'), $depgd + 1, strlen($this->input->post('deparcourrierpartoesc')));

                $depgd1 = strpos($dpgdp, '/');
                $reg1 = substr($dpgdp, 0, $depgd1);
                $dpgdp1 = substr($dpgdp, $depgd1 + 1, strlen($dpgdp));

                
                $argd = strpos($this->input->post('arricourpartoesc'), '/');
                $arreg = substr($this->input->post('arricourpartoesc'), 0, $argd);
                $argdp = substr($this->input->post('arricourpartoesc'), $argd + 1, strlen($this->input->post('arricourpartoesc')));

                if (!function_exists('role17_courrier_idlignes')) {
                    $this->load->helper('role17_context');
                }
                $id_lignes_code = role17_courrier_idlignes($iduser, $gid, $reg . '-' . $arreg);
                
                $argd1 = strpos($argdp, '/');
                $arreg2 = substr($argdp, 0, $argd1);
                $argdp3 = substr($argdp, $argd1 + 1, strlen($argdp));

                $arecomp = $this->db->query("SELECT d.id_compaga FROM gare_dest d WHERE d.code_gadest = '$arreg'")->row();

                $cd = $arecomp->id_compaga;
                
                $typecl = strpos($this->input->post('type_persopartoesc'), '/');
                $typeclid = substr($this->input->post('type_persopartoesc'), 0, $typecl);
                $idtypecl = substr($this->input->post('type_persopartoesc'), $typecl + 1, strlen($this->input->post('type_persopartoesc')));
                
                $natu = strpos($this->input->post('types_courpartoesc'), '/');
                $natid = substr($this->input->post('types_courpartoesc'), 0, $natu);
                $nat = substr($this->input->post('types_courpartoesc'), $natu + 1, strlen($this->input->post('types_courpartoesc')));
                
                $natu1 = strpos($nat, '/');
                $natid1 = substr($nat, 0, $natu1);
                $nat1 = substr($nat, $natu1 + 1, strlen($nat));

                $quart1 = strpos($this->input->post('quartconfirmepartoesc'), '/');
                $quart2 = substr($this->input->post('quartconfirmepartoesc'), 0, $quart1);
                $quart3 = substr($this->input->post('quartconfirmepartoesc'), $quart1 + 1, strlen($this->input->post('quartconfirmepartoesc')));
            

                $rcl = $this->input->post('cprclientexppartoesc');
                $rcp = $this->input->post('cpprclientexppartoesc');
                $rcn = $this->input->post('cpcnibexppartoesc');
                $rcd = $this->input->post('cpdate_cnibexpparto');
                $rl = $this->input->post('cplieudelivrexppartoesc');
                $tycl = $this->input->post('clientypeexppartoesc');
                
                $rcldest = $this->input->post('cprclientdestpartoesc');
                $rcpdest = $this->input->post('cpprclientdestpartoesc');
                
                $tyctdest = $this->input->post('clientcontdestpartoesc');
                $typcldest = $this->input->post('typeclientspartoesc');
                
                if($this->input->post('nompartenairepartoesc') != '' AND $this->input->post('typepartespartoesc') != ''){
                        $argc = array(
                            'clientexpedit' => $this->input->post('clientpasscomppartoesc'),
                            'dateexpedition' => $this->input->post('datedepartpartoesc'),
                        );
                        
                        $exp = $this->m_expediteur->create($argc);

                        $argd = array(
                            'client_recept' => $this->input->post('clientcompassdestpartoesc'),
                        );
                        
                        $dest = $this->m_recepteur->create($argd);

                        if ($exp != NULL AND $dest != NULL) 

                        //insertion des données dans la table courriers
                        $coarray = array(
                            'expditid' => $exp,
                            'receptid' => $dest, 
                        );
                        $colis = $this->m_expedition_reception->create($coarray);
                        
                        // Get the auto generated CODE
                        $carray = array(
                            'idlignes' => $id_lignes_code,
                            'exprecepident' => $colis,
                            'valeurscoli'=> $this->input->post('valeur1partoesc'),
                            'naturecoli' => $natid1,
                            'nombrecolis' => $nbrespa,
                        
                        );
                        $codecol = $this->m_code_courrier->create($carray);

                        $today = mdate("%Y-%m-%d", now('UTC'));
                        
                       
                        $passecompter = $this->db->query("SELECT COUNT(courrierexpidesc) AS id FROM courriers_expesc xp WHERE xp.dateenvoiesc = '$today' AND xp.idoperateuresc = '$iduser'")->row();
                        $passecompt = $this->db->query("SELECT COUNT(courrierexpidesc) AS id FROM courriers_expesc xp WHERE xp.dateenvoiesc = '$today'")->row();



                         $derniercr = $this->db->query("SELECT xp.verifcouresc FROM courriers_expesc xp
                                JOIN ligne_heure lh ON xp.departcolisesc = lh.id_ligneheure
                                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                                WHERE e.ekey = '$cid'
                                AND dest.id_compaga ='$cd'
                                AND ex.code_gaexp = '$gid'
                                 ORDER BY dateemis_recuesc DESC LIMIT 1")->row();
                        
                        $aregid = $this->db->query("SELECT d.idgaresdest, d.code_gadest FROM gare_dest d WHERE d.code_gadest = '$arreg' LIMIT 1")->row();

                        $quartar = $this->db->query("SELECT g.codegares FROM gares g WHERE g.idengare = '$aregid->idgaresdest'")->row();

                        $sousgar_id = $this->db->query("SELECT sg.idsousgare FROM sousgare sg WHERE sg.gareprinceid = '$aregid->idgaresdest' AND sg.nomsousgare = '$quart3'")->row();


                            $argare_ar = $quartar->codegares;
                            $codcour = $argdp3.$dpgdp1.mdate("%y%m%d", now('UTC')).($passecompter->id + 1).$argare_ar.$quart2.(($__lieu = role17_code_gaexp_for_roleattribut($iduser)) !== '' ? $__lieu : $gid).$usen.$iduser.$nat1;
                            $cdcour = $dpgdp1.mdate("%m%d", now('UTC')).($passecompt->id + 1).$argare_ar.$quart2.$nat1;

                                
                                    $tr = 'pas_transit';

                                     $arraycours = array(
                                        'courrierexpidesc' => $codcour,
                                        'num_couresc' => $cdcour,
                                        'departcolisesc' => $this->input->post('heuredpcourpartoesc'),
                                        'id_codecourrieresc' => $codecol,
                                        'idoperateuresc' => $iduser,
                                        'courrierdepartgareesc' => $reg1,
                                        'quartier_courrieresc' => $quart3,
                                        'garearrivecolisesc'=> (!empty($aregid->code_gadest) ? $aregid->code_gadest : $arreg),
                                        'sousgarearrividesc' => (($sousgar_id && !empty($sousgar_id->idsousgare)) ? $sousgar_id->idsousgare : $sgid),
                                        'dateenvoiesc' => mdate("%Y-%m-%d", now('UTC')),
                                        'prixcolisesc' => $this->input->post('fraisexpartoesc'),
                                        'naturecourrieresc' => $this->input->post('naturecolpartoesc'),
                                        'statuscourrieresc' => $tr,
                                        'partocouresc' => $this->input->post('statenvoipartoesc'),                   
                                        'dateenvoicour_atesc' => now('UTC'),
                                    );
                                    
                                    $this->m_courrier_expedieresc->create($arraycours);

                                    $cdcourdp = $this->input->post('heuredpcourpartoesc');
                                    if ($derniercr == NULL)
                                    {
                                                        
                                            $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'A' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                        }

                                        else
                                        {
                                            if ($derniercr->verifcouresc == 'A')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'B' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                            elseif ($derniercr->verifcouresc == 'B')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'C' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                            elseif ($derniercr->verifcouresc == 'C')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'D' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                            elseif ($derniercr->verifcouresc == 'D')
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'E' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }

                                            else
                                            {
                                                            
                                                $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'A' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                            }
                                        }
                                    if($imprimepson)
                                    {
                                        redirect('Historiquesescal/editpdfesc/'.$this->session->company->ekey.'/'.$codcour.'/'.$exp.'/'.$dest.'/'.$idtypecl.'/'.$typcldest.'/'. $gid.'/'. $iduser.'/'. $sgid); 
                                    }
                }

                if($this->input->post('nompartenairepartoesc') != '' AND $this->input->post('clientcompassdestpartoesc') === '')
                {

                        $argc = array(
                            'clientexpedit' => $this->input->post('clientpasscomppartoesc'),
                            'dateexpedition' => $this->input->post('datedepartpartoesc'),
                        );
                        
                        $exp = $this->m_expediteur->create($argc);


                        $argd = array(
                            'nom_client' => $this->input->post('nomdestpartoesc'),
                            'type_client' => $this->input->post('typeclientspartoesc'),
                            'prenom_client' => $this->input->post('prenomdestpartoesc'),
                            'contact_client' => $this->input->post('contact_destpartoesc'),
                            'date_delivre' => $this->input->post('date_cnibdestpartoesc'),
                            'datedoc' => mdate("%Y/%m/%d", now('UTC')),
                        );

                            
                            $cldest = $this->m_client->create($argd);

                            
                            $argd1 = array(
                                'client_recept' => $cldest,
                            );
                            
                            $dest = $this->m_recepteur->create($argd1);

                        if ($exp != NULL AND $dest != NULL) 

                        //insertion des données dans la table courriers
                        $coarray = array(
                            'expditid' => $exp,
                            'receptid' => $dest, 
                        );
                        $colis = $this->m_expedition_reception->create($coarray);
                        
                        // Get the auto generated CODE
                        $carray = array(
                            'idlignes' => $id_lignes_code,
                            'exprecepident' => $colis,
                            'valeurscoli'=> $this->input->post('valeur1partoesc'),
                            'naturecoli' => $natid1,
                            'nombrecolis' => $nbrespa,
                        );
                        $codecol = $this->m_code_courrier->create($carray);

                        $today = mdate("%Y-%m-%d", now('UTC'));
                        
                       
                        $passecompter = $this->db->query("SELECT COUNT(courrierexpidesc) AS id FROM courriers_expesc xp WHERE xp.dateenvoiesc = '$today' AND xp.idoperateuresc = '$iduser'")->row();
                        $passecompt = $this->db->query("SELECT COUNT(courrierexpidesc) AS id FROM courriers_expesc xp WHERE xp.dateenvoiesc = '$today'")->row();

                       
                         $derniercr = $this->db->query("SELECT xp.verifcouresc FROM courriers_expesc xp
                                JOIN ligne_heure lh ON xp.departcolisesc = lh.id_ligneheure
                                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                                WHERE e.ekey = '$cid'
                                AND dest.id_compaga ='$cd'
                                AND ex.code_gaexp = '$gid'
                                 ORDER BY dateemis_recuesc DESC LIMIT 1")->row();
                        
                        $aregid = $this->db->query("SELECT d.idgaresdest, d.code_gadest FROM gare_dest d WHERE d.code_gadest = '$arreg' LIMIT 1")->row();

                        $quartar = $this->db->query("SELECT g.codegares FROM gares g WHERE g.idengare = '$aregid->idgaresdest'")->row();


                        $sousgar_id = $this->db->query("SELECT sg.idsousgare FROM sousgare sg WHERE sg.gareprinceid = '$aregid->idgaresdest' AND sg.nomsousgare = '$quart3'")->row();

                            $argare_ar = $quartar->codegares;
                        $codcour = $argdp3.$dpgdp1.mdate("%y%m%d", now('UTC')).($passecompter->id + 1).$argare_ar.$quart2.(($__lieu = role17_code_gaexp_for_roleattribut($iduser)) !== '' ? $__lieu : $gid).$usen.$iduser.$nat1;
                        $cdcour = $dpgdp1.mdate("%m%d", now('UTC')).($passecompt->id + 1).$argare_ar.$quart2.$nat1;

                                    $tr = 'pas_transit';

                                     $arraycours = array(
                                        'courrierexpidesc' => $codcour,
                                        'num_couresc' => $cdcour,
                                        'departcolisesc' => $this->input->post('heuredpcourpartoesc'),
                                        'id_codecourrieresc' => $codecol,
                                        'idoperateuresc' => $iduser,
                                        'courrierdepartgareesc' => $reg1,
                                        'quartier_courrieresc' => $quart3,
                                        'garearrivecolisesc'=> (!empty($aregid->code_gadest) ? $aregid->code_gadest : $arreg),
                                        'sousgarearrividesc' => (($sousgar_id && !empty($sousgar_id->idsousgare)) ? $sousgar_id->idsousgare : $sgid),
                                        'dateenvoiesc' => mdate("%Y-%m-%d", now('UTC')),
                                        'prixcolisesc' => $this->input->post('fraisexpartoesc'),
                                        'naturecourrieresc' => $this->input->post('naturecolpartoesc'),
                                        'statuscourrieresc' => $tr,
                                        'partocouresc' => $this->input->post('statenvoipartoesc'),                   
                                        'dateenvoicour_atesc' => now('UTC'),
                                    );
                                    
                                    $this->m_courrier_expedieresc->create($arraycours);

                                    $cdcourdp = $this->input->post('heuredpcourpartoesc');
                                    
                                if ($derniercr == NULL)
                                {
                                                
                                    $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'A' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                }

                                else
                                {
                                    if ($derniercr->verifcouresc == 'A')
                                    {
                                                    
                                        $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'B' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                    }
                                    elseif ($derniercr->verifcouresc == 'B')
                                    {
                                                    
                                        $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'C' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                    }
                                    elseif ($derniercr->verifcouresc == 'C')
                                    {
                                                    
                                        $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'D' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                    }
                                    elseif ($derniercr->verifcouresc == 'D')
                                    {
                                                    
                                        $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'E' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                    }

                                    else
                                    {
                                                    
                                        $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'A' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                    }
                                }
                            if($imprimepson)
                            {
                                redirect('Historiquesescal/editpdfesc/'.$this->session->company->ekey.'/'.$codcour.'/'.$exp.'/'.$dest.'/'.$idtypecl.'/'.$typcldest.'/'. $gid.'/'. $iduser.'/'. $sgid); 
                            }

                }

                   
                if($this->input->post('nompartenairepartoesc') != '' AND $this->input->post('clientcompassdestpartoesc') != '')
                {
                        $argc = array(
                            'clientexpedit' => $this->input->post('clientpasscomppartoesc'),
                            'dateexpedition' => $this->input->post('datedepartpartoesc'),
                        );
                        
                        $exp = $this->m_expediteur->create($argc);

                            $argd = array(
                                'nom_client' => $this->input->post('nomdestpartoesc'),
                                'prenom_client' => $this->input->post('prenomdestpartoesc'),
                                'contact_client' => $this->input->post('contact_destpartoesc'),
                                'date_delivre' => $this->input->post('date_cnibdestpartoesc'),
                                'datedoc' => mdate("%Y/%m/%d", now('UTC')),
                            );

                            $this->m_client->update($this->input->post('clientcompassdestpartoesc'), $argd);

                            
                            $argd1 = array(
                                'client_recept' => $this->input->post('clientcompassdestpartoesc'),
                            );
                            
                            $dest = $this->m_recepteur->create($argd1);
                            if ($exp != NULL AND $dest != NULL) 

                        //insertion des données dans la table courriers
                        $coarray = array(
                            'expditid' => $exp,
                            'receptid' => $dest, 
                        );
                        $colis = $this->m_expedition_reception->create($coarray);
                        
                        // Get the auto generated CODE
                        $carray = array(
                            'idlignes' => $id_lignes_code,
                            'exprecepident' => $colis,
                            'valeurscoli'=> $this->input->post('valeur1partoesc'),
                            'naturecoli' => $natid1,
                            'nombrecolis' => $nbrespa,
                        );
                        $codecol = $this->m_code_courrier->create($carray);

                        $today = mdate("%Y-%m-%d", now('UTC'));
                        
                       
                        $passecompter = $this->db->query("SELECT COUNT(courrierexpidesc) AS id FROM courriers_expesc xp WHERE xp.dateenvoiesc = '$today' AND xp.idoperateuresc = '$iduser'")->row();
                        $passecompt = $this->db->query("SELECT COUNT(courrierexpidesc) AS id FROM courriers_expesc xp WHERE xp.dateenvoiesc = '$today'")->row();


                         $derniercr = $this->db->query("SELECT xp.verifcouresc FROM courriers_expesc xp
                                JOIN ligne_heure lh ON xp.departcolisesc = lh.id_ligneheure
                                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                                WHERE e.ekey = '$cid'
                                AND dest.id_compaga ='$cd'
                                AND ex.code_gaexp = '$gid'
                                 ORDER BY dateemis_recuesc DESC LIMIT 1")->row();
                        
                        $aregid = $this->db->query("SELECT d.idgaresdest, d.code_gadest FROM gare_dest d WHERE d.code_gadest = '$arreg' LIMIT 1")->row();

                        $quartar = $this->db->query("SELECT g.codegares FROM gares g WHERE g.idengare = '$aregid->idgaresdest'")->row();

                        
                        $sousgar_id = $this->db->query("SELECT sg.idsousgare FROM sousgare sg WHERE sg.gareprinceid = '$aregid->idgaresdest' AND sg.nomsousgare = '$quart3'")->row();

                            $argare_ar = $quartar->codegares;

                        $codcour = $argdp3.$dpgdp1.mdate("%y%m%d", now('UTC')).($passecompter->id + 1).$argare_ar.$quart2.(($__lieu = role17_code_gaexp_for_roleattribut($iduser)) !== '' ? $__lieu : $gid).$usen.$iduser.$nat1;
                        $cdcour = $dpgdp1.mdate("%m%d", now('UTC')).($passecompt->id + 1).$argare_ar.$quart2.$nat1;

                                    $tr = 'pas_transit';

                                     $arraycours = array(
                                        'courrierexpidesc' => $codcour,
                                        'num_couresc' => $cdcour,
                                        'departcolisesc' => $this->input->post('heuredpcourpartoesc'),
                                        'id_codecourrieresc' => $codecol,
                                        'idoperateuresc' => $iduser,
                                        'courrierdepartgareesc' => $reg1,
                                        'quartier_courrieresc' => $quart3,
                                        'garearrivecolisesc'=> (!empty($aregid->code_gadest) ? $aregid->code_gadest : $arreg),
                                        'sousgarearrividesc' => (($sousgar_id && !empty($sousgar_id->idsousgare)) ? $sousgar_id->idsousgare : $sgid),
                                        'dateenvoiesc' => mdate("%Y-%m-%d", now('UTC')),
                                        'prixcolisesc' => $this->input->post('fraisexpartoesc'),
                                        'naturecourrieresc' => $this->input->post('naturecolpartoesc'),
                                        'statuscourrieresc' => $tr,
                                        'partocouresc' => $this->input->post('statenvoipartoesc'),                   
                                        'dateenvoicour_atesc' => now('UTC'), 
                                    );
                                    
                                    $this->m_courrier_expedieresc->create($arraycours);
                                    $cdcourdp = $this->input->post('heuredpcourpartoesc');
                                if ($derniercr == NULL)
                                {
                                                
                                    $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'A' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                }

                                else
                                {
                                    if ($derniercr->verifcouresc == 'A')
                                    {
                                                    
                                        $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'B' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                    }
                                    elseif ($derniercr->verifcouresc == 'B')
                                    {
                                                    
                                        $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'C' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                    }
                                    elseif ($derniercr->verifcouresc == 'C')
                                    {
                                                    
                                        $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'D' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                    }
                                    elseif ($derniercr->verifcouresc == 'D')
                                    {
                                                    
                                        $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'E' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                    }

                                    else
                                    {
                                                    
                                        $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'A' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                    }
                                }
                                if($imprimepson)
                                {
                                    redirect('Historiquesescal/editpdfesc/'.$this->session->company->ekey.'/'.$codcour.'/'.$exp.'/'.$dest.'/'.$idtypecl.'/'.$typcldest.'/'. $gid.'/'. $iduser.'/'. $sgid); 
                                }
                }

                if($this->input->post('nompartenairepartoesc') != '' AND $this->input->post('persopassdestpartoesc') != '')
                {
                        $argc = array(
                            'clientexpedit' => $this->input->post('clientpasscomppartoesc'),
                            'dateexpedition' => $this->input->post('datedepartpartoesc'),
                        );
                        
                        $exp = $this->m_expediteur->create($argc);

                        $argd = array(
                            'persorecep' => $this->input->post('persopassdestpartoesc'),
                        );
                        
                        $dest = $this->m_recepteur->create($argd);

                        if ($exp != NULL AND $dest != NULL) 

                        //insertion des données dans la table courriers
                        $coarray = array(
                            'expditid' => $exp,
                            'receptid' => $dest, 
                        );
                        $colis = $this->m_expedition_reception->create($coarray);
                        
                        // Get the auto generated CODE
                        $carray = array(
                            'idlignes' => $id_lignes_code,
                            'exprecepident' => $colis,
                            'valeurscoli'=> $this->input->post('valeur1partoesc'),
                            'naturecoli' => $natid1,
                            'nombrecolis' => $nbrespa,
                        );
                        $codecol = $this->m_code_courrier->create($carray);

                        $today = mdate("%Y-%m-%d", now('UTC'));
                        
                       
                        $passecompter = $this->db->query("SELECT COUNT(courrierexpidesc) AS id FROM courriers_expesc xp WHERE xp.dateenvoiesc = '$today' AND xp.idoperateuresc = '$iduser'")->row();
                        $passecompt = $this->db->query("SELECT COUNT(courrierexpidesc) AS id FROM courriers_expesc xp WHERE xp.dateenvoiesc = '$today'")->row();


                             $derniercr = $this->db->query("SELECT xp.verifcouresc FROM courriers_expesc xp
                                JOIN ligne_heure lh ON xp.departcolisesc = lh.id_ligneheure
                                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne 
                                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                                JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                                JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                                WHERE e.ekey = '$cid'
                                AND dest.id_compaga ='$cd'
                                AND ex.code_gaexp = '$gid'
                                 ORDER BY dateemis_recuesc DESC LIMIT 1")->row();

                            $aregid = $this->db->query("SELECT d.idgaresdest, d.code_gadest FROM gare_dest d WHERE d.code_gadest = '$arreg' LIMIT 1")->row();

                            $quartar = $this->db->query("SELECT g.codegares FROM gares g WHERE g.idengare = '$aregid->idgaresdest'")->row();

                            $sousgar_id = $this->db->query("SELECT sg.idsousgare FROM sousgare sg WHERE sg.gareprinceid = '$aregid->idgaresdest' AND sg.nomsousgare = '$quart3'")->row();

                                $argare_ar = $quartar->codegares;

                            $codcour = $argdp3.$dpgdp1.mdate("%y%m%d", now('UTC')).($passecompter->id + 1).$argare_ar.$quart2.(($__lieu = role17_code_gaexp_for_roleattribut($iduser)) !== '' ? $__lieu : $gid).$usen.$iduser.$nat1;
                            $cdcour = $dpgdp1.mdate("%m%d", now('UTC')).($passecompt->id + 1).$argare_ar.$quart2.$nat1;

                            
                                    $tr = 'pas_transit';

                                     $arraycours = array(
                                        'courrierexpidesc' => $codcour,
                                        'num_couresc' => $cdcour,
                                        'departcolisesc' => $this->input->post('heuredpcourpartoesc'),
                                        'id_codecourrieresc' => $codecol,
                                        'idoperateuresc' => $iduser,
                                        'courrierdepartgareesc' => $reg1,
                                        'quartier_courrieresc' => $quart3,
                                        'garearrivecolisesc'=> (!empty($aregid->code_gadest) ? $aregid->code_gadest : $arreg),
                                        'sousgarearrividesc' => (($sousgar_id && !empty($sousgar_id->idsousgare)) ? $sousgar_id->idsousgare : $sgid),
                                        'dateenvoiesc' => mdate("%Y-%m-%d", now('UTC')),
                                        'prixcolisesc' => $this->input->post('fraisexpartoesc'),
                                        'naturecourrieresc' => $this->input->post('naturecolpartoesc'),
                                        'statuscourrieresc' => $tr,
                                        'partocouresc' => $this->input->post('statenvoipartoesc'),                   
                                        'dateenvoicour_atesc' => now('UTC'),
                                    );
                                    
                                    $this->m_courrier_expedieresc->create($arraycours);

                                    $cdcourdp = $this->input->post('heuredpcourpartoesc');
                                if ($derniercr == NULL)
                                {
                                                
                                    $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'A' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                }

                                else
                                {
                                    if ($derniercr->verifcouresc == 'A')
                                    {
                                                    
                                        $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'B' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                    }
                                    elseif ($derniercr->verifcouresc == 'B')
                                    {
                                                    
                                        $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'C' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                    }
                                    elseif ($derniercr->verifcouresc == 'C')
                                    {
                                                    
                                        $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'D' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                    }
                                    elseif ($derniercr->verifcouresc == 'D')
                                    {
                                                    
                                        $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'E' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                    }

                                    else
                                    {
                                                    
                                        $this->db->query("UPDATE courriers_expesc SET verifcouresc = 'A' WHERE courrierexpidesc = '$codcour' AND num_couresc = '$cdcour' AND departcolisesc = '$cdcourdp' AND prixcolisesc != '0.00'");
                                    }
                                }
                                if($imprimepson)
                                {
                                    redirect('Historiquesescal/editpdfesc/'.$this->session->company->ekey.'/'.$codcour.'/'.$exp.'/'.$dest.'/'.$idtypecl.'/'.$typcldest.'/'. $gid.'/'. $iduser.'/'. $sgid); 
                                }
                }

            }
            else
            {
               redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
            }
            
        }
    }
    
    /** End of file: Reprogrammes.php **/
    /** File location: application/controllers/Reprogrammes.php **/
