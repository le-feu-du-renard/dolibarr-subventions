<?php
/* Copyright (C) 2026 Le feu du renard
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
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
 * \file    tabs/project_financements.php
 * \ingroup subventions
 * \brief   Tab "Financements" of a project: the funding schemes reviewed for
 *          it, the most relevant first, and its subsidies (fork le-feu-du-renard)
 */

$res = 0;
if (!$res && file_exists("../../main.inc.php")) {
	$res = @include "../../main.inc.php";
}
if (!$res && file_exists("../../../main.inc.php")) {
	$res = @include "../../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}
require_once DOL_DOCUMENT_ROOT.'/projet/class/project.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/project.lib.php';
dol_include_once('/subventions/class/dispositif.class.php');
dol_include_once('/subventions/class/subvention.class.php');

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var Translate $langs
 * @var User $user
 */

$langs->loadLangs(array('subventions@subventions', 'projects'));

$id = GETPOSTINT('id');
$project = new Project($db);
if ($id <= 0 || $project->fetch($id) <= 0) {
	accessforbidden($langs->trans('ErrorRecordNotFound'));
}
restrictedArea($user, 'projet', $project->id, 'projet&project');
$canschemes = $user->hasRight('subventions', 'dispositif', 'read');
$cansubsidies = $user->hasRight('subventions', 'subvention', 'read');
if (!$canschemes && !$cansubsidies) {
	accessforbidden();
}

llxHeader('', $project->ref.' - '.$langs->trans('ProjectFundingTab'), '', '', 0, 0, '', '', '', 'mod-subventions page-project-financements');
$head = project_prepare_head($project);
print dol_get_fiche_head($head, 'subventionsfinancements', $langs->trans('Project'), -1, ($project->public ? 'projectpub' : 'project'));
$linkback = '<a href="'.DOL_URL_ROOT.'/projet/list.php?restore_lastsearch_values=1">'.$langs->trans('BackToList').'</a>';
$morehtmlref = '<div class="refidno">'.dol_escape_htmltag($project->title).'</div>';
dol_banner_tab($project, 'ref', $linkback, 1, 'ref', 'ref', $morehtmlref);
print dol_get_fiche_end();

$badge = array(0 => 'status9', 1 => 'status0', 2 => 'status1', 3 => 'status4');

// Schemes reviewed for this project
if ($canschemes) {
	print load_fiche_titre($langs->trans('SchemesForProject'), '', 'fa-binoculars');
	$sql = 'SELECT d.rowid, r.pertinence, r.raisons, r.montant_possible, r.decision';
	$sql .= ' FROM '.MAIN_DB_PREFIX.'subventions_dispositif_projet as r';
	$sql .= ' INNER JOIN '.MAIN_DB_PREFIX.'subventions_dispositif as d ON d.rowid = r.fk_dispositif';
	$sql .= ' WHERE r.fk_project = '.((int) $project->id).' AND d.entity IN ('.getEntity('dispositif').')';
	$sql .= ' AND r.pertinence > 0 AND d.status NOT IN ('.Dispositif::STATUS_ASIDE.', '.Dispositif::STATUS_CLOSED.')';
	$sql .= ' ORDER BY r.pertinence DESC, d.date_limite IS NULL, d.date_limite ASC';
	$resql = $db->query($sql);
	print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
	print '<tr class="liste_titre"><th>'.$langs->trans('FundingScheme').'</th><th class="center">'.$langs->trans('Relevance').'</th><th>'.$langs->trans('Reasons').'</th>';
	print '<th class="right">'.$langs->trans('PossibleAmount').'</th><th>'.$langs->trans('Decision').'</th><th class="right">'.$langs->trans('DepositDeadline').'</th><th class="right">'.$langs->trans('Status').'</th></tr>';
	$num = 0;
	while ($resql && ($obj = $db->fetch_object($resql))) {
		$scheme = new Dispositif($db);
		$scheme->fetch((int) $obj->rowid);
		$deadline = $scheme->date_limite;
		print '<tr class="oddeven"><td class="tdoverflowmax300">'.$scheme->getNomUrl(1).' '.dol_escape_htmltag($scheme->label).'</td>';
		print '<td class="center">'.dolGetBadge($langs->trans(Dispositif::RELEVANCE[(int) $obj->pertinence]), '', $badge[(int) $obj->pertinence]).'</td>';
		print '<td class="small">'.dol_htmlentitiesbr($obj->raisons).'</td>';
		print '<td class="right nowraponall">'.($obj->montant_possible !== null ? price((float) $obj->montant_possible, 0, $langs, 1, -1, 0, $conf->currency) : '').'</td>';
		print '<td>'.$langs->trans(Dispositif::DECISIONS[$obj->decision] ?? $obj->decision).'</td>';
		print '<td class="right nowraponall'.($deadline && $deadline < dol_now() ? ' error' : '').'">'.dol_print_date($deadline, 'day').'</td>';
		print '<td class="right">'.$scheme->getLibStatut(5).'</td></tr>';
		$num++;
	}
	if (!$num) {
		print '<tr class="oddeven"><td colspan="7" class="opacitymedium">'.$langs->trans('NoSchemeForProject').'</td></tr>';
	}
	print '</table></div><br>';
}

// Subsidies of this project: carried by it, or with a share on it
if ($cansubsidies) {
	print load_fiche_titre($langs->trans('SubsidiesOfProject'), '', 'fa-hand-holding-heart');
	$sql = 'SELECT s.rowid FROM '.MAIN_DB_PREFIX.'subventions_subvention as s';
	$sql .= ' WHERE s.entity IN ('.getEntity('subvention').') AND (s.fk_project = '.((int) $project->id);
	$sql .= ' OR EXISTS (SELECT 1 FROM '.MAIN_DB_PREFIX.'subventions_subvention_projet as sp WHERE sp.fk_subvention = s.rowid AND sp.fk_project = '.((int) $project->id).'))';
	$sql .= ' ORDER BY s.rowid DESC';
	$resql = $db->query($sql);
	print '<table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('Ref').'</th><th>'.$langs->trans('Label').'</th><th class="right">'.$langs->trans('DepositDeadline').'</th><th class="right">'.$langs->trans('DepositDate').'</th><th>'.$langs->trans('FunderFileRef').'</th>';
	print '<th class="right">'.$langs->trans('AmountRequested').'</th><th class="right">'.$langs->trans('AmountAccepted').'</th><th class="right">'.$langs->trans('Status').'</th></tr>';
	$num = 0;
	while ($resql && ($obj = $db->fetch_object($resql))) {
		$sub = new Subvention($db);
		$sub->fetch((int) $obj->rowid);
		print '<tr class="oddeven"><td>'.$sub->getNomUrl(1).'</td><td class="tdoverflowmax300">'.dol_escape_htmltag($sub->label).'</td>';
		print '<td class="right">'.dol_print_date($sub->date_limite_depot, 'day').'</td>';
		print '<td class="right">'.dol_print_date($sub->date_depot, 'day').'</td><td class="tdoverflowmax150">'.dol_escape_htmltag((string) $sub->ref_financeur).'</td>';
		print '<td class="right">'.price((float) $sub->montant_dem, 0, $langs, 1, -1, 0, $conf->currency).'</td>';
		print '<td class="right">'.price((float) $sub->montant_acc, 0, $langs, 1, -1, 0, $conf->currency).'</td>';
		print '<td class="right">'.$sub->getLibStatut(5).'</td></tr>';
		$num++;
	}
	if (!$num) {
		print '<tr class="oddeven"><td colspan="8" class="opacitymedium">'.$langs->trans('NoSubsidy').'</td></tr>';
	}
	print '</table>';
}

llxFooter();
$db->close();
