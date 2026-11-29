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
dol_include_once('/subventions/class/dispositif.class.php');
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
	private static $SUBSIDY_FIELDS = array('label', 'fk_soc', 'fk_project', 'description', 'evaluation', 'date_attendue', 'date_limite_depot', 'date_depot', 'ref_financeur', 'canal_depot', 'date_reponse_attendue', 'date_d_projet', 'date_f_projet', 'date_bilan', 'note_public', 'note_private');

	/** @var string[] Date fields, given as 'YYYY-MM-DD' or a timestamp */
	private static $DATE_FIELDS = array('date_attendue', 'date_limite_depot', 'date_depot', 'date_reponse_attendue', 'date_d_projet', 'date_f_projet', 'date_bilan', 'date_engagement', 'date_ouverture', 'date_limite', 'date_verification');

	/** @var string[] Fields of a funding scheme a client may write */
	private static $SCHEME_FIELDS = array('label', 'fk_soc', 'fk_financeur', 'nature', 'recurrence', 'date_ouverture', 'date_limite', 'prochaine_session', 'montant_min', 'montant_max', 'taux_max', 'cofinancement', 'association_eligible', 'porteurs_eligibles', 'depenses_eligibles', 'criteres', 'zone', 'description', 'url', 'contact_public', 'date_verification', 'note_public', 'note_private');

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
		$allowedsort = array('t.rowid', 't.ref', 't.label', 't.date_limite_depot', 't.date_depot', 't.date_reponse_attendue', 't.date_creation', 't.status');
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
	 * Deposit a prepared subsidy (draft to deposited); its fundings are deposited one by one.
	 * The deposit day is today, or the date given (a request deposited earlier).
	 *
	 * @param int    $id   Id of the subsidy
	 * @param string $date Day of the deposit, 'YYYY-MM-DD'; today when omitted {@from body}
	 * @return array       The subsidy
	 *
	 * @url POST subsidies/{id}/deposit
	 * @throws RestException 400 Bad date
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 Not found
	 * @throws RestException 409 Not a draft
	 */
	public function depositSubsidy($id, $date = '')
	{
		$subsidy = $this->fetchSubsidy($id);
		if ((int) $subsidy->status !== Subvention::STATUS_DRAFT) {
			$this->requireRight('subvention', 'write');
			throw new RestException(409, 'Only a draft can be deposited (prepare a spotted one first)');
		}
		$day = $date !== '' && $date !== null ? $this->day($date, 'date') : null;
		$data = $this->transition($id, 'validate', 'Only a draft can be deposited');
		if ($day) {
			$subsidy = $this->fetchSubsidy($id);
			$subsidy->date_depot = $day;
			if ($subsidy->update(DolibarrApiAccess::$user) <= 0) {
				throw new RestException(500, 'Error when setting the deposit day', array_merge(array($subsidy->error), (array) $subsidy->errors));
			}
			$data = $this->subsidyData($this->fetchSubsidy($id), true);
		}

		return $data;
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
	 * Record money of a granted funding that is already in the bank: a
	 * payment linked to the existing bank line, nothing written in the bank
	 * (the line keeps its own payment, its category and its reconciliation).
	 * Deleting the payment later keeps the bank line.
	 *
	 * @param int    $id        Id of the funding
	 * @param int    $bank_line Id of the bank line (a credit) {@from body}
	 * @param float  $amount    Part of the line for this funding; the whole line when omitted {@from body}
	 * @return array            The subsidy, with its payments
	 *
	 * @url POST fundings/{id}/received
	 * @throws RestException 400 Bad bank line or amount
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 Not found
	 * @throws RestException 409 Not granted, or bank line already linked
	 */
	public function receivedFunding($id, $bank_line, $amount = null)
	{
		$this->requireRight('paiement', 'write');
		$funding = $this->fetchFunding($id);
		if ((int) $funding->status !== Financement::STATUS_GRANTED) {
			throw new RestException(409, 'Only a granted funding receives money');
		}
		if (!isModEnabled('banque')) {
			throw new RestException(400, 'bank_line: the module Bank is off');
		}
		require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/account.class.php';
		$line = new AccountLine($this->db);
		if ((int) $bank_line <= 0 || $line->fetch((int) $bank_line) <= 0) {
			throw new RestException(400, 'bank_line: an existing bank line');
		}
		if ((float) $line->amount <= 0) {
			throw new RestException(400, 'bank_line: a credit (money received)');
		}
		$resql = $this->db->query('SELECT rowid FROM '.MAIN_DB_PREFIX.'subventions_paiement WHERE fk_bank = '.((int) $line->id));
		if ($resql && $this->db->num_rows($resql) > 0) {
			throw new RestException(409, 'bank_line: already linked to a payment of a subsidy');
		}
		$value = $amount === null ? (float) $line->amount : (float) $amount;
		if ($amount !== null && (!is_numeric($amount) || $value <= 0 || $value > (float) $line->amount)) {
			throw new RestException(400, 'amount: positive, at most the amount of the bank line');
		}

		dol_include_once('/subventions/class/paiement.class.php');
		$payment = new Paiement($this->db);
		$payment->fk_sub = (int) $funding->fk_sub;
		$payment->fk_fin = (int) $funding->id;
		$payment->fk_soc = (int) $funding->fk_soc;
		$payment->montant = $value;
		$payment->datep = $line->dateo;
		$payment->fk_account = (int) $line->fk_account;
		$payment->fk_bank = (int) $line->id;
		$resql = $this->db->query("SELECT id FROM ".MAIN_DB_PREFIX."c_paiement WHERE code = '".$this->db->escape((string) $line->fk_type)."' AND entity IN (".getEntity('c_paiement').")");
		if ($resql && ($obj = $this->db->fetch_object($resql))) {
			$payment->fk_paiement = (int) $obj->id;
		}
		if ($payment->create(DolibarrApiAccess::$user) <= 0) {
			throw new RestException(500, 'Error when recording the payment', array_merge(array($payment->error), (array) $payment->errors));
		}

		return $this->subsidyData($this->fetchSubsidy($funding->fk_sub), true);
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

	// -------------------------------------------------------- funding schemes

	/**
	 * List the funding schemes of the catalogue
	 *
	 * @param string $status          Watch statuses, separated by commas (0 new, 1 to study, 2 retained, 3 set aside, 4 closed)
	 * @param int    $project         Only the schemes reviewed for this project
	 * @param int    $min_relevance   With project: the minimum relevance (0 to 3)
	 * @param string $deadline_before Only the schemes whose deadline is before this day, 'YYYY-MM-DD'
	 * @param string $sqlfilters      Other criteria, Universal Search Syntax on the fields t.*
	 * @param int    $limit           Limit (100 by default)
	 * @param int    $page            Page, from 0
	 * @return array                  Schemes, with their reviews
	 *
	 * @url GET dispositifs
	 * @throws RestException 400 Bad filter
	 * @throws RestException 403 Not allowed
	 */
	public function listSchemes($status = '', $project = 0, $min_relevance = 0, $deadline_before = '', $sqlfilters = '', $limit = 100, $page = 0)
	{
		$this->requireRight('dispositif', 'read');
		$sql = 'SELECT t.rowid FROM '.MAIN_DB_PREFIX.'subventions_dispositif as t';
		$sql .= ' WHERE t.entity IN ('.getEntity('dispositif').')';
		if ($status !== '') {
			$codes = array_filter(array_map('trim', explode(',', $status)), 'is_numeric');
			if (!$codes) {
				throw new RestException(400, 'status: numbers separated by commas');
			}
			$sql .= ' AND t.status IN ('.$this->db->sanitize(implode(',', array_map('intval', $codes))).')';
		}
		if ((int) $project > 0) {
			$sql .= ' AND EXISTS (SELECT 1 FROM '.MAIN_DB_PREFIX.'subventions_dispositif_projet as r WHERE r.fk_dispositif = t.rowid';
			$sql .= ' AND r.fk_project = '.((int) $project).' AND r.pertinence >= '.((int) $min_relevance).')';
		}
		if ($deadline_before !== '') {
			$sql .= " AND t.date_limite IS NOT NULL AND t.date_limite <= '".$this->db->idate($this->day($deadline_before, 'deadline_before'))."'";
		}
		if ($sqlfilters) {
			$errormessage = '';
			$sql .= forgeSQLFromUniversalSearchCriteria($sqlfilters, $errormessage);
			if ($errormessage) {
				throw new RestException(400, 'Error in sqlfilters: '.$errormessage);
			}
		}
		$limit = max(1, min(1000, (int) $limit));
		$sql .= ' ORDER BY t.date_limite IS NULL, t.date_limite ASC, t.rowid DESC'.$this->db->plimit($limit, $limit * max(0, (int) $page));
		$resql = $this->db->query($sql);
		if (!$resql) {
			throw new RestException(503, $this->db->lasterror());
		}
		$list = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$scheme = new Dispositif($this->db);
			if ($scheme->fetch((int) $obj->rowid) > 0) {
				$list[] = $this->schemeData($scheme);
			}
		}

		return $list;
	}

	/**
	 * Get a funding scheme, with its reviews and its subsidies
	 *
	 * @param int $id Id of the scheme
	 * @return array
	 *
	 * @url GET dispositifs/{id}
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 Not found
	 */
	public function getScheme($id)
	{
		$this->requireRight('dispositif', 'read');

		return $this->schemeData($this->fetchScheme($id));
	}

	/**
	 * Add a funding scheme to the catalogue, by hand (status: to study)
	 *
	 * Fields: label (required), fk_soc (the funder), fk_financeur (kind: code
	 * or id), nature, recurrence, dates 'YYYY-MM-DD' (date_ouverture,
	 * date_limite, date_verification), prochaine_session, montant_min,
	 * montant_max, taux_max, cofinancement, association_eligible (1 yes, 0 no,
	 * 2 to check), porteurs_eligibles, depenses_eligibles, criteres, zone,
	 * description, url, contact_public, note_public, note_private.
	 *
	 * @param array $request_data Fields of the scheme
	 * @return int                Id of the scheme
	 *
	 * @url POST dispositifs
	 * @throws RestException 400 Bad value
	 * @throws RestException 403 Not allowed
	 * @throws RestException 500 Error when creating
	 */
	public function postScheme($request_data = null)
	{
		$this->requireRight('dispositif', 'write');
		$scheme = new Dispositif($this->db);
		$this->fillScheme($scheme, (array) $request_data);
		if (trim((string) $scheme->label) === '') {
			throw new RestException(400, 'label is required');
		}
		$scheme->status = Dispositif::STATUS_STUDY;
		if ($scheme->create(DolibarrApiAccess::$user) <= 0) {
			throw new RestException(500, 'Error when creating the scheme', array_merge(array($scheme->error), (array) $scheme->errors));
		}

		return (int) $scheme->id;
	}

	/**
	 * Create or refresh a scheme found by a source (the watch), keyed by source and source_id
	 *
	 * A new scheme is created with the status "new". An existing one gets only
	 * its empty fields, and its deadline, next session and date of check when
	 * they move; a scheme set aside or closed is left alone (excluded). The
	 * work of the team is never undone.
	 *
	 * @param array $request_data Fields of the scheme (as POST dispositifs), with source and source_id
	 * @return array              {"id": id, "action": created | updated | unchanged | excluded}
	 *
	 * @url POST dispositifs/import
	 * @throws RestException 400 Bad value
	 * @throws RestException 403 Not allowed
	 * @throws RestException 500 Error when writing
	 */
	public function importScheme($request_data = null)
	{
		$this->requireRight('dispositif', 'write');
		$data = (array) $request_data;
		$source = trim((string) ($data['source'] ?? ''));
		$sourceid = trim((string) ($data['source_id'] ?? ''));
		if (!preg_match('/^[a-z0-9_-]{1,32}$/', $source) || $sourceid === '' || strlen($sourceid) > 128) {
			throw new RestException(400, 'source (a-z, 0-9, - and _, 32 at most) and source_id (128 at most) are required');
		}
		unset($data['source'], $data['source_id']);
		$probe = new Dispositif($this->db);
		$this->fillScheme($probe, $data);
		$fields = array('source' => $source, 'source_id' => $sourceid);
		foreach (self::$SCHEME_FIELDS as $field) {
			if (array_key_exists($field, $data)) {
				$fields[$field] = $probe->$field;
			}
		}
		$scheme = new Dispositif($this->db);
		list($id, $done) = $scheme->importFromSource(DolibarrApiAccess::$user, $fields);
		if ($id <= 0) {
			throw new RestException(500, 'Error when importing the scheme', array_merge(array($scheme->error), (array) $scheme->errors));
		}

		return array('id' => (int) $id, 'action' => $done);
	}

	/**
	 * Update a funding scheme (not its status: see watch and setaside)
	 *
	 * @param int   $id           Id of the scheme
	 * @param array $request_data Fields to change (as POST dispositifs)
	 * @return array              The scheme
	 *
	 * @url PUT dispositifs/{id}
	 * @throws RestException 400 Bad value
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 Not found
	 * @throws RestException 500 Error when updating
	 */
	public function putScheme($id, $request_data = null)
	{
		$this->requireRight('dispositif', 'write');
		$scheme = $this->fetchScheme($id);
		$this->fillScheme($scheme, (array) $request_data);
		if (trim((string) $scheme->label) === '') {
			throw new RestException(400, 'label cannot be empty');
		}
		if ($scheme->update(DolibarrApiAccess::$user) <= 0) {
			throw new RestException(500, 'Error when updating the scheme', array_merge(array($scheme->error), (array) $scheme->errors));
		}

		return $this->schemeData($this->fetchScheme($id));
	}

	/**
	 * Change the watch status of a scheme: study, retained or closed
	 *
	 * @param int    $id     Id of the scheme
	 * @param string $status study, retained or closed {@from body} {@choice study,retained,closed}
	 * @return array         The scheme
	 *
	 * @url POST dispositifs/{id}/watch
	 * @throws RestException 400 Bad status
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 Not found
	 * @throws RestException 409 Already in this status
	 */
	public function watchScheme($id, $status)
	{
		$this->requireRight('dispositif', 'write');
		$codes = array('study' => Dispositif::STATUS_STUDY, 'retained' => Dispositif::STATUS_RETAINED, 'closed' => Dispositif::STATUS_CLOSED);
		if (!isset($codes[$status])) {
			throw new RestException(400, 'status: study, retained or closed');
		}
		$scheme = $this->fetchScheme($id);
		$result = $scheme->setWatchStatus(DolibarrApiAccess::$user, $codes[$status]);
		if ($result < 0) {
			throw new RestException(500, 'Error when changing the status', array_merge(array($scheme->error), (array) $scheme->errors));
		}
		if ($result == 0) {
			throw new RestException(409, 'The scheme is already in this status');
		}

		return $this->schemeData($this->fetchScheme($id));
	}

	/**
	 * Set a scheme aside, with the reason: the watch never brings it back
	 *
	 * @param int    $id     Id of the scheme
	 * @param string $reason Why {@from body}
	 * @return array         The scheme
	 *
	 * @url POST dispositifs/{id}/setaside
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 Not found
	 * @throws RestException 409 Already set aside
	 */
	public function setAsideScheme($id, $reason = '')
	{
		$this->requireRight('dispositif', 'write');
		$scheme = $this->fetchScheme($id);
		$result = $scheme->setAside(DolibarrApiAccess::$user, dol_string_nohtmltag((string) $reason));
		if ($result < 0) {
			throw new RestException(500, 'Error when setting the scheme aside', array_merge(array($scheme->error), (array) $scheme->errors));
		}
		if ($result == 0) {
			throw new RestException(409, 'The scheme is already set aside');
		}

		return $this->schemeData($this->fetchScheme($id));
	}

	/**
	 * Review a scheme for a project (one review per project, replaced)
	 *
	 * @param int    $id         Id of the scheme
	 * @param int    $project    Id of the project {@from body}
	 * @param int    $relevance  0 none, 1 low, 2 medium, 3 high {@from body} {@min 0} {@max 3}
	 * @param string $reasons    Why {@from body}
	 * @param float  $amount     Amount the project could ask {@from body}
	 * @param string $decision   etudier, candidater or non {@from body} {@choice etudier,candidater,non}
	 * @param string $reviewer   Who reviewed: "assistant" for the assistant; the user by default {@from body}
	 * @return array             The scheme
	 *
	 * @url POST dispositifs/{id}/reviews
	 * @throws RestException 400 Bad value
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 Not found
	 */
	public function postReview($id, $project, $relevance, $reasons = '', $amount = null, $decision = 'etudier', $reviewer = '')
	{
		$this->requireRight('dispositif', 'write');
		$scheme = $this->fetchScheme($id);
		$this->checkProject((int) $project, true);
		if ($amount !== null && $amount !== '' && (!is_numeric($amount) || (float) $amount < 0)) {
			throw new RestException(400, 'amount: a positive amount');
		}
		$reviewer = preg_replace('/[^\p{L}\p{N} ._-]/u', '', (string) $reviewer);
		if ($scheme->setReview(DolibarrApiAccess::$user, (int) $project, (int) $relevance, dol_string_nohtmltag((string) $reasons, 0), $amount, (string) $decision, (string) $reviewer) < 0) {
			throw new RestException(400, 'Review refused: '.$scheme->error);
		}

		return $this->schemeData($this->fetchScheme($id));
	}

	/**
	 * Remove the review of a project
	 *
	 * @param int $id      Id of the scheme
	 * @param int $project Id of the project
	 * @return array       The scheme
	 *
	 * @url DELETE dispositifs/{id}/reviews/{project}
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 Not found
	 */
	public function deleteReview($id, $project)
	{
		$this->requireRight('dispositif', 'write');
		$scheme = $this->fetchScheme($id);
		if (!isset($scheme->getReviews()[(int) $project])) {
			throw new RestException(404, 'No review of this project');
		}
		$scheme->deleteReview((int) $project);

		return $this->schemeData($this->fetchScheme($id));
	}

	/**
	 * Make a spotted subsidy from a scheme for a project (with a draft funding when the funder is known); the scheme becomes retained
	 *
	 * @param int $id      Id of the scheme
	 * @param int $project Id of the project {@from body}
	 * @return int         Id of the subsidy
	 *
	 * @url POST dispositifs/{id}/subsidies
	 * @throws RestException 400 Bad value
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 Not found
	 */
	public function makeSubsidy($id, $project)
	{
		$this->requireRight('dispositif', 'write');
		$this->requireRight('subvention', 'write');
		$scheme = $this->fetchScheme($id);
		$this->checkProject((int) $project, true);
		$subid = $scheme->createSubsidy(DolibarrApiAccess::$user, (int) $project);
		if ($subid <= 0) {
			throw new RestException(500, 'Error when making the subsidy', array_merge(array($scheme->error), (array) $scheme->errors));
		}

		return (int) $subid;
	}

	/**
	 * Delete a scheme and its reviews (its subsidies stay, without the link)
	 *
	 * @param int $id Id of the scheme
	 * @return array  Result
	 *
	 * @url DELETE dispositifs/{id}
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 Not found
	 */
	public function deleteScheme($id)
	{
		$this->requireRight('dispositif', 'delete');
		$scheme = $this->fetchScheme($id);
		if ($scheme->delete(DolibarrApiAccess::$user) <= 0) {
			throw new RestException(500, 'Error when deleting the scheme', array_merge(array($scheme->error), (array) $scheme->errors));
		}

		return array('success' => array('code' => 200, 'message' => 'Scheme deleted'));
	}

	// ------------------------------------------------------------------ helpers

	/**
	 * @param int $id Id of the scheme
	 * @return Dispositif
	 * @throws RestException 404
	 */
	private function fetchScheme($id)
	{
		$scheme = new Dispositif($this->db);
		if ((int) $id <= 0 || $scheme->fetch((int) $id) <= 0) {
			throw new RestException(404, 'Scheme not found');
		}
		if (!in_array((int) $scheme->entity, array_map('intval', explode(',', getEntity('dispositif'))), true)) {
			throw new RestException(404, 'Scheme not found');
		}

		return $scheme;
	}

	/**
	 * Copy the allowed fields of a scheme
	 *
	 * @param Dispositif $scheme Scheme
	 * @param array      $data   Request
	 * @return void
	 * @throws RestException 400
	 */
	private function fillScheme($scheme, $data)
	{
		foreach ($data as $field => $value) {
			if (!in_array($field, self::$SCHEME_FIELDS, true)) {
				throw new RestException(400, 'Field '.$field.' cannot be written');
			}
			if ($value === null || $value === '') {
				$scheme->$field = null;
			} elseif (in_array($field, self::$DATE_FIELDS, true)) {
				$scheme->$field = $this->day($value, $field);
			} elseif ($field === 'fk_soc') {
				if (!$this->thirdpartyExists((int) $value)) {
					throw new RestException(400, 'fk_soc: no such third party');
				}
				$scheme->fk_soc = (int) $value;
			} elseif ($field === 'fk_financeur') {
				$scheme->fk_financeur = $this->funderKind($value);
			} elseif (in_array($field, array('montant_min', 'montant_max', 'taux_max'), true)) {
				if (!is_numeric($value) || (float) $value < 0) {
					throw new RestException(400, $field.': a positive number');
				}
				$scheme->$field = (float) $value;
			} elseif ($field === 'association_eligible') {
				if (!in_array((string) $value, array('0', '1', '2'), true)) {
					throw new RestException(400, 'association_eligible: 1 yes, 0 no, 2 to check');
				}
				$scheme->$field = (int) $value;
			} elseif (in_array($field, array('nature', 'recurrence'), true)) {
				if (!array_key_exists((string) $value, $scheme->fields[$field]['arrayofkeyval'])) {
					throw new RestException(400, $field.': one of '.implode(', ', array_keys($scheme->fields[$field]['arrayofkeyval'])));
				}
				$scheme->$field = (string) $value;
			} elseif ($field === 'url') {
				if (!preg_match('#^https?://#i', (string) $value)) {
					throw new RestException(400, 'url: an http(s) address');
				}
				$scheme->url = dol_trunc((string) $value, 255, 'right', 'UTF-8', 1);
			} else {
				$scheme->$field = $this->_checkValForAPI($field, $value, $scheme);
			}
		}
	}

	/**
	 * What a client sees of a scheme
	 *
	 * @param Dispositif $scheme Scheme
	 * @return array
	 */
	private function schemeData($scheme)
	{
		$data = array('id' => (int) $scheme->id, 'ref' => $scheme->ref, 'status' => (int) $scheme->status, 'status_label' => html_entity_decode(strip_tags($scheme->getLibStatut(1)), ENT_QUOTES, 'UTF-8'));
		foreach (self::$SCHEME_FIELDS as $field) {
			$data[$field] = in_array($field, self::$DATE_FIELDS, true) ? $this->dayOut($scheme->$field) : $scheme->$field;
		}
		foreach (array('fk_soc', 'fk_financeur', 'association_eligible') as $field) {
			$data[$field] = $scheme->$field !== null && $scheme->$field !== '' ? (int) $scheme->$field : null;
		}
		foreach (array('montant_min', 'montant_max', 'taux_max') as $field) {
			$data[$field] = $scheme->$field !== null && $scheme->$field !== '' ? (float) $scheme->$field : null;
		}
		$data['source'] = $scheme->source;
		$data['source_id'] = $scheme->source_id;
		$data['motif_ecart'] = $scheme->motif_ecart;
		$data['reviews'] = array();
		foreach ($scheme->getReviews() as $review) {
			$review['date_revue'] = $this->dayOut($review['date_revue']);
			unset($review['id']);
			$data['reviews'][] = $review;
		}
		$data['subsidies'] = $scheme->getSubsidyIds();

		return $data;
	}

	// ------------------------------------------------------------------ helpers (common)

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
			'date_depot' => $this->dayOut($subsidy->date_depot),
			'ref_financeur' => $subsidy->ref_financeur,
			'canal_depot' => $subsidy->canal_depot,
			'date_reponse_attendue' => $this->dayOut($subsidy->date_reponse_attendue),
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
			$resql = $this->db->query('SELECT rowid, ref, montant, datep, fk_fin, fk_bank, bank_external FROM '.MAIN_DB_PREFIX.'subventions_paiement WHERE fk_sub = '.((int) $subsidy->id).' ORDER BY datep, rowid');
			while ($resql && ($obj = $this->db->fetch_object($resql))) {
				$data['payments'][] = array('id' => (int) $obj->rowid, 'ref' => $obj->ref, 'amount' => (float) $obj->montant, 'date' => $this->dayOut($this->db->jdate($obj->datep)), 'fk_fin' => $obj->fk_fin ? (int) $obj->fk_fin : null,
					'bank_line' => $obj->fk_bank ? (int) $obj->fk_bank : null, 'bank_external' => (int) $obj->bank_external);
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
