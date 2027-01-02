<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>

<?php
$roles_par_uid = isset($roles_par_uid) && is_array($roles_par_uid) ? $roles_par_uid : array();
$onglets_users = array(
    'admin' => 'Admin, comptable, superviseur',
    'chef' => 'Chef guichet et caissier',
    'guichet' => 'Guichetier et autre',
    'convoyeur' => 'Convoyeur',
);
$nb_onglets = array_fill_keys(array_keys($onglets_users), 0);
$onglets_par_uid = array();
if (!empty($authusers)) {
    foreach ($authusers as $u_onglet) {
        $roles_u = isset($roles_par_uid[(int) $u_onglet->uid]) ? $roles_par_uid[(int) $u_onglet->uid] : array();
        $cles = Utilisateur_model::onglets_pour_roles($roles_u);
        $onglets_par_uid[(int) $u_onglet->uid] = $cles;
        foreach ($cles as $cle) {
            if (isset($nb_onglets[$cle])) {
                $nb_onglets[$cle]++;
            }
        }
    }
}
$onglet_actif = 'admin';
foreach ($onglets_users as $cle => $lib) {
    if ($nb_onglets[$cle] > 0) {
        $onglet_actif = $cle;
        break;
    }
}
if (!empty($onglet_demande) && isset($onglets_users[$onglet_demande])) {
    $onglet_actif = $onglet_demande;
}
?>
<div class="row" id="users-filter-list" data-onglet-actif="<?= htmlspecialchars($onglet_actif, ENT_QUOTES, 'UTF-8'); ?>">
    <div class="col-lg-12 mb-3">
        <ul class="nav nav-tabs" id="users-role-tabs" role="tablist">
            <?php foreach ($onglets_users as $cle => $lib): ?>
                <li class="nav-item">
                    <a class="nav-link<?= $cle === $onglet_actif ? ' active' : ''; ?>"
                       href="#users-filter-list"
                       data-users-onglet="<?= htmlspecialchars($cle, ENT_QUOTES, 'UTF-8'); ?>"
                       role="tab">
                        <?= htmlspecialchars($lib, ENT_QUOTES, 'UTF-8'); ?>
                        <span class="badge badge-secondary"><?= (int) $nb_onglets[$cle]; ?></span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php if ($this->session->flashdata('compte_error')): ?>
        <div class="col-lg-12">
            <div class="alert alert-danger alert-dismissible" role="alert">
                <?= htmlspecialchars($this->session->flashdata('compte_error'), ENT_QUOTES, 'UTF-8'); ?>
                <button type="button" class="close" data-dismiss="alert" aria-label="Fermer">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
        </div>
    <?php endif; ?>
    <?php if (!empty($convoyeur_mdp)): ?>
        <div class="col-lg-12">
            <div class="alert alert-warning">
                Mot de passe provisoire à transmettre au convoyeur :
                <strong style="font-size:1.3em;letter-spacing:2px;"><?= htmlspecialchars((string) $convoyeur_mdp, ENT_QUOTES, 'UTF-8'); ?></strong>
                <div class="small">Il ne sera plus affiché. Le convoyeur choisira son mot de passe personnel à la première connexion.</div>
            </div>
        </div>
    <?php endif; ?>
    <?php $this->load->view('beagle/pages/_users/_creer_convoyeur', array(
        'ekey_form' => $this->session->company->ekey,
        'lignes_convoyeur' => isset($lignes_convoyeur) ? $lignes_convoyeur : array(),
        'retour_form' => 'utilisateurs',
    )); ?>
    <?php if ($this->session->flashdata('compte_success')): ?>
        <div class="col-lg-12">
            <div class="alert alert-success alert-dismissible" role="alert">
                <?= htmlspecialchars($this->session->flashdata('compte_success'), ENT_QUOTES, 'UTF-8'); ?>
                <button type="button" class="close" data-dismiss="alert" aria-label="Fermer">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
        </div>
    <?php endif; ?>
    <? if (!empty($authusers)): ?>
        <div class="col-lg-12">
            <div class="card">

                <div class="card-header">
                    <div class="row align-items-center">
                        <div class="col-md-7 col-lg-8 mb-2 mb-md-0">
                            <div class="input-group input-group-sm">
                                <div class="input-group-prepend">
                                    <span class="input-group-text"><span class="mdi mdi-search"></span></span>
                                </div>
                                <input type="search"
                                       class="form-control"
                                       id="user-search-input"
                                       data-user-filter-input="users-filter-list"
                                       data-user-filter-label="utilisateur(s)"
                                       placeholder="Rechercher (nom, prénom, contact, email)…"
                                       autocomplete="off">
                            </div>
                        </div>
                        <div class="col-md-3 mb-2 mb-md-0">
                            <small id="users-filter-list-count" class="text-muted"></small>
                        </div>
                        <div class="col-md-2 text-md-right tools">
                            <button class="btn btn-space btn-info md-trigger" id="btn-add-user-standard" data-modal="add-new-user"<?= $onglet_actif === 'convoyeur' ? ' style="display:none;"' : ''; ?>>
                                <span class="icon mdi mdi-plus-1 text-white"></span>
                            </button>
                            <button class="btn btn-space btn-info md-trigger" id="btn-add-convoyeur" data-modal="modal-creer-convoyeur" title="Nouveau convoyeur"<?= $onglet_actif === 'convoyeur' ? '' : ' style="display:none;"'; ?>>
                                <span class="icon mdi mdi-plus-1 text-white"></span>
                            </button>
                        </div>
                    </div>
                </div>

                <div class="card-body"></div>

                <div class="modal-container colored-header colored-header-success custom-width modal-effect-7"
                     id="add-new-user" style="perspective: none;">

                    <div class="modal-content">

                        <div class="modal-header modal-header-colored">
                            <h3 class="modal-title">AJOUTER UN UTILISATEUR</h3>
                            <button class="close modal-close" type="button"
                                    data-dismiss="modal" aria-hidden="true"><span
                                        class="mdi mdi-close text-white"></span></button>
                        </div>
                        <?= form_open('Utilisateurs/adduse/' . $this->session->company->ekey, array('class' => 'modal-body form')); ?>
                        <div class="form-group row">
                            <label class="col-12 col-sm-3 col-form-label text-left text-sm-right">Nom:</label>
                            <div class="col-12 col-sm-8 col-lg-6">
                                <input class="form-control form-control-sm" type="text"
                                       name="firstname" required=""
                                       placeholder="Nom"
                                       autocomplete="off">
                            </div>
                        </div>
                        <div class="form-group row">
                            <label class="col-12 col-sm-3 col-form-label text-left text-sm-right">Prénom:</label>
                            <div class="col-12 col-sm-8 col-lg-6">
                                <input class="form-control form-control-sm" type="text"
                                       name="lastname" required=""
                                       placeholder="Prénom"
                                       autocomplete="off">
                            </div>
                        </div>

                        <div class="form-group row">
                            <label class="col-12 col-sm-3 col-form-label text-left text-sm-right">Contact:</label>
                            <div class="col-12 col-sm-8 col-lg-6">
                                <input class="form-control form-control-sm"
                                       type="tel" name="phone" required=""
                                       placeholder="Numéro de téléphone"
                                       autocomplete="off">
                            </div>
                        </div>
                        <div class="form-group row">
                            <label class="col-12 col-sm-3 col-form-label text-left text-sm-right">Contact2:</label>
                            <div class="col-12 col-sm-8 col-lg-6">
                                <input class="form-control form-control-sm"
                                        type="tel" name="phone2" required=""
                                        autocomplete="off">
                            </div>
                        </div>
                        <div class="form-group row">
                            <label class="col-12 col-sm-3 col-form-label text-left text-sm-right">Email:</label>
                            <div class="col-12 col-sm-8 col-lg-6">
                                <input class="form-control form-control-sm" type="text"
                                       name="email" required=""
                                       placeholder="prenom@rakieta.com"
                                       autocomplete="off">
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button class="btn btn-secondary modal-close" type="reset" data-dismiss="modal">
                                <i class="icon icon-left mdi mdi-undo"></i>&nbsp;ANNULER&nbsp;
                            </button>
                            <button class="btn btn-success md-trigger" type="submit"
                                    data-dismiss="modal">
                                <i class="icon icon-left mdi mdi-check-all"></i>&nbsp;OK&nbsp;
                            </button>
                        </div>
                        <?= form_close(); ?>
                    </div>
                </div>
            </div>
        </div>
        
        <? foreach ($authusers as $item): ?>
            <?php
            $compte_st = compte_arret_compte_card_status($item);
            $user_search = strtolower(trim(
                $item->first_name . ' ' . $item->last_name . ' '
                . $item->phone . ' ' . $item->phone2 . ' ' . $item->email . ' '
                . ($item->username ?? '') . ' ' . $compte_st['label'] . ' ' . $compte_st['motif']
            ));
            $user_onglets = isset($onglets_par_uid[(int) $item->uid]) ? $onglets_par_uid[(int) $item->uid] : array('guichet');
            $est_convoyeur = in_array('convoyeur', $user_onglets, true);
            $peut_fiche_convoyeur = $est_convoyeur
                && !empty($item->cpuser_id)
                && (string) $this->session->agent->userole === '1';
            ?>
            <div class="col-lg-3 user-filter-card" data-user-filter-item="1"
                 data-onglets="<?= htmlspecialchars(implode(' ', $user_onglets), ENT_QUOTES, 'UTF-8'); ?>"
                 data-search="<?= htmlspecialchars($user_search, ENT_QUOTES, 'UTF-8'); ?>">

                <div class="card card-border card-contrast">

                    <?php $this->load->view('beagle/pages/_users/_compte_status_badge', ['item' => $item]); ?>

                    <div class="card-header card-header-contrast"><?= $item->first_name; ?> <?= $item->last_name; ?>

                        <div class="tools">
                            <a href="<?= "#?{$item->uid}&name={$item->first_name}&prenom={$item->last_name}&contact={$item->phone}&email={$item->email}"; ?>"
                               class=" md-trigger" data-modal="edit-user-<?= $item->uid; ?>" title="Modifier">
                                <span class="icon mdi mdi-edit text-warning"></span>
                            </a>&nbsp;&nbsp;
                            <?php if (!$est_convoyeur): ?>
                            <a href="<?= "#?{$item->uid}&name={$item->first_name}&prenom={$item->last_name}&contact={$item->phone}&email={$item->email}"; ?>"
                               class=" md-trigger" data-modal="compt-user-<?= $item->uid; ?>" title="Créer compte">
                                <span class="icon mdi mdi-edit text-success"></span>
                            </a>
                            <?php endif; ?>
                            <?php if (!empty($peut_afficher_suppression)): ?>
                                &nbsp;&nbsp;
                                <a href="#" class="md-trigger" data-modal="del-user-<?= $item->uid; ?>" title="Supprimer (si aucune activité)">
                                    <span class="icon mdi mdi-delete text-danger"></span>
                                </a>
                                <div class="modal-container colored-header colored-header-danger custom-width modal-effect-7"
                                     id="del-user-<?= $item->uid; ?>" style="perspective: none;">
                                    <div class="modal-content">
                                        <div class="modal-header modal-header-colored">
                                            <h3 class="modal-title">SUPPRIMER <?= htmlspecialchars($item->first_name . ' ' . $item->last_name, ENT_QUOTES, 'UTF-8'); ?></h3>
                                            <button class="close modal-close" type="button" data-dismiss="modal" aria-hidden="true">
                                                <span class="mdi mdi-close text-white"></span>
                                            </button>
                                        </div>
                                        <div class="modal-body">
                                            <p>Suppression possible uniquement si cet utilisateur n’a encore aucune activité dans le logiciel.</p>
                                            <p class="text-danger mb-0">Sinon, désactivez le compte. La fiche et le(s) compte(s) seront définitivement effacés si la suppression est acceptée.</p>
                                        </div>
                                        <div class="modal-footer">
                                            <button class="btn btn-secondary modal-close" type="button" data-dismiss="modal">Annuler</button>
                                            <a class="btn btn-danger"
                                               href="<?= site_url('Utilisateurs/supprimeruse/' . $this->session->company->ekey . '/' . $item->uid); ?>">
                                                Confirmer la suppression
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>
                            <!-- modification -->
                            <div class="modal-container colored-header colored-header-success custom-width modal-effect-7"
                                 id="edit-user-<?= $item->uid; ?>" style="">
                                <div class="modal-content">
                                    <div class="modal-header modal-header-colored">
                                        <h3 class="modal-title">MODIFICATION
                                            SUR <?= $item->first_name; ?> <?= $item->last_name; ?></h3>
                                        <button class="close modal-close" type="button"
                                                data-dismiss="modal" aria-hidden="true"><span
                                                    class="mdi mdi-close text-white"></span>
                                        </button>
                                    </div>
                                    <?= form_open('Utilisateurs/edit_use/' . $this->session->company->ekey . '/' . $item->uid,
                                        array('class' => 'modal-body form')); ?>

                                    <div class="form-group row">
                                        <label class="col-12 col-sm-3 col-form-label text-left text-sm-right">Nom:</label>
                                        <div class="col-12 col-sm-8 col-lg-6">
                                            <input class="form-control form-control-sm" type="text"
                                                   name="firstname" required=""
                                                   value="<?= $item->first_name; ?>"
                                                   placeholder="<?= $item->first_name; ?>"
                                                   autocomplete="off">
                                        </div>
                                    </div>
                                    <div class="form-group row">
                                        <label class="col-12 col-sm-3 col-form-label text-left text-sm-right">Prénom:</label>
                                        <div class="col-12 col-sm-8 col-lg-6">
                                            <input class="form-control form-control-sm" type="text"
                                                   name="lastname" required=""
                                                   value="<?= $item->last_name; ?>"
                                                   placeholder="<?= $item->last_name; ?>"
                                                   autocomplete="off">
                                        </div>
                                    </div>

                                    <div class="form-group row">
                                        <label class="col-12 col-sm-3 col-form-label text-left text-sm-right">Contact:</label>
                                        <div class="col-12 col-sm-8 col-lg-6">
                                            <input class="form-control form-control-sm"
                                                   type="tel" name="phone" required=""
                                                   value="<?= $item->phone; ?>"
                                                   placeholder="<?= $item->phone; ?>"
                                                   autocomplete="off">
                                        </div>
                                    </div>
                                    <div class="form-group row">
                                        <label class="col-12 col-sm-3 col-form-label text-left text-sm-right">Contact2:</label>
                                        <div class="col-12 col-sm-8 col-lg-6">
                                            <input class="form-control form-control-sm"
                                                   type="tel" name="phone2" required=""
                                                   value="<?= $item->phone2; ?>"
                                                   placeholder="<?= $item->phone2; ?>"
                                                   autocomplete="off">
                                        </div>
                                    </div>
                                    <div class="form-group row">
                                        <label class="col-12 col-sm-3 col-form-label text-left text-sm-right">Email:</label>
                                        <div class="col-12 col-sm-8 col-lg-6">
                                            <input class="form-control form-control-sm"
                                                   type="email" name="email" required=""
                                                   value="<?= $item->email; ?>"
                                                   placeholder="<?= $item->email; ?>"
                                                   autocomplete="off">
                                        </div>
                                    </div>
                                    <div class="modal-footer">
                                        <button class="btn btn-secondary modal-close" type="button"
                                                data-dismiss="modal">
                                            <i class="icon icon-left mdi mdi-undo"></i>&nbsp;ANNULER&nbsp;
                                        </button>
                                        <button class="btn btn-success md-trigger" type="submit"
                                                data-dismiss="modal">
                                            <i class="icon icon-left mdi mdi-check-all"></i>&nbsp;OK&nbsp;
                                        </button>
                                    </div>
                                    <?= form_close(); ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="card-body">
                        <p>Nom:<?= $item->first_name; ?>&nbsp;<?= $item->last_name; ?></p>
                        <p class="text-danger"></p>
                        <p><?= $est_convoyeur ? 'Téléphone de connexion' : 'Contact'; ?>: <?= $item->phone; ?></p>
                        <p><?= $est_convoyeur ? 'WhatsApp' : 'Contact2'; ?>: <?= $item->phone2; ?></p>
                        <?php if ($peut_fiche_convoyeur): ?>
                        <a href="<?= site_url('convoyeurs/' . $this->session->company->ekey . '/fiche/' . (int) $item->cpuser_id); ?>"
                            class="btn btn-block btn-rounded text-dark bg-info">
                            <span class="fas fa-edit"></span>
                            FICHE CONVOYEUR
                        </a>
                        <?php else: ?>
                        <a href="<?= site_url('utilisateurs/'
                                . $this->session->company->ekey . '/gTv/'
                                . $item->uid. '/compte/' . mdate("%d/%m/%Y", now('UTC'))); ?>" 
                            class="btn btn-block btn-rounded text-dark bg-info">
                            <span class="fas fa-edit"></span>
                            VOIR COMPTE
                        </a>
                        <?php endif; ?>
                    </div>
                    <div class="modal-container colored-header colored-header-success custom-width modal-effect-7"
                         id="compt-user-<?= $item->uid; ?>" style="perspective: none;">

                        <div class="modal-content">

                            <div class="modal-header modal-header-colored">
                                <h3 class="modal-title">AJOUTER UN COMPTE UTILISATEUR</h3>
                                <button class="close modal-close" type="button"
                                        data-dismiss="modal" aria-hidden="true"><span
                                            class="mdi mdi-close text-white"></span></button>
                            </div>
                            <div class="card-body">
                                
                                <?= form_open('Utilisateurs/add/' . $this->session->company->ekey.'/'.$item->uid
                                    , array('class' => 'modal-body form')); ?>
                                
                               
                                <div class="form-group row">
                                    <label class="col-12 col-sm-3 col-form-label text-left text-sm-right">Nom
                                        Utilisateur:</label>
                                    <div class="col-12 col-sm-8 col-lg-6">
                                        <input class="form-control form-control-sm" type="text"
                                               name="username" required=""
                                               placeholder="Nom utilisateur"
                                               autocomplete="off">
                                    </div>
                                </div>
                                <div class="form-group row signup-password">
                                    <label class="col-12 col-sm-3 col-form-label text-left text-sm-right">Mot de
                                        passe:</label>
                                    <div class="col-12 col-sm-8 col-lg-6 row ">
                                        <div class="col-6">
                                            <input class="form-control form-control-sm" name="pass1" type="password" required=""
                                                   placeholder="Mot de passe" autocomplete="off">

                                        </div>
                                        <div class="col-6">
                                            <input class="form-control form-control-sm" name="confirm"
                                                   required=""
                                                   type="password"
                                                   placeholder="Confirmez le mot de passe" autocomplete="off">
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="modal-footer">
                                    <button class="btn btn-secondary modal-close" type="reset" data-dismiss="modal">
                                        <i class="icon icon-left mdi mdi-undo"></i>&nbsp;ANNULER&nbsp;
                                    </button>
                                    <button class="btn btn-success md-trigger" type="submit"
                                            data-dismiss="modal">
                                        <i class="icon icon-left mdi mdi-check-all"></i>&nbsp;OK&nbsp;
                                    </button>
                                </div>
                                <?= form_close(); ?>
                            </div>
                        </div>
                    </div>

                    <div class="modal-container colored-header colored-header-success custom-width modal-effect-7"
                         id="compt-attgare-<?= $item->uid; ?>" style="perspective: none;">

                        <div class="modal-content">

                            <div class="modal-header modal-header-colored">
                                <h3 class="modal-title">ATTRIBUER UNE GARE A UN COMPTE UTILISATEUR</h3>
                                <button class="close modal-close" type="button"
                                        data-dismiss="modal" aria-hidden="true"><span
                                            class="mdi mdi-close text-white"></span></button>
                            </div>
                            <div class="card-body">
                                
                                <?= form_open('Utilisateurs/addprofil_/' . $this->session->company->ekey.'/'.$item->uid
                                    , array('class' => 'modal-body form')); ?>
                                
                                <div class="form-group row">
                                    <label class="col-12 col-sm-3 col-form-label text-left text-sm-right">Compte_Utilisateur:</label>
                                    <div class="col-12 col-sm-8 col-lg-6">
                                        <select class="form-control form-control-sm" name="fonction" id="fonction">
                                            <? $userlogins = $this->db->query(
                                                "SELECT * FROM compte_user")->result(); ?>
                                            
                                            <? foreach ($userlogins as $logus): ?>
                                                <option value="<?= $logus->cpuser_id; ?>"><?= $logus->username; ?></option>
                                            <? endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="form-group row">
                                    <label class="col-12 col-sm-3 col-form-label text-left text-sm-right">Gare:</label>
                                    <div class="col-12 col-sm-8 col-lg-6">
                                        <select class="form-control form-control-sm" name="gareuser" id="gareuse">
                                            <? foreach ($gares as $itemgare): ?>
                                                <option value="<?= $itemgare->idengare; ?>">
                                                    <?= "{$itemgare->garenom}"; ?>
                                                </option>
                                            <? endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                
                                <div class="modal-footer">
                                    <button class="btn btn-secondary modal-close" type="reset" data-dismiss="modal">
                                        <i class="icon icon-left mdi mdi-undo"></i>&nbsp;ANNULER&nbsp;
                                    </button>
                                    <button class="btn btn-success md-trigger" type="submit"
                                            data-dismiss="modal">
                                        <i class="icon icon-left mdi mdi-check-all"></i>&nbsp;OK&nbsp;
                                    </button>
                                </div>
                                <?= form_close(); ?>
                            </div>
                        </div>
                    </div>

                    
                </div>

            </div>
        <? endforeach; ?>

        <div class="col-lg-12" id="users-filter-list-empty" style="display: none;">
            <div class="card card-border">
                <div class="card-body text-center text-muted py-4">
                    Aucun utilisateur ne correspond à votre recherche.
                </div>
            </div>
        </div>
    
    <? else: ?>
        <div class="col-lg-4 offset-lg-4">
            <div class="card">
                <div class="card-header card-header-divider"><?= $this->session->company->nom_entreprise; ?></div>
                <div class="card-body text-center text-capitalize">
                    <h2>AUCUN UTILISATEUR</h2>
                    <p>Vous pouvez en ajoutez ici
                        <button class="btn btn-rounded btn-space btn-success md-trigger" id="btn-add-user-empty" data-modal="form-users"<?= $onglet_actif === 'convoyeur' ? ' style="display:none;"' : ''; ?>>
                            <i class="icon icon-left mdi mdi-face"></i>AJOUTER UTILISATEUR
                        </button>
                        <button class="btn btn-rounded btn-space btn-success md-trigger" id="btn-add-convoyeur-empty" data-modal="modal-creer-convoyeur"<?= $onglet_actif === 'convoyeur' ? '' : ' style="display:none;"'; ?>>
                            <i class="icon icon-left mdi mdi-face"></i>NOUVEAU CONVOYEUR
                        </button>
                    </p>
                    <div class="modal-container colored-header colored-header-success custom-width modal-effect-7"
                         id="form-users" style="perspective: none;">

                        <div class="modal-content">

                            <div class="modal-header modal-header-colored">
                                <h3 class="modal-title">AJOUTER UN UTILISATEUR</h3>
                                <button class="close modal-close" type="button"
                                        data-dismiss="modal" aria-hidden="true"><span
                                            class="mdi mdi-close text-white"></span></button>
                            </div>
                            <div class="card-body">
                                
                                <?= form_open('Utilisateurs/adduse/' . $this->session->company->ekey
                                    , array('class' => 'modal-body form')); ?>
                                <div class="form-group row">
                                    <label class="col-12 col-sm-3 col-form-label text-left text-sm-right">Nom:</label>
                                    <div class="col-12 col-sm-8 col-lg-6">
                                        <input class="form-control form-control-sm" type="text"
                                               name="firstname" required=""
                                               placeholder="Nom"
                                               autocomplete="off">
                                    </div>
                                </div>
                                <div class="form-group row">
                                    <label class="col-12 col-sm-3 col-form-label text-left text-sm-right">Prénom:</label>
                                    <div class="col-12 col-sm-8 col-lg-6">
                                        <input class="form-control form-control-sm" type="text"
                                               name="lastname" required=""
                                               placeholder="Prénom"
                                               autocomplete="off">
                                    </div>
                                </div>

                                <div class="form-group row">
                                    <label class="col-12 col-sm-3 col-form-label text-left text-sm-right">Contact:</label>
                                    <div class="col-12 col-sm-8 col-lg-6">
                                        <input class="form-control form-control-sm"
                                               type="tel" name="phone" required=""
                                               placeholder="Numéro de téléphone"
                                               autocomplete="off">
                                    </div>
                                </div>
                                <div class="form-group row">
                                    <label class="col-12 col-sm-3 col-form-label text-left text-sm-right">Contact2:</label>
                                    <div class="col-12 col-sm-8 col-lg-6">
                                        <input class="form-control form-control-sm"
                                                type="tel" name="phone2" required=""
                                                autocomplete="off">
                                    </div>
                                </div>
                                <div class="form-group row">
                                    <label class="col-12 col-sm-3 col-form-label text-left text-sm-right">Email:</label>
                                    <div class="col-12 col-sm-8 col-lg-6">
                                        <input class="form-control form-control-sm"
                                                type="email" name="email" required=""
                                                autocomplete="off">
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button class="btn btn-secondary modal-close" type="reset" data-dismiss="modal">
                                        <i class="icon icon-left mdi mdi-undo"></i>&nbsp;ANNULER&nbsp;
                                    </button>
                                    <button class="btn btn-success md-trigger" type="submit"
                                            data-dismiss="modal">
                                        <i class="icon icon-left mdi mdi-check-all"></i>&nbsp;OK&nbsp;
                                    </button>
                                </div>
                                <?= form_close(); ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    <? endif; ?>
</div>

<!--End of file: compt.php-->
<!--File location: application/views/beagle/pages/_users/compt.php-->                            
