<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>

<div class="row">

    <?if (!empty($caisses)) : ?>
        <div class="col-lg-12">
            <div class="card">
                <? if ($this->session->agent->userole === '1' OR $this->session->agent->userole === '4' OR $this->session->agent->userole === '2' OR $this->session->agent->userole === '18'): ?>
        
                <div class="card-header">

                    <div class="tools">
                        <button class="btn btn-space btn-info md-trigger" data-modal="add-new-caisse">
                            <span class="icon mdi mdi-plus-1 text-white"></span>
                        </button>
                    </div>

                </div>
                <? endif; ?>
            
                <div class="card-body"></div>

                <div class="modal-container colored-header colored-header-success custom-width modal-effect-7"
                    id="add-new-caisse" style="perspective: 1300px;">
                    <div class="modal-content">
                        <div class="modal-header modal-header-colored">
                            <h3 class="modal-title">NOUVELLE CAISSE</h3>
                            <button class="close modal-close" type="button"
                                    data-dismiss="modal" aria-hidden="true">
                                <span class="mdi mdi-close text-white"></span></button>
                        </div>
                        <?= form_open('Gares/addcaisse/' . $this->session->company->ekey, array('class' => 'modal-body form')) ?>
                                <input type="hidden" name="dgare_identifiant" value="<?= $bus_stop->code_gaexp; ?>">
                                <input class="form-control form-control-sm" type="hidden" name="gareconnect" value="<?=$gare_stop->idengare;?>">
                                    <input class="form-control form-control-sm" type="hidden" name="sousgareconnect" value="<?=$gare_stop->idsousgare;?>">
                                    <input class="form-control form-control-sm" type="hidden" name="userconnected" value="<?=$conex->roleattribut;?>">
                                    <input class="form-control form-control-sm" type="hidden" name="compconnected" value="<?=$conex->cpuser_id;?>">
                            <div class="row">
                                <div class="form-group col-sm-4">
                                    <label>NOM CAISSE</label>
                                    <input class="form-control form-control-sm"
                                        type="text"
                                        name="nomcaisse" autocomplete="off">
                                </div>
                                <div class="form-group col-sm-4">
                                <label for="">TYPE CAISSE</label>
                                    <select class="form-control form-control-sm" name="typecaiss">
                                        <option value=""></option>
                                        <? foreach ($typecaisses as $typecais): ?>
                                            <option value="<?= $typecais->id_typecaisse; ?>">
                                                <?= $typecais->typecaisse; ?>
                                            </option>
                                        <? endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <div class="modal-footer">
                                <button class="btn btn-secondary modal-close" type="button" data-dismiss="modal">
                                        <i class="icon icon-left mdi mdi-undo"></i>&nbsp;ANNULER&nbsp;
                                </button>
                                <button class="btn btn-success modal-close" type="submit"
                                    data-dismiss="modal">
                                    <i class="icon icon-left mdi mdi-check-all"></i>&nbsp;OK&nbsp;
                                </button>
                            </div>

                            <?= form_close(); ?>


                    </div>

                </div>
            </div>
        </div>

        <?foreach ($caisses as $item): ?>
            <? if ($this->session->agent->userole === '1' OR $this->session->agent->userole === '4' OR $this->session->agent->userole === '2'): ?>
                <div class="col-lg-3">

                    <div class="card card-border card-full">

                        <div class="card-header card-header-divider">
                            <span class="badge badge-primary">Caissier</span>
                            <?=$item->nom_caisse;?> &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;
                        
                            <a href="<?= "#?{$item->id_caiss}"; ?>"
                                class="md-trigger" data-modal="edit-caisse-<?= $item->id_caiss; ?>">
                                <span class="fas fa-edit text-white"></span>
                            </a>&nbsp;
                            <!-- edition -->
                            <div class="modal-container colored-header colored-header-success custom-width modal-effect-7"
                                id="edit-caisse-<?= $item->id_caiss; ?>" style="">
                                <div class="modal-content">

                                    <div class="modal-header modal-header-colored">
                                        <h3 class="modal-title">MODIFICATION : <?=$item->nom_caisse;?></h3>
                                        <button class="close modal-close" type="button"
                                                data-dismiss="modal" aria-hidden="true"><span
                                                    class="mdi mdi-close text-white"></span></button>
                                    </div>
                                    
                                    <?= form_open('Gares/editcais_/' . $this->session->company->ekey
                                        . '/' . $item->id_caiss, array('class' => 'modal-body form')); ?>
                                        <div class="row">
                                            <input type="hidden" name="dgare_identifiant" value="<?= $bus_stop->code_gaexp; ?>">
                                            <input class="form-control form-control-sm" type="hidden" name="gareconnect" value="<?=$gare_stop->idengare;?>">
                                            <input class="form-control form-control-sm" type="hidden" name="sousgareconnect" value="<?=$gare_stop->idsousgare;?>">
                                            <input class="form-control form-control-sm" type="hidden" name="userconnected" value="<?=$conex->roleattribut;?>">
                                            <input class="form-control form-control-sm" type="hidden" name="compconnected" value="<?=$conex->cpuser_id;?>">
                                            <div class="form-group col-sm-4">
                                                <label>NOM CAISSE</label>
                                                <input class="form-control form-control-sm"
                                                    type="text"
                                                    name="nomcaisse" autocomplete="off" value="<?= $item->nom_caisse; ?>" placeholder="<?= $item->nom_caisse; ?>">
                                            </div>
                                            <div class="form-group col-sm-4">
                                                <label for="">TYPE CAISSE</label>
                                                <select class="form-control form-control-sm" name="typecaiss" id="">
                                                    <option value="<?=$item->type_caisse;?>"><?= $item->typecaisse;?></option>
                                                    <? foreach ($typecaisses as $typecais): ?>
                                                        <option value="<?= $typecais->id_typecaisse; ?>">
                                                            <?= $typecais->typecaisse; ?>
                                                        </option>
                                                    <? endforeach; ?>
                                                </select>
                                            </div>
                                        </div>
                                    
                                        <div class="modal-footer">
                                            <button class="btn btn-secondary modal-close" type="button"
                                                    data-dismiss="modal">
                                                <i class="icon icon-left mdi text-dark mdi-undo"></i>&nbsp;ANNULER&nbsp;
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
                            
                        <?                         $cd = $this->session->company->ekey;
                        $gare_caisse = !empty($item->gexp_caiss) ? $item->gexp_caiss : (string) $item->idengare;
                        // Solde / liens = profil caissier de la gare (pas le RA admin).
                        if (function_exists('roleattribut_guard_is_supervisor') && roleattribut_guard_is_supervisor()
                            && function_exists('caisse_carte_profil_ra')) {
                            $ut = caisse_carte_profil_ra($gare_caisse, 4);
                        } else {
                            $ut = !empty($conex->roleattribut) ? (int) $conex->roleattribut : 0;
                        }
                        if ($ut <= 0) {
                            $ut = !empty($conex->roleattribut) ? (int) $conex->roleattribut : 0;
                        }
                        $ra_lien = $ut > 0 ? $ut : (int) $conex->roleattribut;
                        $hors_r = function_exists('recette_role_hors_escale_sql') ? recette_role_hors_escale_sql('r.nom', 'r.idopera') : '';
                        $hors_d = function_exists('recette_role_hors_escale_sql') ? recette_role_hors_escale_sql('d.nom_perso', 'd.idop_dep') : '';
                        $hors_dp = function_exists('recette_role_hors_escale_sql') ? recette_role_hors_escale_sql('dp.nom_pre', 'dp.idop_depot') : '';
                        $hors_v = function_exists('recette_role_hors_escale_sql') ? recette_role_hors_escale_sql('v.nom_beneficiaire', 'v.idop_versement') : '';
                        $caisse_v_sql = function_exists('sous_caisse_predicat_famille')
                            ? ('AND ' . sous_caisse_predicat_famille('cs.id_caiss', $item->id_caiss))
                            : ("AND cs.id_caiss = '" . (int) $item->id_caiss . "'");
                        $valid_v_sql = function_exists('sous_caisse_validateurs_sql')
                            ? ('AND ' . sous_caisse_validateurs_sql('v.validop', $ut))
                            : ("AND v.validop = '" . (int) $ut . "'");
                        // Sous-gare de la carte, ou sous-caisse d'escale rattachée (Dissin → Bobo).
                        $sgare_v_sql = "AND (v.sgareidvers = '" . (int) $gare_stop->idsousgare . "'"
                            . " OR (cs.parent_caiss IS NOT NULL AND cs.parent_caiss > 0 AND cs.parent_caiss = '" . (int) $item->id_caiss . "'))";


                        $versements = $this->db->query(
                            "SELECT SUM(montant_verser) AS montant_verser FROM versements v
                            JOIN caisse cs ON v.idcaisse_versement = cs.id_caiss
                            JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                            JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                            JOIN entreprise e ON c.id_entrep = e.id_entreprise
                            WHERE e.ekey = '$cd'
                            AND v.ferme_caisvers = 0
                            AND v.is_actifverser = 1
                            AND v.type_versement <> 'Courrier'
                            AND v.type_versement <> 'Bordereau_bancairecourrier'
                            {$caisse_v_sql}
                            {$valid_v_sql}
			                {$sgare_v_sql}
                            {$hors_v}")->row();
                            $recettes = $this->db->query(
                                "SELECT SUM(montant_recet) AS montant_recet FROM recette r
                                JOIN caisse cs ON r.idcaisse = cs.id_caiss
                                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                                JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                                WHERE e.ekey = '$cd'
                                AND r.ferme_caisrecet = 0
                                AND r.is_actifrecet = 1
                                AND r.is_validerecet = 1
                                AND IFNULL(r.actif_rect, 0) = 0
                                AND r.type_recet <> 'Courrier'
                                AND cs.id_caiss = '$item->id_caiss'
				                AND r.recetsgid = '$gare_stop->idsousgare'
                                AND r.operavalid = '$ut'
                                {$hors_r}
                                GROUP BY cs.id_caiss, r.recetsgid")->row();
                                $depenses = $this->db->query(
                                    "SELECT SUM(montant_depens) AS montant_depens FROM depense d
                                    JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                                    JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                                    JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                                    WHERE e.ekey = '$cd'
                                    AND d.ferme_caisdep = 0
                                    AND d.is_actifdep = 1
                                    AND d.is_validedep = 1
                                    AND IFNULL(d.actif_deps, 0) = 0
                                    AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                                    AND cs.id_caiss = '$item->id_caiss'
				                    AND d.sousgidepens = '$gare_stop->idsousgare'
                                    AND d.opevalid = '$ut'
                                    {$hors_d}
                                    GROUP BY cs.id_caiss, d.sousgidepens")->row();
                                    $depots = $this->db->query(
                                        "SELECT SUM(montant_depot) AS montant_depot FROM depot dp
                                        JOIN caisse cs ON dp.idcaisse_depot = cs.id_caiss
                                        JOIN attributions_role ar ON dp.idop_depot = ar.roleattribut
                                        JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                                        JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                                        JOIN entreprise e ON c.id_entrep = e.id_entreprise
                                        WHERE e.ekey = '$cd'
                                        AND dp.ferme_caisdepo = 0
                                        AND dp.arret_caisdepo = 0
                                        AND dp.is_actifdepo = 1
                                        AND dp.is_validdepo = 1
                                        AND IFNULL(dp.actif_depo, 0) = 0
                                        AND dp.type_depot <> 'Courrier'
                                        AND cs.id_caiss = '$item->id_caiss'
                                        AND dp.opvalid = '$ut'
					                    AND dp.sousgdepot = '$gare_stop->idsousgare'
                                        {$hors_dp}
                                        GROUP BY cs.id_caiss, dp.sousgdepot")->row();?>
                                    <? if($versements == NULL):?><?$v=0;?><? else:?><? $v = $versements->montant_verser;?><?endif;?>
                                    <? if($recettes == NULL):?><?$r=0;?><? else:?><? $r = $recettes->montant_recet;?><?endif;?>
                                    <? if($depenses == NULL):?><?$d=0;?><? else:?><? $d = $depenses->montant_depens;?><?endif;?>
                                    <? if($depots == NULL):?><?$dp=0;?><? else:?><?$dp = $depots->montant_depot;?><?endif;?>
                                    <?$solde = ($dp+$r)-($v+$d);?>
                        <div class="card-body">
                            <p>Caisse <?=$item->typecaisse;?> <?=$gare_stop->nomsousgare;?>&nbsp; <?=$item->nom_gaep;?></p>

                            <p class="form-group text-center">Solde <?= $item->nom_caisse; ?>:<?=number_format($solde, 0, '', ' ');?>F</p>
                            <a href="<?= site_url('caisses/'
                                . $this->session->company->ekey . '/gTv/'
                                . $item->gexp_caiss. '/'. $item->id_caiss. '/recette/' . $ra_lien.'/'. $gare_stop->idsousgare.'/' . mdate("%d/%m/%Y", now('UTC'))); ?>"
                            class="btn btn-block btn-rounded text-dark bg-white">
                                <span class="fas fa-eye"></span>
                                RECETTES&nbsp;:&nbsp;<?= number_format((float) $r, 0, '', ' '); ?>F
                            </a>
                            <a href="<?= site_url('caisses/'
                                . $this->session->company->ekey . '/gTv/'
                                . $item->gexp_caiss. '/'. $item->id_caiss. '/depot/' . $ra_lien.'/'. $gare_stop->idsousgare.'/' . mdate("%d/%m/%Y", now('UTC'))); ?>"
                            class="btn btn-block btn-rounded text-dark bg-white">
                                <span class="fas fa-eye"></span>
                                DEPOTS&nbsp;:&nbsp;<?= number_format((float) $dp, 0, '', ' '); ?>F
                            </a>
                            <a href="<?= site_url('caisses/'
                                    . $this->session->company->ekey . '/gTv/'
                                . $item->gexp_caiss. '/'. $item->id_caiss. '/versement/' . $ra_lien.'/'. $gare_stop->idsousgare.'/' . mdate("%d/%m/%Y", now('UTC'))); ?>"
                            class="btn btn-block btn-rounded text-dark bg-white">
                                <span class="fas fa-eye"></span>
                                VERSEMENT&nbsp;:&nbsp;<?= number_format((float) $v, 0, '', ' '); ?>F
                            </a>


                            <a href="<?= site_url('caisses/'
                                . $this->session->company->ekey . '/gTv/'
                                . $item->gexp_caiss. '/'. $item->id_caiss. '/depense/' . $ra_lien.'/'. $gare_stop->idsousgare.'/' . mdate("%d/%m/%Y", now('UTC'))); ?>"
                            class="btn btn-block btn-rounded text-dark bg-white">
                                <span class="fas fa-eye"></span>
                                DEPENSES&nbsp;:&nbsp;<?= number_format((float) $d, 0, '', ' '); ?>F
                            </a>
                            
                            <a href="<?= site_url('caisses/'
                                . $this->session->company->ekey . '/gTv/'
                                . $item->gexp_caiss. '/'. $item->id_caiss. '/arretcaisseprincipale/' . $ra_lien.'/'.$gare_stop->idsousgare.'/' . mdate("%d/%m/%Y", now('UTC'))); ?>"
                            class="btn btn-block btn-rounded text-dark bg-white">
                                <span class="fas fa-eye"></span>
                                ARRÊT COMPTE CAISSE
                            </a>
                            <? if ($this->session->agent->userole === '1' OR $this->session->agent->userole === '4'): ?>
                            <a href="<?= site_url('caisses/'
                                . $this->session->company->ekey . '/gTv/'
                                . $item->gexp_caiss. '/'. $item->id_caiss. '/validation/' . $ra_lien.'/'. $gare_stop->idsousgare.'/' . mdate("%d/%m/%Y", now('UTC'))); ?>"
                            class="btn btn-block btn-rounded text-dark bg-white">
                                <span class="fas fa-eye"></span>
                                VALIDATION
                            </a>
                            
                            <?endif;?>
                            <?php if ($this->session->agent->userole === '1' && $this->db->field_exists('perm_edit_ops', 'caisse')):
                                $perm_src = function_exists('caisse_perm_id_mere') ? (int) caisse_perm_id_mere($item->id_caiss) : (int) $item->id_caiss;
                                $perm_eff = function_exists('caisse_perm_ops_effective')
                                    ? caisse_perm_ops_effective($item->id_caiss)
                                    : array('edit' => !empty($item->perm_edit_ops), 'del' => !empty($item->perm_del_ops));
                                ?>
                            <hr class="my-2">
                            <p class="mb-1 small text-muted">Droits caissier (4) — hérités sur escales</p>
                            <?= form_open('Gares/set_caisse_perm_ops/' . $this->session->company->ekey . '/' . (int) $item->id_caiss, array('class' => 'mb-0')); ?>
                                <input type="hidden" name="dgare_identifiant" value="<?= htmlspecialchars((string) $bus_stop->code_gaexp, ENT_QUOTES, 'UTF-8'); ?>">
                                <input type="hidden" name="gareconnect" value="<?= (int) $gare_stop->idengare; ?>">
                                <input type="hidden" name="sousgareconnect" value="<?= (int) $gare_stop->idsousgare; ?>">
                                <input type="hidden" name="userconnected" value="<?= (int) $conex->roleattribut; ?>">
                                <div class="custom-control custom-checkbox mb-1">
                                    <input type="checkbox" class="custom-control-input" id="perm-edit-<?= (int) $item->id_caiss; ?>" name="perm_edit_ops" value="1" <?= !empty($perm_eff['edit']) ? 'checked' : ''; ?>>
                                    <label class="custom-control-label small" for="perm-edit-<?= (int) $item->id_caiss; ?>">Modifier toutes les opérations</label>
                                </div>
                                <div class="custom-control custom-checkbox mb-2">
                                    <input type="checkbox" class="custom-control-input" id="perm-del-<?= (int) $item->id_caiss; ?>" name="perm_del_ops" value="1" <?= !empty($perm_eff['del']) ? 'checked' : ''; ?>>
                                    <label class="custom-control-label small" for="perm-del-<?= (int) $item->id_caiss; ?>">Supprimer (hard delete)</label>
                                </div>
                                <button type="submit" class="btn btn-sm btn-primary btn-block">Enregistrer droits</button>
                                <?php if ($perm_src > 0 && $perm_src !== (int) $item->id_caiss): ?>
                                <p class="mt-1 mb-0 small text-muted">Appliqué sur caisse mère #<?= (int) $perm_src; ?></p>
                                <?php endif; ?>
                            <?= form_close(); ?>
                            <?php endif; ?>
                        </div>

                    </div>

                </div>
            <? endif;?>

            <? if ($this->session->agent->userole === '1' OR $this->session->agent->userole === '18' OR $this->session->agent->userole === '2'): ?>
                <div class="col-lg-3">
                    <div class="card card-border card-full">
                        <div class="card-header card-header-divider">
                            <span class="badge badge-info">Adjoint caisse</span>
                            <?=$item->nom_caisse;?> &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;
                        
                            <a href="<?= "#?{$item->id_caiss}"; ?>"
                                class="md-trigger" data-modal="edit-caisse-<?= $item->id_caiss; ?>">
                                <span class="fas fa-edit text-white"></span>
                            </a>&nbsp;
                            <!-- edition -->
                            <div class="modal-container colored-header colored-header-success custom-width modal-effect-7"
                                id="edit-caisse-<?= $item->id_caiss; ?>" style="">
                                <div class="modal-content">

                                    <div class="modal-header modal-header-colored">
                                        <h3 class="modal-title">MODIFICATION : <?=$item->nom_caisse;?></h3>
                                        <button class="close modal-close" type="button"
                                                data-dismiss="modal" aria-hidden="true"><span
                                                    class="mdi mdi-close text-white"></span></button>
                                    </div>
                                    
                                    <?= form_open('Gares/editcais_/' . $this->session->company->ekey
                                        . '/' . $item->id_caiss, array('class' => 'modal-body form')); ?>
                                        <div class="row">
                                            <input type="hidden" name="dgare_identifiant" value="<?= $bus_stop->code_gaexp; ?>">
                                            <input class="form-control form-control-sm" type="hidden" name="gareconnect" value="<?=$gare_stop->idengare;?>">
                                            <input class="form-control form-control-sm" type="hidden" name="sousgareconnect" value="<?=$gare_stop->idsousgare;?>">
                                            <input class="form-control form-control-sm" type="hidden" name="userconnected" value="<?=$conex->roleattribut;?>">
                                            <input class="form-control form-control-sm" type="hidden" name="compconnected" value="<?=$conex->cpuser_id;?>">
                                            <div class="form-group col-sm-4">
                                                <label>NOM CAISSE</label>
                                                <input class="form-control form-control-sm"
                                                    type="text"
                                                    name="nomcaisse" autocomplete="off" value="<?= $item->nom_caisse; ?>" placeholder="<?= $item->nom_caisse; ?>">
                                            </div>
                                            <div class="form-group col-sm-4">
                                                <label for="">TYPE CAISSE</label>
                                                <select class="form-control form-control-sm" name="typecaiss" id="">
                                                    <option value="<?=$item->type_caisse;?>"><?= $item->typecaisse;?></option>
                                                    <? foreach ($typecaisses as $typecais): ?>
                                                        <option value="<?= $typecais->id_typecaisse; ?>">
                                                            <?= $typecais->typecaisse; ?>
                                                        </option>
                                                    <? endforeach; ?>
                                                </select>
                                            </div>
                                        </div>
                                    
                                        <div class="modal-footer">
                                            <button class="btn btn-secondary modal-close" type="button"
                                                    data-dismiss="modal">
                                                <i class="icon icon-left mdi text-dark mdi-undo"></i>&nbsp;ANNULER&nbsp;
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
                            
                        <? $cd = $this->session->company->ekey;
                        $gare_caisse_ad = !empty($item->gexp_caiss) ? $item->gexp_caiss : (string) $item->idengare;
                        // Solde / liens = profil adjoint caisse de la gare (pas le RA admin).
                        if (function_exists('roleattribut_guard_is_supervisor') && roleattribut_guard_is_supervisor()
                            && function_exists('caisse_carte_profil_ra')) {
                            $ut = caisse_carte_profil_ra($gare_caisse_ad, 18);
                        } elseif ((string) $this->session->agent->userole === '18') {
                            $ut = !empty($conex->roleattribut) ? (int) $conex->roleattribut : 0;
                        } else {
                            $ut = function_exists('caisse_carte_profil_ra')
                                ? caisse_carte_profil_ra($gare_caisse_ad, 18)
                                : 0;
                        }
                        if ($ut <= 0) {
                            $ut = !empty($conex->roleattribut) ? (int) $conex->roleattribut : 0;
                        }
                        $ra_lien_ad = $ut > 0 ? $ut : (int) $conex->roleattribut;
                        $hors_r = function_exists('recette_role_hors_escale_sql') ? recette_role_hors_escale_sql('r.nom', 'r.idopera') : '';
                        $hors_d = function_exists('recette_role_hors_escale_sql') ? recette_role_hors_escale_sql('d.nom_perso', 'd.idop_dep') : '';
                        $hors_dp = function_exists('recette_role_hors_escale_sql') ? recette_role_hors_escale_sql('dp.nom_pre', 'dp.idop_depot') : '';
                        $hors_v = function_exists('recette_role_hors_escale_sql') ? recette_role_hors_escale_sql('v.nom_beneficiaire', 'v.idop_versement') : '';
                        $caisse_v_sql = function_exists('sous_caisse_predicat_famille')
                            ? ('AND ' . sous_caisse_predicat_famille('cs.id_caiss', $item->id_caiss))
                            : ("AND cs.id_caiss = '" . (int) $item->id_caiss . "'");
                        $valid_v_sql = function_exists('sous_caisse_validateurs_sql')
                            ? ('AND ' . sous_caisse_validateurs_sql('v.validopad', $ut))
                            : ("AND v.validopad = '" . (int) $ut . "'");
                        $sgare_v_sql = "AND (v.sgareidvers = '" . (int) $gare_stop->idsousgare . "'"
                            . " OR (cs.parent_caiss IS NOT NULL AND cs.parent_caiss > 0 AND cs.parent_caiss = '" . (int) $item->id_caiss . "'))";


                        $versements = $this->db->query(
                            "SELECT SUM(montant_verser) AS montant_verser FROM versements v
                            JOIN caisse cs ON v.idcaisse_versement = cs.id_caiss
                            JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                            JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                            JOIN entreprise e ON c.id_entrep = e.id_entreprise
                            WHERE e.ekey = '$cd'
                            AND v.ferme_caisvers = 0
                            AND v.is_actifverserad = 1
                            AND v.type_versement <> 'Courrier'
                            AND v.type_versement <> 'Bordereau_bancairecourrier'
                            {$caisse_v_sql}
                            {$valid_v_sql}
                            {$sgare_v_sql}
                            {$hors_v}")->row();
                            $recettes = $this->db->query(
                                "SELECT SUM(montant_recet) AS montant_recet FROM recette r
                                JOIN caisse cs ON r.idcaisse = cs.id_caiss
                                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                                JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                                WHERE e.ekey = '$cd'
                                AND r.ferme_caisrecet = 0
                                AND r.is_actifrecetad = 1
                                AND r.is_validerecet = 1
                                AND IFNULL(r.actif_rect, 0) = 0
                                AND r.type_recet <> 'Courrier'
                                AND cs.id_caiss = '$item->id_caiss'
                                AND r.recetsgid = '$gare_stop->idsousgare'
                                AND r.operavalidad = '$ut'
                                {$hors_r}
                                GROUP BY cs.id_caiss, r.recetsgid")->row();
                                $depenses = $this->db->query(
                                    "SELECT SUM(montant_depens) AS montant_depens FROM depense d
                                    JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                                    JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                                    JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                                    JOIN entreprise e ON c.id_entrep = e.id_entreprise
                                    WHERE e.ekey = '$cd'
                                    AND d.ferme_caisdep = 0
                                    AND d.is_actifdepad = 1
                                    AND d.is_validedep = 1
                                    AND IFNULL(d.actif_deps, 0) = 0
                                    AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                                    AND cs.id_caiss = '$item->id_caiss'
                                    AND d.sousgidepens = '$gare_stop->idsousgare'
                                    AND d.opevalidad = '$ut'
                                    {$hors_d}
                                    GROUP BY cs.id_caiss, d.sousgidepens")->row();
                                    $depots = $this->db->query(
                                        "SELECT SUM(montant_depot) AS montant_depot FROM depot dp
                                        JOIN caisse cs ON dp.idcaisse_depot = cs.id_caiss
                                        JOIN attributions_role ar ON dp.idop_depot = ar.roleattribut
                                        JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                                        JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                                        JOIN entreprise e ON c.id_entrep = e.id_entreprise
                                        WHERE e.ekey = '$cd'
                                        AND dp.ferme_caisdepo = 0
                                        AND dp.arret_caisdepo = 0
                                        AND dp.is_validdepo = 1
                                        AND dp.is_actifdepoad = 1
                                        AND IFNULL(dp.actif_depo, 0) = 0
                                        AND dp.type_depot <> 'Courrier'
                                        AND cs.id_caiss = '$item->id_caiss'
                                        AND dp.opvalidad = '$ut'
                                        AND dp.sousgdepot = '$gare_stop->idsousgare'
                                        {$hors_dp}
                                        GROUP BY cs.id_caiss, dp.sousgdepot")->row();?>
                                    <? if($versements == NULL):?><?$v=0;?><? else:?><? $v = $versements->montant_verser;?><?endif;?>
                                    <? if($recettes == NULL):?><?$r=0;?><? else:?><? $r = $recettes->montant_recet;?><?endif;?>
                                    <? if($depenses == NULL):?><?$d=0;?><? else:?><? $d = $depenses->montant_depens;?><?endif;?>
                                    <? if($depots == NULL):?><?$dp=0;?><? else:?><?$dp = $depots->montant_depot;?><?endif;?>
                                    <?$solde = ($dp+$r)-($v+$d);?>
                        <div class="card-body">
                            <p>Caisse <?=$item->typecaisse;?> <?=$gare_stop->nomsousgare;?>&nbsp; <?=$item->nom_gaep;?></p>

                            <p class="form-group text-center">Solde <?= $item->nom_caisse; ?>:<?=number_format($solde, 0, '', ' ');?>F</p>
                            <a href="<?= site_url('caisses/'
                                . $this->session->company->ekey . '/gTv/'
                                . $item->gexp_caiss. '/'. $item->id_caiss. '/recette/' . $ra_lien_ad.'/'. $gare_stop->idsousgare.'/' . mdate("%d/%m/%Y", now('UTC'))); ?>"
                            class="btn btn-block btn-rounded text-dark bg-white">
                                <span class="fas fa-eye"></span>
                                RECETTES&nbsp;:&nbsp;<?= number_format((float) $r, 0, '', ' '); ?>F
                            </a>
                            <a href="<?= site_url('caisses/'
                                . $this->session->company->ekey . '/gTv/'
                                . $item->gexp_caiss. '/'. $item->id_caiss. '/depot/' . $ra_lien_ad.'/'. $gare_stop->idsousgare.'/' . mdate("%d/%m/%Y", now('UTC'))); ?>"
                            class="btn btn-block btn-rounded text-dark bg-white">
                                <span class="fas fa-eye"></span>
                                DEPOTS&nbsp;:&nbsp;<?= number_format((float) $dp, 0, '', ' '); ?>F
                            </a>
                            <a href="<?= site_url('caisses/'
                                    . $this->session->company->ekey . '/gTv/'
                                . $item->gexp_caiss. '/'. $item->id_caiss. '/versement/' . $ra_lien_ad.'/'. $gare_stop->idsousgare.'/' . mdate("%d/%m/%Y", now('UTC'))); ?>"
                            class="btn btn-block btn-rounded text-dark bg-white">
                                <span class="fas fa-eye"></span>
                                VERSEMENT&nbsp;:&nbsp;<?= number_format((float) $v, 0, '', ' '); ?>F
                            </a>


                            <a href="<?= site_url('caisses/'
                                . $this->session->company->ekey . '/gTv/'
                                . $item->gexp_caiss. '/'. $item->id_caiss. '/depense/' . $ra_lien_ad.'/'. $gare_stop->idsousgare.'/' . mdate("%d/%m/%Y", now('UTC'))); ?>"
                            class="btn btn-block btn-rounded text-dark bg-white">
                                <span class="fas fa-eye"></span>
                                DEPENSES&nbsp;:&nbsp;<?= number_format((float) $d, 0, '', ' '); ?>F
                            </a>
                            <? if ($this->session->agent->userole === '18'): ?>
                            <a href="<?= site_url('caisses/'
                                . $this->session->company->ekey . '/cais/'
                                . $item->gexp_caiss. '/'. $item->id_caiss.'/' . $ra_lien_ad. '/arretcaisse_adjoint/'. $gare_stop->idsousgare.'/'. mdate("%d/%m/%Y", now('UTC'))); ?>"
                            class="btn btn-block btn-rounded text-dark bg-white">
                                <span class="fas fa-eye"></span>
                                ARRÊT COMPTE
                            </a>
                            <? endif; ?>
                            <? if ($this->session->agent->userole === '1' OR $this->session->agent->userole === '18'): ?>
                            <a href="<?= site_url('caisses/'
                                . $this->session->company->ekey . '/gTv/'
                                . $item->gexp_caiss. '/'. $item->id_caiss. '/validation/' . $ra_lien_ad.'/'. $gare_stop->idsousgare.'/' . mdate("%d/%m/%Y", now('UTC'))); ?>"
                            class="btn btn-block btn-rounded text-dark bg-white">
                                <span class="fas fa-eye"></span>
                                VALIDATION
                            </a>
                            
                            <?endif;?>
                        </div>

                    </div>

                </div>
            <? endif;?>
            <? if ($this->session->agent->userole === '1' OR $this->session->agent->userole === '5' OR $this->session->agent->userole === '16'): ?>
                <div class="col-lg-3">

                    <div class="card card-border card-full">

                        <div class="card-header card-header-divider">
                            <span class="badge badge-success">Chef de guichet</span>
                            <?=$item->nom_caisse;?> &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;
                        
                            <a href="<?= "#?{$item->id_caiss}"; ?>"
                                class="md-trigger" data-modal="edit-caisse-<?= $item->id_caiss; ?>">
                                <span class="fas fa-edit text-white"></span>
                            </a>&nbsp;
                            <!-- edition -->
                            <div class="modal-container colored-header colored-header-success custom-width modal-effect-7"
                                id="edit-caisse-<?= $item->id_caiss; ?>" style="">
                                <div class="modal-content">

                                    <div class="modal-header modal-header-colored">
                                        <h3 class="modal-title">MODIFICATION : <?=$item->nom_caisse;?></h3>
                                        <button class="close modal-close" type="button"
                                            data-dismiss="modal" aria-hidden="true"><span
                                            class="mdi mdi-close text-white"></span></button>
                                    </div>
                                    
                                    <?= form_open('Gares/editcais_/' . $this->session->company->ekey
                                        . '/' . $item->id_caiss, array('class' => 'modal-body form')); ?>
                                        <div class="row">
                                            <input type="hidden" name="dgare_identifiant" value="<?= $bus_stop->code_gaexp; ?>">
                                            <div class="form-group col-sm-4">
                                                <label>NOM CAISSE</label>
                                                <input class="form-control form-control-sm"
                                                    type="text"
                                                    name="nomcaisse" autocomplete="off" value="<?= $item->nom_caisse; ?>" placeholder="<?= $item->nom_caisse; ?>">
                                            </div>
                                            <div class="form-group col-sm-4">
                                                <label for="">TYPE CAISSE</label>
                                                <select class="form-control form-control-sm" name="typecaiss" id="">
                                                    <option value="<?=$item->type_caisse;?>"><?= $item->typecaisse;?></option>
                                                    <? foreach ($typecaisses as $typecais): ?>
                                                        <option value="<?= $typecais->id_typecaisse; ?>">
                                                            <?= $typecais->typecaisse; ?>
                                                        </option>
                                                    <? endforeach; ?>
                                                </select>
                                            </div>
                                        </div>
                                    
                                        <div class="modal-footer">
                                            <button class="btn btn-secondary modal-close" type="button"
                                                    data-dismiss="modal">
                                                <i class="icon icon-left mdi text-dark mdi-undo"></i>&nbsp;ANNULER&nbsp;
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
                            
                        <? $cd = $this->session->company->ekey;
                            $gare_caisse_chef = !empty($item->gexp_caiss) ? $item->gexp_caiss : (string) $item->idengare;
                            // Solde / liens chef = profil 5/16 de la gare (pas le RA admin).
                            $chef_ra = 0;
                            if (function_exists('roleattribut_guard_is_supervisor') && roleattribut_guard_is_supervisor()
                                && function_exists('caisse_carte_profil_ra')) {
                                $chef_ra = (int) caisse_carte_profil_ra($gare_caisse_chef, 5);
                                if ($chef_ra <= 0) {
                                    $chef_ra = (int) caisse_carte_profil_ra($gare_caisse_chef, 16);
                                }
                            }
                            if ($chef_ra <= 0) {
                                $chef_ra = !empty($conex->roleattribut) ? (int) $conex->roleattribut : 0;
                            }
                            $ra_chef_lien = $chef_ra > 0 ? $chef_ra : (int) $conex->roleattribut;

                            $solde_ad = 0;
                            $hors_r = function_exists('recette_role_hors_escale_sql') ? recette_role_hors_escale_sql('r.nom', 'r.idopera') : '';
                            $hors_d = function_exists('recette_role_hors_escale_sql') ? recette_role_hors_escale_sql('d.nom_perso', 'd.idop_dep') : '';
                            $hors_dp = function_exists('recette_role_hors_escale_sql') ? recette_role_hors_escale_sql('dp.nom_pre', 'dp.idop_depot') : '';
                            $hors_v = function_exists('recette_role_hors_escale_sql') ? recette_role_hors_escale_sql('v.nom_beneficiaire', 'v.idop_versement') : '';
                            $versements_ad = $this->db->query(
                                "SELECT SUM(montant_verser) AS montant_verse FROM versements v
                                JOIN caisse cs ON v.idcaisse_versement = cs.id_caiss
                                JOIN attributions_role ar ON v.idop_versement = ar.roleattribut
                                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                                JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                                WHERE e.ekey = '$cd'
                                AND v.is_actifverser = 0
                                AND IFNULL(v.actifvers, 0) = 0
                                AND v.approuveversement = 1
                                AND v.type_versement <> 'Courrier'
                                AND v.type_versement <> 'Bordereau_bancairecourrier'
                                AND cs.id_caiss = '$item->id_caiss'
                                AND v.idop_versement = '{$ra_chef_lien}'
				                AND v.sgareidvers = '$gare_stop->idsousgare'
                                AND ex.code_gaexp = '$item->gexp_caiss'
                                {$hors_v}
                                GROUP BY cs.id_caiss")->row();
                            $recettes_ad = $this->db->query(
                                "SELECT SUM(montant_recet) AS montant_rec FROM recette r
                                JOIN caisse cs ON r.idcaisse = cs.id_caiss
                                JOIN attributions_role ar ON r.idopera = ar.roleattribut
                                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                                JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                                WHERE e.ekey = '$cd'
                                AND r.active_recet = 0
                                AND IFNULL(r.is_actifrecet, 0) = 0
                                AND (r.is_validerecet = 0 OR r.is_validerecet IS NULL)
                                AND IFNULL(r.actif_rect, 0) = 0
                                AND r.type_recet <> 'Courrier'
                                AND cs.id_caiss = '$item->id_caiss'
                                AND (r.idopera = '{$ra_chef_lien}' OR r.operavalidchef = '{$ra_chef_lien}')
                                AND ex.code_gaexp = '$item->gexp_caiss'
				                AND r.recetsgid = '$gare_stop->idsousgare'
                                {$hors_r}
                                GROUP BY cs.id_caiss")->row();
                            $depenses_ad = $this->db->query(
                                "SELECT SUM(montant_depens) AS montant_depen FROM depense d
                                JOIN caisse cs ON d.idcaisse_depens = cs.id_caiss
                                JOIN attributions_role ar ON d.idop_dep = ar.roleattribut
                                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                                JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                                WHERE e.ekey = '$cd'
                                AND d.active_dep = 0
                                AND d.is_actifdep = 0
                                AND IFNULL(d.actif_deps, 0) = 0
                                AND (d.is_validedep = 0 OR d.is_validedep IS NULL)
                                AND IFNULL(TRIM(d.type_depense), '') <> 'Courrier' AND NOT (IFNULL(d.app_depense, '') = 'courrier' AND IFNULL(d.is_validedep, 0) = 0)
                                AND cs.id_caiss = '$item->id_caiss'
                                AND (d.idop_dep = '{$ra_chef_lien}' OR d.opevalidchef = '{$ra_chef_lien}')
                                AND ex.code_gaexp = '$item->gexp_caiss'
				                AND d.sousgidepens = '$gare_stop->idsousgare'
                                {$hors_d}
                                GROUP BY cs.id_caiss")->row();
                            $depots_ad = $this->db->query(
                                "SELECT SUM(montant_depot) AS montant_depo FROM depot dp
                                JOIN caisse cs ON dp.idcaisse_depot = cs.id_caiss
                                JOIN attributions_role ar ON dp.idop_depot = ar.roleattribut
                                JOIN user_login ul ON ar.idgestcompte = ul.uid_login
                                JOIN compte_user cu ON ul.uid_usercpte = cu.cpuser_id
                                JOIN gare_exp ex ON cs.gexp_caiss = ex.code_gaexp
                                JOIN compagnies c ON ex.id_compagd = c.cle_compagnie
                                JOIN entreprise e ON c.id_entrep = e.id_entreprise
                                WHERE e.ekey = '$cd'
                                AND dp.arret_caisdepo = 0
                                AND IFNULL(dp.actif_depo, 0) = 0
                                AND dp.type_depot <> 'Courrier'
                                AND cs.id_caiss = '$item->id_caiss'
                                AND (dp.idop_depot = '{$ra_chef_lien}' OR dp.opvalidchef = '{$ra_chef_lien}')
                                AND ex.code_gaexp = '$item->gexp_caiss'
				                AND dp.sousgdepot = '$gare_stop->idsousgare'
                                {$hors_dp}
                                GROUP BY cs.id_caiss")->row();
                        ?>

                                    <? if($versements_ad == NULL):?><?$vad=0;?><? else:?><? $vad = $versements_ad->montant_verse;?><?endif;?>
                                    <? if($recettes_ad == NULL):?><?$rad=0;?><? else:?><? $rad = $recettes_ad->montant_rec;?><?endif;?>
                                    <? if($depenses_ad == NULL):?><?$dad=0;?><? else:?><? $dad = $depenses_ad->montant_depen;?><?endif;?>
                                    <? if($depots_ad == NULL):?><?$dpad=0;?><? else:?><? $dpad = $depots_ad->montant_depo;?><?endif;?>

                                    <?$solde_ad=($dpad+$rad)-($vad+$dad);?>
                        
                        
                        <div class="card-body">
                            <p>Caisse <?=$item->typecaisse;?> <?=$gare_stop->nomsousgare;?>&nbsp;<?=$item->nom_gaep;?></p>

                            <p class="form-group text-center">Solde <?= $item->nom_caisse; ?>:<?=number_format($solde_ad, 0, '', ' ');?>F</p>
                            <a href="<?= site_url('caisses/'
                            .$this->session->company->ekey.'/cais/'
                                .$item->gexp_caiss.'/'.$item->id_caiss.'/'.$ra_chef_lien.'/recette_adjoint/'.$gare_stop->idsousgare.'/'.mdate("%d/%m/%Y", now('UTC'))); ?>"
                                class="btn btn-block btn-rounded text-dark bg-white">
                                <span class="fas fa-eye"></span>
                                RECETTES&nbsp;:&nbsp;<?= number_format((float) $rad, 0, '', ' '); ?>F
                            </a>
                            
                            <a href="<?= site_url('caisses/'
                                . $this->session->company->ekey . '/cais/'
                                . $item->gexp_caiss. '/'. $item->id_caiss.'/' . $ra_chef_lien. '/depot_adjoint/'. $gare_stop->idsousgare.'/' . mdate("%d/%m/%Y", now('UTC'))); ?>"
                                class="btn btn-block btn-rounded text-dark bg-white">
                                <span class="fas fa-eye"></span>
                                DEPOTS&nbsp;:&nbsp;<?= number_format((float) $dpad, 0, '', ' '); ?>F
                            </a>

                            <a href="<?= site_url('caisses/'.$this->session->company->ekey.'/cais/'
                            .$item->gexp_caiss.'/'.$item->id_caiss.'/'.$ra_chef_lien.'/autreversement_adjoint/'.$gare_stop->idsousgare.'/'.mdate("%d/%m/%Y", now('UTC'))); ?>"
                                class="btn btn-block btn-rounded text-dark bg-white">
                                <span class="fas fa-eye"></span>
                                VERSEMENT&nbsp;:&nbsp;<?= number_format((float) $vad, 0, '', ' '); ?>F
                            </a>
                            <a href="<?= site_url('caisses/'
                                . $this->session->company->ekey . '/cais/'
                                . $item->gexp_caiss. '/'. $item->id_caiss.'/' . $ra_chef_lien. '/depense_adjoint/'. $gare_stop->idsousgare.'/' . mdate("%d/%m/%Y", now('UTC'))); ?>"
                                class="btn btn-block btn-rounded text-dark bg-white">
                                <span class="fas fa-eye"></span>
                                DEPENSES&nbsp;:&nbsp;<?= number_format((float) $dad, 0, '', ' '); ?>F
                            </a>
                            
                            <a href="<?= site_url('caisses/'
                                . $this->session->company->ekey . '/cais/'
                                . $item->gexp_caiss. '/'. $item->id_caiss.'/' . $ra_chef_lien. '/arretcaisse_adjoint/'. $gare_stop->idsousgare.'/'. mdate("%d/%m/%Y", now('UTC'))); ?>"
                                class="btn btn-block btn-rounded text-dark bg-white">
                                <span class="fas fa-eye"></span>
                                ARRÊT COMPTE CHEF GUICHET
                            </a>
                            <?php
                            $this->load->helper('convoyeur');
                            if (convoyeur_tables_pretes() && convoyeur_menu_visible($this->session->company->ekey, $this->session->agent->userole, 'arrets')):
                                $gare_btn_conv = !empty($gare_stop->idengare) ? $gare_stop->idengare : '';
                                $nb_btn_conv = convoyeur_nb_arrets_gare($this->session->company->ekey, $gare_btn_conv);
                            ?>
                            <a href="<?= site_url('convoyeurs/' . $this->session->company->ekey . '/arrets'); ?>"
                                class="btn btn-block btn-rounded text-dark bg-white">
                                <span class="fas fa-shuttle-van"></span>
                                ARRÊT CONVOYEUR<?php if ((int) $nb_btn_conv > 0): ?> : <?= (int) $nb_btn_conv; ?><?php endif; ?>
                            </a>
                            <?php endif; ?>
                        </div>

                    </div>

                </div>
            <? endif;?>
        <? endforeach; ?>
    <? else: ?>
        <? if ($this->session->agent->userole === '1' OR $this->session->agent->userole === '4' OR $this->session->agent->userole === '2' OR $this->session->agent->userole === '18'): ?>
            <div class="col-lg-4 offset-lg-4">

                <div class="card">

                    <div class="card-header card-header-divider"><?= $this->session->company->nom_entreprise; ?></div>

                    <div class="card-body text-center text-capitalize">
                        <h2>AUCUNE CAISSE TROUVEE DANS LA GARE</h2>
                        <p>Vous pouvez en ajouter par ici
                            <button class="btn btn-rounded btn-space btn-success md-trigger" data-modal="form-add-caisse">
                                <i class="icon icon-left fas fa-puzzle-piece"></i>
                                AJOUTER UNE CAISSE
                            </button>
                        </p>

                        <div class="modal-container colored-header colored-header-success custom-width modal-effect-7"
                            id="form-add-caisse" style="perspective: none;">

                            <div class="modal-content">

                                <div class="modal-header modal-header-colored">
                                    <h3 class="modal-title">AJOUTER UNE NOUVELLE CAISSE</h3>
                                    <button class="close modal-close" type="button"
                                            data-dismiss="modal" aria-hidden="true"><span
                                                class="mdi mdi-close text-white"></span></button>
                                </div>
                                
                                <?= form_open('Gares/addcaisse/' . $this->session->company->ekey, array('class' => 'modal-body form')) ?>

                                <input type="hidden" name="dgare_identifiant" id="" value="<?= $bus_stop->code_gaexp; ?>">
                                <input class="form-control form-control-sm" type="hidden" name="gareconnect" value="<?=$gare_stop->idengare;?>">
                                    <input class="form-control form-control-sm" type="hidden" name="sousgareconnect" value="<?=$gare_stop->idsousgare;?>">
                                    <input class="form-control form-control-sm" type="hidden" name="userconnected" value="<?=$conex->roleattribut;?>">
                                    <input class="form-control form-control-sm" type="hidden" name="compconnected" value="<?=$conex->cpuser_id;?>">
                                    <div class="row">
                                        <div class="form-group col-sm-4">
                                            <label>NOM CAISSE</label>
                                            <input class="form-control form-control-sm"
                                            type="type"
                                            name="nomcaisse" autocomplete="off">
                                        </div>
                                        <div class="form-group col-sm-4">
                                            <label for="">TYPE CAISSE</label>
                                            <select class="form-control form-control-sm" name="typecaiss" id="">
                                                <option value=""></option>
                                                <? foreach ($typecaisses as $typecais): ?>
                                                    <option value="<?= $typecais->id_typecaisse; ?>">
                                                        <?= $typecais->typecaisse; ?>
                                                    </option>
                                                <? endforeach; ?>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="modal-footer">
                                        <button class="btn btn-secondary modal-close" type="button" data-dismiss="modal">
                                                <i class="icon icon-left mdi mdi-undo"></i>&nbsp;ANNULER&nbsp;
                                        </button>
                                        <button class="btn btn-success modal-close" type="submit"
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
        <? endif; ?>
    <? endif; ?>
</div>
<?php $this->load->view('beagle/pages/_caisse/_recette_convoyeur'); ?>
<!--End of file: caisse.php-->
<!--File location: application/views/beagle/pages/_gare/caisse.php-->