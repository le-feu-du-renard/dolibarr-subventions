<?php
/*
 * Static checks of the fork le-feu-du-renard, without Dolibarr: the keys of
 * the fork in the five languages, the telemetry ping off unless its setting
 * is on, the deposit deadline declared at creation and at activation.
 *
 *   php test/fdr/static_test.php                      (from the module directory)
 *   docker exec -i <container> php < test/fdr/static_test.php   (MODULE_DIR=/var/www/html/custom/subventions by default)
 */
$dir = getenv('MODULE_DIR') ?: (is_dir(__DIR__.'/../../langs') ? realpath(__DIR__.'/../..') : '/var/www/html/custom/subventions');
$failures = 0;
function check($label, $ok, $detail = '')
{
	global $failures;
	echo ($ok ? 'ok   ' : 'ÉCHEC ').$label.($ok || $detail === '' ? '' : ' : '.$detail)."\n";
	if (!$ok) {
		$failures++;
	}
}

// 1. The keys of the fork, in the five languages
$keys = array('STATUS_SPOTTED', 'StatusInPreparation', 'InitialStatus', 'InitialStatusHelp', 'PrepareRequest', 'SetAside', 'BackToSpotted', 'DepositDeadline', 'DepositDeadlineHelp', 'DefaultCarrier', 'DefaultCarrierHelp', 'SpottedSubsidies',
	'MenuSchemes', 'FundingScheme', 'SchemeFunderKind', 'SchemeNature', 'SchemeStatusNew', 'SchemeStatusStudy', 'SchemeStatusRetained', 'SchemeStatusAside', 'SchemeStatusClosed', 'Relevance', 'RelevanceHigh', 'DecisionApply', 'MakeSubsidy', 'ProjectFundingTab', 'SchemesToStudy', 'UpcomingDeadlines');
foreach (array('fr_FR', 'en_US', 'de_DE', 'es_ES', 'it_IT') as $lang) {
	$text = (string) @file_get_contents($dir.'/langs/'.$lang.'/subventions.lang');
	$missing = array();
	foreach ($keys as $key) {
		if (!preg_match('/^'.preg_quote($key, '/').'=\S/m', $text)) {
			$missing[] = $key;
		}
	}
	check('traductions '.$lang, !$missing, 'manquent '.implode(', ', $missing));
}

// 2. Telemetry: the only network call of the activation, behind its setting
$descriptor = (string) file_get_contents($dir.'/core/modules/modSubventions.class.php');
check('télémétrie : derrière SUBVENTIONS_TELEMETRY', (bool) preg_match("/if \\(getDolGlobalInt\\('SUBVENTIONS_TELEMETRY'\\) && function_exists\\('curl_init'\\)\\)/", $descriptor));
check('télémétrie : un seul appel curl', substr_count($descriptor, 'curl_init(') === 1, substr_count($descriptor, 'curl_init(').' appels');
$calls = array();
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $file) {
	if (substr($file, -4) === '.php' && strpos($file, '/test/') === false && strpos($file, '/vendor/') === false) {
		$code = (string) file_get_contents($file);
		if (preg_match('/curl_init\(|fsockopen\(|file_get_contents\(\s*[\'"]https?:/', $code)) {
			$calls[] = str_replace($dir.'/', '', $file);
		}
	}
}
check('appels réseau : seulement dans le descripteur', $calls === array('core/modules/modSubventions.class.php'), implode(', ', $calls));

// 3. The deposit deadline: in the table at creation, added at activation
$sql = (string) file_get_contents($dir.'/sql/llx_subventions_subvention.sql');
check('date limite : dans la table à la création', strpos($sql, 'date_limite_depot date') !== false);
check('date limite : ajoutée à l\'activation', strpos($descriptor, "addColumnIfMissing('subventions_subvention', 'date_limite_depot'") !== false);

echo $failures ? "\n".$failures." échec(s)\n" : "\nTout passe.\n";
exit($failures ? 1 : 0);
