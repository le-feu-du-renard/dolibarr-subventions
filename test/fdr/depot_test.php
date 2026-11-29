<?php
/*
 * Test of the tracking of a deposit (fork le-feu-du-renard, 1.3.1-fdr.6),
 * through the REST API called in process: deposit day set when deposited (or
 * given), file number, channel, expected answer; money already in the bank
 * recorded as a payment linked to its bank line, which nothing rewrites or
 * deletes.
 *
 *   docker exec -i <container> php < test/fdr/depot_test.php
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
require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/account.class.php';
dol_include_once('/subventions/class/api_subventions.class.php');
dol_include_once('/subventions/class/paiement.class.php');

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
function count_rows($sql)
{
	global $db;
	$res = $db->query($sql);
	$obj = $res ? $db->fetch_object($res) : null;
	return $obj ? (int) $obj->n : -1;
}

$db->begin();
try {
	DolibarrApiAccess::$user = $admin;
	$api = new Subventions();
	$carrier = new Societe($db);
	$carrier->name = 'Structure du test depot_test';
	$carrier->code_client = -1;
	$carrier->code_fournisseur = -1;
	must($carrier->create($admin), $carrier, 'porteur');
	$funder = new Societe($db);
	$funder->name = 'Commune du test depot_test';
	$funder->code_client = -1;
	$funder->code_fournisseur = -1;
	must($funder->create($admin), $funder, 'financeur');
	$project = new Project($db);
	$project->ref = 'TEST-DEP-'.dol_print_date(dol_now(), '%Y%m%d%H%M%S');
	$project->title = 'Projet du test depot_test';
	must($project->create($admin), $project, 'projet');
	$account = new Account($db);
	$account->ref = 'TDP'.dol_print_date(dol_now(), '%H%M%S');
	$account->label = 'Compte du test depot_test';
	$account->type = Account::TYPE_CURRENT;
	$account->country_id = 1;
	$account->currency_code = 'EUR';
	$account->date_solde = dol_now();
	must($account->create($admin), $account, 'compte bancaire');

	// 1. Deposit day, today when deposited, or the one given
	$today = dol_print_date(dol_now(), '%Y-%m-%d');
	$a = $api->postSubsidy(array('label' => 'Demande du test (aujourd’hui)', 'fk_soc' => $carrier->id, 'fk_project' => $project->id));
	$api->putSubsidy($a, array('ref_financeur' => 'DOS-2026-042', 'canal_depot' => 'plateforme du financeur', 'date_reponse_attendue' => '2026-12-26'));
	$s = $api->depositSubsidy($a);
	check('déposée : statut', 1, $s['status']);
	check('déposée : date de dépôt du jour', $today, $s['date_depot']);
	check('numéro du dossier', 'DOS-2026-042', $s['ref_financeur']);
	check('moyen de dépôt', 'plateforme du financeur', $s['canal_depot']);
	check('réponse attendue', '2026-12-26', $s['date_reponse_attendue']);
	$b = $api->postSubsidy(array('label' => 'Demande du test (déjà déposée)', 'fk_soc' => $carrier->id, 'fk_project' => $project->id));
	check('déposée plus tôt : date donnée', '2026-11-26', $api->depositSubsidy($b, '2026-11-26')['date_depot']);
	$c = $api->postSubsidy(array('label' => 'Demande du test (date fausse)', 'fk_soc' => $carrier->id));
	check('date de dépôt fausse : 400', 400, code(function () use ($api, $c) {
		$api->depositSubsidy($c, '26/11/2026');
	}));
	check('date de dépôt fausse : reste non déposée', 0, $api->getSubsidy($c)['status']);
	$dep = new Subvention($db);
	$dep->fetch($b);
	check('date gardée au dépôt par la classe', '2026-11-26', dol_print_date($dep->date_depot, '%Y-%m-%d'));

	// 2. Money already in the bank
	$fin = $api->postFunding(array('fk_sub' => $a, 'fk_soc' => $funder->id, 'fk_financeur' => 'SF_COM', 'montant_dem' => 1185));
	$api->depositFunding($fin);
	check('versement avant l’accord : 409', 409, code(function () use ($api, $fin) {
		$api->receivedFunding($fin, 1);
	}));
	$api->grantFunding($fin, '2026-09-23', 1185);
	$lineid = must($account->addline(dol_mktime(12, 0, 0, 9, 30, 2026), 'VIR', 'Virement de la commune du test', 1185, '', 0, $admin), $account, 'écriture bancaire');
	$debit = must($account->addline(dol_mktime(12, 0, 0, 9, 30, 2026), 'VIR', 'Dépense du test', -50, '', 0, $admin), $account, 'débit');
	$bankrows = count_rows('SELECT COUNT(*) AS n FROM '.MAIN_DB_PREFIX.'bank WHERE fk_account = '.((int) $account->id));
	check('débit : 400', 400, code(function () use ($api, $fin, $debit) {
		$api->receivedFunding($fin, $debit);
	}));
	check('écriture inconnue : 400', 400, code(function () use ($api, $fin) {
		$api->receivedFunding($fin, 999999999);
	}));
	check('montant au-delà de l’écriture : 400', 400, code(function () use ($api, $fin, $lineid) {
		$api->receivedFunding($fin, $lineid, 2000);
	}));
	$s = $api->receivedFunding($fin, $lineid);
	check('versement : un paiement', 1, count($s['payments']));
	check('versement : montant de l’écriture', 1185, $s['payments'][0]['amount'] ?? null);
	check('versement : date de l’écriture', '2026-09-30', $s['payments'][0]['date'] ?? null);
	check('versement : relié à l’écriture', $lineid, $s['payments'][0]['bank_line'] ?? null);
	check('versement : écriture déjà présente', 1, $s['payments'][0]['bank_external'] ?? null);
	check('versement : rien écrit en banque', $bankrows, count_rows('SELECT COUNT(*) AS n FROM '.MAIN_DB_PREFIX.'bank WHERE fk_account = '.((int) $account->id)));
	check('versement : demande financée', 3, $s['status']);
	check('même écriture deux fois : 409', 409, code(function () use ($api, $fin, $lineid) {
		$api->receivedFunding($fin, $lineid);
	}));

	// 3. The payment changed or deleted: the bank line stays as it was
	$pay = new Paiement($db);
	$pay->fetch($s['payments'][0]['id']);
	$pay->note_private = 'Note du test';
	must($pay->update($admin), $pay, 'modifier le paiement');
	$line = new AccountLine($db);
	$line->fetch($lineid);
	check('paiement modifié : écriture intacte', 1185, $line->amount);
	must($pay->delete($admin), $pay, 'supprimer le paiement');
	$line = new AccountLine($db);
	check('paiement supprimé : écriture gardée', 1, $line->fetch($lineid) > 0 ? 1 : 0);
	check('paiement supprimé : banque inchangée', $bankrows, count_rows('SELECT COUNT(*) AS n FROM '.MAIN_DB_PREFIX.'bank WHERE fk_account = '.((int) $account->id)));

	// 4. Rights: reading subsidies is not recording money
	$reader = new User($db);
	$reader->login = 'test-dep-'.dol_print_date(dol_now(), '%H%M%S');
	$reader->lastname = 'Lecture du test depot_test';
	must($reader->create($admin), $reader, 'utilisateur en lecture');
	$reader->addrights(0, 'subventions', 'subvention');
	$reader->addrights(0, 'subventions', 'financement');
	$reader->loadRights('', 1);
	DolibarrApiAccess::$user = $reader;
	check('lecture seule : versement, 403', 403, code(function () use ($api, $fin, $lineid) {
		$api->receivedFunding($fin, $lineid);
	}));
	DolibarrApiAccess::$user = $admin;
} catch (Throwable $e) {
	echo 'ÉCHEC '.get_class($e).' '.$e->getCode().' '.$e->getMessage()."\n";
	$failures++;
}
$db->rollback();

echo $failures ? "\n".$failures." échec(s)\n" : "\nTout passe.\n";
exit($failures ? 1 : 0);
