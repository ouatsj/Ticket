<?php
    defined('BASEPATH') OR exit('No direct script access allowed');
    
    class Home extends MY_Controller
    {
        protected $property = array(
            'title' => 'Accueil',
            'UPDATE_SUCCESS' => FALSE,
            'INSERT_SUCCESS' => FALSE,
        );
        protected $charger = array();
        
        public function __construct()
        {


            parent::__construct();
            $this->load->helper('scripts');
            setlocale(LC_TIME, 'fr_FR', 'fra');
            $this->property['pagetitle'] = mdate("%d/%m/%Y", now('UTC'));
        }
        
        /*public function go($key, $uid, $r)
        {
            $this->charger['company'] = $this->m_entreprises->get_key($key);
            // The User logged in
            $this->charger['agent'] = $this->m_compte_user->get($uid, $r);
            
            // The session var is charged
            $this->session->set_userdata($this->charger);
            
            // and we go right in the application main page.
            return $this->main1($this->charger);
        }*/

        public function go($key, $uid, $r)
        {
            $uid = (int) $uid;
            $r = (int) $r;

            // Déjà connecté (liens Accueil / anciens home/ekey/cp/role) :
            // ne pas exiger login_pending → sinon page de connexion alors que la session est valide.
            if (!auth_session_validate_login_pending($uid, $key)
                && $this->session->userdata('agent')
                && $this->session->userdata('company')
                && (int) $this->session->agent->cpuser_id === $uid
                && (string) $this->session->company->ekey === (string) $key
            ) {
                if ((int) $this->session->agent->userole !== $r && $r > 0) {
                    // Même compte, autre profil : bascule via attribution si disponible.
                    $rw = $this->m_compte_user->pick_attribution_at_login($uid, $r);
                    if (!empty($rw)) {
                        $this->load->model('Role_attribution_model', 'm_roleattribution');
                        $this->m_roleattribution->activate_exclusive($uid, $r, $rw->roleattribut);
                        $agent = $this->m_compte_user->get($uid, $r);
                        if (!empty($agent)) {
                            $this->session->set_userdata('agent', $agent);
                        }
                    }
                }
                return $this->main1();
            }

            if (!auth_session_validate_login_pending($uid, $key)) {
                auth_session_login_transition_denied();
            }

            $this->charger['company'] = $this->m_entreprises->get_key($key);
            if (empty($this->charger['company'])) {
                auth_session_login_transition_denied();
            }

            if (!auth_session_validate_login_pending($uid, $this->charger['company']->ekey)) {
                auth_session_login_transition_denied();
            }

            // Marquer connecté AVANT activate_exclusive : clear_stale_activeattrib()
            // remet activeattrib=0 si is_conect=0 (échec login au 1er essai).
            $this->m_compte_user->update($uid, array(
                'is_conect' => 1,
                'date_conect' => mdate('%Y-%m-%d %H:%i:%s', now('UTC')),
            ));

            $rw = $this->m_compte_user->pick_attribution_at_login($uid, $r);
            if (empty($rw)) {
                auth_session_login_transition_denied(
                    'Aucun profil actif pour ouvrir la session. Contactez l\'administrateur.'
                );
            }

            $this->load->model('Role_attribution_model', 'm_roleattribution');
            if (!$this->m_roleattribution->activate_exclusive($uid, $r, $rw->roleattribut)) {
                auth_session_login_transition_denied(
                    'Impossible d\'activer le profil sur une gare. Contactez l\'administrateur.'
                );
            }

            $this->charger['agent'] = $this->m_compte_user->get($uid, $r);
            if (empty($this->charger['agent'])) {
                auth_session_login_transition_denied('Impossible d\'ouvrir la session. Reconnectez-vous.');
            }

            auth_session_finalize($uid, $this->charger['agent'], $this->charger['company']);
            auth_session_consume_login_pending($uid, $this->charger['company']->ekey);
            compte_arret_track_activity((int) $uid);

            $agentapp = $this->m_appdossier->gets($r, $uid);

            if ($agentapp != NULL) {
                if ($agentapp->iddoss == '1') {
                    return $this->main1($this->charger);
                }

                $this->session->set_flashdata('login_error', 1);
                auth_session_force_logout(true);
                redirect('login/ins');
                return;
            }

            $this->session->set_flashdata('login_error', 1);
            auth_session_force_logout(true);
            redirect('login/ins');
        }
        
        
        public function main1(array $argv = NULL)
        {
            $this->property['pagetitle'] = 'Accueil';
            $this->property['UPDATE_SUCCESS'] = FALSE;
            $this->property['INSERT_SUCCESS'] = FALSE;

            $cpuser_id = (int) $this->session->agent->cpuser_id;
            $role = (string) $this->session->agent->userole;
            $ekey = (string) $this->session->company->ekey;
            $this->property['agent_userole'] = $role;
            $this->property['company_ekey'] = $ekey;
            
            $this->property['gares'] = $this->m_compte_user->attrib($cpuser_id, $role);
            session_release_lock();

            $this->property['villes'] = $this->m_villes->get();
            $this->property['compagnies'] = $this->m_compagnies->get();

            if (in_array($role, array('1', '2', '4', '18'), TRUE)) {
                $gare_ids = array();
                foreach ($this->property['gares'] as $g) {
                    $gare_ids[] = $g->idengare;
                }
                $this->property['soldes'] = $this->m_compte_user->soldes_accueil(
                    $ekey,
                    $cpuser_id,
                    $role,
                    $gare_ids
                );
            } else {
                $this->property['soldes'] = array();
            }

            $this->property['adjoint_pending_principal'] = null;
            if ($role === '18' && function_exists('adjoint_pending_principal_totals')) {
                $adjoint_ras = array();
                foreach ($this->property['gares'] as $g) {
                    if (isset($g->roleattribut)) {
                        $adjoint_ras[] = (int) $g->roleattribut;
                    }
                }
                $this->property['adjoint_pending_principal'] = adjoint_pending_principal_totals(
                    $ekey,
                    $adjoint_ras
                );
            }

            $roles_escale = array('1', '2', '4', '5', '7', '13', '14', '16', '18');
            $this->property['escales_lieu'] = array();
            if (in_array($role, $roles_escale, true)) {
                $grouped = array();
                $gares_masquees = array('BOR26' => true, 'KOM24' => true, 'DIS10' => true);
                foreach ($this->property['gares'] as $g) {
                    if (empty($g->idengare)) {
                        continue;
                    }
                    $rows = $this->m_compte_user->get_escales_vente_lieu($ekey, $g->idengare);
                    foreach ($rows as $esc) {
                        $value = str_replace('|', '~', trim((string) $esc->vente_escale_value));
                        if ($value === '') {
                            continue;
                        }
                        $cle = (string) $g->idengare . '|' . $value;
                        if (!isset($grouped[$cle])) {
                            $label = trim((string) $esc->vente_escale_label);
                            if ($label === '') {
                                $label = $value;
                            }
                            $ligne = trim((string) $esc->nom_ligne);
                            if ($ligne === '') {
                                $ligne = trim((string) $esc->vente_escale_id_lignes);
                            }
                            $grouped[$cle] = (object) array(
                                'label' => $label,
                                'ligne' => $ligne,
                                'gare' => !empty($g->garenom) ? $g->garenom : (isset($esc->garenom) ? $esc->garenom : ''),
                                'gare_id' => (string) $g->idengare,
                                'escale_value' => $value,
                                'nb_agents' => 0,
                                'ops' => array(),
                                'voir_url' => site_url(
                                    'gares/' . $ekey . '/gTs/' . $g->idengare
                                    . '/escaleagents/' . rawurlencode($value) . '/0'
                                ),
                            );
                        }
                        $op = (int) $esc->roleattribut;
                        if ($op > 0 && !in_array($op, $grouped[$cle]->ops, true)) {
                            $grouped[$cle]->ops[] = $op;
                            $grouped[$cle]->nb_agents++;
                        }
                    }
                }
                $garder = array();
                foreach ($grouped as $cle => $card) {
                    if (!isset($garder[$card->escale_value]) || isset($gares_masquees[$card->gare_id])) {
                        $garder[$card->escale_value] = $cle;
                    }
                }
                foreach ($grouped as $cle => $card) {
                    $gagnant = $grouped[$garder[$card->escale_value]];
                    if (isset($gares_masquees[$gagnant->gare_id]) && $garder[$card->escale_value] !== $cle) {
                        unset($grouped[$cle]);
                    }
                }
                $this->property['escales_lieu'] = array_values($grouped);
            }
            $this->property['show_onglet_escale'] = !empty($this->property['escales_lieu']);

            $this->property = array_merge($this->property, scripts_bundle_property('accueil'));
            $this->layout->view('index1', $this->property);
        }

        /**
         * Page de téléchargement des applications Android — admin uniquement.
         */
        public function applications()
        {
            if (!$this->_tei_admin_only()) {
                return;
            }

            $this->property['pagetitle'] = 'Applications Android';
            $this->property['applications'] = $this->_applications_android();
            $this->layout->view('_apps/android', $this->property);
        }

        /**
         * Téléchargement APK — réservé au compte admin (rôle 1).
         * Sans argument : Rakieta (Décideur), pour les anciens liens.
         *
         * @param string|null $app decideur|convoyeur|bagage
         */
        public function download_apk($app = 'decideur')
        {
            if (!$this->_tei_admin_only()) {
                return;
            }

            $apps = $this->_applications_android();
            $app = strtolower(trim((string) $app));
            if ($app === '' || $app === 'rakieta') {
                $app = 'decideur';
            }
            if (!isset($apps[$app]) || empty($apps[$app]['disponible'])) {
                show_404();
                return;
            }

            $path = $apps[$app]['chemin'];
            $filename = $apps[$app]['fichier'];

            // Flux disque (APK volumineux) — pas de file_get_contents en mémoire.
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            header('Content-Description: File Transfer');
            header('Content-Type: application/vnd.android.package-archive');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Content-Transfer-Encoding: binary');
            header('Content-Length: ' . (string) filesize($path));
            header('Cache-Control: private, no-store, no-cache, must-revalidate');
            header('Pragma: no-cache');
            readfile($path);
            exit;
        }

        /**
         * Catalogue des APK Android publiés sur ce serveur.
         *
         * @return array<string, array<string, mixed>>
         */
        protected function _applications_android()
        {
            $defs = array(
                'decideur' => array(
                    'id' => 'decideur',
                    'nom' => 'Rakieta',
                    'sous_titre' => 'Application Décideur',
                    'description' => 'Consultation des départs, ventes et états. Réservée aux comptes Décideur.',
                    'chemin' => FCPATH . 'assets/tei/app/rakieta.apk',
                    'fichier' => 'rakieta.apk',
                    'version_json' => FCPATH . 'assets/tei/app/version.json',
                    'icone' => 'fa-chart-line',
                ),
                'convoyeur' => array(
                    'id' => 'convoyeur',
                    'nom' => 'Rakieta Convoyeur',
                    'sous_titre' => 'Vente à bord hors ligne',
                    'description' => 'À installer sur le terminal Sunmi du convoyeur. Au premier lancement, le terminal apparaît dans Convoyeurs → Terminaux, en attente d\'activation.',
                    'chemin' => FCPATH . 'assets/convoyeur/app/rakieta-convoyeur.apk',
                    'fichier' => 'rakieta-convoyeur.apk',
                    'version_json' => FCPATH . 'assets/convoyeur/app/version.json',
                    'icone' => 'fa-shuttle-van',
                ),
                'bagage' => array(
                    'id' => 'bagage',
                    'nom' => 'Agent bagage',
                    'sous_titre' => 'Rakieta Bagage',
                    'description' => 'À installer sur le terminal de gare de l\'agent bagage, en parallèle du guichet web. Une fois ouverte, l\'application détecte toute seule une version plus récente et propose de l\'installer.',
                    'chemin' => FCPATH . 'assets/bagage/app/rakieta-bagage.apk',
                    'fichier' => 'rakieta-bagage.apk',
                    'version_json' => FCPATH . 'assets/bagage/app/version.json',
                    'icone' => 'fa-suitcase',
                ),
            );

            foreach ($defs as $id => $app) {
                $chemin = $app['chemin'];
                $disponible = is_file($chemin) && is_readable($chemin);
                $defs[$id]['disponible'] = $disponible;
                $defs[$id]['taille'] = $disponible ? (int) filesize($chemin) : 0;
                $defs[$id]['modifie'] = $disponible ? (int) filemtime($chemin) : 0;
                $defs[$id]['version'] = '';
                $defs[$id]['notes'] = '';
                $defs[$id]['publie'] = '';
                if (is_file($app['version_json'])) {
                    $json = json_decode((string) file_get_contents($app['version_json']), true);
                    if (is_array($json)) {
                        $defs[$id]['version'] = isset($json['versionName']) ? (string) $json['versionName'] : '';
                        $defs[$id]['notes'] = isset($json['notes']) ? (string) $json['notes'] : '';
                        $defs[$id]['publie'] = isset($json['publishedAt']) ? (string) $json['publishedAt'] : '';
                    }
                }
            }

            return $defs;
        }

        /**
         * Page guide TEI — admin uniquement.
         */
        public function tei_guide()
        {
            if (!$this->_tei_admin_only()) {
                return;
            }
            redirect(base_url('assets/tei/'));
        }

        /**
         * Page iPhone TEI — admin uniquement.
         */
        public function tei_ios()
        {
            if (!$this->_tei_admin_only()) {
                return;
            }
            redirect(base_url('assets/tei/ios/'));
        }

        /**
         * @return bool true si admin autorisé
         */
        protected function _tei_admin_only()
        {
            if (!$this->session->userdata('agent') || !$this->session->userdata('company')) {
                $this->session->set_flashdata('login_error', 1);
                redirect('login/ins');
                return false;
            }
            if ((string) $this->session->agent->userole !== '1') {
                $this->session->set_flashdata(
                    'error',
                    'Le téléchargement de l\'application Android est réservé au compte administrateur.'
                );
                redirect('home/main1');
                return false;
            }

            return true;
        }
    }
    
    /** End of file: Home.php **/
    /** File location: application/controllers/Home.php **/