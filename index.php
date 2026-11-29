<?php
/* Copyright (C) 2001-2005  Rodolphe Quiedeville    <rodolphe@quiedeville.org>
 * Copyright (C) 2004-2015  Laurent Destailleur     <eldy@users.sourceforge.net>
 * Copyright (C) 2005-2012  Regis Houssin           <regis.houssin@inodbox.com>
 * Copyright (C) 2015       Jean-François Ferry     <jfefe@aternatik.fr>
 * Copyright (C) 2024       Frédéric France         <frederic.france@free.fr>
 * Copyright (C) 2025		François Brichart			<francois@disqutons.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 *	\file       subventions/subventionsindex.php
 *	\ingroup    subventions
 *	\brief      Home page of subventions top menu
 */

// Load Dolibarr environment
$res = 0;
// Try main.inc.php into web root known defined into CONTEXT_DOCUMENT_ROOT (not always defined)
if (!$res && !empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) {
	$res = @include $_SERVER["CONTEXT_DOCUMENT_ROOT"]."/main.inc.php";
}
// Try main.inc.php into web root detected using web root calculated from SCRIPT_FILENAME
$tmp = empty($_SERVER['SCRIPT_FILENAME']) ? '' : $_SERVER['SCRIPT_FILENAME'];
$tmp2 = realpath(__FILE__);
$i = strlen($tmp) - 1;
$j = strlen($tmp2) - 1;
while ($i > 0 && $j > 0 && isset($tmp[$i]) && isset($tmp2[$j]) && $tmp[$i] == $tmp2[$j]) {
	$i--;
	$j--;
}
if (!$res && $i > 0 && file_exists(substr($tmp, 0, ($i + 1))."/main.inc.php")) {
	$res = @include substr($tmp, 0, ($i + 1))."/main.inc.php";
}
if (!$res && $i > 0 && file_exists(dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php")) {
	$res = @include dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php";
}
// Try main.inc.php using relative path
if (!$res && file_exists("../main.inc.php")) {
	$res = @include "../main.inc.php";
}
if (!$res && file_exists("../../main.inc.php")) {
	$res = @include "../../main.inc.php";
}
if (!$res && file_exists("../../../main.inc.php")) {
	$res = @include "../../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}

require_once DOL_DOCUMENT_ROOT.'/core/class/html.formfile.class.php';
dol_include_once('/custom/subventions/class/subvention.class.php');
dol_include_once('/custom/subventions/class/financement.class.php');
dol_include_once('/custom/subventions/class/paiement.class.php');

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 */

// Load translation files required by the page
$langs->loadLangs(array("subventions@subventions"));

$action = GETPOST('action', 'aZ09');

$now = dol_now();
$max = getDolGlobalInt('MAIN_SIZE_SHORTLIST_LIMIT', 5);

// Security check - Protection if external user
$socid = GETPOSTINT('socid');
if (!empty($user->socid) && $user->socid > 0) {
	$action = '';
	$socid = $user->socid;
}

// Initialize a technical object to manage hooks. Note that conf->hooks_modules contains array
//$hookmanager->initHooks(array($object->element.'index'));

// Security check (enable the most restrictive one)
//if ($user->socid > 0) accessforbidden();
//if ($user->socid > 0) $socid = $user->socid;
//if (!isModEnabled('subventions')) {
//	accessforbidden('Module not enabled');
//}
if (! $user->hasRight('subventions', 'subvention', 'read')) {
	accessforbidden();
}
//restrictedArea($user, 'subventions', 0, 'subventions_myobject', 'myobject', '', 'rowid');
//if (empty($user->admin)) {
//	accessforbidden('Must be admin');
//}


/*
 * Actions
 */

// None


/*
 * View
 */
$picto = 'fa-hand-holding-heart';

$form = new Form($db);
$formfile = new FormFile($db);
$substatic = new Subvention($db);


llxHeader("", $langs->trans("SubsidysArea"), '', '', 0, 0, '', '', '', 'mod-subventions page-index');

print load_fiche_titre($langs->trans("SubsidysArea"), '', $picto);

print '<div class="fichecenter"><div class="fichethirdleft">';


// Funding schemes to study, and the deadlines of the next 60 days (fork le-feu-du-renard)
dol_include_once('/subventions/class/dispositif.class.php');
if (isModEnabled('subventions') && $user->hasRight('subventions', 'dispositif', 'read')) {
	$schemestatic = new Dispositif($db);
	$sql = "SELECT d.rowid, d.ref, d.label, d.status, d.date_limite,";
	$sql .= " (SELECT MAX(r.pertinence) FROM ".MAIN_DB_PREFIX."subventions_dispositif_projet as r WHERE r.fk_dispositif = d.rowid) as best";
	$sql .= " FROM ".MAIN_DB_PREFIX."subventions_dispositif as d";
	$sql .= " WHERE d.status IN (".Dispositif::STATUS_NEW.", ".Dispositif::STATUS_STUDY.") AND d.entity IN (".getEntity('dispositif').")";
	$sql .= " ORDER BY best IS NULL, best DESC, d.date_limite IS NULL, d.date_limite ASC";
	$sql .= $db->plimit(15);
	$resql = $db->query($sql);
	if ($resql) {
		print '<table class="noborder centpercent"><tr class="liste_titre"><th colspan="2">';
		print '<a href="'.dol_buildpath('/subventions/dispositif_list.php', 1).'?search_status=0,1">'.$langs->trans("SchemesToStudy").'</a></th>';
		print '<th class="center">'.$langs->trans("Relevance").'</th><th class="right">'.$langs->trans("DepositDeadline").'</th></tr>';
		$num = 0;
		while ($obj = $db->fetch_object($resql)) {
			$schemestatic->id = $obj->rowid;
			$schemestatic->ref = $obj->ref;
			$schemestatic->label = $obj->label;
			$deadline = $db->jdate($obj->date_limite);
			print '<tr class="oddeven"><td class="nowrap">'.$schemestatic->getNomUrl(1).'</td>';
			print '<td class="tdoverflowmax200" title="'.dol_escape_htmltag($obj->label).'">'.dol_escape_htmltag($obj->label).'</td>';
			print '<td class="center">'.($obj->best !== null ? $langs->trans(Dispositif::RELEVANCE[(int) $obj->best]) : '').'</td>';
			print '<td class="right nowrap'.($deadline && $deadline < dol_now() ? ' error' : '').'">'.dol_print_date($deadline, 'day').'</td></tr>';
			$num++;
		}
		if (!$num) {
			print '<tr class="oddeven"><td colspan="4" class="opacitymedium">'.$langs->trans("None").'</td></tr>';
		}
		print "</table><br>";
	}

	// Deadlines of the next 60 days: retained schemes, and requests not deposited yet
	$limit = $db->idate(dol_time_plus_duree(dol_now(), 60, 'd'));
	$sql = "SELECT 'dispositif' as kind, d.rowid, d.ref, d.label, d.date_limite as deadline FROM ".MAIN_DB_PREFIX."subventions_dispositif as d";
	$sql .= " WHERE d.status IN (".Dispositif::STATUS_STUDY.", ".Dispositif::STATUS_RETAINED.") AND d.date_limite IS NOT NULL AND d.date_limite <= '".$limit."' AND d.date_limite >= '".$db->idate(dol_now() - 86400)."' AND d.entity IN (".getEntity('dispositif').")";
	$sql .= " UNION ALL SELECT 'subvention' as kind, s.rowid, s.ref, s.label, s.date_limite_depot as deadline FROM ".MAIN_DB_PREFIX."subventions_subvention as s";
	$sql .= " WHERE s.status IN (".Subvention::STATUS_SPOTTED.", ".Subvention::STATUS_DRAFT.") AND s.date_limite_depot IS NOT NULL AND s.date_limite_depot <= '".$limit."' AND s.entity IN (".getEntity('subvention').")";
	$sql .= " ORDER BY deadline ASC";
	$resql = $db->query($sql);
	if ($resql) {
		print '<table class="noborder centpercent"><tr class="liste_titre"><th colspan="2">'.$langs->trans("UpcomingDeadlines").'</th><th class="right">'.$langs->trans("DepositDeadline").'</th></tr>';
		$num = 0;
		while ($obj = $db->fetch_object($resql)) {
			$static = $obj->kind === 'dispositif' ? $schemestatic : $substatic;
			$static->id = $obj->rowid;
			$static->ref = $obj->ref;
			$static->label = $obj->label;
			$deadline = $db->jdate($obj->deadline);
			print '<tr class="oddeven"><td class="nowrap">'.$static->getNomUrl(1).'</td><td class="tdoverflowmax200" title="'.dol_escape_htmltag($obj->label).'">'.dol_escape_htmltag($obj->label).'</td>';
			print '<td class="right nowrap'.($deadline < dol_now() ? ' error' : '').'">'.dol_print_date($deadline, 'day').'</td></tr>';
			$num++;
		}
		if (!$num) {
			print '<tr class="oddeven"><td colspan="3" class="opacitymedium">'.$langs->trans("None").'</td></tr>';
		}
		print "</table><br>";
	}
}

// Spotted subsidies, the nearest deadline first (fork le-feu-du-renard)
if (isModEnabled('subventions') && $user->hasRight('subventions', 'subvention', 'read')) {
	$sql = "SELECT s.rowid, s.ref, s.label, s.status, s.date_limite_depot";
	$sql .= " FROM ".MAIN_DB_PREFIX."subventions_subvention as s";
	$sql .= " WHERE s.status = ".((int) Subvention::STATUS_SPOTTED);
	$sql .= " AND s.entity IN (".getEntity('subvention').")";
	$sql .= " ORDER BY s.date_limite_depot IS NULL, s.date_limite_depot ASC, s.rowid DESC";
	$resql = $db->query($sql);
	if ($resql) {
		$num = $db->num_rows($resql);
		print '<table class="noborder centpercent">';
		print '<tr class="liste_titre"><th colspan="2">'.$langs->trans("SpottedSubsidies").($num ? '<span class="badge marginleftonlyshort">'.$num.'</span>' : '').'</th>';
		print '<th class="right">'.$langs->trans("DepositDeadline").'</th></tr>';
		if ($num > 0) {
			while ($obj = $db->fetch_object($resql)) {
				$substatic->id = $obj->rowid;
				$substatic->ref = $obj->ref;
				$substatic->label = $obj->label;
				$substatic->status = $obj->status;
				$deadline = $db->jdate($obj->date_limite_depot);
				print '<tr class="oddeven"><td class="nowrap">'.$substatic->getNomUrl(1).'</td>';
				print '<td class="tdoverflowmax200" title="'.dol_escape_htmltag($obj->label).'">'.dol_escape_htmltag($obj->label).'</td>';
				print '<td class="right nowrap'.($deadline && $deadline < dol_now() ? ' error' : '').'">'.dol_print_date($deadline, 'day').'</td></tr>';
			}
		} else {
			print '<tr class="oddeven"><td colspan="3" class="opacitymedium">'.$langs->trans("NoSubsidy").'</td></tr>';
		}
		print "</table><br>";
		$db->free($resql);
	} else {
		dol_print_error($db);
	}
}

// Deposited subsidies waiting for an answer, the expected answer first (fork le-feu-du-renard, 1.3.1-fdr.6)
if (isModEnabled('subventions') && $user->hasRight('subventions', 'subvention', 'read')) {
	$sql = "SELECT s.rowid, s.ref, s.label, s.status, s.date_depot, s.date_reponse_attendue, s.montant_dem";
	$sql .= " FROM ".MAIN_DB_PREFIX."subventions_subvention as s";
	$sql .= " WHERE s.status = ".((int) Subvention::STATUS_VALIDATED);
	$sql .= " AND s.entity IN (".getEntity('subvention').")";
	$sql .= " ORDER BY s.date_reponse_attendue IS NULL, s.date_reponse_attendue ASC, s.date_depot ASC, s.rowid";
	$resql = $db->query($sql);
	if ($resql) {
		$num = $db->num_rows($resql);
		print '<table class="noborder centpercent">';
		print '<tr class="liste_titre"><th colspan="2">'.$langs->trans("AwaitingAnswer").($num ? '<span class="badge marginleftonlyshort">'.$num.'</span>' : '').'</th>';
		print '<th class="right">'.$langs->trans("DepositDate").'</th><th class="right">'.$langs->trans("ExpectedAnswerDate").'</th><th class="right">'.$langs->trans("AmountRequested").'</th></tr>';
		if ($num > 0) {
			while ($obj = $db->fetch_object($resql)) {
				$substatic->id = $obj->rowid;
				$substatic->ref = $obj->ref;
				$substatic->label = $obj->label;
				$substatic->status = $obj->status;
				$answer = $db->jdate($obj->date_reponse_attendue);
				print '<tr class="oddeven"><td class="nowrap">'.$substatic->getNomUrl(1).'</td>';
				print '<td class="tdoverflowmax200" title="'.dol_escape_htmltag($obj->label).'">'.dol_escape_htmltag($obj->label).'</td>';
				print '<td class="right nowrap">'.dol_print_date($db->jdate($obj->date_depot), 'day').'</td>';
				print '<td class="right nowrap'.($answer && $answer < dol_now() ? ' error' : '').'">'.dol_print_date($answer, 'day').'</td>';
				print '<td class="right nowrap">'.price((float) $obj->montant_dem, 0, $langs, 1, -1, 0, $conf->currency).'</td></tr>';
			}
		} else {
			print '<tr class="oddeven"><td colspan="5" class="opacitymedium">'.$langs->trans("NoSubsidy").'</td></tr>';
		}
		print "</table><br>";
		$db->free($resql);
	} else {
		dol_print_error($db);
	}
}

// Draft subsidy
if (isModEnabled('subventions') && $user->hasRight('subventions', 'subvention', 'read')) {
		
	$sql = "SELECT s.rowid, s.ref, s.label, s.status";
	$sql .= " FROM ".MAIN_DB_PREFIX."subventions_subvention as s";
	$sql .= " WHERE s.status = 0";
	$resql = $db->query($sql);
	
	if ($resql)
	{
		$total = 0;
		$num = $db->num_rows($resql);

		print '<table class="noborder centpercent">';
		print '<tr class="liste_titre">';
		print '<th colspan="3">'.$langs->trans("DraftSubsidy").($num?'<span class="badge marginleftonlyshort">'.$num.'</span>':'').'</th></tr>';

		$var = true;
		if ($num > 0)
		{
			$i = 0;
			while ($i < $num)
			{
				$obj = $db->fetch_object($resql);
				print '<tr class="oddeven"><td class="nowrap">';
				
				$substatic->id=$obj->rowid;
				$substatic->ref=$obj->ref;
				$substatic->label=$obj->label;
				$substatic->status=$obj->status;

				print $substatic->getNomUrl(1);
				print '</td>';
				print '<td class="nowrap"><p>'.$obj->label.'</p>';
				print '</td>';
				print '<td class="right" class="nowrap">'.$obj->status.'</td></tr>';
				$i++;
				$total += $obj->status;
			}
			if ($total>0)
			{
				print '<tr class="liste_total"><td>'.$langs->trans("Total").'</td><td colspan="2" class="right">'.$total."</td></tr>";
			}
		}
		else
		{
			print '<tr class="oddeven"><td colspan="3" class="opacitymedium">'.$langs->trans("NoSubsidy").'</td></tr>';
		}
		print "</table><br>";

		$db->free($resql);
	}
	else
	{
		dol_print_error($db);
	}
}

// Pending subsidy
if (isModEnabled('subventions') && $user->hasRight('subventions', 'subvention', 'read')) {
		
	$sql = "SELECT s.rowid, s.ref, s.label, s.status, s.montant_att";
	$sql .= " FROM ".MAIN_DB_PREFIX."subventions_subvention as s";
	$sql .= " WHERE s.status > 1";
	$sql .= " AND s.montant_att > 0";
	$resql = $db->query($sql);
	
	if ($resql)
	{
		$total = 0;
		$num = $db->num_rows($resql);

		print '<table class="noborder centpercent">';
		print '<tr class="liste_titre">';
		print '<th colspan="3">'.$langs->trans("PendingSubsidy").($num?'<span class="badge marginleftonlyshort">'.$num.'</span>':'').'</th></tr>';

		$var = true;
		if ($num > 0)
		{
			$i = 0;
			while ($i < $num)
			{
				$obj = $db->fetch_object($resql);
				print '<tr class="oddeven"><td class="nowrap">';
				
				$substatic->id=$obj->rowid;
				$substatic->ref=$obj->ref;
				$substatic->label=$obj->label;
				$substatic->status=$obj->status;
				$substatic->montant_att=$obj->montant_att;

				print $substatic->getNomUrl(1);
				print '</td>';
				print '<td class="nowrap"><p>'.$obj->label.'</p>';
				print '</td>';
				print '<td class="right" class="nowrap">'.$obj->montant_att.'</td></tr>';
				$i++;
				$total += $obj->montant_att;
			}
			if ($total>0)
			{
				print '<tr class="liste_total"><td>'.$langs->trans("Total").'</td><td colspan="2" class="right">'.$total."</td></tr>";
			}
		}
		else
		{

			print '<tr class="oddeven"><td colspan="3" class="opacitymedium">'.$langs->trans("NoSubsidy").'</td></tr>';
		}
		print "</table><br>";

		$db->free($resql);
	}
	else
	{
		dol_print_error($db);
	}
}


print '</div><div class="fichetwothirdright">';


// Last modified subsidy
if (isModEnabled('subventions') && $user->hasRight('subventions','subvention', 'read')) {
	$sql = "SELECT s.rowid, s.ref, s.label, s.status, s.date_creation, s.tms";
	$sql .= " FROM ".MAIN_DB_PREFIX."subventions_subvention as s";
	$sql .= " ORDER BY s.tms DESC";
	$sql .= $db->plimit($max, 0);

	$resql = $db->query($sql);
		
	if ($resql)
	{
		$num = $db->num_rows($resql);
		$i = 0;

		print '<table class="noborder centpercent">';
		print '<tr class="liste_titre">';
		print '<th colspan="2">';
		print $langs->trans("LatestModifiedMySubsidy", $max);
		print '</th>';
		print '<th></th>';
		print '<th class="right">'.$langs->trans("DateModificationShort").'</th>';
		print '</tr>';
		if ($num)
		{
			while ($i < $num)
			{
				$obj = $db->fetch_object($resql);

				$substatic->id=$obj->rowid;
				$substatic->ref=$obj->ref;
				$substatic->label=$obj->label;
				$substatic->status=$obj->status;

				print '<tr class="oddeven">';
				print '<td class="nowrap">'.$substatic->getNomUrl(1).'</td>';
				print '<td class="nowrap"><p>'.$obj->label.'</p>';
				print '</td>';
				print '<td class="right nowrap">';
				print "</td>";
				print '<td class="right nowrap">'.dol_print_date($db->jdate($obj->tms), 'day')."</td>";
				print '</tr>';
				$i++;
			}

			$db->free($resql);
		} else {
			print '<tr class="oddeven"><td colspan="3" class="opacitymedium">'.$langs->trans("NoSubsidy").'</td></tr>';
		}
		print "</table><br>";
	}
}

// Last created subsidy
if (isModEnabled('subventions') && $user->hasRight('subventions','subvention', 'read')) {
	$sql = "SELECT s.rowid, s.ref, s.label, s.status, s.date_creation, s.tms";
	$sql .= " FROM ".MAIN_DB_PREFIX."subventions_subvention as s";
	$sql .= " ORDER BY s.date_creation DESC";
	$sql .= $db->plimit($max, 0);

	$resql = $db->query($sql);
		
	if ($resql)
	{
		$num = $db->num_rows($resql);
		$i = 0;

		print '<table class="noborder centpercent">';
		print '<tr class="liste_titre">';
		print '<th colspan="2">';
		print $langs->trans("LatestCreatedMySubsidy", $max);
		print '</th>';
		print '<th></th>';
		print '<th class="right">'.$langs->trans("DateModificationShort").'</th>';
		print '</tr>';
		if ($num)
		{
			while ($i < $num)
			{
				$obj = $db->fetch_object($resql);

				$substatic->id=$obj->rowid;
				$substatic->ref=$obj->ref;
				$substatic->label=$obj->label;
				$substatic->status=$obj->status;

				print '<tr class="oddeven">';
				print '<td class="nowrap">'.$substatic->getNomUrl(1).'</td>';
				print '<td class="nowrap"><p>'.$obj->label.'</p>';
				print '</td>';
				print '<td class="right nowrap">';
				print "</td>";
				print '<td class="right nowrap">'.dol_print_date($db->jdate($obj->tms), 'day')."</td>";
				print '</tr>';
				$i++;
			}

			$db->free($resql);
		} else {
			print '<tr class="oddeven"><td colspan="3" class="opacitymedium">'.$langs->trans("NoSubsidy").'</td></tr>';
		}
		print "</table><br>";
	}
}

print '</div></div>';

// End of page
llxFooter();
$db->close();
