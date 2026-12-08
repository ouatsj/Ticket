<?php defined('BASEPATH') OR exit('No direct script access allowed');

    class Depense_model extends CI_Model
    {
        
        protected $table = 'depense';
        
        public function __construct()
        {
            parent::__construct();
        }
        
        public function create(array $data)
        {
            if (function_exists('escale_ligne_ancrer')) {
                $data = escale_ligne_ancrer($data, 'sousgidepens', 'idcaisse_depens');
            }
            // Marqueur d'origine appli (table depense partagée avec Courrier).
            if (!array_key_exists('app_depense', $data) || $data['app_depense'] === null || $data['app_depense'] === '') {
                $data['app_depense'] = 'ticket';
            }
            // Prévention : pas de type Courrier depuis Ticket.
            $app = strtolower(trim((string) $data['app_depense']));
            $type = isset($data['type_depense']) ? $data['type_depense'] : '';
            if ($app === 'ticket' && function_exists('ticket_type_depense_est_courrier')
                && ticket_type_depense_est_courrier($type)) {
                return false;
            }
            if (!$this->db->field_exists('app_depense', $this->table)) {
                $this->db->query(
                    "ALTER TABLE `depense` ADD `app_depense` VARCHAR(20) NULL DEFAULT NULL COMMENT 'courrier|ticket'"
                );
            }
            $this->db->insert($this->table, $data);
            return $this->db->insert_id();
        }
            
                
        public function update($id_depense, array $data)
        {
            $this->load->helper('compte_arret');
            $data = arret_commentaire_fusionner('depense', 'id_depense', $id_depense, 'commentaire', $data);
            return $this->db->where('id_depense', $id_depense)
            ->update($this->table, $data);
        }

        public function del($id)
        {
            return $this->db->where('id_depense', $id)->delete($this->table);
        }
        /**
         *
         * @param bool $ckey
         * @param bool $pk
         *
         * @return array
         *
         */

                 //depenses
        public function getdepense($cid, $gid, $pk = FALSE)
        {
            $today = mdate('%Y-%m-%d', now());
            if ($pk === FALSE) {
                return $this->db->query(
                "SELECT * FROM depense d
                JOIN sousgare sg ON d.sousgidepens = sg.idsousgare
                JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND d.active_dep = 0
                AND d.actif_deps = 0
                " . sous_caisse_filtre_gare_sql('cs', $gid) . "
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                ORDER BY d.id_depense DESC")->result();
            }
            return $this->db->query(
                "SELECT * FROM depense d
                JOIN sousgare sg ON d.sousgidepens = sg.idsousgare
                JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND d.id_depense = '$pk'
                AND d.active_dep = 0
                AND d.actif_deps = 0
                " . sous_caisse_filtre_gare_sql('cs', $gid) . "
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                ORDER BY d.id_depense DESC")->row();
        }

        public function getdepen($cid, $idcais, $gid, $sg, $usc, $pk = FALSE, $periode_ouverte = false)
        {
           
            $today = mdate('%Y-%m-%d', now());
            $hors = function_exists('recette_role_hors_escale_sql') ? recette_role_hors_escale_sql('d.nom_perso', 'd.idop_dep') : '';
            $filtre_periode = $periode_ouverte
                ? "AND d.ferme_caisdep = 0 AND d.is_actifdep = 1 AND d.is_validedep = 1 AND IFNULL(d.actif_deps, 0) = 0"
                : "AND d.active_dep = 1 AND d.arret_caisdep = 0 AND d.actif_deps = 0 AND d.date_depens = '{$today}'";
            if ($pk === FALSE) {
                return $this->db->query(
                "SELECT * FROM depense d
                JOIN sousgare sg ON d.sousgidepens = sg.idsousgare
                JOIN type_personnel tp ON d.typpersonel = tp.idtyperso
                JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                {$filtre_periode}
                AND cs.id_caiss = '$idcais'
                " . sous_caisse_filtre_gare_sql('cs', $gid) . "
                AND d.sousgidepens = '$sg'
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                AND d.opevalid = '$usc'
                {$hors}
                ORDER BY d.id_depense DESC")->result();
            }
            return $this->db->query(
                "SELECT * FROM depense d
                JOIN sousgare sg ON d.sousgidepens = sg.idsousgare
                JOIN type_personnel tp ON d.typpersonel = tp.idtyperso
                JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                JOIN caisse cs ON d.idcaisse = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                {$filtre_periode}
                AND cs.id_caiss = '$idcais'
                AND d.id_depense = '$pk'
                " . sous_caisse_filtre_gare_sql('cs', $gid) . "
                AND d.sousgidepens = '$sg'
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                AND d.opevalid = '$usc'
                {$hors}
                ORDER BY d.id_depense DESC")->row();
        }

        public function adgetdepen($cid, $idcais, $gid, $sg, $usc, $pk = FALSE, $periode_ouverte = false)
        {
           
            $today = mdate('%Y-%m-%d', now());
            $hors = function_exists('recette_role_hors_escale_sql') ? recette_role_hors_escale_sql('d.nom_perso', 'd.idop_dep') : '';
            $filtre_periode = $periode_ouverte
                ? "AND d.ferme_caisdep = 0 AND d.is_actifdepad = 1 AND d.is_validedep = 1 AND IFNULL(d.actif_deps, 0) = 0"
                : "AND d.active_dep = 1 AND d.is_actifdepad = 1 AND d.arret_caisdep = 0 AND d.actif_deps = 0 AND d.date_depens = '{$today}'";

            if ($pk === FALSE) {
                return $this->db->query(
                "SELECT * FROM depense d
                JOIN sousgare sg ON d.sousgidepens = sg.idsousgare
                JOIN type_personnel tp ON d.typpersonel = tp.idtyperso
                JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                {$filtre_periode}
                AND cs.id_caiss = '$idcais'
                " . sous_caisse_filtre_gare_sql('cs', $gid) . "
                AND d.sousgidepens = '$sg'
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                AND d.opevalidad = '$usc'
                {$hors}
                ORDER BY d.id_depense DESC")->result();
            }
            return $this->db->query(
                "SELECT * FROM depense d
                JOIN sousgare sg ON d.sousgidepens = sg.idsousgare
                JOIN type_personnel tp ON d.typpersonel = tp.idtyperso
                JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                JOIN caisse cs ON d.idcaisse = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                {$filtre_periode}
                AND cs.id_caiss = '$idcais'
                AND d.id_depense = '$pk'
                " . sous_caisse_filtre_gare_sql('cs', $gid) . "
                AND d.sousgidepens = '$sg'
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                AND d.opevalidad = '$usc'
                {$hors}
                ORDER BY d.id_depense DESC")->row();
        }

        public function getdepens($cid, $idcais, $gid, $pk = FALSE)
        {
            $today = mdate('%Y-%m-%d', now());
            if ($pk === FALSE) {
                return $this->db->query(
                "SELECT * FROM depense d
                JOIN sousgare sg ON d.sousgidepens = sg.idsousgare
                JOIN type_personnel tp ON d.typpersonel = tp.idtyperso
                JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND d.active_dep = 1
                AND d.arret_caisdep = 0
                AND cs.id_caiss = '$idcais'
                AND d.date_depens = '$today'
                AND d.actif_deps = 0
                " . sous_caisse_filtre_gare_sql('cs', $gid) . "
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                ORDER BY d.id_depense DESC")->result();
            }
            return $this->db->query(
                "SELECT * FROM depense d
                JOIN sousgare sg ON d.sousgidepens = sg.idsousgare
                JOIN type_personnel tp ON d.typpersonel = tp.idtyperso
                JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                JOIN caisse cs ON d.idcaisse = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND d.active_dep = 1
                AND cs.id_caiss = '$idcais'
                AND d.arret_caisdep = 0
                AND d.id_depense = '$pk'
                AND d.date_depens = '$today'
                AND d.actif_deps = 0
                " . sous_caisse_filtre_gare_sql('cs', $gid) . "
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                ORDER BY d.id_depense DESC")->row();
        }

        public function getsdepen($cid, $idcais, $gid, $usc, $ddbut, $dfin, $cop, $toutes = false, $niveau_caisse = false)
        {
                $copSql = (trim((string) $cop) !== '')
                    ? " AND d.compkey_dep = '" . $this->db->escape_str($cop) . "'"
                    : '';
                $ra = (int) $usc;
                if ($toutes) {
                    $ownerSql = '';
                } elseif ($niveau_caisse) {
                    // Caissier : tri pour modification = uniquement ses propres saisies
                    $ownerSql = saisie_tri_compte_sql('d.idop_dep', '', $ra);
                } else {
                    $ownerSql = saisie_tri_compte_sql('d.idop_dep', 'd.opevalidchef', $ra);
                }
                return $this->db->query(
                "SELECT * FROM depense d
                JOIN sousgare sg ON d.sousgidepens = sg.idsousgare
                JOIN type_personnel tp ON d.typpersonel = tp.idtyperso
                JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '" . $this->db->escape_str($cid) . "'
                AND cs.id_caiss = '" . $this->db->escape_str($idcais) . "'
                " . sous_caisse_filtre_gare_sql('cs', $gid) . "
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                AND d.actif_deps = 0
                AND d.date_depens BETWEEN '" . $this->db->escape_str($ddbut) . "' AND '" . $this->db->escape_str($dfin) . "'
                {$copSql}
                {$ownerSql}
                ORDER BY d.id_depense DESC")->result();
            
        }

        public function adgetsdepen($cid, $idcais, $gid, $usc, $ddbut, $dfin, $cop)
        {   
            
                return $this->db->query(
                "SELECT * FROM depense d
                JOIN sousgare sg ON d.sousgidepens = sg.idsousgare
                JOIN type_personnel tp ON d.typpersonel = tp.idtyperso
                JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND d.compkey_dep = '$cop'
                AND d.active_dep = 1
                AND cs.id_caiss = '$idcais'
                AND d.opevalidad = '$usc'
                " . sous_caisse_filtre_gare_sql('cs', $gid) . "
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                AND d.ferme_caisdep = 0
                AND d.date_depens BETWEEN '$ddbut' AND '$dfin'
                ORDER BY d.id_depense DESC")->result();
            
        }
        
        public function getadjointdepen($cid, $idcais, $gid, $conect, $ddbut, $dfin, $cop, $toutes = false)
        {
                $copSql = (trim((string) $cop) !== '')
                    ? " AND d.compkey_dep = '" . $this->db->escape_str($cop) . "'"
                    : '';
                $ownerSql = $toutes ? '' : saisie_tri_compte_sql('d.idop_dep', 'd.opevalidchef', $conect);
                $gidSql = (trim((string) $gid) !== '')
                    ? " AND cs.gexp_caiss = '" . $this->db->escape_str($gid) . "'"
                    : '';
                return $this->db->query(
                "SELECT * FROM depense d
                JOIN type_personnel tp ON d.typpersonel = tp.idtyperso
                JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '" . $this->db->escape_str($cid) . "'
                AND cs.id_caiss = '" . $this->db->escape_str($idcais) . "'
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                AND d.actif_deps = 0
                AND d.date_depens BETWEEN '" . $this->db->escape_str($ddbut) . "' AND '" . $this->db->escape_str($dfin) . "'
                {$gidSql}
                {$copSql}
                {$ownerSql}
                ORDER BY d.id_depense DESC")->result();
            
        }
        public function depensnonvalide($cid, $gid, $idcais, $us, $pk = FALSE)
        {
            $today = mdate('%Y-%m-%d', now());
            if ($pk === FALSE) {
                return $this->db->query(
                "SELECT * FROM depense d
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND cs.id_caiss = '$idcais'
                AND d.active_dep = 1
                AND d.is_actifdep = 0
                AND (d.idop_dep = " . (int) $us . " OR d.opevalidchef = " . (int) $us . ")
                " . sous_caisse_filtre_gare_sql('cs', $gid) . "
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                AND d.actif_deps = 0
                AND d.ferme_caisdep = 0
                AND d.is_validedep = 0
                AND COALESCE(d.valid_depens, '') = 'valid'
                " . caissier_escale_nom_filtre_sql('d.nom_perso') . "
                ORDER BY d.id_depense DESC")->result();
            }
            return $this->db->query(
                "SELECT * FROM depense d
                JOIN caisse cs ON d.idcaisse = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND cs.id_caiss = '$idcais'
                AND d.active_dep = 1
                AND d.is_actifdep = 0
                AND d.ferme_caisdep = 0
                AND (d.idop_dep = " . (int) $us . " OR d.opevalidchef = " . (int) $us . ")
                " . sous_caisse_filtre_gare_sql('cs', $gid) . "
                AND d.id_depense = '$pk'
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                AND d.actif_deps = 0
                AND d.is_validedep = 0
                AND COALESCE(d.valid_depens, '') = 'valid'
                ORDER BY d.id_depense DESC")->row();
        }

        public function typenom($pk)
        {
                return $this->db->query(
                "SELECT * FROM personnels p
                JOIN type_personnel tp ON p.type_perso = tp.idtyperso
                WHERE p.type_perso = '$pk'")->result();

        }

        //model tri genre et nom
        public function typinternegenre($cid, $pk)
        {
                return $this->db->query(
                "SELECT tp.type_personnel, d.type_depense FROM depense d
                JOIN type_personnel tp ON d.typpersonel = tp.idtyperso
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND d.type_depense = '$pk'
                GROUP BY tp.type_personnel")->result();

        }
        public function typinternegenre1($cid, $pk)
        {
                $pk = trim((string) $pk);
                if ($pk === '') {
                    return array();
                }
                // DISTINCT + TRIM : tolère « Facture » / « Facture » (espace final en base).
                return $this->db->query(
                "SELECT DISTINCT TRIM(gr.genre_depens) AS genre_depens
                FROM depense d
                JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '".$this->db->escape_str($cid)."'
                AND TRIM(d.type_depense) = '".$this->db->escape_str($pk)."'
                AND TRIM(IFNULL(gr.genre_depens, '')) <> ''
                ORDER BY genre_depens ASC")->result();

        }
        
        public function typinternenom($cid, $idca, $grd, $pk, $sousgare = null, $escale_ops = null)
        {
                $grd = trim((string) $grd);
                $pk = trim((string) $pk);
                $filtre_lieu = $this->_filtre_lieu_depense($sousgare, $escale_ops);
                return $this->db->query(
                "SELECT d.nom_perso, d.type_depense FROM depense d
                JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '".$this->db->escape_str($cid)."'
                AND cs.id_caiss = '".$this->db->escape_str($idca)."'
                AND TRIM(d.type_depense) = '".$this->db->escape_str($grd)."'
                AND TRIM(gr.genre_depens) = '".$this->db->escape_str($pk)."'
                {$filtre_lieu}
                GROUP BY d.nom_perso
                ORDER BY d.nom_perso ASC")->result();

        }

        public function typautregenre($cid, $pk)
        {
                return $this->db->query(
                "SELECT gr.genre_depens, d.type_depense FROM depense d
                JOIN genre_depense gr ON d.typpersonel = gr.depenseid
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND d.type_depense = '$pk'
                GROUP BY gr.genre_depens")->result();

        }

        public function typautrenom($cid, $grd, $pk)
        {
                return $this->db->query(
                "SELECT d.nom_perso, gr.genre_depens, d.type_depense FROM depense d
                JOIN genre_depense gr ON d.typpersonel = gr.depenseid
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND d.type_depense = '$grd'
                AND gr.genre_depens = '$pk'
                GROUP BY d.nom_perso")->result();

        }

        //tri depense
        public function tridepenseadmin($cid, $gid, $comp, $dt1, $dt2, $typ = FALSE, $gr = FALSE, $nm = FALSE, $iddep = FALSE, $sousgare = null, $escale_ops = null)
        {
            $filtre_lieu = $this->_filtre_lieu_depense($sousgare, $escale_ops);
            if ($typ === '' AND $gr === '' AND $nm === '' AND $iddep === FALSE) {
                return $this->db->query(
                    "SELECT gr.genre_depens, d.type_depense, d.nom_perso, d.commentaire, d.montant_depens, d.motif, d.date_depens FROM depense d
                    JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                    JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                    JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                    JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND d.compkey_dep = '$comp'
                    AND d.date_depens BETWEEN '$dt1' AND '$dt2'
                    AND d.is_actifdep = 1
                    " . sous_caisse_filtre_gare_sql('cs', $gid) . "
                    {$filtre_lieu}
                    AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                    ORDER BY d.date_depens ASC")->result();
            }
            
            elseif($gr === '' AND $nm === '' AND $iddep === FALSE)
            {
                return $this->db->query(
                    "SELECT gr.genre_depens, d.type_depense, d.nom_perso, d.commentaire, d.montant_depens, d.motif, d.date_depens FROM depense d
                    JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                    JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                    JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                    JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND d.compkey_dep = '$comp'
                    AND d.date_depens BETWEEN '$dt1' AND '$dt2'
                    AND d.is_actifdep = 1
                    AND TRIM(d.type_depense) = '" . $this->db->escape_str(trim((string) $typ)) . "'
                    " . sous_caisse_filtre_gare_sql('cs', $gid) . "
                    {$filtre_lieu}
                    AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                    ORDER BY d.date_depens ASC")->result();
            }
            elseif($nm === '' AND $iddep === FALSE)
            {
                return $this->db->query(
                    "SELECT gr.genre_depens, d.type_depense, d.nom_perso, d.commentaire, d.montant_depens, d.motif, d.date_depens FROM depense d
                    JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                    JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                    JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                    JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND d.compkey_dep = '$comp'
                    AND d.date_depens BETWEEN '$dt1' AND '$dt2'
                    AND d.is_actifdep = 1
                    AND TRIM(d.type_depense) = '" . $this->db->escape_str(trim((string) $typ)) . "'
                    AND TRIM(gr.genre_depens) = '" . $this->db->escape_str(trim((string) $gr)) . "'
                    AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                    " . sous_caisse_filtre_gare_sql('cs', $gid) . "
                    {$filtre_lieu}
                    ORDER BY d.date_depens ASC")->result();
            }
            elseif($iddep === FALSE)
            {
                return $this->db->query(
                    "SELECT gr.genre_depens, d.type_depense, d.nom_perso, d.commentaire, d.montant_depens, d.motif, d.date_depens FROM depense d
                    JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                    JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                    JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                    JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND d.compkey_dep = '$comp'
                    AND d.date_depens BETWEEN '$dt1' AND '$dt2'
                    AND d.is_actifdep = 1
                    AND TRIM(d.type_depense) = '" . $this->db->escape_str(trim((string) $typ)) . "'
                    AND TRIM(gr.genre_depens) = '" . $this->db->escape_str(trim((string) $gr)) . "'
                    AND d.nom_perso = '$nm'
                    " . sous_caisse_filtre_gare_sql('cs', $gid) . "
                    {$filtre_lieu}
                    AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                    ORDER BY d.date_depens ASC")->result();
            }
                return $this->db->query(
                    "SELECT gr.genre_depens, d.type_depense, d.nom_perso, d.commentaire, d.montant_depens, d.motif, d.date_depens FROM depense d
                    JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                    JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                    JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                    JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND d.compkey_dep = '$comp'
                    AND d.date_depens BETWEEN '$dt1' AND '$dt2'
                    AND d.is_actifdep = 1
                    AND TRIM(d.type_depense) = '" . $this->db->escape_str(trim((string) $typ)) . "'
                    AND TRIM(gr.genre_depens) = '" . $this->db->escape_str(trim((string) $gr)) . "'
                    AND d.nom_perso = '$nm'
                    AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                    AND d.id_depense = '$iddep'
                    " . sous_caisse_filtre_gare_sql('cs', $gid) . "
                    {$filtre_lieu}
                    ORDER BY d.date_depens ASC")->row();
        }
        protected function _filtre_type_depense($typ)
        {
            $typ = trim((string) $typ);
            if ($typ === '') {
                return '';
            }
            return " AND TRIM(d.type_depense) = '".$this->db->escape_str($typ)."'";
        }

        protected function _filtre_genre_depense($gr)
        {
            $gr = trim((string) $gr);
            if ($gr === '') {
                return '';
            }
            return " AND TRIM(gr.genre_depens) = '".$this->db->escape_str($gr)."'";
        }

        /**
         * Historique ouvert depuis une page : l'escale, sinon la sous-gare affichée.
         *
         * @param int|string|null $sousgare
         * @param int[]|string|null $escale_ops
         * @return string
         */
        protected function _filtre_lieu_depense($sousgare = null, $escale_ops = null)
        {
            // Page escale : le WHERE porte déjà sous_caisse_scope_sql (escale_cle).
            // Ne pas refiltrer sur escale_ops (vendeurs) sinon le caissier disparaît.
            if (function_exists('sous_caisse_cle_page') && sous_caisse_cle_page() !== '') {
                return '';
            }
            if (function_exists('escale_ligne_lieu_sql')) {
                $lieu = escale_ligne_lieu_sql('d.nom_perso', 'd.idop_dep', 'd.commentaire');
                if ($lieu !== '') {
                    return $lieu;
                }
            }
            $ops = array();
            if (is_array($escale_ops)) {
                $raw = $escale_ops;
            } else {
                $raw = explode(',', (string) $escale_ops);
            }
            foreach ($raw as $id) {
                $id = (int) $id;
                if ($id > 0) {
                    $ops[$id] = $id;
                }
            }
            if ($ops && function_exists('recette_role_ops_ou_nom_sql')) {
                return recette_role_ops_ou_nom_sql(array('d.idop_dep'), 'd.nom_perso', array_values($ops));
            }
            $sg = (int) $sousgare;
            if ($sg > 0) {
                return ' AND d.sousgidepens = ' . $sg;
            }
            return '';
        }

        public function tridepense($cid, $gid, $usc, $comp, $dt1, $dt2, $gr = FALSE, $nm = FALSE, $iddep = FALSE, $typ = FALSE, $sousgare = null, $escale_ops = null)
        {
            $filtre_type = $this->_filtre_type_depense($typ);
            $filtre_genre = $this->_filtre_genre_depense($gr);
            $filtre_lieu = $this->_filtre_lieu_depense($sousgare, $escale_ops);
            $nm = trim((string) $nm);
            $filtre_nom = ($nm === '') ? '' : " AND d.nom_perso = '".$this->db->escape_str($nm)."'";
            $filtre_id = ($iddep === FALSE || $iddep === '' || $iddep === null)
                ? ''
                : " AND d.id_depense = '".$this->db->escape_str($iddep)."'";
            $q = $this->db->query(
                "SELECT gr.genre_depens, d.type_depense, d.nom_perso, d.commentaire, d.montant_depens, d.motif, d.date_depens FROM depense d
                JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '".$this->db->escape_str($cid)."'
                AND d.compkey_dep = '".$this->db->escape_str($comp)."'
                AND d.date_depens BETWEEN '".$this->db->escape_str($dt1)."' AND '".$this->db->escape_str($dt2)."'
                AND d.is_actifdep = 1
                AND d.ferme_caisdep = 1
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                " . sous_caisse_filtre_gare_sql('cs', $gid) . "
                AND (d.opevalid = '".$this->db->escape_str($usc)."' OR d.idop_dep = '".$this->db->escape_str($usc)."')
                $filtre_lieu
                $filtre_type
                $filtre_genre
                $filtre_nom
                $filtre_id
                ORDER BY d.date_depens ASC"
            );
            if (!$q) {
                return ($filtre_id !== '') ? null : array();
            }
            return ($filtre_id !== '') ? $q->row() : $q->result();
        }

        public function adtridepense($cid, $gid, $usc, $comp, $dt1, $dt2, $gr = FALSE, $nm = FALSE, $iddep = FALSE, $typ = FALSE, $sousgare = null, $escale_ops = null)
        {
            $filtre_type = $this->_filtre_type_depense($typ);
            $filtre_genre = $this->_filtre_genre_depense($gr);
            $filtre_lieu = $this->_filtre_lieu_depense($sousgare, $escale_ops);
            $nm = trim((string) $nm);
            $filtre_nom = ($nm === '') ? '' : " AND d.nom_perso = '".$this->db->escape_str($nm)."'";
            $filtre_id = ($iddep === FALSE || $iddep === '' || $iddep === null)
                ? ''
                : " AND d.id_depense = '".$this->db->escape_str($iddep)."'";
            $q = $this->db->query(
                "SELECT gr.genre_depens, d.type_depense, d.nom_perso, d.commentaire, d.montant_depens, d.motif, d.date_depens FROM depense d
                JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '".$this->db->escape_str($cid)."'
                AND d.compkey_dep = '".$this->db->escape_str($comp)."'
                AND d.date_depens BETWEEN '".$this->db->escape_str($dt1)."' AND '".$this->db->escape_str($dt2)."'
                AND (d.is_actifdep = 1 OR d.opevalidad = '".$this->db->escape_str($usc)."')
                AND d.ferme_caisdep = 1
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                " . sous_caisse_filtre_gare_sql('cs', $gid) . "
                $filtre_lieu
                $filtre_type
                $filtre_genre
                $filtre_nom
                $filtre_id
                ORDER BY d.date_depens ASC"
            );
            if (!$q) {
                return ($filtre_id !== '') ? null : array();
            }
            return ($filtre_id !== '') ? $q->row() : $q->result();
        }   

        public function autretridepense($cid, $gid, $dt1, $dt2, $typ = FALSE, $gr = FALSE, $nm = FALSE, $comp = FALSE, $iddep = FALSE)
        {
            $usc = $this->session->agent->roleattribut;


            if ($typ === '' AND $gr === '' AND $nm === '' AND $iddep === '') {
                return $this->db->query(
                    "SELECT gr.genre_depens, d.type_depense, d.nom_perso, d.commentaire, d.montant_depens, d.motif, d.date_depens FROM depense d
                    JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                    JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                    JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                    JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND d.compkey_dep = '$comp'
                    AND d.date_depens BETWEEN '$dt1' AND '$dt2'
                    AND d.is_actifdep = 1
                    AND d.actif_deps = 0
                    AND d.ferme_caisdep = 1
                    " . sous_caisse_filtre_gare_sql('cs', $gid) . "
                    AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                    AND d.opevalid = '$usc'
                    ORDER BY d.date_depens ASC")->result();
            }
            
            elseif($gr === '' AND $nm === '' AND $iddep === '')
            {
                return $this->db->query(
                    "SELECT gr.genre_depens, d.type_depense, d.nom_perso, d.commentaire, d.montant_depens, d.motif, d.date_depens FROM depense d
                    JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                    JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                    JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                    JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND d.compkey_dep = '$comp'
                    AND d.date_depens BETWEEN '$dt1' AND '$dt2'
                    AND d.is_actifdep = 1
                    AND d.actif_deps = 0
                    AND d.ferme_caisdep = 1
                    AND TRIM(d.type_depense) = '" . $this->db->escape_str(trim((string) $typ)) . "'
                    " . sous_caisse_filtre_gare_sql('cs', $gid) . "
                    AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                    AND d.opevalid = '$usc'
                    ORDER BY d.date_depens ASC")->result();
            }
            elseif($nm === '' AND $iddep === '')
            {
                return $this->db->query(
                    "SELECT gr.genre_depens, d.type_depense, d.nom_perso, d.commentaire, d.montant_depens, d.motif, d.date_depens FROM depense d
                    JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                    JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                    JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                    JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND d.date_depens BETWEEN '$dt1' AND '$dt2'
                    AND d.is_actifdep = 1
                    AND d.actif_deps = 0
                    AND d.ferme_caisdep = 1
                    AND TRIM(d.type_depense) = '" . $this->db->escape_str(trim((string) $typ)) . "'
                    AND TRIM(gr.genre_depens) = '" . $this->db->escape_str(trim((string) $gr)) . "'
                    " . sous_caisse_filtre_gare_sql('cs', $gid) . "
                    AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                    AND d.opevalid = '$usc'
                    ORDER BY d.date_depens ASC")->result();
            }
            elseif($iddep === '')
            {
                return $this->db->query(
                    "SELECT gr.genre_depens, d.type_depense, d.nom_perso, d.commentaire, d.montant_depens, d.motif, d.date_depens FROM depense d
                    JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                    JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                    JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                    JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND d.date_depens BETWEEN '$dt1' AND '$dt2'
                    AND d.is_actifdep = 1
                    AND d.actif_deps = 0
                    AND d.ferme_caisdep = 1
                    AND TRIM(d.type_depense) = '" . $this->db->escape_str(trim((string) $typ)) . "'
                    AND TRIM(gr.genre_depens) = '" . $this->db->escape_str(trim((string) $gr)) . "'
                    AND d.nom_perso = '$nm'
                    " . sous_caisse_filtre_gare_sql('cs', $gid) . "
                    AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                    AND d.opevalid = '$usc'
                    ORDER BY d.date_depens ASC")->result();
            }
                return $this->db->query(
                    "SELECT gr.genre_depens, d.type_depense, d.nom_perso, d.commentaire, d.montant_depens, d.motif, d.date_depens FROM depense d
                    JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                    JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                    JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                    JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND d.date_depens BETWEEN '$dt1' AND '$dt2'
                    AND d.is_actifdep = 1
                    AND d.actif_deps = 0
                    AND d.ferme_caisdep = 1
                    AND TRIM(d.type_depense) = '" . $this->db->escape_str(trim((string) $typ)) . "'
                    AND TRIM(gr.genre_depens) = '" . $this->db->escape_str(trim((string) $gr)) . "'
                    AND d.nom_perso = '$nm'
                    AND d.id_depense = '$iddep'
                    AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                    AND d.opevalid = '$usc'
                    " . sous_caisse_filtre_gare_sql('cs', $gid) . "
                    ORDER BY d.date_depens ASC")->row();
        }

        //total des depenses
        public function getmontant($cid, $idcais, $gid, $pk = FALSE)
        {
            $today = mdate('%Y-%m-%d', now());
            return $this->db->query(
                "SELECT SUM(montant_depens) AS total FROM depense d
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND d.active_dep = 1
                AND d.ferme_caisdep = 0
                AND d.actif_deps = 0
                AND cs.id_caiss = '$idcais'
                " . sous_caisse_filtre_gare_sql('cs', $gid) . "
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                GROUP BY cs.id_caiss")->row();
        }

        public function getmontant1($cid, $idcais, $gid, $sg, $pk = FALSE)
        {
            $today = mdate('%Y-%m-%d', now());
            return $this->db->query(
                "SELECT SUM(montant_depens) AS total FROM depense d
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND d.active_dep = 1
                AND d.ferme_caisdep = 0
                AND d.actif_deps = 0
                AND cs.id_caiss = '$idcais'
                " . sous_caisse_filtre_gare_sql('cs', $gid) . "
                AND d.sousgidepens = '$sg'
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                GROUP BY cs.id_caiss")->row();
        }

        public function depget($cid, $conect, $gid)
        {
            $today = mdate('%Y-%m-%d', now());
            return $this->db->query(
                "SELECT SUM(montant_depens) AS total FROM depense d
                JOIN attributions_role ar ON d.idop_dep = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND d.active_dep = 0
                AND d.idop_dep = '$conect'
                AND d.date_depens <= '$today'
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                AND cu.is_conect = 1
                AND d.actif_deps = 0
                GROUP BY cs.id_caiss")->row();
        }
        
        public function depens($cid, $idcais, $gid, $conect)
        {
            $today = mdate('%Y-%m-%d', now());

            return $this->db->query(
                "SELECT SUM(montant_depens) AS total FROM depense d
                JOIN attributions_role ar ON d.idop_dep = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND d.active_dep = 0
                AND d.idop_dep = '$conect'
                AND d.date_depens <= '$today'
                AND cu.is_conect = 1
                AND d.actif_deps = 0
                " . sous_caisse_filtre_gare_sql('cs', $gid) . "
                AND cs.id_caiss = '$idcais'
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                GROUP BY cs.id_caiss")->row();
        }

        public function valideget($cid, $gid, $idcais, $use)
        {
            $today = mdate('%Y-%m-%d', now());
            $use = (int) $use;
            $idcais = (int) $idcais;
            $escale = function_exists('caissier_escale_page_active') && caissier_escale_page_active();
            // Admin/superviseur : même découpage par date (bouton VOIR) sans élargir le scope caisse.
            $par_date = $escale || (
                function_exists('roleattribut_guard_is_supervisor') && roleattribut_guard_is_supervisor()
            );
            $qui = function_exists('caissier_validation_personne_where')
                ? caissier_validation_personne_where('d.idop_dep', 'd.opevalidchef', $use)
                : "(d.idop_dep = {$use} OR d.opevalidchef = {$use})";
            $caisse_sql = $escale ? '' : "AND d.idcaisse_depens = '{$idcais}'";
            if (!$escale && !(function_exists('sous_caisse_est_enfant') && sous_caisse_est_enfant($idcais))) {
                $caisse_sql .= ' AND cs.gexp_caiss = ' . $this->db->escape($gid);
            }
            $idcaisse_sel = $escale ? (string) $idcais : 'd.idcaisse_depens';
            $gexp_sel = $escale ? $this->db->escape($gid) : 'cs.gexp_caiss';
            $date_sel = $par_date ? 'd.date_depens AS date_arret, COUNT(*) AS nb_ops,' : '';
            $group = $par_date
                ? ($escale ? 'd.date_depens, cu.is_conect' : 'd.date_depens, d.idcaisse_depens, cs.gexp_caiss, cu.is_conect')
                : 'd.idcaisse_depens, cs.gexp_caiss, cu.is_conect';
            $ordre = $par_date ? ' ORDER BY d.date_depens ASC' : '';

            return $this->db->query(
                "SELECT SUM(d.montant_depens) AS mont, {$date_sel} {$use} AS idop_dep, cu.is_conect, {$idcaisse_sel} AS idcaisse_depens, {$gexp_sel} AS gexp_caiss FROM depense d
                JOIN attributions_role ar ON ar.roleattribut = {$use}
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND d.active_dep = 1
                {$caisse_sql}
                AND {$qui}
                AND d.is_validedep = 0
                AND d.is_actifdep = 0
                AND (d.is_actifdepad = 0 OR d.is_actifdepad IS NULL)
                AND COALESCE(d.valid_depens, '') = 'valid'
                AND d.actif_deps = 0
                AND d.date_depens <= '$today'
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                " . caissier_escale_nom_filtre_sql('d.nom_perso') . "
                GROUP BY {$group}{$ordre}")->result();
        }

        /**
         * Détail des dépenses d'escale arrêtées par le chef, en attente de la caissière.
         */
        public function valideget_details($cid, $gid, $idcais, $use)
        {
            unset($gid, $idcais);
            $today = mdate('%Y-%m-%d', now());
            $use = (int) $use;
            $qui = function_exists('caissier_validation_personne_where')
                ? caissier_validation_personne_where('d.idop_dep', 'd.opevalidchef', $use)
                : "(d.idop_dep = {$use} OR d.opevalidchef = {$use})";

            return $this->db->query(
                "SELECT d.id_depense, d.montant_depens, d.date_depens, d.date_insert, d.createddep_at,
                        d.type_depense, d.nom_perso, d.idop_dep,
                        cu_aut.username AS auteur_user, u_aut.first_name AS auteur_prenom, u_aut.last_name AS auteur_nom,
                        ar_aut.userole AS auteur_role,
                        cu_ch.username AS adjoint_user, u_ch.first_name AS adjoint_prenom, u_ch.last_name AS adjoint_nom
                FROM depense d
                JOIN attributions_role ar_aut ON d.idop_dep = ar_aut.roleattribut
                JOIN user_login ul_aut ON ar_aut.idgestcompte = ul_aut.uid_login
                JOIN compte_user cu_aut ON ul_aut.uid_usercpte = cu_aut.cpuser_id
                LEFT JOIN utilisateurs u_aut ON cu_aut.userlog_id = u_aut.uid
                LEFT JOIN attributions_role ar_ch ON COALESCE(NULLIF(d.opevalidchef, 0), d.idop_dep) = ar_ch.roleattribut
                LEFT JOIN user_login ul_ch ON ar_ch.idgestcompte = ul_ch.uid_login
                LEFT JOIN compte_user cu_ch ON ul_ch.uid_usercpte = cu_ch.cpuser_id
                LEFT JOIN utilisateurs u_ch ON cu_ch.userlog_id = u_ch.uid
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = ?
                AND d.active_dep = 1
                AND {$qui}
                AND d.is_validedep = 0
                AND d.is_actifdep = 0
                AND (d.is_actifdepad = 0 OR d.is_actifdepad IS NULL)
                AND COALESCE(d.valid_depens, '') = 'valid'
                AND d.actif_deps = 0
                AND d.date_depens <= ?
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                " . caissier_escale_nom_filtre_sql('d.nom_perso') . "
                ORDER BY d.date_depens ASC, d.id_depense ASC",
                array($cid, $today)
            )->result();
        }

        public function validegead($cid, $gid, $idcais, $use)
        {
            // Option B : dépenses validées adjoint, en attente confirmation principal.
            $today = mdate('%Y-%m-%d', now());
            $pending = caisse_validation_pending_adjoint_depense_sql((int) $use, 'd');
            $escale = function_exists('caissier_escale_page_active') && caissier_escale_page_active();
            $caisseSql = $escale
                ? ''
                : ('AND ' . sous_caisse_filtre_page('d.idcaisse_depens', $idcais, $gid));
            return $this->db->query(
                "SELECT SUM(montant_depens) AS mont, d.date_depens AS date_arret, d.opevalidad, cu.is_conect,
                        d.idcaisse_depens, cs.gexp_caiss, COUNT(*) AS nb_ops
                FROM depense d
                JOIN attributions_role ar ON d.idop_dep = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND d.active_dep = 1
                {$caisseSql}
                AND {$pending}
                AND d.actif_deps = 0
                AND d.date_depens <= '$today'
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                " . caissier_escale_nom_filtre_sql('d.nom_perso') . "
                GROUP BY d.date_depens, cs.id_caiss, d.opevalidad, cu.is_conect, d.idcaisse_depens, cs.gexp_caiss
                ORDER BY d.date_depens ASC"
            )->result();
        }

        /**
         * Détail dépenses arrêt adjoint (modale caissier).
         */
        public function validegead_details($cid, $gid, $idcais, $use, $date = null)
        {
            $today = mdate('%Y-%m-%d', now());
            $pending = caisse_validation_pending_adjoint_depense_sql((int) $use, 'd');
            $dateSql = '';
            $df = trim((string) $date);
            if ($df !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $df)) {
                $dateSql = ' AND d.date_depens = ' . $this->db->escape($df);
            }
            $escale = function_exists('caissier_escale_page_active') && caissier_escale_page_active();
            $caisseSql = '';
            $bind = array($cid);
            if (!$escale) {
                $caisseSql = 'AND ' . sous_caisse_predicat('d.idcaisse_depens', $idcais);
                if (!(function_exists('sous_caisse_est_enfant') && sous_caisse_est_enfant($idcais))) {
                    $caisseSql .= ' AND cs.gexp_caiss = ?' . sous_caisse_scope_sql('cs');
                    $bind[] = $gid;
                }
            }
            $bind[] = $today;
            return $this->db->query(
                "SELECT d.id_depense, d.montant_depens, d.date_depens, d.date_insert, d.createddep_at,
                        d.type_depense, d.idop_dep, d.opevalidad,
                        cu_aut.username AS auteur_user, u_aut.first_name AS auteur_prenom, u_aut.last_name AS auteur_nom,
                        ar_aut.userole AS auteur_role,
                        cu_ad.username AS adjoint_user, u_ad.first_name AS adjoint_prenom, u_ad.last_name AS adjoint_nom
                FROM depense d
                JOIN attributions_role ar_aut ON d.idop_dep = ar_aut.roleattribut
                JOIN user_login ul_aut ON ar_aut.idgestcompte = ul_aut.uid_login
                JOIN compte_user cu_aut ON ul_aut.uid_usercpte = cu_aut.cpuser_id
                LEFT JOIN utilisateurs u_aut ON cu_aut.userlog_id = u_aut.uid
                LEFT JOIN attributions_role ar_ad ON d.opevalidad = ar_ad.roleattribut
                LEFT JOIN user_login ul_ad ON ar_ad.idgestcompte = ul_ad.uid_login
                LEFT JOIN compte_user cu_ad ON ul_ad.uid_usercpte = cu_ad.cpuser_id
                LEFT JOIN utilisateurs u_ad ON cu_ad.userlog_id = u_ad.uid
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = ?
                AND d.active_dep = 1
                {$caisseSql}
                AND {$pending}
                AND d.actif_deps = 0
                AND d.date_depens <= ?
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                {$dateSql}
                " . caissier_escale_nom_filtre_sql('d.nom_perso') . "
                ORDER BY d.date_depens ASC, d.date_insert ASC, d.id_depense ASC",
                $bind
            )->result();
        }

        /** Dépenses saisies par chef guichet (role 5/16), en attente validation caissier. */
        public function valideget_saisie($cid, $gid, $idcais, $use)
        {
            $today = mdate('%Y-%m-%d', now());
            return $this->db->query(
                "SELECT SUM(montant_depens) AS mont, d.idop_dep, cu.is_conect, d.idcaisse_depens, cs.gexp_caiss FROM depense d
                JOIN attributions_role ar ON d.idop_dep = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND ul.guser = '$gid'
                AND d.active_dep = 0
                AND " . sous_caisse_predicat('d.idcaisse_depens', $idcais) . "
                AND d.idop_dep = '$use'
                " . sous_caisse_filtre_gare_sql('cs', $gid) . "
                AND d.is_validedep = 0
                AND d.is_actifdep = 0
                AND d.actif_deps = 0
                AND d.date_depens <= '$today'
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                GROUP BY cs.id_caiss, ar.roleattribut")->result();
        }

        /** Agrégat validation dépense selon le rôle du profil affiché. */
        public function valideget_par_profil($cid, $gid, $idcais, $use, $userole)
        {
            // File 4/18 : uniquement après arrêt chef. Pas de file « saisie ouverte ».
            if (recette_role_is_validateur_adjoint($userole)) {
                return $this->validegead($cid, $gid, $idcais, $use);
            }
            return $this->valideget($cid, $gid, $idcais, $use);
        }
        //comptable
        
        public function validget($cid, $gid, $uc)
        {
            $today = mdate('%Y-%m-%d', now());
            return $this->db->query(
                "SELECT * FROM depense d
                JOIN attributions_role ar ON d.idop_dep = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND d.ferme_caisdep = 1
                AND d.validcptabledep = 0
                " . sous_caisse_filtre_gare_sql('cs', $gid) . "
                AND d.opevalid = '$uc'
                AND d.date_depens >='$today'
                ORDER BY d.date_depens ASC")->result();
        }

        public function validget1($cid, $gid, $cp, $d1, $d2, $uop)
        {
            $companyFilter = ($cp === null || $cp === '')
                ? ''
                : ' AND d.compkey_dep = ' . $this->db->escape($cp);

            return $this->db->query(
                "SELECT * FROM depense d
                JOIN attributions_role ar ON d.idop_dep = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = ?
                AND d.date_depens BETWEEN ? AND ?
                AND d.ferme_caisdep = 1
                AND d.validcptabledep = 0
                AND cs.gexp_caiss = ?" . sous_caisse_scope_sql('cs') . "
                AND d.opevalid = ?
                {$companyFilter}
                ORDER BY d.date_depens ASC",
                array($cid, $d1, $d2, $gid, (int) $uop)
            )->result();
        }
        public function validgetmont($cid, $gid, $uc)
        {
            $today = mdate('%Y-%m-%d', now());
                return $this->db->query("SELECT SUM(montant_depens) AS montant_depens FROM depense d
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND d.ferme_caisdep = 1
                AND d.validcptabledep = 0
                AND d.actif_deps = 0
                " . sous_caisse_filtre_gare_sql('cs', $gid) . "
                AND d.opevalid = '$uc'
                GROUP BY cs.id_caiss")->row();
        }


        //jour depense
        public function depens_pr($cid, $idcais, $gid, $conect)
        {
            $today = mdate('%Y-%m-%d', now());
            return $this->db->query(
                "SELECT SUM(montant_depens) AS total FROM depense d
                JOIN attributions_role ar ON d.idop_dep = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND d.is_actifdep = 0
                AND d.opevalid = '$conect'
                AND d.date_depens <= '$today'
                AND cu.is_conect = 1
                AND d.ferme_caisdep = 1
                AND cs.id_caiss = '$idcais'
                " . sous_caisse_filtre_gare_sql('cs', $gid) . "
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                " . (function_exists('recette_role_hors_escale_sql') ? recette_role_hors_escale_sql('d.nom_perso', 'd.idop_dep') : '') . "
                GROUP BY cs.id_caiss")->row();
        }

        public function depenscais_pr($cid, $idcais, $gid, $conect)
        {
            $today = mdate('%Y-%m-%d', now());
            return $this->db->query(
                "SELECT SUM(montant_depens) AS total FROM depense d
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND d.is_actifdep = 1
                AND d.actif_deps = 0
                AND d.ferme_caisdep = 0
                AND d.date_depens <= '$today'
                AND cs.id_caiss = '$idcais'
                " . sous_caisse_filtre_gare_sql('cs', $gid) . "
                AND d.opevalid = '$conect'
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                " . (function_exists('recette_role_hors_escale_sql') ? recette_role_hors_escale_sql('d.nom_perso', 'd.idop_dep') : '') . "
                GROUP BY cs.id_caiss")->row();
        }

        public function depenscaisse($cid, $g, $idcais, $conect)
        {
            $today = mdate('%Y-%m-%d', now());

            return $this->db->query(
                "SELECT SUM(montant_depens) AS total, d.idop_dep, cu.is_conect, d.idcaisse_depens, cs.gexp_caiss FROM depense d
                JOIN attributions_role ar ON d.idop_dep = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND d.is_actifdep = 1
                AND d.arret_caisdep = 1
                AND d.is_validedep = 1
                AND d.ferme_caisdep = 0
                AND d.date_depens <= '$today'
                AND d.idop_dep = '$conect'
                AND cs.id_caiss = '$idcais'
                " . sous_caisse_filtre_gare_sql('cs', $g) . "
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                AND d.actif_deps = 0
                GROUP BY cs.id_caiss, d.idop_dep")->result();
        }
        //tri depense chef guichet
        public function tridepense_adjoint($cid, $gid, $conect, $dt1, $dt2, $comp = FALSE, $typ = FALSE, $gr = FALSE, $nm = FALSE, $iddep = FALSE, $sousgare = null, $escale_ops = null)
        {
            $filtre_type = $this->_filtre_type_depense($typ);
            $filtre_genre = $this->_filtre_genre_depense($gr);
            $filtre_lieu = $this->_filtre_lieu_depense($sousgare, $escale_ops);
            $comp = trim((string) $comp);
            $filtre_comp = ($comp === '') ? '' : " AND d.compkey_dep = '".$this->db->escape_str($comp)."'";
            $nm = trim((string) $nm);
            $filtre_nom = ($nm === '') ? '' : " AND d.nom_perso = '".$this->db->escape_str($nm)."'";
            $filtre_id = ($iddep === FALSE || $iddep === '' || $iddep === null)
                ? ''
                : " AND d.id_depense = '".$this->db->escape_str($iddep)."'";
            $q = $this->db->query(
                "SELECT gr.genre_depens, d.type_depense, d.nom_perso, d.commentaire, d.montant_depens, d.motif, d.idop_dep, d.date_depens FROM depense d
                JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '".$this->db->escape_str($cid)."'
                AND d.date_depens BETWEEN '".$this->db->escape_str($dt1)."' AND '".$this->db->escape_str($dt2)."'
                AND (d.idop_dep = '".$this->db->escape_str($conect)."' OR d.opevalidchef = '".$this->db->escape_str($conect)."')
                " . sous_caisse_filtre_gare_sql('cs', $gid) . "
                $filtre_lieu
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                $filtre_comp
                $filtre_type
                $filtre_genre
                $filtre_nom
                $filtre_id
                ORDER BY d.date_depens ASC"
            );
            if (!$q) {
                return ($filtre_id !== '') ? null : array();
            }
            return ($filtre_id !== '') ? $q->row() : $q->result();
        }

        public function autretridepense_adjoint($cid, $gid, $adjoint, $dt1, $dt2, $typ = FALSE, $gr = FALSE, $nm = FALSE, $comp = FALSE, $iddep = FALSE)
        {
            if ($comp === '' AND $typ === '' AND $gr === '' AND $nm === '' AND $iddep === FALSE) {
                    return $this->db->query(
                    "SELECT gr.genre_depens, d.type_depense, d.nom_perso, d.commentaire, d.montant_depens, d.motif, d.idop_dep, d.date_depens FROM depense d
                    JOIN attributions_role ar ON d.idop_dep = ar.roleattribut
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                    JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                    JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                    JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                    JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND d.date_depens BETWEEN '$dt1' AND '$dt2'
                    AND d.actif_deps = 0
                    AND d.active_dep = 0
                    AND d.idop_dep = '$conect'
                    AND cs.gexp_caiss='$gid'
                    AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                    ORDER BY d.date_depens ASC")->result();
            }
            if ($typ === '' AND $gr === '' AND $nm === '' AND $iddep === FALSE) {
                return $this->db->query(
                    "SELECT gr.genre_depens, d.type_depense, d.nom_perso, d.commentaire, d.montant_depens, d.motif, d.idop_dep, d.date_depens FROM depense d
                    JOIN attributions_role ar ON d.idop_dep = ar.roleattribut
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                    JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                    JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                    JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                    JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND d.compkey_dep = '$comp'
                    AND d.actif_deps = 0
                    AND d.active_dep = 0
                    AND d.date_depens BETWEEN '$dt1' AND '$dt2'
                    AND d.idop_dep = '$adjoint'
                    AND cs.gexp_caiss='$gid'
                    AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                    ORDER BY d.date_depens ASC")->result();
            }
            
            elseif($gr === '' AND $nm === '' AND $iddep === FALSE)
            {
                return $this->db->query(
                    "SELECT gr.genre_depens, d.type_depense, d.nom_perso, d.commentaire, d.montant_depens, d.motif, d.idop_dep, d.date_depens FROM depense d
                    JOIN attributions_role ar ON d.idop_dep = ar.roleattribut
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                    JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                    JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                    JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                    JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND d.compkey_dep = '$comp'
                    AND d.actif_deps = 0
                    AND d.active_dep = 0
                    AND d.date_depens BETWEEN '$dt1' AND '$dt2'
                    AND TRIM(d.type_depense) = '" . $this->db->escape_str(trim((string) $typ)) . "'
                    AND d.idop_dep = '$adjoint'
                    AND cs.gexp_caiss='$gid'
                    AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                    ORDER BY d.date_depens ASC")->result();
            }
            elseif($nm === '' AND $iddep === FALSE)
            {
                return $this->db->query(
                    "SELECT gr.genre_depens, d.type_depense, d.nom_perso, d.commentaire, d.montant_depens, d.idop_dep, d.motif, d.date_depens FROM depense d
                    JOIN attributions_role ar ON d.idop_dep = ar.roleattribut
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                    JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                    JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                    JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                    JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND d.compkey_dep = '$comp'
                    AND d.actif_deps = 0
                    AND d.active_dep = 0
                    AND d.date_depens BETWEEN '$dt1' AND '$dt2'
                    AND TRIM(d.type_depense) = '" . $this->db->escape_str(trim((string) $typ)) . "'
                    AND TRIM(gr.genre_depens) = '" . $this->db->escape_str(trim((string) $gr)) . "'
                    AND d.idop_dep = '$adjoint'
                    AND cs.gexp_caiss='$gid'
                    AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                    ORDER BY d.date_depens ASC")->result();
            }
            elseif($iddep === FALSE)
            {
                return $this->db->query(
                    "SELECT gr.genre_depens, d.type_depense, d.nom_perso, d.commentaire, d.montant_depens, d.idop_dep, d.motif, d.date_depens FROM depense d
                    JOIN attributions_role ar ON d.idop_dep = ar.roleattribut
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                    JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                    JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                    JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                    JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND d.compkey_dep = '$comp'
                    AND d.actif_deps = 0
                    AND d.active_dep = 0
                    AND d.date_depens BETWEEN '$dt1' AND '$dt2'
                    AND TRIM(d.type_depense) = '" . $this->db->escape_str(trim((string) $typ)) . "'
                    AND TRIM(gr.genre_depens) = '" . $this->db->escape_str(trim((string) $gr)) . "'
                    AND d.nom_perso = '$nm'
                    AND d.idop_dep = '$adjoint'
                    AND cs.gexp_caiss='$gid'
                    AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                    ORDER BY d.date_depens ASC")->result();
            }
                return $this->db->query(
                    "SELECT gr.genre_depens, d.type_depense, d.nom_perso, d.commentaire, d.montant_depens, d.idop_dep, d.motif, d.date_depens FROM depense d
                    JOIN attributions_role ar ON d.idop_dep = ar.roleattribut
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                    JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                    JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                    JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                    JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND d.compkey_dep = '$comp'
                    AND d.actif_deps = 0
                    AND d.active_dep = 0
                    AND d.date_depens BETWEEN '$dt1' AND '$dt2'
                    AND TRIM(d.type_depense) = '" . $this->db->escape_str(trim((string) $typ)) . "'
                    AND TRIM(gr.genre_depens) = '" . $this->db->escape_str(trim((string) $gr)) . "'
                    AND d.nom_perso = '$nm'
                    AND d.id_depense = '$iddep'
                    AND d.idop_dep = '$adjoint'
                    AND cs.gexp_caiss='$gid'
                    AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                    ORDER BY d.date_depens ASC")->row();
        }

        /**
         * @param bool $gare_scope true = toute la gare (chef guichet), false = caisse + sous-gare
         */
        /**
         * Dépenses d'escale encore chez le chef.
         *
         * @param string $cid
         * @param string $idg
         * @param int[] $ops
         * @return array
         */
        public function ad_getdepen_escale($cid, $idg, array $ops, $porteur = 0)
        {
            $lieu = function_exists('escale_ligne_lieu_sql') ? escale_ligne_lieu_sql('d.nom_perso', 'd.idop_dep') : '';
            $op_sql = ($lieu !== '') ? $lieu : recette_role_ops_ou_nom_sql(array('d.idop_dep'), 'd.nom_perso', $ops);
            $qui = function_exists('recette_role_porteur_personne_sql')
                ? recette_role_porteur_personne_sql('d.idop_dep', 'd.opevalidchef', $porteur)
                : recette_role_porteur_sql('d.idop_dep', 'd.opevalidchef', $porteur);
            $gare_sql = ($lieu !== '') ? '' : "AND cs.gexp_caiss = " . $this->db->escape($idg);
            $open_sql = recette_role_rd_open_depense_sql('5', true, 'd');

            return $this->db->query(
                "SELECT * FROM depense d
                JOIN type_personnel tp ON d.typpersonel = tp.idtyperso
                JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                JOIN attributions_role ar ON d.idop_dep = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                {$gare_sql}
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                {$open_sql}
                AND IFNULL(d.is_actifdepad, 0) = 0
                {$qui}
                {$op_sql}
                ORDER BY d.date_depens DESC, d.id_depense DESC"
            )->result();
        }

        /**
         * Dépenses d'escale déjà chez le caissier adjoint ou le principal.
         *
         * @param string $cid
         * @param string $idg
         * @param int[] $ops
         * @param string $niveau principal|adjoint
         * @return array
         */
        public function liste_caisse_escale($cid, $idg, array $ops, $niveau, $famille = 'ticket')
        {
            $lieu = function_exists('escale_ligne_lieu_sql') ? escale_ligne_lieu_sql('d.nom_perso', 'd.idop_dep') : '';
            $op_sql = ($lieu !== '') ? $lieu : recette_role_ops_ou_nom_sql(array('d.idop_dep'), 'd.nom_perso', $ops);
            $etat = ($niveau === 'adjoint')
                ? 'AND d.ferme_caisdep = 0 AND d.is_actifdepad = 1 AND IFNULL(d.is_actifdep, 0) = 0 AND IFNULL(d.actif_deps, 0) = 0'
                : 'AND d.ferme_caisdep = 0 AND d.is_actifdep = 1 AND IFNULL(d.actif_deps, 0) = 0';
            $qui = function_exists('caissier_escale_validateur_sql')
                ? caissier_escale_validateur_sql(($niveau === 'adjoint') ? 'd.opevalidad' : 'd.opevalid')
                : '';
            $gare_sql = function_exists('caissier_escale_caisse_sql')
                ? caissier_escale_caisse_sql('cs', $idg)
                : ('AND cs.gexp_caiss = ' . $this->db->escape($idg));
            // Aligné recettes escale : ticket hors Courrier, famille courrier = Courrier seul.
            $type_sql = ($famille === 'courrier')
                ? "AND d.type_depense = 'Courrier'"
                : "AND " . ticket_sql_depense_ticket_only('d');

            return $this->db->query(
                "SELECT * FROM depense d
                JOIN type_personnel tp ON d.typpersonel = tp.idtyperso
                JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                {$gare_sql}
                {$etat}
                {$qui}
                {$type_sql}
                {$op_sql}
                ORDER BY d.id_depense DESC"
            )->result();
        }

        public function ad_getdepen($cid, $idg, $sg, $idcais, $cx, $pk = FALSE, $userole = null, $gare_scope = false)
        {
            $cx = (int) $cx;
            if ($userole === null) {
                $userole = recette_role_userole_for_attribut($cx);
            }
            $last_arret_dep = $this->last_arret_depenses_date($cx, $idg, $userole);
            $after_pending = $last_arret_dep;
            if ($gare_scope && !recette_role_is_chef_guichet_rd_list($userole, true)) {
                $this->load->model('Recette_model', 'm_recette_rd');
                $last_arret_rec = $this->m_recette_rd->last_arret_recettes_date($cx, $idg, $userole);
                $after_pending = recette_role_after_pending_rd_date($last_arret_rec, $last_arret_dep);
            }
            $date_sql = recette_role_rd_date_sql($after_pending, $userole, $gare_scope, 'd.date_depens');
            $op_sql = recette_role_op_sql_depense_list($cx, $userole, $gare_scope);
            $lieu_sql = function_exists('escale_ligne_lieu_sql') ? escale_ligne_lieu_sql('d.nom_perso', 'd.idop_dep') : '';
            $pending_sql = recette_role_pending_depense_sql($userole);
            $active_sql = recette_role_rd_active_depense_sql($userole, $gare_scope);
            $caisse_sql = $gare_scope ? '' : ('AND ' . sous_caisse_predicat('cs.id_caiss', $idcais));
            $sg_sql = $gare_scope ? '' : "AND d.sousgidepens = '$sg'";
            if ($pk === FALSE) {
                return $this->db->query(
                "SELECT * FROM depense d
                JOIN type_personnel tp ON d.typpersonel = tp.idtyperso
                JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                JOIN attributions_role ar ON d.idop_dep = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                {$active_sql}
                {$pending_sql}
                {$date_sql}
                " . sous_caisse_filtre_gare_sql('cs', $idg) . "
                {$caisse_sql}
                {$op_sql}
                {$sg_sql}
                {$lieu_sql}
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                ORDER BY d.date_depens DESC, d.id_depense DESC")->result();
            }
            return $this->db->query(
                "SELECT * FROM depense d
                JOIN type_personnel tp ON d.typpersonel = tp.idtyperso
                JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                JOIN attributions_role ar ON d.idop_dep = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                {$active_sql}
                {$pending_sql}
                {$date_sql}
                " . sous_caisse_filtre_gare_sql('cs', $idg) . "
                {$caisse_sql}
                {$op_sql}
                {$sg_sql}
                {$lieu_sql}
                AND d.id_depense = '$pk'
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                ORDER BY d.date_depens DESC, d.id_depense DESC")->row();
        }

       
        //depenses du jour 
        public function ad_depens($cid, $g, $idcais, $conect)
        {
            $conect = (int) $conect;
            $userole = recette_role_userole_for_attribut($conect);
            $escale_page = function_exists('caissier_escale_ops_from_request') && caissier_escale_ops_from_request();
            if ($escale_page && function_exists('caissier_validation_personne_where')) {
                $op_sql = recette_role_is_validateur_adjoint($userole)
                    ? 'AND ' . caissier_validation_personne_where('d.opevalidad', '', $conect)
                        . ' AND d.is_actifdepad = 1 AND d.is_actifdep = 0 AND IFNULL(d.arret_caisdep, 0) = 0'
                    : 'AND ' . caissier_validation_personne_where('d.idop_dep', 'd.opevalidchef', $conect)
                        . ' AND d.active_dep = 0';
            } else {
                $op_sql = recette_role_is_validateur_adjoint($userole)
                    ? "AND d.opevalidad = {$conect} AND d.is_actifdepad = 1 AND d.is_actifdep = 0 AND IFNULL(d.arret_caisdep, 0) = 0"
                    : "AND (d.idop_dep = {$conect} OR d.opevalidchef = {$conect}) AND d.active_dep = 0"
                        . " AND IFNULL(d.is_actifdep, 0) = 0"
                        . " AND (d.is_validedep = 0 OR d.is_validedep IS NULL)";
            }
            $caisse_sql = $escale_page
                ? ''
                : ("AND cs.gexp_caiss = '$g' AND cs.id_caiss = '$idcais'");
            $group_sql = $escale_page ? '' : 'GROUP BY cs.id_caiss';
            $peri = '';
            if ($escale_page) {
                $peri = function_exists('caissier_escale_nom_filtre_sql') ? caissier_escale_nom_filtre_sql('d.nom_perso') : '';
            } elseif (recette_role_is_validateur_adjoint($userole)) {
                $peri = function_exists('caissier_escale_nom_filtre_sql') ? caissier_escale_nom_filtre_sql('d.nom_perso') : '';
            } elseif (function_exists('recette_role_hors_escale_sauf_saisie_sql')) {
                $peri = recette_role_hors_escale_sauf_saisie_sql('d.nom_perso', 'd.idop_dep', $conect);
            } elseif (function_exists('caissier_escale_nom_filtre_sql')) {
                $peri = caissier_escale_nom_filtre_sql('d.nom_perso');
            }

            return $this->db->query(
                "SELECT SUM(montant_depens) AS total FROM depense d
                JOIN attributions_role ar ON d.idop_dep = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                {$op_sql}
                AND d.actif_deps = 0
                {$caisse_sql}
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                {$peri}
                {$group_sql}")->row();
        }

        // Dépenses de la caisse (stock arrêté chef, jusqu'à l'arrêt caisse).
        // Aligné sur ad_recetcais : ne pas filtrer is_actifdep / is_validedep,
        // sinon les dépenses validées par le caissier disparaissent du rapport caisse.
        public function ad_depenscais($cid, $g, $idcais, $conect, $sg = null)
        {
            $today = mdate('%Y-%m-%d', now());
            $conect = (int) $conect;
            $userole = recette_role_userole_for_attribut($conect);
            $op_sql = recette_role_is_validateur_adjoint($userole)
                ? "AND d.opevalidad = {$conect} AND d.is_actifdepad = 1 AND d.is_actifdep = 0"
                : "AND (d.idop_dep = {$conect} OR d.opevalidchef = {$conect})";
            $sg_sql = '';
            if ($sg !== null && $sg !== '' && $sg !== false) {
                $sg_sql = 'AND d.sousgidepens = ' . $this->db->escape($sg);
            }

            return $this->db->query(
                "SELECT SUM(montant_depens) AS total FROM depense d
                JOIN attributions_role ar ON d.idop_dep = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND d.active_dep = 1
                AND d.actif_deps = 0
                AND d.arret_caisdep = 0
                {$op_sql}
                AND d.date_depens <= '$today'
                " . sous_caisse_filtre_gare_sql('cs', $g) . "
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                AND cs.id_caiss = '$idcais'
                {$sg_sql}
                GROUP BY cs.id_caiss")->row();
        }


        //recapt comptable

        public function valdtridepense($cid, $comp, $gid, $uop, $dt1, $dt2, $typ = FALSE, $gr = FALSE, $nm = FALSE, $iddep = FALSE)
        {
            $filtre_type = $this->_filtre_type_depense($typ);
            $filtre_genre = $this->_filtre_genre_depense($gr);
            $comp = trim((string) $comp);
            $filtre_comp = ($comp === '') ? '' : " AND d.compkey_dep = '".$this->db->escape_str($comp)."'";
            $nm = trim((string) $nm);
            $filtre_nom = ($nm === '') ? '' : " AND d.nom_perso = '".$this->db->escape_str($nm)."'";
            $filtre_id = ($iddep === FALSE || $iddep === '' || $iddep === null)
                ? ''
                : " AND d.id_depense = '".$this->db->escape_str($iddep)."'";
            $q = $this->db->query(
                "SELECT gr.genre_depens, d.type_depense, d.nom_perso, d.commentaire, d.montant_depens, d.motif, d.date_depens FROM depense d
                JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '".$this->db->escape_str($cid)."'
                AND ex.code_gaexp = '".$this->db->escape_str($gid)."'
                AND d.date_depens BETWEEN '".$this->db->escape_str($dt1)."' AND '".$this->db->escape_str($dt2)."'
                AND (d.is_actifdep = 1 OR d.validcptabledep = 1)
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                AND (d.opevalid = '".$this->db->escape_str($uop)."' OR d.idop_dep = '".$this->db->escape_str($uop)."')
                $filtre_comp
                $filtre_type
                $filtre_genre
                $filtre_nom
                $filtre_id
                ORDER BY d.date_depens ASC"
            );
            if (!$q) {
                return ($filtre_id !== '') ? null : array();
            }
            return ($filtre_id !== '') ? $q->row() : $q->result();
        }

        public function valdautretridepense($cid, $comp, $gid, $uop, $dt1, $dt2, $typ = FALSE, $gr = FALSE, $nm = FALSE, $iddep = FALSE)
        {
            
            if ($typ === '' AND $gr === '' AND $nm === '' AND $iddep === FALSE) {
                return $this->db->query(
                    "SELECT gr.genre_depens, d.type_depense, d.nom_perso, d.commentaire, d.montant_depens, d.motif, d.date_depens FROM depense d
                    JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                    JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                    JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                    JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND ex.code_gaexp = '$gid'
                    AND d.opevalid = '$uop'
                    AND d.date_depens BETWEEN '$dt1' AND '$dt2'
                    AND d.validcptabledep = 1
                    AND d.actif_deps = 0
                    ORDER BY d.date_depens ASC")->result();
            }
            
            elseif($gr === '' AND $nm === '' AND $iddep === FALSE)
            {
                return $this->db->query(
                    "SELECT gr.genre_depens, d.type_depense, d.nom_perso, d.commentaire, d.montant_depens, d.motif, d.date_depens FROM depense d
                    JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                    JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                    JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                    JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND d.actif_deps = 0
                    AND ex.code_gaexp = '$gid'
                    AND d.opevalid = '$uop'
                    AND d.date_depens BETWEEN '$dt1' AND '$dt2'
                    AND d.validcptabledep = 1
                    AND TRIM(d.type_depense) = '" . $this->db->escape_str(trim((string) $typ)) . "'
                    ORDER BY d.date_depens ASC")->result();
            }
            elseif($nm === '' AND $iddep === FALSE)
            {
                return $this->db->query(
                    "SELECT gr.genre_depens, d.type_depense, d.nom_perso, d.commentaire, d.montant_depens, d.motif, d.date_depens FROM depense d
                    JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                    JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                    JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                    JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND d.actif_deps = 0
                    AND ex.code_gaexp = '$gid'
                    AND d.date_depens BETWEEN '$dt1' AND '$dt2'
                    AND d.validcptabledep = 1
                    AND TRIM(d.type_depense) = '" . $this->db->escape_str(trim((string) $typ)) . "'
                    AND TRIM(gr.genre_depens) = '" . $this->db->escape_str(trim((string) $gr)) . "'
                    AND d.opevalid = '$uop'
                    ORDER BY d.date_depens ASC")->result();
            }
            elseif($iddep === FALSE)
            {
                return $this->db->query(
                    "SELECT gr.genre_depens, d.type_depense, d.nom_perso, d.commentaire, d.montant_depens, d.motif, d.date_depens FROM depense d
                    JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                    JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                    JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                    JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND d.actif_deps = 0
                    AND ex.code_gaexp = '$gid'
                    AND d.date_depens BETWEEN '$dt1' AND '$dt2'
                    AND d.validcptabledep = 1
                    AND TRIM(d.type_depense) = '" . $this->db->escape_str(trim((string) $typ)) . "'
                    AND TRIM(gr.genre_depens) = '" . $this->db->escape_str(trim((string) $gr)) . "'
                    AND d.nom_perso = '$nm'
                    AND d.opevalid = '$uop'
                    ORDER BY d.date_depens ASC")->result();
            }
                return $this->db->query(
                    "SELECT gr.genre_depens, d.type_depense, d.nom_perso, d.commentaire, d.montant_depens, d.motif, d.date_depens FROM depense d
                    JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                    JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                    JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                    JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND d.date_depens BETWEEN '$dt1' AND '$dt2'
                    AND d.validcptabledep = 1
                    AND d.actif_deps = 0
                    AND TRIM(d.type_depense) = '" . $this->db->escape_str(trim((string) $typ)) . "'
                    AND TRIM(gr.genre_depens) = '" . $this->db->escape_str(trim((string) $gr)) . "'
                    AND ex.code_gaexp = '$gid'
                    AND d.nom_perso = '$nm'
                    AND d.id_depense = '$iddep'
                    AND d.opevalid = '$uop'
                    ORDER BY d.date_depens ASC")->row();
        }
        //tri depense chef guichet
        public function trisdepens_saisie($cid, $g, $cais, $conect, $dt1, $dt2, $comp, $typ = FALSE)
        {
            if ($typ === '') {
                return $this->db->query(
                    "SELECT cu.username, d.type_depense, d.nom_perso, d.commentaire, d.montant_depens, d.motif, d.idop_dep, d.date_depens FROM depense d
                    JOIN attributions_role ar ON d.idop_dep = ar.roleattribut
                    JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                    JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                    JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                    JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                    JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND d.compkey_dep = '$comp'
                    " . sous_caisse_filtre_gare_sql('cs', $g) . "
                    AND d.idcaisse_depens = '$cais'
                    AND d.idop_dep = '$conect'
                    AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                    AND d.active_dep = 0
                    AND d.actif_deps = 0
                    AND d.date_depens BETWEEN '$dt1' AND '$dt2'
                    ORDER BY d.date_depens ASC")->result();
            }

            return $this->db->query(
                "SELECT cu.username, d.type_depense, d.nom_perso, d.commentaire, d.montant_depens, d.motif, d.idop_dep, d.date_depens FROM depense d
                JOIN attributions_role ar ON d.idop_dep = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND d.compkey_dep = '$comp'
                " . sous_caisse_filtre_gare_sql('cs', $g) . "
                AND d.idcaisse_depens = '$cais'
                AND d.idop_dep = '$conect'
                AND TRIM(d.type_depense) = '" . $this->db->escape_str(trim((string) $typ)) . "'
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                AND d.active_dep = 0
                AND d.actif_deps = 0
                AND d.date_depens BETWEEN '$dt1' AND '$dt2'
                ORDER BY d.date_depens ASC")->result();
        }

        public function trisdepens_par_profil($cid, $g, $cais, $conect, $userole, $dt1, $dt2, $comp, $typ = FALSE)
        {
            if (recette_role_is_saisie($userole)) {
                return $this->trisdepens_saisie($cid, $g, $cais, $conect, $dt1, $dt2, $comp, $typ);
            }
            if (recette_role_is_validateur_adjoint($userole)) {
                return $this->trisdepens_opevalidad($cid, $g, $cais, $conect, $dt1, $dt2, $comp, $typ);
            }
            if (recette_role_is_validateur_principal($userole)) {
                return $this->trisdepens_opevalid($cid, $g, $cais, $conect, $dt1, $dt2, $comp, $typ);
            }
            return $this->trisdepens($cid, $g, $cais, $conect, $dt1, $dt2, $comp, $typ);
        }

        public function trisdepens_opevalid($cid, $g, $cais, $conect, $dt1, $dt2, $comp, $typ = FALSE)
        {
            $typ_filter = ($typ === '') ? '' : "AND TRIM(d.type_depense) = '" . $this->db->escape_str(trim((string) $typ)) . "'";
            return $this->db->query(
                "SELECT cu.username, d.type_depense, d.nom_perso, d.commentaire, d.montant_depens, d.motif, d.idop_dep, d.date_depens FROM depense d
                JOIN attributions_role ar ON d.idop_dep = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND d.compkey_dep = '$comp'
                " . sous_caisse_filtre_gare_sql('cs', $g) . "
                AND d.idcaisse_depens = '$cais'
                AND d.opevalid = '$conect'
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                AND d.active_dep = 1
                AND d.actif_deps = 0
                AND d.date_depens BETWEEN '$dt1' AND '$dt2'
                $typ_filter
                ORDER BY d.date_depens ASC")->result();
        }

        public function trisdepens_opevalidad($cid, $g, $cais, $conect, $dt1, $dt2, $comp, $typ = FALSE)
        {
            $typ_filter = ($typ === '') ? '' : "AND TRIM(d.type_depense) = '" . $this->db->escape_str(trim((string) $typ)) . "'";
            return $this->db->query(
                "SELECT cu.username, d.type_depense, d.nom_perso, d.commentaire, d.montant_depens, d.motif, d.idop_dep, d.date_depens FROM depense d
                JOIN attributions_role ar ON d.idop_dep = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '$cid'
                AND d.compkey_dep = '$comp'
                " . sous_caisse_filtre_gare_sql('cs', $g) . "
                AND d.idcaisse_depens = '$cais'
                AND d.opevalidad = '$conect'
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                AND d.active_dep = 1
                AND d.actif_deps = 0
                AND d.date_depens BETWEEN '$dt1' AND '$dt2'
                $typ_filter
                ORDER BY d.date_depens ASC")->result();
        }

        public function trisdepens($cid, $g, $cais, $conect, $dt1, $dt2, $comp, $typ = FALSE, $gr = FALSE)
        {
            $conect = trim((string) $conect);
            $comp = trim((string) $comp);
            $comp_sql = ($comp === '')
                ? ''
                : ("AND d.compkey_dep = '" . $this->db->escape_str($comp) . "'");
            // Opérateur optionnel : sans choix → toute la période (compagnie + dates).
            $op_sql = ((int) $conect > 0)
                ? ("AND d.idop_dep = '" . $this->db->escape_str($conect) . "'")
                : '';
            $typ = trim((string) (($typ === FALSE || $typ === null) ? '' : $typ));
            // Type document optionnel : si choisi, filtre exact.
            $typ_sql = ($typ === '')
                ? ''
                : ("AND TRIM(d.type_depense) = '" . $this->db->escape_str($typ) . "'");
            $gr = trim((string) (($gr === FALSE || $gr === null) ? '' : $gr));
            $gr_sql = ($gr === '')
                ? ''
                : ("AND TRIM(gr.genre_depens) = '" . $this->db->escape_str($gr) . "'");

            return $this->db->query(
                "SELECT cu.username, d.type_depense, gr.genre_depens, d.nom_perso, d.commentaire, d.montant_depens, d.motif, d.idop_dep, d.date_depens FROM depense d
                JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                JOIN attributions_role ar ON d.idop_dep = ar.roleattribut
                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '" . $this->db->escape_str($cid) . "'
                {$comp_sql}
                " . sous_caisse_filtre_gare_sql('cs', $g) . "
                AND d.idcaisse_depens = '" . $this->db->escape_str($cais) . "'
                {$op_sql}
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                AND d.ferme_caisdep = 0
                AND d.is_actifdep = 1
                AND d.is_validedep = 1
                AND IFNULL(d.actif_deps, 0) = 0
                AND d.date_depens BETWEEN '" . $this->db->escape_str($dt1) . "' AND '" . $this->db->escape_str($dt2) . "'
                {$typ_sql}
                {$gr_sql}
                ORDER BY d.date_depens ASC")->result();
        } 
        //admin
        public function valdtridepensead($cid, $comp, $gid, $uop, $dt1, $dt2, $typ = FALSE, $gr = FALSE, $nm = FALSE, $iddep = FALSE)
        {
            $filtre_type = $this->_filtre_type_depense($typ);
            $filtre_genre = $this->_filtre_genre_depense($gr);
            $comp = trim((string) $comp);
            $filtre_comp = ($comp === '') ? '' : " AND d.compkey_dep = '".$this->db->escape_str($comp)."'";
            $nm = trim((string) $nm);
            $filtre_nom = ($nm === '') ? '' : " AND d.nom_perso = '".$this->db->escape_str($nm)."'";
            $filtre_id = ($iddep === FALSE || $iddep === '' || $iddep === null)
                ? ''
                : " AND d.id_depense = '".$this->db->escape_str($iddep)."'";
            $q = $this->db->query(
                "SELECT gr.genre_depens, d.type_depense, d.nom_perso, d.commentaire, d.montant_depens, d.motif, d.date_depens FROM depense d
                JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                WHERE e.ekey = '".$this->db->escape_str($cid)."'
                AND ex.code_gaexp = '".$this->db->escape_str($gid)."'
                AND d.date_depens BETWEEN '".$this->db->escape_str($dt1)."' AND '".$this->db->escape_str($dt2)."'
                AND (d.is_actifdep = 1 OR d.ferme_caisdep = 1)
                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                $filtre_comp
                $filtre_type
                $filtre_genre
                $filtre_nom
                $filtre_id
                ORDER BY d.date_depens ASC"
            );
            if (!$q) {
                return ($filtre_id !== '') ? null : array();
            }
            return ($filtre_id !== '') ? $q->row() : $q->result();
        }

        public function valdautretridepensead($cid, $comp, $gid, $uop, $dt1, $dt2, $typ = FALSE, $gr = FALSE, $nm = FALSE, $iddep = FALSE)
        {
            
            if ($typ === '' AND $gr === '' AND $nm === '' AND $iddep === FALSE) {
                return $this->db->query(
                    "SELECT gr.genre_depens, d.type_depense, d.nom_perso, d.commentaire, d.montant_depens, d.motif, d.date_depens FROM depense d
                    JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                    JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                    JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                    JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND ex.code_gaexp = '$gid'
                    AND d.opevalid = '$uop'
                    AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                    AND d.date_depens BETWEEN '$dt1' AND '$dt2'
                    AND d.ferme_caisdep = 1
                    ORDER BY d.date_depens ASC")->result();
            }
            
            elseif($gr === '' AND $nm === '' AND $iddep === FALSE)
            {
                return $this->db->query(
                    "SELECT gr.genre_depens, d.type_depense, d.nom_perso, d.commentaire, d.montant_depens, d.motif, d.date_depens FROM depense d
                    JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                    JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                    JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                    JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND ex.code_gaexp = '$gid'
                    AND d.opevalid = '$uop'
                    AND d.date_depens BETWEEN '$dt1' AND '$dt2'
                    AND d.ferme_caisdep = 1
                    AND TRIM(d.type_depense) = '" . $this->db->escape_str(trim((string) $typ)) . "'
                    ORDER BY d.date_depens ASC")->result();
            }
            elseif($nm === '' AND $iddep === FALSE)
            {
                return $this->db->query(
                    "SELECT gr.genre_depens, d.type_depense, d.nom_perso, d.commentaire, d.montant_depens, d.motif, d.date_depens FROM depense d
                    JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                    JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                    JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                    JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND ex.code_gaexp = '$gid'
                    AND d.date_depens BETWEEN '$dt1' AND '$dt2'
                    AND d.ferme_caisdep = 1
                    AND TRIM(d.type_depense) = '" . $this->db->escape_str(trim((string) $typ)) . "'
                    AND TRIM(gr.genre_depens) = '" . $this->db->escape_str(trim((string) $gr)) . "'
                    AND d.opevalid = '$uop'
                    ORDER BY d.date_depens ASC")->result();
            }
            elseif($iddep === FALSE)
            {
                return $this->db->query(
                    "SELECT gr.genre_depens, d.type_depense, d.nom_perso, d.commentaire, d.montant_depens, d.motif, d.date_depens FROM depense d
                    JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                    JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                    JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                    JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND ex.code_gaexp = '$gid'
                    AND d.date_depens BETWEEN '$dt1' AND '$dt2'
                    AND d.ferme_caisdep = 1
                    AND TRIM(d.type_depense) = '" . $this->db->escape_str(trim((string) $typ)) . "'
                    AND TRIM(gr.genre_depens) = '" . $this->db->escape_str(trim((string) $gr)) . "'
                    AND d.nom_perso = '$nm'
                    AND d.opevalid = '$uop'
                    ORDER BY d.date_depens ASC")->result();
            }
                return $this->db->query(
                    "SELECT gr.genre_depens, d.type_depense, d.nom_perso, d.commentaire, d.montant_depens, d.motif, d.date_depens FROM depense d
                    JOIN genre_depense gr ON d.id_genre_depense = gr.depenseid
                    JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                    JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                    JOIN compagnies c ON d.compkey_dep = c.cle_compagnie
                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                    WHERE e.ekey = '$cid'
                    AND d.date_depens BETWEEN '$dt1' AND '$dt2'
                    AND d.ferme_caisdep = 1
                    AND TRIM(d.type_depense) = '" . $this->db->escape_str(trim((string) $typ)) . "'
                    AND TRIM(gr.genre_depens) = '" . $this->db->escape_str(trim((string) $gr)) . "'
                    AND ex.code_gaexp = '$gid'
                    AND d.nom_perso = '$nm'
                    AND d.id_depense = '$iddep'
                    AND d.opevalid = '$uop'
                    ORDER BY d.date_depens ASC")->row();
        }

        /**
         * Date du dernier arrêt dépenses chef guichet (lignes clôturées is_actifdep = 1).
         *
         * @return string|null date Y-m-d
         */
        public function last_arret_depenses_date($roleattribut, $gare_code = null, $userole = null)
        {
            $roleattribut = (int) $roleattribut;
            $gare_sql = '';
            if ($gare_code !== null && $gare_code !== '') {
                $gare_sql = 'AND cs.gexp_caiss = ' . $this->db->escape($gare_code);
            }
            if (recette_role_is_saisie($userole)) {
                $op_sql = "AND (d.idop_dep = {$roleattribut} OR d.opevalidchef = {$roleattribut} OR d.opevalid = {$roleattribut} OR d.opevalidad = {$roleattribut})";
                $closed_sql = 'AND d.is_actifdep = 1';
            } elseif (recette_role_is_validateur_adjoint($userole)) {
                $op_sql = "AND d.opevalidad = {$roleattribut}";
                $closed_sql = 'AND d.is_actifdepad = 1';
            } else {
                $op_sql = "AND d.idop_dep = {$roleattribut}";
                $closed_sql = 'AND d.actif_deps = 1';
            }

            $row = $this->db->query(
                "SELECT MAX(d.date_depens) AS dt
                FROM depense d
                LEFT JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                WHERE 1=1
                {$closed_sql}
                {$op_sql}
                {$gare_sql}"
            )->row();

            if (!$row || empty($row->dt) || $row->dt === '0000-00-00') {
                return null;
            }

            return $row->dt;
        }

        /**
         * Dépenses saisies ou validées par l'opérateur, pas encore incluses dans l'arrêt de compte.
         *
         * @param string|null $after_date exclure jusqu'à cette date (Y-m-d), strictement après le dernier arrêt RD
         * @param string|null $userole rôle métier (chef guichet 5/16 : saisies + validations vendeurs)
         */
        /**
         * @param int $limit 0 = toutes les lignes ; > 0 = aperçu (page COMPTE)
         */
        public function pending_arret_compte($roleattribut, $gare_code = null, $after_date = null, $userole = null, $limit = 0)
        {
            $parts = $this->_pending_arret_compte_parts($roleattribut, $gare_code, $after_date, $userole);
            $limit_sql = ((int) $limit > 0) ? ' LIMIT ' . (int) $limit : '';

            return $this->db->query(
                "SELECT d.id_depense, d.date_depens, d.montant_depens, d.nom_perso, d.type_depense,
                    d.commentaire, d.motif, cs.gexp_caiss AS gare
                FROM depense d
                LEFT JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                WHERE 1=1
                {$parts['pending_sql']}
                {$parts['op_sql']}
                {$parts['gare_sql']}
                {$parts['date_sql']}
                ORDER BY d.date_depens DESC, d.id_depense DESC{$limit_sql}"
            )->result();
        }

        /**
         * Totaux dépenses en attente d'arrêt (sans charger toutes les lignes).
         *
         * @return object {nb:int, total:float}
         */
        public function pending_arret_compte_totals($roleattribut, $gare_code = null, $after_date = null, $userole = null)
        {
            $parts = $this->_pending_arret_compte_parts($roleattribut, $gare_code, $after_date, $userole);
            $row = $this->db->query(
                "SELECT COUNT(*) AS nb, COALESCE(SUM(d.montant_depens), 0) AS total
                FROM depense d
                LEFT JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                WHERE 1=1
                {$parts['pending_sql']}
                {$parts['op_sql']}
                {$parts['gare_sql']}
                {$parts['date_sql']}"
            )->row();

            return (object) array(
                'nb' => $row ? (int) $row->nb : 0,
                'total' => $row ? (float) $row->total : 0.0,
            );
        }

        protected function _pending_arret_compte_parts($roleattribut, $gare_code, $after_date, $userole)
        {
            $roleattribut = (int) $roleattribut;
            $gare_sql = '';
            $gare_scope = ($gare_code !== null && $gare_code !== '');
            if ($gare_scope) {
                $gare_sql = 'AND cs.gexp_caiss = ' . $this->db->escape($gare_code);
            }
            $date_sql = recette_role_rd_date_sql($after_date, $userole, $gare_scope, 'd.date_depens');
            if (recette_role_is_saisie($userole)) {
                $op_sql = $gare_scope
                    ? 'AND (d.idop_dep = ' . $roleattribut . ' OR d.opevalidchef = ' . $roleattribut . ')'
                    : "AND (d.idop_dep = {$roleattribut} OR d.opevalidchef = {$roleattribut} OR d.opevalid = {$roleattribut} OR d.opevalidad = {$roleattribut})";
                $pending_sql = $gare_scope
                    ? 'AND d.is_actifdep = 0 AND d.active_dep = 0 AND (d.is_validedep = 0 OR d.is_validedep IS NULL)'
                    : 'AND d.is_actifdep = 0';
            } elseif (recette_role_is_validateur_adjoint($userole)) {
                $op_sql = "AND d.opevalidad = {$roleattribut}";
                $pending_sql = 'AND d.is_actifdepad = 1 AND d.is_actifdep = 0';
            } else {
                $op_sql = "AND d.idop_dep = {$roleattribut}";
                $pending_sql = 'AND d.actif_deps = 0';
            }

            return compact('gare_sql', 'date_sql', 'op_sql', 'pending_sql');
        }
    }
    /* End of file: Depense_model.php */
    /* File location: application/models/Depense_model.php */