<?php defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Admin — Corbeille invisible des opérations supprimées par les agents autorisés.
 * Permet de visualiser chaque suppression, de la valider définitivement (nettoyage BDD)
 * ou de l'annuler (restauration à l'identique dans le compte de l'agent).
 */
class Corbeille extends MY_Controller
{
    public $property = array(
        'title' => 'Corbeille des opérations supprimées',
    );

    public $company;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('Entreprises_model', 'm_entreprises');
        $this->load->helper('recette_role');
        setlocale(LC_TIME, 'fr_FR', 'fra');
        $this->property['pagetitle'] = utf8_encode(strftime('%d %b %G', now()));
    }

    protected function _require_admin()
    {
        if (!$this->session->userdata('agent') || !$this->session->userdata('company')) {
            redirect('login/ins');
            exit;
        }
        if (!function_exists('saisie_tri_est_admin') || !saisie_tri_est_admin()) {
            show_error('Accès strictement réservé à l’administrateur.', 403);
            exit;
        }
    }

    public function index($ckey)
    {
        $this->_require_admin();
        $this->company = $this->m_entreprises->get_key($ckey);
        if (!$this->company) {
            show_error('Entreprise introuvable.', 404);
            return;
        }

        corbeille_ensure_table();
        $filtreType = strtolower(trim((string) $this->input->get('type')));
        if (!in_array($filtreType, array('recette', 'depense', 'depot', 'versement'), true)) {
            $filtreType = '';
        }

        $params = array();
        $where = '';
        if ($filtreType !== '') {
            $where = 'WHERE co.type_op = ?';
            $params[] = $filtreType;
        }

        $items = $this->db->query(
            "SELECT co.*,
                    c.nom_caisse,
                    comp.nom_compagnie
             FROM corbeille_operations co
             LEFT JOIN caisse c ON c.id_caiss = co.idcaisse
             LEFT JOIN compagnies comp ON comp.cle_compagnie = co.compkey
             {$where}
             ORDER BY co.deleted_at DESC, co.id DESC",
            $params
        )->result();

        $totaux = array(
            'all' => 0,
            'recette' => 0,
            'depense' => 0,
            'depot' => 0,
            'versement' => 0,
        );
        $cntRows = $this->db->query(
            "SELECT type_op, COUNT(*) AS n FROM corbeille_operations GROUP BY type_op"
        )->result();
        foreach ($cntRows as $cr) {
            $k = (string) $cr->type_op;
            $n = (int) $cr->n;
            if (isset($totaux[$k])) {
                $totaux[$k] = $n;
            }
            $totaux['all'] += $n;
        }

        $this->property['ekey'] = (string) $this->company->ekey;
        $this->property['items'] = $items;
        $this->property['filtre_type'] = $filtreType;
        $this->property['totaux'] = $totaux;
        $this->layout->view('_param/corbeille_operations', $this->property);
    }

    public function valider($ckey, $id)
    {
        $this->_require_admin();
        if (strtoupper((string) $this->input->method(true)) !== 'POST') {
            show_error('Méthode non autorisée.', 405);
            return;
        }
        $res = corbeille_valider_suppression((int) $id);
        $this->session->set_flashdata($res['ok'] ? 'success' : 'error', $res['message']);
        $type = trim((string) $this->input->post('type'));
        $qs = $type !== '' ? ('?type=' . rawurlencode($type)) : '';
        redirect('corbeille/' . rawurlencode((string) $ckey) . $qs);
    }

    public function restaurer($ckey, $id)
    {
        $this->_require_admin();
        if (strtoupper((string) $this->input->method(true)) !== 'POST') {
            show_error('Méthode non autorisée.', 405);
            return;
        }
        $res = corbeille_restaurer_operation((int) $id);
        $this->session->set_flashdata($res['ok'] ? 'success' : 'error', $res['message']);
        $type = trim((string) $this->input->post('type'));
        $qs = $type !== '' ? ('?type=' . rawurlencode($type)) : '';
        redirect('corbeille/' . rawurlencode((string) $ckey) . $qs);
    }

    public function vider($ckey)
    {
        $this->_require_admin();
        if (strtoupper((string) $this->input->method(true)) !== 'POST') {
            show_error('Méthode non autorisée.', 405);
            return;
        }
        corbeille_ensure_table();
        $type = strtolower(trim((string) $this->input->post('type')));
        if (in_array($type, array('recette', 'depense', 'depot', 'versement'), true)) {
            $this->db->query('DELETE FROM corbeille_operations WHERE type_op = ?', array($type));
            $this->session->set_flashdata('success', 'Toutes les suppressions de ce type ont été validées définitivement.');
            redirect('corbeille/' . rawurlencode((string) $ckey) . '?type=' . rawurlencode($type));
            return;
        }
        $this->db->query('DELETE FROM corbeille_operations');
        $this->session->set_flashdata('success', 'La corbeille a été vidée : toutes les suppressions ont été validées définitivement.');
        redirect('corbeille/' . rawurlencode((string) $ckey));
    }
}
