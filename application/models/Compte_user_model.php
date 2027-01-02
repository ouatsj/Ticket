<?php defined('BASEPATH') OR exit('No direct script access allowed');
    
    class Compte_user_model extends CI_Model
    {
        protected $table = 'compte_user';
        
        public function __construct()
        {
            parent::__construct();
        }
        
        
        public function create(array $data)
        {
            $this->db->insert($this->table, $data);
            return $this->db->insert_id();
        }
            
                
        public function update($cpuser_id, array $data)
        {
            return $this->db->where('cpuser_id', $cpuser_id)
            ->update($this->table, $data);
        }

        public function del($id)
        {
        return $this->db->where('cpuser_id', $id)->delete($this->table);
        }

        /** code_gaexp → garesid (ul.guser). */
        protected function _resolve_garesid($gid)
        {
            $gid = trim((string) $gid);
            if ($gid === '' || $gid === '0') {
                return '';
            }
            $byCode = $this->db->query(
                "SELECT garesid FROM gare_exp WHERE code_gaexp = ? LIMIT 1",
                array($gid)
            )->row();
            if ($byCode && trim((string) $byCode->garesid) !== '') {
                return trim((string) $byCode->garesid);
            }
            return $gid;
        }

        /**
         * Match ul.guser sur le lieu physique : idengare OU tout code commercial du lieu.
         */
        protected function _sql_ul_guser_lieu($gid, $ulAlias = 'ul')
        {
            $code = trim((string) $gid);
            if ($code === '' || $code === '0') {
                return ' AND 1=0 ';
            }
            $ulAlias = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $ulAlias);

            $CI =& get_instance();
            if (!isset($CI->m_gare_depart)) {
                $CI->load->model('Gare_depart_model', 'm_gare_depart');
            }
            $lieu = $CI->m_gare_depart->resolve_lieu($code);
            $phys = $lieu['phys'] !== '' ? $lieu['phys'] : $code;
            $codes = !empty($lieu['codes']) ? $lieu['codes'] : array($code, $phys);
            $inList = array();
            foreach ($codes as $c) {
                $c = trim((string) $c);
                if ($c !== '') {
                    $inList[$c] = $this->db->escape($c);
                }
            }
            if (empty($inList)) {
                return ' AND 1=0 ';
            }
            $inSql = implode(',', array_values($inList));
            $p = $this->db->escape($phys);
            return " AND (
                {$ulAlias}.guser IN ({$inSql})
                OR {$ulAlias}.guser = {$p}
                OR {$ulAlias}.guser IN (
                    SELECT ge_u.code_gaexp FROM gare_exp ge_u
                    WHERE ge_u.garesid = {$p} OR ge_u.garesid IN ({$inSql})
                )
            ) ";
        }

        /** Accès public au filtre lieu (triactifs bagage/courrier). */
        public function sql_ul_guser_lieu($gid, $ulAlias = 'ul')
        {
            return $this->_sql_ul_guser_lieu($gid, $ulAlias);
        }

        /**
         * Guichetiers / opérateurs du lieu (idengare + tous codes commerciaux).
         *
         * @param string $mode ticket|op|all|bagage|courrier
         * @return array
         */
        public function get_users_tri_lieu($ekey, $gid, $mode = 'ticket')
        {
            $mode = strtolower(trim((string) $mode));
            if ($mode === 'op') {
                $roles = '6, 5, 10, 17';
            } elseif ($mode === 'all') {
                $roles = '6, 5, 10, 12, 15, 17';
            } elseif ($mode === 'bagage') {
                // Opérateurs bagage + guichetiers polyvalents (souvent 5/6/10 aussi).
                $roles = '6, 5, 10, 12, 17';
            } elseif ($mode === 'courrier') {
                // Guichetiers courrier + polyvalents.
                $roles = '6, 5, 10, 15, 17';
            } else {
                // ticket / défaut
                $roles = '6, 5, 10, 12, 17';
            }
            $lieu = $this->_sql_ul_guser_lieu($gid, 'ul');
            // Libellé = NOM Prénom (pas le login seul). Pas de filtre comptactif :
            // en prod des vendeurs actifs (activer_role=0) ont parfois comptactif=1
            // tout en continuant à vendre — ils doivent rester sélectionnables au tri.
            $rows = $this->db->query(
                "SELECT DISTINCT ar.roleattribut,
                        u.first_name,
                        u.last_name,
                        COALESCE(
                            NULLIF(TRIM(CONCAT(IFNULL(u.first_name,''), ' ', IFNULL(u.last_name,''))), ''),
                            NULLIF(TRIM(cu.username), ''),
                            ar.roleattribut
                        ) AS username
                FROM compte_user cu
                JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
                JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN entreprise e ON u.cle_comp = e.ekey
                WHERE e.ekey = ?
                AND ar.userole IN ({$roles})
                AND IFNULL(ar.activer_role, 0) = 0
                {$lieu}
                ORDER BY username ASC",
                array($ekey)
            )->result();
            return is_array($rows) ? $rows : array();
        }

        /**
         * Vendeurs escale (rôle 17) du lieu choisi pour le tri Versement.
         * Le compte peut rester sur le guichet d'affiliation : le lieu est le libellé
         * d'escale, la gare de connexion, ou une vente escalclients sur la période.
         *
         * @param string $ekey
         * @param string $gid
         * @param string $du
         * @param string $au
         * @return array
         */
        public function vendeurs_escale_tri_gare($ekey, $gid, $du = '', $au = '')
        {
            $gid = trim((string) $gid);
            if ($gid === '' || $gid === '0') {
                return array();
            }
            $CI =& get_instance();
            if (!isset($CI->m_gare_depart)) {
                $CI->load->model('Gare_depart_model', 'm_gare_depart');
            }
            $lieu = $CI->m_gare_depart->resolve_lieu($gid);
            $codes = array();
            if (!empty($lieu['codes']) && is_array($lieu['codes'])) {
                foreach ($lieu['codes'] as $code) {
                    $code = trim((string) $code);
                    if ($code !== '') {
                        $codes[$code] = $code;
                    }
                }
            }
            if (!empty($lieu['phys'])) {
                $phys = trim((string) $lieu['phys']);
                if ($phys !== '') {
                    $codes[$phys] = $phys;
                }
            }
            $codes[$gid] = $gid;

            $this->load->helper('role17_context');
            $nomLieu = '';
            $nomRow = $this->db->query(
                "SELECT nom_gaep FROM gare_exp WHERE code_gaexp = ? OR garesid = ? LIMIT 1",
                array($gid, !empty($lieu['phys']) ? $lieu['phys'] : $gid)
            )->row();
            if ($nomRow && !empty($nomRow->nom_gaep) && function_exists('role17_nom_lieu_escale')) {
                $nomLieu = role17_nom_lieu_escale($nomRow->nom_gaep);
            }

            $byId = array();
            $remember = function ($row, $depuisVente = false) use (&$byId, $nomLieu) {
                if (!$row || empty($row->roleattribut)) {
                    return;
                }
                $id = (int) $row->roleattribut;
                if ($id <= 0 || isset($byId[$id])) {
                    return;
                }
                $placeAgent = '';
                if (!empty($row->vente_escale_label) && function_exists('role17_nom_lieu_escale')) {
                    $placeAgent = role17_nom_lieu_escale($row->vente_escale_label);
                }
                // Un libellé d'un autre lieu ne doit pas suivre la gare de connexion.
                if (!$depuisVente && $placeAgent !== '' && $nomLieu !== ''
                    && strcasecmp($placeAgent, $nomLieu) !== 0
                ) {
                    return;
                }
                $fn = isset($row->first_name) ? trim((string) $row->first_name) : '';
                $ln = isset($row->last_name) ? trim((string) $row->last_name) : '';
                $base = trim($fn . ' ' . $ln);
                if ($base === '' && isset($row->username)) {
                    $base = trim((string) $row->username);
                }
                if ($base === '') {
                    $base = (string) $id;
                }
                $place = $placeAgent !== '' ? $placeAgent : $nomLieu;
                $row->username = ($place !== '') ? ($base . ' — ' . $place) : ($base . ' — escale');
                $byId[$id] = $row;
            };

            $labelSql = '';
            $binds = array($ekey);
            if ($nomLieu !== '' && $this->db->field_exists('vente_escale_label', 'attributions_role')) {
                $labelSql = " OR UPPER(TRIM(SUBSTRING_INDEX(ar.vente_escale_label, '(', 1))) = UPPER(?) ";
                $binds[] = $nomLieu;
            }
            $lieuSql = $this->_sql_ul_guser_lieu($gid, 'ul');
            $labelCol = $this->db->field_exists('vente_escale_label', 'attributions_role')
                ? 'ar.vente_escale_label'
                : "'' AS vente_escale_label";
            $rows = $this->db->query(
                "SELECT DISTINCT ar.roleattribut,
                        u.first_name,
                        u.last_name,
                        {$labelCol},
                        COALESCE(
                            NULLIF(TRIM(CONCAT(IFNULL(u.first_name,''), ' ', IFNULL(u.last_name,''))), ''),
                            NULLIF(TRIM(cu.username), ''),
                            ar.roleattribut
                        ) AS username
                FROM compte_user cu
                JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
                JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN entreprise e ON u.cle_comp = e.ekey
                WHERE e.ekey = ?
                AND ar.userole = 17
                AND ((1=1 {$lieuSql}) {$labelSql})",
                $binds
            )->result();
            if (is_array($rows)) {
                foreach ($rows as $row) {
                    $remember($row);
                }
            }

            $du = trim((string) $du);
            $au = trim((string) $au);
            if ($codes && preg_match('/^\d{4}-\d{2}-\d{2}$/', $du) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $au)) {
                $in = array();
                $params = array($ekey, $du, $au);
                foreach ($codes as $code) {
                    $in[] = '?';
                    $params[] = $code;
                }
                $vendus = $this->db->query(
                    "SELECT DISTINCT ar.roleattribut,
                            u.first_name,
                            u.last_name,
                            COALESCE(
                                NULLIF(TRIM(CONCAT(IFNULL(u.first_name,''), ' ', IFNULL(u.last_name,''))), ''),
                                NULLIF(TRIM(cu.username), ''),
                                ar.roleattribut
                            ) AS username
                    FROM escalclients es
                    JOIN attributions_role ar ON es.iduseescal = ar.roleattribut
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                    JOIN utilisateurs u ON cu.userlog_id = u.uid
                    JOIN entreprise e ON u.cle_comp = e.ekey
                    WHERE e.ekey = ?
                    AND ar.userole = 17
                    AND es.dateescal >= ? AND es.dateescal < DATE_ADD(?, INTERVAL 1 DAY)
                    AND es.departgescal IN (" . implode(',', $in) . ")",
                    $params
                )->result();
                if (is_array($vendus)) {
                    foreach ($vendus as $row) {
                        $remember($row, true);
                    }
                }
            }

            return array_values($byId);
        }

        /**
         * Vendeurs escale (rôle 17) du même nom de lieu, y compris les attributions inactives.
         *
         * @param string $ekey
         * @param string $nom
         * @param string $valeur
         * @param int[] $ops
         * @return array
         */
        public function vendeurs_par_nom_escale($ekey, $nom, $valeur, array $ops)
        {
            if (!$this->db->field_exists('vente_escale_value', 'attributions_role')
                || !$this->db->field_exists('vente_escale_label', 'attributions_role')
            ) {
                return array();
            }
            $nom = trim((string) $nom);
            $valeur = str_replace('|', '~', trim((string) $valeur));
            $ids = array();
            foreach ($ops as $id) {
                $id = (int) $id;
                if ($id > 0) {
                    $ids[$id] = $id;
                }
            }
            $parts = array();
            $binds = array($ekey);
            if ($nom !== '') {
                $parts[] = 'UPPER(TRIM(ar.vente_escale_label)) = UPPER(TRIM(?))';
                $binds[] = $nom;
            }
            if ($valeur !== '') {
                $parts[] = "REPLACE(TRIM(ar.vente_escale_value), '|', '~') = ?";
                $binds[] = $valeur;
            }
            if ($ids) {
                $parts[] = 'ar.roleattribut IN (' . implode(',', $ids) . ')';
            }
            $this->load->helper('role17_context');
            $codesLieu = array();
            if ($nom !== '' && function_exists('role17_codes_gaexp_par_nom')) {
                foreach (role17_codes_gaexp_par_nom($nom) as $codeLieu) {
                    $codesLieu[$codeLieu] = $codeLieu;
                }
            }
            if ($valeur !== '' && function_exists('role17_code_gaexp_lieu') && strpos($valeur, 'escale~') === 0) {
                $codeValeur = role17_code_gaexp_lieu($valeur);
                if ($codeValeur !== '') {
                    $codesLieu[$codeValeur] = $codeValeur;
                }
            }
            if ($codesLieu) {
                $inLieu = array();
                foreach ($codesLieu as $codeLieu) {
                    $inLieu[] = $this->db->escape($codeLieu);
                }
                $parts[] = 'ul.guser IN (' . implode(',', $inLieu) . ')';
            }
            if (!$parts) {
                return array();
            }
            $rows = $this->db->query(
                "SELECT ar.roleattribut,
                        COALESCE(
                            NULLIF(TRIM(CONCAT(IFNULL(u.first_name,''), ' ', IFNULL(u.last_name,''))), ''),
                            NULLIF(TRIM(cu.username), ''),
                            CONCAT(ar.roleattribut, '')
                        ) AS username
                 FROM attributions_role ar
                 JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                 JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                 JOIN utilisateurs u ON cu.userlog_id = u.uid
                 JOIN entreprise e ON u.cle_comp = e.ekey
                 WHERE e.ekey = ?
                   AND ar.userole = 17
                   AND (" . implode(' OR ', $parts) . ")
                 ORDER BY username ASC",
                $binds
            )->result();

            return is_array($rows) ? $rows : array();
        }

        public function get_escales_vente_lieu($ekey, $gid)
        {
            if (!$this->db->field_exists('vente_escale_value', 'attributions_role')
                || !$this->db->field_exists('vente_escale_label', 'attributions_role')
            ) {
                return array();
            }
            $lieu = $this->_sql_ul_guser_lieu($gid, 'ul');
            $rows = $this->db->query(
                "SELECT ar.roleattribut,
                        g.idengare AS guser,
                        g.garenom,
                        ar.vente_escale_id_lignes,
                        ar.vente_escale_value,
                        ar.vente_escale_label,
                        l.nom_ligne,
                        u.first_name,
                        u.last_name,
                        u.phone,
                        r.type_rols,
                        COALESCE(
                            NULLIF(TRIM(CONCAT(IFNULL(u.first_name,''), ' ', IFNULL(u.last_name,''))), ''),
                            NULLIF(TRIM(cu.username), ''),
                            CONCAT(ar.roleattribut, '')
                        ) AS agent_nom
                 FROM attributions_role ar
                 JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                 JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                 JOIN utilisateurs u ON cu.userlog_id = u.uid
                 JOIN user_roles r ON ar.userole = r.id_rols
                 JOIN gares g ON ul.guser = g.idengare
                 JOIN entreprise e ON u.cle_comp = e.ekey
                 LEFT JOIN lignes l ON l.ident_ligne = ar.vente_escale_id_lignes
                 WHERE e.ekey = ?
                   AND ar.userole = 17
                   AND IFNULL(ar.activer_role, 0) = 0
                   AND IFNULL(ul.comptactif, 0) = 0
                   AND ar.vente_escale_value IS NOT NULL
                   AND TRIM(ar.vente_escale_value) <> ''
                   AND (
                        1=1 {$lieu}
                        OR EXISTS (
                            SELECT 1
                            FROM itineraire_escales ie
                            JOIN gares ge ON UPPER(TRIM(ge.garenom)) = UPPER(TRIM(ie.nom_escale))
                            WHERE ie.actif_escale = 1
                              AND REPLACE(TRIM(ar.vente_escale_value), '|', '~') = CONCAT('escale~', ie.id_escale)
                              AND (ge.idengare = {$this->db->escape($gid)} OR ge.codegares = {$this->db->escape($gid)})
                        )
                   )
                 ORDER BY ar.vente_escale_label ASC, agent_nom ASC",
                array($ekey)
            )->result();
            return is_array($rows) ? $rows : array();
        }

        public function usergt($cid, $uid)
        {
            
                return $this->db->query(
                    "SELECT * FROM compte_user cu
                    JOIN utilisateurs u ON cu.userlog_id = u.uid
                    JOIN entreprise e ON u.cle_comp = e.ekey
                    WHERE e.ekey = '$cid'
                    AND u.uid = '$uid'")->row();
            
        }
        
        public function get($pk, $u)
        {
            
                return $this->db->query(
                "SELECT * FROM attributions_role ar
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                WHERE cu.cpuser_id = '$pk'
                AND ar.userole = '$u'
                AND ar.activer_role = 0
                AND ul.comptactif = 0
                AND ar.activeattrib = 1
                AND cu.is_conect = 1")->row();
        }

        public function usget($id, $g)
        {
            
            return $this->db->query(
                "SELECT * FROM compte_user cu
                JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
                JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                WHERE cu.cpuser_id = '$id'
                AND ar.activer_role = 0
                AND ul.comptactif = 0
                AND ul.guser = '$g'
                AND ar.activeattrib = 1
                AND cu.is_conect = 1")->row();
        }

        public function usget1($id, $g)
        {
            
            return $this->db->query(
                "SELECT * FROM compte_user cu
                JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
                JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                WHERE ar.roleattribut = '$id'
                AND ar.activer_role = 0
                AND ul.comptactif = 0
                AND ul.guser = '$g'
                AND ar.activeattrib = 1
                AND cu.is_conect = 1")->row();
        }

        public function getu($user_id)
        {
                return $this->db->query(
                    "SELECT * FROM compte_user cu
                    JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
                    JOIN utilisateurs u ON cu.userlog_id = u.uid
                    JOIN entreprise e ON u.cle_comp = e.ekey
                    WHERE cu.cpuser_id = '$user_id'
                    AND cu.activer = 0")->row();
        }

        public function getusercompte($cd, $g)
        {
                return $this->db->query(
                    "SELECT * FROM compte_user cu
                    JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
                    JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                    JOIN utilisateurs u ON cu.userlog_id = u.uid
                    JOIN user_roles r ON ar.userole = r.id_rols
                    JOIN gares g ON ul.guser = g.idengare
                    JOIN entreprise e ON u.cle_comp = e.ekey
                    WHERE e.ekey = '$cd'
                    AND g.idengare = '$g'
                    AND ar.userole IN (5,4)")->result();
        }

        public function getusercomte($cd, $g)
        {
                return $this->db->query(
                    "SELECT * FROM compte_user cu
                    JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
                    JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                    JOIN utilisateurs u ON cu.userlog_id = u.uid
                    JOIN user_roles r ON ar.userole = r.id_rols
                    JOIN gares g ON ul.guser = g.idengare
                    JOIN entreprise e ON u.cle_comp = e.ekey
                    WHERE e.ekey = '$cd'
                    AND g.idengare = '$g'")->result();
        }

        public function getjours($ckey, $idconx, $g)
        {
            $today = mdate("%Y-%m-%d", now('UTC'));
            $ckey = $this->db->escape_str($ckey);
            $idconx = (int) $idconx;
            $g = $this->db->escape_str($g);

            // Session active (cas normal).
            $row = $this->db->query(
                "SELECT * FROM compte_user cu
                JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
                JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN user_roles r ON ar.userole = r.id_rols
                JOIN gares g ON ul.guser = g.idengare
                JOIN entreprise e ON u.cle_comp = e.ekey
                WHERE e.ekey = '{$ckey}'
                AND ar.roleattribut = {$idconx}
                AND g.idengare = '{$g}'
                AND cu.is_conect = 1
                AND ar.activeattrib = 1
                AND cu.date_conect <= '{$today}'
                AND ar.activer_role = 0
                AND ul.comptactif = 0"
            )->row();
            if ($row) {
                return $row;
            }

            // Après arrêt / idle logout (is_conect=0, activeattrib=0) :
            // la page compte + rapport mobile doivent encore résoudre l'opérateur.
            return $this->db->query(
                "SELECT * FROM compte_user cu
                JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
                JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN user_roles r ON ar.userole = r.id_rols
                JOIN gares g ON ul.guser = g.idengare
                JOIN entreprise e ON u.cle_comp = e.ekey
                WHERE e.ekey = '{$ckey}'
                AND ar.roleattribut = {$idconx}
                AND g.idengare = '{$g}'
                AND cu.date_conect <= '{$today}'
                AND ar.activer_role = 0
                AND ul.comptactif = 0
                ORDER BY ar.activeattrib DESC, cu.is_conect DESC
                LIMIT 1"
            )->row();
        }

        public function get_user($cid, $gid)
        {
            return $this->db->query(
                "SELECT * FROM compte_user cu
                JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
                JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN user_roles r ON ar.userole = r.id_rols
                JOIN gares g ON ul.guser = g.idengare
                JOIN entreprise e ON u.cle_comp = e.ekey
                WHERE e.ekey = '$cid'
                AND ul.guser = '$gid'
                AND ar.userole IN(6, 5, 15, 17)
                AND ar.activer_role = 0
                AND ul.comptactif = 0")->result();
        }

        public function get_user2($cid, $gid)
        {
            return $this->db->query(
                "SELECT * FROM compte_user cu
                JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
                JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN user_roles r ON ar.userole = r.id_rols
                JOIN gares g ON ul.guser = g.idengare
                JOIN entreprise e ON u.cle_comp = e.ekey
                WHERE e.ekey = '$cid'
                AND ul.guser = '$gid'
                AND ar.userole IN(6, 10)
                AND ar.activer_role = 0
                AND ul.comptactif = 0")->result();
        }

        public function get_userus2($cid, $gid)
        {
            return $this->db->query(
                "SELECT * FROM compte_user cu
                JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
                JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN user_roles r ON ar.userole = r.id_rols
                JOIN gares g ON ul.guser = g.idengare
                JOIN entreprise e ON u.cle_comp = e.ekey
                WHERE e.ekey = '$cid'
                AND ul.guser = '$gid'
                AND ar.userole IN(6, 10)")->result();
        }

        public function get_es2($cid, $gid)
        {
            return $this->db->query(
                "SELECT * FROM compte_user cu
                JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
                JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN user_roles r ON ar.userole = r.id_rols
                JOIN gares g ON ul.guser = g.idengare
                JOIN entreprise e ON u.cle_comp = e.ekey
                WHERE e.ekey = '$cid'
                AND ul.guser = '$gid'
                AND ar.userole = 17")->result();
        }

        public function get_es2ad($cid)
        {
            return $this->db->query(
                "SELECT * FROM compte_user cu
                JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
                JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN user_roles r ON ar.userole = r.id_rols
                JOIN gares g ON ul.guser = g.idengare
                JOIN entreprise e ON u.cle_comp = e.ekey
                WHERE e.ekey = '$cid'
                AND ar.userole = 17")->result();
        }
        
        public function get_userbg2ad($cid)
        {
            return $this->db->query(
                "SELECT * FROM compte_user cu
                JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
                JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN user_roles r ON ar.userole = r.id_rols
                JOIN gares g ON ul.guser = g.idengare
                JOIN entreprise e ON u.cle_comp = e.ekey
                WHERE e.ekey = '$cid'
                AND ar.userole = 12")->result();
        }
        
        public function get_userbg2($cid, $gid)
        {
            return $this->db->query(
                "SELECT * FROM compte_user cu
                JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
                JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN user_roles r ON ar.userole = r.id_rols
                JOIN gares g ON ul.guser = g.idengare
                JOIN entreprise e ON u.cle_comp = e.ekey
                WHERE e.ekey = '$cid'
                AND ul.guser = '$gid'
                AND ar.userole = 12")->result();
        }
        public function get_user2ad($cid)
        {
            return $this->db->query(
                "SELECT * FROM compte_user cu
                JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
                JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN user_roles r ON ar.userole = r.id_rols
                JOIN gares g ON ul.guser = g.idengare
                JOIN entreprise e ON u.cle_comp = e.ekey
                WHERE e.ekey = '$cid'
                AND ar.userole IN(6, 10)")->result();
        }

        /**
         * Libellé liste déroulante = NOM Prénom (comme triactifs / recette globale).
         * Fallback : login, puis roleattribut.
         */
        protected function _sql_display_username($u = 'u', $cu = 'cu', $ar = 'ar')
        {
            $u = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $u);
            $cu = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $cu);
            $ar = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $ar);
            return "COALESCE(
                NULLIF(TRIM(CONCAT(IFNULL({$u}.first_name,''), ' ', IFNULL({$u}.last_name,''))), ''),
                NULLIF(TRIM({$cu}.username), ''),
                {$ar}.roleattribut
            ) AS username";
        }

        /**
         * Guichetiers ticket (rôles 6/10/12/17) — même libellé + lieu que la recette globale.
         */
        public function get_user5($cid, $gid)
        {
            return $this->get_users_tri_lieu($cid, $gid, 'ticket');
        }

        /**
         * Opérateurs bagage / guichet (rôles 6/12/17) — libellé NOM Prénom.
         */
        public function get_userop5($cid, $gid)
        {
            return $this->get_users_tri_lieu($cid, $gid, 'bagage');
        }

        /**
         * Vendeurs escale (rôle 17) — libellé NOM Prénom.
         */
        public function get_useresc5($cid, $gid)
        {
            $lieu = $this->_sql_ul_guser_lieu($gid, 'ul');
            $label = $this->_sql_display_username();
            $rows = $this->db->query(
                "SELECT DISTINCT ar.roleattribut,
                        u.first_name, u.last_name,
                        {$label}
                FROM compte_user cu
                JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
                JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN entreprise e ON u.cle_comp = e.ekey
                WHERE e.ekey = ?
                AND ar.userole = 17
                AND IFNULL(ar.activer_role, 0) = 0
                {$lieu}
                ORDER BY username ASC",
                array($cid)
            )->result();
            return is_array($rows) ? $rows : array();
        }

        /**
         * Opérateurs (rôles 6/5/10/17) — même source/libellé que triactifs type=op.
         */
        public function gverus($cid, $gid)
        {
            return $this->get_users_tri_lieu($cid, $gid, 'op');
        }

        public function get_userad3($cid)
        {
            return $this->db->query(
                "SELECT * FROM compte_user cu
                JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
                JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN user_roles r ON ar.userole = r.id_rols
                JOIN gares g ON ul.guser = g.idengare
                JOIN entreprise e ON u.cle_comp = e.ekey
                WHERE e.ekey = '$cid'
                AND ar.userole IN(6, 5, 10, 12, 17)")->result();
        }
        public function get_cuser($cid, $gid)
        {
            return $this->get_chefs_gare($cid, $gid);
        }

        /** Chefs guichet actifs sur une gare (validation arrêt de compte par le caissier). */
        public function get_chefs_gare($cid, $gid)
        {
            return $this->db->query(
                "SELECT * FROM compte_user cu
                JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
                JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN user_roles r ON ar.userole = r.id_rols
                JOIN gares g ON ul.guser = g.idengare
                JOIN entreprise e ON u.cle_comp = e.ekey
                WHERE e.ekey = '$cid'
                AND ul.guser = '$gid'
                AND ar.userole IN(5, 16)
                AND ar.activer_role = 0
                ORDER BY u.first_name ASC, u.last_name ASC")->result();
        }

        /**
         * Agents dont le roleattribut est dans la liste (cartes validation escale).
         *
         * @param string $cid
         * @param int[] $ops
         * @return array
         */
        public function get_by_roleattributs($cid, array $ops)
        {
            $op_sql = recette_role_ops_in_sql('ar.roleattribut', $ops);

            return $this->db->query(
                "SELECT * FROM compte_user cu
                JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
                JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN user_roles r ON ar.userole = r.id_rols
                JOIN gares g ON ul.guser = g.idengare
                JOIN entreprise e ON u.cle_comp = e.ekey
                WHERE e.ekey = '$cid'
                AND ar.activer_role = 0
                {$op_sql}
                ORDER BY u.first_name ASC, u.last_name ASC"
            )->result();
        }

        /**
         * Adjoints caisse (18) actifs sur la gare — file confirmation principal (option B).
         */
        public function get_adjoints_gare($cid, $gid)
        {
            return $this->db->query(
                "SELECT * FROM compte_user cu
                JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
                JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN user_roles r ON ar.userole = r.id_rols
                JOIN gares g ON ul.guser = g.idengare
                JOIN entreprise e ON u.cle_comp = e.ekey
                WHERE e.ekey = ?
                AND ul.guser = ?
                AND ar.userole = 18
                AND ar.activer_role = 0
                AND ul.comptactif = 0
                ORDER BY u.first_name ASC, u.last_name ASC",
                array($cid, $gid)
            )->result();
        }
        
        
        public function get_usercp($cid, $gid)
        {
            return $this->db->query(
                "SELECT * FROM compte_user cu
                JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
                JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN user_roles r ON ar.userole = r.id_rols
                JOIN gares g ON ul.guser = g.idengare
                JOIN entreprise e ON u.cle_comp = e.ekey
                WHERE e.ekey = '$cid'
                AND ul.guser = '$gid'
                AND ar.userole = 4")->result();
        }

        public function gets_usercp($cid, $gid)
        {
            return $this->db->query(
                "SELECT * FROM compte_user cu
                JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
                JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN user_roles r ON ar.userole = r.id_rols
                JOIN gares g ON ul.guser = g.idengare
                JOIN entreprise e ON u.cle_comp = e.ekey
                WHERE e.ekey = '$cid'
                AND ul.guser = '$gid'
                AND ar.userole = 4")->result();
        }

        public function get_userad($cid)
        {
            return $this->db->query(
                "SELECT * FROM compte_user cu
                JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
                JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN user_roles r ON ar.userole = r.id_rols
                JOIN gares g ON ul.guser = g.idengare
                JOIN entreprise e ON u.cle_comp = e.ekey
                WHERE e.ekey = '$cid'
                AND ar.userole IN(6, 5, 12, 15, 17)")->result();
        }

        public function get_cuserad($cid)
        {
            return $this->db->query(
                "SELECT * FROM compte_user cu
                JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
                JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN user_roles r ON ar.userole = r.id_rols
                JOIN gares g ON ul.guser = g.idengare
                JOIN entreprise e ON u.cle_comp = e.ekey
                WHERE e.ekey = '$cid'
                AND ar.userole IN (5, 16)")->result();
        }
        
        
        public function get_usercpad($cid)
        {
            return $this->db->query(
                "SELECT * FROM compte_user cu
                JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
                JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN user_roles r ON ar.userole = r.id_rols
                JOIN gares g ON ul.guser = g.idengare
                JOIN entreprise e ON u.cle_comp = e.ekey
                WHERE e.ekey = '$cid'
                AND ar.userole = 4")->result();
        }

        //usercaisse
        
        public function caissejours($ckey, $g, $ic, $idconx)
        {
            $today = mdate("%Y-%m-%d", now('UTC'));
                        
            return $this->db->query("SELECT * FROM compte_user cu
                JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
                JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN user_roles r ON ar.userole = r.id_rols
                JOIN recette re ON re.idopera = ar.roleattribut
                JOIN caisse cs ON re.idcaisse = cs.id_caiss
                JOIN gares g ON cs.gexp_caiss = g.idengare
                JOIN entreprise e ON u.cle_comp = e.ekey
                WHERE e.ekey = '$ckey'
                AND ar.roleattribut = '$idconx'
                AND cu.is_conect = 1
                AND ar.activeattrib = 1
                AND ar.activer_role = 0
                AND ul.guser = '$g'
                AND cs.id_caiss = '$ic'
                AND cu.date_conect <= '$today'")->row();
        }
        
        
       public function get_useradd($cid, $g)
        {
            return $this->db->query(
                "SELECT * FROM compte_user cu
                JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
                JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN user_roles r ON ar.userole = r.id_rols
                JOIN gares g ON ul.guser = g.idengare
                JOIN entreprise e ON u.cle_comp = e.ekey
                WHERE e.ekey = '$cid'
                AND ul.guser = '$g'
                AND ar.userole IN(6, 5, 12, 15, 17)")->result();
        }
        // all user in gare
        public function getusergare1($cd, $gid, $user_id = FALSE)
        {
            if ($user_id === FALSE) {
                return $this->db->query(
                    "SELECT * FROM attributions_role ar
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                    JOIN utilisateurs u ON cu.userlog_id = u.uid
                    JOIN user_roles r ON ar.userole = r.id_rols
                    JOIN gares g ON ul.guser = g.idengare
                    JOIN compagnies c ON g.compagniegare = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cd'
                    AND ul.guser = '$gid'
                    AND ar.activer_role = 0")->result();
            }

            $user_id = $this->resolve_gare_operateur_hint($cd, $gid, $user_id);

            return $this->db->query(
                "SELECT * FROM attributions_role ar
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN user_roles r ON ar.userole = r.id_rols
                JOIN gares g ON ul.guser = g.idengare
                JOIN compagnies c ON g.compagniegare = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cd'
                AND ul.guser = '$gid'
                AND ar.roleattribut = '$user_id'
                AND ar.activer_role = 0")->row();
        }

        /**
         * Force le roleattribut de l'agent connecté sur une gare (sauf superviseur 1/2).
         *
         * @param string $ekey
         * @param string $gare_id
         * @param mixed $user_id hint URL (roleattribut ou cpuser_id)
         * @return mixed
         */
        /**
         * Autorise la résolution d'un roleattribut « étranger » (lecture seule, pas navigation).
         */
        protected function _hint_allowed_foreign_lookup($ekey, $gare_id, $normalized_ra, $caller_userole)
        {
            $normalized_ra = (int) $normalized_ra;
            // Existence sur la gare (y compris compte désactivé : validation caisse).
            if ($normalized_ra <= 0
                || !$this->roleattribut_exists_on_gare($normalized_ra, $gare_id, $ekey, false)) {
                return false;
            }

            if (recette_role_is_validateur_principal($caller_userole)
                || recette_role_is_validateur_adjoint($caller_userole)
                || in_array((string) $caller_userole, array('1', '2'), true)
                || (function_exists('roleattribut_guard_is_cashbox_consultant')
                    && roleattribut_guard_is_cashbox_consultant())
                || in_array((string) $caller_userole, array('13', '14'), true)) {
                return true;
            }

            if (function_exists('validerecette_is_vendeur_userole')
                && validerecette_is_vendeur_userole($caller_userole)) {
                $row = $this->db->query(
                    "SELECT ar.userole FROM attributions_role ar
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    WHERE ar.roleattribut = ?
                    AND ul.guser = ?
                    LIMIT 1",
                    array($normalized_ra, $gare_id)
                )->row();

                return $row && recette_role_is_saisie($row->userole);
            }

            return false;
        }

        public function resolve_gare_operateur_hint($ekey, $gare_id, $user_id)
        {
            if ($user_id === null || $user_id === '' || $user_id === false) {
                return $user_id;
            }

            if (!$this->session->userdata('agent')) {
                return $user_id;
            }

            $agent = $this->session->agent;
            $cpuser_id = (int) $agent->cpuser_id;
            $userole = (int) $agent->userole;
            $normalized = (int) $this->roleattribut_hint_on_gare($gare_id, $user_id, $ekey);

            if (in_array((string) $userole, array('1', '2'), true)) {
                return $normalized > 0 ? $normalized : $user_id;
            }

            $target = $this->roleattribut_for_agent_on_gare($cpuser_id, $userole, $gare_id);

            if ($this->roleattribut_hint_owned_by_agent($user_id, $cpuser_id, $userole, $gare_id, $ekey)) {
                return $normalized > 0 ? $normalized : (int) $user_id;
            }

            if ($normalized > 0 && ($target === null || $normalized !== (int) $target)
                && $this->_hint_allowed_foreign_lookup($ekey, $gare_id, $normalized, $userole)) {
                return $normalized;
            }

            if ($target !== null) {
                return $target;
            }

            if (!empty($agent->roleattribut)) {
                return (int) $agent->roleattribut;
            }

            return $normalized > 0 ? $normalized : $user_id;
        }

        public function getusergare($cd, $gid, $user_id)
        {
            $user_id = $this->resolve_gare_operateur_hint($cd, $gid, $user_id);

            if (!$this->session->userdata('agent')) {
                return $this->_fetch_gare_operateur_row($cd, $gid, $user_id);
            }

            $agent = $this->session->agent;
            $cpuser_id = (int) $agent->cpuser_id;
            $userole = (int) $agent->userole;
            $target = $this->roleattribut_for_agent_on_gare($cpuser_id, $userole, $gid);

            if ($target !== null && (int) $user_id === (int) $target) {
                $own = $this->_fetch_own_gare_operateur_row($cd, $gid, $cpuser_id, $userole);
                if ($own) {
                    return $own;
                }
            }

            return $this->_fetch_gare_operateur_row($cd, $gid, $user_id);
        }

        /**
         * Lecture opérateur sur une gare (requête seule, sans bascule activeattrib).
         *
         * @param string $cd
         * @param string $gid
         * @param int|string $user_id
         * @return object|null
         */
        protected function _fetch_gare_operateur_row($cd, $gid, $user_id)
        {
            $cd = $this->db->escape_str($cd);
            $gid = $this->db->escape_str($gid);
            $roleattribut = (int) $this->roleattribut_hint_on_gare($gid, $user_id, $cd);
            if ($roleattribut <= 0) {
                return null;
            }

            return $this->db->query(
                "SELECT * FROM attributions_role ar
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN user_roles r ON ar.userole = r.id_rols
                JOIN gares g ON ul.guser = g.idengare
                JOIN compagnies c ON g.compagniegare = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cd'
                AND ul.guser = '$gid'
                AND ar.roleattribut = " . (int) $roleattribut . "
                AND ar.activeattrib = 1
                AND ar.activer_role = 0
                AND ul.comptactif = 0
                AND cu.is_conect = 1"
            )->row();
        }

        /**
         * Attribution active de l'agent connecté sur une gare précise (rafraîchissement session).
         *
         * @return object|null
         */
        public function get_on_gare($cpuser_id, $userole, $gare_id)
        {
            return $this->db->query(
                "SELECT * FROM attributions_role ar
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                WHERE cu.cpuser_id = ?
                AND ar.userole = ?
                AND ul.guser = ?
                AND ar.activer_role = 0
                AND ul.comptactif = 0
                AND ar.activeattrib = 1
                AND cu.is_conect = 1",
                array((int) $cpuser_id, (int) $userole, (string) $gare_id)
            )->row();
        }

        /**
         * Fiche opérateur de l'agent connecté sur une gare (jamais un autre cpuser_id).
         *
         * @return object|null
         */
        protected function _fetch_own_gare_operateur_row($cd, $gid, $cpuser_id, $userole)
        {
            $cd = $this->db->escape_str($cd);
            $gid = $this->db->escape_str($gid);

            return $this->db->query(
                "SELECT * FROM attributions_role ar
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN user_roles r ON ar.userole = r.id_rols
                JOIN gares g ON ul.guser = g.idengare
                JOIN compagnies c ON g.compagniegare = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cd'
                AND ul.guser = '$gid'
                AND ul.uid_usercpte = " . (int) $cpuser_id . "
                AND ar.userole = " . (int) $userole . "
                AND ar.activer_role = 0
                AND ul.comptactif = 0
                AND cu.is_conect = 1"
            )->row();
        }

        public function getusergar($cd, $gid, $user_id)
        {
            $user_id = $this->resolve_gare_operateur_hint($cd, $gid, $user_id);
            if ((int) $user_id <= 0) {
                return null;
            }

            return $this->db->query(
                "SELECT * FROM attributions_role ar
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN user_roles r ON ar.userole = r.id_rols
                JOIN gares g ON ul.guser = g.idengare
                JOIN compagnies c ON g.compagniegare = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cd'
                AND ul.guser = '$gid'
                AND ar.roleattribut = '$user_id'
                AND ar.activer_role = 0
                AND ul.comptactif = 0")->row();
            
        }

        /**
         * Même lecture que getusergar, y compris compte / rôle désactivés
         * (consultation validation caisse principale).
         * Ne passe PAS par resolve_gare_operateur_hint : les rôles 13/14
         * doivent pouvoir charger un caissier (4) sans être remappés sur leur propre RA.
         */
        public function getusergar_any($cd, $gid, $user_id)
        {
            $user_id = (int) $user_id;
            if ($user_id <= 0) {
                return null;
            }

            $cd = $this->db->escape_str($cd);
            $gid = $this->db->escape_str($gid);

            return $this->db->query(
                "SELECT * FROM attributions_role ar
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN user_roles r ON ar.userole = r.id_rols
                JOIN gares g ON ul.guser = g.idengare
                JOIN compagnies c ON g.compagniegare = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cd'
                AND ul.guser = '$gid'
                AND ar.roleattribut = '$user_id'
                LIMIT 1"
            )->row();
        }

        public function usergare($cd, $gid, $user_id = FALSE)
        {
            if ($user_id === FALSE) {
                return $this->db->query(
                    "SELECT * FROM compte_user cu
                    JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
                    JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                    JOIN utilisateurs u ON cu.userlog_id = u.uid
                    JOIN user_roles r ON ar.userole = r.id_rols
                    JOIN gares g ON ul.guser = g.idengare
                    JOIN compagnies c ON g.compagniegare = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cd'
                    AND ul.guser = '$gid'
                    AND ar.activer_role = 0
                    AND ul.comptactif = 0")->result();
            }else
                return $this->db->query(
                    "SELECT * FROM compte_user cu
                    JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
                    JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                    JOIN utilisateurs u ON cu.userlog_id = u.uid
                    JOIN user_roles r ON ar.userole = r.id_rols
                    JOIN gares g ON ul.guser = g.idengare
                    JOIN compagnies c ON g.compagniegare = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cd'
                    AND ul.guser = '$gid'
                    AND ar.roleattribut = '$user_id'
                    AND ar.activer_role = 0
                    AND ul.comptactif = 0")->row();
            
        }

        /**
         * Contexte compte/gare pour pages admin (rôles attribués).
         * @param bool $actif_only si false : inclut rôles/gares désactivés (ex. après toggle activer_role)
         */
        public function ugare($cd, $gid, $user_id, $actif_only = true)
        {
                $cd = $this->db->escape($cd);
                $gid = $this->db->escape($gid);
                $user_id = $this->db->escape($user_id);
                $actifSql = $actif_only
                    ? 'AND ar.activer_role = 0 AND ul.comptactif = 0'
                    : '';
                $row = $this->db->query(
                    "SELECT cu.*, ul.*, u.*, g.*, ar.roleattribut, ar.userole, ar.activer_role, r.type_rols
                    FROM compte_user cu
                    JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
                    JOIN utilisateurs u ON cu.userlog_id = u.uid
                    JOIN gares g ON ul.guser = g.idengare
                    JOIN compagnies c ON g.compagniegare = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    LEFT JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                    LEFT JOIN user_roles r ON ar.userole = r.id_rols
                    WHERE e.ekey = {$cd}
                    AND ul.guser = {$gid}
                    AND ul.uid_login = {$user_id}
                    {$actifSql}
                    ORDER BY IFNULL(ar.activer_role, 1) ASC, ar.roleattribut ASC
                    LIMIT 1"
                )->row();
                // Sans aucune attribution : identité compte/gare seule (Retour garecompte).
                if (!$row && !$actif_only) {
                    $row = $this->db->query(
                        "SELECT cu.*, ul.*, u.*, g.*
                        FROM compte_user cu
                        JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
                        JOIN utilisateurs u ON cu.userlog_id = u.uid
                        JOIN gares g ON ul.guser = g.idengare
                        JOIN compagnies c ON g.compagniegare = c.cle_compagnie
                        JOIN entreprise e ON c.id_entrep = e.id_entreprise
                        WHERE e.ekey = {$cd}
                        AND ul.guser = {$gid}
                        AND ul.uid_login = {$user_id}
                        LIMIT 1"
                    )->row();
                }
                return $row;
        }

        
        public function conuser($cd, $gid, $ur, $u)
        {
            
                return $this->db->query(
                    "SELECT * FROM compte_user cu
                    JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
                    JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                    JOIN utilisateurs u ON cu.userlog_id = u.uid
                    JOIN user_roles r ON ar.userole = r.id_rols
                    JOIN gares g ON ul.guser = g.idengare
                    JOIN compagnies c ON g.compagniegare = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cd'
                    AND ul.guser = '$gid'
                    AND ar.userole = '$ur'
                    AND cu.cpuser_id = '$u'
                    AND ul.comptactif = 0")->row();
            
        }

        public function lookedfor($username, $upassword)
        {
            $query = $this->db->query(
                "SELECT * FROM compte_user cu
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN entreprise e ON u.cle_comp = e.ekey
                WHERE BINARY cu.username = " . $this->db->escape($username) . "
                AND BINARY cu.upassword = " . $this->db->escape($upassword));

            if ($query === false) {
                return false;
            }

            return $query->row();
        }

        /**
         * Récupère tous les comptes correspondant à un nom d'utilisateur
         * (sans filtrer sur le mot de passe). Utilisé par la connexion pour
         * vérifier le hash côté PHP (bcrypt ou ancien SHA-1).
         *
         * @return array|false Tableau de lignes, ou false en cas d'échec SQL.
         */
        public function find_all_by_username($username)
        {
            $query = $this->db->query(
                "SELECT * FROM compte_user cu
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN entreprise e ON u.cle_comp = e.ekey
                WHERE BINARY cu.username = " . $this->db->escape($username));

            if ($query === false) {
                return false;
            }

            return $query->result();
        }

        /**
         * Vérifie si un nom d'utilisateur est déjà pris (unicité globale).
         *
         * @param string $username
         * @param int|null $exclude_cpuser_id Compte à exclure (édition)
         */
        public function username_taken($username, $exclude_cpuser_id = null)
        {
            $username = trim((string) $username);
            if ($username === '') {
                return false;
            }

            if ($exclude_cpuser_id === null) {
                $row = $this->db->query(
                    "SELECT cpuser_id FROM compte_user WHERE BINARY username = ? LIMIT 1",
                    array($username)
                )->row();
            } else {
                $row = $this->db->query(
                    "SELECT cpuser_id FROM compte_user WHERE BINARY username = ? AND cpuser_id != ? LIMIT 1",
                    array($username, (int) $exclude_cpuser_id)
                )->row();
            }

            return $row !== null;
        }

        public function for($u)
        {
            return $this->db->query(
                "SELECT * FROM compte_user cu
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN entreprise e ON u.cle_comp = e.ekey
                WHERE cu.cpuser_id = '$u'")->row();
        }

        public function lookedfor1($u, $r)
        {
            return $this->db->query(
                "SELECT * FROM compte_user cu
                JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
                JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN user_roles r ON ar.userole = r.id_rols
                JOIN gares g ON ul.guser = g.idengare
                JOIN entreprise e ON u.cle_comp = e.ekey
                WHERE cu.cpuser_id = ?
                AND ar.userole = ?
                AND ar.activer_role = 0
                AND ul.comptactif = 0
                ORDER BY g.garenom, ul.guser", array($u, $r))->result();
        }

        /**
         * Gare active (activeattrib=1) pour bandeau identité.
         *
         * @return object|null
         */
        public function active_gare_for_role($cpuser_id, $userole)
        {
            return $this->db->query(
                "SELECT g.garenom, g.idengare, ul.guser
                FROM user_login ul
                JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                JOIN gares g ON ul.guser = g.idengare
                WHERE ul.uid_usercpte = ?
                AND ar.userole = ?
                AND ar.activeattrib = 1
                AND ar.activer_role = 0
                AND ul.comptactif = 0
                LIMIT 1",
                array((int) $cpuser_id, (int) $userole)
            )->row();
        }

        /**
         * Attribution d'un rôle sur une gare précise (connexion multi-gares).
         *
         * @return object|null
         */
        public function pick_attribution_on_gare($u, $r, $gare_id)
        {
            foreach ($this->lookedfor1($u, $r) as $att) {
                if ((string) $att->guser === (string) $gare_id) {
                    return $att;
                }
            }

            return null;
        }

        /**
         * Nombre de gares actives pour un compte / rôle.
         */
        public function count_gares_role($cpuser_id, $userole)
        {
            $row = $this->db->query(
                "SELECT COUNT(DISTINCT ul.guser) AS nb
                FROM user_login ul
                JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                WHERE ul.uid_usercpte = ?
                AND ar.userole = ?
                AND ar.activer_role = 0
                AND ul.comptactif = 0",
                array((int) $cpuser_id, (int) $userole)
            )->row();

            return $row ? (int) $row->nb : 0;
        }

        /**
         * Attribution à activer à la connexion (une seule gare si multi-gares).
         */
        public function pick_attribution_at_login($u, $r)
        {
            $atts = $this->lookedfor1($u, $r);
            if (empty($atts)) {
                return null;
            }

            if ($this->count_gares_role($u, $r) <= 1) {
                return $atts[0];
            }

            $actives = array();
            foreach ($atts as $att) {
                if ((int) $att->activeattrib === 1) {
                    $actives[] = $att;
                }
            }

            if (count($actives) === 1) {
                return $actives[0];
            }

            return $atts[0];
        }

        /**
         * Normalise un hint URL (roleattribut ou legacy cpuser_id) en roleattribut sur une gare.
         *
         * @param string $gare_id
         * @param int|string $hint
         * @param string|null $ekey
         * @return int
         */
        public function roleattribut_hint_on_gare($gare_id, $hint, $ekey = null)
        {
            $hint = (int) $hint;
            if ($hint <= 0) {
                return 0;
            }

            if ($this->roleattribut_exists_on_gare($hint, $gare_id, $ekey)) {
                return $hint;
            }

            $gare_id = $this->db->escape_str($gare_id);
            $ekey_sql = '';
            if ($ekey !== null && $ekey !== '') {
                $ekey_sql = 'AND e.ekey = ' . $this->db->escape($ekey);
            }

            $row = $this->db->query(
                "SELECT ar.roleattribut FROM attributions_role ar
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN entreprise e ON u.cle_comp = e.ekey
                WHERE ul.uid_usercpte = {$hint}
                AND ul.guser = '{$gare_id}'
                AND ar.activer_role = 0
                AND ul.comptactif = 0
                {$ekey_sql}
                LIMIT 1"
            )->row();

            if ($row && !empty($row->roleattribut)) {
                return (int) $row->roleattribut;
            }

            return $hint;
        }

        /**
         * Le hint URL (roleattribut) appartient-il à l'agent connecté sur cette gare ?
         * Les rôles 1/2 (superviseur) peuvent utiliser tout hint valide sur la gare.
         */
        public function roleattribut_hint_owned_by_agent($hint, $cpuser_id, $userole, $gare_id, $ekey = null)
        {
            $hint = (int) $hint;
            $cpuser_id = (int) $cpuser_id;
            $userole = (int) $userole;

            if ($hint <= 0) {
                return true;
            }

            $roleattribut = $this->roleattribut_hint_on_gare($gare_id, $hint, $ekey);

            if (in_array((string) $userole, array('1', '2'), true)) {
                return $this->roleattribut_exists_on_gare($roleattribut, $gare_id, $ekey);
            }

            $row = $this->db->query(
                "SELECT 1 AS ok FROM attributions_role ar
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                WHERE ar.roleattribut = ?
                AND ul.uid_usercpte = ?
                AND ar.userole = ?
                AND ul.guser = ?
                AND ar.activer_role = 0
                AND ul.comptactif = 0
                LIMIT 1",
                array($roleattribut, $cpuser_id, $userole, $gare_id)
            )->row();

            return $row !== null;
        }

        /**
         * Vérifie qu'une attribution existe sur la gare (superviseur).
         */
        public function roleattribut_exists_on_gare($roleattribut, $gare_id, $ekey = null, $require_active = true)
        {
            $roleattribut = (int) $roleattribut;
            if ($roleattribut <= 0) {
                return false;
            }

            $gare_id = $this->db->escape_str($gare_id);
            $ekey_sql = '';

            if ($ekey !== null && $ekey !== '') {
                $ekey_sql = 'AND e.ekey = ' . $this->db->escape($ekey);
            }

            $active_sql = $require_active
                ? 'AND ar.activer_role = 0 AND ul.comptactif = 0'
                : '';

            $row = $this->db->query(
                "SELECT 1 AS ok FROM attributions_role ar
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN entreprise e ON u.cle_comp = e.ekey
                WHERE ar.roleattribut = {$roleattribut}
                AND ul.guser = '{$gare_id}'
                {$active_sql}
                {$ekey_sql}
                LIMIT 1"
            )->row();

            return $row !== null;
        }

        /**
         * roleattribut de l'agent sur une gare (même userole).
         *
         * @return int|null
         */
        public function roleattribut_for_agent_on_gare($cpuser_id, $userole, $gare_id)
        {
            $row = $this->db->query(
                "SELECT ar.roleattribut FROM attributions_role ar
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                WHERE ul.uid_usercpte = ?
                AND ul.guser = ?
                AND ar.userole = ?
                AND ar.activer_role = 0
                AND ul.comptactif = 0
                LIMIT 1",
                array((int) $cpuser_id, $gare_id, (int) $userole)
            )->row();

            if (!$row || empty($row->roleattribut)) {
                return null;
            }

            return (int) $row->roleattribut;
        }

        /**
         * Entrée dans une gare : bascule exclusive activeattrib + rafraîchit la session agent.
         * Isolation stricte : toujours le guichet de l'agent connecté (ticket, bagage 6/10/12/17, courrier, caisse…).
         * Les flux métier cross-utilisateur (validation caissier, profil vendeur) passent par getusergare/usergare.
         *
         * @return array{cpus:mixed,conex:object|null}
         */
        public function connect_gare_exclusive($ekey, $gare_id, $cpus_hint = null)
        {
            static $in_progress = false;

            if ($in_progress) {
                return array('cpus' => $cpus_hint, 'conex' => null);
            }

            if (!$this->session->userdata('agent')) {
                return array('cpus' => $cpus_hint, 'conex' => null);
            }

            $in_progress = true;

            $agent = $this->session->agent;
            $cpuser_id = (int) $agent->cpuser_id;
            $userole = (int) $agent->userole;
            $gare_id = $this->db->escape_str($gare_id);

            $target_roleattribut = $this->roleattribut_for_agent_on_gare($cpuser_id, $userole, $gare_id);

            if ($target_roleattribut === null) {
                $in_progress = false;
                return array('cpus' => null, 'conex' => null);
            }

            // Isolation stricte : l'URL (cpus_hint) ne peut jamais basculer l'espace vers un autre guichet.
            $cpus_resolved = (int) $target_roleattribut;

            $this->load->model('Role_attribution_model', 'm_roleattribution');
            if (!$this->m_roleattribution->activate_exclusive($cpuser_id, $userole, $cpus_resolved)) {
                $in_progress = false;
                return array('cpus' => null, 'conex' => null);
            }

            $conex = $this->_fetch_own_gare_operateur_row($ekey, $gare_id, $cpuser_id, $userole);

            $agent_fresh = $this->get_on_gare($cpuser_id, $userole, $gare_id);
            if (!$agent_fresh && $conex) {
                $agent_fresh = $conex;
            }
            if ($agent_fresh && (int) $agent_fresh->cpuser_id === $cpuser_id) {
                $this->session->set_userdata('agent', $agent_fresh);
            }

            $in_progress = false;

            return array('cpus' => $cpus_resolved, 'conex' => $conex);
        }

        public function attrib($u, $r)
        {
            // Gares où le rôle est disponible (pas seulement activeattrib=1),
            // pour que l'accueil liste toutes les gares sans toutes les activer (comptes multi-gares).
            return $this->db->query(
                "SELECT * FROM compte_user cu
                JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
                JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN user_roles r ON ar.userole = r.id_rols
                JOIN gares g ON ul.guser = g.idengare
                JOIN entreprise e ON u.cle_comp = e.ekey
                JOIN ville v ON g.villeid = v.id_ville
                WHERE cu.cpuser_id = ?
                AND ar.userole = ?
                AND ar.activer_role = 0
                AND ul.comptactif = 0
                ORDER BY g.garenom, ul.guser", array($u, $r))->result();
        }

        public function roleatt($u)
        {       
            // Une ligne par profil. Le choix de gare se fait ensuite sur l'accueil.
            // Colonnes explicites : MySQL 8 (ONLY_FULL_GROUP_BY) refuse SELECT * ... GROUP BY ar.userole.
            return $this->db->query(
                "SELECT r.id_rols, r.type_rols, cu.cpuser_id, ar.userole,
                        MIN(ar.roleattribut) AS roleattribut
                 FROM attributions_role ar
                 JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                 JOIN user_roles r ON ar.userole = r.id_rols
                 JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                 JOIN utilisateurs u ON cu.userlog_id = u.uid
                 WHERE cu.cpuser_id = ?
                 AND ar.activer_role = 0
                 AND ar.userole <> 22
                 GROUP BY r.id_rols, r.type_rols, cu.cpuser_id, ar.userole
                 ORDER BY r.type_rols", array($u))->result();
            
        }

        /**
         * Soldes caisse par gare pour la page d'accueil (évite N+1 dans index1).
         *
         * @param string $ekey
         * @param int $cpuser_id
         * @param string $userole
         * @param array $gare_ids
         * @return array keyed by idengare
         */
        public function soldes_accueil($ekey, $cpuser_id, $userole, array $gare_ids)
        {
            if (empty($gare_ids)) {
                return array();
            }

            $ekey = $this->db->escape_str($ekey);
            $cpuser_id = (int) $cpuser_id;
            $quoted_gares = array();
            foreach ($gare_ids as $gid) {
                $gid = trim((string) $gid);
                if ($gid === '') {
                    continue;
                }
                $quoted_gares[] = "'" . $this->db->escape_str($gid) . "'";
            }
            if (empty($quoted_gares)) {
                return array();
            }
            $in_gares = implode(',', $quoted_gares);
            $adjoint = ($userole === '18');
            // Admin / superviseur : total gare = profil caissier (4), toutes sous-gares
            // + caisses escale rattachées (même gexp_caiss / parent).
            $superviseur = in_array((string) $userole, array('1', '2'), true);

            $valid_versement = $adjoint ? 'v.validopad' : 'v.validop';
            $valid_recette = $adjoint ? 'r.operavalidad' : 'r.operavalid';
            $valid_depense = $adjoint ? 'd.opevalidad' : 'd.opevalid';
            $valid_depot = $adjoint ? 'dp.opvalidad' : 'dp.opvalid';

            // Flags actifs alignés sur la page caisse (principal vs adjoint).
            $actif_versement = $adjoint ? 'v.is_actifverserad = 1' : 'v.is_actifverser = 1';
            $actif_recette = $adjoint ? 'r.is_actifrecetad = 1' : 'r.is_actifrecet = 1';
            $actif_depense = $adjoint ? 'd.is_actifdepad = 1' : 'd.is_actifdep = 1';
            $actif_depot = $adjoint
                ? 'dp.is_validdepo = 1 AND dp.is_actifdepoad = 1'
                : 'dp.is_validdepo = 1';

            if ($superviseur) {
                // Caissier principal de la gare + tous ses RA (ex. BOB1=39 et DIS10=352),
                // pour que les écritures d'escale (sous-caisse, validop lieu) entrent dans le total.
                $attrib = "JOIN attributions_role ar ON ar.roleattribut = %s
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    WHERE ar.activer_role = 0
                    AND ul.comptactif = 0
                    AND ar.roleattribut IN (
                        SELECT ar2.roleattribut
                        FROM attributions_role ar0
                        JOIN user_login ul0 ON ar0.idgestcompte = ul0.uid_login
                        JOIN compte_user cu0 ON ul0.uid_usercpte = cu0.cpuser_id
                        JOIN compte_user cu2 ON cu2.userlog_id = cu0.userlog_id
                        JOIN user_login ul2 ON ul2.uid_usercpte = cu2.cpuser_id
                        JOIN attributions_role ar2 ON ar2.idgestcompte = ul2.uid_login
                        WHERE ar0.roleattribut = (
                            SELECT ar3.roleattribut
                            FROM attributions_role ar3
                            JOIN user_login ul3 ON ar3.idgestcompte = ul3.uid_login
                            WHERE ul3.guser = cs.gexp_caiss
                              AND ar3.userole = 4
                              AND ar3.activer_role = 0
                              AND ul3.comptactif = 0
                            ORDER BY ar3.activeattrib DESC, ar3.roleattribut ASC
                            LIMIT 1
                        )
                    )";
            } else {
                // Même personne, tous ses RA (gare + lieux d'escale), sans exiger ul.guser = gexp.
                $attrib = "JOIN attributions_role ar ON ar.roleattribut = %s
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                    WHERE cu.cpuser_id = '{$cpuser_id}'
                    AND ar.activer_role = 0
                    AND ul.comptactif = 0";
            }

            $entreprise = "JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise";

            // Toutes les caisses de la gare (principale + escales enfants).
            $filtre = "AND e.ekey = '{$ekey}'
                AND cs.gexp_caiss IN ({$in_gares})";

            $valid_flag_recette = $adjoint ? '' : 'AND r.is_validerecet = 1';
            $valid_flag_depense = $adjoint ? '' : 'AND d.is_validedep = 1';

            $versements = $this->db->query(
                "SELECT cs.gexp_caiss AS gare_id, SUM(v.montant_verser) AS montant
                FROM versements v
                JOIN caisse cs ON v.idcaisse_versement = cs.id_caiss
                {$entreprise}
                " . sprintf($attrib, $valid_versement) . "
                {$filtre}
                AND v.ferme_caisvers = 0
                AND {$actif_versement}
                AND TRIM(v.type_versement) <> 'Courrier'
                AND TRIM(v.type_versement) <> 'Bordereau_bancairecourrier'
                GROUP BY cs.gexp_caiss"
            )->result();

            $recettes = $this->db->query(
                "SELECT cs.gexp_caiss AS gare_id, SUM(r.montant_recet) AS montant
                FROM recette r
                JOIN caisse cs ON r.idcaisse = cs.id_caiss
                {$entreprise}
                " . sprintf($attrib, $valid_recette) . "
                {$filtre}
                AND r.ferme_caisrecet = 0
                AND {$actif_recette}
                {$valid_flag_recette}
                AND IFNULL(r.actif_rect, 0) = 0
                AND TRIM(r.type_recet) <> 'Courrier'
                GROUP BY cs.gexp_caiss"
            )->result();

            $depenses = $this->db->query(
                "SELECT cs.gexp_caiss AS gare_id, SUM(d.montant_depens) AS montant
                FROM depense d
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                {$entreprise}
                " . sprintf($attrib, $valid_depense) . "
                {$filtre}
                AND d.ferme_caisdep = 0
                AND {$actif_depense}
                {$valid_flag_depense}
                AND IFNULL(d.actif_deps, 0) = 0
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                GROUP BY cs.gexp_caiss"
            )->result();

            $depots = $this->db->query(
                "SELECT cs.gexp_caiss AS gare_id, SUM(dp.montant_depot) AS montant
                FROM depot dp
                JOIN caisse cs ON dp.idcaisse_depot = cs.id_caiss
                {$entreprise}
                " . sprintf($attrib, $valid_depot) . "
                {$filtre}
                AND dp.ferme_caisdepo = 0
                AND {$actif_depot}
                AND TRIM(dp.type_depot) <> 'Courrier'
                GROUP BY cs.gexp_caiss"
            )->result();

            $soldes = array();
            foreach ($gare_ids as $gid) {
                $soldes[$gid] = array('v' => 0, 'r' => 0, 'd' => 0, 'dp' => 0, 'solde' => 0);
            }

            foreach ($versements as $row) {
                $soldes[$row->gare_id]['v'] = (float) $row->montant;
            }
            foreach ($recettes as $row) {
                $soldes[$row->gare_id]['r'] = (float) $row->montant;
            }
            foreach ($depenses as $row) {
                $soldes[$row->gare_id]['d'] = (float) $row->montant;
            }
            foreach ($depots as $row) {
                $soldes[$row->gare_id]['dp'] = (float) $row->montant;
            }

            foreach ($soldes as $gid => $s) {
                $soldes[$gid]['solde'] = ($s['dp'] + $s['r']) - ($s['v'] + $s['d']);
            }

            return $soldes;
        }

        public function cpuseres($u)
        {
            return $this->db->query(
                "SELECT * FROM compte_user cu
                JOIN user_login ul ON ul.uid_usercpte = cu.cpuser_id
                JOIN attributions_role ar ON ar.idgestcompte = ul.uid_login
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                WHERE ar.roleattribut = '$u'")->row();
        }

        public function attcpus($u)
        {
            return $this->db->query(
                "SELECT * FROM attributions_role ar 
                WHERE ar.roleattribut = '$u'")->row();
        }

        /**
         * Tables / colonnes d'activité métier (bloquent la suppression).
         * Résultat mis en cache (évite information_schema en boucle).
         *
         * @return array{ra:array<int,array{0:string,1:string,2:string}>,cp:array<int,array{0:string,1:string,2:string}>}
         */
        protected function _activite_schema()
        {
            static $schema = null;
            if ($schema !== null) {
                return $schema;
            }

            $ra_defs = array(
                array('passager', 'idcptuser', 'tickets'),
                array('escalclients', 'iduseescal', 'tickets escale'),
                array('non_passager', 'cptus', 'tickets libres'),
                array('bagages', 'idoperabagage', 'bagages'),
                array('bagagesesc', 'idoperabagageesc', 'bagages escale'),
                array('courriers_exp', 'idoperateur', 'courriers'),
                array('courriers_expesc', 'idoperateuresc', 'courriers escale'),
                array('recette', 'idopera', 'recettes'),
                array('depense', 'idop_dep', 'dépenses'),
                array('depot', 'idop_depot', 'dépôts'),
                array('autresdepenses', 'idoperaconnect', 'autres dépenses'),
                array('envoibagages', 'idoperabagageenv', 'envois bagages'),
                array('depensescourriers', 'idopradepens', 'dépenses courrier'),
                array('bordereauquartier', 'idoperbord', 'bordereaux'),
                array('compte_bagage', 'idusercomptbg', 'comptes bagage'),
                array('report', 'idcpuserconect', 'reports'),
                array('travel_card_usage', 'seller_roleattribut', 'cartes voyage'),
            );
            $cp_defs = array(
                array('historique_modif_ticket', 'cpuser_id', 'historique tickets'),
                array('cash_closure_audit', 'created_by_cpuser_id', 'clôtures caisse'),
                array('fraud_control_events', 'actor_cpuser_id', 'contrôle fraude'),
                array('sale_approval_requests', 'requester_cpuser_id', 'demandes vente'),
                array('ticket_audit_log', 'actor_cpuser_id', 'audit tickets'),
                array('ticket_pricing_snapshot', 'seller_cpuser_id', 'tarification'),
                array('travel_card_usage', 'seller_cpuser_id', 'cartes voyage'),
                array('bon_millitaire', 'iduse', 'bons militaires'),
            );

            $ra = array();
            foreach ($ra_defs as $chk) {
                if ($this->db->table_exists($chk[0]) && $this->db->field_exists($chk[1], $chk[0])) {
                    $ra[] = $chk;
                }
            }
            $cp = array();
            foreach ($cp_defs as $chk) {
                if ($this->db->table_exists($chk[0]) && $this->db->field_exists($chk[1], $chk[0])) {
                    $cp[] = $chk;
                }
            }

            $schema = array('ra' => $ra, 'cp' => $cp);
            return $schema;
        }

        /**
         * Motifs bloquant la suppression d'un compte (activité métier déjà enregistrée).
         * Les attributions gare/rôle seules ne bloquent pas.
         *
         * @param int $cpuser_id
         * @return string[]
         */
        public function usage_reasons($cpuser_id)
        {
            $cpuser_id = (int) $cpuser_id;
            if ($cpuser_id <= 0) {
                return array('compte invalide');
            }

            $reasons = array();
            $schema = $this->_activite_schema();

            $ra_rows = $this->db->query(
                "SELECT ar.roleattribut
                FROM attributions_role ar
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                WHERE ul.uid_usercpte = ?",
                array($cpuser_id)
            )->result();

            $roleattributs = array();
            foreach ($ra_rows as $row) {
                $ra = (int) $row->roleattribut;
                if ($ra > 0) {
                    $roleattributs[$ra] = $ra;
                }
            }

            if (!empty($roleattributs)) {
                $in = implode(',', $roleattributs);
                foreach ($schema['ra'] as $chk) {
                    $found = $this->db->query(
                        "SELECT 1 AS ok FROM `{$chk[0]}` WHERE `{$chk[1]}` IN ({$in}) LIMIT 1"
                    )->row();
                    if ($found) {
                        $reasons[] = $chk[2];
                        break;
                    }
                }
            }

            if (empty($reasons)) {
                foreach ($schema['cp'] as $chk) {
                    $found = $this->db->query(
                        "SELECT 1 AS ok FROM `{$chk[0]}` WHERE `{$chk[1]}` = ? LIMIT 1",
                        array($cpuser_id)
                    )->row();
                    if ($found) {
                        $reasons[] = $chk[2];
                        break;
                    }
                }
            }

            return $reasons;
        }

        /**
         * Map cpuser_id => true pour les comptes de l'entreprise ayant une activité métier.
         * Une passe groupée (pas N×tables) pour les listes admin.
         *
         * @param string $ekey
         * @return array<int,bool>
         */
        public function cpusers_avec_activite_map($ekey)
        {
            $ekey = (string) $ekey;
            if ($ekey === '') {
                return array();
            }

            $busy = array();
            $schema = $this->_activite_schema();
            $ekeyEsc = $this->db->escape($ekey);

            foreach ($schema['ra'] as $chk) {
                $rows = $this->db->query(
                    "SELECT DISTINCT ul.uid_usercpte AS cpuser_id
                    FROM `{$chk[0]}` t
                    INNER JOIN attributions_role ar ON t.`{$chk[1]}` = ar.roleattribut
                    INNER JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    INNER JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                    INNER JOIN utilisateurs u ON cu.userlog_id = u.uid
                    INNER JOIN entreprise e ON u.cle_comp = e.ekey
                    WHERE e.ekey = {$ekeyEsc}"
                );
                if (!$rows) {
                    continue;
                }
                foreach ($rows->result() as $row) {
                    $busy[(int) $row->cpuser_id] = true;
                }
            }

            foreach ($schema['cp'] as $chk) {
                $rows = $this->db->query(
                    "SELECT DISTINCT t.`{$chk[1]}` AS cpuser_id
                    FROM `{$chk[0]}` t
                    INNER JOIN compte_user cu ON t.`{$chk[1]}` = cu.cpuser_id
                    INNER JOIN utilisateurs u ON cu.userlog_id = u.uid
                    INNER JOIN entreprise e ON u.cle_comp = e.ekey
                    WHERE e.ekey = {$ekeyEsc}"
                );
                if (!$rows) {
                    continue;
                }
                foreach ($rows->result() as $row) {
                    $busy[(int) $row->cpuser_id] = true;
                }
            }

            return $busy;
        }

        /**
         * Map cpuser_id => true pour les comptes suppressibles de l'entreprise.
         *
         * @param string $ekey
         * @return array<int,bool>
         */
        public function map_cpusers_supprimables($ekey)
        {
            $ekey = (string) $ekey;
            if ($ekey === '') {
                return array();
            }

            $busy = $this->cpusers_avec_activite_map($ekey);
            $rows = $this->db->query(
                "SELECT cu.cpuser_id
                FROM compte_user cu
                JOIN utilisateurs u ON cu.userlog_id = u.uid
                JOIN entreprise e ON u.cle_comp = e.ekey
                WHERE e.ekey = ?",
                array($ekey)
            )->result();

            $ok = array();
            foreach ($rows as $row) {
                $id = (int) $row->cpuser_id;
                if ($id > 0 && empty($busy[$id])) {
                    $ok[$id] = true;
                }
            }

            return $ok;
        }

        /**
         * Map suppressible pour quelques fiches utilisateur (page compte : 1 uid).
         *
         * @param array $uids
         * @param string $ekey
         * @return array<int,bool>
         */
        public function map_cpusers_supprimables_for_uids(array $uids, $ekey)
        {
            $ok = array();
            $ekey = (string) $ekey;
            foreach ($uids as $uid) {
                $uid = (int) $uid;
                if ($uid <= 0) {
                    continue;
                }
                $rows = $this->db->query(
                    "SELECT cu.cpuser_id
                    FROM compte_user cu
                    JOIN utilisateurs u ON cu.userlog_id = u.uid
                    JOIN entreprise e ON u.cle_comp = e.ekey
                    WHERE cu.userlog_id = ?
                    AND e.ekey = ?",
                    array($uid, $ekey)
                )->result();
                foreach ($rows as $row) {
                    $id = (int) $row->cpuser_id;
                    if ($id > 0 && $this->peut_supprimer($id)) {
                        $ok[$id] = true;
                    }
                }
            }

            return $ok;
        }

        /**
         * True si le compte n'a aucune activité métier (suppression autorisée).
         */
        public function peut_supprimer($cpuser_id)
        {
            return empty($this->usage_reasons($cpuser_id));
        }

        /**
         * Supprime le compte et ses rattachements (gares, rôles, pages) si aucune activité.
         *
         * @return array{ok:bool,error?:string}
         */
        public function delete_if_unused($cpuser_id, $ekey = null)
        {
            $cpuser_id = (int) $cpuser_id;
            if ($cpuser_id <= 0) {
                return array('ok' => false, 'error' => 'Compte invalide.');
            }

            if ($ekey !== null && $ekey !== '') {
                $owned = $this->db->query(
                    "SELECT cu.cpuser_id FROM compte_user cu
                    JOIN utilisateurs u ON cu.userlog_id = u.uid
                    JOIN entreprise e ON u.cle_comp = e.ekey
                    WHERE cu.cpuser_id = ?
                    AND e.ekey = ?
                    LIMIT 1",
                    array($cpuser_id, $ekey)
                )->row();
                if (!$owned) {
                    return array('ok' => false, 'error' => 'Compte introuvable pour cette entreprise.');
                }
            }

            $reasons = $this->usage_reasons($cpuser_id);
            if (!empty($reasons)) {
                return array(
                    'ok' => false,
                    'error' => 'Suppression impossible : l\'utilisateur a déjà travaillé ('
                        . implode(', ', $reasons) . '). Désactivez le compte à la place.',
                );
            }

            $this->db->trans_start();

            $logins = $this->db->query(
                "SELECT uid_login FROM user_login WHERE uid_usercpte = ?",
                array($cpuser_id)
            )->result();
            $uid_logins = array();
            foreach ($logins as $lg) {
                $uid_logins[] = (int) $lg->uid_login;
            }

            if (!empty($uid_logins)) {
                $in_login = implode(',', $uid_logins);
                $this->db->query(
                    "DELETE FROM attributions_role WHERE idgestcompte IN ({$in_login})"
                );
            }

            if ($this->db->table_exists('appdossierrole')) {
                $this->db->where('idcomptrole', $cpuser_id)->delete('appdossierrole');
            }
            if ($this->db->table_exists('user_permissions')) {
                $this->db->where('cpuser_id', $cpuser_id)->delete('user_permissions');
            }
            if ($this->db->table_exists('compteur_user')) {
                $this->db->where('cpuser_ids', $cpuser_id)->delete('compteur_user');
            }
            if ($this->db->table_exists('verifcompte_user')) {
                $this->db->where('verifcpuser_id', $cpuser_id)->delete('verifcompte_user');
            }

            $this->db->where('uid_usercpte', $cpuser_id)->delete('user_login');
            $this->db->where('cpuser_id', $cpuser_id)->delete('compte_user');

            $this->db->trans_complete();

            if ($this->db->trans_status() === false) {
                return array('ok' => false, 'error' => 'Échec de la suppression (contrainte base de données).');
            }

            return array('ok' => true);
        }

        /**
         * Bordereaux encore affichés sur le compte du guichetier (même gare, même sous-gare).
         *
         * @param string $ekey
         * @param int|string $idsg
         * @param int[] $roleattributs
         * @return int[]
         */
        public function arrets_guichet_en_attente($ekey, $idsg, array $roleattributs)
        {
            return $this->arrets_en_attente($ekey, $roleattributs, $idsg, array('guichet', 'bagage', 'courrier'));
        }

        /**
         * Bordereaux encore visibles sur la page œil.
         * $idsg null : toute la gare de l'agent (profil escale).
         * $idsg renseigné : uniquement cette sous-gare.
         *
         * @param string $ekey
         * @param int[] $roleattributs
         * @param int|string|null $idsg
         * @param string[] $sources guichet, bagage, courrier
         * @return int[]
         */
        public function arrets_en_attente($ekey, array $roleattributs, $idsg = null, array $sources = array('guichet', 'bagage', 'courrier'))
        {
            $ids = array();
            foreach ($roleattributs as $id) {
                $id = (int) $id;
                if ($id > 0) {
                    $ids[$id] = $id;
                }
            }
            $filtrer_sg = ($idsg !== null && $idsg !== '');
            if ($ekey === '' || empty($ids) || ($filtrer_sg && ($idsg === '' || $idsg === null))) {
                return array();
            }
            $ids = array_values($ids);
            $catalogue = array(
                'guichet' => array('compte_guichet cg', 'cg.idusercompt', 'cg.comp', 'cg.idsousga', 'cg.is_validcompte = 0 AND cg.actifcompt = 0'),
                'bagage' => array('compte_bagage cb', 'cb.idusercomptbg', 'cb.compbg', 'cb.idsousgabg', 'cb.is_validcomptebg = 0 AND cb.actifcomptbg = 0'),
                'courrier' => array('compte_courrier cc', 'cc.comptiduser', 'cc.compcour', 'cc.idsousg', 'cc.validcompteis = 0 AND cc.compteactif = 0'),
            );
            $parts = array();
            $bind = array();
            $ph = implode(',', array_fill(0, count($ids), '?'));
            foreach ($sources as $source) {
                if (!isset($catalogue[$source])) {
                    continue;
                }
                list($table, $ra, $comp, $sg, $flags) = $catalogue[$source];
                $sg_sql = $filtrer_sg ? " AND {$sg} = ?" : '';
                $parts[] = "SELECT ar.roleattribut
                    FROM {$table}
                    JOIN attributions_role ar ON {$ra} = ar.roleattribut
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN gares g ON ul.guser = g.idengare
                    JOIN compagnies c ON {$comp} = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = ?
                      AND g.idengare = ul.guser
                      AND ar.roleattribut IN ($ph)
                      {$sg_sql}
                      AND {$flags}";
                $bind[] = $ekey;
                foreach ($ids as $id) {
                    $bind[] = $id;
                }
                if ($filtrer_sg) {
                    $bind[] = $idsg;
                }
            }
            if (empty($parts)) {
                return array();
            }
            $rows = $this->db->query(
                'SELECT roleattribut FROM (' . implode(' UNION ', $parts) . ') attente',
                $bind
            )->result();
            $out = array();
            foreach ($rows as $row) {
                $out[] = (int) $row->roleattribut;
            }
            return $out;
        }

        /**
         * Guichetiers réellement en session sur cette attribution.
         *
         * @param int[] $roleattributs
         * @return int[]
         */
        public function guichetiers_connectes(array $roleattributs)
        {
            $ids = array();
            foreach ($roleattributs as $id) {
                $id = (int) $id;
                if ($id > 0) {
                    $ids[$id] = $id;
                }
            }
            if (empty($ids)) {
                return array();
            }
            $ids = array_values($ids);
            $sql = "SELECT ar.roleattribut
                 FROM attributions_role ar
                 JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                 JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                 WHERE ar.roleattribut IN (" . implode(',', array_fill(0, count($ids), '?')) . ")
                   AND cu.is_conect = 1
                   AND ar.activeattrib = 1
                   AND ar.activer_role = 0
                   AND ul.comptactif = 0";
            $bind = $ids;
            if ($this->db->field_exists('derniere_activite_at', 'compte_user')) {
                if (!function_exists('compte_arret_session_idle_minutes')) {
                    $this->load->helper('compte_arret');
                }
                $minutes = function_exists('compte_arret_session_idle_minutes')
                    ? (int) compte_arret_session_idle_minutes()
                    : 30;
                if ($minutes < 1) {
                    $minutes = 30;
                }
                $sql .= " AND cu.derniere_activite_at IS NOT NULL
                   AND cu.derniere_activite_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? MINUTE)";
                $bind[] = $minutes;
                if ($this->db->field_exists('date_deconect', 'compte_user')) {
                    $sql .= " AND (cu.date_deconect IS NULL OR cu.derniere_activite_at >= cu.date_deconect)";
                }
            }
            $rows = $this->db->query($sql, $bind)->result();
            $out = array();
            foreach ($rows as $row) {
                $out[] = (int) $row->roleattribut;
            }
            return $out;
        }
    }
