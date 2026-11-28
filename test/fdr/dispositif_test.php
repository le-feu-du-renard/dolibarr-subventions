<?php
/*
 * Test of the catalogue of funding schemes of the fork le-feu-du-renard
 * (1.3.1-fdr.4), through the REST API called in process: manual entry,
 * import by a source without undoing the team's work, review per project,
 * request made from a scheme, watch statuses, deletion, rights.
 *
 *   docker exec -i <container> php < test/fdr/dispositif_test.php
 * One transaction, rolled back. Exit code 1 on a failure.
 */
define('NOTOKENRENEWAL', '1');
define('NOREQUIREMENU', '1');
define('NOREQUIREHTML', '1');
define('NOREQUIREAJAX', '1');
define('NOLOGIN', '1');
define('NOSESSION', '1');
require_once getenv('DOLIBARR_MASTER') ?: '/var/www/html/master.inc.php';
require_once DOL_DOCUMENT_ROOT.'/includes/restler/framework/Luracast/Restler/AutoLoader.php';
spl_autoload_register(Luracast\Restler\AutoLoader::instance());
require_once DOL_DOCUMENT_ROOT.'/api/class/api.class.php';
require_once DOL_DOCUMENT_ROOT.'/api/class/api_access.class.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
require_once DOL_DOCUMENT_ROOT.'/projet/class/project.class.php';
dol_include_once('/subventions/class/api_subventions.class.php');

use Luracast\Restler\RestException;

$admin = new User($db);
$admin->fetch(0, getenv('DOLI_ADMIN_LOGIN') ?: 'admin');
$admin->loadRights('', 1);
$langs->setDefaultLang('fr_FR');

$failures = 0;
function check($label, $expected, $actual)
{
	global $failures;
	$ok = is_numeric($expected) && is_numeric($actual) ? (float) $expected === (float) $actual : (string) $expected === (string) $actual;
	echo ($ok ? 'ok   ' : 'ÉCHEC ').$label.' : attendu '.var_export($expected, true).', obtenu '.var_export($actual, true)."\n";
	if (!$ok) {
		$failures++;
	}
}
function code(callable $call)
{
	try {
		$call();
		return 200;
	} catch (RestException $e) {
		return $e->getCode();
	}
}
function must($result, $object, $what)
{
	if ($result < 0) {
		throw new RuntimeException($what.' : '.$object->error.' '.implode(' ', (array) $object->errors));
	}
	return $result;
}

$db->begin();
$savedDefault = getDolGlobalString('SUBVENTIONS_DEFAULT_SOCID');
try {
	DolibarrApiAccess::$user = $admin;
	$api = new Subventions();
	$carrier = new Societe($db);
	$carrier->name = 'Structure du test dispositif_test';
	$carrier->code_client = -1;
	$carrier->code_fournisseur = -1;
	must($carrier->create($admin), $carrier, 'porteur');
	$conf->global->SUBVENTIONS_DEFAULT_SOCID = (string) $carrier->id;
	$funder = new Societe($db);
	$funder->name = 'Fondation du test dispositif_test';
	$funder->code_client = -1;
	$funder->code_fournisseur = -1;
	must($funder->create($admin), $funder, 'financeur');
	$project = new Project($db);
	$project->ref = 'TEST-DSP-'.dol_print_date(dol_now(), '%Y%m%d%H%M%S');
	$project->title = 'Projet du test dispositif_test';
	must($project->create($admin), $project, 'projet');
	$project2 = new Project($db);
	$project2->ref = 'TEST-DSP2-'.dol_print_date(dol_now(), '%Y%m%d%H%M%S');
	$project2->title = 'Second projet du test dispositif_test';
	must($project2->create($admin), $project2, 'second projet');

	// 1. By hand: to study, a reference
	$manual = $api->postScheme(array('label' => 'Appel saisi du test', 'nature' => 'appel_a_projets', 'date_limite' => '2027-03-31', 'fk_financeur' => 'SF_PRI', 'fk_soc' => $funder->id, 'url' => 'https://example.org/appel'));
	$m = $api->getScheme($manual);
	check('saisi : à étudier', 1, $m['status']);
	check('saisi : référence', 1, preg_match('/^DSP\d{5}$/', $m['ref']));
	check('saisi : date limite', '2027-03-31', $m['date_limite']);
	$closedToAssociations = $api->postScheme(array('label' => 'Aide fermée aux associations', 'association_eligible' => 0));
	check('ouvert aux associations : non (0) gardé', 0, $api->getScheme($closedToAssociations)['association_eligible']);
	$asso = array('source' => 'test-asso', 'source_id' => 'NON-ASSO', 'label' => 'Aide importée fermée aux associations', 'association_eligible' => 0);
	check('ouvert aux associations : non, importé', 'created', $api->importScheme($asso)['action']);
	check('ouvert aux associations : non, relu sans changement', 'unchanged', $api->importScheme($asso)['action']);
	check('nature inconnue : 400', 400, code(function () use ($api) {
		$api->postScheme(array('label' => 'x', 'nature' => 'loterie'));
	}));
	check('adresse non web : 400', 400, code(function () use ($api) {
		$api->postScheme(array('label' => 'x', 'url' => 'javascript:alert(1)'));
	}));
	check('champ interdit (status) : 400', 400, code(function () use ($api) {
		$api->postScheme(array('label' => 'x', 'status' => 2));
	}));

	// 2. Import by a source, again and again
	$row = array('source' => 'test-veille', 'source_id' => 'AT-1234', 'label' => 'Appel importé du test', 'date_limite' => '2027-02-15', 'montant_max' => 10000, 'association_eligible' => 1);
	$first = $api->importScheme($row);
	check('import : créé', 'created', $first['action']);
	check('import : nouveau', 0, $api->getScheme($first['id'])['status']);
	check('import relu sans changement', 'unchanged', $api->importScheme($row)['action']);
	$api->putScheme($first['id'], array('label' => 'Appel renommé par l\'équipe'));
	$moved = $row;
	$moved['date_limite'] = '2027-03-01';
	$moved['label'] = 'Libellé de la source changé';
	check('import : date limite déplacée', 'updated', $api->importScheme($moved)['action']);
	$s = $api->getScheme($first['id']);
	check('import : nouvelle date limite', '2027-03-01', $s['date_limite']);
	check('import : libellé de l\'équipe gardé', 'Appel renommé par l\'équipe', $s['label']);
	check('import : un seul dispositif pour la clé', 1, count($api->listSchemes('', 0, 0, '', "(t.source:=:'test-veille')")));
	$api->setAsideScheme($first['id'], 'Réservé aux communes');
	check('écarté puis relu : exclu', 'excluded', $api->importScheme($moved)['action']);
	$s = $api->getScheme($first['id']);
	check('écarté : statut', 3, $s['status']);
	check('écarté : motif', 'Réservé aux communes', $s['motif_ecart']);
	check('import sans clé : 400', 400, code(function () use ($api) {
		$api->importScheme(array('label' => 'x'));
	}));

	// 3. Reviews
	$api->postReview($manual, $project->id, 3, 'Fablab agricole : machines libres', 2000, 'candidater');
	$api->postReview($manual, $project2->id, 1, 'Peu de lien', null, 'non', 'assistant');
	$api->postReview($manual, $project->id, 3, 'Revue corrigée', 2500, 'candidater');
	$s = $api->getScheme($manual);
	check('revues : une par projet', 2, count($s['reviews']));
	check('revues : la plus pertinente d\'abord', $project->id, $s['reviews'][0]['fk_project']);
	check('revue remplacée : montant', 2500, $s['reviews'][0]['montant_possible']);
	check('revue de l\'assistant', 'assistant', $s['reviews'][1]['revu_par']);
	check('pertinence hors échelle : 400', 400, code(function () use ($api, $manual, $project) {
		$api->postReview($manual, $project->id, 5);
	}));
	check('projet inexistant : 400', 400, code(function () use ($api, $manual) {
		$api->postReview($manual, 999999999, 2);
	}));
	$ids = array_column($api->listSchemes('', $project->id, 2), 'id');
	check('liste du projet (pertinence 2 et plus)', 'true', in_array($manual, $ids) ? 'true' : 'false');
	check('liste du second projet (pertinence 2 et plus) : vide', 0, count($api->listSchemes('', $project2->id, 2)));
	check('liste par date limite', 'true', in_array($manual, array_column($api->listSchemes('', 0, 0, '2027-04-01'), 'id')) ? 'true' : 'false');

	// 4. A request from the scheme
	$subid = $api->makeSubsidy($manual, $project->id);
	$sub = $api->getSubsidy($subid);
	check('demande : repérée', 10, $sub['status']);
	check('demande : sur le projet', $project->id, $sub['fk_project']);
	check('demande : date limite reprise', '2027-03-31', $sub['date_limite_depot']);
	check('demande : financement brouillon du montant de la revue', 2500, $sub['fundings'][0]['montant_dem'] ?? null);
	check('demande : sorte de financeur', 'SF_PRI', $sub['fundings'][0]['funder_kind'] ?? null);
	$s = $api->getScheme($manual);
	check('dispositif : retenu', 2, $s['status']);
	check('dispositif : la demande', $subid, $s['subsidies'][0] ?? null);
	$read = new Subvention($db);
	$read->fetch($subid);
	check('demande : liée au dispositif', $manual, $read->fk_dispositif);

	// 5. Watch statuses
	check('retenir un retenu : 409', 409, code(function () use ($api, $manual) {
		$api->watchScheme($manual, 'retained');
	}));
	check('remettre à l\'étude', 1, $api->watchScheme($manual, 'study')['status']);
	check('clore', 4, $api->watchScheme($manual, 'closed')['status']);
	check('statut inconnu : 400', 400, code(function () use ($api, $manual) {
		$api->watchScheme($manual, 'oublie');
	}));

	// 6. Rights: read only
	$reader = new User($db);
	$reader->login = 'test-dsp-'.dol_print_date(dol_now(), '%H%M%S');
	$reader->lastname = 'Lecture du test dispositif_test';
	must($reader->create($admin), $reader, 'utilisateur en lecture');
	$reader->addrights(17332131);
	$reader->loadRights('', 1);
	DolibarrApiAccess::$user = $reader;
	check('lecture seule : lire', $manual, $api->getScheme($manual)['id']);
	check('lecture seule : saisir, 403', 403, code(function () use ($api) {
		$api->postScheme(array('label' => 'x'));
	}));
	check('lecture seule : revue, 403', 403, code(function () use ($api, $manual, $project) {
		$api->postReview($manual, $project->id, 2);
	}));
	check('lecture seule : supprimer, 403', 403, code(function () use ($api, $manual) {
		$api->deleteScheme($manual);
	}));
	DolibarrApiAccess::$user = $admin;

	// 7. Deletion: the request stays, without the link
	$api->deleteScheme($manual);
	check('supprimé : 404', 404, code(function () use ($api, $manual) {
		$api->getScheme($manual);
	}));
	$read = new Subvention($db);
	$read->fetch($subid);
	check('supprimé : la demande reste', $subid, $read->id);
	check('supprimé : la demande perd le lien', '', (string) $read->fk_dispositif);
} catch (Throwable $e) {
	echo 'ÉCHEC '.get_class($e).' '.$e->getCode().' '.$e->getMessage()."\n";
	$failures++;
}
$conf->global->SUBVENTIONS_DEFAULT_SOCID = $savedDefault;
$db->rollback();

echo $failures ? "\n".$failures." échec(s)\n" : "\nTout passe.\n";
exit($failures ? 1 : 0);
