# CHANGELOG MODULE SUBVENTIONS POUR [DOLIBARR ERP CRM](https://www.dolibarr.org)
## 1.3.1-fdr.6 (copie Le feu du renard, 2026-11-29)

**En clair** : chaque demande garde la trace de son dépôt : la **date de dépôt** (remplie toute seule au passage « Déposée », ou donnée pour une demande déposée plus tôt), le **numéro du dossier** chez le financeur, le **moyen de dépôt** (plateforme, e-mail, courrier) et la **date de réponse attendue**. L'accueil liste les demandes **déposées, en attente de réponse**, la réponse la plus proche d'abord ; l'onglet Financements d'un projet montre la date de dépôt et le numéro de chaque demande. Une subvention déjà arrivée en banque se rattache à son écriture bancaire, sans rien écrire en banque ; supprimer ce versement garde l'écriture.

- ADD `llx_subventions_subvention` : `date_depot`, `ref_financeur`, `canal_depot`, `date_reponse_attendue` (ajoutées par `addMissingColumns()` à la réactivation). `validate()` (dépôt) remplit `date_depot` s'il est vide.
- ADD API : les quatre champs en lecture et en écriture ; `POST subsidies/{id}/deposit` prend une `date` facultative ; `POST fundings/{id}/received` (`bank_line`, `amount` facultatif) enregistre le versement d'un financement accordé à partir d'une écriture bancaire existante (crédit, pas encore reliée à un versement), droit `paiement/write`.
- ADD `llx_subventions_paiement.bank_external` : 1 quand l'écriture bancaire existait avant le versement ; `update()` ne la réécrit pas et `delete()` ne la supprime pas (ni son paiement divers).
- ADD accueil : bloc « Déposées, en attente de réponse » ; onglet Financements du projet : colonnes date de dépôt et numéro du dossier.
- Test `test/fdr/depot_test.php` (25 vérifications), ajouté à `run.sh`.

## 1.3.1-fdr.5 (copie Le feu du renard, 2026-11-28)

**En clair** : la réponse « non » à « Ouvert aux associations » d'un dispositif est gardée (elle était effacée à l'enregistrement).

- FIX `association_eligible` : `notnull` passe de -1 à 0 (avec -1, Dolibarr enregistre 0 comme NULL) ; une veille relue ne croit plus le champ vide. Test ajouté dans `dispositif_test.php`.

## 1.3.1-fdr.4 (copie Le feu du renard, 2026-11-28)

**En clair** : un **catalogue des dispositifs de financement** (appels à projets, aides, programmes de fondations, prêts, plateformes) : chacun a son état de veille (nouveau, à étudier, retenu, écarté, clos), sa **revue par projet** (pertinence, raisons, montant possible, décision) et, d'un clic, la **demande** qu'on en tire pour un projet. Un onglet **Financements** sur la fiche d'un projet montre les dispositifs qui peuvent le financer et ses demandes ; le tableau de bord liste les dispositifs à étudier et les dates limites des 60 prochains jours.

- ADD objet `Dispositif` (`class/dispositif.class.php`, tables `llx_subventions_dispositif` et `llx_subventions_dispositif_projet`), fiche `dispositif_card.php`, liste `dispositif_list.php`, menus « Dispositifs », droits `subventions/dispositif` (lire, écrire, supprimer : 17332131 à 17332133).
- ADD revue par projet (une par projet, remplacée ; « revu par » une personne ou l'assistant) ; « Créer la demande » : une subvention repérée liée au dispositif (`fk_dispositif`, colonne ajoutée à l'activation), avec sa date limite et, si le financeur et sa sorte sont connus, un financement brouillon du montant de la revue ; le dispositif passe « retenu ».
- ADD import par une source (`importFromSource()`, clé unique source + identifiant) : un nouveau dispositif arrive « nouveau » ; relu, il ne reçoit que ses champs vides, sa date limite, sa prochaine session et sa date de vérification ; écarté ou clos, il n'est plus touché. Le travail de l'équipe n'est jamais défait.
- ADD onglet « Financements » du projet (`tabs/project_financements.php`), blocs « Dispositifs à étudier » et « Dates limites à venir » du tableau de bord.
- ADD API : `GET/POST dispositifs`, `POST dispositifs/import`, `GET/PUT/DELETE dispositifs/{id}`, `POST dispositifs/{id}/watch` (study, retained, closed), `/setaside` (motif), `POST dispositifs/{id}/reviews`, `DELETE dispositifs/{id}/reviews/{project}`, `POST dispositifs/{id}/subsidies`.
- Les écrans du dispositif contrôlent toujours les droits (le gabarit de ModuleBuilder les coupait par défaut).
- Libellés en français et en anglais (l'anglais en attendant pour l'allemand, l'espagnol et l'italien) ; test `test/fdr/dispositif_test.php`.

## 1.3.1-fdr.3 (copie Le feu du renard, 2026-11-28)

**En clair** : une API REST permet à un autre outil (un site, l'assistant, une veille) de lire et de saisir les subventions : repérer un appel, préparer et déposer une demande, ajouter ses financements, enregistrer l'accord ou le refus, la répartir sur les projets. Les versements restent saisis à l'écran (ils touchent la banque).

- ADD API REST `/api/index.php/subventions/…` (`class/api_subventions.class.php`) ; chaque écriture passe par les classes du module, les totaux et l'état se recalculent comme à l'écran :
  - `GET subsidies` (filtres `status`, `project`, `sqlfilters`, tri, pages), `GET subsidies/{id}` (avec financements, répartitions et versements, selon les droits), `POST subsidies` (`initial_status` 10 pour une repérée ; porteur par défaut), `PUT subsidies/{id}` (pas l'état ; refusé une fois clôturée ou archivée), `DELETE subsidies/{id}` (refusé après un versement) ;
  - `POST subsidies/{id}/prepare`, `/spot`, `/deposit`, `/setaside` ;
  - `POST fundings` (sorte de financeur par son code, `SF_REG`…), `GET fundings/{id}`, `POST fundings/{id}/deposit`, `/grant` (date et montant accordé), `/refuse` (date) ;
  - `POST subsidies/{id}/allocations`, `DELETE subsidies/{id}/allocations/{share}` ;
  - `GET funders` (sortes de financeurs).
  Droits : ceux des écrans (`subventions/subvention`, `financement`, `paiement` : lire, écrire, supprimer). Dates en `AAAA-MM-JJ`. Erreurs : 400 valeur refusée, 403 droit manquant, 404 introuvable, 409 action impossible dans cet état.
- Tests : `test/fdr/api_test.php` (dans le processus, transaction annulée), `test/fdr/static_test.php` (traductions, télémétrie, colonne), `test/fdr/run.sh` pour tout lancer ; tests de fdr.1 et fdr.2 complétés (tous les états de la vue d'ensemble, transitions interdites, statut inchangé après un refus, sorte de financeur lue par son code).
- Décisions : une subvention écartée se rouvre en brouillon (bouton « Rouvrir » du module d'origine) ; une date limite passée reste permise (elle s'affiche en rouge) ; sans porteur par défaut, le porteur est obligatoire (formulaire et API) ; préparer, remettre en repérée et écarter demandent le droit de modifier une subvention.

## 1.3.1-fdr.2 (copie Le feu du renard, 2026-11-28)

**En clair** : une subvention peut être **repérée** avant qu'on en prépare la demande (« Préparer la demande », « Écarter »), avec sa **date limite de dépôt** ; le tableau de bord liste les subventions repérées, la date la plus proche d'abord ; le **porteur** des demandes (en général la structure elle-même) se règle une fois et se propose à chaque création.

- ADD état « Repérée » (`Subvention::STATUS_SPOTTED`, 10) : choisi à la création (champ « Étape » du formulaire, propriété `initial_status`), puis `prepare()` (brouillon) ou « Écarter » (annulée) ; `spot()` remet un brouillon en repérée ; un dépôt (`validate()`) est refusé tant que la demande n'est pas préparée ; `majstatut()` ne recalcule pas l'état d'une repérée. Déclencheurs `SUBVENTION_SPOT`, `SUBVENTION_PREPARE`.
- ADD champ « Date limite de dépôt » (`date_limite_depot`), colonne ajoutée à l'activation (`addMissingColumns()`).
- ADD réglage « Porteur par défaut » (`SUBVENTIONS_DEFAULT_SOCID`) : prérempli dans le formulaire, pris par `create()` quand aucun porteur n'est donné (utile à une future API).
- ADD bloc « Subventions repérées » du tableau de bord, trié par date limite (en rouge une fois passée).
- CHANGE le ping de télémétrie envoyé à disqutons.fr à l'activation (nom du module, versions, empreinte du dossier de données) est coupé, sauf si `SUBVENTIONS_TELEMETRY` vaut 1.
- Traductions dans les cinq langues ; test `test/fdr/spotted_test.php`.

## 1.3.1-fdr.1 (copie Le feu du renard, 2026-11-28)

**En clair** : la vue d'ensemble d'un projet ne compte plus une subvention qui n'est pas encore accordée ; les montants d'une subvention se calculent dès l'activation du module, sans avoir à enregistrer ses réglages.

- Base : la branche `main` de disQutons au commit 0a85cd0 (après la 1.3.1 : correctif des totaux quand les réglages n'ont jamais été enregistrés, paiements liés à leur subvention et à leur financement (#63), libellés des comptes bancaires, traductions).
- FIX vue d'ensemble du projet : la part d'une subvention sur un projet (`SubventionProject`, lue par `projet/element.php`) ne compte dans les recettes du projet qu'une fois la subvention accordée, financée, au bilan déposé ou clôturée ; brouillon, déposée, refusée, archivée ou annulée, elle compte 0 (le montant réparti reste affiché sur la subvention).
- Test de non-régression `test/fdr/overview_test.php` (dans une transaction annulée).

## 1.3.1
- FIX #33 Modèles de numérotation standards activés par défaut et codes raccourcis (SUB, FIN et PAI), masques de numérotation préremplis dès l'activation du module
- FIX #34 Noms explicites des fichiers d'import et d'export, et exemples de valeurs restaurés pour les financements et les paiements
- FIX Import : numérotation automatique (auto), clés des profils financement et paiement, statuts acceptés, format de la date de paiement et date de création obligatoire
- FIX Ajout automatique à l'activation des colonnes manquantes, qui ne se déclenchait jamais
- FIX Erreur SQL dans les statistiques par financeurs lorsque la date choisie appartient à la subvention
- FIX Décalage des colonnes à la modification du dictionnaire des financeurs
- FIX #50 Correction de la liste des champs éditables du dictionnaire des financeurs
- FIX #56 Affichage des infobulles d'en-tête du dictionnaire des financeurs
- FIX #46 Suppression des appels à la fonction inexistante dol_delcache() dans les triggers
- FIX #54 Traduction des modes de règlement dans la fiche et la liste des paiements via le sélecteur natif Dolibarr
- FIX #13 Harmonisation et enrichissement des infobulles d'aide (tooltips) sur les subventions, financements et paiements en français et en anglais
- FIX #53 #51 Utilisation de PaymentVarious pour le transfert comptable des paiements sans tiers auxiliaire, évitant l'erreur de tiers inconnu et la duplication du crédit 441x, et nettoyage des colonnes/méthodes obsolètes
- ADD Choix, par type de financeur, d'utiliser ou non le compte auxiliaire du tiers lors du transfert en comptabilité
- ADD Traduction complète en allemand (de_DE) reprenant et complétant la PR #32
- FIX Synchronisation et complétion à 100 % des 5 fichiers de langue (fr_FR, en_US, de_DE, es_ES et it_IT) à parité stricte (378 clés chacun) et remplacement des derniers libellés français codés en dur dans les classes, menus, exports/imports, statistiques, PDF et dictionnaire des financeurs

https://github.com/disQutons/dolibarr_module_subventions/releases/tag/v1.3.1

## 1.3
- ADD #2 Support multi-projets : ventilation d'une subvention sur plusieurs projets distincts
- ADD #10 Répartition pluriannuelle : ventilation par exercice budgétaire et calcul automatique « Prorata temporis » selon la durée en mois
- ADD Affichage détaillé des ventilations (Année, Nombre de mois, montants et total) dans la vue d'ensemble du projet
- ADD Refonte des statuts des financements : Brouillon (0), Déposé (1), Accordé (2), Refusé (3)
- ADD Dialogue de confirmation lors du passage à Accordé (saisie de la date d'engagement et du montant accordé)
- ADD Dialogue de confirmation lors du passage à Refusé (saisie de la date de notification)
- ADD Éligibilité directe des financements accordés dans le journal de transfert des OD
- ADD Masquage des champs « Comptabilisé » et « Date d'engagement » lors de la création d'un financement ou paiement
- ADD Nouveaux boutons de transition de statut (Déposer, Accorder, Refuser, Rouvrir / Remettre en déposé)
- DEL Suppression des fonctions et boutons d'annulation de comptabilisation (unbookkeep)
- ADD Intégration comptable complète : passage par le journal de transfert comptable (accountancy_transfer_journal) selon les journaux par défaut configurés
- ADD Prise en charge des comptes de créance (441x) et produits (74xx) dans le dictionnaire des financeurs
- ADD Paramétrage de la comptabilité avancée (activation, journal OD, journal de paiement/banque, comptes par défaut)
- ADD Sélecteur de journal pour les paiements de subventions (banque/trésorerie)
- ADD Écriture comptable de paiement de subvention (Débit 512x / Crédit 441x) dans le journal de banque
- ADD Liens et boutons d'action vers le journal de transfert comptable et le Grand Livre sur les fiches et listes
- ADD Enregistrement des paiements avec sélection du compte bancaire Dolibarr et du mode de règlement
- ADD Génération automatique des écritures bancaires (llx_bank) lors des encaissements
- ADD Indicateurs d'état comptable synchronisés avec le Grand Livre sur les fiches et listes
- ADD Script de migration SQL 1.2.0-1.3.0 et auto-migration au chargement du module
- ADD Traductions complètes (fr_FR, en_US)
- FIX Correction de l'erreur fatale de redéclaration de subventionsAdminPrepareHead() sur les onglets d'administration
- FIX Enregistrement automatique des événements dans l'Agenda Dolibarr (création, modification, transitions de statuts subventions/financements/paiements) et déclaration des triggers dans llx_c_action_trigger
- ADD Déclencheurs d'actions (triggers) et enregistrement Agenda pour la ventilation d'une subvention sur les projets (création, modification, suppression, répartition automatique)

## 1.2 Merci @romainmp
- FIX #26 Traductions manquantes
- FIX #28 Status des subventions lorsque montant demandé est à 0
- FIX #27 Correction statistiques par financeur
- FIX #25 Corrections Warnings & Deprecated (#23)

https://github.com/disQutons/dolibarr_module_subventions/releases/tag/v1.2

## 1.1
- FIX #15 Accès aux projets
- FIX #8 Problème multi-compagnie
- FIX #16 Erreur de lien
- ADD #7 Tab for funding sources
- ADD #3 Payment list dependent on subsidy

https://github.com/disQutons/dolibarr_module_subventions/releases/tag/v1.1

## 1.0

- Gestion des subventions, demandes de financements, financeurs et paiements
- Possibilité d'ajouter des documents : demande, notification, convention, bilan, etc.
- Suivi des différents statuts : non déposé, déposé, accepté, refusé, financé, bilan déposé

- Statistiques par année, financeurs et groupe de financeurs
- [Module Projets]  Possibilité d'ajouter les subventions à la vue d'ensemble
- [Module Tiers] Ajout d'un onglet au sein de la fiche tiers des projets
