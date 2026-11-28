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
 * \file    dispositif_card.php
 * \ingroup subventions
 * \brief   Card of a funding scheme: its fields, its watch status, its review
 *          per project, the subsidies made from it (fork le-feu-du-renard)
 */

$res = 0;
if (!$res && file_exists("../main.inc.php")) {
	$res = @include "../main.inc.php";
}
if (!$res && file_exists("../../main.inc.php")) {
	$res = @include "../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formprojet.class.php';
require_once DOL_DOCUMENT_ROOT.'/projet/class/project.class.php';
dol_include_once('/subventions/class/dispositif.class.php');
dol_include_once('/subventions/class/subvention.class.php');
dol_include_once('/subventions/lib/subventions_dispositif.lib.php');

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 */

$langs->loadLangs(array('subventions@subventions', 'projects', 'other'));

$id = GETPOSTINT('id');
$ref = GETPOST('ref', 'alpha');
$action = GETPOST('action', 'aZ09');
$confirm = GETPOST('confirm', 'alpha');
$cancel = GETPOST('cancel', 'aZ09');
$backtopage = GETPOST('backtopage', 'alpha');
$backtopageforcancel = GETPOST('backtopageforcancel', 'alpha');

$object = new Dispositif($db);
$hookmanager->initHooks(array('dispositifcard', 'globalcard'));

if ($id > 0 || !empty($ref)) {
	if ($object->fetch($id, $ref) <= 0) {
		accessforbidden($langs->trans('ErrorRecordNotFound'));
	}
	$id = $object->id;
}

$permissiontoread = $user->hasRight('subventions', 'dispositif', 'read');
$permissiontoadd = $user->hasRight('subventions', 'dispositif', 'write');
$permissiontodelete = $user->hasRight('subventions', 'dispositif', 'delete');
$permissiontomakesubsidy = $permissiontoadd && $user->hasRight('subventions', 'subvention', 'write');
if (!isModEnabled('subventions') || !$permissiontoread) {
	accessforbidden();
}
$upload_dir = $conf->subventions->multidir_output[isset($object->entity) ? $object->entity : 1].'/dispositif';


/*
 * Actions
 */

$parameters = array();
$reshook = $hookmanager->executeHooks('doActions', $parameters, $object, $action);
if ($reshook < 0) {
	setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
}
if (empty($reshook)) {
	$backurlforlist = dol_buildpath('/subventions/dispositif_list.php', 1);
	if (empty($backtopage) || ($cancel && empty($id))) {
		if (empty($id) && (($action != 'add' && $action != 'create') || $cancel)) {
			$backtopage = $backurlforlist;
		} else {
			$backtopage = dol_buildpath('/subventions/dispositif_card.php', 1).'?id='.((!empty($id) && $id > 0) ? $id : '__ID__');
		}
	}
	$triggermodname = 'DISPOSITIF_MODIFY';

	// Create, update, delete (generic)
	include DOL_DOCUMENT_ROOT.'/core/actions_addupdatedelete.inc.php';

	// Watch status
	if ($action == 'setwatch' && $permissiontoadd && $object->id > 0) {
		$result = $object->setWatchStatus($user, GETPOSTINT('watch'));
		if ($result < 0) {
			setEventMessages($object->error, $object->errors, 'errors');
		}
		header('Location: '.$_SERVER['PHP_SELF'].'?id='.$object->id);
		exit;
	}
	if ($action == 'confirm_setaside' && $confirm == 'yes' && $permissiontoadd && $object->id > 0) {
		if ($object->setAside($user, GETPOST('reason', 'alphanohtml')) < 0) {
			setEventMessages($object->error, $object->errors, 'errors');
		}
		header('Location: '.$_SERVER['PHP_SELF'].'?id='.$object->id);
		exit;
	}

	// Review of a project
	if ($action == 'savereview' && $permissiontoadd && $object->id > 0) {
		$projectid = GETPOSTINT('review_project');
		if ($projectid <= 0) {
			setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentitiesnoconv('Project')), null, 'errors');
		} else {
			$amount = GETPOST('review_amount', 'alpha');
			$result = $object->setReview($user, $projectid, GETPOSTINT('review_pertinence'), GETPOST('review_reasons', 'restricthtml'), $amount !== '' ? price2num($amount) : null, GETPOST('review_decision', 'aZ09'));
			if ($result < 0) {
				setEventMessages($langs->trans($object->error), null, 'errors');
			} else {
				header('Location: '.$_SERVER['PHP_SELF'].'?id='.$object->id.'#reviews');
				exit;
			}
		}
	}
	if ($action == 'confirm_deletereview' && $confirm == 'yes' && $permissiontoadd && $object->id > 0) {
		$object->deleteReview(GETPOSTINT('project'));
		header('Location: '.$_SERVER['PHP_SELF'].'?id='.$object->id.'#reviews');
		exit;
	}

	// A subsidy from this scheme for a project
	if ($action == 'makesubsidy' && $permissiontomakesubsidy && $object->id > 0) {
		$subid = $object->createSubsidy($user, GETPOSTINT('project'));
		if ($subid > 0) {
			header('Location: '.dol_buildpath('/subventions/subvention_card.php', 1).'?id='.$subid);
			exit;
		}
		setEventMessages($langs->trans($object->error), $object->errors, 'errors');
	}
}


/*
 * View
 */

$form = new Form($db);
$formproject = new FormProjets($db);
$title = $langs->trans('FundingScheme');
llxHeader('', $title, '', '', 0, 0, '', '', '', 'mod-subventions page-dispositif-card');

if ($action == 'create') {
	if (empty($permissiontoadd)) {
		accessforbidden('NotEnoughPermissions', 0, 1);
	}
	print load_fiche_titre($langs->trans('NewFundingScheme'), '', $object->picto);
	print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="action" value="add">';
	print '<input type="hidden" name="backtopage" value="'.dol_escape_htmltag($backtopage).'">';
	print dol_get_fiche_head(array(), '');
	print '<table class="border centpercent tableforfieldcreate">'."\n";
	include DOL_DOCUMENT_ROOT.'/core/tpl/commonfields_add.tpl.php';
	print '</table>'."\n";
	print dol_get_fiche_end();
	print $form->buttonsSaveCancel('Create');
	print '</form>';
	dol_set_focus('input[name="label"]');
}

if (($id || $ref) && $action == 'edit') {
	print load_fiche_titre($langs->trans('FundingScheme'), '', $object->picto);
	print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="action" value="update">';
	print '<input type="hidden" name="id" value="'.$object->id.'">';
	print dol_get_fiche_head();
	print '<table class="border centpercent tableforfieldedit">'."\n";
	include DOL_DOCUMENT_ROOT.'/core/tpl/commonfields_edit.tpl.php';
	print '</table>';
	print dol_get_fiche_end();
	print $form->buttonsSaveCancel();
	print '</form>';
}

if ($object->id > 0 && (empty($action) || ($action != 'edit' && $action != 'create'))) {
	$head = dispositifPrepareHead($object);
	print dol_get_fiche_head($head, 'card', $langs->trans('FundingScheme'), -1, $object->picto);

	$formconfirm = '';
	if ($action == 'delete') {
		$formconfirm = $form->formconfirm($_SERVER['PHP_SELF'].'?id='.$object->id, $langs->trans('DeleteFundingScheme'), $langs->trans('ConfirmDeleteObject'), 'confirm_delete', '', 0, 1);
	}
	if ($action == 'setaside') {
		$formquestion = array(array('type' => 'text', 'name' => 'reason', 'label' => $langs->trans('SchemeAsideReason'), 'value' => '', 'morecss' => 'minwidth300'));
		$formconfirm = $form->formconfirm($_SERVER['PHP_SELF'].'?id='.$object->id, $langs->trans('SetAside'), $langs->trans('ConfirmSetAsideScheme'), 'confirm_setaside', $formquestion, 'yes', 1, 220);
	}
	if ($action == 'deletereview') {
		$formconfirm = $form->formconfirm($_SERVER['PHP_SELF'].'?id='.$object->id.'&project='.GETPOSTINT('project'), $langs->trans('DeleteReview'), $langs->trans('ConfirmDeleteReview'), 'confirm_deletereview', '', 0, 1);
	}
	print $formconfirm;

	$linkback = '<a href="'.dol_buildpath('/subventions/dispositif_list.php', 1).'?restore_lastsearch_values=1">'.$langs->trans('BackToList').'</a>';
	$morehtmlref = '<div class="refidno">'.dol_escape_htmltag($object->label).'</div>';
	dol_banner_tab($object, 'ref', $linkback, 1, 'ref', 'ref', $morehtmlref);

	print '<div class="fichecenter"><div class="fichehalfleft"><div class="underbanner clearboth"></div>';
	print '<table class="border centpercent tableforfield">'."\n";
	$keyforbreak = 'montant_max';
	include DOL_DOCUMENT_ROOT.'/core/tpl/commonfields_view.tpl.php';
	print '</table></div></div><div class="clearboth"></div>';
	print dol_get_fiche_end();

	// Buttons
	print '<div class="tabsAction">'."\n";
	$status = (int) $object->status;
	if ($status === Dispositif::STATUS_NEW) {
		print dolGetButtonAction('', $langs->trans('ToStudy'), 'default', $_SERVER['PHP_SELF'].'?id='.$object->id.'&action=setwatch&watch='.Dispositif::STATUS_STUDY.'&token='.newToken(), '', $permissiontoadd);
	}
	if (in_array($status, array(Dispositif::STATUS_NEW, Dispositif::STATUS_STUDY), true)) {
		print dolGetButtonAction('', $langs->trans('Retain'), 'default', $_SERVER['PHP_SELF'].'?id='.$object->id.'&action=setwatch&watch='.Dispositif::STATUS_RETAINED.'&token='.newToken(), '', $permissiontoadd);
	}
	if ($status !== Dispositif::STATUS_ASIDE) {
		print dolGetButtonAction('', $langs->trans('SetAside'), 'default', $_SERVER['PHP_SELF'].'?id='.$object->id.'&action=setaside&token='.newToken(), '', $permissiontoadd);
	}
	if ($status !== Dispositif::STATUS_CLOSED && $status !== Dispositif::STATUS_ASIDE) {
		print dolGetButtonAction('', $langs->trans('CloseScheme'), 'default', $_SERVER['PHP_SELF'].'?id='.$object->id.'&action=setwatch&watch='.Dispositif::STATUS_CLOSED.'&token='.newToken(), '', $permissiontoadd);
	}
	if (in_array($status, array(Dispositif::STATUS_ASIDE, Dispositif::STATUS_CLOSED, Dispositif::STATUS_RETAINED), true)) {
		print dolGetButtonAction('', $langs->trans('BackToStudy'), 'default', $_SERVER['PHP_SELF'].'?id='.$object->id.'&action=setwatch&watch='.Dispositif::STATUS_STUDY.'&token='.newToken(), '', $permissiontoadd);
	}
	print dolGetButtonAction('', $langs->trans('Modify'), 'default', $_SERVER['PHP_SELF'].'?id='.$object->id.'&action=edit&token='.newToken(), '', $permissiontoadd);
	print dolGetButtonAction('', $langs->trans('Delete'), 'delete', $_SERVER['PHP_SELF'].'?id='.$object->id.'&action=delete&token='.newToken(), '', $permissiontodelete);
	print '</div>'."\n";

	// Review per project
	$reviews = $object->getReviews();
	print '<div id="reviews"></div>';
	print load_fiche_titre($langs->trans('SchemeReviews'), '', 'project');
	print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
	print '<tr class="liste_titre"><th>'.$langs->trans('Project').'</th><th class="center">'.$langs->trans('Relevance').'</th><th>'.$langs->trans('Reasons').'</th>';
	print '<th class="right">'.$langs->trans('PossibleAmount').'</th><th>'.$langs->trans('Decision').'</th><th>'.$langs->trans('ReviewedBy').'</th><th></th></tr>';
	$badge = array(0 => 'status9', 1 => 'status0', 2 => 'status1', 3 => 'status4');
	$projectstatic = new Project($db);
	foreach ($reviews as $review) {
		$projectstatic->id = $review['fk_project'];
		$projectstatic->ref = $review['project_ref'];
		$projectstatic->title = $review['project_title'];
		print '<tr class="oddeven"><td class="tdoverflowmax250">'.$projectstatic->getNomUrl(1).' '.dol_escape_htmltag($review['project_title']).'</td>';
		print '<td class="center">'.dolGetBadge($langs->trans(Dispositif::RELEVANCE[$review['pertinence']]), '', $badge[$review['pertinence']]).'</td>';
		print '<td class="small">'.dol_htmlentitiesbr($review['raisons']).'</td>';
		print '<td class="right nowraponall">'.($review['montant_possible'] !== null ? price($review['montant_possible'], 0, $langs, 1, -1, 0, $conf->currency) : '').'</td>';
		print '<td>'.$langs->trans(Dispositif::DECISIONS[$review['decision']] ?? $review['decision']).'</td>';
		print '<td class="small opacitymedium">'.dol_escape_htmltag($review['revu_par']).' '.dol_print_date($review['date_revue'], 'day').'</td>';
		print '<td class="right nowraponall">';
		if ($permissiontomakesubsidy && $review['pertinence'] > 0) {
			print '<a class="butActionSmall" href="'.$_SERVER['PHP_SELF'].'?id='.$object->id.'&action=makesubsidy&project='.$review['fk_project'].'&token='.newToken().'">'.$langs->trans('MakeSubsidy').'</a> ';
		}
		if ($permissiontoadd) {
			print '<a class="reposition editfielda" href="'.$_SERVER['PHP_SELF'].'?id='.$object->id.'&action=editreview&project='.$review['fk_project'].'&token='.newToken().'#reviewform">'.img_edit().'</a> ';
			print '<a href="'.$_SERVER['PHP_SELF'].'?id='.$object->id.'&action=deletereview&project='.$review['fk_project'].'&token='.newToken().'">'.img_delete().'</a>';
		}
		print '</td></tr>';
	}
	if (!$reviews) {
		print '<tr class="oddeven"><td colspan="7" class="opacitymedium">'.$langs->trans('NoSchemeReview').'</td></tr>';
	}
	print '</table></div>';

	// Form: add or change a review
	if ($permissiontoadd) {
		$editing = $action == 'editreview' && isset($reviews[GETPOSTINT('project')]) ? $reviews[GETPOSTINT('project')] : null;
		print '<form id="reviewform" method="POST" action="'.$_SERVER['PHP_SELF'].'?id='.$object->id.'">';
		print '<input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="savereview">';
		print '<table class="noborder centpercent"><tr class="liste_titre"><td colspan="5">'.$langs->trans($editing ? 'EditReview' : 'AddReview').'</td></tr><tr class="oddeven">';
		print '<td>'.($editing ? '<input type="hidden" name="review_project" value="'.$editing['fk_project'].'">'.dol_escape_htmltag($editing['project_ref'].' '.$editing['project_title']) : $formproject->select_projects(-1, 0, 'review_project', 0, 0, 1, 1, 0, 0, 0, '', 1, 0, 'maxwidth300')).'</td>';
		print '<td>'.$form->selectarray('review_pertinence', array_map(array($langs, 'trans'), Dispositif::RELEVANCE), $editing ? $editing['pertinence'] : 2).'</td>';
		print '<td><textarea name="review_reasons" class="quatrevingtpercent" rows="2" placeholder="'.dol_escape_htmltag($langs->trans('Reasons')).'">'.dol_escape_htmltag($editing ? $editing['raisons'] : '').'</textarea></td>';
		print '<td><input type="text" name="review_amount" class="maxwidth100" placeholder="'.dol_escape_htmltag($langs->trans('PossibleAmount')).'" value="'.($editing && $editing['montant_possible'] !== null ? price2num($editing['montant_possible']) : '').'"></td>';
		print '<td>'.$form->selectarray('review_decision', array_map(array($langs, 'trans'), Dispositif::DECISIONS), $editing ? $editing['decision'] : 'etudier').' <input type="submit" class="button small" value="'.dol_escape_htmltag($langs->trans('Save')).'"></td>';
		print '</tr></table></form>';
	}

	// Subsidies made from this scheme
	print '<br>'.load_fiche_titre($langs->trans('SubsidiesFromScheme'), '', 'fa-hand-holding-heart');
	print '<table class="noborder centpercent"><tr class="liste_titre"><th>'.$langs->trans('Ref').'</th><th>'.$langs->trans('Label').'</th><th>'.$langs->trans('Project').'</th><th class="right">'.$langs->trans('AmountRequested').'</th><th class="right">'.$langs->trans('Status').'</th></tr>';
	$subids = $object->getSubsidyIds();
	foreach ($subids as $subid) {
		$sub = new Subvention($db);
		$sub->fetch($subid);
		$projectstatic->id = $sub->fk_project;
		$projectstatic->ref = '';
		if ($sub->fk_project) {
			$projectstatic->fetch($sub->fk_project);
		}
		print '<tr class="oddeven"><td>'.$sub->getNomUrl(1).'</td><td class="tdoverflowmax300">'.dol_escape_htmltag($sub->label).'</td><td>'.($sub->fk_project ? $projectstatic->getNomUrl(1) : '').'</td>';
		print '<td class="right">'.price((float) $sub->montant_dem, 0, $langs, 1, -1, 0, $conf->currency).'</td><td class="right">'.$sub->getLibStatut(5).'</td></tr>';
	}
	if (!$subids) {
		print '<tr class="oddeven"><td colspan="5" class="opacitymedium">'.$langs->trans('NoSubsidy').'</td></tr>';
	}
	print '</table>';
}

llxFooter();
$db->close();
