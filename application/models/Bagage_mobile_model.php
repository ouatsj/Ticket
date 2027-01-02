<?php defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Sessions de l'application Android agent bagage.
 * Tables dédiées : aucun mélange avec les jetons convoyeur.
 */
class Bagage_mobile_model extends CI_Model
{
    const JETON_DUREE_JOURS = 7;

    public function __construct()
    {
        parent::__construct();
        $this->load->helper(array('bagage_mobile', 'passwordhash'));
    }

    protected function _now()
    {
        $row = $this->db->query('SELECT NOW() AS n')->row();

        return $row && !empty($row->n) ? (string) $row->n : date('Y-m-d H:i:s');
    }

    protected function _expire_le()
    {
        $row = $this->db->query(
            'SELECT DATE_ADD(NOW(), INTERVAL ' . (int) self::JETON_DUREE_JOURS . ' DAY) AS n'
        )->row();

        return $row && !empty($row->n)
            ? (string) $row->n
            : date('Y-m-d H:i:s', time() + self::JETON_DUREE_JOURS * 86400);
    }

    public function compte_par_username($username)
    {
        $this->load->model('Compte_user_model', 'm_compte_user');
        $rows = $this->m_compte_user->find_all_by_username($username);
        if ($rows === false) {
            return false;
        }

        return is_array($rows) ? $rows : array();
    }

    public function attributions_role12($cpuser_id)
    {
        return $this->db->query(
            "SELECT ar.roleattribut, ul.guser AS idengare, g.garenom, e.ekey, e.id_entreprise, e.nom_entreprise
             FROM attributions_role ar
             JOIN user_login ul ON ar.idgestcompte = ul.uid_login
             JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
             JOIN utilisateurs u ON cu.userlog_id = u.uid
             JOIN entreprise e ON u.cle_comp = e.ekey
             JOIN gares g ON ul.guser = g.idengare
             WHERE cu.cpuser_id = ?
               AND ar.userole = ?
               AND ar.activer_role = 0
               AND ul.comptactif = 0
             ORDER BY g.garenom, ul.guser",
            array((int) $cpuser_id, (int) BAGAGE_MOBILE_ROLE)
        )->result();
    }

    public function gares_avec_sousgares($cpuser_id)
    {
        $this->load->model('Sous_gare_model', 'm_sousgare');
        $out = array();
        foreach ($this->attributions_role12($cpuser_id) as $row) {
            $sous = array();
            $liste = $this->m_sousgare->get((int) $row->id_entreprise, $row->idengare);
            if (is_array($liste)) {
                foreach ($liste as $sg) {
                    $sous[] = array(
                        'idsousgare' => (int) $sg->idsousgare,
                        'nomsousgare' => (string) $sg->nomsousgare,
                    );
                }
            }
            $out[] = array(
                'idengare' => (string) $row->idengare,
                'garenom' => (string) $row->garenom,
                'roleattribut' => (int) $row->roleattribut,
                'sousgares' => $sous,
            );
        }

        return $out;
    }

    public function terminal_pour_appareil($ekey, $device_id, $cpuser_id)
    {
        $device_id = substr(trim((string) $device_id), 0, 80);
        $row = $this->db->query(
            'SELECT * FROM bagage_terminaux WHERE ekey = ? AND device_id = ? LIMIT 1',
            array((int) $ekey, $device_id)
        )->row();
        if ($row) {
            $this->db->update(
                'bagage_terminaux',
                array('dernier_cpuser' => (int) $cpuser_id),
                array('id_terminal' => (int) $row->id_terminal)
            );

            return $this->terminal((int) $row->id_terminal);
        }

        $this->db->insert('bagage_terminaux', array(
            'ekey' => (int) $ekey,
            'device_id' => $device_id,
            'code_terminal' => 'BTMP' . substr(md5($device_id . microtime(true)), 0, 6),
            'actif' => 1,
            'dernier_cpuser' => (int) $cpuser_id,
            'created_at' => $this->_now(),
        ));
        $id = (int) $this->db->insert_id();
        $this->db->update(
            'bagage_terminaux',
            array('code_terminal' => sprintf('B%03d', $id)),
            array('id_terminal' => $id)
        );

        return $this->terminal($id);
    }

    public function terminal($id_terminal)
    {
        return $this->db->query(
            'SELECT * FROM bagage_terminaux WHERE id_terminal = ? LIMIT 1',
            array((int) $id_terminal)
        )->row();
    }

    public function emettre_jeton($cpuser_id, $id_terminal)
    {
        $this->db->update(
            'bagage_jetons',
            array('revoque' => 1),
            array(
                'cpuser_id' => (int) $cpuser_id,
                'id_terminal' => (int) $id_terminal,
                'revoque' => 0,
            )
        );

        $plain = bin2hex(random_bytes(32));
        $expire = $this->_expire_le();
        $this->db->insert('bagage_jetons', array(
            'cpuser_id' => (int) $cpuser_id,
            'id_terminal' => (int) $id_terminal,
            'token_hash' => hash('sha256', $plain),
            'expire_le' => $expire,
            'revoque' => 0,
            'created_at' => $this->_now(),
        ));

        return array(
            'jeton' => $plain,
            'expire_le' => date('c', strtotime($expire)),
            'id_jeton' => (int) $this->db->insert_id(),
        );
    }

    public function jeton_valide($plain)
    {
        if (!is_string($plain) || strlen($plain) !== 64) {
            return null;
        }

        return $this->db->query(
            "SELECT j.id AS id_jeton, j.cpuser_id, j.id_terminal, j.expire_le,
                    j.idgare, j.idsousgare, j.roleattribut,
                    cu.username, cu.activer, u.first_name, u.last_name, u.cle_comp AS ekey,
                    t.actif AS terminal_actif, t.code_terminal, t.device_id
             FROM bagage_jetons j
             JOIN compte_user cu ON cu.cpuser_id = j.cpuser_id
             JOIN utilisateurs u ON u.uid = cu.userlog_id
             JOIN bagage_terminaux t ON t.id_terminal = j.id_terminal
             WHERE j.token_hash = ?
               AND j.revoque = 0
               AND j.expire_le > NOW()
             LIMIT 1",
            array(hash('sha256', $plain))
        )->row();
    }

    public function choisir_gare($id_jeton, $cpuser_id, $idengare, $idsousgare)
    {
        $attrs = $this->attributions_role12($cpuser_id);
        $roleattribut = 0;
        $ekey = 0;
        $id_entreprise = 0;
        $garenom = '';
        foreach ($attrs as $row) {
            if ((string) $row->idengare === (string) $idengare) {
                $roleattribut = (int) $row->roleattribut;
                $ekey = (int) $row->ekey;
                $id_entreprise = (int) $row->id_entreprise;
                $garenom = (string) $row->garenom;
                break;
            }
        }
        if ($roleattribut <= 0) {
            return array('ok' => false, 'erreur' => 'Cette gare n\'est pas affectée à votre compte bagage.');
        }

        $this->load->model('Sous_gare_model', 'm_sousgare');
        $sg = $this->m_sousgare->get($id_entreprise, $idengare, (int) $idsousgare);
        if (!$sg) {
            return array('ok' => false, 'erreur' => 'Sous-gare introuvable pour cette gare.');
        }

        $this->db->update(
            'bagage_jetons',
            array(
                'idgare' => (string) $idengare,
                'idsousgare' => (int) $idsousgare,
                'roleattribut' => $roleattribut,
            ),
            array('id' => (int) $id_jeton, 'cpuser_id' => (int) $cpuser_id, 'revoque' => 0)
        );

        return array(
            'ok' => true,
            'gare' => array(
                'ekey' => $ekey,
                'idengare' => (string) $idengare,
                'garenom' => $garenom,
                'idsousgare' => (int) $idsousgare,
                'nomsousgare' => (string) $sg->nomsousgare,
                'roleattribut' => $roleattribut,
            ),
        );
    }

    public function revoquer_jeton($id_jeton)
    {
        $this->db->update('bagage_jetons', array('revoque' => 1), array('id' => (int) $id_jeton));
    }

    public function accueil($session)
    {
        $this->load->model('Bagage_model', 'm_bagage');
        $ekey = (int) $session->ekey;
        $ra = (int) $session->roleattribut;
        $gare = (string) $session->idgare;

        $solde = $this->m_bagage->compteur($ekey, $ra, $gare);
        $precedent = $this->m_bagage->compteurcd($ekey, $ra, $gare);
        $arret = bagage_mobile_arret_status($ra, $gare, (int) $session->cpuser_id);
        $bloque_jours = !empty($precedent);
        $facturation = empty($arret['blocked']) && empty($arret['only_compte']) && !$bloque_jours;

        $this->load->model('Sous_gare_model', 'm_sousgare');
        $sg = $this->m_sousgare->sget($ekey, $gare, (int) $session->idsousgare);

        return array(
            'agent' => array(
                'nom' => trim($session->first_name . ' ' . $session->last_name),
                'username' => (string) $session->username,
                'cpuser_id' => (int) $session->cpuser_id,
                'roleattribut' => $ra,
            ),
            'terminal' => array(
                'code' => (string) $session->code_terminal,
            ),
            'gare' => array(
                'ekey' => $ekey,
                'idengare' => $gare,
                'garenom' => $sg && !empty($sg->garenom) ? (string) $sg->garenom : $gare,
                'idsousgare' => (int) $session->idsousgare,
                'nomsousgare' => $sg && !empty($sg->nomsousgare) ? (string) $sg->nomsousgare : '',
            ),
            'recette_bagage' => bagage_mobile_montant($solde),
            'jours_precedents_non_arretes' => $bloque_jours,
            'arret' => array(
                'blocked' => !empty($arret['blocked']),
                'only_compte' => !empty($arret['only_compte']),
                'grace' => !empty($arret['grace']),
                'reason' => isset($arret['reason']) ? (string) $arret['reason'] : '',
                'code' => isset($arret['code']) ? (string) $arret['code'] : 'ok',
                'warnings' => isset($arret['warnings']) && is_array($arret['warnings']) ? $arret['warnings'] : array(),
            ),
            'facturation_autorisee' => $facturation,
        );
    }

    public function types_bagage()
    {
        return array('Colis', 'Carton', 'Sac', 'Moto', 'Velo', 'Demenagement');
    }

    public function facturation_autorisee($session)
    {
        $acc = $this->accueil($session);

        return !empty($acc['facturation_autorisee']);
    }

    public function motif_blocage($session)
    {
        $acc = $this->accueil($session);
        if (!empty($acc['facturation_autorisee'])) {
            return '';
        }
        if (!empty($acc['jours_precedents_non_arretes'])) {
            return 'Des bagages des jours précédents ne sont pas arrêtés.';
        }
        $reason = isset($acc['arret']['reason']) ? trim((string) $acc['arret']['reason']) : '';

        return $reason !== '' ? $reason : 'Facturation bloquée. Faites l\'arrêt de compte.';
    }

    protected function _today()
    {
        return mdate('%Y-%m-%d', now('UTC'));
    }

    protected function _entreprise($ekey)
    {
        $this->load->model('Entreprises_model', 'm_entreprises');

        return $this->m_entreprises->get_key($ekey);
    }

    public function catalogue($session)
    {
        $this->load->model('Lignes_model', 'm_lignes');
        $ent = $this->_entreprise($session->ekey);
        $lignes = array();
        if ($ent) {
            foreach ($this->m_lignes->get((int) $ent->id_entreprise, $session->idgare) as $lg) {
                if (!$this->m_lignes->is_active_row($lg)) {
                    continue;
                }
                $lignes[] = array(
                    'ident_ligne' => (string) $lg->ident_ligne,
                    'nom_ligne' => (string) $lg->nom_ligne,
                    'code_gadest' => (string) $lg->code_gadest,
                    'idgaresdest' => isset($lg->idgaresdest) ? (string) $lg->idgaresdest : '',
                    'nom_gadest' => isset($lg->nom_gadest) ? (string) $lg->nom_gadest : '',
                    'compagnie' => !empty($lg->nom_compagnie_arrivee) ? (string) $lg->nom_compagnie_arrivee : (string) $lg->nom_compagnie,
                    'id_compaga' => isset($lg->id_compaga) ? (int) $lg->id_compaga : 0,
                );
            }
        }

        return array(
            'types' => $this->types_bagage(),
            'lignes' => $lignes,
        );
    }

    public function quartiers($session, $ident_ligne)
    {
        $this->load->model('Quartier_model', 'm_quartier');
        $out = array();
        $rows = $this->m_quartier->qartligne($session->ekey, $ident_ligne);
        if (is_array($rows)) {
            foreach ($rows as $q) {
                $out[] = array('nom_quartier' => (string) $q->nom_quartier);
            }
        }

        return $out;
    }

    public function client_par_contact($contact)
    {
        $this->load->model('Client_model', 'm_client');
        $row = $this->m_client->infocl($contact);
        if (!$row) {
            $row = $this->m_client->infocl_digits($contact);
        }
        if (!$row) {
            return null;
        }

        return array(
            'id_client' => (int) $row->id_client,
            'nom_client' => (string) $row->nom_client,
            'prenom_client' => (string) $row->prenom_client,
            'contact_client' => (string) $row->contact_client,
            'num_CNIB' => isset($row->num_CNIB) ? (string) $row->num_CNIB : '',
            'date_delivre' => isset($row->date_delivre) ? (string) $row->date_delivre : '',
            'lieu_delivre' => isset($row->lieu_delivre) ? (string) $row->lieu_delivre : '',
        );
    }

    public function ticket($session, $code)
    {
        $code = trim((string) $code);
        if ($code === '') {
            return array('ok' => false, 'erreur' => 'Saisissez le code du ticket.');
        }
        $this->load->model('Passager_model', 'm_passager');
        $row = $this->m_passager->verifcodbag($session->ekey, $code, $session->idgare, $session->idsousgare);
        if (!$row) {
            return array('ok' => false, 'erreur' => 'Ticket introuvable pour cette gare.');
        }

        $tampon = isset($row->tamponcodtr) ? (string) $row->tamponcodtr : '';
        $legs = $tampon !== '' ? $this->m_passager->verifcodbagt($session->ekey, $tampon) : array();
        if (!is_array($legs)) {
            $legs = array();
        }
        $choisi = null;
        if (count($legs) === 1) {
            $choisi = $legs[0];
        } elseif (count($legs) > 1) {
            $legs2 = $this->m_passager->verifcodbagt2($session->ekey, $tampon);
            if (is_array($legs2) && count($legs2) > 0) {
                $choisi = $legs2[count($legs2) - 1];
            } else {
                $choisi = $legs[count($legs) - 1];
            }
        }
        if (!$choisi) {
            $choisi = $row;
        }

        $ident = isset($choisi->ident_ligne) ? (string) $choisi->ident_ligne : '';
        $dest = isset($choisi->idgaresdest) ? (string) $choisi->idgaresdest : '';

        return array(
            'ok' => true,
            'ticket' => array(
                'code_ticket' => (string) $row->code_ticket,
                'code_passager' => (string) $row->code_passager,
                'tamponcodtr' => $tampon,
                'id_client' => (int) $row->id_client_pass,
                'nom_client' => (string) $row->nom_client,
                'prenom_client' => (string) $row->prenom_client,
                'contact_client' => (string) $row->contact_client,
                'siege' => (string) $row->num_siege_categorie,
                'programme' => (string) $row->code_pro,
                'bus' => isset($row->depart_code) ? (string) $row->depart_code : '',
                'heure' => isset($row->heure) ? (string) $row->heure : '',
                'destination' => isset($row->nom_gadest) ? (string) $row->nom_gadest : '',
                'quartier' => isset($choisi->quart) ? (string) $choisi->quart : (isset($row->quart) ? (string) $row->quart : ''),
                'ident_ligne' => $ident,
                'idgaresdest' => $dest,
                'id_compaga' => isset($row->id_compaga) ? (int) $row->id_compaga : 0,
                'lignespasses' => $ident !== '' ? $ident . '/' . $dest : '',
            ),
        );
    }

    protected function _nombre($n)
    {
        $n = trim((string) $n);
        if ($n === '' || $n === '0' || $n === '-1') {
            return 1;
        }

        return max(1, (int) $n);
    }

    protected function _types($brut)
    {
        $ok = $this->types_bagage();
        $vals = array();
        if (is_string($brut)) {
            $brut = preg_split('/\s*,\s*/', $brut);
        }
        if (!is_array($brut)) {
            return '';
        }
        foreach ($brut as $v) {
            $v = trim((string) $v);
            if ($v !== '' && in_array($v, $ok, true) && !in_array($v, $vals, true)) {
                $vals[] = $v;
            }
        }

        return implode(',', $vals);
    }

    protected function _code_gare($gid)
    {
        $row = $this->db->query('SELECT codegares FROM gares WHERE idengare = ? LIMIT 1', array($gid))->row();

        return $row ? (string) $row->codegares : '';
    }

    protected function _dest_depuis_ligne($ident_ligne)
    {
        $ident_ligne = (string) $ident_ligne;
        $pos = strpos($ident_ligne, '-');
        $code_dest = $pos === false ? '' : substr($ident_ligne, $pos + 1);
        $argde = '';
        if ($code_dest !== '') {
            $dest = $this->db->query(
                'SELECT idgaresdest, id_compaga FROM gare_dest WHERE code_gadest = ? LIMIT 1',
                array($code_dest)
            )->row();
            if ($dest) {
                $argde = (string) $dest->idgaresdest;
            }
        }

        return array('code_dest' => $code_dest, 'gidarr' => $argde);
    }

    protected function _sousgare_arrivee($gidarr, $quartier)
    {
        if ($gidarr === '' || $quartier === null || $quartier === '') {
            return 0;
        }
        $row = $this->db->query(
            'SELECT idsousgare FROM sousgare WHERE gareprinceid = ? AND nomsousgare = ? LIMIT 1',
            array($gidarr, $quartier)
        )->row();

        return $row ? (int) $row->idsousgare : 0;
    }

    protected function _compagnie_ligne($ident_ligne)
    {
        $row = $this->db->query(
            'SELECT d.id_compaga FROM lignes lg
             JOIN gare_dest d ON lg.gadest_lg = d.code_gadest
             WHERE lg.ident_ligne = ? LIMIT 1',
            array($ident_ligne)
        )->row();

        return $row ? (int) $row->id_compaga : 0;
    }

    protected function _prochaine_couleur($ekey, $id_compaga, $gid)
    {
        $today = $this->_today();
        $dernier = $this->db->query(
            "SELECT b.couleurcarnet FROM bagages b
             INNER JOIN lignes lg ON b.lgidbagage = lg.ident_ligne
             JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
             JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
             JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
             JOIN entreprise e ON c.id_entrep = e.id_entreprise
             WHERE e.ekey = ?
               AND dest.id_compaga = ?
               AND b.idgarebag = ?
               AND b.date_create = ?
             ORDER BY b.lastbag_update DESC LIMIT 1",
            array((int) $ekey, (int) $id_compaga, $gid, $today)
        )->row();
        if (!$dernier || $dernier->couleurcarnet === null || $dernier->couleurcarnet === '') {
            return 'A';
        }
        $suite = array('A' => 'B', 'B' => 'C', 'C' => 'D', 'D' => 'E');
        $c = (string) $dernier->couleurcarnet;

        return isset($suite[$c]) ? $suite[$c] : 'A';
    }

    protected function _depart_courant($session)
    {
        $this->load->model('Sous_gare_model', 'm_sousgare');
        $rows = $this->m_sousgare->getes($session->ekey, $session->idgare, $session->idsousgare);
        if (is_array($rows) && !empty($rows[0])) {
            return $rows[0];
        }

        return $this->m_sousgare->sget($session->ekey, $session->idgare, $session->idsousgare);
    }

    protected function _assurer_client($contact, $nom, $prenom, array $extra = array())
    {
        $this->load->model('Client_model', 'm_client');
        $contact = trim((string) $contact);
        $nom = trim((string) $nom);
        $prenom = trim((string) $prenom);
        if ($contact === '' || $nom === '' || $prenom === '') {
            return array('ok' => false, 'erreur' => 'Contact, nom et prénom du client sont obligatoires.');
        }
        $exist = $this->m_client->infocl($contact);
        $today = mdate('%Y/%m/%d', now('UTC'));
        if ($exist) {
            $maj = array(
                'nom_client' => $nom,
                'prenom_client' => $prenom,
                'contact_client' => $contact,
                'datedoc' => $today,
            );
            if (isset($extra['num_CNIB'])) {
                $maj['num_CNIB'] = $extra['num_CNIB'];
            }
            if (isset($extra['date_delivre']) && $extra['date_delivre'] !== '') {
                $maj['date_delivre'] = $extra['date_delivre'];
            }
            $this->m_client->update((int) $exist->id_client, $maj);

            return array('ok' => true, 'id_client' => (int) $exist->id_client);
        }
        $crea = array(
            'type_client' => 'Adulte',
            'nom_client' => $nom,
            'prenom_client' => $prenom,
            'contact_client' => $contact,
            'date_delivre' => isset($extra['date_delivre']) && $extra['date_delivre'] !== '' ? $extra['date_delivre'] : $today,
            'datedoc' => $today,
        );
        if (isset($extra['num_CNIB'])) {
            $crea['num_CNIB'] = $extra['num_CNIB'];
        }
        $id = $this->m_client->create($crea);

        return array('ok' => true, 'id_client' => (int) $id);
    }

    protected function _inserer(array $data, $couleur = null)
    {
        $this->load->model('Bagage_model', 'm_bagage');
        $this->m_bagage->create($data);
        if ($couleur !== null) {
            $this->db->query(
                'UPDATE bagages SET couleurcarnet = ? WHERE id_bagage = ?',
                array($couleur, $data['id_bagage'])
            );
        }
        if (function_exists('compte_arret_track_activity')) {
            // cpuser is tracked by the API controller after insert.
        }

        return $data['id_bagage'];
    }

    public function recu($session, $id_bagage)
    {
        $id_bagage = trim((string) $id_bagage);
        if ($id_bagage === '') {
            return null;
        }
        $row = $this->db->query(
            "SELECT bg.*, cl.nom_client, cl.prenom_client, cu.username,
                    gdep.garenom AS nom_depart, garr.garenom AS nom_arrivee,
                    sg.nomsousgare
             FROM bagages bg
             JOIN client cl ON bg.clientbag = cl.id_client
             JOIN attributions_role ar ON bg.idoperabagage = ar.roleattribut
             JOIN user_login ul ON ar.idgestcompte = ul.uid_login
             JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
             LEFT JOIN gares garr ON garr.idengare = bg.gidarrbag
             LEFT JOIN gares gdep ON gdep.idengare = ?
             LEFT JOIN sousgare sg ON sg.idsousgare = bg.idsgarebag
             WHERE BINARY bg.id_bagage = ?
               AND bg.idoperabagage = ?
             LIMIT 1",
            array($session->idgare, $id_bagage, (int) $session->roleattribut)
        )->row();
        if (!$row) {
            return null;
        }
        $comp = '';
        if (!empty($row->gidarrbag)) {
            $c = $this->db->query(
                "SELECT c.nom_compagnie FROM gare_dest d
                 JOIN compagnies c ON d.id_compaga = c.cle_compagnie
                 JOIN entreprise e ON c.id_entrep = e.id_entreprise
                 WHERE e.ekey = ? AND d.idgaresdest = ? LIMIT 1",
                array((int) $session->ekey, $row->gidarrbag)
            )->row();
            if ($c) {
                $comp = (string) $c->nom_compagnie;
            }
        }
        $parts = explode('-', (string) $row->id_bagage);

        return array(
            'id_bagage' => (string) $row->id_bagage,
            'recu' => $parts[0],
            'genre' => (string) $row->genrebagage,
            'codebag' => (string) $row->codebag,
            'nom_client' => (string) $row->nom_client,
            'prenom_client' => (string) $row->prenom_client,
            'contact' => (string) $row->contactexpedi,
            'nombre' => (int) $row->nombrebagage,
            'types' => (string) $row->typebagages,
            'contenu' => (string) $row->contenubagage,
            'valeur' => (float) $row->valeurbagage,
            'prix' => $row->prix_bagage === null ? 0.0 : (float) $row->prix_bagage,
            'date_create' => (string) $row->date_create,
            'quartier' => (string) $row->quartarr_bg,
            'depart' => $row->nom_depart ? (string) $row->nom_depart : (string) $session->idgare,
            'arrivee' => $row->nom_arrivee ? (string) $row->nom_arrivee : (string) $row->gidarrbag,
            'sousgare' => $row->nomsousgare ? (string) $row->nomsousgare : '',
            'compagnie' => $comp,
            'username' => (string) $row->username,
            'couleur' => isset($row->couleurcarnet) ? (string) $row->couleurcarnet : '',
        );
    }

    public function listes($session, $genre = '')
    {
        $today = $this->_today();
        $params = array((int) $session->roleattribut, (int) $session->idsousgare, $today);
        $filtre = '';
        if ($genre !== '') {
            $filtre = ' AND bg.genrebagage = ?';
            $params[] = $genre;
        }
        $rows = $this->db->query(
            "SELECT bg.id_bagage, bg.genrebagage, bg.codebag, bg.nombrebagage, bg.typebagages,
                    bg.prix_bagage, bg.date_create, bg.quartarr_bg, bg.contactexpedi,
                    cl.nom_client, cl.prenom_client
             FROM bagages bg
             JOIN client cl ON bg.clientbag = cl.id_client
             WHERE bg.idoperabagage = ?
               AND bg.idsgarebag = ?
               AND bg.date_create = ?
               AND bg.annulebag = 0
               $filtre
             ORDER BY bg.lastbag_update DESC",
            $params
        )->result();
        $out = array();
        foreach ($rows as $row) {
            $parts = explode('-', (string) $row->id_bagage);
            $out[] = array(
                'id_bagage' => (string) $row->id_bagage,
                'recu' => $parts[0],
                'genre' => (string) $row->genrebagage,
                'codebag' => (string) $row->codebag,
                'nombre' => (int) $row->nombrebagage,
                'types' => (string) $row->typebagages,
                'prix' => $row->prix_bagage === null ? 0.0 : (float) $row->prix_bagage,
                'client' => trim($row->nom_client . ' ' . $row->prenom_client),
                'contact' => (string) $row->contactexpedi,
                'quartier' => (string) $row->quartarr_bg,
            );
        }

        return $out;
    }

    public function facturer_ticket($session, array $b, $genre)
    {
        $verif = $this->ticket($session, isset($b['code_ticket']) ? $b['code_ticket'] : '');
        if (empty($verif['ok'])) {
            return $verif;
        }
        $t = $verif['ticket'];
        $types = $this->_types(isset($b['types']) ? $b['types'] : array());
        $nature = trim((string) (isset($b['contenu']) ? $b['contenu'] : ''));
        if ($types === '' || $nature === '') {
            return array('ok' => false, 'erreur' => 'Type et contenu du bagage sont obligatoires.');
        }
        if ($genre !== 'save' && (!isset($b['prix']) || $b['prix'] === '')) {
            return array('ok' => false, 'erreur' => 'Le frais bagage est obligatoire.');
        }
        if ($t['lignespasses'] === '' || $t['tamponcodtr'] === '') {
            return array('ok' => false, 'erreur' => 'Ligne du ticket introuvable.');
        }
        $gid = (string) $session->idgare;
        $dest = $this->_dest_depuis_ligne($t['ident_ligne']);
        if ($dest['code_dest'] === '' || $dest['gidarr'] === '' || $gid === $dest['gidarr']) {
            return array('ok' => false, 'erreur' => 'Destination du ticket invalide.');
        }
        $this->load->model('Bagage_model', 'm_bagage');
        $id = $this->m_bagage->next_id_bagage((int) $session->cpuser_id, $this->_code_gare($gid), date('y'));
        if ($id === '') {
            return array('ok' => false, 'erreur' => 'Numéro de reçu impossible.');
        }
        $data = array(
            'id_bagage' => $id,
            'idoperabagage' => (int) $session->roleattribut,
            'lgidbagage' => $gid . '-' . $dest['code_dest'],
            'clientbag' => (int) $t['id_client'],
            'idgarebag' => $gid,
            'idsgarebag' => (int) $session->idsousgare,
            'gidarrbag' => $dest['gidarr'],
            'sgidarrbag' => $this->_sousgare_arrivee($dest['gidarr'], $t['quartier']),
            'quartarr_bg' => $t['quartier'],
            'codebag' => $t['tamponcodtr'],
            'contactexpedi' => $t['contact_client'],
            'genrebagage' => $genre,
            'typebagages' => $types,
            'nombrebagage' => $this->_nombre(isset($b['nombre']) ? $b['nombre'] : 1),
            'contenubagage' => $nature,
            'valeurbagage' => (double) (isset($b['valeur']) ? $b['valeur'] : 0),
            'transistbag' => 'pas_transit',
            'date_create' => $this->_today(),
        );
        $couleur = null;
        if ($genre === 'sans_suivi') {
            $data['prix_bagage'] = (double) $b['prix'];
            $couleur = $this->_prochaine_couleur($session->ekey, $t['id_compaga'], $gid);
        }
        $this->_inserer($data, $couleur);

        return array('ok' => true, 'id_bagage' => $id, 'recu' => $this->recu($session, $id));
    }

    public function facturer_envoi($session, array $b)
    {
        return $this->_facturer_ligne($session, $b, 'suivi', false);
    }

    public function facturer_autre($session, array $b)
    {
        return $this->_facturer_ligne($session, $b, 'sans_suivi', true);
    }

    protected function _facturer_ligne($session, array $b, $genre, $client_expediteur)
    {
        $ident = trim((string) (isset($b['ident_ligne']) ? $b['ident_ligne'] : ''));
        $types = $this->_types(isset($b['types']) ? $b['types'] : array());
        $nature = trim((string) (isset($b['contenu']) ? $b['contenu'] : ''));
        $quartier = trim((string) (isset($b['quartier']) ? $b['quartier'] : ''));
        if ($ident === '' || $types === '' || $nature === '' || !isset($b['prix']) || $b['prix'] === '') {
            return array('ok' => false, 'erreur' => 'Ligne, type, contenu et frais sont obligatoires.');
        }
        $contact = trim((string) (isset($b['contact']) ? $b['contact'] : ''));
        $nom = trim((string) (isset($b['nom']) ? $b['nom'] : ''));
        $prenom = trim((string) (isset($b['prenom']) ? $b['prenom'] : ''));
        $extra = array();
        if ($client_expediteur) {
            if (isset($b['cnib'])) {
                $extra['num_CNIB'] = trim((string) $b['cnib']);
            }
            if (isset($b['date_cnib'])) {
                $extra['date_delivre'] = trim((string) $b['date_cnib']);
            }
        } else {
            $contact_exp = trim((string) (isset($b['contact_expediteur']) ? $b['contact_expediteur'] : ''));
            if ($contact_exp === '') {
                return array('ok' => false, 'erreur' => 'Le contact de l\'expéditeur est obligatoire.');
            }
        }
        $cli = $this->_assurer_client($contact, $nom, $prenom, $extra);
        if (empty($cli['ok'])) {
            return $cli;
        }
        $this->load->model('Lignes_model', 'm_lignes');
        $ent = $this->_entreprise($session->ekey);
        $ligne = null;
        if ($ent) {
            foreach ($this->m_lignes->get((int) $ent->id_entreprise, $session->idgare) as $lg) {
                if ((string) $lg->ident_ligne === $ident) {
                    $ligne = $lg;
                    break;
                }
            }
        }
        if (!$ligne) {
            return array('ok' => false, 'erreur' => 'Cette ligne n\'est pas disponible depuis votre gare.');
        }
        $dest = $this->_dest_depuis_ligne($ident);
        $gidarr = $dest['gidarr'] !== '' ? $dest['gidarr'] : (isset($ligne->idgaresdest) ? (string) $ligne->idgaresdest : '');
        $depart = $this->_depart_courant($session);
        if (!$depart) {
            return array('ok' => false, 'erreur' => 'Gare de départ introuvable.');
        }
        $gid = (string) $session->idgare;
        $this->load->model('Bagage_model', 'm_bagage');
        $id = $this->m_bagage->next_id_bagage((int) $session->cpuser_id, $this->_code_gare($gid), date('y'));
        if ($id === '') {
            return array('ok' => false, 'erreur' => 'Numéro de reçu impossible.');
        }
        $today = $this->_today();
        $passe = $this->db->query(
            'SELECT COUNT(id_bagage) AS n FROM bagages WHERE date_create = ? AND idoperabagage = ?',
            array($today, (int) $session->roleattribut)
        )->row();
        $usen = substr((string) $session->username, 0, 1);
        $cdbag = mdate('%m%d', now('UTC')) . ((int) $passe->n + 1) . $gid . (int) $session->idsousgare . (int) $session->roleattribut . $usen;
        $id_compaga = $this->_compagnie_ligne($ident);
        $couleur = $this->_prochaine_couleur($session->ekey, $id_compaga, $gid);
        $data = array(
            'id_bagage' => $id,
            'idoperabagage' => (int) $session->roleattribut,
            'lgidbagage' => $ident,
            'clientbag' => (int) $cli['id_client'],
            'idgarebag' => (string) $depart->code_gaexp,
            'idsgarebag' => (int) $session->idsousgare,
            'gidarrbag' => $gidarr,
            'sgidarrbag' => $this->_sousgare_arrivee($gidarr, $quartier),
            'quartarr_bg' => $quartier,
            'codebag' => (string) $cdbag,
            'contactexpedi' => $client_expediteur ? $contact : trim((string) $b['contact_expediteur']),
            'genrebagage' => $genre,
            'typebagages' => $types,
            'nombrebagage' => $this->_nombre(isset($b['nombre']) ? $b['nombre'] : 1),
            'contenubagage' => $nature,
            'valeurbagage' => (double) (isset($b['valeur']) ? $b['valeur'] : 0),
            'prix_bagage' => (double) $b['prix'],
            'transistbag' => 'pas_transit',
            'date_create' => $today,
        );
        $this->_inserer($data, $couleur);

        return array('ok' => true, 'id_bagage' => $id, 'recu' => $this->recu($session, $id));
    }

    public function non_envoyes($session)
    {
        $this->load->model('Bagage_model', 'm_bagage');
        $rows = $this->m_bagage->envoi($session->ekey, $session->idgare, $session->idsousgare);
        $out = array();
        if (!is_array($rows)) {
            return $out;
        }
        foreach ($rows as $bg) {
            $out[] = $this->_bagage_envoi($bg, 0);
        }

        return $out;
    }

    public function envoi_recu($session, $code, $ident_ligne)
    {
        $bag = $this->_trouver_bagage_suivi($session, $code);
        if (!$bag) {
            return array('ok' => false, 'erreur' => 'Vérifiez le code du bagage saisi.');
        }
        if ((string) $bag->idsgarebag !== (string) $session->idsousgare) {
            return array('ok' => false, 'erreur' => 'Ce bagage n\'appartient pas à votre sous-gare.');
        }
        if ($ident_ligne !== '' && !$this->_ligne_envoi_ok($session, (string) $bag->lgidbagage, $ident_ligne)) {
            return array('ok' => false, 'erreur' => 'Cette ligne ne correspond pas au bagage.');
        }
        $envoye = $this->_quantite_envoyee($bag->id_bagage, (string) $bag->lgidbagage, '');
        $reste = max(0, (int) $bag->nombrebagage - $envoye);
        if ($reste <= 0 && (int) $bag->envoibag === 1) {
            return array('ok' => false, 'erreur' => 'Tous les colis de ce bagage sont déjà envoyés.');
        }

        return array('ok' => true, 'bagage' => $this->_bagage_envoi($bag, $envoye));
    }

    public function programmes_ligne($session, $ident_ligne, $date)
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return array();
        }
        $ent = $this->_entreprise($session->ekey);
        if (!$ent || !$this->_ligne_gare($session, $ident_ligne)) {
            return array();
        }
        $tim = date('H');
        $dte = ($tim === '00') ? date('01:00', time() - 3600) : date('H:i', time() - 3600);
        $today = mdate('%Y-%m-%d', now());
        $sql = "SELECT pr.code_progr, pr.depart_code, pr.date_progr, lh.id_ligneheure, h.heure, lg.ident_ligne
                FROM ligne_heure lh
                JOIN programme pr ON pr.id_heur = lh.id_ligneheure
                JOIN heures h ON lh.heure_identif = h.id_heure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = ?
                  AND lh.ligne_id = ?
                  AND pr.date_progr >= ?
                  AND pr.date_progr <= DATE_ADD(?, INTERVAL 1 DAY)
                  AND pr.actif_prog = 0
                  AND pr.statut_prog = 'actif'
                  AND lh.actif_lh = 1
                  AND h.h_active = 1";
        $params = array((int) $session->ekey, $ident_ligne, $date, $date);
        if ($date === $today) {
            $sql .= " AND NOT (pr.date_progr = ? AND h.heure < ?)";
            $params[] = $date;
            $params[] = $dte;
        }
        $sql .= " GROUP BY pr.code_progr, pr.depart_code, pr.date_progr, lh.id_ligneheure, h.heure, lg.ident_ligne
                  ORDER BY pr.date_progr ASC, h.heure ASC";
        $rows = $this->db->query($sql, $params)->result();
        $out = array();
        foreach ($rows as $row) {
            $out[] = array(
                'code_progr' => (string) $row->code_progr,
                'depart_code' => isset($row->depart_code) ? (string) $row->depart_code : '',
                'date_progr' => (string) $row->date_progr,
                'id_ligneheure' => (string) $row->id_ligneheure,
                'heure' => (string) $row->heure,
                'ident_ligne' => (string) $row->ident_ligne,
            );
        }

        return $out;
    }

    public function personnel($session, $type)
    {
        $type = trim((string) $type);
        $out = array();
        if ($type === 'chauffeur' || $type === 'convoyeur') {
            $this->load->model('Personnels_model', 'm_personnels');
            $rows = ($type === 'convoyeur')
                ? $this->m_personnels->getconvs($session->ekey, $type)
                : $this->m_personnels->getchs($session->ekey, $type);
            if (is_array($rows)) {
                foreach ($rows as $row) {
                    $nom = trim((string) $row->nomprenom_perso);
                    if ($nom !== '') {
                        $out[] = $nom;
                    }
                }
            }
        } elseif ($type === 'autrepersonnel') {
            $this->load->model('Client_model', 'm_client');
            $rows = $this->m_client->getp();
            if (is_array($rows)) {
                foreach ($rows as $row) {
                    $nom = trim($row->nom_client . ' ' . $row->prenom_client);
                    if ($nom !== '') {
                        $out[] = $nom;
                    }
                }
            }
        } else {
            return array('ok' => false, 'erreur' => 'Type de personnel inconnu.');
        }

        return array('ok' => true, 'personnes' => $out);
    }

    public function enregistrer_envoi($session, array $b)
    {
        $code = trim((string) (isset($b['code']) ? $b['code'] : ''));
        $ident = trim((string) (isset($b['ident_ligne']) ? $b['ident_ligne'] : ''));
        $quartier = trim((string) (isset($b['quartier']) ? $b['quartier'] : ''));
        $code_progr = trim((string) (isset($b['code_progr']) ? $b['code_progr'] : ''));
        $nombre = (int) (isset($b['nombre']) ? $b['nombre'] : 0);
        if ($code === '' || $ident === '' || $code_progr === '') {
            return array('ok' => false, 'erreur' => 'Reçu, ligne et programme sont obligatoires.');
        }
        if ($nombre <= 0) {
            return array('ok' => false, 'erreur' => 'Indiquez le nombre de colis à envoyer.');
        }
        if (!$this->_ligne_gare($session, $ident)) {
            return array('ok' => false, 'erreur' => 'Cette ligne n\'est pas disponible depuis votre gare.');
        }
        $bag = $this->_trouver_bagage_suivi($session, $code);
        if (!$bag) {
            return array('ok' => false, 'erreur' => 'Vérifiez le code du bagage saisi.');
        }
        if ((string) $bag->idsgarebag !== (string) $session->idsousgare) {
            return array('ok' => false, 'erreur' => 'Ce bagage n\'appartient pas à votre sous-gare.');
        }
        if (!$this->_ligne_envoi_ok($session, (string) $bag->lgidbagage, $ident)) {
            return array('ok' => false, 'erreur' => 'Cette ligne ne correspond pas au bagage.');
        }
        $prog = $this->_programme($session, $ident, $code_progr);
        if (!$prog) {
            return array('ok' => false, 'erreur' => 'Programme introuvable pour cette ligne.');
        }
        $deja = $this->_quantite_envoyee($bag->id_bagage, $ident, $code_progr);
        $total = (int) $bag->nombrebagage;
        if ($deja >= $total) {
            return array('ok' => false, 'erreur' => 'Tous les colis de ce bagage sont déjà envoyés.');
        }
        if ($nombre > ($total - $deja)) {
            return array('ok' => false, 'erreur' => 'Il reste ' . ($total - $deja) . ' colis à envoyer.');
        }

        $dest = $this->_dest_depuis_ligne($ident);
        $gidarr = $dest['gidarr'];
        $sgarr = $quartier !== '' ? $this->_sousgare_arrivee($gidarr, $quartier) : 0;

        $this->load->model('Bagage_model', 'm_bagage');
        $this->m_bagage->update($bag->id_bagage, array('envoibag' => 1));
        $this->load->model('Envoibagages_model', 'm_envoibagages');
        $this->m_envoibagages->create(array(
            'identbagas' => $bag->id_bagage,
            'idoperabagageenv' => (int) $session->roleattribut,
            'progidbagageenv' => $code_progr,
            'idgarebagenv' => (string) $session->idgare,
            'idsgarebagenv' => (int) $session->idsousgare,
            'sgidarrbagenv' => $sgarr,
            'gidarrbagenv' => $gidarr,
            'quartarr_bgenv' => $quartier,
            'typebagagesenv' => (string) $bag->typebagages,
            'nombrebagageenv' => $nombre,
            'contenubagageenv' => (string) $bag->contenubagage,
            'date_createenv' => mdate('%Y/%m/%d', now('UTC')),
        ));

        return array(
            'ok' => true,
            'id_bagage' => (string) $bag->id_bagage,
            'reste' => $total - $deja - $nombre,
        );
    }

    public function creer_bordereau($session, array $b)
    {
        $ident = trim((string) (isset($b['ident_ligne']) ? $b['ident_ligne'] : ''));
        $quartier = trim((string) (isset($b['quartier']) ? $b['quartier'] : ''));
        $date = trim((string) (isset($b['date']) ? $b['date'] : ''));
        $code_progr = trim((string) (isset($b['code_progr']) ? $b['code_progr'] : ''));
        $chauffeur = trim((string) (isset($b['chauffeur']) ? $b['chauffeur'] : ''));
        $convoyeur = trim((string) (isset($b['convoyeur']) ? $b['convoyeur'] : ''));
        if ($ident === '' || $date === '' || $code_progr === '' || $chauffeur === '') {
            return array('ok' => false, 'erreur' => 'Ligne, date, programme et chauffeur sont obligatoires.');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return array('ok' => false, 'erreur' => 'Date de départ invalide.');
        }
        if (!$this->_ligne_gare($session, $ident)) {
            return array('ok' => false, 'erreur' => 'Cette ligne n\'est pas disponible depuis votre gare.');
        }
        $prog = $this->_programme($session, $ident, $code_progr);
        if (!$prog) {
            return array('ok' => false, 'erreur' => 'Programme introuvable pour cette ligne.');
        }
        $date = (string) $prog->date_progr;
        $lignes = $this->_lignes_bordereau($session, $code_progr, (string) $prog->id_ligneheure, $date, $quartier);
        if (empty($lignes)) {
            return array('ok' => false, 'erreur' => 'Aucun bagage envoyé pour ce programme.');
        }

        $this->load->model('Bordereaubagage_model', 'm_bordereaubagage');
        $existant = $this->m_bordereaubagage->get($session->ekey, $session->idgare, $session->idsousgare, $code_progr, $date, $quartier);
        $champs = array(
            'idoperbordbag' => (int) $session->roleattribut,
            'idsousgdbordbag' => (int) $session->idsousgare,
            'programmebordbag' => $code_progr,
            'lignebordbag' => $ident,
            'quartierbordbag' => $quartier,
            'datebordbag' => $date,
            'buschauffbordbag' => $chauffeur,
            'busconvoybordbag' => $convoyeur,
        );
        if ($existant === null) {
            $numb = $this->m_bordereaubagage->create($champs);
        } else {
            $this->m_bordereaubagage->update($existant->identbordbag, $champs);
            $numb = $existant->identbordbag;
        }

        return $this->bordereau($session, (string) $numb);
    }

    public function bordereau($session, $id)
    {
        $id = trim((string) $id);
        if ($id === '') {
            return array('ok' => false, 'erreur' => 'Numéro de bordereau obligatoire.');
        }
        $this->load->model('Bordereaubagage_model', 'm_bordereaubagage');
        $row = $this->m_bordereaubagage->getnu($session->ekey, $id);
        if (!$row || (string) $row->idsousgdbordbag !== (string) $session->idsousgare) {
            return array('ok' => false, 'erreur' => 'Bordereau introuvable.');
        }
        $code_exp = isset($row->code_gaexp) ? (string) $row->code_gaexp : (string) $session->idgare;
        $quartier = isset($row->quartierbordbag) ? trim((string) $row->quartierbordbag) : '';
        $lignes = $this->_lignes_bordereau_gid(
            $session,
            $code_exp,
            (string) $row->programmebordbag,
            isset($row->id_heur) ? (string) $row->id_heur : '',
            (string) $row->datebordbag,
            $quartier
        );
        if (empty($lignes) && $code_exp !== (string) $session->idgare) {
            $lignes = $this->_lignes_bordereau(
                $session,
                (string) $row->programmebordbag,
                isset($row->id_heur) ? (string) $row->id_heur : '',
                (string) $row->datebordbag,
                $quartier
            );
        }

        return array('ok' => true, 'bordereau' => $this->_payload_bordereau($session, $row, $lignes, $quartier));
    }

    public function bordereaux($session, $debut = '', $fin = '')
    {
        $this->load->model('Bordereaubagage_model', 'm_bordereaubagage');
        if ($debut !== '' && $fin !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $debut) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fin)) {
            $rows = $this->m_bordereaubagage->gettri($session->ekey, $session->idsousgare, $debut, $fin);
        } else {
            $rows = $this->m_bordereaubagage->gettoday($session->ekey, $session->idgare, $session->idsousgare);
        }
        $out = array();
        if (!is_array($rows)) {
            return $out;
        }
        foreach ($rows as $row) {
            if ((string) $row->idsousgdbordbag !== (string) $session->idsousgare) {
                continue;
            }
            $out[] = array(
                'id' => (string) $row->identbordbag,
                'ligne' => (string) $row->nom_ligne,
                'quartier' => (string) $row->quartierbordbag,
                'depart' => isset($row->dateheure_prog) ? (string) $row->dateheure_prog : '',
                'date' => (string) $row->datebordbag,
                'chauffeur' => (string) $row->buschauffbordbag,
                'convoyeur' => (string) $row->busconvoybordbag,
                'agent' => isset($row->username) ? (string) $row->username : '',
                'code_progr' => (string) $row->programmebordbag,
            );
        }

        return $out;
    }

    protected function _bagage_envoi($bg, $envoye)
    {
        $total = isset($bg->nombrebagage) ? (int) $bg->nombrebagage : 0;
        $envoye = (int) $envoye;

        return array(
            'id_bagage' => (string) $bg->id_bagage,
            'code' => isset($bg->codebag) ? (string) $bg->codebag : '',
            'client' => trim((isset($bg->nom_client) ? $bg->nom_client : '') . ' ' . (isset($bg->prenom_client) ? $bg->prenom_client : '')),
            'contact' => isset($bg->contact_client) ? (string) $bg->contact_client : '',
            'nombre' => $total,
            'envoye' => $envoye,
            'reste' => max(0, $total - $envoye),
            'contenu' => isset($bg->contenubagage) ? (string) $bg->contenubagage : '',
            'types' => isset($bg->typebagages) ? (string) $bg->typebagages : '',
            'ident_ligne' => isset($bg->lgidbagage) ? (string) $bg->lgidbagage : (isset($bg->ident_ligne) ? (string) $bg->ident_ligne : ''),
            'nom_ligne' => isset($bg->nom_ligne) ? (string) $bg->nom_ligne : '',
            'quartier' => isset($bg->quartarr_bg) ? (string) $bg->quartarr_bg : '',
            'prix' => isset($bg->prix_bagage) ? (float) $bg->prix_bagage : 0,
        );
    }

    protected function _trouver_bagage_suivi($session, $code)
    {
        $code = strtoupper(trim((string) $code));
        if ($code === '') {
            return null;
        }
        $candidats = array($code);
        if (strpos($code, '-') === false) {
            $candidats[] = $code . '-' . date('y');
        }
        $this->load->model('Bagage_model', 'm_bagage');
        foreach ($candidats as $essai) {
            $row = $this->db->query(
                "SELECT bg.*, cl.nom_client, cl.prenom_client, cl.contact_client, lg.nom_ligne, lg.ident_ligne
                 FROM bagages bg
                 JOIN client cl ON bg.clientbag = cl.id_client
                 LEFT JOIN lignes lg ON bg.lgidbagage = lg.ident_ligne
                 JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                 JOIN gare_dest dest ON lg.gadest_lg = dest.code_gadest
                 JOIN compagnies c ON dest.id_compaga = c.cle_compagnie
                 JOIN entreprise e ON c.id_entrep = e.id_entreprise
                 WHERE e.ekey = ?
                   AND BINARY bg.id_bagage = ?
                   AND bg.annulebag = 0
                   AND bg.genrebagage = 'suivi'
                 LIMIT 1",
                array((int) $session->ekey, $essai)
            )->row();
            if ($row) {
                return $row;
            }
        }

        return null;
    }

    protected function _ligne_gare($session, $ident_ligne)
    {
        $this->load->model('Lignes_model', 'm_lignes');
        $ent = $this->_entreprise($session->ekey);
        if (!$ent) {
            return false;
        }
        foreach ($this->m_lignes->get((int) $ent->id_entreprise, $session->idgare) as $lg) {
            if ((string) $lg->ident_ligne === (string) $ident_ligne) {
                return true;
            }
        }

        return false;
    }

    protected function _ligne_envoi_ok($session, $ligne_bagage, $ligne_choisie)
    {
        if ((string) $ligne_bagage === (string) $ligne_choisie) {
            return true;
        }
        $this->load->model('Itineraire_model', 'm_itineraire');
        $rows = $this->m_itineraire->sgetitine($session->ekey, $ligne_bagage, $ligne_choisie);

        return is_array($rows) && count($rows) > 0;
    }

    protected function _programme($session, $ident_ligne, $code_progr)
    {
        return $this->db->query(
            "SELECT pr.code_progr, pr.date_progr, pr.id_heur AS id_ligneheure, lh.ligne_id
             FROM programme pr
             JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
             JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
             JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
             JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
             JOIN entreprise e ON c.id_entrep = e.id_entreprise
             WHERE e.ekey = ?
               AND pr.code_progr = ?
               AND lh.ligne_id = ?
             LIMIT 1",
            array((int) $session->ekey, $code_progr, $ident_ligne)
        )->row();
    }

    protected function _quantite_envoyee($id_bagage, $ident_ligne, $code_progr)
    {
        $sql = "SELECT COALESCE(SUM(en.nombrebagageenv), 0) AS nu
                FROM envoibagages en
                JOIN programme pr ON en.progidbagageenv = pr.code_progr
                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                WHERE en.identbagas = ?";
        $params = array($id_bagage);
        if ($ident_ligne !== '') {
            $sql .= " AND lg.ident_ligne = ?";
            $params[] = $ident_ligne;
        }
        if ($code_progr !== '') {
            $sql .= " AND pr.code_progr = ?";
            $params[] = $code_progr;
        }
        $row = $this->db->query($sql, $params)->row();

        return $row ? (int) $row->nu : 0;
    }

    protected function _lignes_bordereau($session, $code_progr, $id_ligneheure, $date, $quartier)
    {
        return $this->_lignes_bordereau_gid($session, (string) $session->idgare, $code_progr, $id_ligneheure, $date, $quartier);
    }

    protected function _lignes_bordereau_gid($session, $gid, $code_progr, $id_ligneheure, $date, $quartier)
    {
        $this->load->model('Envoibagages_model', 'm_envoibagages');
        $this->load->model('Gare_arrivee_model', 'm_gare_arrivee');
        $rows = $this->m_envoibagages->list1(
            $session->ekey,
            $gid,
            $session->idsousgare,
            $code_progr,
            $id_ligneheure,
            $date,
            $quartier
        );
        $out = array();
        if (!is_array($rows)) {
            return $out;
        }
        foreach ($rows as $el) {
            $gareArr = '';
            if (!empty($el->gidarrbag)) {
                $ga = $this->m_gare_arrivee->g($el->gidarrbag);
                $gareArr = ($ga && isset($ga->nom_gaep)) ? (string) $ga->nom_gaep : '';
            }
            $mt = isset($el->prix_bagage) ? (float) $el->prix_bagage : 0.0;
            $out[] = array(
                'num' => isset($el->identbagas) ? str_pad((string) $el->identbagas, 3, '0', STR_PAD_LEFT) : '',
                'code' => isset($el->codebag) ? (string) $el->codebag : '',
                'designation' => trim((isset($el->nombrebagageenv) ? (string) $el->nombrebagageenv : '') . '/' . (isset($el->nombrebagage) ? (string) $el->nombrebagage : '') . ' ' . (isset($el->contenubagageenv) ? (string) $el->contenubagageenv : '')),
                'destinataire' => trim((isset($el->nom_client) ? (string) $el->nom_client : '') . ' ' . (isset($el->prenom_client) ? (string) $el->prenom_client : '') . ' ' . (isset($el->contact_client) ? (string) $el->contact_client : '')),
                'montant' => $mt,
                'dest' => trim($gareArr . ' ' . (isset($el->quartarr_bg) ? (string) $el->quartarr_bg : '')),
            );
        }

        return $out;
    }

    protected function _payload_bordereau($session, $row, array $lignes, $quartier)
    {
        $sg = $this->db->query('SELECT nomsousgare FROM sousgare WHERE idsousgare = ? LIMIT 1', array((int) $session->idsousgare))->row();
        $sgNom = ($sg && isset($sg->nomsousgare)) ? (string) $sg->nomsousgare : '';
        $ligneNom = isset($row->nom_ligne) ? (string) $row->nom_ligne : '';
        $numb = isset($row->identbordbag) ? (string) $row->identbordbag : '';
        $agent = trim($session->first_name . ' ' . $session->last_name);
        if (!empty($row->idoperbordbag)) {
            $this->load->model('Compte_user_model', 'm_compte_user');
            $nam = $this->m_compte_user->cpuseres($row->idoperbordbag);
            if ($nam && isset($nam->first_name)) {
                $agent = trim($nam->first_name . ' ' . $nam->last_name);
            }
        }
        $titre = trim('SUIVI BAGAGES ' . $sgNom . ' ' . $ligneNom . ' ' . $quartier);
        if ($numb !== '') {
            $titre .= ' — N° BORDEREAU ' . $numb;
        }
        if ($agent !== '') {
            $titre .= ' — Agent ' . $agent;
        }
        $total = 0.0;
        foreach ($lignes as $lg) {
            $total += (float) $lg['montant'];
        }
        $dateDep = isset($row->datebordbag) ? trim((string) $row->datebordbag) : '';
        $dateAff = $dateDep;
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $dateDep, $dm)) {
            $dateAff = $dm[3] . '/' . $dm[2] . '/' . $dm[1];
        }
        $heureDep = '';
        $rawHeure = isset($row->dateheure_prog) ? (string) $row->dateheure_prog : '';
        if (preg_match('/(\d{2}:\d{2})/', $rawHeure, $hm)) {
            $heureDep = $hm[1];
        }
        $conv = isset($row->busconvoybordbag) ? trim((string) $row->busconvoybordbag) : '';
        $low = function_exists('mb_strtolower') ? mb_strtolower($conv, 'UTF-8') : strtolower($conv);
        if ($conv === '' || $conv === '0' || in_array($low, array('aucun', 'aucune', 'n/a', '-', '--', 'sans', 'null'), true)) {
            $conv = '';
        }

        return array(
            'id' => $numb,
            'titre' => $titre,
            'depart' => trim($dateAff . ' ' . $heureDep),
            'chauffeur' => isset($row->buschauffbordbag) ? (string) $row->buschauffbordbag : '',
            'convoyeur' => $conv,
            'agent' => $agent,
            'lignes' => $lignes,
            'total' => $total,
        );
    }

    public function compte($session)
    {
        $this->load->model('Bagage_model', 'm_bagage');
        $mono = $this->_mono_sousgare($session->idgare);
        $ekey = (int) $session->ekey;
        $ra = (int) $session->roleattribut;
        $gare = (string) $session->idgare;
        $sg = (int) $session->idsousgare;
        if ($mono) {
            $totaux = $this->m_bagage->compte($ekey, $ra, $gare);
            $groupes = $this->m_bagage->comptegroup($ekey, $ra, $gare);
        } else {
            $totaux = $this->m_bagage->comptes($ekey, $ra, $gare, $sg);
            $groupes = $this->m_bagage->comptegroups($ekey, $ra, $gare, $sg);
        }
        $compagnies = array();
        if (is_array($groupes)) {
            foreach ($groupes as $ligne) {
                $compagnies[] = array(
                    'id_compaga' => isset($ligne->id_compaga) ? (int) $ligne->id_compaga : 0,
                    'nom_compagnie' => isset($ligne->nom_compagnie) ? (string) $ligne->nom_compagnie : '',
                    'idsousgare' => isset($ligne->idsgarebag) ? (int) $ligne->idsgarebag : $sg,
                    'nombre' => isset($ligne->cbg) ? (int) $ligne->cbg : 0,
                    'montant' => isset($ligne->bagtotal) ? (float) $ligne->bagtotal : 0.0,
                );
            }
        }
        $nombre = ($totaux && isset($totaux->cbg)) ? (int) $totaux->cbg : 0;
        $montant = ($totaux && isset($totaux->bagtotal) && $totaux->bagtotal !== null) ? (float) $totaux->bagtotal : 0.0;
        $arret = bagage_mobile_arret_status($ra, $gare, (int) $session->cpuser_id);

        return array(
            'nombre' => $nombre,
            'montant' => $montant,
            'peut_arreter' => $nombre > 0,
            'compagnies' => $compagnies,
            'rapport_compagnies' => $this->_compagnies_rapport($session),
            'arret' => array(
                'blocked' => !empty($arret['blocked']),
                'only_compte' => !empty($arret['only_compte']),
                'reason' => isset($arret['reason']) ? (string) $arret['reason'] : '',
            ),
        );
    }

    public function arreter_compte($session)
    {
        $this->load->model('Bagage_model', 'm_bagage');
        $this->load->model('Comptes_bagage_model', 'm_comptes_bagage');
        $ekey = (int) $session->ekey;
        $idcpt = (int) $session->roleattribut;
        $gd = (string) $session->idgare;
        $isg = (int) $session->idsousgare;
        $mono = $this->_mono_sousgare($gd);
        $date_arret = mdate('%Y/%m/%d', now('UTC'));

        $this->db->trans_start();
        if ($mono) {
            $groupes = $this->m_bagage->comptegroup($ekey, $idcpt, $gd);
            $this->db->query(
                "SELECT b.id_bagage
                 FROM bagages b
                 JOIN attributions_role ar ON b.idoperabagage = ar.roleattribut
                 JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                 WHERE b.idoperabagage = ?
                   AND ul.guser = ?
                   AND b.isvalidbag = 0
                   AND b.annulebag = 0
                   AND b.actifbag = 0
                 FOR UPDATE",
                array($idcpt, $gd)
            );
        } else {
            $groupes = $this->m_bagage->comptegroups($ekey, $idcpt, $gd, $isg);
            $this->db->query(
                "SELECT b.id_bagage
                 FROM bagages b
                 JOIN attributions_role ar ON b.idoperabagage = ar.roleattribut
                 JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                 WHERE b.idoperabagage = ?
                   AND ul.guser = ?
                   AND b.idsgarebag = ?
                   AND b.isvalidbag = 0
                   AND b.annulebag = 0
                   AND b.actifbag = 0
                 FOR UPDATE",
                array($idcpt, $gd, $isg)
            );
        }
        if (!is_array($groupes) || count($groupes) === 0) {
            $this->db->trans_complete();
            return array('ok' => false, 'erreur' => 'Aucun bagage à arrêter.');
        }

        if ($mono) {
            $this->db->query(
                "UPDATE bagages b
                 JOIN attributions_role ar ON b.idoperabagage = ar.roleattribut
                 JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                 SET b.isvalidbag = 1
                 WHERE b.idoperabagage = ?
                   AND ul.guser = ?
                   AND b.isvalidbag = 0
                   AND b.annulebag = 0
                   AND b.actifbag = 0",
                array($idcpt, $gd)
            );
        } else {
            $this->db->query(
                "UPDATE bagages b
                 JOIN attributions_role ar ON b.idoperabagage = ar.roleattribut
                 JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                 SET b.isvalidbag = 1
                 WHERE b.idoperabagage = ?
                   AND ul.guser = ?
                   AND b.idsgarebag = ?
                   AND b.isvalidbag = 0
                   AND b.annulebag = 0
                   AND b.actifbag = 0",
                array($idcpt, $gd, $isg)
            );
        }

        $lignes = array();
        foreach ($groupes as $ligne) {
            $comp = isset($ligne->id_compaga) ? (int) $ligne->id_compaga : 0;
            $montant = isset($ligne->bagtotal) ? round((float) $ligne->bagtotal, 2) : 0.0;
            $sg_ligne = !empty($ligne->idsgarebag) ? (int) $ligne->idsgarebag : $isg;
            if ($mono) {
                $sg_ligne = $isg;
            }
            if ($comp <= 0 || $montant <= 0) {
                continue;
            }
            $this->m_comptes_bagage->create(array(
                'idusercomptbg' => $idcpt,
                'compbg' => $comp,
                'montcomtptebg' => $montant,
                'idsousgabg' => $sg_ligne,
                'datearretcomptbg' => $date_arret,
            ));
            $lignes[] = array(
                'id_compaga' => $comp,
                'nom_compagnie' => isset($ligne->nom_compagnie) ? (string) $ligne->nom_compagnie : '',
                'montant' => $montant,
            );
        }

        $this->db->trans_complete();
        if ($this->db->trans_status() === false) {
            return array('ok' => false, 'erreur' => 'L\'arrêt bagage n\'a pas pu être enregistré. Réessayez.');
        }

        return array(
            'ok' => true,
            'date' => $date_arret,
            'lignes' => $lignes,
            'compte' => $this->compte($session),
        );
    }

    public function rapport_epson($session, $compagnie)
    {
        $compagnie = trim((string) $compagnie);
        if ($compagnie === '' || !ctype_digit($compagnie)) {
            return array('ok' => false, 'erreur' => 'Choisissez la compagnie.');
        }
        $this->load->model('Bagage_model', 'm_bagage');
        $this->load->model('Compagnies_model', 'm_compagnies');
        $nom = $this->m_compagnies->getn($compagnie);
        $rows = $this->m_bagage->rapportbg($session->ekey, $session->roleattribut, $compagnie, $session->idgare);
        $lignes = array();
        $total = 0.0;
        if (is_array($rows)) {
            foreach ($rows as $row) {
                $montant = isset($row->bagtotal) ? (float) $row->bagtotal : 0.0;
                $total += $montant;
                $lignes[] = array(
                    'ligne' => isset($row->nom_ligne) ? (string) $row->nom_ligne : '',
                    'nombre' => isset($row->cbg) ? (int) $row->cbg : 0,
                    'prix' => isset($row->prix_bagage) ? (float) $row->prix_bagage : 0.0,
                    'montant' => $montant,
                );
            }
        }

        return array(
            'ok' => true,
            'date' => mdate('%d/%m/%Y', now('UTC')),
            'agent' => (string) $session->username,
            'compagnie' => ($nom && isset($nom->nom_compagnie)) ? (string) $nom->nom_compagnie : '',
            'lignes' => $lignes,
            'total' => $total,
        );
    }

    protected function _mono_sousgare($gare)
    {
        $row = $this->db->query(
            'SELECT COUNT(idsousgare) AS sog FROM sousgare WHERE gareprinceid = ?',
            array((string) $gare)
        )->row();

        return !$row || (int) $row->sog <= 1;
    }

    protected function _compagnies_rapport($session)
    {
        $rows = $this->db->query(
            'SELECT c.cle_compagnie, c.nom_compagnie
             FROM compagnies c
             JOIN entreprise e ON c.id_entrep = e.id_entreprise
             WHERE e.ekey = ?
             ORDER BY c.nom_compagnie ASC',
            array((int) $session->ekey)
        )->result();
        $out = array();
        if (!is_array($rows)) {
            return $out;
        }
        foreach ($rows as $row) {
            $out[] = array(
                'id' => (string) $row->cle_compagnie,
                'nom' => (string) $row->nom_compagnie,
            );
        }

        return $out;
    }
}
