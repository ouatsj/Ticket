<?php defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Profil convoyeur (22) côté web : administration des comptes et terminaux,
 * arrêts de compte reçus par le chef guichet, états recettes / versements / manquants.
 */
class Convoyeurs extends MY_Controller
{
    public $property = array(
        'title' => 'Convoyeurs',
    );

    /** @var object */
    protected $company;

    /** @var object */
    protected $agent;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('Entreprises_model', 'm_entreprises');
        $this->load->model('Convoyeur_model', 'm_convoyeur');
        $this->load->helper(array('convoyeur', 'recette_role', 'compte_arret', 'caisse_validation_flags'));
        setlocale(LC_TIME, 'fr_FR', 'fra');
        $this->property['pagetitle'] = utf8_encode(strftime('%d %b %G', now()));
    }

    // ------------------------------------------------------------------
    // Contrôles d'accès
    // ------------------------------------------------------------------

    protected function _contexte($ckey)
    {
        if (!$this->session->userdata('agent') || !$this->session->userdata('company')) {
            redirect('login/ins');
            exit;
        }
        $this->company = $this->m_entreprises->get_key($ckey);
        if (!$this->company || (string) $this->company->ekey !== (string) $this->session->company->ekey) {
            show_error('Entreprise introuvable.', 404);
            exit;
        }
        if (!convoyeur_tables_pretes()) {
            show_error('Le module convoyeur n\'est pas installé sur cette base (migration manquante).', 503);
            exit;
        }
        $this->agent = $this->session->agent;
        $this->property['ekey'] = (string) $this->company->ekey;
    }

    protected function _role()
    {
        return (string) $this->agent->userole;
    }

    protected function _est_admin()
    {
        return $this->_role() === '1';
    }

    protected function _exiger_admin($ckey)
    {
        $this->_contexte($ckey);
        if (!$this->_est_admin()) {
            show_error('Accès réservé à l\'administrateur.', 403);
            exit;
        }
    }

    protected function _menu_visible($menu)
    {
        return convoyeur_menu_visible($this->company->ekey, $this->_role(), $menu);
    }

    protected function _exiger_menu($ckey, $menu)
    {
        $this->_contexte($ckey);
        if (!$this->_menu_visible($menu)) {
            show_error('Ce menu n\'est pas autorisé pour votre profil.', 403);
            exit;
        }
    }

    protected function _exiger_post()
    {
        if (strtoupper((string) $this->input->method(true)) !== 'POST') {
            show_error('Méthode non autorisée.', 405);
            exit;
        }
    }

    protected function _peut_cloturer()
    {
        return convoyeur_peut_cloturer($this->company->ekey, $this->agent->cpuser_id, $this->_role());
    }

    /**
     * Gares où le connecté voit la recette convoyeur (chef 5/16, caissier 4, adjoint 18).
     *
     * @return array idengare => object
     */
    protected function _gares_chef()
    {
        if (!$this->_menu_visible('arrets')) {
            return array();
        }
        $roles = in_array($this->_role(), array('4', '5', '16', '18'), true)
            ? '4, 5, 16, 18'
            : (string) (int) $this->_role();
        $rows = $this->db->query(
            "SELECT ul.guser AS gare, g.garenom, ar.roleattribut, ar.userole
             FROM attributions_role ar
             JOIN user_login ul ON ul.uid_login = ar.idgestcompte
             LEFT JOIN gares g ON g.idengare = ul.guser
             WHERE ul.uid_usercpte = ?
               AND ar.userole IN (" . $roles . ")
               AND IFNULL(ar.activer_role, 0) = 0
               AND IFNULL(ul.comptactif, 0) = 0
             ORDER BY g.garenom",
            array((int) $this->agent->cpuser_id)
        )->result();
        $out = array();
        foreach ($rows as $r) {
            $out[(string) $r->gare] = $r;
        }

        return $out;
    }

    /**
     * Gares où le connecté peut encaisser : ses gares chef/caissier, ou toutes les gares de l'entreprise pour l'admin.
     *
     * @return array idengare => object
     */
    protected function _gares_validation()
    {
        if (!$this->_est_admin()) {
            return $this->_gares_chef();
        }
        $ra = !empty($this->agent->roleattribut) ? (int) $this->agent->roleattribut : 0;
        if ($ra <= 0) {
            return array();
        }
        $out = array();
        foreach ($this->m_convoyeur->gares($this->company->ekey) as $g) {
            $code = (string) $g->idengare;
            $out[$code] = (object) array(
                'gare' => $code,
                'garenom' => $g->garenom,
                'roleattribut' => $ra,
                'userole' => '1',
            );
        }

        return $out;
    }

    /**
     * Recette portée au compte de celui qui valide.
     * Chef / admin : operavalidchef. Caissier : operavalid, déjà validée dans sa caisse.
     *
     * @return array
     */
    protected function _flags_recette_validateur($ra, $id_caisse)
    {
        $ra = (int) $ra;
        $id_caisse = (int) $id_caisse;
        if ($ra <= 0) {
            return array();
        }
        if (function_exists('caisse_validation_ra_affiliation')) {
            $aff = (int) caisse_validation_ra_affiliation($ra, $id_caisse);
            if ($aff > 0) {
                $ra = $aff;
            }
        }
        if ($this->_role() === '4') {
            return array(
                'active_recet' => 1,
                'is_validerecet' => 1,
                'is_actifrecet' => 1,
                'operavalid' => $ra,
            );
        }
        if (convoyeur_est_chef_guichet($this->_role()) || $this->_est_admin()) {
            return array(
                'operavalidchef' => $ra,
            );
        }

        return array();
    }

    protected function _acces_arrets($ckey)
    {
        $this->_contexte($ckey);
        if (!$this->_est_admin() && !$this->_menu_visible('arrets') && !$this->_peut_cloturer()) {
            show_error('Ce menu n\'est pas autorisé pour votre profil.', 403);
            exit;
        }
        $gares = $this->_gares_chef();
        if (!$gares && !$this->_est_admin() && !$this->_peut_cloturer()) {
            show_error('Accès réservé au chef guichet, au caissier ou à l\'adjoint.', 403);
            exit;
        }

        return $gares;
    }

    protected function _acces_etats($ckey)
    {
        $this->_contexte($ckey);
        $ok = $this->_est_admin()
            || $this->_menu_visible('etats')
            || $this->_peut_cloturer();
        if (!$ok) {
            show_error('Accès non autorisé aux états convoyeur.', 403);
            exit;
        }
    }

    protected function _vue($page, array $data = array())
    {
        $this->layout->view('_convoyeur/' . $page, array_merge($this->property, $data));
    }

    protected function _retour($url, $erreur, $succes)
    {
        if ($erreur !== '') {
            $this->session->set_flashdata('error', $erreur);
        } elseif ($succes !== '') {
            $this->session->set_flashdata('success', $succes);
        }
        redirect($url);
        exit;
    }

    protected function _date_param($name, $defaut)
    {
        $v = trim((string) $this->input->get($name));
        if (preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $v, $m)) {
            $v = $m[3] . '-' . $m[2] . '-' . $m[1];
        }

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : $defaut;
    }

    // ------------------------------------------------------------------
    // Administration des comptes
    // ------------------------------------------------------------------

    public function index($ckey)
    {
        $this->_exiger_menu($ckey, 'index');
        $ekey = $this->company->ekey;
        $comptes = $this->m_convoyeur->comptes($ekey);
        $statuts = array();
        foreach ($comptes as $c) {
            $statuts[$c->cpuser_id] = $this->m_convoyeur->statut($ekey, $c->cpuser_id);
        }
        $alertes = $this->m_convoyeur->alertes($ekey);
        $terminaux_attente = 0;
        foreach ($this->m_convoyeur->terminaux($ekey) as $t) {
            if ((int) $t->actif !== 1) {
                $terminaux_attente++;
            }
        }
        $this->_vue('index', array(
            'title' => 'Convoyeurs',
            'comptes' => $comptes,
            'statuts' => $statuts,
            'gares' => $this->m_convoyeur->gares($ekey),
            'lignes' => $this->m_convoyeur->lignes_entreprise($ekey),
            'alertes' => $alertes,
            'terminaux_attente' => $terminaux_attente,
            'escales_sans_prix' => $this->m_convoyeur->escales_sans_prix(),
            'mdp_affiche' => $this->session->flashdata('convoyeur_mdp'),
        ));
    }

    public function creer($ckey)
    {
        $this->_exiger_menu($ckey, 'index');
        $this->_exiger_post();
        $mdp = trim((string) $this->input->post('mdp'));
        if ($mdp === '') {
            $mdp = convoyeur_mdp_generer();
        }
        $r = $this->m_convoyeur->creer_convoyeur($this->company->ekey, array(
            'prenom' => $this->input->post('prenom'),
            'nom' => $this->input->post('nom'),
            'telephone' => $this->input->post('telephone'),
            'whatsapp' => $this->input->post('whatsapp'),
            'lignes' => $this->m_convoyeur->lignes_choisies($this->input->post('lignes')),
            'mdp' => $mdp,
        ));
        $retour = (string) $this->input->post('retour') === 'utilisateurs'
            ? 'utilisateurs/' . $ckey . '?onglet=convoyeur'
            : 'convoyeurs/' . $ckey;
        if (!$r['ok']) {
            if ((string) $this->input->post('retour') === 'utilisateurs') {
                $this->session->set_flashdata('compte_error', $r['erreur']);
                redirect($retour);
                return;
            }
            $this->_retour($retour, $r['erreur'], '');
        }
        $this->session->set_flashdata('convoyeur_mdp', $mdp);
        if ((string) $this->input->post('retour') === 'utilisateurs') {
            $this->session->set_flashdata('compte_success', 'Compte convoyeur créé. Le mot de passe provisoire est affiché une seule fois.');
            redirect($retour);
            return;
        }
        $this->_retour('convoyeurs/' . $ckey . '/fiche/' . $r['cpuser_id'], '', 'Compte convoyeur créé.');
    }

    public function fiche($ckey, $cpuser_id = 0)
    {
        $this->_exiger_menu($ckey, 'index');
        $ekey = $this->company->ekey;
        $compte = $this->m_convoyeur->compte($ekey, $cpuser_id);
        if (!$compte) {
            show_error('Convoyeur introuvable.', 404);
            return;
        }
        if ($compte->telephone === null) {
            redirect('convoyeurs/' . $ckey . '/finaliser/' . (int) $cpuser_id);
            return;
        }
        $affectees = array();
        foreach ($this->m_convoyeur->lignes_affectees($cpuser_id) as $l) {
            $affectees[(string) $l->id_ligne] = $l->validation;
        }
        $this->_vue('fiche', array(
            'title' => 'Convoyeur — ' . $compte->first_name . ' ' . $compte->last_name,
            'compte' => $compte,
            'statut' => $this->m_convoyeur->statut($ekey, $cpuser_id),
            'lignes' => $this->m_convoyeur->lignes_entreprise($ekey),
            'affectees' => $affectees,
            'arrets' => $this->m_convoyeur->arrets($ekey, array(), null, null, null, (int) $cpuser_id),
            'mdp_affiche' => $this->session->flashdata('convoyeur_mdp'),
        ));
    }

    public function finaliser($ckey, $cpuser_id = 0)
    {
        $this->_exiger_menu($ckey, 'index');
        $ekey = $this->company->ekey;
        $compte = $this->m_convoyeur->compte($ekey, $cpuser_id);
        if (!$compte) {
            show_error('Ce compte n\'a pas le profil convoyeur.', 404);
            return;
        }
        if (strtoupper((string) $this->input->method(true)) === 'POST') {
            $mdp = trim((string) $this->input->post('mdp'));
            if ($mdp === '') {
                $mdp = convoyeur_mdp_generer();
            }
            $err = $this->m_convoyeur->finaliser_compte($ekey, $cpuser_id, $this->input->post('telephone'), $mdp);
            if ($err !== '') {
                $this->_retour('convoyeurs/' . $ckey . '/finaliser/' . (int) $cpuser_id, $err, '');
            }
            $this->session->set_flashdata('convoyeur_mdp', $mdp);
            $this->_retour('convoyeurs/' . $ckey . '/fiche/' . (int) $cpuser_id, '', 'Accès mobile enregistré.');
        }
        $this->_vue('finaliser', array(
            'title' => 'Accès mobile du convoyeur',
            'compte' => $compte,
            'info' => $this->session->flashdata('convoyeur_info'),
        ));
    }

    public function reinitialiser($ckey, $cpuser_id = 0)
    {
        $this->_exiger_menu($ckey, 'index');
        $this->_exiger_post();
        $mdp = trim((string) $this->input->post('mdp'));
        if ($mdp === '') {
            $mdp = convoyeur_mdp_generer();
        }
        $err = $this->m_convoyeur->reinitialiser_mdp($this->company->ekey, $cpuser_id, $mdp);
        if ($err === '') {
            $this->session->set_flashdata('convoyeur_mdp', $mdp);
        }
        $this->_retour('convoyeurs/' . $ckey . '/fiche/' . (int) $cpuser_id, $err,
            'Mot de passe réinitialisé : le convoyeur devra en choisir un nouveau à sa prochaine connexion.');
    }

    public function debloquer($ckey, $cpuser_id = 0)
    {
        $this->_exiger_menu($ckey, 'index');
        $this->_exiger_post();
        $this->m_convoyeur->debloquer($this->company->ekey, $cpuser_id);
        $this->_retour('convoyeurs/' . $ckey . '/fiche/' . (int) $cpuser_id, '', 'Connexion débloquée.');
    }

    public function activer($ckey, $cpuser_id = 0)
    {
        $this->_exiger_menu($ckey, 'index');
        $this->_exiger_post();
        $actif = (string) $this->input->post('actif') === '1';
        $this->m_convoyeur->activer($this->company->ekey, $cpuser_id, $actif);
        $this->_retour('convoyeurs/' . $ckey . '/fiche/' . (int) $cpuser_id, '', $actif ? 'Compte activé.' : 'Compte désactivé.');
    }

    public function lignes($ckey, $cpuser_id = 0)
    {
        $this->_exiger_menu($ckey, 'index');
        $this->_exiger_post();
        if (!$this->m_convoyeur->compte($this->company->ekey, $cpuser_id)) {
            show_error('Convoyeur introuvable.', 404);
            return;
        }
        $choix = array();
        $post = $this->input->post('validation');
        if (is_array($post)) {
            foreach ($post as $id_ligne => $validation) {
                if ($validation !== '') {
                    $choix[(string) $id_ligne] = (string) $validation;
                }
            }
        }
        $this->m_convoyeur->enregistrer_lignes($this->company->ekey, $cpuser_id, $choix);
        $this->_retour('convoyeurs/' . $ckey . '/fiche/' . (int) $cpuser_id, '', count($choix) . ' ligne(s) affectée(s).');
    }

    // ------------------------------------------------------------------
    // Paramètres, terminaux, journal
    // ------------------------------------------------------------------

    public function parametres($ckey)
    {
        $this->_exiger_menu($ckey, 'parametres');
        $ekey = $this->company->ekey;
        if (strtoupper((string) $this->input->method(true)) === 'POST') {
            $this->m_convoyeur->enregistrer_parametres(
                $ekey,
                $this->input->post('plafond_tickets'),
                $this->input->post('plafond_heures'),
                $this->input->post('alerte_arret_heures')
            );
            $this->_retour('convoyeurs/' . $ckey . '/parametres', '', 'Paramètres enregistrés.');
        }
        $this->_vue('parametres', array(
            'title' => 'Paramètres convoyeur',
            'params' => convoyeur_parametres($ekey),
            'autorises' => $this->m_convoyeur->autorises_cloture($ekey),
            'comptes_web' => $this->m_convoyeur->comptes_web($ekey),
        ));
    }

    public function autoriser($ckey)
    {
        $this->_exiger_menu($ckey, 'parametres');
        $this->_exiger_post();
        $cpuser_id = (int) $this->input->post('cpuser_id');
        $oui = (string) $this->input->post('oui') === '1';
        if ($cpuser_id > 0) {
            $this->m_convoyeur->autoriser_cloture($this->company->ekey, $cpuser_id, $oui);
        }
        $this->_retour('convoyeurs/' . $ckey . '/parametres', '', $oui ? 'Utilisateur autorisé à clôturer.' : 'Autorisation retirée.');
    }

    public function terminaux($ckey)
    {
        $this->_exiger_menu($ckey, 'terminaux');
        $this->_vue('terminaux', array(
            'title' => 'Terminaux mobiles',
            'terminaux' => $this->m_convoyeur->terminaux($this->company->ekey),
        ));
    }

    public function terminal($ckey, $id_terminal = 0)
    {
        $this->_exiger_menu($ckey, 'terminaux');
        $terminal = $this->m_convoyeur->terminal((int) $id_terminal);
        if (!$terminal || (string) $terminal->ekey !== (string) $this->company->ekey) {
            show_error('Terminal introuvable.', 404);
            return;
        }
        if (strtoupper((string) $this->input->method(true)) === 'POST') {
            $actif = (string) $this->input->post('actif') === '1';
            $this->m_convoyeur->terminal_activer(
                $this->company->ekey,
                $id_terminal,
                $actif,
                $this->input->post('libelle')
            );
            $this->_retour(
                'convoyeurs/' . $ckey . '/terminaux',
                '',
                $actif ? 'Terminal validé. Un utilisateur peut maintenant se connecter.' : 'Terminal désactivé.'
            );
        }
        $this->_vue('terminal', array(
            'title' => 'Terminal ' . $terminal->code_terminal,
            'terminal' => $terminal,
            'connexions' => $this->m_convoyeur->terminal_connexions($this->company->ekey, $terminal->id_terminal),
        ));
    }

    public function terminal_supprimer($ckey, $id_terminal = 0)
    {
        $this->_exiger_menu($ckey, 'terminaux');
        $this->_exiger_post();
        $err = $this->m_convoyeur->terminal_supprimer($this->company->ekey, $id_terminal);
        $this->_retour('convoyeurs/' . $ckey . '/terminaux', $err, $err === '' ? 'Terminal supprimé.' : '');
    }

    public function journal($ckey)
    {
        $this->_exiger_menu($ckey, 'journal');
        $ekey = $this->company->ekey;
        $du = $this->_date_param('du', date('Y-m-d', strtotime('-7 days')));
        $au = $this->_date_param('au', date('Y-m-d'));
        $action = preg_replace('/[^a-z_]/', '', (string) $this->input->get('action'));
        $cpuser_id = (int) $this->input->get('convoyeur');
        $this->_vue('journal', array(
            'title' => 'Journal convoyeur',
            'lignes' => $this->m_convoyeur->journal($ekey, $action, $cpuser_id, $du, $au),
            'alertes' => $this->m_convoyeur->alertes($ekey),
            'comptes' => $this->m_convoyeur->comptes($ekey),
            'du' => $du,
            'au' => $au,
            'action' => $action,
            'convoyeur' => $cpuser_id,
        ));
    }

    // ------------------------------------------------------------------
    // Chef guichet : arrêts de compte
    // ------------------------------------------------------------------

    public function arrets($ckey)
    {
        $gares = $this->_acces_arrets($ckey);
        $ekey = $this->company->ekey;
        $onglet = (string) $this->input->get('onglet');
        if (!in_array($onglet, array('attente', 'manquants', 'historique'), true)) {
            $onglet = 'attente';
        }
        $statuts = array(
            'attente' => array('en_attente'),
            'manquants' => array('manquant'),
            'historique' => array('solde', 'cloture', 'rejete'),
        );
        $du = $onglet === 'historique' ? $this->_date_param('du', date('Y-m-d', strtotime('-30 days'))) : null;
        $au = $onglet === 'historique' ? $this->_date_param('au', date('Y-m-d')) : null;

        $liste = array();
        $vus = array();
        if ($this->_est_admin() || ($this->_peut_cloturer() && !$gares)) {
            $liste = $this->m_convoyeur->arrets($ekey, $statuts[$onglet], null, $du, $au);
        } else {
            foreach (array_keys($gares) as $g) {
                foreach ($this->m_convoyeur->arrets($ekey, $statuts[$onglet], $g, $du, $au) as $a) {
                    if (!isset($vus[$a->id_arret])) {
                        $vus[$a->id_arret] = true;
                        $liste[] = $a;
                    }
                }
            }
            usort($liste, function ($x, $y) {
                return strcmp($y->arrete_le, $x->arrete_le);
            });
        }
        $nb = array();
        foreach (array('attente', 'manquants') as $o) {
            $n = 0;
            if ($this->_est_admin() || ($this->_peut_cloturer() && !$gares)) {
                $n = count($this->m_convoyeur->arrets($ekey, $statuts[$o]));
            } else {
                $ids = array();
                foreach (array_keys($gares) as $g) {
                    foreach ($this->m_convoyeur->arrets($ekey, $statuts[$o], $g) as $a) {
                        $ids[$a->id_arret] = true;
                    }
                }
                $n = count($ids);
            }
            $nb[$o] = $n;
        }
        $this->_vue('arrets', array(
            'title' => 'Recette convoyeur',
            'onglet' => $onglet,
            'liste' => $liste,
            'nb' => $nb,
            'gares_chef' => $gares,
            'du' => $du,
            'au' => $au,
        ));
    }

    public function permissions($ckey)
    {
        $this->_exiger_admin($ckey);
        $ekey = $this->company->ekey;
        if (strtoupper((string) $this->input->method(true)) === 'POST') {
            $coches = $this->input->post('menus');
            $this->m_convoyeur->enregistrer_menus($ekey, is_array($coches) ? $coches : array());
            $this->_retour('convoyeurs/' . $ckey . '/permissions', '', 'Permissions des menus enregistrées.');
        }
        $this->_vue('permissions', array(
            'title' => 'Permissions convoyeur',
            'menus_reglables' => convoyeur_menus_reglables(),
            'profils_menus' => $this->m_convoyeur->profils_menus(),
            'matrice_menus' => $this->m_convoyeur->matrice_menus($ekey),
        ));
    }

    protected function _arret_accessible($id_arret, array $gares)
    {
        $a = $this->m_convoyeur->arret($this->company->ekey, $id_arret);
        if (!$a) {
            show_error('Arrêt introuvable.', 404);
            exit;
        }
        if ($this->_est_admin() || $this->_peut_cloturer()) {
            return $a;
        }
        if (!array_intersect(array_keys($gares), explode(',', $a->gares_autorisees))) {
            show_error('Votre gare n\'est pas autorisée à traiter cet arrêt.', 403);
            exit;
        }

        return $a;
    }

    /**
     * Gare du chef pour cet arrêt : la gare active de la session si elle est autorisée, sinon la première autorisée.
     */
    protected function _gare_validation($a, array $gares)
    {
        $autorisees = explode(',', $a->gares_autorisees);
        $voulue = (string) $this->input->post('gare');
        if ($voulue !== '' && isset($gares[$voulue]) && in_array($voulue, $autorisees, true)) {
            return $gares[$voulue];
        }
        $active = (string) $this->agent->guser;
        if (isset($gares[$active]) && in_array($active, $autorisees, true)) {
            return $gares[$active];
        }
        foreach ($autorisees as $g) {
            if (isset($gares[$g])) {
                return $gares[$g];
            }
        }

        return null;
    }

    public function arret($ckey, $id_arret = 0)
    {
        $gares = $this->_acces_arrets($ckey);
        $a = $this->_arret_accessible($id_arret, $gares);
        $gares_valid = $this->_gares_validation();
        $gares_possibles = array();
        foreach (explode(',', $a->gares_autorisees) as $g) {
            if (isset($gares_valid[$g])) {
                $gares_possibles[$g] = $gares_valid[$g];
            }
        }
        $noms_gares = array();
        foreach ($this->m_convoyeur->gares($this->company->ekey) as $g) {
            $noms_gares[(string) $g->idengare] = $g->garenom;
        }
        $this->_vue('arret', array(
            'title' => 'Arrêt convoyeur n°' . (int) $a->id_arret,
            'a' => $a,
            'tickets' => $this->m_convoyeur->tickets_arret($a->id_arret),
            'remises' => $this->m_convoyeur->remises($a->id_arret),
            'gares_possibles' => $gares_possibles,
            'noms_gares' => $noms_gares,
            'peut_valider' => (bool) $gares_possibles && convoyeur_peut_valider($this->_role()),
            'peut_rejeter' => (bool) $gares_possibles && (convoyeur_est_chef_guichet($this->_role()) || $this->_est_admin()),
            'peut_cloturer' => $this->_peut_cloturer(),
        ));
    }

    public function remise($ckey, $id_arret = 0)
    {
        $gares = $this->_acces_arrets($ckey);
        $this->_exiger_post();
        $a = $this->_arret_accessible($id_arret, $gares);
        $retour = 'convoyeurs/' . $ckey . '/arret/' . (int) $id_arret;
        $gares_valid = $this->_gares_validation();
        $g = $this->_gare_validation($a, $gares_valid);
        if (!$g || !convoyeur_peut_valider($this->_role())) {
            $this->_retour($retour, 'Seul le chef guichet, le caissier ou l\'administrateur d\'une gare autorisée peut encaisser cet arrêt.', '');
        }
        $validateur_ra = (int) $g->roleattribut;
        if ($validateur_ra <= 0) {
            $this->_retour($retour, 'Compte de validation introuvable.', '');
        }
        $caisse = $this->db->query(
            'SELECT id_caiss FROM caisse WHERE gexp_caiss = ? ORDER BY id_caiss ASC LIMIT 1',
            array((string) $g->gare)
        )->row();
        if (!$caisse) {
            $this->_retour($retour, 'Aucune caisse n\'est rattachée à votre gare.', '');
        }
        $sousgare = 0;
        if ((string) $this->agent->guser === (string) $g->gare && !empty($this->agent->idsousgare)) {
            $sousgare = (int) $this->agent->idsousgare;
        }
        if ($sousgare <= 0) {
            $sg = $this->db->query(
                'SELECT idsousgare FROM sousgare WHERE gareprinceid = ? ORDER BY idsousgare ASC LIMIT 1',
                array((string) $g->gare)
            )->row();
            $sousgare = $sg ? (int) $sg->idsousgare : 0;
        }
        $flags = $this->_flags_recette_validateur($validateur_ra, (int) $caisse->id_caiss);
        if (!$flags) {
            $this->_retour($retour, 'La recette ne peut pas être rattachée à votre compte.', '');
        }
        if (isset($flags['operavalid'])) {
            $validateur_ra = (int) $flags['operavalid'];
        } elseif (isset($flags['operavalidchef'])) {
            $validateur_ra = (int) $flags['operavalidchef'];
        }
        $montant = (float) str_replace(array(' ', ','), array('', '.'), (string) $this->input->post('montant'));
        $err = $this->m_convoyeur->enregistrer_remise($this->company->ekey, $id_arret, $montant,
            (string) $this->input->post('manquant') === '1',
            array(
                'gare' => (string) $g->gare,
                'sousgare' => $sousgare,
                'caisse' => (int) $caisse->id_caiss,
                'chef_ra' => $validateur_ra,
                'flags_recette' => $flags,
                'nom_convoyeur' => trim($a->first_name . ' ' . $a->last_name),
            ));
        $this->_retour($retour, $err, 'Remise de ' . convoyeur_fcfa($montant) . ' enregistrée et portée dans votre recette.');
    }

    public function rejeter($ckey, $id_arret = 0)
    {
        $gares = $this->_acces_arrets($ckey);
        $this->_exiger_post();
        $a = $this->_arret_accessible($id_arret, $gares);
        $g = $this->_gare_validation($a, $gares);
        if ((!$g || !convoyeur_est_chef_guichet($this->_role())) && !$this->_est_admin()) {
            $this->_retour('convoyeurs/' . $ckey . '/arret/' . (int) $id_arret, 'Seul un chef guichet d\'une gare autorisée peut rejeter cet arrêt.', '');
        }
        $err = $this->m_convoyeur->rejeter($this->company->ekey, $id_arret, $this->input->post('motif'), $g ? (string) $g->gare : null);
        if ($err !== '') {
            $this->_retour('convoyeurs/' . $ckey . '/arret/' . (int) $id_arret, $err, '');
        }
        $this->_retour('convoyeurs/' . $ckey . '/arrets', '', 'Arrêt rejeté : le convoyeur devra le refaire depuis l\'application.');
    }

    public function annuler_ticket($ckey, $id_ticket = 0)
    {
        $gares = $this->_acces_arrets($ckey);
        $this->_exiger_post();
        $id_arret = (int) $this->input->post('id_arret');
        $a = $this->_arret_accessible($id_arret, $gares);
        $g = $this->_gare_validation($a, $gares);
        if ((!$g || !convoyeur_est_chef_guichet($this->_role())) && !$this->_est_admin()) {
            $this->_retour('convoyeurs/' . $ckey . '/arret/' . $id_arret, 'Seul un chef guichet d\'une gare autorisée peut annuler un ticket.', '');
        }
        $owner = $this->db->query('SELECT id_arret FROM convoyeur_tickets WHERE id_ticket = ?', array((int) $id_ticket))->row();
        if (!$owner || (int) $owner->id_arret !== $id_arret) {
            $this->_retour('convoyeurs/' . $ckey . '/arret/' . $id_arret, 'Ce ticket n\'appartient pas à cet arrêt.', '');
        }
        $err = $this->m_convoyeur->annuler_ticket($this->company->ekey, $id_ticket, $this->input->post('motif'), $g ? (string) $g->gare : null);
        $this->_retour('convoyeurs/' . $ckey . '/arret/' . $id_arret, $err, 'Ticket annulé : le montant dû a été recalculé.');
    }

    public function cloturer($ckey, $id_arret = 0)
    {
        $gares = $this->_acces_arrets($ckey);
        $this->_exiger_post();
        if (!$this->_peut_cloturer()) {
            show_error('Vous n\'êtes pas autorisé à clôturer un manquant.', 403);
            return;
        }
        $this->_arret_accessible($id_arret, $gares);
        $err = $this->m_convoyeur->cloturer_manquant($this->company->ekey, $id_arret, $this->input->post('motif'));
        $this->_retour('convoyeurs/' . $ckey . '/arret/' . (int) $id_arret, $err, 'Manquant clôturé.');
    }

    // ------------------------------------------------------------------
    // États
    // ------------------------------------------------------------------

    public function etats($ckey)
    {
        $this->_acces_etats($ckey);
        $ekey = $this->company->ekey;
        $type = (string) $this->input->get('type');
        if (!in_array($type, array('recettes', 'versements', 'manquants'), true)) {
            $type = 'recettes';
        }
        $du = $this->_date_param('du', date('Y-m-01'));
        $au = $this->_date_param('au', date('Y-m-d'));
        $cpuser_id = (int) $this->input->get('convoyeur');

        $gare = null;
        if (!$this->_est_admin() && convoyeur_est_chef_guichet($this->_role())) {
            $gare = (string) $this->agent->guser;
        }

        if ($type === 'recettes') {
            $lignes = $this->m_convoyeur->etat_recettes($ekey, $du, $au, $cpuser_id, $gare);
        } elseif ($type === 'versements') {
            $lignes = $this->m_convoyeur->etat_versements($ekey, $du, $au, $cpuser_id, $gare);
        } else {
            $lignes = $this->m_convoyeur->arrets($ekey, array('manquant', 'cloture'), $gare, $du, $au, $cpuser_id);
        }

        if ((string) $this->input->get('export') === 'csv') {
            $this->_export_csv($type, $lignes, $du, $au);
            return;
        }

        $this->_vue('etats', array(
            'title' => 'États convoyeur',
            'type' => $type,
            'lignes' => $lignes,
            'comptes' => $this->m_convoyeur->comptes($ekey),
            'du' => $du,
            'au' => $au,
            'convoyeur' => $cpuser_id,
        ));
    }

    protected function _export_csv($type, array $lignes, $du, $au)
    {
        $rows = array();
        if ($type === 'recettes') {
            $rows[] = array('Convoyeur', 'Date départ', 'Départ', 'Ligne', 'Destination', 'Prix', 'Nombre', 'Total', 'Arrêt');
            foreach ($lignes as $l) {
                $rows[] = array(
                    trim($l->first_name . ' ' . $l->last_name), $l->date_depart, $l->code_progr, $l->nom_ligne,
                    $l->libelle_destination, (float) $l->prix, (int) $l->nb, (float) $l->total,
                    $l->statut_arret ? convoyeur_statut_libelle($l->statut_arret) : 'Non arrêté',
                );
            }
        } elseif ($type === 'versements') {
            $rows[] = array('Date', 'Convoyeur', 'Départ', 'Type', 'Montant', 'Gare', 'Chef', 'Recette', 'Statut arrêt');
            foreach ($lignes as $l) {
                $rows[] = array(
                    $l->remis_le, trim($l->conv_prenom . ' ' . $l->conv_nom), $l->code_progr,
                    $l->type === 'initiale' ? 'Remise' : 'Solde manquant', (float) $l->montant, $l->garenom,
                    trim($l->chef_prenom . ' ' . $l->chef_nom), $l->id_recette, convoyeur_statut_libelle($l->statut),
                );
            }
        } else {
            $rows[] = array('Arrêté le', 'Convoyeur', 'Départ', 'Dû', 'Remis', 'Reste dû', 'Clôturé', 'Statut', 'Motif clôture');
            foreach ($lignes as $l) {
                $rows[] = array(
                    $l->arrete_le, trim($l->first_name . ' ' . $l->last_name), $l->code_progr, (float) $l->montant_du,
                    (float) $l->montant_remis, (float) $l->reste_du, (float) $l->montant_cloture,
                    convoyeur_statut_libelle($l->statut), $l->motif_cloture,
                );
            }
        }
        $fh = fopen('php://temp', 'w+');
        fwrite($fh, "\xEF\xBB\xBF");
        foreach ($rows as $r) {
            fputcsv($fh, $r, ';');
        }
        rewind($fh);
        $csv = stream_get_contents($fh);
        fclose($fh);
        $this->output
            ->set_content_type('text/csv', 'utf-8')
            ->set_header('Content-Disposition: attachment; filename="convoyeur_' . $type . '_' . $du . '_' . $au . '.csv"')
            ->set_output($csv);
    }
}
