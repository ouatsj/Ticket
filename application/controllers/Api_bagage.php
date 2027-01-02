<?php defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * API de l'application Android agent bagage (rôle 12).
 * Jeton Bearer, sans session web. N'appelle pas les contrôleurs guichet.
 */
class Api_bagage extends MY_Controller
{
    /** @var object|null */
    protected $session_bagage;

    public function __construct()
    {
        parent::__construct();
        $this->load->helper(array('bagage_mobile', 'passwordhash', 'compte_arret'));
        $this->load->model('Bagage_mobile_model', 'm_bagage_mobile');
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

    protected function _exiger_get()
    {
        if (strtoupper((string) $this->input->method()) !== 'GET') {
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

    protected function _tables()
    {
        if (!bagage_mobile_tables_pretes()) {
            $this->_erreur(503, 'indisponible', 'Service bagage mobile non installé sur ce serveur.');
        }
    }

    protected function _auth($gare_requise = false)
    {
        $this->_tables();
        $row = $this->m_bagage_mobile->jeton_valide($this->_jeton_entete());
        if (!$row) {
            $this->_erreur(401, 'jeton', 'Session expirée : reconnectez-vous.');
        }
        if ((int) $row->activer !== 0) {
            $this->_erreur(403, 'compte_desactive', 'Compte désactivé. Contactez l\'administrateur.');
        }
        if ((int) $row->terminal_actif !== 1) {
            $this->_erreur(403, 'terminal_inactif', 'Ce terminal a été désactivé.');
        }
        $attrs = $this->m_bagage_mobile->attributions_role12($row->cpuser_id);
        if (empty($attrs)) {
            $this->_erreur(403, 'role', 'Ce compte n\'est pas un agent bagage.');
        }
        if ($gare_requise && (empty($row->idgare) || (int) $row->idsousgare <= 0 || (int) $row->roleattribut <= 0)) {
            $this->_erreur(409, 'gare_requise', 'Choisissez la gare et la sous-gare.');
        }
        $this->session_bagage = $row;

        return $row;
    }

    public function index()
    {
        $this->_erreur(404, 'route', 'Route API bagage inconnue.');
    }

    // POST /api/bagage/login {username, mot_de_passe, device_id}
    public function login()
    {
        $this->_exiger_post();
        $this->_tables();
        $b = $this->_corps();
        $username = trim((string) (isset($b['username']) ? $b['username'] : ''));
        $mdp = (string) (isset($b['mot_de_passe']) ? $b['mot_de_passe'] : '');
        $device = trim((string) (isset($b['device_id']) ? $b['device_id'] : ''));
        if ($username === '' || $mdp === '' || $device === '') {
            $this->_erreur(400, 'champs', 'Identifiant, mot de passe et terminal sont obligatoires.');
        }

        $candidats = $this->m_bagage_mobile->compte_par_username($username);
        if ($candidats === false) {
            $this->_erreur(503, 'indisponible', 'Service temporairement indisponible.');
        }

        $compte = null;
        foreach ($candidats as $row) {
            if (password_check($mdp, $row->upassword) || password_check($mdp, $row->confirm_password)) {
                $compte = $row;
                break;
            }
        }
        if (!$compte) {
            $this->_erreur(401, 'identifiants', 'Identifiant ou mot de passe incorrect.');
        }
        if ((int) $compte->activer === 1) {
            $this->_erreur(403, 'compte_desactive', 'Compte désactivé. Contactez l\'administrateur.');
        }

        $attrs = $this->m_bagage_mobile->attributions_role12($compte->cpuser_id);
        if (empty($attrs)) {
            $this->_erreur(403, 'role', 'Ce compte n\'est pas un agent bagage.');
        }

        $ekey = (int) $attrs[0]->ekey;
        $terminal = $this->m_bagage_mobile->terminal_pour_appareil($ekey, $device, $compte->cpuser_id);
        if (!$terminal || (int) $terminal->actif !== 1) {
            $this->_erreur(403, 'terminal_inactif', 'Ce terminal a été désactivé.');
        }

        $jeton = $this->m_bagage_mobile->emettre_jeton($compte->cpuser_id, $terminal->id_terminal);
        $this->_json(200, array(
            'ok' => true,
            'jeton' => $jeton['jeton'],
            'expire_le' => $jeton['expire_le'],
            'agent' => array(
                'nom' => trim($compte->first_name . ' ' . $compte->last_name),
                'username' => (string) $compte->username,
                'cpuser_id' => (int) $compte->cpuser_id,
            ),
            'terminal' => array('code' => (string) $terminal->code_terminal),
            'gares' => $this->m_bagage_mobile->gares_avec_sousgares($compte->cpuser_id),
        ));
    }

    // GET /api/bagage/gares
    public function gares()
    {
        $this->_exiger_get();
        $session = $this->_auth(false);
        $this->_json(200, array(
            'ok' => true,
            'gares' => $this->m_bagage_mobile->gares_avec_sousgares($session->cpuser_id),
        ));
    }

    // POST /api/bagage/gare {idengare, idsousgare}
    public function gare()
    {
        $this->_exiger_post();
        $session = $this->_auth(false);
        $b = $this->_corps();
        $idengare = trim((string) (isset($b['idengare']) ? $b['idengare'] : ''));
        $idsousgare = (int) (isset($b['idsousgare']) ? $b['idsousgare'] : 0);
        if ($idengare === '' || $idsousgare <= 0) {
            $this->_erreur(400, 'champs', 'Gare et sous-gare sont obligatoires.');
        }

        $res = $this->m_bagage_mobile->choisir_gare($session->id_jeton, $session->cpuser_id, $idengare, $idsousgare);
        if (empty($res['ok'])) {
            $this->_erreur(403, 'gare', $res['erreur']);
        }

        $this->_json(200, array('ok' => true, 'gare' => $res['gare']));
    }

    // GET /api/bagage/accueil
    public function accueil()
    {
        $this->_exiger_get();
        $session = $this->_auth(true);
        $this->_json(200, array_merge(array('ok' => true), $this->m_bagage_mobile->accueil($session)));
    }

    // POST /api/bagage/deconnexion
    public function deconnexion()
    {
        $this->_exiger_post();
        $session = $this->_auth(false);
        $this->m_bagage_mobile->revoquer_jeton($session->id_jeton);
        $this->_json(200, array('ok' => true));
    }

    protected function _exiger_facturation($session)
    {
        if (!$this->m_bagage_mobile->facturation_autorisee($session)) {
            $this->_erreur(403, 'facturation', $this->m_bagage_mobile->motif_blocage($session));
        }
    }

    protected function _reponse_facturation($session, array $res)
    {
        if (empty($res['ok'])) {
            $this->_erreur(400, 'facturation', isset($res['erreur']) ? $res['erreur'] : 'Facturation refusée.');
        }
        if (function_exists('compte_arret_track_activity')) {
            compte_arret_track_activity((int) $session->cpuser_id);
        }
        $this->_json(200, array(
            'ok' => true,
            'id_bagage' => $res['id_bagage'],
            'recu' => $res['recu'],
        ));
    }

    // GET /api/bagage/ticket?code=
    public function ticket()
    {
        $this->_exiger_get();
        $session = $this->_auth(true);
        $code = trim((string) $this->input->get('code'));
        $res = $this->m_bagage_mobile->ticket($session, $code);
        if (empty($res['ok'])) {
            $this->_erreur(404, 'ticket', $res['erreur']);
        }
        $this->_json(200, array('ok' => true, 'ticket' => $res['ticket']));
    }

    // GET /api/bagage/catalogue
    public function catalogue()
    {
        $this->_exiger_get();
        $session = $this->_auth(true);
        $this->_json(200, array_merge(array('ok' => true), $this->m_bagage_mobile->catalogue($session)));
    }

    // GET /api/bagage/quartiers?ligne=
    public function quartiers()
    {
        $this->_exiger_get();
        $session = $this->_auth(true);
        $ligne = trim((string) $this->input->get('ligne'));
        if ($ligne === '') {
            $this->_erreur(400, 'champs', 'La ligne est obligatoire.');
        }
        $this->_json(200, array(
            'ok' => true,
            'quartiers' => $this->m_bagage_mobile->quartiers($session, $ligne),
        ));
    }

    // GET /api/bagage/client?contact=
    public function client()
    {
        $this->_exiger_get();
        $this->_auth(true);
        $contact = trim((string) $this->input->get('contact'));
        if ($contact === '') {
            $this->_erreur(400, 'champs', 'Le contact est obligatoire.');
        }
        $cli = $this->m_bagage_mobile->client_par_contact($contact);
        $this->_json(200, array('ok' => true, 'client' => $cli));
    }

    // GET /api/bagage/listes?genre=
    public function listes()
    {
        $this->_exiger_get();
        $session = $this->_auth(true);
        $genre = trim((string) $this->input->get('genre'));
        $this->_json(200, array(
            'ok' => true,
            'bagages' => $this->m_bagage_mobile->listes($session, $genre),
        ));
    }

    // GET /api/bagage/recu?id=
    public function recu()
    {
        $this->_exiger_get();
        $session = $this->_auth(true);
        $id = trim((string) $this->input->get('id'));
        $recu = $this->m_bagage_mobile->recu($session, $id);
        if (!$recu) {
            $this->_erreur(404, 'recu', 'Reçu introuvable.');
        }
        $this->_json(200, array('ok' => true, 'recu' => $recu));
    }

    // POST /api/bagage/facturer/ticket
    public function facturer_ticket()
    {
        $this->_exiger_post();
        $session = $this->_auth(true);
        $this->_exiger_facturation($session);
        $this->_reponse_facturation($session, $this->m_bagage_mobile->facturer_ticket($session, $this->_corps(), 'sans_suivi'));
    }

    // POST /api/bagage/facturer/non-facture
    public function facturer_non_facture()
    {
        $this->_exiger_post();
        $session = $this->_auth(true);
        $this->_exiger_facturation($session);
        $this->_reponse_facturation($session, $this->m_bagage_mobile->facturer_ticket($session, $this->_corps(), 'save'));
    }

    // POST /api/bagage/facturer/envoi
    public function facturer_envoi()
    {
        $this->_exiger_post();
        $session = $this->_auth(true);
        $this->_exiger_facturation($session);
        $this->_reponse_facturation($session, $this->m_bagage_mobile->facturer_envoi($session, $this->_corps()));
    }

    // POST /api/bagage/facturer/autre
    public function facturer_autre()
    {
        $this->_exiger_post();
        $session = $this->_auth(true);
        $this->_exiger_facturation($session);
        $this->_reponse_facturation($session, $this->m_bagage_mobile->facturer_autre($session, $this->_corps()));
    }

    // GET /api/bagage/non-envoyes
    public function non_envoyes()
    {
        $this->_exiger_get();
        $session = $this->_auth(true);
        $this->_json(200, array(
            'ok' => true,
            'bagages' => $this->m_bagage_mobile->non_envoyes($session),
        ));
    }

    // GET /api/bagage/envoi-recu?code=&ligne=
    public function envoi_recu()
    {
        $this->_exiger_get();
        $session = $this->_auth(true);
        $code = trim((string) $this->input->get('code'));
        $ligne = trim((string) $this->input->get('ligne'));
        $res = $this->m_bagage_mobile->envoi_recu($session, $code, $ligne);
        if (empty($res['ok'])) {
            $this->_erreur(404, 'recu', $res['erreur']);
        }
        $this->_json(200, array('ok' => true, 'bagage' => $res['bagage']));
    }

    // GET /api/bagage/programmes?ligne=&date=
    public function programmes()
    {
        $this->_exiger_get();
        $session = $this->_auth(true);
        $ligne = trim((string) $this->input->get('ligne'));
        $date = trim((string) $this->input->get('date'));
        if ($ligne === '' || $date === '') {
            $this->_erreur(400, 'champs', 'La ligne et la date sont obligatoires.');
        }
        $this->_json(200, array(
            'ok' => true,
            'programmes' => $this->m_bagage_mobile->programmes_ligne($session, $ligne, $date),
        ));
    }

    // GET /api/bagage/personnel?type=chauffeur|convoyeur|autrepersonnel
    public function personnel()
    {
        $this->_exiger_get();
        $session = $this->_auth(true);
        $type = trim((string) $this->input->get('type'));
        $res = $this->m_bagage_mobile->personnel($session, $type);
        if (empty($res['ok'])) {
            $this->_erreur(400, 'champs', $res['erreur']);
        }
        $this->_json(200, array('ok' => true, 'personnes' => $res['personnes']));
    }

    // POST /api/bagage/envoi
    public function envoi()
    {
        $this->_exiger_post();
        $session = $this->_auth(true);
        $res = $this->m_bagage_mobile->enregistrer_envoi($session, $this->_corps());
        if (empty($res['ok'])) {
            $this->_erreur(400, 'envoi', isset($res['erreur']) ? $res['erreur'] : 'Envoi refusé.');
        }
        $this->_json(200, array(
            'ok' => true,
            'id_bagage' => $res['id_bagage'],
            'reste' => $res['reste'],
        ));
    }

    // POST /api/bagage/bordereau  création
    // GET  /api/bagage/bordereau?id=  réimpression
    public function bordereau()
    {
        $session = $this->_auth(true);
        $methode = strtoupper((string) $this->input->method());
        if ($methode === 'POST') {
            $res = $this->m_bagage_mobile->creer_bordereau($session, $this->_corps());
        } elseif ($methode === 'GET') {
            $res = $this->m_bagage_mobile->bordereau($session, trim((string) $this->input->get('id')));
        } else {
            $this->_erreur(405, 'methode', 'Méthode non autorisée.');
            return;
        }
        if (empty($res['ok'])) {
            $this->_erreur(400, 'bordereau', isset($res['erreur']) ? $res['erreur'] : 'Bordereau indisponible.');
        }
        $this->_json(200, array('ok' => true, 'bordereau' => $res['bordereau']));
    }

    // GET /api/bagage/bordereaux?debut=&fin=
    public function bordereaux()
    {
        $this->_exiger_get();
        $session = $this->_auth(true);
        $debut = trim((string) $this->input->get('debut'));
        $fin = trim((string) $this->input->get('fin'));
        $this->_json(200, array(
            'ok' => true,
            'bordereaux' => $this->m_bagage_mobile->bordereaux($session, $debut, $fin),
        ));
    }

    // GET /api/bagage/compte
    public function compte()
    {
        $this->_exiger_get();
        $session = $this->_auth(true);
        $this->_json(200, array_merge(array('ok' => true), $this->m_bagage_mobile->compte($session)));
    }

    // POST /api/bagage/arret
    public function arret()
    {
        $this->_exiger_post();
        $session = $this->_auth(true);
        $res = $this->m_bagage_mobile->arreter_compte($session);
        if (empty($res['ok'])) {
            $this->_erreur(400, 'arret', isset($res['erreur']) ? $res['erreur'] : 'Arrêt refusé.');
        }
        if (function_exists('compte_arret_track_activity')) {
            compte_arret_track_activity((int) $session->cpuser_id);
        }
        $this->_json(200, array_merge(array('ok' => true), $res));
    }

    // GET /api/bagage/rapport-epson?compagnie=
    public function rapport_epson()
    {
        $this->_exiger_get();
        $session = $this->_auth(true);
        $compagnie = trim((string) $this->input->get('compagnie'));
        $res = $this->m_bagage_mobile->rapport_epson($session, $compagnie);
        if (empty($res['ok'])) {
            $this->_erreur(400, 'rapport', isset($res['erreur']) ? $res['erreur'] : 'Rapport indisponible.');
        }
        $this->_json(200, array_merge(array('ok' => true), $res));
    }
}
