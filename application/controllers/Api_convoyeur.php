<?php defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * API de l'application mobile convoyeur (jeton Bearer, sans session web).
 */
class Api_convoyeur extends MY_Controller
{
    /** @var object|null */
    protected $conv;

    public function __construct()
    {
        parent::__construct();
        $this->load->helper(array('convoyeur', 'passwordhash', 'ticket_prix'));
        $this->load->model('Convoyeur_model', 'm_convoyeur');
    }

    protected function _json($status, array $data)
    {
        if (function_exists('session_release_lock')) {
            session_release_lock();
        }
        $this->output
            ->set_status_header($status)
            ->set_content_type('application/json')
            ->set_output(json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))
            ->_display();
        exit;
    }

    protected function _erreur($status, $code, $message, array $extra = array())
    {
        $this->_json($status, array_merge(array('ok' => false, 'code' => $code, 'message' => $message), $extra));
    }

    protected function _corps()
    {
        $data = json_decode((string) file_get_contents('php://input'), true);

        return is_array($data) ? $data : array();
    }

    protected function _exiger_post()
    {
        if (strtoupper((string) $this->input->method()) !== 'POST') {
            $this->_erreur(405, 'methode', 'Méthode non autorisée.');
        }
    }

    protected function _jeton_entete()
    {
        $h = (string) $this->input->get_request_header('Authorization', true);
        if (stripos($h, 'Bearer ') === 0) {
            return trim(substr($h, 7));
        }

        return '';
    }

    /**
     * @param bool $mdp_change_requis false pour les routes autorisées avant le choix du mot de passe
     */
    protected function _auth($mdp_change_requis = true)
    {
        if (!convoyeur_tables_pretes()) {
            $this->_erreur(503, 'indisponible', 'Service convoyeur non installé sur ce serveur.');
        }
        $conv = $this->m_convoyeur->jeton_valide($this->_jeton_entete());
        if (!$conv) {
            $this->_erreur(401, 'jeton', 'Session expirée : reconnectez-vous.');
        }
        if ((int) $conv->activer !== 0) {
            $this->_erreur(403, 'compte_desactive', 'Compte désactivé. Contactez l\'administrateur.');
        }
        if ((int) $conv->terminal_actif !== 1) {
            $this->_erreur(403, 'terminal_inactif', 'Ce terminal a été désactivé.');
        }
        if ($mdp_change_requis && (int) $conv->mdp_a_changer === 1) {
            $this->_erreur(403, 'mdp_a_changer', 'Choisissez votre mot de passe personnel.');
        }
        $this->conv = $conv;

        return $conv;
    }

    protected function _profil($conv)
    {
        return array(
            'nom' => trim($conv->first_name . ' ' . $conv->last_name),
            'telephone' => (string) $conv->telephone,
            'mdp_a_changer' => (int) $conv->mdp_a_changer === 1,
        );
    }

    // POST /api/convoyeur/declarer {device_id} — fin d'installation, avant toute connexion
    public function declarer()
    {
        $this->_exiger_post();
        if (!convoyeur_tables_pretes()) {
            $this->_erreur(503, 'indisponible', 'Service convoyeur non installé sur ce serveur.');
        }
        $b = $this->_corps();
        $device = trim((string) (isset($b['device_id']) ? $b['device_id'] : ''));
        if ($device === '' || strlen($device) > 80) {
            $this->_erreur(400, 'champs', 'Identifiant du terminal obligatoire.');
        }
        $ekey = $this->m_convoyeur->ekey_unique();
        if ($ekey <= 0) {
            $this->_erreur(503, 'indisponible', 'Entreprise introuvable pour enregistrer ce terminal.');
        }
        $terminal = $this->m_convoyeur->terminal_declarer($ekey, $device);
        if (!$terminal) {
            $this->_erreur(400, 'champs', 'Identifiant du terminal obligatoire.');
        }
        $this->_json(200, array(
            'ok' => true,
            'terminal' => array(
                'code' => $terminal->code_terminal,
                'valide' => (int) $terminal->actif === 1,
            ),
        ));
    }

    // POST /api/convoyeur/login {telephone, mot_de_passe, device_id}
    public function login()
    {
        $this->_exiger_post();
        if (!convoyeur_tables_pretes()) {
            $this->_erreur(503, 'indisponible', 'Service convoyeur non installé sur ce serveur.');
        }
        $b = $this->_corps();
        $tel = convoyeur_tel_normaliser(isset($b['telephone']) ? $b['telephone'] : '');
        $mdp = isset($b['mot_de_passe']) ? (string) $b['mot_de_passe'] : '';
        $device = trim((string) (isset($b['device_id']) ? $b['device_id'] : ''));
        if ($tel === '' || $mdp === '' || $device === '') {
            $this->_erreur(400, 'champs', 'Téléphone, mot de passe et identifiant du terminal sont obligatoires.');
        }

        $u = $this->m_convoyeur->auth_par_telephone($tel);
        if (!$u) {
            $this->_erreur(401, 'identifiants', 'Téléphone ou mot de passe incorrect.');
        }
        if ($u->bloque_jusqua !== null && strtotime($u->bloque_jusqua) > time()) {
            $this->_erreur(423, 'bloque', 'Trop d\'essais : connexion bloquée jusqu\'à ' . date('H:i', strtotime($u->bloque_jusqua)) . '.');
        }
        if (!password_check($mdp, $u->upassword) && !password_check($mdp, $u->confirm_password)) {
            $this->m_convoyeur->echec_connexion($u->cpuser_id);
            convoyeur_journal($u->ekey, 'connexion_echec', array(
                'cpuser_cible' => $u->cpuser_id,
                'objet' => 'terminal',
                'objet_id' => substr($device, 0, 64),
                'auteur_cpuser' => $u->cpuser_id,
            ));
            $this->_erreur(401, 'identifiants', 'Téléphone ou mot de passe incorrect.');
        }
        if ((int) $u->activer !== 0) {
            $this->_erreur(403, 'compte_desactive', 'Compte désactivé. Contactez l\'administrateur.');
        }

        $terminal = $this->m_convoyeur->terminal_en_attente($u->ekey, $device, $u->cpuser_id);
        if ((int) $terminal->actif !== 1) {
            $this->_erreur(403, 'terminal_inactif',
                'Terminal ' . $terminal->code_terminal . ' en attente de validation : demandez à l\'administrateur de le valider.',
                array('code_terminal' => $terminal->code_terminal));
        }

        $this->m_convoyeur->connexion_reussie($u->cpuser_id);
        $this->m_convoyeur->terminal_noter_connexion($terminal->id_terminal, $u->cpuser_id);
        convoyeur_journal($u->ekey, 'connexion_ok', array(
            'cpuser_cible' => $u->cpuser_id,
            'objet' => 'terminal',
            'objet_id' => $terminal->id_terminal,
            'auteur_cpuser' => $u->cpuser_id,
        ));
        $jeton = $this->m_convoyeur->emettre_jeton($u->cpuser_id, $terminal->id_terminal);
        $this->_json(200, array(
            'ok' => true,
            'jeton' => $jeton['jeton'],
            'expire_le' => $jeton['expire_le'],
            'convoyeur' => array(
                'nom' => trim($u->first_name . ' ' . $u->last_name),
                'telephone' => $tel,
                'mdp_a_changer' => (int) $u->mdp_a_changer === 1,
            ),
            'terminal' => array('code' => $terminal->code_terminal),
        ));
    }

    // POST /api/convoyeur/mot-de-passe {ancien, nouveau, confirmation}
    public function mot_de_passe()
    {
        $this->_exiger_post();
        $conv = $this->_auth(false);
        $b = $this->_corps();
        $ancien = isset($b['ancien']) ? (string) $b['ancien'] : '';
        $nouveau = isset($b['nouveau']) ? (string) $b['nouveau'] : '';
        $confirmation = isset($b['confirmation']) ? (string) $b['confirmation'] : '';
        if (!password_check($ancien, $conv->upassword)) {
            $this->_erreur(400, 'ancien', 'Mot de passe actuel incorrect.');
        }
        if ($nouveau !== $confirmation) {
            $this->_erreur(400, 'confirmation', 'La confirmation ne correspond pas au nouveau mot de passe.');
        }
        $err = convoyeur_mdp_erreur($nouveau, $conv->telephone, $conv->upassword);
        if ($err !== '') {
            $this->_erreur(400, 'regle', $err);
        }
        $this->m_convoyeur->changer_mdp($conv->cpuser_id, $nouveau);
        convoyeur_journal($conv->ekey, 'mdp_personnel_defini', array(
            'cpuser_cible' => $conv->cpuser_id,
            'objet' => 'compte',
            'objet_id' => $conv->cpuser_id,
            'auteur_cpuser' => $conv->cpuser_id,
        ));
        $this->_json(200, array('ok' => true, 'message' => 'Mot de passe enregistré.'));
    }

    // POST /api/convoyeur/refresh
    public function refresh()
    {
        $this->_exiger_post();
        $conv = $this->_auth(false);
        $this->m_convoyeur->revoquer_jeton($conv->id_jeton);
        $jeton = $this->m_convoyeur->emettre_jeton($conv->cpuser_id, $conv->id_terminal);
        $this->_json(200, array('ok' => true, 'jeton' => $jeton['jeton'], 'expire_le' => $jeton['expire_le']));
    }

    // POST /api/convoyeur/deconnexion
    public function deconnexion()
    {
        $this->_exiger_post();
        $conv = $this->_auth(false);
        $this->m_convoyeur->revoquer_jeton($conv->id_jeton);
        $this->_json(200, array('ok' => true));
    }

    // GET /api/convoyeur/statut
    public function statut()
    {
        $conv = $this->_auth();
        $s = $this->m_convoyeur->statut($conv->ekey, $conv->cpuser_id);
        $this->_json(200, array(
            'ok' => true,
            'convoyeur' => $this->_profil($conv),
            'terminal' => array('code' => $conv->code_terminal),
            'bloque' => $s['bloque'],
            'motif' => $s['motif'],
            'reste_du' => $s['reste_du'],
            'a_arreter' => array_map(function ($c) {
                return array(
                    'id_chargement' => (int) $c->id_chargement,
                    'code_progr' => $c->code_progr,
                    'date_depart' => $c->date_depart,
                    'nb_tickets' => (int) $c->nb,
                    'total' => (float) $c->total,
                );
            }, $s['chargements_a_arreter']),
            'arrets' => array_map(function ($a) {
                return array(
                    'id_arret' => (int) $a->id_arret,
                    'code_progr' => $a->code_progr,
                    'statut' => $a->statut,
                    'statut_libelle' => convoyeur_statut_libelle($a->statut),
                    'montant_du' => (float) $a->montant_du,
                    'montant_remis' => (float) $a->montant_remis,
                    'reste_du' => (float) $a->reste_du,
                );
            }, $s['arrets']),
            'rejets' => array_map(function ($r) {
                return array('id_arret' => (int) $r->id_arret, 'code_progr' => $r->code_progr, 'motif' => $r->motif_rejet);
            }, $s['rejets_recents']),
        ));
    }

    // GET /api/convoyeur/departs
    public function departs()
    {
        $conv = $this->_auth();
        $out = array();
        foreach ($this->m_convoyeur->programmes_du_jour($conv->cpuser_id) as $p) {
            $out[] = array(
                'code_progr' => $p->code_progr,
                'date_depart' => $p->date_progr,
                'heure' => $p->heure ? substr((string) $p->heure, 0, 5) : '',
                'ident_ligne' => $p->ident_ligne,
                'ligne' => $p->nom_ligne,
                'gare_depart' => $p->gare_depart,
                'gare_arrivee' => $p->gare_arrivee,
            );
        }
        $lignes = array();
        foreach ($this->m_convoyeur->lignes_du_jour($conv->cpuser_id) as $lg) {
            $lignes[] = array(
                'ident_ligne' => $lg->ident_ligne,
                'nom_ligne' => $lg->nom_ligne,
                'gare_depart' => $lg->gare_depart,
                'gare_arrivee' => $lg->gare_arrivee,
                'nb_programmes' => (int) $lg->nb_programmes,
            );
        }
        $this->_json(200, array('ok' => true, 'departs' => $out, 'lignes' => $lignes));
    }

    // POST /api/convoyeur/depart/{code_progr} : chargement du paquet hors ligne
    public function depart($code_progr = null)
    {
        $this->_exiger_post();
        $conv = $this->_auth();
        $code_progr = rawurldecode((string) $code_progr);
        $res = $this->m_convoyeur->charger_depart($conv->ekey, $conv->cpuser_id, $conv->id_terminal, $code_progr);
        if (!$res['ok']) {
            $this->_erreur(409, 'chargement', $res['erreur']);
        }
        convoyeur_journal($conv->ekey, 'depart_charge', array(
            'cpuser_cible' => $conv->cpuser_id,
            'objet' => 'chargement',
            'objet_id' => $res['chargement']['id_chargement'],
            'details' => array('code_progr' => $code_progr, 'terminal' => $conv->code_terminal),
            'auteur_cpuser' => $conv->cpuser_id,
        ));
        $this->_json(200, array('ok' => true, 'chargement' => $res['chargement']));
    }

    // POST /api/convoyeur/ventes {ventes: [...]}
    public function ventes()
    {
        $this->_exiger_post();
        $conv = $this->_auth();
        $b = $this->_corps();
        $ventes = isset($b['ventes']) && is_array($b['ventes']) ? $b['ventes'] : array();
        if (count($ventes) > 500) {
            $this->_erreur(413, 'lot', 'Lot trop volumineux (500 ventes maximum).');
        }
        $terminal = $this->m_convoyeur->terminal($conv->id_terminal);
        $r = $this->m_convoyeur->recevoir_ventes($conv->ekey, $conv->cpuser_id, $terminal, $ventes);
        $this->_json(200, array(
            'ok' => true,
            'acceptes' => $r['acceptes'],
            'doublons' => $r['doublons'],
            'rejetes' => $r['rejetes'],
            'resultats' => $r['resultats'],
        ));
    }

    // GET /api/convoyeur/arret/recap?id_chargement=
    public function arret_recap()
    {
        $conv = $this->_auth();
        $id = (int) $this->input->get('id_chargement');
        $lignes = $this->m_convoyeur->recap_arret($conv->cpuser_id, $id);
        $nb = 0;
        $total = 0.0;
        $out = array();
        foreach ($lignes as $l) {
            $nb += (int) $l->nb;
            $total += (float) $l->total;
            $out[] = array(
                'destination' => $l->libelle_destination,
                'type' => $l->type_destination,
                'prix' => (float) $l->prix,
                'nb' => (int) $l->nb,
                'total' => (float) $l->total,
            );
        }
        $this->_json(200, array('ok' => true, 'id_chargement' => $id, 'nb_tickets' => $nb, 'total' => $total, 'lignes' => $out));
    }

    // POST /api/convoyeur/arret {id_chargement, non_synchronises}
    public function arret()
    {
        $this->_exiger_post();
        $conv = $this->_auth();
        $b = $this->_corps();
        if (!empty($b['non_synchronises'])) {
            $this->_erreur(409, 'non_synchronise', 'Des ventes ne sont pas encore envoyées : passez en ligne et synchronisez avant l\'arrêt.');
        }
        $res = $this->m_convoyeur->creer_arret(
            $conv->ekey,
            $conv->cpuser_id,
            $conv->roleattribut,
            $conv->id_terminal,
            isset($b['id_chargement']) ? (int) $b['id_chargement'] : 0
        );
        if (!$res['ok']) {
            $this->_erreur(409, 'arret', $res['erreur']);
        }
        $a = $res['arret'];
        if ($a) {
            convoyeur_journal($conv->ekey, 'arret_cree', array(
                'cpuser_cible' => $conv->cpuser_id,
                'objet' => 'arret',
                'objet_id' => $a->id_arret,
                'montant' => $a->montant_du,
                'auteur_cpuser' => $conv->cpuser_id,
            ));
        }
        $this->_json(200, array(
            'ok' => true,
            'arret' => $a ? array(
                'id_arret' => (int) $a->id_arret,
                'code_progr' => $a->code_progr,
                'ligne' => $a->nom_ligne,
                'nb_tickets' => (int) $a->nb_tickets,
                'montant_du' => (float) $a->montant_du,
                'arrete_le' => $a->arrete_le,
                'statut' => $a->statut,
                'lignes' => array_map(function ($l) {
                    return array('destination' => $l->libelle_destination, 'nb' => (int) $l->nb, 'total' => (float) $l->total);
                }, $this->_recap_arret_cree($a->id_arret)),
            ) : null,
            'message' => $a ? 'Arrêt enregistré : remettez l\'argent au chef guichet.' : 'Aucun ticket à arrêter.',
        ));
    }

    protected function _recap_arret_cree($id_arret)
    {
        return $this->db->query(
            "SELECT libelle_destination, COUNT(*) AS nb, SUM(prix) AS total
             FROM convoyeur_tickets WHERE id_arret = ? AND statut = 'vendu'
             GROUP BY libelle_destination ORDER BY libelle_destination",
            array((int) $id_arret)
        )->result();
    }
}
