<?php
namespace asset;

class AssetLib extends \asset\AssetCrud {
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return [
			'accountNumber', 'accountLabel',
			'acquisitionDate', 'acquisitionVat',
			'value', 'residualValue',
			'economicMode', 'fiscalMode',
			'startDate', // Doit venir après les modes (pour le check)
			'description',
			'economicDuration', 'fiscalDuration',
			'isExcess',
			'resumeDate', 'economicAmortization',
			// Pas côté API : une valeur que build() efface ou refuse selon les exercices ne s'expose pas sans son formulaire
			...($origin === 'api' ? [] : ['fiscalAmortizationBefore', 'reputedFrom']),
		];
	}
	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return [
			'acquisitionDate', 'acquisitionVat',
			'accountNumber', 'accountLabel',
			'value', 'residualValue',
			'economicMode', 'fiscalMode',
			'startDate', // Doit venir après les modes (pour le check)
			'description',
			'economicDuration', 'fiscalDuration',
			'isExcess',
			'economicAmortization',
			// Pas côté API : elle exige toute la liste dans le corps, l'ajouter romprait les clients
			// existants — le champ y reste en lecture seule.
			...($origin === 'api' ? [] : ['excessAmortization', 'fiscalAmortizationBefore', 'reputedFrom']),
		];
	}

	/** Ce que la sortie fiscale d'un bien sorti demande encore (`Asset::acceptUpdateFiscal()`), dans l'ordre où les étapes se lisent. */
	public static function getPropertiesUpdateFiscal(): array {
		return [
			'acquisitionDate',
			'fiscalMode',
			'startDate',
			'fiscalDuration',
			'fiscalAmortizationBefore',
			'reputedFrom',
		];
	}

	/**
	 * Prépare le bloc des amortissements déduits avant le réputé (RegisterUi). Il se montre pour une fiche qui
	 * l'accepte (`Asset::acceptFiscalAmortizationBefore()`) : en création, d'après le compte et la date de
	 * l'écriture d'origine `$eOperation` quand il y en a une, puis Asset.toggleFiscalAmortizationBefore() le fait suivre la
	 * saisie, et il se rend caché pour cela dès qu'une fiche de la structure peut le déclarer. Ouvert sans date
	 * saisie, il propose celle que Asset.showFiscalAmortizationBefore() propose aussi.
	 */
	public static function prepareFiscalAmortizationBefore(Asset $eAsset, \journal\Operation $eOperation = new \journal\Operation()): void {

		$eFinancialYearFirst = \financialYear\FinancialYearLib::getFirstFinancialYear();

		if($eAsset->exists()) {
			$date = $eAsset['startDate'] ?? $eAsset['acquisitionDate'];
			$isShown = $eAsset->acceptFiscalAmortizationBefore($eFinancialYearFirst);
			$isRendered = $isShown;
		} else {

			$date = $eOperation->empty() ? NULL : $eOperation['date'];
			$isShown = (
				$eOperation->notEmpty() and
				new Asset([
					'accountLabel' => $eOperation['accountLabel'],
					'resumeDate' => NULL,
					'fiscalAmortizationBefore' => NULL,
					'acquisitionDate' => $date,
					'startDate' => $date,
				])->acceptFiscalAmortizationBefore($eFinancialYearFirst)
			);
			$isRendered = Asset::isFiscalAmortizationBeforeDeclarable($eFinancialYearFirst);

		}

		if($isRendered === FALSE) {
			$eAsset['fiscalAmortizationBeforeBlock'] = ['isRendered' => FALSE, 'firstStartDate' => NULL, 'isFirstCashReceipts' => FALSE, 'isShown' => FALSE, 'isOpen' => FALSE, 'isLocked' => FALSE];
			return;
		}

		$isOpen = ($isShown and (($eAsset->exists() and $eAsset['fiscalAmortizationBefore'] !== NULL) or $date < AssetSetting::REPUTED_MICRO_FROM));

		$eAsset['fiscalAmortizationBeforeBlock'] = [
			'isRendered' => TRUE,
			'firstStartDate' => $eFinancialYearFirst['startDate'],
			'isFirstCashReceipts' => $eFinancialYearFirst->isCashReceipts(),
			'isShown' => $isShown,
			'isOpen' => $isOpen,
			// Une création mise en service avant le micro-BA doit le cumul (`Asset::fiscalAmortizationBefore.before2016`) :
			// son bloc ne se replie pas, sans quoi il paraîtrait facultatif
			'isLocked' => ($eAsset->exists() === FALSE and $isOpen and $date < AssetSetting::REPUTED_MICRO_FROM),
		];

		if($isOpen and ($eAsset->exists() === FALSE or $eAsset['reputedFrom'] === NULL)) {
			$eAsset['reputedFrom'] = min(max(((int)substr($date, 0, 4) + 1).'-01-01', AssetSetting::REPUTED_MICRO_FROM), $eFinancialYearFirst['startDate']);
		}

	}

	/**
	 * Ce que comprend la valeur d'acquisition d'une fiche, pour son libellé (`AssetUi::getValueLabel()`) : TRUE
	 * hors taxes, FALSE toutes taxes comprises, NULL sans mention. La TVA qu'on ne déduit pas reste dans le coût
	 * du bien (PCG art. 213-8).
	 *
	 * Une structure qui n'est pas assujettie à la date d'acquisition n'a rien déduit, quoi que dise la fiche
	 * (`acquisitionVat`). Assujettie, ou sans réponse connue à cette date, comme pour une acquisition antérieure
	 * au premier historique de sa TVA, c'est la fiche qui dit si la TVA de l'achat a été déduite, et « Je ne
	 * sais pas » laisse le libellé sans mention. Une fiche sans date d'acquisition prend l'assujettissement de
	 * l'exercice, qui reste inconnu quand aucune de ses bornes n'a de réponse.
	 */
	public static function prepareValueVat(\structure\Structure $eStructure, Asset $eAsset): void {

		$eAsset->expects(['acquisitionDate', 'acquisitionVat']);

		$cConfigurationHistory = \structure\ConfigurationHistoryLib::getByField($eStructure, 'hasVat');

		$eAsset['hasVatAcquisition'] = self::getHasVatAtAcquisition($eStructure, $eAsset['acquisitionDate'], $cConfigurationHistory);
		$eAsset['isValueExcludingVat'] = ($eAsset['hasVatAcquisition'] === FALSE) ? FALSE : $eAsset['acquisitionVat'];

	}

	/**
	 * L'assujettissement à la date d'acquisition, NULL quand il n'est pas connu à cette date. Sans date, c'est celui
	 * de l'exercice, assujetti à l'une de ses bornes (`FinancialYearLib::getHasVatByFinancialYear()`), inconnu quand
	 * aucune n'a de réponse. L'historique de la TVA, lu par l'appelant, sert à toutes les dates.
	 */
	public static function getHasVatAtAcquisition(\structure\Structure $eStructure, ?string $acquisitionDate, \Collection $cConfigurationHistory): ?bool {

		if($acquisitionDate !== NULL) {
			return \structure\ConfigurationLib::getHasVatByHistory($eStructure, $cConfigurationHistory, [$acquisitionDate])[$acquisitionDate];
		}

		$eFinancialYear = $eStructure['eFinancialYear'];

		$hasVatByDate = \structure\ConfigurationLib::getHasVatByHistory($eStructure, $cConfigurationHistory, [$eFinancialYear['startDate'], $eFinancialYear['endDate']]);

		if(in_array(TRUE, $hasVatByDate, TRUE)) {
			return TRUE;
		} else if(in_array(FALSE, $hasVatByDate, TRUE)) {
			return FALSE;
		} else {
			return NULL;
		}

	}

	/**
	 * Ce que la saisie lit pour poser ou non la question de la TVA déduite : l'assujettissement à la date
	 * d'acquisition connue à l'ouverture du formulaire, et les tranches de l'historique, que le formulaire relit
	 * à chaque nouvelle date (`Asset.toggleAcquisitionVat()`).
	 */
	public static function prepareAcquisitionVatForm(\structure\Structure $eStructure, Asset $eAsset, ?string $acquisitionDate): void {

		// Une fiche neuve ne porte pas encore de réponse, que le libellé de la valeur lit
		$eAsset->add(['acquisitionVat' => NULL]);

		$cConfigurationHistory = \structure\ConfigurationHistoryLib::getByField($eStructure, 'hasVat');

		$eAsset['hasVatAcquisition'] = self::getHasVatAtAcquisition($eStructure, $acquisitionDate, $cConfigurationHistory);
		$eAsset['hasVatTimeline'] = \structure\ConfigurationLib::getHasVatTimeline($eStructure, $cConfigurationHistory);
		$eAsset['hasVatFinancialYear'] = self::getHasVatAtAcquisition($eStructure, NULL, $cConfigurationHistory);

	}

	public static function hasAmortization(Asset $eAsset): bool {

		// Une clôture écrit toujours sa ligne économique : les transferts et reprises annuelles qu'une part conservée
		// reçoit du bien entier (`DepreciationLib::copyToKeptAsset()`) ne sont pas les siens.
		return (Amortization::model()
			->whereAsset($eAsset)
			->whereType('IN', [Amortization::ECONOMIC, Amortization::EXCESS])
			->count() > 0);

	}

	/** La fin du plan, déduite de la mise en service et de la durée. Publique : le build s'en sert. */
	public static function updateEndDate(Asset $e): ?string {

		if($e['economicDuration'] !== NULL and $e['economicMode'] !== Asset::WITHOUT) {
			return date('Y-m-d', strtotime($e['startDate'].' + '.$e['economicDuration'].' month - 1 day'));
		} else {
			return NULL;
		}

	}

	/**
	 * Les deux plans divergent quand leurs modes ou leurs durées diffèrent, quand une valeur résiduelle sépare leurs
	 * bases (Asset::hasResidualDivergence()), quel que soit le régime : elle se change sur un exercice ouvert, et c'est
	 * l'exercice qui dit si l'écart se constate (Asset::isExcessIn()). Une durée fiscale plus longue de même
	 * (Asset::hasSlowerFiscalDivergence()), qui réintègre l'excédent comptable. Sans divergence, computeTheoricTable()
	 * ne calcule pas la table fiscale.
	 *
	 * Une dépréciation ne fait pas diverger les deux plans : son transfert annuel au 28 rend au comptable l'annuité du
	 * plan d'origine, que le fiscal suit (`AmortizationLib::fillDepreciationMovements()`, avis CNC 2006-12). Une fiche
	 * dont le 145 a reçu une dotation avant ce transfert, quand la dépréciation ouvrait seule le dérogatoire, garde son
	 * volet fiscal : c'est lui qui reprend ce solde à la clôture ou à la sortie (`AmortizationLib::recoverExcess()`).
	 *
	 * Publique pour l'import CSV, qui écrit ses fiches sans passer par create().
	 */
	public static function hasFiscalDivergence(Asset $e): bool {

		if($e->isExcessProfile() or $e->hasResidualDivergence() or $e->hasSlowerFiscalDivergence()) {
			return TRUE;
		}

		// L'excédent réintégré qu'une part conservée reçoit de son bien d'origine (`disposePartially()`) ne se déduit que
		// par le volet fiscal de son plan, même quand ses deux plans s'alignent ensuite : sans lui, la retouche de la
		// fiche perdait cette déduction.
		if((float)$e['reintegratedAmortization'] > 0.0) {
			return TRUE;
		}

		return (
			$e->exists() and
			Amortization::model()
				->whereAsset($e)
				->whereType(Amortization::EXCESS)
				->count() > 0
		);

	}

	public static function update(Asset $e, array $properties): void {

		$e['accountLabel'] = \account\AccountLabelLib::pad($e['accountLabel']);

		$e['endDate'] = self::updateEndDate($e);
		$e['isGrant'] = \asset\AssetLib::isGrant($e['accountLabel']);

		$e['isExcess'] = self::hasFiscalDivergence($e);

		// Le champ du formulaire porte un solde : la décomposition dotations/reprises de l'ancien
		// outil n'est pas connue, seule leur différence l'est.
		if(in_array('excessAmortization', $properties)) {
			$e['excessRecovery'] = 0.0;
			$properties[] = 'excessRecovery';
		}

		// Les trois valeurs ci-dessus sont dérivées et viennent d'être recalculées, mais elles ne
		// s'écrivent que si l'appelant les a nommées : `parent::update()` ne persiste que les
		// propriétés de la liste. Sans cette jointure, modifier une durée laissait en base la date
		// de fin de l'ancienne — invisible sur la fiche, qui recalcule son plan, mais fausse partout
		// où la date est lue telle quelle — et un appel programmatique qui ne nomme pas `isExcess`
		// laissait la fiche hors du dérogatoire alors que ses modes venaient d'y entrer. Aucune des
		// trois n'étant saisie, les joindre ne peut rien écraser.
		foreach(['endDate', 'isGrant', 'isExcess'] as $derived) {
			if(in_array($derived, $properties) === FALSE) {
				$properties[] = $derived;
			}
		}

		parent::update($e, $properties);

		if(in_array('accountLabel', $properties)) {
			ExpenseLib::emptyCache();
		}

	}

	/**
	 * L'écriture d'origine et l'immobilisation en cours voyagent sur `$e`, posées par le formulaire de la page
	 * (`page/index.p.php`) et jamais lues dans la requête : la même méthode sert l'API, où un corps envoyé en
	 * formulaire garnirait `$_POST` sans passer par `build()`.
	 */
	public static function create(Asset $e): void {

		$e['eOperation'] ??= new \journal\Operation();
		$e['eAssetInProgress'] ??= new Asset();

		self::createFrom($e, $e['eOperation'], $e['eAssetInProgress']);

	}

	/**
	 * Une fiche née de l'écriture qui l'achète, `$eOperation`, ou de la mise en service d'une immobilisation en
	 * cours, `$eAssetInProgress`. Une fiche que le code crée lui-même, comme les titres d'un apport ou la part
	 * conservée d'une cession partielle, passe deux éléments vides : le formulaire où elle naît n'est pas celui
	 * de la fiche, et ce qu'il poste ne la rattache à rien.
	 */
	public static function createFrom(Asset $e, \journal\Operation $eOperation, Asset $eAssetInProgress): void {

		Asset::model()->beginTransaction();

		if($eOperation->notEmpty()) {
			$eOperation->validate('acceptCreateAsset');
			$e['acquisitionVat'] = $eOperation['cOperationHash']->find(fn($e) => \account\AccountLabelLib::isFromClass($e['accountLabel'], \account\AccountSetting::VAT_BUY_CLASS_PREFIX))->notEmpty();
		}

		$e['accountLabel'] = \account\AccountLabelLib::pad($e['accountLabel']);

		// Calculate endDate
		$e['endDate'] = self::updateEndDate($e);
		$e['isGrant'] = \asset\AssetLib::isGrant($e['accountLabel']);

		// Le défaut de la colonne, posé à la naissance de la fiche : une fiche saisie, importée ou reçue en titres n'a
		// aucun excédent réintégré à déduire, et seule la part conservée d'une cession partielle arrive avec le sien
		// (`disposePartially()`).
		$e['reintegratedAmortization'] ??= 0.0;

		$e['isExcess'] = self::hasFiscalDivergence($e);

		if($eOperation->notEmpty()) {

			if(\account\AccountLabelLib::isFromClass($e['accountLabel'], $eOperation['accountLabel']) === FALSE) {
				throw new \FailAction('asset\Asset::accountLabel.check');
			}

			if($e['accountNumber'] !== $eOperation['accountNumber']) {
				throw new \FailAction('asset\Asset::accountNumberOperation.check');
			}

		}

		// On peuple une immo en cours
		if(AssetLib::isInProgress($e['accountLabel'])) {
			$e['status'] = Asset::WAITING;
		}

		if($eAssetInProgress->notEmpty()) {

			if($eAssetInProgress->isInProgress() === FALSE or $eAssetInProgress['status'] !== Asset::WAITING) {
				throw new \NotExpectedAction('Unable to create asset from waiting asset');
			}

			$eFinancialYear = \financialYear\FinancialYearLib::getByDate($e['acquisitionDate']);
		  if($eFinancialYear->empty() or $eFinancialYear['status'] === \financialYear\FinancialYear::CLOSE) {
		      throw new \FailAction('asset\Asset::acquisitionDate.closed');
		  }

			$e['acquisitionVat'] = $eAssetInProgress['acquisitionVat'];
			$e['assetInProgress'] = $eAssetInProgress;

			if(round($e['value'] * 100) !== round($eAssetInProgress['value'] * 100)) { // Comparaison en centimes

				throw new \NotExpectedAction('A waiting immo must tranform into an asset with same amount. Value expected : '.$eAssetInProgress['value'].' value got : '.$e['value'].' for asset #'.$eAssetInProgress['id']);

			}
		}

		parent::create($e);

		ExpenseLib::emptyCache();

		// L'élément vient d'un build(), pas d'une lecture : il ne porte aucune des collections que la
		// sélection délègue. Une fiche qui naît n'a par définition aucune révision ni dotation, mais le
		// moteur lit cRevision et cAmortization sans garde : c'est le contrat, une fiche lue en porte
		// toujours une.
		$e['cRevision'] = new \Collection();
		$e['cAmortization'] = new \Collection();

		// Reprend les cumuls antérieurs à l'entrée dans l'exercice comptable.
		// Sauf pour la part conservée d'une cession partielle : son cumul est une quote-part de ce qui
		// a RÉELLEMENT été amorti sur le bien entier, que reconstituer un théorique écraserait.
		if(($e['splitFrom'] ?? new Asset())->empty()) {
			AmortizationLib::resume($e);
		}

		// On solde l'immobilisation en cours
		if($eAssetInProgress->exists()) {

			$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_ASSETS);
			$eJournalCodeOD = \journal\JournalCodeLib::getByCode(\journal\JournalSetting::JOURNAL_CODE_OD);

			$eOperationDebit = \journal\OperationLib::createFromValues([
				'accountNumber' => $e['accountNumber'],
				'accountLabel' => $e['accountLabel'],
				'date' => $e['acquisitionDate'],
				'paymentDate' => NULL, // OD : pas de règlement
				'description' => new AssetUi()->getTranslation('in-progress-activation').' '.$e['description'],
				'document' => new AssetUi()->getTranslation('in-progress-activation'),
				'documentDate' => $e['acquisitionDate'],
				'amount' => abs($e['value']),
				'type' => \journal\Operation::DEBIT,
				'financialYear' => $eFinancialYear['id'],
				'hash' => $hash,
				'journalCode' => $eJournalCodeOD['id'] ?? NULL,
			]);

			$eOperationAsset = new \journal\OperationAsset([
				'operation' => $eOperationDebit,
				'asset' => $e,
				'amount' => $e['value'],
				'mode' => \journal\OperationAsset::MATCH,
			]);

			\journal\OperationAsset::model()->insert($eOperationAsset);

			$eOperationCredit = \journal\OperationLib::createFromValues([
				'accountNumber' => $eAssetInProgress['accountNumber'],
				'accountLabel' => $eAssetInProgress['accountLabel'],
				'date' => $e['acquisitionDate'],
				'paymentDate' => NULL, // OD : pas de règlement
				'description' => new AssetUi()->getTranslation('in-progress-activation').' '.$e['description'],
				'document' => new AssetUi()->getTranslation('in-progress-activation'),
				'documentDate' => $e['acquisitionDate'],
				'amount' => abs($e['value']),
				'type' => \journal\Operation::CREDIT,
				'financialYear' => $eFinancialYear['id'],
				'hash' => $hash,
				'journalCode' => $eJournalCodeOD['id'] ?? NULL,
			]);

			$eOperationAsset = new \journal\OperationAsset([
				'operation' => $eOperationCredit,
				'asset' => $eAssetInProgress,
				'amount' => $e['value'],
				'mode' => \journal\OperationAsset::DISPOSAL,
			]);

			\journal\OperationAsset::model()->insert($eOperationAsset);

			// On solde l'immo en cours
			Asset::model()->update($eAssetInProgress, ['status' => Asset::ENDED, 'endedDate' => $e['acquisitionDate']]);

		}

		if($eOperation->notEmpty()) {

			$eOperationAsset = new \journal\OperationAsset([
				'operation' => $eOperation,
				'asset' => $e,
				'amount' => min($eOperation['amount'], $e['value']),
				'mode' => \journal\OperationAsset::MATCH,
			]);

			\journal\OperationAsset::model()->insert($eOperationAsset);

		}

		Asset::model()->commit();

	}

	public static function isTangibleAsset(string $account): bool {

		return \account\AccountLabelLib::isFromClass($account, \account\AccountSetting::TANGIBLE_ASSETS_CLASS) or \account\AccountLabelLib::isFromClass($account, \account\AccountSetting::TANGIBLE_LIVING_ASSETS_CLASS);

	}

	public static function isIntangibleAsset(string $account): bool {

		return \account\AccountLabelLib::isFromClass($account, \account\AccountSetting::INTANGIBLE_ASSETS_CLASS);

	}

	public static function isFinancialAsset(string $account): bool {

		return array_filter(\account\AccountSetting::FINANCIAL_ASSETS_CLASSES, fn($class) => \account\AccountLabelLib::isFromClass($account, $class)) !== [];

	}

	public static function isTangibleLivingAsset(string $account): bool {

		return \account\AccountLabelLib::isFromClass($account, \account\AccountSetting::TANGIBLE_LIVING_ASSETS_CLASS);

	}

	public static function getByInProgress(Asset $eAsset): Asset {

		return Asset::model()
			->select(Asset::getSelection())
			->whereAssetInProgress($eAsset)
			->get();

	}

	/**
	 * Les immobilisations en cours mises en service sur l'exercice, par compte de la fiche en cours, à la valeur de la
	 * fiche qui en est née : createFrom() vire cette valeur du compte 23 au compte du bien, à la date d'achat de la
	 * fiche. La part conservée d'une cession partielle redit les dates de la fiche d'origine et ne compte pas.
	 *
	 * @return array<string, float>
	 */
	public static function getPutInService(\financialYear\FinancialYear $eFinancialYear): array {

		$cAsset = Asset::model()
			->select([
				'inProgressLabel' => new \Sql('m2.accountLabel', 'string'),
				'total' => new \Sql('SUM(m1.value)', 'float'),
			])
			->join(new AssetModel(), 'm1.assetInProgress = m2.id')
			->where('m1.acquisitionDate', '>=', $eFinancialYear['startDate'])
			->where('m1.acquisitionDate', '<=', $eFinancialYear['endDate'])
			->where('m1.splitFrom IS NULL')
			->group(new \Sql('m2.accountLabel'))
			->getCollection();

		$amounts = [];

		foreach($cAsset as $eAsset) {
			$amounts[$eAsset['inProgressLabel']] = round($eAsset['total'], 2);
		}

		return $amounts;

	}

	/**
	 * Les biens achetés sur l'exercice, une fois chacun, à leur valeur d'achat. La part conservée d'une cession
	 * partielle (`splitFrom`) redit la date d'achat de la fiche d'origine, qui compte seule et garde sa valeur
	 * entière, quelle que soit la date de la cession.
	 *
	 * La fiche née de la mise en service d'une immobilisation en cours (`assetInProgress`) reste : la fiche en
	 * cours n'a pas de date d'achat (`Asset::properties()`), et c'est par celle-ci que le bien entre dans un état.
	 */
	public static function getAcquisitions(\financialYear\FinancialYear $eFinancialYear, string $type): \Collection {

		return Asset::model()
			->select(Asset::getSelection())
			->whereAcquisitionDate('>=', $eFinancialYear['startDate'])
			->whereAcquisitionDate('<=', $eFinancialYear['endDate'])
			->whereAccountLabel('LIKE', match($type) {
				'asset' => \account\AccountSetting::ASSET_GENERAL_CLASS.'%',
				'grant' => \account\AccountSetting::GRANT_ASSET_CLASS.'%',
			})
			->whereSplitFrom(NULL)
			->sort(['accountLabel' => SORT_ASC, 'startDate' => SORT_ASC])
			->getCollection();

	}

	private static function applyGrantConditions(\financialYear\FinancialYear $eFinancialYear): AssetModel {

		return Asset::model()
      ->whereStartDate('<=', $eFinancialYear['endDate'])
			->where('endedDate IS NULL or endedDate >= '.Asset::model()->format($eFinancialYear['startDate']))
			->whereAccountLabel('LIKE', \account\AccountSetting::GRANT_ASSET_CLASS.'%')
			->or(
				fn() => $this->whereResumeDate(NULL),
				fn() => $this->whereResumeDate('<=', $eFinancialYear['startDate']),
				fn() => $this->whereStartDate('<=', $eFinancialYear['endDate']),
			)
		;

	}

	public static function countGrantsByFinancialYear(\financialYear\FinancialYear $eFinancialYear): int {

		return self::applyGrantConditions($eFinancialYear)->count();

	}

	public static function getGrantsByFinancialYear(\financialYear\FinancialYear $eFinancialYear): \Collection {

		return self::applyGrantConditions($eFinancialYear)
      ->select(Asset::getSelection())
      ->sort(['accountLabel' => SORT_ASC, 'startDate' => SORT_ASC])
      ->getCollection();
	}

	private static function applyAssetConditions(\financialYear\FinancialYear $eFinancialYear): AssetModel {

		return Asset::model()
			->where('endedDate IS NULL or endedDate >= '.Asset::model()->format($eFinancialYear['startDate']))
			->whereAccountLabel('LIKE', \account\AccountSetting::ASSET_GENERAL_CLASS.'%')
			->whereStatus('!=', Asset::WAITING)
			// Une fiche née d'une cession partielle n'existe qu'à partir de celle-ci : avant, le bien
			// était entier et la fiche d'origine le portait seule. Sa resumeDate est la date de la
			// scission. Sans cette condition, la branche startDate ci-dessous la faisait remonter dans
			// les exercices antérieurs dès que le bien avait été mis en service avant leur ouverture,
			// et le registre comptait deux fois un bien qui n'était pas encore scindé.
			->where('splitFrom IS NULL or resumeDate <= '.Asset::model()->format($eFinancialYear['endDate']))
			// Une fiche sans reprise n'entre au registre qu'une fois acquise : sans borne, un bien acquis en 2026
			// remontait dans le registre de 2024, dont le plan ne porte pas forcément son compte. Une immobilisation
			// en cours soldée par sa mise en service n'a pas de date d'achat, sa fin la situe (endedDate ci-dessus).
			->or(
				fn() => $this->whereResumeDate(NULL)->where('acquisitionDate IS NULL or acquisitionDate <= '.Asset::model()->format($eFinancialYear['endDate'])),
				fn() => $this->whereResumeDate('<=', $eFinancialYear['startDate']),
				fn() => $this->whereStartDate('<=', $eFinancialYear['endDate']),
			)
		;

	}

	public static function countAssetsByFinancialYear(\financialYear\FinancialYear $eFinancialYear): int {

		return self::applyAssetConditions($eFinancialYear)->count();

	}

	private static function applyInProgressConditions(): AssetModel {

		return Asset::model()
			->whereAccountLabel('LIKE', \account\AccountSetting::IN_PROGRESS_ASSETS_CLASS.'%')
			->whereStatus(Asset::WAITING);

	}

	public static function countInProgress(): int {

		return self::applyInProgressConditions()->count();

	}

	public static function getInProgressByFinancialYear(): \Collection {

		return self::applyInProgressConditions()
			->select(
				Asset::getSelection()
				+ ['account?' => fn($e) => \account\Account::delegate($e, 'accountNumber')]
			)
			->sort(['accountLabel' => SORT_ASC, 'startDate' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Les fiches pas encore mises en service dont l'achat remonte à plus de $months mois à la fin de
	 * l'exercice. Une fiche sans date d'achat existe au moins depuis sa saisie : referenceDate prend
	 * alors le jour de sa création.
	 */
	public static function getWaitingOlderThan(\financialYear\FinancialYear $eFinancialYear, int $months): \Collection {

		return Asset::model()
			->select(Asset::getSelection() + [
				'referenceDate' => new \Sql('IFNULL(acquisitionDate, DATE(createdAt))', 'date'),
			])
			->whereStatus(Asset::WAITING)
			->where('IFNULL(acquisitionDate, DATE(createdAt)) < DATE_SUB('.Asset::model()->format($eFinancialYear['endDate']).', INTERVAL '.$months.' MONTH)')
			->sort(['referenceDate' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Les biens encore au registre à la fin de l'exercice, que la clôture demande de confirmer présents :
	 * un bien vendu, donné ou jeté reste à l'actif tant que sa sortie n'est pas saisie, amorti ou non.
	 * Les fiches que acceptDispose() laisserait sortir, sa règle rejouée en SQL (statut, subvention,
	 * immobilisation en cours), moins les immobilisations incorporelles, dont on ne peut pas dire
	 * qu'elles sont encore là, et moins les titres et les prêts, qui ne se perdent ni ne se jettent :
	 * leur sortie se lit sur leurs propres comptes.
	 */
	public static function getOnRegister(\financialYear\FinancialYear $eFinancialYear): \Collection {

		$mAsset = Asset::model()
			->select(Asset::getSelection())
			->whereIsGrant(FALSE)
			->whereStatus('IN', [Asset::ONGOING, Asset::ENDED]);

		foreach([\account\AccountSetting::INTANGIBLE_ASSETS_CLASS, \account\AccountSetting::IN_PROGRESS_ASSETS_CLASS, ...\account\AccountSetting::FINANCIAL_ASSETS_CLASSES] as $class) {
			$mAsset->whereAccountLabel('NOT LIKE', $class.'%');
		}

		return $mAsset
			->whereStartDate('<=', $eFinancialYear['endDate'])
			->sort(['startDate' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

	}

	public static function getAssetsByFinancialYear(\financialYear\FinancialYear $eFinancialYear): \Collection {

		$cAsset = self::applyAssetConditions($eFinancialYear)
			->select(
				Asset::getSelection()
				+ ['account?' => fn($e) => \account\Account::delegate($e, 'accountNumber')]
			)
			->sort(['accountLabel' => SORT_ASC, 'startDate' => SORT_ASC])
			->getCollection();

		foreach($cAsset as $eAsset) {
			self::projectPartialDisposal($eAsset, $eFinancialYear);
		}

		return $cAsset;

	}

	/**
	 * Les biens à l'actif au dernier jour d'un livre des recettes, que le bilan d'entrée du premier exercice au
	 * réel reprend (\financialYear\EntryBalanceLib) : acquis au plus tard ce jour-là, pas encore sortis, et ni
	 * subvention ni immobilisation en cours. Une fiche née d'une cession partielle n'existe qu'à partir de la
	 * scission, comme au registre (applyAssetConditions()).
	 */
	public static function getForEntryBalance(\financialYear\FinancialYear $eFinancialYearPrevious): \Collection {

		return Asset::model()
			->select(Asset::getSelection())
			->whereIsGrant(FALSE)
			->whereStatus('!=', Asset::WAITING)
			->whereAccountLabel('LIKE', \account\AccountSetting::ASSET_GENERAL_CLASS.'%')
			->or(
				fn() => $this->whereAcquisitionDate('<=', $eFinancialYearPrevious['endDate']),
				fn() => $this->whereAcquisitionDate(NULL)->whereStartDate('<=', $eFinancialYearPrevious['endDate']),
			)
			->where('endedDate IS NULL OR endedDate > '.Asset::model()->format($eFinancialYearPrevious['endDate']))
			->where('splitFrom IS NULL OR resumeDate <= '.Asset::model()->format($eFinancialYearPrevious['endDate']))
			->sort(['accountLabel' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection(index: 'id');

	}

	/**
	 * La reprise d'un bien au bilan d'entrée qui suit un livre des recettes, dans la transaction de l'ouverture
	 * (\financialYear\OpeningLib::open()). Le bien repart au premier jour avec un plan linéaire de
	 * `$months` mois, la durée écoulée plus la durée restante, et le cumul repris qui laisse la valeur retenue.
	 * Sans valeur résiduelle, l'annuité de ce plan épuise la valeur retenue en la durée restante exactement.
	 *
	 * Avec une valeur résiduelle, le taux de la durée totale, appliqué à la valeur moins la résiduelle, finirait
	 * le plan avant la durée restante. Une révision de valeur au premier jour ouvre donc un segment sur les mois
	 * restants : le plan comptable y étale la valeur retenue moins la résiduelle (BOI-BIC-AMT-10-30-20 § 10), le
	 * plan fiscal la valeur retenue, et l'écart passe en amortissement dérogatoire (BOI-BIC-AMT-10-30-20 § 20), que
	 * l'exercice au micro-BA ne constate pas (Asset::isExcessIn()). La loi répartit au fiscal la valeur nette
	 * comptable déterminée selon l'article 38 sexdecies L (article 38 sexdecies M de l'annexe III au CGI) : la
	 * valeur proposée, plafonnée à la valeur de réalisation (article 38 sexdecies L, III, de l'annexe III au CGI).
	 *
	 * Une valeur retenue sous la proposée, la valeur de réalisation (article 38 sexdecies L, III, de l'annexe III au
	 * CGI), ajoute la même révision, dont la base est la valeur nette retenue, et le plan fiscal repart de la valeur
	 * retenue, comme le veut l'article 38 sexdecies M de l'annexe III au CGI, puisqu'elle est la valeur nette de L.
	 *
	 * Une valeur retenue sous la valeur résiduelle, qui n'arrive qu'au micro-BA où la valeur fiscale amortit tout le
	 * prix de revient (BOI-BA-BASE-15-20 § 50), ramène la résiduelle à la valeur retenue : le cumul repris ne peut
	 * dépasser la base amortissable (décidé le 2026-11-14).
	 *
	 * Le mode se construit pour l'exercice qu'on ouvre : `economicMode.forced` et `fiscalMode.forced` lisent
	 * l'exercice de la structure connectée, qui peut être encore le livre et forcerait un mode sans amortissement.
	 */
	public static function updateEntryBalance(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear, int $months, float $retained, bool $isLowered): void {

		$eAsset = Asset::model()
			->select(Asset::getSelection())
			->whereId($eAsset['id'])
			->option('for-update')
			->get();

		if($eAsset->empty() or $eAsset->acceptUpdateAll() === FALSE) {
			throw new \NotExpectedAction('Asset cannot be resumed at the entry balance');
		}

		$eStructure = \structure\Structure::getConnected();
		$eFinancialYearConnected = $eStructure['eFinancialYear'];
		$eStructure['eFinancialYear'] = $eFinancialYear;

		$properties = ['economicMode', 'fiscalMode', 'economicDuration', 'fiscalDuration', 'resumeDate', 'economicAmortization'];

		$input = [
			'economicMode' => Asset::LINEAR,
			'fiscalMode' => Asset::LINEAR,
			'economicDuration' => $months,
			'fiscalDuration' => $months,
			'resumeDate' => $eFinancialYear['startDate'],
			'economicAmortization' => round($eAsset['value'] - $retained, 2),
		];

		if($retained < $eAsset['residualValue']) {
			$properties[] = 'residualValue';
			$input['residualValue'] = $retained;
		}

		$fw = new \FailWatch();

		$eAsset->build($properties, $input);

		$eStructure['eFinancialYear'] = $eFinancialYearConnected;

		// buildCorrections() a validé la durée et le cumul hors transaction : un refus ici vient d'une fiche modifiée
		// entre-temps, et défait la transaction ouverte par openFinancialYear(), comme le contrôle d'équilibre.
		$fw->validate(onKo: fn() => Asset::model()->rollBack());

		self::update($eAsset, $properties);

		// La révision ne sert qu'à ouvrir un segment sur les mois restants. La résiduelle se lit après build(), qui a
		// pu la ramener à la valeur retenue : il ne reste alors rien à étaler, et la révision n'ouvrirait aucun segment.
		if($isLowered or ($eAsset->hasResidualDivergence() and $retained > $eAsset['residualValue'])) {

			RevisionLib::create(new Revision([
				'asset' => $eAsset,
				'type' => Revision::VALUE,
				'date' => $eFinancialYear['startDate'],
				'financialYear' => $eFinancialYear,
				'amortizableBase' => RevisionLib::getAmortizableBaseAt($eAsset, $eFinancialYear),
				'durationOld' => $months,
				'durationNew' => $months,
			]));

		}

	}

	/**
	 * Les fiches du registre de la première période, réduites aux biens à l'actif à $inPlaceAt.
	 * Aucune acquisition n'est supposée, mais un bien acquis avant cette date et mis en service après
	 * y entre, son plan commençant plus tard. Une fiche sans date d'achat retombe sur sa mise en
	 * service, comme à la liasse (`\taxReturn\FixedAssetLib::classifyAsset()`) : le bien est à
	 * l'actif et la clôture le dotera.
	 */
	private static function applyInPlaceConditions(\financialYear\FinancialYear $eFinancialYearFirst, string $inPlaceAt): AssetModel {

		return self::applyAssetConditions($eFinancialYearFirst)
			->or(
				fn() => $this->whereAcquisitionDate('<=', $inPlaceAt),
				fn() => $this->whereAcquisitionDate(NULL)->whereStartDate('<=', $inPlaceAt),
			);

	}

	/**
	 * Les fiches que reprend la simulation des amortissements, parmi celles en place à $inPlaceAt
	 * (`applyInPlaceConditions()`).
	 *
	 * Les fiches qui ne peuvent plus rien doter à partir de la première période s'écartent sans
	 * calculer leur plan : une base nulle, ou un plan fini avant cette période. Une fiche reprise à
	 * partir de la période, après la fin de son plan, reste tant que son cumul repris laisse un reste,
	 * que l'exercice de reprise solde.
	 */
	private static function applyProjectionConditions(\financialYear\FinancialYear $eFinancialYearFirst, string $inPlaceAt): AssetModel {

		return self::applyInPlaceConditions($eFinancialYearFirst, $inPlaceAt)
			->whereEconomicMode('!=', Asset::WITHOUT)
			->where('value > residualValue')
			->or(
				fn() => $this->whereEndDate('>=', $eFinancialYearFirst['startDate']),
				fn() => $this
					->whereResumeDate('>=', $eFinancialYearFirst['startDate'])
					->where('economicAmortization < value - residualValue'),
			);

	}

	public static function getProjectionAssets(\financialYear\FinancialYear $eFinancialYearFirst, string $inPlaceAt): \Collection {

		$cAsset = self::applyProjectionConditions($eFinancialYearFirst, $inPlaceAt)
			->select(Asset::getSelection())
			->sort(['accountLabel' => SORT_ASC, 'startDate' => SORT_ASC])
			->getCollection();

		foreach($cAsset as $eAsset) {
			self::projectPartialDisposal($eAsset, $eFinancialYearFirst);
		}

		return $cAsset;

	}

	/**
	 * Le nombre de fiches en place à $inPlaceAt, qu'elles s'amortissent ou non : sans aucune, une
	 * simulation vide ne dit rien des biens, avec une seule, elle dit que tout est amorti.
	 */
	public static function countInPlace(\financialYear\FinancialYear $eFinancialYearFirst, string $inPlaceAt): int {

		return self::applyInPlaceConditions($eFinancialYearFirst, $inPlaceAt)->count();

	}

	/**
	 * Les fiches d'un compte en place à $inPlaceAt (`applyInPlaceConditions()`), qu'elles s'amortissent
	 * ou non : un bien entièrement amorti reste à l'actif, un bien sorti avant la première période n'y
	 * est plus. Elles viennent dans l'ordre où elles sont entrées à l'actif.
	 */
	public static function getInPlace(\financialYear\FinancialYear $eFinancialYearFirst, string $inPlaceAt, string $class): \Collection {

		return self::applyInPlaceConditions($eFinancialYearFirst, $inPlaceAt)
			->select(['id', 'description', 'accountLabel', 'acquisitionDate'])
			->whereAccountLabel('LIKE', $class.'%')
			->sort(['acquisitionDate' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Ramène une fiche scindée à ce qu'elle valait sur l'exercice demandé.
	 *
	 * Une cession partielle laisse deux fiches : celle d'origine, pour la part sortie du bilan, et
	 * celle qui porte la part conservée. Avant la cession il n'y en avait qu'une, entière — et c'est
	 * ce que le registre de cet exercice doit montrer. La fiche d'origine garde donc en base sa
	 * valeur d'acquisition et son historique d'amortissement ; ce qui est sorti vit dans
	 * disposedValue, et c'est la lecture qui tranche selon la date.
	 *
	 * L'inverse — réduire la fiche en base au moment de la cession — réécrivait des exercices clos :
	 * un bien de 31 935,42 € cédé pour 4 000 € en 2026 n'en valait plus que 4 000 dans le registre
	 * 2025, et le contrôle de brut y creusait un écart de la différence.
	 */
	public static function projectPartialDisposal(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): void {

		if(
			($eAsset['disposedValue'] ?? NULL) === NULL or
			(float)$eAsset['value'] <= 0 or
			$eAsset['endedDate'] === NULL or
			$eAsset['endedDate'] > $eFinancialYear['endDate']
		) {
			return;
		}

		$ratio = (float)$eAsset['disposedValue'] / (float)$eAsset['value'];

		// Le bien entier, tel qu'il est sorti : la période de sortie est la sienne, et c'est sur lui que les deux parts se
		// partagent l'excédent réintégré (`AmortizationLib::getRegisterRow()`)
		$eAsset['disposedWhole'] = self::copy($eAsset);

		$eAsset['value'] = (float)$eAsset['disposedValue'];
		$eAsset['residualValue'] = round((float)$eAsset['residualValue'] * $ratio, 2);
		$eAsset['economicAmortization'] = round((float)$eAsset['economicAmortization'] * $ratio, 2);
		$eAsset['excessAmortization'] = round((float)$eAsset['excessAmortization'] * $ratio, 2);
		$eAsset['excessRecovery'] = round((float)$eAsset['excessRecovery'] * $ratio, 2);
		$eAsset['reintegratedAmortization'] = round((float)$eAsset['reintegratedAmortization'] * $ratio, 2);
		// Les écritures du 145 sont passées au nom du bien entier : la part sortie n'en porte que la sienne, comme de son
		// dérogatoire repris (`AmortizationLib::getExcessShare()`).
		$eAsset['disposedShare'] = $ratio;

		if($eAsset['fiscalAmortizationBefore'] !== NULL) {
			$eAsset['fiscalAmortizationBefore'] = round((float)$eAsset['fiscalAmortizationBefore'] * $ratio, 2);
		}

		foreach($eAsset['cAmortization'] ?? new \Collection() as $eAmortization) {
			$eAmortization['amount'] = round((float)$eAmortization['amount'] * $ratio, 2);
		}

		foreach($eAsset['cDepreciation'] ?? new \Collection() as $eDepreciation) {
			$eDepreciation['amount'] = DepreciationLib::getDisposedShare($eDepreciation, $ratio);
		}

	}

	/**
	 * Réconciliation du BRUT des subventions d'investissement, décalque de getBrutDiscrepancies()
	 * côté passif. Compare, par classe à 3 chiffres, le registre des fiches de subvention
	 * (Σ value des fiches 13x actives sur l'exercice) au solde du journal 13x hors 139 sur les
	 * écritures de l'exercice.
	 *   - gap > 0 (registre > journal) : fiche(s) SANS écriture ;
	 *   - gap < 0 (journal > registre) : subvention encaissée SANS fiche.
	 *
	 * Le second cas est le coûteux. La quote-part annuelle 139/747 est produite à partir de la fiche
	 * (AmortizationLib::amortizeGrant()) : sans fiche, la subvention reste au passif indéfiniment et
	 * n'est jamais rapportée au résultat. Chaque exercice est alors sous-évalué sans que rien ne le
	 * signale, la balance restant équilibrée.
	 *
	 * Le 139 s'écarte du journal pour la même raison que le 28x côté actif : c'est le cumul des
	 * reprises, qui vit sous la même racine que le brut qu'il vient réduire.
	 */
	public static function getGrantBrutDiscrepancies(\financialYear\FinancialYear $eFinancialYear): array {

		// Registre : Σ value par classe 3 chiffres. applyGrantConditions() borne déjà les fiches à
		// l'exercice par leur startDate, il n'y a pas de garde d'acquisition à rajouter ici.
		$register = [];

		foreach(self::getGrantsByFinancialYear($eFinancialYear) as $eAsset) {
			$class = mb_substr($eAsset['accountLabel'], 0, 3);
			$register[$class] = round(($register[$class] ?? 0) + (float)$eAsset['value'], 2);
		}

		// Journal : solde des comptes 13x hors 139, par classe 3 chiffres, écritures de l'exercice.
		// Une subvention est un compte de passif : crédit moins débit, pour que le solde et le
		// registre se lisent tous deux en positif.
		$journal = [];

		$cOperation = \journal\Operation::model()
			->select([
				'class'  => new \Sql('SUBSTRING(accountLabel, 1, 3)'),
				'amount' => new \Sql('SUM(IF(type = "credit", amount, -amount))', 'float'),
			])
			->whereAccountLabel('LIKE', \account\AccountSetting::GRANT_ASSET_CLASS.'%')
			->whereAccountLabel('NOT LIKE', \account\AccountSetting::INVESTMENT_GRANT_AMORTIZATION_CLASS.'%')
			->whereFinancialYear($eFinancialYear)
			->group(['class'])
			->having('amount != 0')
			->getCollection();

		foreach($cOperation as $line) {
			$journal[$line['class']] = round((float)$line['amount'], 2);
		}

		$discrepancies = [];

		foreach(array_unique(array_merge(array_keys($register), array_keys($journal))) as $class) {

			$registerValue = $register[$class] ?? 0.0;
			$journalValue = $journal[$class] ?? 0.0;
			$gap = round($registerValue - $journalValue, 2);

			if(abs($gap) > 1) {
				$discrepancies[$class] = ['register' => $registerValue, 'journal' => $journalValue, 'gap' => $gap];
			}

		}

		return $discrepancies;

	}

	/**
	 * Le solde du 145 que rien ne pourra jamais reprendre.
	 *
	 * Le 145 ne bouge que par les fiches : dotation et reprise à la clôture, solde à la cession.
	 * Une comptabilité importée avec un 145 en à-nouveau, mais dont aucune fiche n'est en
	 * dérogatoire ni ne porte de solde repris, garde donc ce montant au passif indéfiniment —
	 * une provision réglementée est temporaire par nature, elle doit finir reprise au résultat.
	 * Mesuré sur la copie de production du 2026-08-21 : une structure, 1 048,28 €.
	 *
	 * Rend 0 quand le solde est nul ou quand au moins une fiche sait mouvementer le compte : dans
	 * ce second cas un écart éventuel relève du rapprochement, pas de l'orphelin.
	 */
	public static function getOrphanExcessBalance(\financialYear\FinancialYear $eFinancialYear): float {

		$balance = \journal\Operation::model()
			->select([
				'amount' => new \Sql('SUM(IF(type = "credit", amount, -amount))', 'float'),
			])
			->whereAccountLabel('LIKE', \account\AccountSetting::EXCESS_AMORTIZATION_CLASS.'%')
			->whereFinancialYear($eFinancialYear)
			->get()['amount'] ?? 0.0;

		$balance = round((float)$balance, 2);

		if($balance === 0.0) {
			return 0.0;
		}

		$capable = Asset::model()
			->or(
				fn() => $this->whereIsExcess(TRUE),
				fn() => $this->where('excessAmortization != excessRecovery')
			)
			->count();

		return ($capable > 0) ? 0.0 : $balance;

	}

	/**
	 * Classe normalisée pour la réconciliation de reprise (contrôle B) : zéros de fin retirés,
	 * et compte d'amortissement (28x) ramené à sa classe brut (28182000 → 2182, 21820000 → 2182)
	 * → registre et grand-livre se comparent sur la même clé quelle que soit la longueur/padding.
	 */
	public static function normalizeAmortizationClass(string $accountLabel): string {

		$class = rtrim($accountLabel, '0');

		if(\account\AccountLabelLib::isAmortizationOrDepreciationClass($class)) {
			$class = \account\AccountLabelLib::getClassFromAmortizationOrDepreciationClass($class);
		}

		return $class;
	}

	/**
	 * Cumul repris que porte une ligne d'à-nouveau, dans le sens du registre, ou NULL si son compte
	 * n'en porte pas. Une subvention tient le sien au débit du 139, à l'inverse d'un amortissement.
	 */
	public static function getResumeAmount(string $accountLabel, float $debit, float $credit): ?float {

		if(str_starts_with($accountLabel, (string)\account\AccountSetting::ASSET_AMORTIZATION_GENERAL_CLASS)) {
			return $credit - $debit;
		}

		if(str_starts_with($accountLabel, \account\AccountSetting::INVESTMENT_GRANT_AMORTIZATION_CLASS)) {
			return $debit - $credit;
		}

		return NULL;

	}

	/**
	 * Réconciliation de la reprise des amortissements (contrôle B), PAR COMPTE. Compare le cumul
	 * déclaré sur les fiches (Σ economicAmortization, la reprise) au solde des comptes 28x et 139 de
	 * l'à-nouveau repris ($fecByClass, fourni par l'appelant : lu du FEC en cours d'import).
	 * L'à-nouveau étant agrégé par compte, on ne peut pas localiser à la fiche — d'où la
	 * granularité « classe ». Renvoie les écarts au-delà de 1 €.
	 *
	 * @param array<string,float> $fecByClass cumul repris du FEC par classe normalisée (getResumeAmount())
	 * @return array<string,array{register:float, fec:float, gap:float}>
	 */
	public static function getResumeDiscrepancies(array $fecByClass): array {

		// Registre : Σ economicAmortization par classe normalisée
		$register = [];
		$cAsset = Asset::model()
			->select(['accountLabel', 'economicAmortization'])
			->whereEconomicAmortization('>', 0)
			->getCollection();

		foreach($cAsset as $eAsset) {
			$class = self::normalizeAmortizationClass($eAsset['accountLabel']);
			$register[$class] = round(($register[$class] ?? 0) + $eAsset['economicAmortization'], 2);
		}

		return self::compareResumeByClass($register, $fecByClass);

	}

	/**
	 * @param array<string,float> $register cumul des fiches par classe normalisée
	 * @param array<string,float> $fecByClass cumul des à-nouveaux par classe normalisée
	 * @return array<string,array{register:float, fec:float, gap:float}>
	 */
	public static function compareResumeByClass(array $register, array $fecByClass): array {

		// Un cabinet peut sous-détailler le brut (2183100) sans sous-détailler l'amortissement
		// (2818300) : la classe la plus fine se range sous celle, plus courte, qui la contient.
		$register = self::foldResumeClasses($register, $fecByClass);
		$fecByClass = self::foldResumeClasses($fecByClass, $register);

		$discrepancies = [];

		foreach(array_unique(array_merge(array_keys($register), array_keys($fecByClass))) as $class) {

			$registerValue = $register[$class] ?? 0.0;
			$fecValue = $fecByClass[$class] ?? 0.0;
			$gap = round($registerValue - $fecValue, 2);

			if(abs($gap) > 1) {
				$discrepancies[$class] = ['register' => $registerValue, 'fec' => $fecValue, 'gap' => $gap];
			}
		}

		return $discrepancies;
	}

	private static function foldResumeClasses(array $values, array $valuesOther): array {

		$folded = [];

		foreach($values as $class => $value) {

			$class = (string)$class;

			if(isset($valuesOther[$class]) === FALSE) {

				$prefix = '';

				foreach(array_keys($valuesOther) as $classOther) {

					$classOther = (string)$classOther;

					if(
						strlen($classOther) > strlen($prefix) and
						strlen($classOther) < strlen($class) and
						str_starts_with($class, $classOther)
					) {
						$prefix = $classOther;
					}

				}

				if($prefix !== '') {
					$class = $prefix;
				}

			}

			$folded[$class] = round(($folded[$class] ?? 0) + $value, 2);

		}

		return $folded;

	}

	/**
	 * Réconciliation du BRUT des immobilisations (pendant de getResumeDiscrepancies, qui ne couvre
	 * que l'amortissement). Compare, par classe à 3 chiffres, le registre des fiches (Σ value des
	 * immos actives sur l'exercice) au solde du journal 2xx (hors 28x) sur les écritures de l'exercice
	 * — la source dont le bilan tire désormais le brut. Tout écart > 1 € est remonté :
	 *   - gap > 0 (registre > journal) : fiche(s) SANS écriture → immo au registre absente du bilan ;
	 *   - gap < 0 (journal > registre) : écriture(s) SANS fiche → immo au bilan absente du registre.
	 * Sert à surfacer ces divergences (fiche oubliée / à-nouveau manquant) que le bilan, parti des
	 * écritures, ne montre plus de lui-même.
	 *
	 * @param \Collection $cAsset Les fiches de getAssetsByFinancialYear($eFinancialYear), que l'appelant lit
	 * une fois pour ce contrôle et pour le registre qu'il affiche à côté.
	 */
	public static function getBrutDiscrepancies(\financialYear\FinancialYear $eFinancialYear, \Collection $cAsset): array {

		// Registre : Σ value par classe 3 chiffres (mêmes fiches que le bilan)
		$register = [];
		foreach($cAsset as $eAsset) {
			if($eAsset['acquisitionDate'] > $eFinancialYear['endDate']) {
				continue;
			}
			// Un bien sorti pendant l'exercice figure au registre pour ses mouvements, mais l'écriture de
			// sortie a soldé son compte 2xx : il ne compte plus au brut de la clôture. Pour une cession
			// partielle, projectPartialDisposal() a ramené la fiche d'origine à la part sortie, et la part
			// gardée vit sur la fiche scindée. De même pour une immobilisation en cours mise en service :
			// createFrom() date sa fin du jour où l'écriture la vire au 21x, où la fiche née prend le relais.
			if(($eAsset->isDisposed() or $eAsset->isInProgress()) and $eAsset['endedDate'] !== NULL and $eAsset['endedDate'] <= $eFinancialYear['endDate']) {
				continue;
			}
			$class = mb_substr($eAsset['accountLabel'], 0, 3);
			$register[$class] = round(($register[$class] ?? 0) + (float)$eAsset['value'], 2);
		}

		// Les immobilisations en cours sont au bilan, un compte 23x étant à l'actif, mais
		// applyAssetConditions() les écarte du registre, qui ne concerne que les biens amortissables.
		// Le journal auquel on se compare, lui, les additionne : sans elles, toute structure qui en
		// porte affiche un écart qu'aucune donnée ne justifie. Elles n'ont pas d'acquisitionDate,
		// c'est leur mise en service qui les situe dans l'exercice.
		$cAssetInProgress = Asset::model()
			->select(['id', 'accountLabel', 'value'])
			->whereStatus(Asset::WAITING)
			->where('startDate IS NULL or startDate <= '.Asset::model()->format($eFinancialYear['endDate']))
			->where('endedDate IS NULL or endedDate >= '.Asset::model()->format($eFinancialYear['startDate']))
			->getCollection();

		foreach($cAssetInProgress as $eAsset) {
			$class = mb_substr($eAsset['accountLabel'], 0, 3);
			$register[$class] = round(($register[$class] ?? 0) + (float)$eAsset['value'], 2);
		}

		// Journal : solde des comptes 2xx (hors 28x) par classe 3 chiffres, écritures de l'exercice
		$journal = [];
		$cOperation = \journal\Operation::model()
			->select([
				'class'  => new \Sql('SUBSTRING(accountLabel, 1, 3)'),
				'amount' => new \Sql('SUM(IF(type = "debit", amount, -amount))', 'float'),
			])
			->whereAccountLabel('LIKE', \account\AccountSetting::ASSET_GENERAL_CLASS.'%')
			->whereAccountLabel('NOT LIKE', \account\AccountSetting::ASSET_AMORTIZATION_GENERAL_CLASS.'%')
			->whereFinancialYear($eFinancialYear)
			->group(['class'])
			->having('amount != 0')
			->getCollection();

		foreach($cOperation as $line) {
			$journal[$line['class']] = round((float)$line['amount'], 2);
		}

		$discrepancies = [];

		foreach(array_unique(array_merge(array_keys($register), array_keys($journal))) as $class) {

			$registerValue = $register[$class] ?? 0.0;
			$journalValue = $journal[$class] ?? 0.0;
			$gap = round($registerValue - $journalValue, 2);

			if(abs($gap) > 1) {
				$discrepancies[$class] = ['register' => $registerValue, 'journal' => $journalValue, 'gap' => $gap];
			}
		}

		return $discrepancies;
	}

	/**
	 * Réconciliation des AMORTISSEMENTS CUMULÉS, pendant de getBrutDiscrepancies() sur le bas de
	 * l'actif. Compare, par classe à 3 chiffres du bien, ce que le registre porte d'amortissements
	 * — le cumul repris à l'entrée dans l'outil, plus les dotations que les clôtures ont écrites —
	 * au solde des comptes 28x du journal sur les écritures de l'exercice.
	 *
	 * Le rapprochement du brut ne suffit pas : deux registres peuvent porter les mêmes valeurs
	 * d'acquisition et des cumuls entièrement différents. Cas vu en production : une structure dont
	 * les fiches avaient été reprises avec leurs cumuls de l'exercice N-1 alors que leur date de
	 * reprise ouvrait N — 26 686,41 € d'écart sur sept comptes à la fois, soit un quart du cumul,
	 * que rien ne signalait puisque le brut, lui, concordait.
	 *
	 * getResumeDiscrepancies() fait la même comparaison à l'import d'un FEC, mais sur le seul cumul
	 * repris : elle ne vaut qu'avant la première clôture, quand aucune dotation n'a encore été
	 * écrite. Ici les dotations enregistrées entrent dans le registre, ce qui rend le contrôle
	 * rejouable à chaque exercice.
	 *
	 * L'écart n'est pas nécessairement une erreur : un bien sorti pendant l'exercice a quitté le
	 * 28x avec ses amortissements, et la dotation de l'exercice courant n'est écrite qu'à la
	 * clôture. Le point est donc à vérifier, jamais bloquant.
	 */
	public static function getAmortizationDiscrepancies(\financialYear\FinancialYear $eFinancialYear): array {

		// Registre : cumul repris + dotations économiques enregistrées, par classe 3 chiffres.
		$register = [];

		foreach(self::getAssetsByFinancialYear($eFinancialYear) as $eAsset) {

			if($eAsset['acquisitionDate'] > $eFinancialYear['endDate']) {
				continue;
			}

			$class = mb_substr($eAsset['accountLabel'], 0, 3);
			$register[$class] = round(($register[$class] ?? 0) + $eAsset->sumAmortizations(), 2);

		}

		// Journal : solde créditeur des comptes 28x, ramené à la classe du bien amorti. Le compte
		// d'amortissement insère un 8 en deuxième position — 2154 s'amortit au 28154 — donc la
		// classe du bien se reconstitue en retirant ce 8, comme le fait
		// AccountLabelLib::getClassFromAmortizationOrDepreciationClass() côté PHP : 28154000 rend
		// 215, la même clé que le registre tire de 21540000.
		$journal = [];

		$cOperation = \journal\Operation::model()
			->select([
				'class'  => new \Sql('CONCAT(SUBSTRING(accountLabel, 1, 1), SUBSTRING(accountLabel, 3, 2))'),
				'amount' => new \Sql('SUM(IF(type = "credit", amount, -amount))', 'float'),
			])
			->whereAccountLabel('LIKE', \account\AccountSetting::ASSET_AMORTIZATION_GENERAL_CLASS.'%')
			->whereFinancialYear($eFinancialYear)
			->group(['class'])
			->having('amount != 0')
			->getCollection();

		foreach($cOperation as $line) {
			$journal[$line['class']] = round((float)$line['amount'], 2);
		}

		// Aucune écriture 28x dans l'exercice : il n'y a rien à rapprocher, et tout le registre
		// sortirait en écart. Le cas n'est pas théorique — l'à-nouveau qui reporte le solde des
		// comptes de bilan naît à la clôture du précédent, donc une structure qui n'a pas encore
		// clôturé n'en a pas. Mesuré sur la copie de production : sans ce garde, le contrôle sonnait
		// chez 15 structures sur 49, dont 9 pour cette seule raison. Une absence d'à-nouveau est un
		// autre sujet, que le rapprochement du brut porte déjà.
		if($journal === []) {
			return [];
		}

		$discrepancies = [];

		foreach(array_unique(array_merge(array_keys($register), array_keys($journal))) as $class) {

			$registerValue = $register[$class] ?? 0.0;
			$journalValue = $journal[$class] ?? 0.0;
			$gap = round($registerValue - $journalValue, 2);

			if(abs($gap) > 1) {
				$discrepancies[$class] = ['register' => $registerValue, 'journal' => $journalValue, 'gap' => $gap];
			}

		}

		return $discrepancies;

	}

	/**
	 * Dotation aux amortissements THÉORIQUE non encore écriturée d'un exercice (= ce que le bilan
	 * applique en plus sur l'actif via getDataForBalanceSheet, mais qui n'est pas encore passé en
	 * écriture). Sur un exercice ouvert, la dotation de l'année n'est comptabilisée qu'à la clôture :
	 * le bilan l'applique côté actif (immo nette réduite) mais le résultat (journal classes 6/7) ne
	 * la voit pas → déséquilibre. On répercute donc ce montant en charge simulée (compte de résultat
	 * ET résultat injecté au bilan) pour rétablir la symétrie.
	 *
	 * = amortissement appliqué par le bilan (registre) − amortissement écrituré au journal 28x
	 * (écritures de l'exercice). Vaut 0 sur un exercice clos (tout est écrituré). Auto-équilibrant.
	 */
	public static function getUnbookedAmortization(\financialYear\FinancialYear $eFinancialYear): float {

		if($eFinancialYear->empty() or $eFinancialYear->isClosed()) {
			return 0.0;
		}

		// Amortissement total appliqué par le bilan (branche théorique du registre)
		$registre = 0.0;
		foreach(self::getDataForBalanceSheet($eFinancialYear, new \financialYear\FinancialYear(), isOpening: FALSE) as $line) {
			$registre += $line['currentDepreciation'];
		}

		// Déjà écrituré au journal (comptes 28x et 29x, écritures de l'exercice). Les 29x doivent y
		// figurer parce que le registre ci-dessus les compte désormais dans currentDepreciation :
		// les omettre ferait passer une dépréciation pourtant écriturée pour une charge à simuler,
		// et la compterait deux fois au résultat.
		$cAmort = \journal\Operation::model()
			->select(['amount' => new \Sql('SUM(IF(type = "credit", amount, -amount))', 'float')])
			->or(
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::ASSET_AMORTIZATION_GENERAL_CLASS.'%'),
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::ASSET_DEPRECIATION_CLASS.'%'),
			)
			->whereFinancialYear($eFinancialYear)
			->getCollection();

		$booked = 0.0;
		foreach($cAmort as $e) { $booked += (float)$e['amount']; }

		return round($registre - $booked, 2);
	}

	public static function getDataForBalanceSheet(\financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearComparison, bool $isOpening): array {

		$data = [];

		$processYear = function(\financialYear\FinancialYear $eFY, string $prefix) use (&$data): void {

			// Le bilan part TOUJOURS des écritures : brut = comptes 2xx, amortissement = comptes 28x,
			// sur les écritures de l'exercice (à-nouveau du 1er jour + mouvements de l'année), comme le
			// reste du bilan. On NE cumule PAS depuis l'origine : les à-nouveau
			// rejouent déjà la position d'ouverture, donc un cumul compterait deux fois les
			// immobilisations d'ouverture. Pas de filtre sur l'asset FK : on couvre les entrées FEC.

			// Brut : solde des comptes 2xx (hors 28x et 29x) par classe à 3 chiffres
			$cBrutByClass = \journal\Operation::model()
				->select([
					'class'  => new \Sql('SUBSTRING(accountLabel, 1, 3)'),
					'amount' => new \Sql('SUM(IF(type = "debit", amount, -amount))', 'float'),
				])
				->whereAccountLabel('LIKE', \account\AccountSetting::ASSET_GENERAL_CLASS.'%')
				->whereAccountLabel('NOT LIKE', \account\AccountSetting::ASSET_AMORTIZATION_GENERAL_CLASS.'%')
				->whereAccountLabel('NOT LIKE', \account\AccountSetting::ASSET_DEPRECIATION_CLASS.'%')
				->whereFinancialYear($eFY)
				->group(['class'])
				->having('amount != 0')
				->getCollection();

			foreach($cBrutByClass as $line) {
				$assetClass = $line['class'];
				if(isset($data[$assetClass]) === FALSE) {
					$data[$assetClass] = [
						'class' => $assetClass,
						'currentBrut' => 0.0,
						'currentDepreciation' => 0.0,
						'currentNet' => 0.0,
						'comparisonBrut' => 0.0,
						'comparisonDepreciation' => 0.0,
						'comparisonNet' => 0.0];
				}
				$data[$assetClass][$prefix.'Brut'] = round((float)$line['amount'], 2);
				$data[$assetClass][$prefix.'Net']  = round($data[$assetClass][$prefix.'Brut'] - $data[$assetClass][$prefix.'Depreciation'], 2);
			}

			// Déductible : solde des comptes 28x et 29x par classe à 4 chiffres
			// (4 chiffres pour distinguer "2811"→"211", "2815"→"215", etc.)
			//
			// Les 29x suivent les 28x : au bilan, l'actif se présente en brut, puis amortissements ET
			// dépréciations, puis net. Une dépréciation minore donc la valeur nette du bien déprécié,
			// elle n'est pas une immobilisation en soi. getClassFromAmortizationOrDepreciationClass()
			// les ramène déjà à leur classe d'actif, 2915 → 215 comme 2815 → 215.
			$cAmortizationByClass = \journal\Operation::model()
				->select([
					'class'  => new \Sql('SUBSTRING(accountLabel, 1, 4)'),
					'amount' => new \Sql('SUM(IF(type = "credit", amount, -amount))', 'float'),
				])
				->or(
					fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::ASSET_AMORTIZATION_GENERAL_CLASS.'%'),
					fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::ASSET_DEPRECIATION_CLASS.'%'),
				)
				->whereFinancialYear($eFY)
				->group(['class'])
				->having('amount != 0')
				->getCollection();

			foreach($cAmortizationByClass as $line) {
				$assetClass = mb_substr(\account\AccountLabelLib::getClassFromAmortizationOrDepreciationClass($line['class']), 0, 3);
				if(isset($data[$assetClass]) === FALSE) {
					continue;
				}
				$data[$assetClass][$prefix.'Depreciation'] = round($data[$assetClass][$prefix.'Depreciation'] + (float)$line['amount'], 2);
				$data[$assetClass][$prefix.'Net']          = round($data[$assetClass][$prefix.'Brut'] - $data[$assetClass][$prefix.'Depreciation'], 2);
			}

			// Exercice NON clôturé (bilan de clôture PROVISOIRE) : la dotation aux amortissements de
			// l'année n'est écriturée qu'à la clôture. On l'ajoute de façon théorique, mais UNIQUEMENT
			// pour les immos présentes au journal — une fiche non écriturée ne doit pas peser sur le
			// bilan (elle est remontée par le contrôle de réconciliation), sinon net négatif. Cette
			// dotation non écriturée est réinjectée au résultat par getUnbookedAmortization → équilibre.
			if($eFY->isClosed() === FALSE) {

				foreach(self::getAssetsByFinancialYear($eFY) as $eAsset) {

					if($eAsset['acquisitionDate'] > $eFY['endDate']) {
						continue;
					}

					if($eAsset->isAmortizable() === FALSE) {
						continue;
					}

					$assetClass = mb_substr($eAsset['accountLabel'], 0, 3);

					// Immo absente du journal (fiche non écriturée) → hors bilan
					if(isset($data[$assetClass]) === FALSE) {
						continue;
					}

					// Dotation de l'année déjà écriturée (présente dans le 28x du journal) → ne pas la rajouter
					$hasCurrentYearAmort = FALSE;
					foreach($eAsset['cAmortization'] as $eAmortization) {
						if(
							$eAmortization['type'] === \asset\Amortization::ECONOMIC
							and $eAmortization['financialYear']->notEmpty()
							and $eAmortization['financialYear']->is($eFY)
						) {
							$hasCurrentYearAmort = TRUE;
						}
					}

					if($hasCurrentYearAmort) {
						continue;
					}

					$dotation = round(self::getCurrentAmortization($eAsset, $eFY), 2);

					$data[$assetClass][$prefix.'Depreciation'] = round($data[$assetClass][$prefix.'Depreciation'] + $dotation, 2);
					$data[$assetClass][$prefix.'Net']          = round($data[$assetClass][$prefix.'Brut'] - $data[$assetClass][$prefix.'Depreciation'], 2);
				}
			}
		};

		$processYear($eFinancialYear, 'current');
		if($eFinancialYearComparison->notEmpty()) {
			$processYear($eFinancialYearComparison, 'comparison');
		}

		ksort($data);
		return $data;

	}

	public static function delete(Asset $e): void {

		Asset::model()->beginTransaction();

			// Une affectation ne survit pas à la fiche qu'elle désigne, des deux côtés du lien : la
			// laisser en place ferait pointer une subvention vers un bien disparu, ou l'inverse.
			AllocationLib::deleteByAsset($e);
			AncillaryLib::deleteByAsset($e);
			\proof\AssetLib::deleteByAsset($e);
			ExpenseLib::deleteByAsset($e);
			// Les mouvements avant les révisions : chacun emporte celle qu'il a ouverte, il ne reste
			// ensuite que les révisions de durée ou de valeur et celle de la scission d'une part
			// conservée. Une dépréciation arrêtée retient la fiche (`Asset::acceptUpdateAll()`), purge
			// d'une reprise de cabinet comprise.
			DepreciationLib::deleteByAsset($e);
			RevisionLib::deleteByAsset($e);

		if($e['assetInProgress']->notEmpty()) {

			$hashes = \journal\OperationAsset::model()
				->select(\journal\OperationAsset::getSelection())
				->whereAsset($e)
				->getCollection()
				->getColumnCollection('operation')
				->getColumn('hash');

		}


		\journal\OperationAsset::model()
			->whereAsset($e)
			->delete();

		parent::delete($e);

		ExpenseLib::emptyCache();

		// Si l'immo était issue d'une immo en cours, on réouvre l'immo en cours
		if($e['assetInProgress']->notEmpty()) {

			Asset::model()->update($e['assetInProgress'], ['status' => Asset::WAITING, 'endedDate' => NULL]);

			$cOperation = \journal\Operation::model()
				->select('id')
				->whereHash('IN', $hashes)
				->whereHash('LIKE', '%'.\journal\JournalSetting::HASH_LETTER_ASSETS) // Ne garde que les écritures de solde
				->getCollection();

			// On supprime les écritures liées à la création de l'asset (solde immo en cours)
			\journal\Operation::model()
				->whereId('IN', $cOperation->getIds())
				->delete();

			// On supprime l'operationAsset liée à l'immo en cours qui soldait l'immo en cours
			\journal\OperationAsset::model()
				->whereOperation('IN', $cOperation->getIds())
				->delete();
		}

		Asset::model()->commit();

	}

	public static function deleteByIds(array $ids): void {

		Asset::model()->beginTransaction();

		Asset::model()
			->whereId('IN', $ids)
			->delete();

		ExpenseLib::emptyCache();

		Amortization::model()
			->whereAsset('IN', $ids)
			->delete();

		Depreciation::model()
			->whereAsset('IN', $ids)
			->delete();

		AncillaryLib::deleteByAssets($ids);

		Asset::model()->commit();

	}

	/**
	 * @throws \ModuleException
	 */
	/**
	 * Les fiches reprises dont le plan s'était déjà achevé, et dont le montant déjà amorti saisi est
	 * inférieur à leur base : le reliquat ne s'amortira jamais, aucune période ne restant à courir.
	 *
	 * L'import CSV avertit déjà quand le cumul saisi s'écarte du théorique, mais son avertissement ne
	 * bloque pas et rien ne le rattrape ensuite. Mesuré : 8 fiches sur le parc, 290,21 € au total,
	 * toutes issues d'imports — les trois lots concernés ont été créés à la seconde près.
	 *
	 * Même tolérance qu'à l'import : 2 % de la base, au moins 1 €. En deçà c'est un arrondi, pas une
	 * saisie incomplète — une fiche du parc traîne ainsi 3 centimes.
	 */
	/**
	 * Les fiches dont le plan a commencé avant le premier exercice de la structure, sans date de
	 * reprise ni montant déjà amorti.
	 *
	 * Leur passé n'est pas entré dans l'outil : elles repartent de zéro, et amortiront une seconde
	 * fois ce qui l'a déjà été ailleurs. Pour une subvention, c'est sa quote-part des exercices
	 * antérieurs qui n'a jamais été portée au résultat.
	 *
	 * Distinct de getResumedWithRemainder(), qui vise les fiches dont le plan était déjà ACHEVÉ avant
	 * la reprise : ici il a seulement commencé.
	 */
	public static function getStartedBeforeFirstFinancialYear(): \Collection {

		$eFinancialYearFirst = \financialYear\FinancialYearLib::getAll()
			->sort(['startDate' => SORT_ASC])
			->first();

		if($eFinancialYearFirst === NULL) {
			return new \Collection();
		}

		return Asset::model()
			->select(Asset::getSelection())
			->where('resumeDate IS NULL')
			->where('economicAmortization = 0')
			->where('startDate IS NOT NULL')
			->whereStartDate('<', $eFinancialYearFirst['startDate'])
			->whereEconomicMode('!=', Asset::WITHOUT)
			->whereStatus('IN', [Asset::ONGOING, Asset::ENDED])
			->sort(['startDate' => SORT_ASC])
			->getCollection();

	}

	/**
	 * Les fiches reprises dont le cumul déclaré s'écarte de ce que leur plan aurait produit à la
	 * date de reprise.
	 *
	 * Le contrôle ne portait que sur les plans DÉJÀ ACHEVÉS à cette date, où le reliquat ne
	 * s'amortira jamais faute de période restante. C'était le cas le plus grave, pas le plus
	 * fréquent : une fiche dont le plan court encore peut porter un cumul faux sans que rien ne le
	 * dise, et l'erreur se propage alors à toutes les dotations à venir. Cas vu en production : une
	 * structure avait repris ses cent trois fiches avec les cumuls de l'exercice précédent, et deux
	 * seulement avaient un plan achevé — les cent une autres passaient sous le radar.
	 *
	 * La tolérance est celle déjà appliquée à l'import CSV par CsvLib::getResumeErrors() : 2 % du
	 * théorique, au moins un euro. Elle absorbe les arrondis et les méthodes antérieures un peu
	 * différentes, pas un exercice entier d'écart. Mesuré sur la copie de production du 2026-08-21 :
	 * 41 fiches hors tolérance sur les 345 fiches reprises du parc, dans 5 structures sur 276.
	 *
	 * L'écart se lit dans les deux sens. Un cumul trop faible fera amortir une seconde fois ce qui
	 * l'a déjà été ailleurs ; un cumul trop fort amputera les dotations restantes, voire les
	 * annulera. Les deux méritent d'être vus.
	 */
	public static function getResumedWithRemainder(): \Collection {

		$cAsset = Asset::model()
			->select(Asset::getSelection())
			->where('resumeDate IS NOT NULL')
			->whereEconomicMode('!=', Asset::WITHOUT)
			->whereStatus('IN', [Asset::ONGOING, Asset::ENDED])
			->getCollection();

		return $cAsset->find(function($eAsset) {

			// Un plan achevé avant la reprise se juge sur sa base : aucune période ne reste pour
			// rattraper, tout ce qui manque au cumul est un reliquat mort. Un plan encore en cours
			// se juge sur ce qu'il aurait produit à la date de reprise.
			$expected = ($eAsset['endDate'] !== NULL and $eAsset['endDate'] < $eAsset['resumeDate'])
				? self::getAmortizableBase($eAsset, 'economic')
				: AmortizationLib::getTheoreticalAmortizationBefore($eAsset, $eAsset['resumeDate']);

			if($expected <= 0) {
				return FALSE;
			}

			$gap = round($expected - (float)$eAsset['economicAmortization'], 2);

			if(abs($gap) <= max(1.0, round($expected * 0.02, 2))) {
				return FALSE;
			}

			// Portés sur la fiche pour que l'écran les affiche sans avoir à les recalculer : le
			// point nommait les fiches sans dire de combien elles s'écartent, ce qui laissait
			// l'utilisateur ressortir son tableau d'amortissement pour chacune.
			$eAsset['expectedAmortization'] = round($expected, 2);
			$eAsset['amortizationGap'] = $gap;

			return TRUE;

		});

	}

	public static function amortizeAll(\financialYear\FinancialYear $eFinancialYear): void {

		// Un livre des recettes n'a ni bilan ni compte d'amortissement : la clôture n'y dote rien. Le
		// mode de chaque fiche est bien forcé à WITHOUT à la saisie (Asset::economicMode.prepare),
		// mais le régime de l'exercice peut changer après elle, et c'est ici qu'il fait foi. Mesuré :
		// deux fiches du parc portent un plan linéaire dans une structure au livre des recettes, dont
		// un tracteur de 9 000 € qui appelait 1 800 € de dotation à la clôture 2026.
		if($eFinancialYear->isCashReceipts()) {
			return;
		}

		Asset::model()->beginTransaction();

		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN);

		// Ce qui est déjà doté sur cet exercice ne l'est pas une seconde fois. Un exercice peut être
		// rouvert puis refermé, et refermer ne doit rien réécrire : ni amortize() ni amortizeGrant()
		// ne vérifient de leur côté, une deuxième clôture produisait un jeu complet de doublons.
		// Le type economic suffit à couvrir les deux chemins, tous deux l'enregistrent. Une cession
		// datée d'un exercice suivant a pu doter celui-ci avant sa clôture (`amortizeBeforeDisposal()`).
		$amortizedAssetIds = AmortizationLib::getAmortizedIds($eFinancialYear);

		$cAsset = self::getAssetsByFinancialYear($eFinancialYear);

		// Le plan de chaque fiche borne la reprise au solde de son 145
		AmortizationLib::fillExcessOperations($cAsset);

		foreach($cAsset as $eAsset) {

			if(
				in_array($eAsset['id'], $amortizedAssetIds) === FALSE and
				$eAsset->isAmortizable() and
				($eAsset['endedDate'] === NULL or $eAsset['endedDate'] >= $eFinancialYear['endDate'])
			) {
				AmortizationLib::amortize($eFinancialYear, $eAsset, endDate: NULL, eJournalCode: $eJournalCode, simulate: FALSE);
			}

			// La dotation aux dépréciations est écrite à part, et hors du garde ci-dessus : amortize()
			// renonce quand la période n'a ni annuité économique ni dérogatoire, une fiche entièrement
			// amortie peut tout de même porter une dépréciation à doter, et une cession qui a doté
			// l'exercice avant sa clôture n'a pas écrit la sienne. Son idempotence se lit sur le journal.
			DepreciationLib::write($eFinancialYear, $eAsset, $eJournalCode, simulate: FALSE);

		}

		$cAssetGrant = self::getGrantsByFinancialYear($eFinancialYear);

		foreach($cAssetGrant as $eAsset) {

			// La reprise qu'une cession a écrite sur l'exercice n'est pas celle de la clôture : elle solde le bien sorti, et
			// la clôture reprend encore les biens conservés (CGI, art. 42 septies, 1)
			if(AllocationLib::hasClosingRecoveryIn($eAsset, $eFinancialYear)) {
				continue;
			}

			if($eAsset->isAmortizable()) {
				AmortizationLib::amortizeGrant($eFinancialYear, $eAsset, simulate: FALSE);
			}

		}

		Asset::model()->commit();
	}

	public static function getAll(\Search $search): \Collection {

		return Asset::model()
			->select(Asset::getSelection())
			->whereAccountLabel($search->get('accountLabel'), if: $search->get('accountLabel') and AssetLib::isAsset($search->get('accountLabel')))
			->or(
				fn() => $this->whereDescription('LIKE', '%'.$search->get('query').'%'),
				fn() => $this->whereAccountLabel('LIKE', '%'.$search->get('query').'%'),
				if: $search->get('query')
			)
			->whereId('NOT IN', $search->get('excludedAssetIds'), if: $search->get('excludedAssetIds'))
			->where(
				fn() => 'NOT '.new \journal\OperationAssetModel()
					->whereAsset(new \Sql('m1.id'))
					->whereMode(\journal\OperationAsset::DISPOSAL)
					->whereOperation('IN', new \journal\OperationModel()
						->select('id')
						->whereAccountLabel('LIKE', \account\AccountSetting::PRODUCT_ACCOUNT_CLASS.'%')
						->getSql('t'))
					->existsSql(),
				if: $search->get('withoutDisposalProduct')
			)
			->sort(['acquisitionDate' => SORT_DESC])
			->getCollection();
	}

	/**
	 * Les fiches proposées sur un produit de cession : ni subvention ni en attente, sans produit déjà au journal
	 * (le même filtre que le refus de `OperationAssetLib::createFromSelection()`), et sans les ventes qui s'écrivent
	 * depuis leur fiche. Chacune porte le taux de TVA dont la ligne de vente se préremplit, lu à la date de
	 * cession : celle de la fiche vendue, sinon celle de la ligne que la recherche porte (`date`). Sans l'une ni
	 * l'autre, aucun taux ne se propose, la règle changeant au 1er janvier 2027
	 * (`AssetSetting::SALE_UNDEDUCTED_EXEMPTION_CLOSED_FROM`). L'indemnité d'un bien détruit ou volé est hors du
	 * champ de la TVA (BOI-TVA-BASE-10-10-50 § 310) : elle prend un taux nul, à toute date. La vente de titres est
	 * exonérée (`isSaleTaxable()`).
	 *
	 * Sous un produit de cession, seules les fiches qui se vendent à ce compte se proposent : des titres au 7671,
	 * les autres au 757 (`Asset::getDisposalProductClass()`).
	 */
	public static function getForDisposalProduct(\structure\Structure $eStructure, \Search $search): \Collection {

		$search->set('withoutDisposalProduct', TRUE);

		$accountLabel = $search->get('accountLabel');

		$cAsset = self::getAll($search)->find(fn($eAsset) => (
			$eAsset['isGrant'] === FALSE and
			$eAsset['status'] !== Asset::WAITING and
			self::isSaleWrittenFromSheet($eAsset) === FALSE and
			(self::isDisposalProduct((string)$accountLabel) === FALSE or \account\AccountLabelLib::isFromClass($accountLabel, $eAsset->getDisposalProductClass()))
		));

		foreach($cAsset as $eAsset) {

			if($eAsset->acceptIndemnity()) {
				$eAsset['saleVatRate'] = 0.0;
				$eAsset['saleVatRule'] = \journal\Operation::VAT_HC;
				continue;
			}

			if($eAsset->isFinancial()) {
				$eAsset['saleVatRate'] = 0.0;
				$eAsset['saleVatRule'] = \journal\Operation::VAT_0;
				continue;
			}

			$date = ($eAsset['status'] === Asset::SOLD) ? $eAsset['endedDate'] : $search->get('date');

			$eAsset['saleVatRate'] = ($date !== NULL) ? self::getSaleVatRateCashAccounting($eStructure, $eAsset, $date) : NULL;
			$eAsset['saleVatRule'] = \journal\Operation::VAT_STD_COLLECTED;

		}

		return $cAsset;

	}

	public static function isInProgress(string $class): bool {

			return str_starts_with($class, \account\AccountSetting::IN_PROGRESS_ASSETS_CLASS);

	}

	public static function isGrant(string $class): bool {

			return str_starts_with($class, \account\AccountSetting::GRANT_ASSET_CLASS);

	}

	public static function isAsset(string $class): bool {

		return str_starts_with($class, \account\AccountSetting::ASSET_GENERAL_CLASS) and str_starts_with($class, \account\AccountSetting::ASSET_AMORTIZATION_GENERAL_CLASS) === FALSE;

	}

	/** Le produit de la cession d'une immobilisation, que la fiche vendue désigne : le 757, ou le 7671 pour des titres. */
	public static function isDisposalProduct(string $accountLabel): bool {

		return \account\AccountLabelLib::isFromClasses($accountLabel, [\account\AccountSetting::PRODUCT_ASSET_VALUE_CLASS, \account\AccountSetting::PRODUCT_FINANCIAL_ASSET_VALUE_CLASS]);

	}

	public static function unattach(\journal\Operation $eOperation, Asset $eAsset): void {

		\journal\Operation::model()->beginTransaction();

			$eOperationAsset = \journal\OperationAsset::model()
				->select(\journal\OperationAsset::getSelection())
				->whereOperation($eOperation)
				->whereAsset($eAsset)
				->get();

			if($eOperationAsset['mode'] === \journal\OperationAsset::ADD) {

				// Inverse de attach() : on retire ce qu'un débit avait ajouté, on rajoute ce qu'un crédit avait retiré.
				$sign = match($eOperation['type']) {
					\journal\Operation::CREDIT => '+',
					\journal\Operation::DEBIT => '-',
				};

				Asset::model()->update($eAsset, ['value' => new \Sql('GREATEST(0, value '.$sign.' '.($eOperationAsset['amount']).')')]);

			}

			\journal\OperationAsset::model()
				->whereOperation($eOperation)
				->whereAsset($eAsset)
				->delete();

		\journal\Operation::model()->commit();
	}

	/**
	 * Le rattachement qu'un groupe d'écritures vient de poser sur un produit de cession, quand le bien
	 * qu'il désigne n'est pas encore sorti du bilan.
	 *
	 * Le lien et non la fiche seule : l'écriture qu'il porte donne le prix et la date, dont le panneau
	 * de cession se pré-remplit.
	 *
	 * Le premier bien encore au bilan quand la vente en solde plusieurs : une facture qui couvre trois
	 * serres se saisit en trois lignes d'un même groupe, et l'utilisateur est mené sur la première.
	 * Le panneau lui signale les autres, et le contrôle de clôture rattrape ce qu'il aurait laissé.
	 */
	public static function getPendingDisposal(\Collection $cOperation): \journal\OperationAsset {

		$cOperationAsset = \journal\OperationAsset::model()
			->select(\journal\OperationAsset::getSelection())
			->whereOperation('IN', $cOperation->getIds())
			->whereMode(\journal\OperationAsset::DISPOSAL)
			->sort(['operation' => SORT_ASC])
			->getCollection();

		foreach($cOperationAsset as $eOperationAsset) {

			if(self::getById($eOperationAsset['asset'])->acceptDispose()) {
				return $eOperationAsset;
			}

		}

		return new \journal\OperationAsset();

	}

	/**
	 * Le rapprochement des cessions de l'exercice : ce qui est complet, et ce qui ne l'est que d'un côté.
	 *
	 * Une vente s'écrit des deux mains. D'un côté le produit au journal, de l'autre la sortie du bien
	 * du bilan, et c'est le rattachement qui les relie. Chacune peut exister sans l'autre, et rien ne
	 * le signalait : une écriture de produit orpheline laisse le bien s'amortir alors qu'il est vendu,
	 * une fiche sortie sans produit fait disparaître la recette.
	 *
	 * L'appariement ne se fait que sur un montant strictement égal. C'est le seul signal qui ne se
	 * trompe pas : deux ventes du même exercice au centime près sont rarissimes, alors qu'une
	 * proximité de dates rapprocherait n'importe quoi. Sans montant égal, on ne propose rien plutôt
	 * que de suggérer à tort — l'utilisateur choisira lui-même.
	 *
	 * @return array{complete: int, orphanOperations: \Collection, orphanAssets: \Collection, matches: array<int, int>}
	 */
	public static function getDisposalReconciliation(\financialYear\FinancialYear $eFinancialYear): array {

		$empty = [
			'complete' => 0,
			'toComplete' => 0,
			'orphanOperations' => new \Collection(),
			'orphanAssets' => new \Collection(),
			'pendingAssets' => new \Collection(),
			'eFinancialYearDisposal' => new \financialYear\FinancialYear(),
			'matches' => [],
		];

		if($eFinancialYear->empty()) {
			return $empty;
		}

		// Les écritures de produit de cession de l'exercice, et celles d'entre elles qu'une fiche porte.
		$cOperation = \journal\Operation::model()
			->select(['id', 'date', 'accountLabel', 'amount', 'description'])
			->whereFinancialYear($eFinancialYear)
			->or(
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::PRODUCT_ASSET_VALUE_CLASS.'%'),
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::PRODUCT_FINANCIAL_ASSET_VALUE_CLASS.'%')
			)
			->whereType(\journal\Operation::CREDIT)
			->sort(['date' => SORT_ASC])
			->getCollection();

		$linkedOperationIds = \journal\OperationAsset::model()
			->select(['operation'])
			->whereOperation('IN', $cOperation->getIds(), if: $cOperation->notEmpty())
			->whereMode(\journal\OperationAsset::DISPOSAL)
			->getCollection()
			->getColumnCollection('operation')
			->getIds();

		// Les fiches sorties dans l'exercice avec un prix déclaré, et celles qui portent un produit. Au livre des
		// recettes, l'apport et le retrait sortent sans 757 (décision 1) : aucun produit ne leur manque.
		//
		// L'indemnité d'un sinistre se rattache à l'exercice où l'assureur l'accorde (BOI-BIC-PVMV-20-30-10 § 380),
		// celui où la liasse la range : une fiche sinistrée se relève là où son 757 manque, et non l'année du
		// sinistre. Sans date d'accord, elle reste à la date du sinistre. La liste se lit dans le même ordre.
		$disposalDate = new \Sql('IF(m1.disposalReason = \''.Asset::LOSS.'\', COALESCE(m1.indemnityDate, m1.endedDate), m1.endedDate)');

		$cAsset = Asset::model()
			->select(['id', 'description', 'endedDate', 'amountSold', 'accountLabel', 'status', 'disposalReason'])
			->whereStatus('IN', [Asset::SOLD, Asset::SCRAPPED])
			->whereDisposalReason('NOT IN', [Asset::CONTRIBUTION, Asset::WITHDRAWAL], if: $eFinancialYear->isCashReceipts())
			->where('amountSold > 0')
			->where($disposalDate, '>=', $eFinancialYear['startDate'])
			->where($disposalDate, '<=', $eFinancialYear['endDate'])
			->sort(new \Sql($disposalDate.' ASC'))
			->getCollection();

		$assetWithProductIds = \journal\OperationAsset::model()
			->select(['asset', 'operation' => ['id', 'accountLabel']])
			->whereAsset('IN', $cAsset->getIds(), if: $cAsset->notEmpty())
			->whereMode(\journal\OperationAsset::DISPOSAL)
			->getCollection()
			->find(fn($e) => \account\AccountLabelLib::isFromClass($e['operation']['accountLabel'], \account\AccountSetting::PRODUCT_ACCOUNT_CLASS))
			->getColumnCollection('asset')
			->getIds();

		$orphanOperations = $cOperation->find(fn($e) => in_array($e['id'], $linkedOperationIds) === FALSE);
		$orphanAssets = $cAsset->find(fn($e) => in_array($e['id'], $assetWithProductIds) === FALSE);

		foreach($orphanAssets as $eAsset) {
			$eAsset['cOperationSold'] = new \Collection();
			$eAsset['eFinancialYearSale'] = $eFinancialYear;
			$eAsset['isSaleChargeableOnDelivery'] = self::isSaleChargeableOnDelivery($eAsset, $eFinancialYear, $eAsset['endedDate']);
			$eAsset['assertSale'] = $eAsset->assertSale();
		}

		// Les biens dont le produit est au journal et rattaché, mais qui n'ont pas quitté le bilan.
		// Rien ne les signalait : l'écriture n'est plus orpheline, et la fiche n'étant pas sortie elle
		// n'entre dans aucun des deux décomptes. La vente est pourtant à moitié faite — il manque la
		// dotation complémentaire, la sortie du cumul, la valeur nette comptable et le brut.
		$pendingAssets = \journal\OperationAsset::model()
			->select(['asset' => ['id', 'description', 'value', 'status', 'accountLabel', 'isGrant'], 'operation' => ['id', 'amount', 'date']])
			->whereOperation('IN', $cOperation->getIds(), if: $cOperation->notEmpty())
			->whereMode(\journal\OperationAsset::DISPOSAL)
			->getCollection()
			->find(fn($e) => $e['asset']['status'] === Asset::ONGOING)
			->getColumnCollection('asset');

		// Une cession complète est une fiche sortie qui porte son produit : c'est le seul décompte qui
		// ne double pas, une écriture pouvant solder plusieurs fiches et une fiche plusieurs écritures.
		$complete = $cAsset->count() - $orphanAssets->count();

		$matches = self::matchDisposalsByAmount($orphanOperations, $orphanAssets);

		return [
			'complete' => $complete,
			// Ce que l'écran montre réellement : une paire appariée est une seule vente à compléter,
			// et la compter des deux côtés annonçait plus de lignes qu'il n'y en avait.
			'toComplete' => $orphanOperations->count() + ($orphanAssets->count() - count($matches)) + $pendingAssets->count(),
			'orphanOperations' => $orphanOperations,
			'orphanAssets' => $orphanAssets,
			'pendingAssets' => $pendingAssets,
			// Clôturé une fois, l'exercice ne reçoit plus la sortie de ces biens : le contrôle nomme celui qui la recevra
			'eFinancialYearDisposal' => $eFinancialYear->hasClosed() ? self::getFinancialYearForDisposal($eFinancialYear) : new \financialYear\FinancialYear(),
			'matches' => $matches,
		];

	}

	/**
	 * Apparie une écriture orpheline et une fiche orpheline de même montant, chacune une seule fois.
	 *
	 * @return array<int, int> identifiant d'écriture => identifiant de fiche
	 */
	private static function matchDisposalsByAmount(\Collection $cOperation, \Collection $cAsset): array {

		$matches = [];
		$taken = [];

		foreach($cOperation as $eOperation) {

			foreach($cAsset as $eAsset) {

				if(in_array($eAsset['id'], $taken)) {
					continue;
				}

				if(round((float)$eOperation['amount'], 2) === round((float)$eAsset['amountSold'], 2)) {

					$matches[$eOperation['id']] = $eAsset['id'];
					$taken[] = $eAsset['id'];
					break;

				}

			}

		}

		return $matches;

	}

	/**
	 * Les autres biens que le même groupe d'écritures a vendus et qui ne sont pas encore sortis.
	 *
	 * Se lit depuis la fiche et son groupe, sans rien porter dans l'URL : rouvrir la cession des
	 * semaines plus tard signale les mêmes biens restants.
	 */
	public static function getOtherPendingDisposals(Asset $eAsset, array $hashes): \Collection {

		$hashes = array_filter($hashes);

		if($hashes === [] or $eAsset->empty()) {
			return new \Collection();
		}

		$cOperationAsset = \journal\OperationAsset::model()
			->select([
				'asset' => ['description', 'status', 'isGrant', 'accountLabel'],
				'operation' => ['id', 'hash', 'accountLabel'],
			])
			->whereMode(\journal\OperationAsset::DISPOSAL)
			->whereAsset('!=', $eAsset)
			->getCollection();

		return $cOperationAsset
			->find(fn($e) => in_array($e['operation']['hash'], $hashes))
			->find(fn($e) => \account\AccountLabelLib::isFromClass($e['operation']['accountLabel'], \account\AccountSetting::PRODUCT_ACCOUNT_CLASS))
			->getColumnCollection('asset')
			->find(fn($e) => $e->acceptDispose());

	}

	/**
	 * Les écritures de produit déjà rattachées à cette fiche.
	 *
	 * Lues depuis la fiche et non depuis l'URL : ouvrir la cession d'un bien dont la vente est déjà
	 * saisie doit donner le même écran, qu'on y arrive en enchaînant depuis l'écriture ou par le
	 * registre des semaines plus tard.
	 *
	 * Le mode ne suffit pas à les reconnaître : dispose() rattache aussi ses propres écritures en
	 * DISPOSAL, sur le 28x, le 657 et le compte du bien. C'est la classe 7 qui départage le produit
	 * de la sortie.
	 */
	public static function getDisposalProducts(Asset $eAsset): \Collection {

		if($eAsset->empty()) {
			return new \Collection();
		}

		// Sélection explicite : celle d'OperationAsset ne porte de l'écriture que son compte et son
		// hash, alors que le panneau en attend le montant, la date et l'acquéreur, et la cession son taux.
		return \journal\OperationAsset::model()
			->select([
				'operation' => ['id', 'accountLabel', 'amount', 'date', 'hash', 'vatRate', 'thirdParty' => ['id', 'name']],
			])
			->whereAsset($eAsset)
			->whereMode(\journal\OperationAsset::DISPOSAL)
			->getCollection()
			->getColumnCollection('operation')
			->find(fn($e) => \account\AccountLabelLib::isFromClass($e['accountLabel'], \account\AccountSetting::PRODUCT_ACCOUNT_CLASS));

	}

	/**
	 * À l'engagement, la TVA d'une livraison de biens est exigible à la livraison, son fait générateur
	 * (BOI-TVA-BASE-20-10-20221221 § 1), sauf pour les exploitants agricoles, dont elle l'est à
	 * l'encaissement du prix (article 298 bis du CGI, I-2°, BOI-TVA-SECT-80-30-30-20120912 § 1) hors option pour
	 * les débits. Une cession que `$isChargeableOnDelivery` ne dit pas exigible à la livraison l'est donc à
	 * l'encaissement, et sa TVA attend au 44588 (`getSaleVatAccount()`). Le 757 désigne le compte de sa
	 * ligne de TVA, que les déclarations lisent pour savoir si sa base est exigible.
	 *
	 * Une cession exigible à la livraison (`isSaleChargeableOnDelivery()`) s'écrit de même à sa date, avec
	 * sa créance au 462, en trésorerie aussi : sa TVA ne peut attendre l'opération bancaire.
	 *
	 * Le produit va au 757 au livre des recettes aussi, et jamais au 70 : le prix de cession d'un élément de
	 * l'actif immobilisé est exclu des recettes (article 64 bis du CGI), que le livre des recettes et les seuils lisent au 70.
	 *
	 * Un apport et un retrait n'encaissent aucun prix, et leur contrepartie suit le motif. L'apport reçoit des
	 * titres, au compte `$titlesClass` (261, ou 271 sans lien durable) pour la valeur hors taxe, et la TVA, que
	 * la société verse à l'apporteur qui en est redevable (article 283 du CGI), attend au 462 l'opération
	 * bancaire de ce versement (décision 13). Le retrait débite le compte de l'exploitant (108) du montant
	 * toutes taxes comprises : c'est lui qui prend le bien, et lui qui paie la taxe. Aucun règlement ne le suit.
	 *
	 * Le produit va au compte `$productClass` : le 757, ou le 7671 pour des titres (`Asset::getDisposalProductClass()`).
	 *
	 * @return array{sale: \Collection, settlement: \Collection}
	 */
	public static function getSaleOperations(\financialYear\FinancialYear $eFinancialYear, float $amountSold, ?float $vatRate, string $description, bool $isChargeableOnDelivery, string $disposalReason = Asset::SALE, string $titlesClass = \account\AccountSetting::PARTICIPATING_INTERESTS_CLASS, string $productClass = \account\AccountSetting::PRODUCT_ASSET_VALUE_CLASS): array {

		$vat = ($vatRate > 0) ? round($amountSold * $vatRate / 100, 2) : 0.0;
		$amountIncludingVat = round($amountSold + $vat, 2);

		$isWrittenOnDisposal = ($eFinancialYear->isAccrualEnabled() or $isChargeableOnDelivery);

		$build = fn(string $class, string $type, float $amount) => new \journal\Operation([
			'date' => NULL,
			'accountNumber' => $class,
			'accountLabel' => \account\AccountLabelLib::pad($class),
			'type' => $type,
			'amount' => $amount,
			'description' => $description,
			'vatRate' => 0.0,
			'vatAccountNumber' => NULL,
		]);

		$eOperationProduct = $build($productClass, \journal\Operation::CREDIT, $amountSold);

		// L'indemnité d'un sinistre se comptabilise comme un prix de cession (BOI-BIC-PVMV-10-10-20 § 570), sans TVA
		$cOperationSale = new \Collection(match($disposalReason) {
			Asset::SALE, Asset::LOSS => [
				$build($isWrittenOnDisposal ? \account\AccountSetting::RECEIVABLES_ON_ASSET_DISPOSAL_CLASS : \account\AccountSetting::BANK_ACCOUNT_CLASS, \journal\Operation::DEBIT, $amountIncludingVat),
			],
			Asset::CONTRIBUTION => [
				$build($titlesClass, \journal\Operation::DEBIT, $amountSold),
				...(($vat > 0) ? [$build(\account\AccountSetting::RECEIVABLES_ON_ASSET_DISPOSAL_CLASS, \journal\Operation::DEBIT, $vat)] : []),
			],
			Asset::WITHDRAWAL => [
				$build((string)\account\AccountSetting::OWNER_S_ACCOUNT_CLASS, \journal\Operation::DEBIT, $amountIncludingVat),
			],
		});

		$cOperationSale[] = $eOperationProduct;

		if($vatRate > 0) {

			$vatAccount = self::getSaleVatAccount($eFinancialYear, $isChargeableOnDelivery);

			$eOperationProduct['vatRate'] = $vatRate;
			$eOperationProduct['vatAccountNumber'] = $vatAccount;

			$cOperationSale[] = $build($vatAccount, \journal\Operation::CREDIT, $vat);

		}

		$cOperationSettlement = new \Collection();

		$amountSettled = match($disposalReason) {
			Asset::SALE, Asset::LOSS => $isWrittenOnDisposal ? $amountIncludingVat : NULL,
			Asset::CONTRIBUTION => ($vat > 0) ? $vat : NULL,
			Asset::WITHDRAWAL => NULL,
		};

		if($amountSettled !== NULL) {
			$cOperationSettlement[] = $build(\account\AccountSetting::BANK_ACCOUNT_CLASS, \journal\Operation::DEBIT, $amountSettled);
			$cOperationSettlement[] = $build(\account\AccountSetting::RECEIVABLES_ON_ASSET_DISPOSAL_CLASS, \journal\Operation::CREDIT, $amountSettled);
		}

		return ['sale' => $cOperationSale, 'settlement' => $cOperationSettlement];

	}

	/**
	 * L'exigibilité d'une cession est la sienne, et non celle de la structure que lit
	 * `FecLib::getSaleVatPendingAccount()` pour les ventes ordinaires : la TVA d'une cession taxée n'est
	 * exigible qu'à la livraison ou à l'encaissement (`isSaleChargeableOnDelivery()`). À l'engagement, la
	 * seconde attend au 44588, chez une structure aux débits aussi pour un bien corporel cédé à partir du
	 * 1er janvier 2027, et la première n'y passe jamais, même chez une structure aux encaissements : la part
	 * non agricole d'un bien suit la livraison (article L. 214-2 du CIBS, cadrage L2 § 9).
	 */
	public static function getSaleVatAccount(\financialYear\FinancialYear $eFinancialYear, bool $isChargeableOnDelivery): string {

		if($isChargeableOnDelivery === FALSE and $eFinancialYear->notEmpty() and $eFinancialYear->isAccrualEnabled()) {
			return \account\AccountSetting::VAT_SELL_PENDING_CLASS;
		}

		return \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT;

	}

	/**
	 * L'exercice de sortie d'une fiche, clos compris, puisqu'une fiche se consulte encore des années après
	 * sa cession. Vide pour une fiche en service ou sortie hors de tout exercice connu. Lu une fois par la
	 * page, qui le passe à `prepareSale()` et à `prepareSummary()`.
	 */
	public static function getDisposalFinancialYear(Asset $eAsset): \financialYear\FinancialYear {

		return ($eAsset['endedDate'] === NULL)
			? new \financialYear\FinancialYear()
			: \financialYear\FinancialYearLib::getByDate($eAsset['endedDate']);

	}

	/**
	 * L'exercice qui reçoit une sortie de l'actif : celui qu'on consulte, à défaut l'exercice ouvert du jour, à défaut le
	 * dernier ouvert. Un exercice clôturé une fois n'en reçoit plus, même rouvert (`Asset::endedDate.closed`). Vide quand
	 * aucun ne la reçoit. Le panneau Céder y prend ses bornes, et le contrôle de clôture d'un exercice rouvert le nomme.
	 */
	public static function getFinancialYearForDisposal(\financialYear\FinancialYear $eFinancialYearConsulted): \financialYear\FinancialYear {

		$acceptDisposal = fn(\financialYear\FinancialYear $eFinancialYear) => (
			$eFinancialYear->notEmpty() and
			$eFinancialYear['status'] === \financialYear\FinancialYear::OPEN and
			$eFinancialYear->hasClosed() === FALSE
		);

		if($acceptDisposal($eFinancialYearConsulted)) {
			return $eFinancialYearConsulted;
		}

		$eFinancialYearOpen = \financialYear\FinancialYearLib::getCurrentOpenFinancialYear();

		if($acceptDisposal($eFinancialYearOpen)) {
			return $eFinancialYearOpen;
		}

		return \financialYear\FinancialYearLib::getOpenFinancialYears()->find($acceptDisposal, limit: 1, default: new \financialYear\FinancialYear());

	}

	public static function prepareSale(Asset $eAsset, \financialYear\FinancialYear $eFinancialYearSale): void {

		$eAsset['cOperationSold'] = self::getDisposalProducts($eAsset);
		$eAsset['eFinancialYearSale'] = $eFinancialYearSale;
		$eAsset['isSaleTaxable'] = ($eAsset['endedDate'] !== NULL and self::isSaleTaxable($eAsset));
		$eAsset['isSaleChargeableOnDelivery'] = (
			$eAsset['endedDate'] !== NULL and
			self::isSaleChargeableOnDelivery($eAsset, $eAsset['eFinancialYearSale'], $eAsset['endedDate'])
		);
		$eAsset['saleVatAccount'] = self::getSaleVatAccount($eAsset['eFinancialYearSale'], $eAsset['isSaleChargeableOnDelivery']);

	}

	/**
	 * Ce que le résumé de la fiche dit de sa valeur et de sa sortie (`AssetUi::getSummary()`).
	 *
	 * Le résultat de cession compte le prix de la liasse (`FixedAssetLib::getPrice()`) : l'indemnité d'un
	 * sinistre, la valeur vénale d'un retrait, zéro pour un rebut sans montant. La fiche et sa
	 * ventilation fiscale partent ainsi du même prix. Une vente enregistrée sans prix n'en a pas pour la
	 * liasse : la fiche la compte à zéro, comme l'écran de clôture (`ClosingLib::getChecksData()`), et
	 * signale le prix manquant (`isPriceMissing`). Une fiche arrivée au bout de son plan n'est pas
	 * sortie par une cession et n'a pas de résultat.
	 *
	 * Le livre des recettes se lit sur l'exercice de sortie, que la fiche raconte, et non sur
	 * l'exercice que l'utilisateur consulte. Le coût, lui, est celui de l'exercice consulté (F-10).
	 */
	public static function prepareSummary(Asset $eAsset, \financialYear\FinancialYear $eFinancialYearDisposal): void {

		$eAsset['netValue'] = self::getSummaryNetValue($eAsset, $eFinancialYearDisposal);
		$eAsset['isDisposedAtCashReceipts'] = ($eFinancialYearDisposal->notEmpty() and $eFinancialYearDisposal->isCashReceipts());

		$isDisposed = in_array($eAsset['status'], [Asset::SOLD, Asset::SCRAPPED], TRUE);

		$price = $isDisposed ? \taxReturn\FixedAssetLib::getPrice($eAsset) : NULL;

		$eAsset['isPriceMissing'] = ($isDisposed and $price === NULL);
		$eAsset['disposalResult'] = $isDisposed ? round(($price ?? 0.0) - $eAsset['netValue'], 2) : NULL;

		$eAsset['disposalFiscal'] = self::getFiscalDisposal($eAsset, $eFinancialYearDisposal);
		$eAsset['fiscalNetValue'] = self::getFiscalNetValue($eAsset['disposalFiscal'], $eAsset['isDisposedAtCashReceipts'] ? NULL : $eAsset['netValue']);
		$eAsset['fiscalNetValueCalculation'] = self::getFiscalNetValueCalculation($eAsset['disposalFiscal'], $eFinancialYearDisposal);

		// Au livre des recettes, la sortie n'écrit rien au 145 (`dispose()`)
		$eAsset['excessRecoveredOnDisposal'] = $eAsset['isDisposedAtCashReceipts'] ? 0.0 : AmortizationLib::getExcessRecoveredOnDisposal($eAsset);

		$eAsset['expenseCost'] = ExpenseLib::getCost($eAsset, \structure\Structure::getConnected()['eFinancialYear']);

	}

	/**
	 * La valeur nette comptable de la fiche. Après une cession partielle, c'est celle de la part sortie,
	 * la seule que la cession a portée au 657 : la fiche garde la valeur du bien entier, qui vaut pour
	 * les exercices antérieurs, et se projette comme le registre de l'exercice de sortie la projette.
	 *
	 * Elle se diminue de la dépréciation de la fiche : la sortie en reprend la part cédée, que la projection
	 * retient, et ne l'enregistre pas en reprise sur la fiche.
	 */
	private static function getSummaryNetValue(Asset $eAsset, \financialYear\FinancialYear $eFinancialYearDisposal): float {

		if(
			$eAsset['disposedValue'] === NULL or
			$eFinancialYearDisposal->empty()
		) {
			$eAssetProjected = $eAsset;
		} else {
			$eAssetProjected = self::getPartialDisposalProjection($eAsset, $eFinancialYearDisposal);
		}

		return self::getNetValue($eAssetProjected);

	}

	/**
	 * La valeur nette comptable d'une fiche, lue par sa fiche et par l'écran de clôture : sa valeur entière,
	 * valeur résiduelle comprise, moins le cumul de ses amortissements, cumul repris compris, et moins le
	 * solde de ses dépréciations, quelle que soit la nature du bien (PCG art. 214-6). La valeur résiduelle ne
	 * réduit que la base du plan (`getAmortizableBase()`). Sur une fiche sortie, ce cumul est celui que la
	 * sortie a soldé au 28x (`dispose()`), dotation de l'exercice de sortie comprise, et ce solde celui
	 * qu'elle a repris au 78 (PCG art. 1212-29) : la valeur nette est alors l'effet de la sortie sur le
	 * résultat, le 657 ou le 6671 moins cette reprise. Une cession partielle se lit sur la fiche déjà
	 * projetée (`projectPartialDisposal()`).
	 */
	public static function getNetValue(Asset $eAsset): float {

		return self::getNetValueFrom($eAsset, $eAsset->sumAmortizations(), $eAsset->getDepreciationBalance());

	}

	/**
	 * La règle de getNetValue() sur un cumul d'amortissements et un solde de dépréciations qu'on lui donne : ceux de
	 * la fin d'un exercice, que le registre arrête (`AmortizationLib::getRegisterRow()`).
	 */
	public static function getNetValueFrom(Asset $eAsset, float $amortized, float $depreciation): float {

		return round((float)$eAsset['value'] - $amortized - $depreciation, 2);

	}

	/**
	 * Le passage du micro-BA au réel que le plan fiscal de la fiche traverse, ou [] : le premier exercice au réel qui
	 * suit un exercice au micro-BA, ouvert après la mise en service et avant la fin du plan fiscal.
	 *
	 * Le plan garde ses annuités d'origine au réel. Elles sont justes quand la durée restante retenue au passage est
	 * le reste du plan fiscal, en linéaire : le bien entre au bilan pour sa valeur d'origine au prorata de la durée
	 * restante sur la durée totale (article 38 sexdecies L de l'annexe III au CGI), et s'amortit sur cette durée
	 * restante (article 38 sexdecies M). La durée restante est un choix de l'exploitant (BOI-BA-REG-40-10-10 § 120),
	 * et le taux d'un dégressif se choisit sur elle (§ 180) : la fiche ne porte ni l'un ni l'autre (décidé le
	 * 2026-12-03), d'où la limite que la fiche affiche avec les deux valeurs, sans conclure sur leur écart.
	 *
	 * - `netValue` : la valeur d'origine moins les amortissements comptables du plan d'avant le passage, la
	 *   dépréciation n'y entrant pas ;
	 * - `entryValue` : la valeur d'entrée de l'article 38 sexdecies L, avec la durée fiscale de la fiche pour durée
	 *   totale, comptée comme à l'ouverture qui suit le livre des recettes (`EntryBalanceLib::getAssetValue()`).
	 *
	 * Après un livre des recettes, l'ouverture reprend la fiche au premier jour du réel sur la durée restante
	 * retenue (`updateEntryBalance()`) : son plan part de ce choix, et elle n'a pas de passage à montrer.
	 *
	 * @param \Collection $cFinancialYear Les exercices de la structure
	 * @param array $table Le plan de la fiche (`AmortizationLib::computeTable()`)
	 */
	public static function getRealPassage(Asset $eAsset, \Collection $cFinancialYear, array $table): array {

		if(
			$eAsset['isGrant'] or
			$eAsset['economicMode'] === Asset::WITHOUT or
			$eAsset['fiscalMode'] === Asset::WITHOUT or
			$eAsset['fiscalDuration'] === NULL or
			$eAsset['fiscalDuration'] === 0
		) {
			return [];
		}

		$financialYears = $cFinancialYear->makeArray(fn($eFinancialYear) => $eFinancialYear);
		usort($financialYears, fn($eFinancialYearA, $eFinancialYearB) => strcmp($eFinancialYearA['startDate'], $eFinancialYearB['startDate']));

		$startDate = $eAsset['startDate'] ?? $eAsset['acquisitionDate'];

		foreach($financialYears as $position => $eFinancialYear) {

			if($position === 0) {
				continue;
			}

			$eFinancialYearPrevious = $financialYears[$position - 1];

			if(
				$eFinancialYearPrevious['taxSystem'] !== \financialYear\FinancialYear::MICRO_BA or
				in_array($eFinancialYear['taxSystem'], [\financialYear\FinancialYear::BA_REEL_SIMPLIFIE, \financialYear\FinancialYear::BA_REEL_NORMAL], TRUE) === FALSE or
				$startDate >= $eFinancialYear['startDate'] or
				($eAsset['endedDate'] !== NULL and $eAsset['endedDate'] < $eFinancialYear['startDate']) or
				($eFinancialYearPrevious->isCashReceipts() and $eAsset['resumeDate'] === $eFinancialYear['startDate'])
			) {
				continue;
			}

			$elapsed = AmortizationLib::getMonthsBetweenTwoDates($startDate, $eFinancialYear['startDate']);

			if($elapsed >= $eAsset['fiscalDuration']) {
				return [];
			}

			foreach($table as $period) {

				if($period['financialYear']['startDate'] === $eFinancialYear['startDate']) {

					return [
						'date' => $eFinancialYear['startDate'],
						'netValue' => round((float)$eAsset['value'] - $period['amortizationValueCumulated'] + $period['amortizationValue'], 2),
						'entryValue' => round($eAsset['value'] * ($eAsset['fiscalDuration'] - $elapsed) / $eAsset['fiscalDuration'], 2),
						'isDegressive' => ($eAsset['fiscalMode'] === Asset::DEGRESSIVE),
					];

				}

			}

			return [];

		}

		return [];

	}

	/**
	 * La part sortie d'une cession partielle, projetée sur une copie : `projectPartialDisposal()` réécrit la
	 * fiche, ses dotations et ses dépréciations, que l'appelant garde entières.
	 */
	public static function getPartialDisposalProjection(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): Asset {

		$eAssetProjected = self::copy($eAsset);

		self::projectPartialDisposal($eAssetProjected, $eFinancialYear);

		return $eAssetProjected;

	}

	/**
	 * Une copie de la fiche que `projectPartialDisposal()` peut réécrire sans toucher l'original. Un clone ne copie pas
	 * les collections de dotations et de dépréciations, qui se reconstruisent donc d'éléments clonés, aux mêmes clés.
	 */
	private static function copy(Asset $eAsset): Asset {

		$eAssetCopy = clone $eAsset;

		foreach(['cAmortization', 'cDepreciation'] as $property) {

			if(isset($eAsset[$property]) === FALSE) {
				continue;
			}

			$eAssetCopy[$property] = new \Collection();

			foreach($eAsset[$property] as $key => $e) {
				$eAssetCopy[$property][$key] = clone $e;
			}

		}

		return $eAssetCopy;

	}

	/**
	 * La plus-value ou la moins-value fiscale d'une fiche sortie, en parts à court et à long terme,
	 * telle que la classe le cadre E de l'exercice de sortie (`FixedAssetLib::getAssetDisposal()`) :
	 * aucune règle ne se refait ici, pour que la fiche, le panneau Céder et la liasse donnent le même
	 * chiffre. La fiche reçue fait foi, sortie en base ou seulement en mémoire par le panneau.
	 *
	 * L'exercice de sortie vient de l'appelant, qui l'a déjà lu : `getDisposalFinancialYear()` pour la
	 * fiche, l'exercice ouvert de la date saisie pour le panneau. Un tableau vide sans exercice de sortie
	 * (fiche en service, sortie hors de tout exercice connu, ou date saisie au panneau hors de tout
	 * exercice ouvert), ou pour une sortie à l'impôt sur les sociétés, où le long terme cesse de
	 * s'appliquer aux biens autres que les titres de participation (article 219 du CGI, I, a quater) : la
	 * fiche n'y montre que le résultat de cession.
	 */
	public static function getFiscalDisposal(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): array {

		if(
			$eFinancialYear->empty() or
			$eFinancialYear->isCorporateTax()
		) {
			return [];
		}

		return \taxReturn\FixedAssetLib::getAssetDisposal($eAsset, $eFinancialYear);

	}

	/**
	 * L'exonération de la plus-value d'une fiche sortie (article 151 septies du CGI), sur la cession que la
	 * fiche et le panneau Céder ont déjà classée (`getFiscalDisposal()`). Un tableau vide sans plus-value
	 * classée : une moins-value, une cession à classer ou une sortie à l'impôt sur les sociétés ne lisent ni
	 * recettes ni exercices, puisque le panneau repart à chaque saisie.
	 */
	public static function getFiscalExemption(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $disposalFiscal): array {

		if(
			$disposalFiscal === [] or
			$disposalFiscal['isClassified'] === FALSE or
			$disposalFiscal['result'] <= 0.0
		) {
			return [];
		}

		return \taxReturn\ExemptionLib::applyToAsset(\taxReturn\ExemptionLib::getSmallBusiness($eStructure, $eFinancialYear), $disposalFiscal);

	}

	/**
	 * La valeur nette fiscale de la cession, quand elle diffère de la valeur nette comptable que l'écran
	 * montre déjà : un dérogatoire, un différé, un amortissement réputé ou une dépréciation l'en écartent : la
	 * dépréciation diminue la valeur nette comptable (PCG, art. 214-6), pas le prix de revient diminué des
	 * amortissements dont part la plus-value fiscale (BOI-BIC-PVMV-10-20 § 30). NULL sinon, ou quand la cession
	 * n'est pas classée, sa valeur nette fiscale manquant alors de ce qui l'aurait fondée.
	 *
	 * @param ?float $netValue La valeur nette comptable affichée, NULL quand l'écran n'en montre aucune
	 */
	public static function getFiscalNetValue(array $disposalFiscal, ?float $netValue): ?float {

		if($disposalFiscal === [] or $disposalFiscal['isClassified'] === FALSE) {
			return NULL;
		}

		return ($disposalFiscal['netValue'] === $netValue) ? NULL : $disposalFiscal['netValue'];

	}

	/**
	 * Ce qui donne la valeur nette fiscale d'une sortie au livre des recettes, le seul écran du livre qui parle
	 * d'amortissement : le prix de revient, moins les amortissements linéaires que l'abattement est réputé avoir
	 * comptés (article 64 bis du CGI, I), dont le tableau n'est montré nulle part ailleurs. NULL hors du livre, ou
	 * pour une cession que la règle ne classe pas.
	 *
	 * NULL aussi quand les amortissements déduits ne sont pas que du réputé : un bien venu d'un régime réel y porte
	 * ses dotations ou un cumul saisi, dont la façon de compter au micro n'est pas établie en droit. Sa valeur nette
	 * fiscale se montre alors seule, comme hors du livre, sans rien décomposer.
	 *
	 * @return ?array{value: float, reputed: float, netValue: float}
	 */
	public static function getFiscalNetValueCalculation(array $disposalFiscal, \financialYear\FinancialYear $eFinancialYearDisposal): ?array {

		if(
			$eFinancialYearDisposal->empty() or
			$eFinancialYearDisposal->isCashReceipts() === FALSE or
			$disposalFiscal === [] or
			$disposalFiscal['isClassified'] === FALSE or
			$disposalFiscal['deducted'] !== round($disposalFiscal['reputed'], 2)
		) {
			return NULL;
		}

		return [
			'value' => $disposalFiscal['gross'],
			'reputed' => $disposalFiscal['deducted'],
			'netValue' => $disposalFiscal['netValue'],
		];

	}

	/**
	 * Une fiche vendue dont la TVA était due à la cession : sa vente s'écrit depuis la fiche, à cette date
	 * (`sell()`), et jamais depuis l'opération bancaire, qui la daterait de l'encaissement.
	 */
	public static function isSaleWrittenFromSheet(Asset $eAsset): bool {

		$eAsset->expects(['status', 'disposalReason', 'endedDate', 'accountLabel']);

		// Une fiche qui n'écrit pas de vente (`hasSaleOperation()`, un 27x par exemple) n'a pas de
		// bouton de vente : la refuser ailleurs ne laisserait aucun chemin à son produit de cession.
		if(
			$eAsset->hasSaleOperation() === FALSE or
			$eAsset['status'] !== Asset::SOLD
		) {
			return FALSE;
		}

		// Un apport ou un retrait n'a pas d'encaissement : sa pièce est celle de la sortie, ou aucune au livre
		// des recettes, et aucune opération bancaire ne lui rattache de 757.
		if(self::isDisposalInKind($eAsset['disposalReason'])) {
			return TRUE;
		}

		if($eAsset['disposalReason'] !== Asset::SALE) {
			return FALSE;
		}

		$eFinancialYearSale = \financialYear\FinancialYearLib::getByDate($eAsset['endedDate']);

		return (
			self::isSaleChargeableOnDelivery($eAsset, $eFinancialYearSale, $eAsset['endedDate']) and
			// Sur un exercice clos, la fiche n'écrit plus sa vente (`acceptSale()`) : l'encaissement en banque
			// reste le seul chemin qui l'enregistre, et le fermer laisserait la vente hors du journal.
			$eFinancialYearSale->isClosed() === FALSE
		);

	}

	/**
	 * Le panneau Céder écrit-il l'indemnité d'un sinistre avec la sortie ? À l'engagement seulement, où elle
	 * passe par la créance sur l'assureur (462) à la date d'accord (planche L6, A) ; ailleurs, elle s'enregistre
	 * depuis l'opération bancaire, où son 757 se rattache à la fiche déjà sortie. Un 757 déjà au journal la porte.
	 */
	public static function isIndemnityWrittenOnDisposal(Asset $eAsset): bool {

		$eAsset->expects(['disposalReason', 'amountSold', 'endedDate', 'accountLabel']);

		if(
			$eAsset['disposalReason'] !== Asset::LOSS or
			$eAsset['amountSold'] === NULL or
			$eAsset['amountSold'] <= 0.0 or
			$eAsset['endedDate'] === NULL or
			$eAsset->hasSaleOperation() === FALSE
		) {
			return FALSE;
		}

		$eFinancialYear = \financialYear\FinancialYearLib::getOpenFinancialYearByDate($eAsset['endedDate']);

		return (
			$eFinancialYear->notEmpty() and
			$eFinancialYear->isAccrualEnabled() and
			self::getDisposalProducts($eAsset)->empty()
		);

	}

	/** L'apport en société et le retrait dans le patrimoine privé : une sortie contre autre chose qu'un prix. */
	public static function isDisposalInKind(?string $disposalReason): bool {

		return match($disposalReason) {
			Asset::CONTRIBUTION, Asset::WITHDRAWAL => TRUE,
			Asset::SALE, Asset::SCRAPPING, Asset::LOSS, NULL => FALSE,
		};

	}

	/**
	 * L'apport et le retrait écrivent leur pièce à la sortie, dans les deux tenues de la comptabilité : aucun
	 * encaissement ne viendrait la porter. Au livre des recettes, aucun 757 ne s'écrit, la sortie n'y inscrivant
	 * pas une recette qui n'existe pas (décision 1) ; la fiche porte alors seule le taux que la déclaration lit
	 * (décisions 12 et 14), et les titres d'un apport y naissent quand même (`acceptDisposalTitles()`).
	 * Un bien qui n'est ni corporel ni incorporel n'a pas de 757 (`hasSaleOperation()`).
	 */
	public static function isDisposalInKindWritten(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): bool {

		$eAsset->expects(['disposalReason', 'accountLabel']);

		return (
			self::isDisposalInKind($eAsset['disposalReason']) and
			$eAsset->hasSaleOperation() and
			$eFinancialYear->notEmpty() and
			$eFinancialYear->isCashReceipts() === FALSE
		);

	}

	/**
	 * Un apport de ce bien ferait-il naître la fiche des titres reçus en échange ? Les titres entrent à l'actif
	 * avec la pièce qui porte leur 261 ou leur 271, dont ils sont la contrepartie : un bien dont la sortie
	 * n'écrit pas de pièce n'en crée aucun, sans quoi le registre porterait des titres que le bilan n'a pas, et
	 * la fiche créée depuis l'écriture saisie à la main les doublerait (décision 15). Au livre des recettes,
	 * aucune pièce ne s'écrit et le registre tient seul l'actif : les titres y naissent à chaque apport
	 * (décision 14).
	 *
	 * Le motif n'y entre pas : le panneau montre le compte des titres dès qu'on choisit l'apport.
	 */
	public static function acceptDisposalTitles(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): bool {

		$eAsset->expects(['accountLabel']);

		return (
			$eFinancialYear->notEmpty() and
			(
				$eFinancialYear->isCashReceipts() or
				$eAsset->hasSaleOperation()
			)
		);

	}

	/**
	 * L'autre fiche d'un apport : les titres reçus pour la fiche apportée, la fiche apportée pour ses titres
	 * (décision 16). La pièce de l'apport les tient ensemble, son 757 rattaché à l'une en sortie et son 261 ou
	 * son 271 à l'autre en entrée (`writeSale()`). Au livre des recettes, l'apport n'écrit pas de pièce : les
	 * deux fiches n'ont alors rien qui les relie.
	 *
	 * Seules ces deux fiches ont une contrepartie : une mise en service relie aussi une sortie et une entrée
	 * sous une même pièce, du 23 au 21, sans être un apport.
	 */
	public static function getContributionCounterpart(Asset $eAsset): Asset {

		$eAsset->expects(['disposalReason', 'accountLabel']);

		if($eAsset['disposalReason'] === Asset::CONTRIBUTION) {
			[$modeOwn, $modeCounterpart] = [\journal\OperationAsset::DISPOSAL, \journal\OperationAsset::ADD];
		} else if(self::isFinancialAsset($eAsset['accountLabel'])) {
			[$modeOwn, $modeCounterpart] = [\journal\OperationAsset::ADD, \journal\OperationAsset::DISPOSAL];
		} else {
			return new Asset();
		}

		$hashes = \journal\OperationAsset::model()
			->select(['operation' => ['hash']])
			->whereAsset($eAsset)
			->whereMode($modeOwn)
			->getCollection()
			->getColumnCollection('operation')
			->getColumn('hash');

		if($hashes === []) {
			return new Asset();
		}

		$eOperationAsset = \journal\OperationAsset::model()
			->select(['asset' => ['description', 'value']])
			->whereOperation('IN', new \journal\OperationModel()->select('id')->whereHash('IN', $hashes)->getSql())
			->whereMode($modeCounterpart)
			->whereAsset('!=', $eAsset)
			->get();

		return $eOperationAsset->empty() ? new Asset() : $eOperationAsset['asset'];

	}

	/**
	 * Le panneau demande le taux d'un apport ou d'un retrait dont il écrit la pièce, et au livre des recettes,
	 * où la déclaration lit leur TVA sur la fiche (décisions 12 et 14).
	 */
	public static function isDisposalInKindVatRateAsked(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): bool {

		$eAsset->expects(['disposalReason', 'accountLabel']);

		return (
			self::isDisposalInKindWritten($eAsset, $eFinancialYear) or
			(
				self::isDisposalInKind($eAsset['disposalReason']) and
				$eAsset->hasSaleOperation() and
				$eFinancialYear->isCashReceipts()
			)
		);

	}

	/**
	 * Les motifs du panneau Céder, d'après l'exercice de la sortie proposée, celui dont `Asset::endedDate.withdrawalCompany`
	 * lit la forme juridique. Une société n'a pas de retrait : elle cède le bien à son associé, motif qui vient
	 * en dernier (décisions 7 et 11). Sans exercice, la date sortira de toute façon du panneau, et la liste reste entière.
	 * Des titres ne s'apportent pas et ne se sinistrent pas (`Asset::disposalReason.financial`).
	 */
	public static function getDisposalReasons(\financialYear\FinancialYear $eFinancialYear, Asset $eAsset = new Asset()): array {

		$reasons = Asset::model()->getPropertyEnum('disposalReason');

		if($eAsset->notEmpty() and $eAsset->isFinancial()) {
			$reasons = array_values(array_diff($reasons, AssetSetting::FINANCIAL_DISPOSAL_REASONS_EXCLUDED));
		}

		if($eFinancialYear->empty() or $eFinancialYear->isIndividual()) {
			return $reasons;
		}

		return [...array_values(array_diff($reasons, [Asset::WITHDRAWAL])), Asset::ASSOCIATE];

	}

	/**
	 * Le prix proposé au panneau Céder. Une part sociale de coopérative se rembourse à sa valeur nominale
	 * (262 et 2715), sauf décision contraire de l'assemblée, que l'utilisateur corrige. Un titre de
	 * participation ou un placement n'a pas de prix qui se devine. Une sortie partielle rembourse le nominal
	 * de la part cédée, au prorata de sa valeur (`getDisposedRatio()`).
	 */
	public static function getAmountSoldDefault(Asset $eAsset, ?float $disposedValue = NULL): ?float {

		$eAsset->expects(['accountLabel', 'value', 'residualValue']);

		if(\account\AccountLabelLib::isFromClasses($eAsset['accountLabel'], \account\AccountSetting::COOPERATIVE_SHARES_CLASSES)) {
			return round((float)$eAsset['value'] * self::getDisposedRatio($eAsset, $disposedValue), 2);
		}

		return NULL;

	}

	/**
	 * Le prix prérempli se redessine quand la part cédée change son nominal, tant que l'utilisateur l'a laissé au
	 * nominal proposé : un prix saisi reste le sien. Même règle que le reversement (`isVatReversalRender()`).
	 *
	 * Il se vide quand le motif ne propose plus de nominal : un retrait ou une reprise par un associé se font à
	 * la valeur vénale, que le nominal laissé dans le champ ferait passer pour juste. Revenu à la vente, le champ
	 * vide est encore au défaut posé, et le nominal y revient.
	 */
	public static function isAmountSoldDefaultRender(array $input, ?float $amountSoldDefault): bool {

		if(($input['amountSold'] ?? '') !== ($input['amountSoldDefault'] ?? '')) {
			return FALSE;
		}

		if($amountSoldDefault === NULL) {
			return (($input['amountSoldDefault'] ?? '') !== '');
		}

		return (round((float)($input['amountSoldDefault'] ?? 0), 2) !== $amountSoldDefault);

	}

	/**
	 * Les motifs de `$disposalReasons` qui répondent à `$filter`. La reprise par un associé s'y interroge
	 * comme la vente qu'elle enregistre, les règles de motif ne connaissant que les valeurs de l'enum.
	 */
	public static function filterDisposalReasons(array $disposalReasons, \Closure $filter): array {

		return array_values(array_filter(
			$disposalReasons,
			fn(string $disposalReason) => $filter(($disposalReason === Asset::ASSOCIATE) ? Asset::SALE : $disposalReason)
		));

	}

	/**
	 * Le motif tel que la sortie l'enregistrera, la reprise par un associé comprise, et NULL pour un motif
	 * inconnu ou absent. Sur une copie : l'aperçu le lit pendant la saisie, et `dispose()` le construit sur la fiche.
	 */
	public static function buildDisposalReason(Asset $eAsset, array $input): ?string {

		$eAssetReason = clone $eAsset;
		$eAssetReason['disposalReason'] = NULL;

		$eAssetReason->build(['disposalReason'], $input);

		return $eAssetReason['disposalReason'];

	}

	/**
	 * Les bornes de la date de cession quand l'encaissement de la vente la borne déjà (`$dateSoldMin`).
	 *
	 * Elles se prennent sur l'exercice ouvert de l'encaissement quand il suit celui qu'on consulte : la
	 * cession ne peut pas précéder l'encaissement, et borner sur l'exercice consulté laisserait alors une
	 * plage vide, le minimum dépassant le maximum.
	 *
	 * @return array{string, string} le minimum et le maximum
	 */
	public static function getEndedDateRange(\financialYear\FinancialYear $eFinancialYearConsulted, \financialYear\FinancialYear $eFinancialYearSold, string $dateSoldMin): array {

		$eFinancialYear = ($dateSoldMin > $eFinancialYearConsulted['endDate']) ? $eFinancialYearSold : $eFinancialYearConsulted;

		return [max($dateSoldMin, $eFinancialYear['startDate']), $eFinancialYear['endDate']];

	}

	/**
	 * La TVA de la vente est exigible à la livraison, donc à la date de cession, et non à l'encaissement du prix.
	 *
	 * L'exploitant agricole est taxé à l'encaissement (article 298 bis du CGI, I-2°, puis
	 * article L. 255-8 du CIBS à partir du 1er janvier 2027), ses cessions de biens affectés à l'activité
	 * agricole comprises (réponse ministérielle n° 71702, JO du 11/10/2005, p. 9447). Il en sort de deux
	 * façons : l'option pour les débits (`isSaleOnDebits()`), et un bien affecté, en tout ou en partie, à une
	 * activité non agricole, qui revient au fait générateur de la livraison (article 269, 2, a du CGI, puis
	 * article L. 214-2 du CIBS). Toute la cession suit alors la livraison : cela avance l'exigibilité de la
	 * part agricole, sans jamais retarder celle de l'autre. Le livre des recettes n'y échappe pas :
	 * l'exigibilité tient à la TVA, pas au régime d'imposition du résultat.
	 *
	 * Un apport ou un retrait ne s'encaisse jamais : sa TVA est exigible à la sortie du bien, et il n'y a pas
	 * d'encaissement qu'elle puisse attendre.
	 */
	public static function isSaleChargeableOnDelivery(Asset $eAsset, \financialYear\FinancialYear $eFinancialYearSale, string $date): bool {

		$eAsset->expects(['disposalReason']);

		$eStructure = \structure\Structure::getConnected();

		if($eFinancialYearSale->empty()) {
			return FALSE;
		}

		if(self::isDisposalInKind($eAsset['disposalReason'])) {
			return TRUE;
		}

		// La vente de titres est exonérée : aucune TVA n'en avance l'écriture à la livraison
		if($eAsset->isFinancial()) {
			return FALSE;
		}

		if(self::isSaleOnDebits($eAsset, $date)) {
			return TRUE;
		}

		return (
			\structure\ConfigurationLib::getHasVatByDate($eStructure, $date) and
			AncillaryLib::getByAsset($eAsset, $eFinancialYearSale)->notEmpty()
		);

	}

	/**
	 * L'option pour les débits couvre-t-elle la cession à cette date ? Jusqu'au 31 décembre 2026, elle
	 * s'applique à l'ensemble des opérations de l'exploitant (article 77 de l'annexe III au CGI). À partir du
	 * 1er janvier 2027, le CIBS ne l'ouvre plus qu'au fournisseur d'une prestation de services
	 * (article L. 255-8 du CIBS, troisième alinéa) : la cession d'un incorporel en est une, celle d'un bien
	 * corporel passe à l'encaissement (`AssetSetting::SALE_DEBITS_OPTION_CLOSED_FROM`).
	 */
	public static function isSaleOnDebits(Asset $eAsset, string $date): bool {

		if(\structure\ConfigurationLib::getVatOnDebitsByDate(\structure\Structure::getConnected(), $date) === FALSE) {
			return FALSE;
		}

		if($date >= AssetSetting::SALE_DEBITS_OPTION_CLOSED_FROM) {
			return $eAsset->isIntangible();
		}

		return TRUE;

	}

	/**
	 * @return array{sale: \Collection, settlement: \Collection}
	 */
	public static function getSaleOperationsForAsset(Asset $eAsset, ?float $vatRate): array {

		$eAsset->expects(['eFinancialYearSale', 'isSaleTaxable', 'isSaleChargeableOnDelivery']);

		if($eAsset['isSaleTaxable'] and $vatRate === NULL) {
			return ['sale' => new \Collection(), 'settlement' => new \Collection()];
		}

		return self::getSaleOperations(
			$eAsset['eFinancialYearSale'],
			(float)$eAsset['amountSold'],
			$eAsset['isSaleTaxable'] ? $vatRate : NULL,
			new AssetUi()->getTranslation(Asset::SALE).' '.$eAsset['description'],
			$eAsset['isSaleChargeableOnDelivery'],
			productClass: $eAsset->getDisposalProductClass()
		);

	}

	/**
	 * La TVA déduite à l'achat ne décide pas de la taxation : le critère est le droit à déduction, « que
	 * ce droit à déduction ait été effectivement exercé ou non » (BOI-TVA-SECT-90-20-10-20210813 § 40),
	 * que la fiche ne connaît pas. Une structure assujettie saisit donc toujours le taux de la vente.
	 *
	 * La cession de titres et d'immobilisations financières est exonérée (article 261 C du CGI, 1°, e, puis
	 * article L213-142 du CIBS au 1er janvier 2027), retrait compris.
	 */
	public static function isSaleTaxable(Asset $eAsset): bool {

		$eAsset->expects(['disposalReason', 'endedDate', 'accountLabel']);

		return (
			$eAsset->isFinancial() === FALSE and
			($eAsset['disposalReason'] === Asset::SALE or self::isDisposalInKind($eAsset['disposalReason'])) and
			\structure\ConfigurationLib::getHasVatByDate(\structure\Structure::getConnected(), $eAsset['endedDate'])
		);

	}

	/**
	 * Un bien meuble corporel sans TVA déduite à l'achat se revend-il exonéré à cette date ? Jusqu'au
	 * 31 décembre 2026, oui : l'achat n'a le plus souvent pas ouvert droit à déduction. À partir du 1er janvier
	 * 2027, la fiche ne sait plus le dire : seule une TVA d'achat payée puis exclue du droit à déduction exonère
	 * la revente, et « Non » ne la distingue pas d'un achat sans TVA (`isSaleExemptionClosed()`).
	 */
	public static function isSaleExemptWithoutDeduction(Asset $eAsset, string $date): bool {

		return (
			self::isMovableTangible($eAsset) and
			$date < AssetSetting::SALE_UNDEDUCTED_EXEMPTION_CLOSED_FROM
		);

	}

	/**
	 * La revente d'un bien meuble corporel sans TVA déduite à l'achat n'est plus exonérée d'office à cette date
	 * (`AssetSetting::SALE_UNDEDUCTED_EXEMPTION_CLOSED_FROM`) : la consigne du panneau dit alors le seul cas qui
	 * l'exonère encore.
	 */
	public static function isSaleExemptionClosed(Asset $eAsset, string $date): bool {

		return (
			self::isMovableTangible($eAsset) and
			$date >= AssetSetting::SALE_UNDEDUCTED_EXEMPTION_CLOSED_FROM
		);

	}

	/**
	 * Le seul bien que la règle de revente sans TVA déduite gouverne. Un incorporel n'en relève pas, sa cession
	 * étant une prestation de services, ni un terrain ou une construction des 211 à 214, taxé ou exonéré selon
	 * ce qu'il est (`getSaleVatRateDefault()`).
	 */
	private static function isMovableTangible(Asset $eAsset): bool {

		return (
			$eAsset->isIntangible() === FALSE and
			self::isSaleWithoutDefaultVat($eAsset) === FALSE
		);

	}

	/**
	 * Le taux proposé à la saisie d'une cession datée de `$date`. Sans TVA déduite à l'achat, un bien meuble
	 * corporel part de 0 jusqu'au 31 décembre 2026, et n'a plus de taux proposé ensuite : l'utilisateur
	 * indique 0 lui-même quand la TVA d'achat a été exclue du droit à déduction
	 * (`isSaleExemptWithoutDeduction()`, décision du 14/10/2026). Un incorporel ne le suit pas, sa
	 * cession étant une prestation de services taxable : la livraison ne porte que sur un bien corporel
	 * (article L211-33 du CIBS), la prestation sur tout le reste (article L211-47 du CIBS). Les terrains et
	 * constructions des 211 à 214 non plus : le terrain à bâtir (article L231-7 du CIBS) et l'immeuble neuf
	 * (article L231-8 du CIBS) sont taxés de plein droit, le terrain non bâti (article L231-16 du CIBS) et
	 * l'immeuble ancien (article L231-17 du CIBS) exonérés sauf option (article L231-15 du CIBS, et jusqu'au
	 * 31 décembre 2026 article 261 du CGI, 5). Aucun taux par défaut ne vaut pour les quatre : il se saisit.
	 */
	public static function getSaleVatRateDefault(\structure\Structure $eStructure, Asset $eAsset, string $date): ?float {

		$eAsset->expects(['accountLabel', 'acquisitionVat']);

		if($eAsset->isFinancial()) {
			return 0.0;
		}

		if(self::isSaleWithoutDefaultVat($eAsset)) {
			return NULL;
		}

		return match($eAsset['acquisitionVat']) {
			TRUE => \product\ProductSetting::getVatRate($eStructure, \product\ProductSetting::getStandardVat($eStructure)),
			FALSE => self::isSaleExemptWithoutDeduction($eAsset, $date) ? 0.0 : NULL,
			NULL => NULL,
		};

	}

	/** Un terrain ou une construction (211 à 214), taxé ou exonéré selon ce qu'il est : aucun taux ne se propose. */
	public static function isSaleWithoutDefaultVat(Asset $eAsset): bool {

		foreach(AssetSetting::SALE_WITHOUT_DEFAULT_VAT_CLASSES as $class) {
			if(\account\AccountLabelLib::isFromClass($eAsset['accountLabel'], $class)) {
				return TRUE;
			}
		}

		return FALSE;

	}

	/**
	 * En trésorerie, la vente se saisit à la main depuis l'opération bancaire : sa consigne suit le taux
	 * proposé, et le taux normal quand aucun ne l'est. Un terrain ou une construction des 211 à 214 n'en a
	 * aucun : taxé ou exonéré selon ce qu'il est, il ne se devine pas (`getSaleVatRateDefault()`), et c'est
	 * ce taux, 0 % compris, qui décide du reversement de la TVA déduite (`isVatReversalDue()`). Le panneau
	 * le demande donc sans rien proposer (décision du 13/10/2026, Q3), et NULL le dit.
	 */
	public static function getSaleVatRateCashAccounting(\structure\Structure $eStructure, Asset $eAsset, string $date): ?float {

		$eAsset->expects(['accountLabel', 'acquisitionVat']);

		if(self::isSaleWithoutDefaultVat($eAsset)) {
			return NULL;
		}

		return self::getSaleVatRateDefault($eStructure, $eAsset, $date) ?? \product\ProductSetting::getVatRate($eStructure, \product\ProductSetting::getStandardVat($eStructure));

	}

	/**
	 * Le panneau écrit la vente à la cession quand l'exercice de la cession est à l'engagement, ou que sa TVA
	 * est due à la livraison (`isSaleChargeableOnDelivery()`). Sinon elle se saisit depuis l'opération bancaire.
	 */
	public static function isSaleOnDisposal(Asset $eAsset, string $date): bool {

		$eFinancialYearSale = \financialYear\FinancialYearLib::getOpenFinancialYearByDate($date);

		return (
			$eFinancialYearSale->notEmpty() and
			($eFinancialYearSale->isAccrualEnabled() or self::isSaleChargeableOnDelivery($eAsset, $eFinancialYearSale, $date))
		);

	}

	/** Le panneau demande le taux d'une vente qu'il n'écrit pas : celle d'un bien sans taux proposé. */
	public static function isSaleVatRateAsked(Asset $eAsset, string $date): bool {

		return (
			self::isSaleOnDisposal($eAsset, $date) === FALSE and
			self::getSaleVatRateCashAccounting(\structure\Structure::getConnected(), $eAsset, $date) === NULL
		);

	}

	/**
	 * Le champ du taux du panneau Céder se redessine quand le défaut de la date saisie change sous une saisie
	 * restée à l'ancien défaut. Jamais sous la frappe : la page recalcule à chaque pause, et redessiner le champ y
	 * perdrait la saisie. Le caché `vatRateDefault` porte le défaut que le champ affiche, tous deux rendus par
	 * `RegisterUi::getDisposeVatRateGroup()` : ils se comparent tels que rendus, une saisie qui ne diffère que
	 * par l'écriture (`0.0` contre `0`) comptant comme une saisie. Un champ vidé à la main sous un défaut vide
	 * n'est pas une saisie non plus : il se réécrit à 0 si la date repasse en 2026, comme un champ jamais touché.
	 * Un panneau qui n'a pas ce champ ne poste pas `vatRateShown`, et n'a rien à redessiner.
	 */
	public static function isSaleVatRateRender(array $input, ?float $vatRateDefault): bool {

		$vatRateDefaultPosted = $input['vatRateDefault'] ?? '';

		return (
			($input['vatRateShown'] ?? '0') === '1' and
			($input['vatRate'] ?? '') === $vatRateDefaultPosted and
			(($vatRateDefaultPosted === '') ? NULL : (float)$vatRateDefaultPosted) !== $vatRateDefault
		);

	}

	/**
	 * Le taux de la vente, tel que la sortie le retient : le taux saisi quand le panneau écrit la vente, sinon
	 * celui du produit de cession déjà au journal, sinon le taux saisi quand le panneau le demande sans écrire
	 * la vente (`isSaleVatRateAsked()`), et rien tant qu'il manque. La page et `dispose()` le lisent ici avec la
	 * même saisie, pour que le champ du reversement montre ce que la sortie écrira.
	 *
	 * Le taux demandé et resté vide ne se construit pas ici, pour ne pas bloquer l'aperçu pendant la saisie :
	 * `dispose()` le refuse à l'écriture, le reversement en dépendant.
	 *
	 * Un apport ou un retrait ne suit pas le oui / non de la vente : son taux se saisit dès que le panneau le
	 * demande (`isDisposalInKindVatRateAsked()`).
	 */
	public static function getDisposalVatRate(Asset $eAsset, array $input, bool $sale): ?float {

		$eAsset->expects(['disposalReason', 'endedDate', 'accountLabel', 'acquisitionVat']);

		// La vente de titres est exonérée (`isSaleTaxable()`) : le taux posté ne vaut pas
		if($eAsset->isFinancial()) {
			return NULL;
		}

		if(self::isDisposalInKind($eAsset['disposalReason'])) {

			if(
				self::isDisposalInKindVatRateAsked($eAsset, \financialYear\FinancialYearLib::getOpenFinancialYearByDate($eAsset['endedDate'])) and
				(self::isSaleTaxable($eAsset) === FALSE or ($input['vatRate'] ?? '') !== '')
			) {
				return self::buildDisposalVatRate($eAsset, $input);
			}

			return NULL;

		}

		if($eAsset['disposalReason'] !== Asset::SALE) {
			return NULL;
		}

		if($sale) {
			return self::buildDisposalVatRate($eAsset, $input);
		}

		$cOperationSold = self::getDisposalProducts($eAsset);

		if($cOperationSold->notEmpty()) {
			return self::getSaleVatRateFromProduct($eAsset, $cOperationSold->first());
		}

		if(self::isSaleVatRateAsked($eAsset, $eAsset['endedDate']) and ($input['vatRate'] ?? '') !== '') {
			return self::buildDisposalVatRate($eAsset, $input);
		}

		return NULL;

	}

	/** Sur une copie : la fiche reçoit le taux de `dispose()`, qui le capture avec le reste de la saisie. */
	private static function buildDisposalVatRate(Asset $eAsset, array $input): ?float {

		$eAssetSale = clone $eAsset;

		self::buildSaleVatRate($eAssetSale, $input);

		return $eAssetSale['vatRate'];

	}

	/**
	 * Le reversement de la TVA déduite sur un immeuble vendu sans TVA. Un immeuble immobilisé régularise sa
	 * déduction par vingtième pendant vingt années, dont celle où il commence à être utilisé (article 207 de
	 * l'annexe II au CGI, II-1 et II-3). Cédé sans que la cession soit soumise à la taxe, il reverse les
	 * régularisations des années restantes de la période, comptées à un coefficient de taxation nul (même
	 * article, III-1-1° et III-2-1°). L'article L231-31 du CIBS reprend la période au 1er janvier 2027, et
	 * l'article 207 de l'annexe II au CGI reste cité tant que le décret ne l'a pas abrogé.
	 *
	 * La vente sans TVA se lit sur son taux, 0 % (décision du 13/10/2026, Q1) : ni l'option, ni
	 * l'ancienneté de l'immeuble ne se saisissent sur la fiche. Rien n'est dû non plus quand la TVA d'achat n'a
	 * pas été déduite, quand la structure n'est pas assujettie à la date de cession, ou pour un bien hors bilan.
	 * Un taux NULL ne décide rien. La tenue ne décide rien non plus : le reversement suit l'assujettissement et
	 * la déduction opérée (même article, III-1-1° et III-4 ; article 298 bis du CGI, I-4°), et le livre des
	 * recettes le garde sur la fiche, faute d'OD (`dispose()`).
	 *
	 * Un retrait ne reverse rien : la livraison à soi-même taxe la valeur vénale d'un bien qui a ouvert droit
	 * à déduction, et un bien qui ne l'a jamais ouvert n'a pas de déduction à régulariser (décisions 5 et 10).
	 * Un apport reverse comme une vente (décision 2).
	 */
	public static function isVatReversalDue(Asset $eAsset, string $date, ?float $vatRate): bool {

		$eAsset->expects(['disposalReason', 'accountLabel', 'economicMode', 'acquisitionVat', 'acquisitionDate', 'startDate']);

		if(
			$eAsset['disposalReason'] === Asset::WITHDRAWAL or
			$vatRate !== 0.0 or
			self::isSaleWithoutDefaultVat($eAsset) === FALSE or
			$eAsset['acquisitionVat'] === FALSE or
			$eAsset->isOnBalanceSheet() === FALSE or
			\structure\ConfigurationLib::getHasVatByDate(\structure\Structure::getConnected(), $date) === FALSE
		) {
			return FALSE;
		}

		$originYear = self::getVatReversalOriginYear($eAsset);

		return ($originYear !== NULL and self::getVatReversalYearsLeft($originYear, $date) > 0);

	}

	/**
	 * Le défaut du reversement : la taxe initiale (`getAcquisitionTax()`), en vingtièmes des années restantes
	 * après celle de la cession, pour la part cédée.
	 */
	private static function getVatReversalDefault(Asset $eAsset, string $date, float $disposedRatio): float {

		$yearsLeft = self::getVatReversalYearsLeft(self::getVatReversalOriginYear($eAsset), $date);

		return round(
			self::getAcquisitionTax(\structure\Structure::getConnected(), $eAsset) * $yearsLeft / AssetSetting::VAT_REVERSAL_YEARS_BUILDING * $disposedRatio,
			2
		);

	}

	/**
	 * La période part de l'année où l'immeuble commence à être utilisé, sa mise en service. Une fiche reprise
	 * peut ne pas la porter, ou la poser avant l'achat, ce qu'aucun usage ne permet : la période part alors de
	 * l'acquisition. Sans l'une ni l'autre, elle ne se compte pas.
	 */
	private static function getVatReversalOriginYear(Asset $eAsset): ?int {

		$originDate = ($eAsset['startDate'] !== NULL and ($eAsset['acquisitionDate'] === NULL or $eAsset['startDate'] >= $eAsset['acquisitionDate']))
			? $eAsset['startDate']
			: $eAsset['acquisitionDate'];

		return ($originDate === NULL) ? NULL : (int)mb_substr($originDate, 0, 4);

	}

	/** L'année de la cession est une année de la période où le bien a servi : restent les suivantes. */
	private static function getVatReversalYearsLeft(int $originYear, string $date): int {

		return $originYear + AssetSetting::VAT_REVERSAL_YEARS_BUILDING - 1 - (int)mb_substr($date, 0, 4);

	}

	/**
	 * Le reversement que la page propose, NULL quand rien n'est dû. Le prédicat, que l'étape 2.d de `dispose()`
	 * appelle avec le même taux, dit seul si le champ s'affiche. En comptabilité, le montant est celui que la
	 * simulation de la sortie a écrit, à 0 quand le reversement est dû sans montant, la simulation ne rendant
	 * aucune ligne à 0 (`writeVatReversal()`). Au livre des recettes, la sortie n'écrit pas d'OD : le montant
	 * est le défaut, calculé comme `dispose()` le calcule, sur la part cédée.
	 */
	public static function getVatReversalProposed(Asset $eAsset, array $input, bool $sale, \Collection $cOperation, float $disposedRatio): ?float {

		$eAsset->expects(['disposalReason', 'endedDate']);

		if(self::isVatReversalDue($eAsset, $eAsset['endedDate'], self::getDisposalVatRate($eAsset, $input, $sale)) === FALSE) {
			return NULL;
		}

		if(\financialYear\FinancialYearLib::getOpenFinancialYearByDate($eAsset['endedDate'])->isCashReceipts()) {
			return self::getVatReversalDefault($eAsset, $eAsset['endedDate'], $disposedRatio);
		}

		return round(
			$cOperation
				->find(fn($eOperation) => (
					\account\AccountLabelLib::isFromClass($eOperation['accountLabel'], \account\AccountSetting::VAT_DEDUCTED_TO_REVERSE_CLASS) and
					$eOperation['type'] === \journal\Operation::CREDIT
				))
				->sum('amount'),
			2
		);

	}

	/**
	 * Le groupe du reversement se redessine quand il change d'état, ou quand le défaut change sous une saisie
	 * restée à l'ancien défaut (avec la date ou la part cédée). Jamais sous la frappe : la page recalcule à
	 * chaque pause, et redessiner le champ y perdrait la saisie, y compris un champ vidé pour en taper une
	 * autre. L'état vient des deux champs cachés du groupe (`RegisterUi::getDisposeVatReversalGroup()`),
	 * qu'aucune écriture ne lit.
	 */
	public static function isVatReversalRender(array $input, ?float $vatReversal): bool {

		$isShown = (($input['vatReversalShown'] ?? '0') === '1');

		if($isShown !== ($vatReversal !== NULL)) {
			return TRUE;
		}

		return (
			$isShown and
			($input['vatReversal'] ?? '') === ($input['vatReversalDefault'] ?? '') and
			round((float)($input['vatReversalDefault'] ?? 0), 2) !== $vatReversal
		);

	}

	/**
	 * Le montant saisi, ou le défaut quand la saisie est vide ou laissée au défaut proposé. Le défaut est un
	 * calcul et non une saisie : il dépend de la date de la sortie et de la part cédée, que `properties()` ne
	 * voit pas. Il s'écarte donc avant `build()`, qui ne contrôle que ce que l'utilisateur a tapé.
	 */
	private static function buildVatReversal(Asset $eAsset, array $input, float $disposedRatio): void {

		if(self::isVatReversalEntered($input)) {
			$eAsset->build(['vatReversal'], $input);
		} else {
			$eAsset['vatReversal'] = self::getVatReversalDefault($eAsset, $eAsset['endedDate'], $disposedRatio);
		}

	}

	/** Une saisie vide ou restée au défaut proposé laisse la sortie calculer le défaut à sa date. */
	private static function isVatReversalEntered(array $input): bool {

		$entered = $input['vatReversal'] ?? '';

		return ($entered !== '' and $entered !== ($input['vatReversalDefault'] ?? ''));

	}

	/**
	 * La TVA déduite à l'achat, qui préremplit le reversement : les lignes de TVA déductible de la pièce
	 * d'achat qui désignent une ligne rattachée à la fiche, et non tout le groupe, qui porte aussi la TVA des
	 * autres lignes de la facture. Une ligne répartie entre plusieurs fiches (terrain et bâtiment) ne donne à
	 * chacune que la TVA de sa part. Une part conservée après une cession partielle n'a pas de pièce à elle :
	 * elle lit celle de la fiche d'origine, ramenée à sa valeur.
	 *
	 * Sans pièce liée, la valeur au taux normal quand la TVA a été déduite (décision du 06/10), 0
	 * quand elle ne l'a pas été ou qu'on ne le sait pas (décision du 13/10). Le montant reste corrigeable
	 * dans le panneau Céder.
	 */
	public static function getAcquisitionTax(\structure\Structure $eStructure, Asset $eAsset): float {

		$eAsset->expects(['value', 'acquisitionVat', 'splitFrom']);

		$eAssetOrigin = self::getSplitOrigin($eAsset);

		$cOperationAsset = \journal\OperationAsset::model()
			->select(['amount', 'operation' => ['type', 'amount', 'hash']])
			->whereAsset($eAssetOrigin)
			->whereMode(\journal\OperationAsset::ADD)
			->getCollection(index: 'operation');

		if($cOperationAsset->empty()) {

			return match($eAsset['acquisitionVat']) {
				TRUE => round((float)$eAsset['value'] * \product\ProductSetting::getVatRate($eStructure, \product\ProductSetting::getStandardVat($eStructure)) / 100, 2),
				FALSE, NULL => 0.0,
			};

		}

		$cOperationLine = $cOperationAsset->getColumnCollection('operation');

		// Une ligne de TVA appartient toujours au groupe de la ligne qu'elle désigne : le hash borne la
		// recherche à ces groupes, par son index.
		$cOperationVat = \journal\Operation::model()
			->select(['type', 'amount', 'operation'])
			->whereHash('IN', array_unique($cOperationLine->getColumn('hash')))
			->whereOperation('IN', $cOperationLine->getIds())
			->whereAccountLabel('LIKE', \account\AccountSetting::VAT_BUY_CLASS_PREFIX.'%')
			->getCollection();

		$tax = 0.0;

		foreach($cOperationVat as $eOperationVat) {
			$tax += $eOperationVat->getSignedAmount() * self::getAttachedShare($cOperationAsset[$eOperationVat['operation']['id']]);
		}

		if($eAssetOrigin->is($eAsset)) {
			return round($tax, 2);
		}

		$base = 0.0;

		foreach($cOperationAsset as $eOperationAsset) {
			$base += $eOperationAsset['operation']->getSignedAmount() * self::getAttachedShare($eOperationAsset);
		}

		// Une pièce d'achat sans montant hors taxe n'a pas de part à répartir.
		if($base <= 0.0) {
			return 0.0;
		}

		return round($tax * (float)$eAsset['value'] / $base, 2);

	}

	/** La part de la ligne rattachée à la fiche, qu'une répartition entre plusieurs fiches ramène sous 1. */
	private static function getAttachedShare(\journal\OperationAsset $eOperationAsset): float {

		$amount = (float)$eOperationAsset['operation']['amount'];

		// Une ligne à zéro n'a pas de TVA à répartir.
		if($amount === 0.0) {
			return 0.0;
		}

		return (float)$eOperationAsset['amount'] / $amount;

	}

	/** La fiche dont une part conservée descend, de cession partielle en cession partielle. */
	private static function getSplitOrigin(Asset $eAsset): Asset {

		$eAssetOrigin = $eAsset;

		while($eAssetOrigin['splitFrom']->notEmpty()) {

			$eAssetOrigin = Asset::model()
				->select(['id', 'splitFrom'])
				->whereId($eAssetOrigin['splitFrom']['id'])
				->get();

		}

		return $eAssetOrigin;

	}

	/**
	 * La ligne de TVA désigne le 757 qui porte le taux : c'est par ce lien que la TVA d'une cession
	 * s'isole dans les déclarations (`vat\RawLib::assetDisposalTaxByRate()`).
	 *
	 * La ligne des titres d'un apport se rattache à leur fiche, `$eAssetTitles`, créée à leur valeur
	 * (`buildTitles()`) : en ADD par `createFromValues()`, qui n'ajoute rien à la valeur, et jamais par
	 * `attach()`, qui la doublerait.
	 *
	 * L'indemnité d'un sinistre s'écrit à la date d'accord de l'assureur, où la plus-value se réalise
	 * (BOI-BIC-PVMV-20-30-10 § 380), la date du sinistre n'arrêtant que l'amortissement. Elle est hors du champ
	 * de la TVA (BOI-TVA-BASE-10-10-50 § 310).
	 */
	public static function writeSale(Asset $eAsset, Asset $eAssetTitles = new Asset()): void {

		$eAsset = self::getById($eAsset['id']);

		$date = match($eAsset['disposalReason']) {
			Asset::LOSS => $eAsset['indemnityDate'],
			Asset::SALE, Asset::CONTRIBUTION, Asset::WITHDRAWAL => $eAsset['endedDate'],
		};

		if($date === NULL) {
			throw new \NotExpectedAction('Asset #'.$eAsset['id'].' has no indemnity date to write its product');
		}

		$eFinancialYear = \financialYear\FinancialYearLib::getOpenFinancialYearByDate($date);

		if($eFinancialYear->empty()) {
			throw new \NotExpectedAction('Sale operations expect an open financial year on '.$date);
		}

		if(self::isDisposalInKind($eAsset['disposalReason']) and self::isDisposalInKindWritten($eAsset, $eFinancialYear) === FALSE) {
			throw new \NotExpectedAction('Asset #'.$eAsset['id'].' leaves the register without a 757 on '.$eAsset['endedDate']);
		}

		if(($eAsset['disposalReason'] === Asset::CONTRIBUTION) !== $eAssetTitles->notEmpty()) {
			throw new \NotExpectedAction('Asset #'.$eAsset['id'].' expects the titles received for a contribution, and only for it');
		}

		$isChargeableOnDelivery = self::isSaleChargeableOnDelivery($eAsset, $eFinancialYear, $date);

		if($eFinancialYear->isAccrualEnabled() === FALSE and $isChargeableOnDelivery === FALSE) {
			throw new \NotExpectedAction('Sale operations expect an accrual financial year, or a sale chargeable on delivery, on '.$date);
		}

		if($eAsset['disposalReason'] === Asset::LOSS and $eFinancialYear->isAccrualEnabled() === FALSE) {
			throw new \NotExpectedAction('Asset #'.$eAsset['id'].' writes its indemnity only in an accrual financial year');
		}

		if($eAsset->hasSaleOperation() === FALSE) {
			throw new \NotExpectedAction('Asset #'.$eAsset['id'].' is neither tangible, intangible nor financial, its sale has no product to write');
		}

		if(self::getDisposalProducts($eAsset)->notEmpty()) {
			throw new \NotExpectedAction('Asset #'.$eAsset['id'].' already has its product in the journal');
		}

		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_SELL);
		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_ASSETS);
		$document = new AssetUi()->getSaleDocument($eAsset['disposalReason']);
		$productClass = $eAsset->getDisposalProductClass();

		$cOperationSale = self::getSaleOperations(
			$eFinancialYear,
			(float)$eAsset['amountSold'],
			$eAsset['vatRate'],
			$document.' '.$eAsset['description'],
			$isChargeableOnDelivery,
			$eAsset['disposalReason'],
			$eAssetTitles->empty() ? \account\AccountSetting::PARTICIPATING_INTERESTS_CLASS : $eAssetTitles['accountNumber'],
			$productClass
		)['sale'];

		$vatAccount = $cOperationSale->find(fn($e) => \account\AccountLabelLib::isFromClass($e['accountLabel'], $productClass))->first()['vatAccountNumber'];
		$isTaxed = ($vatAccount !== NULL);

		$eOperationProduct = new \journal\Operation();

		Asset::model()->beginTransaction();

			// Un plan d'exercice ne suit pas les ajouts du plan générique (`AccountLib::duplicateForFinancialYear()`)
			$eAccountProduct = \account\AccountLib::getOrCreateFromGeneric($productClass, $eFinancialYear);

			if($isTaxed) {
				$vatRule = \journal\Operation::VAT_STD_COLLECTED;
			} else if($eAsset['disposalReason'] === Asset::LOSS) {
				$vatRule = \journal\Operation::VAT_HC;
			} else {
				$vatRule = \account\AccountLib::getVatRule(\structure\Structure::getConnected(), $eAccountProduct, $eFinancialYear, $date);
			}

			foreach($cOperationSale as $eOperationSale) {

				$isProduct = \account\AccountLabelLib::isFromClass($eOperationSale['accountLabel'], $productClass);
				$isVat = ($isTaxed and \account\AccountLabelLib::isFromClass($eOperationSale['accountLabel'], $vatAccount));

				$values = [
					'accountNumber' => $eOperationSale['accountNumber'],
					'accountLabel' => $eOperationSale['accountLabel'],
					'document' => $document,
					'date' => $date,
					'paymentDate' => NULL,
					'description' => $eOperationSale['description'],
					'amount' => $eOperationSale['amount'],
					'type' => $eOperationSale['type'],
					'financialYear' => $eFinancialYear['id'],
					'hash' => $hash,
					'journalCode' => $eJournalCode['id'],
					'thirdParty' => $eAsset['thirdParty']->empty() ? NULL : $eAsset['thirdParty']['id'],
					'operation' => $isVat ? $eOperationProduct['id'] : NULL,
					'vatRate' => $eOperationSale['vatRate'],
					'vatAccountNumber' => $eOperationSale['vatAccountNumber'],
				];

				if($isProduct or $isVat) {
					$values['vatRule'] = $vatRule;
				}

				$isTitles = (
					$eAssetTitles->notEmpty() and
					$eOperationSale['type'] === \journal\Operation::DEBIT and
					\account\AccountLabelLib::isFromClass($eOperationSale['accountLabel'], $eAssetTitles['accountNumber'])
				);

				if($isProduct) {
					$eOperationProduct = \journal\OperationLib::createFromValues($values, eAsset: $eAsset, assetMode: \journal\OperationAsset::DISPOSAL);
				} else if($isTitles) {
					\journal\OperationLib::createFromValues($values, eAsset: $eAssetTitles, assetMode: \journal\OperationAsset::ADD);
				} else {
					\journal\OperationLib::createFromValues($values);
				}

			}

		Asset::model()->commit();

	}

	/**
	 * La fiche des titres reçus en échange d'un apport : une immobilisation financière non amortie, acquise le
	 * jour de l'apport pour la valeur d'apport hors taxe (décisions 3 et 13), que leur cession sortira à son
	 * tour. Le compte se choisit au panneau, 261 par défaut, et ne range des titres qu'en 26 ou en 27.
	 *
	 * Construite seulement : `disposeFromInput()` la crée dans sa transaction, avant la pièce qui s'y rattache.
	 */
	public static function buildTitles(Asset $eAsset, array $input): Asset {

		$eAsset->expects(['endedDate', 'amountSold', 'description']);

		$titlesAccount = $input['titlesAccount'] ?? NULL;

		$eAssetTitles = new Asset();

		$fw = new \FailWatch();

		// Le compte se saisit dans le seul champ `titlesAccount` du panneau : ses refus s'affichent sous lui.
		$l = new \PropertyList();
		$l->setWrapper(fn(string $property) => in_array($property, ['accountNumber', 'accountLabel'], TRUE) ? 'titlesAccount' : $property);

		// `accountLabel` se déduit du compte saisi, ci-dessous. Un compte refusé a déjà son message sous le champ :
		// la propriété qui en dépend s'abandonne sans le doubler.
		$l->property('accountLabel')
			->addBeforeCast('derived', function(?string &$accountLabel, \PropertyList $l): bool {

				$l->skipIfNotBuilt('accountNumber');

				return TRUE;

			});

		$eAssetTitles->build(self::getPropertiesCreate(), [
			'accountNumber' => $titlesAccount,
			'accountLabel' => ($titlesAccount === NULL) ? NULL : \account\AccountLabelLib::pad($titlesAccount),
			'acquisitionDate' => $eAsset['endedDate'],
			'acquisitionVat' => FALSE,
			'value' => $eAsset['amountSold'],
			'residualValue' => 0.0,
			'economicMode' => Asset::WITHOUT,
			'fiscalMode' => Asset::WITHOUT,
			'startDate' => $eAsset['endedDate'],
			'description' => new AssetUi()->getTitlesDescription($eAsset),
			'economicDuration' => NULL,
			'fiscalDuration' => NULL,
			'isExcess' => FALSE,
			'economicAmortization' => 0.0,
		], $l);

		// Hors de `properties()` : la règle ne vaut que pour cette fiche, quand toute autre fiche prend son compte
		// dans toutes les classes d'immobilisation, et rien dans l'élément ne dit qu'il range les titres d'un apport.
		if(
			$l->isBuilt('accountNumber') and
			self::isFinancialAsset($eAssetTitles['accountNumber']) === FALSE
		) {
			Asset::fail('accountNumber.titles', wrapper: 'titlesAccount');
		}

		$fw->validate();

		return $eAssetTitles;

	}

	/**
	 * Les cessions dont la TVA attend encore le règlement de l'acquéreur. Vendues à l'engagement par une
	 * structure exigible sur les encaissements, leur TVA est portée au 44588 (`getSaleOperations()`) et ne
	 * devient exigible qu'au règlement de la créance de cession (462).
	 *
	 * Le point de départ est la ligne 44588 que la pièce de vente lie à son 757 (`writeSale()`), jamais
	 * l'exigibilité de la structure : une structure qui en a changé depuis bascule encore ce qu'elle a
	 * mis en attente. Le reste à régler part du 462 de la pièce de vente, le reste à basculer de sa ligne
	 * de TVA, et chacun se diminue des règlements rattachés en SETTLEMENT, jamais du solde d'un compte :
	 * le report à nouveau du 462 ne porte ni tiers ni pièce.
	 *
	 * Sans acquéreur, toutes les cessions ouvertes de la structure. $hashExcluded écarte la pièce de
	 * règlement en cours d'écriture, dont le 462 porte déjà son lien.
	 */
	public static function getSettleable(\thirdParty\ThirdParty $eThirdParty, ?string $query = NULL, ?string $hashExcluded = NULL): \Collection {

		// Parcours de la table des fiches assumé : elle vit dans la base de la structure et ne porte qu'une
		// ligne par bien immobilisé, quand le journal en porte une par écriture.
		$mAsset = new AssetModel()
			->select('id')
			->whereDisposalReason(Asset::SALE)
			->whereThirdParty($eThirdParty, if: $eThirdParty->notEmpty())
			->or(
				fn() => $this->whereDescription('LIKE', '%'.$query.'%'),
				fn() => $this->whereAccountLabel('LIKE', '%'.$query.'%'),
				if: $query
			);

		$cOperationAssetDisposal = \journal\OperationAsset::model()
			->select([
				'asset',
				'operation' => ['accountLabel', 'hash', 'vatRate', 'financialYear' => ['startDate', 'endDate', 'status', 'closeDate']],
			])
			->whereAsset('IN', $mAsset->getSql())
			->whereMode(\journal\OperationAsset::DISPOSAL)
			->getCollection();

		// Le produit de cession de chaque fiche, que sa ligne de TVA désigne
		$products = [];

		foreach($cOperationAssetDisposal as $eOperationAsset) {

			if(\account\AccountLabelLib::isFromClass($eOperationAsset['operation']['accountLabel'], \account\AccountSetting::PRODUCT_ASSET_VALUE_CLASS)) {
				$products[$eOperationAsset['operation']['id']] = $eOperationAsset;
			}

		}

		if($products === []) {
			return new \Collection();
		}

		// La ligne de TVA appartient à la pièce de son produit : le hash, seul indexé des trois critères,
		// borne la lecture aux lignes de ces pièces au lieu de parcourir le journal entier.
		$cOperationVat = \journal\Operation::model()
			->select(['operation', 'accountNumber', 'accountLabel', 'amount', 'type'])
			->whereHash('IN', array_unique(array_map(fn(\journal\OperationAsset $eOperationAsset) => $eOperationAsset['operation']['hash'], $products)))
			->whereOperation('IN', array_keys($products))
			->whereAccountLabel('LIKE', \account\AccountSetting::VAT_SELL_PENDING_CLASS.'%')
			->getCollection();

		$settleable = [];

		foreach($cOperationVat as $eOperationVat) {

			$eOperationAsset = $products[$eOperationVat['operation']['id']];
			$assetId = $eOperationAsset['asset']['id'];

			$settleable[$assetId] ??= [
				'hash' => $eOperationAsset['operation']['hash'],
				'eFinancialYearSale' => $eOperationAsset['operation']['financialYear'],
				'vatRate' => $eOperationAsset['operation']['vatRate'],
				'vatPendingAccountNumber' => $eOperationVat['accountNumber'],
				'vatPendingAccountLabel' => $eOperationVat['accountLabel'],
				'amountIncludingVat' => 0.0,
				'vat' => 0.0,
			];

			$settleable[$assetId]['vat'] -= $eOperationVat->getSignedAmount();

		}

		if($settleable === []) {
			return new \Collection();
		}

		$hashes = [];

		foreach($settleable as $assetId => $values) {
			$hashes[$values['hash']] = $assetId;
		}

		$cOperationReceivable = \journal\Operation::model()
			->select(['hash', 'amount', 'type'])
			->whereHash('IN', array_keys($hashes))
			->whereAccountLabel('LIKE', \account\AccountSetting::RECEIVABLES_ON_ASSET_DISPOSAL_CLASS.'%')
			->getCollection();

		foreach($cOperationReceivable as $eOperationReceivable) {
			$settleable[$hashes[$eOperationReceivable['hash']]]['amountIncludingVat'] += $eOperationReceivable->getSignedAmount();
		}

		$cOperationAssetSettlement = \journal\OperationAsset::model()
			->select([
				'asset',
				'operation' => ['accountLabel', 'amount', 'type', 'hash'],
			])
			->whereAsset('IN', array_keys($settleable))
			->whereMode(\journal\OperationAsset::SETTLEMENT)
			->getCollection();

		$settled = array_fill_keys(array_keys($settleable), ['amount' => 0.0, 'vat' => 0.0]);

		foreach($cOperationAssetSettlement as $eOperationAsset) {

			$eOperation = $eOperationAsset['operation'];

			if($eOperation['hash'] === $hashExcluded) {
				continue;
			}

			$assetId = $eOperationAsset['asset']['id'];

			if(\account\AccountLabelLib::isFromClass($eOperation['accountLabel'], \account\AccountSetting::RECEIVABLES_ON_ASSET_DISPOSAL_CLASS)) {
				$settled[$assetId]['amount'] -= $eOperation->getSignedAmount();
			} else if(\account\AccountLabelLib::isFromClass($eOperation['accountLabel'], \account\AccountSetting::VAT_SELL_CLASS_PREFIX)) {
				$settled[$assetId]['vat'] -= $eOperation->getSignedAmount();
			}

		}

		$cAsset = Asset::model()
			->select(['id', 'accountLabel', 'description', 'endedDate', 'thirdParty'])
			->whereId('IN', array_keys($settleable))
			->sort(['endedDate' => SORT_DESC, 'id' => SORT_DESC])
			->getCollection(index: 'id');

		$cAssetSettleable = new \Collection();

		foreach($cAsset as $assetId => $eAsset) {

			$values = $settleable[$assetId];

			$eAsset['eFinancialYearSale'] = $values['eFinancialYearSale'];
			$eAsset['vatRate'] = $values['vatRate'];
			$eAsset['vatPendingAccountNumber'] = $values['vatPendingAccountNumber'];
			$eAsset['vatPendingAccountLabel'] = $values['vatPendingAccountLabel'];
			$eAsset['amountIncludingVat'] = round($values['amountIncludingVat'], 2);
			$eAsset['vat'] = round($values['vat'], 2);
			$eAsset['amountLeft'] = round($values['amountIncludingVat'] - $settled[$assetId]['amount'], 2);
			$eAsset['vatLeft'] = round($values['vat'] - $settled[$assetId]['vat'], 2);
			$eAsset['settled'] = 0.0;

			// Le dernier centime peut rester à régler quand l'arrondi du prorata a déjà tout basculé (599,99 € puis
			// 0,01 €) : la cession reste proposée tant qu'un des deux restes court.
			if($eAsset['vatLeft'] > 0.0 or $eAsset['amountLeft'] > 0.0) {
				$cAssetSettleable[$assetId] = $eAsset;
			}

		}

		return $cAssetSettleable;

	}

	/**
	 * La TVA qu'un règlement de la créance rend exigible : au prorata du prix TTC, et tout le reste à
	 * basculer quand le règlement solde la créance. Le dernier règlement absorbe ainsi les arrondis des
	 * précédents (33,33, 33,33 puis 33,34 sur 100,00 en trois tiers), et un règlement supérieur au reste
	 * ne bascule pas plus que ce qui attend.
	 */
	public static function getVatFlip(Asset $eAsset, float $amount): float {

		if($amount >= $eAsset['amountLeft']) {
			return $eAsset['vatLeft'];
		}

		return min(round($eAsset['vat'] * $amount / $eAsset['amountIncludingVat'], 2), $eAsset['vatLeft']);

	}

	/**
	 * Les deux lignes de la bascule d'un règlement, 44588 au débit et 44571 au crédit, au libellé et à
	 * la date du règlement. Les restes de la fiche se diminuent de ce règlement, pour qu'un second
	 * règlement de la même fiche dans la même pièce parte de ce qui reste.
	 */
	public static function prepareVatFlip(Asset $eAsset, \journal\Operation $eOperationSettlement): \Collection {

		$amountSettled = min($eOperationSettlement['amount'], $eAsset['amountLeft']);
		$vat = self::getVatFlip($eAsset, $eOperationSettlement['amount']);

		$eAsset['settled'] = round($eAsset['settled'] + $amountSettled, 2);
		$eAsset['amountLeft'] = round($eAsset['amountLeft'] - $amountSettled, 2);
		$eAsset['vatLeft'] = round($eAsset['vatLeft'] - $vat, 2);

		// Un second règlement de la même fiche, une fois la créance soldée, n'a plus rien à basculer
		if($vat <= 0.0) {
			return new \Collection();
		}

		$build = fn(string $accountNumber, string $accountLabel, string $type) => new \journal\Operation([
			'date' => $eOperationSettlement['date'],
			'accountNumber' => $accountNumber,
			'accountLabel' => $accountLabel,
			'type' => $type,
			'amount' => $vat,
			'description' => $eOperationSettlement['description'],
			'vatRate' => $eAsset['vatRate'],
		]);

		return new \Collection([
			$build($eAsset['vatPendingAccountNumber'], $eAsset['vatPendingAccountLabel'], \journal\Operation::DEBIT),
			$build(\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT, \account\AccountLabelLib::pad(\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT), \journal\Operation::CREDIT),
		]);

	}

	/**
	 * La bascule que le formulaire d'affectation écrira, recalculée depuis la base à chaque changement de
	 * la cession ou du montant d'une ligne 462 : une fiche par cession réglée, qui porte ses deux lignes
	 * (`cOperationFlip`) et ce que les lignes en règlent (`settled`).
	 */
	public static function getVatFlipsFromInput(array $input): \Collection {

		$cAsset = new \Collection();

		foreach(var_filter($input['accountLabel'] ?? [], 'array') as $index => $accountLabel) {

			$accountLabel = var_filter($accountLabel, 'string', '');
			$assetId = var_filter($input['asset'][$index] ?? NULL, '?int');
			$amount = var_filter($input['amount'][$index] ?? NULL, 'float', 0.0);

			if(
				\account\AccountLabelLib::isFromClass($accountLabel, \account\AccountSetting::RECEIVABLES_ON_ASSET_DISPOSAL_CLASS) === FALSE or
				$assetId === NULL or
				($input['type'][$index] ?? NULL) !== \journal\Operation::CREDIT or
				$amount <= 0.0
			) {
				continue;
			}

			if($cAsset->offsetExists($assetId) === FALSE) {

				$cAssetSettleable = self::getSettleable(\thirdParty\ThirdPartyLib::getById(var_filter($input['thirdParty'][$index] ?? NULL, '?int')));

				if($cAssetSettleable->offsetExists($assetId) === FALSE) {
					continue;
				}

				$eAsset = $cAssetSettleable[$assetId];
				$eAsset['cOperationFlip'] = new \Collection();

				$cAsset[$assetId] = $eAsset;

			}

			$eAsset = $cAsset[$assetId];

			$eOperationSettlement = new \journal\Operation([
				'date' => var_filter($input['date'][$index] ?? NULL, '?string'),
				'description' => var_filter($input['description'][$index] ?? NULL, 'string', ''),
				'amount' => $amount,
			]);

			foreach(self::prepareVatFlip($eAsset, $eOperationSettlement) as $eOperationFlip) {
				$eAsset['cOperationFlip']->append($eOperationFlip);
			}

		}

		return $cAsset;

	}

	/**
	 * Les lignes de produit de cession rattachées à une fiche, au crédit et d'un montant positif, de la saisie
	 * depuis l'opération bancaire, par index : leur compte, complété.
	 *
	 * @return array<int, string>
	 */
	private static function getSaleFromCashflowLines(\financialYear\FinancialYear $eFinancialYear, array $input): array {

		// La grille du livre des recettes n'a pas de champ de compte : l'écriture le tire de son numéro
		// (`Operation::accountLabel.pad`), et la pièce montrée doit être celle qui sera écrite.
		$accountField = $eFinancialYear->isCashReceipts() ? 'accountNumber' : 'accountLabel';

		$lines = [];

		foreach(var_filter($input[$accountField] ?? [], 'array') as $index => $accountLabel) {

			$accountLabel = \account\AccountLabelLib::pad(var_filter($accountLabel, 'string', ''));

			if(
				\account\AccountLabelLib::isFromClass($accountLabel, \account\AccountSetting::PRODUCT_ASSET_VALUE_CLASS) and
				var_filter($input['asset'][$index] ?? NULL, '?int') !== NULL and
				($input['type'][$index] ?? NULL) === \journal\Operation::CREDIT and
				var_filter($input['amount'][$index] ?? NULL, 'float', 0.0) > 0.0
			) {
				$lines[$index] = $accountLabel;
			}

		}

		return $lines;

	}

	/**
	 * La pièce saisie depuis l'opération bancaire n'indemnise-t-elle que des fiches sinistrées ? Elle se nomme
	 * alors d'après l'indemnité (`RegisterUi::getSaleFromCashflow()`).
	 */
	public static function isIndemnityFromCashflowInput(\financialYear\FinancialYear $eFinancialYear, array $input): bool {

		$assetIds = array_map(
			fn(int $index) => var_filter($input['asset'][$index], 'int'),
			array_keys(self::getSaleFromCashflowLines($eFinancialYear, $input))
		);

		if($assetIds === []) {
			return FALSE;
		}

		$cAsset = Asset::model()
			->select(['status', 'disposalReason', 'accountLabel'])
			->whereId('IN', $assetIds)
			->getCollection();

		return (
			$cAsset->count() === count(array_unique($assetIds)) and
			$cAsset->find(fn(Asset $eAsset) => $eAsset->acceptIndemnity() === FALSE)->empty()
		);

	}

	/**
	 * La pièce de la vente saisie depuis l'opération bancaire, telle que l'enregistrement l'écrira : pour chaque
	 * ligne de produit de cession rattachée à une fiche, la banque au TTC, le produit au HT et la TVA collectée,
	 * sur les montants saisis et non recalculés, pour ne pas montrer un centime que la saisie n'écrira pas.
	 */
	public static function getSaleFromCashflowInput(\bank\Cashflow $eCashflow, \financialYear\FinancialYear $eFinancialYear, array $input): \Collection {

		$bankAccountLabel = \account\AccountLabelLib::pad($eCashflow['account']['accountNumber']);
		$vatAccountLabel = \account\AccountLabelLib::pad(\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT);

		$cOperation = new \Collection();

		foreach(self::getSaleFromCashflowLines($eFinancialYear, $input) as $index => $accountLabel) {

			$amount = var_filter($input['amount'][$index] ?? NULL, 'float', 0.0);

			$vatValue = (($input['vatRule'][$index] ?? NULL) === \journal\Operation::VAT_STD_COLLECTED)
				? var_filter($input['vatValue'][$index] ?? NULL, 'float', 0.0)
				: 0.0;

			$build = fn(string $accountLabel, string $type, float $amount) => new \journal\Operation([
				'date' => var_filter($input['date'][$index] ?? NULL, '?string'),
				'accountLabel' => $accountLabel,
				'type' => $type,
				'amount' => $amount,
				'description' => var_filter($input['description'][$index] ?? NULL, 'string', ''),
			]);

			$cOperation[] = $build($bankAccountLabel, \journal\Operation::DEBIT, round($amount + $vatValue, 2));
			$cOperation[] = $build($accountLabel, \journal\Operation::CREDIT, $amount);

			if($vatValue > 0.0) {
				$cOperation[] = $build($vatAccountLabel, \journal\Operation::CREDIT, $vatValue);
			}

		}

		return $cOperation;

	}

	/**
	 * La bascule de chaque règlement de créance de cession d'une pièce qu'on vient d'écrire : deux lignes
	 * par 462 au crédit rattaché à une fiche en SETTLEMENT, dans la pièce du règlement et rattachées à la
	 * même opération bancaire et à la même fiche. Une fiche qui n'est pas une cession ouverte du tiers de
	 * la ligne est refusée sur son champ, le POST pouvant désigner n'importe quelle fiche.
	 */
	public static function writeVatFlip(\Collection $cOperation, \bank\Cashflow $eCashflow, array $input): void {

		$settleable = [];
		$assets = [];

		foreach($cOperation as $eOperation) {

			if(
				\account\AccountLabelLib::isFromClass($eOperation['accountLabel'], \account\AccountSetting::RECEIVABLES_ON_ASSET_DISPOSAL_CLASS) === FALSE or
				$eOperation['type'] !== \journal\Operation::CREDIT
			) {
				continue;
			}

			$eOperationAsset = $eOperation['cOperationAsset']->find(fn($e) => $e['mode'] === \journal\OperationAsset::SETTLEMENT, limit: 1);

			if($eOperationAsset->empty()) {
				continue;
			}

			$assetId = $eOperationAsset['asset']['id'];
			$thirdPartyId = $eOperation['thirdParty']->empty() ? 0 : $eOperation['thirdParty']['id'];

			// Chaque ligne se contrôle sur le tiers qu'elle porte, deux lignes pouvant désigner la même fiche
			$settleable[$thirdPartyId] ??= self::getSettleable($eOperation['thirdParty'], hashExcluded: $eOperation['hash']);

			if($settleable[$thirdPartyId]->offsetExists($assetId) === FALSE) {

				// La fiche seule ne désigne pas la ligne : deux lignes de tiers différents peuvent la porter
				$thirdParties = var_filter($input['thirdParty'] ?? [], 'array');
				$index = array_find_key(
					var_filter($input['asset'] ?? [], 'array'),
					fn($asset, $index) => (
						(int)$asset === $assetId and
						(int)($thirdParties[$index] ?? 0) === $thirdPartyId
					)
				);

				\journal\Operation::fail('asset.settlement', wrapper: 'asset['.$index.']');
				continue;

			}

			// La fiche est reprise d'une ligne à l'autre : prepareVatFlip() y décompte ce que chaque règlement bascule
			$assets[$assetId] ??= $settleable[$thirdPartyId][$assetId];

			$eAsset = $assets[$assetId];

			foreach(self::prepareVatFlip($eAsset, $eOperation) as $eOperationFlip) {

				\journal\OperationLib::createFromValues([
					'financialYear' => $eOperation['financialYear']['id'],
					'date' => $eOperation['date'],
					'accountNumber' => $eOperationFlip['accountNumber'],
					'accountLabel' => $eOperationFlip['accountLabel'],
					'journalCode' => $eOperation['journalCode']->empty() ? NULL : $eOperation['journalCode']['id'],
					'hash' => $eOperation['hash'],
					'operation' => NULL,
					'thirdParty' => $eOperation['thirdParty']->empty() ? NULL : $eOperation['thirdParty']['id'],
					'description' => $eOperationFlip['description'],
					'type' => $eOperationFlip['type'],
					'amount' => $eOperationFlip['amount'],
					'document' => $eOperation['document'],
					'documentDate' => $eOperation['documentDate'],
					'vatRate' => $eOperationFlip['vatRate'],
					'vatAccountNumber' => NULL,
					'vatRule' => \journal\Operation::VAT_STD_COLLECTED,
				], $eCashflow, $eAsset, \journal\OperationAsset::SETTLEMENT);

			}

		}

	}

	private static function buildSaleVatRate(Asset $eAsset, array $input): void {

		if(self::isSaleTaxable($eAsset)) {
			$eAsset->build(['vatRate'], $input);
		} else {
			$eAsset['vatRate'] = 0.0;
		}

	}

	public static function sell(Asset $eAsset, array $input): void {

		$fw = new \FailWatch();

		self::buildSaleVatRate($eAsset, $input);

		$fw->validate();

		Asset::model()->beginTransaction();

		try {
			self::update($eAsset, ['vatRate']);
			self::writeSale($eAsset);
		} catch(\Throwable $e) {
			Asset::model()->rollBack();
			throw $e;
		}

		Asset::model()->commit();

	}

	/**
	 * Jamais en simulation : le rollBack() d'une simulation remet à zéro le compteur de la transaction
	 * ouverte ici (`framework/core/Module.php:2044`).
	 *
	 * Un refus lève après l'affectation de subvention déjà écrite : sans le rollBack(), elle resterait
	 * dans une transaction jamais close.
	 */
	public static function disposeFromInput(Asset $eAsset, array $input, bool $sale): ?float {

		Asset::model()->beginTransaction();

		try {

			AllocationLib::createFromInput($eAsset, $input);

			$disposedValue = self::getDisposedValue($eAsset, $input);

			if($disposedValue === NULL) {
				self::dispose($eAsset, $input, simulate: FALSE, sale: $sale);
			} else {
				self::disposePartially($eAsset, $disposedValue, $input, simulate: FALSE, sale: $sale);
			}

			if($sale and $eAsset['disposalReason'] === Asset::SALE) {
				self::writeSale($eAsset);
			}

			// L'indemnité d'un sinistre n'a pas de oui / non : saisie avec sa date d'accord, elle s'écrit (planche L6, A)
			if(self::isIndemnityWrittenOnDisposal($eAsset)) {
				self::writeSale($eAsset);
			}

			// Les titres reçus entrent à l'actif avant que la pièce ne s'y rattache. L'apport et le retrait
			// n'ont pas de oui / non : leur pièce s'écrit avec la sortie, sauf au livre des recettes (décision 1).
			$eFinancialYearDisposal = \financialYear\FinancialYearLib::getOpenFinancialYearByDate($eAsset['endedDate']);

			$eAssetTitles = ($eAsset['disposalReason'] === Asset::CONTRIBUTION and self::acceptDisposalTitles($eAsset, $eFinancialYearDisposal))
				? self::buildTitles($eAsset, $input)
				: new Asset();

			if($eAssetTitles->notEmpty()) {
				self::createFrom($eAssetTitles, new \journal\Operation(), new Asset());
			}

			if(self::isDisposalInKindWritten($eAsset, $eFinancialYearDisposal)) {
				self::writeSale($eAsset, $eAssetTitles);
			}

		} catch(\Throwable $e) {
			Asset::model()->rollBack();
			throw $e;
		}

		Asset::model()->commit();

		return $disposedValue;

	}

	/**
	 * `$input` porte la date d'accord de l'assureur que le panneau demande au rattachement du 757 d'une fiche
	 * sinistrée (`buildIndemnity()`).
	 */
	public static function attach(\journal\OperationAsset $eOperationAsset, array $input = []): void {

		$isIndemnity = (
			$eOperationAsset['mode'] === \journal\OperationAsset::DISPOSAL and
			$eOperationAsset['asset']->acceptIndemnity()
		);

		if($isIndemnity) {

			$fw = new \FailWatch();

			self::buildIndemnity($eOperationAsset['asset'], $eOperationAsset['operation'], $input);

			$fw->validate();

		}

		\journal\OperationAsset::model()->beginTransaction();

			\journal\OperationAssetLib::create($eOperationAsset);

			if($eOperationAsset['mode'] === \journal\OperationAsset::ADD) {

				$sign = match($eOperationAsset['operation']['type']) {
					\journal\Operation::CREDIT => '-',
					\journal\Operation::DEBIT => '+',
				};

				Asset::model()->update($eOperationAsset['asset'], ['value' => new \Sql('GREATEST(0, value '.$sign.' '.($eOperationAsset['amount']).')')]);

				// Une ligne qui augmente la valeur d'un bien ne coûte plus à aucun (FI-28) : ses frais partent, comme à la saisie
				ExpenseLib::deleteByOperations(new \Collection([$eOperationAsset['operation']]));

			}

			if($eOperationAsset['mode'] === \journal\OperationAsset::DISPOSAL) {
				self::synchronizeSaleVatRate($eOperationAsset['asset'], $eOperationAsset['operation']);
			}

			if($isIndemnity) {
				self::synchronizeIndemnity($eOperationAsset['asset'], $eOperationAsset['operation']);
			}

		\journal\OperationAsset::model()->commit();

	}

	/**
	 * Le rattachement d'un 757 daté de `$date` demande-t-il la date d'accord de l'assureur ? Pour une fiche
	 * sinistrée seulement, et jamais au livre des recettes, qui ne produit aucune 2139 (`buildIndemnity()`).
	 */
	public static function isIndemnityDateAsked(Asset $eAsset, string $date): bool {

		return (
			$eAsset->acceptIndemnity() and
			\financialYear\FinancialYearLib::getByDate($date)->isCashReceipts() === FALSE
		);

	}

	/**
	 * La date d'accord de l'assureur, demandée au rattachement du 757 d'une fiche sinistrée (décision 17), au
	 * panneau ou sur la ligne `$index` de la grille. Le champ se préremplit de la date que la fiche garde, à défaut
	 * de celle de l'écriture, et vidé, il reprend celle de l'écriture. Au livre des recettes, aucune 2139 n'est produite (`FinancialYear::acceptTaxReturn()`), et la date
	 * de l'écriture se pose sans champ.
	 *
	 * Rend FALSE sur une date refusée, dont le refus est déjà sous son champ.
	 */
	public static function buildIndemnity(Asset $eAsset, \journal\Operation $eOperation, array $input, ?int $index = NULL): bool {

		$eAsset->expects(['endedDate', 'indemnityDate']);
		$eOperation->expects(['date']);

		$posted = ($index === NULL)
			? var_filter($input['indemnityDate'] ?? NULL, '?string')
			: var_filter($input['indemnityDate'][$index] ?? NULL, '?string');

		// Un formulaire qui ne porte pas le champ, comme la saisie au journal qui réécrit la ligne, n'a rien dit de
		// la date : celle que la fiche garde est un fait saisi, que la date de l'écriture ne remplace pas.
		if(self::isIndemnityDateAsked($eAsset, $eOperation['date']) === FALSE) {
			$indemnityDate = $eOperation['date'];
		} else if($posted === NULL) {
			$indemnityDate = $eAsset['indemnityDate'] ?? $eOperation['date'];
		} else if($posted === '') {
			$indemnityDate = $eOperation['date'];
		} else {
			$indemnityDate = $posted;
		}

		$l = new \PropertyList();

		if($index === NULL) {
			$eAsset->build(['indemnityDate'], ['indemnityDate' => $indemnityDate], $l);
		} else {
			$eAsset->buildIndex(['indemnityDate'], ['indemnityDate' => [$index => $indemnityDate]], $index, $l);
		}

		return $l->isBuilt('indemnityDate');

	}

	/**
	 * Le 757 rattaché à une fiche sinistrée en fixe le prix, à chaque rattachement, comme il fixe le taux d'une
	 * vente (`synchronizeSaleVatRate()`) : la 2139 lit son prix dans `amountSold`, et un 757 remplacé par un autre
	 * montant n'y laisse pas l'ancien. La date d'accord est celle que `buildIndemnity()` vient de construire.
	 */
	public static function synchronizeIndemnity(Asset $eAsset, \journal\Operation $eOperation): void {

		$eAsset->expects(['indemnityDate']);
		$eOperation->expects(['amount']);

		$eAsset['amountSold'] = (float)$eOperation['amount'];

		self::update($eAsset, ['indemnityDate', 'amountSold']);

	}

	/**
	 * Le taux de la vente d'une fiche sortie, repris de son produit de cession : sortie avant son
	 * encaissement, la fiche n'a pas pu le connaître, et c'est l'écriture rattachée qui le porte.
	 */
	public static function synchronizeSaleVatRate(Asset $eAsset, \journal\Operation $eOperation): void {

		$eAsset->expects(['status', 'endedDate']);

		if($eAsset['status'] !== Asset::SOLD) {
			return;
		}

		$eAsset['vatRate'] = self::getSaleVatRateFromProduct($eAsset, $eOperation);
		self::update($eAsset, ['vatRate']);

	}

	/**
	 * Le taux que porte le produit de cession est un fait, quel que soit le régime, et la fiche le garde.
	 * Seule une structure non assujettie à la date de cession n'a pas de taux de vente, même quand son 757
	 * porte un 0 %.
	 */
	private static function getSaleVatRateFromProduct(Asset $eAsset, \journal\Operation $eOperation): ?float {

		if(\structure\ConfigurationLib::getHasVatByDate(\structure\Structure::getConnected(), $eAsset['endedDate']) === FALSE) {
			return NULL;
		}

		return $eOperation['vatRate'];

	}

	/**
	 * Un motif de sortie peut-il porter une contrepartie chiffrée (prix de vente, valeur d'apport,
	 * valeur vénale, indemnité d'assurance) ? L'indemnité qui compense la perte d'un bien est assimilée
	 * à un prix de cession (BOI-BIC-PVMV-10-10-20 § 570 et § 600).
	 */
	public static function acceptDisposalAmount(string $disposalReason): bool {

		return match($disposalReason) {
			Asset::SALE, Asset::CONTRIBUTION, Asset::WITHDRAWAL, Asset::LOSS => TRUE,
			Asset::SCRAPPING => FALSE,
		};

	}

	/**
	 * Un motif de sortie exige-t-il sa contrepartie chiffrée ? C'est ce qui distingue une sortie contre
	 * produit d'une sortie sèche, et donc ce dont le statut se déduit : SOLD dans le premier cas,
	 * SCRAPPED dans le second. Un sinistre ou un vol reste une sortie sèche, que l'assureur indemnise
	 * ou non.
	 */
	public static function requireDisposalAmount(string $disposalReason): bool {

		return match($disposalReason) {
			Asset::SALE, Asset::CONTRIBUTION, Asset::WITHDRAWAL => TRUE,
			Asset::SCRAPPING, Asset::LOSS => FALSE,
		};

	}

	public static function acceptDisposalThirdParty(string $disposalReason): bool {

		return match($disposalReason) {
			Asset::SALE, Asset::CONTRIBUTION => TRUE,
			Asset::WITHDRAWAL, Asset::SCRAPPING, Asset::LOSS => FALSE,
		};

	}

	public static function getStatusFromDisposalReason(string $disposalReason): string {

		return self::requireDisposalAmount($disposalReason) ? Asset::SOLD : Asset::SCRAPPED;

	}

	/**
	 * Résultat d'une cession, lu dans les écritures simulées par dispose(). Partir des écritures plutôt
	 * que recalculer garantit que le montant annoncé est bien celui qui sera comptabilisé.
	 *
	 * La valeur nette comptable est la valeur brute diminuée des amortissements cumulés et des dépréciations
	 * (PCG art. 214-6), quelle que soit la nature du bien, comme la fiche et l'écran de clôture la lisent
	 * (`getNetValue()`). La sortie passe au 657, ou au 6671 pour un titre, la valeur moins les amortissements,
	 * et solde la dépréciation au 78 (PCG art. 1212-29) : la valeur nette est le premier montant moins le
	 * second. La reprise se lit au débit du 29 qu'elle solde, et non au crédit d'un 78 : un compte de reprise
	 * peut recevoir d'autres reprises que celle d'une dépréciation, dont celle du dérogatoire
	 * (`AmortizationLib::recoverExcess()`), alors que le 29 ne porte que la dépréciation.
	 */
	public static function getDisposalResult(\Collection $cOperation, ?string $disposalReason, ?float $amountSold): array {

		// Le transfert de la période de sortie passe du 29 au 28 (`AmortizationLib::writeDepreciationMovements()`), et le
		// 657 le compte déjà dans les amortissements : seul ce qui reste au 29 se retranche. Son débit au 6871 en donne le
		// montant, que ses 7876 et 6871 laissent hors du résultat.
		$netValue = round(
			$cOperation
				->find(fn($e) => \account\AccountLabelLib::isFromClasses($e['accountLabel'], [\account\AccountSetting::CHARGE_ASSET_NET_VALUE_CLASS, \account\AccountSetting::CHARGE_FINANCIAL_ASSET_NET_VALUE_CLASS]))
				->sum('amount')
			- $cOperation
				->find(fn($e) => (
					\account\AccountLabelLib::isFromClass($e['accountLabel'], \account\AccountSetting::ASSET_DEPRECIATION_CLASS) and
					$e['type'] === \journal\Operation::DEBIT
				))
				->sum('amount')
			+ $cOperation
				->find(fn($e) => (
					\account\AccountLabelLib::isFromClass($e['accountLabel'], \account\AccountSetting::DEPRECIATION_TRANSFER_CHARGE_CLASS) and
					$e['type'] === \journal\Operation::DEBIT
				))
				->sum('amount'),
			2
		);

		// La dotation qui court du début de l'exercice à la date de sortie : c'est elle qui fixe la
		// valeur nette comptable, et le seul montant qui bouge quand la date change.
		$eOperationAmortization = $cOperation->find(
			fn($e) => (
				\account\AccountLabelLib::isFromClass($e['accountLabel'], \account\AccountSetting::ASSETS_AMORTIZATION_CHARGE_CLASS)
				and $e['type'] === \journal\Operation::DEBIT
			),
			limit: 1,
			default: new \journal\Operation()
		);

		return [
			'disposalReason' => $disposalReason,
			'amortization' => round((float)($eOperationAmortization['amount'] ?? 0), 2),
			'netValue' => $netValue,
			'amountSold' => $amountSold,
			'result' => $amountSold === NULL ? NULL : round($amountSold - $netValue, 2),
		];

	}

	/**
	 * Mise au rebut ou vente d'une immo
	 * Dans le cas d'une simulation, la dotation complémentaire doit être ajoutée manuellement car elle n'est pas enregistrée en base.
	 * Sinon, le calcul de la cession (débit des amortissements en 28 et débit de la vnc en 657) seront incorrects (dans la simulation)
	 */
	/**
	 * Cède une PARTIE d'une immobilisation.
	 *
	 * Le modèle est celui d'Isacompta, la référence en comptabilité agricole : la fiche d'origine
	 * porte la cession sur la quote-part vendue, et une fiche NEUVE reprend la part conservée.
	 *
	 * L'orientation compte. Les lignes d'amortissement déjà écrites ont été calculées sur l'ancienne
	 * base : les laisser sur la fiche qui continue aurait contredit son plan pendant des années. Sur
	 * la fiche qui sort, elles ne servent qu'une fois, au calcul de la sortie. La part conservée naît
	 * donc propre — valeur restante, cumul restant, durée d'origine, plan recalculé de zéro — et
	 * n'engendre aucune écriture : le bien n'est pas racheté, il n'a jamais quitté le bilan.
	 *
	 * La scission prend effet À LA DATE DE CESSION, et c'est ce qui rend le total juste : la part
	 * cédée porte sa dotation du début de l'exercice à ce jour-là, la part conservée reprend à ce même
	 * jour et voit sa première période proratisée d'autant. Les deux morceaux se succèdent sans
	 * recouvrement ni trou.
	 */
	/**
	 * La valeur cédée saisie, ou NULL quand la cession porte sur la totalité.
	 *
	 * Le champ est facultatif : vide, égal à la valeur d'acquisition ou au-delà, il ne s'agit pas d'une
	 * cession partielle, et le bien sort en entier. On ne cède pas plus qu'on ne possède, et le formulaire
	 * borne déjà la saisie à la valeur d'acquisition.
	 *
	 * La part se saisit en valeur d'acquisition, celle que la facture donne à ce qui est cédé, et non en
	 * base amortissable, que l'utilisateur ne connaît pas : avec une valeur résiduelle, les deux diffèrent.
	 */
	public static function getDisposedValue(Asset $eAsset, array $input): ?float {

		$disposedValue = ($input['disposedValue'] ?? '') === '' ? NULL : round((float)$input['disposedValue'], 2);

		if($disposedValue === NULL) {
			return NULL;
		}

		return ($disposedValue >= (float)$eAsset['value']) ? NULL : $disposedValue;

	}

	/**
	 * La fraction du bien qui sort, que la cession partielle et le panneau Céder lisent de la même façon.
	 *
	 * Elle se fixe une fois, sur la valeur d'acquisition sortie, arrondie au centime comme elle s'enregistre
	 * (`disposedValue`) : les exercices relisent la fiche par ce rapport (`projectPartialDisposal()`), et la
	 * sortie comme la part conservée en tirent les leurs. Une fraction matérielle du bien porte la même
	 * fraction de sa valeur résiduelle, donc de sa base amortissable (PCG art. 214-4) : le rapport ne passe pas
	 * par la base.
	 */
	public static function getDisposedRatio(Asset $eAsset, ?float $disposedValue): float {

		if($disposedValue === NULL) {
			return 1.0;
		}

		return round($disposedValue, 2) / (float)$eAsset['value'];

	}

	public static function disposePartially(Asset $eAsset, float $disposedValue, array $input, bool $simulate, bool $sale = FALSE): \Collection {

		$eAsset->expects(['value', 'residualValue', 'economicAmortization', 'accountLabel', 'resumeDate', 'fiscalAmortizationBefore', 'reputedFrom', 'acquisitionDate', 'startDate', 'cAmortization']);

		if((float)$eAsset['value'] <= 0 or $disposedValue <= 0 or $disposedValue >= (float)$eAsset['value']) {
			throw new \NotExpectedAction('Partial disposal expects a disposed value strictly between 0 and the acquisition value');
		}

		$ratio = self::getDisposedRatio($eAsset, $disposedValue);
		$kept = 1 - $ratio;

		$disposalDate = $input['endedDate'] ?? $eAsset['endedDate'];

		$eAssetKept = new Asset([
			'accountNumber' => $eAsset['accountNumber'],
			'accountLabel' => $eAsset['accountLabel'],
			'description' => $eAsset['description'],
			'splitFrom' => $eAsset,
			'value' => round((float)$eAsset['value'] * $kept, 2),
			'residualValue' => round((float)$eAsset['residualValue'] * $kept, 2),
			'economicMode' => $eAsset['economicMode'],
			'economicDuration' => $eAsset['economicDuration'],
			'fiscalMode' => $eAsset['fiscalMode'],
			'fiscalDuration' => $eAsset['fiscalDuration'],
			'isExcess' => $eAsset['isExcess'],
			'excessAmortization' => 0.0, // posé après la cession, qui reprend la part cédée du dérogatoire
			'excessRecovery' => 0.0,
			'reintegratedAmortization' => 0.0, // posé après la cession, qui réintègre la période de sortie
			'acquisitionDate' => $eAsset['acquisitionDate'],
			'startDate' => $eAsset['startDate'],
			'acquisitionVat' => $eAsset['acquisitionVat'],
			'isGrant' => $eAsset['isGrant'],
			'status' => Asset::ONGOING,
			'resumeDate' => $disposalDate,
			'economicAmortization' => 0.0, // posé après la cession, qui écrit la dotation complémentaire
			...self::getFiscalAmortizationBeforeKept($eAsset, $kept),
			'createdBy' => $eAsset['createdBy'],
		]);

		Asset::model()->beginTransaction();

			// La cession d'abord, sur le bien encore entier : sa dotation complémentaire couvre la
			// période où il n'était pas scindé, et c'est elle qui manquerait à la part conservée.
			$cOperation = self::dispose($eAsset, $input, $simulate, disposedRatio: $ratio, sale: $sale);

			// La condition de dispose() pour écrire la sortie et ce qu'elle reprend des subventions
			$isRecovered = ($eAsset->isOnBalanceSheet() and \financialYear\FinancialYearLib::getOpenFinancialYearByDate($eAsset['endedDate'])->isCashReceipts() === FALSE);

			// Le cumul du bien entier à la date de cession, dotation complémentaire comprise : c'est
			// de lui que la part conservée tire sa quote-part.
			$accumulated = self::getAmortizationAtDisposal($eAsset, $cOperation, $simulate);

			$eAssetKept['economicAmortization'] = round($accumulated * $kept, 2);

			// Ce que la cession laisse au 145 est le dérogatoire de la part conservée, qui le porte
			// désormais comme un solde repris.
			if($eAsset['isExcess']) {
				$eAssetKept['excessAmortization'] = AmortizationLib::getExcessBalance($eAsset, $simulate ? $cOperation : new \Collection());
			}

			// Ce qui sort du bilan s'enregistre à part, et la valeur d'acquisition ne bouge pas : elle
			// vaut pour tous les exercices où le bien était encore entier. C'est la lecture qui
			// tranche selon la date, dans projectPartialDisposal().
			$eAsset['disposedValue'] = round((float)$eAsset['value'] * $ratio, 2);

			$eAssetWhole = $simulate ? $eAsset : self::getById($eAsset['id']);
			$eAssetWhole['disposedValue'] = $eAsset['disposedValue'];

			$eAssetKept['reintegratedAmortization'] = self::getReintegratedKept($eAssetWhole, AmortizationLib::getReintegratedAtDisposal($eAssetWhole));

			if($simulate === FALSE) {

				self::update($eAsset, ['disposedValue']);

				// create() ne recalcule pas le cumul d'une fiche qui porte un splitFrom : celui-ci a
				// été posé plus haut à partir de ce qui a réellement été amorti.
				self::createFrom($eAssetKept, new \journal\Operation(), new Asset());

				AllocationLib::moveToKeptAsset($eAsset, $eAssetKept, $ratio, isRecovered: $isRecovered);
				AncillaryLib::copyToKeptAsset($eAsset, $eAssetKept);
				DepreciationLib::copyToKeptAsset($eAsset, $eAssetKept, $ratio);
				DepreciationLib::deleteFromDisposal($eAsset, $eAsset['endedDate']);

			}

		Asset::model()->commit();

		return $cOperation;

	}

	/**
	 * La part conservée porte une reprise, à la date de la cession, qui ferait d'elle une fiche reprise : les années
	 * d'avant le premier exercice resteraient sur son cumul repris (\taxReturn\FixedAssetLib::isReputedBefore()),
	 * alors que son bien d'origine les comptait en réputé, et la liasse ne les compterait plus nulle part. Elle garde
	 * donc sa part du cumul déclaré et la même date. Un bien qui pouvait déclarer ces années sans l'avoir fait, et dont
	 * le réputé courait déjà, lui laisse un cumul nul à sa mise en service. Ailleurs, aucune année d'avant le premier
	 * exercice n'est réputée, et la part conservée reste une fiche reprise, modifiable par l'API comme avant.
	 */
	private static function getFiscalAmortizationBeforeKept(Asset $eAsset, float $kept): array {

		if($eAsset['fiscalAmortizationBefore'] !== NULL) {
			return [
				'fiscalAmortizationBefore' => round((float)$eAsset['fiscalAmortizationBefore'] * $kept, 2),
				'reputedFrom' => $eAsset['reputedFrom'],
			];
		}

		if(
			\taxReturn\FixedAssetLib::isReputedBefore($eAsset) and
			$eAsset->acceptFiscalAmortizationBefore(\financialYear\FinancialYearLib::getFirstFinancialYear())
		) {
			return ['fiscalAmortizationBefore' => 0.0, 'reputedFrom' => $eAsset['startDate'] ?? $eAsset['acquisitionDate']];
		}

		return ['fiscalAmortizationBefore' => NULL, 'reputedFrom' => NULL];

	}

	/**
	 * Ce qui revient à la part conservée de l'excédent comptable que le bien entier a réintégré hors comptabilité et pas
	 * encore déduit à la date de la cession (`$reintegrated`, `AmortizationLib::getReintegratedAtDisposal()`) : sa
	 * quote-part, arrondie au centime. La part cédée en prend le reste, qu'elle déduit à sa sortie au cadre E de la
	 * liasse (`AmortizationLib::getRegisterRow()`), et la part conservée le sien sur la durée résiduelle de son plan.
	 * Les deux parts se lisent sur le même bien entier, que chacune borne, et leur somme le vaut au centime près. La
	 * part cédée lue sur sa propre projection, arrondie période par période, pouvait au contraire dépasser le bien
	 * entier, et la part conservée prendre un reste négatif.
	 *
	 * Aucun texte ne traite la cession partielle d'une immobilisation : la règle est déduite. La fraction de
	 * l'amortissement comptable reportée du point de vue fiscal est admise en déduction à la cession ou sur la durée
	 * résiduelle d'usage (BOI-BIC-AMT-10-40-10 § 40), et la plus-value se mesure sur les amortissements admis en
	 * déduction (BOI-BIC-PVMV-10-20 § 30). Chaque part garde donc ceux qui lui reviennent, et le total admis sur la vie
	 * des deux parts égale la base.
	 *
	 * `$eAssetWhole` est le bien entier, sorti à la date de la cession, qui porte sa valeur cédée (`disposedValue`).
	 */
	public static function getReintegratedKept(Asset $eAssetWhole, float $reintegrated): float {

		return round($reintegrated * (1 - (float)$eAssetWhole['disposedValue'] / (float)$eAssetWhole['value']), 2);

	}

	/**
	 * Le cumul d'amortissement du bien entier à la date de sa cession, dotation complémentaire de
	 * l'exercice comprise.
	 *
	 * Après une cession réelle il se relit en base, la dotation venant d'y être écrite. En simulation
	 * rien n'a été écrit : la fiche reçue porte le cumul de la base, et la dotation se retrouve dans les
	 * écritures projetées.
	 */
	private static function getAmortizationAtDisposal(Asset $eAsset, \Collection $cOperation, bool $simulate): float {

		if($simulate === FALSE) {
			return self::getById($eAsset['id'])->sumAmortizations();
		}

		// La dotation complémentaire, et celle d'un exercice d'avant que la cession dote d'abord (`amortizeBeforeDisposal()`)
		return $eAsset->sumAmortizations() + self::sumDotations($cOperation);

	}

	/** Les dotations aux amortissements d'une suite d'écritures, simulées ou non. */
	private static function sumDotations(\Collection $cOperation): float {

		// Le transfert d'une dépréciation au 28 (6871) en est une (`AmortizationLib::writeDepreciationMovements()`)
		return round($cOperation->find(fn($e) => (
			(
				\account\AccountLabelLib::isFromClass($e['accountLabel'], \account\AccountSetting::ASSETS_AMORTIZATION_CHARGE_CLASS) or
				\account\AccountLabelLib::isFromClass($e['accountLabel'], \account\AccountSetting::DEPRECIATION_TRANSFER_CHARGE_CLASS)
			) and
			$e['type'] === \journal\Operation::DEBIT
		))->sum('amount'), 2);

	}

	/**
	 * Les exercices d'avant la sortie que rien n'a encore clos : leur clôture doterait le bien après sa sortie, que
	 * la sortie aurait écrite sans cette dotation, et reprendrait la part des subventions que la cession vient de
	 * rapporter en entier sur l'exercice suivant. La dotation du bien et la reprise de ses subventions s'écrivent donc
	 * d'abord, chacune dans son exercice et comme la clôture les écrirait (CGI, art. 42 septies, 1, al. 2 et 5), et
	 * la clôture ne les refait pas (`amortizeAll()`). Les biens conservés que ces subventions financent sont repris
	 * avec elles : la reprise d'une subvention s'écrit en une fois pour l'exercice.
	 *
	 * Simulée, la reprise n'avance pas les affectations : `$advance` porte, par id de subvention, ce que la cession
	 * en déduira (`AllocationLib::writeRecoveryOnDisposal()`).
	 */
	private static function amortizeBeforeDisposal(Asset $eAsset, \financialYear\FinancialYear $eFinancialYearDisposal, bool $isAmortizable, \Collection $cAllocationPending, bool $simulate, ?array &$advance): \Collection {

		$advance = [];
		$cOperation = new \Collection();

		$cFinancialYear = \financialYear\FinancialYearLib::getAll()
			->find(fn($e) => (
				$e['endDate'] < $eFinancialYearDisposal['startDate'] and
				$e->hasClosed() === FALSE and
				$e->isCashReceipts() === FALSE
			))
			->sort(['startDate' => SORT_ASC]);

		if($cFinancialYear->empty()) {
			return $cOperation;
		}

		$eJournalCode = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD_BILAN);

		$cAllocation = AllocationLib::getByAsset($eAsset);
		$cAllocation->mergeCollection($cAllocationPending);

		foreach($cFinancialYear as $eFinancialYear) {

			if($isAmortizable and in_array($eAsset['id'], AmortizationLib::getAmortizedIds($eFinancialYear)) === FALSE) {
				$cOperation->mergeCollection(AmortizationLib::amortize($eFinancialYear, $eAsset, endDate: NULL, eJournalCode: $eJournalCode, simulate: $simulate));
			}

			foreach($cAllocation as $eAllocation) {

				$eAssetGrant = self::getById($eAllocation['grant']['id']);

				if($eAssetGrant->isAmortizable() === FALSE or AllocationLib::hasClosingRecoveryIn($eAssetGrant, $eFinancialYear)) {
					continue;
				}

				$cOperationGrant = AmortizationLib::amortizeGrant($eFinancialYear, $eAssetGrant, simulate: $simulate);
				$cOperation->mergeCollection($cOperationGrant);

				if($simulate) {

					// Lues sur les affectations en base, les quotes-parts du dernier exercice couvrent aussi celles des
					// exercices d'avant, qu'aucune n'a encore rendues
					$advance[$eAssetGrant['id']] = [
						'date' => $eFinancialYear['endDate'],
						'amount' => round(($advance[$eAssetGrant['id']]['amount'] ?? 0.0) + $cOperationGrant->find(fn($e) => (
							\account\AccountLabelLib::isFromClass($e['accountLabel'], \account\AccountSetting::INVESTMENT_GRANT_AMORTIZATION_CLASS) and
							$e['type'] === \journal\Operation::DEBIT
						))->sum('amount'), 2),
						'quoteParts' => AllocationLib::getQuoteParts($eAssetGrant, AllocationLib::getByGrant($eAssetGrant), $eFinancialYear['endDate']),
					];

				}

			}

		}

		return $cOperation;

	}

	/**
	 * $disposedRatio : la fraction du bien qui sort, 1.0 pour une cession totale.
	 *
	 * Il porte sur les écritures de SORTIE — le brut crédité, le cumul débité, la valeur nette — mais
	 * PAS sur la dotation complémentaire de l'exercice. Jusqu'à la date de cession le bien n'était pas
	 * encore scindé : sa charge d'amortissement sur cette période appartient au tout, et la part
	 * conservée en reprendra sa quote-part. Ne la proratiser aussi laisserait sans amortissement la
	 * période allant de l'ouverture de l'exercice à la cession, pour la part conservée.
	 */
	public static function dispose(Asset $eAsset, array $input, bool $simulate, float $disposedRatio = 1.0, bool $sale = FALSE): \Collection {

		$fw = new \FailWatch();

		// La date d'accord de l'assureur ne se réclame qu'à l'enregistrement, comme le taux plus bas : la sortie
		// simulée n'écrit pas l'indemnité, que la page calcule à part, et le champ s'ouvre dès qu'un montant est saisi.
		$properties = ['disposalReason', 'endedDate', 'amountSold', 'thirdParty'];

		if($simulate === FALSE) {
			$properties[] = 'indemnityDate';
		}

		$eAsset->build($properties, $input);

		$fw->validate();

		$eAsset['vatRate'] = self::getDisposalVatRate($eAsset, $input, $sale);

		// La vente se saisit plus tard depuis l'opération bancaire, mais le reversement dû à la sortie se lit sur
		// son taux : une sortie sans lui s'écrirait sans reversement, et rien ne la reprendrait ensuite.
		if(
			$simulate === FALSE and
			$eAsset['vatRate'] === NULL and
			self::isSaleTaxable($eAsset) and
			self::getDisposalProducts($eAsset)->empty() and
			self::isSaleVatRateAsked($eAsset, $eAsset['endedDate'])
		) {
			Asset::fail('vatRate.missing');
		}

		// Le taux d'un apport ou d'un retrait s'écrit avec sa pièce, ou se déclare depuis la fiche au livre des
		// recettes : aucune saisie ultérieure ne le reprendrait.
		if(
			$simulate === FALSE and
			$eAsset['vatRate'] === NULL and
			self::isSaleTaxable($eAsset) and
			self::isDisposalInKindVatRateAsked($eAsset, \financialYear\FinancialYearLib::getOpenFinancialYearByDate($eAsset['endedDate']))
		) {
			Asset::fail('vatRate.missing');
		}

		// Établi avant toute écriture, sur la fiche qui porte encore la date et le taux de la cession.
		$eAsset['vatReversal'] = NULL;

		if(self::isVatReversalDue($eAsset, $eAsset['endedDate'], $eAsset['vatRate'])) {
			self::buildVatReversal($eAsset, $input, $disposedRatio);
		}

		$fw->validate();

		$vatReversal = (float)$eAsset['vatReversal'];

		$eAsset['status'] = self::getStatusFromDisposalReason($eAsset['disposalReason']);

		// Capturé avant tout rechargement : l'étape 2 relit l'immo en base pour ses amortissements, ce
		// qui écrase les valeurs construites ici. Les extraire à la fin ne rendrait que l'état d'origine.
		$disposalValues = $eAsset->extracts(['disposalReason', 'amountSold', 'indemnityDate', 'thirdParty', 'status', 'endedDate', 'vatRate', 'vatReversal']);
		$cOperation = new \Collection();

		$eFinancialYear = \financialYear\FinancialYearLib::getOpenFinancialYearByDate($eAsset['endedDate']);
		if($eFinancialYear->empty()) {
			throw new \NotExpectedAction('Open FinancialYear has not been found according to date "'.$eAsset['endedDate'].'"');
		}

		$endDate = $eAsset['endedDate'];
		$disposalReason = $eAsset['disposalReason'];
		$isSaleOnDisposal = self::isSaleOnDisposal($eAsset, $endDate);

		// Capturée avant l'étape 2, qui relit la fiche en base et perdrait la propriété posée par la
		// page : l'affectation choisie dans le panneau n'est pas encore enregistrée.
		$cAllocationPending = $eAsset['cAllocationPending'] ?? new \Collection();

		$eJournalCodeDefault = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD);

		Asset::model()->beginTransaction();

		// Le plan d'un exercice ne suit pas les ajouts du plan générique (`AccountLib::duplicateForFinancialYear()`) :
		// les comptes d'un titre (6671, 7866) y manquent souvent, et seule la sortie réelle les y crée.
		$askAccount = fn(string $class) => ($simulate === FALSE and $eAsset->isFinancial())
			? \account\AccountLib::getOrCreateFromGeneric($class, $eFinancialYear)
			: \account\AccountLib::askByClass($class);

		// Une cession partielle les supprime plus tard, une fois leur part recopiée sur la part conservée
		// (`disposePartially()`), qui reste à l'actif.
		if($simulate === FALSE and $disposedRatio === 1.0) {
			DepreciationLib::deleteFromDisposal($eAsset, $endDate);
		}

		$isAmortizable = AmortizationLib::isAmortizable($eAsset);

		// Même règle qu'à la clôture : sans bilan, une sortie ne mouvemente ni le 21x, ni le 28x, ni
		// le 657. Elle reste enregistrée sur la fiche, et la vente s'inscrit au livre des recettes.
		if($eAsset->isOnBalanceSheet() and $eFinancialYear->isCashReceipts() === FALSE) {

			$dotationComplementaire = 0;

			$cOperationBefore = self::amortizeBeforeDisposal($eAsset, $eFinancialYear, $isAmortizable, $cAllocationPending, $simulate, $advance);

			if($isAmortizable) {

				// Étape 1 : On calcule la dotation aux amortissements
				$cOperation = AmortizationLib::amortize(
					$eFinancialYear, $eAsset, endDate: $endDate, eJournalCode: $eJournalCodeDefault, simulate: $simulate,
					cOperationPending: $simulate ? $cOperationBefore : new \Collection()
				);

				if($simulate) {
					$dotationComplementaire = self::sumDotations($cOperation);
				}

			}

			if($simulate) {
				$dotationComplementaire += self::sumDotations($cOperationBefore);
				$cOperation = $cOperationBefore->mergeCollection($cOperation);
			}

			// Étape 2 : Écriture de la sortie du bien du patrimoine
			$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_ASSETS);

			// On relit les amortissements que l'étape 1 vient d'écrire. Une simulation n'en écrit aucun.
			if($simulate === FALSE) {
				$eAsset = AssetLib::getById($eAsset['id']);
			}

			// Hors simulation la dotation complémentaire vient d'être écrite : sumAmortizations() la
			// comprend, et $dotationComplementaire reste à zéro. En simulation elle n'est que projetée,
			// et s'ajoute au cumul avant que celui-ci ne décide de la reprise ci-dessous et ne fonde la
			// valeur nette : un bien sans amortissement passé n'aurait sinon aucune reprise à l'aperçu.
			// La somme se proratise en une fois, comme à la validation, pour que l'aperçu tombe au
			// centime sur ce qu'elle écrit ; le reste revient à la part conservée.
			$accumulatedAmortizationsValue = round(($eAsset->sumAmortizations() + $dotationComplementaire) * $disposedRatio, 2);

			// 2.a) amortissement au débit
			if($isAmortizable and $accumulatedAmortizationsValue !== 0.0) {

				$values = AmortizationLib::getAmortizationOperationValues($eFinancialYear, $eAsset, $endDate, $accumulatedAmortizationsValue, $eJournalCodeDefault);
				$values['hash'] = $hash;
				$values['type'] = \journal\Operation::DEBIT;

				if($simulate) {
					$cOperation->append(new \journal\Operation($values));
				} else {
					\journal\OperationLib::createFromValues($values, eAsset: $eAsset, assetMode: \journal\OperationAsset::DISPOSAL);
				}

			}

			// 2.b) VNC au débit
			// Sur la valeur entière, et non sur la base amortissable : la valeur résiduelle n'a jamais été
			// amortie, elle fait donc partie de ce qui sort du bilan
			$netAccountingValue = round((float)$eAsset['value'] * $disposedRatio - $accumulatedAmortizationsValue, 2);

			if($netAccountingValue !== 0.0) {
				$netValueClass = $eAsset->getDisposalNetValueClass();
				$eAccountVNC = $askAccount($netValueClass);
				$values = [
					'accountNumber' => $netValueClass,
					'accountLabel' => \account\AccountLabelLib::pad($netValueClass),
					'document' => new AssetUi()->getTranslation($disposalReason),
					'date' => $endDate,
					'paymentDate' => NULL, // OD : pas de règlement
					'description' => new AssetUi()->getTranslation($netValueClass).' '.$eAsset['description'],
					'amount' => $netAccountingValue,
					'type' => \journal\Operation::DEBIT,
					'financialYear' => $eFinancialYear['id'],
					'hash' => $hash,
					'journalCode' => $eAccountVNC['journalCode']['id'] ?? $eJournalCodeDefault['id'],
				];

				if($simulate) {
					$cOperation->append(new \journal\Operation($values));
				} else {
					\journal\OperationLib::createFromValues($values, eAsset: $eAsset, assetMode: \journal\OperationAsset::DISPOSAL);
				}

			}

			// 2.c) sortie de l'immo
			$values = [
				'accountNumber' => $eAsset['accountNumber'],
				'accountLabel' => $eAsset['accountLabel'],
				'document' => new AssetUi()->getTranslation($disposalReason),
				'date' => $endDate,
				'paymentDate' => NULL, // OD : pas de règlement
				'description' => new AssetUi()->getTranslation('asset').' '.$eAsset['description'],
				'amount' => round((float)$eAsset['value'] * $disposedRatio, 2),
				'type' => \journal\OperationElement::CREDIT,
				'financialYear' => $eFinancialYear['id'],
				'hash' => $hash,
				'journalCode' => $eAsset['account?']()->fetch()['journalCode']['id'] ?? $eJournalCodeDefault['id'],
			];
			if($simulate) {
				$cOperation->append(new \journal\Operation($values));
			} else {
				\journal\OperationLib::createFromValues($values, eAsset: $eAsset, assetMode: \journal\OperationAsset::DISPOSAL);
			}

			// 2.d) reversement de la TVA déduite sur un immeuble vendu sans TVA
			$cOperationVatReversal = self::writeVatReversal($eAsset, $eFinancialYear, $hash, $endDate, $vatReversal, $simulate);

			if($simulate) {
				$cOperation->mergeCollection($cOperationVatReversal);
			}

			// La sortie d'un bien subventionné solde les subventions qui le financent : leur part non
			// encore reprise est rapportée au résultat sur l'exercice de cession.
			$cOperationGrant = AllocationLib::writeRecoveryOnDisposal(
				$eAsset, $eFinancialYear, $endDate, $disposedRatio, $simulate, $cAllocationPending, $advance
			);

			if($simulate) {
				$cOperation->mergeCollection($cOperationGrant);
			}

			// Si dérogatoire : faire une reprise des dotations
			if($eAsset['isExcess']) {

				$cOperationExcess = AmortizationLib::recoverExcess(
					$eFinancialYear, $eAsset, $endDate, $simulate, $disposedRatio,
					$simulate ? $cOperation : new \Collection()
				);

				if($simulate) {
					$cOperation->mergeCollection($cOperationExcess);
				}
			}

			// Étape 3. Reprise des éventuelles dépréciations, celles des clôtures d'avant la sortie seules
			// (`DepreciationLib::deleteFromDisposal()`), que la simulation lit sans rien supprimer. La
			// collection de la fiche suffit : la sortie réelle l'a relue à l'étape 2, après la
			// suppression, et la simulation ne supprime ni n'écrit aucun mouvement.
			$eAsset->expects(['cDepreciation']);

			$cDepreciation = $eAsset['cDepreciation']->find(fn($e) => $e['date'] < $endDate);

			if($cDepreciation->notEmpty()) {

				// Le solde du 29 par nature : les dotations moins les reprises déjà passées. Sommer les
				// montants sans distinguer le sens reprendrait à la sortie ce qui a déjà été repris.
				// Seule la part cédée de ce solde devient sans objet (PCG art. 1212-29, CGI art. 39, 1, 5°) :
				// le reste suit la part conservée, à qui `DepreciationLib::copyToKeptAsset()` le reporte.
				$depreciationBalance = fn(string $type) => round(
					$cDepreciation->find(fn($e) => $e['type'] === $type and $e['way'] === Depreciation::DOTATION)->sum(fn($e) => DepreciationLib::getDisposedShare($e, $disposedRatio))
					- $cDepreciation->find(fn($e) => $e['type'] === $type and $e['way'] === Depreciation::RECOVERY)->sum(fn($e) => DepreciationLib::getDisposedShare($e, $disposedRatio)),
					2
				);

				$depreciationExceptionalAmount = $depreciationBalance(Depreciation::EXCEPTIONAL);
				$depreciationNormalAmount = $depreciationBalance(Depreciation::NORMAL);

				// Les transferts au 28 et les reprises annuelles de la part non déductible ont déjà soldé une part du 29,
				// période de sortie comprise, que l'étape 1 vient d'écrire ou de simuler : la sortie ne reprend que le
				// reste. Ces mouvements ne disent pas leur nature ; ils se retranchent des deux au prorata.
				$eAssetPlan = clone $eAsset;
				$eAssetPlan['cDepreciation'] = $cDepreciation;
				$eAssetPlan['endedDate'] = $endDate;
				$planMovements = DepreciationLib::sumPlanMovements($eAssetPlan, $endDate);
				$moved = round(($planMovements['transfer'] + $planMovements['release']) * $disposedRatio, 2);
				$gross = round($depreciationExceptionalAmount + $depreciationNormalAmount, 2);

				if($moved > 0.0 and $gross > 0.0) {

					$remaining = max(0.0, round($gross - $moved, 2));
					$depreciationExceptionalAmount = round($depreciationExceptionalAmount * $remaining / $gross, 2);
					$depreciationNormalAmount = round($remaining - $depreciationExceptionalAmount, 2);

				}
				$accountLabelDepreciation = DepreciationLib::getAccountLabel($eAsset);

				foreach([Depreciation::NORMAL => $depreciationNormalAmount, Depreciation::EXCEPTIONAL => $depreciationExceptionalAmount] as $type => $amount) {

					if($amount <= 0.0) {
						continue;
					}

					$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_ASSETS);

					$class = DepreciationLib::getRecoveryClass($eAsset, $type);
					$eAccountRecovery = $askAccount($class);

					if($eAsset->isFinancial()) {
						$recoveryTranslation = 'recovery-depreciation-financial';
					} else if($type === Depreciation::EXCEPTIONAL) {
						$recoveryTranslation = 'recovery-depreciation-exceptional';
					} else {
						$recoveryTranslation = 'recovery-depreciation-asset';
					}
					$eAccountAssetDepreciation = \account\AccountLib::askByClass(mb_substr($accountLabelDepreciation, 0, 3));

					// Débiter le compte 29
					$values = [
						'accountNumber' => $eAccountAssetDepreciation['class'],
						'accountLabel' => $accountLabelDepreciation,
						'document' => new AssetUi()->getTranslation($disposalReason),
						'date' => $endDate,
						'paymentDate' => NULL, // OD : pas de règlement
						'description' => new AssetUi()->getTranslation($eAsset->isFinancial() ? 'depreciation-financial' : 'depreciation-asset').' '.$eAsset['description'],
						'amount' => $amount,
						'type' => \journal\OperationElement::DEBIT,
						'financialYear' => $eFinancialYear['id'],
						'hash' => $hash,
						'journalCode' => $eAccountAssetDepreciation['journalCode']['id'] ?? $eJournalCodeDefault['id'],
					];

					if($simulate) {
						$cOperation->append(new \journal\Operation($values));
					} else {
						\journal\OperationLib::createFromValues($values, eAsset: $eAsset, assetMode: \journal\OperationAsset::AMORTIZATION);
					}

					// Créditer le compte 7816, 7876 ou 7866
					$values = [
						'accountNumber' => $class,
						'accountLabel' => \account\AccountLabelLib::pad($class),
						'document' => new AssetUi()->getTranslation($disposalReason),
						'date' => $endDate,
						'paymentDate' => NULL, // OD : pas de règlement
						'description' => new AssetUi()->getTranslation($recoveryTranslation).' '.$eAsset['description'],
						'amount' => $amount,
						'type' => \journal\OperationElement::CREDIT,
						'financialYear' => $eFinancialYear['id'],
						'hash' => $hash,
						'journalCode' => $eAccountRecovery['journalCode']['id'] ?? $eJournalCodeDefault['id'],
					];

					if($simulate) {
						$cOperation->append(new \journal\Operation($values));
					} else {
						\journal\OperationLib::createFromValues($values, eAsset: $eAsset, assetMode: \journal\OperationAsset::AMORTIZATION);
					}

				}

				if(
					$simulate === FALSE and
					($depreciationNormalAmount > 0 or $depreciationExceptionalAmount > 0)
				) {

					Depreciation::model()
						->whereAsset($eAsset)
						->update(['recoverDate' => new \Sql('NOW()')]);

				}

			}

		}

		// Le prix d'un titre dont la sortie n'écrit pas la vente se saisit ensuite, depuis l'opération bancaire ou
		// au livre journal, sur un 7671 que l'utilisateur doit trouver dans le plan. Une coopérative a jusqu'à cinq ans pour rembourser les parts
		// d'un associé sorti (article R523-5 du code rural et de la pêche maritime, 6°) : le compte se crée dans
		// chaque exercice ouvert qui couvre la sortie ou la suit, et un exercice ouvert plus tard l'hérite par
		// `AccountLib::duplicateForFinancialYear()`. Un exercice clos ne reçoit plus d'écriture.
		if(
			$simulate === FALSE and
			$eAsset->isFinancial() and
			$disposalReason === Asset::SALE and
			($isSaleOnDisposal === FALSE or $sale === FALSE)
		) {

			$cFinancialYearOpen = \financialYear\FinancialYearLib::getOpenFinancialYears()
				->find(fn(\financialYear\FinancialYear $e) => $e['endDate'] >= $endDate);

			foreach($cFinancialYearOpen as $eFinancialYearOpen) {
				\account\AccountLib::getOrCreateFromGeneric(\account\AccountSetting::PRODUCT_FINANCIAL_ASSET_VALUE_CLASS, $eFinancialYearOpen);
			}

		}

		// Étape 4 : Mise à jour de l'immobilisation
		if($simulate === FALSE) {

			Asset::model()->update(
				$eAsset,
				$disposalValues + ['updatedAt' => new \Sql('NOW()')]
			);

		}
		Asset::model()->commit();

		return $cOperation;
	}

	/**
	 * Le reversement de la TVA antérieurement déduite, dans la pièce de sortie : 6352 au débit, 44552 au
	 * crédit, rattachés à la fiche en sortie. C'est par ce rattachement que la ligne 0600 des déclarations le
	 * lit (`vat\RawLib::vatReversal()`).
	 *
	 * Le montant est celui que l'appelant a établi, prorata d'une cession partielle compris : ce service ne
	 * décide pas si un reversement est dû. En simulation, il rend les lignes sans les écrire, pour que
	 * l'aperçu montre ce que la cession écrira.
	 */
	public static function writeVatReversal(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear, string $hash, string $date, float $amount, bool $simulate): \Collection {

		$cOperation = new \Collection();

		$amount = round($amount, 2);

		if($amount === 0.0) {
			return $cOperation;
		}

		$eJournalCodeDefault = \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD);

		$accounts = [];

		// Les deux comptes avant toute ligne : un refus sur le second laisserait la charge seule. Le plan
		// de chaque exercice les a reçus par la reprise de migration/2026-10-13-comptabilite-comptes-44552-6352.md.
		foreach([
			\account\AccountSetting::CHARGE_TURNOVER_UNRECUPERABLE_ACCOUNT_CLASS => \journal\Operation::DEBIT,
			\account\AccountSetting::VAT_DEDUCTED_TO_REVERSE_CLASS => \journal\Operation::CREDIT,
		] as $class => $type) {

			$eAccount = \account\AccountLib::askByClass((string)$class, $eFinancialYear);

			if($eAccount->empty()) {
				throw new \NotExpectedAction('Account '.$class.' is missing from the plan of financial year #'.$eFinancialYear['id']);
			}

			$accounts[] = [$eAccount, $type];

		}

		foreach($accounts as [$eAccount, $type]) {

			$values = [
				'accountNumber' => $eAccount['class'],
				'accountLabel' => \account\AccountLabelLib::pad($eAccount['class']),
				'document' => new AssetUi()->getTranslation('vat-reversal'),
				'date' => $date,
				'paymentDate' => NULL, // OD : pas de règlement
				'description' => new AssetUi()->getTranslation('vat-reversal').' '.$eAsset['description'],
				'amount' => $amount,
				'type' => $type,
				'financialYear' => $eFinancialYear['id'],
				'hash' => $hash,
				'journalCode' => $eAccount['journalCode']['id'] ?? $eJournalCodeDefault['id'],
			];

			if($simulate) {
				$cOperation->append(new \journal\Operation($values));
			} else {
				$cOperation->append(\journal\OperationLib::createFromValues($values, eAsset: $eAsset, assetMode: \journal\OperationAsset::DISPOSAL));
			}

		}

		return $cOperation;

	}

	public static function getAmortizableBase(Asset $eAsset, string $type): float {

		if($type === 'economic') {
			return round($eAsset['value'] - $eAsset['residualValue'], 2);
		} else {
			return $eAsset['value'];
		}

	}

	public static function getCurrentAmortization(Asset $eAsset, \financialYear\FinancialYear $eFinancialYear): float {

		$table = AmortizationLib::computeTable($eAsset);

		foreach($table as $period) {

			if($period['financialYear']['startDate'] > $eFinancialYear['startDate']) {
				continue;
			}

			if($period['financialYear']['startDate'] === $eFinancialYear['startDate']) {

				return $period['amortizationValue'];

			}
		}

		return 0.0;

	}

}
?>
