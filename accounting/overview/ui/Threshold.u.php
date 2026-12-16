<?php
namespace overview;

/**
 * Les seuils de l'exercice : une carte par seuil, un rail par limite (planche du bout 6, direction A). Il ne montre
 * que ce que `ThresholdLib` a mesuré.
 */
class ThresholdUi {

	/** Les cases de la graduation sous un rail : la limite tombe au milieu de l'une d'elles, son libellé sous le repère. */
	const RAIL_CELLS = 16;

	/** La case de la limite quand le montant reste dessous : l'axe la place aux deux tiers. */
	const RAIL_CELL_LIMIT = 10;

	/**
	 * `$isPdf` rend la page du seuil du PDF du dossier de gestion (`getManagementFile()`) en texte de document : un
	 * intertitre au lieu de la carte, les notes en texte courant, les recettes de chaque année dans un tableau.
	 */
	public function __construct(private bool $isCashReceipts, private bool $isPdf = FALSE) {
	}

	public function getList(array $thresholds, bool $canWriteIncome, bool $canWriteStartedAt = FALSE): string {

		if($thresholds === []) {
			return '';
		}

		$h = '<h3 class="mt-2">'.s("Les seuils").'</h3>';
		$h .= '<div class="mb-2">'.$this->getCards($thresholds, $canWriteIncome, $canWriteStartedAt).'</div>';

		return $h;

	}

	/** Le panneau des seuils, ouvert depuis le menu de l'exercice : toutes les cartes, que la synthèse réduit aux seuils dépassés. */
	public function getPanel(\financialYear\FinancialYear $eFinancialYear, array $thresholds, bool $canWriteIncome, bool $canWriteStartedAt): \Panel {

		return new \Panel(
			id: 'panel-overview-threshold',
			title: s("Les seuils"),
			documentTitle: s("Les seuils"),
			subTitle: \structure\MenuUi::getFinancialYearLabel(\financialYear\FinancialYearUi::getUnbreakableLabel($eFinancialYear), $eFinancialYear->isCashReceipts()),
			body: $this->getCards($thresholds, $canWriteIncome, $canWriteStartedAt, TRUE),
			width: \Panel::SHORT
		);

	}

	/**
	 * La micro-entreprise sort de la grille, sous les cartes : elle ne rend pas de verdict, et son tableau des
	 * activités a besoin de toute la largeur. Les cartes qui alertent restent ainsi en tête.
	 */
	/**
	 * @param bool $asSections Le panneau ne porte que des seuils : chacun y est une section sous son titre, sans le
	 *                         cadre ni le liseré qui le distinguent d'autres blocs sur la synthèse.
	 */
	protected function getCards(array $thresholds, bool $canWriteIncome, bool $canWriteStartedAt, bool $asSections = FALSE): string {

		$cards = '';
		$microEntreprise = '';

		foreach($thresholds as $threshold) {

			if($threshold['type'] === ThresholdLib::MICRO_ENTREPRISE) {
				$microEntreprise .= $this->getMicroEntreprise($threshold);
			} else {
				$cards .= $this->getCard($threshold, count($thresholds) > 1, $canWriteIncome, $canWriteStartedAt, TRUE, '', $asSections);
			}

		}

		$h = '';

		if($cards !== '' and $asSections) {
			$h .= $cards;
		} else if($cards !== '') {
			$h .= '<div class="util-cards util-cards-2 util-cards-start'.(($microEntreprise !== '') ? ' mb-2' : '').'">'.$cards.'</div>';
		}

		$h .= $microEntreprise;

		return $h;

	}

	/**
	 * La carte du micro-BA dans la page du seuil du dossier de gestion (R45 à R49, planche du tour 4, direction A).
	 * Le dossier ne lit aucune saisie (R4) : la carte n'en propose pas, et dit à la place ce que donnerait une
	 * création avec le premier exercice (R48). Elle nomme les comptes qu'aucune règle ne classe et le remboursement
	 * forfaitaire de TVA (R47), et la limite se rappelle juste dessous, à côté de la conséquence (R49).
	 * Au PDF (`$isPdf`), la page est un texte de document, sans carte : un intertitre porte le nom du seuil et son
	 * état, puis vient le texte courant.
	 */
	public function getManagementFile(array $threshold): string {

		$notes = '';

		if($threshold['unlisted'] !== []) {
			$accounts = array_map(strval(...), array_keys($threshold['unlisted']));
			$notes .= $this->getNote(p("Le compte {accounts} n'est classé par aucune règle, et ses recettes sont retenues pour le seuil.", "Les comptes {accounts} ne sont classés par aucune règle, et leurs recettes sont retenues pour le seuil.", count($accounts), ['accounts' => self::getYears($accounts)]));
		}

		if($threshold['vatRefund'] !== NULL and round($threshold['vatRefund']) !== 0.0) {
			$notes .= $this->getNote(s("Le remboursement forfaitaire de TVA de l'exercice, {amount}, entre dans le bénéfice déclaré et pas dans les recettes retenues pour le seuil.", ['amount' => \util\TextUi::money($threshold['vatRefund'], precision: 0)]));
		}

		if($this->isPdf) {

			// Comme sur la carte, le micro-BA dit toujours son état : seuls l'article 75 et la TVA le taisent au premier exercice (`getCard()`)
			$h = '<h3>'.self::getName($threshold).'<span class="color-muted"> · '.self::getStateLabel($threshold['state']).'</span></h3>';
			$h .= $this->getNote(self::getText($threshold));
			$h .= $this->getMicroBa($threshold, FALSE, FALSE, $notes);

		} else {

			$h = '<div class="util-cards util-cards-2 util-cards-start mb-2">';
				$h .= $this->getCard($threshold, FALSE, FALSE, FALSE, FALSE, $notes);
			$h .= '</div>';

		}

		$h .= $this->getNote(s("La limite s'apprécie sur l'ensemble des exploitations de l'exploitant, dont {siteName} ne voit que celle-ci."));

		return $h;

	}

	/**
	 * `$withEntry` à FALSE retire de la carte du micro-BA toute invitation à saisir, et `$notes` s'y ajoute sous ce
	 * qui manque : c'est la forme qu'elle prend dans le dossier de gestion (`getManagementFile()`). Les autres cartes
	 * ne les lisent pas.
	 */
	protected function getCard(array $threshold, bool $hasSeveral, bool $canWriteIncome, bool $canWriteStartedAt, bool $withEntry, string $notes, bool $asSection = FALSE): string {

		// Au réel normal, le seuil du réel simplifié dépassé justifie le régime : la carte ne l'alerte pas
		$isAlert = ($threshold['type'] !== ThresholdLib::REAL_SIMPLIFIED or $threshold['isRealNormal'] === FALSE);

		$accent = match($threshold['state']) {
			ThresholdLib::UNDER => NULL,
			ThresholdLib::OVER => $isAlert ? 'warning' : NULL,
			ThresholdLib::INCOMPLETE => 'todo',
		};

		$isShared = in_array($threshold['type'], [ThresholdLib::ARTICLE_75, ThresholdLib::VAT, ThresholdLib::MICRO_BA, ThresholdLib::REAL_NORMAL], TRUE);
		$isFirstExercise = (in_array($threshold['type'], [ThresholdLib::ARTICLE_75, ThresholdLib::VAT], TRUE) and $threshold['isFirstExercise']);

		// Au premier exercice, rien n'est mesuré : une marque ferait croire à une mesure (B6-A17, B6-A30)
		$badge = $isFirstExercise ? '' : self::getBadge($threshold['state'], $isAlert);

		// Au panneau, un seuil de l'activité annexe porte le cachet bêta que le titre du panneau ne porte pas (fiche util-stamp) :
		// au bout du libellé de sa première ligne, à défaut de la rangée de ses gestes. Au premier exercice, il n'a ni l'une ni l'autre.
		$withStamp = ($asSection and $isFirstExercise === FALSE and in_array($threshold['type'], ThresholdLib::ANCILLARY_TYPES, TRUE));
		$withStampOnButtons = ($withStamp and $threshold['lines'] === []);

		// La carte du micro-BA dit sa période par les années en regard, sous la limite
		if($threshold['type'] === ThresholdLib::MICRO_BA) {
			$content = '<p class="util-annotation util-annotation-long">'.self::getText($threshold).'</p>';
			$content .= $this->getMicroBa($threshold, $canWriteIncome, $withEntry, $notes);
			return $this->getCardFrame($threshold, $accent, $badge, $asSection, $content);
		}

		if($isFirstExercise) {
			$content = '<p class="mb-0">'.self::getFirstExercise($threshold).'</p>';
		} else {
			$content = '<p class="util-annotation util-annotation-long">'.self::getText($threshold).'</p>';
		}

		foreach($threshold['lines'] as $position => $line) {
			$content .= $this->getLine($threshold, $line, $isAlert, ($withStamp and $position === 0));
		}

		if($threshold['type'] === ThresholdLib::ARTICLE_75) {
			$content .= $this->getArticle75($threshold, $canWriteIncome, $withStampOnButtons);
		} else if($threshold['type'] === ThresholdLib::VAT and $isFirstExercise === FALSE) {
			$content .= $this->getVat($threshold, $canWriteIncome, $withStampOnButtons);
		} else if($threshold['type'] === ThresholdLib::REAL_NORMAL) {
			$content .= $this->getRealNormal($threshold, $canWriteIncome, $canWriteStartedAt);
		} else if($threshold['type'] === ThresholdLib::REAL_SIMPLIFIED) {
			$content .= $this->getRealSimplified($threshold, $canWriteIncome);
		}

		foreach($threshold['prorata'] as $year => $startDate) {

			$values = ['year' => $year, 'date' => \util\DateUi::numeric($startDate, \util\DateUi::DATE)];

			// La TVA réduit le plafond (§ 280, B6-A32), les autres cartes ramènent les montants à une année entière
			$content .= '<p class="util-annotation">'.match($threshold['type']) {
				ThresholdLib::VAT => s("Le plafond de {year} est réduit à {amount}, l'activité agricole ayant commencé le {date}.", $values + ['amount' => \util\TextUi::money($threshold['lines'][0]['limit'], precision: 0)]),
				ThresholdLib::REAL_SIMPLIFIED => s("Le chiffre d'affaires de {year} est ramené à une année entière, l'activité ayant commencé le {date}.", $values),
				default => s("Les recettes de {year} sont ramenées à une année entière, l'activité ayant commencé le {date}.", $values),
			}.'</p>';

		}

		if($threshold['type'] === ThresholdLib::MICRO_BIC and $hasSeveral and $threshold['isMixed'] === FALSE) {
			$content .= '<p class="util-annotation">'.s("Chaque catégorie de l'activité annexe se compare à son propre seuil.").'</p>';
		}

		if($threshold['isKnown'] === FALSE) {
			$content .= '<p>'.match($threshold['type']) {
				ThresholdLib::REAL_SIMPLIFIED => s("Le seuil de l'exercice clos en {year} n'est pas encore connu de {siteName}.", ['year' => $threshold['year']]),
				default => s("Le seuil des revenus {year} n'est pas encore connu de {siteName}.", ['year' => $threshold['year']]),
			}.'</p>';
		}

		// Le réel simplifié lit la saisie d'une année qu'aucun exercice ne couvre, les micros non (6a)
		if($isShared === FALSE and $threshold['missing'] !== []) {
			$content .= $this->getMissing($threshold, $canWriteIncome, $threshold['type'] === ThresholdLib::REAL_SIMPLIFIED, $withStampOnButtons);
		}

		if($threshold['consequence'] !== NULL) {
			$content .= '<p class="mb-0">'.self::getConsequence($threshold).'</p>';
		}

		return $this->getCardFrame($threshold, $accent, $badge, $asSection, $content);

	}

	/**
	 * Le cadre d'un seuil autour de son contenu : une section dans le dossier de gestion, une carte à accent quand le seuil
	 * alerte ou attend une saisie, une carte nue sinon.
	 */
	protected function getCardFrame(array $threshold, ?string $accent, string $badge, bool $asSection, string $content): string {

		if($asSection) {
			return '<div class="mb-3"><h3>'.self::getName($threshold).' '.$badge.'</h3>'.$content.'</div>';
		}

		if($accent === NULL) {
			return '<div class="util-card"><div class="util-card-title"><span>'.self::getName($threshold).'</span>'.$badge.'</div>'.$content.'</div>';
		}

		return \main\DesignUi::getAccentCard($accent, NULL, self::getName($threshold), $content, grid: FALSE, aside: $badge);

	}

	/**
	 * La micro-entreprise : les recettes de l'exercice, ce qu'elles comptent, et le seuil de chaque activité, sans
	 * badge, le produit ne sachant pas quel seuil vaut pour la structure.
	 */
	protected function getMicroEntreprise(array $threshold): string {

		$h = '<div>';

			$h .= \main\DesignUi::getTitle('h3', self::getName($threshold));

			$h .= \main\DesignUi::getFigures([
				\main\DesignUi::getFigure(\util\TextUi::money($threshold['total']), $this->isCashReceipts ? s("Recettes de l'année") : s("Recettes de l'exercice")),
			]);

			$h .= '<p class="util-annotation">'.\journal\IncomeBookUi::getMicroEntrepriseReminder($threshold['aid']).'</p>';

			$h .= \journal\IncomeBookUi::getActivities($threshold['year'], $threshold['activities']);

		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce que la carte de l'article 75 dit sous ses rails, dans l'ordre de la planche : le détail des années, le
	 * rappel, les années saisies et celles dont la saisie n'est plus lue, puis ce qui manque pour mesurer.
	 */
	protected function getArticle75(array $threshold, bool $canWriteIncome, bool $withStamp): string {

		$h = '';

		if($threshold['annex'] !== []) {
			$h .= '<p class="util-annotation">'.self::getDetail($threshold).'</p>';
			$h .= '<p class="util-annotation">'.s("Les redevances tirées du droit de propriété ne sont pas comptées dans les recettes agricoles.").'</p>';
		}

		$h .= $this->getEntries($threshold, $canWriteIncome);

		if($threshold['missing'] !== []) {
			$h .= $this->getMissing($threshold, $canWriteIncome, TRUE, $withStamp);
		}

		$h .= $this->getAssociatesMissing($threshold, TRUE);

		return $h;

	}

	/**
	 * Le corps de la carte du micro-BA, dans l'ordre de la planche validée le 18/10/2026 (direction A) : la limite et
	 * la moyenne, ou la moyenne à calculer, puis les recettes de chaque année en regard, ce qui manque pour la
	 * calculer, et en dernier ce que les recettes comptent.
	 *
	 * Entre les deux s'intercalent ce qui ne se voit pas dans la liste : pour un GAEC jugé sur les revenus 2025 ou
	 * avant, que tous les associés comptent (B6-A38, B6-A45), les années d'avant le début (B6-A40) et l'exception de
	 * l'EARL issue d'une transformation (B6-A44), une limite non publiée (R46), les années saisies, les associés, les
	 * notes du dossier (`$notes`) et la conséquence d'un dépassement.
	 */
	protected function getMicroBa(array $threshold, bool $canWriteIncome, bool $withEntry, string $notes): string {

		$h = $this->getMicroBaMeasure($threshold);

		if($threshold['groupShare'] !== NULL) {
			$h .= $this->getMicroBaGroupShare($threshold['groupShare']);
		}

		if(
			$threshold['eFinancialYear']->isGaec() and
			$threshold['year'] <= ThresholdLib::MICRO_BA_RETIRED_UNTIL
		) {
			$h .= $this->getNote(s("Pour les revenus {year}, les associés en âge de la retraite ne comptent pas dans la limite du groupement. {siteName} compte tous les associés renseignés sur l'exercice {financialYear}.", ['year' => $threshold['year'], 'financialYear' => \financialYear\FinancialYearUi::getYear($threshold['eFinancialYear'])]));
		}

		$h .= $this->getMicroBaYears($threshold, $canWriteIncome, $withEntry);

		if($threshold['before'] !== []) {

			$h .= $this->getNote(p("L'année {years} compte pour {zero} dans la moyenne, l'activité agricole ayant commencé en {year}.", "Les années {years} comptent pour {zero} dans la moyenne, l'activité agricole ayant commencé en {year}.", count($threshold['before']), ['years' => self::getYears($threshold['before']), 'zero' => \util\TextUi::money(0.0, precision: 0), 'year' => $threshold['startedAt']]));

			if($threshold['eFinancialYear']->isIndividual() === FALSE) {
				$h .= $this->getNote(s("Une EARL unipersonnelle issue de la transformation d'une exploitation individuelle compte, pour ces années, les recettes de l'exploitation individuelle."));
			}

		}

		if($threshold['isKnown'] === FALSE) {
			$h .= '<p>'.s("{siteName} ne connaît pas la limite des revenus {year}.", ['year' => $threshold['year']]).'</p>';
		}

		$h .= $this->getEntries($threshold, $canWriteIncome);

		if($threshold['missing'] !== []) {
			$h .= $this->getMissing($threshold, $canWriteIncome, $withEntry);
		}

		$h .= $this->getAssociatesMissing($threshold, $withEntry);

		$h .= $notes;

		if($threshold['consequence'] !== NULL) {
			$h .= '<p>'.self::getConsequence($threshold).'</p>';
		}

		// Les comptes ne distinguent pas ces recettes des autres (article 69, VI) : la carte dit l'écart au lieu de le combler
		$h .= $this->getNote(match($threshold['thirdPartyFactor']) {
			3 => s("La loi compte trois fois les recettes d'élevage ou de culture faites pour des tiers. {siteName} les compte une fois, comme les autres recettes."),
			5 => s("La loi compte cinq fois les recettes d'élevage ou de culture faites pour des tiers. {siteName} les compte une fois, comme les autres recettes."),
		}, ' mb-0');

		return $h;

	}

	/**
	 * Le calcul de la limite d'un GAEC à 60 % par associé, sous la limite qu'il donne : à cinq associés et plus
	 * toujours, à quatre au plus quand la moyenne dépasse la limite du groupement (article 71, 1° du CGI).
	 */
	protected function getMicroBaGroupShare(array $groupShare): string {

		$values = [
			'share' => \util\TextUi::pc($groupShare['share'] * 100),
			'limit' => \util\TextUi::money($groupShare['limit'], precision: 0),
			'total' => \util\TextUi::money($groupShare['total'], precision: 0),
			'associates' => $groupShare['associates'],
			'associatesMin' => ThresholdLib::MICRO_BA_ASSOCIATES_MAX + 1,
		];

		if($groupShare['ceiling'] === NULL) {
			$text = s("La limite d'un groupement de {associatesMin} associés et plus est de {share} de {limit} par associé, soit {total} pour {associates} associés.", $values);
		} else {
			$text = s("Au-delà de {ceiling} de moyenne, la limite d'un groupement est de {share} de {limit} par associé, soit {total} pour {associates} associés.", $values + ['ceiling' => \util\TextUi::money($groupShare['ceiling'], precision: 0)]);
		}

		return $this->getNote($text);

	}

	/**
	 * La ligne de la limite : la moyenne sur la limite et son rail, ou, quand une année manque, la moyenne à calculer
	 * sur la limite, sans rail. Une limite inconnue ne s'écrit pas.
	 */
	protected function getMicroBaMeasure(array $threshold): string {

		if($threshold['lines'] === []) {

			$average = '<span class="util-empty">'.s("Moyenne à calculer").'</span>';

			if($threshold['limit'] === NULL) {
				$measure = $average;
			} else {
				$measure = s("{average} sur {limit}", ['average' => $average, 'limit' => \util\TextUi::money($threshold['limit'], precision: 0)]);
			}

			return '<p><b>'.self::getLineLabel($threshold, ['kind' => $threshold['kind']]).'</b><br>'.$measure.'</p>';

		}

		$h = '';

		foreach($threshold['lines'] as $line) {

			$label = '<b>'.self::getLineLabel($threshold, $line).'</b><br>';
			$average = \util\TextUi::money($line['amount'], precision: 0);

			if($line['limit'] === NULL) {
				$h .= '<p>'.$label.s("{average} de moyenne", ['average' => $average]).'</p>';
			} else {
				$h .= '<p class="mb-0">'.$label.s("{average} de moyenne sur {limit}", ['average' => $average, 'limit' => \util\TextUi::money($line['limit'], precision: 0)]).'</p>';
				$h .= '<div class="mb-1">'.$this->getRail($line['amount'], $line['limit']).'</div>';
			}

		}

		return $h;

	}

	/**
	 * Les recettes de chaque année en regard. Une année sans montant dit pourquoi, et porte sur la synthèse son
	 * bouton de saisie, sur sa ligne.
	 */
	protected function getMicroBaYears(array $threshold, bool $canWriteIncome, bool $withEntry): string {

		$years = $threshold['years'];

		$h = $this->getNote(s("Recettes de {first} à {last} retenues pour le seuil, hors taxe", ['first' => $years[0], 'last' => last($years)]), ' mb-0');

		if($this->isPdf) {

			$h .= '<table class="pdf-table-bordered management-file-threshold-pdf">';
				$h .= '<tbody>';
					foreach($threshold['receipts'] as $year => $amount) {
						$h .= '<tr class="sig-content">';
							$h .= '<td class="sig-category-name">'.$year.'</td>';
							$h .= '<td class="text-end">'.(($amount !== NULL) ? \util\TextUi::money($amount, precision: 0) : $this->getMicroBaYearEmpty($threshold, $year)).'</td>';
						$h .= '</tr>';
					}
				$h .= '</tbody>';
			$h .= '</table>';

			return $h;

		}

		$h .= '<dl class="util-presentation util-presentation-1 mb-1">';

			foreach($threshold['receipts'] as $year => $amount) {

				$h .= '<dt>'.$year.'</dt>';
				$h .= '<dd>';

					if($amount !== NULL) {
						$h .= \util\TextUi::money($amount, precision: 0);
					} else {

						$h .= $this->getMicroBaYearEmpty($threshold, $year);

						if($withEntry and $canWriteIncome) {
							$h .= ' <a href="'.\financialYear\IncomeUi::url($year).'" class="btn btn-outline-primary btn-sm">'.s("Saisir {year}", ['year' => $year]).'</a>';
						}

					}

				$h .= '</dd>';

			}

		$h .= '</dl>';

		return $h;

	}

	/** Ce qui tient lieu de montant à une année sans recettes, qui dit pourquoi. */
	private function getMicroBaYearEmpty(array $threshold, int $year): string {

		if(array_key_exists($year, $threshold['unranged'])) {
			return '<span class="util-empty">'.s("Comptes à choisir").'</span>';
		} else if(in_array($year, $threshold['partial'], TRUE)) {
			return '<span class="util-empty">'.s("Couverte en partie").'</span>';
		} else {
			return '<span class="util-empty">'.($this->isCashReceipts ? s("Aucune année") : s("Aucun exercice")).'</span>';
		}

	}

	/**
	 * Une note de la carte, en annotation à l'écran. Au PDF du dossier, elle se lit en texte courant, comme les autres
	 * phrases du document. `$class` complète la classe de l'annotation.
	 */
	private function getNote(string $text, string $class = ''): string {

		if($this->isPdf) {
			return '<p>'.$text.'</p>';
		}

		return '<p class="util-annotation'.$class.'">'.$text.'</p>';

	}

	/**
	 * Ce que la carte du réel normal dit sous son rail : les recettes de chaque exercice, encaissées sur un exercice
	 * tenu en trésorerie (article 69, V), le rappel des recettes pour des tiers (article 69, VI), les années saisies,
	 * ce qui manque pour mesurer, dont un exercice décalé qu'aucune saisie ne complète, et les associés.
	 */
	protected function getRealNormal(array $threshold, bool $canWriteIncome, bool $canWriteStartedAt): string {

		$h = '';

		$parts = [];
		$isCashPrevious = NULL;

		foreach($threshold['exercises'] as $exercise) {

			if($exercise['amount'] === NULL) {
				continue;
			}

			$values = ['amount' => \util\TextUi::money($exercise['amount'], precision: 0), 'financialYear' => self::getExerciseLabel($exercise)];

			// La tenue ne se redit que quand elle change d'un exercice à l'autre
			if($exercise['isCash'] === $isCashPrevious) {
				$parts[] = s("{amount} sur {financialYear}", $values);
			} else if($exercise['isCash']) {
				$parts[] = $this->isCashReceipts ?
					s("{amount} de recettes agricoles encaissées sur l'année {financialYear}", $values) :
					s("{amount} de recettes agricoles encaissées sur l'exercice {financialYear}", $values);
			} else {
				$parts[] = $this->isCashReceipts ?
					s("{amount} de recettes agricoles sur l'année {financialYear}", $values) :
					s("{amount} de recettes agricoles sur l'exercice {financialYear}", $values);
			}

			$isCashPrevious = $exercise['isCash'];

		}

		if($parts !== []) {
			$h .= '<p class="util-annotation">'.self::getYears($parts).'.</p>';
		}

		$h .= '<p class="util-annotation">'.s("Les recettes d'élevage ou de culture pour des tiers ne sont pas distinguées des autres, et le seuil les compte toutes.").'</p>';

		$h .= $this->getEntries($threshold, $canWriteIncome);

		if($threshold['missing'] !== []) {
			$h .= $this->getMissing($threshold, $canWriteIncome, TRUE);
		}

		$periods = [];

		foreach($threshold['exercises'] as $exercise) {

			if(
				$exercise['amount'] === NULL and
				$exercise['year'] === NULL
			) {
				$periods[] = s("du {start} au {end}", [
					'start' => \util\DateUi::numeric($exercise['startDate'], \util\DateUi::DATE),
					'end' => \util\DateUi::numeric($exercise['endDate'], \util\DateUi::DATE),
				]);
			}

		}

		// Une rangée de boutons se pose sans marge, comme en fin de carte : l'écart se met sur le paragraphe qui la suit
		$classAfterButtons = ($threshold['missing'] !== [] and $canWriteIncome) ? ' class="mt-1"' : '';

		if($periods !== []) {
			$h .= '<p'.$classAfterButtons.'>'.p("L'exercice {periods} n'est pas dans {siteName}, qui ne peut pas mesurer ce seuil sans ses recettes.", "Les exercices {periods} ne sont pas dans {siteName}, qui ne peut pas mesurer ce seuil sans leurs recettes.", count($periods), ['periods' => self::getYears($periods)]).'</p>';
		}

		// La phrase invite au geste de son bouton, et ne se pose qu'avec lui
		if($threshold['isStartedAtMissing'] and $canWriteStartedAt) {

			$h .= '<p'.($periods === [] ? $classAfterButtons : '').'>'.s("Si l'activité agricole n'avait pas encore commencé, renseignez l'année de création de la structure, et les années qui la précèdent ne seront plus demandées.").'</p>';

			$h .= '<div><a href="'.\structure\StructureUi::urlStructureGeneral(\structure\Structure::getConnected()).'" class="btn btn-outline-primary btn-sm">'.s("Renseigner l'année de création").'</a></div>';

		}

		$h .= $this->getAssociatesMissing($threshold, TRUE);

		return $h;

	}

	/**
	 * Sous les rails du réel simplifié, la part des ventes de biens et des services de chaque année, qui choisit le
	 * seuil, puis les années saisies à la main.
	 */
	protected function getRealSimplified(array $threshold, bool $canWriteIncome): string {

		$parts = [];

		foreach($threshold['turnover'] as $year => $turnover) {
			$parts[] = s("{sales} de ventes de biens et {services} de services en {year}", [
				'sales' => \util\TextUi::money($turnover[ThresholdLib::SALES], precision: 0),
				'services' => \util\TextUi::money($turnover[ThresholdLib::SERVICES], precision: 0),
				'year' => $year,
			]);
		}

		$h = '';

		if($parts !== []) {
			$h .= '<p class="util-annotation">'.self::getYears($parts).'.</p>';
		}

		$h .= $this->getEntries($threshold, $canWriteIncome);

		return $h;

	}

	/**
	 * La mesure du réel normal dans la carte de la liasse d'un exercice au réel normal (lot régime, direction A) : celle
	 * de la carte des seuils, avec ce qu'elle veut dire pour le régime sous le rail. Au-dessus du seuil, le rail reste
	 * sans alerte, puisque les recettes y justifient le régime.
	 */
	public function getRealNormalMeasure(array $threshold, bool $canWriteIncome, bool $canWriteStartedAt): string {

		$h = '<p class="util-annotation">'.self::getPeriod().'</p>';

		foreach($threshold['lines'] as $line) {
			$h .= $this->getLine($threshold, $line, FALSE);
		}

		$h .= match($threshold['state']) {
			ThresholdLib::UNDER => '<p>'.s("Sous le seuil, le réel normal ne s'applique que si vous l'avez demandé aux impôts.").'</p>',
			ThresholdLib::OVER => '<p>'.s("Au-dessus du seuil, ces recettes justifient le réel normal.").'</p>',
			ThresholdLib::INCOMPLETE => '',
		};

		$details = $this->getRealNormal($threshold, $canWriteIncome, $canWriteStartedAt);

		if($threshold['isKnown'] === FALSE) {
			$details .= '<p>'.s("Le seuil des revenus {year} n'est pas encore connu de {siteName}.", ['year' => $threshold['year']]).'</p>';
		}

		$h .= $details;

		if($threshold['state'] === ThresholdLib::INCOMPLETE) {

			if($threshold['limitReference'] === NULL) {
				$text = s("Le réel normal s'applique au-dessus du seuil de recettes, en moyenne sur trois ans, ou sur option demandée aux impôts.");
			} else if($threshold['eFinancialYear']->isGaec()) {
				$text = s("Le réel normal s'applique au-delà de {amount} de recettes par associé exploitant, en moyenne sur trois ans, ou sur option demandée aux impôts.", ['amount' => \util\TextUi::money($threshold['limitReference'], precision: 0)]);
			} else {
				$text = s("Le réel normal s'applique au-delà de {amount} de recettes en moyenne sur trois ans, ou sur option demandée aux impôts.", ['amount' => \util\TextUi::money($threshold['limitReference'], precision: 0)]);
			}

			// Une rangée de boutons se pose sans marge, comme en fin de carte : l'écart se met sur le paragraphe qui la suit
			$h .= '<p'.(str_ends_with($details, '</div>') ? ' class="mt-1"' : '').'>'.$text.'</p>';

		}

		return $h;

	}

	/** Le libellé d'un exercice de la moyenne, qu'il soit ou non dans le produit. */
	protected static function getExerciseLabel(array $exercise): string {
		return \financialYear\FinancialYearUi::getYear(new \financialYear\FinancialYear(['startDate' => $exercise['startDate'], 'endDate' => $exercise['endDate']]));
	}

	/**
	 * Le nombre d'associés d'un GAEC qui manque à la limite du groupement, commun à l'article 75, au micro-BA et au
	 * réel normal. Le geste qui le renseigne est une invitation à saisir, que `$withEntry` retire (R4).
	 */
	protected function getAssociatesMissing(array $threshold, bool $withEntry): string {

		if($threshold['associatesMissing'] === FALSE) {
			return '';
		}

		$h = '<p>'.s("Le nombre d'associés exploitants n'est pas renseigné sur l'exercice {year}. La limite du groupement en dépend.", ['year' => \financialYear\FinancialYearUi::getYear($threshold['eFinancialYear'])]).'</p>';

		if($withEntry and $threshold['eFinancialYear']->assertUpdate()) {
			$h .= '<div><a href="'.\structure\StructureUi::urlConnected('/financialYear/:update').'&id='.$threshold['eFinancialYear']['id'].'" class="btn btn-outline-primary btn-sm">'.s("Renseigner les associés").'</a></div>';
		}

		return $h;

	}

	/**
	 * Ce que la carte de la TVA dit sous ses rails, dans l'ordre de celle de l'article 75 dont elle lit les années :
	 * le détail des recettes taxées, ou l'absence de recette taxée, le rappel du photovoltaïque (B6-9), les années
	 * saisies, puis ce qui manque pour mesurer, dont les boutons ferment la carte.
	 */
	protected function getVat(array $threshold, bool $canWriteIncome, bool $withStamp): string {

		$h = '';

		if($threshold['isUntaxed']) {
			$h .= '<p class="util-annotation">'.s("Aucune recette de l'activité annexe n'est soumise à la TVA.").'</p>';
		} else if($threshold['annex'] !== []) {
			$h .= '<p class="util-annotation">'.self::getDetail($threshold).'</p>';
		}

		$h .= '<p class="util-annotation">'.s("Une installation photovoltaïque se juge sur les recettes de l'année précédente seule.").'</p>';

		$h .= $this->getEntries($threshold, $canWriteIncome);

		if($threshold['missing'] !== []) {
			$h .= $this->getMissing($threshold, $canWriteIncome, TRUE, $withStamp);
		}

		return $h;

	}

	/**
	 * Les années saisies et celles dont la saisie n'est plus lue, communes à l'article 75, à la TVA, au micro-BA et au
	 * réel simplifié. Une année saisie s'ouvre par son lien : « Modifier » quand elle est seule, l'année elle-même sinon.
	 */
	protected function getEntries(array $threshold, bool $canWriteIncome): string {

		$h = '';

		if($threshold['entered'] !== []) {

			if($canWriteIncome === FALSE) {
				$h .= $this->getNote(self::getEntered($threshold, self::getYears($threshold['entered'])));
			} else if(count($threshold['entered']) === 1) {
				$h .= '<p class="util-annotation">'.self::getEntered($threshold, $threshold['entered'][0]).' <a href="'.\financialYear\IncomeUi::url($threshold['entered'][0]).'">'.s("Modifier").'</a></p>';
			} else {
				$links = array_map(fn(int $year) => '<a href="'.\financialYear\IncomeUi::url($year).'">'.$year.'</a>', $threshold['entered']);
				$h .= '<p class="util-annotation">'.self::getEntered($threshold, self::getYears($links)).'</p>';
			}

		}

		foreach($threshold['replaced'] as $year => $cFinancialYear) {

			$labels = [];

			foreach($cFinancialYear as $eFinancialYear) {
				$labels[] = \financialYear\FinancialYearUi::getYear($eFinancialYear);
			}

			$values = ['year' => $year, 'labels' => self::getYears($labels)];

			$h .= $this->getNote(match($threshold['type']) {
				ThresholdLib::REAL_SIMPLIFIED => p("Le chiffre d'affaires de {year} vient de l'exercice {labels}, la saisie n'est plus lue.", "Le chiffre d'affaires de {year} vient des exercices {labels}, la saisie n'est plus lue.", count($labels), $values),
				default => p("Les recettes de {year} viennent de l'exercice {labels}, la saisie n'est plus lue.", "Les recettes de {year} viennent des exercices {labels}, la saisie n'est plus lue.", count($labels), $values),
			});

		}

		return $h;

	}

	/**
	 * L'invitation à saisir qui clôt une phrase de ce qui manque. Le micro-BA mesure une moyenne, comme le dit sa
	 * phrase des années sans exercice (`getMicroBaWithout()`), et ses autres phrases finissent de la même façon.
	 */
	private static function getEntry(array $threshold, int $years): string {

		return match($threshold['type']) {
			ThresholdLib::MICRO_BA => p("Saisissez les recettes de cette année pour calculer la moyenne.", "Saisissez les recettes de chaque année pour calculer la moyenne.", $years),
			ThresholdLib::REAL_SIMPLIFIED => p("Saisissez le chiffre d'affaires de cette année pour mesurer ce seuil.", "Saisissez le chiffre d'affaires de chaque année pour mesurer ce seuil.", $years),
			default => p("Saisissez les recettes de cette année pour mesurer ce seuil.", "Saisissez les recettes de chaque année pour mesurer ce seuil.", $years),
		};

	}

	private static function getEntered(array $threshold, string $years): string {

		return match($threshold['type']) {
			ThresholdLib::REAL_SIMPLIFIED => s("Le chiffre d'affaires de {years} a été saisi à la main.", ['years' => $years]),
			default => s("Les recettes de {years} ont été saisies à la main.", ['years' => $years]),
		};

	}

	/**
	 * Ce qui manque pour mesurer (B6-A15, B6-A16, B6-A25) : les années qu'aucun exercice ne touche, celles qu'un
	 * exercice ne couvre qu'en partie, puis les exercices qui ne rangent aucun compte, chacun en ordre
	 * chronologique, et les gestes ensuite, année par année.
	 * « Ranger les comptes » précède « Saisir {année} » quand l'exercice est ouvert, mêmes conditions que
	 * `canUpdateIncomeCategory` : un compte d'un exercice clos ne reçoit plus de catégorie.
	 *
	 * Les seuils du micro (6a) ne lisent pas la saisie : ils disent ce qui manque et proposent de ranger, sans
	 * inviter à saisir (`$withEntry`). Celui du micro-BA dit en une phrase les années sans exercice
	 * (`getMicroBaWithout()`).
	 *
	 * `$withStamp` clôt la rangée de boutons par le cachet de l'activité annexe, quand le seuil n'a pas de ligne où le poser
	 * (`getCard()`). Sans bouton, le cachet ne se pose pas.
	 */
	protected function getMissing(array $threshold, bool $canWriteIncome, bool $withEntry, bool $withStamp = FALSE): string {

		$yearsWithout = array_values(array_diff($threshold['missing'], array_keys($threshold['unranged']), $threshold['partial']));

		// L'invitation à saisir ne va qu'avec le bouton qui la suit, que le droit de saisir pose
		$withInvite = ($withEntry and $canWriteIncome);

		$h = '';

		if($threshold['type'] === ThresholdLib::MICRO_BA) {
			$h .= $this->getMicroBaWithout($threshold, $yearsWithout, $withEntry, $withInvite);
		} else if($yearsWithout !== []) {

			$text = $this->isCashReceipts ?
				s("Aucune année de {siteName} ne couvre {years}.", ['years' => self::getYears($yearsWithout)]) :
				s("Aucun exercice de {siteName} ne couvre {years}.", ['years' => self::getYears($yearsWithout)]);

			if($withInvite) {
				$text .= ' '.self::getEntry($threshold, count($yearsWithout));
			}

			$h .= '<p>'.$text.'</p>';

		}

		if($threshold['partial'] !== []) {

			$text = $this->isCashReceipts ?
				s("Une partie de {years} n'est couverte par aucune année de {siteName}.", ['years' => self::getYears($threshold['partial'])]) :
				s("Une partie de {years} n'est couverte par aucun exercice de {siteName}.", ['years' => self::getYears($threshold['partial'])]);

			if($withInvite) {
				$text .= ' '.self::getEntry($threshold, count($threshold['partial']));
			}

			$h .= '<p>'.$text.'</p>';

		}

		if($threshold['unranged'] !== []) {

			$cFinancialYearUnranged = new \Collection();

			foreach($threshold['unranged'] as $cFinancialYearOfYear) {
				foreach($cFinancialYearOfYear as $eFinancialYear) {
					$cFinancialYearUnranged[$eFinancialYear['id']] = $eFinancialYear;
				}
			}

			$labels = $cFinancialYearUnranged
				->sort(['startDate' => SORT_ASC])
				->makeArray(fn(\financialYear\FinancialYear $eFinancialYear) => \financialYear\FinancialYearUi::getYear($eFinancialYear));

			$text = p("L'exercice {financialYears} n'a aucun compte de l'activité annexe.", "Les exercices {financialYears} n'ont aucun compte de l'activité annexe.", count($labels), ['financialYears' => self::getYears($labels)]);

			if($withInvite) {
				$text .= ' '.self::getEntry($threshold, count($threshold['unranged']));
			}

			$h .= '<p>'.$text.'</p>';

		}

		if($canWriteIncome === FALSE) {
			return $h;
		}

		$buttons = '';

		// Un exercice décalé couvre deux années lues : son bouton ne se pose qu'une fois, sous la première
		$cFinancialYearRanged = new \Collection();

		foreach($threshold['missing'] as $year) {

			foreach($threshold['unranged'][$year] ?? new \Collection() as $eFinancialYear) {
				if(
					$eFinancialYear->acceptAdd()
					and $cFinancialYearRanged->offsetExists($eFinancialYear['id']) === FALSE
				) {
					$cFinancialYearRanged[$eFinancialYear['id']] = $eFinancialYear;
					$buttons .= '<a href="'.AncillaryResultUi::urlRange(\structure\Structure::getConnected(), $eFinancialYear).'" class="btn btn-outline-primary btn-sm">'.s("Choisir les comptes de {financialYear}", ['financialYear' => \financialYear\FinancialYearUi::getYear($eFinancialYear)]).'</a> ';
				}
			}

			// Le micro-BA pose le sien sur la ligne de l'année (`getMicroBaYears()`)
			if($withEntry and $threshold['type'] !== ThresholdLib::MICRO_BA) {
				$buttons .= '<a href="'.\financialYear\IncomeUi::url($year).'" class="btn btn-outline-primary btn-sm">'.s("Saisir {year}", ['year' => $year]).'</a> ';
			}

		}

		if($buttons !== '') {
			// Une rangée qui passe à la ligne garde entre ses gestes et le cachet le même écart dans les deux sens : le cachet
			// incliné et son halo déborderaient sinon sur le bouton du dessus
			$h .= '<div class="flex-buttons">'.$buttons.($withStamp ? \account\AncillaryUi::getBetaStamp(FALSE) : '').'</div>';
		}

		return $h;

	}

	/**
	 * Les années sans exercice du micro-BA, en une phrase, suivie sur la synthèse de l'invitation à saisir et dans le
	 * dossier, qui ne lit aucune saisie (R4), de la moyenne si l'exploitation a été créée l'année du premier exercice
	 * (R48). Cette moyenne se dit seule quand l'année qui manque n'est couverte qu'en partie.
	 */
	protected function getMicroBaWithout(array $threshold, array $yearsWithout, bool $withEntry, bool $withInvite): string {

		$conditional = '';

		if($withEntry === FALSE and $threshold['conditional'] !== NULL) {
			$conditional = s("Si l'exploitation a été créée en {year}, les années d'avant comptent pour zéro et la moyenne est de {amount}.", ['year' => $threshold['conditional']['yearFirst'], 'amount' => \util\TextUi::money($threshold['conditional']['average'], precision: 0)]);
		}

		if($yearsWithout === []) {
			return ($conditional === '') ? '' : '<p>'.$conditional.'</p>';
		}

		$years = array_map(strval(...), $yearsWithout);
		$yearsIn = (count($years) === 1) ? $years[0] : s("{list} et en {last}", ['list' => implode(', en ', array_slice($years, 0, -1)), 'last' => last($years)]);

		$text = $this->isCashReceipts ?
			s("Il manque une année de {siteName} en {years} pour calculer la moyenne.", ['years' => $yearsIn]) :
			s("Il manque un exercice de {siteName} en {years} pour calculer la moyenne.", ['years' => $yearsIn]);

		if($withInvite) {
			$text .= ' '.p("Saisissez les recettes de cette année pour la calculer.", "Saisissez les recettes de chaque année pour la calculer.", count($years));
		} else if($conditional !== '') {
			$text .= ' '.$conditional;
		}

		return '<p>'.$text.'</p>';

	}

	/**
	 * « 18 500 € de recettes de l'activité annexe en 2023, 22 000 € en 2024 et 25 717 € en 2025. », et pour la TVA
	 * « … de recettes de l'activité annexe soumises à la TVA en 2023, … » (B6-A33).
	 */
	protected static function getDetail(array $threshold): string {

		$parts = [];

		foreach($threshold['annex'] as $year => $amount) {

			$values = ['amount' => \util\TextUi::money($amount, precision: 0), 'year' => $year];

			if($parts === []) {
				$parts[] = match($threshold['type']) {
					ThresholdLib::ARTICLE_75 => $threshold['isCorporateTaxOnly']
						? s("{amount} de recettes commerciales en {year}", $values)
						: s("{amount} de recettes de l'activité annexe en {year}", $values),
					ThresholdLib::VAT => s("{amount} de recettes de l'activité annexe soumises à la TVA en {year}", $values),
				};
			} else {
				$parts[] = s("{amount} en {year}", $values);
			}

		}

		return self::getYears($parts).'.';

	}

	/** `$withStamp` pose le cachet de l'activité annexe au bout du libellé (`getCard()`). */
	protected function getLine(array $threshold, array $line, bool $withAlert = TRUE, bool $withStamp = FALSE): string {

		$label = self::getLineLabel($threshold, $line);
		$amount = \util\TextUi::money($line['amount'], precision: 0);
		$stamp = $withStamp ? \account\AncillaryUi::getBetaStamp() : '';

		if($line['limit'] === NULL) {
			return '<p class="mb-1"><b>'.$label.'</b>'.$stamp.'<br>'.s("{amount}, la limite reste <empty>à mesurer</empty>", ['amount' => $amount, 'empty' => '<span class="util-empty">']).'</p>';
		}

		$h = '<p class="mb-0"><b>'.$label.'</b>'.$stamp.'<br>'.s("{amount} sur {limit}", ['amount' => $amount, 'limit' => \util\TextUi::money($line['limit'], precision: 0)]).'</p>';
		$h .= '<div class="mb-1">'.$this->getRail($line['amount'], $line['limit'], $withAlert).'</div>';

		return $h;

	}

	/**
	 * Une plage de zéro au montant et un repère sur la limite. La limite tombe au milieu d'une case de la
	 * graduation, la dixième d'ordinaire ; quand le montant dépasse, elle recule d'autant de cases qu'il faut
	 * pour laisser voir le montant sur l'axe, sans jamais passer avant la deuxième.
	 */
	protected function getRail(float $amount, float $limit, bool $withAlert = TRUE): string {

		$isOver = ($amount > $limit);

		$cell = $isOver ? max(1, min(self::RAIL_CELL_LIMIT, (int)($limit / $amount * 0.95 * self::RAIL_CELLS - 0.5))) : self::RAIL_CELL_LIMIT;
		$position = ($cell + 0.5) / self::RAIL_CELLS;
		$axis = $limit / $position;

		// Une limite nulle ou négative, quand aucune recette agricole ne vient la porter, n'a pas d'échelle : un
		// montant au-dessus remplit le rail
		if($axis > 0) {
			$width = max(0.0, min($amount / $axis, 1.0));
		} else {
			$width = $isOver ? 1.0 : 0.0;
		}

		// Un montant nul n'a pas de plage : le pour cent qu'une plage garde au moins le dirait commencé
		$ranges = ($width > 0) ? [[0, $width]] : [];

		$marks = array_fill(0, self::RAIL_CELLS, '');
		$marks[$cell] = [\util\TextUi::money($limit, precision: 0), TRUE];

		// L'encre de la comptabilité, et l'avertissement sur la seule limite dépassée : pas de rouge, un seuil n'est pas
		// une erreur
		return \main\DesignUi::getRail(1, $ranges, marker: $position, graduation: \main\DesignUi::getGraduation($marks), color: ($isOver and $withAlert) ? 'warning' : 'accounting');

	}

	/** Au micro-BA, la carte de l'article 75 d'une société ne juge que l'impôt sur les sociétés, jamais un rattachement. */
	public static function getName(array $threshold): string {

		if($threshold['type'] === ThresholdLib::ARTICLE_75 and $threshold['isCorporateTaxOnly']) {
			return s("Impôt sur les sociétés");
		}

		return match($threshold['type']) {
			ThresholdLib::ARTICLE_75 => s("Rattachement au bénéfice agricole"),
			ThresholdLib::VAT => s("Une seule déclaration de TVA"),
			ThresholdLib::MICRO_BIC => s("Micro-BIC"),
			ThresholdLib::MICRO_BNC => s("Micro-BNC"),
			ThresholdLib::MICRO_ENTREPRISE => s("Micro-entreprise"),
			ThresholdLib::MICRO_BA => s("Micro-BA"),
			ThresholdLib::REAL_NORMAL => s("Réel normal"),
			ThresholdLib::REAL_SIMPLIFIED => s("Réel simplifié"),
		};

	}

	/** La phrase qui remplace la période au premier exercice, où rien ne se mesure (B6-A17, B6-A30). */
	protected static function getFirstExercise(array $threshold): string {

		if($threshold['type'] === ThresholdLib::ARTICLE_75 and $threshold['isCorporateTaxOnly']) {
			return s("Pour son premier exercice, la société reste hors de l'impôt sur les sociétés, quel que soit le montant de ses recettes commerciales annexes.");
		}

		return match($threshold['type']) {
			ThresholdLib::ARTICLE_75 => s("L'activité annexe se rattache au bénéfice agricole au premier exercice."),
			ThresholdLib::VAT => s("La première année de l'activité agricole, les recettes de l'activité annexe se rattachent au régime agricole de la TVA sur une estimation, qui n'est pas remise en cause."),
		};

	}

	protected static function getBadge(string $state, bool $isAlert = TRUE): string {

		$label = self::getStateLabel($state);

		return match($state) {
			ThresholdLib::UNDER => '<span class="badge badge-success badge-dot">'.$label.'</span>',
			ThresholdLib::OVER => $isAlert
				? '<span class="badge badge-warning badge-dot">'.$label.'</span>'
				: '<span class="badge badge-outline badge-neutral badge-dot">'.$label.'</span>',
			ThresholdLib::INCOMPLETE => '<span class="badge badge-outline badge-neutral badge-dot">'.$label.'</span>',
		};

	}

	/** L'état d'un seuil, que la carte porte dans sa marque et le PDF du dossier à côté de son intertitre. */
	protected static function getStateLabel(string $state): string {

		return match($state) {
			ThresholdLib::UNDER => s("Sous les limites"),
			ThresholdLib::OVER => s("Au-dessus"),
			ThresholdLib::INCOMPLETE => s("Incomplet"),
		};

	}

	/**
	 * La période du réel normal, que la carte de la liasse dit au-dessus de sa mesure (`getRealNormalMeasure()`). La
	 * moyenne porte toujours sur trois ans, même quand moins de trois exercices la nourrissent : le texte de la carte
	 * nomme ceux qu'elle lit.
	 */
	protected static function getPeriod(): string {
		return s("Moyenne HT sur trois ans des recettes agricoles");
	}

	/**
	 * Ce que la carte mesure et ce qui arrive au-delà, en nommant ses années, à la place de sa période (R6). Les
	 * textes ont été relus contre les articles qu'ils citent le 22/10/2026. La phrase « Au-delà… »
	 * ne s'écrit que sur une carte sans conséquence : au-dessus, celle-ci dit déjà ce qui arrive, avec ses montants.
	 */
	protected static function getText(array $threshold): string {

		$isUnder = ($threshold['consequence'] === NULL);

		return match($threshold['type']) {
			ThresholdLib::REAL_NORMAL => self::getRealNormalText($threshold),
			ThresholdLib::REAL_SIMPLIFIED => self::getRealSimplifiedText($threshold, $isUnder),
			ThresholdLib::MICRO_BA => self::getMicroBaText($threshold),
			ThresholdLib::ARTICLE_75 => self::getArticle75Text($threshold, $isUnder),
			ThresholdLib::VAT => self::getVatText($threshold, $isUnder),
			ThresholdLib::MICRO_BIC, ThresholdLib::MICRO_BNC => self::getMicroText($threshold, $isUnder),
		};

	}

	/**
	 * La limite qu'applique la carte, celle du groupement pour un GAEC. Tant qu'elle ne se calcule pas, la loi
	 * l'énonce par associé exploitant, et un barème non publié ne se remplace par aucun autre.
	 */
	protected static function getRealNormalText(array $threshold): string {

		$limit = ($threshold['lines'] === []) ? NULL : $threshold['lines'][0]['limit'];

		if($limit !== NULL) {
			$h = s("Au-delà de {limit} de recettes hors taxes en moyenne sur trois années consécutives, l'exploitation passe au réel normal à partir du premier exercice qui suit ces trois années (article 69 du CGI).", ['limit' => \util\TextUi::money($limit, precision: 0)]);
		} else if($threshold['limitReference'] === NULL) {
			$h = s("Au-delà d'un seuil de recettes hors taxes en moyenne sur trois années consécutives, l'exploitation passe au réel normal à partir du premier exercice qui suit ces trois années (article 69 du CGI).");
		} else if($threshold['eFinancialYear']->isGaec()) {
			$h = s("Au-delà de {limit} de recettes hors taxes par associé exploitant en moyenne sur trois années consécutives, l'exploitation passe au réel normal à partir du premier exercice qui suit ces trois années (article 69 du CGI).", ['limit' => \util\TextUi::money($threshold['limitReference'], precision: 0)]);
		} else {
			$h = s("Au-delà de {limit} de recettes hors taxes en moyenne sur trois années consécutives, l'exploitation passe au réel normal à partir du premier exercice qui suit ces trois années (article 69 du CGI).", ['limit' => \util\TextUi::money($threshold['limitReference'], precision: 0)]);
		}

		$years = array_values(array_unique(array_map(fn(array $exercise) => substr($exercise['endDate'], 0, 4), $threshold['exercises'])));

		$h .= ' '.p("On mesure les recettes agricoles acquises, encaissées ou non, de l'exercice clos en {years}.", "On mesure les recettes agricoles acquises, encaissées ou non, des exercices clos en {years}.", count($threshold['exercises']), ['years' => self::getYears($years)]);

		// Un exercice décalé se nomme par sa date de clôture : l'année seule ne dirait pas laquelle des deux il couvre
		$count = count($threshold['endDatesWithout']);

		if($count > 0 and $threshold['isCivilWithout']) {
			$h .= ' '.p("L'année {list}, avant le début de l'activité, compte pour zéro dans la moyenne.", "Les années {list}, avant le début de l'activité, comptent pour zéro dans la moyenne.", $count, ['list' => self::getYears(array_map(fn(string $date) => substr($date, 0, 4), $threshold['endDatesWithout']))]);
		} else if($count > 0) {
			// Au plus deux périodes manquent, puisqu'au moins un exercice de la fenêtre existe
			$dates = array_map(fn(string $date) => \util\DateUi::numeric($date, \util\DateUi::DATE), $threshold['endDatesWithout']);
			$h .= ' '.p("La période de douze mois close le {first}, avant le début de l'activité, compte pour zéro dans la moyenne.", "Les périodes de douze mois closes le {first} et le {last}, avant le début de l'activité, comptent pour zéro dans la moyenne.", $count, ['first' => $dates[0], 'last' => last($dates)]);
		}

		return $h;

	}

	/**
	 * Le seuil de l'activité principale de N-1 (article 302 septies A bis du CGI, IV). Au réel normal, la phrase dit
	 * que le régime se choisit sous le seuil ; au réel simplifié, la tolérance de la première année au-dessus.
	 */
	protected static function getRealSimplifiedText(array $threshold, bool $isUnder): string {

		$kind = array_key_first($threshold['limitsNamed']);
		$values = ($kind === NULL) ? [] : ['limit' => \util\TextUi::money($threshold['limitsNamed'][$kind], precision: 0)];

		if($threshold['isRealNormal']) {

			return match($kind) {
				NULL => s("Une société à l'impôt sur les sociétés relève du réel simplifié tant que son chiffre d'affaires hors taxes de l'année civile précédente ne dépasse pas le seuil de son activité principale, sauf si elle choisit le réel normal (article 302 septies A bis du CGI)."),
				ThresholdLib::SALES => s("Une société à l'impôt sur les sociétés relève du réel simplifié tant que son chiffre d'affaires hors taxes de l'année civile précédente ne dépasse pas {limit}, le seuil des ventes de biens, sauf si elle choisit le réel normal (article 302 septies A bis du CGI).", $values),
				ThresholdLib::SERVICES => s("Une société à l'impôt sur les sociétés relève du réel simplifié tant que son chiffre d'affaires hors taxes de l'année civile précédente ne dépasse pas {limit}, le seuil des services, sauf si elle choisit le réel normal (article 302 septies A bis du CGI).", $values),
			};

		}

		$h = match($kind) {
			NULL => s("La société reste au réel simplifié tant que son chiffre d'affaires hors taxes de l'année civile précédente ne dépasse pas le seuil de son activité principale (article 302 septies A bis du CGI)."),
			ThresholdLib::SALES => s("La société reste au réel simplifié tant que son chiffre d'affaires hors taxes de l'année civile précédente ne dépasse pas {limit}, le seuil des ventes de biens (article 302 septies A bis du CGI).", $values),
			ThresholdLib::SERVICES => s("La société reste au réel simplifié tant que son chiffre d'affaires hors taxes de l'année civile précédente ne dépasse pas {limit}, le seuil des services (article 302 septies A bis du CGI).", $values),
		};

		if($isUnder) {
			$h .= ' '.s("Après deux années consécutives au-dessus, elle passe au réel normal l'année suivante.");
		}

		return $h;

	}

	protected static function getMicroBaText(array $threshold): string {

		if($threshold['limit'] === NULL) {
			$h = s("Au-delà d'un seuil de recettes hors taxes en moyenne sur trois années civiles consécutives, l'exploitant passe au réel l'année qui suit ces trois années (article 69 du CGI).");
		} else {
			$h = s("Au-delà de {limit} de recettes hors taxes en moyenne sur trois années civiles consécutives, l'exploitant passe au réel l'année qui suit ces trois années (article 69 du CGI).", ['limit' => \util\TextUi::money($threshold['limit'], precision: 0)]);
		}

		return $h.' '.s("On mesure les recettes encaissées chaque année civile.");

	}

	/**
	 * Une entreprise individuelle, une société au réel, puis une société au micro-BA, que le seuil ne juge que pour
	 * l'impôt sur les sociétés (article 206 du CGI, 2). Les trois premières années de l'activité agricole, une seule
	 * année se lit. Sous les limites, une société sans recette commerciale reste à l'impôt sur le revenu
	 * (BOI-BA-CHAMP-10-40 § 470).
	 */
	protected static function getArticle75Text(array $threshold, bool $isUnder): string {

		$values = [
			'limit' => self::getAncillaryLimit($threshold, ThresholdLib::ARTICLE_75_CEILING, $threshold['eFinancialYear']->isGaec()),
			'year' => $threshold['years'][0],
			'first' => $threshold['years'][0],
			'last' => last($threshold['years']),
		];

		if($threshold['isCorporateTaxOnly']) {

			$h = s("Au micro-BA, les recettes de l'activité annexe se déclarent toujours à part, au réel, en bénéfices industriels et commerciaux ou non commerciaux.").' ';

			$h .= $threshold['isFirstYears']
				? s("La société reste hors de l'impôt sur les sociétés tant que le montant de ses recettes commerciales annexes de {year}, taxes comprises, ne dépasse ni la moitié des recettes agricoles ni {limit} (article 206 du CGI).", $values)
				: s("La société reste hors de l'impôt sur les sociétés tant que la moyenne de ses recettes commerciales annexes de {first} à {last}, taxes comprises, ne dépasse ni la moitié des recettes agricoles ni {limit} (article 206 du CGI).", $values);

		} else if($threshold['eFinancialYear']->isIndividual()) {

			$h = $threshold['isFirstYears']
				? s("Au réel, les recettes de l'activité annexe peuvent rester dans le bénéfice agricole tant que leur montant de {year}, taxes comprises, ne dépasse ni la moitié des recettes agricoles ni {limit} (article 75 du CGI).", $values)
				: s("Au réel, les recettes de l'activité annexe peuvent rester dans le bénéfice agricole tant que leur moyenne de {first} à {last}, taxes comprises, ne dépasse ni la moitié des recettes agricoles ni {limit} (article 75 du CGI).", $values);

		} else {

			$h = $threshold['isFirstYears']
				? s("Au réel, la société peut garder les recettes de son activité annexe dans le bénéfice agricole tant que leur montant de {year}, taxes comprises, ne dépasse ni la moitié des recettes agricoles ni {limit} (article 75 du CGI et article 206 du CGI).", $values)
				: s("Au réel, la société peut garder les recettes de son activité annexe dans le bénéfice agricole tant que leur moyenne de {first} à {last}, taxes comprises, ne dépasse ni la moitié des recettes agricoles ni {limit} (article 75 du CGI et article 206 du CGI).", $values);

		}

		if($threshold['isFirstYears']) {
			$h .= ' '.s("Les trois premières années de l'activité agricole, seule l'année qui précède compte.");
		}

		if($isUnder) {

			if($threshold['isCorporateTaxOnly']) {
				$h .= ' '.s("Au-delà, elle devient passible de l'impôt sur les sociétés pour l'ensemble de son bénéfice, à compter du premier jour de l'exercice.");
			} else if($threshold['eFinancialYear']->isIndividual()) {
				$h .= ' '.s("Au-delà, elles sont imposées à part, en bénéfices industriels et commerciaux ou en bénéfices non commerciaux.");
			} else if($threshold['hasCommercial']) {
				$h .= ' '.s("Au-delà, la société devient passible de l'impôt sur les sociétés pour l'ensemble de son bénéfice, à compter du premier jour de l'exercice.");
			} else {
				$h .= ' '.s("Au-delà, la société reste à l'impôt sur le revenu et dépose deux déclarations, l'une en bénéfices agricoles, l'autre en bénéfices non commerciaux.");
			}

		}

		return $h;

	}

	/** Le plafond de la TVA se juge au niveau du groupement, sans multiplication par le nombre d'associés (B6-A29). */
	protected static function getVatText(array $threshold, bool $isUnder): string {

		$values = [
			'limit' => self::getAncillaryLimit($threshold, ThresholdLib::VAT_CEILING, FALSE),
			'year' => $threshold['years'][0],
			'first' => $threshold['years'][0],
			'last' => last($threshold['years']),
			'judged' => $threshold['year'],
		];

		if($threshold['isFirstYears']) {
			$h = s("Les recettes de l'activité annexe soumises à la TVA peuvent rester dans la déclaration de TVA agricole tant que leur montant de {year}, taxes comprises, ne dépasse ni {limit} ni la moitié des recettes agricoles (article 298 bis du CGI).", $values);
			$h .= ' '.s("Les trois premières années de l'activité agricole, seule l'année qui précède compte.");
		} else {
			$h = s("Les recettes de l'activité annexe soumises à la TVA peuvent rester dans la déclaration de TVA agricole tant que leur moyenne de {first} à {last}, taxes comprises, ne dépasse ni {limit} ni la moitié des recettes agricoles (article 298 bis du CGI).", $values);
		}

		if($isUnder) {
			$h .= ' '.s("Au-delà, elles relèvent du régime général de TVA pour {judged}, sur une déclaration à part.", $values);
		}

		return $h;

	}

	/**
	 * Le plafond que mesure la carte de l'article 75 ou de la TVA. Tant qu'il ne se calcule pas, celui de la loi, par
	 * associé exploitant pour un GAEC à l'article 75.
	 */
	protected static function getAncillaryLimit(array $threshold, int $ceiling, bool $isPerAssociate): string {

		foreach($threshold['lines'] as $line) {
			if($line['kind'] !== ThresholdLib::HALF and $line['limit'] !== NULL) {
				return \util\TextUi::money($line['limit'], precision: 0);
			}
		}

		return $isPerAssociate
			? s("{amount} par associé exploitant", ['amount' => \util\TextUi::money($ceiling, precision: 0)])
			: \util\TextUi::money($ceiling, precision: 0);

	}

	/**
	 * Le micro-BIC nomme la limite qu'il juge quand il n'y en a qu'une (`limitsNamed`), et sinon parle des seuils du
	 * régime : une activité qui mêle plusieurs catégories doit tenir sous chacune (article 50-0 du CGI, 1).
	 */
	protected static function getMicroText(array $threshold, bool $isUnder): string {

		[$yearPrevious, $yearBefore] = $threshold['years'];

		$values = ['previous' => $yearPrevious, 'before' => $yearBefore, 'year' => $threshold['year']];

		if(count($threshold['limitsNamed']) === 1) {
			$values['limit'] = \util\TextUi::money(first($threshold['limitsNamed']), precision: 0);
			$kind = array_key_first($threshold['limitsNamed']);
		} else {
			$kind = NULL;
		}

		if($threshold['type'] === ThresholdLib::MICRO_BNC and $threshold['isMixed']) {

			$h = ($kind === NULL)
				? s("L'activité annexe reste au régime micro tant que ses recettes commerciales et non commerciales, ensemble, ne dépassent pas le seuil du micro-BNC en {previous} ou en {before} (article 96 B du CGI).", $values)
				: s("L'activité annexe reste au régime micro tant que ses recettes commerciales et non commerciales, ensemble, ne dépassent pas {limit} en {previous} ou en {before}, au seuil des revenus {year} (article 96 B du CGI).", $values);

			$h .= ' '.s("Ce total suppose que les deux activités forment une seule entreprise, sans clientèle, locaux ni organisation distincts.");

		} else if($threshold['type'] === ThresholdLib::MICRO_BNC) {

			$h = ($kind === NULL)
				? s("L'activité reste au régime micro tant que son chiffre d'affaires hors taxes ne dépasse pas le seuil du micro-BNC en {previous} ou en {before} (article 102 ter du CGI).", $values)
				: s("L'activité reste au régime micro tant que son chiffre d'affaires hors taxes ne dépasse pas {limit} en {previous} ou en {before}, au seuil des revenus {year} (article 102 ter du CGI).", $values);

		} else {

			$h = match($kind) {
				NULL => s("L'activité reste au régime micro tant que son chiffre d'affaires hors taxes ne dépasse pas les seuils du micro-BIC en {previous} ou en {before} (article 50-0 du CGI).", $values),
				ThresholdLib::GLOBAL => s("L'activité reste au régime micro tant que son chiffre d'affaires hors taxes de ventes et services ne dépasse pas {limit} en {previous} ou en {before}, aux seuils des revenus {year} (article 50-0 du CGI).", $values),
				\account\Account::COMMERCIAL_SERVICES => s("L'activité reste au régime micro tant que son chiffre d'affaires hors taxes de services, de meublé classé et de chambres d'hôtes ne dépasse pas {limit} en {previous} ou en {before}, aux seuils des revenus {year} (article 50-0 du CGI).", $values),
				\account\Account::COMMERCIAL_FURNISHED => s("L'activité reste au régime micro tant que son chiffre d'affaires hors taxes de meublé de tourisme non classé ne dépasse pas {limit} en {previous} ou en {before}, aux seuils des revenus {year} (article 50-0 du CGI).", $values),
			};

		}

		if($isUnder) {
			$h .= ' '.s("Après deux années consécutives au-dessus, elle passe au réel l'année suivante.");
		}

		return $h;

	}

	protected static function getLineLabel(array $threshold, array $line): string {

		$type = $threshold['type'];

		if($type === ThresholdLib::MICRO_BA) {

			return match($line['kind']) {
				ThresholdLib::CEILING => s("Seuil des revenus {year}", ['year' => $threshold['year']]),
				ThresholdLib::GROUP => s("Seuil du groupement"),
			};

		}

		if($type === ThresholdLib::REAL_NORMAL) {

			return match($line['kind']) {
				ThresholdLib::CEILING => s("Seuil du réel normal"),
				ThresholdLib::GROUP => s("Seuil du groupement"),
			};

		}

		if($type === ThresholdLib::ARTICLE_75 or $type === ThresholdLib::VAT) {

			return match($line['kind']) {
				ThresholdLib::CEILING => s("Plafond"),
				ThresholdLib::GROUP => s("Seuil du groupement"),
				ThresholdLib::HALF => s("Moitié des recettes agricoles"),
			};

		}

		if($type === ThresholdLib::MICRO_BNC) {
			return $threshold['isMixed'] ? s("Commerciales et non commerciales, {year}", ['year' => $line['year']]) : (string)$line['year'];
		}

		if($type === ThresholdLib::REAL_SIMPLIFIED) {
			return s("Chiffre d'affaires {year}", ['year' => $line['year']]);
		}

		return match($line['kind']) {
			ThresholdLib::GLOBAL => s("Ventes et services, {year}", ['year' => $line['year']]),
			\account\Account::COMMERCIAL_SERVICES => s("Services, meublé classé et chambres d'hôtes, {year}", ['year' => $line['year']]),
			\account\Account::COMMERCIAL_FURNISHED => s("Meublé de tourisme non classé, {year}", ['year' => $line['year']]),
		};

	}

	protected static function getConsequence(array $threshold): string {

		if($threshold['type'] === ThresholdLib::ARTICLE_75) {

			return match($threshold['consequence']) {
				ThresholdLib::CONSEQUENCE_DETACHED => s("Avec ces montants, l'activité annexe ne se rattacherait plus au bénéfice agricole sur l'exercice {year}, et se déclarerait dans sa propre catégorie.", ['year' => $threshold['year']]),
				ThresholdLib::CONSEQUENCE_CORPORATE_TAX => s("Avec ces montants, la société relèverait de l'impôt sur les sociétés pour l'ensemble de son bénéfice dès le premier jour de l'exercice {year}, et devrait produire un bilan d'ouverture dans les soixante jours.", ['year' => $threshold['year']]),
				ThresholdLib::CONSEQUENCE_SEPARATE => s("Avec ces montants, la société déclarerait l'activité annexe à part, sans relever de l'impôt sur les sociétés."),
			};

		}

		if($threshold['type'] === ThresholdLib::VAT) {
			return s("Avec ces montants, les recettes de l'activité annexe relèveraient du régime général de la TVA pour {year}, sur une déclaration à part que {siteName} ne tient pas.", ['year' => $threshold['year']]);
		}

		if($threshold['type'] === ThresholdLib::MICRO_BA) {
			return s("Avec ces montants, la structure relèverait d'un régime réel dès les revenus {year}.", ['year' => $threshold['year']]);
		}

		if($threshold['type'] === ThresholdLib::REAL_NORMAL) {
			return s("Avec ces montants, la structure relèverait du réel normal dès l'exercice {financialYear}, avec une liasse que {siteName} ne produit pas.", ['financialYear' => \financialYear\FinancialYearUi::getYear($threshold['eFinancialYear'])]);
		}

		if($threshold['type'] === ThresholdLib::REAL_SIMPLIFIED) {

			$values = ['financialYear' => \financialYear\FinancialYearUi::getYear($threshold['eFinancialYear']), 'year' => $threshold['year'], 'next' => $threshold['year'] + 1];

			return match($threshold['consequence']) {
				ThresholdLib::CONSEQUENCE_NEXT => s("La société reste au réel simplifié sur l'exercice {financialYear}, la première année au-dessus ne changeant pas le régime sauf en cas de changement d'activité. Si {year} dépasse aussi la limite, elle relèverait du réel normal sur l'exercice clos en {next}.", $values),
				ThresholdLib::CONSEQUENCE_NOW => s("Avec ces montants, la société relèverait du réel normal dès l'exercice {financialYear}, avec une liasse 2050 que {siteName} ne produit pas.", $values),
				ThresholdLib::CONSEQUENCE_REAL_SIMPLIFIED => s("Avec ces montants, la société relèverait du réel simplifié sur l'exercice {financialYear}, sauf si elle a choisi le réel normal.", $values),
			};

		}

		$values = [
			'micro' => match($threshold['type']) {
				ThresholdLib::MICRO_BIC => s("micro-BIC"),
				ThresholdLib::MICRO_BNC => s("micro-BNC"),
			},
			'year' => $threshold['year'],
			'next' => $threshold['year'] + 1,
		];

		// La masse d'une annexe mixte franchie fait passer les deux parts au réel (article 96 B du CGI)
		if($threshold['type'] === ThresholdLib::MICRO_BNC and $threshold['isMixed']) {

			return match($threshold['consequence']) {
				ThresholdLib::CONSEQUENCE_NEXT => s("Si {year} dépasse aussi la limite, l'activité annexe sortirait du micro-BNC et du micro-BIC pour les revenus {next}.", $values),
				ThresholdLib::CONSEQUENCE_NOW => s("Avec ces montants, l'activité annexe ne relèverait plus ni du micro-BNC ni du micro-BIC pour les revenus {year}.", $values),
			};

		}

		return match($threshold['consequence']) {
			ThresholdLib::CONSEQUENCE_NEXT => match($threshold['overKind']) {
				NULL => s("Si {year} dépasse aussi la limite, l'activité annexe sortirait du {micro} pour les revenus {next}.", $values),
				\account\Account::COMMERCIAL_SERVICES => s("Si {year} dépasse aussi la limite des services, du meublé classé et des chambres d'hôtes, l'activité annexe sortirait du {micro} pour les revenus {next}.", $values),
				\account\Account::COMMERCIAL_FURNISHED => s("Si {year} dépasse aussi la limite du meublé de tourisme non classé, l'activité annexe sortirait du {micro} pour les revenus {next}.", $values),
			},
			ThresholdLib::CONSEQUENCE_NOW => s("Avec ces montants, l'activité annexe ne relèverait plus du {micro} pour les revenus {year}.", $values),
		};

	}

	protected static function getYears(array $years): string {

		$years = array_map(strval(...), $years);

		if(count($years) === 1) {
			return $years[0];
		}

		return s("{list} et {last}", ['list' => implode(', ', array_slice($years, 0, -1)), 'last' => last($years)]);

	}

}
?>
