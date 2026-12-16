<?php
namespace entry;

/**
 * « récolte courgette 12 kg » : une quantité récoltée aujourd'hui sur une culture, ou le jour que la
 * phrase dit (« courgette 12 kg hier »), avec le temps qu'on y a passé (« courgette 12 kg 30 min »), ou le
 * temps seul (« courgette 30 min »), qui laisse l'intervention dans son état.
 *
 * L'intervention se choisit et s'écrit comme dans Consigner (`\planning\HarvestWeekLib::writeEntry()`), pour
 * qu'une même récolte saisie par l'une ou l'autre voie aille sur la même intervention et la laisse dans le
 * même état : `HarvestWeekLib::getTaskForEntry()` la choisit, `TaskLib::prepareHarvestForWeek()` puis
 * `writePreparedHarvestForWeek()` l'écrivent, et terminent une intervention à faire (17/10, Q1).
 * Le temps est celui de l'utilisateur connecté, construit et borné à la journée par les méthodes de
 * Consigner (`HarvestWeekLib::buildTime()`, `checkTimeDay()`), et ajouté sur la même intervention.
 * Le stock reste celui du produit que l'écran de récolte présélectionne.
 *
 * Annuler défait tout ce que la pastille annonce : la récolte, son temps, l'intervention que la saisie a
 * créée, et la remise à faire de celle qu'elle a terminée (Q4). Ce que l'annulation doit rendre est gardé dans un ticket
 * (`setCancel()`), le temps de `EntrySetting::CANCEL_DELAY`. Un temps seul n'a pas de récolte que ce ticket
 * désigne : il prend celui d'un temps (`TimeIntentionLib::setCancel()`), et s'annule comme lui.
 */
class HarvestIntentionLib extends IntentionLib {

	/**
	 * Les espèces connues de la lecture en cours (`EntryLib::getRead()`), par structure (`getKnown()`).
	 */
	private static array $plantsKnown = [];

	/**
	 * Le mot-clé qui dit, après l'espèce, la part sans variété ou sans calibre, découpé comme la phrase : il se
	 * tape, et la puce le pose sous son libellé, que seul l'écran rend
	 * (`HarvestIntentionUi::getUnspecified()`). Le genre départage les deux familles.
	 */
	const array UNSPECIFIED = [
		'variety' => 'non specifiee',
		'harvestSize' => 'non specifie',
	];

	public static function getWords(): array {
		return ['recolte', 'recoltes', 'recolter', 'recoltee', 'recoltees'];
	}

	// La lecture montre espèces, séries, emplacements et récolté du jour : le droit est celui du planning,
	// pas `canRead()`, qui admet aussi un compte école et l'observateur d'un groupe.
	public static function canWrite(\structure\Structure $eStructure): bool {
		return $eStructure->canPlanning();
	}

	public static function writesPlanning(): bool {
		return TRUE;
	}

	// La récolte de la semaine, le bilan de l'année qu'elle grossit, et les récoltes que le bloc des ventes à
	// venir met en face de ce qui est vendu.
	public static function getDashboardBlocks(): array {
		return ['planning-harvest', 'planning-bilan', 'planning-sales'];
	}

	public static function getObjects(\structure\Structure $eStructure, array $reading, \Collection $cElementRead = new \Collection()): \Collection {

		$cPlant = CultivationResolveLib::getPlants($eStructure, $reading['date'], $cElementRead, $reading['complements']['season']);
		$cPlant->setProperty('cPlantKnown', self::getKnown($eStructure, $reading));
		$cPlant->setProperty('slices', []);

		return $cPlant;

	}

	/**
	 * Les séries de l'espèce qui vient d'être récoltée, quand elle en a plusieurs : la récolte d'une espèce se
	 * saisit souvent série après série. Ce sont celles qui ont une récolte à faire, dans la semaine ou en retard,
	 * celles en phase de récolte et celles déjà récoltées ce jour-là, que la liste coche : les autres séries de la
	 * saison, que « Toutes les séries » ajoute à la question (`CultivationResolveLib::resolve()`), n'y viennent pas.
	 * Sous deux séries retenues, il n'y a rien à choisir : l'espèce se nomme d'un mot, sans liste à part.
	 */
	public static function getAgain(\Collection $cElement, int $object): \Collection {

		if($cElement->offsetExists($object) === FALSE) {
			return new \Collection();
		}

		$cCultivation = $cElement[$object]['cCultivation']->find(fn(\series\Cultivation $eCultivation) => (
			$eCultivation['eTaskTarget']->notEmpty() or
			$eCultivation['inPhase'] or
			$eCultivation['today'] !== []
		));

		return ($cCultivation->count() < 2) ? new \Collection() : $cCultivation;

	}

	public static function getNameable(\Collection $cElement): \Collection {
		return $cElement->getProperty('cPlantKnown');
	}

	/**
	 * Une récolte ne se saisit pas à l'avance, ni au-delà de `EntrySetting::PAST_DAYS` : plus
	 * loin, elle passe par l'écran de récolte de son intervention.
	 */
	public static function getDateRefusal(string $date): ?array {
		return self::getPastRefusal($date);
	}

	/**
	 * L'espèce dont le nom est la plus longue suite de mots de la phrase (`IntentionLib::readName()`), sauf quand
	 * les mots qui le suivent continuent celui d'une autre (`IntentionLib::getContinuing()`) : la liste propose
	 * alors les espèces qu'ils commencent. La suite se cherche parmi toutes les espèces de la structure
	 * (`cPlantKnown`, `getObjects()`) : « c de bruxelles 3 kg » nomme C de Bruxelles même sans série, et
	 * `getMissing()` le dit. Une suite que la récolte ne propose pas doit désigner une seule espèce, par son nom
	 * entier ou parce que les autres la prolongent (`getDesignated()`), faute de quoi le refus ne saurait laquelle
	 * nommer : « chou de 3 kg », face à Chou de Bruxelles et Chou de Milan sans série, récolte Chou, et « pomme de
	 * terre 3 kg » comme « pomme de t » nomment Pomme de terre, même quand Pomme de terre nouvelle existe.
	 *
	 * Le refus d'une espèce sans série ne remplace jamais une lecture qui s'enregistre : quand les mots qui
	 * suivent l'espèce proposée disent une de ses variétés (`isVarietyAfter()`), elle se lit avec, et « tomate
	 * cerise noire 3 kg » récolte Tomate, variété Cerise noire, même quand Tomate cerise existe sans série (décidé
	 * le 2026-10-31).
	 *
	 * Sans nom d'espèce, les premiers mots d'une variété de ses séries la désignent (`readByVariety()`).
	 */
	public static function readObject(\Collection $cPlant, array &$words): \plant\Plant {

		$wordsLeft = $words;

		$key = self::readName($cPlant, $wordsLeft);

		if($key === NULL) {
			return self::readByVariety($cPlant, $words);
		}

		$cPlantKnown = $cPlant->getProperty('cPlantKnown');
		$wordsAfter = self::getWordsAfter($wordsLeft, array_diff_key($words, $wordsLeft));
		$cPlantContinuing = self::getContinuing($cPlantKnown, $cPlant[$key], $wordsAfter);

		if($cPlantContinuing->find(fn(\plant\Plant $ePlant) => $cPlant->offsetExists($ePlant['id']))->notEmpty()) {
			return new \plant\Plant();
		}

		$wordsKnown = $words;
		$keyKnown = self::readName($cPlantKnown, $wordsKnown);

		if(
			($cPlantContinuing->offsetExists($keyKnown) or self::getDesignated($cPlantContinuing, self::getStart($cPlant[$key]))->notEmpty()) and
			self::isVarietyAfter($cPlant, $cPlant[$key], $wordsAfter) === FALSE
		) {
			return new \plant\Plant();
		}

		$words = $wordsLeft;

		return $cPlant[$key];

	}

	/**
	 * Parmi les espèces que des mots commencent (`IntentionLib::getContinuing()`), celle que toutes les autres
	 * prolongent, mot pour mot : Pomme de terre face à Pomme de terre nouvelle, qui la continue, mais pas Pomme de
	 * terrine, que l'espace de fin écarte. Aucune quand elles divergent, Chou de Bruxelles face à Chou de Milan.
	 * `$start` ne compare que les noms qui commencent ainsi (`getStart()`), quand il en reste : Grosse citrouille
	 * de Nice, qui porte le nom lu en son milieu, n'empêche pas Citrouille de Nice d'être désignée, mais seule,
	 * c'est elle que « citrouille de nice » désigne.
	 */
	private static function getDesignated(\Collection $cPlantContinuing, string $start): \plant\Plant {

		$names = $cPlantContinuing->makeArray(fn(\plant\Plant $ePlant) => self::getStart($ePlant), preserveKeys: TRUE);
		$namesStarting = array_filter($names, fn(string $name) => str_starts_with($name, $start));

		if($namesStarting !== []) {
			$names = $namesStarting;
		}

		foreach($names as $id => $name) {

			if(array_filter($names, fn(string $nameOther) => str_starts_with($nameOther, $name)) === $names) {
				return $cPlantContinuing[$id];
			}

		}

		return new \plant\Plant();

	}

	/**
	 * Le nom d'une espèce tel que `getDesignated()` compare ceux qui le continuent, mots suivis d'une espace.
	 */
	private static function getStart(\plant\Plant $ePlant): string {
		return implode(' ', EntryLib::split($ePlant['name'])).' ';
	}

	/**
	 * Les mots qui suivent le nom d'une espèce disent-ils une variété de ses séries ? Elle se lit comme
	 * `readQualifiers()` la lit, et les mots qui suivent l'espèce peuvent n'en commencer qu'une, la variété se
	 * tapant encore : « tomate cerise n » va vers Cerise noire.
	 */
	private static function isVarietyAfter(\Collection $cPlant, \plant\Plant $ePlant, array $wordsAfter): bool {

		$cVariety = new \Collection();

		foreach(self::getSlices($cPlant, $ePlant) as $eSlice) {
			$cVariety[$eSlice['variety']['id']] = $eSlice['variety'];
		}

		$wordsVariety = EntryLib::withoutLinks($wordsAfter);

		return (
			self::readName($cVariety, $wordsVariety, withoutLinks: TRUE) !== NULL or
			EntryLib::findObjects($cVariety, implode(' ', $wordsAfter), start: TRUE)->notEmpty()
		);

	}

	/**
	 * L'espèce dont des séries cultivent une variété que les mots commencent (`readVarietyStart()`), la phrase ne
	 * nommant aucune espèce : « hier greffée marnouar 3 caisses » récolte Tomate, dont des séries cultivent Greffée
	 * Marnouar F1 (décidé le 2026-11-01). Les mots restent à la phrase, où `readQualifiers()` lit la variété. Des
	 * mots qui commencent des variétés de deux espèces n'en désignent aucune.
	 */
	private static function readByVariety(\Collection $cPlant, array $words): \plant\Plant {

		$cVariety = new \Collection();
		$plants = [];

		foreach(self::getSlicesByPlant($cPlant) as $plant => $cSlice) {

			foreach($cSlice as $eSlice) {
				$cVariety[$eSlice['variety']['id']] = $eSlice['variety'];
				$plants[$eSlice['variety']['id']][$plant] = $plant;
			}

		}

		$plantsDesignated = [];

		foreach(self::readVarietyStart($cVariety, $words, NULL)['keys'] as $key) {
			$plantsDesignated += $plants[$key];
		}

		return (count($plantsDesignated) === 1) ? $cPlant[array_key_first($plantsDesignated)] : new \plant\Plant();

	}

	/**
	 * Les variétés dont les mots commencent le nom, à partir de son premier mot ou du premier d'une de ses parties
	 * (`getVarietyStarts()`), et ces mots par leur position : les plus nombreux, « greffée marnouar » commence
	 * Greffée Marnouar F1, et « greffée » seul toutes les Greffée. Les liaisons se retirent des deux côtés, comme
	 * pour un nom entier (`readQualifiers()`). Le mot en frappe peut n'être que le début du mot suivant d'un nom
	 * déjà commencé, « greffée marn » ; seul, il n'en commence aucun, pour rester celui d'un complément, comme
	 * « k » de kilos. Un nombre ou un mot d'unité reste de même aux compléments (`isComplement()`).
	 */
	private static function readVarietyStart(\Collection $cVariety, array $words, ?string $typing): array {

		$wordsRead = EntryLib::withoutLinks($words);
		$positions = array_keys($wordsRead);
		$last = count($positions) - 1;

		$keys = [];
		$found = [];

		foreach($cVariety as $key => $eVariety) {

			foreach(self::getVarietyStarts($eVariety) as $names) {

				for($start = 0; $start <= $last; $start++) {

					$matched = [];

					foreach($names as $offset => $name) {

						$index = $start + $offset;

						if($index > $last) {
							break;
						}

						$word = $wordsRead[$positions[$index]];

						if(
							self::isComplement($word) === FALSE and (
								in_array($word, [$name, $name.'s', $name.'x'], TRUE) or
								($index === $last and $word === $typing and $matched !== [] and str_starts_with($name, $word))
							)
						) {
							$matched[] = $positions[$index];
						} else {
							break;
						}

					}

					if(count($matched) > count($found)) {
						$keys = [$key];
						$found = $matched;
					} else if($matched !== [] and $matched === $found and in_array($key, $keys, TRUE) === FALSE) {
						$keys[] = $key;
					}

				}

			}

		}

		return ['keys' => $keys, 'positions' => $found];

	}

	/**
	 * Les mots d'un nom de variété depuis chacun de ses débuts : le premier, et celui qui suit chaque tiret isolé, qui
	 * sépare le code que la structure donne à la variété de son nom, « ZOD - Zodiac F1 », ou l'espèce de la variété,
	 * « Butternut - Vivor ». « zodiac » se lit ainsi comme « zod ». Un tiret collé, « Saint-Fiacre », reste dans
	 * son mot.
	 */
	private static function getVarietyStarts(\plant\Variety $eVariety): array {

		$names = array_values(EntryLib::withoutLinks(EntryLib::split($eVariety['name'])));

		$starts = [$names];

		foreach($names as $offset => $name) {

			if($name === '-' and $offset < count($names) - 1) {
				$starts[] = array_slice($names, $offset + 1);
			}

		}

		return $starts;

	}

	/**
	 * Un nombre ou un mot d'unité dit la quantité, jamais le début d'une variété : « 18 kg » ne commence pas 18 jours,
	 * ni « 3 bottes » Botte ronde. Le nombre a la forme que lit la quantité (`QuantityComplementLib::read()`), y
	 * compris « 12, » en frappe. Le nom entier se lit toujours (`readQualifiers()`).
	 */
	private static function isComplement(string $word): bool {
		return (preg_match('/^-?[0-9]+([.,][0-9]*)?$/', $word) === 1 or UnitComplementLib::getUnits($word, FALSE) !== []);
	}

	/**
	 * Les parts des séries de toutes les espèces proposées, par espèce : les mêmes que `getSlices()` lit pour une
	 * seule, sur les séries que la lecture a chargées (`cCultivation`), puisque les deux se gardent sous la même
	 * clé. Celles qu'il n'a pas encore lues le sont en une requête.
	 */
	private static function getSlicesByPlant(\Collection $cPlant): array {

		$slices = $cPlant->getProperty('slices');
		$plantsUnread = [];

		foreach($cPlant as $ePlant) {

			if(array_key_exists($ePlant['id'], $slices) === FALSE) {
				$slices[$ePlant['id']] = new \Collection();
				$plantsUnread[$ePlant['id']] = TRUE;
			}

		}

		$cCultivation = $cPlant->getProperty('cCultivation')->find(fn(\series\Cultivation $eCultivation) => array_key_exists($eCultivation['plant']['id'], $plantsUnread));

		if($cCultivation->notEmpty()) {

			foreach(\series\SliceLib::getByCultivations($cCultivation) as $eSlice) {
				$slices[$cCultivation[$eSlice['cultivation']['id']]['plant']['id']][] = $eSlice;
			}

		}

		$cPlant->setProperty('slices', $slices);

		return $slices;

	}

	/**
	 * Les parts des séries de l'espèce que la lecture a chargées (`cCultivation`). La lecture les demande deux fois
	 * quand une variété garde l'espèce face à un nom plus long (`isVarietyAfter()`, puis `readQualifiers()`) : elles
	 * se gardent sur la collection des espèces, qui ne vit que le temps de la lecture.
	 */
	private static function getSlices(\Collection $cPlant, \plant\Plant $ePlant): \Collection {

		$slices = $cPlant->getProperty('slices');

		if(array_key_exists($ePlant['id'], $slices) === FALSE) {

			$cCultivation = $cPlant->getProperty('cCultivation')->find(fn(\series\Cultivation $eCultivation) => $eCultivation['plant']->is($ePlant));

			$slices[$ePlant['id']] = $cCultivation->empty() ? new \Collection() : \series\SliceLib::getByCultivations($cCultivation);
			$cPlant->setProperty('slices', $slices);

		}

		return $slices[$ePlant['id']];

	}

	/**
	 * L'espèce que les mots en attente nomment sans que `$cPlant` la propose, avec les gardes de `getMissing()` :
	 * un nom qui en continue un autre, ou qui se tape encore, ne la nomme pas. Le temps la lit de même, `$cPlant`
	 * vide, pour refuser une espèce sans intervention sous son nom (`TimeIntentionLib::getMissing()`).
	 */
	public static function getMissingPlant(\structure\Structure $eStructure, array $reading, \Collection $cPlant, bool $ending): \plant\Plant {

		$cPlantKnown = self::getKnown($eStructure, $reading);

		// Les mots en attente gardent une liaison qui continue un nom (`EntryLib::getPendingRead()`) : le nom se lit
		// sans elle, et la suite avec.
		$words = EntryLib::split($reading['pending']);
		$wordsUnlinked = EntryLib::withoutLinks($words);

		$wordsLeft = $wordsUnlinked;

		$key = self::readName($cPlantKnown, $wordsLeft, withoutLinks: TRUE);

		if($key === NULL) {
			return new \plant\Plant();
		}

		// Les mots qui continuent le nom d'une autre espèce ne nomment pas celle-ci (`readObject()`) : la liste
		// propose celles qu'ils commencent, et quand ils en désignent une (`getDesignated()`), que la récolte ne
		// propose pas, c'est elle qui manque, dès la frappe : « chou de br », face à Chou et à Chou de Bruxelles
		// sans série. Que Chou ait une série ou non n'y change rien, ce n'est pas lui qu'on nomme. Une espèce
		// proposée que rien ne continue se lit, elle ne manque pas.
		$cPlantContinuing = self::getContinuing($cPlantKnown, $cPlantKnown[$key], self::getWordsAfter($words, array_diff_key($wordsUnlinked, $wordsLeft)));

		$ePlantDesignated = self::getDesignated($cPlantContinuing, self::getStart($cPlantKnown[$key]));

		if($cPlant->offsetExists($key) or $cPlantContinuing->notEmpty()) {

			if(
				$cPlantContinuing->find(fn(\plant\Plant $ePlant) => $cPlant->offsetExists($ePlant['id']))->notEmpty() or
				($ePlantDesignated->empty() and $cPlant->offsetExists($key))
			) {
				return new \plant\Plant();
			}

			// Plusieurs suites sans série dont aucune ne prolonge les autres ne disent pas laquelle manque : c'est
			// l'espèce courte qu'on nomme, comme `readObject()` la lit quand elle est proposée.
			if($ePlantDesignated->notEmpty()) {
				$key = $ePlantDesignated['id'];
			}

		}

		// Les mots qui suivent le nom ont déjà dit quelle espèce il commence (`getContinuing()`) : seul un nom que
		// rien ne suit peut encore en commencer un autre, « courge » Courgette. Un nom que les autres ne font que
		// prolonger reste celui qu'on nomme : « pomme de terre » face à Pomme de terre nouvelle.
		$cPlantContinued = ($ending and $cPlantContinuing->empty()) ? EntryLib::findObjects($cPlantKnown, $reading['pending'], start: TRUE, finished: $reading['typing'] === NULL) : new \Collection();
		// Sans début imposé : Courgette, qui commence Courge sans le continuer mot pour mot, doit garder « courge »
		// en attente, et le nom lu n'y désignerait que lui-même.
		$ePlantContinued = self::getDesignated($cPlantContinued, '');

		if(
			$cPlantContinued->find(fn(\plant\Plant $ePlant) => $ePlant['id'] !== $key)->notEmpty() and
			($ePlantContinued->empty() or $ePlantContinued['id'] !== $key)
		) {
			return new \plant\Plant();
		}

		return $cPlantKnown[$key];

	}

	/**
	 * Une espèce de la structure que la récolte ne propose pas : sa série d'une saison à venir ne se récolte pas
	 * encore (`notYet`), sinon elle n'a aucune série sur la saison (`noSeries`), et la liste mène à ce qui lève
	 * le refus (`HarvestIntentionUi::getRefusalResults()`). Les cultures des saisons qui entourent le jour sont
	 * déjà lues, y compris celles qu'aucune espèce ne propose (`cCultivation`, `CultivationResolveLib::getPlants()`) :
	 * seules les espèces se lisent ici.
	 *
	 * Une saison dite est celle qu'on cherche : une série d'une autre saison n'y répond pas. `create` dit si le
	 * membre peut créer la série sur cette saison, avec les mêmes questions que la page qui la crée
	 * (`series:createFromPlant`).
	 *
	 * Les mots qui continuent le nom d'une autre espèce ne nomment pas la plus courte : « pomme de » n'est pas
	 * Pomme. Ils disent ce qui manque quand ils désignent une espèce que la récolte ne propose pas, seule à
	 * commencer ainsi ou prolongée par les autres (`getDesignated()`), dès la frappe : « pomme de t » dit que
	 * Pomme de terre manque, même quand Pomme de terre nouvelle existe. Quand ils en commencent plusieurs sans en
	 * désigner une, l'espèce courte manque si elle n'est pas proposée : « potiron d », face à Potiron de Nice et
	 * Potiron de Milan, dit que Potiron n'a pas de série, jusqu'à ce que la suite désigne l'une d'elles.
	 * Suivi d'un autre mot, « pomme 3 kg », le nom est fini, et suivi d'une espace il ne se continue plus que par
	 * d'autres mots : « courge␠ » n'attend plus Courgette.
	 */
	public static function getMissing(\structure\Structure $eStructure, array $reading, \Collection $cPlant, bool $ending, bool $implicit): ?array {

		$ePlant = self::getMissingPlant($eStructure, $reading, $cPlant, $ending);

		if($ePlant->empty()) {
			return NULL;
		}

		if($reading['complements']['season'] === NULL) {

			$season = week_year(toWeek($reading['date']));

			$eCultivation = $cPlant->getProperty('cCultivation')->find(fn(\series\Cultivation $eCultivation) => (
				$eCultivation['plant']->is($ePlant) and
				$eCultivation['series']['status'] === \series\Series::OPEN and
				$eCultivation['season'] > $season
			), limit: 1, default: new \series\Cultivation());

			if($eCultivation->notEmpty()) {
				return ['reason' => 'notYet', 'object' => $ePlant, 'cultivation' => $eCultivation];
			}

		} else {
			$season = $reading['complements']['season'];
		}

		return [
			'reason' => 'noSeries',
			'object' => $ePlant,
			'value' => $season,
			'create' => (new \series\Series(['structure' => $eStructure])->canCreate() and $eStructure->conf(\map\Configuration::class)->checkSeason($season)),
		];

	}

	/**
	 * Les espèces actives de la structure, avec ou sans série, lues une fois par lecture : le refus de ce qui
	 * manque (`getMissing()`) et celui du mot inconnu (`EntryLib::readUnknown()`) les demandent tous deux.
	 */
	public static function getKnown(\structure\Structure $eStructure, array $reading): \Collection {

		$key = EntryLib::getRead().'-'.$eStructure['id'];

		if(array_key_exists($key, self::$plantsKnown) === FALSE) {
			self::$plantsKnown = [$key => \plant\PlantLib::getByStructure($eStructure, properties: ['id', 'name', 'fqn', 'vignette'])];
		}

		return self::$plantsKnown[$key];

	}

	/**
	 * La variété et le calibre que la phrase dit après l'espèce, tapés ou posés par une puce, dont le jeton se
	 * relit comme un mot : « tomate cœur de bœuf gros 12 kg ». Chaque famille se lit une fois, par le nom le
	 * plus long, ou par « non spécifiée » (`UNSPECIFIED`), qui dit la part sans variété ou sans calibre.
	 *
	 * La série n'est pas encore retenue : la variété se cherche parmi celles des parts de toutes les cultures de
	 * l'espèce que la lecture a chargées (`CultivationResolveLib::getPlants()`, propriété `cCultivation`), et
	 * `resolve()` la refuse si la série retenue ne la cultive pas. Le calibre, parmi ceux de l'espèce.
	 *
	 * `couple` porte :
	 * - `eVariety`, `eSize` : ce que la phrase dit, vides pour « non spécifiée » comme pour ce qu'elle tait ;
	 * - `said` : les familles qu'elle dit, `variety` et `harvestSize` ;
	 * - `named` : par famille dite, les mots qui la disent, liaisons comprises, qu'une puce remplace ;
	 * - `cVariety`, `cSize` : les variétés et les calibres où la phrase cherche, par id ;
	 * - `varieties` : les variétés de chaque culture, par id de culture ;
	 * - `cVarietyChoice`, `cSizeChoice` : les variétés de la série retenue et les calibres de l'espèce, posés par
	 *   `resolveCouple()` hors de la case d'une part, dont le couple est dit ;
	 * - `chips` : par famille, les puces que la liste propose (`cChoice`, `unspecified` pour « Non spécifiée », et
	 *   `selected`, le nom retenu quand la phrase dit la famille, `UNSPECIFIED[<famille>]` pour « Non spécifiée »,
	 *   NULL quand elle ne la dit pas) ;
	 * - `searching` : les mots en attente commencent un nom de puce (`isSearching()`).
	 */
	public static function readQualifiers(\structure\Structure $eStructure, array &$reading, array &$words, \Collection $cElement): void {

		$ePlant = $reading['object'];

		$cCultivation = $cElement->getProperty('cCultivation')->find(fn(\series\Cultivation $eCultivation) => $eCultivation['plant']->is($ePlant));

		$cVariety = new \Collection();
		$varieties = array_fill_keys($cCultivation->getIds(), []);

		foreach(self::getSlices($cElement, $ePlant) as $eSlice) {
			$cVariety[$eSlice['variety']['id']] = $eSlice['variety'];
			$varieties[$eSlice['cultivation']['id']][] = $eSlice['variety']['id'];
		}

		$cVariety->sort(['name'], natural: TRUE);

		$cSize = new \Collection();

		foreach(\plant\SizeLib::getByStructureAndPlant($eStructure, $ePlant) as $eSize) {
			$cSize[$eSize['id']] = $eSize;
		}

		$couple = [
			'eVariety' => new \plant\Variety(),
			'eSize' => new \plant\Size(),
			'said' => [],
			'named' => [],
			'cVariety' => $cVariety,
			'cSize' => $cSize,
			'varieties' => $varieties,
			'cVarietyStarting' => new \Collection(),
			'cVarietyChoice' => new \Collection(),
			'cSizeChoice' => new \Collection(),
			'chips' => [],
			'searching' => FALSE,
		];

		// Les liaisons se retirent pour lire, comme les noms (« cœur bœuf ») ; les mots lus partent par leur
		// position, celles des liaisons qui les séparaient restant aux compléments, qui les ignorent.
		foreach(['variety' => 'eVariety', 'harvestSize' => 'eSize'] as $family => $key) {

			$cChoice = match($family) {
				'variety' => $cVariety,
				'harvestSize' => $cSize,
			};

			$wordsRead = EntryLib::withoutLinks($words);
			$found = self::readName($cChoice, $wordsRead, withoutLinks: TRUE);

			if($found === NULL) {

				$wordsRead = EntryLib::withoutLinks($words);
				$unspecified = self::readName(new \Collection([new \AnonymousElement(['name' => self::UNSPECIFIED[$family]])]), $wordsRead);

				if($unspecified === NULL) {
					continue;
				}

			} else {
				$couple[$key] = $cChoice[$found];
			}

			$couple['said'][] = $family;
			$couple['named'][$family] = self::takeNamed($words, array_keys(array_diff_key(EntryLib::withoutLinks($words), $wordsRead)));

		}

		// Faute de nom entier, les premiers mots d'une variété la disent (décidé le 2026-11-01), après le calibre,
		// dont ils ne prennent pas le nom : « greffée marnouar » dit Greffée Marnouar F1. Quand ils en commencent
		// plusieurs, ils restent à trancher sur la série retenue (`resolveCouple()`).
		if(in_array('variety', $couple['said'], TRUE) === FALSE) {

			['keys' => $keys, 'positions' => $positions] = self::readVarietyStart($cVariety, $words, $reading['typing']);

			if(count($keys) === 1) {
				$couple['eVariety'] = $cVariety[$keys[0]];
				$couple['said'][] = 'variety';
			} else {
				$couple['cVarietyStarting'] = $cVariety->find(fn(\plant\Variety $eVariety) => in_array($eVariety['id'], $keys, TRUE));
			}

			if($keys !== []) {
				$couple['named']['variety'] = self::takeNamed($words, $positions);
			}

		}

		$reading['couple'] = $couple;

	}

	/**
	 * Retire de la phrase les mots lus aux positions dites et rend ceux du nom, du premier au dernier lu, liaisons
	 * comprises : « cœur de bœuf » part entier. Ces mots sont ceux de la phrase, jeton compris : le champ ne les
	 * trouve dans sa frappe que lorsqu'ils y sont tapés (`EntryField.pick()`).
	 */
	private static function takeNamed(array &$words, array $positions): array {

		$first = min($positions);
		$last = max($positions);

		$named = array_values(array_filter($words, fn(int $position) => ($position >= $first and $position <= $last), ARRAY_FILTER_USE_KEY));

		$words = array_diff_key($words, array_flip($positions));

		return $named;

	}

	/**
	 * Un début de nom de variété ou de calibre au mot en frappe, « 12 kg cœ » : la phrase cherche encore une
	 * puce, le moteur ne refuse pas ses mots, et rien ne s'écrit avant qu'ils ne nomment la variété.
	 */
	public static function isSearching(array $reading): bool {
		return $reading['couple']['searching'];
	}

	/**
	 * Les puces de chaque famille que la série propose : toutes, ou, quand les mots en attente finissent par le mot
	 * en frappe et commencent des noms de familles que la phrase ne dit pas, celles qu'ils commencent, et la phrase
	 * cherche alors (`searching`). Une famille que la phrase dit reste en puces, sa valeur retenue (`selected`) :
	 * la choisir de nouveau la retire, comme on décoche une option.
	 *
	 * Une phrase sans aucun mot n'en propose pas : dans la case, où seule elle peut se lire en récolte, le champ vide
	 * demande une quantité, et la liste ne s'ouvre qu'à la première frappe, la ligne qui écrit en tête.
	 */
	private static function setChips(array &$reading, \Collection $cVarietyStarting): void {

		if($reading['blank']) {
			return;
		}

		$couple = &$reading['couple'];

		if($cVarietyStarting->count() > 1 and in_array('variety', $couple['said'], TRUE) === FALSE) {
			$couple['searching'] = TRUE;
			$couple['chips']['variety'] = ['cChoice' => $cVarietyStarting, 'unspecified' => FALSE, 'selected' => NULL];
			return;
		}

		$choices = array_filter([
			'variety' => $couple['cVarietyChoice'],
			'harvestSize' => $couple['cSizeChoice'],
		], fn(\Collection $cChoice) => $cChoice->notEmpty());

		$selected = [
			'variety' => $couple['eVariety']->empty() ? self::UNSPECIFIED['variety'] : $couple['eVariety']['name'],
			'harvestSize' => $couple['eSize']->empty() ? self::UNSPECIFIED['harvestSize'] : $couple['eSize']['name'],
		];

		$searched = self::getSearched($reading, array_filter($choices, fn(string $family) => in_array($family, $couple['said'], TRUE) === FALSE, ARRAY_FILTER_USE_KEY));

		$couple['searching'] = ($searched !== []);

		foreach($choices as $family => $cChoice) {

			if($couple['searching'] === FALSE) {
				$couple['chips'][$family] = [
					'cChoice' => $cChoice,
					'unspecified' => TRUE,
					'selected' => in_array($family, $couple['said'], TRUE) ? $selected[$family] : NULL,
				];
			} else if(array_key_exists($family, $searched)) {
				$couple['chips'][$family] = $searched[$family] + ['selected' => NULL];
			}

		}

	}

	/**
	 * Ce que cherchent les mots en attente, quand ils finissent par le mot en frappe et commencent un nom parmi
	 * `$choices` : par famille, les choix trouvés et si « non spécifiée » en est. Vide quand ils ne cherchent rien.
	 */
	private static function getSearched(array $reading, array $choices): array {

		if($reading['pending'] === NULL or $reading['typing'] === NULL) {
			return [];
		}

		$search = EntryLib::split($reading['pending']);

		if(end($search) !== $reading['typing']) {
			return [];
		}

		$searched = [];

		foreach($choices as $family => $cChoice) {

			$cChoiceFound = $cChoice->find(fn(\Element $eChoice) => self::startsName($eChoice['name'], $search));
			$unspecified = self::startsName(self::UNSPECIFIED[$family], $search);

			if($cChoiceFound->notEmpty() or $unspecified) {
				$searched[$family] = ['cChoice' => $cChoiceFound, 'unspecified' => $unspecified];
			}

		}

		return $searched;

	}

	/**
	 * Le nom commence-t-il par les mots cherchés, le dernier en cours de frappe : « cœ », « cœur bœ ».
	 */
	private static function startsName(string $name, array $search): bool {

		$names = array_values(EntryLib::withoutLinks(EntryLib::split($name)));

		if(count($search) > count($names)) {
			return FALSE;
		}

		$last = array_key_last($search);

		foreach($search as $position => $word) {

			$match = ($position === $last) ? str_starts_with($names[$position], $word) : ($names[$position] === $word);

			if($match === FALSE) {
				return FALSE;
			}

		}

		return TRUE;

	}

	/**
	 * Les séries que les puces proposent sous la série retenue, quand la résolution l'a choisie parmi d'autres :
	 * celles que la question proposerait (`getPlantCarrying()`), pour que la série d'une récolte se change comme sa
	 * variété sans revenir à la question, et sans offrir une série que la variété dite refuserait. Elles gardent
	 * l'ordre de la question, que le choix d'une puce ne change pas : la puce touchée s'allume à sa place au lieu de
	 * passer en tête sous le doigt. La retenue n'y vient en tête que si la question ne la propose pas. La case
	 * dit sa série, et une série nommée dans la phrase se corrige dans la phrase : un autre choix les contredirait
	 * (`seriesNamed`).
	 */
	private static function getCultivationChoices(array $reading, \series\Cultivation $eCultivation, ?array $cell, \Collection $cCultivationNamed): \Collection {

		if($cell !== NULL or $cCultivationNamed->notEmpty()) {
			return new \Collection();
		}

		$cCultivation = self::getPlantCarrying($reading, NULL, $cCultivationNamed)['cCultivation'];

		if($cCultivation->count() < 2) {
			return new \Collection();
		}

		if($cCultivation->offsetExists($eCultivation['id'])) {
			return $cCultivation;
		}

		$cCultivationChoice = new \Collection([$eCultivation['id'] => $eCultivation]);

		foreach($cCultivation as $eCultivationOther) {
			$cCultivationChoice[$eCultivationOther['id']] = $eCultivationOther;
		}

		return $cCultivationChoice;

	}

	/**
	 * L'espèce de la phrase, ses séries réduites à celles qui cultivent la variété dite, ou l'une de celles que ses
	 * premiers mots commencent (décidé le 2026-11-01) : la question ne propose qu'elles. Aucune ne la cultivant, la
	 * question les garde toutes, et la série retenue refuse la variété (`resolveCouple()`). Une série déjà choisie
	 * le reste, et refuse de même une variété qu'elle ne cultive pas, plutôt que d'écrire sur une autre. Les séries
	 * nommées dans la phrase (`readSeries()`) bornent d'abord la question, et la variété se cherche parmi elles.
	 */
	private static function getPlantCarrying(array $reading, ?int $answer, \Collection $cCultivationNamed): \plant\Plant {

		$ePlant = $reading['object'];
		$couple = $reading['couple'];

		if($answer !== NULL and $ePlant['cCultivation']->offsetExists($answer)) {
			return $ePlant;
		}

		$ePlantCarrying = clone $ePlant;

		if($cCultivationNamed->notEmpty()) {
			$ePlantCarrying['cCultivation'] = $cCultivationNamed;
		}

		$varieties = $couple['eVariety']->empty() ? $couple['cVarietyStarting']->getIds() : [$couple['eVariety']['id']];

		if($varieties === []) {
			return $ePlantCarrying;
		}

		$cCultivation = $ePlantCarrying['cCultivation']->find(fn(\series\Cultivation $eCultivation) => array_intersect($couple['varieties'][$eCultivation['id']], $varieties) !== []);

		if($cCultivation->notEmpty()) {
			$ePlantCarrying['cCultivation'] = $cCultivation;
		}

		return $ePlantCarrying;

	}

	/**
	 * Les cultures dont la série porte le nom que disent les mots laissés par l'espèce, ses qualificatifs et les
	 * compléments, retirés alors des mots en attente : la série se tape d'un trait, comme la puce la choisit, sans
	 * l'espèce quand son nom commence par elle (« radis rave red meat » dit Radis rave Red Meat). La lecture
	 * passe après les compléments pour ne jamais leur prendre un nombre, une unité ou un jour qu'un nom de série
	 * porterait aussi (« Radis 2 », « Navet botte »). Deux séries qui se lisent pareil restent toutes deux, et la
	 * question les départage.
	 */
	private static function readSeries(array &$reading): \Collection {

		if($reading['pending'] === NULL) {
			return new \Collection();
		}

		$ePlant = $reading['object'];
		$plant = array_values(EntryLib::withoutLinks(EntryLib::split($ePlant['name'])));

		$names = [];

		foreach($ePlant['cCultivation'] as $eCultivation) {

			$name = array_values(EntryLib::withoutLinks(EntryLib::split($eCultivation['series']['name'])));

			if(array_slice($name, 0, count($plant)) === $plant) {
				$name = array_slice($name, count($plant));
			}

			if($name !== []) {
				$names[$eCultivation['id']] = implode(' ', $name);
			}

		}

		$words = EntryLib::withoutLinks(EntryLib::split($reading['pending']));
		$found = self::readName(new \Collection(array_map(fn(string $name) => new \AnonymousElement(['name' => $name]), $names)), $words, withoutLinks: TRUE);

		if($found === NULL) {
			return new \Collection();
		}

		$reading['pending'] = ($words === []) ? NULL : implode(' ', $words);

		$cultivations = array_keys($names, $names[$found], TRUE);

		return $ePlant['cCultivation']->find(fn(\series\Cultivation $eCultivation) => in_array($eCultivation['id'], $cultivations, TRUE));

	}

	/**
	 * La culture, l'intervention que la récolte complète, l'unité, puis la confirmation.
	 *
	 * Une fois résolue, `complements.unit` porte l'unité qui sera écrite : celle que l'intervention tient
	 * déjà, sinon l'unité dite, sinon l'unité principale de la culture, comme `prepareHarvestForWeek()` la
	 * choisit. Une unité dite autre que celle de la semaine désigne une autre intervention (retour 319,
	 * 17/10, Q3).
	 *
	 * Les caisses restent des caisses dans `complements.unit`, que l'écran lit pour dire ce qui se compte, et
	 * la confirmation porte l'unité écrite, en kilos. Elles se règlent comme dans le panneau Consigner : sur
	 * l'intervention que la récolte compléterait sans unité dite, jamais sur une autre en kilos, et seulement
	 * si elle se compte en kilos (`HarvestEntryUi::getUnitChoices()`) ; au poids que la phrase dit (« 3 caisses
	 * de 8 kg »), qu'elle écrit sur l'espèce comme le champ du panneau, sinon au poids de l'espèce, et sans l'un
	 * ni l'autre la phrase le demande.
	 */
	public static function resolve(\structure\Structure $eStructure, array &$reading, array $answers): void {

		$ePlant = $reading['object'];

		$cell = $answers['cell'];

		// La série de la case n'est pas une réponse parmi d'autres : absente des candidates du jour, elle refuse
		// la phrase au lieu de laisser la résolution en désigner une autre.
		if($cell !== NULL and $ePlant['cCultivation']->offsetExists($cell['eCultivation']['id']) === FALSE) {
			EntryLib::refuse($reading, ['reason' => 'cellSeries']);
			return;
		}

		$cCultivationNamed = self::readSeries($reading);

		$answer = ($cell === NULL) ? $answers['cultivation'] : $cell['eCultivation']['id'];

		// Une série nommée qui contredit la case ou le jeton choisi refuse la phrase, comme une variété que la série
		// ne cultive pas : l'un et l'autre restent à l'écran, rien ne doit s'écrire sur celle qu'ils ne disent pas.
		if(
			$cCultivationNamed->notEmpty() and
			$answer !== NULL and
			$ePlant['cCultivation']->offsetExists($answer) and
			$cCultivationNamed->offsetExists($answer) === FALSE
		) {
			EntryLib::refuse($reading, ['reason' => 'seriesNamed', 'cultivation' => $ePlant['cCultivation'][$answer]]);
			return;
		}

		$resolved = CultivationResolveLib::resolve(self::getPlantCarrying($reading, $answer, $cCultivationNamed), $answer, $answers['all']);

		if($resolved['eCultivation']->empty()) {

			self::fillPlaces($resolved['cCultivation']);

			EntryLib::ask($reading, [
				'name' => 'cultivation',
				'cCultivation' => $resolved['cCultivation'],
				'more' => $resolved['more'],
			]);

			return;

		}

		$eCultivation = $resolved['eCultivation'];

		$reading['cultivation'] = $eCultivation;
		$reading['cCultivation'] = self::getCultivationChoices($reading, $eCultivation, $cell, $cCultivationNamed);

		// Une intervention neuve se construit par `build()`, dont un refus vaut pour la lecture comme pour
		// l'écriture : la phrase ne peut pas s'écrire.
		$fw = new \FailWatch();

		$crate = ($reading['complements']['unit'] === UnitComplementLib::CRATE);

		$couple = self::resolveCouple($eStructure, $reading, $eCultivation, $cell);

		if($couple === NULL) {
			return;
		}

		[$eVariety, $eSize] = $couple;

		// L'unité se compare à celle de la part : une part a ses propres interventions, dans leur propre unité.
		$unitOther = \planning\HarvestWeekLib::getOtherUnit($eStructure, $eCultivation, $reading['date'], $crate ? NULL : $reading['complements']['unit'], $eVariety, $eSize);

		$eTask = \planning\HarvestWeekLib::getTaskForEntry($eStructure, $eCultivation, $reading['date'], $unitOther, $eVariety, $eSize);

		$fw->validate();

		$unit = $eTask['harvestUnit'] ?? $unitOther ?? $eCultivation['mainUnit'];

		$reading['complements']['unit'] = $crate ? UnitComplementLib::CRATE : $unit;

		// Refusé dès le mot, avant la quantité : le nombre tapé ensuite ne changerait rien au refus.
		if($crate and $unit !== \series\Task::KG) {
			EntryLib::refuse($reading, ['reason' => 'crateUnit', 'unit' => $unit]);
			return;
		}

		$crateWeight = $reading['complements']['crateWeight'];

		// Un poids hors des bornes du schéma, que `buildCrate()` refuserait en alerte, se refuse dans la liste,
		// où la phrase se corrige.
		if($crate and $crateWeight !== NULL) {

			[$crateWeightMin, $crateWeightMax] = \plant\Plant::model()->getPropertyRange('crateWeight');

			if($crateWeight < $crateWeightMin or $crateWeight > $crateWeightMax) {
				EntryLib::refuse($reading, ['reason' => 'crateWeight']);
				return;
			}

		}

		$ePlantCrate = $crate ? self::buildCrate($ePlant, $crateWeight) : new \plant\Plant();

		$minutes = $reading['complements']['duration'];

		// Refusé dès la lecture, comme `Timesheet::time.untracked` le refuserait à l'écriture.
		if(is_int($minutes) and $eStructure->hasTime() === FALSE) {
			EntryLib::refuse($reading, ['reason' => 'untracked']);
			return;
		}

		$quantity = $reading['complements']['quantity'];

		// Un début de nom de variété ou de calibre cherche encore sa puce : rien ne s'écrit avant qu'il la nomme.
		if(self::isSearching($reading)) {
			$reading['outcome'] = EntryLib::ASK;
			return;
		}

		if($quantity === NULL) {

			if(is_int($minutes)) {
				self::resolveTime($eStructure, $reading, $eCultivation, $eTask, $unit, $unitOther, $cell, $eVariety, $eSize);
			} else {
				// La quantité attendue se dit dans une unité, que les puces choisissent avant le nombre. Comme celles du
				// couple (`setChips()`), aucune sans un mot : la case vide n'ouvre sa liste qu'à la première frappe.
				$reading['units'] = $reading['blank'] ? [] : self::getUnitChoices($eStructure, $reading, $eCultivation, $unit, $unitOther, $eVariety, $eSize);
				$reading['outcome'] = EntryLib::ASK;
			}

			return;

		}

		if($quantity === 0.0) {
			EntryLib::refuse($reading, ['reason' => 'quantity']);
			return;
		}

		// Un retrait se dit en kilos, et seul. Il corrige un poids déjà écrit, alors que des caisses se convertissent
		// au poids d'une caisse de l'espèce, que chaque récolte en caisses peut réécrire (`HarvestWeekLib::writeCrate()`) :
		// retirer des caisses au poids du jour ne retrouverait pas les kilos qu'elles valaient à l'écriture. Le temps
		// passé s'ajoute, il ne se retire pas, et la ligne ne peut pas dire les deux à la fois.
		if($quantity < 0.0) {

			if($crate) {
				EntryLib::refuse($reading, ['reason' => 'crateRemove']);
				return;
			}

			if(is_int($minutes)) {
				EntryLib::refuse($reading, ['reason' => 'removeTime']);
				return;
			}

		}

		// Sur l'unité dite : des caisses se comptent, même si elles s'écrivent en kilos.
		if(
			in_array($reading['complements']['unit'], EntrySetting::DECIMAL_UNITS, TRUE) === FALSE and
			$quantity !== round($quantity)
		) {
			EntryLib::refuse($reading, ['reason' => 'whole', 'unit' => $reading['complements']['unit']]);
			return;
		}

		// Une espèce sans poids de caisse le demande, une fois le nombre de caisses dit : « 3 caisses de 8 kg ». Un
		// poids encore en frappe, « 3 caisses de 8, », pris sans valeur par son complément, n'écrit pas non plus au
		// poids de l'espèce.
		if(
			$crate and
			(
				$ePlantCrate['crateWeight'] === NULL or
				($crateWeight === NULL and $reading['complementsNamed']['crateWeight'] !== [])
			)
		) {
			$reading['units'] = self::getUnitChoices($eStructure, $reading, $eCultivation, $unit, $unitOther, $eVariety, $eSize);
			$reading['outcome'] = EntryLib::ASK;
			return;
		}

		$crates = $crate ? $quantity : NULL;

		if($crate) {
			$quantity = \planning\HarvestWeekLib::getCrateQuantity($ePlantCrate, $quantity);
		}

		// Le récolté où la saisie s'écrit : celui du couple, dans une case ou quand la phrase en dit un, sinon celui
		// du jour entier, comme `TaskLib::getHarvestedForWrite()` le relira.
		$part = ($cell !== NULL or $reading['couple']['said'] !== []);

		$today = self::getToday($eCultivation, $eTask, $unit, $reading['date'], $part);

		// Refusés dès la lecture, comme `prepareHarvestForWeek()` les refuserait à l'écriture :
		// - sur le jour entier, une part répartie par variété ou par calibre (`Task::harvestMore.ventilated`) ;
		// - un retrait au-delà du récolté (`Task::harvestMore.day`) ;
		// - un retrait sans intervention, qui n'a rien à rendre.
		// Le jour entier se compare à la récolte de la culture : deux interventions le même jour la partagent, et
		// `buildHarvests()` refuse aussi celle qui rendrait plus que sa part (`Task::harvestDates.negative`).
		if($quantity < 0.0) {

			if($part === FALSE and self::isVentilated($eStructure, $eCultivation, $reading['date'], $unit)) {
				EntryLib::refuse($reading, ['reason' => 'removeVentilated']);
				return;
			}

			if($eTask->exists() === FALSE or round($today + $quantity, 2) < 0.0) {
				EntryLib::refuse($reading, ['reason' => 'removeMore', 'today' => $eTask->exists() ? $today : 0.0, 'unit' => $unit]);
				return;
			}

		}

		self::fillPlaces(new \Collection([$eCultivation]));

		$reading['units'] = ($quantity > 0.0) ? self::getUnitChoices($eStructure, $reading, $eCultivation, $unit, $unitOther, $eVariety, $eSize) : [];

		$reading['confirmation'] = [
			'quantity' => $quantity,
			'crates' => $crates,
			'ePlantCrate' => $ePlantCrate,
			'unit' => $unit,
			'minutes' => is_int($minutes) ? $minutes : NULL,
			'date' => $reading['date'],
			'today' => round($today + $quantity, 2),
			'part' => $part,
			'eTask' => $eTask,
			'eTaskDelayed' => CultivationResolveLib::getDelayed($eTask, toWeek($reading['date'])),
			'created' => ($eTask->exists() === FALSE),
			'eProduct' => self::getProduct($eStructure, $eCultivation, $eTask, $unit),
			'cell' => $cell,
			'eVariety' => $eVariety,
			'eSize' => $eSize,
			// Qui saisit, le membre connecté, à qui `prepare()` attribue le temps dit.
			'eUser' => \user\ConnectionLib::getOnline(),
		];

		$reading['outcome'] = EntryLib::WRITE;

	}

	/**
	 * Le poids d'une caisse auquel la récolte se convertit, et qu'elle écrit sur l'espèce quand la phrase en dit
	 * un autre (`\planning\HarvestWeekLib::writeCrate()`). Le poids dit se construit comme le panneau Consigner
	 * construit le sien, dont il reprend les bornes et le refus. Sans poids dit, celui de l'espèce, absent compris.
	 */
	private static function buildCrate(\plant\Plant $ePlant, ?float $crateWeight): \plant\Plant {

		if($crateWeight === NULL) {

			return new \plant\Plant([
				'id' => $ePlant['id'],
				'crateWeight' => $ePlant['crateWeight'],
				'crateWeightChanged' => FALSE,
			]);

		}

		$fw = new \FailWatch();

		$ePlantCrate = \planning\HarvestWeekLib::buildCrate($ePlant, ['crate' => '1', 'crateWeight' => (string)$crateWeight]);

		$fw->validate();

		return $ePlantCrate;

	}

	/**
	 * Les unités que la quantité attendue, puis la ligne qui écrit, proposent en puces, dans l'ordre de
	 * l'énumération, les caisses derrière les kilos, celle qui s'écrira marquée (`selected`), avec le mot que sa
	 * puce pose dans la phrase (`word`) : chacune est une phrase que `resolve()` lit, comme si ce mot était tapé,
	 * et aucune ne s'offre seule. Une unité autre que celle de la semaine va sur l'intervention de la semaine dans
	 * cette unité, ou sur une neuve, comme dans le panneau Consigner (`HarvestEntryUi::getUnitChoices()`).
	 *
	 * Les caisses se règlent sur l'unité de la semaine, celle qu'écrit la récolte sans unité dite, et s'offrent
	 * aux conditions où `resolve()` les accepte : en kilos. Une espèce sans poids de caisse le demande ensuite
	 * dans la phrase, comme le panneau Consigner le demande à côté du nombre. Une quantité décimale
	 * ne s'offre qu'aux unités qui en acceptent (`EntrySetting::DECIMAL_UNITS`) : les autres la refuseraient. Avant
	 * le nombre, toutes s'offrent.
	 *
	 * Un retrait n'en propose pas : il corrige l'intervention où la récolte est écrite, et une autre unité en
	 * désigne une autre.
	 */
	private static function getUnitChoices(\structure\Structure $eStructure, array $reading, \series\Cultivation $eCultivation, string $unit, ?string $unitOther, \plant\Variety $eVariety, \plant\Size $eSize): array {

		$unitWeek = ($unitOther === NULL) ?
			$unit :
			\planning\HarvestWeekLib::getEntryUnit($eCultivation, \planning\HarvestWeekLib::getTaskWeek($eStructure, $eCultivation, toWeek($reading['date']), $eVariety, $eSize));

		$units = [];

		// Les caisses suivent les kilos qu'elles convertissent, comme dans le panneau Consigner.
		foreach(\series\Task::model()->getPropertyEnum('harvestUnit') as $unitChoice) {

			$units[] = $unitChoice;

			if($unitChoice === \series\Task::KG and $unitWeek === \series\Task::KG) {
				$units[] = UnitComplementLib::CRATE;
			}

		}

		$quantity = $reading['complements']['quantity'];

		if($quantity !== NULL and $quantity !== round($quantity)) {
			$units = array_intersect($units, EntrySetting::DECIMAL_UNITS);
		}

		if(count($units) < 2) {
			return [];
		}

		return array_map(fn(string $unitChoice) => [
			'unit' => $unitChoice,
			'word' => UnitComplementLib::getWord($unitChoice),
			'selected' => ($unitChoice === $reading['complements']['unit']),
		], array_values($units));

	}

	/**
	 * Le couple où la récolte s'écrit, `NULL` quand la phrase est refusée. La case d'une part fixe le sien, même vide, que
	 * la phrase peut redire mais pas contredire ; la case de la série et le menu prennent celui que la phrase dit,
	 * aucun quand elle n'en dit pas. Une variété se refuse sur une série qui ne la cultive pas ; le calibre lu est
	 * toujours un de ceux de l'espèce. Le couple dit passe ensuite par la sonde du planning
	 * (`HarvestWeekLib::getCoupleProbe()`), comme celui d'une case (`EntryLib::getCell()`) : ses refus restent
	 * dans le `FailWatch` de `resolve()`.
	 *
	 * Pose aussi ce que l'écran propose en puces (`cVarietyChoice`, `cSizeChoice`) : les variétés de la série et
	 * les calibres de l'espèce, aucun dans la case d'une part, dont le couple est dit.
	 */
	private static function resolveCouple(\structure\Structure $eStructure, array &$reading, \series\Cultivation $eCultivation, ?array $cell): ?array {

		$couple = $reading['couple'];

		$said = [
			'variety' => in_array('variety', $couple['said'], TRUE),
			'harvestSize' => in_array('harvestSize', $couple['said'], TRUE),
		];

		if($cell !== NULL and $cell['part']) {

			if(
				($said['variety'] and $couple['eVariety']->is($cell['eVariety']) === FALSE) or
				($said['harvestSize'] and $couple['eSize']->is($cell['eSize']) === FALSE)
			) {
				EntryLib::refuse($reading, ['reason' => 'cellCouple']);
				return NULL;
			}

			return [$cell['eVariety'], $cell['eSize']];

		}

		$cVarietyChoice = self::getVarietyChoices($couple, $eCultivation);

		// Les premiers mots de plusieurs variétés se tranchent sur la série retenue : celle qu'elle seule cultive est
		// dite, la puce cochée ; plusieurs restent seules en puces, et la phrase les cherche encore (`setChips()`).
		$cVarietyStarting = $cVarietyChoice->find(fn(\plant\Variety $eVariety) => $couple['cVarietyStarting']->offsetExists($eVariety['id']));

		if($couple['cVarietyStarting']->notEmpty()) {

			if($cVarietyStarting->empty()) {
				EntryLib::refuse($reading, ['reason' => 'varietyStart', 'words' => implode(' ', $couple['named']['variety']), 'cultivation' => $eCultivation]);
				return NULL;
			}

			if($cVarietyStarting->count() === 1) {
				$couple['eVariety'] = $cVarietyStarting->first();
				$couple['said'][] = 'variety';
				$reading['couple'] = $couple;
			}

		}

		if($couple['eVariety']->notEmpty() and $cVarietyChoice->offsetExists($couple['eVariety']['id']) === FALSE) {
			EntryLib::refuse($reading, ['reason' => 'variety', 'variety' => $couple['eVariety'], 'cultivation' => $eCultivation]);
			return NULL;
		}

		$reading['couple']['cVarietyChoice'] = $cVarietyChoice;
		$reading['couple']['cSizeChoice'] = $couple['cSize'];

		self::setChips($reading, $cVarietyStarting);

		// Sans variété ni calibre, la part « Non spécifiée » n'a rien à vérifier.
		if($couple['eVariety']->notEmpty() or $couple['eSize']->notEmpty()) {

			$eTaskCouple = \planning\HarvestWeekLib::getCoupleProbe($eStructure, $eCultivation);
			$eTaskCouple->build(['variety', 'harvestSize'], [
				'variety' => $couple['eVariety']->empty() ? NULL : $couple['eVariety']['id'],
				'harvestSize' => $couple['eSize']->empty() ? NULL : $couple['eSize']['id'],
			]);

		}

		return [$couple['eVariety'], $couple['eSize']];

	}

	/**
	 * Les variétés que cultive la série retenue, par id. Elle est en général parmi les cultures où la phrase a
	 * cherché (`varieties`) ; un jour dit dans une autre saison en retient une que la lecture n'avait pas
	 * chargée, dont les parts se lisent alors.
	 */
	private static function getVarietyChoices(array $couple, \series\Cultivation $eCultivation): \Collection {

		if(array_key_exists($eCultivation['id'], $couple['varieties'])) {
			return $couple['cVariety']->find(fn(\plant\Variety $eVariety) => in_array($eVariety['id'], $couple['varieties'][$eCultivation['id']], TRUE));
		}

		$cVariety = new \Collection();

		foreach(\series\SliceLib::getByCultivation($eCultivation) as $eSlice) {
			$cVariety[$eSlice['variety']['id']] = $eSlice['variety'];
		}

		return $cVariety->sort(['name'], natural: TRUE);

	}

	/**
	 * Le temps seul sur la récolte, « courgette 30 min » : l'intervention que la récolte compléterait le
	 * reçoit, sans quantité, et reste dans son état (`prepareHarvestForWeek()` ne termine qu'une intervention
	 * qui reçoit une quantité). Une unité autre que celle de la semaine désignerait une intervention neuve qui
	 * ne porterait que du temps dans une unité que rien n'affiche : Consigner la refuse
	 * (`Task::harvestUnit.quantity`), la saisie aussi. `$unit` est l'unité écrite : des caisses dites sans
	 * quantité n'ont rien à convertir, et le temps va sur l'intervention en kilos.
	 */
	private static function resolveTime(\structure\Structure $eStructure, array &$reading, \series\Cultivation $eCultivation, \series\Task $eTask, string $unit, ?string $unitOther, ?array $cell, \plant\Variety $eVariety, \plant\Size $eSize): void {

		if($eTask->exists() === FALSE and $unitOther !== NULL) {
			EntryLib::refuse($reading, ['reason' => 'unitQuantity']);
			return;
		}

		self::fillPlaces(new \Collection([$eCultivation]));

		$reading['confirmation'] = [
			'quantity' => NULL,
			'crates' => NULL,
			'ePlantCrate' => new \plant\Plant(),
			'unit' => $unit,
			'minutes' => $reading['complements']['duration'],
			'date' => $reading['date'],
			'today' => NULL,
			'part' => ($cell !== NULL or $reading['couple']['said'] !== []),
			'eTask' => $eTask,
			'eTaskDelayed' => new \series\Task(),
			'created' => ($eTask->exists() === FALSE),
			'eProduct' => new \product\Product(),
			'cell' => $cell,
			'eVariety' => $eVariety,
			'eSize' => $eSize,
			// Qui saisit, le membre connecté, à qui `prepare()` attribue le temps dit.
			'eUser' => \user\ConnectionLib::getOnline(),
		];

		$reading['outcome'] = EntryLib::WRITE;

	}

	/**
	 * La récolte construite et validée ici, hors transaction, avec les droits de Consigner : la création
	 * pour une intervention neuve, l'écriture sinon. `taskBefore` garde ce qu'Annuler rendra d'une
	 * intervention à faire que la récolte va terminer, `NULL` quand il n'y a rien à rendre : sa planification,
	 * et sa récolte et son unité, que la première récolte pose sur une intervention qui n'en avait pas.
	 *
	 * Le temps se construit et se contrôle dans l'ordre de `HarvestWeekLib::writeEntry()` : la personne,
	 * puis la journée de 24 heures, avant l'intervention.
	 */
	public static function prepare(\structure\Structure $eStructure, array &$reading): void {

		$confirmation = $reading['confirmation'];
		$eTask = $confirmation['eTask'];

		$fw = new \FailWatch();

		$cTimesheet = new \Collection();

		if($confirmation['minutes'] !== NULL) {

			$eUserOnline = \user\ConnectionLib::getOnline();

			$cTimesheet = \planning\HarvestWeekLib::buildTime($eStructure, $eTask, $reading['date'], 'add', [
				$eUserOnline['id'] => DurationComplementLib::getHours($confirmation['minutes'])
			]);

			$fw->validate();

			\planning\HarvestWeekLib::checkTimeDay($eStructure, $eTask, $cTimesheet, 'add');

			$fw->validate();

			$cTimesheet->validate('canWrite', 'acceptWrite');

		}

		if($confirmation['created']) {

			// Relue entière : `TaskLib::create()` recalcule la récolte de la culture (`recalculateHarvest()`),
			// qui lit ses poids de botte et d'unité.
			$eTask['cultivation'] = \series\CultivationLib::getById($eTask['cultivation']['id']);

			$eTask->validate('canCreate', 'acceptCreate');

		} else {
			$eTask->validate('canWrite', 'acceptWrite');
		}

		// Relevé avant `prepareHarvestForWeek()`, qui pose déjà sur l'élément la récolte et l'unité à écrire. Un retrait
		// ne termine rien (`writePreparedHarvestForWeek()`) : Annuler n'aurait rien à rendre.
		$reading['taskBefore'] = ($eTask->exists() and $eTask['status'] === \series\Task::TODO and ($confirmation['quantity'] === NULL or $confirmation['quantity'] > 0.0)) ?
			$eTask->extracts(['status', 'plannedWeek', 'plannedDate', 'harvest', 'harvestUnit']) :
			NULL;

		// Un temps seul n'a pas de quantité : la chaîne vide est celle que Consigner poste, et `build()` la lit 0.
		// Des caisses se postent comme Consigner les poste, en nombre de caisses avec le poids lu, dit ou de l'espèce :
		// `prepareHarvestForWeek()` les convertit et refuse une intervention qui ne se compte pas en kilos.
		$harvestMore = $confirmation['crates'] ?? $confirmation['quantity'];

		$eTask->build(['harvestMore'], ['harvestMore' => ($harvestMore === NULL) ? '' : (string)$harvestMore], new \PropertyList('week'));

		$crateWeight = ($confirmation['crates'] === NULL) ? NULL : $confirmation['ePlantCrate']['crateWeight'];

		// Un retrait est un ajout négatif, que `prepareHarvestForWeek()` borne au récolté du jour (`Task::harvestMore.day`).
		$reading['harvest'] = \series\TaskLib::prepareHarvestForWeek($eTask, $cTimesheet, $reading['date'], 'add', $confirmation['part'], crateWeight: $crateWeight, harvestUnit: $confirmation['unit']);

	}

	/**
	 * `taskLeft` est l'état où l'écriture laisse l'intervention, relu dans la transaction : Annuler ne la
	 * remet à faire que si elle n'en a pas bougé.
	 */
	public static function write(\structure\Structure $eStructure, array &$reading): void {

		$confirmation = $reading['confirmation'];

		\series\TaskLib::writePreparedHarvestForWeek($reading['harvest']);

		\planning\HarvestWeekLib::writeCrate($confirmation['ePlantCrate'], $confirmation['crates'] ?? 0.0);

		$eTask = $reading['harvest']['eTaskWritten'];

		$reading['taskLeft'] = \series\Task::model()
			->select(['status', 'plannedDate', 'doneWeek', 'harvest'])
			->whereId($eTask['id'])
			->get()
			->extracts(['status', 'plannedDate', 'doneWeek', 'harvest']);

		$reading['taskTouched'] = CancelLib::getTouched($eTask);

		$reading['eHarvest'] = ($confirmation['quantity'] === NULL) ? new \series\Harvest() : $eTask['eHarvest'];

		// Signée : un retrait baisse le stock d'autant, comme dans la feuille (`HarvestStockLib`).
		if($confirmation['eProduct']->notEmpty()) {

			\product\StockLib::increment($confirmation['eProduct'], $confirmation['quantity'], new \product\Stock([
				'comment' => $eTask['action']['name']
			]), zeroIfNegative: TRUE);

		}

		$reading['confirmation']['eTask'] = $eTask;

	}

	/**
	 * Le ticket d'annulation, posé une fois l'écriture validée : posé avant, il survivrait à une
	 * transaction défaite. `undo` dit à la pastille ce que son lien « Annuler » poste, l'intention qui
	 * annule et le jeton de son ticket.
	 */
	public static function afterCommit(\structure\Structure $eStructure, array &$reading): void {

		$confirmation = $reading['confirmation'];

		if($confirmation['quantity'] === NULL) {
			$reading['undo'] = ['intention' => 'time', 'ticket' => TimeIntentionLib::setCancel($eStructure, $confirmation['eTask'], \user\ConnectionLib::getOnline(), [$reading['date']], $confirmation['minutes'], $confirmation['created'], $reading['taskTouched'])];
			return;
		}

		$reading['undo'] = ['intention' => 'harvest', 'ticket' => self::setCancel($eStructure, $reading)];

	}

	/**
	 * Le ticket d'une récolte écrite par la saisie, et son jeton.
	 */
	private static function setCancel(\structure\Structure $eStructure, array $reading): string {

		$ticket = bin2hex(random_bytes(16));

		\Cache::redis()->set(self::getCancelKey($eStructure, $ticket), [
			'user' => \user\ConnectionLib::getOnline()['id'],
			'harvest' => $reading['eHarvest']['id'],
			'created' => $reading['confirmation']['created'],
			'minutes' => $reading['confirmation']['minutes'],
			'taskBefore' => $reading['taskBefore'],
			'taskLeft' => $reading['taskLeft'],
			'taskTouched' => $reading['taskTouched'],
		], EntrySetting::CANCEL_DELAY);

		return $ticket;

	}

	public static function getModel(): \ModuleModel {
		return \series\Task::model();
	}

	public static function getCancellation(\structure\Structure $eStructure, string $ticket): ?array {

		$eHarvest = self::getCancellable($eStructure, $ticket);

		return $eHarvest->empty() ? NULL : self::prepareCancel($eStructure, $eHarvest);

	}

	public static function getCancelFail(): string {
		return 'entry\Entry::harvest.cancellable';
	}

	/**
	 * La récolte qu'une saisie a écrite et que son auteur peut encore annuler : le jeton désigne un ticket
	 * vivant, qui porte l'utilisateur connecté, et la ligne est une récolte de la structure, écrite par lui :
	 * un ajout, ou un retrait, dont la ligne est négative. Le ticket est porté par la récolte rendue
	 * (`ticket`), avec sa clé (`key`). Une seconde annulation ne la trouve plus.
	 */
	public static function getCancellable(\structure\Structure $eStructure, string $ticket): \series\Harvest {

		if(preg_match('/^[0-9a-f]{32}$/', $ticket) !== 1) {
			return new \series\Harvest();
		}

		$eUserOnline = \user\ConnectionLib::getOnline();

		$key = self::getCancelKey($eStructure, $ticket);
		$value = \Cache::redis()->get($key);

		if($value === FALSE or $value['user'] !== $eUserOnline['id']) {
			return new \series\Harvest();
		}

		$eHarvest = \series\Harvest::model()
			->select(\series\Harvest::getSelection())
			->whereId($value['harvest'])
			->whereStructure($eStructure)
			->whereCreatedBy($eUserOnline)
			->get();

		if($eHarvest->notEmpty()) {
			$eHarvest['ticket'] = $value + ['key' => $key];
		}

		return $eHarvest;

	}

	public static function getCancelKey(\structure\Structure $eStructure, string $ticket): string {
		return 'entry-cancel-harvest-'.$eStructure['id'].'-'.$ticket;
	}

	/**
	 * Le ticket part avec l'annulation validée : elle ne se rejoue pas.
	 */
	public static function afterCancel(\structure\Structure $eStructure, array $cancellation): void {
		\Cache::redis()->delete($cancellation['key']);
	}

	/**
	 * Tout ce que l'annulation défera, lu et contrôlé hors transaction, comme `prepare()` pour
	 * l'écriture :
	 * - `eTask` : l'intervention qui porte la récolte, `eUser` son auteur, dont la saisie a posé le temps, et `date`
	 *   le jour de la récolte ;
	 * - `status` : son statut avant l'annulation, qui dit à la réponse si elle était dans À faire ;
	 * - `created` : la saisie l'a créée (le ticket le dit) et rien ne s'y est ajouté depuis, elle part
	 *   avec la récolte ;
	 * - `taskBefore` et `taskLeft` : ce qu'Annuler rend d'une intervention que la saisie a terminée, et
	 *   l'état où la saisie l'a laissée, que la remise à faire exige encore ;
	 * - `time` : le temps en heures que la saisie a posé et que l'annulation retire, 0 sans temps. Il ne
	 *   retire jamais plus que ce que la personne a encore ce jour-là sur l'intervention : un temps négatif
	 *   ferait lever `TimesheetLib::writeByTasks()` dans la transaction ;
	 * - `eProduct` et `eStock` : le produit dont la saisie a rempli le stock, et la ligne d'historique
	 *   qu'elle y a écrite. Cette ligne n'a pas de lien vers la récolte : elle est retrouvée par son
	 *   produit, son auteur, son commentaire et sa date, dans la seconde de la récolte. Aucune ou
	 *   plusieurs, `eStock` reste vide et le stock n'est pas touché ;
	 * - `key` : la clé du ticket, que `afterCancel()` retire.
	 */
	public static function prepareCancel(\structure\Structure $eStructure, \series\Harvest $eHarvest): array {

		$eTask = \series\Task::model()
			->select(\series\Task::getSelection())
			->whereId($eHarvest['task'])
			->whereStructure($eStructure)
			->get();

		$eTask->validate('canWrite');

		$cTask = new \Collection([$eTask]);

		\series\TaskLib::fillHarvestDates($cTask);

		$quantity = (float)$eHarvest['quantity'];

		if(round(($eTask['harvestDates'][$eHarvest['date']] ?? 0.0) - $quantity, 2) < 0) {
			\series\Task::fail('harvestDates.negative');
		}

		if(round(($eTask['harvest'] ?? 0.0) - $quantity, 2) < 0) {
			\series\Task::fail('harvestMore.negative');
		}

		$eProduct = new \product\Product();
		$eStock = new \product\Stock();

		if($eTask['cultivation']->notEmpty()) {

			$eProduct = self::getProduct($eStructure, $eTask['cultivation']->merge(['plant' => $eTask['plant']]), $eTask, $eHarvest['unit']);

		}

		if($eProduct->notEmpty()) {

			$cStock = \product\Stock::model()
				->select(['id', 'quantity'])
				->whereProduct($eProduct)
				->whereCreatedBy($eHarvest['createdBy'])
				->whereComment($eTask['action']['name'])
				->where('createdAt BETWEEN '.\product\Stock::model()->format($eHarvest['createdAt']).' AND '.\product\Stock::model()->format(self::getSecondAfter($eHarvest['createdAt'])))
				->getCollection();

			if($cStock->count() === 1) {
				$eStock = $cStock->first();
			}

		}

		$ticket = $eHarvest['ticket'];

		$time = ($ticket['minutes'] === NULL) ?
			0.0 :
			min(DurationComplementLib::getHours($ticket['minutes']), \series\TimesheetLib::getTimeByDate($eTask, $eHarvest['createdBy'], $eHarvest['date']));

		return [
			'eHarvest' => $eHarvest,
			'eTask' => $eTask,
			'eUser' => $eHarvest['createdBy'],
			'date' => $eHarvest['date'],
			'status' => $eTask['status'],
			'minutes' => $ticket['minutes'],
			'time' => $time,
			'created' => ($ticket['created'] and CancelLib::isCreatedBy($eTask, $eHarvest['createdBy'], [$eHarvest['date'] => $time], $ticket['taskTouched'], $eHarvest)),
			'taskBefore' => $ticket['taskBefore'],
			'taskLeft' => $ticket['taskLeft'],
			'eProduct' => $eProduct,
			'eStock' => $eStock,
			'key' => $ticket['key'],
		];

	}

	/**
	 * Annule dans la transaction ouverte par `EntryLib::cancel()`. La ligne de récolte part d'abord :
	 * si elle n'y est plus, une autre annulation l'a devancée et rien d'autre ne s'écrit.
	 */
	public static function cancel(array $cancellation): bool {

		// Le poids d'une caisse que la phrase a dit reste : c'est un fait sur les caisses, que la pesée annulée ne dément pas.
		$eTask = $cancellation['eTask'];

		if(\series\TaskLib::deleteHarvest($eTask, $cancellation['eHarvest']) === FALSE) {
			return FALSE;
		}

		if($cancellation['created']) {

			\series\TaskLib::delete($eTask);

		} else {

			CancelLib::removeTime($eTask, $cancellation['eHarvest']['createdBy'], $cancellation['eHarvest']['date'], $cancellation['time']);

		}

		if($cancellation['created'] === FALSE and $cancellation['taskBefore'] !== NULL) {

			// La récolte vient de partir : l'état laissé se compare sans elle.
			$taskLeft = $cancellation['taskLeft'];
			$taskLeft['harvest'] = round($taskLeft['harvest'] - (float)$cancellation['eHarvest']['quantity'], 2);

			\series\TaskLib::updateTodoIfLeft(
				$eTask->merge($cancellation['taskBefore']),
				$taskLeft
			);

		}

		$eStock = $cancellation['eStock'];

		if(
			$eStock->notEmpty() and
			$eStock['quantity'] !== NULL and
			(float)$eStock['quantity'] !== 0.0
		) {

			// Signée comme la ligne de stock : l'annulation d'un retrait rend au stock ce qu'il avait perdu.
			\product\StockLib::decrement($cancellation['eProduct'], (float)$eStock['quantity'], new \product\Stock([
				'comment' => $eTask['action']['name']
			]), zeroIfNegative: TRUE);

		}

		return TRUE;

	}

	private static function getSecondAfter(string $date): string {
		return date('Y-m-d H:i:s', strtotime($date) + 1);
	}

	/**
	 * Le produit que l'écran de récolte présélectionne (`StockLib::getBookmark()`), à condition qu'il
	 * le propose aussi : un produit mémorisé que l'unité ou le stock ne permettent plus ne se remplit
	 * pas en silence.
	 */
	private static function getProduct(\structure\Structure $eStructure, \series\Cultivation $eCultivation, \series\Task $eTask, string $unit): \product\Product {

		$eTaskProbe = new \series\Task([
			'structure' => $eStructure,
			'cultivation' => $eCultivation,
			'plant' => $eCultivation['plant'],
			'variety' => $eTask->notEmpty() ? $eTask['variety'] : new \plant\Variety(),
			'harvestSize' => $eTask->notEmpty() ? $eTask['harvestSize'] : new \plant\Size(),
			'harvestUnit' => $unit,
		]);

		$eProductBookmark = \product\StockLib::getBookmark($eTaskProbe);

		if($eProductBookmark->empty()) {
			return new \product\Product();
		}

		foreach(\product\StockLib::getCompatibleProducts($eTaskProbe) as $eProduct) {

			if($eProduct->is($eProductBookmark)) {
				return $eProduct;
			}

		}

		return new \product\Product();

	}

	/**
	 * Ce que le jour porte déjà dans l'unité écrite, avant la récolte saisie. Le menu dit celui de la culture,
	 * toutes ses parts réunies ; la case, ou une phrase qui dit un couple (`$part`), « Non spécifiée » compris,
	 * celui de l'intervention qu'elle complète, la part que la récolte remplit.
	 */
	private static function getToday(\series\Cultivation $eCultivation, \series\Task $eTask, string $unit, string $date, bool $part): float {

		if($part === FALSE) {
			return $eCultivation['today'][$unit] ?? 0.0;
		}

		if($eTask->exists() === FALSE) {
			return 0.0;
		}

		\series\TaskLib::fillHarvestDates($eTask);

		return $eTask['harvestDates'][$date] ?? 0.0;

	}

	/**
	 * Le jour porte-t-il une récolte répartie par variété ou par calibre, que `TaskLib::getHarvestedForWrite()`
	 * refuse de diminuer sur le jour entier ?
	 */
	private static function isVentilated(\structure\Structure $eStructure, \series\Cultivation $eCultivation, string $date, string $unit): bool {

		$total = \series\TaskLib::applyHarvestedDayVentilated(new \series\HarvestModel(), $eStructure, $eCultivation, $date, $unit)
			->select(['total' => new \Sql('IFNULL(SUM(quantity), 0)', 'float')])
			->get()['total'];

		return (round($total, 3) !== 0.0);

	}

	/**
	 * Les emplacements des séries, que la question et la confirmation nomment.
	 */
	public static function fillPlaces(\Collection $cCultivation): void {

		$cSeries = new \Collection();

		foreach($cCultivation as $eCultivation) {
			$cSeries[$eCultivation['series']['id']] = $eCultivation['series'];
		}

		if($cSeries->notEmpty()) {

			\series\Series::model()
				->select(['cccPlace' => \series\PlaceLib::delegateBySeries()])
				->get($cSeries);

		}

	}

}
?>
