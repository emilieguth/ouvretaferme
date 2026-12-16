<?php
namespace projection;

/**
 * Le prévisionnel financier d'une structure sur douze mois. Il se calcule à chaque lecture : seules les
 * lignes saisies ont une rangée, et la rangée `Projection` naît à la première saisie.
 */
class ProjectionLib extends ProjectionCrud {

	/**
	 * Le chargement commun des pages du prévisionnel. Il ne demande pas la comptabilité : une structure qui
	 * n'en tient pas se prévoit sur ses ventes. Il demande l'abonnement Gestion, comme la comptabilité
	 * (décidé le 2026-10-19), et vaut pour chaque page comme pour chacune de ses actions.
	 */
	public static function load(\stdClass $data): void {

		\structure\StructureLib::load($data);

		// Avant l'offre : lu après elle, le drapeau répondrait autrement à un non-membre selon que la structure la tient
		if(ProjectionSetting::isActive($data->eStructure) === FALSE) {
			throw new \NotExistsAction();
		}

		if(\structure\StructureSetting::hasSubscriptionPackage()) {
			\structure\StructureLib::validateSoftware($data, 'accounting');
		}

		$data->cFinancialYear = $data->eStructure->hasAccounting() ? \financialYear\FinancialYearLib::getAll() : new \Collection();

		$data->periods = self::getPeriods($data->cFinancialYear);

	}

	/**
	 * Les deux périodes qu'on peut ouvrir : celle qui contient aujourd'hui et la suivante. Elles commencent
	 * le mois qui suit la fin du dernier exercice, en janvier sans exercice, si bien qu'un prévisionnel
	 * se cale toujours sur les exercices à venir.
	 *
	 * @return array Le premier jour de chaque période vers son dernier jour.
	 */
	public static function getPeriods(\Collection $cFinancialYear): array {

		$eFinancialYearLast = $cFinancialYear->empty() ? new \financialYear\FinancialYear() : $cFinancialYear->first();

		$month = $eFinancialYearLast->empty() ? 1 : (int)date('n', strtotime($eFinancialYearLast['endDate'].' +1 day'));

		$year = \Clock::year();

		if($month > (int)\Clock::format('n')) {
			$year--;
		}

		$current = sprintf('%04d-%02d-01', $year, $month);
		$next = self::shiftMonths($current, ProjectionSetting::MONTHS);

		return [
			$current => self::getEndDate($current),
			$next => self::getEndDate($next),
		];

	}

	/** La période demandée par `?start=AAAA-MM` parmi les deux ouvrables, la première sinon. */
	public static function getPeriodStart(array $periods, ?string $start): string {
		return self::findPeriodStart($periods, $start) ?? array_key_first($periods);
	}

	/**
	 * La période désignée par `AAAA-MM` parmi les deux ouvrables, `NULL` si elle n'en est pas une. Les
	 * écritures la lisent au lieu de `getPeriodStart()`, dont le repli les ferait porter en silence sur
	 * une autre période que celle qui était affichée.
	 */
	public static function findPeriodStart(array $periods, ?string $start): ?string {

		foreach(array_keys($periods) as $startDate) {

			if(substr($startDate, 0, 7) === $start) {
				return $startDate;
			}

		}

		return NULL;

	}

	public static function getEndDate(string $startDate): string {
		return date('Y-m-d', strtotime($startDate.' +'.ProjectionSetting::MONTHS.' months -1 day'));
	}

	public static function getEve(string $date): string {
		return date('Y-m-d', strtotime($date.' -1 day'));
	}

	public static function shiftMonths(string $date, int $months): string {
		return date('Y-m-d', strtotime($date.' '.($months >= 0 ? '+' : '').$months.' months'));
	}

	/** Le nombre de mois entiers d'une période qui commence un premier du mois et finit un dernier du mois. */
	public static function countMonths(string $startDate, string $endDate): int {

		$after = strtotime($endDate.' +1 day');

		return ((int)date('Y', $after) - (int)substr($startDate, 0, 4)) * 12 + (int)date('n', $after) - (int)substr($startDate, 5, 2);

	}

	/** Les douze mois de la période, `AAAA-MM`, dans son ordre (CL-01). */
	public static function getMonths(string $startDate): array {

		$months = [];

		for($index = 0; $index < ProjectionSetting::MONTHS; $index++) {
			$months[] = substr(self::shiftMonths($startDate, $index), 0, 7);
		}

		return $months;

	}

	/**
	 * Les mois civils, de 1 à 12, qu'une lecture couvre de son premier jour à son dernier : douze au plus,
	 * aucun sans premier jour. Un mois qu'elle ne couvre pas n'est pas un mois à zéro (Q-B1).
	 */
	public static function getCovered(?string $firstDate, string $endDate): array {

		if($firstDate === NULL) {
			return [];
		}

		$count = min(ProjectionSetting::MONTHS, self::countMonths(substr($firstDate, 0, 7).'-01', $endDate));

		$covered = [];

		for($index = 0; $index < $count; $index++) {
			$covered[] = (int)substr(self::shiftMonths(substr($firstDate, 0, 7).'-01', $index), 5, 2);
		}

		return $covered;

	}

	/** Le prévisionnel de la période, enregistré ou neuf, les dates posées dans les deux cas. */
	public static function getByStartDate(string $startDate): Projection {

		$eProjection = Projection::model()
			->select(Projection::getSelection())
			->whereStartDate($startDate)
			->get();

		if($eProjection->empty()) {
			$eProjection = new Projection([
				'startDate' => $startDate,
				'endDate' => self::getEndDate($startDate),
				'vatSystem' => NULL,
				'vatFrequency' => NULL,
				'vatCredit' => NULL,
				'vatDeposit' => NULL,
			]);
		}

		return $eProjection;

	}

	/**
	 * Une ligne préparée du prévisionnel, du résultat ou de la trésorerie, vide quand la période ne l'affiche
	 * pas : une ligne réservée à un plan ou à un régime n'existe pas ailleurs.
	 */
	public static function getProjectionLine(Projection $eProjection, string $line): ProjectionLine {

		$eProjection->expects(['cProjectionLine', 'cProjectionLineTreasury']);

		if($eProjection['cProjectionLine']->offsetExists($line)) {
			return $eProjection['cProjectionLine'][$line];
		} else if($eProjection['cProjectionLineTreasury']->offsetExists($line)) {
			return $eProjection['cProjectionLineTreasury'][$line];
		} else {
			return new ProjectionLine();
		}

	}

	/**
	 * Le prévisionnel de la période, créé s'il n'existe pas, relu sous verrou : deux premières saisies
	 * simultanées se rencontrent sur la clé unique de `startDate`, et la seconde reprend la rangée de la
	 * première. À appeler dans la transaction qui écrit la ligne.
	 */
	public static function getOrCreate(Projection $e): Projection {

		$e->expects(['startDate', 'endDate']);

		if($e->exists() === FALSE) {

			try {
				self::create($e);
			} catch(\DuplicateException) {
			}

		}

		return Projection::model()
			->select(Projection::getSelection())
			->whereStartDate($e['startDate'])
			->option('for-update')
			->get();

	}

	/**
	 * La période de référence des sources comptables, notée N-1 : le dernier exercice clos avant la
	 * période s'il dure douze mois, sinon les douze derniers mois révolus, lus par date d'écriture. `months`
	 * dit combien de mois de comptabilité la référence couvre : moins de douze quand le premier exercice a
	 * commencé dans la fenêtre, zéro sans exercice.
	 */
	public static function getReference(\Collection $cFinancialYear, string $startDate): array {

		$eFinancialYearClosed = $cFinancialYear->find(fn(\financialYear\FinancialYear $e) => ($e['endDate'] < $startDate and $e->isClosed()), limit: 1, default: new \financialYear\FinancialYear());

		if(
			$eFinancialYearClosed->notEmpty() and
			self::countMonths($eFinancialYearClosed['startDate'], $eFinancialYearClosed['endDate']) === ProjectionSetting::MONTHS
		) {

			return [
				'eFinancialYear' => $eFinancialYearClosed,
				'startDate' => $eFinancialYearClosed['startDate'],
				'endDate' => $eFinancialYearClosed['endDate'],
				'firstDate' => $eFinancialYearClosed['startDate'],
				'months' => ProjectionSetting::MONTHS,
			];

		}

		$window = self::getWindow();

		$firstDate = NULL;

		foreach($cFinancialYear as $eFinancialYear) {

			if($eFinancialYear['startDate'] <= $window['endDate'] and $eFinancialYear['endDate'] >= $window['startDate']) {
				$firstDate = min($firstDate ?? $eFinancialYear['startDate'], $eFinancialYear['startDate']);
			}

		}

		if($firstDate !== NULL) {
			$firstDate = max($firstDate, $window['startDate']);
		}

		return $window + [
			'eFinancialYear' => new \financialYear\FinancialYear(),
			'firstDate' => $firstDate,
			'months' => ($firstDate === NULL) ? 0 : self::countMonths($firstDate, $window['endDate']),
		];

	}

	/** Les douze derniers mois révolus, qui finissent la veille du mois en cours. */
	public static function getWindow(): array {

		$month = \Clock::format('Y-m').'-01';

		return [
			'startDate' => self::shiftMonths($month, -ProjectionSetting::MONTHS),
			'endDate' => self::getEve($month),
		];

	}

	/**
	 * Le préfixe de compte vers la ligne qui le prend, dans le plan des comptes lus. Une ligne réservée
	 * donne ses préfixes à sa ligne de repli quand elle ne s'affiche pas, un compte que le plan redéfinit
	 * va dans la ligne de son sens dans ce plan, et les comptes de classe 7 des articles vendus passent
	 * dans les ventes (règle anti-double compte, charte, point 10).
	 */
	public static function getPartition(array $lines, string $plan, array $salesAccounts = []): array {

		$partition = [];

		foreach(ProjectionSetting::LINES as $line => $description) {

			$target = in_array($line, $lines, TRUE) ? $line : $description['fallback'];

			foreach($description['prefixes'] as $prefix) {
				$partition[$prefix] = $target;
			}

		}

		foreach(ProjectionSetting::PLAN_PREFIXES[$plan] ?? [] as $prefix => $line) {
			$partition[$prefix] = $line;
		}

		foreach($salesAccounts as $account) {
			$partition[(string)$account] = ProjectionLine::SALES;
		}

		return $partition;

	}

	/** La ligne d'un compte : celle de son plus long préfixe. */
	public static function getLineForAccount(string $accountLabel, array $partition): string {

		for($length = strlen($accountLabel); $length > 0; $length--) {

			$prefix = substr($accountLabel, 0, $length);

			if(array_key_exists($prefix, $partition)) {
				return $partition[$prefix];
			}

		}

		throw new \Exception('Account '.$accountLabel.' is outside of classes 6 and 7');

	}

	/**
	 * Les lignes qui s'affichent pour cette structure, dans l'ordre du compte de résultat, d'après le plan
	 * de la période. Le remboursement forfaitaire ne vaut qu'en plan agricole : ailleurs, 741 désigne les
	 * subventions d'exploitation.
	 */
	public static function getLines(?bool $hasVat, string $plan): array {

		$lines = [];

		foreach(ProjectionSetting::LINES as $line => $description) {

			$shown = match($description['scope'] ?? NULL) {
				ProjectionSetting::NON_REDEVABLE => ($hasVat === FALSE and $plan === \financialYear\FinancialYear::AGRICULTURAL),
				ProjectionSetting::ASSOCIATION => ($plan === \financialYear\FinancialYear::ASSOCIATION),
				NULL => TRUE,
			};

			if($shown) {
				$lines[] = $line;
			}

		}

		return $lines;

	}

	/**
	 * La redevabilité de la TVA au début de la période, lue sans présumer : NULL tant que la structure n'a
	 * pas répondu, ou quand la période commence avant le premier changement daté. Une structure à qui la
	 * question ne se pose pas (AMAP, pays sans TVA) se calcule hors taxes.
	 *
	 * Quand le premier exercice commence dans la période, la redevabilité se lit à son début : avant lui,
	 * Ouvretaferme ne tient aucune comptabilité de la structure, et le paramétrage de la TVA date sa
	 * première réponse de ce début.
	 *
	 * @param \Collection $cConfigurationHistory L'historique de `hasVat`, lu une fois par `prepareSettings()` pour cette question et pour `prepareVat()`
	 */
	public static function getHasVat(\structure\Structure $eStructure, string $startDate, string $endDate, \Collection $cFinancialYear, \Collection $cConfigurationHistory): ?bool {

		if($eStructure->conf()->acceptUpdateVat() === FALSE) {
			return TRUE;
		}

		$hasVat = \structure\ConfigurationLib::getHasVatByHistory($eStructure, $cConfigurationHistory, [$startDate])[$startDate];

		if($hasVat === NULL and $cFinancialYear->notEmpty()) {

			$firstDate = $cFinancialYear->last()['startDate'];

			if($firstDate > $startDate and $firstDate <= $endDate) {
				$hasVat = \structure\ConfigurationLib::getHasVatByHistory($eStructure, $cConfigurationHistory, [$firstDate])[$firstDate];
			}

		}

		return $hasVat;

	}

	/** Le plan comptable d'un exercice, celui donné sans exercice. */
	private static function getPlan(\financialYear\FinancialYear $eFinancialYear, string $default): string {
		return $eFinancialYear->empty() ? $default : $eFinancialYear['plan'];
	}

	/**
	 * Les listes de propriétés des panneaux du poste TVA (`ProjectionSetting::VAT_PANELS`) : chacun construit
	 * et enregistre les siennes, sans quoi `build()` effacerait celles de l'autre panneau.
	 */
	public static function getPropertiesUpdate(?string $origin = NULL): array {

		return match($origin) {
			'system' => ['vatSystem', 'vatFrequency'],
			'credit' => ['vatCredit'],
			'deposit' => ['vatDeposit'],
			// Le cadriciel l'appelle sans panneau pour monter `ProjectionPage`, et aucune écriture du prévisionnel ne construit ces hypothèses hors d'un panneau
			NULL => [],
		};

	}

	/**
	 * L'exercice où une période qui commence à cette date lit l'option CA 12 AE : celui qui couvre la date,
	 * sinon le dernier.
	 */
	private static function getFinancialYearAt(\Collection $cFinancialYear, string $date): \financialYear\FinancialYear {

		$eFinancialYear = \vat\VatLib::getFinancialYearContaining($cFinancialYear, $date);

		return ($eFinancialYear->empty() and $cFinancialYear->notEmpty()) ? $cFinancialYear->first() : $eFinancialYear;

	}

	/**
	 * Le dernier jour où le réel simplifié se choisit encore : la fin de l'exercice qui comprend le
	 * 31 décembre 2026, la première CA3 couvrant le mois ou le trimestre qui suit sa clôture (impots.gouv.fr,
	 * relu le 2026-10-30), ou ce 31 décembre sans exercice qui le comprenne.
	 */
	public static function getSimplifiedEnd(\Collection $cFinancialYear): string {

		$eFinancialYear = \vat\VatLib::getFinancialYearContaining($cFinancialYear, ProjectionSetting::VAT_SIMPLIFIED_LAST_DAY);

		return $eFinancialYear->empty() ? ProjectionSetting::VAT_SIMPLIFIED_LAST_DAY : $eFinancialYear['endDate'];

	}

	/**
	 * Un régime et une fréquence qui vont ensemble : le réel normal ne dépose pas d'annuelle, le réel
	 * simplifié ne dépose qu'une annuelle, et seulement jusqu'à sa disparition.
	 */
	public static function acceptVatSystem(string $vatSystem, string $vatFrequency, string $startDate, string $simplifiedEnd): bool {

		return match($vatSystem) {
			Projection::SIMPLIFIE_AGRICOLE => TRUE,
			Projection::REEL_NORMAL => ($vatFrequency !== Projection::ANNUALLY),
			Projection::REEL_SIMPLIFIE => ($vatFrequency === Projection::ANNUALLY and $startDate <= $simplifiedEnd),
		};

	}

	/**
	 * L'année de déclaration d'une CA12A qui contient `$date` : l'année civile, ou sous option (CA 12 AE)
	 * l'exercice qui la contient, sinon l'exercice du début décalé d'autant de fois douze mois. Avec son mois
	 * limite et les mois de ses acomptes.
	 *
	 * L'option se lit sur l'exercice du début et vaut pour toutes les années : le prévisionnel ne connaît pas
	 * de période intercalaire (E3), qu'un changement d'option ouvrirait.
	 */
	private static function getVatYear(\Collection $cFinancialYear, \financialYear\FinancialYear $eFinancialYear, bool $isVatFinancialYear, string $date): array {

		if($isVatFinancialYear === FALSE) {

			$from = substr($date, 0, 4).'-01-01';
			$to = substr($date, 0, 4).'-12-31';

		} else {

			$eFinancialYearContaining = \vat\VatLib::getFinancialYearContaining($cFinancialYear, $date);

			if($eFinancialYearContaining->notEmpty()) {
				$from = $eFinancialYearContaining['startDate'];
				$to = $eFinancialYearContaining['endDate'];
			} else {

				$from = $eFinancialYear['startDate'];

				while($from > $date) {
					$from = self::shiftMonths($from, -ProjectionSetting::MONTHS);
				}

				while(self::shiftMonths($from, ProjectionSetting::MONTHS) <= $date) {
					$from = self::shiftMonths($from, ProjectionSetting::MONTHS);
				}

				$to = self::getEve(self::shiftMonths($from, ProjectionSetting::MONTHS));

			}

		}

		return [
			'from' => $from,
			'to' => $to,
			'limit' => \vat\VatLib::getAgriculturalAnnualLimitMonth($to, $isVatFinancialYear),
			'depositMonths' => \vat\VatLib::getAgriculturalDepositMonths($from, $to),
		];

	}

	/** Les couples [régime, fréquence] qu'accepte une période qui commence à `$startDate`. */
	private static function getVatChoices(string $startDate, string $simplifiedEnd): array {

		$choices = [];

		foreach([Projection::SIMPLIFIE_AGRICOLE, Projection::REEL_NORMAL, Projection::REEL_SIMPLIFIE] as $vatSystem) {
			foreach([Projection::QUARTERLY, Projection::MONTHLY, Projection::ANNUALLY] as $vatFrequency) {
				if(self::acceptVatSystem($vatSystem, $vatFrequency, $startDate, $simplifiedEnd)) {
					$choices[] = [$vatSystem, $vatFrequency];
				}
			}
		}

		return $choices;

	}

	/**
	 * Les hypothèses de TVA de la période (R18, R25), posées en `vat` :
	 * - `isShown` : la structure est redevable et la TVA la concerne, le poste TVA s'affiche ;
	 * - `system`, `frequency` et `credit`, la saisie sinon le calcul, chacun avec son calcul (`computedSystem`,
	 *   `computedFrequency`, `computedCredit`) et la provenance du calcul (`systemSource` : financialYear,
	 *   projection pour la saisie du prévisionnel précédent (`eProjectionPrevious`), normal pour un réel
	 *   simplifié hérité après sa disparition, default ; `creditSource` : declaration, default) ;
	 * - `isSystemEntered`, `isCreditEntered` ;
	 * - `cerfa` et `isComputed`, vrai pour une CA3 et une CA12A, les deux que le prévisionnel calcule ;
	 * - `isVatFinancialYear`, vrai pour une CA12A déposée sur l'exercice (CA 12 AE) ;
	 * - `previous`, la période close avant le début dont le mois limite tombe dans le prévisionnel, ou NULL ;
	 *   au simplifié agricole annuel, l'année d'avant, sauf quand l'année du début est la première redevable ;
	 * - `years`, pour une CA12A, les années de déclaration de celle d'avant le début à celle de la fin, chacune
	 *   avec `from`, `to`, son mois limite (`limit`) et les mois de ses acomptes (`depositMonths`), et
	 *   `hasVatBefore`, la redevabilité brute la veille de chacune, NULL quand l'historique ne la dit pas ;
	 * - les acomptes, vides ici et posés par `prepareVatDeposits()` ;
	 * - `hasVatMonths`, ['AAAA-MM' => redevable ce mois-là] ;
	 * - `simplifiedEnd`, pour la vérification du régime saisi ;
	 * - `choices`, les couples [régime, fréquence] que la période accepte, dans l'ordre du menu.
	 *
	 * Pose aussi `vatPreviousSource`, la déclaration enregistrée de `previous`, lue sans cache : elle se
	 * relit à chaque préparation, une absence ne se garde pas.
	 *
	 * @param \Collection $cConfigurationHistory L'historique de `hasVat`, pour la redevabilité à la veille de chaque année et les mois redevables
	 */
	public static function prepareVat(\structure\Structure $eStructure, Projection $eProjection, \Collection $cFinancialYear, \Collection $cConfigurationHistory): void {

		$eProjection->expects(['startDate', 'endDate', 'vatSystem', 'vatFrequency', 'vatCredit', 'hasVat', 'hasAccounting', 'eProjectionPrevious']);

		$startDate = $eProjection['startDate'];
		$simplifiedEnd = self::getSimplifiedEnd($cFinancialYear);
		$eProjectionPrevious = $eProjection['eProjectionPrevious'];

		$eFinancialYearContaining = \vat\VatLib::getFinancialYearContaining($cFinancialYear, $startDate);
		$eFinancialYear = self::getFinancialYearAt($cFinancialYear, $startDate);

		// Un exercice ouvert avant que son régime soit choisi ne dit rien de celui qui vient : le dernier exercice commencé au plus tard au début qui en porte un le dit
		$eFinancialYearSettings = $cFinancialYear->find(fn(\financialYear\FinancialYear $e) => ($e->hasVatSettings() and $e['startDate'] <= $startDate), limit: 1, default: new \financialYear\FinancialYear());

		// Une saisie dans le prévisionnel précédent annonce le régime qui vient, là où le dernier exercice ne dit que celui qui était (R18)
		if($eFinancialYearContaining->hasVatSettings()) {
			$computedSystem = $eFinancialYearContaining['vatSystem'];
			$computedFrequency = $eFinancialYearContaining['vatFrequency'];
			$systemSource = 'financialYear';
		} else if(
			$eProjectionPrevious->notEmpty() and
			$eProjectionPrevious['vatSystem'] !== NULL and
			$eProjectionPrevious['vatFrequency'] !== NULL and
			self::acceptVatSystem($eProjectionPrevious['vatSystem'], $eProjectionPrevious['vatFrequency'], $startDate, $simplifiedEnd)
		) {
			$computedSystem = $eProjectionPrevious['vatSystem'];
			$computedFrequency = $eProjectionPrevious['vatFrequency'];
			$systemSource = 'projection';
			// La période continue la précédente : l'option CA 12 AE se lit, comme le régime repris, à son début
			$eFinancialYear = self::getFinancialYearAt($cFinancialYear, $eProjectionPrevious['startDate']);
		} else if($eFinancialYearSettings->notEmpty()) {
			$eFinancialYear = $eFinancialYearSettings;
			$computedSystem = $eFinancialYear['vatSystem'];
			$computedFrequency = $eFinancialYear['vatFrequency'];
			$systemSource = 'financialYear';
		} else {
			$computedSystem = Projection::SIMPLIFIE_AGRICOLE;
			$computedFrequency = Projection::ANNUALLY;
			$systemSource = 'default';
		}

		// Hérité d'un exercice, le réel simplifié disparu se lit comme le réel normal qui le remplace (CL-17)
		if($computedSystem === Projection::REEL_SIMPLIFIE and $startDate > $simplifiedEnd) {
			$computedSystem = Projection::REEL_NORMAL;
			$computedFrequency = Projection::QUARTERLY;
			$systemSource = 'normal';
		}

		$system = $eProjection['vatSystem'] ?? $computedSystem;
		$frequency = $eProjection['vatFrequency'] ?? $computedFrequency;

		// Une saisie que l'exercice a rendue incompatible depuis cède au calcul entier, sans quoi le prévisionnel déposerait une déclaration qui n'existe pas
		if(self::acceptVatSystem($system, $frequency, $startDate, $simplifiedEnd) === FALSE) {
			$system = $computedSystem;
			$frequency = $computedFrequency;
		}

		$cerfa = \vat\DeclarationLib::getCerfaBySystem($system, $frequency);
		$isShown = ($eProjection['hasVat'] === TRUE and $eStructure->conf()->acceptUpdateVat());
		$isComputed = ($isShown and in_array($cerfa, [\vat\Declaration::CA3, \vat\Declaration::CA12A], TRUE));
		$isVatFinancialYear = (
			$cerfa === \vat\Declaration::CA12A and
			$eFinancialYear->notEmpty() and
			$eFinancialYear['vatSystem'] === \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE and
			\vat\VatLib::isDeclaredOnFinancialYear($eFinancialYear)
		);

		// Seule une déclaration calculée lit la précédente : le crédit et la TVA d'avant la période n'existent pas ailleurs
		$eDeclaration = ($eProjection['hasAccounting'] and $isComputed) ? \vat\DeclarationLib::getLastDeclaredBefore($startDate) : new \vat\Declaration();

		if(
			$eDeclaration->notEmpty() and
			$eDeclaration['cerfa'] === $cerfa and
			(float)$eDeclaration['data'][$eDeclaration->getCerfaClass()::CARRIED_CREDIT_FIELD] >= \vat\VatLib::getRefundMinimum($eDeclaration['cerfa'], $eDeclaration['to']) and
			(float)$eDeclaration['data'][$eDeclaration->getCerfaClass()::REFUND_REQUESTED_FIELD] === 0.0
		) {
			$computedCredit = Projection::CARRY;
			$creditSource = 'declaration';
		} else {
			$computedCredit = Projection::REFUND;
			$creditSource = 'default';
		}

		$previous = NULL;
		$years = [];
		$hasVatBefore = [];

		if($isComputed and $cerfa === \vat\Declaration::CA12A) {

			$year = self::getVatYear($cFinancialYear, $eFinancialYear, $isVatFinancialYear, $startDate);
			$year = self::getVatYear($cFinancialYear, $eFinancialYear, $isVatFinancialYear, self::getEve($year['from']));

			while($year['from'] <= $eProjection['endDate']) {
				$years[] = $year;
				$year = self::getVatYear($cFinancialYear, $eFinancialYear, $isVatFinancialYear, self::shiftMonths($year['to'], 1));
			}

			// La valeur brute : NULL quand l'historique commence après la veille, ce qui ne fait pas une première année
			$hasVatBefore = array_combine(
				array_column($years, 'from'),
				array_values(\structure\ConfigurationLib::getHasVatByHistory($eStructure, $cConfigurationHistory, array_map(fn(array $year) => self::getEve($year['from']), $years)))
			);

			// Une première année redevable n'a pas d'annuelle avant elle (CGI, art. 1693 bis II)
			if(
				$hasVatBefore[$years[1]['from']] !== FALSE and
				$years[0]['limit'] >= substr($startDate, 0, 7) and
				$years[0]['limit'] <= substr($eProjection['endDate'], 0, 7)
			) {
				$previous = ['from' => $years[0]['from'], 'to' => $years[0]['to'], 'limit' => $years[0]['limit']];
			}

		} else if($isComputed) {

			foreach(\vat\VatLib::splitByFrequency($frequency, self::shiftMonths($startDate, -3), self::getEve($startDate)) as [$from, $to]) {

				$limit = \vat\VatLib::getLimitMonth($system, $frequency, $to);

				if($to < $startDate and $limit >= substr($startDate, 0, 7) and $limit <= substr($eProjection['endDate'], 0, 7)) {
					$previous = ['from' => $from, 'to' => $to, 'limit' => $limit];
				}

			}

		}

		$hasVatMonths = array_fill_keys($eProjection['months'], FALSE);

		if($isComputed) {

			foreach(\structure\ConfigurationLib::getHasVatPeriodsByHistory($eStructure, $cConfigurationHistory, $startDate, $eProjection['endDate']) as [$from, $to]) {
				foreach($eProjection['months'] as $month) {
					if($month.'-01' >= $from and $month.'-01' <= $to) {
						$hasVatMonths[$month] = TRUE;
					}
				}
			}

		}

		$eProjection['vat'] = [
			'isShown' => $isShown,
			'system' => $system,
			'frequency' => $frequency,
			'credit' => $eProjection['vatCredit'] ?? $computedCredit,
			'computedSystem' => $computedSystem,
			'computedFrequency' => $computedFrequency,
			'computedCredit' => $computedCredit,
			'systemSource' => $systemSource,
			'creditSource' => $creditSource,
			'eFinancialYear' => $eFinancialYear,
			'isSystemEntered' => ($system !== $computedSystem or $frequency !== $computedFrequency),
			'isCreditEntered' => ($eProjection['vatCredit'] !== NULL),
			'cerfa' => $cerfa,
			'isComputed' => $isComputed,
			'isVatFinancialYear' => $isVatFinancialYear,
			'previous' => $previous,
			'years' => $years,
			'hasVatBefore' => $hasVatBefore,
			'eDeclaration' => $eDeclaration,
			'deposit' => NULL,
			'computedDeposit' => NULL,
			'depositSource' => NULL,
			'depositBase' => NULL,
			'depositReason' => NULL,
			'isDepositEntered' => FALSE,
			'isDepositAsked' => FALSE,
			'hasVatMonths' => $hasVatMonths,
			'simplifiedEnd' => $simplifiedEnd,
			'choices' => self::getVatChoices($startDate, $simplifiedEnd),
		];

		$eProjection['vatPreviousSource'] = ($previous === NULL) ? NULL : SourceLib::getVatPrevious($eDeclaration, $previous);

	}

	/**
	 * Les acomptes du simplifié agricole annuel (R22 à R24), sur `vat` posé par `prepareVat()`, après la lecture
	 * de la TVA de la référence, dont `$vatByAccount` reprend les comptes 4456 et 4457 (NULL quand elle n'a pas
	 * été lue). Chaque année de `vat.years` gagne :
	 * - `deposit`, le montant de chacun de ses acomptes, ou NULL quand il dépend des flux ou n'est pas connu ;
	 * - `depositType` : amount (le montant), firstYear (la TVA de chaque trimestre, CGI, art. 1693 bis II),
	 *   flows (un cinquième de la TVA des flux de l'année d'avant, qui chevauche la période), unknown ;
	 * - `isEstimated`, vrai pour les acomptes de l'année d'avant le début pris égaux à ceux de l'année (CL-64).
	 *
	 * L'année du début pose aussi `vat.deposit` (la saisie, sinon le calcul), `computedDeposit`,
	 * `depositSource` (declaration, accounting, firstYear, unknown), `depositBase` (la base lue sur l'année
	 * d'avant, ou NULL), `depositReason` (ce que la base décide : share, un cinquième de la TVA due, exempt, la
	 * dispense, nothingDue, une année nulle ou en crédit ; NULL sans base), `isDepositEntered` et `isDepositAsked`.
	 *
	 * Pose `vatPreviousComputedSource` : l'annuelle d'avant le début calculée sur la comptabilité de son
	 * année, moins ses quatre acomptes, quand aucune déclaration ne la dit.
	 */
	private static function prepareVatDeposits(Projection $eProjection, \Collection $cFinancialYear, ?array $vatByAccount): void {

		$eProjection->expects(['vat', 'vatDeposit', 'startDate', 'hasAccounting', 'reference']);

		$eProjection['vatPreviousComputedSource'] = NULL;

		$vat = $eProjection['vat'];

		if($vat['isComputed'] === FALSE or $vat['cerfa'] !== \vat\Declaration::CA12A) {
			return;
		}

		$years = $vat['years'];

		// L'année du début, dont la base se lit sur l'année d'avant, close avant le début
		$isFirstYear = ($vat['hasVatBefore'][$years[1]['from']] === FALSE);
		$base = $isFirstYear ? NULL : self::getVatDepositBase($eProjection, $cFinancialYear, $vatByAccount, $years[0], $vat['eDeclaration']);

		$depositReason = NULL;

		if($isFirstYear) {
			$computedDeposit = NULL;
			$depositSource = 'firstYear';
		} else if($base !== NULL) {

			$computedDeposit = \vat\VatLib::getAgriculturalDeposit($base['due'], $base['dueBeforeAssets']);
			$depositSource = $base['source'];

			if($base['due'] <= 0) {
				$depositReason = 'nothingDue';
			} else if($computedDeposit === 0.0) {
				$depositReason = 'exempt';
			} else {
				$depositReason = 'share';
			}

		} else {
			$computedDeposit = NULL;
			$depositSource = 'unknown';
		}

		$deposit = $eProjection['vatDeposit'] ?? $computedDeposit;

		$years[1] += [
			'deposit' => $deposit,
			'depositType' => ($deposit !== NULL) ? 'amount' : ($isFirstYear ? 'firstYear' : 'unknown'),
			'isEstimated' => FALSE,
		];

		// L'année d'avant le début : rien quand celle du début est la première, sinon d'après sa propre année d'avant
		if($isFirstYear) {

			$years[0] += ['deposit' => 0.0, 'depositType' => 'amount', 'isEstimated' => FALSE];

		} else {

			$baseBefore = NULL;

			// Le dernier acompte d'une année précède son mois limite : il ne tombe dans la période que si l'annuelle y tombe
			if($vat['previous'] !== NULL and $vat['hasVatBefore'][$years[0]['from']] !== FALSE) {

				$yearBefore = [
					'from' => self::shiftMonths($years[0]['from'], -ProjectionSetting::MONTHS),
					'to' => self::getEve($years[0]['from']),
				];

				$eDeclarationBefore = $eProjection['hasAccounting'] ? \vat\DeclarationLib::getDeclaredByPeriod($yearBefore['from'], $yearBefore['to']) : new \vat\Declaration();

				$baseBefore = self::getVatDepositBase($eProjection, $cFinancialYear, $vatByAccount, $yearBefore, $eDeclarationBefore);

			}

			if($baseBefore !== NULL) {
				$years[0] += ['deposit' => \vat\VatLib::getAgriculturalDeposit($baseBefore['due'], $baseBefore['dueBeforeAssets']), 'isEstimated' => FALSE];
			} else {
				// Ce qui a été versé avant le début, le prévisionnel ne le voit pas : l'acompte de l'année le remplace (CL-64)
				$years[0] += ['deposit' => $deposit, 'isEstimated' => TRUE];
			}

			$years[0]['depositType'] = ($years[0]['deposit'] === NULL) ? 'unknown' : 'amount';

		}

		// Les années suivantes ont leur année d'avant dans la période : un cinquième de la TVA de ses flux
		foreach(array_slice(array_keys($years), 2) as $position) {
			$years[$position] += [
				'deposit' => NULL,
				'depositType' => ($vat['hasVatBefore'][$years[$position]['from']] === FALSE) ? 'firstYear' : 'flows',
				'isEstimated' => FALSE,
			];
		}

		$eProjection['vat'] = [
			'years' => $years,
			'deposit' => $deposit,
			'computedDeposit' => $computedDeposit,
			'depositSource' => $depositSource,
			'depositBase' => $base,
			'depositReason' => $depositReason,
			'isDepositEntered' => ($eProjection['vatDeposit'] !== NULL),
			'isDepositAsked' => ($deposit === NULL and $isFirstYear === FALSE),
		] + $vat;

		if(
			$vat['previous'] !== NULL and
			$base !== NULL and
			$base['source'] === 'accounting' and
			$years[0]['deposit'] !== NULL
		) {

			$eProjection['vatPreviousComputedSource'] = [
				'source' => SourceLib::VAT_PREVIOUS_COMPUTED,
				'amount' => round($base['due'] - count($years[0]['depositMonths']) * $years[0]['deposit'], 2),
				'months' => 0,
				'due' => $base['due'],
				'deposit' => $years[0]['deposit'],
				'isEstimated' => $years[0]['isEstimated'],
				'eFinancialYear' => $base['eFinancialYear'],
			];

		}

	}

	/**
	 * Ce que dit l'année `$year`, close avant le début, des acomptes de l'année qui la suit : `due`, sa TVA
	 * due, et `dueBeforeAssets`, celle qui décide de la dispense, avant déduction de la TVA sur
	 * immobilisations. D'après sa CA12A enregistrée, sinon l'exercice clos dans l'année, le « dernier
	 * exercice clos » de BOI-TVA-SECT-80-30-60-20 § 10, sur la TVA rattachée à ses écritures (E1). NULL quand
	 * ni l'une ni l'autre ne la disent.
	 */
	private static function getVatDepositBase(Projection $eProjection, \Collection $cFinancialYear, ?array $vatByAccount, array $year, \vat\Declaration $eDeclaration): ?array {

		if(
			$eDeclaration->notEmpty() and
			$eDeclaration['cerfa'] === \vat\Declaration::CA12A and
			$eDeclaration['from'] === $year['from'] and
			$eDeclaration['to'] === $year['to']
		) {
			// Par la classe de la CA12A elle-même : `getCerfaClass()` rend le type de tous les formulaires, et seule la CA12A porte des acomptes
			return \vat\Ca12a_2025Lib::getDepositBases($eDeclaration['data']) + [
				'source' => 'declaration',
				'eDeclaration' => $eDeclaration,
				'eFinancialYear' => new \financialYear\FinancialYear(),
			];
		}

		$eFinancialYear = $cFinancialYear->find(fn(\financialYear\FinancialYear $e) => (
			$e->isClosed() and
			$e['endDate'] >= $year['from'] and
			$e['endDate'] <= $year['to']
		), limit: 1, default: new \financialYear\FinancialYear());

		if($eFinancialYear->empty()) {
			return NULL;
		}

		// La TVA de la référence vient d'être lue pour les taux, celle de ses immobilisations par la première base qui l'a demandée : elles ne se relisent pas
		$isReference = ($vatByAccount !== NULL and $eProjection['reference']['eFinancialYear']->is($eFinancialYear));

		if($isReference === FALSE) {
			$vatByAccount = array_merge(
				array_values(\journal\OperationLib::getVatByAccount($eFinancialYear, '4456')),
				array_values(\journal\OperationLib::getVatByAccount($eFinancialYear, '4457'))
			);
		}

		// Débit moins crédit : la TVA collectée l'emporte quand elle est due
		$due = round(-array_sum($vatByAccount), 2);

		if($isReference and $eProjection['referenceVatAssets'] !== NULL) {
			$assets = $eProjection['referenceVatAssets'];
		} else {

			$assets = array_sum(\journal\OperationLib::getVatByAccount($eFinancialYear, \account\AccountSetting::VAT_ASSET_CLASS));

			if($isReference) {
				$eProjection['referenceVatAssets'] = $assets;
			}

		}

		return [
			'due' => $due,
			'dueBeforeAssets' => round($due + $assets, 2),
			'source' => 'accounting',
			'eDeclaration' => new \vat\Declaration(),
			'eFinancialYear' => $eFinancialYear,
		];

	}

	/**
	 * Enregistre les hypothèses d'un panneau du poste TVA, dans le prévisionnel qui naît s'il le faut. Une
	 * hypothèse égale au calcul revient à NULL, pour suivre l'exercice s'il change.
	 */
	public static function updateVat(Projection $e, array $properties): void {

		$e->expects(['vat']);

		// L'acompte calculé ne se pose qu'avec les sources (`prepareVatDeposits()`) : sans elles, il vaudrait NULL et une saisie égale ne reviendrait pas au calcul
		if($properties === self::getPropertiesUpdate('deposit')) {
			$e->expects(['vatPreviousComputedSource']);
		}

		$computed = [
			'vatSystem' => $e['vat']['computedSystem'],
			'vatFrequency' => $e['vat']['computedFrequency'],
			'vatCredit' => $e['vat']['computedCredit'],
			'vatDeposit' => $e['vat']['computedDeposit'],
		];

		// Le régime et la fréquence vont ensemble : seuls, chacun suivrait le calcul de l'autre
		if($properties === self::getPropertiesUpdate('system') and $e['vatSystem'] === $computed['vatSystem'] and $e['vatFrequency'] === $computed['vatFrequency']) {
			$e['vatSystem'] = NULL;
			$e['vatFrequency'] = NULL;
		} else if($properties === self::getPropertiesUpdate('credit') and $e['vatCredit'] === $computed['vatCredit']) {
			$e['vatCredit'] = NULL;
		} else if(
			$properties === self::getPropertiesUpdate('deposit') and
			$e['vatDeposit'] !== NULL and
			$computed['vatDeposit'] !== NULL and
			round($e['vatDeposit'], 2) === round($computed['vatDeposit'], 2)
		) {
			$e['vatDeposit'] = NULL;
		}

		Projection::model()->beginTransaction();

			$eProjectionSaved = self::getOrCreate($e);

			$eProjectionSaved->merge($e->extracts($properties));

			self::update($eProjectionSaved, $properties);

		Projection::model()->commit();

	}

	/** Revenir au calcul sur un panneau du poste TVA : ses hypothèses reviennent à NULL, celles de l'autre restent. */
	public static function resetVat(Projection $e, array $properties): void {

		if($e->exists() === FALSE) {
			return;
		}

		Projection::model()->beginTransaction();

			$eProjectionSaved = self::getOrCreate($e);

			foreach($properties as $property) {
				$eProjectionSaved[$property] = NULL;
			}

			self::update($eProjectionSaved, $properties);

		Projection::model()->commit();

	}

	/** Les taux de TVA de la zone de la structure, en nombres, sans le taux inconnu qu'un produit peut porter. */
	public static function getVatRates(?string $vatZone): array {
		return array_values(array_unique(array_map(floatval(...), array_filter(\product\ProductSetting::getVatRatesByZone($vatZone), fn(int|float|null $rate) => $rate !== NULL))));
	}

	/**
	 * Tout ce que l'écran montre du prévisionnel, posé sur l'élément : les sources de chaque ligne, sa
	 * valeur retenue, ses signaux, les totaux, les soldes, l'en-tête de Résultat et la cascade.
	 */
	public static function prepare(\structure\Structure $eStructure, Projection $eProjection): void {

		self::prepareSettings($eStructure, $eProjection);
		self::prepareSources($eStructure, $eProjection);
		self::prepareCalculation($eProjection);

	}

	/**
	 * Le prévisionnel que relit une écriture, né s'il le fallait (`getOrCreate()`), reprend ce que `$eProjectionPrepared`
	 * portait avant elle, sans rien remplacer de ce que la rangée relue porte. Une ligne, ses mois et un investissement
	 * ne sont ni un réglage ni une source : il ne reste qu'à préparer ce qui manquait, et toujours à refaire le calcul
	 * (`prepareCalculation()`), que l'écriture a changé.
	 */
	public static function prepareFrom(Projection $eProjection, Projection $eProjectionPrepared): void {
		$eProjection->add($eProjectionPrepared->getArrayCopy());
	}

	/**
	 * Le prévisionnel relu après la saisie de l'acompte, sur `$eProjectionPrepared`, préparé avant elle par `prepareSettings()`
	 * et `prepareSources()` pour la comparer au calcul. L'acompte saisi n'entre que dans la TVA (`prepareVatDeposits()`) :
	 * les réglages et les sources se reprennent, la TVA se refait sur la rangée relue, puis le calcul.
	 */
	public static function prepareAfterDeposit(\structure\Structure $eStructure, Projection $eProjection, Projection $eProjectionPrepared): void {

		self::prepareFrom($eProjection, $eProjectionPrepared);

		// `prepareVatDeposits()` complète les années de `vat` sans rien y remplacer : elle repart de la TVA telle que `prepareVat()` la pose
		self::prepareVat($eStructure, $eProjection, $eProjection['cFinancialYear'], $eProjection['cConfigurationHistory']);
		self::prepareVatDeposits($eProjection, $eProjection['cFinancialYear'], $eProjection['vatByAccount']);

		self::prepareCalculation($eProjection);

	}

	/**
	 * Les réglages du prévisionnel, posés sur l'élément : exercices, redevabilité de la TVA, plan comptable,
	 * référence, lignes, mois et hypothèses de TVA. Ils suffisent à la question de la TVA, à la vérification
	 * du régime et du crédit, et à celle d'un investissement ; l'acompte calculé vient des sources.
	 *
	 * Pose aussi `eProjectionPrevious`, le prévisionnel sur lequel la période s'enchaîne (`getPrevious()`), lu sans
	 * être préparé : son régime saisi suffit à `prepareVat()`, `prepareSources()` le prépare.
	 *
	 * @param Projection $eProjectionShared La période suivante, quand ce prévisionnel se prépare pour elle (`preparePrevious()`) :
	 * les exercices et l'historique de la TVA, qui ne dépendent pas de la période, se reprennent sur elle
	 */
	public static function prepareSettings(\structure\Structure $eStructure, Projection $eProjection, Projection $eProjectionShared = new Projection()): void {

		$eProjection->expects(['startDate', 'endDate']);

		$hasAccounting = $eStructure->hasAccounting();

		if($eProjectionShared->notEmpty()) {
			$cFinancialYear = $eProjectionShared['cFinancialYear'];
			$cConfigurationHistory = $eProjectionShared['cConfigurationHistory'];
		} else {
			$cFinancialYear = $hasAccounting ? \financialYear\FinancialYearLib::getAll() : new \Collection();
			// Sans la question de la TVA, `getHasVat()` rend TRUE et `prepareVat()` ne calcule aucune déclaration : l'historique n'a rien à dire
			$cConfigurationHistory = $eStructure->conf()->acceptUpdateVat() ? \structure\ConfigurationHistoryLib::getByField($eStructure, 'hasVat') : new \Collection();
		}

		$eFinancialYearLast = $cFinancialYear->empty() ? new \financialYear\FinancialYear() : $cFinancialYear->first();

		$hasVat = self::getHasVat($eStructure, $eProjection['startDate'], $eProjection['endDate'], $cFinancialYear, $cConfigurationHistory);

		$eFinancialYearPlan = $cFinancialYear->find(fn(\financialYear\FinancialYear $e) => ($e['startDate'] <= $eProjection['startDate'] and $e['endDate'] >= $eProjection['startDate']), limit: 1, default: $eFinancialYearLast);
		// Sans exercice, le plan que prendra le premier, agricole par défaut (financialYear.yml)
		$plan = self::getPlan($eFinancialYearPlan, \financialYear\FinancialYear::AGRICULTURAL);
		$isAssociation = ($plan === \financialYear\FinancialYear::ASSOCIATION);

		$reference = self::getReference($cFinancialYear, $eProjection['startDate']);
		$lines = self::getLines($hasVat, $plan);

		$eProjection->merge([
			'cFinancialYear' => $cFinancialYear,
			'cConfigurationHistory' => $cConfigurationHistory,
			'eProjectionPrevious' => self::getPrevious($eProjection),
			'hasAccounting' => $hasAccounting,
			'hasVat' => $hasVat,
			'plan' => $plan,
			'isIndividual' => $eStructure->isIndividual(),
			'isAssociation' => $isAssociation,
			'isCashReceipts' => $eFinancialYearLast->isCashReceipts(),
			'reference' => $reference,
			'isReferenceClosed' => $reference['eFinancialYear']->notEmpty(),
			'months' => self::getMonths($eProjection['startDate']),
			'eFinancialYearCurrent' => $cFinancialYear->find(fn(\financialYear\FinancialYear $e) => ($e['startDate'] <= \Clock::date() and $e['endDate'] >= \Clock::date()), limit: 1, default: $eFinancialYearLast),
			'lines' => $lines,
			'cFinancialYearIrregular' => $cFinancialYear->find(fn(\financialYear\FinancialYear $e) => (
				$e['startDate'] <= $eProjection['endDate'] and
				$e['endDate'] >= $eProjection['startDate'] and
				self::countMonths($e['startDate'], $e['endDate']) !== ProjectionSetting::MONTHS
			)),
		]);

		foreach($eProjection['cFinancialYearIrregular'] as $eFinancialYear) {
			$eFinancialYear['months'] = self::countMonths($eFinancialYear['startDate'], $eFinancialYear['endDate']);
			$eFinancialYear['isCurrent'] = ($eFinancialYear['startDate'] <= \Clock::date() and $eFinancialYear['endDate'] >= \Clock::date());
		}

		self::prepareVat($eStructure, $eProjection, $cFinancialYear, $cConfigurationHistory);
		$eProjection['vatRates'] = self::getVatRates($eStructure->getVatZone());

	}

	/**
	 * Le prévisionnel sur lequel la période s'enchaîne, rangé ou non, vide quand elle ne s'enchaîne pas. Une période
	 * s'enchaîne quand sa veille n'est pas passée : la période précédente n'est pas finie, et sa fin prévue ouvre
	 * celle-ci, son `after` en règle la TVA d'avant le début et son régime saisi vaut quand l'exercice n'en dit
	 * rien (décidé le 2026-11-01).
	 *
	 * Une veille passée a ses livres, son solde saisi ou zéro, et la période d'avant n'est plus ouvrable : personne
	 * ne la relit ni ne la corrige. La première période ouvrable commence au plus tard aujourd'hui (`getPeriods()`),
	 * si bien que la précédente d'une période enchaînée ne s'enchaîne jamais : la lecture ne remonte que d'une période.
	 */
	private static function getPrevious(Projection $eProjection): Projection {

		if(self::getEve($eProjection['startDate']) < \Clock::date()) {
			return new Projection();
		}

		return self::getByStartDate(self::shiftMonths($eProjection['startDate'], -ProjectionSetting::MONTHS));

	}

	/**
	 * Les sources du prévisionnel préparé par `prepareSettings()`, posées sur l'élément : prévisions, séries,
	 * ventes, référence comptable, amortissements, emprunts, soldes, acomptes de TVA et réalisé en banque
	 * (`actualSource`). Les actions de ligne et d'investissement n'écrivent rien de ce qu'elles lisent, celles de
	 * TVA si : l'acompte calculé dépend des hypothèses de TVA.
	 *
	 * Une période enchaînée (`eProjectionPrevious`) prépare aussi la précédente (`preparePrevious()`), et en tire
	 * `openingProjectionSource` et `vatPreviousProjectionSource`, NULL sinon.
	 *
	 * @param Projection $eProjectionShared La période suivante, quand ce prévisionnel se prépare pour elle : les sources
	 * qui ne dépendent pas de la période se reprennent sur elle (`acceptShared()`), et celles qui ne passent pas
	 * en banque ne se lisent pas, la période suivante ne lisant que la trésorerie de celle-ci
	 */
	public static function prepareSources(\structure\Structure $eStructure, Projection $eProjection, Projection $eProjectionShared = new Projection()): void {

		$eProjection->expects(['cFinancialYear', 'hasAccounting', 'hasVat', 'isAssociation', 'plan', 'lines', 'reference', 'vat', 'eProjectionPrevious']);

		$cFinancialYear = $eProjection['cFinancialYear'];
		$hasAccounting = $eProjection['hasAccounting'];
		$isAssociation = $eProjection['isAssociation'];
		$reference = $eProjection['reference'];
		$isPrevious = $eProjectionShared->notEmpty();

		if(self::acceptShared($eProjection, $eProjectionShared)) {

			$propertiesShared = ['privateVatRate', 'salesSource', 'salesProfile', 'isLoanActive', 'cLoan', 'partitionPeriod', 'referenceTotals', 'vatByAccount', 'referenceVatRates', 'referenceProfiles', 'covered', 'isReferenceInvoiceDate', 'financialExpensesOutsideLoans', 'ownerBankSource', 'referenceVatAssets'];

			$eProjection->merge($eProjectionShared->extracts($propertiesShared));

		} else {
			self::prepareReferenceSources($eStructure, $eProjection);
		}

		$season = (int)substr(self::shiftMonths($eProjection['startDate'], ProjectionSetting::MONTHS / 2), 0, 4);

		$eProjection['forecastSource'] = SourceLib::getForecast($eStructure, $season, $eProjection['privateVatRate']);
		$eProjection['seriesSource'] = SourceLib::getSeries($eStructure, $season, $eProjection['privateVatRate']);

		$isLoanActive = $eProjection['isLoanActive'];
		$cLoan = $eProjection['cLoan'];

		$eProjection['loansSource'] = SourceLib::getLoans($cLoan, $eProjection['startDate'], $eProjection['endDate'], $eProjection['financialExpensesOutsideLoans']);

		if($hasAccounting) {

			// Les deux soldes à la veille se lisent sur les mêmes exercices, dont les à-nouveaux ne se cherchent qu'une fois
			$balanceYears = SourceLib::getBalanceYears($cFinancialYear, $eProjection['startDate']);

			// L'amortissement et l'emploi des fonds dédiés ne passent pas en banque, l'emprunt absent de l'échéancier n'est qu'un avis de l'écran
			$eProjection['amortizationSource'] = $isPrevious ? NULL : SourceLib::getAmortization($cFinancialYear, $eProjection['startDate'], $eProjection['endDate']);
			$eProjection['dedicatedFundsSource'] = ($isAssociation and $isPrevious === FALSE) ? SourceLib::getDedicatedFunds($cFinancialYear, $eProjection['startDate']) : NULL;
			$eProjection['isLoansMissing'] = (
				$isPrevious === FALSE and
				$isLoanActive and
				$cLoan->empty() and
				SourceLib::hasLoansInAccounting($balanceYears)
			);
			$eProjection['openingBalanceSource'] = SourceLib::getOpeningBalance($cFinancialYear, $eProjection['startDate'], $balanceYears);

		} else {

			$eProjection['amortizationSource'] = NULL;
			$eProjection['dedicatedFundsSource'] = NULL;
			$eProjection['isLoansMissing'] = FALSE;
			$eProjection['openingBalanceSource'] = NULL;

		}

		self::prepareVatDeposits($eProjection, $cFinancialYear, $eProjection['vatByAccount']);

		// Sans emprunt saisi, la ligne des charges financières reste l'entrée vers l'échéancier (F2)
		$eProjection['isLoansEmpty'] = ($isLoanActive and $cLoan->empty() and $eProjection['isLoansMissing'] === FALSE);

		$eProjection['actualSource'] = TreasuryLib::getActualSource($eProjection, $cFinancialYear, $eProjection['partitionPeriod']);

		$eProjectionPrevious = $eProjection['eProjectionPrevious'];

		if($eProjectionPrevious->notEmpty()) {

			self::preparePrevious($eStructure, $eProjectionPrevious, $eProjection);

			$eProjection['openingProjectionSource'] = SourceLib::getOpeningProjection($eProjectionPrevious);
			$eProjection['vatPreviousProjectionSource'] = ($eProjection['vat']['previous'] === NULL) ? NULL : SourceLib::getVatPreviousProjection($eProjectionPrevious, $eProjection['vat']['previous']);

		} else {
			$eProjection['openingProjectionSource'] = NULL;
			$eProjection['vatPreviousProjectionSource'] = NULL;
		}

	}

	/**
	 * Les sources qui ne dépendent pas de la période, sur l'élément préparé par `prepareSettings()` : ventes livrées et
	 * leur profil (la fenêtre des douze derniers mois révolus), emprunts, et tout ce qui se lit sur la référence
	 * comptable, totaux, taux, profils, compte de l'exploitant et charges financières hors emprunts.
	 */
	private static function prepareReferenceSources(\structure\Structure $eStructure, Projection $eProjection): void {

		$cFinancialYear = $eProjection['cFinancialYear'];
		$plan = $eProjection['plan'];
		$reference = $eProjection['reference'];
		$lines = $eProjection['lines'];

		$eProjection['privateVatRate'] = \plant\ForecastLib::getPrivateVatRate($eStructure, $eProjection['hasVat']);
		$eProjection['salesSource'] = SourceLib::getSales($eStructure, self::getWindow());
		$eProjection['salesProfile'] = SourceLib::getSalesProfile($eStructure, self::getWindow());

		$eProjection['isLoanActive'] = \loan\LoanSetting::isActive($eStructure);
		$eProjection['cLoan'] = $eProjection['isLoanActive'] ? \loan\LoanLib::getAll() : new \Collection();

		$eProjection['vatByAccount'] = NULL;
		// La TVA sur immobilisations de la référence, NULL tant qu'aucune base d'acompte ne l'a lue : `getVatDepositBase()` la lit à la première demande sur l'exercice de référence, puis elle se reprend, y compris dans la période précédente
		$eProjection['referenceVatAssets'] = NULL;

		if($eProjection['hasAccounting'] === FALSE) {

			$eProjection['referenceTotals'] = NULL;
			$eProjection['referenceProfiles'] = NULL;
			$eProjection['referenceVatRates'] = array_fill_keys($lines, NULL);
			$eProjection['covered'] = [];
			$eProjection['isReferenceInvoiceDate'] = FALSE;
			$eProjection['financialExpensesOutsideLoans'] = NULL;
			$eProjection['ownerBankSource'] = NULL;
			$eProjection['partitionPeriod'] = [];

			return;

		}

		// Les comptes se rangent selon le plan qui les a écrits, qu'un exercice peut changer au suivant
		if($reference['eFinancialYear']->notEmpty()) {
			$eFinancialYearReference = $reference['eFinancialYear'];
		} else {
			$eFinancialYearReference = $cFinancialYear->find(fn(\financialYear\FinancialYear $e) => ($reference['firstDate'] !== NULL and $e['startDate'] <= $reference['firstDate'] and $e['endDate'] >= $reference['firstDate']), limit: 1, default: new \financialYear\FinancialYear());
		}

		$planReference = self::getPlan($eFinancialYearReference, $plan);
		$salesAccounts = SourceLib::getSalesAccounts($eStructure, $reference);
		$partition = self::getPartition($lines, $planReference, $salesAccounts);

		// Le réalisé de la période se range dans le plan de la période, que celui de la référence peut ne pas être
		$eProjection['partitionPeriod'] = self::getPartition($lines, $plan, $salesAccounts);

		$cOperationReference = SourceLib::getReferenceOperations($reference);

		$eProjection['referenceTotals'] = SourceLib::getReferenceTotals($cOperationReference, $partition);

		// Les exercices qui recoupent la référence bornent ses lectures par date d'écriture
		$cFinancialYearReference = $cFinancialYear->find(fn(\financialYear\FinancialYear $e) => ($e['startDate'] <= $reference['endDate'] and $e['endDate'] >= $reference['startDate']));

		// Une requête par préfixe : un `LIKE` sur un seul préfixe garde l'index de l'exercice et du compte, deux préfixes réunis le perdraient.
		// Les taux se lisent sur les mêmes écritures que les montants qu'ils divisent : l'exercice clos, ou les douze mois par date d'écriture.
		if($eProjection['vat']['isComputed'] and $eProjection['referenceTotals'] !== NULL) {

			$vatByAccount = [];

			foreach(['4456', '4457'] as $vatPrefix) {

				$vatByPrefix = $reference['eFinancialYear']->notEmpty() ?
					\journal\OperationLib::getVatByAccount($reference['eFinancialYear'], $vatPrefix) :
					\journal\OperationLib::getVatByAccountBetween($reference['startDate'], $reference['endDate'], $vatPrefix, $cFinancialYearReference);

				foreach($vatByPrefix as $accountLabel => $vat) {
					$vatByAccount[$accountLabel] = ($vatByAccount[$accountLabel] ?? 0.0) + $vat;
				}

			}

			$eProjection['vatByAccount'] = $vatByAccount;
			$eProjection['referenceVatRates'] = SourceLib::getReferenceVatRates($vatByAccount, $partition, $eProjection['referenceTotals'], $lines);

		} else {
			$eProjection['referenceVatRates'] = array_fill_keys($lines, NULL);
		}

		// Le mois d'une écriture est celui de sa date, la facture à l'engagement : la référence le dit d'après ses propres exercices, pas d'après le dernier
		$eProjection['referenceProfiles'] = SourceLib::getReferenceProfiles(SourceLib::getReferenceMonths($reference, $cFinancialYearReference), $partition, $planReference);
		$eProjection['covered'] = self::getCovered($reference['firstDate'], $reference['endDate']);
		$eProjection['isReferenceInvoiceDate'] = $cFinancialYearReference->find(fn(\financialYear\FinancialYear $e) => $e->isAccrualEnabled(), limit: 1, default: new \financialYear\FinancialYear())->notEmpty();
		$eProjection['financialExpensesOutsideLoans'] = SourceLib::getFinancialExpensesOutsideLoans($cOperationReference, $partition, $reference, $planReference);
		$eProjection['ownerBankSource'] = SourceLib::getOwnerBank($reference, $cFinancialYearReference);

	}

	/**
	 * Les sources de la référence se reprennent sur la période suivante quand elles se liraient de la même façon : même
	 * référence, même plan, mêmes lignes, même redevabilité, que les lignes ne disent pas seules (TRUE et NULL en donnent
	 * les mêmes), et même calcul de la déclaration, dont dépendent les taux de la référence.
	 */
	private static function acceptShared(Projection $eProjection, Projection $eProjectionShared): bool {

		return (
			$eProjectionShared->notEmpty() and
			$eProjectionShared['reference']['eFinancialYear']->is($eProjection['reference']['eFinancialYear']) and
			array_diff_key($eProjectionShared['reference'], ['eFinancialYear' => TRUE]) === array_diff_key($eProjection['reference'], ['eFinancialYear' => TRUE]) and
			$eProjectionShared['plan'] === $eProjection['plan'] and
			$eProjectionShared['lines'] === $eProjection['lines'] and
			$eProjectionShared['hasVat'] === $eProjection['hasVat'] and
			$eProjectionShared['vat']['isComputed'] === $eProjection['vat']['isComputed']
		);

	}

	/**
	 * Le prévisionnel de la période précédente, préparé pour la période suivante `$eProjectionShared` : ses réglages et
	 * ses sources, puis sa trésorerie, prévue et recalée. Sa trésorerie est donc celle de son écran ; ce qui ne passe
	 * pas en banque, amortissements et fonds dédiés, ne se lit pas, et ses autres lignes ne valent rien hors d'elle.
	 */
	private static function preparePrevious(\structure\Structure $eStructure, Projection $eProjection, Projection $eProjectionShared): void {

		self::prepareSettings($eStructure, $eProjection, $eProjectionShared);
		self::prepareSources($eStructure, $eProjection, $eProjectionShared);
		self::prepareTreasuryCalculation($eProjection);

	}

	/**
	 * Le prévisionnel calculé sur ses réglages et ses sources (`prepareSettings()`, `prepareSources()`) : les
	 * lignes enregistrées et les investissements se lisent, puis chaque ligne, les totaux, la trésorerie, le
	 * réalisé recalé, les postes, les parts et la cascade se calculent sans autre lecture.
	 */
	public static function prepareCalculation(Projection $eProjection): void {

		self::prepareTreasuryCalculation($eProjection);
		self::prepareTotals($eProjection);
		self::prepareGroups($eProjection);
		self::prepareShare($eProjection);
		self::prepareCascade($eProjection);

	}

	/**
	 * La part du calcul qui mène à la trésorerie, prévue et recalée : les lignes, les investissements, `treasury` et
	 * `treasury['actual']`. C'est tout ce que lit la période suivante d'une période enchaînée (`preparePrevious()`).
	 */
	private static function prepareTreasuryCalculation(Projection $eProjection): void {

		$eProjection->expects(['lines', 'vat', 'actualSource']);

		$lines = $eProjection['lines'];

		$cProjectionLineSaved = $eProjection->exists() ? ProjectionLineLib::getByProjection($eProjection) : new \Collection();
		$monthsEntered = $eProjection->exists() ? ProjectionLineLib::getMonthsByProjection($eProjection) : [];
		$sources = SourceLib::getByLines($eProjection);

		$cProjectionLine = new \Collection();
		$cProjectionLineTreasury = new \Collection();

		foreach([...$lines, ...array_keys(ProjectionSetting::TREASURY_LINES)] as $line) {

			// La TVA d'avant la période n'existe que si une période close avant le début se verse pendant le prévisionnel
			if($line === ProjectionLine::VAT_PREVIOUS and $eProjection['vat']['previous'] === NULL) {
				continue;
			}

			$eProjectionLine = $cProjectionLineSaved->offsetExists($line) ? $cProjectionLineSaved[$line] : new ProjectionLine([
				'projection' => $eProjection,
				'line' => $line,
				'month' => 0,
				'amount' => NULL,
				'variationPercent' => NULL,
				'computed' => NULL,
				'source' => NULL,
				'isSplitEqual' => FALSE,
				'vatRate' => NULL,
				'comment' => NULL,
				'updatedAt' => NULL,
			]);

			$eProjectionLine['monthsEntered'] = $monthsEntered[$line] ?? NULL;

			// `save()` relit la période du prévisionnel de la ligne, qui est celui qu'on prépare
			$eProjectionLine['projection'] = $eProjection;

			self::prepareLine($eProjection, $eProjectionLine, $sources[$line]);

			if(array_key_exists($line, ProjectionSetting::TREASURY_LINES)) {
				$cProjectionLineTreasury[$line] = $eProjectionLine;
			} else {
				$cProjectionLine[$line] = $eProjectionLine;
			}

		}

		$eProjection['cProjectionLine'] = $cProjectionLine;
		$eProjection['cProjectionLineTreasury'] = $cProjectionLineTreasury;

		self::prepareInvestments($eProjection);
		TreasuryLib::prepare($eProjection);
		TreasuryLib::prepareActual($eProjection);

	}

	/**
	 * Les investissements prévus (R32), chacun à son mois. Ils sortent hors taxes comme une ligne de charge, et
	 * leur TVA se déduit à part (`investmentVat`), comme celle d'une charge (R14) : seulement quand la
	 * déclaration se calcule, et dans un mois où la structure est redevable (CL-69). Une période ne reprend
	 * pas ceux de la précédente, dont la TVA vient de sa déclaration ou de la comptabilité (CL-70).
	 *
	 * Pose `cProjectionInvestment`, chacun avec `monthKey` ('AAAA-MM'), `vat` et `amountIncludingVat` (NULL
	 * sans TVA déduite) ; `investmentsByMonth` et `investmentVat`, ['AAAA-MM' => montant].
	 */
	private static function prepareInvestments(Projection $eProjection): void {

		$cProjectionInvestment = $eProjection->exists() ? ProjectionInvestmentLib::getByProjection($eProjection) : new \Collection();

		$investmentsByMonth = array_fill_keys($eProjection['months'], 0.0);
		$investmentVat = array_fill_keys($eProjection['months'], 0.0);

		foreach($cProjectionInvestment as $eProjectionInvestment) {

			$month = $eProjection['months'][$eProjectionInvestment['month'] - 1];

			if($eProjection['vat']['isComputed'] and $eProjection['vat']['hasVatMonths'][$month]) {
				$vat = round($eProjectionInvestment['amount'] * $eProjectionInvestment['vatRate'] / 100, 2);
				$amountIncludingVat = round($eProjectionInvestment['amount'] + $vat, 2);
			} else {
				$vat = NULL;
				$amountIncludingVat = NULL;
			}

			$eProjectionInvestment->merge([
				'monthKey' => $month,
				'vat' => $vat,
				'amountIncludingVat' => $amountIncludingVat,
			]);

			$investmentsByMonth[$month] += $eProjectionInvestment['amount'];
			$investmentVat[$month] += $vat ?? 0.0;

		}

		$eProjection->merge([
			'cProjectionInvestment' => $cProjectionInvestment,
			'investmentsByMonth' => array_map(fn(float $amount) => round($amount, 2), $investmentsByMonth),
			'investmentVat' => array_map(fn(float $amount) => round($amount, 2), $investmentVat),
		]);

	}

	/**
	 * Ce que vaut une ligne : la saisie quand elle existe, en montant ou en évolution sur la référence, ou
	 * mois par mois (R10), sinon la source choisie, la première disponible à défaut. Une saisie garde ce que
	 * le calcul valait à son moment (`computed`) : quand il a changé depuis, la ligne le signale au lieu de
	 * bouger.
	 *
	 * Une ligne saisie mois par mois se découpe comme elle a été saisie. Les autres se découpent par défaut
	 * (`getSplit()`), ou à parts égales quand la structure l'a choisi (R13) sur une ligne dont le découpage
	 * par défaut suit un profil : ailleurs, les parts égales ne seraient pas un choix.
	 *
	 * Une ligne de trésorerie n'a pas de référence, donc pas d'évolution, et vaut zéro sans source ni saisie,
	 * sauf quand l'écran la demande (`isAsked()`, R31).
	 */
	public static function prepareLine(Projection $eProjection, ProjectionLine $eProjectionLine, array $sources): void {

		$line = $eProjectionLine['line'];
		$description = ProjectionSetting::getDescription($line);
		$isTreasury = array_key_exists($line, ProjectionSetting::TREASURY_LINES);

		// Une source retenue qui n'est plus disponible laisse la place à la première qui l'est
		if($eProjectionLine['source'] !== NULL and array_key_exists($eProjectionLine['source'], $sources)) {
			$source = $sources[$eProjectionLine['source']];
		} else {
			$source = ($sources === []) ? NULL : $sources[array_key_first($sources)];
		}

		if(($description['source'] ?? TRUE) === FALSE) {
			$calculated = 0.0;
		} else if($source !== NULL) {
			$calculated = $source['amount'];
		} else if($isTreasury and self::isAsked($eProjection, $line) === FALSE) {
			$calculated = 0.0;
		} else {
			$calculated = NULL;
		}

		$reference = ($isTreasury === FALSE and $eProjection['isReferenceClosed'] and $eProjection['referenceTotals'] !== NULL) ? $eProjection['referenceTotals'][$line] : NULL;

		$isMonthly = FALSE;

		if($eProjectionLine['variationPercent'] !== NULL and $reference !== NULL) {
			$value = round($reference * (1 + $eProjectionLine['variationPercent'] / 100), 2);
			$current = $reference;
		} else if($eProjectionLine['amount'] !== NULL) {
			$value = $eProjectionLine['amount'];
			$current = $calculated;
		} else if($eProjectionLine['monthsEntered'] !== NULL) {
			$value = round(array_sum($eProjectionLine['monthsEntered']), 2);
			$current = $calculated;
			$isMonthly = TRUE;
		} else {
			$value = $calculated;
			$current = $calculated;
		}

		$isEntered = ($eProjectionLine['amount'] !== NULL or ($eProjectionLine['variationPercent'] !== NULL and $reference !== NULL) or $isMonthly);

		$eProjectionLine->merge([
			'product' => $description['product'],
			'bank' => $description['bank'],
			'group' => $description['group'],
			'sources' => $sources,
			'chosen' => $source,
			'calculated' => $calculated,
			'value' => $value,
			'reference' => $reference,
			'isEntered' => $isEntered,
			'isChanged' => ($isEntered and self::isDifferent($eProjectionLine['computed'], $current)),
			'acceptPercent' => ($reference !== NULL),
			// Un découvert à l'ouverture est un solde, pas un montant à vérifier (CL-29), et la TVA d'avant la période un montant déclaré
			'signal' => ($isEntered or in_array($line, [ProjectionLine::OPENING_BALANCE, ProjectionLine::VAT_PREVIOUS])) ? NULL : self::getSignal($source),
			'variation' => self::getVariation($value, $reference, $description['product']),
			'isLoansMissing' => ($line === ProjectionLine::FINANCIAL_EXPENSES and $eProjection['isLoansMissing']),
			'isLoansEmpty' => ($line === ProjectionLine::FINANCIAL_EXPENSES and $eProjection['isLoansEmpty']),
		]);

		self::prepareLineVatRate($eProjection, $eProjectionLine);

		$splitDefault = self::getSplit($eProjection, $eProjectionLine);
		$acceptSplitEqual = ($isMonthly === FALSE and in_array($splitDefault['type'], ['reference', 'sales']));

		if($isMonthly) {

			$split = [
				'type' => 'months',
				'covered' => 0,
				'weights' => NULL,
				'isInvoiceDate' => FALSE,
			];

			// Les mois saisis sont rangés par leur position dans la période, de 1 à 12
			$months = [];

			foreach($eProjection['months'] as $position => $month) {
				$months[$month] = $eProjectionLine['monthsEntered'][$position + 1];
			}

		} else {

			if($eProjectionLine['isSplitEqual'] and $acceptSplitEqual) {
				$split = [
					'type' => 'equal',
					'covered' => 0,
					'weights' => NULL,
					'isInvoiceDate' => FALSE,
				];
			} else {
				$split = $splitDefault;
			}

			// Un solde se lit à une date, il ne se répartit pas
			$months = ($split['type'] === 'stock') ? NULL : self::split($value, $split['weights'], $eProjection['months']);

		}

		$eProjectionLine->merge([
			'split' => $split,
			'splitDefault' => $splitDefault,
			'acceptSplitEqual' => $acceptSplitEqual,
			'isMonthly' => $isMonthly,
			'months' => $months,
		]);

	}

	/**
	 * Le taux de TVA d'une ligne du résultat qui passe en banque, quand le prévisionnel calcule une CA3 ou une CA12A :
	 * la saisie, sinon le taux de la référence, sinon le défaut (Q3). `vatRate` reste la saisie, telle
	 * qu'elle s'enregistre ; `vatRateValue` est le taux retenu, `vatRateComputed` celui que la ligne aurait
	 * sans saisie, et `vatRateSource` dit d'où vient le taux retenu (entered, reference, default). Les trois
	 * valent NULL ailleurs, où aucun taux ne joue.
	 */
	private static function prepareLineVatRate(Projection $eProjection, ProjectionLine $eProjectionLine): void {

		$line = $eProjectionLine['line'];

		if(
			$eProjection['vat']['isComputed'] === FALSE or
			array_key_exists($line, ProjectionSetting::LINES) === FALSE or
			ProjectionSetting::LINES[$line]['bank'] === FALSE
		) {
			$eProjectionLine->merge([
				'vatRateValue' => NULL,
				'vatRateComputed' => NULL,
				'vatRateSource' => NULL,
			]);
			return;
		}

		$reference = $eProjection['referenceVatRates'][$line];

		$computed = $reference ?? match($line) {
			ProjectionLine::SALES => $eProjection['privateVatRate'],
			ProjectionLine::PURCHASES, ProjectionLine::EXTERNAL_SERVICES => ProjectionSetting::VAT_RATE_PURCHASES,
			default => ProjectionSetting::VAT_RATE_OTHER,
		};

		if($eProjectionLine['vatRate'] !== NULL) {
			$source = 'entered';
		} else if($reference !== NULL) {
			$source = 'reference';
		} else {
			$source = 'default';
		}

		$eProjectionLine->merge([
			'vatRateValue' => $eProjectionLine['vatRate'] ?? $computed,
			'vatRateComputed' => $computed,
			'vatRateSource' => $source,
		]);

	}

	/**
	 * Les lignes du résultat qui portent un taux de TVA quand la déclaration se calcule (`prepareLineVatRate()`) :
	 * celles qui passent en banque.
	 */
	public static function getProjectionLinesWithVatRate(Projection $eProjection): \Collection {

		$eProjection->expects(['cProjectionLine']);

		return $eProjection['cProjectionLine']->find(fn(ProjectionLine $eProjectionLine) => $eProjectionLine['bank']);

	}

	/**
	 * Une ligne de trésorerie que l'écran demande même sans source : le solde d'ouverture, sans lequel aucun
	 * mois ne se calcule (CL-26), et les prélèvements d'une structure individuelle, qui prélève presque
	 * toujours (R31), et la TVA d'avant la période, qui ne s'affiche que lorsqu'elle se verse pendant le
	 * prévisionnel. Les autres valent zéro tant qu'elles ne sont pas saisies.
	 */
	public static function isAsked(Projection $eProjection, string $line): bool {

		return (
			$line === ProjectionLine::OPENING_BALANCE or
			$line === ProjectionLine::VAT_PREVIOUS or
			($line === ProjectionLine::OPERATOR_DRAWINGS and $eProjection['isIndividual'])
		);

	}

	/**
	 * Comment une ligne se découpe en mois (R3 à R7). Une ligne hors banque à parts égales ; les intérêts
	 * des emprunts au mois de leur échéance et le reste des charges financières au profil de la référence ;
	 * toute ligne au profil de sa référence comptable, puis les ventes au profil des ventes livrées, y
	 * compris quand leur référence se compense ; à parts égales sinon, en disant quand c'est parce qu'un
	 * profil se compense. Le découpage vaut pour le calcul de la ligne et pour sa saisie à l'année, qui
	 * prend les mêmes poids.
	 *
	 * Une ligne de trésorerie ne lit jamais la référence du résultat (`getTreasurySplit()`).
	 *
	 * @return array `type` (reference, sales, loans, equal, et compensated ou compensatedSales quand le profil
	 * de la référence ou des ventes se compense, stock pour un solde), `covered` (les mois que lit le profil),
	 * `weights` (le poids de chaque mois de la période, NULL à parts égales) et `isInvoiceDate`.
	 */
	public static function getSplit(Projection $eProjection, ProjectionLine $eProjectionLine): array {

		$months = $eProjection['months'];
		$value = $eProjectionLine['value'];
		$chosen = $eProjectionLine['chosen'];

		$fallback = [
			'type' => 'equal',
			'covered' => 0,
			'weights' => NULL,
			'isInvoiceDate' => FALSE,
		];

		if(array_key_exists($eProjectionLine['line'], ProjectionSetting::TREASURY_LINES)) {
			return self::getTreasurySplit($eProjection, $eProjectionLine, $fallback);
		}

		if($eProjectionLine['bank'] === FALSE) {
			return $fallback;
		}

		if($chosen !== NULL and $chosen['source'] === SourceLib::LOANS) {

			$rest = ($chosen['accounting'] === NULL) ? 0.0 : $chosen['accounting']['amount'];

			$restWeights = ($eProjection['referenceProfiles'] === NULL) ? NULL : self::getWeights(
				self::getProfile($eProjection['referenceProfiles']['financialExpensesOutsideLoans'], $eProjection['covered'], $months),
				$rest
			);

			$restMonths = self::split($rest, $restWeights, $months);

			$amounts = [];

			foreach($months as $month) {
				$amounts[$month] = $chosen['byMonth'][$month]['interest'] + $restMonths[$month];
			}

			$weights = self::getWeights($amounts, $value);

			if($weights !== NULL) {
				return [
					'type' => 'loans',
					'covered' => ProjectionSetting::MONTHS,
					'weights' => $weights,
					'isInvoiceDate' => FALSE,
				];
			}

		}

		if($eProjection['referenceProfiles'] !== NULL) {

			$profile = self::getProfile($eProjection['referenceProfiles']['lines'][$eProjectionLine['line']], $eProjection['covered'], $months);

			// Un profil compensé ne sert pas de modèle, et les ventes essaient encore celui des ventes livrées (E1)
			if(self::isCompensated($profile)) {
				$fallback = ['type' => 'compensated', 'covered' => count($eProjection['covered'])] + $fallback;
			}

			$weights = self::getWeights($profile, $value);

			if($weights !== NULL) {
				return [
					'type' => 'reference',
					'covered' => count($eProjection['covered']),
					'weights' => $weights,
					'isInvoiceDate' => $eProjection['isReferenceInvoiceDate'],
				];
			}

		}

		if($eProjectionLine['line'] === ProjectionLine::SALES and $eProjection['salesProfile'] !== NULL) {

			$profile = self::getProfile($eProjection['salesProfile']['amounts'], $eProjection['salesProfile']['covered'], $months);

			if(self::isCompensated($profile)) {
				return ['type' => 'compensatedSales', 'covered' => count($eProjection['salesProfile']['covered'])] + $fallback;
			}

			$weights = self::getWeights($profile, $value);

			if($weights !== NULL) {
				return [
					'type' => 'sales',
					'covered' => count($eProjection['salesProfile']['covered']),
					'weights' => $weights,
					'isInvoiceDate' => FALSE,
				];
			}

		}

		return $fallback;

	}

	/**
	 * Le découpage d'une ligne de trésorerie. Le solde d'ouverture n'en a pas : il ne vaut qu'au premier jour,
	 * comme la TVA d'avant la période, versée d'un bloc à son mois limite (`TreasuryLib::prepare()`).
	 * Les prélèvements et les apports suivent les mois où ils sont passés en banque dans la référence, à parts
	 * égales quand ils n'y sont pas passés ou que ces mois se compensent ; les subventions d'investissement, qui
	 * n'ont pas de source, à parts égales tant qu'elles ne sont pas saisies au mois.
	 */
	private static function getTreasurySplit(Projection $eProjection, ProjectionLine $eProjectionLine, array $fallback): array {

		if(in_array($eProjectionLine['line'], [ProjectionLine::OPENING_BALANCE, ProjectionLine::VAT_PREVIOUS])) {
			return ['type' => 'stock'] + $fallback;
		}

		$chosen = $eProjectionLine['chosen'];

		if($chosen === NULL or $chosen['source'] !== SourceLib::OWNER_BANK) {
			return $fallback;
		}

		$profile = self::getProfile($chosen['profile'], $eProjection['covered'], $eProjection['months']);

		if(self::isCompensated($profile)) {
			$fallback = ['type' => 'compensated', 'covered' => count($eProjection['covered'])] + $fallback;
		}

		$weights = self::getWeights($profile, $eProjectionLine['value']);

		if($weights === NULL) {
			return $fallback;
		}

		// Une ligne passée en banque est datée de son paiement, quel que soit le régime de la référence
		return [
			'type' => 'reference',
			'covered' => count($eProjection['covered']),
			'weights' => $weights,
			'isInvoiceDate' => FALSE,
		];

	}

	/**
	 * Un profil de mois civils posé sur les mois de la période, octobre sur octobre (CL-01). Un mois couvert
	 * garde son montant, zéro compris : l'aide PAC ne tombe pas en mai (CL-05). Un mois que la lecture ne
	 * couvre pas prend la moyenne des mois couverts (Q-B1). Vide quand aucun mois n'est couvert.
	 *
	 * @param array $amounts Les montants par mois civil, [1..12 => montant]
	 * @param array $covered Les mois civils couverts (`getCovered()`)
	 * @return array ['AAAA-MM' => montant]
	 */
	public static function getProfile(array $amounts, array $covered, array $months): array {

		if($covered === []) {
			return [];
		}

		$average = array_sum(array_map(fn(int $month) => $amounts[$month], $covered)) / count($covered);

		$profile = [];

		foreach($months as $month) {

			$calendarMonth = (int)substr($month, 5, 2);

			$profile[$month] = in_array($calendarMonth, $covered, TRUE) ? $amounts[$calendarMonth] : $average;

		}

		return $profile;

	}

	/**
	 * La part de chaque mois dans le total d'un profil, avec son signe : un mois d'avoirs pèse en moins.
	 * NULL, donc parts égales, quand le profil est vide, que son total est nul au centime ou de signe
	 * opposé à la valeur : un profil ne peut pas inverser le sens d'une ligne (CL-06). NULL aussi quand ses
	 * mois se compensent (`isCompensated()`). Le total est le seul diviseur, si bien qu'un mois à zéro
	 * garde un poids nul.
	 *
	 * @param array $profile ['AAAA-MM' => montant]
	 */
	public static function getWeights(array $profile, ?float $value): ?array {

		$total = array_sum($profile);

		if(
			$profile === [] or
			round($total, 2) === 0.0 or
			($value !== NULL and $value * $total < 0) or
			self::isCompensated($profile)
		) {
			return NULL;
		}

		return array_map(fn(float $amount) => $amount / $total, $profile);

	}

	/**
	 * Des mois de sens contraire qui s'annulent presque : la somme de leurs valeurs absolues dépasse
	 * `ProjectionSetting::COMPENSATION_LIMIT` fois le net. Un profil nul l'est déjà pour `getWeights()`.
	 *
	 * @param array $profile ['AAAA-MM' => montant]
	 */
	public static function isCompensated(array $profile): bool {

		$total = abs(array_sum($profile));

		return (
			round($total, 2) > 0.0 and
			array_sum(array_map(abs(...), $profile)) > ProjectionSetting::COMPENSATION_LIMIT * $total
		);

	}

	/**
	 * Douze montants dont la somme est la valeur au centime : chaque mois arrondi, le dernier mois de la
	 * période prend ce qui reste (CL-07). Sans poids, à parts égales ; sans valeur, rien.
	 *
	 * @param array|null $weights ['AAAA-MM' => poids] (`getWeights()`)
	 * @return array|null ['AAAA-MM' => montant]
	 */
	public static function split(?float $value, ?array $weights, array $months): ?array {

		if($value === NULL) {
			return NULL;
		}

		$split = [];
		$remaining = $value;
		$last = end($months);

		foreach($months as $month) {

			if($month === $last) {
				$split[$month] = round($remaining, 2);
			} else {
				$weight = ($weights === NULL) ? 1 / count($months) : $weights[$month];
				$split[$month] = round($value * $weight, 2);
				$remaining -= $split[$month];
			}

		}

		return $split;

	}

	/**
	 * Le signal d'un montant tiré tel quel d'une source qui surprend (charte, point 11) : négatif à l'euro
	 * près, ou lu sur moins de douze mois.
	 */
	public static function getSignal(?array $source): ?array {

		if($source === NULL) {
			return NULL;
		}

		if(round($source['amount']) < 0) {
			return ['type' => 'negative'];
		}

		if($source['months'] < ProjectionSetting::MONTHS) {
			return ['type' => 'short', 'months' => $source['months']];
		}

		return NULL;

	}

	private static function isDifferent(?float $before, ?float $after): bool {

		if($before === NULL or $after === NULL) {
			return ($before !== $after);
		}

		return (round($before, 2) !== round($after, 2));

	}

	/** Le nombre de caractères du plus long montant du compte de résultat au mois, mois et année (`getAmountsWidth()`). */
	public static function getMonthsWidth(\Collection $cProjectionLine, array $balancesByMonth, array $balances): int {

		$values = array_values($balances);

		foreach($balancesByMonth as $months) {
			$values = array_merge($values, array_values($months));
		}

		foreach($cProjectionLine as $eProjectionLine) {

			if($eProjectionLine['months'] !== NULL) {
				$values = array_merge($values, array_values($eProjectionLine['months']), [$eProjectionLine['value']]);
			}

		}

		return self::getAmountsWidth($values);

	}

	/**
	 * Le nombre de caractères du plus long de ces montants tel qu'il s'affiche : à l'euro, un séparateur par
	 * groupe de trois chiffres et le signe moins.
	 */
	public static function getAmountsWidth(array $values): int {

		$width = 0;

		foreach($values as $value) {

			// Un solde à estimer s'écrit en toutes lettres, il n'élargit pas les colonnes de chiffres
			if($value === NULL) {
				continue;
			}

			$rounded = (int)round($value);
			$digits = strlen((string)abs($rounded));

			$width = max($width, $digits + intdiv($digits - 1, 3) + (($rounded < 0) ? 1 : 0));

		}

		return $width;

	}

	/**
	 * L'écart d'un montant sur la référence, en pourcentage, sauf quand l'un des deux est négatif ou nul,
	 * où un pourcentage ne se lit plus, ou quand `inAmount` le demande : l'écart est alors en euros, entre
	 * les deux montants arrondis comme ils s'affichent. `good` dit le sens métier et non le signe, une
	 * charge qui baisse étant une bonne nouvelle, et vaut NULL quand l'écart affiché est nul : deux montants
	 * qui s'affichent pareil, ou un pourcentage arrondi à zéro. NULL quand il n'y a rien à comparer : un montant
	 * manquant, ou zéro des deux côtés.
	 */
	public static function getVariation(?float $after, ?float $before, bool $goodWhenUp = TRUE, bool $inAmount = FALSE): ?array {

		if($after === NULL or $before === NULL) {
			return NULL;
		}

		// Une ligne sans montant ni réalisé ni prévu n'a pas d'écart à écrire, pas même « = »
		if(round($after) === 0.0 and round($before) === 0.0) {
			return NULL;
		}

		if(round($after) === round($before)) {
			return ['type' => 'amount', 'value' => 0.0, 'good' => NULL];
		}

		$difference = $after - $before;

		if($inAmount or round($before) <= 0 or $after < 0) {
			$variation = ['type' => 'amount', 'value' => round($after) - round($before)];
		} else {
			$variation = ['type' => 'percent', 'value' => round($difference / $before * 100)];
		}

		// Un pourcentage qui s'arrondit à zéro, -0 compris, est un écart nul, quel que soit l'écart en euros
		if($variation['value'] === 0.0) {
			return ['type' => 'percent', 'value' => 0.0, 'good' => NULL];
		}

		return $variation + ['good' => (($difference > 0) === $goodWhenUp)];

	}

	/** Les totaux, les soldes intermédiaires et les lignes qui restent à saisir. */
	private static function prepareTotals(Projection $eProjection): void {

		$products = NULL;
		$charges = NULL;
		$missing = 0;
		$changed = 0;
		$hasValue = FALSE;

		$balances = [];
		$balanceLines = [];
		$referenceBalances = [];
		$running = 0.0;
		$runningReference = 0.0;

		$balancesByMonth = [];
		$runningByMonth = array_fill_keys($eProjection['months'], 0.0);

		foreach(ProjectionSetting::BALANCES as $balance) {

			$balanceLines[$balance] = [];

			foreach($eProjection['cProjectionLine'] as $eProjectionLine) {

				if(ProjectionSetting::LINES[$eProjectionLine['line']]['balance'] !== $balance) {
					continue;
				}

				$balanceLines[$balance][] = $eProjectionLine['line'];

				$sign = $eProjectionLine['product'] ? 1 : -1;

				if($eProjectionLine['value'] === NULL) {
					$missing++;
				} else {

					if($eProjectionLine['product']) {
						$products = ($products ?? 0.0) + $eProjectionLine['value'];
					} else {
						$charges = ($charges ?? 0.0) + $eProjectionLine['value'];
					}

					$running += $sign * $eProjectionLine['value'];

					foreach($eProjectionLine['months'] as $month => $value) {
						$runningByMonth[$month] += $sign * $value;
					}

				}

				if($eProjectionLine['isEntered'] or $eProjectionLine['chosen'] !== NULL) {
					$hasValue = TRUE;
				}

				if($eProjectionLine['isChanged']) {
					$changed++;
				}

				$runningReference += $sign * ($eProjectionLine['reference'] ?? 0.0);

			}

			$balances[$balance] = round($running, 2);
			$referenceBalances[$balance] = round($runningReference, 2);
			$balancesByMonth[$balance] = array_map(fn(float $value) => round($value, 2), $runningByMonth);

		}

		// Sans aucune charge connue, le résultat ne serait que les produits : il reste à estimer (décidé le 2026-11-01),
		// sur le compte de résultat comme en tête d'onglet
		$result = ($charges === NULL) ? NULL : round(($products ?? 0.0) - $charges, 2);

		if($result === NULL) {
			$balances[ProjectionSetting::RESULT] = NULL;
			$balancesByMonth[ProjectionSetting::RESULT] = array_fill_keys($eProjection['months'], NULL);
		}

		$isReference = ($eProjection['isReferenceClosed'] and $eProjection['referenceTotals'] !== NULL);

		$referenceProducts = 0.0;
		$referenceCharges = 0.0;

		foreach($eProjection['cProjectionLine'] as $eProjectionLine) {

			if($eProjectionLine['product']) {
				$referenceProducts += $eProjectionLine['reference'] ?? 0.0;
			} else {
				$referenceCharges += $eProjectionLine['reference'] ?? 0.0;
			}

		}

		$hasGaps = FALSE;

		foreach($eProjection['cProjectionLine'] as $eProjectionLine) {

			// Un écart nul, « = » ou « 0 % », s'écrit dans la colonne Écart sans suffire à l'ouvrir
			if($eProjectionLine['variation'] !== NULL and $eProjectionLine['variation']['good'] !== NULL) {
				$hasGaps = TRUE;
			}

		}

		// Le compteur de Paramétrage signale aussi les lignes de trésorerie, qui s'y reprennent
		foreach($eProjection['cProjectionLineTreasury'] as $eProjectionLine) {

			if($eProjectionLine['isChanged']) {
				$changed++;
			}

		}

		$monthsWidth = self::getMonthsWidth($eProjection['cProjectionLine'], $balancesByMonth, $balances);

		$eProjection->merge([
			'monthsWidth' => $monthsWidth,
			'isMonthsWide' => ($monthsWidth > ProjectionSetting::MONTHS_AMOUNT_WIDTH),
			'products' => ($products === NULL) ? NULL : round($products, 2),
			'charges' => ($charges === NULL) ? NULL : round($charges, 2),
			'result' => $result,
			'missing' => $missing,
			'changed' => $changed,
			'isEmpty' => ($hasValue === FALSE),
			'balances' => $balances,
			'balancesByMonth' => $balancesByMonth,
			'balanceLines' => $balanceLines,
			'isReference' => $isReference,
			'hasGaps' => ($isReference and $hasGaps),
			'referenceBalances' => $isReference ? $referenceBalances : NULL,
			'balancesVariation' => array_map(fn(string $balance) => $isReference ? self::getVariation($balances[$balance], $referenceBalances[$balance]) : NULL, array_combine(ProjectionSetting::BALANCES, ProjectionSetting::BALANCES)),
			// Paramétrage se saisit en euros et y dit ses écarts, là où Résultat les compare en pourcentage
			'productsDifference' => $isReference ? self::getVariation($products, round($referenceProducts, 2), inAmount: TRUE) : NULL,
			'chargesDifference' => $isReference ? self::getVariation($charges, round($referenceCharges, 2), FALSE, inAmount: TRUE) : NULL,
			'resultDifference' => $isReference ? self::getVariation($result, $referenceBalances[ProjectionSetting::RESULT], inAmount: TRUE) : NULL,
		]);

	}

	/**
	 * Les postes du paramétrage et de la cascade. Le dernier, qui mêle produits et charges, se lit en
	 * solde ; les autres sont d'un seul côté.
	 */
	private static function prepareGroups(Projection $eProjection): void {

		$groups = [];

		foreach(ProjectionSetting::GROUPS as $group) {

			$cProjectionLineGroup = $eProjection['cProjectionLine']->find(fn(ProjectionLine $e) => $e['group'] === $group);

			// Dans le dernier poste, les produits précèdent les charges, comme dans un compte de résultat
			if($group === ProjectionSetting::OTHER) {
				$cProjectionLineGroup->sort(fn(ProjectionLine $e1, ProjectionLine $e2) => (int)$e2['product'] <=> (int)$e1['product']);
			}

			$value = NULL;
			$origins = [];
			$missing = 0;
			$changed = 0;
			$hasEntered = FALSE;
			$isProduct = TRUE;

			foreach($cProjectionLineGroup as $eProjectionLine) {

				if($eProjectionLine['value'] === NULL) {
					$missing++;
				} else {
					$sign = ($group === ProjectionSetting::OTHER and $eProjectionLine['product'] === FALSE) ? -1 : 1;
					$value = ($value ?? 0.0) + $sign * $eProjectionLine['value'];
				}

				if($eProjectionLine['isChanged']) {
					$changed++;
				}

				if($eProjectionLine['isEntered']) {
					$hasEntered = TRUE;
				} else if($eProjectionLine['chosen'] !== NULL) {

					$source = $eProjectionLine['chosen'];

					// Les emprunts ouvrent la liste des origines, devant la comptabilité d'où leur source tire le reste des charges financières, que le poste ne nomme qu'une fois si une autre ligne en part aussi
					if($source['source'] === SourceLib::LOANS) {

						$origins = [SourceLib::LOANS => ['accounting' => NULL] + $source] + $origins;

						if($source['accounting'] !== NULL) {
							$origins[SourceLib::ACCOUNTING] ??= $source['accounting'];
						}

					} else {
						$origins[$source['source']] = $source;
					}

				}

				$isProduct = $eProjectionLine['product'];

			}

			if($group === ProjectionSetting::OTHER) {
				$isProduct = ($value === NULL or $value >= 0);
				$value = ($value === NULL) ? NULL : abs($value);
			}

			$groups[$group] = [
				'value' => ($value === NULL) ? NULL : round($value, 2),
				'isProduct' => $isProduct,
				'cProjectionLine' => $cProjectionLineGroup,
				'origins' => array_values($origins),
				'hasEntered' => $hasEntered,
				'missing' => $missing,
				'changed' => $changed,
				'isTreasury' => FALSE,
				'isVat' => FALSE,
				'isInvestment' => FALSE,
			];

		}

		$eProjection['groups'] = $groups;

		$settingsGroups = $groups;

		$settingsGroups[ProjectionSetting::INVESTMENT] = self::getInvestmentGroup($eProjection);

		// Le poste TVA ne vaut que pour un redevable, à qui la TVA se pose
		if($eProjection['vat']['isShown']) {
			$settingsGroups[ProjectionSetting::VAT] = self::getTreasuryGroup($eProjection, ProjectionSetting::VAT);
		}

		$settingsGroups[ProjectionSetting::TREASURY] = self::getTreasuryGroup($eProjection, ProjectionSetting::TREASURY);

		$eProjection['settingsGroups'] = $settingsGroups;

		$eProjection['missingGroup'] = NULL;

		foreach($eProjection['settingsGroups'] as $group => $values) {

			if($values['missing'] > 0) {
				$eProjection['missingGroup'] = $group;
				break;
			}

		}

	}

	/**
	 * Le poste des investissements, qui n'a pas de ligne : sa valeur est la somme des achats, hors taxes chez
	 * un redevable, et rien n'y reste à saisir.
	 */
	private static function getInvestmentGroup(Projection $eProjection): array {

		return [
			'value' => round($eProjection['cProjectionInvestment']->sum('amount'), 2),
			'isProduct' => FALSE,
			'cProjectionLine' => new \Collection(),
			'origins' => [],
			'hasEntered' => $eProjection['cProjectionInvestment']->notEmpty(),
			'missing' => 0,
			'changed' => 0,
			'isTreasury' => FALSE,
			'isVat' => FALSE,
			'isInvestment' => TRUE,
		];

	}

	/**
	 * Un poste de lignes de trésorerie, sans total : ses lignes ne s'additionnent pas, un solde et des flux de
	 * sens contraires.
	 */
	private static function getTreasuryGroup(Projection $eProjection, string $group): array {

		$cProjectionLineGroup = $eProjection['cProjectionLineTreasury']->find(fn(ProjectionLine $e) => $e['group'] === $group);

		// Les acomptes ne sont pas une ligne, mais restent à saisir de la même façon dans la carte TVA
		$missingDeposit = ($group === ProjectionSetting::VAT and $eProjection['vat']['isDepositAsked']) ? 1 : 0;

		return [
			'value' => NULL,
			'isProduct' => TRUE,
			'cProjectionLine' => $cProjectionLineGroup,
			'origins' => [],
			'hasEntered' => ($cProjectionLineGroup->find(fn(ProjectionLine $e) => $e['isEntered'], limit: 1, default: new ProjectionLine())->notEmpty()),
			'missing' => $cProjectionLineGroup->find(fn(ProjectionLine $e) => $e['value'] === NULL)->count() + $missingDeposit,
			'changed' => $cProjectionLineGroup->find(fn(ProjectionLine $e) => $e['isChanged'])->count(),
			'isTreasury' => TRUE,
			'isVat' => ($group === ProjectionSetting::VAT),
			'isInvestment' => FALSE,
		];

	}

	/**
	 * Le poste que Paramétrage montre : celui que l'adresse demande, sinon le premier à reprendre, un
	 * calcul changé passant avant une ligne à saisir, puisqu'une saisie y est peut-être devenue fausse. Un
	 * poste que la période ne montre pas, le poste TVA d'un non redevable, ne se demande pas.
	 */
	public static function getSelectedGroup(Projection $eProjection, ?string $groupRequested): string {

		if($groupRequested !== NULL and array_key_exists($groupRequested, $eProjection['settingsGroups'])) {
			return $groupRequested;
		}

		foreach($eProjection['settingsGroups'] as $group => $values) {

			if($values['changed'] > 0) {
				return $group;
			}

		}

		return $eProjection['missingGroup'] ?? ProjectionSetting::SELL;

	}

	/**
	 * L'en-tête de Résultat et de la Cascade met ce qui rentre face à ce qui sort, sur une même échelle pour
	 * que les deux barres se comparent, puis le résultat. Ce qui sort se lit par poste, le travail séparé
	 * entre les salaires et l'exploitant, pour qu'on voie ce qui revient à l'exploitant. Une part qui
	 * s'affiche « 0 € » ne se dessine pas, comme dans le dossier de gestion.
	 */
	private static function prepareShare(Projection $eProjection): void {

		$in = $eProjection['products'] ?? 0.0;
		$out = $eProjection['charges'] ?? 0.0;

		$groupValue = fn(string $group) => $eProjection['groups'][$group]['value'] ?? 0.0;
		$lineValue = fn(string $line) => $eProjection['cProjectionLine'][$line]['value'] ?? 0.0;

		$inParts = [
			ProjectionSetting::SELL => $groupValue(ProjectionSetting::SELL),
			ProjectionSetting::GRANTS => $groupValue(ProjectionSetting::GRANTS),
		];
		$inParts[ProjectionSetting::OTHER] = $in - array_sum($inParts);

		$outParts = [
			['group' => ProjectionSetting::PURCHASES, 'line' => NULL, 'value' => $groupValue(ProjectionSetting::PURCHASES)],
			['group' => ProjectionSetting::COSTS, 'line' => NULL, 'value' => $groupValue(ProjectionSetting::COSTS)],
			['group' => ProjectionSetting::LABOUR, 'line' => ProjectionLine::SALARIES, 'value' => $lineValue(ProjectionLine::SALARIES)],
			['group' => ProjectionSetting::LABOUR, 'line' => ProjectionLine::OPERATOR_REMUNERATION, 'value' => $lineValue(ProjectionLine::OPERATOR_REMUNERATION)],
			['group' => ProjectionSetting::WEAR, 'line' => NULL, 'value' => $groupValue(ProjectionSetting::WEAR)],
		];

		$outParts[] = ['group' => ProjectionSetting::OTHER, 'line' => NULL, 'value' => $out - array_sum(array_column($outParts, 'value'))];

		$inParts = array_map(fn(float $value) => round($value, 2), array_filter($inParts, fn(float $value) => round($value) !== 0.0));
		$outParts = array_values(array_filter($outParts, fn(array $part) => round($part['value']) !== 0.0));

		// Une barre montre la composition brute de sa rangée, et le chiffre de la rangée en dit le net : les postes sont des soldes de comptes, une variation de stock ou un compte créditeur peut en rendre un négatif, qui ne se dessine pas et se lit dans la légende avec son signe
		$positive = fn(array $values) => array_sum(array_filter($values, fn(float $value) => $value > 0));

		// La plus grande barre dessinée fait toute la piste : ce qui rentre sans barre ne compte pas dans l'échelle
		$hasInBar = (round($in) > 0);
		$inPositive = $positive($inParts);
		$scale = max($hasInBar ? $inPositive : 0.0, $positive(array_column($outParts, 'value')), 0.01);

		// Une largeur se dessine quand elle reste positive une fois arrondie, sinon elle vaut NULL : un seul sens de « dessinée », pour les parts, pour leur pastille et pour la barre elle-même
		$width = function(float $value) use($scale): ?float {
			$widthRounded = round($value / $scale * 100, 2);
			return ($widthRounded > 0) ? $widthRounded : NULL;
		};

		$outParts = array_map(fn(array $part) => [
			'value' => round($part['value'], 2),
			'width' => $width($part['value']),
		] + $part, $outParts);

		$eProjection['share'] = [
			'in' => round($in, 2),
			'inParts' => $inParts,
			'inWidth' => $hasInBar ? $width($inPositive) : NULL,
			'out' => round($out, 2),
			'outParts' => $outParts,
			'hasOutBar' => (array_filter(array_column($outParts, 'width'), fn(?float $width) => $width !== NULL) !== []),
			'hasCharges' => ($outParts !== []),
			'hasOperator' => in_array(ProjectionLine::OPERATOR_REMUNERATION, array_column($outParts, 'line'), TRUE),
			'result' => $eProjection['result'],
			'isProfit' => ($eProjection['result'] !== NULL and round($eProjection['result']) >= 0),
		];

	}

	/**
	 * La cascade, des ventes à ce qui reste : chaque poste fait monter ou descendre le cumul. L'échelle
	 * couvre tout le chemin, y compris sous zéro, pour que la dernière barre finisse sur le résultat.
	 */
	private static function prepareCascade(Projection $eProjection): void {

		$running = 0.0;
		$points = [0.0];

		foreach($eProjection['groups'] as $values) {
			$running += ($values['value'] ?? 0.0) * ($values['isProduct'] ? 1 : -1);
			$points[] = $running;
		}

		$low = min($points);
		$high = max($points);
		$span = ($high - $low) ?: 1.0;

		$position = fn(float $value) => round(($value - $low) / $span * 100, 2);

		$steps = [];
		$running = 0.0;
		$grossOperatingSurplus = NULL;

		foreach($eProjection['groups'] as $group => $values) {

			$begin = $running;

			if($values['value'] !== NULL) {
				$running += $values['value'] * ($values['isProduct'] ? 1 : -1);
			}

			$steps[$group] = [
				'left' => $position(min($begin, $running)),
				'width' => round($position(max($begin, $running)) - $position(min($begin, $running)), 2),
			];

			if($group === ProjectionSetting::LABOUR) {
				$grossOperatingSurplus = $position($running);
			}

		}

		$eProjection['cascade'] = [
			'steps' => $steps,
			'zero' => $position(0.0),
			'isBelowZero' => ($low < 0),
			'grossOperatingSurplus' => $grossOperatingSurplus,
			'result' => $position($running),
		];

	}

}
?>
