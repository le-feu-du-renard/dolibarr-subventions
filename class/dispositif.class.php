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
 * \file    class/dispositif.class.php
 * \ingroup subventions
 * \brief   A funding scheme (dispositif) of the catalogue: a call for projects,
 *          a grant, a foundation's programme, a loan, a crowdfunding platform
 *          (fork le-feu-du-renard, 1.3.1-fdr.4).
 *
 * The catalogue is what the watch finds. Each scheme has a watch status (new,
 * to study, retained, set aside, closed), a review per project of the
 * structure (how relevant, why, how much), and the subsidies (requests) made
 * from it. A scheme found by a source (Aides-territoires, the assistant...)
 * is keyed by (source, source_id): read again, it never undoes the work of
 * the team (importFromSource()).
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/commonobject.class.php';

/**
 * Class for Dispositif
 */
class Dispositif extends CommonObject
{
	/** @var string */
	public $module = 'subventions';
	/** @var string */
	public $element = 'dispositif';
	/** @var string */
	public $table_element = 'subventions_dispositif';
	/** @var int */
	public $ismultientitymanaged = 1;
	/** @var int */
	public $isextrafieldmanaged = 0;
	/** @var string */
	public $picto = 'fa-binoculars';

	const STATUS_NEW = 0;       // Nouveau : trouvé par la veille, pas encore lu
	const STATUS_STUDY = 1;     // À étudier
	const STATUS_RETAINED = 2;  // Retenu : on y candidate ou on le suit
	const STATUS_ASIDE = 3;     // Écarté (avec un motif) : jamais recréé par la veille
	const STATUS_CLOSED = 4;    // Clos : terminé ou disparu

	/** Relevance of a scheme for a project */
	const RELEVANCE = array(0 => 'RelevanceNone', 1 => 'RelevanceLow', 2 => 'RelevanceMedium', 3 => 'RelevanceHigh');

	/** Decision of a review */
	const DECISIONS = array('etudier' => 'DecisionStudy', 'candidater' => 'DecisionApply', 'non' => 'DecisionNo');

	/** @var array<string,array<string,mixed>> */
	public $fields = array(
		'rowid' => array('type' => 'integer', 'label' => 'TechnicalID', 'enabled' => 1, 'position' => 1, 'notnull' => 1, 'visible' => 0, 'noteditable' => 1, 'index' => 1),
		'ref' => array('type' => 'varchar(128)', 'label' => 'Ref', 'enabled' => 1, 'position' => 10, 'notnull' => 1, 'visible' => 4, 'noteditable' => 1, 'default' => '(PROV)', 'index' => 1, 'searchall' => 1, 'showoncombobox' => 1),
		'entity' => array('type' => 'integer', 'label' => 'Entity', 'default' => '1', 'enabled' => 1, 'visible' => 0, 'notnull' => 1, 'position' => 11, 'index' => 1),
		'label' => array('type' => 'varchar(255)', 'label' => 'Label', 'enabled' => 1, 'position' => 20, 'notnull' => 1, 'visible' => 1, 'searchall' => 1, 'css' => 'minwidth400', 'csslist' => 'tdoverflowmax300', 'showoncombobox' => 2),
		'fk_soc' => array('type' => 'integer:Societe:societe/class/societe.class.php:1:((status:=:1) AND (entity:IN:__SHARED_ENTITIES__))', 'label' => 'FunderThirdParty', 'picto' => 'company', 'enabled' => 'isModEnabled("societe")', 'position' => 30, 'notnull' => -1, 'visible' => 1, 'index' => 1, 'css' => 'maxwidth500 widthcentpercentminusxx', 'csslist' => 'tdoverflowmax150', 'help' => 'FunderThirdPartyHelp'),
		'fk_financeur' => array('type' => 'sellist:c_subventions_financeur:label:rowid::(active:=:1)', 'label' => 'SchemeFunderKind', 'enabled' => 1, 'position' => 31, 'notnull' => -1, 'visible' => 1, 'csslist' => 'tdoverflowmax150'),
		'nature' => array('type' => 'varchar(32)', 'label' => 'SchemeNature', 'enabled' => 1, 'position' => 32, 'notnull' => -1, 'visible' => 1, 'arrayofkeyval' => array('subvention_fonctionnement' => 'NatureOperatingGrant', 'subvention_investissement' => 'NatureInvestmentGrant', 'appel_a_projets' => 'NatureCallForProjects', 'ami' => 'NatureCallForInterest', 'prix' => 'NatureAward', 'mecenat' => 'NaturePatronage', 'pret' => 'NatureLoan', 'financement_participatif' => 'NatureCrowdfunding', 'investissement' => 'NatureInvestment')),
		'recurrence' => array('type' => 'varchar(16)', 'label' => 'SchemeRecurrence', 'enabled' => 1, 'position' => 33, 'notnull' => -1, 'visible' => 1, 'arrayofkeyval' => array('permanent' => 'RecurrencePermanent', 'annuel' => 'RecurrenceYearly', 'ponctuel' => 'RecurrenceOnce')),
		'date_ouverture' => array('type' => 'date', 'label' => 'SchemeOpening', 'enabled' => 1, 'position' => 40, 'notnull' => -1, 'visible' => -1),
		'date_limite' => array('type' => 'date', 'label' => 'DepositDeadline', 'enabled' => 1, 'position' => 41, 'notnull' => -1, 'visible' => 1),
		'prochaine_session' => array('type' => 'varchar(255)', 'label' => 'SchemeNextSession', 'enabled' => 1, 'position' => 42, 'notnull' => -1, 'visible' => -1, 'help' => 'SchemeNextSessionHelp'),
		'montant_min' => array('type' => 'price', 'label' => 'SchemeAmountMin', 'enabled' => 1, 'position' => 50, 'notnull' => -1, 'visible' => -1),
		'montant_max' => array('type' => 'price', 'label' => 'SchemeAmountMax', 'enabled' => 1, 'position' => 51, 'notnull' => -1, 'visible' => 1),
		'taux_max' => array('type' => 'real', 'label' => 'SchemeRateMax', 'enabled' => 1, 'position' => 52, 'notnull' => -1, 'visible' => -1, 'help' => 'SchemeRateMaxHelp'),
		'cofinancement' => array('type' => 'text', 'label' => 'SchemeCofunding', 'enabled' => 1, 'position' => 53, 'notnull' => -1, 'visible' => -1),
		'association_eligible' => array('type' => 'integer', 'label' => 'SchemeAssociationEligible', 'enabled' => 1, 'position' => 60, 'notnull' => 0, 'comment' => 'notnull 0, not -1: -1 turns the answer 0 (no) into NULL', 'visible' => -1, 'arrayofkeyval' => array('1' => 'Yes', '0' => 'No', '2' => 'SchemeUncertain')),
		'porteurs_eligibles' => array('type' => 'text', 'label' => 'SchemeEligibleApplicants', 'enabled' => 1, 'position' => 61, 'notnull' => -1, 'visible' => -1),
		'depenses_eligibles' => array('type' => 'text', 'label' => 'SchemeEligibleExpenses', 'enabled' => 1, 'position' => 62, 'notnull' => -1, 'visible' => -1),
		'criteres' => array('type' => 'text', 'label' => 'SchemeCriteria', 'enabled' => 1, 'position' => 63, 'notnull' => -1, 'visible' => -1),
		'zone' => array('type' => 'varchar(255)', 'label' => 'SchemeArea', 'enabled' => 1, 'position' => 64, 'notnull' => -1, 'visible' => -1),
		'description' => array('type' => 'text', 'label' => 'Description', 'enabled' => 1, 'position' => 70, 'notnull' => -1, 'visible' => 3),
		'url' => array('type' => 'url', 'label' => 'SchemeUrl', 'enabled' => 1, 'position' => 71, 'notnull' => -1, 'visible' => -1),
		'contact_public' => array('type' => 'varchar(255)', 'label' => 'SchemePublicContact', 'enabled' => 1, 'position' => 72, 'notnull' => -1, 'visible' => -1, 'help' => 'SchemePublicContactHelp'),
		'source' => array('type' => 'varchar(32)', 'label' => 'SchemeSource', 'enabled' => 1, 'position' => 80, 'notnull' => -1, 'visible' => -1, 'noteditable' => 1),
		'source_id' => array('type' => 'varchar(128)', 'label' => 'SchemeSourceId', 'enabled' => 1, 'position' => 81, 'notnull' => -1, 'visible' => 0, 'noteditable' => 1),
		'date_verification' => array('type' => 'date', 'label' => 'SchemeCheckedOn', 'enabled' => 1, 'position' => 82, 'notnull' => -1, 'visible' => -1),
		'motif_ecart' => array('type' => 'varchar(255)', 'label' => 'SchemeAsideReason', 'enabled' => 1, 'position' => 83, 'notnull' => -1, 'visible' => -1, 'noteditable' => 1),
		'note_public' => array('type' => 'html', 'label' => 'NotePublic', 'enabled' => 1, 'position' => 90, 'notnull' => 0, 'visible' => 0),
		'note_private' => array('type' => 'html', 'label' => 'NotePrivate', 'enabled' => 1, 'position' => 91, 'notnull' => 0, 'visible' => 0),
		'date_creation' => array('type' => 'datetime', 'label' => 'DateCreation', 'enabled' => 1, 'position' => 500, 'notnull' => 1, 'visible' => -2),
		'tms' => array('type' => 'timestamp', 'label' => 'DateModification', 'enabled' => 1, 'position' => 501, 'notnull' => 0, 'visible' => -2),
		'fk_user_creat' => array('type' => 'integer:User:user/class/user.class.php', 'label' => 'UserAuthor', 'enabled' => 1, 'position' => 510, 'notnull' => 1, 'visible' => -2),
		'fk_user_modif' => array('type' => 'integer:User:user/class/user.class.php', 'label' => 'UserModif', 'enabled' => 1, 'position' => 511, 'notnull' => -1, 'visible' => -2),
		'import_key' => array('type' => 'varchar(14)', 'label' => 'ImportId', 'enabled' => 1, 'position' => 1000, 'notnull' => -1, 'visible' => -2),
		'status' => array('type' => 'integer', 'label' => 'Status', 'enabled' => 1, 'position' => 2000, 'notnull' => 1, 'default' => '0', 'visible' => 5, 'index' => 1, 'arrayofkeyval' => array('0' => 'SchemeStatusNew', '1' => 'SchemeStatusStudy', '2' => 'SchemeStatusRetained', '3' => 'SchemeStatusAside', '4' => 'SchemeStatusClosed')),
	);

	public $rowid;
	public $ref;
	public $entity;
	public $label;
	public $fk_soc;
	public $socid;
	public $fk_financeur;
	public $nature;
	public $recurrence;
	public $date_ouverture;
	public $date_limite;
	public $prochaine_session;
	public $montant_min;
	public $montant_max;
	public $taux_max;
	public $cofinancement;
	public $association_eligible;
	public $porteurs_eligibles;
	public $depenses_eligibles;
	public $criteres;
	public $zone;
	public $description;
	public $url;
	public $contact_public;
	public $source;
	public $source_id;
	public $date_verification;
	public $motif_ecart;
	public $note_public;
	public $note_private;
	public $date_creation;
	public $fk_user_creat;
	public $fk_user_modif;
	public $import_key;
	public $status;

	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct(DoliDB $db)
	{
		$this->db = $db;
		if (!isModEnabled('societe')) {
			$this->fields['fk_soc']['enabled'] = 0;
		}
	}

	/**
	 * Create the scheme; its reference is DSP followed by its id
	 *
	 * @param User $user      User that creates
	 * @param int  $notrigger 1=Does not execute triggers
	 * @return int            Id, <0 if KO
	 */
	public function create(User $user, $notrigger = 0)
	{
		if (empty($this->ref) || $this->ref === '(PROV)') {
			$this->ref = '(PROV)';
		}
		if ($this->status === null || $this->status === '') {
			$this->status = self::STATUS_NEW;
		}
		$this->db->begin();
		$id = $this->createCommon($user, $notrigger);
		// createCommon() turns '(PROV)' into '(PROV<id>)'
		if ($id > 0 && strpos((string) $this->ref, '(PROV') === 0) {
			$this->ref = sprintf('DSP%05d', $id);
			if (!$this->db->query('UPDATE '.MAIN_DB_PREFIX.$this->table_element." SET ref = '".$this->db->escape($this->ref)."' WHERE rowid = ".((int) $id))) {
				$this->error = $this->db->lasterror();
				$this->db->rollback();
				return -1;
			}
		}
		if ($id > 0) {
			$this->db->commit();
		} else {
			$this->db->rollback();
		}

		return $id;
	}

	/**
	 * @param int    $id  Id
	 * @param string $ref Ref
	 * @return int        <0 if KO, 0 if not found, >0 if OK
	 */
	public function fetch($id, $ref = null)
	{
		$result = $this->fetchCommon($id, $ref);
		if ($result > 0) {
			$this->socid = $this->fk_soc;
		}

		return $result;
	}

	/**
	 * The scheme found by a source with this id
	 *
	 * @param string $source   Source (aides-territoires, assistant...)
	 * @param string $sourceid Id in the source
	 * @return int             Id of the scheme, 0 if none, <0 if KO
	 */
	public function fetchBySource($source, $sourceid)
	{
		$sql = 'SELECT rowid FROM '.MAIN_DB_PREFIX.$this->table_element;
		$sql .= " WHERE source = '".$this->db->escape($source)."' AND source_id = '".$this->db->escape($sourceid)."'";
		$sql .= ' AND entity IN ('.getEntity('dispositif').')';
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$obj = $this->db->fetch_object($resql);
		if (!$obj) {
			return 0;
		}

		return $this->fetch((int) $obj->rowid) > 0 ? (int) $obj->rowid : -1;
	}

	/**
	 * @param User $user      User that modifies
	 * @param int  $notrigger 1=Does not execute triggers
	 * @return int            <0 if KO, >0 if OK
	 */
	public function update(User $user, $notrigger = 0)
	{
		return $this->updateCommon($user, $notrigger);
	}

	/**
	 * Delete the scheme and its reviews; its subsidies keep their data and lose the link
	 *
	 * @param User $user      User that deletes
	 * @param int  $notrigger 1=Does not execute triggers
	 * @return int            <0 if KO, >0 if OK
	 */
	public function delete(User $user, $notrigger = 0)
	{
		$this->db->begin();
		if (!$this->db->query('DELETE FROM '.MAIN_DB_PREFIX.'subventions_dispositif_projet WHERE fk_dispositif = '.((int) $this->id))
			|| !$this->db->query('UPDATE '.MAIN_DB_PREFIX.'subventions_subvention SET fk_dispositif = NULL WHERE fk_dispositif = '.((int) $this->id))) {
			$this->error = $this->db->lasterror();
			$this->db->rollback();
			return -1;
		}
		$result = $this->deleteCommon($user, $notrigger);
		if ($result > 0) {
			$this->db->commit();
		} else {
			$this->db->rollback();
		}

		return $result;
	}

	/**
	 * Watch status: to study, retained, closed, or back to study
	 *
	 * @param User $user   User
	 * @param int  $status One of STATUS_STUDY, STATUS_RETAINED, STATUS_CLOSED
	 * @return int         <0 if KO, 0 if nothing done, >0 if OK
	 */
	public function setWatchStatus($user, $status)
	{
		$status = (int) $status;
		if (!in_array($status, array(self::STATUS_STUDY, self::STATUS_RETAINED, self::STATUS_CLOSED), true) || (int) $this->status === $status) {
			return 0;
		}
		if ($status !== self::STATUS_CLOSED && !empty($this->motif_ecart)) {
			$this->db->query('UPDATE '.MAIN_DB_PREFIX.$this->table_element.' SET motif_ecart = NULL WHERE rowid = '.((int) $this->id));
			$this->motif_ecart = null;
		}

		return $this->setStatusCommon($user, $status, 0, 'DISPOSITIF_STATUS');
	}

	/**
	 * Set the scheme aside, with the reason: the watch never brings it back
	 *
	 * @param User   $user   User
	 * @param string $reason Why
	 * @return int           <0 if KO, 0 if nothing done, >0 if OK
	 */
	public function setAside($user, $reason)
	{
		if ((int) $this->status === self::STATUS_ASIDE) {
			return 0;
		}
		$this->motif_ecart = dol_trunc(trim((string) $reason), 250, 'right', 'UTF-8', 1);
		if (!$this->db->query('UPDATE '.MAIN_DB_PREFIX.$this->table_element." SET motif_ecart = ".($this->motif_ecart !== '' ? "'".$this->db->escape($this->motif_ecart)."'" : 'NULL').' WHERE rowid = '.((int) $this->id))) {
			$this->error = $this->db->lasterror();
			return -1;
		}

		return $this->setStatusCommon($user, self::STATUS_ASIDE, 0, 'DISPOSITIF_ASIDE');
	}

	/**
	 * The reviews of the scheme, one per project, the most relevant first
	 *
	 * @return array<int,array<string,mixed>> Keyed by project id
	 */
	public function getReviews()
	{
		$reviews = array();
		$sql = 'SELECT r.rowid, r.fk_project, r.pertinence, r.raisons, r.montant_possible, r.decision, r.date_revue, r.revu_par, p.ref as project_ref, p.title as project_title';
		$sql .= ' FROM '.MAIN_DB_PREFIX.'subventions_dispositif_projet as r';
		$sql .= ' LEFT JOIN '.MAIN_DB_PREFIX.'projet as p ON p.rowid = r.fk_project';
		$sql .= ' WHERE r.fk_dispositif = '.((int) $this->id);
		$sql .= ' ORDER BY r.pertinence DESC, p.ref ASC';
		$resql = $this->db->query($sql);
		while ($resql && ($obj = $this->db->fetch_object($resql))) {
			$reviews[(int) $obj->fk_project] = array(
				'id' => (int) $obj->rowid,
				'fk_project' => (int) $obj->fk_project,
				'project_ref' => $obj->project_ref,
				'project_title' => $obj->project_title,
				'pertinence' => (int) $obj->pertinence,
				'raisons' => $obj->raisons,
				'montant_possible' => $obj->montant_possible !== null ? (float) $obj->montant_possible : null,
				'decision' => $obj->decision,
				'date_revue' => $this->db->jdate($obj->date_revue),
				'revu_par' => $obj->revu_par,
			);
		}

		return $reviews;
	}

	/**
	 * Review the scheme for a project: relevance, why, how much, decision (one review per project, replaced)
	 *
	 * @param User       $user       User
	 * @param int        $projectid  Project
	 * @param int        $pertinence 0 none, 1 low, 2 medium, 3 high
	 * @param string     $raisons    Why
	 * @param float|null $montant    Amount the project could ask
	 * @param string     $decision   etudier, candidater, non
	 * @param string     $revupar    Who reviewed: a login, or "assistant"
	 * @return int                   Id of the review, <0 if KO
	 */
	public function setReview($user, $projectid, $pertinence, $raisons = '', $montant = null, $decision = 'etudier', $revupar = '')
	{
		$pertinence = (int) $pertinence;
		if ((int) $projectid <= 0 || !array_key_exists($pertinence, self::RELEVANCE) || !array_key_exists((string) $decision, self::DECISIONS)) {
			$this->error = 'ErrorBadReview';
			return -1;
		}
		$revupar = $revupar !== '' ? $revupar : $user->login;
		$values = array(
			'pertinence' => (string) $pertinence,
			'raisons' => $raisons !== '' && $raisons !== null ? "'".$this->db->escape((string) $raisons)."'" : 'NULL',
			'montant_possible' => $montant !== null && $montant !== '' ? (string) ((float) price2num($montant)) : 'NULL',
			'decision' => "'".$this->db->escape((string) $decision)."'",
			'date_revue' => "'".$this->db->idate(dol_now())."'",
			'revu_par' => "'".$this->db->escape(dol_trunc($revupar, 50, 'right', 'UTF-8', 1))."'",
		);
		$existing = $this->getReviews();
		if (isset($existing[(int) $projectid])) {
			$id = $existing[(int) $projectid]['id'];
			$set = array();
			foreach ($values as $column => $value) {
				$set[] = $column.' = '.$value;
			}
			$sql = 'UPDATE '.MAIN_DB_PREFIX.'subventions_dispositif_projet SET '.implode(', ', $set).', fk_user_modif = '.((int) $user->id).' WHERE rowid = '.((int) $id);
		} else {
			$values += array('entity' => (string) ((int) $this->entity ? (int) $this->entity : 1), 'fk_dispositif' => (string) ((int) $this->id), 'fk_project' => (string) ((int) $projectid), 'datec' => "'".$this->db->idate(dol_now())."'", 'fk_user_creat' => (string) ((int) $user->id));
			$sql = 'INSERT INTO '.MAIN_DB_PREFIX.'subventions_dispositif_projet ('.implode(', ', array_keys($values)).') VALUES ('.implode(', ', $values).')';
		}
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			return -1;
		}

		return isset($id) ? $id : (int) $this->db->last_insert_id(MAIN_DB_PREFIX.'subventions_dispositif_projet');
	}

	/**
	 * Remove the review of a project
	 *
	 * @param int $projectid Project
	 * @return int           <0 if KO, >0 if OK
	 */
	public function deleteReview($projectid)
	{
		if (!$this->db->query('DELETE FROM '.MAIN_DB_PREFIX.'subventions_dispositif_projet WHERE fk_dispositif = '.((int) $this->id).' AND fk_project = '.((int) $projectid))) {
			$this->error = $this->db->lasterror();
			return -1;
		}

		return 1;
	}

	/**
	 * Ids of the subsidies made from this scheme
	 *
	 * @return int[]
	 */
	public function getSubsidyIds()
	{
		$ids = array();
		$resql = $this->db->query('SELECT rowid FROM '.MAIN_DB_PREFIX.'subventions_subvention WHERE fk_dispositif = '.((int) $this->id).' ORDER BY rowid');
		while ($resql && ($obj = $this->db->fetch_object($resql))) {
			$ids[] = (int) $obj->rowid;
		}

		return $ids;
	}

	/**
	 * Make a spotted subsidy from this scheme for a project: its title, its
	 * deadline, and, when the funder and its kind are known, a draft funding
	 * of the amount of the review. The scheme becomes retained.
	 *
	 * @param User $user      User
	 * @param int  $projectid Project
	 * @return int            Id of the subsidy, <0 if KO
	 */
	public function createSubsidy($user, $projectid)
	{
		dol_include_once('/subventions/class/subvention.class.php');
		dol_include_once('/subventions/class/financement.class.php');
		if ((int) $projectid <= 0) {
			$this->error = 'ErrorProjectRequired';
			return -1;
		}
		$reviews = $this->getReviews();
		$this->db->begin();
		$subsidy = new Subvention($this->db);
		$subsidy->label = $this->label;
		$subsidy->fk_project = (int) $projectid;
		$subsidy->fk_dispositif = (int) $this->id;
		$subsidy->date_limite_depot = $this->date_limite ? $this->date_limite : null;
		$subsidy->description = $this->description;
		$subsidy->initial_status = Subvention::STATUS_SPOTTED;
		if ($subsidy->create($user) <= 0) {
			$this->error = $subsidy->error;
			$this->errors = $subsidy->errors;
			$this->db->rollback();
			return -1;
		}
		if ($this->fk_soc > 0 && $this->fk_financeur > 0) {
			$funding = new Financement($this->db);
			$funding->fk_sub = $subsidy->id;
			$funding->fk_soc = (int) $this->fk_soc;
			$funding->fk_financeur = (int) $this->fk_financeur;
			$funding->montant_dem = isset($reviews[(int) $projectid]) ? $reviews[(int) $projectid]['montant_possible'] : null;
			if ($funding->create($user) <= 0) {
				$this->error = $funding->error;
				$this->db->rollback();
				return -1;
			}
		}
		if ((int) $this->status !== self::STATUS_RETAINED && $this->setWatchStatus($user, self::STATUS_RETAINED) < 0) {
			$this->db->rollback();
			return -1;
		}
		$this->db->commit();

		return (int) $subsidy->id;
	}

	/**
	 * Create or refresh a scheme found by a source, without undoing the work of
	 * the team: a scheme set aside or closed is left alone; an existing one
	 * gets only its empty fields, its deadline when the source moves it, and
	 * its date of check.
	 *
	 * @param User                $user   User
	 * @param array<string,mixed> $data   Fields, with source and source_id
	 * @return array{0:int,1:string}      Id and what was done: created, updated, unchanged, excluded; id <0 if KO
	 */
	public function importFromSource($user, $data)
	{
		$source = trim((string) ($data['source'] ?? ''));
		$sourceid = trim((string) ($data['source_id'] ?? ''));
		if ($source === '' || $sourceid === '' || trim((string) ($data['label'] ?? '')) === '') {
			$this->error = 'source, source_id and label are required';
			return array(-1, '');
		}
		$found = $this->fetchBySource($source, $sourceid);
		if ($found < 0) {
			return array(-1, '');
		}
		$writable = array('label', 'fk_soc', 'fk_financeur', 'nature', 'recurrence', 'date_ouverture', 'date_limite', 'prochaine_session', 'montant_min', 'montant_max', 'taux_max', 'cofinancement', 'association_eligible', 'porteurs_eligibles', 'depenses_eligibles', 'criteres', 'zone', 'description', 'url', 'contact_public', 'date_verification');
		if ($found === 0) {
			foreach ($writable as $field) {
				if (array_key_exists($field, $data)) {
					$this->$field = $data[$field];
				}
			}
			$this->source = $source;
			$this->source_id = $sourceid;
			$this->status = self::STATUS_NEW;
			$id = $this->create($user);

			return array($id, $id > 0 ? 'created' : '');
		}
		if (in_array((int) $this->status, array(self::STATUS_ASIDE, self::STATUS_CLOSED), true)) {
			return array((int) $this->id, 'excluded');
		}
		$changed = false;
		foreach ($writable as $field) {
			if (!array_key_exists($field, $data) || $data[$field] === null || $data[$field] === '') {
				continue;
			}
			$empty = $this->$field === null || $this->$field === '' || ($field !== 'association_eligible' && empty($this->$field));
			if (in_array($field, array('date_ouverture', 'date_limite', 'date_verification'), true)) {
				// Dates compared as days: a timestamp at noon and one at midnight are the same day
				$moved = $field !== 'date_ouverture' && dol_print_date($this->$field, '%Y-%m-%d') !== dol_print_date($data[$field], '%Y-%m-%d');
			} else {
				$moved = $field === 'prochaine_session' && (string) $this->$field !== (string) $data[$field];
			}
			if ($empty || $moved) {
				$this->$field = $data[$field];
				$changed = true;
			}
		}
		if (!$changed) {
			return array((int) $this->id, 'unchanged');
		}

		return array($this->update($user) > 0 ? (int) $this->id : -1, 'updated');
	}

	/**
	 * @param int $mode 0=long label, 1=short label, 2=Picto + short label, 3=Picto, 4=Picto + long label, 5=Short label + Picto, 6=Long label + Picto
	 * @return string
	 */
	public function getLibStatut($mode = 0)
	{
		return $this->LibStatut($this->status, $mode);
	}

	/**
	 * @param int $status Status
	 * @param int $mode   Mode
	 * @return string
	 */
	public function LibStatut($status, $mode = 0)
	{
		global $langs;
		$langs->load('subventions@subventions');
		$codes = $this->fields['status']['arrayofkeyval'];
		$label = $langs->transnoentitiesnoconv($codes[(string) (int) $status] ?? 'Unknown');
		$types = array(self::STATUS_NEW => 'status0', self::STATUS_STUDY => 'status1', self::STATUS_RETAINED => 'status4', self::STATUS_ASIDE => 'status9', self::STATUS_CLOSED => 'status6');

		return dolGetStatus($label, $label, '', $types[(int) $status] ?? 'status0', $mode);
	}

	/**
	 * @param int    $withpicto             Add picto
	 * @param string $option                Unused
	 * @param int    $notooltip             No tooltip
	 * @param string $morecss               More CSS
	 * @param int    $save_lastsearch_value Unused
	 * @return string
	 */
	public function getNomUrl($withpicto = 0, $option = '', $notooltip = 0, $morecss = '', $save_lastsearch_value = -1)
	{
		$url = dol_buildpath('/subventions/dispositif_card.php', 1).'?id='.((int) $this->id);
		$label = dol_escape_htmltag($this->ref.' - '.$this->label);
		$out = '<a href="'.$url.'"'.($notooltip ? '' : ' title="'.$label.'"').' class="'.($morecss ? $morecss : '').'">';
		if ($withpicto) {
			$out .= img_picto('', $this->picto, 'class="pictofixedwidth"');
		}
		$out .= ($withpicto != 2 ? dol_escape_htmltag($this->ref) : '').'</a>';

		return $out;
	}
}
