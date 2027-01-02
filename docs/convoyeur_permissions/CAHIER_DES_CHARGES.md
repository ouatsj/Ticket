# Cahier des charges — Profil convoyeur (mobile) et permissions par utilisateur

Version 0.8 — 27/12/2026 — complète, à valider avant développement.

## 0. Décisions déjà prises

| Sujet | Décision |
|---|---|
| Matériel convoyeur | Terminal de vente Android avec imprimante thermique intégrée (type Sunmi, iMin) |
| Identité client à la vente | Aucune : client par défaut « PARTICULIER », impression immédiate |
| Permissions | Pour tous les profils **sauf** Convoyeur et Vente escale (rôle 17), sur l'ensemble du logiciel |
| Choix du départ (Q1, Q12) | Le convoyeur choisit lui-même le départ parmi les programmes du jour de ses lignes affectées, uniquement au départ de la gare de départ de chaque ligne |
| Ventes possibles (Q2) | Uniquement depuis la gare de départ du programme chargé, vers la destination finale et vers les escales de l'itinéraire, aux prix déjà en base |
| Enregistrement (Q8) | Table dédiée aux tickets convoyeur, distincte de `passager` (et de `escalclients`) |
| Fin de trajet (Q8) | Arrivé à destination, le convoyeur repasse l'application en ligne, envoie ses ventes et fait son arrêt de compte |
| Validation (Q8) | Le chef guichet voit l'arrêt du convoyeur sur une page dédiée et le valide ; le montant entre alors dans la recette |
| États (Q8) | Les états montrent les recettes et les versements de chaque convoyeur |
| Bus plein (Q9) | Aucun blocage ; places restantes affichées au chargement, à titre indicatif |
| Gare de validation (Q10) | Choisie à l'affectation du compte convoyeur, pour chaque ligne qu'il dessert : gare de départ, gare d'arrivée ou les deux |
| Manquant jamais soldé (Q13) | Clôture par l'administrateur ou par tout utilisateur qui en a reçu la permission, motif obligatoire, trace au journal, toujours visible dans les états |
| Montant remis (Q11) | Le chef saisit le montant réellement remis. Manquant : case « manquant », montant remis encaissé, le reste reste en attente et bloque tout nouveau départ jusqu'au solde. Surplus : saisi et validé, tout part en recette |
| Plafond hors ligne (Q3) | 300 tickets ou 24 h après le chargement (premier seuil atteint), modifiable par l'administrateur |
| Compagnie des ventes (Q4) | Même règle que la vente guichet (destination finale) et la vente escale (escales) sur le même programme |
| Périmètre des permissions (Q7) | V1 : gare de l'affectation de l'utilisateur ; sous-gare, compagnie et gares multiples en V2 |
| Clôture de manquant avant le lot 2 (Q14) | Administrateur + liste d'utilisateurs autorisés tenue dans les paramètres convoyeur, reprise dans les permissions au lot 2 |
| Envoi pendant le trajet | Hors ligne strict : aucune donnée envoyée avant « Passer en ligne » |
| Connexion convoyeur | Sur l'application mobile uniquement, avec son numéro de téléphone et un mot de passe. L'administrateur donne un mot de passe provisoire et peut le réinitialiser ; à la première connexion (et après chaque réinitialisation), le convoyeur choisit son mot de passe personnel |
| Ordre | Cahier des charges des deux lots, validation, puis développement |

Les deux lots sont indépendants et peuvent être livrés séparément.

---

# LOT 1 — Profil convoyeur et application mobile

## 1.1 Objectif

Permettre à un convoyeur, à bord d'un bus, de vendre et d'imprimer des tickets sans réseau, puis de rendre compte à l'arrivée : synchronisation, arrêt de compte, validation par le chef guichet et entrée en recette.

## 1.2 Acteurs

| Acteur | Rôle dans le circuit |
|---|---|
| Administrateur | Crée le compte avec le numéro de téléphone et un mot de passe provisoire, attribue le profil Convoyeur, réinitialise le mot de passe si besoin, affecte les lignes desservies et, pour chacune, la ou les gares de validation ; enregistre les terminaux |
| Convoyeur | Charge le départ, vend, imprime, repasse en ligne à l'arrivée, envoie ses ventes, arrête son compte, remet l'argent |
| Chef guichet et aide chef guichet (rôles 5 / 16) | Dans une gare de validation autorisée : consulte l'arrêt, saisit le montant remis, signale un manquant ou un surplus, encaisse les soldes ; autorise les réimpressions |
| Caissier / caissier adjoint (4 / 18) | Reçoit la recette du chef guichet par le circuit habituel (arrêt du chef, validation caissier) |
| Chef de gare, superviseur, comptable | Consultent les états convoyeur |

## 1.3 Ce qui existe et sera réutilisé

| Brique existante | Emplacement | Usage dans le lot |
|---|---|---|
| Profil mobile seul (Décideur, rôle 21) | `services/tei_api`, `apps/tei_mobile` | Modèle d'authentification par jeton et de distribution d'APK |
| Programmes du jour | Table `programme` (`gareidentif`, `date_progr`, `statut_prog`, `id_heur` → `ligne_heure` → `lignes`) | Liste des départs proposés au convoyeur |
| Prix gare de départ → escales | `itineraire_escales.prix_escale_origine`, lu par `Itineraire_escale_model::destinations_vente` (départ de type `origin`) | Boutons des escales et leurs prix |
| Prix gare de départ → destination finale | `ticket_prix_depuis_programme` (`ticket_prix_helper.php`), tarif normal du programme (`typetarif`) | Bouton de la destination finale et son prix |
| Validation d'un arrêt vendeur par le chef | `Utilisateurs::validerecetteesc` (vues `_caisse/compteuseresc`, `_recette/view_vendeusees`) | Modèle de la page et de la validation convoyeur |
| Entrée en recette | Table `recette` (`m_recette->create`), `validerecette_flags_validateur()` (`compte_arret_helper.php`) | Ligne de recette créée à la validation du chef |
| Genre de recette « Convoyeur » | `genre_recette.genre_recet = 'Convoyeur'`, `Genre_recette_model::getrecetcv()` (existe, non utilisé) | Genre affecté aux recettes convoyeur |
| Circuit chef → caissier | `Arretcaisses::unstop`, `Arretcaisses::validerecette` / `advaliderecette` | Inchangé : la recette convoyeur suit le même chemin que les autres recettes du chef |
| États | `Rapport.php` (modèle `_xxx_payload` → `_etat_render_view` + export) | Nouveaux états recettes et versements convoyeur |
| Ticket escale libre | `Historique_Passagers::pdfepsonescal_libre`, vue `_tickets/pdfepsonescal_libre.php` | Référence du contenu du ticket |

## 1.4 Parcours

**Avant le départ (réseau requis)**

1. **Connexion** sur le terminal avec le **numéro de téléphone** et le **mot de passe**. Refusée si le terminal n'est pas enregistré, si le compte est désactivé ou si l'utilisateur n'a pas le profil Convoyeur actif.
   - **Première connexion, ou connexion après une réinitialisation** : le convoyeur saisit le mot de passe provisoire donné par l'administrateur. L'application ouvre alors directement l'écran « Choisir mon mot de passe » (nouveau mot de passe + confirmation). Aucun autre écran n'est accessible tant que ce changement n'est pas fait.
   - **Mot de passe oublié** : le convoyeur s'adresse à l'administrateur, qui le réinitialise.
2. **Contrôle du compte** : si le convoyeur a des tickets non arrêtés, un arrêt rejeté non repris ou un manquant non soldé, le chargement est bloqué avec le motif (et le montant restant dû).
3. **Choix du départ** parmi les programmes actifs du jour des lignes qui lui sont affectées, au départ de la gare de départ de chaque ligne (heure, ligne, bus).
4. **Chargement du départ** : destination finale et escales de l'itinéraire avec leurs prix, places restantes (indicatif), en-tête du ticket. Dès la fin du chargement, l'application passe en **mode hors ligne**.

**Pendant le trajet (hors ligne)**

5. **Vente** : grille de gros boutons, tous au départ de la gare du programme : un bouton par escale, puis un bouton pour la destination finale. Un appui = un ticket « PARTICULIER » enregistré sur le terminal et imprimé immédiatement.
6. **Suivi** : nombre de tickets et total du départ, détail par destination.

**À l'arrivée (retour en ligne)**

7. **Passage en ligne** : bouton « Passer en ligne ». L'application envoie toutes les ventes du départ et affiche le résultat (acceptées, doublons, rejets).
8. **Arrêt de compte** : récapitulatif (nombre de tickets, total, détail par destination), confirmation. L'arrêt est créé « en attente de validation » et un bon d'arrêt est imprimé (57 mm).
9. **Remise** de l'argent et du bon à un chef guichet d'une gare de validation autorisée pour la ligne. Le chef saisit le montant réellement remis sur le web (voir 1.11) :
   - montant égal : arrêt soldé, recette créée ;
   - surplus : le chef saisit le montant, valide, et tout le montant remis entre en recette ;
   - manquant : le chef coche « manquant » et saisit le montant remis ; ce montant entre en recette, le reste reste en attente de validation et le convoyeur ne peut plus charger de départ tant qu'il n'est pas soldé.
10. **Solde d'un manquant** : le convoyeur remet le reste (en une ou plusieurs fois) à un chef guichet d'une gare autorisée, qui l'encaisse sur le même arrêt. Chaque remise crée une recette ; à zéro, l'arrêt est soldé et le blocage tombe.

## 1.5 Règles de gestion

| Code | Règle |
|---|---|
| RG-C1 | Le profil Convoyeur ne peut pas se connecter à l'interface web. |
| RG-C2 | Un compte convoyeur reçoit, à son affectation, la liste des lignes qu'il dessert. Il ne peut charger que les programmes actifs du jour de ces lignes partant de la gare de départ de la ligne. Aucun départ depuis une autre gare de la ligne (escale ou arrivée) ; un trajet retour B → A n'est possible que si la ligne B → A lui est aussi affectée. |
| RG-C3 | Toutes les ventes partent de la gare de départ du programme chargé. Destinations possibles : les escales actives de l'itinéraire et la destination finale. Aucune vente escale → escale ni depuis une escale. |
| RG-C3b | Prix vers une escale = `prix_escale_origine` s'il est renseigné, sinon `prix_escale` (tarif origine → escale déjà utilisé au guichet). Prix vers la destination finale = tarif normal du programme. Une escale sans aucun de ces prix n'est pas proposée. Aucun prix ne peut être saisi ou modifié sur le terminal. |
| RG-C3c | Les prix sont copiés au chargement et restent figés jusqu'au prochain chargement. |
| RG-C4 | Aucune identité n'est saisie : chaque ticket est au nom du client par défaut « PARTICULIER ». |
| RG-C5 | Chaque ticket a un numéro unique fabriqué sur le terminal (voir 1.7) et un identifiant technique unique pour la synchronisation. |
| RG-C6 | Un ticket synchronisé ne peut pas être enregistré deux fois, même si le terminal renvoie le lot. |
| RG-C7 | Le convoyeur ne peut ni annuler ni modifier un ticket. Le chef guichet peut annuler un ticket, avec motif, tant que l'arrêt n'est pas validé. |
| RG-C8 | La réimpression depuis le terminal est limitée au dernier ticket et journalisée. Au-delà, elle passe par le chef. |
| RG-C9 | Hors ligne, la vente est bloquée dès que l'un des deux seuils est atteint : 300 tickets ou 24 h depuis le chargement (valeurs par défaut, modifiables par l'administrateur). Le terminal prévient à 90 % du seuil. Pour revendre, le convoyeur doit repasser en ligne et faire son arrêt. |
| RG-C10 | Un nouveau départ ne peut pas être chargé tant que les tickets du départ précédent ne sont pas arrêtés, ou tant qu'un arrêt présente un manquant non soldé. |
| RG-C11 | L'arrêt de compte est refusé tant qu'il reste des ventes non synchronisées sur le terminal. |
| RG-C12 | Le serveur détecte les trous de numérotation par terminal et les signale au chef. |
| RG-C13 | Les tickets convoyeur n'ont pas de numéro de siège. Le nombre de places restantes est affiché au chargement, à titre indicatif ; aucune vente n'est bloquée quand le bus est plein. |
| RG-C14 | Compagnie d'un ticket : celle qu'aurait le même ticket vendu au guichet (destination finale) ou en vente escale (escale) sur le même programme. Elle fixe l'en-tête du ticket et la compagnie de la recette. Un arrêt convoyeur couvre un départ chargé, avec un arrêt par compagnie si le départ en porte plusieurs (comme les bordereaux `compte_guichet`). |
| RG-C15 | Gares de validation : pour chaque ligne affectée, l'administrateur choisit « gare de départ », « gare d'arrivée » ou « les deux ». Seuls les chefs guichet de ces gares voient et traitent l'arrêt ; le premier qui le traite l'enregistre au nom de sa gare. |
| RG-C16 | À la validation, le chef saisit obligatoirement le montant réellement remis. Le montant dû est calculé par le serveur (tickets `vendu` de l'arrêt) et n'est pas modifiable. |
| RG-C17 | Montant remis = montant dû : l'arrêt passe à `solde`, une recette du montant remis est créée. |
| RG-C18 | Surplus (remis > dû) : le chef valide, une recette du montant total remis est créée, le surplus est enregistré sur l'arrêt et visible dans les états. |
| RG-C19 | Manquant (remis < dû) : le chef doit cocher « manquant ». Une recette du montant remis est créée, l'arrêt passe à `manquant` avec le reste dû. Le reste peut être encaissé plus tard, en une ou plusieurs remises, par un chef d'une gare autorisée ; chaque remise crée une recette. Reste à zéro → `solde`. |
| RG-C20 | Le rejet (motif obligatoire) reste possible avant toute remise, pour une erreur de tickets : les tickets repassent en « non arrêté » et le convoyeur refait l'arrêt. |
| RG-C21 | Dès la première remise, les tickets de l'arrêt et le montant dû ne sont plus modifiables. |
| RG-C22 | Un manquant non soldé peut être clôturé par l'administrateur ou par un utilisateur ayant la permission « Arrêts convoyeurs / clôturer un manquant » (avant le lot 2 : utilisateurs inscrits dans la liste des paramètres convoyeur). Motif obligatoire. Aucune recette n'est créée pour le montant clôturé ; l'arrêt passe à `cloture`, le blocage du convoyeur est levé. |
| RG-C23 | Toute clôture de manquant est inscrite au journal convoyeur (qui, quand, arrêt, montant clôturé, motif) et ne peut pas être annulée. Le manquant clôturé reste visible dans les états, distinct des manquants en cours. |
| RG-C24 | L'identifiant de connexion du convoyeur est le numéro de téléphone de sa fiche utilisateur (`utilisateurs.phone`). Il est enregistré sous une forme normalisée (chiffres seuls, indicatif pays ajouté s'il manque, ex. 22670123456) et doit être **unique** parmi les comptes convoyeur de toutes les entreprises. Le formulaire refuse un numéro déjà pris. |
| RG-C25 | À la création du compte, l'administrateur saisit un mot de passe provisoire (ou le fait générer et l'affiche une seule fois). Le compte est marqué « mot de passe à changer ». |
| RG-C26 | Mot de passe personnel : 6 caractères minimum, différent du mot de passe provisoire et du numéro de téléphone. Il est stocké haché comme les autres comptes (`compte_user.upassword`, `password_make`). Personne, administrateur compris, ne peut le lire. |
| RG-C27 | Réinitialisation par l'administrateur : nouveau mot de passe provisoire, compte remis à « mot de passe à changer », sessions mobiles en cours fermées (jetons révoqués). L'action est inscrite au journal convoyeur. |
| RG-C28 | Après 5 mots de passe erronés de suite, la connexion est bloquée 15 minutes. Chaque échec est journalisé (téléphone, terminal, date). |
| RG-C29 | La connexion et le changement de mot de passe exigent le réseau. Une fois connecté et le départ chargé, le convoyeur reste connecté hors ligne jusqu'à son arrêt de compte. |

## 1.6 Ticket 57x40 mm

Le ticket escale libre actuel est conçu pour 80 mm de large avec nom et téléphone. Il faut une mise en page compacte 57x40 :

| Zone | Contenu |
|---|---|
| En-tête | Nom de la compagnie (logo seulement s'il reste lisible à 57 mm) |
| Trajet | Gare de départ du programme → destination (escale ou finale) |
| Prix | Montant en FCFA, en gros caractères |
| Identification | Numéro du ticket + code-barres |
| Pied | Client PARTICULIER, date et heure d'émission, départ (heure / bus), identifiant convoyeur |

Bon d'arrêt (même imprimante, longueur libre) : convoyeur, départ, nombre de tickets et total par destination, total général, date-heure, numéro de l'arrêt.

Validation : impression réelle sur le terminal retenu avant le développement de l'app (étape 0).

## 1.7 Numérotation hors ligne

Le numéro des tickets guichet est calculé par le serveur à partir du nombre de tickets du jour, ce qui est impossible hors ligne. Format proposé :

```
M + AAMMJJ + identifiant terminal (3 car.) + compteur local du jour (4 chiffres)
ex. M261226T0450012
```

- Le compteur est persistant sur le terminal et repart à 1 chaque jour.
- L'identifiant technique (`uuid_mobile`) est un UUID généré à chaque vente.
- Le serveur refuse un numéro déjà utilisé (index unique).

## 1.8 Données (migration additive, aucune table existante modifiée)

**`convoyeur_tickets` — un ticket vendu par un convoyeur**

| Colonne | Rôle |
|---|---|
| `id_ticket` | Clé primaire |
| `numero_ticket` | Numéro imprimé (1.7), index unique |
| `uuid_mobile` | Identifiant technique de la vente, index unique |
| `ekey`, `id_compagnie` | Entreprise et compagnie |
| `id_convoyeur` | Utilisateur convoyeur |
| `id_terminal` | Terminal émetteur |
| `id_chargement` | Chargement du départ (`convoyeur_chargement`) |
| `code_progr`, `id_lgeheur` | Programme et heure du départ |
| `gare_depart` | Gare / sous-gare de départ du programme |
| `type_destination` | `escale` ou `terminus` |
| `id_destination`, `libelle_destination` | Escale de l'itinéraire ou ligne (terminus), libellé imprimé |
| `nom_client` | « PARTICULIER » par défaut |
| `prix`, `typetarif` | Prix figé au chargement, type de tarif |
| `date_depart` | Date du programme |
| `vendu_le` | Date-heure de vente sur le terminal |
| `synchronise_le` | Date-heure de réception serveur |
| `reimpressions` | Nombre de réimpressions |
| `statut` | `vendu` ou `annule` (+ `annule_par`, `annule_le`, `motif_annulation`) |
| `id_arret` | Arrêt qui couvre le ticket (vide tant que non arrêté) |

**`convoyeur_arrets` — un arrêt de compte convoyeur**

| Colonne | Rôle |
|---|---|
| `id_arret` | Clé primaire |
| `ekey`, `id_compagnie`, `id_ligne` | Entreprise, compagnie, ligne du départ |
| `gares_autorisees` | Gare(s) de validation copiées de l'affectation au moment de l'arrêt |
| `id_convoyeur`, `id_terminal`, `id_chargement`, `code_progr` | Qui, avec quel terminal, pour quel départ |
| `nb_tickets`, `montant_du` | Totaux calculés par le serveur (tickets `vendu` seulement) |
| `montant_remis` | Cumul des remises encaissées |
| `reste_du` | `montant_du − montant_remis` si positif, sinon 0 |
| `surplus` | `montant_remis − montant_du` si positif, sinon 0 |
| `arrete_le` | Date-heure de l'arrêt |
| `statut` | `en_attente`, `manquant`, `solde`, `cloture` (manquant clôturé) ou `rejete` |
| `montant_cloture`, `cloture_par`, `cloture_le`, `motif_cloture` | En cas de clôture d'un manquant |
| `rejete_par`, `rejete_le`, `motif_rejet` | En cas de rejet |
| `solde_le` | Date-heure du solde |

**`convoyeur_arret_remises` — chaque remise d'argent sur un arrêt**

| Colonne | Rôle |
|---|---|
| `id_remise`, `id_arret` | Clé, arrêt concerné |
| `montant` | Montant réellement remis |
| `type` | `initiale` ou `solde_manquant` |
| `manquant_coche` | Case « manquant » cochée par le chef (remise initiale) |
| `gare`, `chef` | Gare et chef guichet (attribution) qui encaissent |
| `remis_le` | Date-heure |
| `id_recette` | Ligne `recette` créée |

**`convoyeur_lignes` — affectation du convoyeur**

| Colonne | Rôle |
|---|---|
| `id_convoyeur`, `id_ligne` | Ligne desservie |
| `validation` | `depart`, `arrivee` ou `les_deux` |
| `actif` | Affectation active ou non |

**Autres tables**

| Table | Contenu |
|---|---|
| `mobile_terminaux` | Terminal enregistré : identifiant, numéro de série, entreprise, gare, actif, dernière synchro, dernier numéro reçu |
| `mobile_jetons` | Jetons d'accès et de renouvellement (hachés), terminal, expiration |
| `convoyeur_identifiants` | Compte (`compte_user.cpuser_id`), téléphone normalisé (index unique), mot de passe à changer (oui / non), réinitialisé par / le, échecs consécutifs, bloqué jusqu'à |
| `convoyeur_chargement` | Historique des chargements : convoyeur, départ choisi, terminal, date, prix chargés, places restantes affichées |
| `mobile_sync_journal` | Lots reçus, nombre de ventes, rejets et motifs |
| `convoyeur_journal` | Actions sensibles : rejet d'arrêt, annulation de ticket, réimpression, modification d'affectation, clôture de manquant (utilisateur, date, objet, montant, motif) |

Le rôle Convoyeur est ajouté dans `user_roles` (identifiant proposé : 22).

**Ligne `recette` créée à chaque remise** (même forme que `Utilisateurs::validerecetteesc`) : `id_genre_recet` = genre « Convoyeur », `type_recet` = « Ticket convoyeur », `idopera` = convoyeur, `nom` = nom du convoyeur, `montant_recet` = montant remis (surplus compris), `commentaire_recet` = départ, numéro d'arrêt, et « manquant X » / « surplus X » / « solde manquant » le cas échéant, `date_recet`, `compkey_recet`, `recetsgid` et `idcaisse` du chef qui encaisse, puis `operavalidchef` = chef via `validerecette_flags_validateur()`. La suite (arrêt du chef, validation caissier, arrêt de caisse) est inchangée.

## 1.9 API convoyeur

Placée dans l'application PHP (nouveau contrôleur `Api_convoyeur`) pour réutiliser les règles de prix, avec une authentification par jeton sur le modèle du Décideur. Réponses JSON (`json_api_helper`).

| Méthode | Route | Rôle |
|---|---|---|
| POST | `/api/convoyeur/login` | Téléphone + mot de passe + identifiant terminal → jetons et indicateur « mot de passe à changer » |
| POST | `/api/convoyeur/mot-de-passe` | Choix du mot de passe personnel (ancien + nouveau + confirmation). Tant qu'il n'est pas fait, toutes les autres routes répondent « mot de passe à changer » |
| POST | `/api/convoyeur/refresh` | Renouvellement du jeton |
| GET | `/api/convoyeur/statut` | État du compte : tickets non arrêtés, arrêts en attente, rejetés ou en manquant (reste dû), blocage et motif |
| GET | `/api/convoyeur/departs` | Programmes actifs du jour des lignes affectées au convoyeur |
| POST | `/api/convoyeur/depart/{code}` | Paquet hors ligne : gare de départ, escales avec `prix_escale_origine`, destination finale avec le tarif du programme, places restantes, en-tête ticket, paramètres de plafond |
| POST | `/api/convoyeur/ventes` | Lot de ventes ; réponse ticket par ticket (accepté, doublon, rejeté + motif) |
| GET | `/api/convoyeur/arret/recap` | Récapitulatif avant arrêt (nombre, total, détail par destination) |
| POST | `/api/convoyeur/arret` | Création de l'arrêt « en attente » (refusé s'il manque des ventes) ; renvoie le bon d'arrêt |

Contrôles serveur à chaque lot : jeton valide, terminal actif, programme de la gare du convoyeur, destination faisant partie du paquet chargé, prix égal au prix chargé, numéro unique, `uuid_mobile` déjà connu → réponse « doublon » sans erreur.

Point technique : `ticket_prix_depuis_programme` lit l'entreprise dans la session web. L'API devra positionner ce contexte (ou recevoir l'entreprise en paramètre) avant l'appel.

## 1.10 Application mobile

| Élément | Choix |
|---|---|
| Technologie | Flutter (comme `apps/tei_mobile`), application distincte « Rakieta Convoyeur » |
| Stockage local | SQLite chiffrée |
| Impression | Kit (SDK) du fabricant du terminal retenu |
| Mode borne | Application lancée au démarrage, sortie protégée |
| Mode réseau | Hors ligne de la fin du chargement jusqu'au bouton « Passer en ligne » |
| Distribution | APK téléchargeable comme pour le Décideur, contrôle de version au démarrage |

Écrans : connexion (téléphone + mot de passe, clavier numérique pour le téléphone), choix du mot de passe personnel, statut du compte, choix du départ, grille de vente, historique du départ, passage en ligne / synchronisation, récapitulatif et arrêt de compte.

## 1.11 Interface web à ajouter

**Chef guichet — page « Arrêts convoyeurs »** (accès depuis son tableau de bord, à côté des comptes vendeurs)

- Deux onglets : **En attente** (arrêts dont sa gare est gare de validation) et **Manquants à solder** (arrêts `manquant` avec le reste dû).
- Colonnes : convoyeur, départ (date, heure, ligne, bus), terminal, nombre de tickets, montant dû, déjà remis, reste dû.
- Détail d'un arrêt : tickets par destination, liste des tickets (numéro, destination, prix, heure), annulations, historique des remises.
- Fenêtre de validation : montant dû (lecture seule), champ **montant remis** obligatoire, case **manquant**, écart calculé en direct (manquant en rouge, surplus en vert).
  - Remis = dû : bouton « Valider ».
  - Remis > dû : surplus affiché, bouton « Valider » ; tout le montant part en recette.
  - Remis < dû : la case « manquant » doit être cochée pour valider ; le reste dû est affiché et l'arrêt passe dans l'onglet « Manquants à solder ».
- Sur un arrêt en manquant : bouton « Encaisser le solde » (montant ≤ reste dû).
- Autres actions : **Rejeter** avec motif (avant toute remise), annuler un ticket avec motif (avant toute remise).
- Historique des arrêts traités, avec filtre par période et par convoyeur.

**Administration — compte convoyeur** (écran Utilisateurs existant, `Utilisateurs::add` / `addattrb`)

- Quand le profil Convoyeur est choisi, le formulaire de compte change :
  - l'identifiant est le numéro de téléphone de la fiche, normalisé et contrôlé (unique) ; il n'y a pas de nom d'utilisateur à inventer ;
  - l'administrateur saisit un mot de passe provisoire, ou clique « Générer » (affiché une seule fois, à remettre au convoyeur) ;
  - le compte est créé avec « mot de passe à changer » ;
  - techniquement, `compte_user.username` (obligatoire et unique) reçoit le téléphone normalisé, ce qui garde le contrôle d'unicité existant (`username_taken`).
- Si le téléphone de la fiche est modifié, l'identifiant de connexion suit, après contrôle d'unicité.
- Sur la fiche d'un convoyeur : bouton **Réinitialiser le mot de passe** (nouveau provisoire, déconnexion du terminal, journal), indication « mot de passe à changer » / « mot de passe personnel défini », date de dernière connexion, déblocage manuel après 5 échecs.

**Administration — affectation des convoyeurs**

- Fiche du compte convoyeur : lignes desservies (ajout / retrait) et, pour chaque ligne, gare de validation : départ, arrivée ou les deux.
- Une modification ne s'applique qu'aux arrêts créés ensuite (les arrêts existants gardent leurs gares autorisées).

**Administration — paramètres convoyeur**

- Plafond hors ligne : nombre de tickets (défaut 300) et durée en heures (défaut 24).
- Utilisateurs autorisés à clôturer un manquant (en plus de l'administrateur), en attendant le lot 2 ; chaque ajout ou retrait est journalisé.

**États (`Rapport.php`, avec export)**

- **Recettes convoyeur** : par convoyeur et par période, tickets vendus par départ et par destination, montant, statut de l'arrêt.
- **Versements convoyeur** : remises par arrêt (date, gare, chef, montant, référence recette), montant dû, total remis, manquants en cours (reste dû), surplus, arrêts en attente ou rejetés, totaux sur la période.
- **Manquants convoyeurs** : restes dus non soldés, par convoyeur, avec ancienneté ; manquants clôturés dans une section séparée (montant, date, auteur, motif).

**Clôture d'un manquant** (administrateur, ou utilisateur ayant la permission)

- Bouton « Clôturer le manquant » sur un arrêt `manquant`, visible seulement pour ces utilisateurs.
- Fenêtre : reste dû (lecture seule), motif obligatoire (liste : perte, retenue sur salaire, autre + texte libre), confirmation.
- Consultation du journal convoyeur avec filtre par action, convoyeur et période.
- Accès : chef guichet (sa gare), caissier, chef de gare, comptable, superviseur, administrateur. Liens ajoutés dans les pages caisse existantes (`_caisse/indexcompte.php`, `_caisse/comptecaissier.php`) à côté de `Rapport/recettetris` et `Rapport/verse`.

**Administration et suivi**

- Paramètres → Terminaux mobiles : enregistrement, activation, dernière synchro, ventes en attente.
- Suivi des départs chargés (qui, quel programme, quand, nombre de tickets).
- Alertes chef : trous de numérotation, arrêt non fait 24 h après le chargement (délai modifiable dans les paramètres convoyeur).

## 1.12 Critères d'acceptation

- Un convoyeur ne peut pas ouvrir le web.
- Création d'un convoyeur avec un téléphone déjà utilisé par un autre convoyeur : refusée.
- Première connexion avec le téléphone et le mot de passe provisoire : seul l'écran « Choisir mon mot de passe » est accessible ; après le changement, le provisoire ne fonctionne plus et le nouveau fonctionne.
- Réinitialisation par l'administrateur : le terminal connecté est déconnecté, l'ancien mot de passe ne fonctionne plus, le convoyeur doit de nouveau choisir son mot de passe ; l'action figure au journal.
- 5 mots de passe erronés : connexion bloquée 15 minutes, échecs visibles au journal.
- Avec le réseau coupé après chargement : 50 ventes consécutives, 50 tickets 57x40 lisibles au nom de PARTICULIER, aucune perte après redémarrage du terminal.
- Au passage en ligne : les 50 ventes apparaissent une seule fois dans `convoyeur_tickets` ; aucune ligne n'est créée dans `passager` ni `escalclients`.
- Renvoyer deux fois le même lot ne crée aucun doublon.
- Plafond : au 300e ticket, ou 24 h après le chargement, le terminal refuse la vente suivante et demande de passer en ligne ; avertissement affiché à 270 tickets ou à 21 h 36.
- Pendant le trajet, même avec du réseau, aucune donnée n'est envoyée tant que le convoyeur n'a pas appuyé sur « Passer en ligne ».
- Arrêt refusé tant qu'une vente n'est pas synchronisée ; une fois fait, il apparaît « en attente » chez le chef guichet avec le bon total.
- L'arrêt n'est visible que chez les chefs guichet des gares de validation choisies pour la ligne (départ, arrivée ou les deux).
- Remise égale au dû : une ligne `recette` de genre « Convoyeur » est créée et apparaît dans le compte du chef, puis chez le caissier après l'arrêt du chef ; l'arrêt est soldé.
- Arrêt de 50 000, remis 52 000 : recette de 52 000, surplus 2 000 visible dans les états.
- Arrêt de 50 000, remis 45 000 sans cocher « manquant » : validation refusée. Avec la case cochée : recette de 45 000, reste dû 5 000, convoyeur bloqué au chargement suivant. Encaissement de 5 000 (possible dans l'autre gare si « les deux ») : seconde recette, arrêt soldé, blocage levé.
- Rejet : le motif est visible sur le terminal, le convoyeur refait l'arrêt.
- Convoyeur affecté à la ligne A → B seulement : la liste ne propose que les programmes partant de A ; aucun départ de B ni d'une escale.
- Clôture d'un manquant de 5 000 par un utilisateur autorisé : refusée sans motif ; avec motif, arrêt `cloture`, aucune recette créée, blocage levé, ligne au journal, manquant visible dans la section « clôturés » de l'état. Un utilisateur sans la permission ne voit pas le bouton et l'URL directe est refusée.
- Tant que l'arrêt précédent n'est pas fait, aucun nouveau départ ne peut être chargé.
- Les états Recettes et Versements convoyeur donnent les mêmes totaux que les remises enregistrées.

## 1.13 Étapes et durées (estimation)

| Étape | Contenu | Durée |
|---|---|---|
| 0 | Achat d'un terminal de test, maquette et impression 57x40, réponses aux questions ouvertes | 1 semaine |
| 1 | Rôle, migration SQL, API, synchronisation, arrêt de compte | 2 à 3 semaines |
| 2 | Application mobile | 3 à 4 semaines |
| 3 | Compte convoyeur (téléphone, mot de passe provisoire, réinitialisation), affectation des lignes, page chef guichet (arrêts, montant remis, manquants, clôture), états recettes / versements / manquants, paramètres, terminaux, alertes | 2 à 3 semaines |
| 4 | Pilote sur une ligne avec 2 ou 3 convoyeurs, puis généralisation | 2 semaines |

---

# LOT 2 — Permissions par utilisateur sur tout le logiciel

## 2.1 Objectif

Pouvoir accorder ou retirer, profil par profil et utilisateur par utilisateur, chaque action du logiciel (voir, créer, modifier, supprimer et actions métier), sur un périmètre donné.

## 2.2 Constat

- Les droits sont écrits en dur : environ 333 tests `userole === 'X'` dans 70 fichiers.
- `menu_bouton` / `Menus` est une simple liste de liens, sans notion d'action.
- Environ 55 contrôleurs et 248 routes à couvrir.

## 2.3 Périmètre

Profils existants (`user_roles`, base staging au 27/12/2026, nombre d'affectations dans `attributions_role`) :

| N° | Libellé en base | Nom d'usage | Affectations | Lot 2 |
|---|---|---|---|---|
| 1 | Administrateur | Administrateur | 36 | Accès complet, non modifiable |
| 2 | Superviseur | Superviseur | 37 | Inclus |
| 3 | Agentdappel | Agent d'appel | 7 | Inclus |
| 4 | Caisse | Caissier | 20 | Inclus |
| 5 | ChefGuichet | Chef guichet | 75 | Inclus |
| 6 | Vente | Vendeur guichet | 172 | Inclus |
| 7 | Comptable | Comptable | 20 | Inclus |
| 8 | Chefdegare | Chef de gare | 2 | Inclus |
| 9 | Superviseurcourrier | Superviseur courrier | 10 | Inclus |
| 10 | Ventemobile | Vente mobile (profil web vendeur, ne pas confondre avec le convoyeur) | 6 | Inclus |
| 11 | Ressourcehumaine | Ressources humaines | 0 | Inclus |
| 12 | Agentbagage | Agent bagage | 42 | Inclus |
| 13 | Superviseuragence | Superviseur d'agence | 10 | Inclus |
| 14 | Superviseursite | Superviseur de site | 10 | Inclus |
| 15 | Aideprogrammeur | Aide programmeur | 0 | Inclus |
| 16 | Aidechefguichet | Aide chef guichet | 0 | Inclus |
| 17 | Venteescal | Vente escale | 13 | **Exclu** (droits fixes) |
| 18 | Adjointcaisse | Caissier adjoint | 12 | Inclus |
| 19 | Tableaudebord | Tableau de bord | 0 | Inclus |
| 20 | Livraison | Livraison | 0 | Inclus |
| 21 | Decideur | Décideur (mobile seul) | 1 | Hors web, non concerné |
| 22 | Convoyeur (à créer) | Convoyeur (mobile seul) | — | **Exclu** (droits fixes) |

- Les profils sans affectation (11, 15, 16, 19, 20) sont gardés dans le catalogue avec les droits que le code leur donne aujourd'hui.
- **Administrateur** : accès complet permanent, non modifiable, pour éviter tout blocage.

## 2.4 Catalogue des actions

| Type | Actions |
|---|---|
| Base | `voir`, `creer`, `modifier`, `supprimer` (ou retirer) |
| Métier | `valider`, `rejeter`, `arreter_compte`, `imprimer`, `reimprimer`, `exporter`, `declarer`, `approuver`, `cloturer_manquant` |

Seules les actions qui ont un sens pour un module y sont proposées.

## 2.5 Catalogue des modules (première version)

| Domaine | Modules |
|---|---|
| Vente | Vente guichet, Réservations, Confirmations, Reprogrammation, Retours, Réimpression, Cartes voyage, Fidélité, Bons militaires |
| Escale | Ventes escale (pilotage côté chef), Historique escale |
| Convoyeur | Arrêts convoyeurs (voir, valider, encaisser un solde, rejeter, annuler un ticket), Affectation des convoyeurs, Terminaux mobiles, Suivi des chargements |
| Bagages et courriers | Bagages, Bagages escale, Courriers, Courriers escale |
| Caisse | Recettes, Dépenses, Dépôts, Versements, Caisses, Comptes caisse |
| Contrôle | Arrêts de compte, Validations, Corbeille, Rapport arrêt de compte, Rapport modification ticket |
| États | États et rapports, États convoyeur (recettes, versements), Déclarations (hub Déclarer), RECAP EX, Exports |
| Paramétrage | Entreprises, Compagnies, Gares, Sous-gares, Lignes, Heures, Tarifs, Programmes, Bus, Personnels, Utilisateurs, Rôles, Villes, Banques, Paramètres (lettres, restrictions, sièges), Archives annuelles |

Le catalogue est stocké en base et peut être complété sans développement.

## 2.6 Niveaux de droits

1. **Profil** : droits par défaut, initialisés à l'identique du comportement actuel.
2. **Utilisateur** : exceptions (droit ajouté ou retiré) qui priment sur le profil.
3. **Périmètre** : en V1, le droit s'applique dans la gare de l'affectation de l'utilisateur (comme aujourd'hui). En V2 : choix d'une sous-gare, d'une compagnie ou de plusieurs gares. La colonne périmètre est créée dès la V1 pour éviter une migration lourde ensuite.

Ordre d'évaluation : Administrateur → exception utilisateur → droit du profil → refusé.

## 2.7 Permissions et règles de circuit

Une permission dit **si** un utilisateur peut faire une action sur un module. Les règles de circuit disent **sur quelle ligne** et restent dans le code. Exemples :

- La caissière ne modifie que les recettes qu'elle a saisies (`saisie_recette_modifiable`).
- Une ligne arrêtée ou validée en comptabilité n'est plus modifiable.
- La garde d'arrêt de compte bloque la vente quel que soit le droit.

Les deux contrôles s'additionnent : il faut la permission **et** satisfaire la règle.

## 2.8 Données

| Table | Contenu |
|---|---|
| `perm_module` | Code, libellé, domaine, ordre |
| `perm_action` | Code, libellé |
| `perm_module_action` | Actions disponibles par module |
| `perm_profil` | Profil × module × action → autorisé |
| `perm_utilisateur` | Attribution (`roleattribut`) × module × action → ajouté / retiré, périmètre optionnel |
| `perm_route` | Route ou méthode de contrôleur → module + action |
| `perm_journal` | Qui a changé quel droit, quand, ancienne et nouvelle valeur |

## 2.9 Fonctionnement technique

- Fonction unique `can($module, $action, $perimetre = null)`, droits chargés en session à la connexion et rechargés après modification.
- **Contrôle central** dans `MY_Controller` : chaque requête est comparée à `perm_route`. Refus → page « accès refusé » et entrée dans le journal.
- Menus et boutons affichés selon `can()`.
- Les tests `userole === 'X'` existants sont remplacés progressivement par `can()`.

## 2.10 Écran Paramètres → Permissions

- **Onglet Profils** : grille module × action, cases à cocher, bouton « réinitialiser aux droits d'origine ».
- **Onglet Utilisateurs** : recherche d'un utilisateur, affichage des droits hérités du profil et des exceptions (couleurs distinctes), choix du périmètre.
- **Onglet Journal** : historique des changements.
- Profils Convoyeur, Vente escale et Administrateur affichés en lecture seule.

## 2.11 Migration sans casse

| Phase | Contenu | Effet visible |
|---|---|---|
| A | Tables, catalogue, droits des profils = comportement actuel | Aucun |
| B | Écran Permissions, journal | Les administrateurs peuvent consulter |
| C | Contrôle central des routes (`perm_route`), en mode « observation » d'abord (journalise sans bloquer), puis en mode « blocage » | Pages refusées si droit retiré |
| D | Menus et boutons pilotés par `can()` | Boutons masqués |
| E | Remplacement des tests codés en dur, module par module, avec test de chaque circuit | Exceptions utilisateur effectives partout |

## 2.12 Critères d'acceptation

- Après la phase A, aucun utilisateur ne voit de différence.
- Retirer « Recettes / modifier » à un caissier : le crayon disparaît et l'URL directe est refusée.
- Ajouter « États / exporter » à un seul utilisateur : lui seul voit l'export.
- Un administrateur ne peut pas se retirer l'accès à l'écran Permissions.
- Chaque changement de droit apparaît dans le journal.
- Les profils Convoyeur et Vente escale ne sont pas modifiables.

## 2.13 Étapes et durées (estimation)

| Phase | Durée |
|---|---|
| A + B | 1 à 2 semaines |
| C | 1 à 2 semaines (dont observation en production) |
| D | 1 semaine |
| E | 3 à 4 semaines, livrées par domaine (Caisse, Vente, États, Paramétrage) |

---

# 3. Questions

**Tranchées**

| N° | Décision |
|---|---|
| Q1 | Départ choisi par le convoyeur parmi les programmes du jour (précisé par Q12 : lignes affectées, gare de départ de la ligne) |
| Q2 | Ventes gare de départ du programme → escales de l'itinéraire et destination finale, prix en base |
| Q5 | L'arrêt convoyeur est validé par le chef guichet (et non directement par le caissier), puis suit le circuit chef → caissier |
| Q8 | Table dédiée `convoyeur_tickets`, client « PARTICULIER », arrêt à l'arrivée après retour en ligne, page de validation chef guichet, états recettes et versements convoyeur |
| Q9 | Aucun blocage quand le bus est plein ; places restantes affichées au chargement, à titre indicatif |
| Q10 | Gare(s) de validation choisies à l'affectation du convoyeur, ligne par ligne : départ, arrivée ou les deux |
| Q11 | Montant remis saisi par le chef ; manquant coché → recette partielle, reste en attente et blocage jusqu'au solde ; surplus → tout en recette |
| Q12 | Départs chargeables uniquement depuis la gare de départ des lignes affectées |
| Q13 | Clôture d'un manquant par l'administrateur ou un utilisateur autorisé, motif obligatoire, journal, visible dans les états |
| Q3 | Plafond : 300 tickets ou 24 h, modifiable par l'administrateur |
| Q4 | Compagnie : même règle que guichet / vente escale sur le même programme |
| Q7 | Périmètre V1 = gare de l'affectation ; sous-gare, compagnie, gares multiples en V2 |
| Q14 | Avant le lot 2 : administrateur + liste d'utilisateurs autorisés dans les paramètres convoyeur |
| Envoi en route | Hors ligne strict jusqu'à « Passer en ligne » |
| Q6 | Liste des 21 profils relevée en base (voir 2.3) ; le Convoyeur sera le profil 22 |

**Ouvertes**

| N° | Question | Proposition |
|---|---|---|
| — | Aucune question ouverte. | — |

# 4. Risques

| Risque | Mesure |
|---|---|
| Terminal perdu, cassé ou volé avant le retour en ligne | Risque accepté (hors ligne strict) : les ventes du trajet sont perdues et le montant dû ne peut pas être calculé. Mesures : plafond 300 tickets / 24 h, sauvegarde locale chiffrée (récupérable si le terminal est seulement en panne), alerte chef si aucun arrêt 24 h après le chargement, trous de numérotation détectés au retour |
| Doublons à la synchronisation | Index uniques `uuid_mobile` et `numero_ticket`, réponse « doublon » idempotente |
| Arrêt convoyeur jamais fait, jamais validé ou manquant jamais soldé | Blocage du chargement suivant (RG-C10), alertes chef, états « en attente » et « manquants » |
| Écart de caisse mal saisi par le chef | Écart calculé et affiché avant validation, case « manquant » obligatoire, chaque remise tracée avec sa recette |
| Rupture d'un circuit caisse lors du lot 2 | Mode observation, droits initiaux identiques, migration domaine par domaine |
| Mauvaise lisibilité du ticket 57x40 | Validation sur le terminal réel à l'étape 0 |
| Blocage d'un administrateur | Accès complet non retirable |
