<?php
namespace vat;

Class VatLib {

	/**
	 * La suite commune des pages de la déclaration de TVA, une fois la structure chargée et son accès à la comptabilité
	 * validé par la page elle-même. Une structure assujettie en cours d'exercice a une déclaration à faire :
	 * l'assujettissement se lit sur tout l'exercice, pas à son premier jour. Une réponse encore absente passe, la porte la
	 * pose.
	 */
	public static function load(\stdClass $data): void {

		if($data->eStructure->usesAccounting() === FALSE) {
			throw new \RedirectAction('/comptabilite/parametrer?structure='.$data->eStructure['id']);
		}

		if(
			\structure\ConfigurationLib::getConfigurationForDate($data->eStructure, 'hasVat', $data->eStructure['eFinancialYear']['startDate']) === FALSE and
			\structure\ConfigurationLib::getHasVatPeriods($data->eStructure, $data->eStructure['eFinancialYear']['startDate'], $data->eStructure['eFinancialYear']['endDate']) === []
		) {
			throw new \NotExistsAction();
		}

	}

	/**
	 * $eFinancialYear est l'exercice sélectionné dans l'application, qui sert seulement de point de
	 * départ : la période recherchée peut appartenir au précédent, comme à l'écran.
	 */
	public static function getPeriodForDates(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $from, string $to): ?array {

		return self::getAllPeriodForDeclaration($eStructure, $eFinancialYear)[$from.'|'.$to] ?? NULL;

	}

	public static function extractCurrentPeriod(array $allPeriods, string $from): array {

		$currentPeriod = [];
		$currentDate = \Clock::date();

		foreach($allPeriods as $period) {

			if($period['from'] === $from) {
				return $period;
			}

			if($period['to'] < $currentDate) {
				if(empty($currentPeriod) or $currentPeriod['to'] < $period['to']) {
					$currentPeriod = $period;
				}
			}
		}

		if(empty($currentPeriod)) {
			return first($allPeriods);
		}
		return $currentPeriod;

	}

	/**
	 * Périodes que l'écran de TVA propose : celles de l'exercice sélectionné, et celles des exercices
	 * antérieurs dont l'échéance tombe à partir de son ouverture, déposées ou non.
	 *
	 * Une période se dépose entre le lendemain de sa fin et son échéance : dès que cette fenêtre touche
	 * l'exercice sélectionné, la période y est déclarable, et s'en tenir à ses propres périodes la rendait
	 * inatteignable sans changer d'exercice comptable. Tous les exercices antérieurs sont lus, sans arrêt au
	 * premier qui n'apporte rien : un exercice court, non confirmé ou d'une autre fréquence peut n'avoir
	 * aucune période due alors qu'un exercice plus ancien en a encore une, et les échéances ne croissent pas
	 * d'un exercice à l'autre quand les formes de déclaration changent.
	 *
	 * L'échéance lue est celle des périodes de l'exercice : enregistrée pour une déposée, calculée sinon.
	 * « Non encore déposée » ne sert pas de règle : la liste dépendrait des gestes de la personne, et une
	 * période abandonnée remonterait sans fin.
	 */
	public static function getAllPeriodForDeclaration(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): array {

		if($eFinancialYear->empty()) {
			return [];
		}

		$cFinancialYear = self::replaceFinancialYear(\financialYear\FinancialYearLib::getAll(), $eFinancialYear);
		$periodsComputed = self::getPeriods($eStructure, $cFinancialYear);

		$periods = self::getPeriodsOfFinancialYear($eFinancialYear, $cFinancialYear, $periodsComputed);

		$cFinancialYearBefore = $cFinancialYear->find(fn($eFinancialYearBefore) => $eFinancialYearBefore['endDate'] < $eFinancialYear['startDate'], clone: FALSE);

		foreach($cFinancialYearBefore as $eFinancialYearBefore) {

			$periodsDue = array_filter(
				self::getPeriodsOfFinancialYear($eFinancialYearBefore, $cFinancialYear, $periodsComputed),
				fn(array $period) => $period['limit'] >= $eFinancialYear['startDate']
			);

			$periods += $periodsDue;

		}

		// Les appelants attendent l'ordre chronologique : VatUi::list() prend la dernière période échue par
		// array_pop(). Les clés sont des dates ISO, l'ordre des clés est donc celui des périodes.
		ksort($periods);

		return $periods;

	}

	/**
	 * La période d'une déclaration enregistrée, telle que la règle la voit : ses bornes et sa date limite, et
	 * ce que la règle dit d'elle (exercice qui la gouverne, intercalaire, exercices traversés). Une déclaration
	 * ouverte depuis l'historique n'est pas forcément parmi les périodes que l'écran propose.
	 */
	public static function getPeriodForDeclaration(\structure\Structure $eStructure, Declaration $eDeclaration): array {

		$eDeclaration->expects(['from', 'to', 'limit', 'financialYear']);

		$cFinancialYear = \financialYear\FinancialYearLib::getAll();
		$key = $eDeclaration['from'].'|'.$eDeclaration['to'];

		$eFinancialYear = self::getFinancialYearOfPeriod($cFinancialYear, $eDeclaration['from'], $eDeclaration['to']);

		$periods = $eFinancialYear->empty() ? [] : self::getPeriodsOfFinancialYear($eFinancialYear, $cFinancialYear, self::getPeriods($eStructure, $cFinancialYear));

		return array_merge($periods[$key] ?? self::getPeriodEmpty($cFinancialYear, $eDeclaration['from'], $eDeclaration['to']), [
			'limit' => $eDeclaration['limit'],
			'from' => $eDeclaration['from'],
			'to' => $eDeclaration['to'],
			'financialYear' => $eDeclaration['financialYear'],
		]);

	}

	/**
	 * L'exercice dont le régime et la fréquence disent le formulaire d'une période : celui qui la gouverne, et
	 * non celui qui l'affiche. Octobre à décembre après un exercice trimestriel est un trimestre en CA3, même
	 * rangé sous l'exercice annuel qui suit. Une déposée qu'aucune règle ne produit garde son exercice.
	 */
	public static function getFinancialYearForCerfa(array $period): \financialYear\FinancialYear {

		return $period['eFinancialYearGoverning']->notEmpty() ? $period['eFinancialYearGoverning'] : $period['financialYear'];

	}

	/**
	 * Fréquence qui découpe les périodes d'un exercice. L'exercice la porte, ou personne.
	 *
	 * Sans fréquence, il n'y a pas de période à calculer, et c'est la porte de l'écran qui le dit
	 * (FinancialYear::hasVatSettings()).
	 */
	public static function getVatFrequency(\financialYear\FinancialYear $eFinancialYear): ?string {

		if($eFinancialYear->empty()) {
			return NULL;
		}

		return $eFinancialYear['vatFrequency'];

	}

	/**
	 * Les périodes calculées de toute la structure, sans les déclarations déposées : ce que la règle produit,
	 * que l'ADAR lit pour choisir la seule déclaration de l'année qui porte la taxe (AdarLib::getTaxYears()).
	 *
	 * @param \Collection $cFinancialYear Les exercices de la structure. Vide, ceux de la base.
	 */
	public static function getAllPeriodForStructure(\structure\Structure $eStructure, \Collection $cFinancialYear = new \Collection()): array {

		return self::getPeriods($eStructure, $cFinancialYear->empty() ? \financialYear\FinancialYearLib::getAll() : $cFinancialYear);

	}

	/**
	 * Les périodes d'un exercice : celles qui sont déposées telles qu'elles sont parties, et celles que la
	 * règle de priorité lui rattache (getPeriods()).
	 *
	 * @param \Collection $cFinancialYear Les exercices de la structure, où celui-ci remplace le sien : les
	 *                    périodes d'un exercice dépendent de ses voisins. Vide, ceux de la base.
	 */
	public static function getAllPeriodForFinancialYear(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \Collection $cFinancialYear = new \Collection()): array {

		$cFinancialYear = self::replaceFinancialYear($cFinancialYear->empty() ? \financialYear\FinancialYearLib::getAll() : $cFinancialYear, $eFinancialYear);

		return self::getPeriodsOfFinancialYear($eFinancialYear, $cFinancialYear, self::getPeriods($eStructure, $cFinancialYear));

	}

	/**
	 * Une déclaration partie à l'administration garde les bornes sous lesquelles elle est partie : les
	 * déclarations héritées d'avant le paramétrage par exercice, et celles rattachées au mauvais exercice.
	 * Les périodes calculées qu'une déposée couvre disparaissent, celles qu'elle chevauche sont rognées.
	 * Une déposée se range, comme une période calculée, sous l'exercice qui contient son premier jour.
	 */
	private static function getPeriodsOfFinancialYear(\financialYear\FinancialYear $eFinancialYear, \Collection $cFinancialYear, array $periodsComputed): array {

		$periodsComputed = array_filter($periodsComputed, fn(array $period) => $period['financialYear']['startDate'] === $eFinancialYear['startDate']);

		$from = min(array_merge([$eFinancialYear['startDate']], array_column($periodsComputed, 'from')));
		$to = max(array_merge([$eFinancialYear['endDate']], array_column($periodsComputed, 'to')));

		$cDeclaration = DeclarationLib::getDeclaredBetween($from, $to);

		$periods = [];

		// L'enregistré fait foi : les bornes et la date limite sont relues sur la déclaration, jamais
		// recalculées. Ce que la règle dit de la même période (exercices traversés, intercalaire) reste.
		foreach($cDeclaration as $eDeclaration) {

			$key = $eDeclaration['from'].'|'.$eDeclaration['to'];

			$eFinancialYearOfPeriod = self::getFinancialYearOfPeriod($cFinancialYear, $eDeclaration['from'], $eDeclaration['to']);

			if($eFinancialYearOfPeriod->empty() or $eFinancialYearOfPeriod['startDate'] !== $eFinancialYear['startDate']) {
				continue;
			}

			$periodComputed = array_find($periodsComputed, fn(array $period) => $period['from'].'|'.$period['to'] === $key) ?? self::getPeriodEmpty($cFinancialYear, $eDeclaration['from'], $eDeclaration['to']);

			$periods[$key] = array_merge($periodComputed, [
				'limit' => $eDeclaration['limit'],
				'from' => $eDeclaration['from'],
				'to' => $eDeclaration['to'],
				'financialYear' => $eFinancialYear,
			]);

		}

		foreach($periodsComputed as $period) {
			foreach(self::subtractDeclared($period, $cDeclaration) as $periodRemaining) {
				$periods[$periodRemaining['from'].'|'.$periodRemaining['to']] = $periodRemaining;
			}
		}

		// Les clés sont des dates ISO : leur ordre est celui des périodes
		ksort($periods);

		return $periods;

	}

	/**
	 * Les périodes calculées de toute la structure, chacune rangée sous l'exercice qui contient son premier
	 * jour. Règle de priorité (BOI-TVA-SECT-80-30-60-20 § 30, 40, 140, 150, 170, 180) :
	 * - un exercice déclaré sur ses dates produit sa période : sous option au simplifié agricole (CA 12 AE),
	 *   ou au réel simplifié ;
	 * - sur le temps restant, l'année civile suit la fréquence de l'exercice qui contient son 1er janvier ;
	 *   l'année où commence le premier exercice (ou le premier après un trou) est gouvernée par lui, et la
	 *   grille ne commence pas avant son ouverture ;
	 * - le reste d'une année coupée par une option est une période intercalaire (CA 12 AE).
	 *
	 * Aucune période ne traverse une frontière de personne (getPersonBoundaries()) : la déclaration est celle de la
	 * personne à qui appartiennent les dates de sa période, et la dernière de la personne qui cesse, coupée à la veille,
	 * se dépose dans le délai de la cessation (getPeriodLimit()). La frontière coupe la plage sans passer par les
	 * exercices déclarés sur leurs dates qui la bordent : au simplifié agricole, splitRange() lirait l'exercice d'après
	 * comme une option prise en cours d'année, et ferait une intercalaire de la première période de la nouvelle personne.
	 *
	 * L'assujettissement se lit sur la structure, à sa date, et non par personne. Le régime de la personne qui reprend
	 * n'est pas celui de la personne qui cesse (CGI 298 bis, I et II bis) : tant que le geste qui crée la frontière ne le
	 * demande pas à la date d'effet, la nouvelle personne lit la configuration de TVA de l'ancienne.
	 *
	 * Un exercice qui n'a pas ses réglages ne gouverne rien : les mois qu'il gouvernerait n'ont pas de
	 * période, plutôt qu'une période fausse.
	 *
	 * @param \Collection $cFinancialYear Reçue et jamais chargée ici : le test des réglages candidats
	 *                    (getVatSettingsUncut()) y substitue un exercice sans toucher à getAll().
	 */
	private static function getPeriods(\structure\Structure $eStructure, \Collection $cFinancialYear): array {

		if($cFinancialYear->empty()) {
			return [];
		}

		$firstStart = min($cFinancialYear->getColumn('startDate'));
		$lastEnd = max($cFinancialYear->getColumn('endDate'));

		$periods = [];
		$cFinancialYearCovered = new \Collection();

		$boundaries = self::getPersonBoundaries($eStructure, $cFinancialYear);

		foreach($cFinancialYear as $eFinancialYear) {

			if($eFinancialYear->hasVatSettings() and self::isDeclaredOnFinancialYear($eFinancialYear)) {

				// La CA 12 AE ou le 3517-S du dernier exercice de la personne qui cesse portent sa cessation
				$cessationDate = in_array(date('Y-m-d', strtotime($eFinancialYear['endDate'].' + 1 day')), $boundaries, TRUE) ? $eFinancialYear['endDate'] : NULL;

				$period = self::getPeriod($eStructure, $eFinancialYear, \financialYear\FinancialYear::ANNUALLY, $eFinancialYear['startDate'], $eFinancialYear['endDate'], isVatFinancialYear: ($eFinancialYear['vatSystem'] === \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE), cessationDate: $cessationDate);

				$periods[] = $period;
				$cFinancialYearCovered[$eFinancialYear['id']] = $eFinancialYear;

			}

		}

		for($year = (int)mb_substr($firstStart, 0, 4); $year <= (int)mb_substr($lastEnd, 0, 4); $year++) {

			$eFinancialYearGoverning = self::getFinancialYearGoverning($cFinancialYear, $year);

			if($eFinancialYearGoverning->empty()) {
				continue;
			}

			$yearFrom = max($year.'-01-01', $eFinancialYearGoverning['startDate']);

			foreach(self::splitAtBoundaries(self::subtractFinancialYears($yearFrom, $year.'-12-31', $cFinancialYearCovered), $boundaries) as [$from, $to]) {

				$isPersonStart = in_array($from, $boundaries, TRUE);
				$cessationDate = in_array(date('Y-m-d', strtotime($to.' + 1 day')), $boundaries, TRUE) ? $to : NULL;

				$eFinancialYearBefore = $isPersonStart ?
					new \financialYear\FinancialYear() :
					$cFinancialYearCovered->find(fn($eFinancialYearCovered) => date('Y-m-d', strtotime($eFinancialYearCovered['endDate'].' + 1 day')) === $from, limit: 1, clone: FALSE, default: new \financialYear\FinancialYear());

				$eFinancialYearAfter = ($cessationDate !== NULL) ?
					new \financialYear\FinancialYear() :
					$cFinancialYearCovered->find(fn($eFinancialYearCovered) => date('Y-m-d', strtotime($eFinancialYearCovered['startDate'].' - 1 day')) === $to, limit: 1, clone: FALSE, default: new \financialYear\FinancialYear());

				// La nouvelle personne suit son propre exercice dès la frontière, et non celui qui gouverne le début de
				// l'année
				$eFinancialYear = $isPersonStart ? self::getFinancialYearContaining($cFinancialYear, $from) : $eFinancialYearGoverning;

				// Après un exercice au réel simplifié, déclaré sur ses dates, il n'y a pas d'année à suivre :
				// le reste suit l'exercice qui le contient (limite nommée, sans cas en production au 13/09/2026)
				if($eFinancialYear->notEmpty() and self::isDeclaredOnFinancialYear($eFinancialYear) and $eFinancialYear['vatSystem'] !== \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE) {
					$eFinancialYear = self::getFinancialYearContaining($cFinancialYear, $from);
				}

				if($eFinancialYear->empty() or $eFinancialYear->hasVatSettings() === FALSE) {
					continue;
				}

				array_push($periods, ...self::splitRange($eStructure, $eFinancialYear, $year, $from, $to, $eFinancialYearBefore, $eFinancialYearAfter, $isPersonStart, $cessationDate));

			}

		}

		if($periods === []) {
			return [];
		}

		// L'assujettissement se lit sur les périodes entières, qui débordent l'exercice : un trimestre
		// d'ouverture commence avant lui
		$periodsFrom = min(array_column($periods, 'from'));
		$periodsTo = max(array_column($periods, 'to'));

		// Une structure qui n'a pas encore répondu n'a rien à retrancher : c'est la porte de la page qui lui
		// pose la question, et getHasVatPeriods() lirait son silence comme un non
		$hasVatPeriods = (\structure\ConfigurationLib::getConfigurationForDate($eStructure, 'hasVat', $periodsFrom) === NULL and \structure\ConfigurationHistoryLib::getByField($eStructure, 'hasVat')->empty()) ?
			[[$periodsFrom, $periodsTo]] :
			\structure\ConfigurationLib::getHasVatPeriods($eStructure, $periodsFrom, $periodsTo);

		$periodsAttached = [];

		foreach($periods as $period) {

			// Rien n'est dû avant l'assujettissement : la première période commence le jour où il prend effet,
			// et une période où la structure ne l'est jamais n'a rien à déclarer. La date limite reste celle de
			// la période entière, qui se dépose à la même échéance.
			$hasVatFrom = array_find($hasVatPeriods, fn(array $hasVatPeriod) => $hasVatPeriod[0] <= $period['to'] and $hasVatPeriod[1] >= $period['from']);

			if($hasVatFrom === NULL) {
				continue;
			}

			$period['from'] = max($period['from'], $hasVatFrom[0]);

			$period['financialYear'] = self::getFinancialYearOfPeriod($cFinancialYear, $period['from'], $period['to']);

			if($period['financialYear']->empty()) {
				continue;
			}

			$period['cFinancialYearCrossed'] = $cFinancialYear->find(fn($eFinancialYear) => ($eFinancialYear['startDate'] <= $period['to'] and $eFinancialYear['endDate'] >= $period['from']), clone: FALSE);
			$period['isBeyondLastFinancialYear'] = ($period['to'] > $lastEnd);

			$periodsAttached[] = $period;

		}

		return $periodsAttached;

	}

	/**
	 * Un exercice dont l'annuelle porte sur ses propres dates : sous option au simplifié agricole, ou au
	 * réel simplifié, dont le 3517-S se dépose dans les trois mois de la clôture.
	 */
	public static function isDeclaredOnFinancialYear(\financialYear\FinancialYear $eFinancialYear): bool {

		if($eFinancialYear['vatFrequency'] !== \financialYear\FinancialYear::ANNUALLY) {
			return FALSE;
		}

		return match($eFinancialYear['vatSystem']) {
			\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE => ($eFinancialYear->isVatOptionFinancialYearAsked() and $eFinancialYear->getVatOptionFinancialYear() === TRUE),
			\financialYear\FinancialYear::REEL_SIMPLIFIE => TRUE,
			\financialYear\FinancialYear::REEL_NORMAL => FALSE,
		};

	}

	/**
	 * Une plage de l'année découpée à la fréquence de l'exercice qui la gouverne. Une borne d'exercice
	 * déclaré sur ses dates coupe la période qu'elle traverse ; la borne du premier exercice ne coupe que
	 * l'annuelle, un trimestre ou un mois restant civil. Une frontière de personne coupe comme une borne
	 * d'exercice déclaré sur ses dates, sans en faire une option.
	 *
	 * @param bool $isPersonStart La plage commence à une frontière de personne
	 * @param string|null $cessationDate La veille de la frontière qui termine la plage : sa dernière période se dépose
	 *                    dans le délai de la cessation
	 */
	private static function splitRange(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, int $year, string $from, string $to, \financialYear\FinancialYear $eFinancialYearBefore, \financialYear\FinancialYear $eFinancialYearAfter, bool $isPersonStart, ?string $cessationDate): array {

		$vatFrequency = $eFinancialYear['vatFrequency'];

		if($vatFrequency === \financialYear\FinancialYear::ANNUALLY) {

			$intercalaire = NULL;
			$eFinancialYearOption = new \financialYear\FinancialYear();

			// Intercalaire quand une option coupe l'année : après l'exercice qui y renonce, avant celui qui la
			// prend. Une option qui la borde au 31 décembre ou au 1er janvier ne coupe rien.
			if($eFinancialYearBefore->notEmpty() and $eFinancialYearBefore['vatSystem'] === \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE and $from !== $year.'-01-01') {
				$intercalaire = 'after';
				$eFinancialYearOption = $eFinancialYearBefore;
			} else if($eFinancialYearAfter->notEmpty() and $eFinancialYearAfter['vatSystem'] === \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE and $to !== $year.'-12-31') {
				$intercalaire = 'before';
				$eFinancialYearOption = $eFinancialYearAfter;
			}

			$period = self::getPeriod($eStructure, $eFinancialYear, $vatFrequency, $from, $to, isVatFinancialYear: ($intercalaire !== NULL), cessationDate: $cessationDate);
			$period['intercalaire'] = $intercalaire;
			$period['eFinancialYearOption'] = $eFinancialYearOption;

			return [$period];

		}

		$periods = [];
		$cursor = mb_substr($from, 0, 8).'01';

		// La récapitulative : l'option pour le mensuel notifiée en cours d'année se déclare d'abord sur une
		// période qui va du début de l'année à la fin du mois de la notification (§ 130), puis mois par mois.
		if(
			$vatFrequency === \financialYear\FinancialYear::MONTHLY and
			$eFinancialYear['vatSystem'] === \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE and
			$eFinancialYear['vatOptionDate'] !== NULL and
			(int)mb_substr($eFinancialYear['vatOptionDate'], 0, 4) === $year and
			// Un exercice déclaré sur ses dates peut couper l'année : la récapitulative n'appartient qu'au
			// morceau qui contient la date d'option
			$eFinancialYear['vatOptionDate'] >= $from and
			$eFinancialYear['vatOptionDate'] <= $to
		) {

			$recapTo = date('Y-m-t', strtotime($eFinancialYear['vatOptionDate']));

			if($cessationDate !== NULL) {
				$recapTo = min($recapTo, $to);
			}

			$periods[] = self::getPeriod($eStructure, $eFinancialYear, $vatFrequency, $from, $recapTo, cessationDate: ($recapTo === $cessationDate) ? $cessationDate : NULL);

			$cursor = date('Y-m-d', strtotime($recapTo.' + 1 day'));

		}

		foreach(self::splitByFrequency($vatFrequency, $cursor, $to) as [$unitFrom, $unitTo]) {

			$isLast = ($unitTo >= $to);

			$periods[] = self::getPeriod(
				$eStructure,
				$eFinancialYear,
				$vatFrequency,
				($eFinancialYearBefore->notEmpty() or $isPersonStart) ? max($unitFrom, $from) : $unitFrom,
				($eFinancialYearAfter->notEmpty() or $cessationDate !== NULL) ? min($unitTo, $to) : $unitTo,
				cessationDate: $isLast ? $cessationDate : NULL
			);

		}

		return $periods;

	}

	/**
	 * Les mois ou les trimestres civils qui couvrent une plage, du premier qui contient `$from` au dernier
	 * qui contient `$to`. Un trimestre est toujours entier, un premier mois commence à `$from`. Les
	 * découpes que fait un exercice (bornes, récapitulative) restent à `splitRange()`, qui les connaît.
	 *
	 * @return array [[premier jour, dernier jour], …]
	 */
	public static function splitByFrequency(string $vatFrequency, string $from, string $to): array {

		$units = [];
		$cursor = $from;

		while($cursor <= $to) {

			$unitTo = match($vatFrequency) {
				\financialYear\FinancialYear::MONTHLY => date('Y-m-t', strtotime($cursor)),
				\financialYear\FinancialYear::QUARTERLY => date('Y-m-t', strtotime(mb_substr($cursor, 0, 5).sprintf('%02d', (intdiv((int)mb_substr($cursor, 5, 2) - 1, 3) + 1) * 3).'-01')),
			};

			$unitFrom = match($vatFrequency) {
				\financialYear\FinancialYear::MONTHLY => $cursor,
				\financialYear\FinancialYear::QUARTERLY => mb_substr($cursor, 0, 5).sprintf('%02d', intdiv((int)mb_substr($cursor, 5, 2) - 1, 3) * 3 + 1).'-01',
			};

			$units[] = [$unitFrom, $unitTo];

			$cursor = date('Y-m-d', strtotime($unitTo.' + 1 day'));

		}

		return $units;

	}

	/**
	 * Le jour limite se lit sur la personne qui déclare la période, celle de l'exercice qui la gouverne.
	 */
	private static function getPeriod(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $vatFrequency, string $from, string $to, bool $isVatFinancialYear = FALSE, ?string $cessationDate = NULL): array {

		return [
			'limit' => self::getPeriodLimit(\financialYear\FinancialYearLib::getDeclarant($eStructure, $eFinancialYear), $eFinancialYear, $vatFrequency, $to, $isVatFinancialYear, $cessationDate),
			'from' => $from,
			'to' => $to,
			// Exercice auquel la période se rattache, posé par getPeriods() : l'écran présente les périodes de
			// plusieurs exercices, c'est la période qui dit lequel
			'financialYear' => new \financialYear\FinancialYear(),
			// Exercice dont la fréquence et le régime découpent la période
			'eFinancialYearGoverning' => $eFinancialYear,
			'isVatFinancialYear' => $isVatFinancialYear,
			'intercalaire' => NULL,
			'eFinancialYearOption' => new \financialYear\FinancialYear(),
			'cFinancialYearCrossed' => new \Collection(),
			// La période se prolonge après la clôture du dernier exercice existant
			'isBeyondLastFinancialYear' => FALSE,
		];

	}

	/**
	 * Une déposée qui ne correspond à aucune période calculée : ses exercices traversés seulement.
	 */
	private static function getPeriodEmpty(\Collection $cFinancialYear, string $from, string $to): array {

		return [
			'eFinancialYearGoverning' => new \financialYear\FinancialYear(),
			'isVatFinancialYear' => FALSE,
			'intercalaire' => NULL,
			'eFinancialYearOption' => new \financialYear\FinancialYear(),
			'cFinancialYearCrossed' => $cFinancialYear->find(fn($eFinancialYear) => ($eFinancialYear['startDate'] <= $to and $eFinancialYear['endDate'] >= $from), clone: FALSE),
			'isBeyondLastFinancialYear' => ($cFinancialYear->notEmpty() and $to > max($cFinancialYear->getColumn('endDate'))),
		];

	}

	/**
	 * Les frontières de personne, du plus ancien au plus récent : le premier jour de chaque exercice tenu sous un autre
	 * SIREN que l'exercice qui le précède, les deux connus (FinancialYearLib::getPersonSiren()). Un SIREN inconnu ne fait
	 * pas frontière : la période reste entière, et son déclarant suit FinancialYearLib::isSamePerson().
	 *
	 * @return string[]
	 */
	private static function getPersonBoundaries(\structure\Structure $eStructure, \Collection $cFinancialYear): array {

		$sirens = [];

		foreach($cFinancialYear as $eFinancialYear) {
			$sirens[$eFinancialYear['startDate']] = \financialYear\FinancialYearLib::getPersonSiren($eStructure, $eFinancialYear);
		}

		ksort($sirens);

		$boundaries = [];
		$sirenPrevious = NULL;

		foreach($sirens as $startDate => $siren) {

			if($siren !== NULL and $sirenPrevious !== NULL and $siren !== $sirenPrevious) {
				$boundaries[] = $startDate;
			}

			$sirenPrevious = $siren;

		}

		return $boundaries;

	}

	/**
	 * Des plages coupées à chaque frontière de personne qu'elles traversent : la frontière ouvre un morceau.
	 */
	private static function splitAtBoundaries(array $pieces, array $boundaries): array {

		$piecesSplit = [];

		foreach($pieces as [$from, $to]) {

			foreach($boundaries as $boundary) {

				if($boundary > $from and $boundary <= $to) {
					$piecesSplit[] = [$from, date('Y-m-d', strtotime($boundary.' - 1 day'))];
					$from = $boundary;
				}

			}

			$piecesSplit[] = [$from, $to];

		}

		return $piecesSplit;

	}

	/**
	 * Les plages de [$from, $to] que les exercices déclarés sur leurs dates ne couvrent pas.
	 */
	private static function subtractFinancialYears(string $from, string $to, \Collection $cFinancialYearCovered): array {

		$pieces = [[$from, $to]];

		foreach($cFinancialYearCovered as $eFinancialYear) {

			$piecesRemaining = [];

			foreach($pieces as [$pieceFrom, $pieceTo]) {

				if($eFinancialYear['endDate'] < $pieceFrom or $eFinancialYear['startDate'] > $pieceTo) {
					$piecesRemaining[] = [$pieceFrom, $pieceTo];
					continue;
				}

				if($eFinancialYear['startDate'] > $pieceFrom) {
					$piecesRemaining[] = [$pieceFrom, date('Y-m-d', strtotime($eFinancialYear['startDate'].' - 1 day'))];
				}

				if($eFinancialYear['endDate'] < $pieceTo) {
					$piecesRemaining[] = [date('Y-m-d', strtotime($eFinancialYear['endDate'].' + 1 day')), $pieceTo];
				}

			}

			$pieces = $piecesRemaining;

		}

		return $pieces;

	}

	public static function getFinancialYearContaining(\Collection $cFinancialYear, string $date): \financialYear\FinancialYear {

		return $cFinancialYear->find(fn($eFinancialYear) => ($eFinancialYear['startDate'] <= $date and $eFinancialYear['endDate'] >= $date), limit: 1, clone: FALSE, default: new \financialYear\FinancialYear());

	}

	/**
	 * L'exercice sous lequel une période se range : celui qui contient son premier jour, sinon, pour un
	 * trimestre ou un mois ouvert avant l'exercice, le premier qui s'ouvre pendant la période.
	 */
	private static function getFinancialYearOfPeriod(\Collection $cFinancialYear, string $from, string $to): \financialYear\FinancialYear {

		$eFinancialYear = self::getFinancialYearContaining($cFinancialYear, $from);

		if($eFinancialYear->notEmpty()) {
			return $eFinancialYear;
		}

		return $cFinancialYear->find(fn($eFinancialYear) => ($eFinancialYear['startDate'] > $from and $eFinancialYear['startDate'] <= $to), limit: 1, clone: FALSE, default: new \financialYear\FinancialYear());

	}

	/**
	 * L'exercice qui gouverne une année civile : celui qui contient son 1er janvier, sinon le premier qui
	 * s'ouvre dans l'année, après un trou ou pour le premier exercice de la structure.
	 */
	private static function getFinancialYearGoverning(\Collection $cFinancialYear, int $year): \financialYear\FinancialYear {

		$eFinancialYear = self::getFinancialYearContaining($cFinancialYear, $year.'-01-01');

		if($eFinancialYear->notEmpty()) {
			return $eFinancialYear;
		}

		return $cFinancialYear->find(fn($eFinancialYear) => ($eFinancialYear['startDate'] > $year.'-01-01' and $eFinancialYear['startDate'] <= $year.'-12-31'), limit: 1, clone: FALSE, default: new \financialYear\FinancialYear());

	}

	/**
	 * Les années où une date d'option pour le mensuel peut se poser sur l'exercice, chacune avec ses bornes :
	 * celles qu'il gouverne, du 1er janvier, ou de son ouverture pour l'année où il commence, au 4 mai
	 * (BOI-TVA-SECT-80-30-60-20 § 130, « formulée avant le 5 mai N »), et au plus tard à sa clôture. Vide pour
	 * un exercice qui ne gouverne aucune année, ou dont chaque année s'ouvre après le 4 mai.
	 *
	 * @return array<int, array{string, string}>
	 */
	public static function getVatOptionDateWindows(\Collection $cFinancialYear, \financialYear\FinancialYear $eFinancialYear): array {

		$cFinancialYear = self::replaceFinancialYear($cFinancialYear, $eFinancialYear);

		$windows = [];

		for($year = (int)mb_substr($eFinancialYear['startDate'], 0, 4); $year <= (int)mb_substr($eFinancialYear['endDate'], 0, 4); $year++) {

			$eFinancialYearGoverning = self::getFinancialYearGoverning($cFinancialYear, $year);

			if($eFinancialYearGoverning->empty() or $eFinancialYearGoverning['startDate'] !== $eFinancialYear['startDate']) {
				continue;
			}

			$from = max($year.'-01-01', $eFinancialYear['startDate']);
			$to = min($year.'-05-04', $eFinancialYear['endDate']);

			if($from <= $to) {
				$windows[$year] = [$from, $to];
			}

		}

		return $windows;

	}

	/**
	 * Les exercices de la structure, où celui-ci remplace le sien, triés par ouverture : une nouvelle
	 * collection, qui ne touche jamais celle de FinancialYearLib::getAll(), mémoïsée.
	 */
	private static function replaceFinancialYear(\Collection $cFinancialYear, \financialYear\FinancialYear $eFinancialYear): \Collection {

		$financialYears = [];

		foreach($cFinancialYear as $eFinancialYearOther) {

			if($eFinancialYear->empty() or $eFinancialYearOther->is($eFinancialYear) === FALSE) {
				$financialYears[$eFinancialYearOther['startDate']] = $eFinancialYearOther;
			}

		}

		if($eFinancialYear->notEmpty()) {
			$financialYears[$eFinancialYear['startDate']] = $eFinancialYear;
		}

		ksort($financialYears);

		return new \Collection($financialYears);

	}

	/**
	 * L'option de l'annuelle de l'exercice précédent change-t-elle une période qui touche les dates de cet
	 * exercice ?
	 *
	 * Ce n'est pas « cet exercice s'ouvre après le 1er janvier » : un exercice lui-même déclaré sur ses dates
	 * (sous option, ou au réel simplifié) ne reçoit rien de l'année que le précédent coupe, et un exercice
	 * ouvert un 1er janvier gouverne son année seul.
	 *
	 * @param \Collection $cFinancialYear Les exercices de la structure. Vide, ceux de la base.
	 */
	public static function hasPeriodsDependingOnVatOption(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearPrevious, \Collection $cFinancialYear = new \Collection()): bool {

		return (self::getPeriodsDependingOnVatOption($eStructure, $eFinancialYear, $eFinancialYearPrevious, $cFinancialYear) !== []);

	}

	/**
	 * L'année des déclarations que l'option de l'exercice précédent change sur cet exercice : celle de la
	 * première de ces périodes. À n'appeler que si hasPeriodsDependingOnVatOption() répond oui.
	 *
	 * @param \Collection $cFinancialYear Les exercices de la structure. Vide, ceux de la base.
	 */
	public static function getYearDependingOnVatOption(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearPrevious, \Collection $cFinancialYear = new \Collection()): int {

		$periods = self::getPeriodsDependingOnVatOption($eStructure, $eFinancialYear, $eFinancialYearPrevious, $cFinancialYear);

		return (int)mb_substr(min(array_column($periods, 'from')), 0, 4);

	}

	/**
	 * Les périodes touchant les dates de cet exercice qui ne sont pas les mêmes selon la réponse de l'exercice
	 * précédent, comparées sur leurs bornes et leur échéance. Les deux réponses sont éprouvées, chacune dans une
	 * nouvelle collection d'exercices.
	 */
	private static function getPeriodsDependingOnVatOption(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \financialYear\FinancialYear $eFinancialYearPrevious, \Collection $cFinancialYear): array {

		$cFinancialYear = self::replaceFinancialYear($cFinancialYear->empty() ? \financialYear\FinancialYearLib::getAll() : $cFinancialYear, $eFinancialYear);

		$periodsByAnswer = [];

		foreach([FALSE, TRUE] as $vatOptionFinancialYear) {

			$eFinancialYearCandidate = new \financialYear\FinancialYear($eFinancialYearPrevious->getArrayCopy());
			$eFinancialYearCandidate['vatOptionFinancialYear'] = $vatOptionFinancialYear;

			$periods = [];

			foreach(self::getPeriods($eStructure, self::replaceFinancialYear($cFinancialYear, $eFinancialYearCandidate)) as $period) {
				if($period['from'] <= $eFinancialYear['endDate'] and $period['to'] >= $eFinancialYear['startDate']) {
					$periods[$period['from'].'|'.$period['to'].'|'.$period['limit']] = $period;
				}
			}

			$periodsByAnswer[] = $periods;

		}

		return array_diff_key($periodsByAnswer[0], $periodsByAnswer[1]) + array_diff_key($periodsByAnswer[1], $periodsByAnswer[0]);

	}

	/**
	 * Les réglages dont aucune période ne serait rognée par les déclarations déposées qui tombent dans les
	 * dates de l'exercice : les fréquences, et pour l'annuelle au simplifié agricole, les options.
	 *
	 * Sert au premier paramétrage d'un exercice : une déposée à cheval couvre déjà une partie de celui-ci.
	 * Chaque candidat est éprouvé dans une nouvelle collection d'exercices, où il remplace celui-ci.
	 *
	 * @return array{frequencies: string[], options: bool[]}
	 */
	public static function getVatSettingsUncut(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \Collection $cFinancialYear, \Collection $cDeclaration): array {

		$eFinancialYear->expects(['taxSystem', 'startDate', 'endDate']);

		$vatSystemAnnual = in_array(\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::getVatSystems($eFinancialYear['taxSystem']), TRUE)
			? \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE
			: \financialYear\FinancialYear::REEL_SIMPLIFIE;

		// Un exercice sans régime de TVA éprouve chaque fréquence au régime que son régime fiscal propose pour elle,
		// et au réel normal, seul des deux réels qui déclare au mois ou au trimestre, quand il n'en propose aucun
		$candidates = [
			[\financialYear\FinancialYear::MONTHLY, $eFinancialYear->getVatSystemOrProposed(\financialYear\FinancialYear::MONTHLY) ?? \financialYear\FinancialYear::REEL_NORMAL, NULL],
			[\financialYear\FinancialYear::QUARTERLY, $eFinancialYear->getVatSystemOrProposed(\financialYear\FinancialYear::QUARTERLY) ?? \financialYear\FinancialYear::REEL_NORMAL, NULL],
		];

		$eFinancialYearAnnual = new \financialYear\FinancialYear($eFinancialYear->getArrayCopy());
		$eFinancialYearAnnual['vatSystem'] = $vatSystemAnnual;
		$eFinancialYearAnnual['vatFrequency'] = \financialYear\FinancialYear::ANNUALLY;

		if($eFinancialYearAnnual->isVatOptionFinancialYearAsked()) {
			$candidates[] = [\financialYear\FinancialYear::ANNUALLY, $vatSystemAnnual, FALSE];
			$candidates[] = [\financialYear\FinancialYear::ANNUALLY, $vatSystemAnnual, TRUE];
		} else {
			$candidates[] = [\financialYear\FinancialYear::ANNUALLY, $vatSystemAnnual, NULL];
		}

		$settings = ['frequencies' => [], 'options' => []];

		foreach($candidates as [$vatFrequency, $vatSystem, $vatOptionFinancialYear]) {

			if($cDeclaration->notEmpty() and self::isCutByDeclarations($eStructure, $eFinancialYear, $cFinancialYear, $vatSystem, $vatFrequency, $vatOptionFinancialYear, $cDeclaration)) {
				continue;
			}

			if(in_array($vatFrequency, $settings['frequencies'], TRUE) === FALSE) {
				$settings['frequencies'][] = $vatFrequency;
			}

			if($vatOptionFinancialYear !== NULL) {
				$settings['options'][] = $vatOptionFinancialYear;
			}

		}

		return $settings;

	}

	private static function isCutByDeclarations(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \Collection $cFinancialYear, string $vatSystem, string $vatFrequency, ?bool $vatOptionFinancialYear, \Collection $cDeclaration): bool {

		$eFinancialYearCandidate = new \financialYear\FinancialYear($eFinancialYear->getArrayCopy());
		$eFinancialYearCandidate['vatSystem'] = $vatSystem;
		$eFinancialYearCandidate['vatFrequency'] = $vatFrequency;
		$eFinancialYearCandidate['vatOptionFinancialYear'] = $vatOptionFinancialYear;
		$eFinancialYearCandidate['vatOptionDate'] = NULL;

		$periods = self::getPeriods($eStructure, self::replaceFinancialYear($cFinancialYear, $eFinancialYearCandidate));

		foreach($periods as $period) {

			if($period['eFinancialYearGoverning']['startDate'] !== $eFinancialYear['startDate']) {
				continue;
			}

			$pieces = self::subtractDeclared($period, $cDeclaration);

			$isWhole = (count($pieces) === 1 and $pieces[0]['from'] === $period['from'] and $pieces[0]['to'] === $period['to']);

			if($pieces !== [] and $isWhole === FALSE) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * Ce qu'il reste d'une période calculée une fois retirés les jours que les déclarations déposées
	 * couvrent : rien, la période entière, ou un à deux morceaux quand une déposée la chevauche ou
	 * tombe en son milieu. Chaque morceau garde la date limite de la période dont il vient.
	 */
	private static function subtractDeclared(array $period, \Collection $cDeclaration): array {

		$pieces = [[$period['from'], $period['to']]];

		foreach($cDeclaration as $eDeclaration) {

			$piecesRemaining = [];

			foreach($pieces as [$from, $to]) {

				if($eDeclaration['to'] < $from or $eDeclaration['from'] > $to) {
					$piecesRemaining[] = [$from, $to];
					continue;
				}

				if($eDeclaration['from'] > $from) {
					$piecesRemaining[] = [$from, date('Y-m-d', strtotime($eDeclaration['from'].' - 1 day'))];
				}

				if($eDeclaration['to'] < $to) {
					$piecesRemaining[] = [date('Y-m-d', strtotime($eDeclaration['to'].' + 1 day')), $to];
				}

			}

			$pieces = $piecesRemaining;

		}

		return array_map(
			fn(array $piece) => array_merge($period, ['from' => $piece[0], 'to' => $piece[1]]),
			$pieces
		);

	}

	public static function getClosestVatRate(\structure\Structure $eStructure, float $vatRate) {

		$vatRates = \product\ProductSetting::getVatRates($eStructure);

		if(in_array($vatRate, $vatRates)) {
			return $vatRate;
		}

		$closestVatRate = NULL;
		$difference = NULL;

		foreach($vatRates as $legalVatRate) {

			if($closestVatRate === NULL) {

				$closestVatRate = $legalVatRate;
				$difference = abs($vatRate - $legalVatRate);

			}

			if($difference > abs($vatRate - $legalVatRate)) {

				$closestVatRate = $legalVatRate;
				$difference = abs($vatRate - $legalVatRate);

			}

		}

		return $closestVatRate;

	}

	public static function getTurnoverOperations(\Search $search = new \Search()): \Collection {

		return \journal\OperationLib::applySearch($search)
			->select([
				'compte' => new \Sql('SUBSTRING(accountNumber, 1, 2)', 'int'),
				'vatRate',
				'amount' => new \Sql('SUM(IF(type = "credit", amount, -1 * amount))', 'float'),
			])
			->or(
				// Soit c'est de la TVA standard => on doit vérifier les numéros de compte : la même
				// règle désigne de la TVA déductible sur un compte de charge
				fn() => $this
					->or(
						fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS.'%'),
						fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::CHARGE_ESCOMPTES_ACCOUNT_CLASS.'%'),
						// Les cessions d'immobilisations font partie du chiffre d'affaires collecté.
						// Les formulaires les isolent sur leur propre ligne en les retranchant de la
						// ligne du taux (11 sur le 3517-S, 10 sur le 3517-AGR, A2 sur la CA3) : les
						// omettre ici appliquerait cette soustraction à un total qui ne les contient
						// pas, et la ligne du taux partirait en négatif. Même périmètre que
						// RawLib::assetDisposal(), qui accepte les deux règles.
						fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::PRODUCT_ASSET_VALUE_CLASS.'%'),
					)
					->whereVatRule(\journal\Operation::VAT_STD),
				// Soit c'est de la TVA "forcée" collectée => On prend sans vérifier
				fn() => $this->whereVatRule(\journal\Operation::VAT_STD_COLLECTED),
			)
			// AccountLib::getVatRule() donne aussi la règle collectée à la ligne de 44571 : sans cette
			// borne, la taxe entrerait dans le chiffre d'affaires
			->whereAccountLabel('NOT LIKE', \account\AccountSetting::VAT_CLASS.'%')
			// Un produit dont la TVA attend son encaissement n'est pas encore exigible : sa base entre
			// à la date du règlement, par la bascule (getPendingFlipOperations())
			->or(
				fn() => $this->whereVatAccountNumber(NULL),
				fn() => $this->whereVatAccountNumber('NOT LIKE', \account\AccountSetting::VAT_SELL_PENDING_CLASS.'%'),
			)
			// Le produit d'une pièce de régularisation corrige une vente déjà déclarée
			->where('NOT '.self::getRegularizationPieceSql())
			// La vente omise d'une période passée, que la correction d'un cahier écrit dans celle-ci, n'est pas une vente de
			// la période : sa taxe se déclare en insuffisance (getCashLedgerSaleTax())
			->where('NOT '.\journal\OperationLib::getCashLedgerHashSql())
			->group(['compte', 'vatRate'])
			->getCollection();

	}

	/**
	 * Les bascules de TVA d'une comptabilité d'engagement exigible sur les encaissements : au règlement,
	 * la TVA qui attendait au 44588 ou au 44589 rejoint le 44571 ou le 44566, dans une pièce qui ne
	 * porte ni le produit ni la charge. La ligne n'a donc aucune écriture liée, et garde son taux
	 * (\preaccounting\ImportLib). Elle se reconnaît à la ligne de compte d'attente de la même pièce :
	 * une ligne de TVA saisie seule, sans compte d'attente, reste hors de la déclaration.
	 */
	public static function getPendingFlipOperations(\Search $search = new \Search()): \Collection {

		return self::applyUnlinkedVat($search)
			->select(['accountNumber', 'amount', 'type', 'vatRate'])
			->whereVatRule('IN', [\journal\Operation::VAT_STD_COLLECTED, \journal\Operation::VAT_STD_DEDUCTIBLE])
			->where(self::getPendingLineModel()->existsSql())
			->getCollection();

	}

	/**
	 * La TVA sans écriture liée, que la déclaration ne compte pas. Avec un taux, elle est toujours listée : une écriture
	 * de liquidation n'en a pas. Sans taux, seule l'est une TVA du sens de sa nature, déductible au débit ou collectée au
	 * crédit, dans une pièce sans compte de liquidation : celle d'un achat ou d'une vente importés ou saisis sans lien,
	 * là où la liquidation crédite le 4456 et débite le 4457. La pièce d'une omission de TVA collectée est écartée aussi :
	 * la déclaration la compte en régularisation. Un import ne pose pas toujours la règle de TVA de la ligne,
	 * donc son absence ne l'écarte pas.
	 */
	public static function getUnlinkedOperations(\Search $search = new \Search()): \Collection {

		// Calculée ici : dans or(), les fermetures sont liées au modèle
		$withoutRate = '(('.self::getUnlinkedWithoutRateSql(\journal\Operation::DEBIT, \account\AccountSetting::VAT_BUY_CLASS_PREFIX, \journal\Operation::VAT_STD_DEDUCTIBLE).')'.
			' OR ('.self::getUnlinkedWithoutRateSql(\journal\Operation::CREDIT, \account\AccountSetting::VAT_SELL_CLASS_PREFIX, \journal\Operation::VAT_STD_COLLECTED).' AND NOT '.self::getRegularizationPieceSql().'))'.
			' AND m1.isOpening = 0'.
			' AND NOT '.self::getSettlementLineModel()->existsSql();

		return self::applyUnlinkedVat($search)
			->select(['id', 'hash', 'date', 'accountNumber', 'accountLabel', 'document', 'financialYear', 'description', 'vatRate', 'amount'])
			->or(
				fn() => $this->whereVatRate('>', 0)->whereVatRule('IN', [\journal\Operation::VAT_STD_COLLECTED, \journal\Operation::VAT_STD_DEDUCTIBLE]),
				fn() => $this->where($withoutRate),
			)
			->where('NOT '.self::getPendingLineModel()->existsSql())
			->sort(['date' => SORT_ASC, 'm1.id' => SORT_ASC])
			->getCollection();

	}

	private static function getUnlinkedWithoutRateSql(string $type, string $class, string $vatRule): string {

		return 'm1.type = "'.$type.'"'.
			' AND m1.accountLabel LIKE "'.$class.'%"'.
			' AND (m1.vatRule IS NULL OR m1.vatRule = "'.$vatRule.'")';

	}

	/**
	 * La ligne d'une pièce qui liquide la TVA, en défait la liquidation ou la régularise : TVA à décaisser, crédit à
	 * reporter, TVA à régulariser.
	 */
	private static function getSettlementLineModel(): \journal\OperationModel {

		return new \journal\OperationModel()
			->where('s1.hash', new \Sql('m1.hash'))
			->or(
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::VAT_SETTLEMENT_CLASS_PREFIX.'%'),
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::VAT_CREDIT_CLASS.'%'),
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::VAT_TO_REGULATE_CLASS.'%'),
			);

	}

	/**
	 * La TVA déductible que l'exercice reprend à ses à-nouveaux et qu'aucune déclaration n'a encore déduite, sur la
	 * déclaration qui commence le $from.
	 *
	 * Un 4456 débiteur aux à-nouveaux est le cas normal tant que la dernière déclaration de l'exercice précédent n'est
	 * pas comptabilisée : sa liquidation le solde. Une fois ce n'est plus le cas, il reste au 4456 ce que les écritures
	 * déjà liquidées n'expliquent pas : les à-nouveaux, les écritures jusqu'à la fin de la dernière période comptabilisée,
	 * les pièces de liquidation, et les crédits sans charge liée, ceux d'une écriture qui corrige le compte. Le reste ne
	 * dépasse jamais les à-nouveaux : une période liquidée sans OTF peut avoir crédité le compte au-delà.
	 *
	 * La liquidation de la déclaration elle-même n'en retire rien : elle est celle qui déduit ce reste.
	 *
	 * @return array{amount: float, byClass: array<string, float>, opening: array<string, float>} Le reste, réparti entre 44562
	 *   et 44566 comme les à-nouveaux, et les à-nouveaux débiteurs par compte
	 */
	public static function getOpeningDeductibleTax(\financialYear\FinancialYear $eFinancialYear, string $from, Declaration $eDeclaration = new Declaration()): array {

		$empty = ['amount' => 0.0, 'byClass' => [], 'opening' => []];

		// Au livre des recettes, la TVA des achats reste sur le compte de la charge
		if($eFinancialYear->isCashReceipts()) {
			return $empty;
		}

		$cOperationOpening = \journal\Operation::model()
			->select(['accountLabel', 'type', 'amount'])
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(TRUE)
			->whereAccountLabel('LIKE', \account\AccountSetting::VAT_BUY_CLASS_PREFIX.'%')
			->getCollection();

		$opening = [];

		foreach($cOperationOpening as $eOperation) {

			$class = str_starts_with($eOperation['accountLabel'], \account\AccountSetting::VAT_ASSET_CLASS) ? \account\AccountSetting::VAT_ASSET_CLASS : \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT;
			$opening[$class] = round(($opening[$class] ?? 0.0) + ($eOperation['type'] === \journal\Operation::DEBIT ? $eOperation['amount'] : -$eOperation['amount']), 2);

		}

		$opening = array_filter($opening, fn(float $amount) => $amount > 0);
		$openingTotal = round(array_sum($opening), 2);

		if($openingTotal <= 0) {
			return $empty;
		}

		$hasPreviousPending = Declaration::model()
			->whereTo('<', $eFinancialYear['startDate'])
			->whereStatus('IN', [Declaration::DRAFT, Declaration::DECLARED])
			->exists();

		if($hasPreviousPending) {
			return $empty;
		}

		$eDeclarationLast = Declaration::model()
			->select(['to'])
			->whereTo('>=', date('Y-m-d', strtotime($eFinancialYear['startDate'].' - 1 day')))
			->whereTo('<', $from)
			->whereStatus('IN', [Declaration::ACCOUNTED, Declaration::PAID])
			->sort(['to' => SORT_DESC])
			->get();

		$liquidatedUntil = $eDeclarationLast->notEmpty() ? $eDeclarationLast['to'] : date('Y-m-d', strtotime($eFinancialYear['startDate'].' - 1 day'));
		$settlement = self::getSettlementLineModel()->existsSql();

		$mOperation = \journal\Operation::model()
			->select(['type', 'amount'])
			->whereFinancialYear($eFinancialYear)
			->whereAccountLabel('LIKE', \account\AccountSetting::VAT_BUY_CLASS_PREFIX.'%')
			->or(
				fn() => $this->whereIsOpening(TRUE),
				fn() => $this->whereDate('<=', $liquidatedUntil),
				fn() => $this->where($settlement),
				fn() => $this->whereType(\journal\Operation::CREDIT)->whereOperation(NULL),
			);

		if($eDeclaration->notEmpty()) {
			$mOperation->where('(m1.vatDeclaration IS NULL OR m1.vatDeclaration != '.(int)$eDeclaration['id'].')');
		}

		$balance = 0.0;

		foreach($mOperation->getCollection() as $eOperation) {
			$balance += ($eOperation['type'] === \journal\Operation::DEBIT ? $eOperation['amount'] : -$eOperation['amount']);
		}

		$amount = round(max(0.0, min($openingTotal, $balance)), 2);

		if($amount <= 0) {
			return $empty;
		}

		return ['amount' => $amount, 'byClass' => self::splitOpeningDeductibleTax($opening, $amount), 'opening' => $opening];

	}

	/**
	 * Ce que le formulaire d'une déclaration pas encore déposée signale de la TVA restée aux à-nouveaux : le reste que la
	 * case des omissions ne déclare pas encore au-delà des omissions de la comptabilité, le dernier jour de dépôt où il se
	 * déduit encore quand il se date, les lignes de l'exercice précédent sans charge liée qui peuvent l'expliquer, et le
	 * numéro du compte de charge de l'écriture qui le solde quand il n'est pas déductible.
	 *
	 * @param array $openingTax Le reste de l'exercice (getOpeningDeductibleTax())
	 * @param array $cerfa Les cases du formulaire affiché, enregistrées ou calculées
	 * @param array $collectedData Les cases que la comptabilité remplit (getCollectedData())
	 * @param int $precision Celle des cases : un reste qu'elles arrondissent à zéro n'a plus de ligne où se déduire
	 */
	public static function getOpeningDeductibleTaxReport(\financialYear\FinancialYear $eFinancialYear, array $openingTax, array $cerfa, array $collectedData, int $precision): ?array {

		// Une case que la comptabilité ne remplit pas est absente des valeurs collectées : elle vaut 0
		$declaredBeyond = max(0.0, round(($cerfa['0059'] ?? 0) - ($collectedData['0059'] ?? 0), 2));
		$amount = round($openingTax['amount'] - $declaredBeyond, 2);

		if(round($amount, $precision) <= 0) {
			return NULL;
		}

		$eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

		if($eFinancialYearPrevious->empty()) {
			$cOperationOrigin = new \Collection();
		} else {
			$cOperationOrigin = self::getUnlinkedOperations(self::getSearchForPeriod($eFinancialYearPrevious['startDate'], $eFinancialYearPrevious['endDate']))
				->find(fn(\journal\Operation $eOperation) => str_starts_with($eOperation['accountLabel'], \account\AccountSetting::VAT_BUY_CLASS_PREFIX) and $eOperation['amount'] > 0);
		}

		// Une déduction omise ne se reporte que sur une déclaration déposée avant le 31 décembre de la deuxième année qui
		// suit l'omission (article 208, I de l'annexe II au CGI). Le reste ne se date que s'il vient tout entier de
		// l'exercice précédent, tenu ici et ouvert sans TVA déductible à ses propres à-nouveaux : son omission n'est alors
		// pas plus ancienne que son premier jour, qui borne le dépôt. Ailleurs, la carte dit la condition et ne remplit
		// pas la case.
		if($eFinancialYearPrevious->empty() or self::hasOpeningDeductibleDebit($eFinancialYearPrevious)) {
			$deadline = NULL;
		} else {
			$deadline = self::getOpeningDeductionDeadline($eFinancialYearPrevious);
		}

		$deadlineFrom = self::getDeductionDeadlineFrom(new \Search());

		return [
			'amount' => $amount,
			'deadline' => $deadline,
			'isWithinDeadline' => ($deadline !== NULL and \Clock::date() <= $deadline),
			'deadlineFrom' => $deadlineFrom,
			'byClass' => self::splitOpeningDeductibleTax($openingTax['opening'], $amount),
			'cOperationOrigin' => $cOperationOrigin,
			'accountLabelCharge' => \account\AccountLabelLib::pad(\account\AccountSetting::CHARGES_EXCEPTIONAL_OTHER_CLASS),
			'eFinancialYear' => $eFinancialYear,
			'precision' => $precision,
		];

	}

	/**
	 * Le dernier jour où une déclaration déposée déduit encore une omission de l'exercice précédent : le 31 décembre de
	 * la deuxième année qui suit son premier jour, celui de l'omission la plus ancienne qu'il puisse porter. Le dépôt de ce
	 * jour-là compte encore (getDeductionDeadlineFrom()).
	 */
	public static function getOpeningDeductionDeadline(\financialYear\FinancialYear $eFinancialYearPrevious): string {

		return ((int)mb_substr($eFinancialYearPrevious['startDate'], 0, 4) + 2).'-12-31';

	}

	/**
	 * Un exercice qui reprend de la TVA déductible à ses à-nouveaux, par son solde débiteur au 4456.
	 */
	private static function hasOpeningDeductibleDebit(\financialYear\FinancialYear $eFinancialYear): bool {

		$balance = (float)\journal\Operation::model()
			->whereFinancialYear($eFinancialYear)
			->whereIsOpening(TRUE)
			->whereAccountLabel('LIKE', \account\AccountSetting::VAT_BUY_CLASS_PREFIX.'%')
			->getValue(new \Sql('SUM(IF(type = "'.\journal\Operation::DEBIT.'", amount, -amount))', 'float'));

		return round($balance, 2) > 0;

	}

	/**
	 * Un montant réparti entre les comptes des à-nouveaux au prorata de leur solde, le dernier prenant l'arrondi.
	 *
	 * @param array<string, float> $opening
	 * @return array<string, float>
	 */
	public static function splitOpeningDeductibleTax(array $opening, float $amount): array {

		$total = round(array_sum($opening), 2);
		$split = [];
		$remaining = $amount;
		$classes = array_keys($opening);

		foreach($classes as $position => $class) {

			$part = ($position === count($classes) - 1) ? round($remaining, 2) : round($amount * $opening[$class] / $total, 2);
			$split[$class] = $part;
			$remaining -= $part;

		}

		return array_filter($split, fn(float $part) => $part > 0);

	}

	private static function applyUnlinkedVat(\Search $search): \journal\OperationModel {

		return \journal\OperationLib::applySearch($search)
			->or(
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::VAT_BUY_CLASS_PREFIX.'%'),
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::VAT_SELL_CLASS_PREFIX.'%'),
			)
			->whereAccountLabel('NOT LIKE', \account\AccountSetting::VAT_CREDIT_CLASS.'%')
			->whereOperation(NULL);

	}

	private static function getPendingLineModel(): \journal\OperationModel {

		return new \journal\OperationModel()
			->where('s1.hash', new \Sql('m1.hash'))
			->or(
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::VAT_SELL_PENDING_CLASS.'%'),
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::VAT_BUY_PENDING_CLASS.'%'),
			);

	}

	public static function getForCheck(\structure\Structure $eStructure, \Search $search = new \Search()): array {

		// Ligne A1 - Ventes (70* - 709 - 665) : VAT_STD
		$cOperationVentes = self::getTurnoverOperations($search);

		// Regroupement par taux de TVA
		$sales = [];
		foreach($cOperationVentes as &$eOperationVentes) {

			$closestVatRate = self::getClosestVatRate($eStructure, $eOperationVentes['vatRate']);
			$key = (string)$closestVatRate;
			if(isset($sales[$key]) === FALSE) {
				$sales[$key] = [
					'vatRate' => $eOperationVentes['vatRate'],
					'amount' => 0,
					'tax' => 0,
				];
			}
			$sales[$key]['amount'] += $eOperationVentes['amount'];
			$sales[$key]['tax'] += round($eOperationVentes['amount'] * $closestVatRate / 100, 2);
		}

		// Récupération des TVA enregistrées
		$cOperationTaxes = \journal\OperationLib::applySearch($search)
			->select([
				'accountNumber',
				'amount', 'type',
				'operation' => ['vatRate', 'accountLabel', 'cOperationAsset' => \journal\OperationAssetLib::delegateByOperation()],
			])
			->whereVatRule('IN', [\journal\Operation::VAT_STD, \journal\Operation::VAT_STD_COLLECTED, \journal\Operation::VAT_STD_DEDUCTIBLE, \journal\Operation::VAT_AUTO_LIQUIDATION])
			->or(
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::VAT_BUY_CLASS_PREFIX.'%'),
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::VAT_SELL_CLASS_PREFIX.'%'),
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::VAT_TO_PAY_INTRACOM_CLASS.'%'),
				fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::VAT_ASSET_CLASS.'%'),
			)
			->whereAccountLabel('NOT LIKE', \account\AccountSetting::VAT_CREDIT_CLASS.'%')
			->whereOperation('!=', NULL)
			// Celle de la vente omise qu'une correction de cahier écrit : la ligne du taux ne compte pas sa vente
			->where('NOT '.\journal\OperationLib::getCashLedgerHashSql())
			->getCollection();

		$taxes = [];
		foreach($cOperationTaxes as $eOperation) {
			self::addTax($taxes, $eStructure, $eOperation, $eOperation['operation']['vatRate']);
		}

		// Les bascules : la taxe exacte, et côté ventes la base qu'elle représente, la pièce du
		// règlement ne portant pas le produit
		$flippedSales = [];
		foreach(self::getPendingFlipOperations($search) as $eOperation) {

			$signed = self::addTax($taxes, $eStructure, $eOperation, $eOperation['vatRate']);

			// Une bascule saisie à la main sans son taux compte pour sa taxe, sa base ne se calcule pas
			if(
				$eOperation['vatRate'] > 0.0 and
				\account\AccountLabelLib::isFromClass($eOperation['accountNumber'], \account\AccountSetting::VAT_SELL_CLASS_PREFIX)
			) {
				$key = (string)self::getClosestVatRate($eStructure, $eOperation['vatRate']);
				$flippedSales[$key] ??= 0.0;
				$flippedSales[$key] += $signed;
			}

		}

		foreach($flippedSales as $key => $tax) {

			$sales[$key] ??= [
				'vatRate' => (float)$key,
				'amount' => 0,
				'tax' => 0,
			];
			$sales[$key]['amount'] += round($tax / (float)$key * 100, 2);
			$sales[$key]['tax'] += round($tax, 2);

		}

		// L'autoconsommation taxée, livraison à soi-même : le 73 n'est pas du chiffre d'affaires, mais sa base
		// se déclare sur la ligne de son taux, à côté de la TVA collectée que les taxes comptent déjà
		foreach(RawLib::selfConsumptionBase($search, $eStructure, 2) as $key => $base) {

			$sales[$key] ??= [
				'vatRate' => (float)$key,
				'amount' => 0,
				'tax' => 0,
			];
			$sales[$key]['amount'] += $base;
			$sales[$key]['tax'] += round($base * (float)$key / 100, 2);

		}

		// Récupération du crédit de TVA et des acomptes déjà versés
		$cOperationTaxes = \journal\OperationLib::applySearch($search)
			->select([
			  'accountNumber',
			  'amount' => new \Sql('SUM(IF(type="'.\journal\Operation::DEBIT.'", amount, -1 * amount))', 'float'),
			])
			->or(
			  fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::VAT_CREDIT_CLASS.'%'),
			  fn() => $this->whereAccountLabel('LIKE', \account\AccountSetting::VAT_DEPOSIT_CLASS.'%'),
			)
			->group('accountNumber')
			// Sans index explicite, la collection revient à clés séquentielles : les deux montants
			// lus ci-dessous par numéro de compte valaient alors toujours 0, et le récapitulatif de
			// l'onglet de contrôle ne déduisait jamais le crédit de TVA reportable
			->getCollection(index: 'accountNumber');

		return [
			'sales' => $sales,
			'taxes' => $taxes,
			'deposits' => [
				\account\AccountSetting::VAT_CREDIT_CLASS => $cOperationTaxes[\account\AccountSetting::VAT_CREDIT_CLASS]['amount'] ?? 0,
				\account\AccountSetting::VAT_DEPOSIT_CLASS => $cOperationTaxes[\account\AccountSetting::VAT_DEPOSIT_CLASS]['amount'] ?? 0,
			]
		];

	}

	/**
	 * Les lignes de l'onglet de contrôle : par taux puis pour la période, la TVA calculée sur les ventes, la TVA
	 * collectée sur le compte 44571 et le niveau de leur écart. L'écart se juge en valeur absolue, à l'euro : une TVA
	 * collectée qui manque de plusieurs euros est une forte incohérence, comme une TVA collectée en trop, et non une
	 * différence faible.
	 */
	public static function getCheckRows(array $check): array {

		$rows = [];
		$totalCalculated = 0.0;
		$totalCollected = 0.0;

		foreach($check['sales'] as $key => $sale) {

			$collected = (float)($check['taxes'][\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT][(string)$sale['vatRate']]['amount'] ?? 0.0);

			$rows[$key] = [
				'vatRate' => $sale['vatRate'],
				'amount' => $sale['amount'],
				'calculated' => (float)$sale['tax'],
				'collected' => $collected,
				'gap' => self::getCheckGap($collected, (float)$sale['tax']),
			];

			$totalCalculated += $sale['tax'];
			$totalCollected += $collected;

		}

		$total = [
			'calculated' => $totalCalculated,
			'collected' => $totalCollected,
			'gap' => self::getCheckGap($totalCollected, $totalCalculated),
		];

		// Un taux en écart suffit, même compensé par un autre sur le total
		$hasIncoherence = ($total['gap'] !== VatSetting::GAP_NONE);

		foreach($rows as $row) {
			if($row['gap'] !== VatSetting::GAP_NONE) {
				$hasIncoherence = TRUE;
			}
		}

		// La différence ne se dit faible que si aucun taux ne porte un fort écart, compensé ou non sur le total
		$hasSmallGapOnly = ($total['gap'] === VatSetting::GAP_SMALL);

		foreach($rows as $row) {
			if($row['gap'] === VatSetting::GAP_LARGE) {
				$hasSmallGapOnly = FALSE;
			}
		}

		return [
			'rates' => $rows,
			'total' => $total,
			'hasIncoherence' => $hasIncoherence,
			'hasSmallGapOnly' => $hasSmallGapOnly,
		];

	}

	private static function getCheckGap(float $collected, float $calculated): string {

		$gap = abs(round($collected) - round($calculated));

		if($gap === 0.0) {
			return VatSetting::GAP_NONE;
		} else if($gap < 2) {
			return VatSetting::GAP_SMALL;
		} else {
			return VatSetting::GAP_LARGE;
		}

	}

	/**
	 * Ajoute une ligne de TVA au total de son compte et de son taux, et rend son montant signé :
	 * une TVA due compte au crédit, une TVA déductible au débit.
	 */
	private static function addTax(array &$taxes, \structure\Structure $eStructure, \journal\Operation $eOperation, float $vatRate): float {

		$key = (string)self::getClosestVatRate($eStructure, $vatRate);
		$compte = $eOperation['accountNumber'];

		$taxes[$compte] ??= [];
		$taxes[$compte][$key] ??= [
			'account' => $compte,
			'vatRate' => $vatRate,
			'amount' => 0,
		];

		$isDue = (
			\account\AccountLabelLib::isFromClass($compte, \account\AccountSetting::VAT_SELL_CLASS_PREFIX) or
			\account\AccountLabelLib::isFromClass($compte, \account\AccountSetting::VAT_TO_PAY_INTRACOM_CLASS)
		);

		if(($eOperation['type'] === \journal\Operation::CREDIT) === $isDue) {
			$signed = $eOperation['amount'];
		} else {
			$signed = -$eOperation['amount'];
		}

		$taxes[$compte][$key]['amount'] += $signed;

		return $signed;

	}

	/**
	 * Deuxième jour ouvré suivant le 1er mai : échéance de la CA12 pour un exercice clos au
	 * 31 décembre (article A161-28 du CIBS), et de la CA12A sur l'année civile
	 * (article 298 bis du CGI, I, 1°).
	 *
	 * Les jours fériés à écarter sont ceux qui peuvent tomber dans la fenêtre du 2 au 8 mai : le
	 * 1er et le 8 mai, qui sont fixes, et l'Ascension, qui ne l'est pas. Cette dernière tombe entre
	 * le 30 avril et le 3 juin selon la date de Pâques ; pour une Pâques précoce elle atterrit donc
	 * dans la fenêtre, et la compter ouvrée avançait l'échéance d'un jour, sans rien signaler.
	 */
	public static function getSecondWorkingDayOfMay(int $year): string {

		$holidays = self::getMayHolidays($year);

		$cursor = new \DateTime($year.'-05-02');
		$workingDays = 0;

		while($workingDays < 2) {

			$isWeekend = in_array((int)$cursor->format('N'), [6, 7], TRUE);

			if($isWeekend === FALSE and in_array($cursor->format('Y-m-d'), $holidays, TRUE) === FALSE) {
				$workingDays++;
			}

			if($workingDays < 2) {
				$cursor->add(new \DateInterval('P1D'));
			}

		}

		return $cursor->format('Y-m-d');

	}

	/**
	 * Jours fériés susceptibles de tomber au début du mois de mai.
	 *
	 * @return string[] Dates ISO
	 */
	private static function getMayHolidays(int $year): array {

		return [
			$year.'-05-01', // fête du travail
			$year.'-05-08', // victoire de 1945
			date('Y-m-d', strtotime(self::getEasterSunday($year).' + 39 days')), // Ascension
		];

	}

	/**
	 * Dimanche de Pâques dans le calendrier grégorien, par l'algorithme dit « anonyme ».
	 *
	 * Calculé plutôt que lu : easter_date() vient de l'extension calendar, qui n'est pas chargée.
	 */
	private static function getEasterSunday(int $year): string {

		$a = $year % 19;
		$b = intdiv($year, 100);
		$c = $year % 100;
		$d = intdiv($b, 4);
		$e = $b % 4;
		$f = intdiv($b + 8, 25);
		$g = intdiv($b - $f + 1, 3);
		$h = (19 * $a + $b - $d - $g + 15) % 30;
		$i = intdiv($c, 4);
		$k = $c % 4;
		$l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
		$m = intdiv($a + 11 * $h + 22 * $l, 451);

		$month = intdiv($h + $l - 7 * $m + 114, 31);
		$day = (($h + $l - 7 * $m + 114) % 31) + 1;

		return sprintf('%04d-%02d-%02d', $year, $month, $day);

	}

	/**
	 * Date limite de dépôt d'une période, lue sur l'exercice qui la gouverne : son régime décide du
	 * formulaire, sa clôture du délai du réel simplifié, sa catégorie juridique du jour du mois. Au
	 * simplifié agricole, la période dit si l'annuelle porte sur l'année civile ou sur l'exercice.
	 *
	 * @param \structure\Structure $eStructure La personne qui déclare la période (FinancialYearLib::getDeclarant())
	 * @param bool $isVatFinancialYear Annuelle sur l'exercice (CA 12 AE) ou intercalaire
	 * @param string|null $cessationDate La veille d'une frontière de personne, quand la période est la dernière de la
	 *                    personne qui cesse
	 */
	private static function getPeriodLimit(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $vatFrequency, string $to, bool $isVatFinancialYear, ?string $cessationDate = NULL): string {

		// La dernière période de la personne qui cesse se dépose dans les trente jours au simplifié agricole (CGI 298 bis,
		// IV) et au réel normal (CGI 287, 4, première phrase), dans les soixante jours au réel simplifié (CGI 287, 4,
		// seconde phrase), quelle que soit sa fréquence. Le délai part de la date d'effet, lendemain de la cessation :
		// aucun texte relu ne fixe son point de départ entre la date de l'apport et la cessation effective.
		if($cessationDate !== NULL) {

			$days = match($eFinancialYear['vatSystem']) {
				\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::REEL_NORMAL => 30,
				\financialYear\FinancialYear::REEL_SIMPLIFIE => 60,
			};

			return date('Y-m-d', strtotime($cessationDate.' + 1 day + '.$days.' days'));

		}

		switch($vatFrequency) {

			// Règle échéance annuelle : https://www.impots.gouv.fr/professionnel/questions/je-suis-soumis-au-regime-simplifie-dimposition-la-tva-quelle-echeance-dois
			case \financialYear\FinancialYear::ANNUALLY:

				// Au simplifié agricole, l'annuelle sur l'année civile se dépose au plus tard le deuxième jour
				// ouvré suivant le 1er mai (BOI-TVA-SECT-80-30-60-20 § 10 et § 30), et BOI-TCA-CAEA § 210 donne
				// le même délai après une cessation d'activité. L'imprimé 3517-AGR et le calendrier fiscal
				// écrivent « 5 mai », qui coïncide avec le deuxième jour ouvré en 2025 et 2026 ; les deux
				// divergent dès 2027 (le 4 mai). Retenu par l'utilisatrice le 13/09/2026.
				//
				// La déclaration selon l'exercice (CA 12 AE) et l'intercalaire gardent leur propre délai :
				// avant le 5 du cinquième mois qui suit leur fin (BOI-TVA-SECT-80-30-60-20 § 40).
				if(DeclarationLib::getCerfa($eFinancialYear) === Declaration::CA12A) {

					$limitMonth = self::getAgriculturalAnnualLimitMonth($to, $isVatFinancialYear);

					if($isVatFinancialYear) {
						$limitDate = $limitMonth.'-05';
					} else {
						$limitDate = self::getSecondWorkingDayOfMay((int)mb_substr($limitMonth, 0, 4));
					}

				} else if(mb_substr($eFinancialYear['endDate'], -5) === '12-31') {

					// Régime simplifié de déclaration, clôture au 31 décembre : deuxième jour ouvré
					// suivant le 1er mai (article A161-28 du CIBS).
					$limitDate = self::getSecondWorkingDayOfMay((int)mb_substr($to, 0, 4) + 1);

				} else {

					// Dans les trois mois de la clôture (article A161-28 du CIBS). On part du 1er du
					// mois de clôture et on recule d'un jour depuis le 4e mois : ajouter trois mois à
					// une fin de mois déborderait sur le mois suivant (31/03 + 3 mois donne le 1er juillet).
					$limitDatetime = new \DateTime(mb_substr($to, 0, 8).'01');
					$limitDatetime->add(new \DateInterval('P4M'));
					$limitDatetime->sub(new \DateInterval('P1D'));

					$limitDate = $limitDatetime->format('Y-m-d');

				}
				break;

			case \financialYear\FinancialYear::QUARTERLY:
			case \financialYear\FinancialYear::MONTHLY:

				$limitMonth = self::getLimitMonth($eFinancialYear['vatSystem'], $vatFrequency, $to);

				// Le simplifié agricole trimestriel se dépose au plus tard le 5 (BOI-TVA-SECT-80-30-60-20 § 200),
				// sans le jour que les autres tirent de la structure
				if(self::isAgriculturalQuarter($eFinancialYear['vatSystem'], $vatFrequency)) {
					$limitDate = $limitMonth.'-05';
				} else {
					$limitDate = $limitMonth.'-'.self::getPeriodLimitDay($eStructure, $eFinancialYear);
				}
				break;

		}

		return $limitDate;

	}

	/**
	 * Le mois de la date limite d'une déclaration mensuelle ou trimestrielle, au format AAAA-MM. Le
	 * simplifié agricole trimestriel se dépose le deuxième mois qui suit la période (BOI-TVA-SECT-80-30-60-20
	 * § 200), le mensuel agricole le mois qui suit (§ 130), comme le réel. L'échéance d'une annuelle dépend
	 * de l'exercice et non de ces trois valeurs : elle se demande à getPeriodLimit(), ou pour la seule
	 * CA12A à getAgriculturalAnnualLimitMonth().
	 */
	public static function getLimitMonth(string $vatSystem, string $vatFrequency, string $to): string {

		if($vatFrequency === \financialYear\FinancialYear::ANNUALLY) {
			throw new \Exception('An annual return limit depends on the financial year');
		}

		// On part du 1er du mois de fin : ajouter des mois à une fin de mois déborderait sur le mois suivant
		$limitDatetime = new \DateTime(mb_substr($to, 0, 8).'01');

		if(self::isAgriculturalQuarter($vatSystem, $vatFrequency)) {
			$limitDatetime->add(new \DateInterval('P2M'));
		} else {
			$limitDatetime->add(new \DateInterval('P1M'));
		}

		return $limitDatetime->format('Y-m');

	}

	/**
	 * Le mois de la date limite d'une annuelle du simplifié agricole (3517-AGR), au format AAAA-MM : mai de
	 * l'année qui suit pour l'année civile (BOI-TVA-SECT-80-30-60-20 § 10), le cinquième mois qui suit la
	 * clôture pour l'annuelle sur l'exercice et l'intercalaire (§ 40). Le jour se décide à getPeriodLimit().
	 */
	public static function getAgriculturalAnnualLimitMonth(string $to, bool $isVatFinancialYear): string {

		if($isVatFinancialYear === FALSE) {
			return ((int)mb_substr($to, 0, 4) + 1).'-05';
		}

		// On part du 1er du mois de clôture : ajouter des mois à une fin de mois déborderait sur le mois suivant
		$limitDatetime = new \DateTime(mb_substr($to, 0, 8).'01');
		$limitDatetime->add(new \DateInterval('P5M'));

		return $limitDatetime->format('Y-m');

	}

	/**
	 * Les mois des quatre acomptes d'une annuelle du simplifié agricole, au format AAAA-MM, versés au plus
	 * tard le 5 du deuxième mois qui suit chaque trimestre civil de la période déclarée : mai, août,
	 * novembre et février pour l'année civile (BOI-TVA-SECT-80-30-60-20 § 30), et pour un exercice décalé
	 * les quatre premiers trimestres civils qu'il touche (§ 40 et son tableau). Un exercice de plus de
	 * douze mois n'en verse pas davantage.
	 */
	public static function getAgriculturalDepositMonths(string $from, string $to): array {

		$quarters = array_slice(self::splitByFrequency(\financialYear\FinancialYear::QUARTERLY, $from, $to), 0, 4);

		return array_map(
			fn(array $quarter) => self::getLimitMonth(\financialYear\FinancialYear::SIMPLIFIE_AGRICOLE, \financialYear\FinancialYear::QUARTERLY, $quarter[1]),
			$quarters
		);

	}

	/**
	 * Un acompte de l'annuelle du simplifié agricole, d'après la TVA due l'année précédente et cette même
	 * TVA avant déduction de celle des immobilisations, qui seule décide de la dispense (CGI, art. 1693 bis
	 * I et II). Une année en crédit n'en appelle aucun.
	 */
	public static function getAgriculturalDeposit(float $due, float $dueBeforeAssets): float {

		if($due <= 0 or $dueBeforeAssets < VatSetting::DEPOSIT_EXEMPTION_MAXIMUM) {
			return 0.0;
		}

		return round($due / VatSetting::DEPOSIT_SHARE, 2);

	}

	/**
	 * Le minimum d'un remboursement de crédit sur une déclaration, d'après son formulaire et la fin de sa
	 * période. Sur la CA3, seule la déclaration de décembre ou du quatrième trimestre porte le crédit de
	 * l'année et suit le minimum annuel.
	 */
	public static function getRefundMinimum(string $cerfa, string $to): int {

		return match($cerfa) {
			Declaration::CA12, Declaration::CA12A => VatSetting::REFUND_MINIMUM_ANNUAL,
			Declaration::CA3 => str_ends_with($to, '-12-31') ? VatSetting::REFUND_MINIMUM_ANNUAL : VatSetting::REFUND_MINIMUM_PERIODIC,
		};

	}

	/**
	 * Le simplifié agricole trimestriel, seul à déposer au deuxième mois qui suit la période, au plus tard le 5
	 * (BOI-TVA-SECT-80-30-60-20 § 200).
	 */
	private static function isAgriculturalQuarter(string $vatSystem, string $vatFrequency): bool {
		return ($vatSystem === \financialYear\FinancialYear::SIMPLIFIE_AGRICOLE and $vatFrequency === \financialYear\FinancialYear::QUARTERLY);
	}

	/**
	 * Le jour de la date limite d'une déclaration mensuelle ou trimestrielle, du 15 au 24 selon le département,
	 * la catégorie juridique, l'initiale et le SIRET.
	 */
	private static function getPeriodLimitDay(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): int {

		$isRegionParisienne = in_array(mb_substr($eStructure['legalPostcode'], 0, 2), ['75', '92', '93', '94']);

		$firstLetter = mb_strtolower(mb_substr($eStructure['legalName'], 0, 1));

		if($isRegionParisienne) {
			if($eFinancialYear['legalCategory'] === \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL) { // Entrepreneur individuel
				if($firstLetter <= 'h') {
					$day = 15;
				} else {
					$day = 17;
				}
			} else if($eFinancialYear['legalCategory'] >= \structure\StructureSetting::CATEGORIE_JURIDIQUE_SOCIETE_ANONYME['from'] and $eFinancialYear['legalCategory'] <= \structure\StructureSetting::CATEGORIE_JURIDIQUE_SOCIETE_ANONYME['to']) { // Société anonyme
				if((int)mb_substr($eStructure['siret'], 0, 2) <= 74) {
					$day = 23;
				} else {
					$day = 24;
				}
			} else { // Autres sociétés
				if((int)mb_substr($eStructure['siret'], 0, 2) <= 68) {
					$day = 19;
				} else if((int)mb_substr($eStructure['siret'], 0, 2) <= 78) {
					$day = 20;
				} else {
					$day = 21;
				}
			} // Autres redevables : 24 (qui ?)
		} else { // Autres départements
			if($eFinancialYear['legalCategory'] === \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL) { // Entrepreneur individuel
				if($firstLetter <= 'h') {
					$day = 16;
				} else {
					$day = 19;
				}
			} else if($eFinancialYear['legalCategory'] >= \structure\StructureSetting::CATEGORIE_JURIDIQUE_SOCIETE_ANONYME['from'] and $eFinancialYear['legalCategory'] <= \structure\StructureSetting::CATEGORIE_JURIDIQUE_SOCIETE_ANONYME['to']) { // Société anonyme
				$day = 24;
			} else { // Autres sociétés
				$day = 21;
			} // Autres redevables : 24 (qui ?)

		}

		return $day;

	}

	/**
	 * Toute la donnée comptable dont un formulaire a besoin, collectée en une fois.
	 *
	 * C'est la seule frontière avec la base : à partir d'ici le calcul est pur (cf. CerfaLib),
	 * ce qui permet de tester les formules sans base de données.
	 */
	public static function getContext(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \Search $search, int $precision = 0): array {

		$checkData = self::getForCheck($eStructure, $search);

		$vatReversal = RawLib::getVatReversalContext(RawLib::getVatReversalDetail($search));

		// La ventilation biens / prestations dépend du plan comptable : le même numéro de compte n'y
		// a pas le même sens (604 = prestations au plan général, animaux au plan agricole)
		$plan = self::getAccountingPlan($eFinancialYear);

		return [
			// Les cases des DOM ne sont pas celles de la métropole (CerfaLib::getTaxRates())
			'vatZone' => $eStructure->getVatZone(),
			'sales' => $checkData['sales'],
			'taxes' => $checkData['taxes'],
			'previousCredit' => self::getPreviousCredit($search),
			'cashLedgerSaleTax' => self::getCashLedgerSaleTax($search, $precision),
			'raw' => [
				'dutyFreePurchase' => RawLib::dutyFreePurchase($search, $precision),
				'exportations' => RawLib::exportations($search, $precision),
				'intracom' => RawLib::intracom($search, $precision),
				'otherNonTaxable' => RawLib::otherNonTaxable($search, $precision),
				'nonTaxableSubsidies' => RawLib::nonTaxableSubsidies($search, $precision),
			],
			// Cessions d'immobilisations : base et taxe, cette dernière ventilée par taux pour que
			// les formulaires qui l'isolent puissent la retirer de la ligne du taux
			'assetDisposal' => [
				'base' => RawLib::assetDisposal($search, $eStructure, $precision),
				'tax' => RawLib::assetDisposalTaxByRate($search, $eStructure, $precision),
			],
			// Retraits d'un bien dans le patrimoine privé passés au journal, livraisons à soi-même, que les
			// formulaires retirent de la ligne du taux comme une cession
			'assetWithdrawal' => [
				'base' => RawLib::assetWithdrawal($search, $eStructure, $precision),
				'tax' => RawLib::assetWithdrawalTaxByRate($search, $eStructure, $precision),
			],
			// Apports et retraits d'un exercice au livre des recettes, que seule leur fiche porte : aucune
			// écriture ne les met sur la ligne du taux
			'assetInKindSheet' => RawLib::assetInKindFromSheet($search, $eStructure, $precision),
			// L'autoconsommation taxée, livraison à soi-même, que les formulaires qui l'isolent retirent de la
			// ligne du taux
			'selfConsumption' => [
				'base' => RawLib::selfConsumptionBase($search, $eStructure, $precision),
				'tax' => RawLib::selfConsumptionTaxByRate($search, $eStructure, $precision),
			],
			// L'OD de la sortie, le groupe de la TVA rendue sur l'autoconsommation et les autres crédits du 44552, et au
			// livre des recettes, où ils ne s'écrivent pas, la fiche et la ligne de la TVA rendue ; à part, la TVA des
			// avoirs de fournisseurs, que seul le 3517-AGR reprend. Le panneau de la ligne lit le même détail.
			'vatReversal' => $vatReversal['vatReversal'],
			'deductibleTaxCredits' => $vatReversal['deductibleTaxCredits'],
			'intracom' => [
				'base' => RawLib::intracomAcquisitionByNature($search, $eStructure, $plan, $precision),
				'tax' => RawLib::dueTaxIntracomByNature($search, $eStructure, $plan, $precision),
			],
			'caughtUp' => self::getCaughtUpTaxes($eStructure, $search),
			// La taxe des factures reçues de biens, déduite sur la période où le droit est né avant leur règlement, en
			// trésorerie (DeclarationPurchaseLib)
			'purchaseRight' => DeclarationPurchaseLib::getContext($eStructure, $eFinancialYear, $search),
		];

	}

	/**
	 * Le crédit que la déclaration précédente reporte sur celle de la période.
	 */
	public static function getPreviousCredit(\Search $search): float {

		$eDeclarationPrevious = self::getPreviousDeclaration($search->get('minDate'));

		if(self::carriesCredit($eDeclarationPrevious) === FALSE) {
			return 0.0;
		}

		return (float)($eDeclarationPrevious['data']['8003'] ?? 0);

	}

	/**
	 * La déclaration précédente reporte-t-elle son crédit sur celle-ci ? Un brouillon n'a pas de valeur
	 * opposable, donc son crédit n'est pas reporté, et sans déclaration le crédit n'est pas connu.
	 */
	private static function carriesCredit(Declaration $eDeclarationPrevious): bool {

		return ($eDeclarationPrevious->notEmpty() and $eDeclarationPrevious['status'] !== Declaration::DRAFT);

	}

	/**
	 * La TVA des écritures rattrapées, datées avant le début de la période, en deux parts : celle dont la déduction
	 * peut encore figurer sur la déclaration, et celle dont le délai est passé.
	 *
	 * La taxe dont la déduction a été omise « peut figurer sur les déclarations ultérieures déposées avant le
	 * 31 décembre de la deuxième année qui suit celle de l'omission », en inscription distincte (article 208 de
	 * l'annexe II au CGI), à la ligne des omissions de déduction de chaque formulaire (notice 3310-CA3-SD 2026, ligne 21).
	 * L'année de l'omission est prise à la date de l'écriture : la déclaration qui devait la prendre a été
	 * déposée cette année-là ou après, donc le délai compté ainsi ne dépasse jamais le délai légal.
	 */
	public static function getCaughtUpTaxes(\structure\Structure $eStructure, \Search $search): array {

		$caughtUp = ['allowed' => [], 'lost' => []];

		// Une recherche par dates seules ne prend rien avant la période (getSearchForPeriod())
		if($search->isFiltered('vatDeclaration') === FALSE and $search->isFiltered('vatPendingFrom') === FALSE) {
			return $caughtUp;
		}

		if($search->isFiltered('vatPendingFrom') and $search->get('vatPendingFrom') >= $search->get('minDate')) {
			return $caughtUp;
		}

		$searchCaughtUp = clone $search;
		$searchCaughtUp->set('vatCaughtUpBefore', $search->get('minDate'));

		if(\journal\OperationLib::applySearch($searchCaughtUp)->exists() === FALSE) {
			return $caughtUp;
		}

		$deadlineFrom = self::getDeductionDeadlineFrom($search);

		$searchAllowed = clone $searchCaughtUp;
		$searchAllowed->set('vatCaughtUpFrom', $deadlineFrom);
		$caughtUp['allowed'] = self::getForCheck($eStructure, $searchAllowed)['taxes'];

		$searchLost = clone $search;
		$searchLost->set('vatCaughtUpBefore', min($deadlineFrom, $search->get('minDate')));
		$caughtUp['lost'] = self::getForCheck($eStructure, $searchLost)['taxes'];

		return $caughtUp;

	}

	/**
	 * Le premier jour dont une déduction omise peut encore figurer sur la déclaration : le 1er janvier de la
	 * deuxième année qui précède son dépôt, au jour du dépôt pour une déclaration déposée, aujourd'hui sinon.
	 *
	 * Une déclaration déposée le 31 décembre de la deuxième année qui suit l'omission prend encore la déduction. L'article
	 * 208, I de l'annexe II au CGI dit « avant le 31 décembre », et la notice du formulaire compte en années de dépôt :
	 * la ligne des omissions reçoit la taxe omise « sur les déclarations déposées depuis le 1er janvier de la deuxième
	 * année précédant celle du dépôt » (notice 3310-CA3-SD 2026, ligne 21 ; notice 3517-S-SD, ligne 25). C'est la
	 * lecture de la notice qui est retenue.
	 */
	public static function getDeductionDeadlineFrom(\Search $search): string {

		$deposit = $search->isFiltered('vatDeclaration') ? $search->get('vatDeclaration')['declaredAt'] : \Clock::date();

		return ((int)mb_substr($deposit, 0, 4) - 2).'-01-01';

	}

	/**
	 * Les intervalles de dates dont les ventes rattrapées ne se régularisent pas sur la déclaration en cours et se
	 * déclarent par une rectificative de leur période (BOI-TVA-DECLA-20-20-20-10) :
	 *  - les ventes datées avant la dernière période dont le remboursement de crédit a été obtenu (§ 240), une
	 *    demande dont ni les écritures ni l'utilisateur ne disent qu'elle a été reçue comptant comme obtenue ;
	 *  - celles d'un exercice antérieur dont la TVA rattrapée dépasse 4 000 € de droits (§ 245).
	 *
	 * Chaque intervalle dit sa raison, que le bloc des écritures rattrapées affiche (VatLib::getCaughtUp()).
	 */
	public static function getRectificationRanges(\Search $search): array {

		$floor = $search->get('vatPendingFrom');
		$minDate = $search->get('minDate');

		if($floor >= $minDate) {
			return [];
		}

		$ranges = [];

		foreach(self::getRefundRequests($floor, $minDate) as $eDeclarationRefund) {

			if(self::isRefundReceived($eDeclarationRefund) or $eDeclarationRefund['refundReceived'] === NULL) {

				$ranges[] = [
					'from' => $floor,
					'to' => date('Y-m-d', strtotime($eDeclarationRefund['from'].' - 1 day')),
					'reason' => 'refund',
					'eDeclaration' => $eDeclarationRefund,
					'eFinancialYear' => new \financialYear\FinancialYear(),
				];

				break;

			}

		}

		$eFinancialYearCurrent = \financialYear\FinancialYearLib::getByDate($minDate);

		if($eFinancialYearCurrent->notEmpty() and $floor < $eFinancialYearCurrent['startDate']) {

			$searchPrevious = clone $search;
			$searchPrevious->set('vatCaughtUpBefore', $eFinancialYearCurrent['startDate']);
			$searchPrevious->set('vatRectified', 'all');

			$cOperation = \journal\OperationLib::applySearch($searchPrevious)
				->select(['financialYear' => ['startDate', 'endDate'], 'amount', 'type'])
				->whereAccountLabel('LIKE', \account\AccountSetting::VAT_SELL_CLASS_PREFIX.'%')
				->getCollection();

			$cFinancialYear = new \Collection();
			$taxByFinancialYear = [];

			foreach($cOperation as $eOperation) {
				$cFinancialYear[$eOperation['financialYear']['id']] = $eOperation['financialYear'];
				$taxByFinancialYear[$eOperation['financialYear']['id']] ??= 0.0;
				$taxByFinancialYear[$eOperation['financialYear']['id']] += ($eOperation['type'] === \journal\Operation::CREDIT) ? $eOperation['amount'] : -$eOperation['amount'];
			}

			foreach($taxByFinancialYear as $financialYearId => $tax) {

				if(round($tax, 2) <= VatSetting::RECTIFICATION_THRESHOLD) {
					continue;
				}

				$eFinancialYear = $cFinancialYear[$financialYearId];

				$ranges[] = [
					'from' => $eFinancialYear['startDate'],
					'to' => $eFinancialYear['endDate'],
					'reason' => 'threshold',
					'eDeclaration' => new Declaration(),
					'eFinancialYear' => $eFinancialYear,
				];

			}

		}

		return $ranges;

	}

	/**
	 * Les déclarations déposées depuis le plancher, avant la période, qui ont demandé un remboursement de crédit,
	 * de la plus récente à la plus ancienne. La demande se lit au montant de la déclaration, qu'elle soit passée par le
	 * formulaire de demande (refundAt) ou par le site des impôts : le § 240 tient au remboursement obtenu, pas au
	 * chemin de la demande.
	 */
	private static function getRefundRequests(string $floor, string $minDate): \Collection {

		return Declaration::model()
			->select(Declaration::getSelection())
			->whereStatus('!=', Declaration::DRAFT)
			->whereFrom('>=', $floor)
			->whereFrom('<', $minDate)
			->sort(['from' => SORT_DESC])
			->getCollection()
			->find(fn(Declaration $eDeclaration) => $eDeclaration->getRefundRequested() > 0);

	}

	/**
	 * Le remboursement demandé est-il arrivé ? Une écriture qui crédite le compte de remboursement après la période
	 * le dit, sinon c'est la réponse de l'utilisateur.
	 */
	private static function isRefundReceived(Declaration $eDeclaration): bool {

		return (
			$eDeclaration['refundReceived'] === TRUE or
			\journal\OperationLib::hasVatRefundAfter($eDeclaration['to'])
		);

	}

	/**
	 * La demande de remboursement sur laquelle l'utilisateur doit répondre avant d'ouvrir la déclaration de la
	 * période : la plus récente avant elle, quand aucune écriture ne dit qu'elle a été reçue et qu'il n'a pas encore
	 * répondu (décidé le 2026-10-12). Vide pour une déclaration déposée, qui a déjà tranché.
	 */
	public static function getRefundUnanswered(string $from, string $to): Declaration {

		$eDeclaration = DeclarationLib::getByDates($from, $to);

		if($eDeclaration->notEmpty() and $eDeclaration['status'] !== Declaration::DRAFT) {
			return new Declaration();
		}

		$eDeclarationFirst = DeclarationLib::getFirstDeclared();

		if($eDeclarationFirst->empty()) {
			return new Declaration();
		}

		$eDeclarationRefund = self::getRefundRequests($eDeclarationFirst['from'], $from)->first() ?? new Declaration();

		if(
			$eDeclarationRefund->empty() or
			$eDeclarationRefund['refundReceived'] !== NULL or
			self::isRefundReceived($eDeclarationRefund)
		) {
			return new Declaration();
		}

		return $eDeclarationRefund;

	}

	/**
	 * Les écritures rattrapées d'une période, rangées pour le bloc qui les montre au-dessus du formulaire, par
	 * période d'origine et par taux :
	 *  - `collected` : les ventes comptées dans les lignes ordinaires, avec la mention de correspondance
	 *    (BOI-TVA-DECLA-20-20-20-10, § 240) ;
	 *  - `deductible` : la TVA déductible portée à la ligne des omissions, case 0059 ;
	 *  - `lost` : celle dont le délai est passé (article 208 de l'annexe II au CGI), rattachée sans être comptée ;
	 *  - `rectification` : les ventes qui se déclarent par une rectificative, que la déclaration ne prend pas ;
	 *  - `rectified` : celles que l'utilisateur dit avoir déclarées ainsi, rattachées sans être comptées.
	 *
	 * Chaque ligne porte la case où va sa TVA, lue dans la classe du formulaire, et non son numéro de ligne, que
	 * chaque formulaire numérote à sa façon.
	 *
	 * @param class-string<CerfaLib> $cerfaClass
	 */
	public static function getCaughtUp(\structure\Structure $eStructure, \Search $search, string $cerfaClass): array {

		$caughtUp = [
			'collected' => [],
			'deductible' => [],
			'lost' => [],
			'rectification' => [],
			'rectified' => [],
		];

		if($search->isFiltered('vatDeclaration') === FALSE and $search->isFiltered('vatPendingFrom') === FALSE) {
			return $caughtUp;
		}

		// Toutes les écritures rattrapées, celles qui attendent une rectificative comprises
		$searchCaughtUp = clone $search;
		$searchCaughtUp->set('vatCaughtUpBefore', $search->get('minDate'));
		$searchCaughtUp->set('vatRectified', 'all');
		$searchCaughtUp->set('vatRectificationRanges', []);

		if(\journal\OperationLib::applySearch($searchCaughtUp)->exists() === FALSE) {
			return $caughtUp;
		}

		$deadlineFrom = self::getDeductionDeadlineFrom($search);

		$searchCounted = clone $search;
		$searchCounted->set('vatCaughtUpBefore', $search->get('minDate'));

		// La taxe d'un règlement que la déclaration de la facture a déjà déduite n'est ni omise ni perdue : elle sort des
		// deux natures, comme elle sort des cases (DeclarationPurchaseLib::getContext())
		$paid = DeclarationPurchase::model()->exists() ? DeclarationPurchaseLib::getPaidDeducted($eStructure, $searchCounted) : [];

		foreach(self::getCaughtUpOrigins($searchCounted) as $origin) {

			$searchOrigin = self::getSearchForOrigin($searchCounted, $origin);

			foreach(self::getForCheck($eStructure, $searchOrigin)['sales'] as $key => $sale) {
				$caughtUp['collected'][] = $origin + [
					'vatRate' => (float)$key,
					'base' => round($sale['amount'], 2),
					'tax' => round($sale['tax'], 2),
					'field' => $cerfaClass::getTaxRates($eStructure->getVatZone())[$key] ?? NULL,
				];
			}

			// Le délai court de la date de l'écriture (getCaughtUpTaxes()) : une période d'origine qui enjambe le
			// 1er janvier limite se partage entre les deux natures
			if($searchOrigin->get('vatCaughtUpBefore') > $deadlineFrom) {

				$searchAllowed = clone $searchOrigin;
				$searchAllowed->set('vatCaughtUpFrom', max($origin['from'], $deadlineFrom));

				$taxes = self::getForCheck($eStructure, $searchAllowed)['taxes'];

				foreach(self::getDeductibleByRate(self::withoutPaidDeducted($eStructure, $taxes, $paid, $searchAllowed)) as $key => $tax) {
					$caughtUp['deductible'][] = $origin + self::getDeductibleRow($key, $tax);
				}

			}

			if($origin['from'] < $deadlineFrom) {

				$searchLost = clone $searchOrigin;
				$searchLost->set('vatCaughtUpBefore', min($searchOrigin->get('vatCaughtUpBefore'), $deadlineFrom));

				// Le délai le plus tardif des écritures de la période, toutes perdues
				$deadline = ((int)mb_substr(min($origin['to'], date('Y-m-d', strtotime($deadlineFrom.' - 1 day'))), 0, 4) + 2).'-12-31';

				$taxes = self::getForCheck($eStructure, $searchLost)['taxes'];

				foreach(self::getDeductibleByRate(self::withoutPaidDeducted($eStructure, $taxes, $paid, $searchLost)) as $key => $tax) {
					$caughtUp['lost'][] = $origin + self::getDeductibleRow($key, $tax) + ['deadline' => $deadline];
				}

			}

		}

		if($search->get('vatRectificationRanges')) {

			$searchRectification = clone $searchCounted;
			$searchRectification->set('vatRectificationNeeded', TRUE);

			foreach(self::getCaughtUpOrigins($searchRectification) as $origin) {

				$range = self::getRectificationRange($search->get('vatRectificationRanges'), $origin['from']);

				foreach(self::getForCheck($eStructure, self::getSearchForOrigin($searchRectification, $origin))['sales'] as $key => $sale) {
					$caughtUp['rectification'][] = $origin + [
						'vatRate' => (float)$key,
						'base' => round($sale['amount'], 2),
						'tax' => round($sale['tax'], 2),
						'reason' => $range['reason'],
						'eDeclaration' => $range['eDeclaration'],
						'eFinancialYear' => $range['eFinancialYear'],
					];
				}

			}

		}

		$searchRectified = clone $searchCounted;
		$searchRectified->set('vatRectified', 'only');

		foreach(self::getCaughtUpOrigins($searchRectified) as $origin) {

			$searchOrigin = self::getSearchForOrigin($searchRectified, $origin);
			$rectifiedAt = max(\journal\OperationLib::applySearch($searchOrigin)->select('vatRectifiedAt')->getColumn('vatRectifiedAt'));

			foreach(self::getForCheck($eStructure, $searchOrigin)['sales'] as $key => $sale) {
				$caughtUp['rectified'][] = $origin + [
					'vatRate' => (float)$key,
					'base' => round($sale['amount'], 2),
					'tax' => round($sale['tax'], 2),
					'rectifiedAt' => $rectifiedAt,
				];
			}

		}

		return $caughtUp;

	}

	/**
	 * Les périodes d'origine des écritures que la recherche retient : celle de la déclaration déposée qui aurait dû
	 * les prendre, ou leur mois quand aucune déclaration de Ouvretaferme ne couvre leur date.
	 */
	private static function getCaughtUpOrigins(\Search $search): array {

		$dates = \journal\OperationLib::applySearch($search)
			->select('date')
			->group('date')
			->sort(['date' => SORT_ASC])
			->getColumn('date');

		if($dates === []) {
			return [];
		}

		$cDeclaration = DeclarationLib::getDeclaredBetween(min($dates), max($dates));

		$origins = [];

		foreach($dates as $date) {

			$eDeclaration = $cDeclaration->find(fn(Declaration $eDeclaration) => $eDeclaration['from'] <= $date and $eDeclaration['to'] >= $date)->first() ?? new Declaration();

			$origin = $eDeclaration->notEmpty()
				? ['from' => $eDeclaration['from'], 'to' => $eDeclaration['to']]
				: ['from' => mb_substr($date, 0, 7).'-01', 'to' => date('Y-m-t', strtotime($date))];

			$origins[$origin['from']] = $origin;

		}

		return array_values($origins);

	}

	/**
	 * La recherche bornée aux écritures rattrapées d'une période d'origine.
	 */
	private static function getSearchForOrigin(\Search $search, array $origin): \Search {

		$searchOrigin = clone $search;
		$searchOrigin->set('vatCaughtUpFrom', $origin['from']);
		$searchOrigin->set('vatCaughtUpBefore', min($search->get('minDate'), date('Y-m-d', strtotime($origin['to'].' + 1 day'))));

		return $searchOrigin;

	}

	/**
	 * L'intervalle de rectification qui porte une date : l'exercice au-delà du seuil d'abord, puisqu'il reste vrai
	 * quel que soit le sort du remboursement.
	 */
	private static function getRectificationRange(array $ranges, string $date): array {

		usort($ranges, fn(array $range1, array $range2) => ($range1['reason'] === 'threshold' ? 0 : 1) <=> ($range2['reason'] === 'threshold' ? 0 : 1));

		foreach($ranges as $range) {
			if($range['from'] <= $date and $range['to'] >= $date) {
				return $range;
			}
		}

		return $ranges[0];

	}

	/**
	 * Une ligne de TVA déductible rattrapée, sa base reconstituée au taux : la déduction se porte à la ligne des
	 * omissions, case 0059 des trois formulaires.
	 */
	private static function getDeductibleRow(string $key, float $tax): array {

		return [
			'vatRate' => (float)$key,
			'base' => ((float)$key > 0) ? round($tax / (float)$key * 100, 2) : 0.0,
			'tax' => round($tax, 2),
			'field' => '0059',
		];

	}

	/**
	 * Les taxes d'un intervalle d'écritures rattrapées, moins la part déjà déduite que portent les lignes de règlement
	 * datées dans cet intervalle (DeclarationPurchaseLib::getPaidDeducted()).
	 *
	 * @param list<array{account: string, vatRate: float, amount: float, date: string}> $paid
	 */
	private static function withoutPaidDeducted(\structure\Structure $eStructure, array $taxes, array $paid, \Search $search): array {

		foreach($paid as $line) {

			if($line['date'] < $search->get('vatCaughtUpFrom') or $line['date'] >= $search->get('vatCaughtUpBefore')) {
				continue;
			}

			$key = (string)self::getClosestVatRate($eStructure, $line['vatRate']);

			$taxes[$line['account']][$key] ??= ['account' => $line['account'], 'vatRate' => $line['vatRate'], 'amount' => 0.0];
			$taxes[$line['account']][$key]['amount'] -= $line['amount'];

		}

		return $taxes;

	}

	/**
	 * La TVA déductible des comptes 4456, sous-comptes compris, par taux.
	 */
	private static function getDeductibleByRate(array $taxes): array {

		$byRate = [];

		foreach($taxes as $account => $taxesByRate) {

			if(str_starts_with((string)$account, \account\AccountSetting::VAT_BUY_CLASS_PREFIX) === FALSE) {
				continue;
			}

			foreach($taxesByRate as $key => $tax) {
				$byRate[$key] ??= 0.0;
				$byRate[$key] += $tax['amount'];
			}

		}

		return array_filter($byRate, fn(float $tax) => round($tax, 2) !== 0.0);

	}

	/**
	 * Le geste « Déclaré par une rectificative » : les ventes de la période que la déclaration ne pouvait pas
	 * régulariser sont prises par elle à son dépôt, sans y être comptées.
	 */
	public static function markRectified(string $from, string $to): void {

		$search = self::getSearchForPeriod($from, $to);

		if($search->get('vatRectificationRanges') === NULL or $search->get('vatRectificationRanges') === []) {
			return;
		}

		$search->set('vatCaughtUpBefore', $from);
		$search->set('vatRectificationNeeded', TRUE);

		\journal\OperationLib::markVatRectified($search);

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_VAT_RECTIFIED, ['from' => $from, 'to' => $to]);

	}

	/**
	 * Lecture du formulaire posté : cases saisies, période déclarée et mode expert.
	 *
	 * Partagé par computeCerfa et saveCerfa, qui doivent interpréter le POST exactement pareil —
	 * sinon l'aperçu affiché et la déclaration enregistrée divergent.
	 */
	public static function readCerfaPost(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): array {

		$from = POST('from');
		$to = POST('to');

		if(self::getPeriodForDates($eStructure, $eFinancialYear, $from, $to) === NULL) {
			throw new \NotExpectedAction('Unknown VAT declaration period');
		}

		$input = $_POST;
		unset($input['from'], $input['to'], $input['financialYear']);

		$expertMode = ((int)($input['expertMode'] ?? 0) === 1);
		unset($input['expertMode']);

		// Ce qui n'a pas la forme d'une case de CERFA n'entre pas dans la déclaration : la colonne
		// qui la porte est un JSON sans schéma, que rien d'autre ne borne
		$input = CerfaLib::sanitizeInput($input);

		return [
			'input' => $input,
			'from' => $from,
			'to' => $to,
			'expertMode' => $expertMode,
			'search' => self::getSearchForPeriod($from, $to),
		];

	}

	/**
	 * Écritures d'une période de TVA, tous exercices confondus : une période déborde souvent sur
	 * l'exercice précédent.
	 *
	 * Une écriture garde sa date et compte dans la déclaration qui l'a prise au dépôt
	 * (`journal\Operation.vatDeclaration`). Une période déclarée relit donc exactement ses écritures.
	 * Une période qui ne l'est pas prend toutes les écritures encore libres jusqu'à sa fin, y compris
	 * celles datées dans une période déjà déclarée, et ne remonte pas avant la première déclaration
	 * déposée (décidé le 2026-10-12) : ce qui la précède n'a jamais été déclaré dans Ouvretaferme.
	 * `minDate` reste le début de la période, que lisent le report de crédit et le millésime du formulaire.
	 *
	 * Passe par un helper pour que l'enregistrement d'une déclaration collecte exactement le même
	 * périmètre que son calcul, sans quoi les valeurs enregistrées et la photo de la comptabilité
	 * prise au même instant ne se compareraient plus.
	 */
	public static function getSearchForPeriod(string $from, string $to): \Search {

		$search = new \Search([
			'minDate' => $from,
			'maxDate' => $to,
			'financialYear' => new \financialYear\FinancialYear(),
		]);

		$eDeclaration = DeclarationLib::getByDates($from, $to);

		if($eDeclaration->notEmpty() and $eDeclaration['status'] !== Declaration::DRAFT) {
			$search->set('vatDeclaration', $eDeclaration);
		} else {

			$eDeclarationFirst = DeclarationLib::getFirstDeclared();

			if($eDeclarationFirst->notEmpty() and $eDeclarationFirst['from'] < $from) {
				$search->set('vatPendingFrom', $eDeclarationFirst['from']);
			} else {
				$search->set('vatPendingFrom', $from);
			}

			$search->set('vatDeclarationDraft', $eDeclaration);

			// Une déclaration déposée ne rattache que ce qu'elle a compté et les ventes déclarées par une rectificative,
			// que le filtre vatRectified sépare déjà : les intervalles ne servent qu'à la déclaration encore ouverte
			$search->set('vatRectificationRanges', self::getRectificationRanges($search));

		}

		return $search;

	}

	/**
	 * Le nombre d'écritures que la période prend : celles que son dépôt rattachera et validera tant qu'elle n'est
	 * pas déclarée, celles qu'il a rattachées ensuite.
	 */
	public static function countOperationsForPeriod(string $from, string $to): int {

		return \journal\OperationLib::applySearch(self::getSearchForPeriod($from, $to))->count();

	}

	/**
	 * La déclaration de la période qui précède celle-ci, vide s'il n'y en a pas.
	 *
	 * Le crédit à reporter est lu sur la déclaration de la période immédiatement précédente, celle
	 * qui s'achève la veille (getPreviousCredit()). Il n'y en a pas toujours une : première déclaration
	 * faite sur {siteName}, changement de fréquence, période sautée. Et un brouillon n'est pas reporté.
	 * Le report reste alors à zéro, et l'écran doit le dire, sans quoi un crédit antérieur se perd en silence.
	 */
	public static function getPreviousDeclaration(string $from): Declaration {

		return DeclarationLib::getPrevious(new Declaration(['from' => $from]));

	}

	/**
	 * Base HT des acquisitions intracommunautaires de biens de la période.
	 *
	 * Sert au contrôle : leur présence est incompatible avec le régime simplifié de déclaration
	 * (BOI-TVA-DECLA-10-20, § 20), qui n'a d'ailleurs aucune ligne pour les accueillir.
	 */
	public static function getIntracomGoodsBase(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \Search $search, int $precision = 0): float {

		$base = RawLib::intracomAcquisitionByNature($search, $eStructure, self::getAccountingPlan($eFinancialYear), $precision);

		return round(array_sum($base['goods'] ?? []), $precision);

	}

	/**
	 * La période porte-t-elle une acquisition intracommunautaire de biens que son formulaire ne sait
	 * pas accueillir ?
	 *
	 * Le 3517-S n'a aucune ligne pour elle, et le régime simplifié de déclaration ne la souffre pas
	 * (BOI-TVA-DECLA-10-20, § 20). Les deux autres formulaires en ont une : la CA3 aux lignes B2 et
	 * 17, le 3517-AGR à sa ligne 13.
	 *
	 * Partagé par l'écran de contrôle, qui le signale avant que la déclaration ne soit remplie, et
	 * par la création des écritures, qui le refuse.
	 */
	public static function hasIntracomGoodsIncompatibility(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, ?string $cerfa, \Search $search): bool {

		if($cerfa !== Declaration::CA12) {
			return FALSE;
		}

		return (self::getIntracomGoodsBase($eStructure, $eFinancialYear, $search) > 0);

	}

	/**
	 * Plan comptable d'un exercice. Il décide de la ventilation biens / prestations, le même numéro
	 * de compte n'ayant pas le même sens d'un plan à l'autre (604 = prestations au plan général,
	 * animaux au plan agricole).
	 *
	 * L'exercice arrive par l'appelant, qui est le seul à savoir de quelle période il parle : le
	 * résoudre ici retomberait sur l'exercice sélectionné, qui n'est pas toujours celui du calcul.
	 */
	public static function getAccountingPlan(\financialYear\FinancialYear $eFinancialYear): string {

		if($eFinancialYear->notEmpty() and $eFinancialYear['plan'] !== NULL) {
			return $eFinancialYear['plan'];
		}

		return \company\CompanySetting::DEFAULT_PLAN;

	}

	/**
	 * Formulaire à appliquer à une période.
	 *
	 * Une déclaration déjà enregistrée garde le sien, millésime compris : c'est celui sur lequel elle
	 * a été calculée et celui que l'écran rend. Sans lui, une structure passée d'un plan comptable ou
	 * d'une fréquence à l'autre verrait ses déclarations passées relues avec un autre formulaire —
	 * cases dérivées non verrouillées, valeurs comptables d'un CERFA qui n'est pas celui affiché.
	 *
	 * Publique parce que le rendu en a besoin autant que le calcul : l'écran doit servir le
	 * formulaire sur lequel les cases dérivées ont été verrouillées et les valeurs comptables
	 * relevées. Deux résolutions concurrentes avaient fini par diverger sur leur critère — l'une
	 * regardait si la déclaration portait des données, l'autre si sa ligne existait — de sorte
	 * qu'une déclaration enregistrée sans données aurait été rendue avec un formulaire et calculée
	 * avec un autre.
	 *
	 * @return class-string<CerfaLib>
	 */
	public static function resolveCerfaClass(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \Search $search, Declaration $eDeclaration = new Declaration()): string {

		if($eDeclaration->hasData()) {
			return $eDeclaration->getCerfaClass();
		}

		$cerfa = DeclarationLib::getCerfa($eFinancialYear);

		// Un exercice qui n'a pas dit son régime de TVA n'a aucun formulaire : on échoue franchement
		// plutôt que d'en servir un autre. C'est le dernier filet, et il a déjà attrapé deux fois un
		// appelant qui laissait cette méthode retomber sur l'exercice sélectionné au lieu de lui
		// passer celui de la période — ne pas le remplacer par une valeur de repli.
		if($cerfa === NULL) {
			throw new \Exception('Missing VAT settings on financial year for structure #'.$eStructure['id']);
		}

		return CerfaLib::resolve($cerfa, CerfaLib::getYearForPeriod($search->get('minDate') ?? \Clock::date()));

	}

	/**
	 * Cases dérivées du formulaire applicable à la période : verrouillées à l'écran, recalculées à
	 * l'enregistrement.
	 */
	public static function getComputedFields(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \Search $search, Declaration $eDeclaration = new Declaration()): array {

		$class = self::resolveCerfaClass($eStructure, $eFinancialYear, $search, $eDeclaration);

		return $class::getComputedFields();

	}

	/**
	 * Ce que la comptabilité dit, case par case, pour le formulaire applicable.
	 *
	 * L'écran s'en sert pour signaler les cases dont la valeur déclarée s'en écarte, et pour offrir
	 * un retour à la valeur comptable.
	 */
	public static function getCollectedData(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \Search $search, int $precision = 0, Declaration $eDeclaration = new Declaration(), \financialYear\FinancialYear $eFinancialYearCerfa = new \financialYear\FinancialYear()): array {

		$class = self::resolveCerfaClass($eStructure, $eFinancialYearCerfa->notEmpty() ? $eFinancialYearCerfa : $eFinancialYear, $search, $eDeclaration);

		$collected = $class::getCollected(self::getContext($eStructure, $eFinancialYear, $search, $precision), $precision);

		// Le crédit reporté ne vient pas du journal mais de la déclaration précédente : quand elle ne le
		// reporte pas, le zéro de la case dit qu'il n'est pas connu, et l'écran ne doit pas le présenter
		// comme la valeur de la comptabilité
		if(self::carriesCredit(self::getPreviousDeclaration($search->get('minDate'))) === FALSE) {
			unset($collected[$class::PREVIOUS_CREDIT_FIELD]);
		}

		return $collected;

	}

	/**
	 * Les écarts des lignes du taux que l'écran du formulaire annonce, et ceux qui empêchent la liquidation, relevés sur la
	 * comptabilité au centime comme le fait la liquidation (`generateOperationsFromDeclaration()`). Relevés sur les cases
	 * arrondies à l'euro, deux arrondis contraires portent un écart de 0,60 € à la tolérance d'un euro, et l'écran annonce
	 * un blocage que la liquidation n'applique pas.
	 *
	 * @param array $declared Les cases de la déclaration affichée
	 * @return array{gaps: array<string, float>, undeclared: array<string, float>}
	 */
	public static function getRateTaxGaps(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \Search $search, array $declared, Declaration $eDeclaration = new Declaration(), \financialYear\FinancialYear $eFinancialYearCerfa = new \financialYear\FinancialYear()): array {

		$class = self::resolveCerfaClass($eStructure, $eFinancialYearCerfa->notEmpty() ? $eFinancialYearCerfa : $eFinancialYear, $search, $eDeclaration);

		// Un formulaire sans ligne du taux (CA3, 3517-S) n'a aucun écart à rendre : la comptabilité de la période n'est pas relue
		if($class::RATE_TAX_FIELDS === []) {
			return ['gaps' => [], 'undeclared' => []];
		}

		$collected = $class::getCollected(self::getContext($eStructure, $eFinancialYear, $search, 2), 2);

		return [
			'gaps' => $class::getRateTaxGaps($collected),
			'undeclared' => $class::getRateTaxUndeclared($collected, $declared),
		];

	}

	/**
	 * Cases dont la comptabilité a bougé depuis le dernier enregistrement de la déclaration.
	 *
	 * On compare deux photos du journal, et non la valeur déclarée à la comptabilité du jour : cette
	 * dernière comparaison ne sait pas distinguer une écriture passée depuis d'une case corrigée à
	 * la main avant l'enregistrement, qui est un droit de l'utilisateur (report d'un crédit antérieur
	 * à l'arrivée sur {siteName}, régularisation).
	 *
	 * Le journal n'est pas figé par le dépôt : lockUntilDate() numérote les écritures existantes,
	 * ce qui les rend immuables, mais rien n'interdit d'en saisir de nouvelles à une date passée
	 * tant que l'exercice est ouvert.
	 *
	 * Vide sur une déclaration enregistrée avant l'arrivée du champ : sans photo de référence, tout
	 * écart serait une supposition.
	 */
	public static function getAccountingChanges(\structure\Structure $eStructure, \Search $search, Declaration $eDeclaration, int $precision = 0): array {

		if($eDeclaration['collectedData'] === NULL) {
			return [];
		}

		// Le formulaire de la déclaration, et non celui applicable à la structure aujourd'hui : la
		// photo a été prise avec ses cases et ses repères de ligne, et c'est aussi avec lui que
		// l'écran la rend (cf. VatUi::getCerfa())
		$class = $eDeclaration->getCerfaClass();

		return $class::getChangedFields(
			$eDeclaration['collectedData'],
			$class::getCollected(self::getContext($eStructure, $eDeclaration['financialYear'], $search, $precision), $precision)
		);

	}

	/**
	 * @param array $input Cases saisies par l'utilisateur ; vide au premier rendu
	 */
	public static function getVatDataDeclaration(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \Search $search = new \Search(), int $precision = 0, array $input = [], Declaration $eDeclaration = new Declaration(), \financialYear\FinancialYear $eFinancialYearCerfa = new \financialYear\FinancialYear()): array {

		$class = self::resolveCerfaClass($eStructure, $eFinancialYearCerfa->notEmpty() ? $eFinancialYearCerfa : $eFinancialYear, $search, $eDeclaration);

		// Le minimum de remboursement suit l'événement que la demande a déjà enregistré : il décide de la case a
		// du cadre VII des formulaires annuels (R-94)
		$eDeclarationRefund = new Declaration([
			'cerfa' => $class::getType(),
			'to' => $search->get('maxDate'),
			'refundEvent' => $eDeclaration->empty() ? NULL : $eDeclaration['refundEvent'],
		]);

		$context = self::getContext($eStructure, $eFinancialYear, $search, $precision) + [
			'refundMinimum' => $eDeclarationRefund->getRefundMinimum(),
		];

		return $class::compute($context, $input, $precision);

	}

	/**
	 * Ce que l'enregistrement retient des cases postées. Hors mode expert, les cases dérivées sont recalculées.
	 *
	 * En mode expert, les saisies sont gardées telles quelles, sauf les cases des ventes à un taux sans ligne : elles
	 * ne se déclarent pas, elles disent ce que la comptabilité constate, et l'envoi aux impôts les lit pour refuser une
	 * ligne A1 qui ne porte pas ces ventes (contrôle de l'envoi, R-96). Prises du POST, le mode expert suffirait
	 * à faire taire ce refus.
	 */
	public static function getVatDataToSave(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, \Search $search, array $input, bool $expertMode, Declaration $eDeclaration = new Declaration(), \financialYear\FinancialYear $eFinancialYearCerfa = new \financialYear\FinancialYear()): array {

		$computed = self::getVatDataDeclaration($eStructure, $eFinancialYear, $search, precision: 0, input: $input, eDeclaration: $eDeclaration, eFinancialYearCerfa: $eFinancialYearCerfa);

		if($expertMode === FALSE) {
			return $computed;
		}

		$class = self::resolveCerfaClass($eStructure, $eFinancialYearCerfa->notEmpty() ? $eFinancialYearCerfa : $eFinancialYear, $search, $eDeclaration);

		$fields = array_keys($class::UNLINED_FIELDS);

		if($class::UNLINED_RATE_FIELD !== '') {
			$fields[] = $class::UNLINED_RATE_FIELD;
		}

		return array_intersect_key($computed, array_flip($fields)) + $input;

	}

	/**
	 * Étape 1 - Débiter :
	 *    - 44571 (TVA collectée), ou le créditer quand le 4457 de la période est débiteur : des avoirs qui dépassent
	 *      les ventes, reportés en déduction par `CerfaLib::carryCreditNotes()`,
	 *    - 4452 (TVA due intracom autoliquidée),
	 *    - 44567 SI crédit de TVA
	 * puis ajuster 44571 / 4452 par 658 ou 758
	 *
	 * Étape 2 - Créditer :
	 *    - 44567 SI report d'un crédit de TVA antérieur (on solde le report entrant),
	 *    - 44562 (TVA sur immos),
	 *    - 44566 (TVA déductible),
	 *    - 445662 (TVA déductible intracom),
	 *    - 44551 SI TVA à décaisser
	 * puis ajuster 44562 / 44566 / 445662 par 658 ou 758
	 *
	 */
	public static function generateOperationsFromDeclaration(\structure\Structure $eStructure, \vat\Declaration $eDeclaration): array {

		$cOperation = new \Collection();

		// On part des écritures
		$search = self::getSearchForPeriod($eDeclaration['from'], $eDeclaration['to']);

		// Sur le formulaire de la déclaration : c'est à ses cases que les montants recalculés seront
		// comparés. L'exercice vient de la déclaration elle-même, qui le porte (vat.yml) : c'est le
		// seul qui vaille ici, une déclaration pouvant être relue depuis n'importe quel exercice.
		$cerfaFromOperations = self::getVatDataDeclaration($eStructure, $eDeclaration['financialYear'], $search, precision: 2, eDeclaration: $eDeclaration);

		// On récupère les données de la déclaration
		$cerfa = $eDeclaration['data'];

		$cAccount = \account\Account::model()
			->select(\account\Account::getSelection())
			->or(
				fn() => $this->whereClass('LIKE', \account\AccountSetting::VAT_BUY_CLASS_PREFIX.'%'),
				fn() => $this->whereClass('LIKE', \account\AccountSetting::VAT_SELL_CLASS_PREFIX.'%'),
				fn() => $this->whereClass('LIKE', \account\AccountSetting::VAT_DEBIT_CLASS.'%'),
				fn() => $this->whereClass('LIKE', \account\AccountSetting::VAT_TO_PAY_INTRACOM_CLASS.'%'),
				// 44552 : hors des préfixes 4456 et 4457, comme le 44551
				fn() => $this->whereClass('LIKE', \account\AccountSetting::VAT_DEDUCTED_TO_REVERSE_CLASS.'%'),
				// 44581 : aucun des préfixes ci-dessus ne l'attrape, et l'écriture d'acompte des
				// déclarations annuelles en a besoin
				fn() => $this->whereClass('LIKE', \account\AccountSetting::VAT_DEPOSIT_CLASS.'%'),
				fn() => $this->whereClass('LIKE', \account\AccountSetting::CHARGES_OTHER_CLASS.'%'),
				fn() => $this->whereClass('LIKE', \account\AccountSetting::PRODUCT_OTHER_CLASS.'%'),
				fn() => $this->whereClass('LIKE', \account\AccountSetting::VAT_REIMBURSE_CLASS.'%'),
				fn() => $this->whereClass('LIKE', \account\AccountSetting::CHARGE_TURNOVER_UNRECUPERABLE_ACCOUNT_CLASS.'%'),
			)
			->getCollection(index: 'class');

		$eThirdParty = \thirdParty\ThirdPartyLib::getByName(VatUi::getTranslations('tresor-public'));
		if($eThirdParty->empty()) {
			$eThirdParty = new \thirdParty\ThirdParty(['name' => VatUi::getTranslations('tresor-public')]);
			\thirdParty\ThirdPartyLib::create($eThirdParty);
		}

		$document = VatUi::getTranslations('document', ['from' => \util\DateUi::numeric($eDeclaration['from']), 'to' => \util\DateUi::numeric($eDeclaration['to'])]);

		// Étape 1
		$vat4452Calculated = RawLib::dueTaxIntracom($search, 2);

		// Le total de TVA brute ne porte pas le même numéro de ligne d'un formulaire à l'autre : 16 sur
		// la CA3, 19 sur le 3517-S, 15 sur le 3517-AGR, qui n'a ni remboursements provisionnels ni
		// sous-total. Aller chercher la case de l'autre formulaire donnerait 0 sans rien dire.
		$grossField = match($eDeclaration['cerfa']) {
			\vat\Declaration::CA3 => '16-number',
			\vat\Declaration::CA12 => '19-number',
			\vat\Declaration::CA12A => '15-number',
		};

		// 44571 - TVA collectée : on retire la TVA d'autoliquidation, qui a son propre compte et se
		// solde par sa propre écriture.
		//
		// Sur le montant du 4452, et non sur la case de la ligne 17 de la CA3 : celle-ci ne porte que
		// les acquisitions de biens — la notice la définit comme « la taxe brute correspondant aux
		// acquisitions taxables déclarées ligne B2 » — alors que le total de TVA brute contient aussi
		// l'autoliquidation sur les prestations de la ligne A3. La retrancher partiellement laissait
		// cette part-là dans le débit du 44571, qu'aucune écriture n'avait servie, et l'ajustement
		// 658/758 absorbait l'écart en constatant un produit exceptionnel sans cause. L'écriture
		// restait équilibrée, donc rien ne l'arrêtait.
		// Une ligne du taux déclarée en base × taux (3517-AGR) laisse au 4457 ce qu'il porte de plus ou de moins : le débit
		// solde le compte tel qu'il est passé, et l'écart déclaré/calculé se mesure contre lui
		$cerfaClass = $eDeclaration->getCerfaClass();

		$vat44571Declared = round(($cerfa[$grossField] ?? 0) - $vat4452Calculated, 2);
		$vat44571Calculated = round($cerfaFromOperations[$grossField] + $cerfaClass::getRateTaxAccountedGap($cerfaFromOperations) - $vat4452Calculated, 2);

		// Une taxe omise (ligne 5B de la CA3, 4B du 3517-AGR) ou déclarée en trop (2C, 2B) sur une période déjà déposée
		// se régularise sur la déclaration en cours, qui ajoute les insuffisances et impute les excédents de
		// déclaration constatés par la structure (notice 3310-CA3-SD 2026, lignes 5B et 2C ; notice 3517-AGR-SD 2025,
		// lignes 4B et 2B), et la structure en passe la pièce dans la période : 44571 au crédit pour une omission, au
		// débit pour un excédent, contre le produit. Ce 44571 sans vente liée n'entre dans aucune ligne du taux : la
		// liquidation le solde contre la dette ou le crédit, à hauteur de la case. Ce que la case déclare au-delà,
		// faute de pièce, reste à l'écart déclaré/calculé, en 658 ou en 758, comme avant.
		$vatRegularization = self::getRegularizationTaxes($search, round($cerfa['0602'] ?? 0, 2), round($cerfa['0603'] ?? 0, 2));
		$vat44571Calculated = round($vat44571Calculated + $vatRegularization['insufficient'], 2);

		// 44552 - TVA antérieurement déduite à reverser : comptée dans la TVA brute par la ligne 0600, et
		// créditée par la pièce de sortie ou le groupe de la TVA rendue sur l'autoconsommation, pas au 44571. Elle sort donc du débit du 44571 pour se solder sur
		// son compte. L'écart déclaré/calculé reste mesuré sur la TVA brute entière : une ligne 0600 saisie à
		// côté de ce qu'écrit la pièce de sortie y apparaît, comme toute autre ligne corrigée à la main.
		$vat44552Calculated = RawLib::vatReversal($search, 2);

		// Le 3517-AGR déclare la TVA des avoirs de fournisseurs en ligne 14 et laisse les lignes 17 et 18 au montant
		// des factures (Ca12a_2025Lib::vatReversalWithCredits()). L'avoir a déjà crédité son 4456 : la liquidation
		// solde ce compte de sa ligne moins l'avoir, et ne débite pas le 44571 de ce que la ligne 14 en reprend.
		// Les factures reçues prises sur la période de leur droit avant leur règlement (DeclarationPurchaseLib) : leurs
		// avoirs entrent en ligne 14 du 3517-AGR comme ceux des écritures, et leur constatation a crédité le 4456
		$purchaseRight = DeclarationPurchaseLib::getContext($eStructure, $eDeclaration['financialYear'], $search);

		$creditsContext = match($eDeclaration['cerfa']) {
			\vat\Declaration::CA12A => RawLib::getVatReversalContext(RawLib::getVatReversalDetail($search)) + ['purchaseRight' => ['credits' => $purchaseRight['credits']]],
			\vat\Declaration::CA3, \vat\Declaration::CA12 => [],
		};
		$vatCreditAsset = CerfaLib::deductibleTaxCreditUnder($creditsContext, \account\AccountSetting::VAT_ASSET_CLASS, []);
		$vatCreditOther = CerfaLib::deductibleTaxCreditUnder($creditsContext, \account\AccountSetting::VAT_BUY_CLASS_PREFIX, [\account\AccountSetting::VAT_ASSET_CLASS]);

		// La taxe des avoirs reportée d'une ligne du taux en déduction (`CerfaLib::carryCreditNotes()`) monte la TVA brute
		// autant que la ligne des omissions, qu'aucun 4456 ne solde : elle sort du débit, qui solde le 4457 réellement
		// passé. La case reste comptée dans l'écart déclaré/calculé, des deux côtés
		$vat44571Debit = round($vat44571Calculated - $vat44552Calculated - $vatCreditAsset - $vatCreditOther - $cerfaFromOperations['0059-credit-notes'] - $vatRegularization['excess'], 2);

		if($vat44552Calculated > 0) {
			$eOperation44552 = new \journal\Operation([
				'account' => $cAccount[\account\AccountSetting::VAT_DEDUCTED_TO_REVERSE_CLASS],
				'accountNumber' => \account\AccountSetting::VAT_DEDUCTED_TO_REVERSE_CLASS,
				'accountLabel' => \account\AccountLabelLib::pad(\account\AccountSetting::VAT_DEDUCTED_TO_REVERSE_CLASS),
				'amount' => $vat44552Calculated,
				'type' => \journal\Operation::DEBIT,
				'description' => VatUi::getTranslations(\account\AccountSetting::VAT_DEDUCTED_TO_REVERSE_CLASS),
				'thirdParty' => $eThirdParty,
				'document' => $document,
			]);
			$cOperation->offsetSet(\account\AccountSetting::VAT_DEDUCTED_TO_REVERSE_CLASS, $eOperation44552);
		}

		// Un 4457 débiteur sur la période se solde au crédit
		if($vat44571Debit !== 0.0) {
			$eOperation44571 = new \journal\Operation([
				'account' => $cAccount[\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT],
				'accountNumber' => \account\AccountSetting::VAT_SELL_CLASS_ACCOUNT,
				'accountLabel' => \account\AccountLabelLib::pad(\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT),
				'amount' => abs($vat44571Debit),
				'type' => $vat44571Debit > 0 ? \journal\Operation::DEBIT : \journal\Operation::CREDIT,
				'description' => VatUi::getTranslations(\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT),
				'thirdParty' => $eThirdParty,
				'document' => $document,
			]);
			$cOperation->offsetSet(\account\AccountSetting::VAT_SELL_CLASS_ACCOUNT, $eOperation44571);
		}

		// 4452 - TVA due intracom, juste à solder car déjà retirée du 44571 ci-dessus.
		//
		// Sur tous les formulaires, et pas seulement la CA3 : les deux branches ci-dessus la sortent
		// du montant porté au 44571, il faut donc l'écrire dans les deux cas. Ne la solder que sur la
		// CA3 laissait le compte crédité indéfiniment sur un 3517-AGR — celui-là même qui a une ligne
		// dédiée aux acquisitions intracommunautaires (ligne 13) — et faisait partir l'écriture de
		// liquidation déséquilibrée du montant de l'autoliquidation.
		if($vat4452Calculated > 0) {

			$eOperation4452 = new \journal\Operation([
				'account' => $cAccount[\account\AccountSetting::VAT_TO_PAY_INTRACOM_CLASS],
				'accountNumber' => \account\AccountSetting::VAT_TO_PAY_INTRACOM_CLASS,
				'accountLabel' => \account\AccountLabelLib::pad(\account\AccountSetting::VAT_TO_PAY_INTRACOM_CLASS),
				'amount' => $vat4452Calculated,
				'type' => \journal\Operation::DEBIT,
				'description' => VatUi::getTranslations(\account\AccountSetting::VAT_TO_PAY_INTRACOM_CLASS),
				'thirdParty' => $eThirdParty,
				'document' => $document,
			]);
			$cOperation->offsetSet(\account\AccountSetting::VAT_TO_PAY_INTRACOM_CLASS, $eOperation4452);

		}

		// Solde : crédit de TVA
		$amountVatCredit = round($cerfa['8003'] ?? 0, 2);
		if($amountVatCredit > 0) {
			$eOperation44567 = new \journal\Operation([
				'account' => $cAccount[\account\AccountSetting::VAT_CREDIT_CLASS],
				'accountNumber' => \account\AccountSetting::VAT_CREDIT_CLASS,
				'accountLabel' => \account\AccountLabelLib::pad(\account\AccountSetting::VAT_CREDIT_CLASS),
				'amount' => $amountVatCredit,
				'type' => \journal\Operation::DEBIT,
				'description' => VatUi::getTranslations(\account\AccountSetting::VAT_CREDIT_CLASS),
				'thirdParty' => $eThirdParty,
				'document' => $document,
			]);
			$cOperation->offsetSet(\account\AccountSetting::VAT_CREDIT_CLASS, $eOperation44567);
		}

		// Étape 2 | Créditer : 44567 SI report d'un crédit antérieur, 44562 (TVA sur immos), 44566 (TVA déductible), 445662 (TVA déductible intracom), 44551 SI TVA à décaisser + ajuster 44562 / 44566 / 445662 par 658 ou 758

		// Solde du report : on solde le crédit de TVA reporté de la période précédente (carry-in 8001 en CA3 / 0058 en CA12)
		$amountVatCreditPrevious = round(($eDeclaration['cerfa'] === \vat\Declaration::CA3 ? ($cerfa['8001'] ?? 0) : ($cerfa['0058'] ?? 0)), 2);
		if($amountVatCreditPrevious > 0) {
			$eOperation44567Previous = new \journal\Operation([
				'account' => $cAccount[\account\AccountSetting::VAT_CREDIT_CLASS],
				'accountNumber' => \account\AccountSetting::VAT_CREDIT_CLASS,
				'accountLabel' => \account\AccountLabelLib::pad(\account\AccountSetting::VAT_CREDIT_CLASS),
				'amount' => $amountVatCreditPrevious,
				'type' => \journal\Operation::CREDIT,
				'description' => VatUi::getTranslations(\account\AccountSetting::VAT_CREDIT_CLASS),
				'thirdParty' => $eThirdParty,
				'document' => $document,
			]);
			$cOperation->append($eOperation44567Previous);
		}

		// Omissions de déduction (case 0059) : la TVA des écritures rattrapées encore dans son délai, que la case
		// déduit à part (article 208 de l'annexe II au CGI) et que 0703 et 0702 ne comptent donc pas. Ce qui se
		// déduit solde le 4456 qui le porte, quelle que soit la ligne qui le déclare (article 1214-44 du
		// règlement ANC n° 2014-03) : chaque compte est crédité de sa part en plus de sa ligne ordinaire.
		$vat0059Declared = round($cerfa['0059'] ?? 0, 2);
		$vat0059Calculated = round($cerfaFromOperations['0059'] ?? 0, 2);

		$caughtUpAllowed = self::getCaughtUpTaxes($eStructure, $search)['allowed'];
		$vat44562CaughtUp = CerfaLib::accountTaxUnder(['taxes' => $caughtUpAllowed], \account\AccountSetting::VAT_ASSET_CLASS, [], 2);
		$vatOtherCaughtUp = CerfaLib::accountTaxUnder(['taxes' => $caughtUpAllowed], \account\AccountSetting::VAT_BUY_CLASS_PREFIX, [\account\AccountSetting::VAT_ASSET_CLASS], 2);

		// La taxe d'une facture reçue rattrapée avant son règlement entre en case 0059 comme une écriture rattrapée, et sa
		// constatation a débité le 4456 qu'elle solde (DeclarationPurchaseLib::writeEntry())
		$vat44562CaughtUp = round($vat44562CaughtUp + CerfaLib::accountTaxUnder(['taxes' => $purchaseRight['caughtUp']], \account\AccountSetting::VAT_ASSET_CLASS, [], 2), 2);
		$vatOtherCaughtUp = round($vatOtherCaughtUp + CerfaLib::accountTaxUnder(['taxes' => $purchaseRight['caughtUp']], \account\AccountSetting::VAT_BUY_CLASS_PREFIX, [\account\AccountSetting::VAT_ASSET_CLASS], 2), 2);

		// La TVA restée aux à-nouveaux, qu'aucune écriture de la période ne porte (getOpeningDeductibleTax()) : ce que la
		// case déclare au-delà des omissions de la comptabilité la déduit à hauteur de ce reste, et solde le 4456 qui la
		// porte, au lieu de partir au 758 comme un écart déclaré/calculé
		$openingTax = self::getOpeningDeductibleTax(\financialYear\FinancialYearLib::getById($eDeclaration['financialYear']['id']), $eDeclaration['from'], $eDeclaration);
		$vat0059Opening = round(min(max(0.0, $vat0059Declared - $vat0059Calculated), $openingTax['amount']), 2);
		$vat0059OpeningByClass = ($vat0059Opening > 0) ? self::splitOpeningDeductibleTax($openingTax['opening'], $vat0059Opening) : [];

		$vat44562CaughtUp = round($vat44562CaughtUp + ($vat0059OpeningByClass[\account\AccountSetting::VAT_ASSET_CLASS] ?? 0.0), 2);
		$vatOtherCaughtUp = round($vatOtherCaughtUp + ($vat0059OpeningByClass[\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT] ?? 0.0), 2);

		// TVA sur immos
		$vat44562Declared = round($cerfa['0703'] ?? 0, 2);
		$vat44562Calculated = round($cerfaFromOperations['0703'], 2);
		$vat44562Credit = round($vat44562Calculated + $vat44562CaughtUp - $vatCreditAsset, 2);
		if($vat44562Credit > 0) {
			$eOperation44562 = new \journal\Operation([
				'account' => $cAccount[\account\AccountSetting::VAT_ASSET_CLASS],
				'accountNumber' => \account\AccountSetting::VAT_ASSET_CLASS,
				'accountLabel' => \account\AccountLabelLib::pad(\account\AccountSetting::VAT_ASSET_CLASS),
				'amount' => $vat44562Credit,
				'type' => \journal\Operation::CREDIT,
				'description' => VatUi::getTranslations(\account\AccountSetting::VAT_ASSET_CLASS),
				'thirdParty' => $eThirdParty,
				'document' => $document,
			]);
			$cOperation->offsetSet(\account\AccountSetting::VAT_ASSET_CLASS, $eOperation44562);
		}

		// Ligne 20 - déductions sur autres biens et services. Seule ligne du CERFA à agréger deux
		// comptes, le 44566 et le 445662, qui se soldent chacun sur sa propre écriture. C'est le
		// total de la ligne qui se compare au déclaré, mais la part intracommunautaire doit en
		// sortir avant d'écrire le 44566 : sinon elle est créditée deux fois, une fois dans le
		// total de la ligne et une fois sur son propre compte, et l'écriture part déséquilibrée.
		$vat0702Declared = round($cerfa['0702'] ?? 0, 2);
		$vat0702Calculated = round($cerfaFromOperations['0702'], 2);

		// TVA déductible intracom, celle des écritures rattrapées comprise : la recherche de la période les lit
		$vat445662Calculated = RawLib::deductibleTaxIntracom($search, 2);

		// TVA sur ABS
		$vat44566Calculated = round($vat0702Calculated + $vatOtherCaughtUp - $vat445662Calculated - $vatCreditOther, 2);
		if($vat44566Calculated > 0) {
			$eOperation44566 = new \journal\Operation([
				'account' => $cAccount[\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT],
				'accountNumber' => \account\AccountSetting::VAT_BUY_CLASS_ACCOUNT,
				'accountLabel' => \account\AccountLabelLib::pad(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT),
				'amount' => $vat44566Calculated,
				'type' => \journal\Operation::CREDIT,
				'description' => VatUi::getTranslations(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT),
				'thirdParty' => $eThirdParty,
				'document' => $document,
			]);
			$cOperation->offsetSet(\account\AccountSetting::VAT_BUY_CLASS_ACCOUNT, $eOperation44566);
		}

		if($vat445662Calculated > 0) {
			$eOperation445662 = new \journal\Operation([
				'account' => $cAccount[\account\AccountSetting::VAT_DEDUCTIBLE_INTRACOM_CLASS],
				'accountNumber' => \account\AccountSetting::VAT_DEDUCTIBLE_INTRACOM_CLASS,
				'accountLabel' => \account\AccountLabelLib::pad(\account\AccountSetting::VAT_DEDUCTIBLE_INTRACOM_CLASS),
				'amount' => $vat445662Calculated,
				'type' => \journal\Operation::CREDIT,
				'description' => VatUi::getTranslations(\account\AccountSetting::VAT_DEDUCTIBLE_INTRACOM_CLASS),
				'thirdParty' => $eThirdParty,
				'document' => $document,
			]);
			$cOperation->offsetSet(\account\AccountSetting::VAT_DEDUCTIBLE_INTRACOM_CLASS, $eOperation445662);
		}

		// Acomptes de TVA : les deux déclarations annuelles en ont, ligne 30 sur le 3517-S et ligne 25
		// sur le 3517-AGR, sur la même case
		$vat44581Declared = 0.0;
		$vat44581Calculated = 0.0;

		if(in_array($eDeclaration['cerfa'], [\vat\Declaration::CA12, \vat\Declaration::CA12A], TRUE)) {
			// Une case que l'utilisateur n'a jamais servie est absente de la déclaration : elle vaut 0
			$vat44581Declared = round($cerfa['0018'] ?? 0, 2);
			$vat44581Calculated = RawLib::deposit($search, 2);
			if($vat44581Calculated > 0) {
				$eOperation44581 = new \journal\Operation([
					'account' => $cAccount[\account\AccountSetting::VAT_DEPOSIT_CLASS],
					'accountNumber' => \account\AccountSetting::VAT_DEPOSIT_CLASS,
					'accountLabel' => \account\AccountLabelLib::pad(\account\AccountSetting::VAT_DEPOSIT_CLASS),
					'amount' => $vat44581Calculated,
					'type' => \journal\Operation::CREDIT,
					'description' => VatUi::getTranslations(\account\AccountSetting::VAT_DEPOSIT_CLASS),
					'thirdParty' => $eThirdParty,
					'document' => $document,
				]);
				$cOperation->offsetSet(\account\AccountSetting::VAT_DEPOSIT_CLASS, $eOperation44581);
			}
		}

		// Solde : TVA à décaisser
		$amountVatToPay = round($cerfa['8901'] ?? 0, 2);
		if($amountVatToPay > 0) {
			$eOperation44551 = new \journal\Operation([
				'account' => $cAccount[\account\AccountSetting::VAT_DEBIT_CLASS],
				'accountNumber' => \account\AccountSetting::VAT_DEBIT_CLASS,
				'accountLabel' => \account\AccountLabelLib::pad(\account\AccountSetting::VAT_DEBIT_CLASS),
				'amount' => $amountVatToPay,
				'type' => \journal\Operation::CREDIT,
				'description' => VatUi::getTranslations(\account\AccountSetting::VAT_DEBIT_CLASS),
				'thirdParty' => $eThirdParty,
				'document' => $document,
			]);
			$cOperation->offsetSet(\account\AccountSetting::VAT_DEBIT_CLASS, $eOperation44551);
		}

		// Remboursement demandé
		$vat44583Declared = round($cerfa['8002'] ?? 0, 2);
		if($vat44583Declared > 0) {
			$eOperation44583 = new \journal\Operation([
				'account' => $cAccount[\account\AccountSetting::VAT_REIMBURSE_CLASS],
				'accountNumber' => \account\AccountSetting::VAT_REIMBURSE_CLASS,
				'accountLabel' => \account\AccountLabelLib::pad(\account\AccountSetting::VAT_REIMBURSE_CLASS),
				'amount' => $vat44583Declared,
				'type' => \journal\Operation::DEBIT,
				'description' => VatUi::getTranslations(\account\AccountSetting::VAT_REIMBURSE_CLASS),
				'thirdParty' => $eThirdParty,
				'document' => $document,
			]);
			$cOperation->offsetSet(\account\AccountSetting::VAT_REIMBURSE_CLASS, $eOperation44583);
		}

		// Équilibrages des arrondis
		$differenceDeclaredAndCalculated =
		  ($vat44571Declared - $vat44571Calculated)  // collectée
		  - ($vat44562Declared - $vat44562Calculated) // déductible immos
		  // Sur le total de la ligne 20, et non sur le seul 44566 : c'est une ligne que
		  // l'utilisateur déclare d'un bloc, sans dire ce qui y revient à l'intracommunautaire
		  - ($vat0702Declared - $vat0702Calculated) // déductible autres
		  // Une omission déplacée à la main de la ligne des immobilisations ou des autres biens vers celle des
		  // omissions laisse son 4456 soldé une seule fois : les deux écarts se compensent
		  - ($vat0059Declared - $vat0059Calculated - $vat0059Opening) // omissions de déduction, à-nouveaux déduits compris
		  // L'excédent déclaré en 2C ou 2B que la pièce de régularisation ne porte pas : un gain, en 758
		  - (round($cerfa['0603'] ?? 0, 2) - $vatRegularization['excess']);

		// Les acomptes n'existent que sur les déclarations annuelles. Rien à ajouter pour la TVA
		// d'autoliquidation : le montant retiré du 44571 est désormais celui de la comptabilité sur
		// les trois formulaires, l'écart déclaré/calculé y est donc nul par construction.
		if($eDeclaration['cerfa'] !== \vat\Declaration::CA3) {
			$differenceDeclaredAndCalculated -= ($vat44581Declared - $vat44581Calculated);
		}

		// Si on a déclaré + => Perte (658) sinon => Gain (758)
		//
		// Rien à écrire quand le déclaré colle au calculé, ce qui est le cas courant : sans ce
		// garde, toute liquidation non corrigée à la main posait une écriture de produit
		// exceptionnel de 0 € au livre-journal.
		$differenceDeclaredAndCalculated = round($differenceDeclaredAndCalculated, 2);

		if($differenceDeclaredAndCalculated !== 0.0) {

			if($differenceDeclaredAndCalculated > 0) {
				$class = \account\AccountSetting::CHARGES_OTHER_CLASS;
				$type = \journal\Operation::DEBIT;
			} else {
				$class = \account\AccountSetting::PRODUCT_OTHER_CLASS;
				$type = \journal\Operation::CREDIT;
			}

			$eOperationDifference = new \journal\Operation([
				'account' => $cAccount[$class],
				'accountNumber' => $class,
				'accountLabel' => \account\AccountLabelLib::pad($class),
				'amount' => abs($differenceDeclaredAndCalculated),
				'type' => $type,
				'description' => VatUi::getTranslations($class),
				'thirdParty' => $eThirdParty,
				'document' => $document,
			]);
			$cOperation->append($eOperationDifference);

		}

		// La taxe sur le chiffre d'affaires des exploitants agricoles, que le virement de TVA de la clôture n'écrit pas
		$cOperationAdar = new \Collection();
		$adarTax = $cerfa['4220'] ?? 0;
		if($adarTax > 0) {

			$eOperationAdar = new \journal\Operation([
				'account' => $cAccount[\account\AccountSetting::CHARGE_TURNOVER_UNRECUPERABLE_ACCOUNT_CLASS],
				'accountNumber' => \account\AccountSetting::CHARGE_TURNOVER_UNRECUPERABLE_ACCOUNT_CLASS,
				'accountLabel' => \account\AccountLabelLib::pad(\account\AccountSetting::CHARGE_TURNOVER_UNRECUPERABLE_ACCOUNT_CLASS),
				'amount' => round($adarTax, 2),
				'type' => \journal\Operation::DEBIT,
				'description' => VatUi::getTranslations(\account\AccountSetting::CHARGE_TURNOVER_UNRECUPERABLE_ACCOUNT_CLASS),
				'thirdParty' => $eThirdParty,
				'document' => $document,
			]);
			$cOperationAdar->append($eOperationAdar);
			$eOperationVatAdar = new \journal\Operation([
				'account' => $cAccount[\account\AccountSetting::VAT_DEBIT_CLASS],
				'accountNumber' => \account\AccountSetting::VAT_DEBIT_CLASS,
				'accountLabel' => \account\AccountLabelLib::pad(\account\AccountSetting::VAT_DEBIT_CLASS),
				'amount' => round($adarTax, 2),
				'type' => \journal\Operation::CREDIT,
				'description' => VatUi::getTranslations(\account\AccountSetting::CHARGE_TURNOVER_UNRECUPERABLE_ACCOUNT_CLASS),
				'thirdParty' => $eThirdParty,
				'document' => $document,
			]);
			$cOperationAdar->append($eOperationVatAdar);

		}

		// Le virement de TVA de la clôture (`\financialYear\ReconciliationLib::getVatEntryLines()`) solde les comptes de
		// TVA de tout l'exercice : il a déjà passé la liquidation de chaque déclaration de cet exercice encore à
		// comptabiliser, et la reproposer l'écrirait deux fois. Il ne reste que la taxe, qu'il n'écrit pas (décidé le
		// 2026-11-20).
		$isLiquidatedByClosing = self::isLiquidatedByClosing($eDeclaration);

		if($isLiquidatedByClosing) {
			$cOperation = $cOperationAdar;
		} else {
			foreach($cOperationAdar as $eOperation) {
				$cOperation->append($eOperation);
			}
		}

		return [
			'cerfaCalculated' => $cerfaFromOperations,
			'cerfaDeclared' => $cerfa,
			'cOperation' => $cOperation,
			'isLiquidatedByClosing' => $isLiquidatedByClosing,
			// Le dépassement d'une ligne du taux aurait servi le 758 de la liquidation, que la clôture a déjà soldé
			'rateTaxUndeclared' => $isLiquidatedByClosing ? [] : $cerfaClass::getRateTaxUndeclared($cerfaFromOperations, $cerfa),
		];

	}

	/**
	 * La part des lignes de régularisation (5B ou 4B pour une omission, 2C ou 2B pour un excédent) que porte une pièce de
	 * la période (getRegularizationPieceSql()) : le solde de son 4457 sans vente liée, au crédit pour une omission, au
	 * débit pour un excédent, borné par la case. Quelle que soit sa règle de TVA : la saisie à la main pose la règle de la
	 * vente, un import peut n'en poser aucune. Le 4457 d'une vente omise que corrige un cahier (getCashLedgerSaleTax())
	 * en fait partie, vente liée comprise.
	 *
	 * @return array{insufficient: float, excess: float}
	 */
	private static function getRegularizationTaxes(\Search $search, float $insufficientDeclared, float $excessDeclared): array {

		if($insufficientDeclared <= 0.0 and $excessDeclared <= 0.0) {
			return ['insufficient' => 0.0, 'excess' => 0.0];
		}

		$balance = round((float)\journal\OperationLib::applySearch($search)
			->whereAccountLabel('LIKE', \account\AccountSetting::VAT_SELL_CLASS_PREFIX.'%')
			->where('(m1.operation IS NULL AND '.self::getRegularizationPieceSql().') OR '.\journal\OperationLib::getCashLedgerHashSql())
			->getValue(new \Sql('SUM(IF(type = "'.\journal\Operation::CREDIT.'", amount, -amount))', 'float')), 2);

		return [
			'insufficient' => round(min(max($insufficientDeclared, 0.0), max($balance, 0.0)), 2),
			'excess' => round(min(max($excessDeclared, 0.0), max(-$balance, 0.0)), 2),
		];

	}

	/**
	 * La TVA des ventes omises d'une période déjà déclarée, que la correction d'un cahier (`cash\LedgerGapLib`) écrit
	 * dans celle-ci : le solde au crédit de son 4457. Elle est due à la date de la vente (CGI art. 269) et se régularise
	 * sur la ligne des insuffisances de la déclaration en cours, 5B de la CA3, AD de la CA12, 4B de la CA12A (notice
	 * 3310-CA3-SD 2026, ligne 5B ; notice 3517-AGR-SD 2025, ligne 4B), que les formulaires en préremplissent, hors des
	 * lignes du taux.
	 */
	public static function getCashLedgerSaleTax(\Search $search, int $precision): float {

		return round((float)\journal\OperationLib::applySearch($search)
			->whereAccountLabel('LIKE', \account\AccountSetting::VAT_SELL_CLASS_PREFIX.'%')
			->where(\journal\OperationLib::getCashLedgerHashSql())
			->getValue(new \Sql('SUM(IF(type = "'.\journal\Operation::CREDIT.'", amount, -amount))', 'float')), $precision);

	}

	/**
	 * La pièce d'une régularisation de TVA, une insuffisance ou un excédent de déclaration que la déclaration en cours
	 * corrige (notice 3310-CA3-SD 2026, lignes 5B et 2C) : le produit (70) contre le 4457 sans vente liée, et rien
	 * d'autre. Elle corrige la taxe d'une vente déjà déclarée sans en faire une : son produit n'est pas du chiffre
	 * d'affaires, ni à une ligne du taux ni en E2. Une vente passe toujours contre un client, une banque ou une caisse,
	 * une liquidation et un report à nouveau sans produit, une bascule d'exigibilité avec son 44588 : aucune n'a cette
	 * forme. Condition sur la ligne m1, qui en fait partie ou non.
	 */
	public static function getRegularizationPieceSql(): string {

		$product = new \journal\OperationModel()
			->where('s1.hash', new \Sql('m1.hash'))
			->whereAccountLabel('LIKE', \account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS.'%')
			->existsSql();

		$tax = new \journal\OperationModel()
			->where('s1.hash', new \Sql('m1.hash'))
			->whereAccountLabel('LIKE', \account\AccountSetting::VAT_SELL_CLASS_PREFIX.'%')
			->whereOperation(NULL)
			->existsSql();

		$other = new \journal\OperationModel()
			->where('s1.hash', new \Sql('m1.hash'))
			->whereAccountLabel('NOT LIKE', \account\AccountSetting::PRODUCT_SOLD_ACCOUNT_CLASS.'%')
			->whereAccountLabel('NOT LIKE', \account\AccountSetting::VAT_SELL_CLASS_PREFIX.'%')
			->existsSql();

		return '('.$product.' AND '.$tax.' AND NOT '.$other.')';

	}

	/**
	 * Vrai quand le virement de TVA de la clôture de l'exercice tient lieu de liquidation à la déclaration.
	 *
	 * Une déclaration comptabilisée par ses écritures a gardé ce que sa comptabilisation a écrit (`liquidatedByClosing`,
	 * posé par createOperations()) : la liquidation entière avant le virement, la taxe seule après. Ni la date, que le
	 * virement perd à chaque fois que la clôture le réenregistre, ni les comptes de ses pièces ne le disent, les pièces
	 * déclarées passant elles aussi par le 44551 ou le 44567. Une déclaration indiquée comptabilisée à la main n'a rien
	 * écrit : elle garde la liquidation.
	 */
	public static function isLiquidatedByClosing(\vat\Declaration $eDeclaration): bool {

		$hasTransfer = \financialYear\ClosingLib::hasVatEntry(
			\financialYear\ReconciliationLib::getByCheck($eDeclaration['financialYear'], \financialYear\ReconciliationLib::CHECK_VAT)
		);

		if($hasTransfer === FALSE) {
			return FALSE;
		}

		if($eDeclaration->isAccounted() === FALSE) {
			return TRUE;
		}

		$eDeclaration->expects(['accountedWithOperations', 'liquidatedByClosing']);

		return (
			$eDeclaration['accountedWithOperations'] === TRUE
			and $eDeclaration['liquidatedByClosing'] === TRUE
		);

	}

	/**
	 * Taxes assimilées déclarées que la liquidation n'écrit pas au livre-journal.
	 *
	 * Le cadre des taxes assimilées entre dans le total à payer du CERFA, mais une seule de ses
	 * lignes est comptabilisée : la taxe sur le chiffre d'affaires des exploitants agricoles
	 * (case 4220), passée au 6352 par le crédit du 44551. C'est presque toujours la seule qu'une
	 * structure agricole serve — mais si elle en sert une autre, redevance sanitaire ou taxe
	 * véhicules, celle-ci est déclarée, payée, et n'apparaît nulle part dans ses comptes.
	 *
	 * On ne devine pas le compte de charge des autres taxes : elles n'ont pas toutes le même, et
	 * l'écriture serait fausse plutôt qu'absente. L'écart est donc calculé pour être dit.
	 */
	public static function getUnbookedAssimilatedTaxes(\vat\Declaration $eDeclaration): float {

		$eDeclaration->expects(['data']);

		$class = $eDeclaration->getCerfaClass();
		$data = $eDeclaration['data'] ?? [];

		if($class::ASSIMILATED_TAXES_FIELD === '') {
			return 0.0;
		}

		$total = (float)($data[$class::ASSIMILATED_TAXES_FIELD] ?? 0);
		$adar = (float)($data['4220'] ?? 0);

		return round(max(0.0, $total - $adar), 2);

	}

	/**
	 * Solde d'un jeu d'écritures : débits moins crédits, nul quand l'écriture est équilibrée.
	 */
	public static function getOperationsBalance(\Collection $cOperation): float {

		return round(
			$cOperation->reduce(
				fn(\journal\Operation $eOperation, float $balance) => $balance + ($eOperation['type'] === \journal\Operation::DEBIT ? $eOperation['amount'] : -$eOperation['amount']),
				0.0
			),
			2
		);

	}

	/**
	 * L'exercice qui reçoit les écritures de liquidation d'une déclaration : createOperations() les date du jour de leur
	 * comptabilisation, c'est donc l'exercice ouvert qui contient ce jour, et non celui qui suit la période déclarée.
	 */
	public static function getFinancialYearForOperations(): \financialYear\FinancialYear {

		return \financialYear\FinancialYearLib::getOpenFinancialYearByDate(\Clock::date());

	}

	public static function createOperations(\structure\Structure $eStructure, \vat\Declaration $eDeclaration, \financialYear\FinancialYear $eFinancialYear): void {

		$data = self::generateOperationsFromDeclaration($eStructure, $eDeclaration);
		$today = \Clock::date();

		$input = [
			'financialYear' => $eFinancialYear['id'],
			'account' => [],
			'accountLabel' => [],
			'description' => [],
			'amount' => [],
			'type' => [],
			'document' => [],
			'vatRate' => [],
			'vatValue' => [],
			'vatRule' => [],
			'comment' => [],
			'thirdParty' => [],
		];

		$index = 0;
		foreach($data['cOperation'] as $eOperation) {

			$input['account'][$index] = $eOperation['account']['id'];
			$input['accountNumber'][$index] = $eOperation['accountNumber'];
			$input['thirdParty'][$index] = $eOperation['thirdParty']['id'];
			$input['date'][$index] = $today;
			$input['paymentDate'][$index] = $today;
			$input['vatRule'][$index] = \journal\Operation::VAT_HC;
			$input['vatValue'][$index] = NULL;

			foreach(['accountLabel', 'description', 'amount', 'type', 'document'] as $field) {
				$input[$field][$index] = $eOperation[$field];
			}

			$index++;
		}

		$fw = new \FailWatch();

		// Une écriture de liquidation déséquilibrée passait sans être arrêtée : prepareOperations()
		// ne contrôle l'équilibre que sur la branche cashflow, et l'ajustement 658/758 compare le
		// déclaré au calculé, il n'équilibre pas l'écriture. On refuse plutôt que d'écrire — un
		// livre-journal déséquilibré coûte bien plus cher à rattraper qu'une comptabilisation
		// remise à plus tard, et l'écart signale un compte de TVA que la liquidation ne solde pas.
		if(self::getOperationsBalance($data['cOperation']) !== 0.0) {
			\Fail::log('Vat::createOperations.unbalanced');
		}

		// Rien à écrire : la clôture a passé la liquidation et la déclaration ne porte pas de taxe
		if($data['isLiquidatedByClosing'] and $data['cOperation']->empty()) {
			\Fail::log('Vat::createOperations.liquidatedByClosing');
		}

		// Un 4457 au-delà de base × taux que la déclaration ne porte pas partirait au 758 : c'est une écriture à corriger, ou
		// une taxe facturée, due du seul fait de sa facturation (CGI, art. 283, 3), à déclarer sur la ligne du taux
		if($data['rateTaxUndeclared'] !== []) {
			\Fail::log('Vat::createOperations.rateTaxUndeclared');
		}

		$fw->validate();

		\journal\Operation::model()->beginTransaction();

		$cOperationLiquidation = \journal\OperationLib::prepareOperations($eStructure, $input);

		if($fw->ko()) {
			\journal\Operation::model()->rollBack();
		} else {
			\journal\OperationLib::attachLiquidationToVatDeclaration($cOperationLiquidation, $eDeclaration);
			\journal\Operation::model()->commit();
		}

		$fw->validate();

		if($fw->ok()) {

			$eDeclaration['status'] = Declaration::ACCOUNTED;
			$eDeclaration['accountedWithOperations'] = TRUE;
			$eDeclaration['liquidatedByClosing'] = $data['isLiquidatedByClosing'];
			DeclarationLib::update($eDeclaration, ['status', 'accountedWithOperations', 'liquidatedByClosing']);

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_VAT_CERFA_OPERATIONS, $eDeclaration);

		}

	}
}

?>
