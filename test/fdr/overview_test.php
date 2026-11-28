<?php
/*
 * Regression test of the fork le-feu-du-renard (1.3.1-fdr.1): the share of a
 * subsidy on a project counts in the overview of the project (total_ht and
 * total_ttc of SubventionProject, read by projet/element.php) only once the
 * subsidy is granted.
 *
 * Run inside a Dolibarr where the module is enabled, as the web user:
 *   php test/fdr/overview_test.php            (from the module directory)
 *   docker exec -i <container> php < test/fdr/overview_test.php
 * Everything is written in one transaction rolled back at the end: the base
 * is left as it was. Exit code 1 on a failure.
 */
define('NOTOKENRENEWAL', '1');
define('NOREQUIREMENU', '1');
define('NOREQUIREHTML', '1');
define('NOREQUIREAJAX', '1');
define('NOLOGIN', '1');
define('NOSESSION', '1');
$main = getenv('DOLIBARR_MASTER') ?: '/var/www/html/master.inc.php';
require_once $main;
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
require_once DOL_DOCUMENT_ROOT.'/projet/class/project.class.php';
dol_include_once('/subventions/class/subvention.class.php');
dol_include_once('/subventions/class/subventionproject.class.php');
dol_include_once('/subventions/class/financement.class.php');

$user = new User($db);
$user->fetch(0, getenv('DOLI_ADMIN_LOGIN') ?: 'admin');
$user->loadRights('', 1);

$failures = 0;
function check($label, $expected, $actual)
{
	global $failures;
	$ok = is_numeric($expected) && is_numeric($actual) && (float) $expected === (float) $actual;
	echo ($ok ? 'ok   ' : 'ÉCHEC ').$label.' : attendu '.$expected.', obtenu '.var_export($actual, true)."\n";
	if (!$ok) {
		$failures++;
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
// As on a fresh install: the settings of the overview never saved
foreach (array('SUBVENTIONS_PROJECT_MONTANT_HT', 'SUBVENTIONS_PROJECT_MONTANT_TTC') as $name) {
	unset($conf->global->$name);
}
try {
	// The kind of funder "Autre", by its code (the ids depend on the base)
	$resql = $db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."c_subventions_financeur WHERE ref = 'SF_AUTRE'");
	$kind = ($resql && ($o = $db->fetch_object($resql))) ? (int) $o->rowid : 0;
	if (!$kind) {
		throw new RuntimeException('sorte de financeur SF_AUTRE absente du dictionnaire');
	}
	$soc = new Societe($db);
	$soc->name = 'Porteur du test overview_test';
	$soc->client = 0;
	$soc->fournisseur = 0;
	$soc->code_client = -1;
	$soc->code_fournisseur = -1;
	must($soc->create($user), $soc, 'tiers');

	$project = new Project($db);
	$project->ref = 'TEST-OVERVIEW-'.dol_print_date(dol_now(), '%Y%m%d%H%M%S');
	$project->title = 'Projet du test overview_test';
	must($project->create($user), $project, 'projet');

	$sub = new Subvention($db);
	$sub->label = 'Demande du test overview_test';
	$sub->fk_soc = $soc->id;
	$sub->fk_project = $project->id;
	must($sub->create($user), $sub, 'subvention');

	$share = new SubventionProject($db);
	$share->fk_subvention = $sub->id;
	$share->fk_project = $project->id;
	$share->annee = 2027;
	$share->amount = 1000;
	must($share->create($user), $share, 'répartition');

	$read = function () use ($db, $share) {
		$s = new SubventionProject($db);
		$s->fetch($share->id);
		return $s;
	};

	$s = $read();
	check('brouillon : montant réparti', 1000, $s->amount);
	check('brouillon : compté dans le projet (HT)', 0, $s->total_ht);
	check('brouillon : compté dans le projet (TTC)', 0, $s->total_ttc);

	// The status of a subsidy follows its fundings (majstatut()): one
	// funding deposited, then granted, then a second subsidy refused
	$fin = new Financement($db);
	$fin->fk_sub = $sub->id;
	$fin->fk_soc = $soc->id;
	$fin->fk_financeur = $kind;
	$fin->montant_dem = 1000;
	must($fin->create($user), $fin, 'financement');
	// Totals of the subsidy recomputed even when the settings of the module
	// were never saved (1.3.1: an SQL error swallowed, totals left empty)
	$sub->fetch($sub->id);
	check('réglages jamais enregistrés : montant demandé de la subvention', 1000, $sub->montant_dem);
	must($sub->validate($user), $sub, 'dépôt de la subvention');
	must($fin->validate($user), $fin, 'dépôt du financement');
	check('déposée : compté dans le projet (HT)', 0, $read()->total_ht);
	check('déposée : compté dans le projet (TTC)', 0, $read()->total_ttc);
	check('déposée : montant réparti gardé', 1000, $read()->amount);

	must($fin->accept($user, dol_now(), 1000), $fin, 'accord du financement');
	$sub->fetch($sub->id);
	check('accordée : statut de la subvention', Subvention::STATUS_ACCEPTED, $sub->status);
	$s = $read();
	check('accordée : compté dans le projet (HT)', 1000, $s->total_ht);
	check('accordée : compté dans le projet (TTC)', 1000, $s->total_ttc);

	// Every other status, set directly: financed, report sent and closed
	// count; archived and canceled count nothing
	foreach (array(Subvention::STATUS_FINANCED => 1000, Subvention::STATUS_EVALUATED => 1000, Subvention::STATUS_CLOTURED => 1000, Subvention::STATUS_ARCHIVED => 0, Subvention::STATUS_CANCELED => 0) as $status => $counted) {
		must($sub->setStatusCommon($user, $status, 1), $sub, 'statut '.$status);
		check('statut '.$status.' : compté dans le projet', $counted, $read()->total_ht);
	}

	$sub2 = new Subvention($db);
	$sub2->label = 'Demande refusée du test overview_test';
	$sub2->fk_soc = $soc->id;
	must($sub2->create($user), $sub2, 'seconde subvention');
	$fin2 = new Financement($db);
	$fin2->fk_sub = $sub2->id;
	$fin2->fk_soc = $soc->id;
	$fin2->fk_financeur = $kind;
	$fin2->montant_dem = 500;
	must($fin2->create($user), $fin2, 'second financement');
	must($sub2->validate($user), $sub2, 'dépôt de la seconde subvention');
	must($fin2->validate($user), $fin2, 'dépôt du second financement');
	$share2 = new SubventionProject($db);
	$share2->fk_subvention = $sub2->id;
	$share2->fk_project = $project->id;
	$share2->amount = 500;
	must($share2->create($user), $share2, 'seconde répartition');
	must($fin2->refuse($user, dol_now()), $fin2, 'refus du second financement');
	$sub2->fetch($sub2->id);
	check('refusée : statut de la subvention', Subvention::STATUS_REFUSED, $sub2->status);
	$r = new SubventionProject($db);
	$r->fetch($share2->id);
	check('refusée : compté dans le projet', 0, $r->total_ht);
	check('refusée : montant réparti gardé', 500, $r->amount);
} catch (Throwable $e) {
	echo 'ÉCHEC '.$e->getMessage()."\n";
	$failures++;
}
$db->rollback();

echo $failures ? "\n".$failures." échec(s)\n" : "\nTout passe.\n";
exit($failures ? 1 : 0);
