<?php defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Logique partagée vente guichet (addpassager) — réduit duplication et requêtes SQL.
 */
class Sale_passager_service
{
    /** @var CI_Controller */
    protected $ci;

    /** @var array|null */
    protected static $daily_counts;

    public function __construct()
    {
        $this->ci =& get_instance();
    }

    /**
     * Libère les réservations expirées (ticket R) une fois par requête.
     *
     * @param string $today Y-m-d
     */
    public function release_expired_reservations($today)
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        $dte = date('H:i', time() + 3600);
        $result = $this->ci->db->query(
            "SELECT p.code_passager, p.code_ticket FROM passager p
            JOIN programme pr ON p.code_pro = pr.code_progr
            JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
            JOIN heures h ON lh.heure_identif = h.id_heure
            WHERE h.heure <= " . $this->ci->db->escape($dte) . "
            AND pr.date_progr = " . $this->ci->db->escape($today) . "
            AND p.code_ticket = 'R'"
        )->result();

        if (empty($result)) {
            return;
        }

        $plarray = array(
            'num_siege_categorie' => null,
            'prixvente' => null,
            'num_cat' => null,
        );

        foreach ($result as $rew) {
            $this->ci->m_passager->update($rew->code_passager, $rew->code_ticket, $plarray);
        }
    }

    /**
     * Compteurs journaliers passagers (mis en cache pour la durée de la requête).
     *
     * @param string $today
     * @param string|int $iduser
     * @return object {id}
     */
    public function daily_user_count($today, $iduser)
    {
        $key = $today . ':' . $iduser;
        if (self::$daily_counts === null) {
            self::$daily_counts = array();
        }
        if (!isset(self::$daily_counts[$key])) {
            self::$daily_counts[$key] = $this->ci->db->query(
                "SELECT COUNT(code_passager) AS id FROM passager p
                WHERE p.datep_create = " . $this->ci->db->escape($today) . "
                AND p.idcptuser = " . $this->ci->db->escape($iduser) . "
                AND p.code_ticket != 'R' AND p.statut_code = 'vendu'"
            )->row();
        }

        return self::$daily_counts[$key];
    }

    /**
     * @param string $today
     * @return object {id}
     */
    public function daily_global_count($today)
    {
        static $global = array();
        if (!isset($global[$today])) {
            $global[$today] = $this->ci->db->query(
                "SELECT COUNT(code_passager) AS id FROM passager p WHERE p.datep_create = " . $this->ci->db->escape($today)
            )->row();
        }

        return $global[$today];
    }

    /**
     * @param string $tampon
     * @param string $cdtick
     * @param string $cid ekey entreprise
     * @param string $cd compagnie dest
     * @param string $reg gare exp
     * @param string $today
     * @return object|null
     */
    public function last_verif_passager($cid, $cd, $reg, $today)
    {
        return $this->ci->db->query(
            "SELECT p.verifpassager FROM passager p
            JOIN programme pr ON p.code_pro = pr.code_progr
            JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
            JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
            JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
            JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
            JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
            JOIN entreprise e ON c.id_entrep = e.id_entreprise
            WHERE e.ekey = " . $this->ci->db->escape($cid) . "
            AND dest.id_compaga = " . $this->ci->db->escape($cd) . "
            AND ex.code_gaexp = " . $this->ci->db->escape($reg) . "
            AND p.datep_create = " . $this->ci->db->escape($today) . "
            ORDER BY date_emis DESC LIMIT 1"
        )->row();
    }

    /**
     * @param string $tampon
     * @param string $cdtick
     * @param object|null $dernier
     */
    public function apply_verif_passager($tampon, $cdtick, $dernier)
    {
        $letter = 'A';
        if ($dernier !== null && isset($dernier->verifpassager)) {
            $map = array('A' => 'B', 'B' => 'C', 'C' => 'D', 'D' => 'E');
            $prev = $dernier->verifpassager;
            $letter = isset($map[$prev]) ? $map[$prev] : 'A';
        }

        $this->ci->db->query(
            "UPDATE passager SET verifpassager = " . $this->ci->db->escape($letter) . "
            WHERE code_passager = " . $this->ci->db->escape($tampon) . "
            AND code_ticket = " . $this->ci->db->escape($cdtick) . "
            AND statut_code = 'vendu'"
        );
    }

    /**
     * @param string $tampo
     * @param string $tampon
     * @return string code tampon transit réellement réservé
     */
    public function create_tampon_codes($tampo, $tampon)
    {
        $tampo = $this->ci->m_tamponcodetr->create(array('tamponcodtr' => $tampo));
        $tampon = $this->ci->m_tamponcode->create(array(
            'tamponcod' => $tampon,
            'tamponcodtr' => $tampo,
        ));
        return array($tampo, $tampon);
    }

    /**
     * @param string $codepro
     * @param string $numsieg
     */
    public function release_tampon_siege($codepro, $numsieg)
    {
        $results = $this->ci->db->query(
            "SELECT * FROM tampon_siege t WHERE t.codepro = " . $this->ci->db->escape($codepro) . "
            AND t.numsieg = " . $this->ci->db->escape($numsieg)
        )->row();

        if ($results === null) {
            return;
        }

        $this->ci->m_tampon_siege->del($results->idtamp, array(
            'codepro' => $codepro,
            'numsieg' => $numsieg,
        ));
    }

    /**
     * @param string $iduser
     * @param string $usen
     * @param string $reg
     * @param object $passecompter
     * @param object $passecompt
     * @return array tampon, cdtick, tampo
     */
    public function generate_codes($iduser, $usen, $reg, $passecompter, $passecompt)
    {
        $tampon = mdate('%y%m%d', now('UTC')) . ($passecompter->id + 1) . $reg . $usen . $iduser;
        $cdtick = mdate('%m%d', now('UTC')) . ($passecompt->id + 1) . $usen . $iduser;
        $tampo = $iduser . $usen . $reg . ($passecompter->id + 1) . mdate('%y%m%d', now('UTC'));

        return array($tampon, $cdtick, $tampo);
    }

    /**
     * Charge une escale active par id (source de vérité nom / code / prix).
     *
     * @param int $id_escale
     * @return object|null
     */
    public function escale_row_by_id($id_escale)
    {
        $id_escale = (int) $id_escale;
        if ($id_escale <= 0) {
            return null;
        }

        return $this->ci->db->query(
            "SELECT ie.id_escale, ie.id_lignes, ie.code_gadest, ie.nom_escale, ie.prix_escale,
                    ga.nom_gadest AS arrivee_escale
             FROM itineraire_escales ie
             LEFT JOIN gare_dest ga ON ga.code_gadest = ie.code_gadest
             WHERE ie.id_escale = ?
               AND ie.actif_escale = 1
             LIMIT 1",
            array($id_escale)
        )->row();
    }

    /**
     * Champs passager à persister pour une escale (validés en base).
     *
     * @param int $id_escale
     * @return array
     */
    public function escale_passager_fields($id_escale)
    {
        $row = $this->escale_row_by_id($id_escale);
        if (!$row) {
            return array();
        }

        $nom = trim((string) $row->nom_escale);
        if ($nom === '' && !empty($row->arrivee_escale)) {
            $nom = trim((string) $row->arrivee_escale);
        }

        $out = array(
            'id_escale_vente' => (int) $row->id_escale,
            'code_gadest_vente' => (string) $row->code_gadest,
            'nom_dest_vente' => $nom,
        );
        if ($row->prix_escale !== null && $row->prix_escale !== '') {
            $out['prixvente'] = round((float) $row->prix_escale, 2);
        }

        return $out;
    }

    /**
     * Reprogrammation : conserver une escale déjà vendue sur un nouveau programme.
     * Rematch sur la ligne du programme (même id, sinon même code_gadest).
     * Ne crée jamais d'escale à partir d'un ticket terminus (id vide → []).
     *
     * @param string $code_pro nouveau programme
     * @param int    $id_escale
     * @param string $code_gadest
     * @param string $nom_dest
     * @param bool   $include_prix si true, peut renvoyer prixvente catalogue escale
     * @return array champs à merger (sans prix par défaut)
     */
    public function preserve_escale_on_programme($code_pro, $id_escale, $code_gadest = '', $nom_dest = '', $include_prix = false)
    {
        $id_escale = (int) $id_escale;
        $code_gadest = trim((string) $code_gadest);
        $nom_dest = trim((string) $nom_dest);
        if ($id_escale <= 0 && $code_gadest === '' && $nom_dest === '') {
            return array();
        }

        $ligne = $this->ligne_of_programme($code_pro);
        if ($ligne === '') {
            return array();
        }

        $matchedId = 0;
        if ($id_escale > 0) {
            $row = $this->escale_row_by_id($id_escale);
            if ($row && (string) $row->id_lignes === $ligne) {
                $matchedId = $id_escale;
            }
        }
        if ($matchedId <= 0 && $code_gadest !== '') {
            $row = $this->ci->db->query(
                "SELECT id_escale FROM itineraire_escales
                 WHERE id_lignes = ? AND code_gadest = ? AND actif_escale = 1
                 LIMIT 1",
                array($ligne, $code_gadest)
            )->row();
            if ($row) {
                $matchedId = (int) $row->id_escale;
            }
        }
        // Autre compagnie : même nom d'escale (SIKASSO) même si code_gadest diffère (SIK23 ≠ SIK54).
        // Variantes VIP : SIKASSO ↔ SIKASSO_VIP.
        if ($matchedId <= 0 && $nom_dest !== '') {
            $row = $this->ci->db->query(
                "SELECT id_escale FROM itineraire_escales
                 WHERE id_lignes = ?
                   AND (
                     UPPER(TRIM(nom_escale)) = UPPER(TRIM(?))
                     OR UPPER(TRIM(nom_escale)) LIKE CONCAT(UPPER(TRIM(?)), '_%')
                     OR UPPER(TRIM(?)) LIKE CONCAT(UPPER(TRIM(nom_escale)), '_%')
                     OR REPLACE(REPLACE(REPLACE(UPPER(TRIM(nom_escale)), '_VIP', ''), '_CMT', ''), '_ORD', '')
                      = REPLACE(REPLACE(REPLACE(UPPER(TRIM(?)), '_VIP', ''), '_CMT', ''), '_ORD', '')
                   )
                   AND actif_escale = 1
                 ORDER BY (UPPER(TRIM(nom_escale)) = UPPER(TRIM(?))) DESC, id_escale ASC
                 LIMIT 1",
                array($ligne, $nom_dest, $nom_dest, $nom_dest, $nom_dest, $nom_dest)
            )->row();
            if ($row) {
                $matchedId = (int) $row->id_escale;
            }
        }
        // Secours : nom d'escale dérivé de l'id ticket (report CMT → VIP).
        if ($matchedId <= 0 && $id_escale > 0) {
            $src = $this->escale_row_by_id($id_escale);
            $nomSrc = ($src && isset($src->nom_escale)) ? trim((string) $src->nom_escale) : '';
            if ($nomSrc !== '') {
                $row = $this->ci->db->query(
                    "SELECT id_escale FROM itineraire_escales
                     WHERE id_lignes = ?
                       AND (
                         UPPER(TRIM(nom_escale)) = UPPER(TRIM(?))
                         OR UPPER(TRIM(nom_escale)) LIKE CONCAT(UPPER(TRIM(?)), '_%')
                         OR UPPER(TRIM(?)) LIKE CONCAT(UPPER(TRIM(nom_escale)), '_%')
                         OR REPLACE(REPLACE(REPLACE(UPPER(TRIM(nom_escale)), '_VIP', ''), '_CMT', ''), '_ORD', '')
                          = REPLACE(REPLACE(REPLACE(UPPER(TRIM(?)), '_VIP', ''), '_CMT', ''), '_ORD', '')
                       )
                       AND actif_escale = 1
                     ORDER BY (UPPER(TRIM(nom_escale)) = UPPER(TRIM(?))) DESC, id_escale ASC
                     LIMIT 1",
                    array($ligne, $nomSrc, $nomSrc, $nomSrc, $nomSrc, $nomSrc)
                )->row();
                if ($row) {
                    $matchedId = (int) $row->id_escale;
                }
            }
        }

        if ($matchedId > 0) {
            $fields = $this->escale_passager_fields($matchedId);
            if (!$include_prix) {
                unset($fields['prixvente']);
            }
            $fields['quart'] = null;
            return $fields;
        }

        // Ligne sans escale catalogue correspondante : garder le libellé pour l'impression.
        $out = array(
            'id_escale_vente' => null,
            'quart' => null,
        );
        if ($code_gadest !== '') {
            $out['code_gadest_vente'] = $code_gadest;
        }
        if ($nom_dest !== '') {
            $out['nom_dest_vente'] = $nom_dest;
        }
        return $out;
    }

    /**
     * Code programme de la dernière jambe transit (POST idcheminheure*).
     *
     * @param int $nbr nombre de correspondances (2..4)
     * @param string|bool $kind ''|'fid'|'cf' — bool true = fid (compat)
     * @return string
     */
    public function escale_last_leg_code_pro($nbr, $kind = false)
    {
        $nbr = (int) $nbr;
        if ($kind === true) {
            $kind = 'fid';
        }
        $kind = (string) $kind;
        if ($kind === 'fid') {
            $fieldMap = array(
                2 => 'idcheminheurefid',
                3 => 'idcheminheure1fid',
                4 => 'idcheminheure2fid',
            );
        } elseif ($kind === 'cf') {
            // Confirm : nbr=2 → heuredeptitinecf (2e jambe), nbr=3/4 → idcheminheurecf*
            $fieldMap = array(
                2 => 'heuredeptitinecf',
                3 => 'idcheminheurecf',
                4 => 'idcheminheurecf1',
            );
        } else {
            $fieldMap = array(
                2 => 'idcheminheure',
                3 => 'idcheminheure1',
                4 => 'idcheminheure2',
            );
        }
        if (!isset($fieldMap[$nbr])) {
            return '';
        }
        $raw = $this->ci->input->post($fieldMap[$nbr]);
        if ($raw === null || $raw === '') {
            return '';
        }
        $raw = (string) $raw;
        $pos = strpos($raw, '/');
        return $pos === false ? trim($raw) : trim(substr($raw, 0, $pos));
    }

    /**
     * Ligne (ident_ligne) d'un programme.
     *
     * @param string $code_pro
     * @return string
     */
    public function ligne_of_programme($code_pro)
    {
        $code_pro = trim((string) $code_pro);
        if ($code_pro === '') {
            return '';
        }
        $row = $this->ci->db->query(
            "SELECT lh.ligne_id
             FROM programme pr
             JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
             WHERE pr.code_progr = ?
             LIMIT 1",
            array($code_pro)
        )->row();
        return $row && !empty($row->ligne_id) ? (string) $row->ligne_id : '';
    }

    /**
     * OD métier d’un programme (gaexp / gadest / ligne).
     *
     * @param string $code_pro
     * @return array{gaexp:string,gadest:string,ident_ligne:string}|null
     */
    public function programme_od($code_pro)
    {
        $code_pro = trim((string) $code_pro);
        if ($code_pro === '') {
            return null;
        }
        $row = $this->ci->db->query(
            "SELECT lg.gaexp_lg AS gaexp, lg.gadest_lg AS gadest, lg.ident_ligne
             FROM programme pr
             JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
             JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
             WHERE pr.code_progr = ?
             LIMIT 1",
            array($code_pro)
        )->row();
        if (!$row) {
            return null;
        }
        return array(
            'gaexp' => trim((string) $row->gaexp),
            'gadest' => trim((string) $row->gadest),
            'ident_ligne' => trim((string) $row->ident_ligne),
        );
    }

    /**
     * Sous-gare de départ pour une jambe : SG du gaexp du programme.
     * Conserve preferred_sg si elle appartient à ce gaexp ; sinon SG par défaut (Marche/Gare).
     *
     * @param string $code_pro
     * @param string|int|null $preferred_sg
     * @return string
     */
    public function resolve_depart_sousgare($code_pro, $preferred_sg = null)
    {
        $preferred = ($preferred_sg === null || $preferred_sg === false)
            ? ''
            : trim((string) $preferred_sg);
        $od = $this->programme_od($code_pro);
        if (!$od || $od['gaexp'] === '') {
            return $preferred;
        }
        $gaexp = $od['gaexp'];
        if ($preferred !== '') {
            $ok = $this->ci->db->query(
                "SELECT s.idsousgare FROM sousgare s
                 WHERE s.gareprinceid = ?
                   AND s.idsousgare = ?
                 LIMIT 1",
                array($gaexp, $preferred)
            )->row();
            if ($ok) {
                return (string) $ok->idsousgare;
            }
        }
        $def = $this->ci->db->query(
            "SELECT s.idsousgare FROM sousgare s
             WHERE s.gareprinceid = ?
             ORDER BY CASE
                WHEN LOWER(s.nomsousgare) LIKE '%marche%' THEN 0
                WHEN LOWER(s.nomsousgare) LIKE '%gare%' THEN 1
                ELSE 2 END,
                s.idsousgare ASC
             LIMIT 1",
            array($gaexp)
        )->row();
        return $def ? (string) $def->idsousgare : $preferred;
    }

    /**
     * Quartier de destination pour une jambe (ville du gadest).
     * Conserve preferred si listé ; sinon Marche / premier quartier.
     *
     * @param string $code_pro
     * @param string|null $preferred_quart
     * @return string|null
     */
    public function resolve_dest_quartier($code_pro, $preferred_quart = null)
    {
        $preferred = ($preferred_quart === null || $preferred_quart === false)
            ? ''
            : trim((string) $preferred_quart);
        $od = $this->programme_od($code_pro);
        if (!$od || $od['gadest'] === '') {
            return ($preferred !== '') ? $preferred : null;
        }
        $ekey = '';
        if (isset($this->ci->session->company->ekey)) {
            $ekey = (string) $this->ci->session->company->ekey;
        }
        if ($ekey === '') {
            return ($preferred !== '') ? $preferred : null;
        }
        if (!isset($this->ci->m_quartier)) {
            $this->ci->load->model('Quartier_model', 'm_quartier');
        }
        $rows = $this->ci->m_quartier->getqartr1($ekey, $od['gadest']);
        if (empty($rows)) {
            return ($preferred !== '') ? $preferred : null;
        }
        $names = array();
        foreach ($rows as $r) {
            if (!empty($r->nom_quartier)) {
                $names[] = (string) $r->nom_quartier;
            }
        }
        if ($preferred !== '' && in_array($preferred, $names, true)) {
            return $preferred;
        }
        foreach ($names as $n) {
            if (stripos($n, 'Marche') !== false) {
                return $n;
            }
        }
        return !empty($names) ? $names[0] : (($preferred !== '') ? $preferred : null);
    }

    /**
     * Formulaire fidélité soumis ? (champ nombretransitefid présent dans le POST).
     *
     * @return bool
     */
    public function is_fid_sale_request()
    {
        $v = $this->ci->input->post('nombretransitefid');
        return ($v !== false && $v !== null);
    }

    /**
     * Formulaire « confirmer autre ticket » ? (codeconfirm présent).
     *
     * @return bool
     */
    public function is_conf_sale_request()
    {
        $v = $this->ci->input->post('codeconfirm');
        return ($v !== false && $v !== null && $v !== '');
    }

    /**
     * Suffixe de formulaire escale : '' (guichet), 'fid', 'cf'.
     *
     * @return string
     */
    public function escale_form_kind()
    {
        if ($this->is_fid_sale_request()) {
            return 'fid';
        }
        if ($this->is_conf_sale_request()) {
            return 'cf';
        }
        return '';
    }

    /**
     * Lit un champ escale POST (guichet, FI « fid », confirm « cf »).
     *
     * @param string $base ex. id_escale_vente, code_gadest_vente
     * @param string $suffix '' ou _tr2.._tr4
     * @param string|bool $kind ''|'fid'|'cf' — bool true = fid (compat)
     * @return mixed
     */
    public function post_escale_field($base, $suffix = '', $kind = '')
    {
        $input = $this->ci->input;
        $suffix = (string) $suffix;
        if ($kind === true) {
            $kind = 'fid';
        }
        $kind = (string) $kind;
        if ($kind === 'fid' || $kind === 'cf') {
            $key = $base . $suffix . $kind;
            $v = $input->post($key);
            if ($v !== false && $v !== null && $v !== '') {
                return $v;
            }
        }
        return $input->post($base . $suffix);
    }

    public function escale_request_suffix_for_passager(array $data)
    {
        $input = $this->ci->input;
        if (!empty($data['id_escale_vente'])) {
            return '';
        }

        $kind = $this->escale_form_kind();
        $nbr = (int) $input->post('nombretransite');
        if ($kind === 'fid' || $nbr < 2) {
            $fidNbr = (int) $input->post('nombretransitefid');
            if ($fidNbr >= 2 || ($kind === 'fid' && $nbr < 2)) {
                $nbr = $fidNbr;
                $kind = 'fid';
            }
        }
        if ($kind === 'cf' || ($nbr < 2 && $this->is_conf_sale_request())) {
            $cfNbr = (int) $input->post('nombretransitecf');
            if ($cfNbr >= 2 || $kind === 'cf') {
                if ($cfNbr >= 2) {
                    $nbr = $cfNbr;
                }
                $kind = 'cf';
            }
        }

        // Vente directe (ou sans multi-transit).
        if ($nbr < 2) {
            $id = $this->post_escale_field('id_escale_vente', '', $kind);
            if ($id !== false && $id !== null && $id !== '' && (int) $id > 0) {
                return '';
            }
            return null;
        }

        // Transit : escale uniquement sur la dernière correspondance (trN).
        $suffix = '_tr' . $nbr;
        $idLast = $this->post_escale_field('id_escale_vente', $suffix, $kind);
        if ($idLast === false || $idLast === null || $idLast === '' || (int) $idLast <= 0) {
            return null;
        }

        $codePro = isset($data['code_pro']) ? trim((string) $data['code_pro']) : '';
        $lastCode = $this->escale_last_leg_code_pro($nbr, $kind);
        if ($codePro === '' || $lastCode === '' || $codePro !== $lastCode) {
            return null;
        }

        return $suffix;
    }

    /**
     * Enrichit $data avec id/code/nom/prix escale si la requête est une vente escale.
     * Escales : pas de quartier → quart forcé vide.
     *
     * @param array $data
     * @return array
     */
    public function enrich_passager_escale(array $data)
    {
        $suffix = $this->escale_request_suffix_for_passager($data);
        if ($suffix === null) {
            return $data;
        }

        $kind = $this->escale_form_kind();
        $id = !empty($data['id_escale_vente'])
            ? (int) $data['id_escale_vente']
            : (int) $this->post_escale_field('id_escale_vente', $suffix, $kind);

        $fields = $this->escale_passager_fields($id);
        if (empty($fields)) {
            // Repli POST si l'id n'est plus actif / introuvable.
            $code = $this->post_escale_field('code_gadest_vente', $suffix, $kind);
            $nom = $this->post_escale_field('nom_dest_vente', $suffix, $kind);
            if (($code === false || $code === null || $code === '') && ($nom === false || $nom === null || $nom === '')) {
                return $data;
            }
            $data['id_escale_vente'] = $id > 0 ? $id : null;
            if ($code !== false && $code !== null && $code !== '') {
                $data['code_gadest_vente'] = $code;
            }
            if ($nom !== false && $nom !== null && $nom !== '') {
                $data['nom_dest_vente'] = $nom;
            }
            // Pas de quartier sur une vente escale.
            $data['quart'] = null;
            return $data;
        }

        // Sécurité : l'escale doit appartenir à la ligne du programme de ce passager.
        if (!empty($data['code_pro'])) {
            $ligneProg = $this->ligne_of_programme($data['code_pro']);
            $rowEsc = $this->escale_row_by_id($fields['id_escale_vente']);
            if ($ligneProg !== '' && $rowEsc && (string) $rowEsc->id_lignes !== $ligneProg) {
                return $data;
            }
        }

        $data['id_escale_vente'] = $fields['id_escale_vente'];
        $data['code_gadest_vente'] = $fields['code_gadest_vente'];
        $data['nom_dest_vente'] = $fields['nom_dest_vente'];
        // Autre vente (chef / FI) : conserver le prix saisi, y compris 0 = gratuit.
        // Vente guichet classique : le tarif catalogue de l'escale reste la référence.
        $isAutreVenteFi = false;
        if (isset($this->ci->router)
            && strtolower((string) $this->ci->router->fetch_method()) === 'addpassagerfi'
        ) {
            $isAutreVenteFi = true;
        } elseif ($this->is_fid_sale_request()) {
            $isAutreVenteFi = true;
        }
        if (!$isAutreVenteFi && isset($fields['prixvente']) && array_key_exists('prixvente', $data)) {
            $data['prixvente'] = $fields['prixvente'];
        }
        // Escales sans quartier.
        $data['quart'] = null;

        return $data;
    }

    /**
     * Vérifie qu'un siège peut être vendu (source de vérité P0 — API unique avec siege_vendable).
     *
     * Options :
     * - lock (bool) : SELECT … FOR UPDATE dans une transaction ouverte
     * - preflight (bool) : lecture seule, sans verrou
     * - skip_blocked (bool) : ne pas tester programme_siege_bloque (trous dans l'intervalle)
     * - skip_quota (bool) : ne pas tester intervalle1/intervalle2
     * - skip_tampon (bool) : ne pas tester tampon_siege
     * - allow_tampon (bool) : autoriser le tampon en cours (finalisation vente)
     *
     * @param string $code_progr
     * @param int $num_siege
     * @param array $opts
     * @return array{ok:bool, code:string, reason:string}
     */
    public function assert_siege_vendable($code_progr, $num_siege, array $opts = array())
    {
        $code = trim((string) $code_progr);
        $num = (int) $num_siege;
        $lock = !empty($opts['lock']);
        $skipBlocked = !empty($opts['skip_blocked']);
        $skipQuota = !empty($opts['skip_quota']);
        $skipTampon = !empty($opts['skip_tampon']);
        $allowTampon = !empty($opts['allow_tampon']);

        if ($num <= 0) {
            return array('ok' => true, 'code' => 'no_seat', 'reason' => '');
        }
        if ($code === '') {
            return array('ok' => false, 'code' => 'invalid', 'reason' => 'Programme manquant.');
        }

        if (!isset($this->ci->m_programme)) {
            $this->ci->load->model('Programme_model', 'm_programme');
        }

        if (!$skipBlocked) {
            $motif = $this->ci->m_programme->motif_blocage_vente($code, $num);
            if ($motif) {
                return array(
                    'ok' => false,
                    'code' => 'blocked',
                    'reason' => $motif['reason'],
                );
            }
        }

        $quota = $this->ci->db->query(
            "SELECT intervalle1, intervalle2 FROM programme WHERE code_progr = ? LIMIT 1",
            array($code)
        )->row();
        if (!$quota) {
            return array('ok' => false, 'code' => 'invalid', 'reason' => 'Programme introuvable.');
        }

        $d = (int) $quota->intervalle1;
        $f = (int) $quota->intervalle2;
        if (!$skipQuota && ($d <= 0 || $f <= 0 || $num < $d || $num > $f)) {
            return array(
                'ok' => false,
                'code' => 'hors_quota',
                'reason' => 'Le siège ' . $num . ' est hors du quota autorisé (' . $d . '–' . $f . ').',
            );
        }

        if (!isset($this->ci->m_programme_reconduction)) {
            $this->ci->load->model('Programme_reconduction_model', 'm_programme_reconduction');
        }
        if (!$this->ci->m_programme_reconduction->siege_vendable($code, $num)) {
            return array(
                'ok' => false,
                'code' => 'reconduction',
                'reason' => 'Ce siège n\'est pas vendable sur ce programme (reconduction).',
            );
        }

        if (!isset($this->ci->m_programme_correspondance)) {
            $this->ci->load->model('Programme_correspondance_model', 'm_programme_correspondance');
        }

        $stockCodes = $this->ci->m_programme->codes_siege_stock($code);
        if ($lock) {
            $this->_lock_programme_row($code);
            $this->_lock_siege_stock($stockCodes, $num);
        }

        if ($this->_siege_actif_occupe($code, $num, $stockCodes, false)) {
            return array(
                'ok' => false,
                'code' => 'occupied',
                'reason' => 'Le siège ' . $num . ' est déjà vendu.',
            );
        }

        $tamponFail = $this->_assert_tampon_libre($code, $num, $skipTampon, $allowTampon);
        if ($tamponFail !== null) {
            return $tamponFail;
        }

        return array('ok' => true, 'code' => 'ok', 'reason' => '');
    }

    /**
     * @param string $code_progr
     * @param int $num
     * @param bool $skipTampon
     * @param bool $allowTampon
     * @return array|null
     */
    protected function _assert_tampon_libre($code_progr, $num, $skipTampon, $allowTampon)
    {
        if ($skipTampon || $allowTampon) {
            return null;
        }
        if (!isset($this->ci->m_tampon_siege)) {
            $this->ci->load->model('Tampon_siege_model', 'm_tampon_siege');
        }
        if (!isset($this->ci->m_programme)) {
            $this->ci->load->model('Programme_model', 'm_programme');
        }
        $stockCodes = $this->ci->m_programme->codes_siege_stock($code_progr);
        if ($this->ci->m_tampon_siege->siege_en_tampon($stockCodes, (int) $num)) {
            return array(
                'ok' => false,
                'code' => 'tampon',
                'reason' => 'Le siège ' . (int) $num . ' est en cours de réservation sur un autre guichet.',
            );
        }
        return null;
    }

    /**
     * API unique « siège vendable » (UI + vente).
     * Alias documenté de etat_siege_vente / assert_siege_vendable.
     *
     * @param string $code_progr
     * @param int $num_siege
     * @param array $opts
     * @return array{ok:bool,libre:bool,occupe:bool,bloque:bool,hors_quota:bool,tampon:bool,code:string,reason:string,code_pro:string,num_siege_categorie:int}
     */
    public function siege_vendable($code_progr, $num_siege, array $opts = array())
    {
        return $this->etat_siege_vente($code_progr, $num_siege, $opts);
    }

    /**
     * État structuré d'un siège pour l'UI (siegepassager, verifiersiege).
     *
     * @param string $code_progr
     * @param int $num_siege
     * @param array $opts options assert_siege_vendable
     * @return array{ok:bool,libre:bool,occupe:bool,bloque:bool,hors_quota:bool,tampon:bool,code:string,reason:string,code_pro:string,num_siege_categorie:int}
     */
    public function etat_siege_vente($code_progr, $num_siege, array $opts = array())
    {
        $code = trim((string) $code_progr);
        $num = (int) $num_siege;
        $defaults = array('preflight' => true);
        $assert = $this->assert_siege_vendable($code, $num, array_merge($defaults, $opts));
        $ref = isset($assert['code']) ? (string) $assert['code'] : 'invalid';

        $etat = array(
            'ok' => !empty($assert['ok']),
            'libre' => !empty($assert['ok']),
            'occupe' => ($ref === 'occupied'),
            'bloque' => ($ref === 'blocked'),
            'hors_quota' => ($ref === 'hors_quota'),
            'tampon' => ($ref === 'tampon'),
            'reconduction' => ($ref === 'reconduction'),
            'miroir' => ($ref === 'miroir'),
            'code' => $ref,
            'reason' => isset($assert['reason']) ? (string) $assert['reason'] : '',
            'code_pro' => $code,
            'num_siege_categorie' => $num,
        );
        if ($etat['bloque']) {
            $etat['siege_bloque'] = 1;
        }
        return $etat;
    }

    /**
     * Payload JSON siegepassager (toujours un objet, champs legacy + structurés).
     *
     * @param string $code_progr
     * @param int $num_siege
     * @param array $opts
     * @return object
     */
    public function siegepassager_payload($code_progr, $num_siege, array $opts = array())
    {
        return (object) $this->siege_vendable($code_progr, $num_siege, $opts);
    }

    /**
     * Plusieurs paires programme/siège vendables ?
     *
     * @param array<int,array{0:string,1:int|string}> $pairs
     * @param array $opts
     * @return bool
     */
    public function sieges_sont_vendables(array $pairs, array $opts = array())
    {
        foreach ($pairs as $pair) {
            if (!is_array($pair) || count($pair) < 2) {
                return false;
            }
            $assert = $this->assert_siege_vendable($pair[0], (int) $pair[1], array_merge(
                array('preflight' => true),
                $opts
            ));
            if (empty($assert['ok'])) {
                return false;
            }
        }
        return true;
    }

    /**
     * Compatibilité addpassager : retourne un objet si le siège n'est PAS vendable, null si libre.
     *
     * @param string $code_progr
     * @param int|string $num_siege
     * @return object|null
     */
    public function occupe_legacy_row($code_progr, $num_siege)
    {
        $etat = $this->etat_siege_vente($code_progr, (int) $num_siege);
        if (!empty($etat['ok'])) {
            return null;
        }

        $row = (object) $etat;
        $row->siege_refus_code = $etat['code'];
        $row->siege_refus_reason = $etat['reason'];
        return $row;
    }

    /**
     * @param string[] $codes
     * @param int $num
     */
    protected function _lock_siege_stock(array $codes, $num)
    {
        $num = (int) $num;
        if ($num <= 0 || empty($codes)) {
            return;
        }
        $in = $this->_sql_in_codes($codes);
        $this->ci->db->query(
            "SELECT code_passager FROM passager
             WHERE code_pro IN ({$in})
               AND num_siege_categorie = ?
               AND actif_pas = 0
             FOR UPDATE",
            array($num)
        );
    }

    /**
     * @param string $code_progr
     */
    protected function _lock_programme_row($code_progr)
    {
        $code = trim((string) $code_progr);
        if ($code === '') {
            return;
        }
        $this->ci->db->query(
            "SELECT code_progr FROM programme WHERE code_progr = ? FOR UPDATE",
            array($code)
        );
    }

    /**
     * @param string $code_progr
     * @param int $num
     * @param string[] $stockCodes
     * @param bool $lock
     */
    protected function _siege_actif_occupe($code_progr, $num, array $stockCodes, $lock = false)
    {
        $num = (int) $num;
        if ($num <= 0) {
            return false;
        }
        $codes = !empty($stockCodes) ? $stockCodes : array(trim((string) $code_progr));
        $in = $this->_sql_in_codes($codes);
        $sql = "SELECT 1 AS o FROM passager
                WHERE code_pro IN ({$in})
                  AND num_siege_categorie = ?
                  AND actif_pas = 0
                LIMIT 1";
        if ($lock) {
            $sql = "SELECT code_passager FROM passager
                    WHERE code_pro IN ({$in})
                      AND num_siege_categorie = ?
                      AND actif_pas = 0
                    LIMIT 1 FOR UPDATE";
        }
        $row = $this->ci->db->query($sql, array($num))->row();
        return ($row !== null);
    }

    /**
     * @param string[] $codes
     * @return string
     */
    protected function _sql_in_codes(array $codes)
    {
        $esc = array();
        foreach ($codes as $c) {
            $c = trim((string) $c);
            if ($c !== '') {
                $esc[] = $this->ci->db->escape($c);
            }
        }
        return !empty($esc) ? implode(',', $esc) : "''";
    }

    /**
     * Détecte une violation d'unicité siège après INSERT.
     *
     * @return bool
     */
    public function insert_failed_duplicate_siege()
    {
        $err = $this->ci->db->error();
        if (!empty($err['code']) && (int) $err['code'] === 1062) {
            return true;
        }
        $msg = isset($err['message']) ? (string) $err['message'] : '';
        return (stripos($msg, 'uq_passager_siege_actif') !== false
            || stripos($msg, 'Duplicate entry') !== false);
    }
}
