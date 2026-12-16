<?php
namespace entry;

/**
 * Ce que la récolte dit à l'écran : son jeton, sa question, sa confirmation et son succès. La liste
 * de l'omnibox pose ses libellés en `textContent`, ils sont donc rendus en texte brut. Sont du HTML,
 * et encodent ce que la structure a nommé : la seconde ligne d'un choix de Q2
 * (`getCultivationSub()`), qui porte l'icône des lieux du planning, et tout ce que porte la pastille
 * (`getSuccess()`, `getCancelled()`, `getToastDetail()`), que `Lime.Alert.showToast()` pose en
 * `innerHTML`.
 */
class HarvestIntentionUi extends IntentionUi {

	public static function getLabel(): string {
		return s("Récolte");
	}

	public static function getVignette(): ?array {
		return ['label' => self::getLabel(), 'icon' => 'flower1'];
	}

	public static function getKnownKind(): ?string {
		return 'plant';
	}

	public static function getChips(): array {
		return [self::getSeriesGroup(), self::getUnitGroup(), self::getVarietyGroup(), self::getSizeGroup(), self::getDateGroup()];
	}

	private static function getSeriesGroup(): string {
		return s("Série");
	}

	private static function getVarietyGroup(): string {
		return s("Variété");
	}

	private static function getSizeGroup(): string {
		return s("Calibre");
	}

	private static function getUnitGroup(): string {
		return s("Unité");
	}

	private static function getDateGroup(): string {
		return s("Date");
	}

	/**
	 * La part sans variété ou sans calibre, en puce. Ce n'est qu'un libellé : la puce pose dans la phrase
	 * le mot-clé que la lecture compare (`HarvestIntentionLib::UNSPECIFIED`), quel que soit ce texte.
	 */
	public static function getUnspecified(string $family): string {

		return match($family) {
			'variety' => s("Non spécifiée"),
			'harvestSize' => s("Non spécifié"),
		};

	}

	/**
	 * Les espèces tant que l'objet manque, les séries de Q2, puis les puces des unités et du couple, sous la ligne
	 * qui écrit une fois la quantité dite. L'unité vient en tête : elle change ce que la quantité veut dire, et toute
	 * récolte en a une, quand une série ne propose pas toujours de variété ni de calibre (décidé le 2026-10-26).
	 */
	public static function getResults(\structure\Structure $eStructure, array $reading, \Collection $cElement, \Collection $cAction): array {

		$results = [];

		if($reading['object']->empty()) {

			$results = self::getAgainResults($reading);

			foreach($cElement as $ePlant) {

				$result = [
					'group' => self::getObjectGroup($ePlant['inPhase'] > 0, $reading['date']),
					'label' => $ePlant['name'],
					'value' => 'plant:'.$ePlant['id'],
				];

				if($ePlant['fqn'] !== NULL) {
					$result['icon'] = \plant\PlantUi::getVignetteHref($ePlant['fqn']);
				}

				$detail = self::getToday($ePlant['today'], $reading['date']);

				if($detail !== NULL) {
					$result['detail'] = $detail;
				}

				$results[] = $result;

			}

			return $results;

		}

		if($reading['question'] !== NULL) {

			$group = self::getQuestion($reading['object'], $reading['question']['cCultivation']);

			foreach($reading['question']['cCultivation'] as $eCultivation) {

				$result = [
					'group' => $group,
					'label' => $eCultivation['series']['name'],
					'value' => 'cultivation:'.$eCultivation['id'],
				] + self::getCultivationToken($reading['object'], $eCultivation, $cAction);

				$sub = self::getCultivationSub($eCultivation, $eCultivation['eTaskDelayed']);

				if($sub !== '') {
					$result['sub'] = $sub;
				}

				$results[] = $result;

			}

			if($reading['question']['more'] > 0) {

				$results[] = [
					'group' => $group,
					'label' => self::getAll(),
					'value' => 'all',
					'detail' => self::getAllDetail($reading['question']['cCultivation']->count() + $reading['question']['more']),
				];

			}

			return $results;

		}

		if($reading['outcome'] === EntryLib::WRITE) {

			$result = self::getWriteResult($reading);

			$ePlantCrate = $reading['confirmation']['ePlantCrate'];

			if($ePlantCrate->notEmpty() and $ePlantCrate['crateWeightChanged']) {
				$result['sub'] = encode(CrateWeightComplementUi::getChange($reading['object'], $ePlantCrate['crateWeight']));
			}

			// Dans une case, le détail du bouton qui écrit montre qui saisit, comme la case montre qui a récolté.
			if($reading['confirmation']['cell'] !== NULL) {
				$result['vignette'] = \user\UserUi::getVignette($reading['confirmation']['eUser'], '1.25rem');
			}

			// La puce des caisses dit le poids auquel la récolte se convertit, celui que la phrase dit compris.
			return array_merge([$result], self::getSeriesResults($reading, $cAction), self::getUnitResults($ePlantCrate->notEmpty() ? $ePlantCrate : $reading['object'], $reading['units']), self::getCoupleResults($reading), self::getDateResults($reading));

		}

		return array_merge(self::getSeriesResults($reading, $cAction), self::getUnitResults($reading['object'], $reading['units']), self::getCoupleResults($reading), self::getDateResults($reading));

	}

	/**
	 * Le jour en dernier, comme dans les autres intentions, sauf dans une case, qui dit le sien.
	 */
	private static function getDateResults(array $reading): array {
		return $reading['dateFixed'] ? [] : DateComplementUi::getResults(self::getDateGroup(), $reading['date']);
	}

	/**
	 * « Encore tomate » : les séries de l'espèce qui vient d'être récoltée (`HarvestIntentionLib::getAgain()`), en
	 * tête de la liste des espèces. Une série déjà récoltée ce jour-là le dit, cochée, avec sa quantité.
	 */
	private static function getAgainResults(array $reading): array {

		if($reading['cAgain']->empty()) {
			return [];
		}

		$ePlant = $reading['cAgain']->first()['plant'];
		$group = s("Encore {value}", mb_strtolower($ePlant['name']));

		$results = [];

		foreach($reading['cAgain'] as $eCultivation) {

			$result = [
				'group' => $group,
				'label' => $eCultivation['series']['name'],
				'value' => 'again:'.$ePlant['id'].':'.$eCultivation['id'],
				'token' => $ePlant['name'],
			];

			if($ePlant['fqn'] !== NULL) {
				$result['icon'] = \plant\PlantUi::getVignetteHref($ePlant['fqn']);
			}

			$detail = self::getToday($eCultivation['today'], $reading['date']);

			if($detail !== NULL) {
				$result['detail'] = $detail;
				$result['done'] = TRUE;
			}

			$results[] = $result;

		}

		return $results;

	}

	/**
	 * Une espèce sans série à récolter n'est pas une faute de la phrase : le refus et le lien qui le suit se
	 * rangent sous son nom.
	 */
	public static function getStateGroup(array $reading): ?string {

		return match($reading['refusal']['reason']) {
			'season', 'noSeries', 'notYet' => $reading['refusal']['object']['name'],
			default => NULL,
		};

	}

	/**
	 * Sous le refus d'un retrait, les familles du couple restent : le retrait se lit sur la part dite, et
	 * choisir une variété ou un calibre après le nombre, comme pour un ajout, est ce qui le corrige.
	 */
	public static function getRefusalResults(\structure\Structure $eStructure, array $reading): array {

		$refusal = $reading['refusal'];

		return match($refusal['reason']) {
			'removeMore', 'removeVentilated' => self::getCoupleResults($reading),
			'noSeries' => $refusal['create'] ? [[
				'group' => self::getStateGroup($reading),
				'label' => s("Créer une série {plant}", ['plant' => self::of($refusal['object']['name'])]),
				'value' => 'series',
				'url' => '/series/series:createFromPlant?structure='.$eStructure['id'].'&season='.$refusal['value'].'&plant='.$refusal['object']['id'],
			]] : [],
			'notYet' => [[
				'group' => self::getStateGroup($reading),
				'label' => s("Ouvrir la série {value}", self::getSeriesName($refusal['cultivation'])),
				'value' => 'series',
				'url' => \series\SeriesUi::url($refusal['cultivation']['series']),
			]],
			default => [],
		};

	}

	/**
	 * Les familles du couple en puces, avec le bouton qui écrit ou sous le refus d'un retrait : les variétés de la
	 * série et les calibres de l'espèce, chacune avec sa part « Non spécifiée », que
	 * `HarvestIntentionLib::resolveCouple()` a retenues. Une famille que la phrase dit garde ses puces, la retenue
	 * marquée ; un début de nom tapé ne laisse que ce qu'il commence.
	 */
	private static function getCoupleResults(array $reading): array {

		$results = [];

		foreach($reading['couple']['chips'] as $family => $chip) {

			$group = match($family) {
				'variety' => self::getVarietyGroup(),
				'harvestSize' => self::getSizeGroup(),
			};

			foreach($chip['cChoice'] as $eChoice) {

				$results[] = [
					'group' => $group,
					'label' => $eChoice['name'],
					'value' => $family.':'.$eChoice['name'],
					'selected' => ($chip['selected'] === $eChoice['name']),
				];

			}

			if($chip['unspecified']) {

				$results[] = [
					'group' => $group,
					'label' => self::getUnspecified($family),
					'value' => $family.':'.HarvestIntentionLib::UNSPECIFIED[$family],
					'selected' => ($chip['selected'] === HarvestIntentionLib::UNSPECIFIED[$family]),
				];

			}

		}

		return $results;

	}

	/**
	 * Les séries en puces, en tête : la série décide des variétés et des calibres que les puces suivantes
	 * proposent. Une puce répond comme la question des séries (`cultivation:`), et la retenue reste allumée, qu'elle
	 * soit choisie ou déduite (`HarvestIntentionLib::getCultivationChoices()`).
	 */
	private static function getSeriesResults(array $reading, \Collection $cAction): array {

		$group = self::getSeriesGroup();

		return $reading['cCultivation']->makeArray(fn(\series\Cultivation $eCultivation) => [
			'group' => $group,
			'label' => $eCultivation['nameWithSeason'] ? self::getSeriesName($eCultivation) : $eCultivation['series']['name'],
			'value' => 'cultivation:'.$eCultivation['id'],
			'selected' => $eCultivation->is($reading['cultivation']),
		] + self::getCultivationToken($reading['object'], $eCultivation, $cAction));

	}

	/**
	 * Ce que le jeton d'une série porte à côté de son nom, la vignette de l'espèce et la semaine de départ, qu'elle
	 * soit choisie dans la question ou dans les puces : la suggestion les transmet au jeton (`UtilOmnibox.addToken()`).
	 */
	private static function getCultivationToken(\plant\Plant $ePlant, \series\Cultivation $eCultivation, \Collection $cAction): array {

		$token = [];

		$badge = \sequence\CropUi::start($eCultivation, $cAction);

		if($badge !== '') {
			$token['badge'] = $badge;
		}

		if($ePlant['fqn'] !== NULL) {
			$token['icon'] = \plant\PlantUi::getVignetteHref($ePlant['fqn']);
		}

		return $token;

	}

	/**
	 * Les unités en puces, avant le couple (`HarvestIntentionLib::getUnitChoices()`). Une puce pose le mot de son
	 * unité dans la phrase, qui se relit comme s'il était tapé.
	 */
	private static function getUnitResults(\plant\Plant $ePlant, array $units): array {

		$group = self::getUnitGroup();

		return array_map(fn(array $unit) => [
			'group' => $group,
			'label' => UnitComplementUi::getChip($unit['unit'], $ePlant),
			'value' => 'unit:'.$unit['word'],
			'selected' => $unit['selected'],
		], $units);

	}

	public static function getAwaitedStep(): string {
		return 'quantity';
	}

	public static function getAwaited(array $reading): ?string {

		if(self::isCrateWeightAwaited($reading)) {
			return CrateWeightComplementUi::getQuestion($reading['object']);
		}

		return self::getQuantityPlaceholder($reading);

	}

	/**
	 * Le nombre de caisses est dit, le poids d'une caisse manque ou se tape encore (`HarvestIntentionLib::resolve()`).
	 * Un nombre en frappe derrière les caisses ne peut plus être que leur poids, « 3 caisses de 8, » comme
	 * « 3 caisses 8 », même quand un autre complément le prend le temps de la frappe.
	 */
	private static function isCrateWeightAwaited(array $reading): bool {

		return (
			$reading['complements']['unit'] === UnitComplementLib::CRATE and
			$reading['complements']['quantity'] !== NULL and
			$reading['complements']['crateWeight'] === NULL and
			(
				$reading['object']['crateWeight'] === NULL or
				$reading['complementsNamed']['crateWeight'] !== [] or
				($reading['typing'] !== NULL and preg_match('/^[0-9]/', $reading['typing']) === 1)
			)
		);

	}

	public static function getPlaceholder(array $reading, string $step): string {

		return match($step) {
			'object' => self::getObjectPlaceholder(),
			'question' => self::getQuestion($reading['object'], $reading['question']['cCultivation']),
			'quantity', 'write' => self::getAwaited($reading),
		};

	}

	/**
	 * Une récolte lue sans aucun mot (`blank`) ne vient que d'une case d'un jour de récolte, qui dit le verbe et la
	 * série : elle pose la même question au focus qu'au repos (`EntryUi::getHarvestCell()`).
	 */
	private static function getQuantityPlaceholder(array $reading): string {

		if($reading['cultivation']->empty()) {
			return self::getObjectPlaceholder();
		}

		if($reading['blank']) {
			return QuantityComplementUi::getBlankPlaceholder();
		}

		return QuantityComplementUi::getPlaceholder($reading['complements']['unit']);

	}

	public static function getRefusal(array $reading): ?string {

		$refusal = $reading['refusal'];

		return match($refusal['reason']) {
			'quantity' => self::getQuantityRefusal(),
			'unitQuantity' => self::getUnitQuantityRefusal(),
			'crateUnit' => self::getCrateUnitRefusal($refusal['unit']),
			'crateWeight' => \plant\AlertUi::getError('Plant::crateWeight.check'),
			'unclaimed' => s("Comptez {value}.", UnitComplementUi::getVocabulary($refusal['vocabulary']['unit'])),
			'future' => self::getFutureRefusal(),
			'past' => self::getPastRefusal($refusal['days']),
			'dated' => self::getDatedRefusal($refusal['object']),
			'season', 'noSeries' => self::getSeasonRefusal($refusal['object'], $refusal['value']),
			'notYet' => s("La série {value} ne se récolte pas encore.", self::getSeriesName($refusal['cultivation'])),
			'seriesNamed' => s("La phrase nomme une autre série que {value}, la série choisie.", self::getSeriesName($refusal['cultivation'])),
			'seasonDate' => self::getSeasonDateRefusal($refusal['value']),
			'variety' => s("La série {series} ne cultive pas la variété {variety}.", ['series' => $refusal['cultivation']['series']['name'], 'variety' => $refusal['variety']['name']]),
			'varietyStart' => s("La série {series} ne cultive aucune variété qui commence par {words}.", ['series' => $refusal['cultivation']['series']['name'], 'words' => $refusal['words']]),
			'cellCouple' => s("Pour une autre variété ou un autre calibre, saisissez dans sa ligne."),
			'crateRemove' => s("Une récolte se retire en kilos, pas en caisses."),
			'removeTime' => s("Un retrait ne porte pas de temps de travail, saisissez le temps à part."),
			'removeMore' => self::getRemoveMoreRefusal($refusal['today'], $refusal['unit']),
			'removeVentilated' => s("La récolte de ce jour est en partie répartie par variété ou par calibre, précisez la variété ou le calibre à retirer."),
			default => NULL,
		};

	}

	/**
	 * Le ticket de la récolte, dès que l'espèce est connue : l'espèce et sa série en tête, puis une valeur par ligne,
	 * la quantité, le temps, chaque famille que la série propose comme le détail du bouton les nomme
	 * (`getCoupleFamilies()`), le jour et le total de la journée quand une récolte l'a déjà commencé (`getSurplus()`).
	 * La série, la quantité et le reste n'y viennent qu'avec la confirmation : avant, la phrase ne les a pas encore
	 * arrêtés.
	 */
	public static function getReceipt(array $reading): ?string {

		if($reading['object']->empty() or $reading['outcome'] === EntryLib::REFUSE) {
			return NULL;
		}

		$confirmation = $reading['confirmation'];
		$icon = self::getPlantIcon($reading['object']);

		$h = '<div class="entry-receipt-ticket">';

		$h .= \main\DesignUi::getBasketHead(
			encode($reading['object']['name']),
			($icon === NULL) ? '' : '<svg><use href="'.$icon.'"/></svg>',
			($confirmation !== NULL and $confirmation['cell'] === NULL) ? encode(self::getConfirmationDetail($reading['cultivation'], $confirmation['eTaskDelayed'])) : ''
		);

		if($confirmation !== NULL) {

			if($confirmation['quantity'] !== NULL) {

				// Un retrait se dit par son libellé, la quantité restant positive comme partout ailleurs, et ne porte
				// jamais de caisses.
				if($confirmation['quantity'] < 0.0) {
					$h .= self::getReceiptRow(s("Retrait"), encode(self::getQuantity(abs($confirmation['quantity']), $confirmation['unit'])));
				} else {

					$quantity = ($confirmation['crates'] === NULL) ?
						self::getQuantity($confirmation['quantity'], $confirmation['unit']) :
						s("{crates} soit {kilos}", ['crates' => self::getCrates($confirmation['crates']), 'kilos' => self::getQuantity($confirmation['quantity'], $confirmation['unit'])]);

					$h .= self::getReceiptRow(s("Quantité"), encode($quantity));

				}

			}

			if($confirmation['minutes'] !== NULL) {
				$h .= self::getReceiptRow(s("Temps"), encode(DurationComplementUi::getDuration($confirmation['minutes'])));
			}

			$families = self::getCoupleFamilies($reading['couple'], $confirmation['eVariety'], $confirmation['eSize']);

			if($families['variety']) {
				$h .= self::getReceiptRow(s("Variété"), $confirmation['eVariety']->notEmpty() ? encode($confirmation['eVariety']['name']) : '<span class="color-muted">'.s("non spécifiée").'</span>');
			}

			if($families['harvestSize']) {
				$h .= self::getReceiptRow(s("Calibre"), $confirmation['eSize']->notEmpty() ? encode($confirmation['eSize']['name']) : '<span class="color-muted">'.s("non spécifié").'</span>');
			}

		}

		$day = DateComplementUi::getDay($reading['date']);

		$h .= self::getReceiptRow(s("Jour"), ($day === NULL) ? s("Aujourd'hui") : encode(ucfirst($day)));

		if($confirmation !== NULL and $confirmation['quantity'] !== NULL and $confirmation['today'] > $confirmation['quantity']) {
			$h .= self::getReceiptRow(s("Sur la journée"), encode(self::getQuantity($confirmation['today'], $confirmation['unit'])));
		}

		$h .= '</div>';

		return $h;

	}

	private static function getReceiptRow(string $label, string $value): string {
		return \main\DesignUi::getBasketRow('<span class="color-muted">'.$label.'</span>', $value);
	}

	public static function getObjectIcon(\Element $eElement): ?string {
		return self::getPlantIcon($eElement);
	}

	/**
	 * Un retrait se dit par son geste : « Enregistrer » dirait le contraire de ce que fait une quantité retirée
	 * (décidé le 2026-11-01).
	 */
	public static function getWriteLabel(array $reading): string {

		$quantity = $reading['confirmation']['quantity'];

		return ($quantity !== NULL and $quantity < 0.0) ? s("Retirer de la récolte") : s("Enregistrer la récolte");

	}

	/**
	 * Le couple où la récolte s'écrit, chaque famille que la série propose dite pour ce qu'elle est, choisie ou non :
	 * « Variété Butternut · Calibre non spécifié » dit que le calibre n'a pas été oublié, il n'est pas précisé, et
	 * aucune valeur ne reste sans son nom (décidé le 2026-11-03). Une famille que la série ne propose pas ne se nomme
	 * pas. Dans la case d'une part sans famille, « Non spécifiée », comme la grille nomme la part
	 * (`\planning\HarvestWeekUi::getCoupleName()`). Dans la case d'un jour, il est seul : la série et le
	 * jour, la case les dit déjà. Au menu, il suit la série dès que la série propose une famille. La case d'une part
	 * ne propose aucune famille, son couple est celui de sa ligne : le détail le redit comme la grille nomme la
	 * ligne, sans y ajouter l'absent.
	 *
	 * Ce que la phrase ne dit pas vient devant (`getSurplus()`).
	 */
	public static function getWriteDetail(array $reading): string {

		$confirmation = $reading['confirmation'];

		$couple = self::getCoupleDetail($reading['couple'], $confirmation['eVariety'], $confirmation['eSize']);

		if($confirmation['cell'] !== NULL) {
			$parts = [$couple ?? s("Non spécifiée")];
		} else {

			$parts = [self::getConfirmationDetail($reading['cultivation'], $confirmation['eTaskDelayed'])];

			if($couple !== NULL) {
				$parts[] = $couple;
			}

		}

		return implode(' · ', array_merge(self::getSurplus($confirmation), $parts));

	}

	/**
	 * Ce que la récolte écrit sans que la phrase le dise : les kilos d'une récolte dite en caisses, puis le total du
	 * jour quand une récolte l'a déjà commencé, sans quoi il redirait la quantité. Un retrait dit toujours ce qui
	 * reste, zéro compris, puisque le total du jour n'est jamais négatif. Le total d'un autre jour que celui-ci est
	 * celui de la journée.
	 */
	private static function getSurplus(array $confirmation): array {

		if($confirmation['quantity'] === NULL) {
			return [];
		}

		$surplus = [];

		if($confirmation['crates'] !== NULL) {
			$surplus[] = self::getQuantity(abs($confirmation['quantity']), $confirmation['unit']);
		}

		if($confirmation['today'] > $confirmation['quantity']) {

			$today = self::getQuantity($confirmation['today'], $confirmation['unit']);

			$surplus[] = (DateComplementUi::getDay($confirmation['date']) === NULL) ?
				s("{value} aujourd'hui", $today) :
				s("{value} sur la journée", $today);

		}

		return $surplus;

	}

	/**
	 * `NULL` quand la série ne propose ni variété ni calibre et que rien n'est dit.
	 */
	private static function getCoupleDetail(array $couple, \plant\Variety $eVariety, \plant\Size $eSize): ?string {

		$families = self::getCoupleFamilies($couple, $eVariety, $eSize);

		$names = [];

		if($families['variety']) {
			$names[] = $eVariety->notEmpty() ? s("Variété {value}", $eVariety['name']) : s("Variété non spécifiée");
		}

		if($families['harvestSize']) {
			$names[] = $eSize->notEmpty() ? s("Calibre {value}", $eSize['name']) : s("Calibre non spécifié");
		}

		return ($names === []) ? NULL : implode(' · ', $names);

	}

	/**
	 * Les familles qui se nomment, choisies ou non : celles que la série propose, et celle que la phrase a dite.
	 */
	private static function getCoupleFamilies(array $couple, \plant\Variety $eVariety, \plant\Size $eSize): array {

		return [
			'variety' => ($eVariety->notEmpty() or $couple['cVarietyChoice']->notEmpty()),
			'harvestSize' => ($eSize->notEmpty() or $couple['cSizeChoice']->notEmpty()),
		];

	}

	/**
	 * Le temps seul sur la récolte n'écrit pas de quantité : sa pastille ne parle que de temps.
	 */
	public static function getWriteToast(array $reading): array {

		$confirmation = $reading['confirmation'];

		return [
			'package' => 'entry',
			'fqn' => ($confirmation['quantity'] === NULL) ? 'Entry::harvestTimed' : 'Entry::harvested',
			'options' => [
				'quantity' => $confirmation['quantity'],
				'crates' => $confirmation['crates'],
				'unit' => $confirmation['unit'],
				'minutes' => $confirmation['minutes'],
				'plant' => $reading['object']['name'],
				'date' => $confirmation['date'],
			],
			'icon' => self::getPlantIcon($confirmation['eTask']['plant']),
			'detail' => self::getToastDetail($reading),
		];

	}

	public static function getWriteEvent(\structure\Structure $eStructure, array $reading): array {

		$confirmation = $reading['confirmation'];

		return EntryUi::getEvent($eStructure, $confirmation['eTask'], $confirmation['date'], $reading['eHarvest'], $confirmation['quantity'], $confirmation['unit']);

	}

	/**
	 * Le stock n'est signalé que s'il est suivi et que la ligne écrite par la saisie n'a pas été retrouvée.
	 */
	public static function getCancelToast(array $cancellation): array {

		$eHarvest = $cancellation['eHarvest'];
		$ePlant = $cancellation['eTask']['plant'];

		return [
			'package' => 'entry',
			'fqn' => 'Entry::cancelled',
			'options' => [
				'quantity' => (float)$eHarvest['quantity'],
				'unit' => $eHarvest['unit'],
				'minutes' => $cancellation['minutes'],
				'plant' => $ePlant['name'],
				'date' => $eHarvest['date'],
				'product' => ($cancellation['eProduct']->notEmpty() and $cancellation['eStock']->empty()) ? $cancellation['eProduct']['name'] : NULL,
			],
			'icon' => self::getPlantIcon($ePlant),
		];

	}

	public static function getCancelEvent(\structure\Structure $eStructure, array $cancellation): array {

		$eHarvest = $cancellation['eHarvest'];

		return EntryUi::getEvent($eStructure, $cancellation['eTask'], $eHarvest['date'], $eHarvest, (float)$eHarvest['quantity'], $eHarvest['unit']);

	}

	public static function getObjectPlaceholder(): string {
		return s("Quelle espèce ?");
	}

	/**
	 * Le groupe d'une espèce dans la liste. La phase se lit à la semaine du jour dit, que le groupe
	 * nomme quand ce n'est pas celle d'aujourd'hui.
	 */
	public static function getObjectGroup(bool $inPhase, string $date): string {

		if($inPhase === FALSE) {
			return s("Autres espèces de la saison");
		}

		return (toWeek($date) === \Clock::week()) ?
			s("En récolte cette semaine") :
			s("En récolte en semaine {value}", week_number(toWeek($date)));

	}

	public static function getUnitQuantityRefusal(): string {
		return s("Une autre unité se dit avec une quantité.");
	}

	/**
	 * Des caisses sur une récolte qui ne se compte pas en kilos, que le panneau Consigner refuse aussi
	 * (`Task::harvestUnit.crate`).
	 */
	public static function getCrateUnitRefusal(string $unit): string {
		return s("Les caisses se convertissent en kilos, mais cette récolte se compte {value}.", UnitComplementUi::getCountedIn($unit));
	}

	public static function getQuantityRefusal(): string {
		return s("Indiquez une quantité autre que zéro.");
	}

	/**
	 * Un retrait qui passerait sous zéro, que `Task::harvestMore.day` refuserait à l'écriture.
	 */
	public static function getRemoveMoreRefusal(float $today, string $unit): string {

		return ($today === 0.0) ?
			s("Rien n'a été récolté ce jour, il n'y a rien à retirer.") :
			s("La récolte de ce jour n'est que de {value}, vous ne pouvez pas en retirer davantage.", self::getQuantity($today, $unit));

	}

	public static function getFutureRefusal(): string {
		return s("Une récolte ne se saisit pas à l'avance.");
	}

	public static function getPastRefusal(int $days): string {
		return s("Au-delà de {value} jours, la récolte se saisit depuis l'écran de récolte de son intervention.", $days);
	}

	/**
	 * Une espèce nommée qui n'a aucune série à proposer au jour dit.
	 */
	public static function getDatedRefusal(\plant\Plant $ePlant): string {
		return s("Aucune série {plant} à cette date.", ['plant' => self::of($ePlant['name'])]);
	}

	/**
	 * Une saison dite où l'espèce n'a aucune série : écrire l'année en quantité serait le défaut que la
	 * lecture de la saison corrige.
	 */
	public static function getSeasonRefusal(\plant\Plant $ePlant, int $season): string {
		return s("Aucune série {plant} sur la saison {season}.", ['plant' => self::of($ePlant['name']), 'season' => $season]);
	}

	/**
	 * Une série d'une autre saison que celle du jour se nomme avec sa saison, son nom seul pouvant être celui
	 * d'une série de la saison.
	 */
	private static function getSeriesName(\series\Cultivation $eCultivation): string {
		return $eCultivation['series']['name'].' '.$eCultivation['series']['season'];
	}

	/**
	 * Une saison dite à plus d'une saison de celle du jour dit, où aucune récolte ne s'écrit.
	 */
	public static function getSeasonDateRefusal(int $season): string {
		return s("Une série de la saison {value} ne se récolte pas à cette date.", $season);
	}

	/**
	 * Le récolté du jour d'une espèce, en détail de sa suggestion : « 45 kg aujourd'hui », ou du jour
	 * dit, « 45 kg hier ».
	 */
	public static function getToday(array $today, string $date): ?string {

		if($today === []) {
			return NULL;
		}

		$quantities = [];

		foreach($today as $unit => $quantity) {
			$quantities[] = self::getQuantity($quantity, $unit);
		}

		$day = DateComplementUi::getDay($date);

		return ($day === NULL) ?
			s("{value} aujourd'hui", implode(', ', $quantities)) :
			s("{value} {day}", ['value' => implode(', ', $quantities), 'day' => $day]);

	}

	/**
	 * Q2, sans accord en genre, l'espèce ne le portant pas : deux choix se distinguent par leur semaine
	 * de départ quand elles diffèrent, sinon la question reste ouverte.
	 */
	public static function getQuestion(\plant\Plant $ePlant, \Collection $cCultivation): string {

		if($cCultivation->count() === 2) {

			[$week1, $week2] = $cCultivation->makeArray(fn($eCultivation) => self::getStartWeekNumber($eCultivation));

			if($week1 !== NULL and $week2 !== NULL and $week1 !== $week2) {
				return s("{plant} de la semaine {week1} ou de la semaine {week2} ?", ['plant' => $ePlant['name'], 'week1' => $week1, 'week2' => $week2]);
			}

		}

		return s("Quelle série {plant} ?", ['plant' => self::of($ePlant['name'])]);

	}

	public static function getAll(): string {
		return s("Toutes les séries");
	}

	public static function getAllDetail(int $count): string {
		return p("{value} série", "{value} séries", $count);
	}

	/**
	 * La seconde ligne de la pastille d'une récolte, en HTML : la variété et le calibre écrits, nommés comme la
	 * ligne de la liste qui a écrit, puis la série, sa semaine et ses lieux comme dans la question. Deux pesées
	 * rapprochées sur une même série se distinguent ainsi par leur couple (décidé le 2026-10-26). Quand la série ne
	 * propose ni variété ni calibre, elle vient seule.
	 */
	public static function getToastDetail(array $reading): string {

		$confirmation = $reading['confirmation'];
		$eCultivation = $reading['cultivation'];

		$parts = [];

		$couple = self::getCoupleDetail($reading['couple'], $confirmation['eVariety'], $confirmation['eSize']);

		if($couple !== NULL) {
			$parts[] = encode($couple);
		}

		$parts[] = encode(s("Série {value}", $eCultivation['series']['name']));

		$sub = self::getCultivationSub($eCultivation, new \series\Task());

		if($sub !== '') {
			$parts[] = $sub;
		}

		return implode(' · ', $parts);

	}

	/**
	 * La seconde ligne d'un choix de Q2, en HTML : la saison quand ce n'est pas celle de la date, la
	 * semaine de départ, la semaine où était prévue la récolte en retard que la saisie terminerait
	 * (`$eTaskDelayed`), puis les lieux tels que le planning les écrit sous le nom d'une série
	 * (parcelle › planches, parcelles jointes par +), que `HarvestIntentionLib::fillPlaces()` a chargés
	 * pour toutes les candidates. La pastille la reprend sans le retard, que la récolte écrite a terminé.
	 */
	public static function getCultivationSub(\series\Cultivation $eCultivation, \series\Task $eTaskDelayed): string {

		$parts = [];

		if($eCultivation['nameWithSeason']) {
			$parts[] = encode(SeasonComplementUi::getSeason($eCultivation['series']['season']));
		}

		$week = self::getStartWeekNumber($eCultivation);

		if($week !== NULL) {
			$parts[] = encode(s("s{value}", $week));
		}

		if($eTaskDelayed->notEmpty()) {
			$parts[] = encode(self::getDelayedLabel($eTaskDelayed));
		}

		$places = new \series\CultivationUi()->displayPlaces($eCultivation['series']['use'], $eCultivation['series']['cccPlace']);

		if($places !== '') {
			$parts[] = $places;
		}

		return implode(' · ', $parts);

	}

	/**
	 * « 12 kg de courgette », et le temps quand la phrase en dit un : « 12 kg de courgette et 30 min ».
	 * Ses deux morceaux arrivent prêts, encodés ou non selon ce que l'appelant rend.
	 *
	 * Une récolte dite en caisses (`$crates`) se dit en caisses, les kilos écrits entre parenthèses :
	 * « 3 caisses de courgette (24 kg) ».
	 */
	private static function getHarvest(string $quantity, string $plant, ?int $minutes, ?float $crates = NULL): string {

		if($crates !== NULL) {

			$values = [
				'crates' => self::getCrates($crates),
				'plant' => $plant,
				'kilos' => $quantity,
			];

			return ($minutes === NULL) ?
				s("{crates} {plant} ({kilos})", $values) :
				s("{crates} {plant} ({kilos}) et {duration}", $values + ['duration' => DurationComplementUi::getDuration($minutes)]);

		}

		$values = [
			'quantity' => $quantity,
			'plant' => $plant,
		];

		return ($minutes === NULL) ?
			s("{quantity} {plant}", $values) :
			s("{quantity} {plant} et {duration}", $values + ['duration' => DurationComplementUi::getDuration($minutes)]);

	}

	/**
	 * « 3 caisses », au nombre entier que la lecture exige.
	 */
	private static function getCrates(float $crates): string {
		return p("{value} caisse", "{value} caisses", $crates, ['value' => \util\TextUi::number($crates, NULL)]);
	}

	/**
	 * Son détail : où la récolte va, la série, sa saison quand ce n'est pas celle de la date, et le lieu,
	 * puis la semaine où elle était prévue quand elle termine une récolte en retard. Ni le stock qu'elle
	 * remplit ni l'intervention qu'elle crée ne s'y disent : c'est la façon dont elle est rangée, pas ce
	 * qu'on fait.
	 */
	public static function getConfirmationDetail(\series\Cultivation $eCultivation, \series\Task $eTaskDelayed): string {

		$place = self::getPlace($eCultivation['series']);

		$parts = [
			($place === NULL) ?
				s("Série {value}", $eCultivation['series']['name']) :
				s("Série {series} sur {place}", ['series' => $eCultivation['series']['name'], 'place' => $place]),
		];

		if($eCultivation['nameWithSeason']) {
			$parts[] = SeasonComplementUi::getSeason($eCultivation['series']['season']);
		}

		if($eTaskDelayed->notEmpty()) {
			$parts[] = self::getDelayedLabel($eTaskDelayed);
		}

		return implode(' · ', $parts);

	}

	/**
	 * « prévue en semaine 26 », en texte brut : la récolte en retard que la saisie terminerait.
	 */
	public static function getDelayedLabel(\series\Task $eTask): string {
		return s("prévue en semaine {value}", week_number($eTask['plannedWeek']));
	}

	/**
	 * « 12 kg de courgette ajoutés », titre de la pastille, et le jour quand ce n'est pas aujourd'hui :
	 * « 12 kg de courgette ajoutés hier ». Le participe s'accorde à l'unité : des kilos, des pièces, des
	 * bottes. Avec le temps, « 12 kg de courgette et 30 min ajoutés » : la durée est masculine, et le
	 * pluriel d'un nom masculin et d'un nom féminin est masculin.
	 */
	public static function getSuccess(array $options): string {

		$values = [
			'harvest' => self::getHarvest(self::getQuantity(abs($options['quantity']), $options['unit']), encode(self::of($options['plant'])), $options['minutes'], $options['crates']),
		];

		$added = ($options['quantity'] < 0.0) ? self::getRemoved($options, $values) : self::getAdded($options, $values);

		$day = DateComplementUi::getDay($options['date']);

		return ($day === NULL) ? $added : s("{added} {day}", ['added' => $added, 'day' => encode($day)]);

	}

	/**
	 * « 12 kg de courgette retirés » : un retrait ne porte ni caisses ni temps
	 * (`HarvestIntentionLib::resolve()`), le participe ne s'accorde qu'à l'unité.
	 */
	private static function getRemoved(array $options, array $values): string {

		return match($options['unit']) {
			\series\Task::KG => ($options['quantity'] <= -2) ?
				s("{harvest} retirés", $values) :
				s("{harvest} retiré", $values),
			\series\Task::UNIT, \series\Task::BUNCH => ($options['quantity'] <= -2) ?
				s("{harvest} retirées", $values) :
				s("{harvest} retirée", $values),
		};

	}

	/**
	 * Le participe s'accorde à ce que la phrase a compté : des caisses, féminines, plutôt que les kilos
	 * écrits entre parenthèses.
	 */
	private static function getAdded(array $options, array $values): string {

		if($options['minutes'] !== NULL) {
			return s("{harvest} ajoutés", $values);
		}

		if($options['crates'] !== NULL) {
			return ($options['crates'] >= 2) ?
				s("{harvest} ajoutées", $values) :
				s("{harvest} ajoutée", $values);
		}

		return match($options['unit']) {
			\series\Task::KG => ($options['quantity'] >= 2) ?
				s("{harvest} ajoutés", $values) :
				s("{harvest} ajouté", $values),
			\series\Task::UNIT, \series\Task::BUNCH => ($options['quantity'] >= 2) ?
				s("{harvest} ajoutées", $values) :
				s("{harvest} ajoutée", $values),
		};

	}

	/**
	 * Le temps seul posé sur la récolte : « 30 min ajoutées à la récolte de courgette », et son jour.
	 */
	public static function getTimeSuccess(array $options): string {

		$values = [
			'duration' => DurationComplementUi::getDuration($options['minutes']),
			'plant' => encode(self::of($options['plant'])),
		];

		$added = DurationComplementUi::isSingular($options['minutes']) ?
			s("{duration} ajoutée à la récolte {plant}", $values) :
			s("{duration} ajoutées à la récolte {plant}", $values);

		$day = DateComplementUi::getDay($options['date']);

		return ($day === NULL) ? $added : s("{added} {day}", ['added' => $added, 'day' => encode($day)]);

	}

	/**
	 * « Récolte de 12 kg de courgette annulée. », avec son temps, « Récolte de 12 kg de courgette et 30 min
	 * annulée. », et son jour quand ce n'est pas aujourd'hui, dit comme la pastille de l'écriture le disait :
	 * « Récolte de 12 kg de courgette faite hier annulée. » Un retrait annulé se dit comme tel, « Retrait de
	 * 12 kg de courgette annulé. ». Quand la ligne de stock que la saisie avait écrite n'a pas été retrouvée,
	 * le stock n'a pas bougé et le message le dit, pour qu'il se corrige à la main.
	 */
	public static function getCancelled(array $options): string {

		$values = [
			'harvest' => self::getHarvest(self::getQuantity(abs($options['quantity']), $options['unit']), encode(self::of($options['plant'])), $options['minutes']),
		];

		$day = DateComplementUi::getDay($options['date']);

		if($options['quantity'] < 0.0) {
			$h = ($day === NULL) ?
				s("Retrait de {harvest} annulé.", $values) :
				s("Retrait de {harvest} fait {day} annulé.", $values + ['day' => encode($day)]);
		} else {
			$h = ($day === NULL) ?
				s("Récolte de {harvest} annulée.", $values) :
				s("Récolte de {harvest} faite {day} annulée.", $values + ['day' => encode($day)]);
		}

		if($options['product'] !== NULL) {
			$h .= ' '.s("Le stock de {value} n'a pas été modifié.", encode($options['product']));
		}

		return $h;

	}

	/**
	 * La quantité avec l'unité courte, « 12,5 bte », le nombre écrit par `\util\TextUi::number()` comme
	 * les caisses et leur poids dans le reste de la saisie, donc à trois décimales au plus, là où
	 * `UnitUi::getValue()` en garde quatre.
	 */
	public static function getQuantity(float $quantity, string $unit): string {

		$value = \util\TextUi::number($quantity, NULL);

		return \product\UnitUi::getValue($quantity, $unit, short: TRUE, callback: fn($number, $word) => $value.' '.$word);

	}

	private static function getStartWeekNumber(\series\Cultivation $eCultivation): ?int {

		if($eCultivation['startWeek'] === NULL) {
			return NULL;
		}

		return week_number($eCultivation->getStartWeek($eCultivation['season']));

	}

	/**
	 * Le lieu d'une série en texte : ses jardins, ou sa parcelle quand le jardin la remplit.
	 */
	private static function getPlace(\series\Series $eSeries): ?string {

		$places = [];

		foreach($eSeries['cccPlace'] as $ccPlace) {

			foreach($ccPlace as $cPlace) {

				$ePlace = $cPlace->first();

				$places[] = ($ePlace['plot']['zoneFill'] === FALSE) ? $ePlace['plot']['name'] : $ePlace['zone']['name'];

			}

		}

		return ($places === []) ? NULL : implode(' + ', array_unique($places));

	}

}
?>
