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
 * \file    class/api_subventions.class.php
 * \ingroup subventions
 * \brief   REST API of the subsidies (fork le-feu-du-renard, 1.3.1-fdr.3),
 *          served under /api/index.php/subventions/...
 *
 * Subsidies (the requests), their fundings (one per funder), their shares on
 * the projects, and the kinds of funders. Every write goes through the
 * classes of the module, so the totals and the status of a subsidy are
 * recomputed as from the screens. Payments are read only: they are linked
 * to the bank, entered from the screens.
 */

use Luracast\Restler\RestException;

dol_include_once('/subventions/class/subvention.class.php');
dol_include_once('/subventions/class/financement.class.php');
dol_include_once('/subventions/class/subventionproject.class.php');
dol_include_once('/subventions/lib/subventions.lib.php');

/**
 * API class for the subsidies
 *
 * @access protected
 * @class  DolibarrApiAccess {@requires user,external}
 */
class Subventions extends DolibarrApi
{
	/** @var string[] Fields of a subsidy a client may write */
	private static $SUBSIDY_FIELDS = array('label', 'fk_soc', 'fk_project', 'description', 'evaluation', 'date_attendue', 'date_limite_depot', 'date_d_projet', 'date_f_projet', 'date_bilan', 'note_public', 'note_private');

	/** @var string[] Date fields, given as 'YYYY-MM-DD' or a timestamp */
	private static $DATE_FIELDS = array('date_attendue', 'date_limite_depot', 'date_d_projet', 'date_f_projet', 'date_bilan', 'date_engagement');

	/**
	 * Constructor
	 */
	public function __construct()
	{
		global $db;
		$this->db = $db;
	}

	// ---------------------------------------------------------------- subsidies

	/**
	 * List the subsidies
	 *
	 * @param string $status     Statuses, separated by commas (10 spotted, 0 draft, 1 deposited, 2 granted, 3 financed, 4 report sent, 5 closed, 6 refused, 7 archived, 9 canceled)
	 * @param int    $project    Id of a project: subsidies of this project or with a share on it
	 * @param string $sortfield  Sort field (t.rowid, t.ref, t.label, t.date_limite_depot, t.date_creation, t.status)
	 * @param string $sortorder  ASC or DESC
	 * @param int    $limit      Limit (100 by default)
	 * @param int    $page       Page, from 0
	 * @param string $sqlfilters Other criteria, Universal Search Syntax on the fields t.* ("(t.fk_soc:=:12)")
	 * @return array             Subsidies, without their fundings
	 *
	 * @url GET subsidies
	 * @throws RestException 400 Bad filter
	 * @throws RestException 403 Not allowed
	 */
	public function listSubsidies($status = '', $project = 0, $sortfield = 't.rowid', $sortorder = 'DESC', $limit = 100, $page = 0, $sqlfilters = '')
	{
		$this->requireRight('subvention', 'read');

		$sql = 'SELECT t.rowid FROM '.MAIN_DB_PREFIX.'subventions_subvention as t';
		$sql .= ' WHERE t.entity IN ('.getEntity('subvention').')';
		if ($status !== '') {
			$codes = array_filter(array_map('trim', explode(',', $status)), 'is_numeric');
			if (!$codes) {
				throw new RestException(400, 'status: numbers separated by commas');
			}
			$sql .= ' AND t.status IN ('.$this->db->sanitize(implode(',', array_map('intval', $codes))).')';
		}
		if ((int) $project > 0) {
			$sql .= ' AND (t.fk_project = '.((int) $project).' OR EXISTS (SELECT 1 FROM '.MAIN_DB_PREFIX.'subventions_subvention_projet as sp';
			$sql .= ' WHERE sp.fk_subvention = t.rowid AND sp.fk_project = '.((int) $project).'))';
		}
		if ($sqlfilters) {
			$errormessage = '';
			$sql .= forgeSQLFromUniversalSearchCriteria($sqlfilters, $errormessage);
			if ($errormessage) {
				throw new RestException(400, 'Error in sqlfilters: '.$errormessage);
			}
		}
		$allowedsort = array('t.rowid', 't.ref', 't.label', 't.date_limite_depot', 't.date_creation', 't.status');
		$sql .= $this->db->order(in_array($sortfield, $allowedsort, true) ? $sortfield : 't.rowid', strtoupper((string) $sortorder) === 'ASC' ? 'ASC' : 'DESC');
		$limit = max(1, min(1000, (int) $limit));
		$sql .= $this->db->plimit($limit, $limit * max(0, (int) $page));

		$resql = $this->db->query($sql);
		if (!$resql) {
			throw new RestException(503, 'Error when listing the subsidies: '.$this->db->lasterror());
		}
		$list = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$subsidy = new Subvention($this->db);
			if ($subsidy->fetch((int) $obj->rowid) > 0) {
				$list[] = $this->subsidyData($subsidy, false);
			}
		}

		return $list;
	}

	/**
	 * Get a subsidy, with its fundings, its shares on the projects and its payments
	 *
	 * @param int $id Id of the subsidy
	 * @return array
	 *
	 * @url GET subsidies/{id}
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 Not found
	 */
	public function getSubsidy($id)
	{
		$this->requireRight('subvention', 'read');

		return $this->subsidyData($this->fetchSubsidy($id), true);
	}

	/**
	 * Create a subsidy
	 *
	 * Fields: label (required), fk_soc (the applicant; the default applicant
	 * of the setup when omitted), fk_project, description, evaluation, dates
	 * ('YYYY-MM-DD'): date_limite_depot (deposit deadline), date_attendue,
	 * date_d_projet, date_f_projet, date_bilan; note_public, note_private;
	 * initial_status: 10 to create it spotted, 0 (default) for a draft.
	 *
	 * @param array $request_data Fields of the subsidy
	 * @return int                Id of the subsidy
	 *
	 * @url POST subsidies
	 * @throws RestException 400 Bad value
	 * @throws RestException 403 Not allowed
	 * @throws RestException 500 Error when creating
	 */
	public function postSubsidy($request_data = null)
	{
		$this->requireRight('subvention', 'write');

		$subsidy = new Subvention($this->db);
		$this->fill($subsidy, (array) $request_data, self::$SUBSIDY_FIELDS);
		if (isset($request_data['initial_status'])) {
			$initial = (int) $request_data['initial_status'];
			if (!in_array($initial, array(Subvention::STATUS_SPOTTED, Subvention::STATUS_DRAFT), true)) {
				throw new RestException(400, 'initial_status: 10 (spotted) or 0 (draft)');
			}
			$subsidy->initial_status = $initial;
		}
		if (trim((string) $subsidy->label) === '') {
			throw new RestException(400, 'label is required');
		}
		if (empty($subsidy->fk_soc) && getDolGlobalInt('SUBVENTIONS_DEFAULT_SOCID') <= 0) {
			throw new RestException(400, 'fk_soc is required (no default applicant in the setup)');
		}
		$this->checkProject($subsidy->fk_project);

		if ($subsidy->create(DolibarrApiAccess::$user) <= 0) {
			throw new RestException(500, 'Error when creating the subsidy', array_merge(array($subsidy->error), (array) $subsidy->errors));
		}

		return (int) $subsidy->id;
	}

	/**
	 * Update a subsidy (not its status: see its actions)
	 *
	 * @param int   $id           Id of the subsidy
	 * @param array $request_data Fields to change (as in POST subsidies, without initial_status)
	 * @return array              The subsidy
	 *
	 * @url PUT subsidies/{id}
	 * @throws RestException 400 Bad value
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 Not found
	 * @throws RestException 409 Closed or archived
	 * @throws RestException 500 Error when updating
	 */
	public function putSubsidy($id, $request_data = null)
	{
		$this->requireRight('subvention', 'write');

		$subsidy = $this->fetchSubsidy($id);
		if (in_array((int) $subsidy->status, array(Subvention::STATUS_CLOTURED, Subvention::STATUS_ARCHIVED), true)) {
			throw new RestException(409, 'A closed or archived subsidy cannot be changed');
		}
		$this->fill($subsidy, (array) $request_data, self::$SUBSIDY_FIELDS);
		if (trim((string) $subsidy->label) === '') {
			throw new RestException(400, 'label cannot be empty');
		}
		$this->checkProject($subsidy->fk_project);
		if ($subsidy->update(DolibarrApiAccess::$user) <= 0) {
			throw new RestException(500, 'Error when updating the subsidy', array_merge(array($subsidy->error), (array) $subsidy->errors));
		}

		return $this->subsidyData($this->fetchSubsidy($id), true);
	}

	/**
	 * Delete a subsidy, with its fundings and its shares; refused once a payment is received
	 *
	 * @param int $id Id of the subsidy
	 * @return array  Result
	 *
	 * @url DELETE subsidies/{id}
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 Not found
	 * @throws RestException 409 Payments received
	 * @throws RestException 500 Error when deleting
	 */
	public function deleteSubsidy($id)
	{
		$this->requireRight('subvention', 'delete');
		$subsidy = $this->fetchSubsidy($id);
		$resql = $this->db->query('SELECT COUNT(*) as nb FROM '.MAIN_DB_PREFIX.'subventions_paiement WHERE fk_sub = '.((int) $subsidy->id));
		$obj = $resql ? $this->db->fetch_object($resql) : null;
		if ($obj && (int) $obj->nb > 0) {
			throw new RestException(409, 'Payments were received for this subsidy: it cannot be deleted');
		}
		$this->db->begin();
		$shares = new SubventionProject($this->db);
		foreach ((array) $shares->fetchAllBySubvention($subsidy->id) as $share) {
			if ($share->delete(DolibarrApiAccess::$user) <= 0) {
				$this->db->rollback();
				throw new RestException(500, 'Error when deleting a share', array($share->error));
			}
		}
		$resql = $this->db->query('SELECT rowid FROM '.MAIN_DB_PREFIX.'subventions_financement WHERE fk_sub = '.((int) $subsidy->id));
		while ($resql && ($row = $this->db->fetch_object($resql))) {
			$funding = new Financement($this->db);
			if ($funding->fetch((int) $row->rowid) <= 0 || $funding->delete(DolibarrApiAccess::$user) <= 0) {
				$this->db->rollback();
				throw new RestException(500, 'Error when deleting a funding', array($funding->error));
			}
		}
		$subsidy = $this->fetchSubsidy($id);
		if ($subsidy->delete(DolibarrApiAccess::$user) <= 0) {
			$this->db->rollback();
			throw new RestException(500, 'Error when deleting the subsidy', array_merge(array($subsidy->error), (array) $subsidy->errors));
		}
		$this->db->commit();

		return array('success' => array('code' => 200, 'message' => 'Subsidy deleted'));
	}

	/**
	 * Prepare the request of a spotted subsidy: it becomes a draft
	 *
	 * @param int $id Id of the subsidy
	 * @return array  The subsidy
	 *
	 * @url POST subsidies/{id}/prepare
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 Not found
	 * @throws RestException 409 Not spotted
	 */
	public function prepareSubsidy($id)
	{
		return $this->transition($id, 'prepare', 'Only a spotted subsidy can be prepared');
	}

	/**
	 * Put a draft subsidy back to spotted
	 *
	 * @param int $id Id of the subsidy
	 * @return array  The subsidy
	 *
	 * @url POST subsidies/{id}/spot
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 Not found
	 * @throws RestException 409 Not a draft
	 */
	public function spotSubsidy($id)
	{
		return $this->transition($id, 'spot', 'Only a draft can go back to spotted');
	}

	/**
	 * Deposit a prepared subsidy (draft to deposited); its fundings are deposited one by one
	 *
	 * @param int $id Id of the subsidy
	 * @return array  The subsidy
	 *
	 * @url POST subsidies/{id}/deposit
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 Not found
	 * @throws RestException 409 Not a draft
	 */
	public function depositSubsidy($id)
	{
		$subsidy = $this->fetchSubsidy($id);
		if ((int) $subsidy->status !== Subvention::STATUS_DRAFT) {
			$this->requireRight('subvention', 'write');
			throw new RestException(409, 'Only a draft can be deposited (prepare a spotted one first)');
		}

		return $this->transition($id, 'validate', 'Only a draft can be deposited');
	}

	/**
	 * Set a subsidy aside (canceled): a spotted one not followed, or a request withdrawn
	 *
	 * @param int $id Id of the subsidy
	 * @return array  The subsidy
	 *
	 * @url POST subsidies/{id}/setaside
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 Not found
	 * @throws RestException 409 Already canceled, archived or paid
	 */
	public function setAsideSubsidy($id)
	{
		return $this->transition($id, 'cancel', 'This subsidy cannot be set aside (canceled, archived, or payments received)');
	}

	// ------------------------------------------------------------------ fundings

	/**
	 * Add a funding to a subsidy: one funder, the amount asked
	 *
	 * Fields: fk_sub (the subsidy, required), fk_soc (the funder, a third
	 * party, required), fk_financeur (kind of funder: its code, SF_REG,
	 * SF_PRI..., or its id; see GET funders; required), montant_dem (amount
	 * asked), note_public, note_private.
	 *
	 * @param array $request_data Fields of the funding
	 * @return int                Id of the funding
	 *
	 * @url POST fundings
	 * @throws RestException 400 Bad value
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 Subsidy not found
	 * @throws RestException 500 Error when creating
	 */
	public function postFunding($request_data = null)
	{
		$this->requireRight('financement', 'write');
		$data = (array) $request_data;

		$subsidy = $this->fetchSubsidy((int) ($data['fk_sub'] ?? 0));
		$funding = new Financement($this->db);
		$funding->fk_sub = $subsidy->id;
		$funding->fk_soc = (int) ($data['fk_soc'] ?? 0);
		if ($funding->fk_soc <= 0 || !$this->thirdpartyExists($funding->fk_soc)) {
			throw new RestException(400, 'fk_soc: the funder, an existing third party');
		}
		$funding->fk_financeur = $this->funderKind($data['fk_financeur'] ?? '');
		if (isset($data['montant_dem'])) {
			if (!is_numeric($data['montant_dem']) || (float) $data['montant_dem'] < 0) {
				throw new RestException(400, 'montant_dem: a positive amount');
			}
			$funding->montant_dem = (float) price2num($data['montant_dem']);
		}
		foreach (array('note_public', 'note_private') as $field) {
			if (isset($data[$field])) {
				$funding->$field = $this->_checkValForAPI($field, $data[$field], $funding);
			}
		}

		if ($funding->create(DolibarrApiAccess::$user) <= 0) {
			throw new RestException(500, 'Error when creating the funding', array_merge(array($funding->error), (array) $funding->errors));
		}

		return (int) $funding->id;
	}

	/**
	 * Get a funding
	 *
	 * @param int $id Id of the funding
	 * @return array
	 *
	 * @url GET fundings/{id}
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 Not found
	 */
	public function getFunding($id)
	{
		$this->requireRight('financement', 'read');

		return $this->fundingData($this->fetchFunding($id));
	}

	/**
	 * Deposit a funding (draft to deposited)
	 *
	 * @param int $id Id of the funding
	 * @return array  The funding
	 *
	 * @url POST fundings/{id}/deposit
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 Not found
	 * @throws RestException 409 Not a draft
	 */
	public function depositFunding($id)
	{
		$this->requireRight('financement', 'write');
		$funding = $this->fetchFunding($id);
		if ((int) $funding->status !== Financement::STATUS_DRAFT) {
			throw new RestException(409, 'Only a draft funding can be deposited');
		}
		if ($funding->validate(DolibarrApiAccess::$user) <= 0) {
			throw new RestException(500, 'Error when depositing the funding', array_merge(array($funding->error), (array) $funding->errors));
		}

		return $this->fundingData($this->fetchFunding($id));
	}

	/**
	 * Grant a deposited funding: the date of the decision and the amount granted
	 *
	 * @param int    $id     Id of the funding
	 * @param string $date   Date of the decision, 'YYYY-MM-DD' {@from body}
	 * @param float  $amount Amount granted; the amount asked when omitted {@from body}
	 * @return array         The funding
	 *
	 * @url POST fundings/{id}/grant
	 * @throws RestException 400 Bad value
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 Not found
	 * @throws RestException 409 Not deposited
	 */
	public function grantFunding($id, $date, $amount = null)
	{
		$this->requireRight('financement', 'write');
		$funding = $this->fetchFunding($id);
		if ((int) $funding->status !== Financement::STATUS_DEPOSITED) {
			throw new RestException(409, 'Only a deposited funding can be granted');
		}
		if ($amount !== null && (!is_numeric($amount) || (float) $amount < 0)) {
			throw new RestException(400, 'amount: a positive amount');
		}
		if ($funding->accept(DolibarrApiAccess::$user, $this->day($date, 'date'), $amount === null ? null : (float) $amount) <= 0) {
			throw new RestException(500, 'Error when granting the funding', array_merge(array($funding->error), (array) $funding->errors));
		}

		return $this->fundingData($this->fetchFunding($id));
	}

	/**
	 * Refuse a deposited funding: the date of the decision
	 *
	 * @param int    $id   Id of the funding
	 * @param string $date Date of the decision, 'YYYY-MM-DD' {@from body}
	 * @return array       The funding
	 *
	 * @url POST fundings/{id}/refuse
	 * @throws RestException 400 Bad value
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 Not found
	 * @throws RestException 409 Not deposited
	 */
	public function refuseFunding($id, $date)
	{
		$this->requireRight('financement', 'write');
		$funding = $this->fetchFunding($id);
		if ((int) $funding->status !== Financement::STATUS_DEPOSITED) {
			throw new RestException(409, 'Only a deposited funding can be refused');
		}
		if ($funding->refuse(DolibarrApiAccess::$user, $this->day($date, 'date')) <= 0) {
			throw new RestException(500, 'Error when refusing the funding', array_merge(array($funding->error), (array) $funding->errors));
		}

		return $this->fundingData($this->fetchFunding($id));
	}

	/**
	 * Kinds of funders (dictionary of the module): State, Region, foundation...
	 *
	 * @return array Code, label and id of each active kind
	 *
	 * @url GET funders
	 * @throws RestException 403 Not allowed
	 */
	public function listFunderKinds()
	{
		$this->requireRight('financement', 'read');
		$sql = 'SELECT rowid, ref, label FROM '.MAIN_DB_PREFIX.'c_subventions_financeur WHERE active = 1 ORDER BY position, rowid';
		$resql = $this->db->query($sql);
		if (!$resql) {
			throw new RestException(503, $this->db->lasterror());
		}
		$list = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$list[] = array('id' => (int) $obj->rowid, 'code' => $obj->ref, 'label' => $obj->label);
		}

		return $list;
	}

	// ---------------------------------------------------- shares on the projects

	/**
	 * Add the share of a subsidy on a project (counted in the project once the subsidy is granted)
	 *
	 * @param int    $id      Id of the subsidy
	 * @param int    $project Id of the project {@from body}
	 * @param float  $amount  Amount of the share {@from body}
	 * @param int    $year    Financial year of the share {@from body}
	 * @param int    $months  Number of months {@from body}
	 * @param string $note    Note {@from body}
	 * @return int            Id of the share
	 *
	 * @url POST subsidies/{id}/allocations
	 * @throws RestException 400 Bad value
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 Not found
	 * @throws RestException 409 The project has already a share of this subsidy for this year
	 */
	public function postAllocation($id, $project, $amount, $year = 0, $months = 0, $note = '')
	{
		$this->requireRight('subvention', 'write');
		$subsidy = $this->fetchSubsidy($id);
		$this->checkProject((int) $project, true);
		if (!is_numeric($amount) || (float) $amount <= 0) {
			throw new RestException(400, 'amount: a positive amount');
		}
		$share = new SubventionProject($this->db);
		$share->fk_subvention = $subsidy->id;
		$share->fk_project = (int) $project;
		$share->amount = (float) price2num($amount);
		$share->annee = (int) $year > 0 ? (int) $year : null;
		$share->nb_mois = (int) $months > 0 ? (int) $months : null;
		$share->note = dol_string_nohtmltag((string) $note);
		if ($share->create(DolibarrApiAccess::$user) <= 0) {
			if (strpos((string) $share->error, 'Duplicate') !== false || strpos((string) $share->error, 'uk_subventions_sub_proj') !== false) {
				throw new RestException(409, 'This project has already a share of this subsidy for this year');
			}
			throw new RestException(500, 'Error when adding the share', array_merge(array($share->error), (array) $share->errors));
		}

		return (int) $share->id;
	}

	/**
	 * Remove the share of a subsidy on a project
	 *
	 * @param int $id    Id of the subsidy
	 * @param int $share Id of the share
	 * @return array     Result
	 *
	 * @url DELETE subsidies/{id}/allocations/{share}
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 Not found
	 */
	public function deleteAllocation($id, $share)
	{
		$this->requireRight('subvention', 'write');
		$subsidy = $this->fetchSubsidy($id);
		$object = new SubventionProject($this->db);
		if ($object->fetch((int) $share) <= 0 || (int) $object->fk_subvention !== (int) $subsidy->id) {
			throw new RestException(404, 'Share not found on this subsidy');
		}
		if ($object->delete(DolibarrApiAccess::$user) <= 0) {
			throw new RestException(500, 'Error when removing the share', array_merge(array($object->error), (array) $object->errors));
		}

		return array('success' => array('code' => 200, 'message' => 'Share removed'));
	}

	// ------------------------------------------------------------------ helpers

	/**
	 * @param string $object subvention, financement or paiement
	 * @param string $right  read, write or delete
	 * @return void
	 * @throws RestException 403
	 */
	private function requireRight($object, $right)
	{
		if (!DolibarrApiAccess::$user->hasRight('subventions', $object, $right)) {
			throw new RestException(403, 'Right subventions/'.$object.'/'.$right.' missing');
		}
	}

	/**
	 * @param int $id Id of the subsidy
	 * @return Subvention
	 * @throws RestException 403|404
	 */
	private function fetchSubsidy($id)
	{
		$subsidy = new Subvention($this->db);
		if ((int) $id <= 0 || $subsidy->fetch((int) $id) <= 0) {
			throw new RestException(404, 'Subsidy not found');
		}
		if (!DolibarrApi::_checkAccessToResource('subvention', $subsidy->id, 'subventions_subvention')) {
			throw new RestException(403, 'Access to subsidy id='.$subsidy->id.' not allowed');
		}

		return $subsidy;
	}

	/**
	 * @param int $id Id of the funding
	 * @return Financement
	 * @throws RestException 403|404
	 */
	private function fetchFunding($id)
	{
		$funding = new Financement($this->db);
		if ((int) $id <= 0 || $funding->fetch((int) $id) <= 0) {
			throw new RestException(404, 'Funding not found');
		}
		if (!DolibarrApi::_checkAccessToResource('financement', $funding->id, 'subventions_financement')) {
			throw new RestException(403, 'Access to funding id='.$funding->id.' not allowed');
		}

		return $funding;
	}

	/**
	 * Run an action of a subsidy that changes its status
	 *
	 * @param int    $id       Id of the subsidy
	 * @param string $method   prepare, spot, validate or cancel
	 * @param string $conflict Message when nothing was done
	 * @return array           The subsidy
	 * @throws RestException
	 */
	private function transition($id, $method, $conflict)
	{
		$this->requireRight('subvention', 'write');
		$subsidy = $this->fetchSubsidy($id);
		$result = $subsidy->$method(DolibarrApiAccess::$user);
		if ($result < 0) {
			throw new RestException(500, 'Error: '.$method, array_merge(array($subsidy->error), (array) $subsidy->errors));
		}
		if ($result == 0) {
			throw new RestException(409, $conflict);
		}

		return $this->subsidyData($this->fetchSubsidy($id), true);
	}

	/**
	 * Copy the allowed fields of the request into the object
	 *
	 * @param CommonObject $object  Object
	 * @param array        $data    Request
	 * @param string[]     $allowed Fields a client may write
	 * @return void
	 * @throws RestException 400 Unknown or bad field
	 */
	private function fill($object, $data, $allowed)
	{
		foreach ($data as $field => $value) {
			if ($field === 'initial_status') {
				continue;
			}
			if (!in_array($field, $allowed, true)) {
				throw new RestException(400, 'Field '.$field.' cannot be written');
			}
			if (in_array($field, self::$DATE_FIELDS, true)) {
				$object->$field = ($value === null || $value === '') ? null : $this->day($value, $field);
			} elseif (in_array($field, array('fk_soc', 'fk_project'), true)) {
				$object->$field = ($value === null || $value === '') ? null : (int) $value;
				if ($field === 'fk_soc' && $object->$field && !$this->thirdpartyExists($object->$field)) {
					throw new RestException(400, 'fk_soc: no such third party');
				}
			} else {
				$object->$field = $this->_checkValForAPI($field, $value, $object);
			}
		}
	}

	/**
	 * A day given as 'YYYY-MM-DD' or as a timestamp
	 *
	 * @param mixed  $value Value
	 * @param string $field Field, for the message
	 * @return int          Timestamp at noon
	 * @throws RestException 400
	 */
	private function day($value, $field)
	{
		if (is_numeric($value) && (int) $value > 0) {
			return (int) $value;
		}
		if (is_string($value) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
			return dol_mktime(12, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1]);
		}
		throw new RestException(400, $field.": a date 'YYYY-MM-DD'");
	}

	/**
	 * @param int|null $project  Id of a project, or nothing
	 * @param bool     $required The project is required
	 * @return void
	 * @throws RestException 400
	 */
	private function checkProject($project, $required = false)
	{
		if (empty($project)) {
			if ($required) {
				throw new RestException(400, 'project is required');
			}
			return;
		}
		$resql = $this->db->query('SELECT rowid FROM '.MAIN_DB_PREFIX.'projet WHERE rowid = '.((int) $project).' AND entity IN ('.getEntity('project').')');
		if (!$resql || !$this->db->num_rows($resql)) {
			throw new RestException(400, 'No such project: '.((int) $project));
		}
	}

	/**
	 * @param int $socid Id of a third party
	 * @return bool
	 */
	private function thirdpartyExists($socid)
	{
		$resql = $this->db->query('SELECT rowid FROM '.MAIN_DB_PREFIX.'societe WHERE rowid = '.((int) $socid).' AND entity IN ('.getEntity('societe').')');

		return $resql && $this->db->num_rows($resql) > 0;
	}

	/**
	 * Id of a kind of funder, given by its code or its id
	 *
	 * @param mixed $value Code (SF_REG) or id
	 * @return int
	 * @throws RestException 400
	 */
	private function funderKind($value)
	{
		$where = is_numeric($value) ? 'rowid = '.((int) $value) : "ref = '".$this->db->escape((string) $value)."'";
		$resql = $this->db->query('SELECT rowid FROM '.MAIN_DB_PREFIX.'c_subventions_financeur WHERE active = 1 AND '.$where);
		$obj = $resql ? $this->db->fetch_object($resql) : null;
		if (!$obj) {
			throw new RestException(400, 'fk_financeur: a code or an id of GET subventions/funders');
		}

		return (int) $obj->rowid;
	}

	/**
	 * What a client sees of a subsidy
	 *
	 * @param Subvention $subsidy Subsidy
	 * @param bool       $full    With its fundings, shares and payments
	 * @return array
	 */
	private function subsidyData($subsidy, $full)
	{
		$data = array(
			'id' => (int) $subsidy->id,
			'ref' => $subsidy->ref,
			'label' => $subsidy->label,
			'status' => (int) $subsidy->status,
			'status_label' => html_entity_decode(strip_tags($subsidy->getLibStatut(1)), ENT_QUOTES, 'UTF-8'),
			'fk_soc' => $subsidy->fk_soc ? (int) $subsidy->fk_soc : null,
			'fk_project' => $subsidy->fk_project ? (int) $subsidy->fk_project : null,
			'date_limite_depot' => $this->dayOut($subsidy->date_limite_depot),
			'date_attendue' => $this->dayOut($subsidy->date_attendue),
			'date_d_projet' => $this->dayOut($subsidy->date_d_projet),
			'date_f_projet' => $this->dayOut($subsidy->date_f_projet),
			'date_bilan' => $this->dayOut($subsidy->date_bilan),
			'montant_dem' => (float) $subsidy->montant_dem,
			'montant_acc' => (float) $subsidy->montant_acc,
			'montant_fin' => (float) $subsidy->montant_fin,
			'montant_att' => (float) $subsidy->montant_att,
			'montant_ref' => (float) $subsidy->montant_ref,
			'description' => $subsidy->description,
		);
		if (!$full) {
			return $data;
		}
		$data['evaluation'] = $subsidy->evaluation;
		$data['note_public'] = $subsidy->note_public;
		if (DolibarrApiAccess::$user->hasRight('subventions', 'financement', 'read')) {
			$data['fundings'] = array();
			$resql = $this->db->query('SELECT rowid FROM '.MAIN_DB_PREFIX.'subventions_financement WHERE fk_sub = '.((int) $subsidy->id).' ORDER BY rowid');
			while ($resql && ($obj = $this->db->fetch_object($resql))) {
				$funding = new Financement($this->db);
				if ($funding->fetch((int) $obj->rowid) > 0) {
					$data['fundings'][] = $this->fundingData($funding);
				}
			}
		}
		$data['allocations'] = array();
		$shares = new SubventionProject($this->db);
		foreach ((array) $shares->fetchAllBySubvention($subsidy->id) as $share) {
			$data['allocations'][] = array(
				'id' => (int) $share->id,
				'fk_project' => (int) $share->fk_project,
				'project_ref' => $share->project_ref,
				'year' => $share->annee,
				'months' => $share->nb_mois,
				'amount' => (float) $share->amount,
				'note' => $share->note,
			);
		}
		if (DolibarrApiAccess::$user->hasRight('subventions', 'paiement', 'read')) {
			$data['payments'] = array();
			$resql = $this->db->query('SELECT rowid, ref, montant, datep, fk_fin FROM '.MAIN_DB_PREFIX.'subventions_paiement WHERE fk_sub = '.((int) $subsidy->id).' ORDER BY datep, rowid');
			while ($resql && ($obj = $this->db->fetch_object($resql))) {
				$data['payments'][] = array('id' => (int) $obj->rowid, 'ref' => $obj->ref, 'amount' => (float) $obj->montant, 'date' => $this->dayOut($this->db->jdate($obj->datep)), 'fk_fin' => $obj->fk_fin ? (int) $obj->fk_fin : null);
			}
		}

		return $data;
	}

	/**
	 * What a client sees of a funding
	 *
	 * @param Financement $funding Funding
	 * @return array
	 */
	private function fundingData($funding)
	{
		$kind = '';
		$resql = $this->db->query('SELECT ref FROM '.MAIN_DB_PREFIX.'c_subventions_financeur WHERE rowid = '.((int) $funding->fk_financeur));
		if ($resql && ($obj = $this->db->fetch_object($resql))) {
			$kind = $obj->ref;
		}

		return array(
			'id' => (int) $funding->id,
			'ref' => $funding->ref,
			'fk_sub' => (int) $funding->fk_sub,
			'fk_soc' => (int) $funding->fk_soc,
			'fk_financeur' => (int) $funding->fk_financeur,
			'funder_kind' => $kind,
			'status' => (int) $funding->status,
			'montant_dem' => (float) $funding->montant_dem,
			'montant_acc' => (float) $funding->montant_acc,
			'montant_fin' => (float) $funding->montant_fin,
			'montant_att' => (float) $funding->montant_att,
			'montant_ref' => (float) $funding->montant_ref,
			'date_engagement' => $this->dayOut($funding->date_engagement),
		);
	}

	/**
	 * @param int|string|null $ts Timestamp
	 * @return string|null       'YYYY-MM-DD'
	 */
	private function dayOut($ts)
	{
		return $ts ? dol_print_date($ts, '%Y-%m-%d') : null;
	}
}
