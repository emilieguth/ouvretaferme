<?php
namespace financialYear;
class FinancialYearLib extends FinancialYearCrud {

	// L'identité de la personne qui tient l'exercice, figée en bloc (prepareIdentity()) : les noms de la structure, et celui de ses réglages pour vatNumber
	const IDENTITY = ['legalName', 'siret', 'vatNumber', 'legalStreet1', 'legalStreet2', 'legalPostcode', 'legalCity', 'legalCountry', 'legalEmail'];

	private static array $cOpenFinancialYearByStructure = [];
	private static array $cAllByStructure = [];
	private static array $eLastByStructure = [];

	public static function getPropertiesCreate(?string $origin = NULL): array {

		$properties = [
			'taxSystem', 'incomeTax', 'startDate', 'endDate', 'legalCategory', 'gaecFormat', 'associates',
			'accountingMode', 'accountingType', 'plan',
		];

		if($origin === 'onboarding') {
			$properties = array_values(array_diff($properties, ['incomeTax', 'gaecFormat', 'associates']));
		}

		return $properties;

	}

	/**
	 * Le régime du bénéfice agricole que la moyenne des encaissements donne à l'exercice qui suit le dernier, quand il
	 * diffère de celui que le formulaire recopie du voisin (CGI, art. 69 I) : le réel simplifié de plein droit au-dessus
	 * du seuil du micro-BA, le micro-BA en dessous, où le réel ne reste que sur option (BOI-BA-REG-10-10 § 15). La
	 * mesure est celle de la carte du micro-BA (`ThresholdLib::measureMicroBa()`), qui juge l'année de clôture sur les
	 * trois années civiles d'avant.
	 *
	 * Rien n'est proposé :
	 * - après un livre des recettes, dont la sortie vers le réel suppose un bilan d'entrée que le produit ne dresse pas ;
	 * - à l'impôt sur les sociétés, qui n'a pas de micro-BA ;
	 * - sur un exercice décalé : le micro s'applique par année civile, l'entrée au réel se fait au 1er janvier et la
	 *   sortie au 31 décembre (BOI-BA-REG-30 § 140) ;
	 * - sur un exercice recréé avant le dernier, dont le régime a déjà été déclaré.
	 *
	 * Le passage au réel au-dessus du seuil vaut pour toute forme juridique au micro-BA (art. 69 I). Le retour au
	 * micro-BA n'est proposé qu'à ceux que le réel n'oblige pas d'office : les sociétés à activité agricole créées
	 * depuis 1997 y sont soumises (CGI, art. 69 D, premier alinéa), et le produit ne connaît pas leur date de
	 * création. Échappent à cette règle :
	 * - l'entrepreneur individuel, qui n'est pas une société ;
	 * - le GAEC dont tous les associés participent effectivement et régulièrement à son activité (art. 71, auquel 69 D
	 *   renvoie). Le produit ne connaît pas cette participation, et la forme totale ou partielle du GAEC n'en dit rien :
	 *   la proposition est faite à tout GAEC (décidé le 2026-11-13) ;
	 * - l'EARL dont l'associé unique est une personne physique qui la dirige (art. 69 D, second alinéa). Le produit ne
	 *   connaît que le nombre d'associés exploitants : la proposition est faite à l'EARL qui en déclare un seul, et la
	 *   phrase qui la porte dit la condition (décidé le 2026-11-13).
	 * Une autre société au réel n'a rien à se voir proposer.
	 *
	 * Une proposition se dit, elle ne se coche pas : le régime recopié est retiré et le choix reste à faire par un
	 * geste (décidé le 2026-11-08, taxSystem.required). Sans proposition, le régime du voisin reste prérempli.
	 */
	public static function proposeTaxSystem(\structure\Structure $eStructure, FinancialYear $e, FinancialYear $eFinancialYearNeighbour): void {

		$e['taxSystemProposal'] = NULL;

		if(
			$eFinancialYearNeighbour->empty() or
			$eFinancialYearNeighbour->isCashReceipts() or
			$eFinancialYearNeighbour->is(self::getLastFinancialYear()) === FALSE or
			$e['startDate'] <= $eFinancialYearNeighbour['endDate'] or
			in_array($e['taxSystem'], [FinancialYear::MICRO_BA, FinancialYear::BA_REEL_SIMPLIFIE, FinancialYear::BA_REEL_NORMAL], TRUE) === FALSE or
			$e->isCorporateTax() or
			// Une société que 69 D soumet au réel (ci-dessus)
			($e['taxSystem'] !== FinancialYear::MICRO_BA and ($e->isIndividual() or $e->isGaec() or ($e->isEarl() and $e['associates'] === 1)) === FALSE) or
			$e->isCivilYear() === FALSE
		) {
			return;
		}

		$threshold = \overview\ThresholdLib::measureMicroBa($eStructure, $e);

		// Une année lue sur ses exercices sans aucune recette écrite est manquante plutôt que de compter pour zéro
		// (décidé le 2026-11-07) : c'est en général une année qu'on n'a pas encore saisie, et sa moyenne proposerait le
		// micro-BA sur un chiffre faux. Rien n'est alors proposé. Une année d'avant le début de l'activité compte
		// toujours pour zéro (B6-A40).
		$yearsEmpty = array_filter($threshold['years'], fn(int $year) => (
			in_array($year, $threshold['missing'], TRUE) === FALSE and
			in_array($year, $threshold['before'], TRUE) === FALSE and
			in_array($year, $threshold['entered'], TRUE) === FALSE and
			$threshold['receipts'][$year] === 0.0
		));

		if($yearsEmpty !== []) {

			// Une année saisie à la main compte par sa saisie, même couverte par un exercice vide, et n'est jamais dite
			// manquante (décidé le 2026-11-08) : la carte, elle, lit l'exercice qui couvre l'année (`getMicroBaYears()`)
			$cIncome = \financialYear\IncomeLib::getByYears($yearsEmpty);
			$receiptsByYear = $threshold['receipts'];

			foreach($yearsEmpty as $year) {

				if($cIncome->offsetExists($year) and $cIncome[$year]->offsetExists(\financialYear\Income::AGRICULTURAL)) {
					$receiptsByYear[$year] = $cIncome[$year][\financialYear\Income::AGRICULTURAL]['amountExcludingVat'];
					$threshold['entered'][] = $year;
				} else {
					$threshold['missing'][] = $year;
				}

			}

			// La mesure se refait sur ces années, depuis l'état de départ de toute carte (`getAncillaryThreshold()`)
			$threshold = \overview\ThresholdLib::buildMicroBaLines([
				'lines' => [],
				'state' => \overview\ThresholdLib::UNDER,
				'consequence' => NULL,
				'associatesMissing' => FALSE,
			] + $threshold, $receiptsByYear, $e);

		}

		if($threshold['state'] === \overview\ThresholdLib::OVER and $e['taxSystem'] === FinancialYear::MICRO_BA) {
			$taxSystem = FinancialYear::BA_REEL_SIMPLIFIE;
		} else if(
			$threshold['state'] === \overview\ThresholdLib::UNDER and
			$e['taxSystem'] !== FinancialYear::MICRO_BA
		) {
			$taxSystem = FinancialYear::MICRO_BA;
		} else {
			return;
		}

		$e['taxSystem'] = NULL;
		// Le choix de l'impôt suit celui du régime, qui reste à faire : `proposeIncomeTax()` ne propose rien sans régime
		$e['incomeTax'] = NULL;

		$e['taxSystemProposal'] = [
			'taxSystem' => $taxSystem,
			'threshold' => $threshold,
			// La dernière année lue n'est pas finie : sa moyenne n'est connue qu'à ce jour
			'isProvisional' => (\Clock::date() <= \journal\IncomeBookLib::getEndDate(max($threshold['years']))),
		];

	}

	// La valeur proposée n'est écrite qu'à l'enregistrement du formulaire, jamais à l'affichage
	public static function proposeIncomeTax(FinancialYear $e): void {

		$e->add([
			'taxSystem' => NULL,
			'incomeTax' => NULL,
		]);

		$e['isTaxReturnOpen'] = FinancialYear::isTaxReturnOpen();
		$e['isIncomeTaxProposed'] = FALSE;

		if(
			$e['taxSystem'] === NULL or
			$e->isMicro() or
			$e['incomeTax'] !== NULL
		) {
			return;
		}

		$e['incomeTax'] = $e->getIncomeTaxProposed();
		$e['isIncomeTaxProposed'] = TRUE;

	}

	public static function getPropertiesUpdate(?string $origin = NULL): \Closure {
		return function(FinancialYear $e) use ($origin) {

			if($e->isClosed()) {
				return ['incomeTax', 'gaecFormat', 'associates'];
			}

			// taxSystem reste construit même avec des écritures, où il se fige (taxSystem.operations) : retiré de la
			// liste comme la tenue, il serait ignoré en silence par l'API au lieu d'y être refusé par son nom.
			$properties = [
				'taxSystem',  // taxSystem toujours avant incomeTax, accountingMode et accountingType
				'incomeTax', 'legalCategory', 'gaecFormat', 'associates',
			];

			// Une écriture déjà enregistrée l'a été sous un mode de tenue donné, et rien ne la
			// reprendrait : basculer du plan comptable au livre des recettes, ou l'inverse, changerait
			// la nature de ce qui est déjà saisi. Le type suit le mode (accountingType.cashReceipts
			// se cale dessus), les deux se figent donc ensemble. Le plan de même : ses comptes sont
			// remplacés par ceux du nouveau plan, et une écriture citerait un compte disparu.
			//
			// Sortir ces propriétés de la liste suffit à fermer la porte, POST forgé compris :
			// ce qui n'est pas ici n'est jamais construit. La page grise les champs de son côté.
			if(($e['nOperation'] ?? \journal\OperationLib::countByFinancialYear($e)) === 0) {

				// Les dates passent avant tout le reste : les contrôles des propriétés suivantes lisent
				// la période (vatSystem.abolished, isWithinCivilYear()). Elles se construisent toujours
				// ensemble, endDate.after compare l'une à l'autre.
				if($origin !== 'api' and FinancialYearLib::getDatesLock($e) === NULL) {
					array_unshift($properties, 'startDate', 'endDate');
				}

				$properties[] = 'accountingMode'; // accountingMode toujours avant accountingType
				$properties[] = 'accountingType';

				// Changer de plan remplace tout le plan de comptes et les trames livrées : l'API ne
				// l'expose pas, et un PUT qui ne l'envoie pas le laisse en place.
				if($origin !== 'api') {
					$properties[] = 'plan';
				}

			}

			return $properties;

		};
	}

	/**
	 * Ce qui empêche de changer les dates d'un exercice, NULL quand elles sont libres.
	 *
	 * Tout ce qui est rattaché à l'exercice a été produit pour sa période : une déclaration de TVA
	 * déposée, une dotation aux amortissements calculée au prorata, un import FEC dont les écritures
	 * vont être réparties sur ses bornes, une pièce de clôture. Déplacer les bornes laisserait ces
	 * éléments décrire une autre période que la sienne, sans que rien ne les recalcule. Un brouillon
	 * de déclaration de TVA ne fige rien : il ne porte que des valeurs recalculées, et
	 * update() le supprime avec le changement de dates.
	 */
	public static function getDatesLock(FinancialYear $e): ?string {

		if(($e['nOperation'] ?? \journal\OperationLib::countByFinancialYear($e)) > 0) {
			return FinancialYear::DATES_LOCK_OPERATION;
		}

		if($e->isCashReceipts() and $e->isWithinCivilYear()) {
			return FinancialYear::DATES_LOCK_CASH_RECEIPTS;
		}

		if($e['closeDate'] !== NULL) {
			return FinancialYear::DATES_LOCK_CLOSING;
		}

		if(
			$e['vatOptionDate'] !== NULL or
			\vat\Declaration::model()
				->whereFinancialYear($e)
				->whereStatus('!=', \vat\Declaration::DRAFT)
				->exists()
		) {
			return FinancialYear::DATES_LOCK_VAT;
		}

		if(
			\asset\Amortization::model()->whereFinancialYear($e)->exists() or
			\asset\Depreciation::model()->whereFinancialYear($e)->exists() or
			\asset\Revision::model()->whereFinancialYear($e)->exists()
		) {
			return FinancialYear::DATES_LOCK_ASSET;
		}

		if(
			Import::model()
				->whereFinancialYear($e)
				->whereStatus('IN', [Import::CREATED, Import::WAITING, Import::IN_PROGRESS, Import::FEEDBACK_REQUESTED, Import::FEEDBACK_TO_TREAT])
				->exists()
		) {
			return FinancialYear::DATES_LOCK_IMPORT;
		}

		if(
			Archive::model()->whereFinancialYear($e)->exists() or
			Check::model()->whereFinancialYear($e)->exists() or
			File::model()->whereFinancialYear($e)->exists() or
			Inventory::model()->whereFinancialYear($e)->exists() or
			Reconciliation::model()->whereFinancialYear($e)->exists() or
			ResultAllocation::model()->whereFinancialYear($e)->exists() or
			\journal\Deferral::model()->whereFinancialYear($e)->exists() or
			\taxReturn\Deposit::model()->whereFinancialYear($e)->exists() or
			\taxReturn\Entry::model()->whereFinancialYear($e)->exists()
		) {
			return FinancialYear::DATES_LOCK_CLOSING;
		}

		return NULL;

	}

	/**
	 * L'exercice attend-il encore son bilan d'ouverture ?
	 *
	 * Vrai quand l'exercice précédent est clôturé mais que ses soldes n'ont pas été repris. Le
	 * prédicat sert aux écrans qui rendent des écritures immuables : la numérotation ne se défait
	 * pas, et les à-nouveaux, toujours datés du premier jour de l'exercice (`OpeningLib`), sont
	 * insérés sans numéro. Numéroter avant d'ouvrir leur donne donc les numéros les plus élevés de
	 * l'exercice alors qu'ils en ouvrent la chronologie.
	 *
	 * Les deux autres cas ne doivent rien déclencher, et c'est délibéré. Sans exercice précédent, il
	 * n'y a rien à reprendre, ce qu'`acceptCloseView()` traite déjà comme normal. Avec un précédent
	 * non clôturé, `acceptOpen()` refuse l'ouverture : avertir désignerait un geste que l'utilisateur
	 * ne peut pas faire.
	 */
	public static function isWaitingOpeningBalance(FinancialYear $eFinancialYear): bool {

		if($eFinancialYear->isCashReceipts() or $eFinancialYear->hasOpeningBalance()) {
			return FALSE;
		}

		$eFinancialYearPrevious = self::getPreviousFinancialYear($eFinancialYear);

		return ($eFinancialYearPrevious->notEmpty() and $eFinancialYearPrevious->isClosed());

	}

	public static function getPreviousFinancialYear(FinancialYear $eFinancialYear): FinancialYear {

		return FinancialYear::model()
			->select(FinancialYear::getSelection())
			->whereEndDate('=', date('Y-m-d', strtotime($eFinancialYear['startDate'].' - 1 day')))
			->get();

	}

	/**
	 * L'exercice et ceux qui le précèdent, du plus ancien au plus récent : un cumul jusqu'à la clôture se lit sur les
	 * écritures qu'ils portent, et non sur leurs dates, qu'une écriture peut dépasser.
	 */
	public static function getAllUntil(FinancialYear $eFinancialYear): \Collection {

		return self::getAll()
			->find(fn(FinancialYear $e) => $e['startDate'] <= $eFinancialYear['startDate'])
			->sort(['startDate' => SORT_ASC]);

	}

	/**
	 * Les exercices qui précèdent l'exercice sans interruption tant que chacun répond à la condition, du plus récent au
	 * plus ancien : la suite s'arrête au premier exercice refusé, au premier trou entre deux exercices, ou au premier
	 * exercice connu.
	 *
	 * @param \Closure(FinancialYear): bool $accept
	 */
	public static function getPreviousContiguous(FinancialYear $eFinancialYear, \Closure $accept): \Collection {

		$cFinancialYear = new \Collection();
		$cFinancialYearAll = self::getAll();

		// Chaque exercice se cherche par sa date de fin, sans suivre l'ordre de getAll() : la collection est partagée,
		// et un appelant qui la trie la trie pour tous (`Collection::sort()` trie sur place)
		while(TRUE) {

			$endDate = date('Y-m-d', strtotime($eFinancialYear['startDate'].' - 1 day'));
			$eFinancialYear = $cFinancialYearAll->find(fn(FinancialYear $e) => $e['endDate'] === $endDate, limit: 1, default: new FinancialYear());

			if($eFinancialYear->empty() or $accept($eFinancialYear) === FALSE) {
				return $cFinancialYear;
			}

			$cFinancialYear->append($eFinancialYear);

		}

	}

	public static function getComparison(FinancialYear $eFinancialYear, ?int $comparison): FinancialYear {

		if($comparison === NULL) {
			return self::getPreviousFinancialYear($eFinancialYear);
		}

		if($comparison === 0 or $comparison === $eFinancialYear['id']) {
			return new FinancialYear();
		}

		return self::getById($comparison);

	}

	/**
	 * Pose sur l'exercice ce dont l'écran a besoin pour décider s'il propose d'en changer le régime
	 * de TVA : assertUpdateVat() les exige, et la carte comme le menu les lisent.
	 *
	 * Deux écrans les posent, sur deux exercices différents — celui de la période affichée pour la
	 * déclaration, l'exercice sélectionné pour la synthèse : la liste vit ici plutôt que recopiée
	 * dans chacun.
	 */
	public static function prepareForVatSettings(\structure\Structure $eStructure, FinancialYear $e): FinancialYear {

		if($e->empty()) {
			return $e;
		}

		// Les déposées se lisent par les dates de l'exercice et non par leur rattachement : un trimestre
		// civil à cheval, déposé depuis l'exercice précédent, tombe aussi dans celui-ci.
		$cDeclaration = \vat\DeclarationLib::getDeclaredBetween($e['startDate'], $e['endDate']);

		$cFinancialYear = self::getAll();

		$vatSettingsUncut = \vat\VatLib::getVatSettingsUncut($eStructure, $e, $cFinancialYear, $cDeclaration);

		$e['hasVat'] = self::getHasVatByFinancialYear($eStructure, $e);
		$e['hasDeclared'] = $cDeclaration->notEmpty();
		$e['vatFrequenciesUncut'] = $vatSettingsUncut['frequencies'];
		$e['vatOptionsFinancialYearUncut'] = $vatSettingsUncut['options'];
		$e['cDeclarationDraft'] = \vat\DeclarationLib::getDraftsByFinancialYear($e);

		// Une déclaration rouverte qui compte des factures déduites avant leur règlement garde la fréquence qui l'a faite,
		// comme elle ne se réinitialise pas (vat\Declaration::acceptReset()) : ses traces sont celles de sa période
		$e['eDeclarationVatReopened'] = \vat\DeclarationPurchaseLib::getReopenedBetween($e['startDate'], $e['endDate']);
		$e['vatFrequencyLocked'] = $e['eDeclarationVatReopened']->empty() ? NULL : $e['vatFrequency'];

		// L'exercice contigu qui précède, pour le refus de l'option après un trimestriel
		$e['eFinancialYearPrevious'] = $cFinancialYear->find(fn($eFinancialYear) => $eFinancialYear['endDate'] === date('Y-m-d', strtotime($e['startDate'].' - 1 day')), limit: 1, clone: FALSE, default: new FinancialYear());

		// Les années dont la récapitulative se pose sur cet exercice, et sinon l'exercice qui porte la sienne
		$e['vatOptionDateWindows'] = \vat\VatLib::getVatOptionDateWindows($cFinancialYear, $e);
		$e['eFinancialYearVatGoverning'] = ($e['vatOptionDateWindows'] === [])
			? \vat\VatLib::getFinancialYearContaining($cFinancialYear, mb_substr($e['startDate'], 0, 4).'-01-01')
			: new FinancialYear();

		return $e;

	}

	/**
	 * Pose sur l'exercice le régime de TVA et la fréquence à proposer, sans rien écrire.
	 *
	 * C'est la proposition que le panneau affiche et que l'utilisateur confirme ou corrige : un
	 * exercice naît sans ces deux valeurs, elles ne se recopient pas d'un exercice à l'autre dans
	 * son dos. Elle part de l'exercice précédent ; sans lui, le régime proposé est le premier que le
	 * régime fiscal permet, sans fréquence.
	 *
	 * Le régime simplifié disparaît pour les exercices ouverts après VatSetting::SIMPLIFIED_END : la
	 * proposition bascule alors au réel normal trimestriel, et vatSystemPrevious garde le régime
	 * écarté, que le panneau nomme dans sa note.
	 */
	public static function prepareVatForNext(FinancialYear $e, FinancialYear $eFinancialYearPrevious = new FinancialYear()): void {

		$e->expects(['vatFrequenciesUncut', 'vatOptionsFinancialYearUncut']);

		$hasPrevious = $eFinancialYearPrevious->notEmpty();

		$e['vatSystemPrevious'] = $hasPrevious ? $eFinancialYearPrevious['vatSystem'] : NULL;

		if($e->hasVatSettings()) {
			return;
		}

		// Un exercice dont seule l'option manque garde le régime et la fréquence qu'il a déjà confirmés
		if($e['vatSystem'] !== NULL and $e['vatFrequency'] !== NULL) {
			$e['vatOptionFinancialYear'] = self::getVatOptionFinancialYearProposed($e, $eFinancialYearPrevious);
			return;
		}

		$vatFrequency = $hasPrevious ? $eFinancialYearPrevious['vatFrequency'] : NULL;
		$vatSystem = $hasPrevious ? $eFinancialYearPrevious['vatSystem'] : NULL;

		// Le régime de l'exercice précédent ne se propose que si le régime d'imposition de celui-ci l'admet : après
		// la correction d'un réel agricole en réel général, le simplifié agricole n'est plus qu'une option fermée
		if($vatSystem !== NULL and in_array($vatSystem, FinancialYear::getVatSystems($e['taxSystem']), TRUE) === FALSE) {
			$vatSystem = NULL;
		}

		$vatSystem ??= FinancialYear::getVatSystemProposed($e['taxSystem'], $vatFrequency);

		if($vatSystem === FinancialYear::REEL_SIMPLIFIE and FinancialYear::acceptsSimplifiedVat($e['startDate']) === FALSE) {
			$vatSystem = FinancialYear::REEL_NORMAL;
			$vatFrequency = FinancialYear::QUARTERLY;
		}

		// Une fréquence héritée peut ne rien vouloir dire sous le régime proposé — un exercice annuel
		// au réel simplifié devenu réel normal en 2027, par exemple. Mieux vaut ne rien préselectionner
		// que de préselectionner ce que le formulaire refusera.
		if(in_array($vatFrequency, FinancialYear::getVatFrequencies($vatSystem), TRUE) === FALSE) {
			$vatFrequency = NULL;
		}

		// Une fréquence qu'une déclaration déposée découperait (étape `covered`) n'est pas cochée : le
		// panneau la montre fermée, et c'est à la personne de choisir parmi celles qui restent.
		if($vatFrequency !== NULL and in_array($vatFrequency, $e['vatFrequenciesUncut'], TRUE) === FALSE) {
			$vatFrequency = NULL;
		}

		$e['vatSystem'] = $vatSystem;
		$e['vatFrequency'] = $vatFrequency;
		$e['vatOptionFinancialYear'] = self::getVatOptionFinancialYearProposed($e, $eFinancialYearPrevious);

	}

	/**
	 * L'option à cocher : celle de l'exercice précédent, une option durant jusqu'à sa renonciation
	 * (BOI-TVA-SECT-80-30-60-20 § 140, 150), sinon l'année civile, défaut légal (§ 30). Jamais une option
	 * que le panneau refuse : rien n'est coché plutôt que « Exercice comptable » à la place de la personne.
	 */
	private static function getVatOptionFinancialYearProposed(FinancialYear $e, FinancialYear $eFinancialYearPrevious): ?bool {

		if($e['vatSystem'] === NULL or $e['vatFrequency'] === NULL or $e->isVatOptionFinancialYearAsked() === FALSE) {
			return NULL;
		}

		$vatOptionFinancialYear = ($eFinancialYearPrevious->notEmpty() and $eFinancialYearPrevious->isVatOptionFinancialYearAsked())
			? ($eFinancialYearPrevious->getVatOptionFinancialYear() ?? FALSE)
			: FALSE;

		if(
			in_array($vatOptionFinancialYear, $e['vatOptionsFinancialYearUncut'], TRUE) === FALSE or
			($vatOptionFinancialYear === TRUE and $e->isVatOptionFinancialYearPossibleAfterPrevious() === FALSE)
		) {
			return in_array(FALSE, $e['vatOptionsFinancialYearUncut'], TRUE) ? FALSE : NULL;
		}

		return $vatOptionFinancialYear;

	}

	/**
	 * Les exercices antérieurs qui ne sont pas clôturés, du plus récent au plus ancien.
	 *
	 * Un exercice ne se clôture pas avant ceux qui le précèdent : son bilan d'ouverture reprend
	 * leur bilan de clôture, et une clôture restée ouverte peut encore changer ce qu'il a repris.
	 * Lu sur getAll(), déjà mémoïsé, plutôt que par une requête de plus.
	 */
	public static function getPreviousNotClosed(FinancialYear $eFinancialYear): \Collection {

		return self::getAll()->find(fn($e) => (
			$e['endDate'] < $eFinancialYear['startDate']
			and $e['status'] !== FinancialYear::CLOSE
		));

	}

	public static function getNextFinancialYear(FinancialYear $eFinancialYear): FinancialYear {

		return FinancialYear::model()
			->select(FinancialYear::getSelection())
			->whereStartDate('=', date('Y-m-d', strtotime($eFinancialYear['endDate'].' + 1 day')))
			->get();

	}

	public static function hasOpeningOperations(FinancialYear $eFinancialYear): bool {

		return \journal\OperationLib::applyOpening(\journal\Operation::model(), $eFinancialYear)->count() > 0;

	}

	public static function saveHasOpeningBalance(FinancialYear $eFinancialYear): void {

		if(($eFinancialYear['hasOpeningBalance'] ?? FALSE) === TRUE) {
			return;
		}

		$eFinancialYear['hasOpeningBalance'] = TRUE;
		FinancialYear::model()->select('hasOpeningBalance')->update($eFinancialYear);

	}

	public static function setHasOpeningBalanceFromOperation(\journal\Operation $eOperation): void {

		$eFinancialYear = $eOperation['financialYear'];
		$eJournalCode = $eOperation['journalCode'];

		if(
			($eFinancialYear['hasOpeningBalance'] ?? FALSE) === TRUE or
			$eOperation['date'] !== $eFinancialYear['startDate'] or
			$eJournalCode->empty() or
			$eJournalCode['isBilan'] === FALSE
		) {
			return;
		}

		self::saveHasOpeningBalance($eFinancialYear);

	}

	public static function recalculateHasOpeningBalance(FinancialYear $eFinancialYear): bool {

		if($eFinancialYear->empty()) {
			return FALSE;
		}

		$hasOpeningBalance = self::hasOpeningOperations($eFinancialYear);

		if($eFinancialYear['hasOpeningBalance'] !== $hasOpeningBalance) {

			$eFinancialYear['hasOpeningBalance'] = $hasOpeningBalance;
			FinancialYear::model()->select('hasOpeningBalance')->update($eFinancialYear);

		}

		return $hasOpeningBalance;

	}

	public static function getNextFinancialYearDates(?FinancialYear $eFinancialYear = NULL): array {

		$eFinancialYear ??= FinancialYearLib::getLastFinancialYear();

		// Sans exercice, le premier suit l'année dernière. La date se tient à côté de l'élément, jamais dedans : l'exercice
		// vide est celui que getLastFinancialYear() garde pour toute la requête, et une clé posée le rendrait non vide
		$endDate = $eFinancialYear->empty() ? (\Clock::year() - 1).'-12-31' : $eFinancialYear['endDate'];

		$startDate = date('Y-m-d', strtotime($endDate.' +1 day'));

		// Au livre des recettes, l'exercice finit le 31 décembre (CGI art. 64 bis) : après un exercice décalé, le suivant s'y recale
		return [
			'startDate' => $startDate,
			'endDate' => $eFinancialYear->isCashReceipts() ? mb_substr($startDate, 0, 4).'-12-31' : date('Y-m-d', strtotime($endDate.' +1 year'))
		];

	}

	public static function getPreviousFinancialYearDates(FinancialYear $eFinancialYear): array {

		return [
			'startDate' => date('Y-m-d', strtotime($eFinancialYear['startDate'].' -1 year')),
			'endDate' => date('Y-m-d', strtotime($eFinancialYear['startDate'].' -1 day'))
		];

	}

	public static function getMissingDates(string $date): ?array {

		$cFinancialYear = self::getAll();

		if($cFinancialYear->empty()) {
			return [];
		}

		$eFinancialYearLast = $cFinancialYear->first();
		$eFinancialYearFirst = $cFinancialYear->last();

		$missing = [];

		if($date > $eFinancialYearLast['endDate']) {

			$dates = ['endDate' => $eFinancialYearLast['endDate']];

			while($dates['endDate'] < $date) {
				$dates = self::getNextFinancialYearDates(new FinancialYear($dates));
				$missing[] = $dates;
			}

			return $missing;

		}

		if($date < $eFinancialYearFirst['startDate']) {

			$dates = ['startDate' => $eFinancialYearFirst['startDate']];

			while($dates['startDate'] > $date) {
				$dates = self::getPreviousFinancialYearDates(new FinancialYear($dates));
				array_unshift($missing, $dates);
			}

			return $missing;

		}

		if($cFinancialYear->find(fn($e) => self::isDateInFinancialYear($date, $e), limit: 1, default: new FinancialYear())->notEmpty()) {
			return [];
		}

		return NULL;

	}

	/**
	 * L'exercice à proposer pour une date qu'aucun exercice ne couvre, et l'exercice voisin dont il
	 * reprend les réglages : celui qui précède le premier, celui qui suit le dernier, ou dans un trou
	 * celui qui suit l'exercice d'avant, sa fin bornée à la veille de l'exercice d'après.
	 *
	 * L'exercice proposé touche toujours un exercice existant, quitte à ne pas couvrir la date : la
	 * chronologie se remplit de proche en proche, sans laisser de trou derrière elle.
	 *
	 * `isCreatable` dit si l'exercice proposé peut se créer tel quel. Au livre des recettes, il doit
	 * finir le 31 décembre de l'année où il commence (`endDate.civilYear`) : à côté d'un premier
	 * exercice décalé, aucune proposition ne le peut, et la créer ne ferait que reporter le trou
	 * (décidé le 14/10/2026 : on cesse alors de la proposer).
	 *
	 * Rend un tableau vide quand la date est couverte ou que la structure n'a aucun exercice.
	 */
	public static function getMissingNearest(string $date): array {

		$cFinancialYear = self::getAll();

		if(
			$cFinancialYear->empty() or
			$cFinancialYear->find(fn($e) => self::isDateInFinancialYear($date, $e), limit: 1, default: new FinancialYear())->notEmpty()
		) {
			return [];
		}

		$eFinancialYearLast = $cFinancialYear->first();
		$eFinancialYearFirst = $cFinancialYear->last();

		if($date < $eFinancialYearFirst['startDate']) {
			$missing = self::getPreviousFinancialYearDates($eFinancialYearFirst) + ['eFinancialYearNeighbour' => $eFinancialYearFirst];
		} else if($date > $eFinancialYearLast['endDate']) {
			$missing = self::getNextFinancialYearDates($eFinancialYearLast) + ['eFinancialYearNeighbour' => $eFinancialYearLast];
		} else {

			$eFinancialYearBefore = $cFinancialYear->find(fn($e) => $e['endDate'] < $date, limit: 1);
			$eFinancialYearAfter = $cFinancialYear->find(fn($e) => $e['startDate'] > $date)->last();

			$dates = self::getNextFinancialYearDates($eFinancialYearBefore);

			$missing = [
				'startDate' => $dates['startDate'],
				'endDate' => min($dates['endDate'], date('Y-m-d', strtotime($eFinancialYearAfter['startDate'].' -1 day'))),
				'eFinancialYearNeighbour' => $eFinancialYearBefore,
			];

		}

		$missing['isCreatable'] = (
			$missing['eFinancialYearNeighbour']->isCashReceipts() === FALSE or
			new FinancialYear(['startDate' => $missing['startDate'], 'endDate' => $missing['endDate']])->isWithinCivilYear()
		);

		return $missing;

	}

	/**
	 * @param FinancialYear $eFinancialYear Exercice sur lequel écrire le bilan d'ouverture
	 */
	public static function openFinancialYear(FinancialYear $eFinancialYear, array $journalCodes, array $entryCorrections = []): void {

		$eFinancialYearPrevious = self::getPreviousFinancialYear($eFinancialYear);

		FinancialYear::model()->beginTransaction();

		OpeningLib::open($eFinancialYearPrevious, $eFinancialYear, $journalCodes, $entryCorrections);

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_FINANCIAL_YEAR_OPEN, $eFinancialYear);

		FinancialYear::model()->update($eFinancialYear, [
			'status' => FinancialYear::OPEN,
			'openDate' => new \Sql('NOW()'),
		]);

		FinancialYear::model()->commit();

		self::deleteCache(\structure\Structure::getConnected());

	}


	public static function getByDate(string $date, ?int $excludedId = NULL): FinancialYear {

		return FinancialYear::model()
			->select(FinancialYear::getSelection())
			->where(FinancialYear::model()->format($date).' BETWEEN startDate AND endDate')
			->whereId('!=', $excludedId, if:$excludedId !== NULL)
			->get();

	}

	public static function getByPeriod(string $startDate, string $endDate, ?int $excludedId = NULL): FinancialYear {

		return FinancialYear::model()
			->select(FinancialYear::getSelection())
			->whereStartDate('<=', $endDate)
			->whereEndDate('>=', $startDate)
			->whereId('!=', $excludedId, if:$excludedId !== NULL)
			->get();

	}

	/**
	 * Combien de clôtures la structure a-t-elle réellement menées dans le logiciel ?
	 *
	 * Sur closeDate et non sur le statut : c'est closeFinancialYear() qui l'horodate, alors qu'un
	 * statut peut venir d'ailleurs. Et la date survit à une déclôture, là où le statut repasse à
	 * OPEN — quelqu'un qui a clôturé puis rouvert connaît le parcours, il n'a pas à se le faire
	 * réexpliquer. Vérifié sur la copie de production : un exercice est dans ce cas.
	 */
	public static function countClosings(): int {

		return FinancialYear::model()
			->where('closeDate IS NOT NULL')
			->count();

	}

	public static function getAll(): \Collection {

		$eStructure = \structure\Structure::getConnected();

		self::$cAllByStructure[$eStructure['id']] ??= FinancialYear::model()
			->select(FinancialYear::getSelection())
			->sort(['startDate' => SORT_DESC])
			->getCollection(NULL, NULL, 'id');

		return self::$cAllByStructure[$eStructure['id']];

	}

	/**
	 * Oublier ce que la requête sait des exercices de cette structure.
	 *
	 * Les trois mémoïsations ci-dessus tiennent parce que rien ne change d'exercice en cours de
	 * requête. La création en est l'exception : sans cet oubli, `getAll()`, `getLastFinancialYear()`
	 * et `getOpenFinancialYears()` continuent de rendre l'état d'avant, et l'exercice qu'on vient de
	 * créer reste invisible jusqu'à la requête suivante.
	 *
	 * Les caches vivent ici et non dans `getCache()` du module pour cette raison : celui-là est
	 * `private` dans un fichier généré, rien ne peut l'invalider.
	 */
	public static function deleteCache(\structure\Structure $eStructure): void {

		unset(self::$cAllByStructure[$eStructure['id']]);
		unset(self::$eLastByStructure[$eStructure['id']]);
		unset(self::$cOpenFinancialYearByStructure[$eStructure['id']]);

	}

	/**
	 * Le dernier exercice de la structure, celui qui finit le plus tard.
	 *
	 * Mémoïsé comme getAll() juste au-dessus, et pour la même raison en plus criante : AccountLib
	 * l'appelle à chaque résolution de compte (askByClasses(), askLikeClass()), et rien ne change
	 * d'exercice en cours de requête. Mesuré sur l'écran de clôture d'une structure :
	 * 270 requêtes identiques sur les 468 de la page, soit 58 % à elle seule.
	 *
	 * La clé porte l'id de la structure connectée, comme toutes les mémoïsations de ce Lib : un
	 * cache scalaire rendrait l'exercice d'une autre structure dès qu'un script boucle sur le parc
	 * (StructureLib::runAccountingAll()).
	 */
	public static function getLastFinancialYear(): FinancialYear {

		$eStructure = \structure\Structure::getConnected();

		self::$eLastByStructure[$eStructure['id']] ??= FinancialYear::model()
			->select(FinancialYear::getSelection())
			->sort(['endDate' => SORT_DESC])
			->get();

		return self::$eLastByStructure[$eStructure['id']];

	}

	/**
	 * L'exercice dont une date suit les règles : celui qui la couvre, sinon le dernier. Une saisie
	 * peut précéder la création de l'exercice qui la portera, et elle se tient alors comme le
	 * dernier exercice se tient : au livre des recettes, elle ne demande pas plus de compte que
	 * la veille. Mémoïsée par les deux accesseurs qu'elle lit.
	 */
	public static function getFinancialYearForDateOrLast(string $date): FinancialYear {

		$eFinancialYear = self::getFinancialYearForDate($date, new \Collection());

		if($eFinancialYear->empty()) {
			return self::getLastFinancialYear();
		}

		return $eFinancialYear;

	}

	public static function getOpenFinancialYearByDate(string $date): FinancialYear {

		return FinancialYear::model()
			->select(FinancialYear::getSelection())
			->whereStatus(FinancialYearElement::OPEN)
			->whereStartDate('<=', $date)
			->whereEndDate('>=', $date)
			->get();

	}

	/** Le premier exercice de la structure, dont le régime vaut pour les années d'avant (`taxReturn\FixedAssetLib::getReputed()`). */
	public static function getFirstFinancialYear(): FinancialYear {

		$eFinancialYearFirst = new FinancialYear();

		foreach(self::getAll() as $eFinancialYear) {
			if($eFinancialYearFirst->empty() or $eFinancialYear['startDate'] < $eFinancialYearFirst['startDate']) {
				$eFinancialYearFirst = $eFinancialYear;
			}
		}

		return $eFinancialYearFirst;

	}

	public static function getOpenFinancialYears(): \Collection {

		// Indexé par structure : une propriété statique unique servait la liste de la PREMIÈRE structure
		// rencontrée à toutes les suivantes. askByClass() s'en sert pour choisir l'exercice dont on lit
		// le plan comptable, donc un traitement multi-structures (runAccountingAll) allait chercher les
		// comptes d'un tenant dans l'exercice d'un autre — et les rendait introuvables.
		$eStructure = \structure\Structure::getConnected();

		self::$cOpenFinancialYearByStructure[$eStructure['id']] ??= FinancialYear::model()
			->select(FinancialYear::getSelection())
			->whereStatus('=', FinancialYear::OPEN)
			->sort(['endDate' => SORT_DESC])
			->getCollection();

		return self::$cOpenFinancialYearByStructure[$eStructure['id']];

	}

	/**
	 * Verrouille les exercices ouverts par identifiant croissant, et retire de la mémoïsation de getOpenFinancialYears()
	 * ceux qu'une clôture a validés pendant l'attente du verrou : tout ce que la transaction lit ensuite par
	 * getOpenFinancialYears() les traite comme clos. Le statut se lit dans la lecture verrouillante elle-même, la seule
	 * qui rend la dernière version validée : une relecture simple rendrait l'instantané de la transaction, ouvert sur
	 * l'exercice d'avant la clôture.
	 *
	 * Seuls les exercices que la liste disait ouverts se verrouillent, et non tous les exercices de la structure : un
	 * exercice clos garde le verrou que lui demande sa liasse (`edi\TransmissionLib::lockTarget()`).
	 */
	public static function lockOpenFinancialYears(): void {

		$eStructure = \structure\Structure::getConnected();

		$cFinancialYearOpen = self::getOpenFinancialYears();

		if($cFinancialYearOpen->empty()) {
			return;
		}

		$financialYearIdsOpen = FinancialYear::model()
			->select(['id', 'status'])
			->whereId('IN', $cFinancialYearOpen->getIds())
			->sort(['id' => SORT_ASC])
			->option('for-update')
			->getCollection()
			->find(fn(FinancialYear $eFinancialYear) => $eFinancialYear['status'] === FinancialYear::OPEN)
			->getIds();

		self::$cOpenFinancialYearByStructure[$eStructure['id']] = $cFinancialYearOpen->find(fn(FinancialYear $eFinancialYear) => in_array($eFinancialYear['id'], $financialYearIdsOpen));

	}

	public static function getCurrentOpenFinancialYear(): FinancialYear {

		$cFinancialYearOpen = self::getOpenFinancialYears();

		$date = \Clock::date();

		return $cFinancialYearOpen->find(fn($e) => $e['startDate'] <= $date and $e['endDate'] >= $date, limit: 1, default: new FinancialYear());

	}

	public static function getLastOpen(): FinancialYear {

		$cFinancialYear = self::getOpenFinancialYears();

		if($cFinancialYear->count() === 0) {
			return new FinancialYear();
		}

		return $cFinancialYear->first();

	}

	/**
	 * Le premier exercice ouvert tenu à l'engagement, lu dans les exercices ouverts mémoïsés : la
	 * validation d'un tiers le demande pour chaque numéro de compte, donc un import de fichier autant de
	 * fois qu'il a de lignes, et rien ne change d'exercice en cours de requête.
	 */
	public static function getFirstOpenAccrual(): FinancialYear {

		$eFinancialYearFirst = new FinancialYear();

		foreach(self::getOpenFinancialYears() as $eFinancialYear) {
			if(
				$eFinancialYear['accountingType'] === FinancialYear::ACCRUAL and
				($eFinancialYearFirst->empty() or $eFinancialYear['startDate'] < $eFinancialYearFirst['startDate'])
			) {
				$eFinancialYearFirst = $eFinancialYear;
			}
		}

		return $eFinancialYearFirst;

	}

	public static function getFinancialYearForDate(string $date, \Collection $cFinancialYear): FinancialYear {

		if($cFinancialYear->empty()) {
			$cFinancialYear = self::getAll();
		}

		foreach($cFinancialYear as $eFinancialYear) {
			if($date >= $eFinancialYear['startDate'] and $date <= $eFinancialYear['endDate']) {
				return $eFinancialYear;
			}
		}

		return new FinancialYear();
	}

	public static function isDateInFinancialYear(string $date, FinancialYear $eFinancialYear): bool {

		return($date >= $eFinancialYear['startDate'] and $date <= $eFinancialYear['endDate']);

	}

	public static function initializeFirst(\structure\Structure $eStructure, array $input, ?string $origin = NULL): FinancialYear {

		$fw = new \FailWatch();

		$eFinancialYear = self::buildFirst($eStructure, $input, self::getPropertiesCreate($origin));

		$fw->validate();

		self::create($eFinancialYear);

		return $eFinancialYear;

	}

	/**
	 * L'année que construisent le formulaire, l'API et la première création. Les messages de refus lisent
	 * son mode (`AlertUi::getError()`), et un refus des dates précède la construction de `accountingMode`.
	 */
	public static function getNewElementForCreate(): FinancialYear {

		return new FinancialYear([
			'id' => NULL,
			'accountingMode' => NULL,
		]);

	}

	public static function buildFirst(\structure\Structure $eStructure, array $input, array $properties, \PropertyList $l = new \PropertyList()): FinancialYear {

		$eFinancialYear = self::getNewElementForCreate();

		$input['eStructure'] = $eStructure;
		$eFinancialYear->build($properties, $input, $l);

		return $eFinancialYear;

	}

	/**
	 * Un voisin sans l'information GAEC (les deux propriétés NULL) se construit par la liste de l'onboarding :
	 * ses NULL recopiés échoueraient aux checks. `incomeTax` n'est construit que si le voisin le porte,
	 * `incomeTax.required` refusant au réel le NULL que portent 72 exercices sur 76 (copie de prod, 30/09/2026).
	 */
	public static function buildFromNeighbour(\structure\Structure $eStructure, FinancialYear $eFinancialYearNeighbour, array $dates, array $values = [], \PropertyList $l = new \PropertyList()): FinancialYear {

		$properties = self::getPropertiesCreate(self::getNeighbourOrigin($eFinancialYearNeighbour));

		if($eFinancialYearNeighbour['incomeTax'] === NULL) {
			$properties = array_values(array_diff($properties, ['incomeTax']));
		}

		return self::buildFirst($eStructure, $values + $dates + [
			'taxSystem' => $eFinancialYearNeighbour['taxSystem'],
			'incomeTax' => $eFinancialYearNeighbour['incomeTax'],
			'accountingMode' => $eFinancialYearNeighbour['accountingMode'],
			'accountingType' => $eFinancialYearNeighbour['accountingType'],
			'plan' => $eFinancialYearNeighbour['plan'],
			'legalCategory' => $eFinancialYearNeighbour['legalCategory'],
			'gaecFormat' => $eFinancialYearNeighbour['gaecFormat'],
			'associates' => $eFinancialYearNeighbour['associates'],
		], $properties, $l);

	}

	private static function getNeighbourOrigin(FinancialYear $eFinancialYearNeighbour): ?string {

		return ($eFinancialYearNeighbour['gaecFormat'] === NULL and $eFinancialYearNeighbour['associates'] === NULL) ? 'onboarding' : NULL;

	}

	public static function getGaecMissing(FinancialYear $eFinancialYearNeighbour): array {

		if(
			self::getNeighbourOrigin($eFinancialYearNeighbour) === 'onboarding' or
			$eFinancialYearNeighbour->isGaec() === FALSE
		) {
			return [];
		}

		$properties = [];

		if($eFinancialYearNeighbour['gaecFormat'] === NULL) {
			$properties[] = 'gaecFormat';
		}

		if($eFinancialYearNeighbour['associates'] === NULL or $eFinancialYearNeighbour['associates'] <= 0) {
			$properties[] = 'associates';
		}

		return $properties;

	}

	private static function createFromNeighbour(FinancialYear $eFinancialYearNeighbour, array $dates, array $values = []): FinancialYear {

		$fw = new \FailWatch();

		$eFinancialYear = self::buildFromNeighbour(\structure\Structure::getConnected(), $eFinancialYearNeighbour, $dates, $values);

		$fw->validate();

		self::create($eFinancialYear);

		return $eFinancialYear;

	}

	/**
	 * L'exercice de l'année civile qui contient cette date, créé au livre des recettes s'il manque.
	 *
	 * Au micro, les recettes s'entendent de l'année civile (CGI art. 64 bis) : un exercice décalé n'y
	 * a pas de sens fiscal, il n'y a donc pas de dates à demander. L'onboarding appelle cette méthode
	 * entre le choix de la tenue et l'étape de la banque, sans écran intermédiaire.
	 *
	 * Rend l'exercice existant plutôt que d'en créer un second : un retour en arrière dans le
	 * parcours, ou un double envoi, ne doit pas fabriquer de doublon. La recherche ignore le statut,
	 * un exercice clos occupant son année autant qu'un exercice ouvert.
	 *
	 * `legalCategory` est demandé et non déduit : le schéma l'exige, et la structure ne le porte que
	 * dans 1 278 cas sur 5 990. C'est l'étape qui a interrogé l'utilisateur qui le sait. `taxSystem`
	 * suit la même logique mais garde un défaut, le livre des recettes étant micro-BA dans 95 cas sur
	 * 97 ; le plan comptable en découle sans être demandé, `create()` forçant le plan général quand le
	 * régime est micro-entreprise.
	 */
	public static function createCashReceiptsYear(\structure\Structure $eStructure, int $legalCategory, string $date = '', string $taxSystem = FinancialYear::MICRO_BA): FinancialYear {

		// L'écriture part dans la base de la structure connectée, quoi qu'on passe ici : le paramètre
		// dirait le contraire sans cette garde, et l'exercice atterrirait chez un autre tenant sans
		// la moindre trace.
		if($eStructure['id'] !== \structure\Structure::getConnected()['id']) {
			throw new \NotExpectedAction('Unable to create a financial year for a structure that is not connected');
		}

		// Un régime réel rendrait un exercice en comptabilité complète : `accountingMode.check` y
		// réécrit le mode, et la méthode aurait rendu le contraire de ce que son nom promet, sans
		// que l'appelant puisse s'en apercevoir.
		if(in_array($taxSystem, [FinancialYear::MICRO_BA, FinancialYear::MICRO_ENTREPRISE], TRUE) === FALSE) {
			throw new \NotExpectedAction('Unable to keep a cash receipts book under a real tax system');
		}

		$date = ($date === '') ? \Clock::date() : $date;

		$eFinancialYear = self::getByDate($date);

		if($eFinancialYear->notEmpty()) {
			return $eFinancialYear;
		}

		$year = substr($date, 0, 4);

		return self::initializeFirst($eStructure, [
			'startDate' => $year.'-01-01',
			'endDate' => $year.'-12-31',
			'taxSystem' => $taxSystem,
			'accountingMode' => FinancialYear::CASH_RECEIPTS,
			'accountingType' => FinancialYear::CASH,
			'plan' => FinancialYear::AGRICULTURAL,
			'legalCategory' => $legalCategory,
		], origin: 'onboarding');

	}

	/**
	 * Les exercices qui manquent pour atteindre cette date, créés d'après le dernier connu.
	 *
	 * Au livre des recettes, l'exercice suivant n'a aucune décision à porter : il reprend le
	 * précédent décalé d'un an, régime, plan et forme juridique compris. Le produit peut donc le
	 * créer au moment où une écriture en a besoin, plutôt que de refuser la saisie et de renvoyer
	 * l'utilisateur vers un écran de création d'exercice.
	 *
	 * Réservé au livre des recettes : un exercice en comptabilité complète ouvre un bilan et reprend
	 * les soldes du précédent, il ne se fabrique pas dans le dos de qui saisit.
	 *
	 * La borne ferme la saisie lointaine sans gêner la saisie courante : jusqu'à la fin de l'exercice
	 * en cours, on écrit comme avant ; au-delà, on n'anticipe que de trois mois, ce qui suffit à
	 * ouvrir l'exercice suivant quand on en approche, et arrête une date saisie de travers.
	 *
	 * Rend le dernier exercice créé, ou un exercice vide quand il n'y a rien à créer : la date est
	 * déjà couverte, le mode ne s'y prête pas, ou elle dépasse la borne.
	 */
	public static function createUntilDate(string $date): FinancialYear {

		$eFinancialYearLast = self::getLastFinancialYear();

		if(
			$eFinancialYearLast->empty() or
			$eFinancialYearLast->isCashReceipts() === FALSE or
			$eFinancialYearLast['endDate'] >= $date
		) {
			return new FinancialYear();
		}

		if($date > max($eFinancialYearLast['endDate'], date('Y-m-d', \Clock::shift('+3 months')))) {
			return new FinancialYear();
		}

		$eFinancialYear = new FinancialYear();

		// Chaque tour repart du dernier créé : une date deux ans plus loin ouvre les deux exercices
		// intermédiaires plutôt que de laisser un trou dans la chronologie.
		while($eFinancialYearLast['endDate'] < $date) {

			$eFinancialYear = self::createFromNeighbour($eFinancialYearLast, self::getNextFinancialYearDates($eFinancialYearLast));

			$eFinancialYearLast = $eFinancialYear;

		}

		return $eFinancialYear;

	}

	public static function create(FinancialYear $e): void {

		$eStructure = \structure\Structure::getConnected();

		if($e['endDate'] < $e['startDate']) {
			$startDate = $e['endDate'];
			$e['endDate'] = $e['startDate'];
			$e['startDate'] = $startDate;
		}

		if($e['taxSystem'] === FinancialYear::MICRO_ENTREPRISE) {
			$e['plan'] = FinancialYear::GENERAL;
		}

		FinancialYear::model()->beginTransaction();

			FinancialYear::model()->insert($e);

			\structure\FeatureLib::updateFeature($eStructure, 'hasFinancialYears', TRUE);

			// On désactive les journaux pour ne pas polluer le livre-journal
			if($e->isCashReceipts()) {
				\journal\JournalCode::model()
					->whereCode('NOT IN', [\journal\JournalSetting::JOURNAL_CODE_BUY, \journal\JournalSetting::JOURNAL_CODE_SELL, \journal\JournalSetting::JOURNAL_CODE_OD])
					->update(['isDisplayed' => FALSE]);
			}

			\account\AccountLib::duplicateForFinancialYear($e);
			\asset\AncillaryLib::duplicateForFinancialYear($e);

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_FINANCIAL_YEAR_CREATE, $e);

		FinancialYear::model()->commit();

		self::deleteCache($eStructure);

		\journal\PatternLib::createDefault($e);

	}

	// Pas d'écriture ni de Cash
	public static function delete(FinancialYear $e): void {

		$eStructure = \structure\Structure::getConnected();

		// Relevé avant la suppression : les lignes Pdf et Document sont le seul lien
		// entre un contenu PDF et son exercice, et une fois effacées le contenu n'est plus
		// rattachable à personne.
		$contentIds = DocumentLib::getContentIds($e);

		FinancialYear::model()->beginTransaction();

			// acceptDelete() a lu les envois aux impôts hors verrou : une liasse partie entre-temps désignerait un
			// exercice effacé (R-15, R-107). L'exercice se verrouille avant ses envois, dans l'ordre de l'envoi
			// d'une liasse, et un envoi trouvé arrête tout avant la première écriture.
			FinancialYear::model()
				->select('id')
				->whereId($e['id'])
				->option('for-update')
				->get();

			if(\company\TeletransmissionLib::hasForFinancialYear($e, TRUE)) {
				FinancialYear::model()->commit();
				throw new \Exception('Financial year #'.$e['id'].' is the target of a transmission to the tax office');
			}

			parent::delete($e);

			Import::model()->whereFinancialYear($e)->delete();
			ImportLib::deleteWithoutFinancialYear();
			Pdf::model()->whereFinancialYear($e)->delete();
			Document::model()->whereFinancialYear($e)->delete();

			// Les contenus que ces lignes désignaient, et eux seuls : clean() revérifie qu'aucune
			// autre ligne ne les réclame avant de supprimer le fichier stocké.
			DocumentLib::clean($contentIds);

			\asset\Amortization::model()->whereFinancialYear($e)->delete();
			\asset\DepreciationLib::deleteByFinancialYear($e);
			\asset\AncillaryLib::deleteByFinancialYear($e);

			\journal\Deferral::model()->whereFinancialYear($e)->delete();
			AccrualLib::deleteByFinancialYear($e);
			\vat\DeclarationProofLib::deleteByFinancialYear($e);
			\vat\DeclarationPurchaseLib::deleteByFinancialYear($e);
			\vat\Declaration::model()->whereFinancialYear($e)->delete();

			\account\Account::model()->whereFinancialYear($e)->delete();

			\structure\MemberLib::deleteViewCached($eStructure, 'viewAccountingYear');

			if(FinancialYear::model()->count() === 0) {
				\structure\FeatureLib::updateFeature($eStructure, 'hasFinancialYears', FALSE);
			}

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_FINANCIAL_YEAR_DELETE, $e);

		FinancialYear::model()->commit();

		self::deleteCache($eStructure);

	}

	public static function confirmTaxSystem(FinancialYear $e): void {

		$old = $e['taxSystemConfirmedAt'];

		$e['taxSystemConfirmedAt'] = \Clock::datetime();

		FinancialYear::model()
			->select('taxSystemConfirmedAt')
			->update($e);

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_FINANCIAL_YEAR_UPDATE, ['financialYear' => $e, 'changes' => ['taxSystemConfirmedAt' => ['old' => $old, 'new' => $e['taxSystemConfirmedAt']]]]);

	}

	/**
	 * Ce qu'une première écriture fige (`getPropertiesUpdate()`, `taxSystem.operations`) et que la modification
	 * change.
	 */
	private static function hasChangeFrozenByOperations(FinancialYear $e, array $properties): bool {

		$propertiesChanged = self::getPropertiesFrozenChanged($e, $properties);

		if(in_array('taxSystem', $propertiesChanged, TRUE) and $e->acceptTaxSystemChange($e['eOld']['taxSystem'], $e['taxSystem'])) {
			array_delete($propertiesChanged, 'taxSystem');
		}

		return ($propertiesChanged !== []);

	}

	/** Les propriétés qu'une première écriture peut figer et que la modification change, avant de savoir si elle les fige. */
	private static function getPropertiesFrozenChanged(FinancialYear $e, array $properties): array {

		return array_values(array_filter(
			['taxSystem', 'startDate', 'endDate', 'accountingMode', 'accountingType', 'plan'],
			fn(string $property) => (in_array($property, $properties, TRUE) and $e[$property] !== $e['eOld'][$property])
		));

	}

	public static function update(FinancialYear $e, array $properties): void {

		if($e['nOperation'] > 0) {
			array_delete($properties, 'startDate');
			array_delete($properties, 'endDate');
		}

		if(in_array('plan', $properties) and $e['taxSystem'] === FinancialYear::MICRO_ENTREPRISE) {
			$e['plan'] = FinancialYear::GENERAL;
		}

		$hasNewPlan = (in_array('plan', $properties) and $e['plan'] !== $e['eOld']['plan']);

		// La confirmation vaut pour le régime confirmé : un autre régime se confirme à nouveau
		if(in_array('taxSystem', $properties) and $e['taxSystem'] !== $e['eOld']['taxSystem']) {
			$e['taxSystemConfirmedAt'] = NULL;
			$properties[] = 'taxSystemConfirmedAt';
		}

		// Un régime corrigé peut ne plus admettre le régime de TVA de l'exercice, ainsi du réel agricole au réel
		// général : le simplifié agricole n'y existe pas (CGI, art. 298 bis). Le régime de TVA, sa fréquence et les
		// options du simplifié agricole retombent à NULL, et le parcours de confirmation les redemande. Les
		// déclarations déjà enregistrées gardent leur formulaire (DeclarationLib::getCerfaBySystem()).
		if(
			in_array('taxSystem', $properties) and
			$e['eOld']['vatSystem'] !== NULL and
			in_array($e['eOld']['vatSystem'], FinancialYear::getVatSystems($e['taxSystem']), TRUE) === FALSE
		) {

			foreach(['vatSystem', 'vatFrequency', 'vatOptionDate', 'vatOptionFinancialYear'] as $property) {
				$e[$property] = NULL;
				$properties[] = $property;
			}

		}

		$hasNewDates = (
			in_array('startDate', $properties) and
			($e['startDate'] !== $e['eOld']['startDate'] or $e['endDate'] !== $e['eOld']['endDate'])
		);

		FinancialYear::model()->beginTransaction();

			// nOperation est compté avant la transaction, et c'est sur lui que la liste construite et
			// taxSystem.operations ont décidé de ce qui se change encore : une écriture enregistrée entre-temps se
			// relit ici, sous verrou, avant d'écrire ce qu'elle aurait figé. Une modification qui ne touche rien de figeable
			// ne prend pas le verrou.
			if($e['nOperation'] === 0 and self::getPropertiesFrozenChanged($e, $properties) !== []) {

				$e['nOperation'] = \journal\Operation::model()
					->whereFinancialYear($e)
					->option('for-update')
					->count();

				if($e['nOperation'] > 0 and self::hasChangeFrozenByOperations($e, $properties)) {

					// Rien n'est écrit : commit() dépile seulement, là où rollBack() emporterait la transaction d'un appelant
					FinancialYear::model()->commit();

					\Fail::log('FinancialYear::operationsRecorded');
					return;

				}

			}

			parent::update($e, $properties);

			if($hasNewPlan) {
				\account\AccountLib::replacePlan($e);
				\journal\PatternLib::replaceDefault($e);
			}

			// Le régime de TVA, la fréquence et l'option de l'annuelle redécoupent ce qui reste à déclarer :
			// un brouillon porte les bornes de l'ancien découpage et cesse d'être une période. Il ne contient
			// que des valeurs recalculées à la prochaine visite, et part avec le changement qui l'invalide.
			if($hasNewDates or array_intersect($properties, ['vatSystem', 'vatFrequency', 'vatOptionFinancialYear']) !== []) {

				foreach(\vat\DeclarationLib::getDraftsByFinancialYear($e) as $eDeclaration) {
					\vat\DeclarationLib::delete($eDeclaration);
				}

			}

			// L'assujettissement à la TVA est posé pour la période de l'exercice, sur ses deux bornes
			// (ConfigurationLib::updateHasVatForPeriod()) : il suit la période qui bouge.
			if($hasNewDates) {

				$eStructure = \structure\Structure::getConnected();

				\structure\ConfigurationHistoryLib::move($eStructure, 'hasVat', $e['eOld']['startDate'], $e['startDate']);
				\structure\ConfigurationHistoryLib::move($eStructure, 'hasVat', date('Y-m-d', strtotime($e['eOld']['endDate'].' + 1 day')), date('Y-m-d', strtotime($e['endDate'].' + 1 day')));

			}

		FinancialYear::model()->commit();

		$changes = [];
		foreach($e['eOld'] as $property => $value) {
			if($e[$property] !== $value) {
				$changes[$property] = ['old' => $value, 'new' => $e[$property]];
			}
		}

		// Le livre des recettes masque les journaux qu'il n'emploie pas, pour ne pas polluer le livre-journal
		if($e['eOld']->isCashReceipts() === FALSE and $e->isCashReceipts()) {

			\journal\JournalCode::model()
				->whereCode('NOT IN', [\journal\JournalSetting::JOURNAL_CODE_BUY, \journal\JournalSetting::JOURNAL_CODE_SELL, \journal\JournalSetting::JOURNAL_CODE_OD])
				->update(['isDisplayed' => FALSE]);

		}

		// La comptabilité complète rend ceux qu'elle affiche, sans ceux qu'elle masque d'office : les journaux livrés
		// masqués, et la banque, que l'onglet calculé sur le 512 couvre (JournalCodeLib::askBank())
		if($e['eOld']->isCashReceipts() and $e->isCashReceipts() === FALSE) {

			$codesHidden = \company\JournalCode::model()
				->select('code')
				->whereIsDisplayed(FALSE)
				->getColumn('code');

			\journal\JournalCode::model()
				->whereCode('NOT IN', array_merge([\journal\JournalSetting::JOURNAL_CODE_BANK], $codesHidden))
				->update(['isDisplayed' => TRUE]);

		}

		self::deleteCache(\structure\Structure::getConnected());

		if($hasNewDates) {

			// Les documents déjà produits portent l'ancienne période dans leur en-tête
			$types = Document::model()
				->whereFinancialYear($e)
				->getColumn('type');

			if($types !== []) {
				DocumentLib::regenerateAll(\structure\Structure::getConnected(), $e, $types);
			}

		}

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_FINANCIAL_YEAR_UPDATE, ['financialYear' => $e, 'changes' => $changes]);

	}

	/**
	 * L'identité qu'imprime un document de l'exercice : le nom du FEC, l'attestation, les PDF de l'exercice, les
	 * bilans. Un exercice dont le SIRET est rempli porte la sienne, quel que soit son statut, et un exercice rouvert la
	 * garde ; un exercice dont le SIRET est vide lit la structure du jour.
	 *
	 * Le clone garde tout le reste de la structure (identifiant, nom, logo, ce que la page y a posé) : un document
	 * l'emploie comme la structure. Il ne remonte jamais vers une écriture, et l'élément reçu n'est pas modifié, celui
	 * de `Structure::getConnected()` servant à toute la requête.
	 */
	public static function getIdentity(\structure\Structure $eStructure, FinancialYear $eFinancialYear): \structure\Structure {

		if($eFinancialYear->empty() or $eFinancialYear['siret'] === NULL) {
			return $eStructure;
		}

		$eStructureIdentity = clone $eStructure;

		foreach(self::IDENTITY as $property) {
			$eStructureIdentity[$property] = $eFinancialYear[$property];
		}

		return $eStructureIdentity;

	}

	/**
	 * La personne qui déclare ce que l'exercice a tenu : le cadre A de la liasse, une déclaration de TVA, un livre.
	 * La déclaration se fait au nom de l'entreprise identifiée dans la déclaration (CGI, art. 1649 quater B bis), qui
	 * est la personne qui a tenu l'exercice (CGI 53 A).
	 *
	 * Tant que c'est la même personne que la structure du jour, même SIREN ou exercice sans identité figée, elle prend
	 * son SIRET, son adresse et son e-mail du jour, l'ancienne adresse de la liasse ayant sa propre case
	 * (`TaxReturnLib::getOldAddress()`). Un exercice tenu sous un autre SIREN prend l'identité figée à sa clôture
	 * (getIdentity()) : la structure du jour est une autre personne, et OTF ne connaît pas mieux l'adresse de celle qui
	 * a tenu l'exercice.
	 *
	 * Une liasse déposée ne relit rien : sa photo fige ce que rendait cette méthode au dépôt.
	 */
	public static function getDeclarant(\structure\Structure $eStructure, FinancialYear $eFinancialYear): \structure\Structure {

		$eFinancialYear->expects(['siret']);

		if(self::isSamePerson($eStructure, $eFinancialYear)) {
			return $eStructure;
		}

		return self::getIdentity($eStructure, $eFinancialYear);

	}

	/**
	 * Le déclarant de l'exercice qui contient la date, la structure du jour hors de tout exercice.
	 */
	public static function getDeclarantForDate(\structure\Structure $eStructure, \Collection $cFinancialYear, string $date): \structure\Structure {

		$eFinancialYear = self::getFinancialYearForDate($date, $cFinancialYear);

		return $eFinancialYear->empty() ? $eStructure : self::getDeclarant($eStructure, $eFinancialYear);

	}

	/**
	 * La structure du jour est-elle la personne qui a tenu l'exercice : un exercice sans identité figée l'est toujours,
	 * un exercice figé l'est sous le même SIREN, et une structure sans SIRET n'est la personne d'aucun exercice figé.
	 */
	public static function isSamePerson(\structure\Structure $eStructure, FinancialYear $eFinancialYear): bool {

		if($eFinancialYear['siret'] === NULL) {
			return TRUE;
		}

		$eStructure->expects(['siret']);

		return ($eStructure['siret'] !== NULL and mb_substr($eFinancialYear['siret'], 0, 9) === $eStructure->siren());

	}

	/**
	 * Le SIREN de la personne qui tient l'exercice : celui de son identité figée, sinon celui de la structure du jour,
	 * NULL quand ni l'un ni l'autre n'est connu. Deux exercices voisins sous deux SIREN connus et différents sont deux
	 * personnes : c'est la frontière qu'aucune période de TVA ne traverse (`VatLib::getPersonBoundaries()`).
	 */
	public static function getPersonSiren(\structure\Structure $eStructure, FinancialYear $eFinancialYear): ?string {

		$eFinancialYear->expects(['siret']);

		if($eFinancialYear['siret'] !== NULL) {
			return mb_substr($eFinancialYear['siret'], 0, 9);
		}

		$eStructure->expects(['siret']);

		return ($eStructure['siret'] === NULL) ? NULL : $eStructure->siren();

	}

	/**
	 * Fige l'identité de la structure dans l'exercice, en bloc et une seule fois : à la clôture, à la refermeture et à
	 * l'import d'un exercice clos. Rien ne s'écrit sur un exercice qui porte déjà la sienne, pour qu'une refermeture
	 * après un changement d'entité ne lui donne pas celle de la nouvelle, ni pour une structure sans SIRET, dont les
	 * exercices continuent de lire la structure du jour. Le SIRET de l'exercice se relit en base, l'élément reçu
	 * pouvant venir d'une sélection qui ne le porte pas.
	 *
	 * Les valeurs sont posées sur l'exercice, et la liste des propriétés posées est rendue, que l'appelant écrit
	 * avec son changement de statut.
	 *
	 * @return string[]
	 */
	public static function prepareIdentity(\structure\Structure $eStructure, FinancialYear $eFinancialYear): array {

		$eFinancialYearSaved = FinancialYear::model()
			->select('siret')
			->whereId($eFinancialYear)
			->get();

		if($eFinancialYearSaved['siret'] !== NULL) {
			return [];
		}

		$eStructureSaved = \structure\Structure::model()
			->select('legalName', 'siret', 'legalStreet1', 'legalStreet2', 'legalPostcode', 'legalCity', 'legalCountry', 'legalEmail')
			->whereId($eStructure)
			->get();

		if($eStructureSaved['siret'] === NULL) {
			return [];
		}

		foreach(self::IDENTITY as $property) {

			$eFinancialYear[$property] = ($property === 'vatNumber')
				? $eStructure->conf()['vatNumber']
				: $eStructureSaved[$property];

		}

		return self::IDENTITY;

	}

	public static function reopen(FinancialYear $eFinancialYear): void {

		// On ne réinitialise pas closeDate car le bilan de clôture a déjà été réalisé
		FinancialYear::model()->update($eFinancialYear, ['status' => FinancialYear::OPEN]);

		self::deleteCache(\structure\Structure::getConnected());

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_FINANCIAL_YEAR_REOPEN, $eFinancialYear);

	}

	public static function isHasVatMissing(\structure\Structure $eStructure, FinancialYear $eFinancialYear): bool {

		if($eFinancialYear->empty()) {
			return FALSE;
		}

		return (\structure\ConfigurationLib::getConfigurationForDate($eStructure, 'hasVat', $eFinancialYear['startDate']) === NULL);

	}

	// Redevable à l'une des bornes de l'exercice => la TVA a été activée au moins un moment pendant cet exercice
	public static function getHasVatByFinancialYear(\structure\Structure $eStructure, FinancialYear $eFinancialYear): bool {

		if($eFinancialYear->empty()) {
			$eFinancialYear = $eStructure['eFinancialYear'];
		}

		return (
			\structure\ConfigurationLib::getConfigurationForDate($eStructure, 'hasVat', $eFinancialYear['startDate']) === TRUE or
			\structure\ConfigurationLib::getConfigurationForDate($eStructure, 'hasVat', $eFinancialYear['endDate']) === TRUE
		);

	}

	public static function loadFinancialYear(\structure\Structure $eStructure, bool $setView): FinancialYear {

		if($eStructure->usesAccounting() === FALSE) {
			return new FinancialYear();
		}

		$cFinancialYear = FinancialYearLib::getAll();

		if($cFinancialYear->empty()) {
			return new FinancialYear();
		}

		if(get_exists('financialYear')) {

			$eFinancialYear = $cFinancialYear[GET('financialYear', 'int')] ?? $cFinancialYear->first();

			if($setView) {
				\structure\MemberLib::setViewCached('viewAccountingYear', $eStructure, $eFinancialYear);
			}

			return $eFinancialYear;

		}

		$financialYearViewed = \structure\MemberLib::getViewCached($eStructure, 'viewAccountingYear');

		if(
			$financialYearViewed !== NULL and
			$cFinancialYear->offsetExists($financialYearViewed)
		) {
			return $cFinancialYear[$financialYearViewed];
		}

		return $cFinancialYear->first();

	}


	/**
	 * Contrôle de partie double sur l'ensemble de l'exercice : la somme des crédits doit égaler
	 * celle des débits. Ne jamais restreindre à un journal — une écriture peut avoir sa
	 * contrepartie dans un autre journal, la somme d'un journal seul n'a donc aucune raison
	 * d'être nulle. Pour repérer les écritures fautives, c'est OperationLib::countUnbalanced().
	 */
	public static function isBalanced(FinancialYear $eFinancialYear): bool {

		$result = \journal\Operation::model()
			->select(['balance' => new \Sql('SUM(IF(type = "'.\journal\Operation::CREDIT.'", amount, -amount))', 'float')])
			->whereFinancialYear($eFinancialYear)
			->where(new \Sql('SUBSTRING(hash, LENGTH(hash), 1) != "'.\journal\JournalSetting::HASH_LETTER_RETAINED.'"'))
			->get();

		return ($result['balance'] ?? 0.0) === 0.0;

	}
}

?>
