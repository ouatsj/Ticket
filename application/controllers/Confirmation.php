<?php defined('BASEPATH') OR exit('No direct script access allowed');
    
    class Confirmation extends MY_Controller
    {
        public $confirmation;
        public $company;
        protected $property = array(
            'title' => 'Confirmations',
            'UPDATE_SUCCESS' => FALSE,
            'INSERT_SUCCESS' => FALSE,
        );
        
        public function __construct()
        {
            parent::__construct();
            setlocale(LC_TIME, 'fr_FR', 'fra');
            $this->property['pagetitle'] = utf8_encode(strftime("%d %b %G", now()));
            if (!function_exists('ticket_code_for_leg')) {
                $this->load->helper('ticket_prix');
            }
        }

        /**
         * Code ticket confirmation par jambe : 1 = base, 2 = baseB (bis), 3 = C, 4 = D.
         *
         * @param int $legIndex
         * @return string
         */
        protected function _code_ticket_confirm_leg($legIndex = 1)
        {
            $base = trim((string) $this->input->post('codeconfirm'));
            if ($base === '') {
                $base = trim((string) $this->input->post('code_ticket'));
            }
            return function_exists('ticket_code_for_leg')
                ? ticket_code_for_leg($base, (int) $legIndex)
                : $base;
        }

        /**
         * Rôle 17 : injecte escale figée + filtre lignes / destinations bagage-courrier.
         *
         * @param int|string $uid roleattribut
         * @param string $gd
         */
        protected function _role17_apply_escale_ops($uid, $gd = '')
        {
            if (!function_exists('role17_inject_property')) {
                $this->load->helper('role17_context');
            }
            $this->property = role17_inject_property($this->property, $uid, $gd);
        }

        /**
         * Bind opérateur escale pour aperçu admin/superviseur (URL uid = vendeur).
         * Évite conex null sur KOM24 → liens compte//… → 404.
         *
         * @param int|string $uid
         * @param string $ekey
         * @param string $gd
         * @return object|null
         */
        protected function _conex_escale_ops_bind(&$uid, $ekey, $gd)
        {
            $hint = (int) $uid;
            if ($hint > 0
                && function_exists('roleattribut_guard_is_supervisor')
                && roleattribut_guard_is_supervisor()
            ) {
                $conex = $this->m_compte_user->getusergare($ekey, $gd, $hint);
                if (!$conex || empty($conex->roleattribut)) {
                    $conex = $this->db->query(
                        "SELECT ar.*, ul.*, cu.*, u.*, r.*, g.*
                         FROM attributions_role ar
                         JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                         JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                         JOIN utilisateurs u ON cu.userlog_id = u.uid
                         JOIN user_roles r ON ar.userole = r.id_rols
                         JOIN gares g ON ul.guser = g.idengare
                         JOIN compagnies c ON g.compagniegare = c.cle_compagnie
                         JOIN entreprise e ON c.id_entrep = e.id_entreprise
                         WHERE e.ekey = ?
                         AND ar.roleattribut = ?
                         AND ar.activer_role = 0
                         LIMIT 1",
                        array($ekey, $hint)
                    )->row();
                }
                if ($conex && !empty($conex->roleattribut)) {
                    $uid = (int) $conex->roleattribut;
                    return $conex;
                }
                // Minimal : garder l’uid URL pour les liens même sans fiche gare.
                $uid = $hint;
                return (object) array(
                    'roleattribut' => $hint,
                    'userole' => '17',
                );
            }

            return $this->_roleattribut_guard_bind($uid, $ekey, $gd);
        }
        
        /**
         * @author KARAMA Adjaratou
         *         
         *
         */
        
        public function verificationcode($code)
        {
            $utput = $this->m_tamponcode->verificonf($this->session->company->ekey, $code);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $utput));
        }

        public function verifcodeconf($code)
        {
            $utputu = $this->m_tamponcode->verifconf($this->session->company->ekey, $code);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $utputu));
        }
        public function verifcodeconftran($code)
        {
            $utputut = $this->m_tamponcode->verifconftran($this->session->company->ekey, $code);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $utputut));
        }
        
        public function verifcodebon($code)
        {
            $utputbon = $this->m_bon_millitaire->verifbon($this->session->company->ekey, $code);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $utputbon));
        }

        public function verifitiragedepart($l, $d)
        {
            $tirag = $this->m_bordereaubagage->getlistad($this->session->company->ekey, $l, $d);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $tirag));
        }
        
        public function verifitiragedeparth($l, $d, $h)
        {
            $tiragh = $this->m_bordereaubagage->getlistadh($this->session->company->ekey, $l, $d, $h);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $tiragh));
        }
        public function verifcodecarte($code)
        {
            $utcarte = $this->m_carte_voyage->verifcart($code);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $utcarte));
        }
        
        public function verifcodeconftp($code)
        {
            $utputp = $this->m_tamponcode->verifconfirme($this->session->company->ekey, $code);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $utputp));
        }
        
        public function verificationcarte($code)
        {
            $putcarte = $this->m_tamponcode->verificarte($code);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $putcarte));
        }

        public function veriflignelg($lgs)
        {
            $putlg = $this->m_lignes->lggets($this->session->company->id_entreprise, $lgs);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $putlg));
        }
        
        public function verifconfprog($axe, $dt)
        {
            $outputh = $this->m_programme->timeconf($this->session->company->ekey, $axe, $dt);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $outputh));
        }
        
        public function verifsoug($axe)
        {
            $outs = $this->m_sousgare->sgettr($this->session->company->ekey, $axe);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $outs));
        }

        public function verifconfquart($axe)
        {
            $qou= $this->m_quartier->qartligne($this->session->company->ekey, $axe);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $qou));
        }
        
        public function verifquart($gaid)
        {
            $gaid = rawurldecode($gaid);
            $ekey = $this->session->company->ekey;
            $this->load->helper('app_cache');
            $quarts = app_cache_remember('quart_gare_' . $ekey . '_' . $gaid, 600, function () use ($ekey, $gaid) {
                return $this->m_quartier->getqart1($ekey, $gaid);
            });
            session_release_lock();
            return $this->load->view('beagle/pages/_programme/json', array('json' => $quarts));
        }

        
        public function verifprogramm($lg, $d)
        {
            //affiche toute les heures
            //$outps = $this->m_programme->prog($this->session->company->ekey, $lg, $d);
            $outps = $this->m_programme->heureligne($this->session->company->ekey, $lg, $d);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $outps));
            
        }

        public function verifinforecu($code)
        {
            $utpur = $this->m_bagage->verifinumrecu($this->session->company->ekey, $code);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $utpur));
        }

        public function verifinforecus($code, $lg)
        {
            $utpurs = $this->m_bagage->verifinumrecus($this->session->company->ekey, $code, $lg);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $utpurs));
        }

        public function sverifinforecus($code)
        {
            $sutpurs = $this->m_bagage->sverifinumrecus($this->session->company->ekey, $code);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $sutpurs));
        }

        public function verifitine($axe, $lg)
        {
            
            $outitin = $this->m_itineraire->sgetitine($this->session->company->ekey, $axe, $lg);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $outitin));
            
        }

        public function fetch_typecourriers()
        {
            $tys = $this->m_categ->get($this->session->company->id_entreprise);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $tys));
        }

        public function fetch_typecourrier($ty)
        {
            $tye = $this->m_valeurattrib->getyp($this->session->company->ekey, $ty);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $tye));
        }

        public function fetch_mont($f, $ax, $t)
        {
            $datas = $this->m_valeurs->inter($this->session->company->ekey, $f, $ax, $t);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $datas));
        }

        public function verifinfos($n = '')
        {
            $n = trim((string) $n);
            if ($n === '' || strcasecmp($n, 'undefined') === 0) {
                return $this->load->view('beagle/pages/_programme/json', array('json' => null));
            }
            $contcl = $this->m_client->infocl($n);
            if (empty($contcl)) {
                $digits = preg_replace('/\D/', '', $n);
                if ($digits !== '' && $digits !== $n) {
                    $contcl = $this->m_client->infocl($digits);
                }
            }
            if (empty($contcl) && method_exists($this->m_client, 'infocl_digits')) {
                $contcl = $this->m_client->infocl_digits($n);
            }
            return $this->load->view('beagle/pages/_programme/json', array('json' => $contcl));
        }

        public function selectpartenaire($n)
        {
            $partcl = $this->m_client->getclt($n);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $partcl));
        }

        public function selectmembre($n)
        {
            $memcl = $this->m_client->getmemb($n);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $memcl));
        }

        public function verifinfoclients($n)
        {
            $cl = $this->m_client->cl($n);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $cl));
        }

        public function verifinfosmat($m)
        {
            $persomatri = $this->m_personnels->getinfos($m);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $persomatri));
        }

        public function verifinfoperso($m)
        {
            $id = $this->m_personnels->infopr($this->session->company->ekey, $m);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $id));
        }

        public function selectperso($mt)
        {
            $pers = $this->m_personnels->infop();
            return $this->load->view('beagle/pages/_programme/json', array("json" => $pers));
        }

        public function verifcodecourrier($code, $g, $sg)
        {
            $outcrier = $this->m_courrier_expedier->getrecept($this->session->company->ekey, $code, $g, $sg);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $outcrier));
        }

        public function verifcodecourrierperso($code, $g, $sg)
        {
            $outcrierp = $this->m_courrier_expedier->getreceptperso($this->session->company->ekey, $code, $g, $sg);
            return $this->load->view('beagle/pages/_programme/json', array('json' => $outcrierp));
        }

        public function confirme($ckey)
        {
            $this->company = $this->m_entreprises->get_key($ckey);

            $gid = $this->input->post('gareconnect');
            $iduser = $this->_roleattribut_guard_post_id($this->company->ekey);
            $sgid = $this->input->post('sousgareconnect');
            if ((int) $iduser <= 0) {
                compte_arret_redirect_guichet(0, $gid, $sgid, 'Session ou guichet invalide. Déconnectez-vous et reconnectez-vous.');
                return;
            }
            if ($msg = compte_arret_guard_sale('ticket', $iduser, $gid)) {
                compte_arret_redirect_guichet($iduser, $gid, $sgid, $msg);
                return;
            }
             
            $imprimeordinaire = $this->input->post('ordinaire');
            $imprimeepson = $this->input->post('epson');
            $idcmpt = $this->input->post('compconnected');
            $usen = substr($this->session->agent->username, 0, 1);
            $today = mdate("%Y-%m-%d", now('UTC'));
       
            $heuredepRaw = (string) $this->input->post('heuredep');
            $hdParts = explode('/', $heuredepRaw);
            $dpclient = isset($hdParts[0]) ? $hdParts[0] : '';
            $tf = '1';
            if (isset($hdParts[1]) && $hdParts[1] !== '' && strpos((string) $hdParts[1], ':') === false) {
                $tf = $hdParts[1];
            }
            //$lhr1 = substr($tf1, $cdptfb + 1, strlen($tf1));

            $p_sieg = $this->input->post('depsiege');
            $rcl = $this->input->post('cppasnompconf');
            $rcp = $this->input->post('cppasprenompconf');
            $rcn = $this->input->post('cppascnibpconf');
            $rcd = $this->input->post('cppasdatepconf');
            $rl = $this->input->post('lieupconf');
            $tycl = $this->input->post('typeclient');
            $cdconf = $this->input->post('codeconfirm');
            $cdegid = strpos($this->input->post('depargare'), '/');
            $lhgid = substr($this->input->post('depargare'), 0, $cdegid);
            $hrgid = substr($this->input->post('depargare'), $cdegid + 1, strlen($this->input->post('depargare')));
                
            if($imprimeordinaire)
            {
                if($this->input->post('codeconfirm')!= '' AND $hrgid != '' AND $this->input->post('depsiege')!= '')
                {
                    $passecompter = $this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE p.datep_create = '$today' AND p.idcptuser = '$iduser' AND p.code_ticket != 'R'")->row();
                    $passecompt = $this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE p.datep_create = '$today'")->row();

                    $tppasconf = mdate("%y%m%d", now('UTC')).($passecompter->id + 1).$gid.$usen.$iduser;

                    $tampo = $iduser.$usen.$gid.($passecompter->id + 1).mdate("%y%m%d", now('UTC'));

                    if($this->input->post('clientconfirme') != '' AND $rcl === $this->input->post('rcfclient') AND $rcp === $this->input->post('prcfclient') 
                    AND $rcn === $this->input->post('cnibcf') AND $tycl === $this->input->post('typeclient') AND $rcd === $this->input->post('cfdate_cnib') AND $rl === $this->input->post('lieucf'))
                    {
                    
                        $siegeoccuper = $this->db->query("SELECT * FROM passager ps WHERE ps.code_pro = '$dpclient' AND ps.num_siege_categorie = '$p_sieg'")->row();
                        
                        if($siegeoccuper == NULL ) 
                        {
                            
                            
                            $argv = array(
                                'nom_client' => $this->input->post('rcfclient'),
                                'type_client' => $this->input->post('typeclient'),
                                'prenom_client' => $this->input->post('prcfclient'),
                                'contact_client' => $this->input->post('rcfclient_contact'),
                                'num_CNIB' => $this->input->post('cnibcf'),
                                'date_delivre' => $this->input->post('cfdate_cnib'),
                                'lieu_delivre' => $this->input->post('lieucf'),
                                'comment_client' => $this->input->post('commentclient'),
                                'datedoc' => mdate("%Y/%m/%d", now('UTC')),
                            );
                            $this->m_client->update($this->input->post('clientconfirme'), $argv);

                            $arraycodetampotr = array(
                                'codtampon' => $tampo,
                            );
                            
                            $tampo = $this->m_tamponcodetr->create($arraycodetampotr);

                            $arraycodetampon = array(
                                'tamponcod' => $tppasconf,
                                'tamponcodtr' => $tampo,
                            );
                            $tampon = $this->m_tamponcode->create($arraycodetampon);

                            $passagerarray = array(
                                'code_passager' => $tppasconf,
                                'code_ticket' => $this->input->post('codeconfirm'),
                                'idcptuser' => $iduser,
                                'id_client_pass' => $this->input->post('clientconfirme'),
                                'code_pro' => $dpclient,
                                'departclient_idgare' => $hrgid,
                                'num_siege_categorie' => $this->input->post('depsiege'),
                                'num_cat' => $this->input->post('catconfirm'),
                                'quart' => $this->input->post('quartconfirm'),
                                'statut_confirme' => 'confirm',
                                'createpas_at' => now('UTC'),
                                'datep_create' => mdate("%Y/%m/%d", now('UTC')),
                            );
                            $passrid = $this->m_passager->create($passagerarray);

                            

                            $cod = $this->input->post('codeconfirm');
                            $h = $this->input->post('lignehrconf');
                            
                            $dte = date('H:i', time('H:i')+3600);
                            $result = $this->db->query("SELECT p.code_passager, p.code_ticket, p.code_pro, pr.code_progr, pr.id_heur, lh.heure_identif, h.heure, pr.date_progr FROM passager p
                                        JOIN programme pr ON p.code_pro = pr.code_progr
                                        JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                                        JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                                        JOIN heures h ON lh.heure_identif=h.id_heure
                                        WHERE h.heure <= '$dte' AND pr.date_progr = '$today' AND p.code_ticket = 'R'")->result();
                            
                                            foreach ($result as $rew) {
                                                $plarray = array(
                                                    'num_siege_categorie' => NULL,
                                                    'prixvente' => NULL,
                                                    'num_cat' => NULL,
                                                );
                                                $this->m_passager->update($rew->code_passager, $rew->code_ticket, $plarray);
                                                
                                            }
                                            $cp = $dpclient;
                                            $d = $this->input->post('depsiege');

                                            $results = $this->db->query("SELECT * FROM tampon_siege t WHERE t.codepro = '$cp' AND t.numsieg = '$d'")->row();
                                                    
                                            $delarray = array(
                                                'codepro' => $dpclient,
                                                'numsieg' => $this->input->post('depsiege'),
                                            );
                                            $this->_tampon_siege_del_row($results);

                               
                                redirect('Historique_Passagers/print_conf/' . $this->session->company->ekey.'/' . $tppasconf .'/'.$tf.'/' . $h.'/'. $gid.'/'.$iduser.'/'.$sgid);
                        }

                        else
                        {
                            redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
                        }
                    
                    }
                    else
                    {

                        $siegeoccuper = $this->db->query("SELECT * FROM passager ps WHERE ps.code_pro = '$dpclient' AND ps.num_siege_categorie = '$p_sieg'")->row();
                        
                        if($siegeoccuper == NULL )
                        {
                            $argv = array(
                                'nom_client' => $this->input->post('rcfclient'),
                                'type_client' => $this->input->post('typeclient'),
                                'prenom_client' => $this->input->post('prcfclient'),
                                'contact_client' => $this->input->post('rcfclient_contact'),
                                'num_CNIB' => $this->input->post('cnibcf'),
                                'date_delivre' => $this->input->post('cfdate_cnib'),
                                'lieu_delivre' => $this->input->post('lieucf'),
                                'comment_client' => $this->input->post('commentclient'),
                                'datedoc' =>  mdate("%Y/%m/%d", now('UTC')),
                            );
                            $clhid = $this->m_client->create($argv);
                            
                            
                            $arraycodetampotr = array(
                                'codtampon' => $tampo,
                            );
                            
                            $tampo = $this->m_tamponcodetr->create($arraycodetampotr);

                            $arraycodetampon = array(
                                'tamponcod' => $tppasconf,
                                'tamponcodtr' => $tampo,
                            );
                            $tampon = $this->m_tamponcode->create($arraycodetampon);

                            $pasarray = array(
                                'code_passager' => $tppasconf,
                                'code_ticket' => $this->input->post('codeconfirm'),
                                'idcptuser' => $iduser,
                                'id_client_pass' => $clhid,
                                'code_pro' => $dpclient,
                                'departclient_idgare' => $hrgid,
                                'num_siege_categorie' => $this->input->post('depsiege'),
                                'num_cat' => $this->input->post('catconfirm'),
                                'quart' => $this->input->post('quartconfirm'),
                                'statut_confirme' => 'confirm',
                                'createpas_at' => now('UTC'),
                                'datep_create' => mdate("%Y/%m/%d", now('UTC')),
                            );
                            $passrid = $this->m_passager->create($pasarray);


                            
                            $cod = $this->input->post('codeconfirm');
                            $h = $this->input->post('lignehrconf');

                            $dte = date('H:i', time('H:i')+3600);
                                            $result = $this->db->query("SELECT p.code_passager, p.code_ticket, p.code_pro, pr.code_progr, pr.id_heur, lh.heure_identif, h.heure, pr.date_progr FROM passager p
                                            JOIN programme pr ON p.code_pro = pr.code_progr
                                            JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                                            JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                                            JOIN heures h ON lh.heure_identif = h.id_heure
                                            WHERE h.heure <= '$dte' AND pr.date_progr = '$today' AND p.code_ticket = 'R'")->result();
                            
                                            foreach ($result as $rew) {
                                                $plarray = array(
                                                    'num_siege_categorie' => NULL,
                                                    'prixvente' => NULL,
                                                    'num_cat' => NULL,
                                                );
                                                $this->m_passager->update($rew->code_passager, $rew->code_ticket, $plarray);
                                                
                                            }
                                            $cp = $dpclient;
                                            $d = $this->input->post('depsiege');

                                            $results = $this->db->query("SELECT * FROM tampon_siege t WHERE t.codepro = '$cp' AND t.numsieg = '$d'")->row();
                                                    
                                            $delarray = array(
                                                'codepro' => $dpclient,
                                                'numsieg' => $this->input->post('depsiege'),
                                            );
                                            $this->_tampon_siege_del_row($results);

                            
                            redirect('Historique_Passagers/print_conf/' . $this->session->company->ekey.'/' . $tppasconf .'/'.$tf.'/' . $h.'/'. $gid.'/'.$iduser.'/'.$sgid); 
                        }
                        else
                        {
                            redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
                        }
                    }
                }
                else
                {
                    redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
                
                }
            }
            
            if($imprimeepson)
            {
                if($this->input->post('codeconfirm')!= '' AND $hrgid != '' AND $this->input->post('depsiege') != '' AND
                    $this->input->post('nombretransitecf') === '')
                {
                    $passecompter = $this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE p.datep_create = '$today' AND p.idcptuser = '$iduser' AND p.code_ticket != 'R'")->row();
                    $passecompt = $this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE p.datep_create = '$today'")->row();

                    $tppasconf = mdate("%y%m%d", now('UTC')).($passecompter->id + 1).$gid.$usen.$iduser;

                    $tampo = $iduser.$usen.$gid.($passecompter->id + 1).mdate("%y%m%d", now('UTC'));

                    if($this->input->post('clientconfirme') != '' AND $rcl === $this->input->post('rcfclient') AND $rcp === $this->input->post('prcfclient') 
                    AND $rcn === $this->input->post('cnibcf') AND $tycl === $this->input->post('typeclient') AND $rcd === $this->input->post('cfdate_cnib') AND $rl === $this->input->post('lieucf'))
                    {
                    
                        $siegeoccuper = $this->db->query("SELECT * FROM passager ps WHERE ps.code_pro = '$dpclient' AND ps.num_siege_categorie = '$p_sieg'")->row();
                        
                        if($siegeoccuper == NULL ) 
                        {
                            
                            
                            $argv = array(
                                'nom_client' => $this->input->post('rcfclient'),
                                'type_client' => $this->input->post('typeclient'),
                                'prenom_client' => $this->input->post('prcfclient'),
                                'contact_client' => $this->input->post('rcfclient_contact'),
                                'num_CNIB' => $this->input->post('cnibcf'),
                                'date_delivre' => $this->input->post('cfdate_cnib'),
                                'lieu_delivre' => $this->input->post('lieucf'),
                                'comment_client' => $this->input->post('commentclient'),
                                'datedoc' =>  mdate("%Y/%m/%d", now('UTC')),
                            );
                            $this->m_client->update($this->input->post('clientconfirme'), $argv);


                            $arraycodetampotr = array(
                                'codtampon' => $tampo,
                            );
                            
                            $tampo = $this->m_tamponcodetr->create($arraycodetampotr);

                            $arraycodetampon = array(
                                'tamponcod' => $tppasconf,
                                'tamponcodtr' => $tampo,
                            );
                            $tampon = $this->m_tamponcode->create($arraycodetampon);

                            $passagerarray = array(
                                'code_passager' => $tppasconf,
                                'code_ticket' => $this->input->post('codeconfirm'),
                                'idcptuser' => $iduser,
                                'id_client_pass' => $this->input->post('clientconfirme'),
                                'code_pro' => $dpclient,
                                'departclient_idgare' => $hrgid,
                                'num_siege_categorie' => $this->input->post('depsiege'),
                                'num_cat' => $this->input->post('catconfirm'),
                                'quart' => $this->input->post('quartconfirm'),
                                'statut_confirme' => 'confirm',
                                'createpas_at' => now('UTC'),
                                'datep_create' => mdate("%Y/%m/%d", now('UTC')),
                            );
                            $passrid = $this->m_passager->create($passagerarray);

                            

                            $cod = $this->input->post('codeconfirm');
                            $h = $this->input->post('lignehrconf');
                            
                            $dte = date('H:i', time('H:i')+3600);
                            $result = $this->db->query("SELECT p.code_passager, p.code_ticket, p.code_pro, pr.code_progr, pr.id_heur, lh.heure_identif, h.heure, pr.date_progr FROM passager p
                                        JOIN programme pr ON p.code_pro = pr.code_progr
                                        JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                                        JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                                        JOIN heures h ON lh.heure_identif=h.id_heure
                                        WHERE h.heure <= '$dte' AND pr.date_progr = '$today' AND p.code_ticket = 'R'")->result();
                            
                                            foreach ($result as $rew) {
                                                $plarray = array(
                                                    'num_siege_categorie' => NULL,
                                                    'prixvente' => NULL,
                                                    'num_cat' => NULL,
                                                );
                                                $this->m_passager->update($rew->code_passager, $rew->code_ticket, $plarray);
                                                
                                            }
                                            $cp = $dpclient;
                                            $d = $this->input->post('depsiege');

                                            $results = $this->db->query("SELECT * FROM tampon_siege t WHERE t.codepro = '$cp' AND t.numsieg = '$d'")->row();
                                                    
                                            $delarray = array(
                                                'codepro' => $dpclient,
                                                'numsieg' => $this->input->post('depsiege'),
                                            );
                                            $this->_tampon_siege_del_row($results);

                               
                                redirect('Historique_Passagers/printep_conf/' . $this->session->company->ekey.'/' . $tppasconf .'/'.$tf.'/' . $h.'/'. $gid.'/'.$iduser.'/'.$sgid);
                        }

                        else
                        {
                            redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
                        }
                    
                    }
                    else
                    {

                        $siegeoccuper = $this->db->query("SELECT * FROM passager ps WHERE ps.code_pro = '$dpclient' AND ps.num_siege_categorie = '$p_sieg'")->row();
                        
                        if($siegeoccuper == NULL )
                        {
                            $argv = array(
                                'nom_client' => $this->input->post('rcfclient'),
                                'type_client' => $this->input->post('typeclient'),
                                'prenom_client' => $this->input->post('prcfclient'),
                                'contact_client' => $this->input->post('rcfclient_contact'),
                                'num_CNIB' => $this->input->post('cnibcf'),
                                'date_delivre' => $this->input->post('cfdate_cnib'),
                                'lieu_delivre' => $this->input->post('lieucf'),
                                'comment_client' => $this->input->post('commentclient'),
                                'datedoc' =>  mdate("%Y/%m/%d", now('UTC')),
                            );

                            $clhid = $this->m_client->create($argv);
                            
                            $arraycodetampotr = array(
                                'codtampon' => $tampo,
                            );
                            
                            $tampo = $this->m_tamponcodetr->create($arraycodetampotr);

                            $arraycodetampon = array(
                                'tamponcod' => $tppasconf,
                                'tamponcodtr' => $tampo,
                            );
                            $tampon = $this->m_tamponcode->create($arraycodetampon);

                            $pasarray = array(
                                'code_passager' => $tppasconf,
                                'code_ticket' => $this->input->post('codeconfirm'),
                                'idcptuser' => $iduser,
                                'id_client_pass' => $clhid,
                                'code_pro' => $dpclient,
                                'departclient_idgare' => $hrgid,
                                'num_siege_categorie' => $this->input->post('depsiege'),
                                'num_cat' => $this->input->post('catconfirm'),
                                'quart' => $this->input->post('quartconfirm'),
                                'statut_confirme' => 'confirm',
                                'createpas_at' => now('UTC'),
                                'datep_create' => mdate("%Y/%m/%d", now('UTC')),
                            );
                            $passrid = $this->m_passager->create($pasarray);


                            
                            $cod = $this->input->post('codeconfirm');
                            $h = $this->input->post('lignehrconf');

                            $dte = date('H:i', time('H:i')+3600);
                                $result = $this->db->query("SELECT p.code_passager, p.code_ticket, p.code_pro, pr.code_progr, pr.id_heur, lh.heure_identif, h.heure, pr.date_progr FROM passager p
                                JOIN programme pr ON p.code_pro = pr.code_progr
                                JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                                JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                                JOIN heures h ON lh.heure_identif = h.id_heure
                                WHERE h.heure <= '$dte' AND pr.date_progr = '$today' AND p.code_ticket = 'R'")->result();
                
                                foreach ($result as $rew) {
                                    $plarray = array(
                                        'num_siege_categorie' => NULL,
                                        'prixvente' => NULL,
                                        'num_cat' => NULL,
                                    );
                                    $this->m_passager->update($rew->code_passager, $rew->code_ticket, $plarray);
                                    
                                }
                                $cp = $dpclient;
                                $d = $this->input->post('depsiege');

                                $results = $this->db->query("SELECT * FROM tampon_siege t WHERE t.codepro = '$cp' AND t.numsieg = '$d'")->row();
                                        
                                $delarray = array(
                                    'codepro' => $dpclient,
                                    'numsieg' => $this->input->post('depsiege'),
                                );
                                $this->_tampon_siege_del_row($results);
                                            
                            
                            redirect('Historique_Passagers/printep_conf/' . $this->session->company->ekey.'/' . $tppasconf .'/'.$tf.'/' . $h.'/'. $gid.'/'.$iduser.'/'.$sgid); 
                        }
                        else
                        {
                            redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
                        }
                    }
                }
                
                if($this->input->post('codeconfirm') != '' AND $hrgid != '' AND $this->input->post('depsiege') != '' AND $this->input->post('nombretransitecf') != NULL AND $this->input->post('heuredeptitinecf') != '' AND 
                    $this->input->post('passagersiegesitinescf') != NULL)
                {

                    $passecompter = $this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE p.datep_create = '$today' AND p.idcptuser = '$iduser' AND p.code_ticket != 'R'")->row();
                    $passecompt = $this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE p.datep_create = '$today'")->row();

                    $tppasconf = mdate("%y%m%d", now('UTC')).($passecompter->id + 1).$gid.$usen.$iduser;

                    $tampo = $iduser.$usen.$gid.($passecompter->id + 1).mdate("%y%m%d", now('UTC'));

                    $today = mdate("%Y-%m-%d", now('UTC'));
                            
                    $reg = $this->input->post('departlignetranscf');
                    
                    $cd = $this->input->post('compgcf');

                    $dpclientcf = $this->input->post('progcodtranscf');
                    $p_siegcf = $this->input->post('depsiege');


                    $h_posdtrcf = strpos($this->input->post('heuredeptitinecf'), '/');
                    

                    $dpclientcf2 = substr($this->input->post('heuredeptitinecf'), 0, $h_posdtrcf);

                    $p_siegcf1 = $this->input->post('passagersiegesitinescf');

                    $p_siegcf2 = $this->input->post('passagersiegesitinescf1');

                    $h_posdtrcf1 = strpos($this->input->post('idcheminheurecf'), '/');
                                        
                    $dpclientcf3 = substr($this->input->post('idcheminheurecf'), 0, $h_posdtrcf1);

                    $p_siegcf3 = $this->input->post('passagersiegesitinescf2');

                    $h_posdtrcf2 = strpos($this->input->post('idcheminheurecf1'), '/');
                                        
                    $dpclientcf4 = substr($this->input->post('idcheminheurecf1'), 0, $h_posdtrcf2);

                    $quacf = $this->input->post('quartconfirmecf');
                    $proposicf = $this->input->post('itincodeescf');
                    $lignetineraircf = $this->input->post('lignetinerairescf');
                    if($this->input->post('nombretransitecf') == 2)
                    {
                        
                        if($this->input->post('transitedepargarecf1') != '' AND $this->input->post('passagersiegesitinescf') != '' AND $this->input->post('transitedepargarecf2') != '')
                        {
                            $siegeoccupercf = $this->db->query("SELECT * FROM passager ps WHERE ps.code_pro = '$dpclientcf' AND ps.num_siege_categorie = '$p_siegcf'")->row();

                            $siegeoccupercf2 = $this->db->query("SELECT * FROM passager ps WHERE ps.code_pro = '$dpclientcf2' AND ps.num_siege_categorie = '$p_siegcf1'")->row();
            
                           if($siegeoccupercf == NULL AND $siegeoccupercf2 == NULL) 
                            {
                                if($this->input->post('clientconfirme') != '' AND $rcl === $this->input->post('rcfclient') AND $rcp === $this->input->post('prcfclient') 
                                AND $rcn === $this->input->post('cnibcf') AND $tycl === $this->input->post('typeclient') AND $rcd === $this->input->post('cfdate_cnib') AND $rl === $this->input->post('lieucf'))
                                {
                                
                                
                                    $argv = array(
                                        'nom_client' => $this->input->post('rcfclient'),
                                        'type_client' => $this->input->post('typeclient'),
                                        'prenom_client' => $this->input->post('prcfclient'),
                                        'contact_client' => $this->input->post('rcfclient_contact'),
                                        'num_CNIB' => $this->input->post('cnibcf'),
                                        'date_delivre' => $this->input->post('cfdate_cnib'),
                                        'lieu_delivre' => $this->input->post('lieucf'),
                                        'comment_client' => $this->input->post('commentclient'),
                                        'datedoc' =>  mdate("%Y/%m/%d", now('UTC')),
                                    );
                                    $this->m_client->update($this->input->post('clientconfirme'), $argv);

                                    
                                    $arraycodetampotr = array(
                                        'codtampon' => $tampo,
                                    );
                                    $tampo = $this->m_tamponcodetr->create($arraycodetampotr);

                                   
                                    $arraycodetampon = array(
                                        'tamponcod' => $tppasconf,
                                        'tamponcodtr' => $tampo,
                                    );
                                    $tampon = $this->m_tamponcode->create($arraycodetampon);

                                    $passagerarray = array(
                                        'code_passager' => $tppasconf,
                                        'code_ticket' => $this->input->post('codeconfirm'),
                                        'idcptuser' => $iduser,
                                        'id_client_pass' => $this->input->post('clientconfirme'),
                                        'code_pro' => $this->input->post('progcodtranscf'),
                                        'departclient_idgare' => $this->input->post('transitedepargarecf1'),
                                        'statut_confirme' => 'confirm',
                                        'num_siege_categorie' => $this->input->post('depsiege'),
                                        'num_cat' => $this->input->post('catgorietranscf'),
                                        'quart' => $this->input->post('quartconfirmecf1'),
                                        'createpas_at' => now('UTC'),
                                        'datep_create' => mdate("%Y-%m-%d", now('UTC')),
                                        );
                                        $passrid = $this->m_passager->create($passagerarray);

                                        $reg1 = $this->input->post('gidtransitecf');
                                            
                                        $cd1 = $this->input->post('compgcf1');

                                        $passecompter1 =$this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE p.datep_create = '$today' AND p.idcptuser = '$iduser' AND p.code_ticket != 'R'")->row();
                                                
                                        $passecompt1 = $this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE p.datep_create = '$today'")->row();

                                        $codp1 = mdate("%d%m%y", now('UTC')).$reg.($passecompter1->id + 1).$usen.$iduser;

                                        
                                        $tampon1 = mdate("%y%m%d", now('UTC')).($passecompter1->id + 1).$reg.$usen.$iduser;

                                        $h_posd = strpos($this->input->post('heuredeptitinecf'), '/');
                                        
                                        $h_gdp = substr($this->input->post('heuredeptitinecf'), 0, $h_posd);
                                        
                                        $h_direction = substr($this->input->post('heuredeptitinecf'), $h_posd + 1, strlen($this->input->post('heuredeptitinecf')));
                                        
                                        $hr_posd = strpos($h_direction, '/');
                                        $post_trans = substr($h_direction, 0, $hr_posd);
                                        
                                        $itinetras = substr($h_direction, $hr_posd + 1, strlen($h_direction));
                                        
                                        $dbitra = strpos($itinetras, '/');
                                        
                                        $fnitra = substr($itinetras, 0, $dbitra);
                                        
                                        $lhertra = substr($itinetras, $dbitra + 1, strlen($itinetras));
                                        
                                        $dbitra1 = strpos($lhertra, '/');
                                        
                                        $fnitra1 = substr($lhertra, 0, $dbitra1);
                                        
                                        $lhertra1 = substr($lhertra, $dbitra1 + 1, strlen($lhertra));


                            
                                        $arraycodetampon1 = array(
                                            'tamponcod' => $tampon1,
                                            'tamponcodtr' => $tampo,
                                        );
                                        
                                        $tampon1 = $this->m_tamponcode->create($arraycodetampon1);

                                        $passagerarray1 = array(
                                            'code_passager' => $tampon1,
                                            'code_ticket' =>$this->_code_ticket_confirm_leg(2),
                                            'idcptuser' => $iduser,
                                            'id_client_pass' => $this->input->post('clientconfirme'),
                                            'code_pro' => $h_gdp,
                                            'departclient_idgare' => $this->input->post('transitedepargarecf2'),
                                            'statut_confirme' => 'confirm',
                                            'num_siege_categorie' => $this->input->post('passagersiegesitinescf'),
                                            'num_cat' => $this->input->post('catgorietransitcf'),
                                            'quart' => $this->input->post('quartconfirm'),
                                            'createpas_at' => now('UTC'),
                                            'datep_create' => mdate("%Y-%m-%d", now('UTC')),
                                        );
                                        $passrid2 = $this->m_passager->create($passagerarray1);

                                        
                                    $cp1 = $h_gdp;
                                    $d1 = $this->input->post('passagersiegesitinescf1');

                                    $results1 = $this->db->query("SELECT * FROM tampon_siege t WHERE t.codepro = '$cp1' AND t.numsieg = '$d1'")->row();
                                            
                                    $delarray1 = array(
                                        'codepro' => $h_gdp,
                                        'numsieg' => $this->input->post('passagersiegesitinescf1'),
                                    );
                                    
                                    $this->_tampon_siege_del_row($results1);

                                    $cdecf = strpos($this->input->post('heuredep'), '/');
                                    $lhrcf = substr($this->input->post('heuredep'), 0, $cdecf);
                                        
                                    $lhrcff = substr($this->input->post('heuredep'), $cdecf + 1, strlen($this->input->post('heuredep')));

                                    $cde = strpos($lhrcff, '/');
                                    $lhrcfr = substr($lhrcff, 0, $cde);

                                    $lhr = substr($lhrcff, $cde + 1, strlen($lhrcff));
                                    
                                    $dte = date('H:i', time('H:i')+3600);
                                    $result = $this->db->query("SELECT p.code_passager, p.code_ticket, p.code_pro, pr.code_progr, pr.id_heur, lh.heure_identif, h.heure, pr.date_progr FROM passager p
                                    JOIN programme pr ON p.code_pro = pr.code_progr
                                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                                    JOIN heures h ON lh.heure_identif = h.id_heure
                                    WHERE h.heure <= '$dte' AND pr.date_progr = '$today' AND p.code_ticket = 'R'")->result();
                    
                                    foreach ($result as $rew) {
                                        $plarray = array(
                                            'num_siege_categorie' => NULL,
                                            'prixvente' => NULL,
                                            'num_cat' => NULL,
                                        );
                                        $this->m_passager->update($rew->code_passager, $rew->code_ticket, $plarray);
                                        
                                    }
                                    
                                    $cp = $this->input->post('progcodtranscf');
                                    $d = $this->input->post('depsiege');

                                    $results = $this->db->query("SELECT * FROM tampon_siege t WHERE t.codepro = '$cp' AND t.numsieg = '$d'")->row();
                                            
                                    $delarray = array(
                                        'codepro' => $this->input->post('depsiege'),
                                        'numsieg' => $this->input->post('depsiege'),
                                    );
                                    
                                    $this->_tampon_siege_del_row($results);

                                    
                                    redirect('Historique_Passagers/editpdfepsontranscf/' . $this->session->company->ekey .'/'.$tppasconf.'/'.$tf. '/'. $lhr.'/'.$tampon1.'/'.$fnitra1.'/'.$gid.'/'.$iduser. '/'.$sgid);
                                

                                }
                                else
                                {
                                
                                
                                    $argv = array(
                                        'nom_client' => $this->input->post('rcfclient'),
                                        'type_client' => $this->input->post('typeclient'),
                                        'prenom_client' => $this->input->post('prcfclient'),
                                        'contact_client' => $this->input->post('rcfclient_contact'),
                                        'num_CNIB' => $this->input->post('cnibcf'),
                                        'date_delivre' => $this->input->post('cfdate_cnib'),
                                        'lieu_delivre' => $this->input->post('lieucf'),
                                        'comment_client' => $this->input->post('commentclient'),
                                        'datedoc' =>  mdate("%Y/%m/%d", now('UTC')),
                                    );

                                    $clhid = $this->m_client->create($argv);
                                        $arraycodetampotr = array(
                                            'codtampon' => $tampo,
                                        );
                                        $tampo = $this->m_tamponcodetr->create($arraycodetampotr);
                                        $arraycodetampon = array(
                                            'tamponcod' => $tppasconf,
                                            'tamponcodtr' => $tampo,
                                        );
                                        $tampon = $this->m_tamponcode->create($arraycodetampon);

                                        $passagerarray = array(
                                            'code_passager' => $tppasconf,
                                            'code_ticket' => $this->input->post('codeconfirm'),
                                            'idcptuser' => $iduser,
                                            'id_client_pass' => $clhid,
                                            'code_pro' => $this->input->post('progcodtranscf'),
                                            'departclient_idgare' => $this->input->post('transitedepargarecf1'),
                                            'statut_confirme' => 'confirm',
                                            'num_siege_categorie' => $this->input->post('depsiege'),
                                            'num_cat' => $this->input->post('catgorietranscf'),
                                            'quart' => $this->input->post('quartconfirmecf1'),
                                            'createpas_at' => now('UTC'),
                                            'datep_create' => mdate("%Y-%m-%d", now('UTC')),
                                        );
                                        $passrid = $this->m_passager->create($passagerarray);

                                        $reg1 = $this->input->post('gidtransitecf');
                                            
                                        $cd1 = $this->input->post('compgcf1');

                                        $passecompter1 =$this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE p.datep_create = '$today' AND p.idcptuser = '$iduser' AND p.code_ticket != 'R'")->row();
                                                
                                        $passecompt1 = $this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE p.datep_create = '$today'")->row();

                                        $codp1 = mdate("%d%m%y", now('UTC')).$reg.($passecompter1->id + 1).$usen.$iduser;

                                        
                                        $tampon1 = mdate("%y%m%d", now('UTC')).($passecompter1->id + 1).$reg.$usen.$iduser;

                                        $h_posd = strpos($this->input->post('heuredeptitinecf'), '/');
                                        
                                        $h_gdp = substr($this->input->post('heuredeptitinecf'), 0, $h_posd);
                                        
                                        $h_direction = substr($this->input->post('heuredeptitinecf'), $h_posd + 1, strlen($this->input->post('heuredeptitinecf')));
                                        
                                        $hr_posd = strpos($h_direction, '/');
                                        $post_trans = substr($h_direction, 0, $hr_posd);
                                        
                                        $itinetras = substr($h_direction, $hr_posd + 1, strlen($h_direction));
                                        
                                        $dbitra = strpos($itinetras, '/');
                                        
                                        $fnitra = substr($itinetras, 0, $dbitra);
                                        
                                        $lhertra = substr($itinetras, $dbitra + 1, strlen($itinetras));
                                        
                                        $dbitra1 = strpos($lhertra, '/');
                                        
                                        $fnitra1 = substr($lhertra, 0, $dbitra1);
                                        
                                        $lhertra1 = substr($lhertra, $dbitra1 + 1, strlen($lhertra));

                                        $arraycodetampon1 = array(
                                            'tamponcod' => $tampon1,
                                            'tamponcodtr' => $tampo,
                                        );
                                        
                                        $tampon1 = $this->m_tamponcode->create($arraycodetampon1);
                                        $passagerarray1 = array(
                                            'code_passager' => $tampon1,
                                            'code_ticket' =>$this->_code_ticket_confirm_leg(2),
                                            'idcptuser' => $iduser,
                                            'id_client_pass' => $clhid,
                                            'code_pro' => $h_gdp,
                                            'departclient_idgare' => $this->input->post('transitedepargarecf2'),
                                            'statut_confirme' => 'confirm',
                                            'num_siege_categorie' => $this->input->post('passagersiegesitinescf'),
                                            'num_cat' => $this->input->post('catgorietransitcf'),
                                            'quart' => $this->input->post('quartconfirm'),
                                            'createpas_at' => now('UTC'),
                                            'datep_create' => mdate("%Y-%m-%d", now('UTC')),
                                        );
                                        $passrid2 = $this->m_passager->create($passagerarray1);

                                        
                                        $cp1 = $h_gdp;
                                        $d1 = $this->input->post('passagersiegesitinescf1');

                                        $results1 = $this->db->query("SELECT * FROM tampon_siege t WHERE t.codepro = '$cp1' AND t.numsieg = '$d1'")->row();
                                                
                                        $delarray1 = array(
                                            'codepro' => $h_gdp,
                                            'numsieg' => $this->input->post('passagersiegesitinescf1'),
                                        );
                                        
                                        $this->_tampon_siege_del_row($results1);

                                        $cdecf = strpos($this->input->post('heuredep'), '/');
                                        $lhrcf = substr($this->input->post('heuredep'), 0, $cdecf);
                                            
                                        $lhrcff = substr($this->input->post('heuredep'), $cdecf + 1, strlen($this->input->post('heuredep')));

                                        $cde = strpos($lhrcff, '/');
                                        $lhrcfr = substr($lhrcff, 0, $cde);

                                        $lhr = substr($lhrcff, $cde + 1, strlen($lhrcff));
                                        
                                        $dte = date('H:i', time('H:i')+3600);
                                        $result = $this->db->query("SELECT p.code_passager, p.code_ticket, p.code_pro, pr.code_progr, pr.id_heur, lh.heure_identif, h.heure, pr.date_progr FROM passager p
                                        JOIN programme pr ON p.code_pro = pr.code_progr
                                        JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                                        JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                                        JOIN heures h ON lh.heure_identif = h.id_heure
                                        WHERE h.heure <= '$dte' AND pr.date_progr = '$today' AND p.code_ticket = 'R'")->result();
                        
                                        foreach ($result as $rew) {
                                            $plarray = array(
                                                'num_siege_categorie' => NULL,
                                                'prixvente' => NULL,
                                                'num_cat' => NULL,
                                            );
                                            $this->m_passager->update($rew->code_passager, $rew->code_ticket, $plarray);
                                        }
                                        
                                        $cp = $this->input->post('progcodtranscf');
                                        $d = $this->input->post('depsiege');

                                        $results = $this->db->query("SELECT * FROM tampon_siege t WHERE t.codepro = '$cp' AND t.numsieg = '$d'")->row();
                                                
                                        $delarray = array(
                                            'codepro' => $this->input->post('progcodtranscf'),
                                            'numsieg' => $this->input->post('depsiege'),
                                        );
                                        
                                        $this->_tampon_siege_del_row($results);

                                        
                                        redirect('Historique_Passagers/editpdfepsontranscf/' . $this->session->company->ekey .'/'.$tppasconf.'/'.$tf. '/'. $lhr.'/'.$tampon1.'/'.$fnitra1.'/'.$gid.'/'.$iduser. '/'.$sgid);

                                }
                            }

                            else
                            {
                                redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
                            }
                        }

                        else
                        {
                            redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
                        }
                        
                    }
                
                    
                    //second transite

                    if($this->input->post('nombretransitecf') == 3)
                    {
                        if($this->input->post('transitedepargarecf1') != '' AND $this->input->post('passagersiegesitinescf') != '' AND $this->input->post('transitedepargarecf2') != '' AND $this->input->post('passagersiegesitinescf1') != ''
                        AND $this->input->post('transitedepargarecf3') != '' AND $this->input->post('depsiege') != '')
                        {

                            $siegeoccupercf = $this->db->query("SELECT * FROM passager ps WHERE ps.code_pro = '$dpclientcf' AND ps.num_siege_categorie = '$p_siegcf'")->row();

                            $siegeoccupercf2 = $this->db->query("SELECT * FROM passager ps WHERE ps.code_pro = '$dpclientcf2' AND ps.num_siege_categorie = '$p_siegcf1'")->row();

                            $siegeoccupercf3 = $this->db->query("SELECT * FROM passager ps WHERE ps.code_pro = '$dpclientcf3' AND ps.num_siege_categorie = '$p_siegcf2'")->row();
                            
                            if($siegeoccupercf == NULL AND $siegeoccupercf2 == NULL AND $siegeoccupercf3 == NULL) 
                            {
                                if($this->input->post('clientconfirme') != '' AND $rcl === $this->input->post('rcfclient') AND $rcp === $this->input->post('prcfclient') 
                                AND $rcn === $this->input->post('cnibcf') AND $tycl === $this->input->post('typeclient') AND $rcd === $this->input->post('cfdate_cnib') AND $rl === $this->input->post('lieucf'))
                                {
                                
                                
                                    $argv = array(
                                        'nom_client' => $this->input->post('rcfclient'),
                                        'type_client' => $this->input->post('typeclient'),
                                        'prenom_client' => $this->input->post('prcfclient'),
                                        'contact_client' => $this->input->post('rcfclient_contact'),
                                        'num_CNIB' => $this->input->post('cnibcf'),
                                        'date_delivre' => $this->input->post('cfdate_cnib'),
                                        'lieu_delivre' => $this->input->post('lieucf'),
                                        'comment_client' => $this->input->post('commentclient'),
                                        'datedoc' =>  mdate("%Y/%m/%d", now('UTC')),
                                    );
                                    $this->m_client->update($this->input->post('clientconfirme'), $argv);

                                    $arraycodetampotr = array(
                                        'codtampon' => $tampo,
                                    );
                                    $tampo = $this->m_tamponcodetr->create($arraycodetampotr);

                                    $arraycodetampon = array(
                                        'tamponcod' => $tppasconf,
                                        'tamponcodtr' => $tampo,
                                    );
                                    $tampon = $this->m_tamponcode->create($arraycodetampon);

                                    $passagerarray = array(
                                        'code_passager' => $tppasconf,
                                        'code_ticket' => $this->input->post('codeconfirm'),
                                        'idcptuser' => $iduser,
                                        'id_client_pass' => $this->input->post('clientconfirme'),
                                        'code_pro' => $this->input->post('progcodtranscf'),
                                        'departclient_idgare' => $this->input->post('transitedepargarecf1'),
                                        'statut_confirme' => 'confirm',
                                        'num_siege_categorie' => $this->input->post('depsiege'),
                                        'num_cat' => $this->input->post('catgorietranscf'),
                                        'quart' => $this->input->post('quartconfirmecf2'),
                                        'createpas_at' => now('UTC'),
                                        'datep_create' => mdate("%Y-%m-%d", now('UTC')),
                                    );
                                    $passrid = $this->m_passager->create($passagerarray);

                                    

                                    $reg1 = $this->input->post('gidtransitecf');
                                    $cd1 = $this->input->post('compgcf1');

                                    $passecompter1 = $this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE p.datep_create = '$today' AND p.idcptuser = '$iduser' AND p.code_ticket != 'R'")->row();

                                    $passecompt1 = $this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE p.datep_create = '$today'")->row();
                                        
                                    
                                    $codp1 = mdate("%d%m%y", now('UTC')).$reg.($passecompter1->id + 1).$usen.$iduser;

                                    
                                    $tampon1 = mdate("%y%m%d", now('UTC')).($passecompter1->id + 1).$reg.$usen.$iduser;

                                    $h_posd = strpos($this->input->post('heuredeptitinecf'), '/');
                                
                                    $h_gdp = substr($this->input->post('heuredeptitinecf'), 0, $h_posd);
                                    
                                    $h_direction = substr($this->input->post('heuredeptitinecf'), $h_posd + 1, strlen($this->input->post('heuredeptitinecf')));
                                    
                                    $hr_posd = strpos($h_direction, '/');
                                            
                                    $post_trans = substr($h_direction, 0, $hr_posd);
                                    $itinetras = substr($h_direction, $hr_posd + 1, strlen($h_direction));
                                                
                                    $dbitra = strpos($itinetras, '/');
                                                
                                    $fnitra = substr($itinetras, 0, $dbitra);
                                    
                                    $lhertra = substr($itinetras, $dbitra + 1, strlen($itinetras));
                                                
                                    $dbitra1 = strpos($lhertra, '/');
                                                
                                    $fnitra1 = substr($lhertra, 0, $dbitra1);
                                                
                                    $lhertra1 = substr($lhertra, $dbitra1 + 1, strlen($lhertra));

                                    $arraycodetampon1 = array(
                                        'tamponcod' => $tampon1,
                                        'tamponcodtr' => $tampo,
                                    );
                                    
                                    $tampon1 = $this->m_tamponcode->create($arraycodetampon1);

                                    $passagerarray1 = array(
                                        'code_passager' => $tampon1,
                                        'code_ticket' =>$this->_code_ticket_confirm_leg(2),
                                        'idcptuser' => $iduser,
                                        'id_client_pass' => $this->input->post('clientconfirme'),
                                        'code_pro' => $h_gdp,
                                        'departclient_idgare' => $this->input->post('transitedepargarecf2'),
                                        'statut_confirme' => 'confirm',
                                        'num_siege_categorie' => $this->input->post('passagersiegesitinescf'),
                                        'num_cat' => $this->input->post('catgorietransitcf'),
                                        'quart' => $this->input->post('quartconfirmecf1'),
                                        'createpas_at' => now('UTC'),
                                        'datep_create' => mdate("%Y-%m-%d", now('UTC')),
                                    );
                                    $passrid2 = $this->m_passager->create($passagerarray1);

                                                
                                    $cp1 = $h_gdp;
                                                
                                    $d1 = $this->input->post('passagersiegesitinescf');

                                    $results1 = $this->db->query("SELECT * FROM tampon_siege t WHERE t.codepro = '$cp1' AND t.numsieg = '$d1'")->row();
                                                        
                                    $delarray1 = array(
                                        'codepro' => $h_gdp,
                                        'numsieg' => $this->input->post('passagersiegesitinescf'),
                                    );
                                                
                                    $this->_tampon_siege_del_row($results);
                                        
                                    
                                    $reg2 = $this->input->post('gidtransitecf1');
                                            
                                    $cd2 = $this->input->post('compgcf2');

                                    $passecompter2 = $this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE p.datep_create = '$today' AND p.idcptuser = '$iduser' AND p.code_ticket != 'R'")->row();
                                    
                                    $passecompt2 = $this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE p.datep_create = '$today'")->row();

                                        $tampon2 = mdate("%y%m%d", now('UTC')).($passecompter2->id + 1).$reg.$usen.$iduser;

                                        $h_posd1 = strpos($this->input->post('idcheminheurecf'), '/');
                                
                                        $h_gdp1 = substr($this->input->post('idcheminheurecf'), 0, $h_posd1);
                                            
                                        $h_direction1 = substr($this->input->post('idcheminheurecf'), $h_posd1 + 1, strlen($this->input->post('idcheminheurecf')));
                                        
                                        $hr_posd1 = strpos($h_direction1, '/');
                                        
                                        $post_trans1 = substr($h_direction1, 0, $hr_posd1);
                                                
                                        $itinetras1 = substr($h_direction1, $hr_posd1 + 1, strlen($h_direction1));
                                        
                                        $dbitra1 = strpos($itinetras1, '/');
                                        
                                        $fnitran1 = substr($itinetras1, 0, $dbitra1);
                                                
                                        $lhertra1 = substr($itinetras1, $dbitra1 + 1, strlen($itinetras1));
                                                
                                        $dbitra2 = strpos($lhertra1, '/');
                                        
                                        $fnitra2 = substr($lhertra1, 0, $dbitra2);
                                        
                                        $lhertra2 = substr($lhertra1, $dbitra2 + 1, strlen($lhertra1));

                                        $arraycodetampon2 = array(
                                            'tamponcod' => $tampon2,
                                            'tamponcodtr' => $tampo,
                                        );
                                        $tampon2 = $this->m_tamponcode->create($arraycodetampon2);

                                        $passagerarray2 = array(
                                            'code_passager' => $tampon2,
                                            'code_ticket' => $this->_code_ticket_confirm_leg(3),
                                            'idcptuser' => $iduser,
                                            'id_client_pass' => $this->input->post('clientconfirme'),
                                            'code_pro' => $h_gdp1,
                                            'departclient_idgare' => $this->input->post('transitedepargarecf3'),
                                            'num_siege_categorie' => $this->input->post('passagersiegesitinescf1'),
                                            'num_cat' => $this->input->post('catgorietransitcf1'),
                                            'quart' => $this->input->post('quartconfirm'),
                                            'createpas_at' => now('UTC'),
                                            'datep_create' => mdate("%Y-%m-%d", now('UTC')),
                                        );
                                        $this->m_passager->create($passagerarray2);

                                        
                                        $cp2 = $h_gdp1;
                                    $d2 = $this->input->post('passagersiegesitinescf1');

                                    $results2 = $this->db->query("SELECT * FROM tampon_siege t WHERE t.codepro = '$cp2' AND t.numsieg = '$d2'")->row();
                                            
                                    $delarray2 = array(
                                        'codepro' => $h_gdp1,
                                        'numsieg' => $this->input->post('passagersiegesitinescf1'),
                                    );
                                    
                                    $this->_tampon_siege_del_row($results2);

                            
                                    $cdecf = strpos($this->input->post('heuredep'), '/');
                                    $lhrcf = substr($this->input->post('heuredep'), 0, $cdecf);
                                        
                                    $lhrcff = substr($this->input->post('heuredep'), $cdecf + 1, strlen($this->input->post('heuredep')));

                                    $cde = strpos($lhrcff, '/');

                                    $lhrcfr = substr($lhrcff, 0, $cde);

                                    $lhr = substr($lhrcff, $cde + 1, strlen($lhrcff));
                                    
                                    $dte = date('H:i', time('H:i')+3600);
                                    $result = $this->db->query("SELECT p.code_passager, p.code_ticket, p.code_pro, pr.code_progr, pr.id_heur, lh.heure_identif, h.heure, pr.date_progr FROM passager p
                                    JOIN programme pr ON p.code_pro = pr.code_progr
                                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                                    JOIN heures h ON lh.heure_identif = h.id_heure
                                    WHERE h.heure <= '$dte' AND pr.date_progr = '$today' AND p.code_ticket = 'R'")->result();
                    
                                    foreach ($result as $rew) {
                                        $plarray = array(
                                            'num_siege_categorie' => NULL,
                                            'prixvente' => NULL,
                                            'num_cat' => NULL,
                                        );
                                        $this->m_passager->update($rew->code_passager, $rew->code_ticket, $plarray);
                                        
                                    }
                                    
                                    $cp = $this->input->post('progcodtranscf');
                                    $d = $this->input->post('depsiege');

                                    $results = $this->db->query("SELECT * FROM tampon_siege t WHERE t.codepro = '$cp' AND t.numsieg = '$d'")->row();
                                            
                                    $delarray = array(
                                        'codepro' => $this->input->post('progcodtranscf'),
                                        'numsieg' => $this->input->post('depsiege'),
                                    );
                                    
                                    $this->_tampon_siege_del_row($results);
                                    
                                    redirect('Historique_Passagers/editpdfepsontranscf2/' . $this->session->company->ekey .'/'.$tppasconf.'/'.$tf. '/'. $lhr.'/'.$tampon1.'/'.$fnitra1.'/'.$tampon2.'/'.$fnitra2.'/'.$gid.'/'.$iduser. '/'.$sgid);
                                }
                                else
                                {
                                
                                
                                    $argv = array(
                                        'nom_client' => $this->input->post('rcfclient'),
                                        'type_client' => $this->input->post('typeclient'),
                                        'prenom_client' => $this->input->post('prcfclient'),
                                        'contact_client' => $this->input->post('rcfclient_contact'),
                                        'num_CNIB' => $this->input->post('cnibcf'),
                                        'date_delivre' => $this->input->post('cfdate_cnib'),
                                        'lieu_delivre' => $this->input->post('lieucf'),
                                        'comment_client' => $this->input->post('commentclient'),
                                        'datedoc' =>  mdate("%Y/%m/%d", now('UTC')),
                                    );

                                    $clhid = $this->m_client->create($argv);

                                    $arraycodetampotr = array(
                                        'codtampon' => $tampo,
                                    );
                                    $tampo = $this->m_tamponcodetr->create($arraycodetampotr);

                                    $arraycodetampon = array(
                                        'tamponcod' => $tppasconf,
                                        'tamponcodtr' => $tampo,
                                    );
                                    $tampon = $this->m_tamponcode->create($arraycodetampon);

                                    $passagerarray = array(
                                        'code_passager' => $tppasconf,
                                        'code_ticket' => $this->input->post('codeconfirm'),
                                        'idcptuser' => $iduser,
                                        'id_client_pass' => $clhid,
                                        'code_pro' => $this->input->post('progcodtranscf'),
                                        'departclient_idgare' => $this->input->post('transitedepargarecf1'),
                                        'statut_confirme' => 'confirm',
                                        'num_siege_categorie' => $this->input->post('depsiege'),
                                        'num_cat' => $this->input->post('catgorietranscf'),
                                        'quart' => $this->input->post('quartconfirmecf2'),
                                        'createpas_at' => now('UTC'),
                                        'datep_create' => mdate("%Y-%m-%d", now('UTC')),
                                    );
                                    $passrid = $this->m_passager->create($passagerarray);

                                    

                                    $reg1 = $this->input->post('gidtransitecf');
                                    $cd1 = $this->input->post('compgcf1');

                                    $passecompter1 = $this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE p.datep_create = '$today' AND p.idcptuser = '$iduser' AND p.code_ticket != 'R'")->row();

                                    $passecompt1 = $this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE p.datep_create = '$today'")->row();
                                        
                                    
                                    $codp1 = mdate("%d%m%y", now('UTC')).$reg.($passecompter1->id + 1).$usen.$iduser;

                                    
                                    $tampon1 = mdate("%y%m%d", now('UTC')).($passecompter1->id + 1).$reg.$usen.$iduser;

                                    $h_posd = strpos($this->input->post('heuredeptitinecf'), '/');
                                
                                    $h_gdp = substr($this->input->post('heuredeptitinecf'), 0, $h_posd);
                                    
                                    $h_direction = substr($this->input->post('heuredeptitinecf'), $h_posd + 1, strlen($this->input->post('heuredeptitinecf')));
                                    
                                    $hr_posd = strpos($h_direction, '/');
                                            
                                    $post_trans = substr($h_direction, 0, $hr_posd);
                                    $itinetras = substr($h_direction, $hr_posd + 1, strlen($h_direction));
                                                
                                    $dbitra = strpos($itinetras, '/');
                                                
                                    $fnitra = substr($itinetras, 0, $dbitra);
                                    
                                    $lhertra = substr($itinetras, $dbitra + 1, strlen($itinetras));
                                                
                                    $dbitra1 = strpos($lhertra, '/');
                                                
                                    $fnitra1 = substr($lhertra, 0, $dbitra1);
                                                
                                    $lhertra1 = substr($lhertra, $dbitra1 + 1, strlen($lhertra));

                                    $arraycodetampon1 = array(
                                        'tamponcod' => $tampon1,
                                        'tamponcodtr' => $tampo,
                                    );
                                    
                                    $tampon1 = $this->m_tamponcode->create($arraycodetampon1);

                                    $passagerarray1 = array(
                                        'code_passager' => $tampon1,
                                        'code_ticket' =>$this->_code_ticket_confirm_leg(2),
                                        'idcptuser' => $iduser,
                                        'id_client_pass' => $clhid,
                                        'code_pro' => $h_gdp,
                                        'departclient_idgare' => $this->input->post('transitedepargarecf2'),
                                        'statut_confirme' => 'confirm',
                                        'num_siege_categorie' => $this->input->post('passagersiegesitinescf'),
                                        'num_cat' => $this->input->post('catgorietransitcf'),
                                        'quart' => $this->input->post('quartconfirmecf1'),
                                        'createpas_at' => now('UTC'),
                                        'datep_create' => mdate("%Y-%m-%d", now('UTC')),
                                    );
                                    $passrid2 = $this->m_passager->create($passagerarray1);

                                                
                                    $cp1 = $h_gdp;
                                                
                                    $d1 = $this->input->post('passagersiegesitinescf');

                                    $results1 = $this->db->query("SELECT * FROM tampon_siege t WHERE t.codepro = '$cp1' AND t.numsieg = '$d1'")->row();
                                                        
                                    $delarray1 = array(
                                        'codepro' => $h_gdp,
                                        'numsieg' => $this->input->post('passagersiegesitinescf'),
                                    );
                                                
                                    $this->_tampon_siege_del_row($results);
                                        
                                    
                                    $reg2 = $this->input->post('gidtransitecf1');
                                            
                                    $cd2 = $this->input->post('compgcf2');

                                    $passecompter2 = $this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE p.datep_create = '$today' AND p.idcptuser = '$iduser' AND p.code_ticket != 'R'")->row();
                                    
                                    $passecompt2 = $this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE p.datep_create = '$today'")->row();

                                    $tampon2 = mdate("%y%m%d", now('UTC')).($passecompter2->id + 1).$reg.$usen.$iduser;

                                    $h_posd1 = strpos($this->input->post('idcheminheurecf'), '/');
                            
                                    $h_gdp1 = substr($this->input->post('idcheminheurecf'), 0, $h_posd1);
                                        
                                    $h_direction1 = substr($this->input->post('idcheminheurecf'), $h_posd1 + 1, strlen($this->input->post('idcheminheurecf')));
                                    
                                    $hr_posd1 = strpos($h_direction1, '/');
                                    
                                    $post_trans1 = substr($h_direction1, 0, $hr_posd1);
                                            
                                    $itinetras1 = substr($h_direction1, $hr_posd1 + 1, strlen($h_direction1));
                                    
                                    $dbitra1 = strpos($itinetras1, '/');
                                    
                                    $fnitran1 = substr($itinetras1, 0, $dbitra1);
                                            
                                    $lhertra1 = substr($itinetras1, $dbitra1 + 1, strlen($itinetras1));
                                            
                                    $dbitra2 = strpos($lhertra1, '/');
                                    
                                    $fnitra2 = substr($lhertra1, 0, $dbitra2);
                                    
                                    $lhertra2 = substr($lhertra1, $dbitra2 + 1, strlen($lhertra1));

                                    $arraycodetampon2 = array(
                                        'tamponcod' => $tampon2,
                                        'tamponcodtr' => $tampo,
                                    );
                                    $tampon2 = $this->m_tamponcode->create($arraycodetampon2);

                                    $passagerarray2 = array(
                                        'code_passager' => $tampon2,
                                        'code_ticket' => $this->_code_ticket_confirm_leg(3),
                                        'idcptuser' => $iduser,
                                        'id_client_pass' => $clhid,
                                        'code_pro' => $h_gdp1,
                                        'departclient_idgare' => $this->input->post('transitedepargarecf3'),
                                        'num_siege_categorie' => $this->input->post('passagersiegesitinescf1'),
                                        'num_cat' => $this->input->post('catgorietransitcf1'),
                                        'quart' => $this->input->post('quartconfirm'),
                                        'createpas_at' => now('UTC'),
                                        'datep_create' => mdate("%Y-%m-%d", now('UTC')),
                                    );
                                    $this->m_passager->create($passagerarray2);

                                    
                                    $cp2 = $h_gdp1;
                                    $d2 = $this->input->post('passagersiegesitinescf1');

                                    $results2 = $this->db->query("SELECT * FROM tampon_siege t WHERE t.codepro = '$cp2' AND t.numsieg = '$d2'")->row();
                                            
                                    $delarray2 = array(
                                        'codepro' => $h_gdp1,
                                        'numsieg' => $this->input->post('passagersiegesitinescf1'),
                                    );
                                    
                                    $this->_tampon_siege_del_row($results2);

                            
                                    $cdecf = strpos($this->input->post('heuredep'), '/');
                                    $lhrcf = substr($this->input->post('heuredep'), 0, $cdecf);
                                        
                                    $lhrcff = substr($this->input->post('heuredep'), $cdecf + 1, strlen($this->input->post('heuredep')));

                                    $cde = strpos($lhrcff, '/');
                                    $lhrcfr = substr($lhrcff, 0, $cde);

                                    $lhr = substr($lhrcff, $cde + 1, strlen($lhrcff));
                                    
                                    $dte = date('H:i', time('H:i')+3600);
                                    $result = $this->db->query("SELECT p.code_passager, p.code_ticket, p.code_pro, pr.code_progr, pr.id_heur, lh.heure_identif, h.heure, pr.date_progr FROM passager p
                                    JOIN programme pr ON p.code_pro = pr.code_progr
                                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                                    JOIN heures h ON lh.heure_identif = h.id_heure
                                    WHERE h.heure <= '$dte' AND pr.date_progr = '$today' AND p.code_ticket = 'R'")->result();
                    
                                    foreach ($result as $rew) {
                                        $plarray = array(
                                            'num_siege_categorie' => NULL,
                                            'prixvente' => NULL,
                                            'num_cat' => NULL,
                                        );
                                        $this->m_passager->update($rew->code_passager, $rew->code_ticket, $plarray);
                                        
                                    }
                                    
                                    $cp = $this->input->post('progcodtranscf');
                                    $d = $this->input->post('depsiege');

                                    $results = $this->db->query("SELECT * FROM tampon_siege t WHERE t.codepro = '$cp' AND t.numsieg = '$d'")->row();
                                            
                                    $delarray = array(
                                        'codepro' => $this->input->post('progcodtranscf'),
                                        'numsieg' => $this->input->post('depsiege'),
                                    );
                                    
                                    $this->_tampon_siege_del_row($results);
                                    
                                    redirect('Historique_Passagers/editpdfepsontranscf2/' . $this->session->company->ekey .'/'.$tppasconf.'/'.$tf. '/'. $lhr.'/'.$tampon1.'/'.$fnitra1.'/'.$tampon2.'/'.$fnitra2.'/'.$gid.'/'.$iduser. '/'.$sgid);

                                }
                                
                            }
                            else
                            {
                                redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
                            }
                        }
                        else
                        {
                            redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
                        }
                    }
                    
                    //troisieme transite

                    if($this->input->post('nombretransitecf') == 4)
                    {
                        if($this->input->post('transitedepargarecf1') != '' AND $this->input->post('passagersiegesitinescf') != '' AND $this->input->post('transitedepargarecf2') != '' AND $this->input->post('passagersiegesitinescf1') != '' 
                           AND $this->input->post('transitedepargarecf3') != '' AND $this->input->post('passagersiegesitinescf2') != '' AND $this->input->post('transitedepargarecf4') != '')
                        {
                                $siegeoccupercf = $this->db->query("SELECT * FROM passager ps WHERE ps.code_pro = '$dpclientcf' AND ps.num_siege_categorie = '$p_siegcf'")->row();

                                $siegeoccupercf2 = $this->db->query("SELECT * FROM passager ps WHERE ps.code_pro = '$dpclientcf2' AND ps.num_siege_categorie = '$p_siegcf1'")->row();

                                $siegeoccupercf3 = $this->db->query("SELECT * FROM passager ps WHERE ps.code_pro = '$dpclientcf3' AND ps.num_siege_categorie = '$p_siegcf2'")->row();

                                $siegeoccupercf4 = $this->db->query("SELECT * FROM passager ps WHERE ps.code_pro = '$dpclientcf4' AND ps.num_siege_categorie = '$p_siegcf3'")->row();
                            
                                if($siegeoccupercf == NULL AND $siegeoccupercf2 == NULL AND $siegeoccupercf3 == NULL AND $siegeoccupercf4 == NULL) 
                                {
                                    if($this->input->post('clientconfirme') != '' AND $rcl === $this->input->post('rcfclient') AND $rcp === $this->input->post('prcfclient') 
                                    AND $rcn === $this->input->post('cnibcf') AND $tycl === $this->input->post('typeclient') AND $rcd === $this->input->post('cfdate_cnib') AND $rl === $this->input->post('lieucf'))
                                    {
                                    
                                        $argv = array(
                                            'nom_client' => $this->input->post('rcfclient'),
                                            'type_client' => $this->input->post('typeclient'),
                                            'prenom_client' => $this->input->post('prcfclient'),
                                            'contact_client' => $this->input->post('rcfclient_contact'),
                                            'num_CNIB' => $this->input->post('cnibcf'),
                                            'date_delivre' => $this->input->post('cfdate_cnib'),
                                            'lieu_delivre' => $this->input->post('lieucf'),
                                            'comment_client' => $this->input->post('commentclient'),
                                            'datedoc' =>  mdate("%Y/%m/%d", now('UTC')),
                                        );
                                        $this->m_client->update($this->input->post('clientconfirme'), $argv);

                                        $arraycodetampotr = array(
                                            'codtampon' => $tampo,
                                        );
                                        $tampo = $this->m_tamponcodetr->create($arraycodetampotr);

                                        $arraycodetampon = array(
                                            'tamponcod' => $tppasconf,
                                            'tamponcodtr' => $tampo,
                                        );
                                        $tampon = $this->m_tamponcode->create($arraycodetampon);

                                        $passagerarray = array(
                                            'code_passager' => $tppasconf,
                                            'code_ticket' => $this->input->post('codeconfirm'),
                                            'idcptuser' => $iduser,
                                            'id_client_pass' => $this->input->post('clientconfirme'),
                                            'code_pro' => $this->input->post('progcodtranscf'),
                                            'departclient_idgare' => $this->input->post('transitedepargarecf1'),
                                            'statut_confirme' => 'catconfirm',
                                            'num_siege_categorie' => $this->input->post('depsiege'),
                                            'num_cat' => $this->input->post('catgorietranscf'),
                                            'quart' => $this->input->post('quartconfirmecf3'),
                                            'createpas_at' => now('UTC'),
                                            'datep_create' => mdate("%Y-%m-%d", now('UTC')),
                                        );
                                        $passrid = $this->m_passager->create($passagerarray);

                                        
                                        $reg1 = $this->input->post('gidtransitecf');
                                        $cd1 = $this->input->post('compgcf1');

                                        $passecompter1 = $this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE p.datep_create = '$today' AND p.idcptuser = '$iduser' AND p.code_ticket != 'R'")->row();
                                    
                                        $passecompt1 = $this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE p.datep_create = '$today'")->row();
                                    
                                        $tampon1 = mdate("%y%m%d", now('UTC')).($passecompter1->id + 1).$reg.$usen.$iduser;

                                        $h_posd = strpos($this->input->post('heuredeptitinecf'), '/');
                                        
                                        $h_gdp = substr($this->input->post('heuredeptitinecf'), 0, $h_posd);
                                        $h_direction = substr($this->input->post('heuredeptitinecf'), $h_posd + 1, strlen($this->input->post('heuredeptitinecf')));
                                        $hr_posd = strpos($h_direction, '/');
                                        
                                        $post_trans = substr($h_direction, 0, $hr_posd);
                                            
                                        $itinetras = substr($h_direction, $hr_posd + 1, strlen($h_direction));
                                                
                                        $dbitra = strpos($itinetras, '/');
                                                
                                        $fnitra = substr($itinetras, 0, $dbitra);
                                                
                                        $lhertra = substr($itinetras, $dbitra + 1, strlen($itinetras));
                                                
                                        $dbitra1 = strpos($lhertra, '/');
                                        
                                        $fnitra1 = substr($lhertra, 0, $dbitra1);
                                                
                                        $lhertra1 = substr($lhertra, $dbitra1 + 1, strlen($lhertra));

                                        $arraycodetampon1 =array(
                                            'tamponcod' => $tampon1,
                                            'tamponcodtr' => $tampo,
                                        );
                                        $tampon1 = $this->m_tamponcode->create($arraycodetampon1);

                                        $passagerarray1 = array(
                                            'code_passager' => $tampon1,
                                            'code_ticket' => $this->_code_ticket_confirm_leg(2),
                                            'idcptuser' => $iduser,
                                            'id_client_pass' => $this->input->post('clientconfirme'),
                                            'code_pro' => $h_gdp,
                                            'departclient_idgare' => $this->input->post('transitedepargarecf2'),
                                            'statut_confirme' => 'confirm',
                                            'num_siege_categorie' => $this->input->post('passagersiegesitinescf'),
                                            'num_cat' => $this->input->post('catgorietransitcf'),
                                            'quart' => $this->input->post('quartconfirmecf1'),
                                            'createpas_at' => now('UTC'),
                                            'datep_create' => mdate("%Y-%m-%d", now('UTC')),
                                        );
                                        $passrid2 = $this->m_passager->create($passagerarray1);

                                                        
                                        $cp1 = $h_gdp;
                                        
                                        $d1 = $this->input->post('passagersiegesitinescf');

                                        $results1 = $this->db->query("SELECT * FROM tampon_siege t WHERE t.codepro = '$cp1' AND t.numsieg = '$d1'")->row();
                                                            
                                        $delarray1 = array(
                                            'codepro' => $h_gdp,       
                                            'numsieg' => $this->input->post('passagersiegesitinescf'),
                                        );
                                                        
                                        $this->_tampon_siege_del_row($results1);

                                                        
                                        $reg2 = $this->input->post('gidtransitecf1');
                                        
                                        $cd2 = $this->input->post('compgcf2');

                                        $passecompter2 = $this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE p.datep_create = '$today' AND p.idcptuser = '$iduser' AND p.code_ticket != 'R'")->row();
                                                    
                                        $passecompt2 = $this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE p.datep_create = '$today'")->row();


                                        $tampon2 = mdate("%y%m%d", now('UTC')).($passecompter2->id + 1).$reg.$usen.$iduser;

                                            $h_posd1 = strpos($this->input->post('idcheminheurecf'), '/');
                                
                                            $h_gdp1 = substr($this->input->post('idcheminheurecf'), 0, $h_posd1);
                                            $h_direction1 = substr($this->input->post('idcheminheurecf'), $h_posd1 + 1, strlen($this->input->post('idcheminheurecf')));
                                            $hr_posd1 = strpos($h_direction1, '/');
                                            $post_trans1 = substr($h_direction1, 0, $hr_posd1);
                                            $itinetrass1 = substr($h_direction1, $hr_posd1 + 1, strlen($h_direction1));
                                            $dbitras1 = strpos($itinetrass1, '/');
                                            $fnitras1 = substr($itinetrass1, 0, $dbitras1);
                                            $lhertras1 = substr($itinetrass1, $dbitras1 + 1, strlen($itinetrass1));
                                            $dbitras2 = strpos($lhertras1, '/');
                                            $fnitras2 = substr($lhertras1, 0, $dbitras2);
                                            $lhertras2 = substr($lhertras1, $dbitras2 + 1, strlen($lhertras1));

                                            $arraycodetampon2 = array('tamponcod' => $tampon2,
                                                'tamponcodtr' => $tampo,
                                            );
                                            $tampon2 = $this->m_tamponcode->create($arraycodetampon2);

                                            $passagerarray2 = array(
                                                'code_passager' => $tampon2,
                                                'code_ticket' => $this->_code_ticket_confirm_leg(3),
                                                'idcptuser' => $iduser,
                                                'id_client_pass' => $this->input->post('clientconfirme'),
                                                'code_pro' => $h_gdp1,
                                                'departclient_idgare' => $this->input->post('transitedepargarecf3'),
                                                'statut_confirme' => 'confirm',
                                                'num_siege_categorie' => $this->input->post('passagersiegesitinescf1'),
                                                'num_cat' => $this->input->post('catgorietransitcf1'),
                                                'quart' => $this->input->post('quartconfirmecf2'),
                                                'createpas_at' => now('UTC'),
                                                'datep_create' => mdate("%Y-%m-%d", now('UTC')),
                                            );
                                                
                                            $this->m_passager->create($passagerarray2);

                                                
                                            $cp2 = $h_gdp1;
                                            $d2 = $this->input->post('passagersiegesitinescf1');

                                            $results2 = $this->db->query("SELECT * FROM tampon_siege t WHERE t.codepro = '$cp2' AND t.numsieg = '$d2'")->row();
                                                    
                                            $delarray2 = array(
                                                'codepro' => $h_gdp1,
                                                'numsieg' => $this->input->post('passagersiegesitinescf1'),
                                            );
                                                
                                            $this->_tampon_siege_del_row($results2);

                                            $reg3 = $this->input->post('gidtransitecf2');
                                            
                                            $cd3 = $this->input->post('compgcf3');
                                            
                                            $passecompter3 = $this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE p.datep_create = '$today' AND p.idcptuser = '$iduser' AND p.code_ticket != 'R'")->row();
                                                
                                            $passecompt3 = $this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE p.datep_create = '$today'")->row();

                                            
                                            
                                            $tampon3 = mdate("%y%m%d", now('UTC')).($passecompter3->id + 1).$reg.$usen.$iduser;

                                            $h_posd2 = strpos($this->input->post('idcheminheurecf1'), '/');
                                    
                                            $h_gdp2 = substr($this->input->post('idcheminheurecf1'), 0, $h_posd2);
                                            
                                            $h_direction2 = substr($this->input->post('idcheminheurecf1'), $h_posd1 + 1, strlen($this->input->post('idcheminheurecf1')));
                                            
                                            $hr_posd2 = strpos($h_direction2, '/');
                                                
                                            $post_trans2 = substr($h_direction2, 0, $hr_posd2);
                                                
                                            $itinetras2 = substr($h_direction2, $hr_posd2 + 1, strlen($h_direction2));
                                            
                                            $dbitra3 = strpos($itinetras2, '/');
                                                
                                            $fnitra3 = substr($itinetras2, 0, $dbitra3);
                                            
                                            $lhertra3 = substr($itinetras2, $dbitra3 + 1, strlen($itinetras2));
                                                
                                            $dbitra4 = strpos($lhertra3, '/');
                                             
                                             $fnitra4 = substr($lhertra3, 0, $dbitra4);
                                                
                                            $lhertra4 = substr($lhertra3, $dbitra4 + 1, strlen($lhertra3));
                                        
                                            $arraycodetampon3 = array(
                                                'tamponcod' => $tampon3,
                                                'tamponcodtr' => $tampo,
                                            );
                                            $tampon3 = $this->m_tamponcode->create($arraycodetampon3);

                                        $passagerarray3 = array(
                                            'code_passager' => $tampon3,
                                            'code_ticket' => $this->_code_ticket_confirm_leg(4),
                                            'idcptuser' => $iduser,
                                            'id_client_pass' => $this->input->post('clientconfirme'),
                                            'code_pro' => $h_gdp2,
                                            'departclient_idgare' => $this->input->post('transitedepargarecf4'),
                                            'statut_confirme' => 'confirm',
                                            'num_siege_categorie' => $this->input->post('passagersiegesitinescf2'),
                                            'num_cat' => $this->input->post('catgorietransitcf2'),
                                            'quart' => $this->input->post('quartconfirm'),
                                            'createpas_at' => now('UTC'),
                                            'datep_create' => mdate("%Y-%m-%d", now('UTC')),
                                            );
                                            
                                        $this->m_passager->create($passagerarray3);

                                            
                                        $cp3 = $h_gdp2;
                                            
                                        $d3 = $this->input->post('passagersiegesitinescf2');

                                        $results3 = $this->db->query("SELECT * FROM tampon_siege t WHERE t.codepro = '$cp3' AND t.numsieg = '$d3'")->row();
                                                
                                        $delarray3 = array(
                                            'codepro' => $h_gdp2,
                                            'numsieg' => $this->input->post('passagersiegesitinescf2'),
                                        );
                                        
                                        $this->_tampon_siege_del_row($results3);

                                        $cdecf = strpos($this->input->post('heuredep'), '/');
                                        $lhrcf = substr($this->input->post('heuredep'), 0, $cdecf);
                                            
                                        $lhrcff = substr($this->input->post('heuredep'), $cdecf + 1, strlen($this->input->post('heuredep')));

                                        $cde = strpos($lhrcff, '/');
                                        $lhrcfr = substr($lhrcff, 0, $cde);

                                        $lhr = substr($lhrcff, $cde + 1, strlen($lhrcff));
                                        
                                        $dte = date('H:i', time('H:i')+3600);
                                        $result = $this->db->query("SELECT p.code_passager, p.code_ticket, p.code_pro, pr.code_progr, pr.id_heur, lh.heure_identif, h.heure, pr.date_progr FROM passager p
                                        JOIN programme pr ON p.code_pro = pr.code_progr
                                        JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                                        JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                                        JOIN heures h ON lh.heure_identif=h.id_heure
                                        WHERE h.heure <= '$dte' AND pr.date_progr = '$today' AND p.code_ticket = 'R'")->result();
                        
                                        foreach ($result as $rew) {
                                            $plarray = array(
                                                'num_siege_categorie' => NULL,
                                                'prixvente' => NULL,
                                                'num_cat' => NULL,
                                            );
                                            $this->m_passager->update($rew->code_passager, $rew->code_ticket, $plarray); 
                                        }
                                        
                                        $cp = $this->input->post('progcodtranscf');
                                        $d = $this->input->post('depsiege');

                                        $results = $this->db->query("SELECT * FROM tampon_siege t WHERE t.codepro = '$cp' AND t.numsieg = '$d'")->row();
                                                
                                        $delarray = array(
                                            'codepro' => $this->input->post('progcodtranscf'),
                                            'numsieg' => $this->input->post('depsiege'),
                                        );
                                        
                                        $this->_tampon_siege_del_row($results);

                                       
                                        redirect('Historique_Passagers/editpdfepsontranscf3/' . $this->session->company->ekey .'/'.$tppasconf.'/'.$tf. '/'. $lhr.'/'.$tampon1.'/'.$fnitra1.'/'.$tampon2.'/'.$fnitras2.'/'.$tampon3.'/'.$fnitra4.'/'.$gid.'/'.$iduser. '/'.$sgid);

                                    }
                                    else
                                    {
                                    
                                    
                                        $argv = array(
                                            'nom_client' => $this->input->post('rcfclient'),
                                            'type_client' => $this->input->post('typeclient'),
                                            'prenom_client' => $this->input->post('prcfclient'),
                                            'contact_client' => $this->input->post('rcfclient_contact'),
                                            'num_CNIB' => $this->input->post('cnibcf'),
                                            'date_delivre' => $this->input->post('cfdate_cnib'),
                                            'lieu_delivre' => $this->input->post('lieucf'),
                                            'comment_client' => $this->input->post('commentclient'),
                                            'datedoc' =>  mdate("%Y/%m/%d", now('UTC')),
                                        );

                                        $clhid = $this->m_client->create($argv);
                                        $arraycodetampotr = array(
                                            'codtampon' => $tampo,
                                        );
                                        $tampo = $this->m_tamponcodetr->create($arraycodetampotr);

                                        $arraycodetampon = array(
                                            'tamponcod' => $tppasconf,
                                            'tamponcodtr' => $tampo,
                                        );
                                        $tampon = $this->m_tamponcode->create($arraycodetampon);

                                        $passagerarray = array(
                                        'code_passager' => $tppasconf,
                                        'code_ticket' => $this->input->post('codeconfirm'),
                                        'idcptuser' => $iduser,
                                        'id_client_pass' => $clhid,
                                        'code_pro' => $this->input->post('progcodtranscf'),
                                        'departclient_idgare' => $this->input->post('transitedepargarecf1'),
                                        'statut_confirme' => 'catconfirm',
                                        'num_siege_categorie' => $this->input->post('depsiege'),
                                        'num_cat' => $this->input->post('catgorietranscf'),
                                        'quart' => $this->input->post('quartconfirmecf3'),
                                        'createpas_at' => now('UTC'),
                                        'datep_create' => mdate("%Y-%m-%d", now('UTC')),
                                        );
                                        $passrid = $this->m_passager->create($passagerarray);

                                        
                                        $reg1 = $this->input->post('gidtransitecf');
                                        $cd1 = $this->input->post('compgcf1');

                                        $passecompter1 = $this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE p.datep_create = '$today' AND p.idcptuser = '$iduser' AND p.code_ticket != 'R'")->row();

                                        $passecompt1 = $this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE p.datep_create = '$today'")->row();
                                    
                                        $tampon1 = mdate("%y%m%d", now('UTC')).($passecompter1->id + 1).$reg.$usen.$iduser;

                                        $h_posd = strpos($this->input->post('heuredeptitinecf'), '/');
                                        
                                        $h_gdp = substr($this->input->post('heuredeptitinecf'), 0, $h_posd);
                                        $h_direction = substr($this->input->post('heuredeptitinecf'), $h_posd + 1, strlen($this->input->post('heuredeptitinecf')));
                                        $hr_posd = strpos($h_direction, '/');
                                        
                                        $post_trans = substr($h_direction, 0, $hr_posd);
                                            
                                        $itinetras = substr($h_direction, $hr_posd + 1, strlen($h_direction));
                                                
                                        $dbitra = strpos($itinetras, '/');
                                                
                                        $fnitra = substr($itinetras, 0, $dbitra);
                                                
                                        $lhertra = substr($itinetras, $dbitra + 1, strlen($itinetras));
                                                
                                        $dbitra1 = strpos($lhertra, '/');
                                        
                                        $fnitra1 = substr($lhertra, 0, $dbitra1);
                                                
                                        $lhertra1 = substr($lhertra, $dbitra1 + 1, strlen($lhertra));

                                        $arraycodetampon1 =array(
                                            'tamponcod' => $tampon1,
                                            'tamponcodtr' => $tampo,
                                        );
                                        $tampon1 = $this->m_tamponcode->create($arraycodetampon1);

                                        $passagerarray1 = array(
                                            'code_passager' => $tampon1,
                                            'code_ticket' => $this->_code_ticket_confirm_leg(2),
                                            'idcptuser' => $iduser,
                                            'id_client_pass' => $clhid,
                                            'code_pro' => $h_gdp,
                                            'departclient_idgare' => $this->input->post('transitedepargarecf2'),
                                            'statut_confirme' => 'confirm',
                                            'num_siege_categorie' => $this->input->post('passagersiegesitinescf'),
                                            'num_cat' => $this->input->post('catgorietransitcf'),
                                            'quart' => $this->input->post('quartconfirmecf1'),
                                            'createpas_at' => now('UTC'),
                                            'datep_create' => mdate("%Y-%m-%d", now('UTC')),
                                        );
                                        $passrid2 = $this->m_passager->create($passagerarray1);

                                                        
                                        $cp1 = $h_gdp;
                                        
                                        $d1 = $this->input->post('passagersiegesitinescf');

                                        $results1 = $this->db->query("SELECT * FROM tampon_siege t WHERE t.codepro = '$cp1' AND t.numsieg = '$d1'")->row();
                                                            
                                        $delarray1 = array(
                                            'codepro' => $h_gdp,       
                                            'numsieg' => $this->input->post('passagersiegesitinescf'),
                                        );
                                                        
                                        $this->_tampon_siege_del_row($results1);

                                                        
                                        $reg2 = $this->input->post('gidtransitecf1');
                                        
                                        $cd2 = $this->input->post('compgcf2');

                                        $passecompter2 = $this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE p.datep_create = '$today' AND p.idcptuser = '$iduser' AND p.code_ticket != 'R'")->row();
                                                    
                                        $passecompt2 = $this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE p.datep_create = '$today'")->row();


                                        $tampon2 = mdate("%y%m%d", now('UTC')).($passecompter2->id + 1).$reg.$usen.$iduser;

                                        $h_posd1 = strpos($this->input->post('idcheminheurecf'), '/');
                            
                                        $h_gdp1 = substr($this->input->post('idcheminheurecf'), 0, $h_posd1);
                                        $h_direction1 = substr($this->input->post('idcheminheurecf'), $h_posd1 + 1, strlen($this->input->post('idcheminheurecf')));
                                        $hr_posd1 = strpos($h_direction1, '/');
                                        $post_trans1 = substr($h_direction1, 0, $hr_posd1);
                                        $itinetrass1 = substr($h_direction1, $hr_posd1 + 1, strlen($h_direction1));
                                        $dbitras1 = strpos($itinetrass1, '/');
                                        $fnitras1 = substr($itinetrass1, 0, $dbitras1);
                                        $lhertras1 = substr($itinetrass1, $dbitras1 + 1, strlen($itinetrass1));
                                        $dbitras2 = strpos($lhertras1, '/');
                                        $fnitras2 = substr($lhertras1, 0, $dbitras2);
                                        $lhertras2 = substr($lhertras1, $dbitras2 + 1, strlen($lhertras1));

                                        $arraycodetampon2 = array('tamponcod' => $tampon2,
                                            'tamponcodtr' => $tampo,
                                        );
                                        $tampon2 = $this->m_tamponcode->create($arraycodetampon2);

                                        $passagerarray2 = array(
                                            'code_passager' => $tampon2,
                                            'code_ticket' => $this->_code_ticket_confirm_leg(3),
                                            'idcptuser' => $iduser,
                                            'id_client_pass' => $clhid,
                                            'code_pro' => $h_gdp1,
                                            'departclient_idgare' => $this->input->post('transitedepargarecf3'),
                                            'statut_confirme' => 'confirm',
                                            'num_siege_categorie' => $this->input->post('passagersiegesitinescf1'),
                                            'num_cat' => $this->input->post('catgorietransitcf1'),
                                            'quart' => $this->input->post('quartconfirmecf2'),
                                            'createpas_at' => now('UTC'),
                                            'datep_create' => mdate("%Y-%m-%d", now('UTC')),
                                        );
                                            
                                        $this->m_passager->create($passagerarray2);

                                                    
                                        $cp2 = $h_gdp1;
                                        $d2 = $this->input->post('passagersiegesitinescf1');

                                        $results2 = $this->db->query("SELECT * FROM tampon_siege t WHERE t.codepro = '$cp2' AND t.numsieg = '$d2'")->row();
                                                
                                        $delarray2 = array(
                                            'codepro' => $h_gdp1,
                                            'numsieg' => $this->input->post('passagersiegesitinescf1'),
                                        );
                                                
                                        $this->_tampon_siege_del_row($results2);

                                        $reg3 = $this->input->post('gidtransitecf2');
                                        
                                        $cd3 = $this->input->post('compgcf3');
                                        
                                        $passecompter3 = $this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE p.datep_create = '$today' AND p.idcptuser = '$iduser' AND p.code_ticket != 'R'")->row();
                                            
                                        $passecompt3 = $this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE p.datep_create = '$today'")->row();

                                        
                                        
                                        $tampon3 = mdate("%y%m%d", now('UTC')).($passecompter3->id + 1).$reg.$usen.$iduser;

                                        $h_posd2 = strpos($this->input->post('idcheminheurecf1'), '/');
                                
                                        $h_gdp2 = substr($this->input->post('idcheminheurecf1'), 0, $h_posd2);
                                        
                                        $h_direction2 = substr($this->input->post('idcheminheurecf1'), $h_posd1 + 1, strlen($this->input->post('idcheminheurecf1')));
                                        
                                        $hr_posd2 = strpos($h_direction2, '/');
                                            
                                        $post_trans2 = substr($h_direction2, 0, $hr_posd2);
                                            
                                        $itinetras2 = substr($h_direction2, $hr_posd2 + 1, strlen($h_direction2));
                                        
                                        $dbitra3 = strpos($itinetras2, '/');
                                            
                                        $fnitra3 = substr($itinetras2, 0, $dbitra3);
                                        
                                        $lhertra3 = substr($itinetras2, $dbitra3 + 1, strlen($itinetras2));
                                            
                                        $dbitra4 = strpos($lhertra3, '/');
                                         
                                         $fnitra4 = substr($lhertra3, 0, $dbitra4);
                                            
                                        $lhertra4 = substr($lhertra3, $dbitra4 + 1, strlen($lhertra3));
                                        
                                            $arraycodetampon3 = array(
                                                'tamponcod' => $tampon3,
                                                'tamponcodtr' => $tampo,
                                            );
                                            $tampon3 = $this->m_tamponcode->create($arraycodetampon3);

                                        $passagerarray3 = array(
                                            'code_passager' => $tampon3,
                                            'code_ticket' => $this->_code_ticket_confirm_leg(4),
                                            'idcptuser' => $iduser,
                                            'id_client_pass' => $clhid,
                                            'code_pro' => $h_gdp2,
                                            'departclient_idgare' => $this->input->post('transitedepargarecf4'),
                                            'statut_confirme' => 'confirm',
                                            'num_siege_categorie' => $this->input->post('passagersiegesitinescf2'),
                                            'num_cat' => $this->input->post('catgorietransitcf2'),
                                            'quart' => $this->input->post('quartconfirm'),
                                            'createpas_at' => now('UTC'),
                                            'datep_create' => mdate("%Y-%m-%d", now('UTC')),
                                            );
                                            
                                        $this->m_passager->create($passagerarray3);

                                            
                                        $cp3 = $h_gdp2;
                                            
                                        $d3 = $this->input->post('passagersiegesitinescf2');

                                        $results3 = $this->db->query("SELECT * FROM tampon_siege t WHERE t.codepro = '$cp3' AND t.numsieg = '$d3'")->row();
                                                
                                        $delarray3 = array(
                                            'codepro' => $h_gdp2,
                                            'numsieg' => $this->input->post('passagersiegesitinescf2'),
                                        );
                                        
                                        $this->_tampon_siege_del_row($results3);

                                        $cdecf = strpos($this->input->post('heuredep'), '/');
                                        $lhrcf = substr($this->input->post('heuredep'), 0, $cdecf);
                                            
                                        $lhrcff = substr($this->input->post('heuredep'), $cdecf + 1, strlen($this->input->post('heuredep')));

                                        $cde = strpos($lhrcff, '/');
                                        $lhrcfr = substr($lhrcff, 0, $cde);

                                        $lhr = substr($lhrcff, $cde + 1, strlen($lhrcff));
                                        
                                        $dte = date('H:i', time('H:i')+3600);
                                        $result = $this->db->query("SELECT p.code_passager, p.code_ticket, p.code_pro, pr.code_progr, pr.id_heur, lh.heure_identif, h.heure, pr.date_progr FROM passager p
                                        JOIN programme pr ON p.code_pro = pr.code_progr
                                        JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                                        JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                                        JOIN heures h ON lh.heure_identif=h.id_heure
                                        WHERE h.heure <= '$dte' AND pr.date_progr = '$today' AND p.code_ticket = 'R'")->result();
                        
                                        foreach ($result as $rew) {
                                            $plarray = array(
                                                'num_siege_categorie' => NULL,
                                                'prixvente' => NULL,
                                                'num_cat' => NULL,
                                            );
                                            $this->m_passager->update($rew->code_passager, $rew->code_ticket, $plarray); 
                                        }
                                        
                                        $cp = $this->input->post('progcodtranscf');
                                        $d = $this->input->post('depsiege');

                                        $results = $this->db->query("SELECT * FROM tampon_siege t WHERE t.codepro = '$cp' AND t.numsieg = '$d'")->row();
                                                
                                        $delarray = array(
                                            'codepro' => $this->input->post('progcodtranscf'),
                                            'numsieg' => $this->input->post('depsiege'),
                                        );
                                        
                                        $this->_tampon_siege_del_row($results);

                                       
                                        redirect('Historique_Passagers/editpdfepsontranscf3/' . $this->session->company->ekey .'/'.$tppasconf.'/'.$tf.'/'.$lhr.'/'.$tampon1.'/'.$fnitra1.'/'.$tampon2.'/'.$fnitras2.'/'.$tampon3.'/'.$fnitra4.'/'.$gid.'/'.$iduser. '/'.$sgid);
                                    }
                                    
                                }

                                else
                                {
                                    
                                  redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
                                }
                        }

                        else
                        {
                            
                          redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
                        }
                    }

                }
                else
                {
                    redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
                }
                
            }
        }
        

        public function mobile($ckey, $uid, $gd, $sg)
        {
            $this->company = $this->m_entreprises->get_key($ckey);

            
            $bus_stop = $this->m_sousgare->sget($this->company->ekey, $gd, $sg);
                    $this->property['bus_stop'] = $bus_stop;

                    $conex = $this->_roleattribut_guard_bind($uid, $this->company->ekey, $gd);
                $this->property['conex'] = $conex;

            
                
            if ($this->session->agent->userole === '1' OR $this->session->agent->userole === '2')
            {
        
                $this->property['garedeparts'] = $this->m_gare_depart->getbis($this->company->id_entreprise);
                $this->property['garearrivees'] = $this->m_gare_arrivee->get($this->company->id_entreprise, $gd);
                $this->property['garedepartcomp'] = $this->m_gare_depart->cmpget($this->company->id_entreprise, $gd);
                $this->property['gareactuelles'] = $this->m_gare_depart->getgidbis($this->company->id_entreprise, $gd);

                $this->property['lignesgare'] = $this->m_lignes->getlggare($this->company->id_entreprise, $gd);
                $this->property['lignes'] = $this->m_lignes->get($this->company->id_entreprise, $gd);
                    
                $this->property['typesclients'] = $this->m_type_client->get();
                    
                $this->property['pagetitle'] .= " VENTE TICKETS • <strong>{$this->company->nom_entreprise}•&nbsp;$bus_stop->garenom •&nbsp;$bus_stop->nomsousgare</strong> ";
            
                return $this->layout->view('_tickets/indexmobilad', $this->property);
            }
            else
            {
                $this->property['garedeparts'] = $this->m_sousgare->getes($this->company->ekey, $gd, $sg);
                $this->property['garearrivees'] = $this->m_gare_arrivee->get($this->company->id_entreprise, $gd);
                $this->property['garedepartcomp'] = $this->m_gare_depart->cmpget($this->company->id_entreprise, $gd);
                $this->property['gareactuelles'] = $this->m_gare_depart->getgidbis($this->company->id_entreprise, $gd);

                $this->property['lignesgare'] = $this->m_lignes->getlggare($this->company->id_entreprise, $gd);
                $this->property['lignes'] = $this->m_lignes->get($this->company->id_entreprise, $gd);
                    
                $this->property['typesclients'] = $this->m_type_client->get();
                    
                $this->property['pagetitle'] .= " VENTE TICKETS • <strong>{$this->company->nom_entreprise}•&nbsp;$bus_stop->garenom •&nbsp;$bus_stop->nomsousgare</strong> ";
            
                return $this->layout->view('_tickets/indexmobil', $this->property);
            }
                
        }

        public function mobilescal($ckey, $uid, $gd, $sg)
        {
            $this->company = $this->m_entreprises->get_key($ckey);

            $bus_stop = $this->m_sousgare->sget($this->company->ekey, $gd, $sg);
            $this->property['bus_stop'] = $bus_stop;

            $conex = $this->_roleattribut_guard_bind($uid, $this->company->ekey, $gd);
            $this->property['conex'] = $conex;

            if (!isset($this->m_itineraire_escale)) {
                $this->load->model('Itineraire_escale_model', 'm_itineraire_escale');
            }
            $code_gaexp = !empty($bus_stop->code_gaexp)
                ? $bus_stop->code_gaexp
                : (isset($bus_stop->gareprinceid) ? $bus_stop->gareprinceid : '');
            $this->property['escales_depart'] = $this->m_itineraire_escale->points_depart_vente(
                (int) $this->company->id_entreprise,
                $code_gaexp
            );
            $this->property['code_gaexp_vente'] = $code_gaexp;

            $this->property['pagetitle'] .= " VENTE ESCALE • <strong>{$this->company->nom_entreprise}•&nbsp;$bus_stop->garenom •&nbsp;$bus_stop->nomsousgare</strong> ";

            return $this->layout->view('_tickets/indexescal_libre', $this->property);
        }
        //bagages
        public function mobilebag($ckey, $uid, $gd, $sg)
        {
            $this->company = $this->m_entreprises->get_key($ckey);

            
            $bus_stop = $this->m_sousgare->sget($this->company->ekey, $gd, $sg);
                    $this->property['bus_stop'] = $bus_stop;

                    $conex = $this->_roleattribut_guard_bind($uid, $this->company->ekey, $gd);
                $this->property['conex'] = $conex;

           
                $this->property['lignesgare'] = $this->m_lignes->getlggare($this->company->id_entreprise, $gd);
                $this->property['lignes'] = $this->m_lignes->get($this->company->id_entreprise, $gd);
                 
                $this->property['pagetitle'] .= " ENREGISTREMENT FACTURATION BAGAGES AVEC TICKET • <strong>{$this->company->nom_entreprise}•&nbsp;$bus_stop->garenom •&nbsp;$bus_stop->nomsousgare</strong> ";
            
                return $this->layout->view('_tickets/bagmobil', $this->property);
                            
        }

        public function autrebagage($ckey, $uid, $gd, $sg)
        {
            $this->company = $this->m_entreprises->get_key($ckey);

            
            $bus_stop = $this->m_sousgare->sget($this->company->ekey, $gd, $sg);
                    $this->property['bus_stop'] = $bus_stop;

                    $conex = $this->_roleattribut_guard_bind($uid, $this->company->ekey, $gd);
                $this->property['conex'] = $conex;

                $this->property['typesclients'] = $this->m_type_client->get();
                $this->property['lignesgare'] = $this->m_lignes->getlggare($this->company->id_entreprise, $gd);

                $this->property['garedeparts'] = $this->m_sousgare->getes($this->company->ekey, $gd, $sg);

                $this->property['lignes'] = $this->m_lignes->get($this->company->id_entreprise, $gd);
                 
                $this->property['pagetitle'] .= " ENREGISTREMENT AUTRE BAGAGES AVEC TICKET • <strong>{$this->company->nom_entreprise}•&nbsp;$bus_stop->garenom •&nbsp;$bus_stop->nomsousgare</strong> ";
            
                return $this->layout->view('_tickets/aubagmob', $this->property);
                            
        }
        public function mobilebagsuivi($ckey, $uid, $gd, $sg)
        {
            $this->company = $this->m_entreprises->get_key($ckey);

            
            $bus_stop = $this->m_sousgare->sget($this->company->ekey, $gd, $sg);
                    $this->property['bus_stop'] = $bus_stop;

                    $conex = $this->_roleattribut_guard_bind($uid, $this->company->ekey, $gd);
                $this->property['conex'] = $conex;

            $this->property['garedeparts'] = $this->m_sousgare->getes($this->company->ekey, $gd, $sg);

                $this->property['lignesgare'] = $this->m_lignes->getlggare($this->company->id_entreprise, $gd);
                $this->property['lignes'] = $this->m_lignes->get($this->company->id_entreprise, $gd);
                 
                $this->property['pagetitle'] .= " ENREGISTREMENT FACTURATION BAGAGES ENVOI• <strong>{$this->company->nom_entreprise}•&nbsp;$bus_stop->garenom •&nbsp;$bus_stop->nomsousgare</strong> ";
            
                return $this->layout->view('_tickets/bagsuivimobil', $this->property);
                            
        }

        /// enregistrement bagage non facturer
        public function bagnonfactmobil($ckey, $uid, $gd, $sg)
        {
            $this->company = $this->m_entreprises->get_key($ckey);

            
            $bus_stop = $this->m_sousgare->sget($this->company->ekey, $gd, $sg);
                    $this->property['bus_stop'] = $bus_stop;

                    $conex = $this->_roleattribut_guard_bind($uid, $this->company->ekey, $gd);
                $this->property['conex'] = $conex;

           
                $this->property['lignesgare'] = $this->m_lignes->getlggare($this->company->id_entreprise, $gd);
                $this->property['lignes'] = $this->m_lignes->get($this->company->id_entreprise, $gd);
                 
                $this->property['pagetitle'] .= " ENREGISTREMENT BAGAGES AVEC TICKET NON FACTURABLE • <strong>{$this->company->nom_entreprise}•&nbsp;$bus_stop->garenom •&nbsp;$bus_stop->nomsousgare</strong> ";
            
            return $this->layout->view('_tickets/bagnonfact', $this->property);
                            
        }

        public function voirbag($ckey, $uid, $gd, $sg)
        {
            $this->company = $this->m_entreprises->get_key($ckey);

            
            $bus_stop = $this->m_sousgare->sget($this->company->ekey, $gd, $sg);
                    $this->property['bus_stop'] = $bus_stop;

                    $conex = $this->_roleattribut_guard_bind($uid, $this->company->ekey, $gd);
                $this->property['conex'] = $conex;

                if ($this->session->agent->userole === '1' OR $this->session->agent->userole === '2'){

                    $this->property['bagages'] = $this->m_bagage->sget($this->company->ekey, $gd);
                    $this->property['garedepartcomp'] = $this->m_gare_depart->cmpgetad($this->company->id_entreprise);
                }
                else
                {
                     $this->property['bagages'] = $this->m_bagage->sgetuc($this->company->ekey, $gd, $uid);
                     $this->property['garedepartcomp'] = $this->m_gare_depart->cmpget($this->company->id_entreprise, $gd);
                }
                
                $this->property['pagetitle'] .= "FACTURATION BAGAGES AVEC TICKET • <strong>{$this->company->nom_entreprise}•&nbsp;$bus_stop->garenom •&nbsp;$bus_stop->nomsousgare</strong>";
            
                return $this->layout->view('_tickets/indexbag', $this->property);
                            
        }
        public function voirbagaggetri($ckey, $uid, $gd, $sg)
        {
            $this->company = $this->m_entreprises->get_key($ckey);

            
            $bus_stop = $this->m_sousgare->sget($this->company->ekey, $gd, $sg);
                    $this->property['bus_stop'] = $bus_stop;

                    $conex = $this->_roleattribut_guard_bind($uid, $this->company->ekey, $gd);
                $this->property['conex'] = $conex;

                   $ga = $this->input->post('departgarbg');
                   $d1 = $this->input->post('datedebutbg');

                   $d2 = $this->input->post('datefinbg');

                if ($this->session->agent->userole === '1' OR $this->session->agent->userole === '2'){

                    $this->property['bagages'] = $this->m_bagage->stget($this->company->ekey, $ga, $d1, $d2);
                }
                else
                {
                    $this->property['bagages'] = $this->m_bagage->stgetuc($this->company->ekey, $ga, $d1, $d2, $uid);
                }
                
                $this->property['pagetitle'] .= "TRI BAGAGES FACTURER BAGAGES • <strong>{$this->company->nom_entreprise}•&nbsp;$bus_stop->garenom •&nbsp;$bus_stop->nomsousgare</strong>";
                $this->property['tri_bagage'] = array('ga' => $ga, 'd1' => $d1, 'd2' => $d2);

                return $this->layout->view('_tickets/tribagage', $this->property);
        }

        protected function _retour_liste_bagage_facture($ckey, $uid, $gd, $sg)
        {
            $origine = $this->input->post('origine') ? $this->input->post('origine') : $this->input->get('origine');
            $ga = $this->input->post('departgarbg') ? $this->input->post('departgarbg') : $this->input->get('ga');
            $d1 = $this->input->post('datedebutbg') ? $this->input->post('datedebutbg') : $this->input->get('d1');
            $d2 = $this->input->post('datefinbg') ? $this->input->post('datefinbg') : $this->input->get('d2');
            if ($origine === 'tri' && $ga && $d1 && $d2) {
                $_POST['departgarbg'] = $ga;
                $_POST['datedebutbg'] = $d1;
                $_POST['datefinbg'] = $d2;
                return $this->voirbagaggetri($ckey, $uid, $gd, $sg);
            }
            redirect('confirmation/voirbagage/' . $this->session->company->ekey . '/' . $uid . '/' . $gd . '/' . $sg);
        }
        public function voirbagg($ckey, $uid, $gd, $sg)
        {
            $this->company = $this->m_entreprises->get_key($ckey);

            
            $bus_stop = $this->m_sousgare->sget($this->company->ekey, $gd, $sg);
                    $this->property['bus_stop'] = $bus_stop;

                    $conex = $this->_roleattribut_guard_bind($uid, $this->company->ekey, $gd);
                $this->property['conex'] = $conex;

                   $c = $this->input->post('cdtick');
                   $anco = $this->input->post('anencour');

                   $co = $c.$anco;
                   
                    //$this->property['bagages'] = $this->m_bagage->getuco($this->company->ekey, $gd, $co);
                    $this->bagages = $this->m_bagage->sgetuco($this->company->ekey, $gd, $co);
                 $this->property['itembgs'] = $this->bagages;
                
                $this->property['pagetitle'] .= "FACTURATION BAGAGES AVEC TICKET • <strong>{$this->company->nom_entreprise}•&nbsp;$bus_stop->garenom •&nbsp;$bus_stop->nomsousgare</strong>";
            
                return $this->layout->view('_tickets/bagsave', $this->property);
            //redirect('Historique_Passagers/bagsave/'.$this->session->company->ekey.'/'.$idbag.'/'.$gd.'/'.$uid.'/'.$sg);
                            
        }

        public function bagagescal($ckey, $uid, $gd, $sg)
        {
                $this->company = $this->m_entreprises->get_key($ckey);

                $bus_stop = $this->m_sousgare->sget($this->company->ekey, $gd, $sg);
                $this->property['bus_stop'] = $bus_stop;

                $conex = $this->_roleattribut_guard_bind($uid, $this->company->ekey, $gd);
                $this->property['conex'] = $conex;

                $this->property['garedeparts'] = $this->m_sousgare->getes($this->company->ekey, $gd, $sg);
                $this->property['garearrivees'] = $this->m_gare_arrivee->get($this->company->id_entreprise, $gd);
                $this->property['garedepartcomp'] = $this->m_gare_depart->cmpget($this->company->id_entreprise, $gd);
                $this->property['gareactuelles'] = $this->m_gare_depart->getgidbis($this->company->id_entreprise, $gd);

                $this->property['lignesgare'] = $this->m_lignes->getlggare($this->company->id_entreprise, $gd);
                $this->property['lignes'] = $this->m_lignes->get($this->company->id_entreprise, $gd);
                    
                $this->property['typesclients'] = $this->m_type_client->get();
                $this->_role17_apply_escale_ops($uid, $gd);
                    
                $this->property['pagetitle'] .= " FACTURATION BAGAGES ESCAL • <strong>{$this->company->nom_entreprise}•&nbsp;$bus_stop->garenom •&nbsp;$bus_stop->nomsousgare</strong> ";
            
                return $this->layout->view('_tickets/bagescal', $this->property);
               
        }

        public function bagageescale($ckey, $uid, $gd, $sg)
        {
                $this->company = $this->m_entreprises->get_key($ckey);

                $bus_stop = $this->m_sousgare->sget($this->company->ekey, $gd, $sg);
                $this->property['bus_stop'] = $bus_stop;

                $conex = $this->_conex_escale_ops_bind($uid, $this->company->ekey, $gd);
                $this->property['conex'] = $conex;

                $this->property['cptbages'] = $this->m_bagageesc->compteur($this->company->ekey, $uid, $gd);
                $this->property['cptbagescd'] = $this->m_bagageesc->compteurcd($this->company->ekey, $uid, $gd);

                if (function_exists('role17_is_agent') && role17_is_agent()) {
                    $this->property['garedeparts'] = array();
                    $this->property['garearrivees'] = array();
                    $this->property['garedepartcomp'] = array();
                    $this->property['gareactuelles'] = array();
                    $this->property['lignesgare'] = array();
                    $this->property['lignes'] = array();
                    $this->property['typesclients'] = array();
                    $this->property['layout_minimal'] = TRUE;
                } else {
                    $this->property['garedeparts'] = $this->m_sousgare->getes($this->company->ekey, $gd, $sg);
                    $this->property['garearrivees'] = $this->m_gare_arrivee->get($this->company->id_entreprise, $gd);
                    $this->property['garedepartcomp'] = $this->m_gare_depart->cmpget($this->company->id_entreprise, $gd);
                    $this->property['gareactuelles'] = $this->m_gare_depart->getgidbis($this->company->id_entreprise, $gd);
                    $this->property['lignesgare'] = $this->m_lignes->getlggare($this->company->id_entreprise, $gd);
                    $this->property['lignes'] = $this->m_lignes->get($this->company->id_entreprise, $gd);
                    $this->property['typesclients'] = $this->m_type_client->get();
                }
                $this->_role17_apply_escale_ops($uid, $gd);
                    
                $this->property['pagetitle'] .= " ACCUEIL BAGAGES ESCAL • <strong>{$this->company->nom_entreprise}•&nbsp;$bus_stop->garenom •&nbsp;$bus_stop->nomsousgare</strong> ";
            
                return $this->layout->view('_tickets/accbagescal', $this->property);
               
        }

        public function voirbagesc($ckey, $uid, $gd, $sg)
        {
            $this->company = $this->m_entreprises->get_key($ckey);

            
            $bus_stop = $this->m_sousgare->sget($this->company->ekey, $gd, $sg);
                    $this->property['bus_stop'] = $bus_stop;

                    $conex = $this->_conex_escale_ops_bind($uid, $this->company->ekey, $gd);
                $this->property['conex'] = $conex;

           
                $this->property['bagagesesc'] = $this->m_bagageesc->get($this->company->ekey, $gd);
                $this->_role17_apply_escale_ops($uid, $gd);
                if (function_exists('role17_is_agent') && role17_is_agent()) {
                    $this->property['layout_minimal'] = TRUE;
                }
                
                $this->property['pagetitle'] .= "VOIR BAGAGES ESCAL • <strong>{$this->company->nom_entreprise}•&nbsp;$bus_stop->garenom •&nbsp;$bus_stop->nomsousgare</strong>";
            
                return $this->layout->view('_tickets/indexbagesc', $this->property);
                            
        }

        public function courrierescale($ckey, $uid, $gd, $sg)
        {
                $this->company = $this->m_entreprises->get_key($ckey);
            
                $bus_stop = $this->m_sousgare->sget($this->company->ekey, $gd, $sg);
                $this->property['bus_stop'] = $bus_stop;

                $conex = $this->_conex_escale_ops_bind($uid, $this->company->ekey, $gd);
                $this->property['conex'] = $conex;

                $this->property['cptcourescd'] = $this->m_courrier_expedieresc->compteurcd($this->company->ekey, $uid, $gd);
                $this->property['cptcoures'] = $this->m_courrier_expedieresc->compteur($this->company->ekey, $uid, $gd);

                // Rôle 17 : données pour la modale d'envoi unique (types + formulaires).
                if (function_exists('role17_is_agent') && role17_is_agent()) {
                    // lignes / lignesgare : laissés vides ici — role17_inject_property
                    // injecte la ligne forcée (catalogue gare inadapté à l'escale).
                    $this->property['lignesgare'] = array();
                    $this->property['lignes'] = array();
                    $this->property['typesclients'] = array();
                    $this->property['heures'] = array();
                    $this->property['layout_minimal'] = TRUE;
                    $this->property['departcourriers'] = $this->m_courrier_expedieresc->getexps($this->company->ekey, $gd, $sg);
                    $this->property['personnels'] = $this->m_personnels->infop();
                    $this->property['categorie'] = $this->m_categ->get($this->company->id_entreprise);
                    $this->property['typepersonnes'] = $this->m_type_client->getgenre();
                    $this->property['typepersonnesdest'] = $this->m_type_client->getmem();
                    $this->property['typepersonnels'] = $this->m_type_client->getgenr();
                    $this->property['typepersonnes1'] = $this->m_type_client->getg();
                    $this->property['typepersonnes2'] = $this->m_type_client->getgenre2();
                    $this->property['typepersonnesmb'] = $this->m_type_client->getm();
                    $this->property['typepersonnes3'] = $this->m_type_client->getgenre3();
                    // Ne pas vider garedeparts : le partial Expédition s’en sert
                    // (inject le remplit depuis bus_stop juste après).
                    $this->property['garedeparts'] = !empty($bus_stop) ? array($bus_stop) : array();
                    $this->property['garearrivees'] = array();
                    $this->property['destination'] = array();
                    $this->property['cptenvoi'] = $this->property['cptcoures'];
                    foreach (array('typepersonnes', 'typepersonnes1', 'typepersonnes2', 'typepersonnes3', 'garearrivees') as $k) {
                        if (empty($this->property[$k]) || !is_array($this->property[$k])) {
                            $this->property[$k] = array();
                        }
                    }
                } else {
                    $this->property['lignesgare'] = $this->m_lignes->getlggare($this->company->id_entreprise, $gd);
                    $this->property['lignes'] = $this->m_lignes->get($this->company->id_entreprise, $gd);
                    $this->property['typesclients'] = $this->m_type_client->get();
                    $this->property['heures'] = $this->m_heure->get();
                }

                $this->_role17_apply_escale_ops($uid, $gd);

                $this->property['pagetitle'] .= " EXPEDITION COURRIER ESCALE• <strong>{$this->company->nom_entreprise}•&nbsp;</strong> ";
            
                return $this->layout->view('_tickets/acccourescal', $this->property);
                            
        }
        public function voircourrierescal($ckey, $uid, $gd, $sg)
        {
            $this->company = $this->m_entreprises->get_key($ckey);
        
            $bus_stop = $this->m_sousgare->sget($this->company->ekey, $gd, $sg);
            $this->property['bus_stop'] = $bus_stop;

            $conex = $this->_roleattribut_guard_bind($uid, $this->company->ekey, $gd);
            $this->property['conex'] = $conex;

            // tout les departs des courriers dans une gare
            $bus_stop = $this->m_sousgare->get($this->company->id_entreprise, $gd, $sg);

            $this->property['departcourriersesc'] = $this->m_courrier_expedieresc->getexps($this->company->ekey, $gd, $sg);
            $this->property['bus_stop'] = $bus_stop;

                $conex = $this->_roleattribut_guard_bind($uid, $this->company->ekey, $gd);
            $this->property['conex'] = $conex;
            if (!(function_exists('role17_is_agent') && role17_is_agent())) {
                $this->property['heures'] = $this->m_heure->get();
            }
            $this->_role17_apply_escale_ops($uid, $gd);
            if (function_exists('role17_is_agent') && role17_is_agent()) {
                $this->property['layout_minimal'] = TRUE;
            }
                
            $this->property['pagetitle'] .= "•{$bus_stop->garenom}•&nbsp;{$bus_stop->nomsousgare}&nbsp;•COURRIERS ENVOYES • <strong>{$this->company->nom_entreprise}</strong>&nbsp;•&nbsp;</strong>";
            return $this->layout->view('_tickets/depcouresc', $this->property);
        }

        public function courrierescal($ckey, $uid, $gd, $sg)
        {
                $this->company = $this->m_entreprises->get_key($ckey);
            
                $bus_stop = $this->m_sousgare->sget($this->company->ekey, $gd, $sg);
                $this->property['bus_stop'] = $bus_stop;

                $conex = $this->_roleattribut_guard_bind($uid, $this->company->ekey, $gd);
                $this->property['conex'] = $conex;


                $this->property['departcourriers'] = $this->m_courrier_expedieresc->getexps($this->company->ekey, $gd, $sg);

                    $this->property['personnels'] = $this->m_personnels->infop();

                    $this->property['categorie'] = $this->m_categ->get($this->company->id_entreprise);
                    $this->property['typepersonnes'] = $this->m_type_client->getgenre();
                    $this->property['typepersonnesdest'] = $this->m_type_client->getmem();
                    $this->property['typepersonnels'] = $this->m_type_client->getgenr();
                        $this->property['typepersonnes1'] = $this->m_type_client->getg();
                    $this->property['typepersonnes2'] = $this->m_type_client->getgenre2();
                    $this->property['typepersonnesmb'] = $this->m_type_client->getm();
                    $this->property['typepersonnes3'] = $this->m_type_client->getgenre3();
                    $this->property['cptenvoi'] = $this->m_courrier_expedieresc->compteur($this->company->ekey, $uid, $gd);
                    $this->property['heures'] = $this->m_heure->get();
                    $this->property['codegaexps'] = $this->m_gare_depart->getgbiss($this->company->id_entreprise);

                if ($this->session->agent->userole === '1' OR $this->session->agent->userole === '2')
                {
                                  
                    $this->property['destination'] = $this->m_lignes->getad($this->company->id_entreprise);
                        
                    $this->property['garedeparts'] = $this->m_gare_depart->getgidbisad($this->company->id_entreprise);

                    $this->property['garedepartcomp'] = $this->m_gare_depart->cmpgetad($this->company->id_entreprise);
                    $this->property['gareactuelles'] = $this->m_gare_depart->getgidbisad($this->company->id_entreprise);
                    $this->property['nom_vendeuses'] = $this->m_compte_user->get_userad($this->company->ekey);
                    $this->property['lignesgare'] = $this->m_lignes->getlggaread($this->company->id_entreprise);
                    $this->property['lignes'] = $this->m_lignes->getad($this->company->id_entreprise);
                    $this->property['garearrivees'] = $this->m_gare_arrivee->getad($this->company->id_entreprise);
                }
                else
                {
                    $this->property['destination'] = $this->m_lignes->get($this->company->id_entreprise, $gd);
                    $this->property['garedeparts'] = $this->m_gare_depart->getgidbis($this->company->id_entreprise, $gd);
                    $this->property['garedepartcomp'] = $this->m_gare_depart->cmpget($this->company->id_entreprise, $gd);
                    $this->property['gareactuelles'] = $this->m_gare_depart->getgidbis($this->company->id_entreprise, $gd);
                    $this->property['lignesgare'] = $this->m_lignes->getlggare($this->company->id_entreprise, $gd);
                    $this->property['lignes'] = $this->m_lignes->get($this->company->id_entreprise, $gd);

                    $this->property['garearrivees'] = $this->m_gare_arrivee->get($this->company->id_entreprise, $gd);

                }
                $this->_role17_apply_escale_ops($uid, $gd);
                $this->property['pagetitle'] .= " EXPEDITION ORDINAIRE ESCALE• <strong>{$this->company->nom_entreprise}•&nbsp;</strong> ";
            
                return $this->layout->view('_tickets/courordescal', $this->property);            
        }

        public function courrierpersescal($ckey, $uid, $gd, $sg)
        {
                $this->company = $this->m_entreprises->get_key($ckey);
            
                $bus_stop = $this->m_sousgare->sget($this->company->ekey, $gd, $sg);
                $this->property['bus_stop'] = $bus_stop;

                $conex = $this->_roleattribut_guard_bind($uid, $this->company->ekey, $gd);
                $this->property['conex'] = $conex;


                $this->property['departcourriers'] = $this->m_courrier_expedieresc->getexps($this->company->ekey, $gd, $sg);

                    $this->property['personnels'] = $this->m_personnels->infop();

                    $this->property['categorie'] = $this->m_categ->get($this->company->id_entreprise);
                    $this->property['typepersonnes'] = $this->m_type_client->getgenre();
                    $this->property['typepersonnesdest'] = $this->m_type_client->getmem();
                    $this->property['typepersonnels'] = $this->m_type_client->getgenr();
                        $this->property['typepersonnes1'] = $this->m_type_client->getg();
                    $this->property['typepersonnes2'] = $this->m_type_client->getgenre2();
                    $this->property['typepersonnesmb'] = $this->m_type_client->getm();
                    $this->property['typepersonnes3'] = $this->m_type_client->getgenre3();
                    $this->property['cptenvoi'] = $this->m_courrier_expedieresc->compteur($this->company->ekey, $uid, $gd);
                    $this->property['heures'] = $this->m_heure->get();
                    $this->property['codegaexps'] = $this->m_gare_depart->getgbiss($this->company->id_entreprise);

                if ($this->session->agent->userole === '1' OR $this->session->agent->userole === '2')
                {
                                  
                    $this->property['destination'] = $this->m_lignes->getad($this->company->id_entreprise);
                        
                    $this->property['garedeparts'] = $this->m_gare_depart->getgidbisad($this->company->id_entreprise);

                    $this->property['garedepartcomp'] = $this->m_gare_depart->cmpgetad($this->company->id_entreprise);
                    $this->property['gareactuelles'] = $this->m_gare_depart->getgidbisad($this->company->id_entreprise);
                    $this->property['nom_vendeuses'] = $this->m_compte_user->get_userad($this->company->ekey);
                    $this->property['lignesgare'] = $this->m_lignes->getlggaread($this->company->id_entreprise);
                    $this->property['lignes'] = $this->m_lignes->getad($this->company->id_entreprise);
                    $this->property['garearrivees'] = $this->m_gare_arrivee->getad($this->company->id_entreprise);
                }
                else
                {
                    $this->property['destination'] = $this->m_lignes->get($this->company->id_entreprise, $gd);
                    $this->property['garedeparts'] = $this->m_gare_depart->getgidbis($this->company->id_entreprise, $gd);
                    $this->property['garedepartcomp'] = $this->m_gare_depart->cmpget($this->company->id_entreprise, $gd);
                    $this->property['gareactuelles'] = $this->m_gare_depart->getgidbis($this->company->id_entreprise, $gd);
                    $this->property['lignesgare'] = $this->m_lignes->getlggare($this->company->id_entreprise, $gd);
                    $this->property['lignes'] = $this->m_lignes->get($this->company->id_entreprise, $gd);

                    $this->property['garearrivees'] = $this->m_gare_arrivee->get($this->company->id_entreprise, $gd);

                }
                $this->_role17_apply_escale_ops($uid, $gd);
                $this->property['pagetitle'] .= " EXPEDITION PERSONNEL ESCALE• <strong>{$this->company->nom_entreprise}•&nbsp;</strong> ";
            
                return $this->layout->view('_tickets/courpersoescal', $this->property);            
        }

        public function courrierpartescal($ckey, $uid, $gd, $sg)
        {
            $this->company = $this->m_entreprises->get_key($ckey);
            
            $bus_stop = $this->m_sousgare->sget($this->company->ekey, $gd, $sg);
            $this->property['bus_stop'] = $bus_stop;

            $conex = $this->_roleattribut_guard_bind($uid, $this->company->ekey, $gd);
            $this->property['conex'] = $conex;


            $this->property['departcourriers'] = $this->m_courrier_expedieresc->getexps($this->company->ekey, $gd, $sg);

            $this->property['personnels'] = $this->m_personnels->infop();

                    $this->property['categorie'] = $this->m_categ->get($this->company->id_entreprise);
                    $this->property['typepersonnes'] = $this->m_type_client->getgenre();
                    $this->property['typepersonnesdest'] = $this->m_type_client->getmem();
                    $this->property['typepersonnels'] = $this->m_type_client->getgenr();
                        $this->property['typepersonnes1'] = $this->m_type_client->getg();
                    $this->property['typepersonnes2'] = $this->m_type_client->getgenre2();
                    $this->property['typepersonnesmb'] = $this->m_type_client->getm();
                    $this->property['typepersonnes3'] = $this->m_type_client->getgenre3();
                    $this->property['cptenvoi'] = $this->m_courrier_expedieresc->compteur($this->company->ekey, $uid, $gd);
                    $this->property['heures'] = $this->m_heure->get();
                    $this->property['codegaexps'] = $this->m_gare_depart->getgbiss($this->company->id_entreprise);

                if ($this->session->agent->userole === '1' OR $this->session->agent->userole === '2')
                {
                                  
                    $this->property['destination'] = $this->m_lignes->getad($this->company->id_entreprise);
                        
                    $this->property['garedeparts'] = $this->m_gare_depart->getgidbisad($this->company->id_entreprise);

                    $this->property['garedepartcomp'] = $this->m_gare_depart->cmpgetad($this->company->id_entreprise);
                    $this->property['gareactuelles'] = $this->m_gare_depart->getgidbisad($this->company->id_entreprise);
                    $this->property['nom_vendeuses'] = $this->m_compte_user->get_userad($this->company->ekey);
                    $this->property['lignesgare'] = $this->m_lignes->getlggaread($this->company->id_entreprise);
                    $this->property['lignes'] = $this->m_lignes->getad($this->company->id_entreprise);
                    $this->property['garearrivees'] = $this->m_gare_arrivee->getad($this->company->id_entreprise);
                }
                else
                {
                    $this->property['destination'] = $this->m_lignes->get($this->company->id_entreprise, $gd);
                    $this->property['garedeparts'] = $this->m_gare_depart->getgidbis($this->company->id_entreprise, $gd);
                    $this->property['garedepartcomp'] = $this->m_gare_depart->cmpget($this->company->id_entreprise, $gd);
                    $this->property['gareactuelles'] = $this->m_gare_depart->getgidbis($this->company->id_entreprise, $gd);
                    $this->property['lignesgare'] = $this->m_lignes->getlggare($this->company->id_entreprise, $gd);
                    $this->property['lignes'] = $this->m_lignes->get($this->company->id_entreprise, $gd);

                    $this->property['garearrivees'] = $this->m_gare_arrivee->get($this->company->id_entreprise, $gd);

                }
                $this->_role17_apply_escale_ops($uid, $gd);
                $this->property['pagetitle'] .= " EXPEDITION PARTENAIRE ESCALE• <strong>{$this->company->nom_entreprise}•&nbsp;</strong> ";
            
                return $this->layout->view('_tickets/courpartescal', $this->property);            
        }

        public function voirbagsuivi($ckey, $uid, $gd, $sg)
        {
            $this->company = $this->m_entreprises->get_key($ckey);

            
            $bus_stop = $this->m_sousgare->sget($this->company->ekey, $gd, $sg);
                    $this->property['bus_stop'] = $bus_stop;

                    $conex = $this->_roleattribut_guard_bind($uid, $this->company->ekey, $gd);
                $this->property['conex'] = $conex;

           
                if ($this->session->agent->userole === '1' OR $this->session->agent->userole === '2'){


                    //$this->property['bagagesuivi'] = $this->m_bagage->getsuivi($this->company->ekey, $gd);

                    $this->property['bagagesuivi'] = $this->m_bagage->sgetsuivi($this->company->ekey, $gd);

                }
                else
                {

                    //$this->property['bagagesuivi'] = $this->m_bagage->getsuiviuc($this->company->ekey, $gd, $uid);
                    $this->property['bagagesuivi'] = $this->m_bagage->sgetsuiviuc($this->company->ekey, $gd, $uid);
                }
                 
                $this->property['pagetitle'] .= "FACTURATION BAGAGES ENVOI • <strong>{$this->company->nom_entreprise}•&nbsp;$bus_stop->garenom •&nbsp;$bus_stop->nomsousgare</strong>";
            
                return $this->layout->view('_tickets/indexbagsuivi', $this->property);
                            
        }
        
        //voir bagage non facture

        public function voirbagnonfact($ckey, $uid, $gd, $sg)
        {
            $this->company = $this->m_entreprises->get_key($ckey);

            
            $bus_stop = $this->m_sousgare->sget($this->company->ekey, $gd, $sg);
                    $this->property['bus_stop'] = $bus_stop;

                    $conex = $this->_roleattribut_guard_bind($uid, $this->company->ekey, $gd);
                $this->property['conex'] = $conex;

           
                if ($this->session->agent->userole === '1' OR $this->session->agent->userole === '2'){


                    //$this->property['bagagesnonfact'] = $this->m_bagage->getnon($this->company->ekey, $gd);

                    $this->property['bagagesnonfact'] = $this->m_bagage->sgetnon($this->company->ekey, $gd);
                }
                else
                {
                    //$this->property['bagagesnonfact'] = $this->m_bagage->getnonuc($this->company->ekey, $gd, $uid);
                    $this->property['bagagesnonfact'] = $this->m_bagage->sgetnonuc($this->company->ekey, $gd, $uid);
                }
                
                $this->property['pagetitle'] .= "BAGAGES AVEC TICKET NON FACTURER• <strong>{$this->company->nom_entreprise}•&nbsp;$bus_stop->garenom •&nbsp;$bus_stop->nomsousgare</strong>";
            
                return $this->layout->view('_tickets/indexbagnfact', $this->property);
                            
        }
        //bordereau bagages 

        public function voirbordereaubag($ckey, $uid, $gd, $sg)
        {
            $this->company = $this->m_entreprises->get_key($ckey);

            
            $bus_stop = $this->m_sousgare->sget($this->company->ekey, $gd, $sg);
                    $this->property['bus_stop'] = $bus_stop;

                    $conex = $this->_roleattribut_guard_bind($uid, $this->company->ekey, $gd);
                $this->property['conex'] = $conex;

           
                $this->property['bagagesenvoi'] = $this->m_bagage->envoi($this->company->ekey, $gd, $sg);

                 if ($this->session->agent->userole === '1' OR $this->session->agent->userole === '2')
                        {
                            $this->property['alllignes'] = $this->m_lignes->getad($this->company->id_entreprise);
                            $this->property['lignesheure'] = $this->m_ligne_heure->getad($this->company->id_entreprise);
                        }
                        else
                        
                        {
                                $this->property['alllignes'] = $this->m_lignes->get($this->company->id_entreprise, $gd);
                                $this->property['lignesheure'] = $this->m_ligne_heure->get($this->company->id_entreprise, $gd);
                                
                        }

                        $this->property['compagnies'] = $this->m_compagnies->get();

                        $this->property['garedeparts'] = $this->m_sousgare->getes($this->company->ekey, $gd, $sg);

                $this->property['pagetitle'] .= "  BAGAGES NON ENVOYER • <strong>{$this->company->nom_entreprise}•&nbsp;$bus_stop->garenom •&nbsp;$bus_stop->nomsousgare</strong>";
            
                return $this->layout->view('_tickets/indexenvoi', $this->property);
                            
        }

        public function voirbordbag($ckey, $uid, $gd, $sg)
        {
            $this->company = $this->m_entreprises->get_key($ckey);

            
            $bus_stop = $this->m_sousgare->sget($this->company->ekey, $gd, $sg);
                    $this->property['bus_stop'] = $bus_stop;

                    $conex = $this->_roleattribut_guard_bind($uid, $this->company->ekey, $gd);
                $this->property['conex'] = $conex;

           
                $this->property['bordbagagesenvoi'] = $this->m_bordereaubagage->gettoday($this->company->ekey, $gd, $sg);

                 if ($this->session->agent->userole === '1' OR $this->session->agent->userole === '2')
                        {
                            $this->property['alllignes'] = $this->m_lignes->getad($this->company->id_entreprise);
                            $this->property['lignesheure'] = $this->m_ligne_heure->getad($this->company->id_entreprise);
                        }
                        else
                        
                        {
                                $this->property['alllignes'] = $this->m_lignes->get($this->company->id_entreprise, $gd);
                                $this->property['lignesheure'] = $this->m_ligne_heure->get($this->company->id_entreprise, $gd);
                                
                        }

                        $this->property['compagnies'] = $this->m_compagnies->get();

                        $this->property['garedeparts'] = $this->m_sousgare->getes($this->company->ekey, $gd, $sg);

                $this->property['pagetitle'] .= "  BORDEREAU BAGAGES • <strong>{$this->company->nom_entreprise}•&nbsp;$bus_stop->garenom •&nbsp;$bus_stop->nomsousgare</strong>";
            
                return $this->layout->view('_tickets/voirenvoibag', $this->property);
                            
        }

        //bordereaux
        public function trilistebord($ckey, $gd, $uid, $sg)
        {
            $this->company = $this->m_entreprises->get_key($ckey);
            $ddbt = $this->input->post('debutdatebg');
            $dfin = $this->input->post('findatebg');
            $bus_stop = $this->m_sousgare->sget($this->company->ekey, $gd, $sg);
                    $this->property['bus_stop'] = $bus_stop;

                $conex = $this->_roleattribut_guard_bind($uid, $this->company->ekey, $gd);
                $this->property['conex'] = $conex;
            
           
                $this->property['tribordbagagesenvoi'] = $this->m_bordereaubagage->gettri($this->company->ekey, $sg, $ddbt, $dfin);
            
                return $this->layout->view('_tickets/tribordbag', $this->property);
         
        }
        public function view($ckey, $uid, $gd, $sg)
        {
            $this->company = $this->m_entreprises->get_key($ckey);

            $bus_stop = $this->m_sousgare->sget($this->company->ekey, $gd, $sg);
                    $this->property['bus_stop'] = $bus_stop;

                    $conex = $this->_roleattribut_guard_bind($uid, $this->company->ekey, $gd);
                $this->property['conex'] = $conex;

            if ($this->session->agent->userole === '1' OR $this->session->agent->userole === '2'){
        
                $this->property['confirmejours'] = $this->m_passager->getconfirmead($this->company->ekey, $gd);
            }else{
                $this->property['confirmejours'] = $this->m_passager->getconfirme($this->company->ekey, $gd);
            }
                $this->property['pagetitle'] .= ".LES TICKETS CONFIRMES • <strong>{$this->company->nom_entreprise}•&nbsp;</strong> ";
            return $this->layout->view('_tickets/ticket_confirmer', $this->property);
        }

        public function viewbag($ckey, $uid, $gd, $sg)
        {
            $this->company = $this->m_entreprises->get_key($ckey);

            $bus_stop = $this->m_sousgare->sget($this->company->ekey, $gd, $sg);
                    $this->property['bus_stop'] = $bus_stop;

                    $conex = $this->_roleattribut_guard_bind($uid, $this->company->ekey, $gd);
                    $this->property['conex'] = $conex;

                    $this->property['recettebagagescd'] = $this->m_bagage->compteurcd($this->company->ekey, $uid, $gd);
                    $this->property['recettebagages'] = $this->m_bagage->compteur($this->company->ekey, $uid, $gd);
                $this->property['pagetitle'] .= ".BAGAGES GUICHET • <strong>{$this->company->nom_entreprise}•&nbsp;</strong> ";
            return $this->layout->view('_tickets/bagage', $this->property);
        }

        public function viewgratuit($ckey, $uid, $gd, $sg)
        {
            $this->company = $this->m_entreprises->get_key($ckey);

            $bus_stop = $this->m_sousgare->sget($this->company->ekey, $gd, $sg);
                    $this->property['bus_stop'] = $bus_stop;

                    $conex = $this->_roleattribut_guard_bind($uid, $this->company->ekey, $gd);
                $this->property['conex'] = $conex;

            
                $this->property['ticketsgratuits'] = $this->m_ordres->getgr($this->company->ekey, $gd, $sg);
                
                $this->property['pagetitle'] .= ".TICKETS À IMPRIMER (chef guichet) • <strong>{$this->company->nom_entreprise}•&nbsp;</strong> ";
            return $this->layout->view('_tickets/ticketgra', $this->property);
        }
        public function ordr($ckey, $uid, $gd, $sg)
        {
            $this->company = $this->m_entreprises->get_key($ckey);

            $bus_stop = $this->m_sousgare->sget($this->company->ekey, $gd, $sg);
                    $this->property['bus_stop'] = $bus_stop;

                    $conex = $this->_roleattribut_guard_bind($uid, $this->company->ekey, $gd);
                $this->property['conex'] = $conex;

            
                $this->property['ticketsgratuits'] = $this->m_passager->getordre($this->company->ekey, $gd, $sg);
            
                $this->property['pagetitle'] .= ".LES TICKETS • <strong>{$this->company->nom_entreprise}•&nbsp;</strong> ";
            return $this->layout->view('_tickets/autreticket', $this->property);
        }
        public function adminconfirme($ckey)
        {
            $this->company = $this->m_entreprises->get_key($ckey);
             
            //insertion des données dans la table client
            $imprimeordinaire = $this->input->post('ordinaire');
            $imprimeepson = $this->input->post('epson');
            
            $cdegid = strpos($this->input->post('depargare'), '/');
            $lhgid = substr($this->input->post('depargare'), 0, $cdegid);
            $hrgid = substr($this->input->post('depargare'), $cdegid + 1, strlen($this->input->post('depargare')));
            $cdptfb = strpos($this->input->post('adheuredep'), '/');
                $dpclient = substr($this->input->post('adheuredep'), 0, $cdptfb);
                $tf = substr($this->input->post('adheuredep'), $cdptfb + 1, strlen($this->input->post('adheuredep')));
            if($imprimeordinaire)
            {
                $usen = substr($this->session->agent->username, 0, 1);
                $today = mdate("%Y-%m-%d", now('UTC'));
                $gid = $this->input->post('gareconnect');
                $iduser = $this->_roleattribut_guard_post_id($this->company->ekey);
                $sgid = $this->input->post('sousgareconnect');
                $idcmpt = $this->input->post('compconnected');
                
                $passecompter = $this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE FROM_UNIXTIME(p.createpas_at, '%Y-%m-%d') = '$today' AND p.idcptuser = '$iduser' AND p.code_ticket != 'R' AND p.statut_code='vendu'")->row();
                 
                
                
                $p_sieg = $this->input->post('addepsiege');
                $tampon = $this->input->post('codedepas');
                $codt = $this->input->post('codedep');
                    
                if($this->input->post('codeconfirmad')!= '' AND $hrgid != '' AND $this->input->post('addepsiege')!= '')
                {
                    $siegeoccuper = $this->db->query("SELECT * FROM passager ps WHERE ps.code_pro = '$dpclient' AND ps.num_siege_categorie = '$p_sieg'")->row();
                        
                        if($siegeoccuper == NULL ) 
                        {
                            
                            $passagerarray = array(
                                'code_passager' => $tampon,
                                'code_ticket' => $this->input->post('codedep'),
                                'idcptuser' => $iduser,
                                'id_client_pass' => $this->input->post('clientid'),
                                'code_pro' => $dpclient,
                                'departclient_idgare' => $hrgid,
                                'num_siege_categorie' => $this->input->post('addepsiege'),
                                'num_cat' => $this->input->post('numcate'),
                                'quart' => $this->input->post('adminquartconfirm'),
                                'statut_confirme' => 'confirm',
                                'createpas_at' => now('UTC'),
                                'datep_create' => mdate("%Y/%m/%d", now('UTC')),
                            );
                            $passrid = $this->m_passager->create($passagerarray);

                            
                                
                            $cod = $this->input->post('adcodeconfirm');
                            $h = $this->input->post('adlignhconf');
                            
                            $dte = date('H:i', time('H:i')+3600);
                                    $result = $this->db->query("SELECT p.code_passager, p.code_ticket, p.code_pro, pr.code_progr, pr.id_heur, lh.heure_identif, h.heure, pr.date_progr FROM passager p
                                    JOIN programme pr ON p.code_pro = pr.code_progr
                                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                                    JOIN heures h ON lh.heure_identif=h.id_heure
                                    WHERE h.heure <= '$dte' AND pr.date_progr = '$today' AND p.code_ticket = 'R'")->result();
                    
                                    foreach ($result as $rew) {
                                        $plarray = array(
                                            'num_siege_categorie' => NULL,
                                            'prixvente' => NULL,
                                            'num_cat' => NULL,
                                        );
                                        $this->m_passager->update($rew->code_passager, $rew->code_ticket, $plarray);
                                        
                                    }
                                    $cp = $dpclient;
                                    $d = $this->input->post('addepsiege');

                                    $results = $this->db->query("SELECT * FROM tampon_siege t WHERE t.codepro = '$cp' AND t.numsieg = '$d'")->row();
                                            
                                    $delarray = array(
                                        'codepro' => $dpclient,
                                        'numsieg' => $this->input->post('addepsiege'),
                                    );
                                    $this->_tampon_siege_del_row($results);

                                redirect('confirmation/edit/' . $this->session->company->ekey . '/' . $tampon.'/'.$tf.'/' . $h.'/'.$gid.'/'. $iduser.'/'. $sgid);
                        }

                        else
                        {
                            redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
                        }
                    
                }
                else
                {
                    redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
                
                }
            }

            if($imprimeepson){

                $usen = substr($this->session->agent->username, 0, 1);
                $today = mdate("%Y-%m-%d", now('UTC'));
                $gid = $this->input->post('gareconnect');
                $iduser = $this->_roleattribut_guard_post_id($this->company->ekey);
                $sgid = $this->input->post('sousgareconnect');
                $idcmpt = $this->input->post('compconnected');
                $passecompter = $this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE FROM_UNIXTIME(p.createpas_at, '%Y-%m-%d') = '$today' AND p.idcptuser = '$iduser' AND p.code_ticket != 'R' AND p.statut_code='vendu'")->row();
                 

                $p_sieg = $this->input->post('addepsiege');
                $tampon = $this->input->post('codedepas');
                $codt = $this->input->post('codedep');
                    
                if($this->input->post('codeconfirmad')!= '' AND $hrgid != '' AND $this->input->post('addepsiege')!= '')
                {
                    $siegeoccuper = $this->db->query("SELECT * FROM passager ps WHERE ps.code_pro = '$dpclient' AND ps.num_siege_categorie = '$p_sieg'")->row();
                        
                        if($siegeoccuper == NULL ) 
                        { 
                    
                            
                            $passagerarray = array(
                                'code_passager' => $tampon,
                                'code_ticket' => $this->input->post('codedep'),
                                'idcptuser' => $iduser,
                                'id_client_pass' => $this->input->post('clientid'),
                                'code_pro' => $dpclient,
                                'departclient_idgare' => $hrgid,
                                'num_siege_categorie' => $this->input->post('addepsiege'),
                                'num_cat' => $this->input->post('numcate'),
                                'quart' => $this->input->post('adminquartconfirm'),
                                'statut_confirme' => 'confirm',
                                'createpas_at' => now('UTC'),
                                'datep_create' => mdate("%Y/%m/%d", now('UTC')),
                            );
                            $passrid = $this->m_passager->create($passagerarray);
                                
                            $cod = $this->input->post('adcodeconfirm');
                            $h = $this->input->post('adlignhconf');
                            
                            $dte = date('H:i', time('H:i')+3600);
                                    $result = $this->db->query("SELECT p.code_passager, p.code_ticket, p.code_pro, pr.code_progr, pr.id_heur, lh.heure_identif, h.heure, pr.date_progr FROM passager p
                                    JOIN programme pr ON p.code_pro = pr.code_progr
                                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                                    JOIN heures h ON lh.heure_identif=h.id_heure
                                    WHERE h.heure <= '$dte' AND pr.date_progr = '$today' AND p.code_ticket = 'R'")->result();
                    
                                    foreach ($result as $rew) {
                                        $plarray = array(
                                            'num_siege_categorie' => NULL,
                                            'prixvente' => NULL,
                                            'num_cat' => NULL,
                                        );
                                        $this->m_passager->update($rew->code_passager, $rew->code_ticket, $plarray);
                                        
                                    }
                                    $cp = $dpclient;
                                    $d = $this->input->post('addepsiege');

                                    $results = $this->db->query("SELECT * FROM tampon_siege t WHERE t.codepro = '$cp' AND t.numsieg = '$d'")->row();
                                            
                                    $delarray = array(
                                        'codepro' => $dpclient,
                                        'numsieg' => $this->input->post('addepsiege'),
                                    );
                                    $this->_tampon_siege_del_row($results);

                                redirect('confirmation/edit/' . $this->session->company->ekey . '/' . $tampon.'/'.$tf. '/' . $h.'/'.$gid.'/'. $iduser.'/'. $sgid);
                        }

                        else
                        {
                            redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
                        }
                    
                }
                else
                {
                    redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
                }

            }
        }

        public function adminconfirmetran($ckey)
        {
            $this->company = $this->m_entreprises->get_key($ckey);
             
            //insertion des données dans la table client
            $imprimeordinaire = $this->input->post('ordinairetran');
            $imprimeepson = $this->input->post('epsontran');
            
            $cdegid = strpos($this->input->post('depargaretran'), '/');
            $lhgid = substr($this->input->post('depargaretran'), 0, $cdegid);
            $hrgid = substr($this->input->post('depargaretran'), $cdegid + 1, strlen($this->input->post('depargaretran')));

            $cdptfb = strpos($this->input->post('adheuredeptran'), '/');

            $dpclient = substr($this->input->post('adheuredeptran'), 0, $cdptfb);

            $tf = substr($this->input->post('adheuredeptran'), $cdptfb + 1, strlen($this->input->post('adheuredeptran')));

            if($imprimeordinaire)
            {
                $usen = substr($this->session->agent->username, 0, 1);
                $today = mdate("%Y-%m-%d", now('UTC'));
                $gid = $this->input->post('gareconnect');
                $iduser = $this->_roleattribut_guard_post_id($this->company->ekey);
                $sgid = $this->input->post('sousgareconnect');
                $idcmpt = $this->input->post('compconnected');
                
                $passecompter = $this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE FROM_UNIXTIME(p.createpas_at, '%Y-%m-%d') = '$today' AND p.idcptuser = '$iduser' AND p.code_ticket != 'R' AND p.statut_code='vendu'")->row();
                 
                
                
                $p_sieg = $this->input->post('addepsiegetran');
                $tampon = $this->input->post('codedepastran');
                $codt = $this->input->post('codedeptran');
                    
                if($this->input->post('codeconfirmadtran') != '' AND $hrgid != '' AND $this->input->post('addepsiegetran') != '')
                {
                    $siegeoccuper = $this->db->query("SELECT * FROM passager ps WHERE ps.code_pro = '$dpclient' AND ps.num_siege_categorie = '$p_sieg'")->row();
                        
                        if($siegeoccuper == NULL ) 
                        {
                            
                            $passagerarray = array(
                                'code_passager' => $tampon,
                                'code_ticket' => $this->input->post('codedeptran'),
                                'idcptuser' => $iduser,
                                'id_client_pass' => $this->input->post('clientidtran'),
                                'code_pro' => $dpclient,
                                'departclient_idgare' => $hrgid,
                                'num_siege_categorie' => $this->input->post('addepsiegetran'),
                                'num_cat' => $this->input->post('numcatetran'),
                                'quart' => $this->input->post('adminquartconfirmtran'),
                                'statut_confirme' => 'confirm',
                                'createpas_at' => now('UTC'),
                                'datep_create' => mdate("%Y/%m/%d", now('UTC')),
                            );
                            $passrid = $this->m_passager->create($passagerarray);

                            
                                
                            $cod = $this->input->post('adcodeconfirmtran');
                            $h = $this->input->post('adlignhconftran');
                            
                            $dte = date('H:i', time('H:i')+3600);
                                    $result = $this->db->query("SELECT p.code_passager, p.code_ticket, p.code_pro, pr.code_progr, pr.id_heur, lh.heure_identif, h.heure, pr.date_progr FROM passager p
                                    JOIN programme pr ON p.code_pro = pr.code_progr
                                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                                    JOIN heures h ON lh.heure_identif=h.id_heure
                                    WHERE h.heure <= '$dte' AND pr.date_progr = '$today' AND p.code_ticket = 'R'")->result();
                    
                                    foreach ($result as $rew) {
                                        $plarray = array(
                                            'num_siege_categorie' => NULL,
                                            'prixvente' => NULL,
                                            'num_cat' => NULL,
                                        );
                                        $this->m_passager->update($rew->code_passager, $rew->code_ticket, $plarray);
                                        
                                    }
                                    $cp = $dpclient;
                                    $d = $this->input->post('addepsiegetran');

                                    $results = $this->db->query("SELECT * FROM tampon_siege t WHERE t.codepro = '$cp' AND t.numsieg = '$d'")->row();
                                            
                                    $delarray = array(
                                        'codepro' => $dpclient,
                                        'numsieg' => $this->input->post('addepsiegetran'),
                                    );
                                    $this->_tampon_siege_del_row($results);

                                redirect('confirmation/edittr/' . $this->session->company->ekey . '/' . $tampon.'/'.$tf.'/' . $h.'/'.$gid.'/'. $iduser.'/'. $sgid.'/'.$lhgid);
                        }

                        else
                        {
                            redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
                        }
                    
                }
                else
                {
                    redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
                
                }
            }

            if($imprimeepson){

                $usen = substr($this->session->agent->username, 0, 1);
                $today = mdate("%Y-%m-%d", now('UTC'));
                $gid = $this->input->post('gareconnect');
                $iduser = $this->_roleattribut_guard_post_id($this->company->ekey);
                $sgid = $this->input->post('sousgareconnect');
                $idcmpt = $this->input->post('compconnected');
                
                $passecompter = $this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE FROM_UNIXTIME(p.createpas_at, '%Y-%m-%d') = '$today' AND p.idcptuser = '$iduser' AND p.code_ticket != 'R' AND p.statut_code='vendu'")->row();
                 

                $p_sieg = $this->input->post('addepsiegetran');
                $tampon = $this->input->post('codedepastran');
                $codt = $this->input->post('codedeptran');
                    
                if($this->input->post('codeconfirmadtran')!= '' AND $hrgid != '' AND $this->input->post('addepsiegetran')!= '')
                {
                    $siegeoccuper = $this->db->query("SELECT * FROM passager ps WHERE ps.code_pro = '$dpclient' AND ps.num_siege_categorie = '$p_sieg'")->row();
                        
                        if($siegeoccuper == NULL ) 
                        { 
                    
                            
                            $passagerarray = array(
                                'code_passager' => $tampon,
                                'code_ticket' => $this->input->post('codedeptran'),
                                'idcptuser' => $iduser,
                                'id_client_pass' => $this->input->post('clientidtran'),
                                'code_pro' => $dpclient,
                                'departclient_idgare' => $hrgid,
                                'num_siege_categorie' => $this->input->post('addepsiegetran'),
                                'num_cat' => $this->input->post('numcatetran'),
                                'quart' => $this->input->post('adminquartconfirmtran'),
                                'statut_confirme' => 'confirm',
                                'createpas_at' => now('UTC'),
                                'datep_create' => mdate("%Y/%m/%d", now('UTC')),
                            );
                            $passrid = $this->m_passager->create($passagerarray);
                                
                            $cod = $this->input->post('adcodeconfirmtran');
                            $h = $this->input->post('adlignhconftran');
                            
                            $dte = date('H:i', time('H:i')+3600);
                                    $result = $this->db->query("SELECT p.code_passager, p.code_ticket, p.code_pro, pr.code_progr, pr.id_heur, lh.heure_identif, h.heure, pr.date_progr FROM passager p
                                    JOIN programme pr ON p.code_pro = pr.code_progr
                                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                                    JOIN heures h ON lh.heure_identif=h.id_heure
                                    WHERE h.heure <= '$dte' AND pr.date_progr = '$today' AND p.code_ticket = 'R'")->result();
                    
                                    foreach ($result as $rew) {
                                        $plarray = array(
                                            'num_siege_categorie' => NULL,
                                            'prixvente' => NULL,
                                            'num_cat' => NULL,
                                        );
                                        $this->m_passager->update($rew->code_passager, $rew->code_ticket, $plarray);
                                        
                                    }
                                    $cp = $dpclient;
                                    $d = $this->input->post('addepsiegetran');

                                    $results = $this->db->query("SELECT * FROM tampon_siege t WHERE t.codepro = '$cp' AND t.numsieg = '$d'")->row();
                                            
                                    $delarray = array(
                                        'codepro' => $dpclient,
                                        'numsieg' => $this->input->post('addepsiegetran'),
                                    );
                                    $this->_tampon_siege_del_row($results);

                                redirect('confirmation/edittr/' . $this->session->company->ekey . '/' . $tampon.'/'.$tf. '/' . $h.'/'.$gid.'/'. $iduser.'/'. $sgid.'/'.$lhgid);
                        }

                        else
                        {
                            redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
                        }
                    
                }
                else
                {
                    redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
                }

            }
        }

        public function bonconfirme($ckey)
        {
            $this->company = $this->m_entreprises->get_key($ckey);
             
            
            $imprimeordinaire = $this->input->post('ordinaire');
            $imprimeepson = $this->input->post('epson');
            
                $cdegid = strpos($this->input->post('bondepargare'), '/');
                $lhgid = substr($this->input->post('bondepargare'), 0, $cdegid);
                $hrgid = substr($this->input->post('bondepargare'), $cdegid + 1, strlen($this->input->post('bondepargare')));

                $cdptfb = strpos($this->input->post('bonadheuredep'), '/');
                $dpclient = substr($this->input->post('bonadheuredep'), 0, $cdptfb);

                $tf = substr($this->input->post('bonadheuredep'), $cdptfb + 1, strlen($this->input->post('bonadheuredep')));

                $p_sieg = $this->input->post('bondepsiege');

                $idbons = $this->input->post('boncodeconfirm');
                $idcdbons = $this->input->post('boncodes');

                $usen= substr($this->session->agent->username, 0, 1);
                
                $today = mdate("%Y-%m-%d", now('UTC'));
                $gid = $this->input->post('bongareconnect');
                $iduser = $this->input->post('bonuserconnected');
                $sgid = $this->input->post('bonsousgareconnect');
                $idcmpt = $this->input->post('boncompconnected');
                

            if($imprimeordinaire)
            {
                
                
                $passecompter = $this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE FROM_UNIXTIME(p.createpas_at, '%Y-%m-%d') = '$today' AND p.idcptuser = '$iduser' AND p.code_ticket != 'R'")->row();


                $tppasconf = mdate("%y%m%d", now('UTC')).($passecompter->id + 1).$gid.$usen.$iduser;

                $tampo = $iduser.$usen.$gid.($passecompter->id + 1).mdate("%y%m%d", now('UTC'));

                if($this->input->post('boncodeconfirmad')!= '' AND $hrgid != '' AND $this->input->post('bondepsiege')!= '')
                {
                    $siegeoccuper = $this->db->query("SELECT * FROM passager ps WHERE ps.code_pro = '$dpclient' AND ps.num_siege_categorie = '$p_sieg'")->row();
                        
                        if($siegeoccuper == NULL ) 
                        {
                            $arraycodetampotr = array(
                                'codtampon' => $tampo,
                            );
                            $tampo = $this->m_tamponcodetr->create($arraycodetampotr);

                            $arraycodetampon = array(
                                'tamponcod' => $tppasconf,
                                'tamponcodtr' => $tampo,
                            );
                            $tampon = $this->m_tamponcode->create($arraycodetampon);

                            $passagerarray = array(
                                'code_passager' => $tppasconf,
                                'code_ticket' => $this->input->post('codedepasbon'),
                                'idcptuser' => $iduser,
                                'id_client_pass' => $this->input->post('clientidbon'),
                                'code_pro' => $dpclient,
                                'departclient_idgare' => $hrgid,
                                'num_siege_categorie' => $this->input->post('bondepsiege'),
                                'num_cat' => $this->input->post('numcatebon'),
                                'quart' => $this->input->post('bonquartconfirm'),
                                'statut_confirme' => 'confirm',
                                'createpas_at' => now('UTC'),
                                'datep_create' => mdate("%Y/%m/%d", now('UTC')),
                            );
                            $passrid = $this->m_passager->create($passagerarray);

                            $uparraybon = array(
                                'confbon' => 1,
                            );
                            $this->m_bon_millitaire->update($idbons, $idcdbons, $uparraybon);
                                
                            $h = $this->input->post('bonlignhconf');
                            
                            $dte = date('H:i', time('H:i')+3600);
                                $result = $this->db->query("SELECT p.code_passager, p.code_ticket, p.code_pro, pr.code_progr, pr.id_heur, lh.heure_identif, h.heure, pr.date_progr FROM passager p
                                    JOIN programme pr ON p.code_pro = pr.code_progr
                                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                                    JOIN heures h ON lh.heure_identif=h.id_heure
                                    WHERE h.heure <= '$dte' AND pr.date_progr = '$today' AND p.code_ticket = 'R'")->result();
                    
                                    foreach ($result as $rew) {
                                        $plarray = array(
                                            'num_siege_categorie' => NULL,
                                            'prixvente' => NULL,
                                            'num_cat' => NULL,
                                        );
                                        $this->m_passager->update($rew->code_passager, $rew->code_ticket, $plarray);
                                        
                                    }
                                    $cp = $dpclient;
                                    $d = $this->input->post('bondepsiege');

                                    $results = $this->db->query("SELECT * FROM tampon_siege t WHERE t.codepro = '$cp' AND t.numsieg = '$d'")->row();
                                            
                                    $delarray = array(
                                        'codepro' => $dpclient,
                                        'numsieg' => $this->input->post('bondepsiege'),
                                    );
                                    $this->_tampon_siege_del_row($results);
                                    
                                redirect('Historique_Passagers/print_conf/'.$this->session->company->ekey .'/'.$tppasconf.'/'.$tf.'/'.$h.'/'.$gid.'/'.$iduser.'/'.$sgid);
                        }

                        else
                        {
                            redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
                        }
                    
                }
                else
                {
                    redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
                
                }
            }

            if($imprimeepson){
                
                $passecompter = $this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE FROM_UNIXTIME(p.createpas_at, '%Y-%m-%d') = '$today' AND p.idcptuser = '$iduser' AND p.code_ticket != 'R'")->row();

                
                $tppasconf = mdate("%y%m%d", now('UTC')).($passecompter->id + 1).$gid.$usen.$iduser;

                $tampo = $iduser.$usen.$gid.($passecompter->id + 1).mdate("%y%m%d", now('UTC'));

                if($this->input->post('boncodeconfirmad')!= '' AND $hrgid != '' AND $this->input->post('bondepsiege')!= '')
                {
                    $siegeoccuper = $this->db->query("SELECT * FROM passager ps WHERE ps.code_pro = '$dpclient' AND ps.num_siege_categorie = '$p_sieg'")->row();
                        
                        if($siegeoccuper == NULL ) 
                        {
                            $arraycodetampotr = array(
                                'codtampon' => $tampo,
                            );
                            $tampo = $this->m_tamponcodetr->create($arraycodetampotr);

                            $arraycodetampon = array(
                                'tamponcod' => $tppasconf,
                                'tamponcodtr' => $tampo,
                            );
                            $tampon = $this->m_tamponcode->create($arraycodetampon);

                            $passagerarray = array(
                                'code_passager' => $tppasconf,
                                'code_ticket' => $this->input->post('codedepasbon'),
                                'idcptuser' => $iduser,
                                'id_client_pass' => $this->input->post('clientidbon'),
                                'code_pro' => $dpclient,
                                'departclient_idgare' => $hrgid,
                                'num_siege_categorie' => $this->input->post('bondepsiege'),
                                'num_cat' => $this->input->post('numcatebon'),
                                'quart' => $this->input->post('bonquartconfirm'),
                                'statut_confirme' => 'confirm',
                                'createpas_at' => now('UTC'),
                                'datep_create' => mdate("%Y/%m/%d", now('UTC')),
                            );
                            $passrid = $this->m_passager->create($passagerarray);

                            $uparraybon = array(
                                'confbon' => 1,
                            );
                            $this->m_bon_millitaire->update($idbons, $idcdbons, $uparraybon);
                                
                            $h = $this->input->post('bonlignhconf');
                            
                            $dte = date('H:i', time('H:i')+3600);
                                $result = $this->db->query("SELECT p.code_passager, p.code_ticket, p.code_pro, pr.code_progr, pr.id_heur, lh.heure_identif, h.heure, pr.date_progr FROM passager p
                                    JOIN programme pr ON p.code_pro = pr.code_progr
                                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                                    JOIN heures h ON lh.heure_identif=h.id_heure
                                    WHERE h.heure <= '$dte' AND pr.date_progr = '$today' AND p.code_ticket = 'R'")->result();
                    
                                    foreach ($result as $rew) {
                                        $plarray = array(
                                            'num_siege_categorie' => NULL,
                                            'prixvente' => NULL,
                                            'num_cat' => NULL,
                                        );
                                        $this->m_passager->update($rew->code_passager, $rew->code_ticket, $plarray);
                                        
                                    }
                                    $cp = $dpclient;
                                    $d = $this->input->post('bondepsiege');

                                    $results = $this->db->query("SELECT * FROM tampon_siege t WHERE t.codepro = '$cp' AND t.numsieg = '$d'")->row();
                                            
                                    $delarray = array(
                                        'codepro' => $dpclient,
                                        'numsieg' => $this->input->post('bondepsiege'),
                                    );
                                    $this->_tampon_siege_del_row($results);
                                    
                                redirect('Historique_Passagers/printep_conf/' . $this->session->company->ekey . '/' . $tppasconf.'/'.$tf. '/' . $h.'/'.$gid.'/'. $iduser.'/'. $sgid);
                        }

                        else
                        {
                            redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
                        }
                    
                }
                else
                {
                    redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
                }

            } 
        }

        //confirmation carte de voyage

        public function carteconfirme($ckey)
        {
            $this->company = $this->m_entreprises->get_key($ckey);
            
            $imprimeordinaire = $this->input->post('ordinaire');
            $imprimeepson = $this->input->post('epson');
            
                $cdegid = strpos($this->input->post('cartedepargare'), '/');
                $lhgid = substr($this->input->post('cartedepargare'), 0, $cdegid);
                $hrgid = substr($this->input->post('cartedepargare'), $cdegid + 1, strlen($this->input->post('cartedepargare')));

                $cdptfb = strpos($this->input->post('carteadheuredep'), '/');
                $dpclient = substr($this->input->post('carteadheuredep'), 0, $cdptfb);

                $tf = substr($this->input->post('carteadheuredep'), $cdptfb + 1, strlen($this->input->post('carteadheuredep')));

                $p_sieg = $this->input->post('cartedepsiege');

                $idbons = $this->input->post('cartecodeconfir');
                
                $idcdbons = $this->input->post('cartecodes');

                $usen =substr($this->session->agent->username, 0, 1);
                
                $today = mdate("%Y-%m-%d", now('UTC'));
                
                $gid = $this->input->post('cartegareconnect');
                $iduser = $this->input->post('carteuserconnected');
                $sgid = $this->input->post('cartesousgareconnect');
                $idcmpt = $this->input->post('cartecompconnected');
                $comptidct = $this->input->post('cartecompt');
                
                $avant = $this->input->post('creditcarte');

                $debit = $avant + $this->input->post('creditcarte');

            if($imprimeordinaire)
            {
                
                
                $passecompter = $this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE p.datep_create = '$today' AND p.idcptuser = '$iduser' AND p.code_ticket != 'R'")->row();

                
                $tppasconf = mdate("%y%m%d", now('UTC')).($passecompter->id + 1).$gid.$usen.$iduser;

                $tampo = $iduser.$usen.$gid.($passecompter->id + 1).mdate("%y%m%d", now('UTC'));

                if($this->input->post('cartecodeconfirmad')!= '' AND $hrgid != '' AND $this->input->post('cartedepsiege')!= '')
                {
                    $siegeoccuper = $this->db->query("SELECT * FROM passager ps WHERE ps.code_pro = '$dpclient' AND ps.num_siege_categorie = '$p_sieg'")->row();
                        
                        if($siegeoccuper == NULL ) 
                        {
                            $arraycodetampotr = array(
                                'codtampon' => $tampo,
                            );
                            $tampo = $this->m_tamponcodetr->create($arraycodetampotr);

                            $arraycodetampon = array(
                                'tamponcod' => $tppasconf,
                                'tamponcodtr' => $tampo,
                            );
                            $tampon = $this->m_tamponcode->create($arraycodetampon);

                            $passagerarray = array(
                                'code_passager' => $tppasconf,
                                'code_ticket' => $this->input->post('codedepascarte'),
                                'idcptuser' => $iduser,
                                'id_client_pass' => $this->input->post('clientidcarte'),
                                'code_pro' => $dpclient,
                                'departclient_idgare' => $hrgid,
                                'num_siege_categorie' => $this->input->post('cartedepsiege'),
                                'num_cat' => $this->input->post('numcatecarte'),
                                'quart' => $this->input->post('cartequartconfirm'),
                                'statut_confirme' => 'confirm',
                                'createpas_at' => now('UTC'),
                                'datep_create' => mdate("%Y/%m/%d", now('UTC')),
                            );
                            $passrid = $this->m_passager->create($passagerarray);
                            

                            if($passrid != FALSE)
                            {

                                $arraycpt = array(
                                    'debitecompte' => $debit,
                                );

                                $this->m_compte_credite->upadte($comptidct, $arraycpt);
                            }
                            
                            $h=$this->input->post('cartelignhconf');
                            
                            $dte = date('H:i', time('H:i')+3600);
                                $result = $this->db->query("SELECT p.code_passager, p.code_ticket, p.code_pro, pr.code_progr, pr.id_heur, lh.heure_identif, h.heure, pr.date_progr FROM passager p
                                    JOIN programme pr ON p.code_pro = pr.code_progr
                                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                                    JOIN heures h ON lh.heure_identif=h.id_heure
                                    WHERE h.heure <= '$dte' AND pr.date_progr = '$today' AND p.code_ticket = 'R'")->result();
                    
                                    foreach ($result as $rew) {
                                        $plarray = array(
                                            'num_siege_categorie' => NULL,
                                            'prixvente' => NULL,
                                            'num_cat' => NULL,
                                        );
                                        $this->m_passager->update($rew->code_passager, $rew->code_ticket, $plarray);
                                        
                                    }
                                    $cp = $dpclient;
                                    $d = $this->input->post('cartedepsiege');

                                    $results = $this->db->query("SELECT * FROM tampon_siege t WHERE t.codepro = '$cp' AND t.numsieg = '$d'")->row();
                                            
                                    $delarray = array(
                                        'codepro' => $dpclient,
                                        'numsieg' => $this->input->post('cartedepsiege'),
                                    );
                                    $this->_tampon_siege_del_row($results);
                                    
                                redirect('Historique_Passagers/print_conf/'.$this->session->company->ekey .'/'.$tppasconf.'/'.$tf.'/'.$h.'/'.$gid.'/'.$iduser.'/'.$sgid);
                        }

                        else
                        {
                            redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
                        }
                    
                }
                else
                {
                    redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
                
                }
            }

            if($imprimeepson){
                
                $passecompter = $this->db->query("SELECT COUNT(code_passager) AS id FROM passager p WHERE p.datep_create = '$today' AND p.idcptuser = '$iduser' AND p.code_ticket != 'R'")->row();

                
                $tppasconf = mdate("%y%m%d", now('UTC')).($passecompter->id + 1).$gid.$usen.$iduser;

                $tampo = $iduser.$usen.$gid.($passecompter->id + 1).mdate("%y%m%d", now('UTC'));

                if($this->input->post('cartecodeconfirmad')!= '' AND $hrgid != '' AND $this->input->post('cartedepsiege')!= '')
                {
                    $siegeoccuper = $this->db->query("SELECT * FROM passager ps WHERE ps.code_pro = '$dpclient' AND ps.num_siege_categorie = '$p_sieg'")->row();
                        
                        if($siegeoccuper == NULL ) 
                        {
                            $arraycodetampotr = array(
                                'codtampon' => $tampo,
                            );
                            $tampo = $this->m_tamponcodetr->create($arraycodetampotr);

                            $arraycodetampon = array(
                                'tamponcod' => $tppasconf,
                                'tamponcodtr' => $tampo,
                            );
                            $tampon = $this->m_tamponcode->create($arraycodetampon);

                            $passagerarray = array(
                                'code_passager' => $tppasconf,
                                'code_ticket' => $this->input->post('codedepascarte'),
                                'idcptuser' => $iduser,
                                'id_client_pass' => $this->input->post('clientidcarte'),
                                'code_pro' => $dpclient,
                                'departclient_idgare' => $hrgid,
                                'num_siege_categorie' => $this->input->post('cartedepsiege'),
                                'num_cat' => $this->input->post('numcatecarte'),
                                'quart' => $this->input->post('cartequartconfirm'),
                                'statut_confirme' => 'confirmcarte',
                                'createpas_at' => now('UTC'),
                                'datep_create' => mdate("%Y/%m/%d", now('UTC')),
                            );
                            $passrid = $this->m_passager->create($passagerarray);
                                

                            if($passrid != FALSE){

                                $arraycpt = array(
                                    'debitecompte' => $debit,
                                );

                                $this->m_compte_credite->upadte($comptidct, $arraycpt);
                            }

                            $h = $this->input->post('cartelignhconf');
                            
                            $dte = date('H:i', time('H:i')+3600);
                                $result = $this->db->query("SELECT p.code_passager, p.code_ticket, p.code_pro, pr.code_progr, pr.id_heur, lh.heure_identif, h.heure, pr.date_progr FROM passager p
                                    JOIN programme pr ON p.code_pro = pr.code_progr
                                    JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                                    JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                                    JOIN heures h ON lh.heure_identif=h.id_heure
                                    WHERE h.heure <= '$dte' AND pr.date_progr = '$today' AND p.code_ticket = 'R'")->result();
                    
                                    foreach ($result as $rew) {
                                        $plarray = array(
                                            'num_siege_categorie' => NULL,
                                            'prixvente' => NULL,
                                            'num_cat' => NULL,
                                        );
                                        $this->m_passager->update($rew->code_passager, $rew->code_ticket, $plarray);
                                        
                                    }
                                    $cp = $dpclient;
                                    $d = $this->input->post('cartedepsiege');

                                    $results = $this->db->query("SELECT * FROM tampon_siege t WHERE t.codepro = '$cp' AND t.numsieg = '$d'")->row();
                                            
                                    $delarray = array(
                                        'codepro' => $dpclient,
                                        'numsieg' => $this->input->post('cartedepsiege'),
                                    );
                                    $this->_tampon_siege_del_row($results);
                                    
                                redirect('Historique_Passagers/printep_conf/' . $this->session->company->ekey . '/' . $tppasconf.'/'.$tf. '/' . $h.'/'.$gid.'/'. $iduser.'/'. $sgid);
                        }

                        else
                        {
                            redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
                        }
                    
                }
                else
                {
                    redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduser.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
                }

            }
              
        }

        public function edit($ckey, $code_id, $tf, $h, $g, $idus, $sg)
        {
            
            $this->company = $this->m_entreprises->get_key($ckey);
            $bus_stop = $this->m_sousgare->sget($this->company->ekey, $g, $sg);
                    $this->property['bus_stop'] = $bus_stop;

                $conex = $this->_roleattribut_guard_bind($idus, $this->company->ekey, $g);

                $this->property['conex'] = $conex;
            
            $this->passagers = $this->m_passager->passeconfirme($this->company->ekey, $code_id, $tf, $h, $g);
            $this->property['item'] = $this->passagers;
            $this->property['pagetitle'] .= " <strong class='text-warning'>{$this->company->nom_entreprise}</strong>";
            $this->layout->view('_tickets/edition', $this->property);
        }

        public function edittr($ckey, $code_id, $tf, $h, $g, $idus, $sg, $gtr)
        {
            
            $this->company = $this->m_entreprises->get_key($ckey);
            $bus_stop = $this->m_sousgare->sget($this->company->ekey, $g, $sg);
                    $this->property['bus_stop'] = $bus_stop;

                $conex = $this->_roleattribut_guard_bind($idus, $this->company->ekey, $g);

                $this->property['conex'] = $conex;
            
            $this->passagers = $this->m_passager->passeconfirme($this->company->ekey, $code_id, $tf, $h, $gtr);
            $this->property['item'] = $this->passagers;
            $this->property['pagetitle'] .= " <strong class='text-warning'>{$this->company->nom_entreprise}</strong>";
            $this->layout->view('_tickets/edition', $this->property);
        }
        public function annule($ckey, $uid, $id, $gd, $sg, $statut)
        {
            if (!isset($this->session->agent->userole) || (string) $this->session->agent->userole !== '1') {
                redirect('confirmation/voirbagage/' . $this->session->company->ekey . '/' . $uid . '/' . $gd . '/' . $sg);
                return;
            }
            $this->m_entreprises->get_key($ckey);
            $this->m_bagage->supprimer_facturation($id);
            $this->property['UPDATE_SUCCESS'] = TRUE;
            return $this->_retour_liste_bagage_facture($ckey, $uid, $gd, $sg);
        }

        public function annulenf($ckey, $uid, $id, $gd, $sg, $statut)
        {
            $company = $this->m_entreprises->get_key($ckey);

                    if($statut == 1){

                        $statnf = 0;
                    }
                    else{

                        $statnf = 1;
                    }
                    $upbag = array(
                        'annulebag' => $statnf,
                    );
                    
                    $this->m_bagage->update($id, $upbag);

                    $this->property['UPDATE_SUCCESS'] = TRUE;

            redirect('confirmation/voirbagagesuivi/'.$this->session->company->ekey.'/'.$uid.'/'.$gd.'/'.$sg);         
        }

        public function updateprix($ckey, $uid, $gd, $sg, $cd)
        {
            if (!isset($this->session->agent->userole) || (string) $this->session->agent->userole !== '1') {
                redirect('confirmation/voirbagage/' . $this->session->company->ekey . '/' . $uid . '/' . $gd . '/' . $sg);
                return;
            }
            $this->m_entreprises->get_key($ckey);
            $row = $this->db->where('id_bagage', $cd)->get('bagages')->row();
            if ($row) {
                $date = trim((string) $this->input->post('datebagage'));
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                    $date = $row->date_create;
                }
                $this->m_bagage->update($cd, array(
                    'codebag' => trim((string) $this->input->post('codebag')),
                    'contactexpedi' => trim((string) $this->input->post('contactexpedi')),
                    'typebagages' => trim((string) $this->input->post('typebagages')),
                    'nombrebagage' => (int) $this->input->post('nombrebagage'),
                    'contenubagage' => substr(trim((string) $this->input->post('contenubagage')), 0, 128),
                    'valeurbagage' => (double) $this->input->post('valeurbagage'),
                    'prix_bagage' => (double) $this->input->post('prixbagage'),
                    'quartarr_bg' => trim((string) $this->input->post('quartarr_bg')),
                    'date_create' => $date,
                ));
                $clientId = (int) $this->input->post('clientbag');
                if ($clientId > 0 && $clientId === (int) $row->clientbag) {
                    $this->db->where('id_client', $clientId)->update('client', array(
                        'nom_client' => trim((string) $this->input->post('nom_client')),
                        'prenom_client' => trim((string) $this->input->post('prenom_client')),
                        'contact_client' => trim((string) $this->input->post('contact_client')),
                    ));
                }
            }
            $this->property['UPDATE_SUCCESS'] = TRUE;
            return $this->_retour_liste_bagage_facture($ckey, $uid, $gd, $sg);
        }

        public function updateprixf($ckey, $uid, $gd, $sg, $cd)
        {
            $company = $this->m_entreprises->get_key($ckey);

                    
                    $upbag = array(
                        'prix_bagage' => $this->input->post('prixbagage'),
                    );
                    
                    $this->m_bagage->update($cd, $upbag);

                    $this->property['UPDATE_SUCCESS'] = TRUE;

            redirect('confirmation/voirbagagesuivi/'.$this->session->company->ekey.'/'.$uid.'/'.$gd.'/'.$sg);         
        }

        public function annulesv($ckey, $uid, $id, $gd, $sg, $statut)
        {
            $company = $this->m_entreprises->get_key($ckey);

                    if($statut == 1){

                        $statsv = 0;
                    }
                    else{

                        $statsv = 1;
                    }
                    $upbag = array(
                        'annulebag' => $statsv,
                    );
                    
                    $this->m_bagage->update($id, $upbag);

                    $this->property['UPDATE_SUCCESS'] = TRUE;

            redirect('confirmation/voirbagagesuivi/'.$this->session->company->ekey.'/'.$uid.'/'.$gd.'/'.$sg);         
        }

        public function annulbagesc($ckey, $uid, $id, $gd, $sg, $statut)
        {
            $company = $this->m_entreprises->get_key($ckey);

                    if($statut == 0){

                        $stat = 1;
                    }
                    else
                    {

                        $stat = 0;
                    }
                    $upbagesc = array(
                        'annulebagesc' => $stat,
                    );
                    
                    $this->m_bagageesc->update($id, $upbagesc);

                    $this->property['UPDATE_SUCCESS'] = TRUE;

            redirect('confirmation/voirbagageescales/'.$this->session->company->ekey.'/'.$uid.'/'.$gd.'/'.$sg);         
        }

        public function updateprixesc($ckey, $uid, $gd, $sg, $cd)
        {
            $company = $this->m_entreprises->get_key($ckey);

                    
                    $upbagg = array(
                        'prix_bagageesc' => $this->input->post('prixbagageesc'),
                    );
                    
                    $this->m_bagage->update($cd, $upbagg);

                    $this->property['UPDATE_SUCCESS'] = TRUE;

            redirect('confirmation/voirbagageescales/'.$this->session->company->ekey.'/'.$uid.'/'.$gd.'/'.$sg);         
        }

        public function addenvois($ckey)
        {
            $company = $this->m_entreprises->get_key($ckey);
            
            $gid = $this->input->post('gareconnectmobg');
            $sgid = $this->input->post('sousgareconnectmobg');
            $idcmpt = $this->input->post('compconnectedmobg');
            $iduse = roleattribut_guard_post_hint($company->ekey, 'gareconnectmobg', 'userconnectedmobg');

            $seance = $this->input->post('numbg');
            $prg = $this->input->post('progbg');
            $g = $this->input->post('garesbg');
            $s = $this->input->post('sousgarebg');
            $ty = $this->input->post('typebg');
            $cn = $this->input->post('contenubg');
            $nb = $this->input->post('nombreenvoi');
            $st = $this->input->post('statutbg');
            
                for($i=0; $i<count($seance); $i++)
                {
                        $argupgabup = array(
                            'envoibag' => 1,
                        );

                        
                    if ($this->m_bagage->update($seance[$i], $argupgabup) != FALSE)
                    {
                        $this->property['INSERT_SUCCESS'] = TRUE;
                   
                        $arsaypratbg[$i] = array(
                            'identbagas' => $seance[$i],
                            'idoperabagageenv' => $iduse,
                            'progidbagageenv' => $prg[$i],
                            'idgarebagenv' => $g[$i],
                            'idsgarebagenv' => $s[$i],
                            'typebagagesenv' => $ty[$i],
                            'nombrebagageenv' => $nb[$i],
                            'contenubagageenv' => $cn[$i],
                            'date_createenv' => mdate("%Y/%m/%d", now('UTC')),
                        );
                        $upbg = $this->m_envoibagages->create($seance[$i], $arsaypratbg[$i]);
                    }
                }
              
                redirect('confirmation/bordereaubagages/'.$this->session->company->ekey.'/'.$iduse.'/'.$gid.'/'.$sgid);
            
        }

        public function enregbagages($ckey)
        {
            $company = $this->m_entreprises->get_key($ckey);
            
            $gid = $this->input->post('gareattribuers');
            $sgid = $this->input->post('sousgareconnects');
            $idcmpt = $this->input->post('usernamess');
            $iduse = $this->input->post('usernameconects');

            $idbg = $this->input->post('idbag');
            $nbev = $this->input->post('nombreenvo');
            $ini = $this->input->post('nombrebgsuivi');

            $progbg = strpos($this->input->post('courdeptprograsuivi'), '/');
            $progbg1 = substr($this->input->post('courdeptprograsuivi'), 0, $progbg);

            $progbg2 = substr($this->input->post('courdeptprograsuivi'), $progbg + 1, strlen($this->input->post('courdeptprograsuivi')));

                if($nbev === '' OR $nbev === '0' OR $nbev === '-1'){

                    edirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduse.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));

                }else
                {

                    $argupgabup = array(
                        'envoibag' => 1,
                    );
                    
                    $this->m_bagage->update($idbg, $argupgabup);

                    $compt = $this->db->query("SELECT SUM(nombrebagageenv) AS nu FROM envoibagages WHERE identbagas = $idbg")->row();
                        
                    if ($compt === NULL)
                    {
                   
                        $arsaypratbg = array(
                            'identbagas' => $this->input->post('idbag'),
                            'idoperabagageenv' => $iduse,
                            'progidbagageenv' => $progbg1,
                            'idgarebagenv' => $this->input->post('gddeptsuivi'),
                            'idsgarebagenv' => $this->input->post('sousgddeptsuivi'),
                            'typebagagesenv' => $this->input->post('typbag'),
                            'nombrebagageenv' => $this->input->post('nombreenvo'),
                            'contenubagageenv' => $this->input->post('contenubgsuivi'),
                            'gidarrbagenv' => $this->input->post('garbag'),
                            'date_createenv' => mdate("%Y/%m/%d", now('UTC')),
                        );

                        $this->m_envoibagages->create($arsaypratbg);
                        redirect('confirmation/bordereaubagages/'.$this->session->company->ekey.'/'.$iduse.'/'.$gid.'/'.$sgid);
                    }
                    else
                    {
                        if($ini === $compt->nu)
                        {
                            //message de retour tout les bagages ont deja ete enregistrer
                            redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduse.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
                        }
                        if($ini > $compt->nu)
                        {

                            $arsaypratbg = array(
                                'identbagas' => $this->input->post('idbag'),
                                'idoperabagageenv' => $iduse,
                                'progidbagageenv' => $progbg1,
                                'idgarebagenv' => $this->input->post('gddeptsuivi'),
                                'idsgarebagenv' => $this->input->post('sousgddeptsuivi'),
                                'typebagagesenv' => $this->input->post('typbag'),
                                'nombrebagageenv' => $this->input->post('nombreenvo'),
                                'contenubagageenv' => $this->input->post('contenubgsuivi'),
                                'gidarrbagenv' => $this->input->post('garbag'),
                                'date_createenv' => mdate("%Y/%m/%d", now('UTC')),
                            );

                            $this->m_envoibagages->create($arsaypratbg);

                            redirect('confirmation/bordereaubagages/'.$this->session->company->ekey.'/'.$iduse.'/'.$gid.'/'.$sgid);
                        }
                    }
                }    
        }

        public function senregbagages($ckey)
        {
            $company = $this->m_entreprises->get_key($ckey);
            
            $gid = $this->input->post('gareattribuers');
            $sgid = $this->input->post('sousgareconnects');
            $idcmpt = $this->input->post('usernamess');
            $iduse = $this->input->post('usernameconects');

            $idbg = $this->input->post('sidbag');
            $nbev = $this->input->post('snombreenvo');
            $ini = $this->input->post('snombrebgsuivi');

            $lignebg = strpos($this->input->post('sdeptscourlignesuivi'), '/');
            
            $lignebg1 = substr($this->input->post('sdeptscourlignesuivi'), 0, $lignebg);

            $lignebg2 = substr($this->input->post('sdeptscourlignesuivi'), $lignebg + 1, strlen($this->input->post('sdeptscourlignesuivi')));

            $slignebg1 = strpos($lignebg1, '-');
            
            $slignebag1  = substr($lignebg1, 0, $slignebg1);

            $slignebg2 = substr($lignebg1, $slignebg1 + 1, strlen($lignebg1));


            $progbg = strpos($this->input->post('scourdeptprograsuivi'), '/');
            
            $progbg1 = substr($this->input->post('scourdeptprograsuivi'), 0, $progbg);

            $progbg2 = substr($this->input->post('scourdeptprograsuivi'), $progbg + 1, strlen($this->input->post('scourdeptprograsuivi')));

            $sprogbg = strpos($progbg2, '/');
            
            $sprogbg1  = substr($progbg2, 0, $sprogbg);

            $sprogbg2 = substr($progbg2, $sprogbg + 1, strlen($progbg2));

            $quartb3 = $this->input->post('quartierbgsuivi');

            if($quartb3 == NULL)
            {
                $sargde = '';
            }

            else
            {
                $aregidb = $this->db->query("SELECT d.idgaresdest FROM gare_dest d WHERE d.code_gadest = '$slignebg2'")->row();

                $argdeb = $aregidb->idgaresdest;

                $quartb3 = $this->input->post('quartierbgsuivi');

                $sousgar_idb = $this->db->query("SELECT sg.idsousgare FROM sousgare sg WHERE sg.gareprinceid = '$argdeb'
                            AND sg.nomsousgare = '$quartb3'")->row();

                $sargdeb = $sousgar_idb->idsousgare;
            
            }
                if($idbg === '' AND $ini === '' AND $nbev === '' OR $nbev === '0' OR $nbev === '-1'){

                    redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduse.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
                }else
                {

                    $argupgabup = array(
                        'envoibag' => 1,
                    );

                    $this->m_bagage->update($idbg, $argupgabup);

                    $compt = $this->db->query("SELECT SUM(nombrebagageenv) AS nu FROM envoibagages en
                        JOIN bagages b ON en.identbagas = b.id_bagage
                        JOIN programme pr ON en.progidbagageenv = pr.code_progr
                        JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                        JOIN heures h ON lh.heure_identif = h.id_heure
                        JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                        WHERE en.identbagas = '$idbg'
                        AND lg.ident_ligne = '$sprogbg1'
                        AND pr.code_progr = '$progbg1'")->row();
                    
                    if($nbev != NULL)
                    {    
                        if ($compt === NULL)
                        {
                       
                            $arsaypratbg = array(
                                'identbagas' => $this->input->post('sidbag'),
                                'idoperabagageenv' => $iduse,
                                'progidbagageenv' => $progbg1,
                                'idgarebagenv' => $this->input->post('sgddeptsuivi'),
                                'idsgarebagenv' => $this->input->post('ssousgddeptsuivi'),
                                'sgidarrbagenv' => $sargdeb,
                                'gidarrbagenv' => $argdeb,
                                'quartarr_bgenv' => $this->input->post('quartierbgsuivi'),
                                'typebagagesenv' => $this->input->post('stypbag'),
                                'nombrebagageenv' => $this->input->post('snombreenvo'),
                                'contenubagageenv' => $this->input->post('scontenubgsuivi'),
                                'date_createenv' => mdate("%Y/%m/%d", now('UTC')),
                            );
                        
                            $this->m_envoibagages->create($arsaypratbg);


                            redirect('confirmation/bordereaubagages/'.$this->session->company->ekey.'/'.$iduse.'/'.$gid.'/'.$sgid);
                        }
                        else
                        {
                            if($ini === $compt->nu)
                            {
                                //message de retour tout les bagages ont deja ete enregistrer
                                redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduse.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
                            }
                            if($ini > $compt->nu)
                            {

                                $arsaypratbg = array(
                                    'identbagas' => $this->input->post('sidbag'),
                                    'idoperabagageenv' => $iduse,
                                    'progidbagageenv' => $progbg1,
                                    'idgarebagenv' => $gid,
                                    'idsgarebagenv' => $sgid,
                                    'sgidarrbagenv' => $sargdeb,
                                    'gidarrbagenv' => $argdeb,
                                    'quartarr_bgenv' => $this->input->post('quartierbgsuivi'),
                                    'typebagagesenv' => $this->input->post('stypbag'),
                                    'nombrebagageenv' => $this->input->post('snombreenvo'),
                                    'contenubagageenv' => $this->input->post('scontenubgsuivi'),
                                    'date_createenv' => mdate("%Y/%m/%d", now('UTC')),
                                );

                                $this->m_envoibagages->create($arsaypratbg);

                                redirect('confirmation/bordereaubagages/'.$this->session->company->ekey.'/'.$iduse.'/'.$gid.'/'.$sgid);
                            }
                        }
                    }else{
                        redirect('gares/'.$this->session->company->ekey.'/gTc/'. $gid.'/compte/'. $iduse.'/'. $sgid.'/'. mdate("%d/%m/%Y", now('UTC')));
                    }
                }

                //var_dump($quartb3, $sousgar_idb->idsousgare, $this->input->post('quartierbgsuivi'));  
        }
        
        public function validerarr($ckey, $uid, $gd, $sg)
        {
            $this->company = $this->m_entreprises->get_key($ckey);
            $bus_stop = $this->m_sousgare->get($this->company->id_entreprise, $gd, $sg);
            $this->property['bus_stop'] = $bus_stop;

            $conex = $this->_roleattribut_guard_bind($uid, $this->company->ekey, $gd);
            $this->property['conex'] = $conex;

            // Venteescal : courriers_expesc (même logique d'escale) ; sinon flux guichet classique.
            if (function_exists('role17_is_agent') && role17_is_agent()) {
                if (!isset($this->m_courrier_expedieresc)) {
                    $this->load->model('Courriers_expesc_model', 'm_courrier_expedieresc');
                }
                $arrivees = $this->m_courrier_expedieresc->getdest_lieu(
                    $this->company->ekey,
                    $gd,
                    $sg
                );
                $this->property['arriveecourriers'] = $arrivees;
                $this->property['alllignes'] = $this->m_courrier_expedieresc->lg(
                    $this->company->ekey,
                    $gd,
                    $sg
                );
            } else {
                $classiques = $this->m_courrier_expedier->getdest(
                    $this->company->ekey,
                    $gd,
                    $sg
                );
                if (!isset($this->m_courrier_expedieresc)) {
                    $this->load->model('Courriers_expesc_model', 'm_courrier_expedieresc');
                }
                $escales = $this->m_courrier_expedieresc->getdest_lieu(
                    $this->company->ekey,
                    $gd,
                    $sg
                );
                $this->property['arriveecourriers'] = array_merge(
                    is_array($classiques) ? $classiques : array(),
                    is_array($escales) ? $escales : array()
                );
                $this->property['alllignes'] = $this->m_courrier_expedier->lg(
                    $this->company->ekey,
                    $gd,
                    $sg
                );
            }

            $this->property['codegaexps'] = $this->m_gare_depart->getgbiss($this->company->id_entreprise);
            $this->property['lignesheure'] = $this->m_ligne_heure->get($this->company->id_entreprise, $gd);
            $this->property['lignes'] = $this->m_lignes->get($this->company->id_entreprise, $gd);
            $this->property['garedeparts'] = $this->m_sousgare->getes($this->company->ekey, $gd, $sg);
            $this->property['compagnies'] = $this->m_compagnies->get();
            $this->property['heures'] = $this->m_heure->get();
            $this->_role17_apply_escale_ops($uid, $gd);
            $this->property['pagetitle'] .= "•{$bus_stop->garenom}•&nbsp;{$bus_stop->nomsousgare}&nbsp;•COURRIERS ARRIVES • <strong>{$this->company->nom_entreprise}</strong>";
            return $this->layout->view('_tickets/arrcours', $this->property);
        }

        /**
         * Alias historique / toolbar admin : même écran que validerarr (escale si rôle 17).
         */
        public function validerarresc($ckey, $uid, $gd, $sg)
        {
            return $this->validerarr($ckey, $uid, $gd, $sg);
        }

        public function updatedrecept($ckey)
        {
            $this->company = $this->m_entreprises->get_key($ckey);
            $iduser = $this->input->post('userconnect');
            $sgid = $this->input->post('sousgareconnect');
            $idcmpt = $this->input->post('compconnected');
            $gid = $this->input->post('gareattribuer');
            $iddest = $this->input->post('identdest');
            $idcl = $this->input->post('destclients');
            $idpers = $this->input->post('perdestclients');
            $typeperso = $this->input->post('persoclients');
            $rcept = $this->input->post('identdest');
            $idclt = $this->input->post('receptidentifedcl');
            $ct = $this->input->post('receptidentifedclct');
            $tpp = $this->input->post('receptidentifedclcttype');
            $ctdet = $this->input->post('contact_dest');

            if(($ctdet) === ($ct)){
 
                $argcl = array(
                    'type_client' => $tpp,
                    'nom_client' => $this->input->post('nomdest'),
                    'prenom_client' => $this->input->post('prenomdest'),
                    'contact_client' => $this->input->post('contact_dest'),
                    'num_CNIB' => $this->input->post('destcnib'),
                    'date_delivre' => $this->input->post('date_cnibdest'),
                    'lieu_delivre' => $this->input->post('destlieu_cnib'),
                    'datedoc' => mdate("%Y/%m/%d", now('UTC')),
                    );

                    $this->m_client->update($idcl, $argcl);
                    
                    $argd = array(
                        'client_recept' => $idcl,
                        'datedereception' => $this->input->post('date_reception'),
                        'datetimerecept' => mdate("%Y-%m-%d %H:%i:%s", now('UTC')),
                    );
                    
                $dest = $this->m_recepteur->update($iddest, $argd);
                    $this->property['UPDATE_SUCCESS'] = TRUE;
                
                redirect('confirmation/validerarr/'.$this->session->company->ekey.'/'.$iduser.'/'.$gid.'/'.$sgid);
            }

            else
            {  
                $argcl = array(
                    'type_client' => 'Adulte',
                    'nom_client' => $this->input->post('nomdest'),
                    'prenom_client' => $this->input->post('prenomdest'),
                    'contact_client' => $this->input->post('contact_dest'),
                    'num_CNIB' => $this->input->post('destcnib'),
                    'date_delivre' => $this->input->post('date_cnibdest'),
                    'lieu_delivre' => $this->input->post('destlieu_cnib'),
                    'datedoc' => mdate("%Y/%m/%d", now('UTC')),
                );

                $idclcr = $this->m_client->create($argcl);

                $argd = array(
                    'client_recept' => $idclcr,
                    'datedereception' => $this->input->post('date_reception'),
                    'datetimerecept' => mdate("%Y-%m-%d %H:%i:%s", now('UTC')),
                );
                
                $dest = $this->m_recepteur->update($iddest, $argd);
                
                $this->property['UPDATE_SUCCESS'] = TRUE;
            
                redirect('confirmation/validerarr/'.$this->session->company->ekey.'/'.$iduser.'/'.$gid.'/'.$sgid);
            }     
        }
        public function updatedreceptperso($ckey)
        {
            $this->company = $this->m_entreprises->get_key($ckey);
            $iduser = $this->input->post('userconnect');
            $sgid = $this->input->post('sousgareconnect');
            $idcmpt = $this->input->post('compconnected');
            $gid = $this->input->post('gareattribuer');
            $iddest = $this->input->post('identdestperso');
            $idpers = $this->input->post('perdestclientsperso');

                $argd = array(
                    'persorecep' => $idpers,
                    'datedereception' => $this->input->post('date_receptionperso'),
                    'datetimerecept' => mdate("%Y-%m-%d %H:%i:%s", now('UTC')),
                );
                
                $dest = $this->m_recepteur->update($iddest, $argd);

                $this->property['UPDATE_SUCCESS'] = TRUE;
            
            redirect('confirmation/validerarr/'.$this->session->company->ekey.'/'.$iduser.'/'.$gid.'/'.$sgid);
        }

        public function arriv($ckey, $id, $idn, $idp, $statut, $gidexp, $usct, $idsg, $typ = FALSE)
        {
            $company = $this->m_entreprises->get_key($ckey);

                    if($statut == 0){
                        $stat = 1;
                    }
                    else
                    {
                        $stat = 0;
                    }

                    $up = array(
                        'is_validcour' => $stat,
                        'datevalider' => mdate("%Y/%m/%d", now('UTC')),
                    );
                    
                    
                    $this->m_courrier_expedier->update($id, $idn, $idp, $up);
                    if ($this->db->affected_rows() < 1) {
                        if (!isset($this->m_courrier_expedieresc)) {
                            $this->load->model('Courriers_expesc_model', 'm_courrier_expedieresc');
                        }
                        $this->m_courrier_expedieresc->update($id, $idn, $idp, array(
                            'is_validcouresc' => $stat,
                        ));
                    }
                   
            redirect('confirmation/validerarr/'.$this->session->company->ekey.'/'.$usct.'/'.$gidexp.'/'.$idsg);
        }

        public function updateprixesce($ckey, $cdcr, $numcr, $dpcour)
        {
            $company = $this->m_entreprises->get_key($ckey);
            
            $iduser = $this->input->post('user_names');
            $sgid = $this->input->post('sousgareconnect');
            $gid = $this->input->post('gareattribuer');
            
                $arrayrexprix = array(
                    
                    'prixcolisesc' => $this->input->post('prixcoliesc'),
                );
                        
            $this->m_courrier_expedieresc->update($cdcr, $numcr, $dpcour, $arrayrexprix);

            redirect('confirmation/voircourrierescal/' . $this->session->company->ekey.'/'.$iduser.'/'.$gid.'/'.$sgid);
        }

        /**
         * Sens retour à confirmer : inverse l’OD aller par NOM de gare / ligne
         * (ex. aller MANGA→OUAGA ⇒ confirmer OUAGA→MANGA).
         * Ne pas résoudre la destination par code ou id_ville seul : Guiba et Manga
         * partagent la même ville → bug « escale » à la place du terminus.
         *
         * @return array{ville_confirm:int,gaexp_lg:string,gadest_lg:string,nom_ligne:string,ident_ligne:string,nom_ligne_aller:string,gaexp_aller:string,gadest_aller:string}
         */
        protected function _confirm_sens_retour_od($row, $gareAgent)
        {
            if (!isset($this->m_programme)) {
                $this->load->model('Programme_model', 'm_programme');
            }
            $stripEx = $this->m_programme->sql_strip_cie_suffix('ex.nom_gaep');
            $stripGa = $this->m_programme->sql_strip_cie_suffix('ga.nom_gadest');
            $stripExA = $this->m_programme->sql_strip_cie_suffix('exA.nom_gaep');
            $stripGaA = $this->m_programme->sql_strip_cie_suffix('gaA.nom_gadest');
            $stripExR = $this->m_programme->sql_strip_cie_suffix('exR.nom_gaep');
            $stripGaR = $this->m_programme->sql_strip_cie_suffix('gaR.nom_gadest');
            $stripEx0 = $this->m_programme->sql_strip_cie_suffix('ex0.nom_gaep');
            $stripExL = $this->m_programme->sql_strip_cie_suffix('exL.nom_gaep');
            $stripLg = $this->m_programme->sql_strip_cie_suffix('lg.nom_ligne');

            $gaAller = trim((string) (isset($row->gaexp_lg) ? $row->gaexp_lg : ''));
            $gdAller = trim((string) (isset($row->gadest_lg) ? $row->gadest_lg : ''));
            $nomAller = trim((string) (isset($row->nom_ligne) ? $row->nom_ligne : ''));
            if ($nomAller === '' && !empty($row->np_nom_ligne)) {
                $nomAller = trim((string) $row->np_nom_ligne);
            }
            $identAller = trim((string) (isset($row->ident_ligne) ? $row->ident_ligne : ''));
            if ($identAller === '' && !empty($row->id_ligne_pass)) {
                $identAller = trim((string) $row->id_ligne_pass);
            }
            $villeConfirm = isset($row->ville_dest_retour) ? (int) $row->ville_dest_retour : 0;
            $compPrefer = isset($row->id_compaga) ? trim((string) $row->id_compaga) : '';

            $gareAgent = trim((string) $gareAgent);
            $gaRetour = $gareAgent;
            // Sans gare agent : gare_exp dont le NOM = nom de la dest aller (pas id_ville).
            if ($gaRetour === '' && $gdAller !== '') {
                $ex = $this->db->query(
                    "SELECT ex.code_gaexp
                     FROM gare_exp ex
                     JOIN gare_dest ga ON ga.code_gadest = ?
                     WHERE {$stripEx} = {$stripGa}
                     ORDER BY ex.code_gaexp ASC
                     LIMIT 1",
                    array($gdAller)
                )->row();
                if ($ex) {
                    $gaRetour = trim((string) $ex->code_gaexp);
                }
            }

            $nomRetour = '';
            if ($nomAller !== '' && strpos($nomAller, '-') !== false) {
                $parts = explode('-', $nomAller);
                if (count($parts) >= 2) {
                    $nomRetour = trim($parts[count($parts) - 1]) . '-' . trim($parts[0]);
                }
            }
            $nomRetourBase = $nomRetour;
            if ($nomRetourBase !== '') {
                $tmp = preg_replace('/_(VIP|CMT|ORD|EXPRESS|STD|CMTSD|VIPSD)$/i', '', $nomRetourBase);
                if (is_string($tmp) && $tmp !== '') {
                    $nomRetourBase = $tmp;
                }
            }

            // 1) Ligne inverse par NOM de ligne (MANGA-OUAGA → OUAGA-MANGA).
            $gdRetour = '';
            $ident = '';
            $lgInv = null;
            if ($nomRetourBase !== '') {
                $lgInv = $this->db->query(
                    "SELECT lg.ident_ligne, lg.nom_ligne, lg.gaexp_lg, lg.gadest_lg
                     FROM lignes lg
                     JOIN gare_exp exL ON exL.code_gaexp = lg.gaexp_lg
                     LEFT JOIN gare_exp ex0 ON ex0.code_gaexp = ?
                     WHERE {$stripLg} = ?
                       AND IFNULL(lg.actif_lg, 1) = 1
                     ORDER BY
                       CASE WHEN ? <> '' AND ex0.code_gaexp IS NOT NULL
                         AND {$stripEx0} = {$stripExL} THEN 0 ELSE 1 END ASC,
                       (INSTR(UPPER(lg.nom_ligne), 'ESCAL') > 0) ASC,
                       CASE WHEN lg.nom_ligne = ? THEN 0 ELSE 1 END ASC,
                       lg.ident_ligne ASC
                     LIMIT 1",
                    array($gaRetour, strtoupper($nomRetourBase), $gaRetour, $nomRetour)
                )->row();
            }

            // 2) Miroir par NOM de gares (dest aller = dép. retour, dép. aller = dest retour).
            if (!$lgInv && $gaAller !== '' && $gdAller !== '') {
                $lgInv = $this->db->query(
                    "SELECT lg.ident_ligne, lg.nom_ligne, lg.gaexp_lg, lg.gadest_lg
                     FROM lignes lg
                     JOIN gare_exp exA ON exA.code_gaexp = ?
                     JOIN gare_dest gaA ON gaA.code_gadest = ?
                     JOIN gare_exp exR ON exR.code_gaexp = lg.gaexp_lg
                     JOIN gare_dest gaR ON gaR.code_gadest = lg.gadest_lg
                     LEFT JOIN gare_exp ex0 ON ex0.code_gaexp = ?
                     WHERE {$stripExR} = {$stripGaA}
                       AND {$stripGaR} = {$stripExA}
                       AND IFNULL(lg.actif_lg, 1) = 1
                     ORDER BY
                       CASE WHEN ? <> '' AND ex0.code_gaexp IS NOT NULL
                         AND {$stripEx0} = {$stripExR} THEN 0 ELSE 1 END ASC,
                       CASE WHEN ? <> '' AND {$stripLg} = ? THEN 0 ELSE 1 END ASC,
                       (INSTR(UPPER(lg.nom_ligne), 'ESCAL') > 0) ASC,
                       lg.ident_ligne ASC
                     LIMIT 1",
                    array(
                        $gaAller, $gdAller, $gaRetour,
                        $gaRetour,
                        $nomRetourBase !== '' ? $nomRetourBase : '',
                        strtoupper($nomRetourBase),
                    )
                )->row();
            }

            if ($lgInv) {
                if ($gaRetour === '') {
                    $gaRetour = trim((string) $lgInv->gaexp_lg);
                }
                $gdRetour = trim((string) $lgInv->gadest_lg);
                $ident = trim((string) $lgInv->ident_ligne);
                if (!empty($lgInv->nom_ligne)) {
                    $nomRetour = trim((string) $lgInv->nom_ligne);
                }
            }

            // 3) Repli : gare_dest dont le NOM = nom de la gare de départ aller (terminus).
            if ($gdRetour === '' && $gaAller !== '') {
                $escaleExcludeSql = '';
                $escParams = array();
                if ($identAller !== '') {
                    $escaleExcludeSql = " AND ga.code_gadest NOT IN (
                        SELECT ie.code_gadest FROM itineraire_escales ie
                        WHERE ie.id_lignes = ? AND ie.actif_escale = 1
                    )
                    AND UPPER(TRIM(ga.nom_gadest)) NOT IN (
                        SELECT UPPER(TRIM(ie.nom_escale)) FROM itineraire_escales ie
                        WHERE ie.id_lignes = ? AND ie.actif_escale = 1
                    )";
                    $escParams[] = $identAller;
                    $escParams[] = $identAller;
                }
                $sql = "SELECT ga.code_gadest
                        FROM gare_dest ga
                        JOIN gare_exp ex ON ex.code_gaexp = ?
                        WHERE {$stripGa} = {$stripEx}";
                $params = array_merge(array($gaAller), $escParams);
                if ($compPrefer !== '') {
                    $sql .= " AND ga.id_compaga = ?";
                    $params[] = $compPrefer;
                }
                $sql .= $escaleExcludeSql;
                $sql .= " ORDER BY ga.code_gadest ASC LIMIT 1";
                $d = $this->db->query($sql, $params)->row();
                if (!$d && $compPrefer !== '') {
                    $paramsNoCie = array_merge(array($gaAller), $escParams);
                    $sqlNoCie = "SELECT ga.code_gadest
                                 FROM gare_dest ga
                                 JOIN gare_exp ex ON ex.code_gaexp = ?
                                 WHERE {$stripGa} = {$stripEx}"
                        . $escaleExcludeSql
                        . " ORDER BY ga.code_gadest ASC LIMIT 1";
                    $d = $this->db->query($sqlNoCie, $paramsNoCie)->row();
                }
                if ($d) {
                    $gdRetour = trim((string) $d->code_gadest);
                }
            }

            $ekey = isset($this->session->company->ekey) ? $this->session->company->ekey : null;
            if ($gaRetour !== '' && $gdRetour !== '') {
                $od = $this->m_programme->od_metier_globale($gaRetour, $gdRetour, $ekey, $nomRetour, null);
                if (!empty($od['nom_ligne'])) {
                    $odNom = trim((string) $od['nom_ligne']);
                    $preferKeep = ($nomRetour !== '' && stripos($nomRetour, 'ESCAL') === false
                        && stripos($odNom, 'ESCAL') !== false);
                    if (!$preferKeep) {
                        $nomRetour = $odNom;
                    }
                }
                if ($ident === '' && !empty($od['axes']) && is_array($od['axes']) && !empty($od['axes'][0])) {
                    $ident = trim((string) $od['axes'][0]);
                }
            }
            if ($ident === '' && $nomRetour !== '') {
                $nomIdent = preg_replace('/_(VIP|CMT|ORD|EXPRESS|STD|CMTSD|VIPSD)$/i', '', $nomRetour);
                if (!is_string($nomIdent) || $nomIdent === '') {
                    $nomIdent = $nomRetour;
                }
                $lg = $this->db->query(
                    "SELECT ident_ligne FROM lignes lg
                     WHERE {$stripLg} = ?
                     ORDER BY (INSTR(UPPER(lg.nom_ligne), 'ESCAL') > 0) ASC, lg.ident_ligne ASC
                     LIMIT 1",
                    array(strtoupper($nomIdent))
                )->row();
                if ($lg) {
                    $ident = trim((string) $lg->ident_ligne);
                }
            }

            return array(
                'ville_confirm' => $villeConfirm,
                'gaexp_lg' => $gaRetour,
                'gadest_lg' => $gdRetour,
                'nom_ligne' => $nomRetour !== '' ? $nomRetour : $nomAller,
                'ident_ligne' => $ident,
                'nom_ligne_aller' => $nomAller,
                'gaexp_aller' => $gaAller,
                'gadest_aller' => $gdAller,
            );
        }

        /**
         * Message de refus gare : précise la ville où confirmer le retour.
         */
        protected function _confirm_gare_refuse_reason($villeConfirm, $nomLigneAller = '')
        {
            $villeConfirm = (int) $villeConfirm;
            $nomVille = '';
            if ($villeConfirm > 0) {
                $v = $this->db->query(
                    "SELECT nom_ville FROM ville WHERE id_ville = ? LIMIT 1",
                    array($villeConfirm)
                )->row();
                if ($v && !empty($v->nom_ville)) {
                    $nomVille = trim((string) $v->nom_ville);
                }
            }
            $nomLigneAller = trim((string) $nomLigneAller);
            if ($nomVille !== '') {
                $msg = 'Confirmation refusée : ce retour se confirme uniquement à ' . $nomVille
                    . ' (ville de départ du retour';
                if ($nomLigneAller !== '') {
                    $msg .= ', arrivée de l’aller ' . $nomLigneAller;
                }
                return $msg . ').';
            }
            return 'Confirmation refusée : ce retour se confirme uniquement dans la gare de départ du retour.';
        }

        /**
         * Date lisible pour un message de refus (jj/mm/aaaa).
         *
         * @param string $date
         * @return string
         */
        protected function _confirm_date_fr($date)
        {
            $date = trim((string) $date);
            if ($date === '') {
                return '';
            }
            $ts = strtotime(str_replace('/', '-', $date));
            if ($ts === false) {
                return $date;
            }
            return date('d/m/Y', $ts);
        }

        /**
         * Motif de refus quand le lookup ne trouve pas un retour confirmable.
         *
         * @param string $ekey
         * @param string $code
         * @param bool $allowExterne
         * @return array
         */
        protected function _confirm_refus_lookup($ekey, $code, $allowExterne)
        {
            $fiche = $this->m_tamponcode->fiche_retour_confirm($ekey, $code);
            if (!$fiche) {
                $reason = 'Confirmation refusée : aucun ticket retour ne correspond au code saisi. Vérifiez le code imprimé sur le coupon retour.';
                if ($allowExterne) {
                    $reason .= ' Si ce code vient d’une autre compagnie, cochez « Code provenant d’ailleurs ».';
                }
                return array(
                    'ok' => false,
                    'error' => 'inconnu',
                    'allow_externe' => (bool) $allowExterne,
                    'reason' => $reason,
                );
            }

            $dateVente = $this->_confirm_date_fr(isset($fiche->datevente) ? $fiche->datevente : '');
            if (!empty($fiche->date_confirmation)) {
                $dateConf = $this->_confirm_date_fr($fiche->date_confirmation);
                $reason = 'Confirmation refusée : ce retour a déjà été confirmé';
                if ($dateConf !== '') {
                    $reason .= ' le ' . $dateConf;
                }
                $reason .= '.';
                return array(
                    'ok' => false,
                    'error' => 'deja_confirme',
                    'allow_externe' => false,
                    'reason' => $reason,
                );
            }

            $actif = isset($fiche->actif_nonp) ? $fiche->actif_nonp : 0;
            if (!($actif === null || $actif === '' || (string) $actif === '0')) {
                return array(
                    'ok' => false,
                    'error' => 'retour_annule',
                    'allow_externe' => false,
                    'reason' => 'Confirmation refusée : ce retour a été annulé. Il ne peut plus être confirmé.',
                );
            }

            $jours = (int) Tamponcode_model::RETOUR_CONFIRM_JOURS;
            if (empty($fiche->dans_fenetre)) {
                $reason = 'Confirmation refusée : ce retour a été vendu';
                if ($dateVente !== '') {
                    $reason .= ' le ' . $dateVente;
                }
                $reason .= '. Un retour est confirmable pendant ' . $jours
                    . ' jours après la vente. Ce délai est dépassé.';
                return array(
                    'ok' => false,
                    'error' => 'hors_delai',
                    'allow_externe' => false,
                    'reason' => $reason,
                );
            }

            return array(
                'ok' => false,
                'error' => 'retour_incomplet',
                'allow_externe' => false,
                'reason' => 'Confirmation refusée : ce retour a été trouvé, mais sa ligne ou sa gare est incomplète. La confirmation ne peut pas continuer.',
            );
        }

        /**
         * Lookup confirmation unifiée (retour connu).
         * GET/POST : code, gare ; optionnel code2..code4 ou codes=a,b,c (transit multi-jambes).
         */
        public function lookup_unifie()
        {
            session_release_lock();
            $code = trim((string) $this->input->get_post('code'));
            $gare = trim((string) $this->input->get_post('gare'));
            if ($gare === '') {
                $gare = trim((string) $this->input->get_post('gareconnect_code'));
            }
            if ($code === '') {
                return $this->load->view('beagle/pages/_programme/json', array(
                    'json' => array('ok' => false, 'error' => 'code_vide', 'reason' => 'Confirmation refusée : saisissez le code du ticket retour.'),
                ));
            }
            if (!isset($this->m_programme)) {
                $this->load->model('Programme_model', 'm_programme');
            }
            $gare = $this->m_programme->normalize_gareidentif($gare);
            $ekey = $this->session->company->ekey;

            $row = $this->m_tamponcode->lookup_retour_confirm($ekey, $code);
            if (!$row) {
                $role = isset($this->session->agent->userole) ? (string) $this->session->agent->userole : '';
                $allowExterne = in_array($role, array('1', '2', '5', '15'), true);
                return $this->load->view('beagle/pages/_programme/json', array(
                    'json' => $this->_confirm_refus_lookup($ekey, $code, $allowExterne),
                ));
            }

            $freres = $this->m_tamponcode->lookup_freres_retour_confirm($ekey, $code);
            if (empty($freres)) {
                $freres = array($row);
            }
            $nbrJambes = count($freres);
            $codesFournis = $this->_confirm_collect_lookup_codes($code);
            $codesAttendus = array();
            foreach ($freres as $fr) {
                $codesAttendus[] = strtoupper(trim((string) $fr->codeticket));
            }
            $codesFournisNorm = array();
            foreach ($codesFournis as $cf) {
                $codesFournisNorm[] = strtoupper($cf);
            }
            $codesFournisNorm = array_values(array_unique($codesFournisNorm));

            if ($nbrJambes >= 2) {
                $manquants = array();
                $jambesOut = array();
                foreach ($freres as $idx => $fr) {
                    $ct = strtoupper(trim((string) $fr->codeticket));
                    $saisi = in_array($ct, $codesFournisNorm, true);
                    $jambesOut[] = array(
                        'ord' => $idx + 1,
                        'nom_ligne' => isset($fr->nom_ligne) ? (string) $fr->nom_ligne : '',
                        'gaexp_lg' => isset($fr->gaexp_lg) ? (string) $fr->gaexp_lg : '',
                        'gadest_lg' => isset($fr->gadest_lg) ? (string) $fr->gadest_lg : '',
                        'saisi' => $saisi,
                        // Ne révéler le code que s’il a déjà été fourni.
                        'codeticket' => $saisi ? (string) $fr->codeticket : '',
                    );
                    if (!$saisi) {
                        $manquants[] = $idx + 1;
                    }
                }
                // Codes fournis hors fratrie ?
                foreach ($codesFournisNorm as $cf) {
                    if (!in_array($cf, $codesAttendus, true)) {
                        return $this->load->view('beagle/pages/_programme/json', array(
                            'json' => array(
                                'ok' => false,
                                'error' => 'code_hors_transit',
                                'reason' => 'Confirmation refusée : le code ' . $cf . ' n’appartient pas au même ticket transit.',
                                'nbr_jambes' => $nbrJambes,
                                'jambes' => $jambesOut,
                            ),
                        ));
                    }
                }
                if (!empty($manquants)) {
                    $labels = array();
                    foreach ($jambesOut as $j) {
                        if (empty($j['saisi'])) {
                            $labels[] = $j['ord'] . 'ᵉ (' . ($j['nom_ligne'] !== '' ? $j['nom_ligne'] : 'jambe') . ')';
                        }
                    }
                    return $this->load->view('beagle/pages/_programme/json', array(
                        'json' => array(
                            'ok' => false,
                            'error' => 'need_codes',
                            'nbr_jambes' => $nbrJambes,
                            'jambes' => $jambesOut,
                            'reason' => 'Confirmation refusée : ce ticket transit a ' . $nbrJambes . ' jambes. Saisissez aussi '
                                . implode(', ', $labels) . '.',
                        ),
                    ));
                }
            }

            // OD globale = 1ʳᵉ jambe aller → dernière (ex. BANFORA→OUAGA).
            $first = $freres[0];
            $last = $freres[$nbrJambes - 1];
            $sens = $this->_confirm_sens_retour_od_global($first, $last, $gare);

            if ($gare !== '') {
                $villeAgent = $this->db->query(
                    "SELECT id_villegd FROM gare_exp WHERE code_gaexp = ? LIMIT 1",
                    array($gare)
                )->row();
                $villeRet = (int) $sens['ville_confirm'];
                $villeAg = ($villeAgent && $villeAgent->id_villegd !== null) ? (int) $villeAgent->id_villegd : -1;
                if ($villeRet > 0 && $villeAg >= 0 && $villeRet !== $villeAg) {
                    return $this->load->view('beagle/pages/_programme/json', array(
                        'json' => array(
                            'ok' => false,
                            'error' => 'gare_refuse',
                            'reason' => $this->_confirm_gare_refuse_reason(
                                $villeRet,
                                isset($sens['nom_ligne_aller']) ? $sens['nom_ligne_aller'] : ''
                            ),
                        ),
                    ));
                }
            }

            // Codes retour dans l’ordre de voyage retour (inverse aller).
            $codesRetour = array();
            for ($i = $nbrJambes - 1; $i >= 0; $i--) {
                $codesRetour[] = (string) $freres[$i]->codeticket;
            }
            $codesNonPass = array();
            for ($i = $nbrJambes - 1; $i >= 0; $i--) {
                $codesNonPass[] = (string) $freres[$i]->code_non_pass;
            }
            $prixSum = 0;
            foreach ($freres as $fr) {
                if (isset($fr->prixretour)) {
                    $prixSum += (float) $fr->prixretour;
                }
            }

            $retourPlan = $this->_confirm_etapes_retour_from_freres($freres, $gare !== '' ? $gare : $sens['gaexp_lg']);

            $out = array(
                'ok' => true,
                'mode' => 'retour',
                'codeticket' => (string) $last->codeticket,
                'code_non_pass' => (string) $last->code_non_pass,
                'codes' => $codesRetour,
                'codes_non_pass' => $codesNonPass,
                'nbr_jambes' => $nbrJambes,
                'prixretour' => $prixSum,
                'nom_ligne' => $sens['nom_ligne'],
                'ident_ligne' => $sens['ident_ligne'] !== '' ? $sens['ident_ligne'] : (string) $last->ident_ligne,
                'gaexp_lg' => $sens['gaexp_lg'] !== '' ? $sens['gaexp_lg'] : $gare,
                'gadest_lg' => $sens['gadest_lg'],
                'nom_ligne_aller' => $sens['nom_ligne_aller'],
                'axes' => isset($retourPlan['axes']) ? $retourPlan['axes'] : array(),
                'etapes_retour' => isset($retourPlan['etapes']) ? $retourPlan['etapes'] : array(),
                'id_compaga' => isset($last->id_compaga) ? $last->id_compaga : null,
                'nom_compagnie' => isset($last->nom_compagnie_arrivee) ? $last->nom_compagnie_arrivee : '',
                'id_client' => isset($last->id_client) ? (int) $last->id_client : 0,
                'nom_client' => isset($last->nom_client) ? $last->nom_client : '',
                'prenom_client' => isset($last->prenom_client) ? $last->prenom_client : '',
                'contact_client' => isset($last->contact_client) ? $last->contact_client : '',
                'gratuit' => true,
                'prix_confirm' => 0,
            );
            return $this->load->view('beagle/pages/_programme/json', array('json' => $out));
        }

        /**
         * Itinéraires multi-jambes basés UNIQUEMENT sur des programmes créés
         * (gare de départ + gares hub de transit), pas le catalogue lignes.
         * GET : gaexp, gadest, date (Y-m-d), gare (optionnel), nom_ligne (optionnel).
         */
        public function chemins_programmes()
        {
            session_release_lock();
            if (!isset($this->m_programme)) {
                $this->load->model('Programme_model', 'm_programme');
            }
            $gaexp = trim((string) $this->input->get_post('gaexp'));
            $gadest = trim((string) $this->input->get_post('gadest'));
            $gare = trim((string) $this->input->get_post('gare'));
            $date = trim((string) $this->input->get_post('date'));
            if ($gare !== '') {
                $gare = $this->m_programme->normalize_gareidentif($gare);
            }
            if ($gaexp !== '') {
                $gaexp = $this->m_programme->normalize_gareidentif($gaexp);
            }
            if ($gaexp === '' && $gare !== '') {
                $gaexp = $gare;
            }
            if ($gaexp === '' || $gadest === '' || $date === '') {
                return $this->load->view('beagle/pages/_programme/json', array(
                    'json' => array('ok' => false, 'chemins' => array(), 'reason' => 'gaexp, gadest et date requis.'),
                ));
            }
            $ekey = isset($this->session->company->ekey) ? $this->session->company->ekey : null;
            // Gare d'opération (confirm) prioritaire sur gaexp catalogue ticket.
            $gaOp = $gare !== '' ? $gare : $gaexp;
            $chemins = $this->_confirm_chemins_depuis_programmes($gaOp, $gadest, $date, $ekey);
            return $this->load->view('beagle/pages/_programme/json', array(
                'json' => array(
                    'ok' => true,
                    'chemins' => $chemins,
                    'meta' => array(
                        'gaexp' => $gaOp,
                        'gadest' => $gadest,
                        'date' => $date,
                        'gare' => $gare,
                        'gare_operation' => $gaOp,
                        'ranking' => 'hub_lie>programmes>programmes_aval>graphe>declaratif',
                    ),
                ),
            ));
        }

        /**
         * Correspondances depuis programmes gare + hubs liés (moteur partagé vente).
         *
         * @return array[]
         */
        protected function _confirm_chemins_depuis_programmes($gaexp, $gadest, $date, $ekey = null)
        {
            $this->load->library('chemins_programmes_vente');
            $ekey = $ekey !== null ? trim((string) $ekey) : '';
            if ($ekey === '' && isset($this->session->company->ekey)) {
                $ekey = (string) $this->session->company->ekey;
            }
            return $this->chemins_programmes_vente->chemins(
                $ekey,
                $gaexp,
                $gadest,
                $date,
                array('horizon' => 3, 'limit' => 8)
            );
        }

        /**
         * Inverse un nom de ligne A-B → B-A.
         */
        protected function _confirm_invert_nom_ligne($nom)
        {
            $nom = trim((string) $nom);
            if ($nom === '' || strpos($nom, '-') === false) {
                return '';
            }
            $parts = explode('-', $nom);
            if (count($parts) < 2) {
                return '';
            }
            return trim($parts[count($parts) - 1]) . '-' . trim($parts[0]);
        }

        /**
         * Itinéraire retour suggéré = inverse des jambes aller (ordre inverse).
         * Ex. BANFORA-BOBO + BOBO-OUAGA → OUAGA-BOBO puis BOBO-BANFORA.
         *
         * @param object[] $freres
         * @return array{etapes:array,axes:string[]}
         */
        protected function _confirm_etapes_retour_from_freres(array $freres, $gareAgent = '')
        {
            $etapes = array();
            $axes = array();
            $gareAgent = trim((string) $gareAgent);
            $n = count($freres);
            for ($i = $n - 1; $i >= 0; $i--) {
                $fr = $freres[$i];
                $nomAller = isset($fr->nom_ligne) ? trim((string) $fr->nom_ligne) : '';
                if ($nomAller === '' && !empty($fr->np_nom_ligne)) {
                    $nomAller = trim((string) $fr->np_nom_ligne);
                }
                $nomRet = $this->_confirm_invert_nom_ligne($nomAller);
                $villeDep = isset($fr->ville_dest_retour) ? (int) $fr->ville_dest_retour : 0;
                $villeArr = isset($fr->ville_depart_retour) ? (int) $fr->ville_depart_retour : 0;
                $compPrefer = isset($fr->id_compaga) ? trim((string) $fr->id_compaga) : '';

                $gaexp = '';
                $gadest = '';
                $ident = '';
                // 1) Ligne catalogue au nom inversé.
                if ($nomRet !== '') {
                    $sql = "SELECT lg.ident_ligne, lg.nom_ligne, lg.gaexp_lg, lg.gadest_lg, ex.id_villegd, ga.id_villega
                            FROM lignes lg
                            JOIN gare_exp ex ON lg.gaexp_lg = ex.code_gaexp
                            JOIN gare_dest ga ON lg.gadest_lg = ga.code_gadest
                            WHERE lg.nom_ligne = ?";
                    $params = array($nomRet);
                    if ($villeDep > 0) {
                        $sql .= " AND ex.id_villegd = ?";
                        $params[] = $villeDep;
                    }
                    if ($villeArr > 0) {
                        $sql .= " AND ga.id_villega = ?";
                        $params[] = $villeArr;
                    }
                    $sql .= " ORDER BY lg.ident_ligne ASC LIMIT 1";
                    $lg = $this->db->query($sql, $params)->row();
                    if (!$lg && ($villeDep > 0 || $villeArr > 0)) {
                        $lg = $this->db->query(
                            "SELECT lg.ident_ligne, lg.nom_ligne, lg.gaexp_lg, lg.gadest_lg
                             FROM lignes lg WHERE lg.nom_ligne = ? ORDER BY lg.ident_ligne ASC LIMIT 1",
                            array($nomRet)
                        )->row();
                    }
                    if ($lg) {
                        $ident = trim((string) $lg->ident_ligne);
                        $nomRet = trim((string) $lg->nom_ligne);
                        $gaexp = trim((string) $lg->gaexp_lg);
                        $gadest = trim((string) $lg->gadest_lg);
                    }
                }
                // 2) Secours : gares par villes (départ = arrivée aller).
                if ($ident === '' && $villeDep > 0 && $villeArr > 0) {
                    // 1ʳᵉ jambe retour (dernier frères) : préférer la gare agent.
                    if ($gareAgent !== '' && $i === $n - 1) {
                        $ex = $this->db->query(
                            "SELECT code_gaexp, id_villegd FROM gare_exp WHERE code_gaexp = ? LIMIT 1",
                            array($gareAgent)
                        )->row();
                        if ($ex && (int) $ex->id_villegd === $villeDep) {
                            $gaexp = trim((string) $ex->code_gaexp);
                        }
                    }
                    if ($gaexp === '') {
                        $ex = $this->db->query(
                            "SELECT code_gaexp FROM gare_exp WHERE id_villegd = ? ORDER BY code_gaexp ASC LIMIT 1",
                            array($villeDep)
                        )->row();
                        if ($ex) {
                            $gaexp = trim((string) $ex->code_gaexp);
                        }
                    }
                    $gdSql = "SELECT code_gadest FROM gare_dest WHERE id_villega = ?";
                    $gdParams = array($villeArr);
                    if ($compPrefer !== '') {
                        $gdSql .= " AND id_compaga = ?";
                        $gdParams[] = $compPrefer;
                    }
                    $gdSql .= " ORDER BY code_gadest ASC LIMIT 1";
                    $gd = $this->db->query($gdSql, $gdParams)->row();
                    if (!$gd) {
                        $gd = $this->db->query(
                            "SELECT code_gadest FROM gare_dest WHERE id_villega = ? ORDER BY code_gadest ASC LIMIT 1",
                            array($villeArr)
                        )->row();
                    }
                    if ($gd) {
                        $gadest = trim((string) $gd->code_gadest);
                    }
                    if ($gaexp !== '' && $gadest !== '') {
                        $ident = $gaexp . '-' . $gadest;
                        $hit = $this->db->query(
                            "SELECT ident_ligne, nom_ligne FROM lignes
                             WHERE gaexp_lg = ? AND gadest_lg = ? ORDER BY ident_ligne ASC LIMIT 1",
                            array($gaexp, $gadest)
                        )->row();
                        if ($hit) {
                            $ident = trim((string) $hit->ident_ligne);
                            if (!empty($hit->nom_ligne)) {
                                $nomRet = trim((string) $hit->nom_ligne);
                            }
                        }
                    }
                }
                if ($nomRet === '' && $gaexp !== '' && $gadest !== '') {
                    $nomRet = $gaexp . '-' . $gadest;
                }
                if ($nomRet === '' && $ident === '') {
                    continue;
                }
                $etapes[] = array(
                    'nom_ligne' => $nomRet,
                    'nom_itineraires' => $nomRet,
                    'code_itineraires' => $ident,
                    'ident_ligne' => $ident,
                    'ligne_id' => $ident,
                    'gaexp_lg' => $gaexp,
                    'code_gaexp' => $gaexp,
                    'gadest_lg' => $gadest,
                    'code_gadest' => $gadest,
                );
                if ($ident !== '' && !in_array($ident, $axes, true)) {
                    $axes[] = $ident;
                }
            }
            return array('etapes' => $etapes, 'axes' => $axes);
        }

        /**
         * Codes saisis pour lookup transit (code + code2.. + codes CSV).
         *
         * @return string[]
         */
        protected function _confirm_collect_lookup_codes($codePrincipal)
        {
            $out = array();
            $codePrincipal = trim((string) $codePrincipal);
            if ($codePrincipal !== '') {
                $out[] = $codePrincipal;
            }
            for ($i = 2; $i <= 4; $i++) {
                $c = trim((string) $this->input->get_post('code' . $i));
                if ($c !== '') {
                    $out[] = $c;
                }
            }
            $csv = trim((string) $this->input->get_post('codes'));
            if ($csv !== '') {
                foreach (preg_split('/[,\s;]+/', $csv) as $p) {
                    $p = trim((string) $p);
                    if ($p !== '') {
                        $out[] = $p;
                    }
                }
            }
            return array_values(array_unique($out));
        }

        /**
         * Codes retour postés au submit (confirm_codes / code_ticket_N / code_ticket).
         *
         * @return string[]
         */
        protected function _confirm_collect_submit_codes($codePrincipal)
        {
            $out = array();
            $raw = trim((string) $this->input->post('confirm_codes'));
            if ($raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    foreach ($decoded as $p) {
                        $p = trim((string) $p);
                        if ($p !== '') {
                            $out[] = $p;
                        }
                    }
                } else {
                    foreach (preg_split('/[,\s;]+/', $raw) as $p) {
                        $p = trim((string) $p);
                        if ($p !== '') {
                            $out[] = $p;
                        }
                    }
                }
            }
            for ($i = 0; $i < 4; $i++) {
                $c = trim((string) $this->input->post('confirm_code_' . $i));
                if ($c !== '') {
                    $out[] = $c;
                }
            }
            $codePrincipal = trim((string) $codePrincipal);
            if ($codePrincipal !== '' && empty($out)) {
                $out[] = $codePrincipal;
            } elseif ($codePrincipal !== '' && !in_array($codePrincipal, $out, true)) {
                // Garder l’ordre posté ; le principal peut déjà être dedans.
            }
            return array_values(array_unique($out));
        }

        /**
         * Sens retour pour un aller multi-jambes : confirmer à l’arrivée finale.
         *
         * @param object $first 1ʳᵉ jambe aller
         * @param object $last  dernière jambe aller
         */
        protected function _confirm_sens_retour_od_global($first, $last, $gareAgent)
        {
            // Fake row : OD aller = départ first → arrivée last.
            $pseudo = clone $last;
            $pseudo->gaexp_lg = isset($first->gaexp_lg) ? $first->gaexp_lg : '';
            $pseudo->gadest_lg = isset($last->gadest_lg) ? $last->gadest_lg : '';
            $pseudo->ville_dest_retour = isset($last->ville_dest_retour) ? $last->ville_dest_retour : 0;
            $nomFirst = isset($first->nom_ligne) ? trim((string) $first->nom_ligne) : '';
            $nomLast = isset($last->nom_ligne) ? trim((string) $last->nom_ligne) : '';
            if ($nomFirst !== '' && $nomLast !== '' && $nomFirst !== $nomLast) {
                $partsF = explode('-', $nomFirst);
                $partsL = explode('-', $nomLast);
                $depName = trim($partsF[0]);
                $arrName = trim($partsL[count($partsL) - 1]);
                $pseudo->nom_ligne = ($depName !== '' && $arrName !== '')
                    ? ($depName . '-' . $arrName)
                    : $nomLast;
            } elseif ($nomFirst !== '') {
                $pseudo->nom_ligne = $nomFirst;
            }
            if (!empty($first->np_nom_ligne) && empty($pseudo->nom_ligne)) {
                $pseudo->np_nom_ligne = $first->np_nom_ligne;
            }
            return $this->_confirm_sens_retour_od($pseudo, $gareAgent);
        }

        /**
         * Submit confirmation unifiée — direct ou transit (toutes jambes), gratuit.
         * Réponse JSON : infos à noter sur le ticket.
         */
        public function submit_unifie()
        {
            $ekey = $this->session->company->ekey;
            $gid = $this->input->post('gareconnect');
            $iduser = $this->_roleattribut_guard_post_id($ekey);
            $sgid = $this->input->post('sousgareconnect');
            $gareCode = trim((string) $this->input->post('gareconnect_code'));

            if ((int) $iduser <= 0) {
                return $this->load->view('beagle/pages/_programme/json', array(
                    'json' => array('ok' => false, 'reason' => 'Confirmation refusée : session ou guichet invalide. Déconnectez-vous puis reconnectez-vous.'),
                ));
            }
            if ($msg = compte_arret_guard_sale('ticket', $iduser, $gid)) {
                return $this->load->view('beagle/pages/_programme/json', array(
                    'json' => array('ok' => false, 'reason' => $msg),
                ));
            }

            $mode = trim((string) $this->input->post('confirm_mode'));
            if ($mode === '') {
                $mode = 'retour';
            }
            $role = isset($this->session->agent->userole) ? (string) $this->session->agent->userole : '';
            $allowExterne = in_array($role, array('1', '2', '5', '15'), true);
            if ($mode === 'externe' && !$allowExterne) {
                return $this->load->view('beagle/pages/_programme/json', array(
                    'json' => array('ok' => false, 'reason' => 'Confirmation refusée : votre rôle ne permet pas de confirmer un code provenant d’ailleurs.'),
                ));
            }
            $pathMode = trim((string) $this->input->post('confirm_path_mode'));
            if ($pathMode === '') {
                $pathMode = 'direct';
            }
            $codeTicket = trim((string) $this->input->post('code_ticket'));
            $codesPost = $this->_confirm_collect_submit_codes($codeTicket);
            $clientId = (int) $this->input->post('client_id');
            // SG guichet = préférence jambe 1 ; jambes 2+ = SG du gaexp de la jambe.
            $departGidPref = trim((string) $this->input->post('sousgareconnect'));
            if ($departGidPref === '') {
                $departGidPref = trim((string) $this->input->post('departclient_idgare'));
            }
            if ($departGidPref === '') {
                $departGidPref = (string) $sgid;
            }
            $quartConfirm = trim((string) $this->input->post('quartconfirm'));
            if ($quartConfirm === '') {
                $quartConfirm = trim((string) $this->input->post('quartier_confirm'));
            }

            $nbrSeg = (int) $this->input->post('confirm_nbr_seg');
            if ($nbrSeg < 1) {
                $nbrSeg = 1;
            }
            if ($nbrSeg > 4) {
                $nbrSeg = 4;
            }

            // Segments (direct = 1 jambe via confirm_seg_*_0 ou champs legacy).
            $segs = array();
            for ($i = 0; $i < $nbrSeg; $i++) {
                $prog = trim((string) $this->input->post('confirm_seg_prog_' . $i));
                $siege = trim((string) $this->input->post('confirm_seg_siege_' . $i));
                if ($i === 0 && $prog === '') {
                    $prog = trim((string) $this->input->post('code_pro'));
                }
                if ($i === 0 && $siege === '') {
                    $siege = trim((string) $this->input->post('num_siege'));
                }
                $cat = trim((string) $this->input->post('confirm_seg_cat_' . $i));
                if ($i === 0 && $cat === '') {
                    $cat = trim((string) $this->input->post('categori'));
                }
                if ($prog === '' || $siege === '' || $siege === '0' || $siege === '00') {
                    return $this->load->view('beagle/pages/_programme/json', array(
                        'json' => array(
                            'ok' => false,
                            'reason' => 'Confirmation refusée : le programme ou le siège du segment ' . ($i + 1) . ' est manquant.',
                        ),
                    ));
                }
                $segs[] = array(
                    'code_pro' => $prog,
                    'siege' => $siege,
                    'cat' => $cat,
                    'ligne' => trim((string) $this->input->post('confirm_seg_ligne_' . $i)),
                    'date' => trim((string) $this->input->post('confirm_seg_date_' . $i)),
                    'heure' => trim((string) $this->input->post('confirm_seg_heure_' . $i)),
                    'compaga' => trim((string) $this->input->post('confirm_seg_compaga_' . $i)),
                );
            }

            if ($codeTicket === '' && empty($codesPost)) {
                return $this->load->view('beagle/pages/_programme/json', array(
                    'json' => array('ok' => false, 'reason' => 'Confirmation refusée : le code ticket est manquant.'),
                ));
            }
            if ($codeTicket === '' && !empty($codesPost)) {
                $codeTicket = $codesPost[0];
            }

            // Re-vérifier retour + gare (arrivée finale aller = départ du retour).
            $codesRetourOrdered = array($codeTicket);
            if ($mode === 'retour') {
                $seedCode = !empty($codesPost) ? $codesPost[0] : $codeTicket;
                $freres = $this->m_tamponcode->lookup_freres_retour_confirm($ekey, $seedCode);
                if (empty($freres)) {
                    $refus = $this->_confirm_refus_lookup($ekey, $seedCode, false);
                    return $this->load->view('beagle/pages/_programme/json', array(
                        'json' => array(
                            'ok' => false,
                            'error' => isset($refus['error']) ? $refus['error'] : 'refus',
                            'reason' => isset($refus['reason']) ? $refus['reason'] : 'Confirmation refusée.',
                        ),
                    ));
                }
                $attendus = array();
                foreach ($freres as $fr) {
                    $attendus[strtoupper(trim((string) $fr->codeticket))] = $fr;
                }
                if (count($freres) >= 2) {
                    $fournis = !empty($codesPost) ? $codesPost : array($codeTicket);
                    $fournisNorm = array();
                    foreach ($fournis as $cf) {
                        $fournisNorm[] = strtoupper(trim((string) $cf));
                    }
                    $fournisNorm = array_values(array_unique($fournisNorm));
                    foreach ($fournisNorm as $cf) {
                        if (!isset($attendus[$cf])) {
                            return $this->load->view('beagle/pages/_programme/json', array(
                                'json' => array(
                                    'ok' => false,
                                    'reason' => 'Confirmation refusée : le code ' . $cf . ' n’appartient pas à ce ticket transit.',
                                ),
                            ));
                        }
                    }
                    foreach ($attendus as $ct => $_fr) {
                        if (!in_array($ct, $fournisNorm, true)) {
                            return $this->load->view('beagle/pages/_programme/json', array(
                                'json' => array(
                                    'ok' => false,
                                    'reason' => 'Confirmation refusée : ce ticket transit exige tous les codes retour.',
                                ),
                            ));
                        }
                    }
                }
                if (!isset($this->m_programme)) {
                    $this->load->model('Programme_model', 'm_programme');
                }
                $gareNorm = $this->m_programme->normalize_gareidentif($gareCode);
                $first = $freres[0];
                $last = $freres[count($freres) - 1];
                $sens = $this->_confirm_sens_retour_od_global($first, $last, $gareNorm);
                if ($gareNorm !== '') {
                    $villeAgent = $this->db->query(
                        "SELECT id_villegd FROM gare_exp WHERE code_gaexp = ? LIMIT 1",
                        array($gareNorm)
                    )->row();
                    $villeRet = (int) $sens['ville_confirm'];
                    $villeAg = ($villeAgent && $villeAgent->id_villegd !== null) ? (int) $villeAgent->id_villegd : -1;
                    if ($villeRet > 0 && $villeAg >= 0 && $villeRet !== $villeAg) {
                        return $this->load->view('beagle/pages/_programme/json', array(
                            'json' => array(
                                'ok' => false,
                                'reason' => $this->_confirm_gare_refuse_reason(
                                    $villeRet,
                                    isset($sens['nom_ligne_aller']) ? $sens['nom_ligne_aller'] : ''
                                ),
                            ),
                        ));
                    }
                }
                $row = $last;
                if ($clientId <= 0 && !empty($row->id_client)) {
                    $clientId = (int) $row->id_client;
                }
                // Ordre voyage retour = inverse aller.
                $codesRetourOrdered = array();
                for ($i = count($freres) - 1; $i >= 0; $i--) {
                    $codesRetourOrdered[] = (string) $freres[$i]->codeticket;
                }
                if (empty($codesRetourOrdered)) {
                    $codesRetourOrdered = array($codeTicket);
                }
                $codeTicket = $codesRetourOrdered[0];
            }

            // Mode externe : client (lookup tél. ou création) + code non déjà en passager actif.
            if ($mode === 'externe') {
                $dejaPass = $this->db->query(
                    "SELECT p.code_passager FROM passager p
                     WHERE BINARY p.code_ticket = ?
                       AND p.actif_pas = 0
                     LIMIT 1",
                    array($codeTicket)
                )->row();
                if ($dejaPass) {
                    return $this->load->view('beagle/pages/_programme/json', array(
                        'json' => array(
                            'ok' => false,
                            'reason' => 'Confirmation refusée : ce code ticket est déjà enregistré. Il ne peut pas être confirmé comme code provenant d’ailleurs.',
                        ),
                    ));
                }
                if (!isset($this->m_client)) {
                    $this->load->model('Client_model', 'm_client');
                }
                $tel = trim((string) $this->input->post('ext_tel'));
                $nom = trim((string) $this->input->post('ext_nom'));
                $prenom = trim((string) $this->input->post('ext_prenom'));
                $typeDoc = trim((string) $this->input->post('ext_type_doc'));
                $typeDocAutre = trim((string) $this->input->post('ext_type_doc_autre'));
                $numDoc = trim((string) $this->input->post('ext_num_doc'));
                $dateDoc = trim((string) $this->input->post('ext_date_doc'));
                $lieuDoc = trim((string) $this->input->post('ext_lieu_doc'));
                if ($tel === '' || $nom === '' || $prenom === '') {
                    return $this->load->view('beagle/pages/_programme/json', array(
                        'json' => array(
                            'ok' => false,
                            'reason' => 'Confirmation refusée : téléphone, nom et prénom sont obligatoires pour un code provenant d’ailleurs.',
                        ),
                    ));
                }
                if ($typeDoc === '' || $numDoc === '') {
                    return $this->load->view('beagle/pages/_programme/json', array(
                        'json' => array(
                            'ok' => false,
                            'reason' => 'Confirmation refusée : le type et le numéro de document sont obligatoires pour un code provenant d’ailleurs.',
                        ),
                    ));
                }
                if ($typeDoc === 'Autre' && $typeDocAutre === '') {
                    return $this->load->view('beagle/pages/_programme/json', array(
                        'json' => array(
                            'ok' => false,
                            'reason' => 'Confirmation refusée : précisez le type de document lorsque vous choisissez Autre.',
                        ),
                    ));
                }
                if ($typeDoc === 'Autre') {
                    $commentDoc = $typeDocAutre !== '' ? ('DOC:Autre:' . $typeDocAutre) : 'DOC:Autre';
                } elseif ($typeDoc === 'CNIB' || $typeDoc === 'Passeport') {
                    $commentDoc = 'DOC:' . $typeDoc;
                } else {
                    $commentDoc = '';
                }
                $clientPayload = array(
                    'nom_client' => $nom,
                    'prenom_client' => $prenom,
                    'contact_client' => $tel,
                    'num_CNIB' => $numDoc,
                    'date_delivre' => $dateDoc !== '' ? $dateDoc : null,
                    'lieu_delivre' => $lieuDoc !== '' ? $lieuDoc : null,
                    'comment_client' => $commentDoc,
                );
                if ($clientId <= 0) {
                    $found = $this->m_client->infocl($tel);
                    if (empty($found)) {
                        $digits = preg_replace('/\D/', '', $tel);
                        if ($digits !== '' && $digits !== $tel) {
                            $found = $this->m_client->infocl($digits);
                        }
                    }
                    if (!empty($found) && !empty($found->id_client)) {
                        $clientId = (int) $found->id_client;
                        $this->m_client->update($clientId, $clientPayload);
                    } else {
                        $clientPayload['type_client'] = 'Adulte';
                        $clientPayload['datedoc'] = mdate('%Y/%m/%d', now('UTC'));
                        $clientId = (int) $this->m_client->create($clientPayload);
                    }
                } else {
                    $this->m_client->update($clientId, $clientPayload);
                }
                $gaexpOd = trim((string) $this->input->post('gaexp'));
                $gadestOd = trim((string) $this->input->post('gadest'));
                if ($gaexpOd === '' || $gadestOd === '') {
                    return $this->load->view('beagle/pages/_programme/json', array(
                        'json' => array('ok' => false, 'reason' => 'Confirmation refusée : le trajet de départ et d’arrivée est manquant.'),
                    ));
                }
            }

            if ($clientId <= 0) {
                return $this->load->view('beagle/pages/_programme/json', array(
                    'json' => array('ok' => false, 'reason' => 'Confirmation refusée : le client de ce retour est introuvable.'),
                ));
            }

            // Contrôle sièges libres sur chaque jambe.
            foreach ($segs as $si => $sg) {
                $siegeoccuper = $this->db->query(
                    "SELECT code_passager FROM passager ps
                     WHERE ps.code_pro = ? AND ps.num_siege_categorie = ? AND ps.actif_pas = 0
                     LIMIT 1",
                    array($sg['code_pro'], $sg['siege'])
                )->row();
                if ($siegeoccuper) {
                    return $this->load->view('beagle/pages/_programme/json', array(
                        'json' => array(
                            'ok' => false,
                            'reason' => 'Confirmation refusée : le siège choisi est déjà occupé sur le segment ' . ($si + 1) . '.',
                        ),
                    ));
                }
            }

            if (!isset($this->sale_passager_service)) {
                $this->load->library('sale_passager_service');
            }

            $idEscConfirm = (int) $this->input->post('id_escale_vente_confirm');
            $codeGEscConfirm = trim((string) $this->input->post('code_gadest_vente_confirm'));
            $nomEscConfirm = trim((string) $this->input->post('nom_dest_vente_confirm'));
            $lastSegProg = !empty($segs) ? $segs[count($segs) - 1]['code_pro'] : '';

            $usen = substr((string) $this->session->agent->username, 0, 1);
            $today = mdate('%Y-%m-%d', now('UTC'));
            $passecompter = $this->db->query(
                "SELECT COUNT(code_passager) AS id FROM passager p
                 WHERE p.datep_create = ? AND p.idcptuser = ? AND p.code_ticket != 'R'",
                array($today, $iduser)
            )->row();
            $nbBase = ($passecompter && isset($passecompter->id)) ? (int) $passecompter->id : 0;

            // Un seul tampon transit pour toutes les jambes.
            $tampoKey = $iduser . $usen . $gid . ($nbBase + 1) . mdate('%y%m%d', now('UTC'));
            $tampo = $this->m_tamponcodetr->create(array('codtampon' => $tampoKey));

            $jambesOut = array();
            $firstCode = '';
            $printLegs = array();

            // Une création par segment ; code ticket = jambe retour correspondante.
            $jobs = array();
            foreach ($segs as $si => $sg) {
                $ct = isset($codesRetourOrdered[$si])
                    ? $codesRetourOrdered[$si]
                    : (isset($codesRetourOrdered[0]) ? $codesRetourOrdered[0] : $codeTicket);
                $jobs[] = array('seg' => $sg, 'code_ticket' => $ct, 'absorb' => false);
            }
            // Codes transit restants (ex. direct 1 seg pour 2 codes) : même programme, siège déjà pris ignoré → siège null.
            if ($mode === 'retour' && count($codesRetourOrdered) > count($segs)) {
                $lastSg = $segs[count($segs) - 1];
                for ($ci = count($segs); $ci < count($codesRetourOrdered); $ci++) {
                    $jobs[] = array(
                        'seg' => array(
                            'code_pro' => $lastSg['code_pro'],
                            'siege' => null,
                            'cat' => $lastSg['cat'],
                            'ligne' => $lastSg['ligne'],
                            'date' => $lastSg['date'],
                            'heure' => $lastSg['heure'],
                            'compaga' => $lastSg['compaga'],
                        ),
                        'code_ticket' => $codesRetourOrdered[$ci],
                        'absorb' => true,
                    );
                }
            }

            foreach ($jobs as $si => $job) {
                $sg = $job['seg'];
                $ctJob = $job['code_ticket'];
                $tppasconf = mdate('%y%m%d', now('UTC')) . ($nbBase + 1 + $si) . $gid . $usen . $iduser;
                if ($si === 0) {
                    $firstCode = $tppasconf;
                }
                $this->m_tamponcode->create(array(
                    'tamponcod' => $tppasconf,
                    'tamponcodtr' => $tampo,
                ));

                // Jambe 1 : SG guichet si compatible ; suite : SG du gaexp de la jambe.
                $sgLegPref = ($si === 0) ? $departGidPref : null;
                $sgLeg = $this->sale_passager_service->resolve_depart_sousgare(
                    $sg['code_pro'],
                    $sgLegPref !== null ? $sgLegPref : ''
                );
                if ($sgLeg === '' && $departGidPref !== '') {
                    $sgLeg = $departGidPref;
                }
                $quartLeg = $this->sale_passager_service->resolve_dest_quartier(
                    $sg['code_pro'],
                    $quartConfirm !== '' ? $quartConfirm : null
                );
                $passagerarray = array(
                    'code_passager' => $tppasconf,
                    'code_ticket' => $ctJob,
                    'idcptuser' => $iduser,
                    'id_client_pass' => $clientId,
                    'code_pro' => $sg['code_pro'],
                    'departclient_idgare' => $sgLeg,
                    'num_siege_categorie' => $sg['siege'],
                    'num_cat' => $sg['cat'] !== '' ? $sg['cat'] : null,
                    'statut_confirme' => 'confirm',
                    'statut_code' => 'vendu',
                    'prixvente' => 0,
                    'statutvente' => 0,
                    'createpas_at' => now('UTC'),
                    'datep_create' => mdate('%Y-%m-%d', now('UTC')),
                );
                if ($quartLeg !== null && $quartLeg !== '') {
                    $passagerarray['quart'] = $quartLeg;
                }
                $this->m_passager->create($passagerarray);
                // Filet anti-facturation : confirmation = 0 F (caisse + ticket EPSON).
                $this->m_passager->update($tppasconf, $ctJob, array(
                    'prixvente' => 0,
                    'statutvente' => 0,
                    'statut_confirme' => 'confirm',
                ));

                // Escale sur la dernière jambe (ligne d’arrivée), confirmation gratuite.
                if ($lastSegProg !== '' && $sg['code_pro'] === $lastSegProg
                    && ($idEscConfirm > 0 || $codeGEscConfirm !== '' || $nomEscConfirm !== '')
                ) {
                    $escFields = $this->sale_passager_service->preserve_escale_on_programme(
                        $sg['code_pro'],
                        $idEscConfirm,
                        $codeGEscConfirm,
                        $nomEscConfirm,
                        false
                    );
                    if (!empty($escFields)) {
                        $this->m_passager->update($tppasconf, $ctJob, $escFields);
                    }
                }

                if (!$job['absorb'] && method_exists($this->sale_passager_service, 'release_tampon_siege')) {
                    $this->sale_passager_service->release_tampon_siege($sg['code_pro'], $sg['siege']);
                }

                $prog = $this->db->query(
                    "SELECT pr.date_progr, pr.typetarif, pr.depart_code, pr.gareidentif,
                            h.heure, h.id_heure, lh.id_ligneheure, lh.heure_identif,
                            lg.nom_ligne, lg.gaexp_lg, lg.gadest_lg, ca.nom_compagnie
                     FROM programme pr
                     JOIN ligne_heure lh ON pr.id_heur = lh.id_ligneheure
                     JOIN heures h ON lh.heure_identif = h.id_heure
                     JOIN lignes lg ON lh.ligne_id = lg.ident_ligne
                     JOIN gare_dest ga ON lg.gadest_lg = ga.code_gadest
                     JOIN compagnies ca ON ga.id_compaga = ca.cle_compagnie
                     WHERE pr.code_progr = ?
                     LIMIT 1",
                    array($sg['code_pro'])
                )->row();

                if ($prog && empty($job['absorb'])) {
                    $printLegs[] = array(
                        'code_passager' => $tppasconf,
                        'typetarif' => isset($prog->typetarif) ? (string) $prog->typetarif : '',
                        'id_ligneheure' => isset($prog->id_ligneheure) ? (string) $prog->id_ligneheure : '',
                    );
                }

                if (!function_exists('ticket_nbus_from_depart_code')) {
                    $this->load->helper('ticket_prix');
                }
                $nbusLeg = '';
                if ($prog && function_exists('ticket_nbus_from_depart_code')) {
                    $nbusLeg = ticket_nbus_from_depart_code(
                        isset($prog->depart_code) ? $prog->depart_code : '',
                        isset($prog->gareidentif) ? $prog->gareidentif : ''
                    );
                    if ($nbusLeg === '' && !empty($prog->gaexp_lg)) {
                        $nbusLeg = ticket_nbus_from_depart_code(
                            isset($prog->depart_code) ? $prog->depart_code : '',
                            $prog->gaexp_lg
                        );
                    }
                }

                $jambesOut[] = array(
                    'code_passager' => $tppasconf,
                    'code_ticket' => $ctJob,
                    'num_siege' => $sg['siege'],
                    'date_progr' => $prog ? (string) $prog->date_progr : $sg['date'],
                    'heure' => $prog ? (string) $prog->heure : $sg['heure'],
                    'nom_ligne' => $prog ? (string) $prog->nom_ligne : $sg['ligne'],
                    'compagnie' => $prog ? (string) $prog->nom_compagnie : '',
                    'od' => $prog ? ($prog->gaexp_lg . ' → ' . $prog->gadest_lg) : '',
                    'nbus' => $nbusLeg,
                    'dest_escale' => '',
                );
                // Dernière jambe + escale : distinguer destination partielle du terminus ligne.
                if ($lastSegProg !== '' && $sg['code_pro'] === $lastSegProg && $nomEscConfirm !== '') {
                    $idx = count($jambesOut) - 1;
                    $jambesOut[$idx]['dest_escale'] = $nomEscConfirm;
                    $jambesOut[$idx]['od'] = ($prog ? $prog->gaexp_lg : '') . ' → ' . $nomEscConfirm
                        . ' (escale ; ligne ' . ($prog ? $prog->nom_ligne : '') . ')';
                    $jambesOut[$idx]['nom_ligne'] = ($prog ? (string) $prog->nom_ligne : $sg['ligne'])
                        . ' → ' . $nomEscConfirm;
                }
            }

            $first = !empty($jambesOut) ? $jambesOut[0] : array();
            $isTransit = count($jambesOut) >= 2;

            // Ticket type vente (EPSON) — prixvente=0 → non facturable.
            $printUrl = '';
            if ($mode === 'externe' && !empty($printLegs)) {
                $leg0 = $printLegs[0];
                $tf0 = $leg0['typetarif'];
                $lh0 = $leg0['id_ligneheure'];
                $cd0 = $leg0['code_passager'];
                if ($cd0 !== '' && $tf0 !== '' && $lh0 !== '') {
                    $base = rawurlencode($ekey) . '/'
                        . rawurlencode($cd0) . '/'
                        . rawurlencode($tf0) . '/'
                        . rawurlencode($lh0);
                    $tail = '/' . rawurlencode((string) $gid)
                        . '/' . rawurlencode((string) $iduser)
                        . '/' . rawurlencode((string) $sgid);
                    $nPrint = count($printLegs);
                    if ($nPrint === 1) {
                        $printUrl = site_url('Historique_Passagers/editpdfepson/' . $base . $tail);
                    } elseif ($nPrint === 2) {
                        $printUrl = site_url(
                            'Historique_Passagers/editpdfepsontrans/' . $base . '/'
                            . rawurlencode($printLegs[1]['code_passager']) . '/'
                            . rawurlencode($printLegs[1]['id_ligneheure'])
                            . $tail
                        );
                    } elseif ($nPrint === 3) {
                        $printUrl = site_url(
                            'Historique_Passagers/editpdfepsontrans2/' . $base . '/'
                            . rawurlencode($printLegs[1]['code_passager']) . '/'
                            . rawurlencode($printLegs[1]['id_ligneheure']) . '/'
                            . rawurlencode($printLegs[2]['code_passager']) . '/'
                            . rawurlencode($printLegs[2]['id_ligneheure'])
                            . $tail
                        );
                    } else {
                        $printUrl = site_url(
                            'Historique_Passagers/editpdfepsontrans3/' . $base . '/'
                            . rawurlencode($printLegs[1]['code_passager']) . '/'
                            . rawurlencode($printLegs[1]['id_ligneheure']) . '/'
                            . rawurlencode($printLegs[2]['code_passager']) . '/'
                            . rawurlencode($printLegs[2]['id_ligneheure']) . '/'
                            . rawurlencode($printLegs[3]['code_passager']) . '/'
                            . rawurlencode($printLegs[3]['id_ligneheure'])
                            . $tail
                        );
                    }
                }
            }

            $nbusFirst = isset($first['nbus']) ? (string) $first['nbus'] : '';

            return $this->load->view('beagle/pages/_programme/json', array(
                'json' => array(
                    'ok' => true,
                    'mode' => $mode,
                    'path_mode' => $isTransit ? 'transit' : 'direct',
                    'code_ticket' => $codeTicket,
                    'code_externe' => $mode === 'externe' ? $codeTicket : '',
                    'code_passager' => $firstCode,
                    'num_siege' => isset($first['num_siege']) ? $first['num_siege'] : '',
                    'date_progr' => isset($first['date_progr']) ? $first['date_progr'] : '',
                    'heure' => isset($first['heure']) ? $first['heure'] : '',
                    'nom_ligne' => isset($first['nom_ligne']) ? $first['nom_ligne'] : '',
                    'compagnie' => isset($first['compagnie']) ? $first['compagnie'] : '',
                    'od' => isset($first['od']) ? $first['od'] : '',
                    'nbus' => $nbusFirst,
                    'jambes' => $jambesOut,
                    'prixvente' => 0,
                    'print_url' => $printUrl,
                    'message' => $mode === 'externe'
                        ? ($isTransit
                            ? 'Confirmation externe transit enregistrée — non facturable (0 F). Imprimez ou notez les codes.'
                            : 'Confirmation externe enregistrée — non facturable (0 F). Imprimez ou notez les codes.')
                        : ($isTransit
                            ? 'Confirmation transit enregistrée — non facturable (0 F). Notez toutes les jambes sur le ticket.'
                            : 'Confirmation enregistrée — non facturable (0 F). Notez ces infos sur le ticket.'),
                ),
            ));
        }

        /**
         * Résout nom_ligne / axes pour un OD externe (gare confirme → arrivée choisie).
         * GET : gaexp, gadest
         */
        public function od_externe()
        {
            session_release_lock();
            $role = isset($this->session->agent->userole) ? (string) $this->session->agent->userole : '';
            if (!in_array($role, array('1', '2', '5', '15'), true)) {
                return $this->load->view('beagle/pages/_programme/json', array(
                    'json' => array('ok' => false, 'reason' => 'Rôle non autorisé.'),
                ));
            }
            $ga = trim((string) $this->input->get_post('gaexp'));
            $gd = trim((string) $this->input->get_post('gadest'));
            // Valeur select éventuelle "CODE/xxx" → code seul.
            if (strpos($gd, '/') !== false) {
                $gd = trim(explode('/', $gd, 2)[0]);
            }
            if ($ga === '' || $gd === '') {
                return $this->load->view('beagle/pages/_programme/json', array(
                    'json' => array('ok' => false, 'reason' => 'Départ et arrivée requis.'),
                ));
            }
            if (!isset($this->m_programme)) {
                $this->load->model('Programme_model', 'm_programme');
            }
            $ga = $this->m_programme->normalize_gareidentif($ga);
            $ekey = isset($this->session->company->ekey) ? $this->session->company->ekey : null;
            $od = $this->m_programme->od_metier_globale($ga, $gd, $ekey);
            $nom = isset($od['nom_ligne']) ? trim((string) $od['nom_ligne']) : '';
            $ident = '';
            if (!empty($od['axes']) && is_array($od['axes'])) {
                $ident = trim((string) $od['axes'][0]);
            }
            if ($ident === '' && $nom !== '') {
                $row = $this->db->query(
                    "SELECT lg.ident_ligne FROM lignes lg
                     WHERE lg.nom_ligne = ?
                     ORDER BY lg.ident_ligne ASC LIMIT 1",
                    array($nom)
                )->row();
                if ($row) {
                    $ident = trim((string) $row->ident_ligne);
                }
            }
            if ($nom === '' && $ident === '') {
                return $this->load->view('beagle/pages/_programme/json', array(
                    'json' => array(
                        'ok' => false,
                        'reason' => 'Aucune ligne trouvée pour ce trajet. Vérifiez l’arrivée ou utilisez un transit.',
                    ),
                ));
            }
            // Nom dérivé des codes si besoin (heures_unifie / verifchemins s’appuient dessus).
            if ($nom === '') {
                $nom = $ga . '-' . $gd;
            }
            $nomGa = '';
            $nomGd = '';
            $rowGa = $this->db->query(
                "SELECT nom_gaep FROM gare_exp WHERE code_gaexp = ? LIMIT 1",
                array($ga)
            )->row();
            if ($rowGa && !empty($rowGa->nom_gaep)) {
                $nomGa = trim((string) $rowGa->nom_gaep);
            }
            $rowGd = $this->db->query(
                "SELECT nom_gadest FROM gare_dest WHERE code_gadest = ? LIMIT 1",
                array($gd)
            )->row();
            if ($rowGd && !empty($rowGd->nom_gadest)) {
                $nomGd = trim((string) $rowGd->nom_gadest);
            }
            return $this->load->view('beagle/pages/_programme/json', array(
                'json' => array(
                    'ok' => true,
                    'gaexp' => $ga,
                    'gadest' => $gd,
                    'nom_gaexp' => $nomGa,
                    'nom_gadest' => $nomGd,
                    'nom_ligne' => $nom,
                    'ident_ligne' => $ident,
                    'axes' => isset($od['axes']) ? $od['axes'] : array(),
                ),
            ));
        }
    }
    
    /* End of file: Confirmation.php */
    /* File location: application/controllers/Confirmation.php */
