<?php
namespace taxReturn;

class DepositLib extends DepositCrud {

	// Une photo des formats 1 à 3, déposée quand la liasse vivait dans overview, nomme les classes de ce
	// paquet : elle se lit sous les noms d'aujourd'hui, et ne se réécrit pas
	const PHOTO_CLASSES_OVERVIEW = [
		'overview\\TaxReturnAssociate' => Associate::class,
		'overview\\TaxReturnDeposit' => Deposit::class,
		'overview\\TaxReturnEntry' => Entry::class,
		'overview\\TaxReturnSubsidiary' => Subsidiary::class,
	];

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['depositedOn'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['depositedOn'];
	}

	/**
	 * Le formulaire d'un dépôt se lit sans décoder sa photo (Deposit::getForm()).
	 */
	private static function getFormSelection(): array {
		return ['form' => new \Sql('JSON_UNQUOTE(JSON_EXTRACT(photo, \'$.form\'))')];
	}

	/**
	 * La liasse en vigueur de l'exercice : le dernier dépôt qui n'a pas été remis au brouillon.
	 */
	private static function getCurrentWith(\financialYear\FinancialYear $eFinancialYear, array $properties): Deposit {

		return Deposit::model()
			->select($properties + self::getFormSelection())
			->whereFinancialYear($eFinancialYear)
			->whereWithdrawnAt(NULL)
			->sort(['id' => SORT_DESC])
			->get();

	}

	public static function getCurrent(\financialYear\FinancialYear $eFinancialYear): Deposit {
		return self::getCurrentWith($eFinancialYear, ['id', 'financialYear', 'depositedOn', 'withdrawnAt', 'createdAt']);
	}

	/**
	 * La photo de la liasse en vigueur de l'exercice quand elle est de ce formulaire, NULL sinon.
	 */
	public static function getCurrentPhoto(\financialYear\FinancialYear $eFinancialYear, string $form): ?array {

		$eDeposit = self::getCurrentWith($eFinancialYear, ['id', 'photo']);

		if(
			$eDeposit->empty() or
			$eDeposit->getForm() !== $form
		) {
			return NULL;
		}

		return self::getFromPhoto($eDeposit);

	}

	/**
	 * Les fiches d'immobilisation que la liasse en vigueur de l'exercice porte avec un montant dans ses cessions, par
	 * leur id. Le cadre E du 2139-Bis laisse vides les colonnes d'une cession à classer, le cadre III du 2033-C et le
	 * 2152 n'ont que des colonnes, et le 2152 range la cession de la 2139 sous `disposal` (FixedAsset2143Lib::computeDisposals()).
	 */
	public static function getDepositedAssets(\financialYear\FinancialYear $eFinancialYear): array {

		$eDeposit = self::getCurrentWith($eFinancialYear, ['id', 'photo']);

		if($eDeposit->empty()) {
			return [];
		}

		$taxReturnData = self::getFromPhoto($eDeposit)['taxReturnData'];

		$disposals = match($eDeposit->getForm()) {
			TaxReturnLib::FORM_2139 => array_filter($taxReturnData['disposals'], fn(array $disposal) => (
				($disposal['price'] !== NULL and $disposal['price'] > 0) or
				($disposal['isClassified'] and array_filter($disposal['cases']) !== [])
			)),
			TaxReturnLib::FORM_2065_2033 => array_filter($taxReturnData['fixedAssets2033']['disposals']['disposals'], fn(array $disposal) => array_filter($disposal['cases']) !== []),
			TaxReturnLib::FORM_2143 => array_map(
				fn(array $row) => $row['disposal'],
				array_filter($taxReturnData['disposals']['disposals'], fn(array $row) => array_filter($row['cases']) !== [])
			),
		};

		return array_column(array_filter($disposals, fn(array $disposal) => $disposal['type'] === 'asset'), 'asset');

	}

	/**
	 * Les dépôts de l'exercice dans ce formulaire, du plus récent au plus ancien : un écran ne liste ni n'ouvre la
	 * liasse d'un autre formulaire, déposée avant un changement d'impôt puis revenue au brouillon (CL-08).
	 */
	public static function getByFinancialYear(\financialYear\FinancialYear $eFinancialYear, string $form): \Collection {

		$cDeposit = Deposit::model()
			->select(['id', 'financialYear', 'depositedOn', 'withdrawnAt', 'createdAt'] + self::getFormSelection())
			->whereFinancialYear($eFinancialYear)
			->sort(['id' => SORT_DESC])
			->getCollection(index: 'id')
			->find(fn(Deposit $eDeposit) => $eDeposit->getForm() === $form);

		$eDepositNext = new Deposit();

		foreach($cDeposit as $eDeposit) {

			$eDeposit['eDepositNext'] = $eDepositNext;
			$eDeposit['isRectification'] = TRUE;

			$eDepositNext = $eDeposit;

		}

		if($eDepositNext->notEmpty()) {
			$eDepositNext['isRectification'] = FALSE;
		}

		return $cDeposit;

	}

	public static function getByIdForFinancialYear(int $id, \financialYear\FinancialYear $eFinancialYear): Deposit {

		return Deposit::model()
			->select(Deposit::getSelection() + self::getFormSelection())
			->whereId($id)
			->whereFinancialYear($eFinancialYear)
			->get();

	}

	public static function create(Deposit $e): void {

		$eStructure = \structure\Structure::getConnected();
		$eFinancialYear = $e['financialYear'];

		Deposit::model()->beginTransaction();

			// Le verrou ne fait que mettre en file deux envois simultanés : la liasse calculée après lui est
			// celle que voit la transaction, et c'est elle qui décide du refus
			\financialYear\FinancialYear::model()
				->whereId($eFinancialYear['id'])
				->getForUpdate();

			$photo = self::getPhoto($eStructure, $eFinancialYear, $e['form']);
			$refusal = self::getRefusal($eFinancialYear, $photo['taxReturnData']['controls'], $e['isConfirmed']);

			if($refusal !== NULL) {

				Deposit::model()->rollBack();

				throw new \FailAction('taxReturn\Deposit::'.$refusal);

			}

			$e['photo'] = self::encodePhoto($photo, $e['form']);

			parent::create($e);

		Deposit::model()->commit();

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_TAX_RETURN_DEPOSIT, $e);

	}

	public static function getRefusal(\financialYear\FinancialYear $eFinancialYear, array $controls, bool $isConfirmed): ?string {

		if(self::getCurrent($eFinancialYear)->notEmpty()) {
			return 'deposited';
		}

		$levels = array_column($controls, 'level');

		if(in_array(ControlLib::BLOCKING, $levels, TRUE)) {
			return 'blocking';
		}

		if(
			in_array(ControlLib::ALERT, $levels, TRUE) and
			$isConfirmed === FALSE
		) {
			return 'confirm';
		}

		return NULL;

	}

	public static function update(Deposit $e, array $properties): void {

		$old = Deposit::model()
			->select('depositedOn')
			->whereId($e['id'])
			->getValue('depositedOn');

		$e['updatedAt'] = new \Sql('NOW()');
		$e['updatedBy'] = \user\ConnectionLib::getOnline();

		parent::update($e, array_merge($properties, ['updatedAt', 'updatedBy']));

		if($old !== $e['depositedOn']) {

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_TAX_RETURN_DEPOSIT_DATE, [
				'deposit' => $e,
				'old' => $old,
			]);

		}

	}

	/**
	 * Une liasse qui attend la réponse des impôts ne revient pas au brouillon. L'exercice se verrouille avant ses envois,
	 * dans l'ordre de la relève des comptes rendus, pour qu'un envoi validé pendant l'attente du verrou se voie.
	 */
	public static function withdraw(Deposit $e): void {

		$e->expects(['financialYear']);

		Deposit::model()->beginTransaction();

		try {

			\financialYear\FinancialYear::model()
				->whereId($e['financialYear']['id'])
				->getForUpdate();

			if(\company\TeletransmissionLib::hasTaxReturnPending($e['financialYear'], TRUE)) {
				throw new \FailAction('taxReturn\Deposit::withdraw.pending');
			}

			$e['withdrawnAt'] = new \Sql('NOW()');
			$e['updatedAt'] = new \Sql('NOW()');
			$e['updatedBy'] = \user\ConnectionLib::getOnline();

			parent::update($e, ['withdrawnAt', 'updatedAt', 'updatedBy']);

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_TAX_RETURN_DRAFT, $e);

			Deposit::model()->commit();

		} catch(\Throwable $exception) {

			Deposit::model()->rollBack();

			throw $exception;

		}

	}

	/**
	 * Le dépôt que l'envoi de la liasse de l'écran écrirait, et l'état des envois de l'exercice (R-117 à R-121), posés
	 * à côté du dépôt en vigueur (`\company\TeletransmissionLib::fillTaxReturnTransmissions()`). Hors de Pilotage et pour
	 * un formulaire qui ne part pas en EDI, aucun envoi ne se lit ni ne se propose (R-01).
	 */
	public static function getSend(\financialYear\FinancialYear $eFinancialYear, ?string $form, Deposit $eDepositCurrent): Deposit {

		$e = new Deposit([
			'financialYear' => $eFinancialYear,
			'form' => $form,
			'eDepositCurrent' => $eDepositCurrent,
		]);

		if(
			\company\TeletransmissionLib::isOpen() and
			in_array($form, TaxReturnLib::FORMS_EDI, TRUE)
		) {
			\company\TeletransmissionLib::fillTaxReturnTransmissions($e);
		} else {
			$e->merge(\company\TeletransmissionLib::getTaxReturnTransmissionsEmpty());
		}

		return $e;

	}

	/**
	 * L'identité de la structure à l'annuaire, que la liasse transmet (`\structure\StructureLib::getTaxReturnIdentity()`).
	 * La page d'envoi la lit à chaque affichage et l'envoi la relit, quand l'annuaire peut mettre jusqu'à cinq secondes à
	 * répondre : elle se garde dix minutes par SIREN, donnée publique qui ne dépend d'aucune structure connectée. Une
	 * absence de réponse se garde aussi, enveloppée pour se distinguer d'une clé absente : c'est l'annuaire injoignable
	 * qu'elle épargne à chaque affichage, et l'envoi part sur l'identité que la page a contrôlée.
	 *
	 * @return array|null NULL sans SIREN, ou si l'annuaire ne la rend pas
	 */
	public static function getIdentity(\structure\Structure $eStructure): ?array {

		$siren = $eStructure->siren();

		if($siren === NULL) {
			return NULL;
		}

		return \Cache::redis()->query('tax-return-identity-'.$siren, fn() => ['identity' => \structure\StructureLib::getTaxReturnIdentity($siren)], 600)['identity'];

	}

	/**
	 * Le compte rendu accepté d'une liasse date son dépôt : la liasse en vigueur prend la date des impôts (R-120). Il
	 * arrive par la relève, sans personne de connecté : l'auteur de la dernière modification reste celui du dépôt, et le
	 * journal est du système.
	 */
	public static function updateFromReport(\financialYear\FinancialYear $eFinancialYear, string $depositedAt): void {

		$e = self::getCurrent($eFinancialYear);

		if($e->empty()) {
			return;
		}

		$old = $e['depositedOn'];
		$depositedOn = substr($depositedAt, 0, 10);

		if($old === $depositedOn) {
			return;
		}

		$e['depositedOn'] = $depositedOn;
		$e['updatedAt'] = new \Sql('NOW()');

		parent::update($e, ['depositedOn', 'updatedAt']);

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_TAX_RETURN_DEPOSIT_DATE, [
			'deposit' => $e,
			'old' => $old,
			'level' => \securing\Log::SYSTEM,
		]);

	}

	/**
	 * La liasse telle qu'elle s'affiche, dans le formulaire de l'écran (TaxReturnLib::getScreenForm()).
	 */
	public static function getPhoto(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $form): array {

		$hasVat = \structure\ConfigurationLib::getConfigurationForDate($eStructure, 'hasVat', $eFinancialYear['startDate']);

		if($form === TaxReturnLib::FORM_2065_2033) {
			return self::getPhoto2033($eStructure, $eFinancialYear, $hasVat);
		}

		$ancillary = TaxReturnLib::getAncillary($eFinancialYear, \overview\ThresholdLib::getArticle75($eStructure, $eFinancialYear));

		if($form === TaxReturnLib::FORM_2143) {
			return self::getPhoto2143($eStructure, $eFinancialYear, $hasVat, $ancillary);
		}

		$taxReturnData = TaxReturnLib::getData($eStructure, $eFinancialYear, $hasVat, $ancillary);

		$descriptions = TaxReturnLib::getSheetDescriptions($eFinancialYear, $taxReturnData);

		// Soldes, détail par compte et calculs du compte de l'exploitant et du changement de régime ne servent qu'au détail d'une case ou
		// d'une ligne, qu'une liasse déposée n'ouvre plus
		unset($taxReturnData['balances'], $taxReturnData['taxReturn']['accounts'], $taxReturnData['result']['accounts'], $taxReturnData['operatorDebit'], $taxReturnData['entryReceivables'], $taxReturnData['microGrants'], $taxReturnData['grantsLeft']);

		$eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

		return [
			'taxReturnData' => $taxReturnData,
			'accounts' => $taxReturnData['declaration']['isCompany'] ? AssociateLib::getAccountsByThirdParty($eStructure, $eFinancialYear) : [],
			'descriptions' => $descriptions,
			'months' => TaxReturnLib::getMonths($eFinancialYear),
			'monthsPrevious' => $eFinancialYearPrevious->notEmpty() ? TaxReturnLib::getMonths($eFinancialYearPrevious) : NULL,
			'versionGap' => TaxReturnLib::getVersionGap($eFinancialYear, TaxReturnLib::FORM_2139),
		];

	}

	/**
	 * La photo d'une 2033 ne garde pas les durées, que les dates de l'exercice, figées au dépôt, suffisent à dire, et la
	 * 2033 n'a pas de compte de l'exploitant. Ses soldes et le détail par compte ne servent, comme à la 2139, qu'au
	 * détail d'une case.
	 */
	private static function getPhoto2033(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, bool $hasVat): array {

		$taxReturnData = TaxReturnLib::getData2033($eStructure, $eFinancialYear, $hasVat);

		$descriptions = TaxReturnLib::getForm2033Descriptions($eFinancialYear, $taxReturnData);

		unset($taxReturnData['balances'], $taxReturnData['taxReturn']['accounts']);

		return [
			'taxReturnData' => $taxReturnData,
			'descriptions' => $descriptions,
			'versionGap' => TaxReturnLib::getVersionGap($eFinancialYear, TaxReturnLib::FORM_2065_2033),
		];

	}

	/**
	 * La 2143 n'a pas de compte de l'exploitant. Ses soldes et le détail par compte ne servent, comme à la 2139, qu'au
	 * détail d'une case. Elle garde la naissance de ses associés, que l'EDI transmet (Form2143_2026Lib::EDI_BIRTH_KEYS) :
	 * une photo antérieure au format 3 la porte vide, et l'envoi ne la lit pas.
	 */
	private static function getPhoto2143(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, bool $hasVat, array $ancillary): array {

		$taxReturnData = TaxReturnLib::getData2143($eStructure, $eFinancialYear, $hasVat, $ancillary);

		$descriptions = TaxReturnLib::getForm2143Descriptions($eFinancialYear, $taxReturnData);

		// Les calculs du changement de régime nomment les tiers, et ne servent qu'au détail d'une ligne
		unset($taxReturnData['balances'], $taxReturnData['taxReturn']['accounts'], $taxReturnData['entryReceivables'], $taxReturnData['microGrants'], $taxReturnData['grantsLeft']);

		$eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

		return [
			'taxReturnData' => $taxReturnData,
			'accounts' => $taxReturnData['declaration']['isCompany'] ? AssociateLib::getAccountsByThirdParty($eStructure, $eFinancialYear) : [],
			'descriptions' => $descriptions,
			'months' => TaxReturnLib::getMonths($eFinancialYear),
			'monthsPrevious' => $eFinancialYearPrevious->notEmpty() ? TaxReturnLib::getMonths($eFinancialYearPrevious) : NULL,
			'versionGap' => TaxReturnLib::getVersionGap($eFinancialYear, TaxReturnLib::FORM_2143),
		];

	}

	private static function renamePhotoKeys(array $values, array $keys): array {

		return array_combine(
			array_map(fn($key) => $keys[$key] ?? $key, array_keys($values)),
			$values
		);

	}

	public static function getFromPhoto(Deposit $e): array {

		$photo = self::decode(json_decode($e['photo']['values'], TRUE, flags: JSON_THROW_ON_ERROR));

		return match($e->getForm()) {
			TaxReturnLib::FORM_2139 => self::getFromPhoto2139($e, $photo),
			TaxReturnLib::FORM_2065_2033, TaxReturnLib::FORM_2143 => self::getFromPhotoToFill($e, $photo),
		};

	}

	/**
	 * La structure que l'en-tête du PDF nomme, avec le SIRET de sa période : sur une liasse déposée, le nom et le SIRET
	 * que sa photo a figés au dépôt, pour qu'un changement de la structure depuis ne réécrive pas une liasse partie ;
	 * sinon la personne que la liasse déclare (FinancialYearLib::getDeclarant()). La structure reçue n'est pas
	 * modifiée.
	 */
	public static function getHeaderStructure(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, Deposit $eDepositShown): \structure\Structure {

		if($eDepositShown->empty()) {
			return \financialYear\FinancialYearLib::getDeclarant($eStructure, $eFinancialYear);
		}

		$identity = self::getFromPhoto($eDepositShown)['taxReturnData']['identity'];

		$eStructureHeader = clone $eStructure;
		$eStructureHeader['legalName'] = $identity['name'];
		$eStructureHeader['siret'] = $identity['siret'];

		return $eStructureHeader;

	}

	/**
	 * Seules les cases à renseigner de la 2033 et de la 2143 se saisissent : les lignes du cadre C et les provisions
	 * de la 2033 suivent l'écran, qui ne les ouvre pas sur une liasse déposée.
	 */
	private static function getFromPhotoToFill(Deposit $e, array $photo): array {

		// 2033 jusqu'au format 4, 2143 au format 1 : le cadre A n'avait pas d'ancienne adresse, la liasse déposée n'en
		// déclarait aucune
		$isOldAddressMissing = match($e->getForm()) {
			TaxReturnLib::FORM_2065_2033 => ($e['photo']['version'] < 5),
			TaxReturnLib::FORM_2143 => ($e['photo']['version'] < 2),
		};

		if($isOldAddressMissing) {

			$photo['taxReturnData']['identity'] += ['oldAddress' => NULL, 'oldAddressParts' => NULL];

			// La 2065 n'entre dans la photo de la 2033 qu'au format 4 : avant, la liasse n'a pas de cadre A où la poser
			if($e->getForm() === TaxReturnLib::FORM_2065_2033) {
				if($e['photo']['version'] === 4) {
					$photo['taxReturnData']['form2065']['cases'] += [Form2065_2026Lib::OLD_ADDRESS => Form2065_2026Lib::getOldAddressCase(NULL)];
				}
			} else {
				$photo['taxReturnData']['declaration']['cases'] += [Form2143_2026Lib::DECLARATION_OLD_ADDRESS => Declaration2143Lib::getOldAddressCase(NULL)];
			}

		}

		// 2143 jusqu'au format 3 : une dotation à la provision de l'article 73 A ne levait aucune alerte de minoration, et
		// son plafond n'était pas minoré
		if($e->getForm() === TaxReturnLib::FORM_2143 and $e['photo']['version'] < 4) {
			$photo = self::getPhotoCowsUnreduced($photo);
		}

		foreach($photo['taxReturnData']['toFill'] as $code => $case) {
			$photo['taxReturnData']['toFill'][$code]['isToFill'] = FALSE;
		}

		return $photo;

	}

	/**
	 * Une photo d'avant la minoration de la provision de l'article 73 A (ProvisionLib::getCowsGaps()) : aucune
	 * alerte de minoration, et un plafond que rien ne minorait, dans l'écart comme dans le contrôle qui le dit.
	 */
	private static function getPhotoCowsUnreduced(array $photo): array {

		$photo['taxReturnData']['gaps']['cowsReduction'] = [];

		$unreduced = fn(array $gap) => $gap + ['reducedCeiling' => $gap['ceiling'], 'reduction' => 0, 'year' => NULL];

		if($photo['taxReturnData']['gaps']['cowsCeiling'] !== []) {
			$photo['taxReturnData']['gaps']['cowsCeiling'] = $unreduced($photo['taxReturnData']['gaps']['cowsCeiling']);
		}

		foreach($photo['taxReturnData']['controls'] as $key => $control) {
			if($control['code'] === 'cowsCeiling') {
				$photo['taxReturnData']['controls'][$key]['gap'] = $unreduced($control['gap']);
			}
		}

		return $photo;

	}

	private static function getFromPhoto2139(Deposit $e, array $photo): array {

		// Formats 1 à 3 : les associés et les filiales portaient le nom de leur module dans overview, jusque
		// dans la liste des associés du capital. Les clés gardent leur place, que la photo réencodée compare.
		if($e['photo']['version'] < 4) {

			$photo['taxReturnData'] = self::renamePhotoKeys($photo['taxReturnData'], [
				'cTaxReturnAssociate' => 'cAssociate',
				'cTaxReturnSubsidiary' => 'cSubsidiary',
			]);

			$photo['taxReturnData']['capital'] = self::renamePhotoKeys($photo['taxReturnData']['capital'], [
				'cTaxReturnAssociateListed' => 'cAssociateListed',
			]);

		}

		// Format 1 : la fiche d'un associé ne portait pas encore son abattement jeunes agriculteurs, et la
		// liasse déposée n'en retirait donc aucun de sa part
		if($e['photo']['version'] === 1) {

			foreach($photo['taxReturnData']['cAssociate'] as $eAssociate) {
				$eAssociate['youngFarmerAllowance'] = NULL;
			}

		}

		// Formats 1 et 2 : ni amortissements différés sur une cession, ni ligne de la provision de
		// l'article 73 A, ni case d'assujettissement à la TVA, ni lignes de HM, qui reprenait HL seule
		if($e['photo']['version'] < 3) {

			foreach($photo['taxReturnData']['disposals'] as $key => $disposal) {
				if($disposal['type'] === 'asset') {
					$photo['taxReturnData']['disposals'][$key]['deferred'] = 0.0;
				}
			}

			$photo['taxReturnData']['provisions'] = ProvisionLib::withCows($photo['taxReturnData']['provisions'], []);
			$photo['taxReturnData']['gaps'] += ['cows' => [], 'cowsCeiling' => []];

			$photo['taxReturnData']['result']['cases'] += ResultLib::getEntries([ResultLib::VAT_LIABILITY], []);
			$photo['taxReturnData']['result']['lines'][ResultLib::SOCIAL_ADDITIONS] = [];

		}

		// Formats 1 à 4 : FM n'avait qu'une piste, celle de 6413, les seuils du cadre G étaient ceux du seul
		// millésime connu, et seul HL se comparait à sa ligne, sous l'écart `deduction` que `parts` a remplacé
		if($e['photo']['version'] < 5) {

			$hint = $photo['taxReturnData']['result']['hint'];
			unset($photo['taxReturnData']['result']['hint']);

			$photo['taxReturnData']['result']['hints'] = ($hint === NULL) ? [] : [['account' => '6413'] + $hint];

			// FS et FT ne se vidaient pas l'une l'autre (Y7) : le résultat signé se lit dans leur calcul
			$fs = $photo['taxReturnData']['result']['cases']['FS']['computed'];
			$ft = $photo['taxReturnData']['result']['cases']['FT']['computed'];

			$photo['taxReturnData']['result']['fiscal'] = ($fs === NULL and $ft === NULL) ? NULL : (int)$fs - (int)$ft;

			$photo['taxReturnData']['declaration']['generalExpensesThresholds'] = DeclarationLib::getGeneralExpensesThresholds(
				TaxReturnLib::getYear($photo['taxReturnData']['identity']['endDate'])
			);

			$deduction = $photo['taxReturnData']['gaps']['deduction'];
			unset($photo['taxReturnData']['gaps']['deduction']);

			$parts = ($deduction === []) ? [] : ['HL' => ['value' => $deduction['HL'], 'line' => 'FR', 'lineValue' => $deduction['FR']]];

			$photo['taxReturnData']['gaps'] += ['parts' => $parts, 'compensationCredit' => [], 'areas' => []];

			foreach($photo['taxReturnData']['controls'] as $key => $control) {

				if($control['code'] === 'deduction') {
					$photo['taxReturnData']['controls'][$key]['code'] = 'parts';
					$photo['taxReturnData']['controls'][$key]['gap'] = $parts['HL'];
				} else if(
					$control['code'] === 'totals' and
					ResultLib::getOpposite($control['case']) !== NULL
				) {
					$fiscal = $photo['taxReturnData']['result']['fiscal'];
					$photo['taxReturnData']['controls'][$key]['gap']['fiscal'] = $fiscal;
					$photo['taxReturnData']['controls'][$key]['amount'] = ResultLib::getResultGap($control['case'], (int)$control['gap']['value'], $fiscal);
				}

			}

		}

		// Formats 1 à 5 : les plus-values taxées selon les règles des particuliers n'avaient qu'une case, leur
		// montant (e8), et le cadre C que le nom du prestataire et celui du conseil (e5). La liasse déposée ne
		// portait ni la déduction ni le net des premières, ni les autres coordonnées, ni la case de création ou de
		// cessation en cours d'année avec son motif et sa date (Y18), qui restent vides
		if($e['photo']['version'] < 6) {
			$photo['taxReturnData']['declaration']['cases'] += DeclarationLib::getAbsentCases([
				DeclarationLib::INDIVIDUAL_DEDUCTION, DeclarationLib::INDIVIDUAL_NET,
				...array_diff(DeclarationLib::CONTACTS, [DeclarationLib::PROVIDER, DeclarationLib::ADVISER]),
				DeclarationLib::PERIOD, DeclarationLib::CESSATION, DeclarationLib::CESSATION_DATE,
			]);
			$photo['taxReturnData']['declaration']['hidden'] = [DeclarationLib::CESSATION, DeclarationLib::CESSATION_DATE];
		}

		// Formats 1 à 5 : la fiche d'un associé ne portait pas ses intérêts statutaires (Y15), que la liasse
		// déposée ne comptait donc dans aucune part, et le reste à répartir se recalculait à l'affichage
		if($e['photo']['version'] < 6) {

			foreach($photo['taxReturnData']['cAssociate'] as $eAssociate) {
				$eAssociate['interest'] = NULL;
			}

			$bases = $photo['taxReturnData']['shares']['bases'];

			$photo['taxReturnData']['shares']['bases']['interests'] = 0;
			$photo['taxReturnData']['shares']['bases']['remainder'] = ($bases[ShareLib::RESULT] === NULL) ? NULL : $bases[ShareLib::RESULT] + $bases['allowances'] - $bases['compensations'];

		}

		// Formats 1 à 5 : le capital versé d'une société n'avait pas de case (Y17), il reste vide
		if(
			$e['photo']['version'] < 6 and
			$photo['taxReturnData']['declaration']['isCompany']
		) {
			$photo['taxReturnData']['toFill'] += ResultLib::getPrecomputedEntries([TaxReturnLib::PAID_CAPITAL => NULL], []);
		}

		// Formats 1 à 6 : le contrôle d'un calcul changé ne disait pas si sa case est un montant, ce que seul
		// son montant laissait voir, et un calcul vide aujourd'hui y montrait 0 € au lieu de rien (Y8)
		if($e['photo']['version'] < 7) {

			foreach($photo['taxReturnData']['controls'] as $key => $control) {

				if($control['code'] === 'changed') {

					$photo['taxReturnData']['controls'][$key]['gap']['isAmount'] = ($control['amount'] !== NULL);

					if($control['gap']['to'] === NULL) {
						$photo['taxReturnData']['controls'][$key]['amount'] = NULL;
					}

				}

			}

		}

		// Formats 1 à 7 : un bilan déséquilibré ne portait pas les comptes hors de toute case qui l'expliquent,
		// laissés à l'alerte `unclassified`
		if($e['photo']['version'] < 8) {

			if($photo['taxReturnData']['gaps']['balance'] !== []) {
				$photo['taxReturnData']['gaps']['balance']['accounts'] = [];
			}

			foreach($photo['taxReturnData']['controls'] as $key => $control) {

				if(in_array($control['code'], ['balance', 'balanceRounding'], TRUE)) {
					$photo['taxReturnData']['controls'][$key]['gap']['accounts'] = [];
				}

			}

		}

		// Formats 1 à 8 : le seuil du cadre G se comparait à la case arrondie, dont le calcul tient lieu de solde, et
		// les voyages et missions qui le passent avec les réceptions ne levaient aucune alerte
		if($e['photo']['version'] < 9) {

			foreach(array_keys(DeclarationLib::GENERAL_EXPENSES) as $code) {
				$photo['taxReturnData']['declaration']['generalExpenses'][$code] = (float)$photo['taxReturnData']['declaration']['cases'][$code]['computed'];
			}

			$photo['taxReturnData']['declaration']['travelExpenses'] = 0.0;
			$photo['taxReturnData']['declaration']['isGeneralExpensesEntered'] = (
				$photo['taxReturnData']['declaration']['cases'][DeclarationLib::GIFTS]['isManual'] or
				$photo['taxReturnData']['declaration']['cases'][DeclarationLib::RECEPTIONS]['isManual']
			);
			$photo['taxReturnData']['gaps']['travelExpenses'] = [];

		}

		// Formats 1 à 9 : une cession mise en service au réel après un achat au micro ne levait aucune alerte
		if($e['photo']['version'] < 10) {
			$photo['taxReturnData']['gaps']['disposalStartReal'] = [];
		}

		// Formats 1 à 10 : une cession avec un prix et sans date d'acquisition ni de mise en service ne levait aucun bloquant
		if($e['photo']['version'] < 11) {
			$photo['taxReturnData']['gaps']['undated'] = 0;
		}

		// Formats 1 à 11 : un sinistre portait son indemnité à la date de sa sortie, quelle que soit la date d'accord
		if($e['photo']['version'] < 12) {

			$photo['taxReturnData']['gaps']['disposalIndemnityDeposited'] = [];

			foreach($photo['taxReturnData']['disposals'] as $key => $disposal) {
				if($disposal['type'] === 'asset') {
					$photo['taxReturnData']['disposals'][$key] += ['lossDate' => NULL, 'isIndemnityDeposited' => FALSE];
				}
			}

		}

		// Formats 1 à 12 : la liasse comptait toute l'activité annexe, qu'elle ne savait pas déclarer à part
		if($e['photo']['version'] < 13) {

			$photo['taxReturnData']['ancillary'] = ['state' => TaxReturnLib::ANCILLARY_NONE, 'isChosen' => FALSE, 'balances' => []];
			$photo['taxReturnData']['taxReturn']['amounts'][TaxReturnLib::ANCILLARY_RESULT] = 0.0;
			$photo['taxReturnData']['taxReturn']['cases'][TaxReturnLib::ANCILLARY_RESULT] = 0;

		}

		// Formats 1 à 13 : l'écart d'un « dont » ne disait pas s'il se lit en euros, et la 2139 n'en a aucun qui compte
		// un effectif
		if($e['photo']['version'] < 14) {

			foreach($photo['taxReturnData']['gaps']['parts'] as $code => $gap) {
				$photo['taxReturnData']['gaps']['parts'][$code]['isAmount'] = TRUE;
			}

			foreach($photo['taxReturnData']['controls'] as $key => $control) {
				if($control['code'] === 'parts') {
					$photo['taxReturnData']['controls'][$key]['gap']['isAmount'] = TRUE;
				}
			}

		}

		// Formats 1 à 14 : une dotation à la provision de l'article 73 A ne levait aucune alerte de minoration, et son
		// plafond n'était pas minoré
		if($e['photo']['version'] < 15) {
			$photo = self::getPhotoCowsUnreduced($photo);
		}

		// Une liasse déposée ne se saisit plus, aucune case n'y reste à renseigner

		foreach(['result', 'declaration'] as $part) {

			foreach($photo['taxReturnData'][$part]['cases'] as $code => $case) {
				$photo['taxReturnData'][$part]['cases'][$code]['isToFill'] = FALSE;
			}

		}

		foreach($photo['taxReturnData']['toFill'] as $code => $case) {
			$photo['taxReturnData']['toFill'][$code]['isToFill'] = FALSE;
		}

		foreach($photo['taxReturnData']['shares']['associates'] as $associate => $cases) {

			foreach($cases as $code => $case) {
				$photo['taxReturnData']['shares']['associates'][$associate][$code]['isToFill'] = FALSE;
			}

		}

		$photo['taxReturnData']['shares']['resultColumns'] = ShareLib::getResultColumns($photo['taxReturnData']['shares']);

		return $photo;

	}

	public static function encodePhoto(array $photo, string $form): array {

		// Le type json de MySQL range les clés d'un objet par longueur puis par ordre alphabétique, et la
		// liasse lit ses associés, ses lignes et ses comptes dans l'ordre du calcul : elle est gardée en chaîne
		return [
			'form' => $form,
			'version' => TaxReturnLib::getPhotoVersion($form),
			'values' => json_encode(self::encode($photo), JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR),
		];

	}

	// Le type json du cadriciel relit des tableaux : éléments et collections y entrent avec leur classe
	private static function encode(mixed $value): mixed {

		if($value instanceof \Element) {

			return [
				'@element' => get_class($value),
				'values' => self::encode($value->getArrayCopy()),
			];

		} else if($value instanceof \Collection) {

			// Collection::getArrayCopy() rend ses éléments en tableaux, qui perdraient leur classe
			$items = [];

			foreach($value as $key => $item) {
				$items[$key] = self::encode($item);
			}

			return [
				'@collection' => $items,
			];

		} else if(is_array($value)) {
			return array_map(fn($item) => self::encode($item), $value);
		} else if(is_object($value)) {
			throw new \Exception('Unable to store '.get_class($value).' in a tax return photo');
		} else {
			return $value;
		}

	}

	private static function decode(mixed $value): mixed {

		if(is_array($value) === FALSE) {
			return $value;
		}

		if(array_key_exists('@element', $value)) {
			$class = self::PHOTO_CLASSES_OVERVIEW[$value['@element']] ?? $value['@element'];

			return new $class(self::decode($value['values']));
		}

		if(array_key_exists('@collection', $value)) {
			return new \Collection(self::decode($value['@collection']));
		}

		return array_map(fn($item) => self::decode($item), $value);

	}

}
?>
