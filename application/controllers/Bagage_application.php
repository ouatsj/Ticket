<?php defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Téléchargement de l'APK agent bagage et rapprochement du pilote.
 * Réservé à l'administrateur. N'altère pas les écrans guichet.
 */
class Bagage_application extends MY_Controller
{
    public $property = array(
        'title' => 'Rakieta Bagage',
    );

    public function __construct()
    {
        parent::__construct();
        $this->property['pagetitle'] = mdate('%d/%m/%Y', now('UTC'));
    }

    public function index()
    {
        if (!$this->_admin()) {
            return;
        }
        $this->property['pagetitle'] = 'Application Rakieta Bagage';
        $this->property['apk'] = $this->_apk();
        $this->layout->view('_apps/bagage', $this->property);
    }

    public function telecharger()
    {
        if (!$this->_admin()) {
            return;
        }
        $apk = $this->_apk();
        if (empty($apk['disponible'])) {
            show_404();
            return;
        }
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Description: File Transfer');
        header('Content-Type: application/vnd.android.package-archive');
        header('Content-Disposition: attachment; filename="rakieta-bagage.apk"');
        header('Content-Transfer-Encoding: binary');
        header('Content-Length: ' . (string) filesize($apk['chemin']));
        header('Cache-Control: private, no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');
        readfile($apk['chemin']);
        exit;
    }

    public function pilote()
    {
        if (!$this->_admin()) {
            return;
        }
        $date = trim((string) $this->input->get('date'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $date = mdate('%Y-%m-%d', now('UTC'));
        }
        $this->property['pagetitle'] = 'Pilote bagage';
        $this->property['date_pilote'] = $date;
        $this->property['lignes'] = $this->_rapprochement($date);
        $this->layout->view('_apps/bagage_pilote', $this->property);
    }

    protected function _admin()
    {
        if ((string) $this->session->agent->userole !== '1') {
            $this->session->set_flashdata(
                'error',
                'Le téléchargement de Rakieta Bagage est réservé au compte administrateur.'
            );
            redirect('home/main1');
            return false;
        }

        return true;
    }

    protected function _apk()
    {
        $chemin = FCPATH . 'assets/bagage/app/rakieta-bagage.apk';
        $jsonPath = FCPATH . 'assets/bagage/app/version.json';
        $disponible = is_file($chemin) && is_readable($chemin);
        $out = array(
            'disponible' => $disponible,
            'chemin' => $chemin,
            'taille' => $disponible ? (int) filesize($chemin) : 0,
            'version' => '',
            'notes' => '',
            'publie' => '',
            'sha256' => '',
        );
        if (is_file($jsonPath)) {
            $json = json_decode((string) file_get_contents($jsonPath), true);
            if (is_array($json)) {
                $out['version'] = isset($json['versionName']) ? (string) $json['versionName'] : '';
                $out['notes'] = isset($json['notes']) ? (string) $json['notes'] : '';
                $out['publie'] = isset($json['publishedAt']) ? (string) $json['publishedAt'] : '';
                $out['sha256'] = isset($json['sha256']) ? (string) $json['sha256'] : '';
            }
        }

        return $out;
    }

    protected function _rapprochement($date)
    {
        $dateArret = str_replace('-', '/', $date);
        $agents = $this->db->query(
            "SELECT ar.roleattribut, ul.guser, g.garenom, u.first_name, u.last_name, cu.username
             FROM attributions_role ar
             JOIN user_login ul ON ar.idgestcompte = ul.uid_login
             JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
             JOIN utilisateurs u ON cu.userlog_id = u.uid
             JOIN gares g ON ul.guser = g.idengare
             WHERE ar.userole = 12
               AND ar.activer_role = 0
             ORDER BY g.garenom, u.last_name, u.first_name"
        )->result();

        $recus = array();
        foreach ($this->db->query(
            "SELECT idoperabagage, COUNT(*) AS n, COALESCE(SUM(prix_bagage), 0) AS montant
             FROM bagages
             WHERE date_create = ?
               AND annulebag = 0
             GROUP BY idoperabagage",
            array($date)
        )->result() as $row) {
            $recus[(int) $row->idoperabagage] = $row;
        }

        $bords = array();
        foreach ($this->db->query(
            "SELECT idoperbordbag, COUNT(*) AS n
             FROM bordereaubagages
             WHERE datebordbag = ?
             GROUP BY idoperbordbag",
            array($date)
        )->result() as $row) {
            $bords[(int) $row->idoperbordbag] = (int) $row->n;
        }

        $arrets = array();
        foreach ($this->db->query(
            "SELECT idusercomptbg, COUNT(*) AS n, COALESCE(SUM(montcomtptebg), 0) AS montant,
                    SUM(is_validcomptebg = 0 AND actifcomptbg = 0) AS en_attente
             FROM compte_bagage
             WHERE datearretcomptbg = ?
                OR datearretcomptbg = ?
             GROUP BY idusercomptbg",
            array($date, $dateArret)
        )->result() as $row) {
            $arrets[(int) $row->idusercomptbg] = $row;
        }

        $out = array();
        foreach ($agents as $agent) {
            $ra = (int) $agent->roleattribut;
            $recu = isset($recus[$ra]) ? $recus[$ra] : null;
            $arret = isset($arrets[$ra]) ? $arrets[$ra] : null;
            $out[] = array(
                'agent' => trim($agent->last_name . ' ' . $agent->first_name),
                'username' => (string) $agent->username,
                'gare' => (string) $agent->garenom,
                'roleattribut' => $ra,
                'recus' => $recu ? (int) $recu->n : 0,
                'montant_recus' => $recu ? (float) $recu->montant : 0.0,
                'bordereaux' => isset($bords[$ra]) ? $bords[$ra] : 0,
                'arrets' => $arret ? (int) $arret->n : 0,
                'montant_arrets' => $arret ? (float) $arret->montant : 0.0,
                'en_attente_chef' => $arret ? (int) $arret->en_attente : 0,
            );
        }

        return $out;
    }
}
