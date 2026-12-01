<?php defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Corbeille invisible pour les suppressions d'opérations de caisse
 * effectuées par un agent autorisé (caissière rôle 4 avec perm_del_ops = 1).
 *
 * - Si Admin : DELETE SQL définitif immédiat, sans aucune trace en corbeille.
 * - Si Agent autorisé : copie intégrale (row_json) dans corbeille_operations
 *   puis DELETE SQL de la table d'origine (transactionnel). L'agent ressent
 *   immédiatement l'impact sur ses listes/soldes et ne voit aucune corbeille.
 * - Côté Admin : validation de la suppression totale (DELETE de la corbeille)
 *   ou annulation / restauration à l'identique dans la table d'origine.
 */

if (!function_exists('corbeille_ensure_table')) {
    function corbeille_ensure_table()
    {
        static $done = false;
        if ($done) {
            return;
        }
        $CI =& get_instance();
        $CI->db->query(
            "CREATE TABLE IF NOT EXISTS corbeille_operations (
                id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
                type_op ENUM('recette','depense','depot','versement') NOT NULL,
                id_origine INT NOT NULL,
                idcaisse INT NOT NULL DEFAULT 0,
                compkey INT NULL DEFAULT NULL,
                montant DECIMAL(15,2) NOT NULL DEFAULT 0.00,
                date_op DATE NULL DEFAULT NULL,
                libelle VARCHAR(255) NOT NULL DEFAULT '',
                row_json LONGTEXT NOT NULL,
                deleted_by_roleattribut INT NOT NULL DEFAULT 0,
                deleted_by_nom VARCHAR(150) NOT NULL DEFAULT '',
                deleted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_corbeille_type_date (type_op, deleted_at),
                INDEX idx_corbeille_caisse (idcaisse),
                INDEX idx_corbeille_agent (deleted_by_roleattribut)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        $done = true;
    }
}

if (!function_exists('corbeille_table_meta')) {
    function corbeille_table_meta($type)
    {
        $t = strtolower(trim((string) $type));
        if ($t === 'recette') {
            return array(
                'type' => 'recette',
                'table' => 'recette',
                'pk' => 'id_recette',
                'col_caisse' => 'idcaisse',
                'col_comp' => 'compkey_recet',
                'col_montant' => 'montant_recet',
                'col_date' => 'date_recet',
                'label' => 'Recette',
                'article' => 'La recette',
            );
        }
        if ($t === 'depense') {
            return array(
                'type' => 'depense',
                'table' => 'depense',
                'pk' => 'id_depense',
                'col_caisse' => 'idcaisse_depens',
                'col_comp' => 'compkey_dep',
                'col_montant' => 'montant_depens',
                'col_date' => 'date_depens',
                'label' => 'Dépense',
                'article' => 'La dépense',
            );
        }
        if ($t === 'depot') {
            return array(
                'type' => 'depot',
                'table' => 'depot',
                'pk' => 'id_depot',
                'col_caisse' => 'idcaisse_depot',
                'col_comp' => 'compkey_depo',
                'col_montant' => 'montant_depot',
                'col_date' => 'datedepot',
                'label' => 'Dépôt',
                'article' => 'Le dépôt',
            );
        }
        if ($t === 'versement') {
            return array(
                'type' => 'versement',
                'table' => 'versements',
                'pk' => 'id_versements',
                'col_caisse' => 'idcaisse_versement',
                'col_comp' => 'compkey_vers',
                'col_montant' => 'montant_verser',
                'col_date' => 'date_versement',
                'label' => 'Versement',
                'article' => 'Le versement',
            );
        }

        return null;
    }
}

if (!function_exists('corbeille_build_libelle')) {
    function corbeille_build_libelle($type, array $row)
    {
        $parts = array();
        if ($type === 'recette') {
            if (!empty($row['type_recet'])) {
                $parts[] = trim((string) $row['type_recet']);
            }
            if (!empty($row['nom'])) {
                $parts[] = trim((string) $row['nom']);
            }
            if (!empty($row['commentaire_recet'])) {
                $parts[] = trim((string) $row['commentaire_recet']);
            }
        } elseif ($type === 'depense') {
            if (!empty($row['type_depense'])) {
                $parts[] = trim((string) $row['type_depense']);
            }
            if (!empty($row['nom_perso'])) {
                $parts[] = trim((string) $row['nom_perso']);
            }
            if (!empty($row['motif'])) {
                $parts[] = trim((string) $row['motif']);
            } elseif (!empty($row['commentaire'])) {
                $parts[] = trim((string) $row['commentaire']);
            }
        } elseif ($type === 'depot') {
            if (!empty($row['type_depot'])) {
                $parts[] = trim((string) $row['type_depot']);
            }
            if (!empty($row['nom_pre'])) {
                $parts[] = trim((string) $row['nom_pre']);
            }
            if (!empty($row['commentaire_depot'])) {
                $parts[] = trim((string) $row['commentaire_depot']);
            }
        } elseif ($type === 'versement') {
            if (!empty($row['type_versement'])) {
                $parts[] = trim((string) $row['type_versement']);
            }
            if (!empty($row['nom_beneficiaire'])) {
                $parts[] = trim((string) $row['nom_beneficiaire']);
            }
            if (!empty($row['commentaire'])) {
                $parts[] = trim((string) $row['commentaire']);
            }
        }

        $txt = implode(' — ', array_filter($parts, function ($v) {
            return $v !== '';
        }));
        if (function_exists('mb_substr')) {
            return mb_substr($txt, 0, 250, 'UTF-8');
        }
        return substr($txt, 0, 250);
    }
}

if (!function_exists('corbeille_current_agent_info')) {
    function corbeille_current_agent_info()
    {
        $CI =& get_instance();
        $agent = $CI->session->userdata('agent') ? $CI->session->agent : null;
        $ra = ($agent && isset($agent->roleattribut)) ? (int) $agent->roleattribut : 0;
        $nomParts = array();
        if ($agent && !empty($agent->nom)) {
            $nomParts[] = trim((string) $agent->nom);
        }
        if ($agent && !empty($agent->prenom)) {
            $nomParts[] = trim((string) $agent->prenom);
        }
        $nom = trim(implode(' ', $nomParts));
        if ($nom === '' && $agent && !empty($agent->username)) {
            $nom = trim((string) $agent->username);
        }
        if ($nom === '' && $ra > 0) {
            $nom = 'Agent #' . $ra;
        }

        return array('roleattribut' => $ra, 'nom' => $nom);
    }
}

if (!function_exists('corbeille_supprimer_operation')) {
    /**
     * Exécute la suppression d'une opération de caisse :
     * - Admin : DELETE physique immédiat, sans trace en corbeille.
     * - Agent autorisé (caissière perm_del_ops=1) : transfert invisible en corbeille_operations + DELETE de la table active.
     *
     * @param string $type recette|depense|depot|versement
     * @param int    $id
     * @return array array('ok' => bool, 'message' => string)
     */
    function corbeille_supprimer_operation($type, $id)
    {
        $meta = corbeille_table_meta($type);
        $id = (int) $id;
        if (!$meta || $id <= 0) {
            return array('ok' => false, 'message' => 'Opération introuvable.');
        }

        $CI =& get_instance();
        if (!function_exists('saisie_peut_supprimer')) {
            $CI->load->helper('recette_role');
        }
        $row = $CI->db->query(
            'SELECT * FROM `' . $meta['table'] . '` WHERE `' . $meta['pk'] . '` = ? LIMIT 1',
            array($id)
        )->row_array();

        if (empty($row)) {
            return array('ok' => false, 'message' => $meta['article'] . ' est introuvable.');
        }

        $idcaisse = isset($row[$meta['col_caisse']]) ? (int) $row[$meta['col_caisse']] : 0;
        if (!function_exists('saisie_peut_supprimer') || !saisie_peut_supprimer($idcaisse)) {
            return array('ok' => false, 'message' => $meta['article'] . ' ne peut pas être supprimé(e).');
        }

        $estAdmin = function_exists('saisie_tri_est_admin') && saisie_tri_est_admin();

        // Admin : suppression totale immédiate sans laisser aucune trace.
        if ($estAdmin) {
            $CI->db->query(
                'DELETE FROM `' . $meta['table'] . '` WHERE `' . $meta['pk'] . '` = ? LIMIT 1',
                array($id)
            );
            return array('ok' => true, 'message' => $meta['article'] . ' a été supprimé(e) définitivement.');
        }

        // Agent autorisé (caissière perm_del_ops=1) : corbeille invisible + suppression effective immédiate.
        corbeille_ensure_table();
        $agent = corbeille_current_agent_info();
        $compkey = isset($row[$meta['col_comp']]) && $row[$meta['col_comp']] !== '' ? (int) $row[$meta['col_comp']] : null;
        $montant = isset($row[$meta['col_montant']]) ? (float) $row[$meta['col_montant']] : 0.0;
        $dateOp = !empty($row[$meta['col_date']]) ? substr((string) $row[$meta['col_date']], 0, 10) : null;
        $libelle = corbeille_build_libelle($meta['type'], $row);
        $json = json_encode($row, JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            return array('ok' => false, 'message' => 'Erreur technique lors de la suppression.');
        }

        $CI->db->trans_begin();
        $CI->db->insert('corbeille_operations', array(
            'type_op' => $meta['type'],
            'id_origine' => $id,
            'idcaisse' => $idcaisse,
            'compkey' => $compkey,
            'montant' => $montant,
            'date_op' => $dateOp,
            'libelle' => $libelle,
            'row_json' => $json,
            'deleted_by_roleattribut' => (int) $agent['roleattribut'],
            'deleted_by_nom' => (string) $agent['nom'],
            'deleted_at' => date('Y-m-d H:i:s'),
        ));
        $CI->db->query(
            'DELETE FROM `' . $meta['table'] . '` WHERE `' . $meta['pk'] . '` = ? LIMIT 1',
            array($id)
        );

        if ($CI->db->trans_status() === FALSE) {
            $CI->db->trans_rollback();
            return array('ok' => false, 'message' => 'Erreur technique lors de la suppression.');
        }
        $CI->db->trans_commit();

        // Message neutre : l'utilisateur ne doit pas savoir que c'est en corbeille.
        return array('ok' => true, 'message' => $meta['article'] . ' a été supprimé(e).');
    }
}

if (!function_exists('corbeille_count_pending')) {
    function corbeille_count_pending()
    {
        $CI =& get_instance();
        if (!$CI->db->table_exists('corbeille_operations')) {
            return 0;
        }
        $row = $CI->db->query('SELECT COUNT(*) AS n FROM corbeille_operations')->row();
        return $row ? (int) $row->n : 0;
    }
}

if (!function_exists('corbeille_valider_suppression')) {
    /**
     * Admin : valide définitivement la suppression (nettoie la corbeille sans trace).
     */
    function corbeille_valider_suppression($corbeille_id)
    {
        $CI =& get_instance();
        if (!function_exists('saisie_tri_est_admin')) {
            $CI->load->helper('recette_role');
        }
        if (!function_exists('saisie_tri_est_admin') || !saisie_tri_est_admin()) {
            return array('ok' => false, 'message' => 'Action réservée à l’administrateur.');
        }
        corbeille_ensure_table();
        $id = (int) $corbeille_id;
        $exists = $CI->db->query('SELECT id FROM corbeille_operations WHERE id = ? LIMIT 1', array($id))->row();
        if (!$exists) {
            return array('ok' => false, 'message' => 'Élément introuvable dans la corbeille.');
        }
        $CI->db->query('DELETE FROM corbeille_operations WHERE id = ? LIMIT 1', array($id));
        return array('ok' => true, 'message' => 'Suppression définitive validée : l’opération a été nettoyée de la base de données.');
    }
}

if (!function_exists('corbeille_restaurer_operation')) {
    /**
     * Admin : annule la suppression et réinsère l'opération à l'identique dans son compte d'origine.
     */
    function corbeille_restaurer_operation($corbeille_id)
    {
        $CI =& get_instance();
        if (!function_exists('saisie_tri_est_admin')) {
            $CI->load->helper('recette_role');
        }
        if (!function_exists('saisie_tri_est_admin') || !saisie_tri_est_admin()) {
            return array('ok' => false, 'message' => 'Action réservée à l’administrateur.');
        }
        corbeille_ensure_table();
        $id = (int) $corbeille_id;
        $item = $CI->db->query('SELECT * FROM corbeille_operations WHERE id = ? LIMIT 1', array($id))->row();
        if (!$item) {
            return array('ok' => false, 'message' => 'Élément introuvable dans la corbeille.');
        }

        $meta = corbeille_table_meta($item->type_op);
        if (!$meta) {
            return array('ok' => false, 'message' => 'Type d’opération non pris en charge.');
        }

        $data = json_decode((string) $item->row_json, true);
        if (!is_array($data) || empty($data)) {
            return array('ok' => false, 'message' => 'Données de restauration invalides.');
        }

        // Ne conserver que les colonnes réellement existantes dans la table cible.
        $cols = $CI->db->list_fields($meta['table']);
        $clean = array();
        foreach ($cols as $col) {
            if (array_key_exists($col, $data)) {
                $clean[$col] = $data[$col];
            }
        }
        if (empty($clean)) {
            return array('ok' => false, 'message' => 'Aucune colonne restaurable.');
        }

        // Vérifier que l'ID d'origine n'est pas déjà réoccupé.
        $pk = $meta['pk'];
        if (isset($clean[$pk])) {
            $dup = $CI->db->query(
                'SELECT 1 FROM `' . $meta['table'] . '` WHERE `' . $pk . '` = ? LIMIT 1',
                array($clean[$pk])
            )->row();
            if ($dup) {
                unset($clean[$pk]);
            }
        }

        $CI->db->trans_begin();
        $CI->db->insert($meta['table'], $clean);
        $CI->db->query('DELETE FROM corbeille_operations WHERE id = ? LIMIT 1', array($id));

        if ($CI->db->trans_status() === FALSE) {
            $CI->db->trans_rollback();
            return array('ok' => false, 'message' => 'Erreur technique lors de la restauration de l’opération.');
        }
        $CI->db->trans_commit();

        return array('ok' => true, 'message' => $meta['article'] . ' a été restauré(e) dans le compte de l’agent.');
    }
}
