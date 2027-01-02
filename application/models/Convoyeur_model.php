<?php defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Profil convoyeur (22) : comptes, terminaux, départs, ventes hors ligne,
 * arrêts de compte, remises au chef guichet et états.
 */
class Convoyeur_model extends CI_Model
{
    const JETON_DUREE_JOURS = 7;
    const ECHECS_MAX = 5;
    const BLOCAGE_MINUTES = 15;

    public function __construct()
    {
        parent::__construct();
        $this->load->helper(array('convoyeur', 'passwordhash'));
    }

    protected function _now()
    {
        return date('Y-m-d H:i:s');
    }

    // ------------------------------------------------------------------
    // Référentiels
    // ------------------------------------------------------------------

    public function gares($ekey)
    {
        return $this->db->query(
            "SELECT DISTINCT g.idengare, g.garenom
             FROM gares g
             JOIN compagnies c ON g.compagniegare = c.cle_compagnie
             JOIN entreprise e ON c.id_entrep = e.id_entreprise
             WHERE e.ekey = ?
             ORDER BY g.garenom",
            array((int) $ekey)
        )->result();
    }

    public function lignes_entreprise($ekey)
    {
        return $this->db->query(
            "SELECT lg.ident_ligne, lg.nom_ligne, lg.gaexp_lg, ge.nom_gaep AS gare_depart, ga.nom_gadest AS gare_arrivee
             FROM lignes lg
             JOIN gare_exp ge ON lg.gaexp_lg = ge.code_gaexp
             JOIN gare_dest ga ON lg.gadest_lg = ga.code_gadest
             JOIN compagnies c ON ge.id_compagd = c.cle_compagnie
             JOIN entreprise e ON c.id_entrep = e.id_entreprise
             WHERE e.ekey = ?
               AND IFNULL(lg.actif_lg, 1) = 1
             ORDER BY ge.nom_gaep, ga.nom_gadest, lg.nom_ligne",
            array((int) $ekey)
        )->result();
    }

    /**
     * @param mixed $post lignes[] ou ident_ligne => valeur
     * @return array<string, string> id_ligne => depart
     */
    public function lignes_choisies($post)
    {
        $choix = array();
        if (!is_array($post)) {
            return $choix;
        }
        foreach ($post as $cle => $valeur) {
            $id = is_int($cle) ? trim((string) $valeur) : trim((string) $cle);
            if ($id === '' || $valeur === '' || $valeur === null) {
                continue;
            }
            $choix[$id] = 'les_deux';
        }

        return $choix;
    }

    public function genre_recette_id()
    {
        $row = $this->db->query(
            'SELECT id_genre FROM genre_recette WHERE genre_recet = ? ORDER BY id_genre LIMIT 1',
            array(CONVOYEUR_GENRE_RECETTE)
        )->row();
        if ($row) {
            return (int) $row->id_genre;
        }
        $this->db->insert('genre_recette', array('genre_recet' => CONVOYEUR_GENRE_RECETTE, 'dategr_create' => time()));

        return (int) $this->db->insert_id();
    }

    // ------------------------------------------------------------------
    // Comptes
    // ------------------------------------------------------------------

    protected function _sql_comptes()
    {
        return "SELECT u.uid, u.first_name, u.last_name, u.phone, u.phone2,
                       cu.cpuser_id, cu.username, cu.activer,
                       ar.roleattribut, ar.activer_role, ul.guser, g.garenom,
                       ci.telephone, ci.mdp_a_changer, ci.echecs, ci.bloque_jusqua,
                       ci.derniere_connexion, ci.reinitialise_le
                FROM attributions_role ar
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                LEFT JOIN gares g ON g.idengare = ul.guser
                LEFT JOIN convoyeur_identifiants ci ON ci.cpuser_id = cu.cpuser_id
                WHERE ar.userole = " . (int) CONVOYEUR_ROLE . "
                  AND u.cle_comp = ?";
    }

    public function comptes($ekey)
    {
        return $this->db->query(
            $this->_sql_comptes() . ' AND ar.roleattribut = (
                SELECT MIN(ar2.roleattribut) FROM attributions_role ar2
                JOIN user_login ul2 ON ar2.idgestcompte = ul2.uid_login
                WHERE ul2.uid_usercpte = cu.cpuser_id AND ar2.userole = ' . (int) CONVOYEUR_ROLE . '
            ) ORDER BY u.last_name, u.first_name',
            array((int) $ekey)
        )->result();
    }

    public function compte($ekey, $cpuser_id)
    {
        return $this->db->query(
            $this->_sql_comptes() . ' AND cu.cpuser_id = ? LIMIT 1',
            array((int) $ekey, (int) $cpuser_id)
        )->row();
    }

    public function telephone_pris($tel, $sauf_cpuser = 0)
    {
        $row = $this->db->query(
            'SELECT cpuser_id FROM convoyeur_identifiants WHERE telephone = ? AND cpuser_id <> ? LIMIT 1',
            array($tel, (int) $sauf_cpuser)
        )->row();
        if ($row) {
            return true;
        }
        $row = $this->db->query(
            'SELECT cpuser_id FROM compte_user WHERE username = ? AND cpuser_id <> ? LIMIT 1',
            array($tel, (int) $sauf_cpuser)
        )->row();

        return (bool) $row;
    }

    /**
     * Fiche utilisateur + compte + gare + profil 22 + identifiants, en une transaction.
     *
     * @return array{ok:bool,erreur:string,cpuser_id:int}
     */
    public function creer_convoyeur($ekey, array $d)
    {
        $prenom = trim((string) (isset($d['prenom']) ? $d['prenom'] : ''));
        $nom = trim((string) (isset($d['nom']) ? $d['nom'] : ''));
        $tel = convoyeur_tel_normaliser(isset($d['telephone']) ? $d['telephone'] : '');
        $whatsapp = convoyeur_tel_normaliser(isset($d['whatsapp']) ? $d['whatsapp'] : '');
        $mdp = (string) (isset($d['mdp']) ? $d['mdp'] : '');
        $lignes = isset($d['lignes']) && is_array($d['lignes']) ? $d['lignes'] : array();

        if ($prenom === '' || $nom === '') {
            return array('ok' => false, 'erreur' => 'Nom et prénom sont obligatoires.', 'cpuser_id' => 0);
        }
        if ($tel === '') {
            return array('ok' => false, 'erreur' => 'Numéro de téléphone de connexion invalide.', 'cpuser_id' => 0);
        }
        if ($whatsapp === '') {
            return array('ok' => false, 'erreur' => 'Numéro WhatsApp invalide.', 'cpuser_id' => 0);
        }
        if ($this->telephone_pris($tel)) {
            return array('ok' => false, 'erreur' => 'Ce numéro de téléphone est déjà utilisé par un autre compte.', 'cpuser_id' => 0);
        }
        if (strlen($mdp) < 6) {
            return array('ok' => false, 'erreur' => 'Le mot de passe provisoire doit contenir au moins 6 caractères.', 'cpuser_id' => 0);
        }
        if (empty($lignes)) {
            return array('ok' => false, 'erreur' => 'Affectez au moins une ligne au convoyeur.', 'cpuser_id' => 0);
        }

        $permises = array();
        foreach ($this->lignes_entreprise($ekey) as $lg) {
            $permises[(string) $lg->ident_ligne] = $lg;
        }
        $gare = '';
        foreach ($lignes as $id_ligne => $validation) {
            $id_ligne = (string) $id_ligne;
            if (!isset($permises[$id_ligne])) {
                return array('ok' => false, 'erreur' => 'Une ligne choisie n\'appartient pas à cette entreprise.', 'cpuser_id' => 0);
            }
            if ($gare === '') {
                $gare = (string) $permises[$id_ligne]->gaexp_lg;
            }
        }
        if ($gare === '') {
            return array('ok' => false, 'erreur' => 'Impossible de déterminer la gare de départ des lignes choisies.', 'cpuser_id' => 0);
        }

        convoyeur_assurer_profil();
        $this->db->trans_start();
        $this->db->insert('utilisateurs', array(
            'cle_comp' => (int) $ekey,
            'first_name' => $prenom,
            'last_name' => $nom,
            'phone' => $tel,
            'phone2' => $whatsapp,
            'email' => '',
            'created_atutil' => time(),
        ));
        $uid = (int) $this->db->insert_id();
        $hash = password_make($mdp);
        $this->db->insert('compte_user', array(
            'userlog_id' => $uid,
            'username' => $tel,
            'upassword' => $hash,
            'confirm_password' => $hash,
            'createdcptus_at' => time(),
            'activer' => 0,
            'is_conect' => 0,
        ));
        $cpuser_id = (int) $this->db->insert_id();
        $this->_lier_profil($cpuser_id, $gare);
        $this->db->insert('convoyeur_identifiants', array(
            'cpuser_id' => $cpuser_id,
            'ekey' => (int) $ekey,
            'telephone' => $tel,
            'mdp_a_changer' => 1,
            'created_at' => $this->_now(),
        ));
        $this->enregistrer_lignes($ekey, $cpuser_id, $lignes);
        $this->db->trans_complete();

        if (!$this->db->trans_status()) {
            return array('ok' => false, 'erreur' => 'Création impossible (erreur base de données).', 'cpuser_id' => 0);
        }
        convoyeur_journal($ekey, 'compte_cree', array(
            'cpuser_cible' => $cpuser_id,
            'objet' => 'compte',
            'objet_id' => $cpuser_id,
            'details' => array('telephone' => $tel, 'whatsapp' => $whatsapp, 'gare' => $gare, 'lignes' => array_keys($lignes)),
        ));

        return array('ok' => true, 'erreur' => '', 'cpuser_id' => $cpuser_id);
    }

    protected function _lier_profil($cpuser_id, $gare)
    {
        $ul = $this->db->query(
            'SELECT uid_login FROM user_login WHERE uid_usercpte = ? AND guser = ? LIMIT 1',
            array((int) $cpuser_id, (string) $gare)
        )->row();
        if ($ul) {
            $uid_login = (int) $ul->uid_login;
        } else {
            $this->db->insert('user_login', array(
                'uid_usercpte' => (int) $cpuser_id,
                'guser' => (string) $gare,
                'created_atuslg' => time(),
                'comptactif' => 0,
            ));
            $uid_login = (int) $this->db->insert_id();
        }
        $ar = $this->db->query(
            'SELECT roleattribut FROM attributions_role WHERE idgestcompte = ? AND userole = ? LIMIT 1',
            array($uid_login, CONVOYEUR_ROLE)
        )->row();
        if (!$ar) {
            $this->db->insert('attributions_role', array(
                'idgestcompte' => $uid_login,
                'userole' => CONVOYEUR_ROLE,
                'activer_role' => 0,
                'activeattrib' => 0,
            ));
        }
    }

    /**
     * Profil 22 donné depuis l'écran Utilisateurs : téléphone + mot de passe provisoire.
     */
    public function finaliser_compte($ekey, $cpuser_id, $telephone, $mdp)
    {
        $compte = $this->compte($ekey, $cpuser_id);
        if (!$compte) {
            return 'Compte convoyeur introuvable.';
        }
        $tel = convoyeur_tel_normaliser($telephone);
        if ($tel === '') {
            return 'Numéro de téléphone invalide.';
        }
        if ($this->telephone_pris($tel, $cpuser_id)) {
            return 'Ce numéro de téléphone est déjà utilisé par un autre compte.';
        }
        if (strlen((string) $mdp) < 6) {
            return 'Le mot de passe provisoire doit contenir au moins 6 caractères.';
        }
        $hash = password_make((string) $mdp);
        $this->db->trans_start();
        $this->db->update('compte_user', array(
            'username' => $tel,
            'upassword' => $hash,
            'confirm_password' => $hash,
        ), array('cpuser_id' => (int) $cpuser_id));
        $this->db->update('utilisateurs', array('phone' => $tel), array('uid' => (int) $compte->uid));
        if ($compte->telephone === null) {
            $this->db->insert('convoyeur_identifiants', array(
                'cpuser_id' => (int) $cpuser_id,
                'ekey' => (int) $ekey,
                'telephone' => $tel,
                'mdp_a_changer' => 1,
                'created_at' => $this->_now(),
            ));
        } else {
            $this->db->update('convoyeur_identifiants', array(
                'telephone' => $tel,
                'mdp_a_changer' => 1,
                'echecs' => 0,
                'bloque_jusqua' => null,
            ), array('cpuser_id' => (int) $cpuser_id));
        }
        $this->db->trans_complete();
        if (!$this->db->trans_status()) {
            return 'Enregistrement impossible (erreur base de données).';
        }
        $this->revoquer_jetons($cpuser_id);
        convoyeur_journal($ekey, 'compte_finalise', array(
            'cpuser_cible' => $cpuser_id,
            'objet' => 'compte',
            'objet_id' => $cpuser_id,
            'details' => array('telephone' => $tel),
        ));

        return '';
    }

    public function reinitialiser_mdp($ekey, $cpuser_id, $mdp)
    {
        $compte = $this->compte($ekey, $cpuser_id);
        if (!$compte || $compte->telephone === null) {
            return 'Compte convoyeur introuvable ou non finalisé.';
        }
        if (strlen((string) $mdp) < 6) {
            return 'Le mot de passe provisoire doit contenir au moins 6 caractères.';
        }
        $hash = password_make((string) $mdp);
        $agent = $this->session->userdata('agent') ? $this->session->agent : null;
        $this->db->update('compte_user', array(
            'upassword' => $hash,
            'confirm_password' => $hash,
        ), array('cpuser_id' => (int) $cpuser_id));
        $this->db->update('convoyeur_identifiants', array(
            'mdp_a_changer' => 1,
            'echecs' => 0,
            'bloque_jusqua' => null,
            'reinitialise_par' => $agent && !empty($agent->cpuser_id) ? (int) $agent->cpuser_id : null,
            'reinitialise_le' => $this->_now(),
        ), array('cpuser_id' => (int) $cpuser_id));
        $this->revoquer_jetons($cpuser_id);
        convoyeur_journal($ekey, 'mdp_reinitialise', array(
            'cpuser_cible' => $cpuser_id,
            'objet' => 'compte',
            'objet_id' => $cpuser_id,
        ));

        return '';
    }

    public function debloquer($ekey, $cpuser_id)
    {
        $this->db->update('convoyeur_identifiants', array('echecs' => 0, 'bloque_jusqua' => null), array(
            'cpuser_id' => (int) $cpuser_id,
            'ekey' => (int) $ekey,
        ));
        convoyeur_journal($ekey, 'compte_debloque', array('cpuser_cible' => $cpuser_id, 'objet' => 'compte', 'objet_id' => $cpuser_id));
    }

    public function activer($ekey, $cpuser_id, $actif)
    {
        if (!$this->compte($ekey, $cpuser_id)) {
            return;
        }
        $this->db->update('compte_user', array('activer' => $actif ? 0 : 1), array('cpuser_id' => (int) $cpuser_id));
        if (!$actif) {
            $this->revoquer_jetons($cpuser_id);
        }
        convoyeur_journal($ekey, $actif ? 'compte_active' : 'compte_desactive', array(
            'cpuser_cible' => $cpuser_id,
            'objet' => 'compte',
            'objet_id' => $cpuser_id,
        ));
    }

    public function lignes_affectees($cpuser_id)
    {
        return $this->db->query(
            "SELECT cl.*, lg.nom_ligne, ge.nom_gaep AS gare_depart, ga.nom_gadest AS gare_arrivee
             FROM convoyeur_lignes cl
             JOIN lignes lg ON lg.ident_ligne = cl.id_ligne
             JOIN gare_exp ge ON lg.gaexp_lg = ge.code_gaexp
             JOIN gare_dest ga ON lg.gadest_lg = ga.code_gadest
             WHERE cl.cpuser_id = ? AND cl.actif = 1
             ORDER BY ge.nom_gaep, ga.nom_gadest",
            array((int) $cpuser_id)
        )->result();
    }

    /**
     * @param array $lignes id_ligne => depart|arrivee|les_deux
     */
    public function enregistrer_lignes($ekey, $cpuser_id, array $lignes)
    {
        $valides = array('depart', 'arrivee', 'les_deux');
        $permises = array();
        foreach ($this->lignes_entreprise($ekey) as $lg) {
            $permises[(string) $lg->ident_ligne] = true;
        }
        $this->db->trans_start();
        $this->db->update('convoyeur_lignes', array('actif' => 0), array('cpuser_id' => (int) $cpuser_id));
        $retenues = array();
        foreach ($lignes as $id_ligne => $validation) {
            $id_ligne = (string) $id_ligne;
            if (!isset($permises[$id_ligne]) || !in_array($validation, $valides, true)) {
                continue;
            }
            $this->db->query(
                "INSERT INTO convoyeur_lignes (ekey, cpuser_id, id_ligne, validation, actif, created_at)
                 VALUES (?, ?, ?, ?, 1, ?)
                 ON DUPLICATE KEY UPDATE validation = VALUES(validation), actif = 1",
                array((int) $ekey, (int) $cpuser_id, $id_ligne, $validation, $this->_now())
            );
            $retenues[$id_ligne] = $validation;
        }
        $this->db->trans_complete();
        convoyeur_journal($ekey, 'affectation_modifiee', array(
            'cpuser_cible' => $cpuser_id,
            'objet' => 'compte',
            'objet_id' => $cpuser_id,
            'details' => $retenues,
        ));
    }

    // ------------------------------------------------------------------
    // Terminaux
    // ------------------------------------------------------------------

    public function terminaux($ekey)
    {
        return $this->db->query(
            "SELECT t.*, u.first_name, u.last_name,
                    (SELECT COUNT(*) FROM convoyeur_tickets k WHERE k.id_terminal = t.id_terminal) AS nb_tickets
             FROM mobile_terminaux t
             LEFT JOIN compte_user cu ON cu.cpuser_id = t.dernier_cpuser
             LEFT JOIN utilisateurs u ON u.uid = cu.userlog_id
             WHERE t.ekey = ?
             ORDER BY t.actif ASC, t.code_terminal",
            array((int) $ekey)
        )->result();
    }

    public function terminal_par_device($ekey, $device_id)
    {
        return $this->db->query(
            'SELECT * FROM mobile_terminaux WHERE ekey = ? AND device_id = ? LIMIT 1',
            array((int) $ekey, (string) $device_id)
        )->row();
    }

    public function terminal($id_terminal)
    {
        return $this->db->query('SELECT * FROM mobile_terminaux WHERE id_terminal = ?', array((int) $id_terminal))->row();
    }

    /**
     * Entreprise unique de ce serveur, pour déclarer un terminal avant toute connexion.
     *
     * @return int 0 si l'entreprise n'est pas unique
     */
    public function ekey_unique()
    {
        $rows = $this->db->query('SELECT ekey FROM entreprise')->result();
        if (count($rows) !== 1) {
            return 0;
        }

        return (int) $rows[0]->ekey;
    }

    /**
     * Fin d'installation : le terminal apparaît en attente de validation, sans compte connecté.
     */
    public function terminal_declarer($ekey, $device_id)
    {
        $device_id = substr(trim((string) $device_id), 0, 80);
        if ($device_id === '') {
            return null;
        }
        $t = $this->terminal_par_device($ekey, $device_id);
        if ($t) {
            return $t;
        }
        $this->db->insert('mobile_terminaux', array(
            'ekey' => (int) $ekey,
            'code_terminal' => 'TMP' . substr(md5($device_id . microtime(true)), 0, 5),
            'device_id' => $device_id,
            'actif' => 0,
            'created_at' => $this->_now(),
        ));
        $id = (int) $this->db->insert_id();
        $this->db->update('mobile_terminaux', array('code_terminal' => sprintf('T%03d', $id)), array('id_terminal' => $id));
        convoyeur_journal($ekey, 'terminal_demande', array('objet' => 'terminal', 'objet_id' => $id));

        return $this->terminal($id);
    }

    /**
     * Premier passage d'un appareil inconnu : terminal créé inactif, à valider par l'administrateur.
     */
    public function terminal_en_attente($ekey, $device_id, $cpuser_id)
    {
        $t = $this->terminal_declarer($ekey, $device_id);
        if ($t && (int) $cpuser_id > 0 && (int) $t->dernier_cpuser !== (int) $cpuser_id && (int) $t->actif !== 1) {
            $this->db->update('mobile_terminaux', array('dernier_cpuser' => (int) $cpuser_id), array('id_terminal' => (int) $t->id_terminal));
            $t->dernier_cpuser = (int) $cpuser_id;
        }

        return $t;
    }

    public function terminal_activer($ekey, $id_terminal, $actif, $libelle = null)
    {
        $data = array('actif' => $actif ? 1 : 0);
        if ($libelle !== null) {
            $data['libelle'] = substr(trim((string) $libelle), 0, 100);
        }
        $this->db->update('mobile_terminaux', $data, array('id_terminal' => (int) $id_terminal, 'ekey' => (int) $ekey));
        if (!$actif) {
            $this->db->update('mobile_jetons', array('revoque' => 1), array('id_terminal' => (int) $id_terminal));
        }
        convoyeur_journal($ekey, $actif ? 'terminal_valide' : 'terminal_desactive', array('objet' => 'terminal', 'objet_id' => $id_terminal));
    }

    public function terminal_noter_connexion($id_terminal, $cpuser_id)
    {
        $this->db->update(
            'mobile_terminaux',
            array('dernier_cpuser' => (int) $cpuser_id),
            array('id_terminal' => (int) $id_terminal)
        );
    }

    /**
     * Utilisateurs qui se sont connectés sur ce terminal, d'après les jetons émis.
     *
     * @return array
     */
    public function terminal_connexions($ekey, $id_terminal)
    {
        return $this->db->query(
            "SELECT j.cpuser_id, u.first_name, u.last_name, ci.telephone,
                    MIN(j.created_at) AS premiere, MAX(j.created_at) AS derniere, COUNT(*) AS nb
             FROM mobile_jetons j
             JOIN mobile_terminaux t ON t.id_terminal = j.id_terminal
             JOIN compte_user cu ON cu.cpuser_id = j.cpuser_id
             JOIN utilisateurs u ON u.uid = cu.userlog_id
             LEFT JOIN convoyeur_identifiants ci ON ci.cpuser_id = j.cpuser_id
             WHERE t.ekey = ? AND j.id_terminal = ?
             GROUP BY j.cpuser_id, u.first_name, u.last_name, ci.telephone
             ORDER BY derniere DESC",
            array((int) $ekey, (int) $id_terminal)
        )->result();
    }

    /**
     * @return string message d'erreur, '' si le terminal a été supprimé
     */
    public function terminal_supprimer($ekey, $id_terminal)
    {
        $t = $this->db->query(
            'SELECT * FROM mobile_terminaux WHERE id_terminal = ? AND ekey = ?',
            array((int) $id_terminal, (int) $ekey)
        )->row();
        if (!$t) {
            return 'Terminal introuvable.';
        }
        $ouvert = $this->db->query(
            "SELECT id_chargement FROM convoyeur_chargement WHERE id_terminal = ? AND statut = 'ouvert' LIMIT 1",
            array((int) $id_terminal)
        )->row();
        if ($ouvert) {
            return 'Ce terminal a un départ encore ouvert. Faites l\'arrêt de compte avant de le supprimer.';
        }
        $this->db->update('mobile_jetons', array('revoque' => 1), array('id_terminal' => (int) $id_terminal));
        $this->db->delete('mobile_jetons', array('id_terminal' => (int) $id_terminal));
        $this->db->delete('mobile_terminaux', array('id_terminal' => (int) $id_terminal, 'ekey' => (int) $ekey));
        convoyeur_journal($ekey, 'terminal_supprime', array(
            'objet' => 'terminal',
            'objet_id' => $id_terminal,
            'details' => array('code' => $t->code_terminal),
        ));

        return '';
    }

    // ------------------------------------------------------------------
    // Authentification mobile
    // ------------------------------------------------------------------

    public function auth_par_telephone($tel)
    {
        return $this->db->query(
            "SELECT ci.*, cu.upassword, cu.confirm_password, cu.activer, u.first_name, u.last_name,
                    u.cle_comp AS ekey_user, ar.roleattribut, ul.guser
             FROM convoyeur_identifiants ci
             JOIN compte_user cu ON cu.cpuser_id = ci.cpuser_id
             JOIN utilisateurs u ON u.uid = cu.userlog_id
             JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
             JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                  AND ar.userole = " . (int) CONVOYEUR_ROLE . "
                  AND IFNULL(ar.activer_role, 0) = 0
             WHERE ci.telephone = ?
             LIMIT 1",
            array((string) $tel)
        )->row();
    }

    public function echec_connexion($cpuser_id)
    {
        $this->db->query(
            "UPDATE convoyeur_identifiants
             SET echecs = echecs + 1,
                 bloque_jusqua = IF(echecs + 1 >= ?, DATE_ADD(NOW(), INTERVAL ? MINUTE), bloque_jusqua)
             WHERE cpuser_id = ?",
            array(self::ECHECS_MAX, self::BLOCAGE_MINUTES, (int) $cpuser_id)
        );
    }

    public function connexion_reussie($cpuser_id)
    {
        $this->db->update('convoyeur_identifiants', array(
            'echecs' => 0,
            'bloque_jusqua' => null,
            'derniere_connexion' => $this->_now(),
        ), array('cpuser_id' => (int) $cpuser_id));
    }

    public function emettre_jeton($cpuser_id, $id_terminal)
    {
        $plain = bin2hex(random_bytes(32));
        $this->db->insert('mobile_jetons', array(
            'cpuser_id' => (int) $cpuser_id,
            'id_terminal' => (int) $id_terminal,
            'token_hash' => hash('sha256', $plain),
            'expire_le' => date('Y-m-d H:i:s', time() + self::JETON_DUREE_JOURS * 86400),
            'revoque' => 0,
            'created_at' => $this->_now(),
        ));

        return array('jeton' => $plain, 'expire_le' => date('c', time() + self::JETON_DUREE_JOURS * 86400));
    }

    /**
     * @return object|null jeton + convoyeur + terminal
     */
    public function jeton_valide($plain)
    {
        if (!is_string($plain) || strlen($plain) !== 64) {
            return null;
        }

        return $this->db->query(
            "SELECT j.id AS id_jeton, j.cpuser_id, j.id_terminal, j.expire_le,
                    ci.ekey, ci.telephone, ci.mdp_a_changer,
                    cu.activer, cu.upassword, u.first_name, u.last_name,
                    t.actif AS terminal_actif, t.code_terminal,
                    ar.roleattribut, ul.guser
             FROM mobile_jetons j
             JOIN convoyeur_identifiants ci ON ci.cpuser_id = j.cpuser_id
             JOIN compte_user cu ON cu.cpuser_id = j.cpuser_id
             JOIN utilisateurs u ON u.uid = cu.userlog_id
             JOIN mobile_terminaux t ON t.id_terminal = j.id_terminal
             JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
             JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                  AND ar.userole = " . (int) CONVOYEUR_ROLE . "
                  AND IFNULL(ar.activer_role, 0) = 0
             WHERE j.token_hash = ?
               AND j.revoque = 0
               AND j.expire_le > NOW()
             LIMIT 1",
            array(hash('sha256', $plain))
        )->row();
    }

    public function revoquer_jeton($id_jeton)
    {
        $this->db->update('mobile_jetons', array('revoque' => 1), array('id' => (int) $id_jeton));
    }

    public function revoquer_jetons($cpuser_id)
    {
        $this->db->update('mobile_jetons', array('revoque' => 1), array('cpuser_id' => (int) $cpuser_id, 'revoque' => 0));
    }

    public function changer_mdp($cpuser_id, $nouveau)
    {
        $hash = password_make((string) $nouveau);
        $this->db->update('compte_user', array('upassword' => $hash, 'confirm_password' => $hash), array('cpuser_id' => (int) $cpuser_id));
        $this->db->update('convoyeur_identifiants', array('mdp_a_changer' => 0), array('cpuser_id' => (int) $cpuser_id));
    }

    // ------------------------------------------------------------------
    // Départs et paquet hors ligne
    // ------------------------------------------------------------------

    /**
     * Lignes affectées, avec le nombre de programmes de départ du jour.
     *
     * @return array<int, object>
     */
    public function lignes_du_jour($cpuser_id, $date = null)
    {
        $date = $date ?: date('Y-m-d');
        $params = array($date);
        $filtre_heure = $this->_filtre_heure_a_venir($date, $params);

        $params[] = (int) $cpuser_id;

        return $this->db->query(
            "SELECT lg.ident_ligne, lg.nom_ligne, ge.nom_gaep AS gare_depart, ga.nom_gadest AS gare_arrivee,
                    (SELECT COUNT(*)
                       FROM ligne_heure lh
                       JOIN programme pr ON pr.id_heur = lh.id_ligneheure
                       LEFT JOIN heures h ON h.id_heure = lh.heure_identif
                      WHERE lh.ligne_id = lg.ident_ligne
                        AND pr.date_progr = ?
                        AND pr.statut_prog = 'actif'
                        AND IFNULL(pr.actif_prog, 0) = 0
                        AND pr.gareidentif = lg.gaexp_lg
                        {$filtre_heure}) AS nb_programmes
             FROM convoyeur_lignes cl
             JOIN lignes lg ON lg.ident_ligne = cl.id_ligne
             JOIN gare_exp ge ON ge.code_gaexp = lg.gaexp_lg
             JOIN gare_dest ga ON ga.code_gadest = lg.gadest_lg
             WHERE cl.cpuser_id = ? AND cl.actif = 1
             ORDER BY ge.nom_gaep, ga.nom_gadest, lg.nom_ligne",
            $params
        )->result();
    }

    public function programmes_du_jour($cpuser_id, $date = null)
    {
        $date = $date ?: date('Y-m-d');
        $params = array((int) $cpuser_id, $date);
        $filtre_heure = $this->_filtre_heure_a_venir($date, $params);

        return $this->db->query(
            "SELECT pr.code_progr, pr.date_progr, pr.dateheure_prog, pr.typetarif, pr.id_heur,
                    pr.intervalle1, pr.intervalle2, pr.gareidentif,
                    lg.ident_ligne, lg.nom_ligne, ge.nom_gaep AS gare_depart, ga.nom_gadest AS gare_arrivee,
                    h.heure
             FROM convoyeur_lignes cl
             JOIN lignes lg ON lg.ident_ligne = cl.id_ligne
             JOIN ligne_heure lh ON lh.ligne_id = lg.ident_ligne
             JOIN programme pr ON pr.id_heur = lh.id_ligneheure
             JOIN gare_exp ge ON ge.code_gaexp = lg.gaexp_lg
             JOIN gare_dest ga ON ga.code_gadest = lg.gadest_lg
             LEFT JOIN heures h ON h.id_heure = lh.heure_identif
             WHERE cl.cpuser_id = ?
               AND cl.actif = 1
               AND pr.date_progr = ?
               AND pr.statut_prog = 'actif'
               AND IFNULL(pr.actif_prog, 0) = 0
               AND pr.gareidentif = lg.gaexp_lg
               {$filtre_heure}
             ORDER BY h.heure, lg.nom_ligne",
            $params
        )->result();
    }

    /**
     * Pour le jour courant, écarte les départs dont l'heure (H:i) est déjà passée.
     * Un départ reste proposé pendant toute sa minute.
     */
    protected function _filtre_heure_a_venir($date, array &$params)
    {
        if ($date !== date('Y-m-d')) {
            return '';
        }
        $params[] = date('H:i:00');

        return ' AND (h.heure IS NULL OR h.heure >= ?)';
    }

    protected function _programme_autorise($cpuser_id, $code_progr)
    {
        foreach ($this->programmes_du_jour($cpuser_id) as $p) {
            if ((string) $p->code_progr === (string) $code_progr) {
                return $p;
            }
        }

        return null;
    }

    protected function _prix_terminus($ekey, $prog)
    {
        $rows = ticket_prix_catalogue_rows((string) $ekey, $prog->id_heur, $prog->typetarif ?: 1, $prog->gareidentif);
        foreach ($rows as $r) {
            if ((int) $r->typeclient_id === 1) {
                return round((float) $r->prix, 2);
            }
        }

        return $rows ? round((float) $rows[0]->prix, 2) : null;
    }

    /**
     * Escales vendables depuis l'origine.
     * Prix : prix_escale_origine s'il est renseigné, sinon prix_escale (tarif guichet origine → escale).
     *
     * @param string $ident_ligne
     * @return array<int, array<string, mixed>>
     */
    protected function _destinations_escales($ident_ligne)
    {
        $has_origine = $this->db->field_exists('prix_escale_origine', 'itineraire_escales');
        $sql = "SELECT ie.id_escale, ie.nom_escale, ie.ordre_escale, ie.prix_escale,
                       ga.nom_gadest AS arrivee_escale"
            . ($has_origine ? ', ie.prix_escale_origine' : '')
            . " FROM itineraire_escales ie
                LEFT JOIN gare_dest ga ON ga.code_gadest = ie.code_gadest
                WHERE ie.id_lignes = ?
                  AND ie.actif_escale = 1
                ORDER BY ie.ordre_escale, ie.id_escale";
        $destinations = array();
        foreach ($this->db->query($sql, array($ident_ligne))->result() as $row) {
            $prix = 0.0;
            if ($has_origine && isset($row->prix_escale_origine) && $row->prix_escale_origine !== null && $row->prix_escale_origine !== '') {
                $prix = (float) $row->prix_escale_origine;
            }
            if ($prix <= 0 && isset($row->prix_escale)) {
                $prix = (float) $row->prix_escale;
            }
            if ($prix <= 0) {
                continue;
            }
            $nom = trim((string) $row->nom_escale);
            if ($nom === '') {
                $nom = trim((string) $row->arrivee_escale);
            }
            $destinations[] = array(
                'valeur' => 'escale~' . (int) $row->id_escale,
                'type' => 'escale',
                'id' => (string) (int) $row->id_escale,
                'libelle' => $nom,
                'prix' => round($prix, 2),
                'ordre' => (int) $row->ordre_escale,
            );
        }

        return $destinations;
    }

    /**
     * Escales actives sans aucun prix utilisable par le convoyeur.
     *
     * @return array
     */
    public function escales_sans_prix()
    {
        $has_origine = $this->db->field_exists('prix_escale_origine', 'itineraire_escales');
        $prix = $has_origine
            ? 'IFNULL(NULLIF(ie.prix_escale_origine, 0), IFNULL(ie.prix_escale, 0))'
            : 'IFNULL(ie.prix_escale, 0)';

        return $this->db->query(
            "SELECT ie.id_escale, ie.id_lignes, ie.nom_escale, lg.nom_ligne
             FROM itineraire_escales ie
             LEFT JOIN lignes lg ON lg.ident_ligne = ie.id_lignes
             WHERE ie.actif_escale = 1
               AND {$prix} <= 0
             ORDER BY lg.nom_ligne, ie.ordre_escale, ie.id_escale"
        )->result();
    }

    /**
     * @return array{ok:bool,erreur:string,paquet:array|null}
     */
    public function paquet_depart($ekey, $cpuser_id, $code_progr)
    {
        $this->load->helper('ticket_prix');

        $prog = $this->_programme_autorise($cpuser_id, $code_progr);
        if (!$prog) {
            return array('ok' => false, 'erreur' => "Ce départ n'est pas dans vos programmes du jour.", 'paquet' => null);
        }
        $ligne = $this->db->query(
            "SELECT lg.ident_ligne, lg.nom_ligne, ge.nom_gaep, ga.nom_gadest, ga.id_compaga,
                    c.nom_compagnie, c.slogan, c.contact_comp
             FROM lignes lg
             JOIN gare_exp ge ON ge.code_gaexp = lg.gaexp_lg
             JOIN gare_dest ga ON ga.code_gadest = lg.gadest_lg
             LEFT JOIN compagnies c ON c.cle_compagnie = ga.id_compaga
             WHERE lg.ident_ligne = ?",
            array($prog->ident_ligne)
        )->row();

        $destinations = $this->_destinations_escales($prog->ident_ligne);
        $prix_terminus = $this->_prix_terminus($ekey, $prog);
        if ($prix_terminus !== null && $prix_terminus > 0) {
            $destinations[] = array(
                'valeur' => 'terminus~' . $prog->ident_ligne,
                'type' => 'terminus',
                'id' => (string) $prog->ident_ligne,
                'libelle' => (string) $ligne->nom_gadest,
                'prix' => $prix_terminus,
                'ordre' => 999,
            );
        }
        if (!$destinations) {
            return array('ok' => false, 'erreur' => 'Aucune destination avec un prix en base pour ce départ.', 'paquet' => null);
        }

        $capacite = max(0, (int) $prog->intervalle2 - (int) $prog->intervalle1 + 1);
        $vendus = (int) $this->db->query(
            "SELECT COUNT(*) AS n FROM passager WHERE code_pro = ? AND statutvente = 0",
            array($prog->code_progr)
        )->row()->n;
        $params = convoyeur_parametres($ekey);

        return array('ok' => true, 'erreur' => '', 'paquet' => array(
            'code_progr' => (string) $prog->code_progr,
            'date_depart' => (string) $prog->date_progr,
            'heure' => $prog->heure ? substr((string) $prog->heure, 0, 5) : '',
            'id_ligne' => (string) $prog->ident_ligne,
            'id_lgeheur' => (int) $prog->id_heur,
            'typetarif' => (int) ($prog->typetarif ?: 1),
            'ligne' => (string) $prog->nom_ligne,
            'gare_depart' => (string) $prog->gareidentif,
            'gare_depart_nom' => (string) $ligne->nom_gaep,
            'id_compagnie' => $ligne->id_compaga !== null ? (int) $ligne->id_compaga : null,
            'compagnie' => (string) $ligne->nom_compagnie,
            'compagnie_contact' => (string) $ligne->contact_comp,
            'places_restantes' => $capacite > 0 ? max(0, $capacite - $vendus) : null,
            'plafond_tickets' => $params['plafond_tickets'],
            'plafond_heures' => $params['plafond_heures'],
            'destinations' => $destinations,
        ));
    }

    public function chargement_ouvert($cpuser_id)
    {
        return $this->db->query(
            "SELECT * FROM convoyeur_chargement WHERE cpuser_id = ? AND statut = 'ouvert' ORDER BY id_chargement DESC LIMIT 1",
            array((int) $cpuser_id)
        )->row();
    }

    public function chargement($id_chargement)
    {
        return $this->db->query('SELECT * FROM convoyeur_chargement WHERE id_chargement = ?', array((int) $id_chargement))->row();
    }

    protected function _nb_tickets_chargement($id_chargement, $non_arretes = true)
    {
        return (int) $this->db->query(
            "SELECT COUNT(*) AS n FROM convoyeur_tickets
             WHERE id_chargement = ? AND statut = 'vendu'" . ($non_arretes ? ' AND id_arret IS NULL' : ''),
            array((int) $id_chargement)
        )->row()->n;
    }

    /**
     * @return array{ok:bool,erreur:string,chargement:array|null}
     */
    public function charger_depart($ekey, $cpuser_id, $id_terminal, $code_progr)
    {
        $statut = $this->statut($ekey, $cpuser_id);
        if ($statut['bloque']) {
            return array('ok' => false, 'erreur' => $statut['motif'], 'chargement' => null);
        }
        $ouvert = $this->chargement_ouvert($cpuser_id);
        if ($ouvert) {
            $this->db->update('convoyeur_chargement', array('statut' => 'arrete'), array('id_chargement' => (int) $ouvert->id_chargement));
        }
        $res = $this->paquet_depart($ekey, $cpuser_id, $code_progr);
        if (!$res['ok']) {
            return array('ok' => false, 'erreur' => $res['erreur'], 'chargement' => null);
        }
        $p = $res['paquet'];
        $this->db->insert('convoyeur_chargement', array(
            'ekey' => (int) $ekey,
            'cpuser_id' => (int) $cpuser_id,
            'id_terminal' => (int) $id_terminal,
            'code_progr' => $p['code_progr'],
            'id_ligne' => $p['id_ligne'],
            'gare_depart' => $p['gare_depart'],
            'id_compagnie' => $p['id_compagnie'],
            'date_depart' => $p['date_depart'],
            'paquet_json' => json_encode($p, JSON_UNESCAPED_UNICODE),
            'places_restantes' => $p['places_restantes'],
            'plafond_tickets' => $p['plafond_tickets'],
            'plafond_heures' => $p['plafond_heures'],
            'charge_le' => $this->_now(),
            'statut' => 'ouvert',
        ));
        $p['id_chargement'] = (int) $this->db->insert_id();
        $p['charge_le'] = date('c');

        return array('ok' => true, 'erreur' => '', 'chargement' => $p);
    }

    // ------------------------------------------------------------------
    // Ventes
    // ------------------------------------------------------------------

    /**
     * Lot de ventes du terminal, idempotent par uuid_mobile.
     *
     * @return array{resultats:array,acceptes:int,doublons:int,rejetes:int}
     */
    public function recevoir_ventes($ekey, $cpuser_id, $terminal, array $ventes)
    {
        $resultats = array();
        $acc = $dbl = $rej = 0;
        $paquets = array();
        $dernier = null;

        foreach ($ventes as $v) {
            $uuid = isset($v['uuid']) ? strtolower(trim((string) $v['uuid'])) : '';
            $numero = isset($v['numero']) ? strtoupper(trim((string) $v['numero'])) : '';
            $res = array('uuid' => $uuid, 'numero' => $numero);

            if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $uuid)) {
                $res['statut'] = 'rejete';
                $res['motif'] = 'Identifiant de vente invalide.';
                $resultats[] = $res;
                $rej++;
                continue;
            }
            $existe = $this->db->query('SELECT id_ticket FROM convoyeur_tickets WHERE uuid_mobile = ?', array($uuid))->row();
            if ($existe) {
                $res['statut'] = 'doublon';
                $resultats[] = $res;
                $dbl++;
                continue;
            }

            $motif = '';
            $id_ch = isset($v['id_chargement']) ? (int) $v['id_chargement'] : 0;
            if (!isset($paquets[$id_ch])) {
                $ch = $this->chargement($id_ch);
                $paquets[$id_ch] = ($ch && (int) $ch->cpuser_id === (int) $cpuser_id && (int) $ch->id_terminal === (int) $terminal->id_terminal)
                    ? array('ch' => $ch, 'p' => json_decode($ch->paquet_json, true))
                    : null;
            }
            $pk = $paquets[$id_ch];
            $dest = null;
            if (!$pk) {
                $motif = 'Départ chargé inconnu pour ce convoyeur et ce terminal.';
            } else {
                foreach ($pk['p']['destinations'] as $d) {
                    if ($d['valeur'] === (isset($v['destination']) ? (string) $v['destination'] : '')) {
                        $dest = $d;
                        break;
                    }
                }
                if (!$dest) {
                    $motif = 'Destination absente du départ chargé.';
                } elseif (abs((float) (isset($v['prix']) ? $v['prix'] : -1) - (float) $dest['prix']) > 0.009) {
                    $motif = 'Prix différent du prix chargé.';
                }
            }
            $code = preg_quote((string) $terminal->code_terminal, '/');
            if ($motif === '' && !preg_match('/^M\d{6}' . $code . '\d{4}$/', $numero)) {
                $motif = 'Numéro de ticket invalide pour ce terminal.';
            }
            if ($motif === '' && $this->db->query('SELECT 1 FROM convoyeur_tickets WHERE numero_ticket = ?', array($numero))->row()) {
                $motif = 'Numéro de ticket déjà utilisé.';
            }
            $vendu_le = isset($v['vendu_le']) ? strtotime((string) $v['vendu_le']) : false;
            if ($motif === '' && $vendu_le === false) {
                $motif = 'Date de vente invalide.';
            }

            if ($motif !== '') {
                $res['statut'] = 'rejete';
                $res['motif'] = $motif;
                $resultats[] = $res;
                $rej++;
                continue;
            }

            $ch = $pk['ch'];
            $ok = $this->db->insert('convoyeur_tickets', array(
                'numero_ticket' => $numero,
                'uuid_mobile' => $uuid,
                'ekey' => (int) $ekey,
                'id_compagnie' => $ch->id_compagnie,
                'cpuser_id' => (int) $cpuser_id,
                'id_terminal' => (int) $terminal->id_terminal,
                'id_chargement' => (int) $ch->id_chargement,
                'code_progr' => $ch->code_progr,
                'id_lgeheur' => isset($pk['p']['id_lgeheur']) ? (int) $pk['p']['id_lgeheur'] : null,
                'gare_depart' => $ch->gare_depart,
                'type_destination' => $dest['type'],
                'id_destination' => $dest['id'],
                'libelle_destination' => substr($dest['libelle'], 0, 160),
                'nom_client' => CONVOYEUR_CLIENT_DEFAUT,
                'prix' => $dest['prix'],
                'typetarif' => isset($pk['p']['typetarif']) ? (int) $pk['p']['typetarif'] : null,
                'date_depart' => $ch->date_depart,
                'vendu_le' => date('Y-m-d H:i:s', $vendu_le),
                'synchronise_le' => $this->_now(),
                'reimpressions' => isset($v['reimpressions']) ? max(0, (int) $v['reimpressions']) : 0,
                'statut' => 'vendu',
            ));
            if (!$ok) {
                $res['statut'] = 'rejete';
                $res['motif'] = 'Enregistrement impossible.';
                $rej++;
            } else {
                $res['statut'] = 'accepte';
                $acc++;
                $dernier = $numero;
                if (!empty($v['reimpressions'])) {
                    convoyeur_journal($ekey, 'reimpression', array(
                        'cpuser_cible' => $cpuser_id,
                        'objet' => 'ticket',
                        'objet_id' => $numero,
                        'details' => array('nombre' => (int) $v['reimpressions']),
                        'auteur_cpuser' => $cpuser_id,
                    ));
                }
            }
            $resultats[] = $res;
        }

        $maj = array('derniere_synchro' => $this->_now(), 'dernier_cpuser' => (int) $cpuser_id);
        if ($dernier !== null) {
            $maj['dernier_numero'] = $dernier;
        }
        $this->db->update('mobile_terminaux', $maj, array('id_terminal' => (int) $terminal->id_terminal));
        $this->db->insert('mobile_sync_journal', array(
            'ekey' => (int) $ekey,
            'cpuser_id' => (int) $cpuser_id,
            'id_terminal' => (int) $terminal->id_terminal,
            'recu_le' => $this->_now(),
            'nb_recus' => count($ventes),
            'nb_acceptes' => $acc,
            'nb_doublons' => $dbl,
            'nb_rejetes' => $rej,
            'details' => $rej ? json_encode(array_values(array_filter($resultats, function ($r) {
                return $r['statut'] === 'rejete';
            })), JSON_UNESCAPED_UNICODE) : null,
        ));

        return array('resultats' => $resultats, 'acceptes' => $acc, 'doublons' => $dbl, 'rejetes' => $rej);
    }

    // ------------------------------------------------------------------
    // Statut et arrêt
    // ------------------------------------------------------------------

    /**
     * @return array{bloque:bool,motif:string,reste_du:float,chargements_a_arreter:array,arrets:array}
     */
    public function statut($ekey, $cpuser_id)
    {
        $a_arreter = $this->db->query(
            "SELECT ch.id_chargement, ch.code_progr, ch.date_depart, ch.charge_le,
                    COUNT(k.id_ticket) AS nb, COALESCE(SUM(k.prix), 0) AS total
             FROM convoyeur_chargement ch
             JOIN convoyeur_tickets k ON k.id_chargement = ch.id_chargement
                  AND k.statut = 'vendu' AND k.id_arret IS NULL
             WHERE ch.cpuser_id = ?
             GROUP BY ch.id_chargement
             ORDER BY ch.id_chargement",
            array((int) $cpuser_id)
        )->result();
        $arrets = $this->db->query(
            "SELECT id_arret, code_progr, statut, montant_du, montant_remis, reste_du, motif_rejet, arrete_le
             FROM convoyeur_arrets
             WHERE cpuser_id = ? AND statut IN ('en_attente', 'manquant')
             ORDER BY id_arret",
            array((int) $cpuser_id)
        )->result();
        $rejets = $this->db->query(
            "SELECT id_arret, code_progr, motif_rejet, rejete_le FROM convoyeur_arrets
             WHERE cpuser_id = ? AND statut = 'rejete' AND rejete_le >= DATE_SUB(NOW(), INTERVAL 7 DAY)
             ORDER BY id_arret DESC",
            array((int) $cpuser_id)
        )->result();

        $reste = 0.0;
        foreach ($arrets as $a) {
            if ($a->statut === 'manquant') {
                $reste += (float) $a->reste_du;
            }
        }
        $en_attente = 0;
        foreach ($arrets as $a) {
            if ($a->statut === 'en_attente') {
                $en_attente++;
            }
        }
        $motif = '';
        if ($a_arreter) {
            $motif = 'Vous avez des tickets non arrêtés : faites votre arrêt de compte avant de charger un nouveau départ.';
        } elseif ($reste > 0.009) {
            $motif = 'Manquant non soldé de ' . convoyeur_fcfa($reste) . ' : remettez le reste au chef guichet.';
        } elseif ($en_attente >= 2) {
            $motif = 'Deux arrêts sont en attente de validation. Le chef guichet doit en valider au moins un avant de charger un nouveau départ.';
        }

        return array(
            'bloque' => $motif !== '',
            'motif' => $motif,
            'reste_du' => round($reste, 2),
            'chargements_a_arreter' => $a_arreter,
            'arrets' => $arrets,
            'rejets_recents' => $rejets,
        );
    }

    public function recap_arret($cpuser_id, $id_chargement)
    {
        return $this->db->query(
            "SELECT type_destination, libelle_destination, prix, COUNT(*) AS nb, SUM(prix) AS total
             FROM convoyeur_tickets
             WHERE cpuser_id = ? AND id_chargement = ? AND statut = 'vendu' AND id_arret IS NULL
             GROUP BY type_destination, id_destination, libelle_destination, prix
             ORDER BY type_destination = 'terminus', libelle_destination",
            array((int) $cpuser_id, (int) $id_chargement)
        )->result();
    }

    protected function _gares_autorisees($cpuser_id, $id_ligne)
    {
        $row = $this->db->query(
            "SELECT cl.validation, ge.garesid AS gare_dep, ga.idgaresdest AS gare_arr
             FROM lignes lg
             JOIN gare_exp ge ON ge.code_gaexp = lg.gaexp_lg
             JOIN gare_dest ga ON ga.code_gadest = lg.gadest_lg
             LEFT JOIN convoyeur_lignes cl ON cl.id_ligne = lg.ident_ligne AND cl.cpuser_id = ?
             WHERE lg.ident_ligne = ?",
            array((int) $cpuser_id, (string) $id_ligne)
        )->row();
        if (!$row) {
            return array();
        }
        $validation = $row->validation ?: 'depart';
        $gares = array();
        if ($validation !== 'arrivee' && $row->gare_dep !== null && $row->gare_dep !== '') {
            $gares[] = (string) $row->gare_dep;
        }
        if ($validation !== 'depart' && $row->gare_arr !== null && $row->gare_arr !== '') {
            $gares[] = (string) $row->gare_arr;
        }

        return array_values(array_unique($gares));
    }

    /**
     * @return array{ok:bool,erreur:string,arret:object|null}
     */
    public function creer_arret($ekey, $cpuser_id, $roleattribut, $id_terminal, $id_chargement)
    {
        $ch = $this->chargement($id_chargement);
        if (!$ch || (int) $ch->cpuser_id !== (int) $cpuser_id) {
            return array('ok' => false, 'erreur' => 'Départ chargé introuvable.', 'arret' => null);
        }
        $gares = $this->_gares_autorisees($cpuser_id, $ch->id_ligne);
        if (!$gares) {
            return array('ok' => false, 'erreur' => 'Aucune gare de validation pour cette ligne.', 'arret' => null);
        }

        $this->db->trans_start();
        $tot = $this->db->query(
            "SELECT COUNT(*) AS nb, COALESCE(SUM(prix), 0) AS total
             FROM convoyeur_tickets
             WHERE id_chargement = ? AND cpuser_id = ? AND statut = 'vendu' AND id_arret IS NULL
             FOR UPDATE",
            array((int) $id_chargement, (int) $cpuser_id)
        )->row();
        if ((int) $tot->nb === 0) {
            $this->db->update('convoyeur_chargement', array('statut' => 'arrete'), array('id_chargement' => (int) $id_chargement));
            $this->db->trans_complete();

            return array('ok' => true, 'erreur' => '', 'arret' => null);
        }
        $this->db->insert('convoyeur_arrets', array(
            'ekey' => (int) $ekey,
            'id_compagnie' => $ch->id_compagnie,
            'id_ligne' => $ch->id_ligne,
            'gares_autorisees' => implode(',', $gares),
            'cpuser_id' => (int) $cpuser_id,
            'roleattribut' => (int) $roleattribut,
            'id_terminal' => (int) $id_terminal,
            'id_chargement' => (int) $id_chargement,
            'code_progr' => $ch->code_progr,
            'nb_tickets' => (int) $tot->nb,
            'montant_du' => round((float) $tot->total, 2),
            'reste_du' => 0,
            'arrete_le' => $this->_now(),
            'statut' => 'en_attente',
        ));
        $id_arret = (int) $this->db->insert_id();
        $this->db->query(
            "UPDATE convoyeur_tickets SET id_arret = ?
             WHERE id_chargement = ? AND cpuser_id = ? AND statut = 'vendu' AND id_arret IS NULL",
            array($id_arret, (int) $id_chargement, (int) $cpuser_id)
        );
        $this->db->update('convoyeur_chargement', array('statut' => 'arrete'), array('id_chargement' => (int) $id_chargement));
        $this->db->trans_complete();

        if (!$this->db->trans_status()) {
            return array('ok' => false, 'erreur' => 'Arrêt impossible (erreur base de données).', 'arret' => null);
        }

        return array('ok' => true, 'erreur' => '', 'arret' => $this->arret($ekey, $id_arret));
    }

    // ------------------------------------------------------------------
    // Chef guichet : arrêts, remises, rejet, annulation, clôture
    // ------------------------------------------------------------------

    protected function _sql_arrets()
    {
        return "SELECT a.*, u.first_name, u.last_name, ci.telephone, t.code_terminal,
                       lg.nom_ligne, ch.date_depart, ch.paquet_json,
                       c.nom_compagnie
                FROM convoyeur_arrets a
                JOIN compte_user cu ON cu.cpuser_id = a.cpuser_id
                JOIN utilisateurs u ON u.uid = cu.userlog_id
                LEFT JOIN convoyeur_identifiants ci ON ci.cpuser_id = a.cpuser_id
                LEFT JOIN mobile_terminaux t ON t.id_terminal = a.id_terminal
                LEFT JOIN lignes lg ON lg.ident_ligne = a.id_ligne
                LEFT JOIN convoyeur_chargement ch ON ch.id_chargement = a.id_chargement
                LEFT JOIN compagnies c ON c.cle_compagnie = a.id_compagnie
                WHERE a.ekey = ?";
    }

    /**
     * @param string|null $gare idengare du chef ; null = toutes (administration)
     */
    public function arrets($ekey, array $statuts, $gare = null, $du = null, $au = null, $cpuser_id = 0)
    {
        $sql = $this->_sql_arrets();
        $params = array((int) $ekey);
        if ($statuts) {
            $sql .= ' AND a.statut IN (' . implode(',', array_fill(0, count($statuts), '?')) . ')';
            $params = array_merge($params, $statuts);
        }
        if ($gare !== null) {
            $sql .= ' AND FIND_IN_SET(?, a.gares_autorisees) > 0';
            $params[] = (string) $gare;
        }
        if ($du) {
            $sql .= ' AND a.arrete_le >= ?';
            $params[] = $du . ' 00:00:00';
        }
        if ($au) {
            $sql .= ' AND a.arrete_le <= ?';
            $params[] = $au . ' 23:59:59';
        }
        if ($cpuser_id > 0) {
            $sql .= ' AND a.cpuser_id = ?';
            $params[] = (int) $cpuser_id;
        }
        $sql .= ' ORDER BY a.arrete_le DESC';

        return $this->db->query($sql, $params)->result();
    }

    public function arret($ekey, $id_arret)
    {
        return $this->db->query($this->_sql_arrets() . ' AND a.id_arret = ? LIMIT 1', array((int) $ekey, (int) $id_arret))->row();
    }

    public function tickets_arret($id_arret)
    {
        return $this->db->query(
            'SELECT * FROM convoyeur_tickets WHERE id_arret = ? ORDER BY vendu_le, numero_ticket',
            array((int) $id_arret)
        )->result();
    }

    public function remises($id_arret)
    {
        return $this->db->query(
            "SELECT r.*, g.garenom, u.first_name, u.last_name
             FROM convoyeur_arret_remises r
             LEFT JOIN gares g ON g.idengare = r.gare
             LEFT JOIN attributions_role ar ON ar.roleattribut = r.chef_roleattribut
             LEFT JOIN user_login ul ON ul.uid_login = ar.idgestcompte
             LEFT JOIN compte_user cu ON cu.cpuser_id = ul.uid_usercpte
             LEFT JOIN utilisateurs u ON u.uid = cu.userlog_id
             WHERE r.id_arret = ?
             ORDER BY r.remis_le",
            array((int) $id_arret)
        )->result();
    }

    /**
     * Remises encaissées par ce compte, avec la recette créée.
     *
     * @return array
     */
    public function remises_validateur($ekey, $roleattribut, $limite = 15)
    {
        return $this->db->query(
            "SELECT r.id_arret, r.montant, r.remis_le, r.id_recette, r.type, a.code_progr, g.garenom,
                    rec.operavalid, rec.operavalidchef, rec.is_validerecet
             FROM convoyeur_arret_remises r
             JOIN convoyeur_arrets a ON a.id_arret = r.id_arret
             LEFT JOIN gares g ON g.idengare = r.gare
             LEFT JOIN recette rec ON rec.id_recette = r.id_recette
             WHERE a.ekey = ? AND r.chef_roleattribut = ? AND r.id_recette IS NOT NULL
             ORDER BY r.remis_le DESC
             LIMIT " . max(1, (int) $limite),
            array((int) $ekey, (int) $roleattribut)
        )->result();
    }

    protected function _recalculer_arret($id_arret)
    {
        $tot = $this->db->query(
            "SELECT COUNT(*) AS nb, COALESCE(SUM(prix), 0) AS total
             FROM convoyeur_tickets WHERE id_arret = ? AND statut = 'vendu'",
            array((int) $id_arret)
        )->row();
        $this->db->update('convoyeur_arrets', array(
            'nb_tickets' => (int) $tot->nb,
            'montant_du' => round((float) $tot->total, 2),
        ), array('id_arret' => (int) $id_arret));
    }

    /**
     * Remise au chef (initiale ou solde d'un manquant) + recette.
     *
     * @param array $ctx gare, sousgare, caisse, chef_ra, flags_recette (array), nom_convoyeur
     * @return string erreur, '' si OK
     */
    public function enregistrer_remise($ekey, $id_arret, $montant, $manquant_coche, array $ctx)
    {
        $montant = round((float) $montant, 2);
        $this->db->trans_start();
        $a = $this->db->query(
            'SELECT * FROM convoyeur_arrets WHERE id_arret = ? AND ekey = ? FOR UPDATE',
            array((int) $id_arret, (int) $ekey)
        )->row();
        if (!$a) {
            $this->db->trans_complete();
            return 'Arrêt introuvable.';
        }
        if (!in_array((string) $ctx['gare'], explode(',', $a->gares_autorisees), true)) {
            $this->db->trans_complete();
            return "Votre gare n'est pas autorisée à valider cet arrêt.";
        }

        $du = (float) $a->montant_du;
        $fmt = 'convoyeur_fcfa';
        if ($a->statut === 'en_attente') {
            $type = 'initiale';
            if ($montant < 0 || ($montant <= 0 && $du > 0)) {
                $this->db->trans_complete();
                return 'Saisissez le montant réellement remis.';
            }
            $diff = round($montant - $du, 2);
            if ($diff < -0.009 && !$manquant_coche) {
                $this->db->trans_complete();
                return 'Montant remis (' . $fmt($montant) . ') inférieur au montant dû (' . $fmt($du) . ') : cochez « Manquant » pour valider.';
            }
            if ($diff >= -0.009 && $manquant_coche) {
                $this->db->trans_complete();
                return "Case « Manquant » cochée alors que le montant remis couvre le montant dû.";
            }
            $patch = array('montant_remis' => $montant);
            if ($diff < -0.009) {
                $patch['statut'] = 'manquant';
                $patch['reste_du'] = -$diff;
                $patch['surplus'] = 0;
            } else {
                $patch['statut'] = 'solde';
                $patch['reste_du'] = 0;
                $patch['surplus'] = max(0, $diff);
                $patch['solde_le'] = $this->_now();
            }
        } elseif ($a->statut === 'manquant') {
            $type = 'solde_manquant';
            $reste = (float) $a->reste_du;
            if ($montant <= 0 || $montant - $reste > 0.009) {
                $this->db->trans_complete();
                return 'Le montant encaissé doit être compris entre 1 F et le reste dû (' . $fmt($reste) . ').';
            }
            $nouveau_reste = round($reste - $montant, 2);
            $patch = array(
                'montant_remis' => round((float) $a->montant_remis + $montant, 2),
                'reste_du' => max(0, $nouveau_reste),
            );
            if ($nouveau_reste <= 0.009) {
                $patch['statut'] = 'solde';
                $patch['reste_du'] = 0;
                $patch['solde_le'] = $this->_now();
            }
        } else {
            $this->db->trans_complete();
            return "Cet arrêt n'attend plus de remise (" . convoyeur_statut_libelle($a->statut) . ').';
        }

        $id_recette = null;
        if ($montant > 0) {
            $this->load->model('Recette_model', 'm_recette');
            $note = 'Arrêt convoyeur n°' . (int) $a->id_arret . ' — départ ' . $a->code_progr;
            if ($type === 'solde_manquant') {
                $note .= ' — solde manquant';
            } elseif ($patch['statut'] === 'manquant') {
                $note .= ' — manquant ' . $fmt($patch['reste_du']);
            } elseif (!empty($patch['surplus'])) {
                $note .= ' — surplus ' . $fmt($patch['surplus']);
            }
            $id_recette = (int) $this->m_recette->create(array(
                'idcaisse' => (int) $ctx['caisse'],
                'id_genre_recet' => $this->genre_recette_id(),
                'compkey_recet' => $a->id_compagnie !== null ? (int) $a->id_compagnie : null,
                'recetsgid' => (int) $ctx['sousgare'],
                'type_recet' => 'Ticket convoyeur',
                'idopera' => (int) $a->roleattribut,
                'nom' => substr((string) $ctx['nom_convoyeur'], 0, 45),
                'montant_recet' => (int) round($montant),
                'commentaire_recet' => $note,
                'date_recet' => date('Y-m-d'),
                'createdrecet_at' => time(),
            ));
            if ($id_recette > 0 && !empty($ctx['flags_recette'])) {
                $this->m_recette->update($id_recette, $ctx['flags_recette']);
            }
        }
        $this->db->insert('convoyeur_arret_remises', array(
            'id_arret' => (int) $a->id_arret,
            'montant' => $montant,
            'type' => $type,
            'manquant_coche' => $manquant_coche ? 1 : 0,
            'gare' => (string) $ctx['gare'],
            'sousgare' => (int) $ctx['sousgare'],
            'chef_roleattribut' => (int) $ctx['chef_ra'],
            'remis_le' => $this->_now(),
            'id_recette' => $id_recette ?: null,
        ));
        $this->db->update('convoyeur_arrets', $patch, array('id_arret' => (int) $a->id_arret));
        $this->db->trans_complete();

        if (!$this->db->trans_status()) {
            return 'Enregistrement impossible (erreur base de données).';
        }
        convoyeur_journal($ekey, $type === 'initiale' ? 'arret_valide' : 'manquant_encaisse', array(
            'cpuser_cible' => $a->cpuser_id,
            'objet' => 'arret',
            'objet_id' => $a->id_arret,
            'montant' => $montant,
            'details' => array('statut' => $patch['statut'] ?? $a->statut, 'recette' => $id_recette),
        ));

        return '';
    }

    public function rejeter($ekey, $id_arret, $motif, $gare = null)
    {
        $motif = trim((string) $motif);
        if ($motif === '') {
            return 'Le motif du rejet est obligatoire.';
        }
        $a = $this->arret($ekey, $id_arret);
        if (!$a) {
            return 'Arrêt introuvable.';
        }
        if ($gare !== null && !in_array((string) $gare, explode(',', $a->gares_autorisees), true)) {
            return "Votre gare n'est pas autorisée à traiter cet arrêt.";
        }
        if ($a->statut !== 'en_attente' || (float) $a->montant_remis > 0) {
            return 'Seul un arrêt en attente, sans aucune remise, peut être rejeté.';
        }
        $agent = $this->session->userdata('agent') ? $this->session->agent : null;
        $this->db->trans_start();
        $this->db->update('convoyeur_arrets', array(
            'statut' => 'rejete',
            'rejete_par' => $agent && !empty($agent->roleattribut) ? (int) $agent->roleattribut : null,
            'rejete_le' => $this->_now(),
            'motif_rejet' => substr($motif, 0, 255),
        ), array('id_arret' => (int) $id_arret));
        $this->db->update('convoyeur_tickets', array('id_arret' => null), array('id_arret' => (int) $id_arret));
        $this->db->update('convoyeur_chargement', array('statut' => 'arrete'), array('id_chargement' => (int) $a->id_chargement));
        $this->db->trans_complete();
        convoyeur_journal($ekey, 'arret_rejete', array(
            'cpuser_cible' => $a->cpuser_id,
            'objet' => 'arret',
            'objet_id' => $id_arret,
            'montant' => $a->montant_du,
            'motif' => $motif,
        ));

        return '';
    }

    public function annuler_ticket($ekey, $id_ticket, $motif, $gare = null)
    {
        $motif = trim((string) $motif);
        if ($motif === '') {
            return "Le motif d'annulation est obligatoire.";
        }
        $t = $this->db->query(
            'SELECT * FROM convoyeur_tickets WHERE id_ticket = ? AND ekey = ?',
            array((int) $id_ticket, (int) $ekey)
        )->row();
        if (!$t || $t->statut !== 'vendu') {
            return 'Ticket introuvable ou déjà annulé.';
        }
        if ($t->id_arret !== null) {
            $a = $this->arret($ekey, $t->id_arret);
            if (!$a || $a->statut !== 'en_attente' || (float) $a->montant_remis > 0) {
                return "Ticket d'un arrêt déjà traité : annulation impossible.";
            }
            if ($gare !== null && !in_array((string) $gare, explode(',', $a->gares_autorisees), true)) {
                return "Votre gare n'est pas autorisée à traiter cet arrêt.";
            }
        }
        $agent = $this->session->userdata('agent') ? $this->session->agent : null;
        $this->db->update('convoyeur_tickets', array(
            'statut' => 'annule',
            'annule_par' => $agent && !empty($agent->roleattribut) ? (int) $agent->roleattribut : null,
            'annule_le' => $this->_now(),
            'motif_annulation' => substr($motif, 0, 255),
        ), array('id_ticket' => (int) $id_ticket));
        if ($t->id_arret !== null) {
            $this->_recalculer_arret($t->id_arret);
        }
        convoyeur_journal($ekey, 'ticket_annule', array(
            'cpuser_cible' => $t->cpuser_id,
            'objet' => 'ticket',
            'objet_id' => $t->numero_ticket,
            'montant' => $t->prix,
            'motif' => $motif,
        ));

        return '';
    }

    public function cloturer_manquant($ekey, $id_arret, $motif)
    {
        $motif = trim((string) $motif);
        if ($motif === '') {
            return 'Le motif de clôture est obligatoire.';
        }
        $a = $this->arret($ekey, $id_arret);
        if (!$a || $a->statut !== 'manquant') {
            return "Seul un arrêt avec un manquant non soldé peut être clôturé.";
        }
        $agent = $this->session->userdata('agent') ? $this->session->agent : null;
        $this->db->update('convoyeur_arrets', array(
            'statut' => 'cloture',
            'montant_cloture' => $a->reste_du,
            'reste_du' => 0,
            'cloture_par' => $agent && !empty($agent->cpuser_id) ? (int) $agent->cpuser_id : null,
            'cloture_le' => $this->_now(),
            'motif_cloture' => substr($motif, 0, 255),
        ), array('id_arret' => (int) $id_arret, 'statut' => 'manquant'));
        convoyeur_journal($ekey, 'manquant_cloture', array(
            'cpuser_cible' => $a->cpuser_id,
            'objet' => 'arret',
            'objet_id' => $id_arret,
            'montant' => $a->reste_du,
            'motif' => $motif,
        ));

        return '';
    }

    // ------------------------------------------------------------------
    // Paramètres
    // ------------------------------------------------------------------

    public function enregistrer_parametres($ekey, $plafond_tickets, $plafond_heures, $alerte_heures)
    {
        $this->db->query(
            "INSERT INTO convoyeur_parametres (ekey, plafond_tickets, plafond_heures, alerte_arret_heures, updated_at)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE plafond_tickets = VALUES(plafond_tickets),
                plafond_heures = VALUES(plafond_heures),
                alerte_arret_heures = VALUES(alerte_arret_heures),
                updated_at = VALUES(updated_at)",
            array((int) $ekey, max(1, (int) $plafond_tickets), max(1, (int) $plafond_heures), max(1, (int) $alerte_heures), $this->_now())
        );
        convoyeur_journal($ekey, 'parametres_modifies', array('details' => array(
            'plafond_tickets' => (int) $plafond_tickets,
            'plafond_heures' => (int) $plafond_heures,
            'alerte_arret_heures' => (int) $alerte_heures,
        )));
    }

    public function autorises_cloture($ekey)
    {
        return $this->db->query(
            "SELECT a.*, u.first_name, u.last_name, cu.username
             FROM convoyeur_cloture_autorises a
             JOIN compte_user cu ON cu.cpuser_id = a.cpuser_id
             JOIN utilisateurs u ON u.uid = cu.userlog_id
             WHERE a.ekey = ?
             ORDER BY u.last_name",
            array((int) $ekey)
        )->result();
    }

    public function comptes_web($ekey)
    {
        return $this->db->query(
            "SELECT DISTINCT cu.cpuser_id, cu.username, u.first_name, u.last_name
             FROM compte_user cu
             JOIN utilisateurs u ON u.uid = cu.userlog_id
             JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
             JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
             WHERE u.cle_comp = ?
               AND ar.userole NOT IN (1, 17, 21, " . (int) CONVOYEUR_ROLE . ")
               AND IFNULL(ar.activer_role, 0) = 0
             ORDER BY u.last_name, u.first_name",
            array((int) $ekey)
        )->result();
    }

    public function autoriser_cloture($ekey, $cpuser_id, $oui)
    {
        if ($oui) {
            $agent = $this->session->userdata('agent') ? $this->session->agent : null;
            $this->db->query(
                'INSERT IGNORE INTO convoyeur_cloture_autorises (ekey, cpuser_id, ajoute_par, ajoute_le) VALUES (?, ?, ?, ?)',
                array((int) $ekey, (int) $cpuser_id, $agent && !empty($agent->cpuser_id) ? (int) $agent->cpuser_id : null, $this->_now())
            );
        } else {
            $this->db->delete('convoyeur_cloture_autorises', array('ekey' => (int) $ekey, 'cpuser_id' => (int) $cpuser_id));
        }
        convoyeur_journal($ekey, $oui ? 'cloture_autorisation_ajoutee' : 'cloture_autorisation_retiree', array(
            'objet' => 'compte',
            'objet_id' => $cpuser_id,
        ));
    }

    // ------------------------------------------------------------------
    // États et journal
    // ------------------------------------------------------------------

    public function etat_recettes($ekey, $du, $au, $cpuser_id = 0, $gare = null)
    {
        $sql = "SELECT k.cpuser_id, MAX(u.first_name) AS first_name, MAX(u.last_name) AS last_name,
                       k.date_depart, k.code_progr, MAX(lg.nom_ligne) AS nom_ligne,
                       k.type_destination, k.libelle_destination, k.prix,
                       COUNT(*) AS nb, SUM(k.prix) AS total,
                       MAX(a.statut) AS statut_arret, MAX(k.id_arret) AS id_arret
                FROM convoyeur_tickets k
                JOIN compte_user cu ON cu.cpuser_id = k.cpuser_id
                JOIN utilisateurs u ON u.uid = cu.userlog_id
                LEFT JOIN convoyeur_chargement ch ON ch.id_chargement = k.id_chargement
                LEFT JOIN lignes lg ON lg.ident_ligne = ch.id_ligne
                LEFT JOIN convoyeur_arrets a ON a.id_arret = k.id_arret
                WHERE k.ekey = ? AND k.statut = 'vendu' AND k.date_depart BETWEEN ? AND ?";
        $params = array((int) $ekey, $du, $au);
        if ($cpuser_id > 0) {
            $sql .= ' AND k.cpuser_id = ?';
            $params[] = (int) $cpuser_id;
        }
        if ($gare !== null) {
            $sql .= ' AND (a.id_arret IS NULL OR FIND_IN_SET(?, a.gares_autorisees) > 0)';
            $params[] = (string) $gare;
        }
        $sql .= ' GROUP BY k.cpuser_id, k.date_depart, k.code_progr, k.type_destination, k.id_destination, k.libelle_destination, k.prix
                  ORDER BY last_name, k.date_depart, k.code_progr, k.type_destination = \'terminus\', k.libelle_destination';

        return $this->db->query($sql, $params)->result();
    }

    public function etat_versements($ekey, $du, $au, $cpuser_id = 0, $gare = null)
    {
        $sql = "SELECT r.*, a.code_progr, a.montant_du, a.montant_remis, a.reste_du, a.surplus, a.statut,
                       a.cpuser_id, cv.first_name AS conv_prenom, cv.last_name AS conv_nom,
                       g.garenom, uc.first_name AS chef_prenom, uc.last_name AS chef_nom
                FROM convoyeur_arret_remises r
                JOIN convoyeur_arrets a ON a.id_arret = r.id_arret
                JOIN compte_user cuc ON cuc.cpuser_id = a.cpuser_id
                JOIN utilisateurs cv ON cv.uid = cuc.userlog_id
                LEFT JOIN gares g ON g.idengare = r.gare
                LEFT JOIN attributions_role ar ON ar.roleattribut = r.chef_roleattribut
                LEFT JOIN user_login ul ON ul.uid_login = ar.idgestcompte
                LEFT JOIN compte_user cu ON cu.cpuser_id = ul.uid_usercpte
                LEFT JOIN utilisateurs uc ON uc.uid = cu.userlog_id
                WHERE a.ekey = ? AND r.remis_le BETWEEN ? AND ?";
        $params = array((int) $ekey, $du . ' 00:00:00', $au . ' 23:59:59');
        if ($cpuser_id > 0) {
            $sql .= ' AND a.cpuser_id = ?';
            $params[] = (int) $cpuser_id;
        }
        if ($gare !== null) {
            $sql .= ' AND r.gare = ?';
            $params[] = (string) $gare;
        }
        $sql .= ' ORDER BY r.remis_le';

        return $this->db->query($sql, $params)->result();
    }

    public function journal($ekey, $action = '', $cpuser_id = 0, $du = null, $au = null)
    {
        $sql = "SELECT j.*, ua.first_name AS auteur_prenom, ua.last_name AS auteur_nom,
                       uc.first_name AS cible_prenom, uc.last_name AS cible_nom
                FROM convoyeur_journal j
                LEFT JOIN compte_user ca ON ca.cpuser_id = j.auteur_cpuser
                LEFT JOIN utilisateurs ua ON ua.uid = ca.userlog_id
                LEFT JOIN compte_user cc ON cc.cpuser_id = j.cpuser_cible
                LEFT JOIN utilisateurs uc ON uc.uid = cc.userlog_id
                WHERE j.ekey = ?";
        $params = array((int) $ekey);
        if ($action !== '') {
            $sql .= ' AND j.action = ?';
            $params[] = $action;
        }
        if ($cpuser_id > 0) {
            $sql .= ' AND j.cpuser_cible = ?';
            $params[] = (int) $cpuser_id;
        }
        if ($du) {
            $sql .= ' AND j.cree_le >= ?';
            $params[] = $du . ' 00:00:00';
        }
        if ($au) {
            $sql .= ' AND j.cree_le <= ?';
            $params[] = $au . ' 23:59:59';
        }
        $sql .= ' ORDER BY j.id DESC LIMIT 500';

        return $this->db->query($sql, $params)->result();
    }

    /**
     * Alertes : arrêts non faits au-delà du délai, trous de numérotation par terminal.
     */
    public function alertes($ekey)
    {
        $params = convoyeur_parametres($ekey);
        $retards = $this->db->query(
            "SELECT ch.id_chargement, ch.code_progr, ch.charge_le,
                    MAX(u.first_name) AS first_name, MAX(u.last_name) AS last_name, MAX(ci.telephone) AS telephone,
                    COUNT(k.id_ticket) AS nb
             FROM convoyeur_chargement ch
             JOIN compte_user cu ON cu.cpuser_id = ch.cpuser_id
             JOIN utilisateurs u ON u.uid = cu.userlog_id
             LEFT JOIN convoyeur_identifiants ci ON ci.cpuser_id = ch.cpuser_id
             LEFT JOIN convoyeur_tickets k ON k.id_chargement = ch.id_chargement AND k.id_arret IS NULL AND k.statut = 'vendu'
             WHERE ch.ekey = ?
               AND ch.charge_le < DATE_SUB(NOW(), INTERVAL ? HOUR)
               AND (ch.statut = 'ouvert' OR k.id_ticket IS NOT NULL)
             GROUP BY ch.id_chargement
             ORDER BY ch.charge_le",
            array((int) $ekey, $params['alerte_arret_heures'])
        )->result();

        $trous = array();
        $rows = $this->db->query(
            "SELECT t.code_terminal, SUBSTRING(k.numero_ticket, 2, 6) AS jour,
                    COUNT(*) AS nb, MAX(CAST(RIGHT(k.numero_ticket, 4) AS UNSIGNED)) AS maxi
             FROM convoyeur_tickets k
             JOIN mobile_terminaux t ON t.id_terminal = k.id_terminal
             WHERE k.ekey = ? AND k.synchronise_le >= DATE_SUB(NOW(), INTERVAL 30 DAY)
             GROUP BY t.code_terminal, jour
             HAVING nb < maxi
             ORDER BY jour DESC",
            array((int) $ekey)
        )->result();
        foreach ($rows as $r) {
            $trous[] = $r;
        }

        return array('retards' => $retards, 'trous' => $trous);
    }

    // ------------------------------------------------------------------
    // Menus convoyeur par profil
    // ------------------------------------------------------------------

    public function assurer_menus()
    {
        if ($this->db->table_exists('convoyeur_menu_profils')) {
            return;
        }
        $this->db->query(
            "CREATE TABLE IF NOT EXISTS convoyeur_menu_profils (
                ekey INT NOT NULL,
                userole INT NOT NULL,
                menu VARCHAR(20) NOT NULL,
                visible TINYINT(1) NOT NULL DEFAULT 0,
                updated_at DATETIME NOT NULL,
                PRIMARY KEY (ekey, userole, menu)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8"
        );
        unset($this->db->data_cache['table_names']);
    }

    /**
     * Profils réglables. Administrateur, vente escale et convoyeur restent hors grille.
     *
     * @return array userole => libellé
     */
    public function profils_menus()
    {
        $noms = array(
            '2' => 'Superviseur',
            '3' => 'Agent d\'appel',
            '4' => 'Caissier',
            '5' => 'Chef guichet',
            '6' => 'Vendeur guichet',
            '7' => 'Comptable',
            '8' => 'Chef de gare',
            '9' => 'Superviseur courrier',
            '10' => 'Vente mobile',
            '11' => 'Ressources humaines',
            '12' => 'Agent bagage',
            '13' => 'Superviseur d\'agence',
            '14' => 'Superviseur de site',
            '15' => 'Aide programmeur',
            '16' => 'Aide chef guichet',
            '18' => 'Caissier adjoint',
            '19' => 'Tableau de bord',
            '20' => 'Livraison',
            '21' => 'Décideur',
        );
        $out = array();
        $rows = $this->db->query(
            'SELECT id_rols, type_rols FROM user_roles WHERE id_rols NOT IN (1, 17, 22) ORDER BY id_rols'
        )->result();
        foreach ($rows as $r) {
            $id = (string) $r->id_rols;
            $out[$id] = isset($noms[$id]) ? $noms[$id] : (string) $r->type_rols;
        }

        return $out;
    }

    public function menu_visible($ekey, $userole, $menu)
    {
        if ((string) $userole === '1') {
            return true;
        }
        if ((string) $menu === 'permissions') {
            return false;
        }
        $this->assurer_menus();
        $row = $this->db->query(
            'SELECT visible FROM convoyeur_menu_profils WHERE ekey = ? AND userole = ? AND menu = ?',
            array((int) $ekey, (int) $userole, (string) $menu)
        )->row();
        if ($row) {
            return ((int) $row->visible) === 1;
        }

        return convoyeur_menu_defaut($userole, $menu);
    }

    /**
     * @return array<string, array<string, bool>>
     */
    public function matrice_menus($ekey)
    {
        $this->assurer_menus();
        $matrice = array();
        foreach (array_keys($this->profils_menus()) as $role) {
            foreach (array_keys(convoyeur_menus_reglables()) as $menu) {
                $matrice[$role][$menu] = $this->menu_visible($ekey, $role, $menu);
            }
        }

        return $matrice;
    }

    public function enregistrer_menus($ekey, array $coches)
    {
        $this->assurer_menus();
        $maintenant = $this->_now();
        $details = array();
        foreach (array_keys($this->profils_menus()) as $role) {
            $details[$role] = array();
            foreach (array_keys(convoyeur_menus_reglables()) as $menu) {
                $visible = !empty($coches[$role][$menu]) ? 1 : 0;
                $details[$role][$menu] = $visible;
                $this->db->query(
                    'INSERT INTO convoyeur_menu_profils (ekey, userole, menu, visible, updated_at)
                     VALUES (?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE visible = VALUES(visible), updated_at = VALUES(updated_at)',
                    array((int) $ekey, (int) $role, $menu, $visible, $maintenant)
                );
            }
        }
        convoyeur_journal($ekey, 'menus_modifies', array('details' => $details));
    }
}
