<?php defined('BASEPATH') OR exit('No direct script access allowed');

if (!defined('CONVOYEUR_ROLE')) {
    define('CONVOYEUR_ROLE', 22);
}
if (!defined('CONVOYEUR_GENRE_RECETTE')) {
    define('CONVOYEUR_GENRE_RECETTE', 'Convoyeur');
}
if (!defined('CONVOYEUR_CLIENT_DEFAUT')) {
    define('CONVOYEUR_CLIENT_DEFAUT', 'PARTICULIER');
}

if (!function_exists('convoyeur_tables_pretes')) {
    function convoyeur_tables_pretes()
    {
        static $ok = null;
        if ($ok === null) {
            $CI =& get_instance();
            $ok = $CI->db->table_exists('convoyeur_identifiants')
                && $CI->db->table_exists('convoyeur_arrets');
        }

        return $ok;
    }
}

if (!function_exists('convoyeur_assurer_profil')) {
    /**
     * Le profil 22 n'est pas livré par la migration prod (DDL seul).
     */
    function convoyeur_assurer_profil()
    {
        $CI =& get_instance();
        $row = $CI->db->query('SELECT id_rols FROM user_roles WHERE id_rols = ?', array(CONVOYEUR_ROLE))->row();
        if (!$row) {
            $CI->db->insert('user_roles', array(
                'id_rols' => CONVOYEUR_ROLE,
                'type_rols' => 'Convoyeur',
                'created_at' => time(),
            ));
        }
    }
}

if (!function_exists('convoyeur_tel_normaliser')) {
    /**
     * Chiffres seuls, indicatif ajouté aux numéros nationaux à 8 chiffres.
     *
     * @return string '' si le numéro est inutilisable
     */
    function convoyeur_tel_normaliser($tel, $indicatif = '226')
    {
        $digits = preg_replace('/\D+/', '', (string) $tel);
        if (strpos($digits, '00') === 0) {
            $digits = substr($digits, 2);
        }
        if (strlen($digits) === 8) {
            $digits = $indicatif . $digits;
        }
        if (strlen($digits) < 10 || strlen($digits) > 15) {
            return '';
        }

        return $digits;
    }
}

if (!function_exists('convoyeur_mdp_erreur')) {
    /**
     * @return string message d'erreur, '' si le mot de passe est acceptable
     */
    function convoyeur_mdp_erreur($nouveau, $telephone, $ancien_hash = null)
    {
        $nouveau = (string) $nouveau;
        if (strlen($nouveau) < 6) {
            return 'Le mot de passe doit contenir au moins 6 caractères.';
        }
        $digits = preg_replace('/\D+/', '', $nouveau);
        if ($digits !== '' && $digits === $nouveau
            && ($nouveau === (string) $telephone || substr((string) $telephone, -strlen($nouveau)) === $nouveau)) {
            return 'Le mot de passe ne doit pas être le numéro de téléphone.';
        }
        if ($ancien_hash !== null && $ancien_hash !== '' && function_exists('password_check')
            && password_check($nouveau, $ancien_hash)) {
            return 'Le nouveau mot de passe doit être différent du mot de passe provisoire.';
        }

        return '';
    }
}

if (!function_exists('convoyeur_mdp_generer')) {
    function convoyeur_mdp_generer()
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $out = '';
        for ($i = 0; $i < 8; $i++) {
            $out .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $out;
    }
}

if (!function_exists('convoyeur_parametres')) {
    /**
     * @return array{plafond_tickets:int,plafond_heures:int,alerte_arret_heures:int}
     */
    function convoyeur_parametres($ekey)
    {
        $CI =& get_instance();
        $row = $CI->db->query('SELECT * FROM convoyeur_parametres WHERE ekey = ?', array((int) $ekey))->row();

        return array(
            'plafond_tickets' => $row ? max(1, (int) $row->plafond_tickets) : 300,
            'plafond_heures' => $row ? max(1, (int) $row->plafond_heures) : 24,
            'alerte_arret_heures' => $row ? max(1, (int) $row->alerte_arret_heures) : 24,
        );
    }
}

if (!function_exists('convoyeur_journal')) {
    /**
     * @param array $data cpuser_cible, objet, objet_id, montant, motif, details, auteur_cpuser, auteur_ra
     */
    function convoyeur_journal($ekey, $action, array $data = array())
    {
        $CI =& get_instance();
        $agent = ($CI->session && $CI->session->userdata('agent')) ? $CI->session->agent : null;
        $details = isset($data['details']) ? $data['details'] : null;
        if (is_array($details)) {
            $details = json_encode($details, JSON_UNESCAPED_UNICODE);
        }
        $CI->db->insert('convoyeur_journal', array(
            'ekey' => (int) $ekey,
            'action' => substr((string) $action, 0, 40),
            'cpuser_cible' => isset($data['cpuser_cible']) ? (int) $data['cpuser_cible'] : null,
            'objet' => isset($data['objet']) ? substr((string) $data['objet'], 0, 40) : null,
            'objet_id' => isset($data['objet_id']) ? substr((string) $data['objet_id'], 0, 64) : null,
            'montant' => isset($data['montant']) ? round((float) $data['montant'], 2) : null,
            'motif' => isset($data['motif']) ? substr((string) $data['motif'], 0, 255) : null,
            'details' => $details,
            'auteur_cpuser' => isset($data['auteur_cpuser'])
                ? (int) $data['auteur_cpuser']
                : ($agent && !empty($agent->cpuser_id) ? (int) $agent->cpuser_id : null),
            'auteur_ra' => isset($data['auteur_ra'])
                ? (int) $data['auteur_ra']
                : ($agent && !empty($agent->roleattribut) ? (int) $agent->roleattribut : null),
            'ip' => substr((string) $CI->input->ip_address(), 0, 45),
            'cree_le' => date('Y-m-d H:i:s'),
        ));
    }
}

if (!function_exists('convoyeur_peut_cloturer')) {
    function convoyeur_peut_cloturer($ekey, $cpuser_id, $userole)
    {
        if ((string) $userole === '1') {
            return true;
        }
        $CI =& get_instance();
        $row = $CI->db->query(
            'SELECT 1 FROM convoyeur_cloture_autorises WHERE ekey = ? AND cpuser_id = ?',
            array((int) $ekey, (int) $cpuser_id)
        )->row();

        return (bool) $row;
    }
}

if (!function_exists('convoyeur_est_chef_guichet')) {
    function convoyeur_est_chef_guichet($userole)
    {
        return in_array((string) $userole, array('5', '16'), true);
    }
}

if (!function_exists('convoyeur_peut_valider')) {
    /** Chef, aide, admin et caissier principal peuvent encaisser un arrêt convoyeur. */
    function convoyeur_peut_valider($userole)
    {
        return in_array((string) $userole, array('1', '4', '5', '16'), true);
    }
}

if (!function_exists('convoyeur_voit_recette')) {
    /** Admin, chef guichet, aide, caissier et caissier adjoint voient l'arrêt convoyeur. */
    function convoyeur_voit_recette($userole)
    {
        return in_array((string) $userole, array('1', '4', '5', '16', '18'), true);
    }
}

if (!function_exists('convoyeur_menus')) {
    /** Menus de la page convoyeur. */
    function convoyeur_menus()
    {
        return array(
            'index' => 'Convoyeurs',
            'arrets' => 'Recette convoyeur',
            'etats' => 'États',
            'terminaux' => 'Terminaux',
            'parametres' => 'Paramètres',
            'journal' => 'Journal',
            'permissions' => 'Permissions',
        );
    }
}

if (!function_exists('convoyeur_menus_reglables')) {
    /** Menus dont l'administrateur règle la visibilité. Permissions reste réservé à l'administrateur. */
    function convoyeur_menus_reglables()
    {
        $menus = convoyeur_menus();
        unset($menus['permissions']);

        return $menus;
    }
}

if (!function_exists('convoyeur_menu_url')) {
    function convoyeur_menu_url($ekey, $menu)
    {
        if ($menu === 'index') {
            return 'convoyeurs/' . $ekey;
        }

        return 'convoyeurs/' . $ekey . '/' . $menu;
    }
}

if (!function_exists('convoyeur_menu_defaut')) {
    /** Visibilité d'origine, avant tout réglage administrateur. */
    function convoyeur_menu_defaut($userole, $menu)
    {
        $role = (string) $userole;
        if ($role === '1') {
            return true;
        }
        if ($menu === 'arrets') {
            return in_array($role, array('4', '5', '16', '18'), true);
        }
        if ($menu === 'etats') {
            return in_array($role, array('2', '4', '5', '7', '16', '18', '21'), true);
        }

        return false;
    }
}

if (!function_exists('convoyeur_menu_visible')) {
    function convoyeur_menu_visible($ekey, $userole, $menu)
    {
        if ((string) $userole === '1') {
            return true;
        }
        if ($menu === 'permissions' || !isset(convoyeur_menus()[$menu])) {
            return false;
        }
        $CI =& get_instance();
        if (!isset($CI->m_convoyeur)) {
            $CI->load->model('Convoyeur_model', 'm_convoyeur');
        }

        return $CI->m_convoyeur->menu_visible($ekey, $userole, $menu);
    }
}

if (!function_exists('convoyeur_menus_visibles')) {
    /**
     * @return string[]
     */
    function convoyeur_menus_visibles($ekey, $userole)
    {
        $visibles = array();
        foreach (array_keys(convoyeur_menus()) as $menu) {
            if (convoyeur_menu_visible($ekey, $userole, $menu)) {
                $visibles[] = $menu;
            }
        }

        return $visibles;
    }
}

if (!function_exists('convoyeur_statut_libelle')) {
    function convoyeur_statut_libelle($statut)
    {
        $map = array(
            'en_attente' => 'En attente',
            'manquant' => 'Manquant à solder',
            'solde' => 'Soldé',
            'cloture' => 'Manquant clôturé',
            'rejete' => 'Rejeté',
        );

        return isset($map[$statut]) ? $map[$statut] : (string) $statut;
    }
}

if (!function_exists('convoyeur_nb_arrets_gare')) {
    /**
     * Arrêts en attente ou manquants validables dans la gare ; null si le module n'est pas installé.
     */
    function convoyeur_nb_arrets_gare($ekey, $gare = null)
    {
        if (!convoyeur_tables_pretes()) {
            return null;
        }
        $CI =& get_instance();
        $sql = "SELECT COUNT(*) AS n FROM convoyeur_arrets WHERE ekey = ? AND statut IN ('en_attente', 'manquant')";
        $params = array((int) $ekey);
        if ($gare !== null) {
            $sql .= ' AND FIND_IN_SET(?, gares_autorisees) > 0';
            $params[] = (string) $gare;
        }

        return (int) $CI->db->query($sql, $params)->row()->n;
    }
}

if (!function_exists('convoyeur_fcfa')) {
    function convoyeur_fcfa($n)
    {
        return number_format((float) $n, 0, ',', ' ') . ' F';
    }
}
