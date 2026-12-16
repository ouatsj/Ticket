<?php defined('BASEPATH') OR exit('No direct script access allowed');
if (!isset($__peut_repositionner)) { $__peut_repositionner = false; }
if (!isset($__rep_print_mode)) { $__rep_print_mode = 'direct'; }
if (!isset($historiquesrepro) || !is_array($historiquesrepro)) { $historiquesrepro = array(); }
if (!isset($__ticket_url)) {
    $__ticket_url = site_url(
        "confirmation/listeventegratuit/{$this->session->company->ekey}/{$conex->roleattribut}/{$bus_stop->idengare}/{$bus_stop->idsousgare}"
    );
}

foreach ($historiquesrepro as $item):
    // Toujours la sous-gare de facturation (session / idsousgare_vente), pas le départ de jambe.
    $sgFactu = (isset($item->idsousgare_vente) && $item->idsousgare_vente)
        ? $item->idsousgare_vente
        : $bus_stop->idsousgare;
    $repoUrl = site_url(
        'Historique_Passagers/repositionner_report/'
        . $this->session->company->ekey . '/'
        . rawurlencode($item->code_passager) . '/'
        . $bus_stop->idengare . '/'
        . $conex->roleattribut . '/'
        . $sgFactu
    );
    $repoState = isset($item->repo_state) ? (string) $item->repo_state : 'none';
    $trLabel = isset($item->tamponcodtr) ? trim((string) $item->tamponcodtr) : '';
    $__search = strtolower(trim(implode(' ', array(
        isset($item->num_siege_categorie) ? $item->num_siege_categorie : '',
        isset($item->tamponcod) ? $item->tamponcod : '',
        isset($item->code_ticket) ? $item->code_ticket : '',
        isset($item->code_report) ? $item->code_report : '',
        $trLabel,
        isset($item->nom_client) ? $item->nom_client : '',
        isset($item->prenom_client) ? $item->prenom_client : '',
        isset($item->contact_client) ? $item->contact_client : '',
        isset($item->num_CNIB) ? $item->num_CNIB : '',
        isset($item->date_progr) ? $item->date_progr : '',
        isset($item->heure) ? $item->heure : '',
        function_exists('ticket_axe_label') ? ticket_axe_label($item) : (isset($item->nom_ligne) ? $item->nom_ligne : ''),
        isset($item->quart) ? $item->quart : '',
        isset($item->prixvente) ? $item->prixvente : '',
    ))));
?>
                        <tr data-search="<?= htmlspecialchars($__search, ENT_QUOTES, 'UTF-8'); ?>">
                            <?php if ($__rep_print_mode === 'multi'): ?>
                            <td>
                                <span class="small"><?= htmlspecialchars($trLabel !== '' ? $trLabel : (string) $item->code_report); ?></span>
                            </td>
                            <?php endif; ?>
                            <td>
                                <span><?= htmlspecialchars((string) $item->num_siege_categorie); ?></span>
                            </td>
                            <td>
                                <span><?= htmlspecialchars((string) $item->tamponcod); ?>/<?= htmlspecialchars((string) $item->code_ticket); ?></span>
                                <?php if (!empty($item->code_report)): ?>
                                    <br><span class="small text-muted"><?= htmlspecialchars((string) $item->code_report); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span>Nom:<?= htmlspecialchars((string) $item->nom_client); ?><br></span>
                                <span>Prénom:<?= htmlspecialchars((string) $item->prenom_client); ?><br></span>
                                <span>Contact:<?= htmlspecialchars((string) $item->contact_client); ?></span>
                            </td>
                            <td>
                                <span>Cni ou passport:<?= htmlspecialchars((string) $item->num_CNIB); ?></span><br>
                                <span>Délivrée le:<?= htmlspecialchars((string) $item->date_delivre); ?></span>
                                <span>Lieu:<?= htmlspecialchars((string) $item->lieu_delivre); ?></span>
                            </td>
                            <td>
                                <span>Départ:<?= htmlspecialchars((string) $item->date_progr); ?></span><br>
                                <span>Heure:<?= htmlspecialchars((string) $item->heure); ?></span><br>
                                <span>Axe:<?= htmlspecialchars(function_exists('ticket_axe_label') ? ticket_axe_label($item) : (string) $item->nom_ligne); ?> <?= htmlspecialchars((string) $item->quart); ?></span>
                            </td>
                            <td>
                                <span><?= number_format((float) (isset($item->prixvente) ? $item->prixvente : 0), 0, '', ' '); ?></span>
                            </td>
                            <td>
                                <?php if ($__peut_repositionner): ?>
                                    <?php if ($repoState === 'pending'): ?>
                                        <a class="btn btn-sm btn-outline-primary"
                                           title="Déjà en file TICKET"
                                           href="<?= htmlspecialchars($__ticket_url, ENT_QUOTES, 'UTF-8'); ?>">
                                            <i class="fas fa-print"></i>&nbsp;En file TICKET
                                        </a>
                                    <?php elseif ($repoState === 'done'): ?>
                                        <span class="badge badge-secondary" title="Réimpression déjà utilisée">Déjà réimprimé</span>
                                    <?php else: ?>
                                        <a class="btn btn-sm btn-danger"
                                           title="Repositionner pour 1 réimpression guichet (TICKET)"
                                           href="<?= htmlspecialchars($repoUrl, ENT_QUOTES, 'UTF-8'); ?>"
                                           onclick="return confirm('Repositionner ce report pour UNE impression unique via le bouton TICKET du guichet<?= $__rep_print_mode === 'multi' ? ' (toutes les jambes du voyage)' : ''; ?> ?');">
                                            <i class="fas fa-redo"></i>&nbsp;Repositionner
                                        </a>
                                    <?php endif; ?>
                                <?php endif; ?>

                                <?php if ($this->session->agent->userole === '1'): ?>
                                    &nbsp;
                                    <a class="icon" title="SUPPRIMER TICKET"
                                        href="<?= site_url('Historique_Passagers/supprimerreprt/' . $this->session->company->ekey . '/' . $item->code_report. '/' . $item->code_passager.'/'.$item->code_ticket.'/'.$conex->roleattribut.'/'.$bus_stop->idengare.'/'.$bus_stop->idsousgare); ?>">
                                        <i class="fas fa-trash-alt text-danger"></i>
                                    </a>
                                <?php endif; ?>
                            </td>
                        </tr>
<?php endforeach; ?>
