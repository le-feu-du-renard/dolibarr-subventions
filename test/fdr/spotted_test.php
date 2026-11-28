<?php
/*
 * Test of the fork le-feu-du-renard (1.3.1-fdr.2): a subsidy spotted before
 * its request is prepared, the default applicant, the deposit deadline.
 *
 * Run inside a Dolibarr where the module is enabled, as the web user:
 *   docker exec -i <container> php < test/fdr/spotted_test.php
 * Everything is written in one transaction rolled back at the end. Exit
 * code 1 on a failure.
 */
define('NOTOKENRENEWAL', '1');
define('NOREQUIREMENU', '1');
define('NOREQUIREHTML', '1');
define('NOREQUIREAJAX', '1');
define('NOLOGIN', '1');
define('NOSESSION', '1');
require_once getenv('DOLIBARR_MASTER') ?: '/var/www/html/master.inc.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
dol_include_once('/subventions/class/subvention.class.php');
dol_include_once('/subventions/class/financement.class.php');

$user = new User($db);
$user->fetch(0, getenv('DOLI_ADMIN_LOGIN') ?: 'admin');
$user->loadRights('', 1);

$failures = 0;
function check($label, $expected, $actual)
{
	global $failures;
	$ok = (string) $expected === (string) $actual;
	echo ($ok ? 'ok   ' : 'ÉCHEC ').$label.' : attendu '.var_export($expected, true).', obtenu '.var_export($actual, true)."\n";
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
function reread($db, $id)
{
	$s = new Subvention($db);
	$s->fetch($id);
	return $s;
}

$db->begin();
$savedDefault = getDolGlobalString('SUBVENTIONS_DEFAULT_SOCID');
try {
	$soc = new Societe($db);
	$soc->name = 'Structure du test spotted_test';
	$soc->code_client = -1;
	$soc->code_fournisseur = -1;
	must($soc->create($user), $soc, 'tiers');
	$conf->global->SUBVENTIONS_DEFAULT_SOCID = (string) $soc->id;

	// 1. Spotted at creation, the default applicant, the deadline
	$sub = new Subvention($db);
	$sub->label = 'Appel repéré du test spotted_test';
	$sub->initial_status = Subvention::STATUS_SPOTTED;
	$sub->date_limite_depot = dol_mktime(12, 0, 0, 3, 15, 2027);
	must($sub->create($user), $sub, 'création repérée');
	$read = reread($db, $sub->id);
	check('créée repérée : statut', Subvention::STATUS_SPOTTED, $read->status);
	check('porteur par défaut', $soc->id, $read->fk_soc);
	check('date limite de dépôt', '2027-03-15', dol_print_date($read->date_limite_depot, '%Y-%m-%d'));
	check('libellé du statut', 'Repérée', html_entity_decode(strip_tags($read->getLibStatut(1)), ENT_QUOTES, 'UTF-8'));

	// 2. A funding asked on a spotted subsidy does not move its status
	$fin = new Financement($db);
	$fin->fk_sub = $sub->id;
	$fin->fk_soc = $soc->id;
	$resql = $db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."c_subventions_financeur WHERE ref = 'SF_AUTRE'");
	$fin->fk_financeur = ($resql && ($o = $db->fetch_object($resql))) ? (int) $o->rowid : 0;
	$fin->montant_dem = 3000;
	must($fin->create($user), $fin, 'financement');
	$read = reread($db, $sub->id);
	check('financement ajouté : toujours repérée', Subvention::STATUS_SPOTTED, $read->status);
	check('financement ajouté : montant demandé', '3000', (string) (float) $read->montant_dem);

	// 3. Prepare, back to spotted, prepare again, deposit
	check('préparer : fait', 1, $read->prepare($user) > 0 ? 1 : 0);
	check('préparée : brouillon', Subvention::STATUS_DRAFT, reread($db, $sub->id)->status);
	$read = reread($db, $sub->id);
	check('remettre en repérée : fait', 1, $read->spot($user) > 0 ? 1 : 0);
	check('remise en repérée', Subvention::STATUS_SPOTTED, reread($db, $sub->id)->status);
	$read = reread($db, $sub->id);
	check('déposer une repérée : refusé', 0, $read->validate($user));
	check('après le refus : toujours repérée', Subvention::STATUS_SPOTTED, reread($db, $sub->id)->status);
	$read = reread($db, $sub->id);
	check('préparer avant le dépôt : fait', 1, $read->prepare($user) > 0 ? 1 : 0);
	$read = reread($db, $sub->id);
	check('déposer une préparée : fait', 1, $read->validate($user) > 0 ? 1 : 0);
	check('déposée', Subvention::STATUS_VALIDATED, reread($db, $sub->id)->status);
	$read = reread($db, $sub->id);
	check('préparer une déposée : rien', 0, $read->prepare($user));
	$read = reread($db, $sub->id);
	check('remettre en repérée une déposée : rien', 0, $read->spot($user));
	check('déposée : statut inchangé', Subvention::STATUS_VALIDATED, reread($db, $sub->id)->status);

	// 4. Set a spotted one aside
	$sub2 = new Subvention($db);
	$sub2->label = 'Appel écarté du test spotted_test';
	$sub2->initial_status = Subvention::STATUS_SPOTTED;
	must($sub2->create($user), $sub2, 'seconde création repérée');
	$read = reread($db, $sub2->id);
	check('écarter : fait', 1, $read->cancel($user) > 0 ? 1 : 0);
	check('écartée : annulée', Subvention::STATUS_CANCELED, reread($db, $sub2->id)->status);
	$read = reread($db, $sub2->id);
	check('préparer une écartée : rien', 0, $read->prepare($user));
	$read = reread($db, $sub2->id);
	check('écartée : rouverte en brouillon (bouton « Rouvrir »)', 1, $read->setDraft($user) > 0 ? 1 : 0);
	check('rouverte : brouillon', Subvention::STATUS_DRAFT, reread($db, $sub2->id)->status);

	// 5. Without initial status: a draft, as before the fork; an explicit applicant is kept
	$other = new Societe($db);
	$other->name = 'Autre porteur du test spotted_test';
	$other->code_client = -1;
	$other->code_fournisseur = -1;
	must($other->create($user), $other, 'autre tiers');
	$sub3 = new Subvention($db);
	$sub3->label = 'Demande ordinaire du test spotted_test';
	$sub3->fk_soc = $other->id;
	must($sub3->create($user), $sub3, 'création ordinaire');
	$read = reread($db, $sub3->id);
	check('sans étape : brouillon', Subvention::STATUS_DRAFT, $read->status);
	check('porteur donné gardé', $other->id, $read->fk_soc);
} catch (Throwable $e) {
	echo 'ÉCHEC '.$e->getMessage()."\n";
	$failures++;
}
$conf->global->SUBVENTIONS_DEFAULT_SOCID = $savedDefault;
$db->rollback();

echo $failures ? "\n".$failures." échec(s)\n" : "\nTout passe.\n";
exit($failures ? 1 : 0);
