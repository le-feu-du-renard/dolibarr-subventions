<?php
/*
 * Test of the REST API of the fork le-feu-du-renard (1.3.1-fdr.3), called in
 * process (the class api_subventions, as Restler calls it, without HTTP):
 * subsidies, their actions, fundings, shares on the projects, rights, and
 * the refused requests (400, 403, 404, 409).
 *
 * Run inside a Dolibarr where the modules Subventions and API are enabled:
 *   docker exec -i <container> php < test/fdr/api_test.php
 * Everything is written in one transaction rolled back at the end, the user
 * with read rights only included. Exit code 1 on a failure. The routing
 * (/api/index.php/subventions/...) is checked apart, with a key, by curl.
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
/** The HTTP code a call throws, 200 when it does not */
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
	$carrier->name = 'Structure du test api_test';
	$carrier->code_client = -1;
	$carrier->code_fournisseur = -1;
	must($carrier->create($admin), $carrier, 'porteur');
	$funder = new Societe($db);
	$funder->name = 'Financeur du test api_test';
	$funder->code_client = -1;
	$funder->code_fournisseur = -1;
	must($funder->create($admin), $funder, 'financeur');
	$project = new Project($db);
	$project->ref = 'TEST-API-'.dol_print_date(dol_now(), '%Y%m%d%H%M%S');
	$project->title = 'Projet du test api_test';
	must($project->create($admin), $project, 'projet');
	$conf->global->SUBVENTIONS_DEFAULT_SOCID = (string) $carrier->id;

	// 1. Kinds of funders
	$kinds = array_column($api->listFunderKinds(), 'code');
	check('sortes de financeurs : la Région', 'true', in_array('SF_REG', $kinds, true) ? 'true' : 'false');

	// 2. A spotted subsidy, with the default applicant and its deadline
	$id = $api->postSubsidy(array('label' => 'Appel du test api_test', 'initial_status' => 10, 'date_limite_depot' => '2027-01-15', 'fk_project' => $project->id));
	$s = $api->getSubsidy($id);
	check('créée : repérée', 10, $s['status']);
	check('créée : libellé du statut', 'Repérée', $s['status_label']);
	check('créée : porteur par défaut', $carrier->id, $s['fk_soc']);
	check('créée : date limite', '2027-01-15', $s['date_limite_depot']);

	// 3. Refused creations
	check('sans libellé : 400', 400, code(function () use ($api) {
		$api->postSubsidy(array('initial_status' => 10));
	}));
	check('étape inconnue : 400', 400, code(function () use ($api) {
		$api->postSubsidy(array('label' => 'x', 'initial_status' => 3));
	}));
	check('champ interdit (status) : 400', 400, code(function () use ($api) {
		$api->postSubsidy(array('label' => 'x', 'status' => 2));
	}));
	check('date mal écrite : 400', 400, code(function () use ($api) {
		$api->postSubsidy(array('label' => 'x', 'date_limite_depot' => '15/01/2027'));
	}));
	check('projet inexistant : 400', 400, code(function () use ($api) {
		$api->postSubsidy(array('label' => 'x', 'fk_project' => 999999999));
	}));
	check('tiers inexistant : 400', 400, code(function () use ($api) {
		$api->postSubsidy(array('label' => 'x', 'fk_soc' => 999999999));
	}));
	check('subvention inexistante : 404', 404, code(function () use ($api) {
		$api->getSubsidy(999999999);
	}));

	// 4. Actions: a spotted one is not deposited, then prepared, deposited
	check('déposer une repérée : 409', 409, code(function () use ($api, $id) {
		$api->depositSubsidy($id);
	}));
	check('après le refus : toujours repérée', 10, $api->getSubsidy($id)['status']);
	check('remettre en repérée une repérée : 409', 409, code(function () use ($api, $id) {
		$api->spotSubsidy($id);
	}));
	check('préparer : brouillon', 0, $api->prepareSubsidy($id)['status']);
	check('préparer deux fois : 409', 409, code(function () use ($api, $id) {
		$api->prepareSubsidy($id);
	}));

	// 5. A funding: asked, deposited, granted
	$fid = $api->postFunding(array('fk_sub' => $id, 'fk_soc' => $funder->id, 'fk_financeur' => 'SF_REG', 'montant_dem' => 2000));
	check('financement : sorte', 'SF_REG', $api->getFunding($fid)['funder_kind']);
	check('financement : montant demandé de la subvention', 2000, $api->getSubsidy($id)['montant_dem']);
	check('financement sans financeur : 400', 400, code(function () use ($api, $id) {
		$api->postFunding(array('fk_sub' => $id, 'fk_financeur' => 'SF_REG', 'montant_dem' => 10));
	}));
	check('financement d\'une sorte inconnue : 400', 400, code(function () use ($api, $id, $funder) {
		$api->postFunding(array('fk_sub' => $id, 'fk_soc' => $funder->id, 'fk_financeur' => 'SF_INCONNU'));
	}));
	check('accorder un financement brouillon : 409', 409, code(function () use ($api, $fid) {
		$api->grantFunding($fid, '2027-02-01', 1500);
	}));
	check('déposer la subvention', 1, $api->depositSubsidy($id)['status']);
	check('déposer le financement', 1, $api->depositFunding($fid)['status']);
	$f = $api->grantFunding($fid, '2027-02-01', 1500);
	check('accordé : statut du financement', 2, $f['status']);
	check('accordé : montant accordé', 1500, $f['montant_acc']);
	check('accordé : date de la décision', '2027-02-01', $f['date_engagement']);
	$s = $api->getSubsidy($id);
	check('accordé : statut de la subvention', 2, $s['status']);
	check('accordé : montant accordé de la subvention', 1500, $s['montant_acc']);
	check('refuser un financement accordé : 409', 409, code(function () use ($api, $fid) {
		$api->refuseFunding($fid, '2027-02-02');
	}));

	// 6. Share on the project, counted once granted
	$share = $api->postAllocation($id, $project->id, 800, 2027);
	$s = $api->getSubsidy($id);
	check('répartition : sur le projet', $project->id, $s['allocations'][0]['fk_project'] ?? null);
	check('répartition : montant', 800, $s['allocations'][0]['amount'] ?? null);
	$read = new SubventionProject($db);
	$read->fetch($share);
	check('répartition : comptée dans le projet (accordée)', 800, $read->total_ht);
	check('même projet, même année : 409', 409, code(function () use ($api, $id, $project) {
		$api->postAllocation($id, $project->id, 100, 2027);
	}));
	check('montant nul : 400', 400, code(function () use ($api, $id, $project) {
		$api->postAllocation($id, $project->id, 0, 2028);
	}));

	// 7. Lists
	$ids = array_column($api->listSubsidies('2', $project->id), 'id');
	check('liste des accordées du projet', 'true', in_array($id, $ids) ? 'true' : 'false');
	check('liste des repérées du projet : vide', 0, count($api->listSubsidies('10', $project->id)));
	check('liste, statut mal écrit : 400', 400, code(function () use ($api) {
		$api->listSubsidies('accordée');
	}));

	// 8. Update, closed
	check('modifier le libellé', 'Appel renommé du test api_test', $api->putSubsidy($id, array('label' => 'Appel renommé du test api_test'))['label']);
	$closed = new Subvention($db);
	$closed->fetch($id);
	must($closed->setStatusCommon($admin, Subvention::STATUS_CLOTURED), $closed, 'clôture');
	check('modifier une clôturée : 409', 409, code(function () use ($api, $id) {
		$api->putSubsidy($id, array('label' => 'x'));
	}));

	// 9. Set aside, delete
	$id2 = $api->postSubsidy(array('label' => 'Appel écarté du test api_test', 'initial_status' => 10));
	check('écarter une repérée', 9, $api->setAsideSubsidy($id2)['status']);
	check('écarter deux fois : 409', 409, code(function () use ($api, $id2) {
		$api->setAsideSubsidy($id2);
	}));
	$api->deleteSubsidy($id2);
	check('supprimée : 404', 404, code(function () use ($api, $id2) {
		$api->getSubsidy($id2);
	}));

	// 10. Rights: a user who only reads the subsidies
	$reader = new User($db);
	$reader->login = 'test-api-subventions-'.dol_print_date(dol_now(), '%H%M%S');
	$reader->lastname = 'Lecture du test api_test';
	must($reader->create($admin), $reader, 'utilisateur en lecture');
	$reader->addrights(17332101);
	// All third parties, as a team does: without it, Dolibarr shows a user only
	// the objects of the third parties they follow (checkUserAccessToObject())
	$reader->addrights(262);
	$reader->loadRights('', 1);
	DolibarrApiAccess::$user = $reader;
	check('lecture seule : lire', $id, $api->getSubsidy($id)['id']);
	check('lecture seule : pas les financements', 'absent', array_key_exists('fundings', $api->getSubsidy($id)) ? 'présent' : 'absent');
	check('lecture seule : créer, 403', 403, code(function () use ($api) {
		$api->postSubsidy(array('label' => 'x'));
	}));
	check('lecture seule : préparer, 403', 403, code(function () use ($api, $id) {
		$api->prepareSubsidy($id);
	}));
	check('lecture seule : supprimer, 403', 403, code(function () use ($api, $id) {
		$api->deleteSubsidy($id);
	}));
	check('lecture seule : un financement, 403', 403, code(function () use ($api, $fid) {
		$api->getFunding($fid);
	}));
	DolibarrApiAccess::$user = $admin;

	// 11. Without a default applicant, the applicant is required
	$conf->global->SUBVENTIONS_DEFAULT_SOCID = '';
	check('sans porteur par défaut ni porteur : 400', 400, code(function () use ($api) {
		$api->postSubsidy(array('label' => 'x'));
	}));
} catch (Throwable $e) {
	echo 'ÉCHEC '.get_class($e).' '.$e->getCode().' '.$e->getMessage()."\n";
	$failures++;
}
$conf->global->SUBVENTIONS_DEFAULT_SOCID = $savedDefault;
$db->rollback();

echo $failures ? "\n".$failures." échec(s)\n" : "\nTout passe.\n";
exit($failures ? 1 : 0);
