<?php defined('BASEPATH') OR exit('No direct script access allowed');

if (!defined('BAGAGE_MOBILE_ROLE')) {
    define('BAGAGE_MOBILE_ROLE', 12);
}

if (!function_exists('bagage_mobile_tables_pretes')) {
    function bagage_mobile_tables_pretes()
    {
        static $ok = null;
        if ($ok === null) {
            $CI =& get_instance();
            $ok = $CI->db->table_exists('bagage_terminaux')
                && $CI->db->table_exists('bagage_jetons');
        }

        return $ok;
    }
}

if (!function_exists('bagage_mobile_arret_status')) {
    /**
     * Même règles que l'accueil web du rôle 12, sans session navigateur.
     *
     * @return array{blocked:bool,only_compte:bool,grace:bool,reason:string,code:string,warnings:array}
     */
    function bagage_mobile_arret_status($roleattribut, $gare_id, $cpuser_id)
    {
        if (!function_exists('compte_arret_status')) {
            $CI =& get_instance();
            $CI->load->helper('compte_arret');
        }

        return compte_arret_status(
            (string) BAGAGE_MOBILE_ROLE,
            (int) $roleattribut,
            $gare_id,
            'bagage',
            (int) $cpuser_id
        );
    }
}

if (!function_exists('bagage_mobile_montant')) {
    function bagage_mobile_montant($row, $field = 'bagtotal')
    {
        if (!$row || !isset($row->$field) || $row->$field === null || $row->$field === '') {
            return 0.0;
        }

        return (float) $row->$field;
    }
}
