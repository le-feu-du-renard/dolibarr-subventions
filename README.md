# Suivi des subventions pour [DOLIBARR ERP & CRM](https://www.dolibarr.org)

<img width="250" height="250" alt="Logo Dolibarr module subvention" src="https://github.com/user-attachments/assets/833292e2-8cc1-4730-86e0-45175a5fffb8" />

## Cette copie (Le feu du renard)

Copie (fork) du module de [disQutons](https://github.com/disQutons/dolibarr_module_subventions), tenue par Le feu du renard pour Les Ateliers d'Armorique et d'autres structures, sous la même licence GPLv3. Elle garde l'**identité du module** (nom `subventions`, numéro 173321, tables `llx_subventions_*`, droits) : une base passe de l'une à l'autre, et on reprend leurs correctifs par une fusion.

- **Dépôt d'origine** : remote `amont` (`git fetch amont && git merge amont/main`). Nos changements restent petits et, autant que possible, dans des fichiers à part, pour que la fusion reste simple.
- **Versions** : leur numéro, suivi de `-fdr.N` (`1.3.1-fdr.1`), étiquette `v1.3.1-fdr.1` ; un projet épingle l'étiquette dans son `modules.lock`. Le journal est `ChangeLog.md`, nos versions en tête avec une ligne « En clair ».
- **Tests** : `test/fdr/run.sh <conteneur> [options de docker]` lance `test/fdr/*_test.php` dans un Dolibarr où les modules Subventions et API sont activés (jamais une production) ; tout est écrit dans des transactions annulées.
- **API REST** : `/api/index.php/subventions/…` (subventions, actions, financements, répartitions, sortes de financeurs), décrite dans `ChangeLog.md` (1.3.1-fdr.3) et dans l'explorateur de l'API de Dolibarr.
- **Ce que la copie change** : voir `ChangeLog.md` (état « Repérée », date limite de dépôt, porteur par défaut, vue d'ensemble du projet qui ne compte que l'accordé, télémétrie coupée, API REST, catalogue des dispositifs et revue par projet). Prévu : la veille automatique (Aides-territoires) et la lecture des demandes par le prévisionnel (module `fdrforecast`).
- **Télémétrie** : le module d'origine envoie un ping à disqutons.fr à chaque activation ; cette copie ne l'envoie que si `SUBVENTIONS_TELEMETRY` vaut 1.

## Caractéristiques
Module permettant de suivre les demandes de subventions :
- Suivi des subventions, demandes de financements, financeurs et paiements
- Possibilité d'ajouter des documents : demande, notification, convention, bilan, etc.
- Suivi des différents statuts : non déposé, déposé, accepté, refusé, financé, bilan déposé

- Statistiques par année, financeurs et groupe de financeurs
- [Module Projets]  Possibilité d'ajouter les subventions à la vue d'ensemble
- [Module Comptabilité] Engagement (OD : Débit 441 / Crédit 74x) et encaissement bancaire (Banque 512 / Crédit 441) dans Dolibarr

## Installation
Vous pouvez copier ces fichiers, directement dans le dossier custom/subventions de votre Dolibarr. Vous aurez ainsi la version la plus à jour.
Vous pouvez également télécharger la dernière release disponible sur [Dolistore](https://www.dolistore.com/product.php?id=2594&)

## Captures d'écrans
<img width="341" height="145" alt="Module subvention" src="https://github.com/user-attachments/assets/d9a7cb72-39bd-4482-b859-14e167831b1f" />
<img width="341" height="145" alt="Liste subventions" src="https://github.com/user-attachments/assets/c8918b39-b352-4462-8e9f-726eed267d9d" />
<img width="341" height="145" alt="Stats par année" src="https://github.com/user-attachments/assets/24187851-3448-401e-ba87-0861ce4bbb86" />
<img width="341" height="145" alt="Stats par financeur" src="https://github.com/user-attachments/assets/624f4761-3eb7-4abf-a87d-006c5fa5a2bb" />


## Nous soutenir
Nous avons consacré du temps bénévole pour créer un module utile à tous. Si vous souhaitez soutenir notre association et nous aider à développer de nouveaux modules, n’hésitez pas à nous encourager :
[Faire un don à l'association disQutons](https://disqutons.fr/url/don)


## Traductions/Translations
Les traductions peuvent être effectuées manuellement en éditant des fichiers dans les répertoires de modules sous `lang`.
Translations can be completed manually by editing files in the module directories under `langs`.


## Améliorer le module
Si vous souhaitez participer à l'amélioration de ce module, n'hésitez pas à rejoindre le [projet sur GitHub](https://github.com/disQutons/dolibarr_module_subventions)

En cas de bug ou si vous avez des propositions d'amélioration, n'hésitez pas à [créer une nouvelle issue](https://github.com/disQutons/dolibarr_module_subventions/issues)


## Licences
Le module est sous la licence [GPLv3 (GNU/GPL v3)](https://github.com/disQutons/dolibarr_module_subventions?tab=GPL-3.0-1-ov-file).
