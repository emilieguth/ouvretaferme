<?php
namespace journal;

class JournalUi {

	public function __construct() {
		\Asset::css('journal', 'journal.css');
		\Asset::css('company', 'company.css');
		\Asset::js('journal', 'operation.js');
		\Asset::js('journal', 'amount.js');
	}

	/**
	 * Le livre journal n'a pas de flèche, sauf ouvert depuis la fiche d'un justificatif, `$eProofOrigin`, où elle ramène.
	 */
	public function getJournalTitle(\structure\Structure $eStructure, ?string $journalCode, bool $create, string $search, string $tools = '', \proof\Proof $eProofOrigin = new \proof\Proof()): string {

		return \main\DesignUi::getPageHeader(
			$eStructure['eFinancialYear']->isCashReceipts() ? s("Recettes et dépenses") : s("Le livre journal"),
			context: \structure\StructureUi::getSelectedFinancialYear($eStructure),
			back: $eProofOrigin->notEmpty() ? \proof\ProofUi::urlOrigin($eProofOrigin) : '',
			tools: $tools,
			create: $create ? \main\DesignUi::getCreateButton($this->getCreateUrl($journalCode), self::getCreateLabel($eStructure['eFinancialYear'])) : '',
			search: $search
		);

	}

	public static function getCreateLabel(\financialYear\FinancialYear $eFinancialYear): string {
		return $eFinancialYear->isCashReceipts() ? s("Ajouter une écriture") : s("Enregistrer une écriture");
	}

	public function getEmpty(\financialYear\FinancialYear $eFinancialYear, ?string $journalCode, bool $canCreate): string {

		$buttons = '';

		if($canCreate) {
			$buttons .= '<a href="'.$this->getCreateUrl($journalCode).'" class="btn btn-primary">'.self::getCreateLabel($eFinancialYear).'</a>';
		}

		return \main\DesignUi::getBlockEmpty(
			$this->getEmptyText($eFinancialYear, $journalCode),
			buttons: $buttons
		);

	}

	private function getEmptyText(\financialYear\FinancialYear $eFinancialYear, ?string $journalCode): string {

		if($journalCode !== NULL) {
			return s("Il n'y a aucune écriture comptable dans ce journal");
		} else if($eFinancialYear->isCashReceipts()) {
			return s("Il n'y a encore aucune recette ni dépense cette année");
		} else {
			return s("Il n'y a aucune écriture comptable sur cet exercice");
		}

	}

	/**
	 * Le geste de l'en-tête, répété sous la liste pour qui l'a parcourue jusqu'en bas, avec sa couleur et son
	 * icône.
	 */
	public function getCreateAtEnd(\financialYear\FinancialYear $eFinancialYear, ?string $journalCode): string {

		return '<div class="flex-buttons mb-1">'.
			\main\DesignUi::getCreateButton($this->getCreateUrl($journalCode), self::getCreateLabel($eFinancialYear)).
		'</div>';

	}

	public function getNoResult(): string {

		return \main\DesignUi::getBlockEmpty(s("Aucune écriture comptable ne correspond à votre recherche"));

	}

	private function getCreateUrl(?string $journalCode): string {

		$url = \structure\StructureUi::urlConnected('/journal/operation:create');

		if($journalCode !== NULL) {
			$url .= '&journalCode='.urlencode($journalCode);
		}

		return $url;

	}

	/**
	 * Au livre des recettes, aucun journal n'a d'onglet (`CashReceiptsBookLib` range une écriture par son
	 * compte) : le lien ramènerait à l'onglet Général sans rien filtrer.
	 */
	private function getJournalLink(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, JournalCode $eJournalCode): ?string {

		if($eFinancialYear->isCashReceipts()) {
			return NULL;
		}

		return \structure\StructureUi::urlJournal($eStructure).'/livre-journal?journalCode='.$eJournalCode['id'];

	}

	public function getBaseUrl(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): string {
		return \structure\StructureUi::urlJournal($eStructure, $eFinancialYear).'/livre-journal?';
	}
	/**
	 * Les familles de critères de la recherche, dans l'ordre où le déroulant les présente.
	 *
	 * La clé est le paramètre de requête, à une exception près : `hasDocument` et `document`
	 * partagent la famille de la pièce comptable, parce que « sans pièce » et « la pièce contient
	 * X » ne peuvent pas être vrais ensemble. Poser l'un efface donc l'autre.
	 */
	public static function getOmniboxGroups(): array {

		return [
			'accountLabel' => s("Compte"),
			'thirdParty' => s("Tiers"),
			'description' => s("Libellé"),
			'document' => s("Pièce comptable"),
			'hasDocument' => s("Pièce comptable"),
			'withoutProof' => s("Justificatif"),
			'amount' => s("Montant"),
			'period' => s("Période"),
			'periodStart' => s("Début"),
			'periodEnd' => s("Fin"),
			'type' => s("Type"),
			'paymentMethod' => s("Règlement"),
			'cashflowFilter' => s("Opération bancaire"),
			'needsAsset' => s("Immobilisation"),
			'unbalanced' => s("État"),
			'vatRate' => s("TVA"),
			'rate' => s("TVA"),
			'hash' => s("Groupe d'écritures"),
			'cashflow' => s("Opération bancaire"),
		];

	}

	public static function getOmniboxCriteria(): array {
		return ['accountLabel', 'thirdParty', 'description', 'document', 'hasDocument', 'withoutProof', 'amount', 'periodStart', 'periodEnd', 'type', 'paymentMethod', 'cashflowFilter', 'needsAsset', 'unbalanced', 'vatRate', 'rate', 'hash', 'cashflow'];
	}

	/**
	 * Une liste et non « tout le reste de la requête » : `$_GET` porte aussi les segments du chemin
	 * décodés par le routage et l'origine que le routeur pose. `page` en est absent, un filtre
	 * changeant le nombre de lignes.
	 */
	public static function getOmniboxContext(): array {
		return ['journalCode', 'code', 'sort', 'financialYearReset', 'date', 'margin'];
	}

	/**
	 * La requête découpée en ce que l'omnibox affiche en jetons et ce qu'elle traverse.
	 *
	 * Statique parce que la page l'appelle : construire une JournalUi y poserait les scripts du
	 * package avant ceux du cadriciel, et operation.js s'exécuterait sans delegateEventListener().
	 *
	 * ⚠️ **Les valeurs sont normalisées comme la page les interprète, et non recopiées.** La page lit
	 * la requête pour son compte, l'omnibox pour le sien, et sans cela les deux lectures divergent :
	 * `?hasDocument=7` filtrait « sans pièce » en affichant « 7 ».
	 *
	 * Les valeurs non scalaires sont écartées : le contexte voyage en corps de requête vers la
	 * source de suggestions, qui ne sait poser qu'une chaîne par clé.
	 */
	public static function readOmniboxQuery(array $input): array {

		$input = array_filter($input, fn($value) => is_scalar($value));

		$context = array_intersect_key($input, array_flip(self::getOmniboxContext()));

		// L'exercice voyage dans le chemin, que getBaseUrl() reconstruit : le répéter en paramètre
		// n'apprendrait rien. Sa seule valeur qui dise quelque chose est zéro, qui demande à voir
		// tous les exercices à la fois et n'a pas de chemin à elle.
		if(($input['financialYear'] ?? NULL) === '0') {
			$context['financialYear'] = '0';
		}

		$filters = [];

		foreach(array_intersect_key($input, array_flip(self::getOmniboxCriteria())) as $criterion => $value) {

			$value = self::readOmniboxCriterion($criterion, (string)$value);

			if($value !== NULL) {
				$filters[$criterion] = $value;
			}

		}

		return [$context, $filters];

	}

	/**
	 * La valeur d'un critère telle que la recherche l'appliquera, ou NULL si elle ne l'appliquera pas.
	 *
	 * Chaque cas répond à une lecture précise de `page/operations.p.php`. Les trois critères qui
	 * désignent un élément ne sont pas tranchés ici : c'est getOmnibox() qui les écarte, lui seul
	 * ayant les éléments sous la main.
	 */
	private static function readOmniboxCriterion(string $criterion, string $value): ?string {

		if(trim($value) === '') {
			return NULL;
		}

		return match($criterion) {

			'hasDocument', 'cashflowFilter' => ((int)$value === 1) ? '1' : '0',
			'needsAsset' => ((int)$value === 1) ? '1' : '0',
			'unbalanced', 'withoutProof', 'vatRate' => ((bool)$value === TRUE) ? '1' : NULL,

			// Gardée telle quelle même hors de l'enum : la recherche l'appliquera quand même, et un
			// filtre sans jeton laisse l'écran vide sans dire pourquoi ni offrir de quoi l'annuler.
			'type' => $value,

			'amount' => is_numeric($value) ? (string)abs((float)$value) : NULL,

			// La forme des clés de getOmniboxChoices(), pour que « 20.00 » rende le jeton « 20 % »
			'rate' => is_numeric($value) ? (string)(float)$value : NULL,

			'periodStart', 'periodEnd' => self::readOmniboxDate($value) ?? (
				(preg_match('#^\d{4}-\d{2}-\d{2}$#', $value) === 1 and checkdate((int)mb_substr($value, 5, 2), (int)mb_substr($value, 8, 2), (int)mb_substr($value, 0, 4))) ? $value : NULL
			),

			'thirdParty', 'paymentMethod', 'cashflow' => ctype_digit($value) ? $value : NULL,

			default => $value,

		};

	}

	/**
	 * L'adresse de la page avec un critère posé ou retiré.
	 *
	 * Seul NULL est jeté, jamais la chaîne vide : `financialYearReset` est émis **nu** par le cahier de
	 * caisse et la facturation électronique (`cash/ui/Cash.u.php`, `invoicing/ui/Invoicing.u.php`), et
	 * c'est sa présence, pas sa valeur, qui demande à voir tous les exercices. Le jeter renvoyait sur
	 * le seul exercice courant, où le groupe d'écritures qu'on regardait n'est pas. Les critères, eux,
	 * sont déjà débarrassés de leurs valeurs vides par readOmniboxQuery().
	 */
	public static function getOmniboxUrl(string $base, array $context, array $filters, array $changes): string {

		$query = array_filter($changes + $filters + $context, fn($value) => $value !== NULL);

		return $base.http_build_query($query);

	}

	public function getOmnibox(
		\structure\Structure $eStructure,
		\financialYear\FinancialYear $eFinancialYear,
		array $context,
		array $filters,
		\thirdParty\ThirdParty $eThirdParty,
		\bank\Cashflow $eCashflow,
		\Collection $cPaymentMethod,
		int $count,
		array $criteriaExcluded = [],
	): string {

		$base = $this->getBaseUrl($eStructure, $eFinancialYear);
		$groups = self::getOmniboxGroups();

		// Un critère qui ne désigne aucun élément n'est pas appliqué par la recherche : le porter en
		// jeton annoncerait un filtre pendant que le décompte reste au total de l'exercice.
		foreach(['thirdParty' => $eThirdParty, 'cashflow' => $eCashflow] as $criterion => $element) {
			if($element->empty()) {
				unset($filters[$criterion]);
			}
		}

		if(isset($filters['paymentMethod']) and $cPaymentMethod->offsetExists($filters['paymentMethod']) === FALSE) {
			unset($filters['paymentMethod']);
		}

		$tokens = [];

		foreach(self::getOmniboxLabels($filters, $eThirdParty, $eCashflow, $cPaymentMethod) as [$criterion, $label, $removed]) {

			$tokens[] = [
				'group' => $groups[$criterion],
				'value' => $criterion.':'.($filters[$criterion] ?? ''),
				'label' => $label,
				'url' => self::getOmniboxUrl($base, $context, $filters, array_fill_keys($removed, NULL)),
			];

		}

		return \main\OmniboxUi::get(
			suggestionsUrl: '/journal/operations:query',
			// Le contexte que le serveur doit rappeler pour bâtir les mêmes adresses que la page.
			// L'exercice en fait partie bien qu'il voyage d'ordinaire dans le chemin : la source de
			// suggestions n'a pas de chemin, et sans lui elle retombe sur le dernier exercice que le
			// membre a ouvert. Deux onglets sur deux exercices suffisent à le prendre en défaut.
			suggestionsBody: ['structure' => $eStructure['id'], 'financialYear' => $eFinancialYear['id']] + $filters + $context,
			tokens: $tokens,
			placeholder: in_array('accountLabel', $criteriaExcluded, TRUE) ? s("Tiers, libellé, montant...") : s("Compte, tiers, libellé, montant..."),
			count: p("{value} écriture", "{value} écritures", $count),
			clear: $filters === [] ? NULL : self::getOmniboxUrl($base, $context, [], []),
			folded: TRUE,
			chips: [
				s("Trimestre"),
				...array_values(array_unique(array_map(fn(string $criterion) => $groups[$criterion], array_diff(['period', 'hasDocument', 'withoutProof', 'cashflowFilter', 'needsAsset', 'unbalanced', 'type', 'paymentMethod', 'vatRate', 'rate'], $criteriaExcluded))))
			],
			familyAside: TRUE
		);

	}

	/**
	 * La marque des états qui décident du travail à faire, celle de leur badge dans les listes : ce qui est en ordre en
	 * vert, ce qui reste à reprendre en orange, une écriture déséquilibrée en rouge. Le reste se pose en puce neutre.
	 */
	private static function getOmniboxTint(string $criterion, string $value): ?string {

		return match($criterion) {
			'hasDocument' => ($value === '1') ? 'badge-success' : 'badge-warning',
			'needsAsset' => ($value === '0') ? 'badge-success' : 'badge-warning',
			'withoutProof', 'vatRate' => 'badge-warning',
			'unbalanced' => 'badge-danger',
			default => NULL,
		};

	}

	/**
	 * Les critères qui ne prennent pas de saisie, et le libellé de chacune de leurs valeurs.
	 *
	 * Une seule source pour le déroulant et pour le jeton : ce sont les mêmes mots, et deux listes
	 * auraient fini par diverger sur l'une des neuf entrées.
	 */
	public static function getOmniboxChoices(): array {

		return [
			'hasDocument' => \structure\Structure::getConnected()->acceptProof()
				? [1 => s("Avec pièce, justificatif ou non requis"), 0 => s("Sans pièce comptable ni justificatif")]
				: [1 => s("Avec un numéro de pièce"), 0 => s("Sans numéro de pièce")],
			'withoutProof' => [1 => s("Sans justificatif")],
			'cashflowFilter' => [1 => s("Avec une opération bancaire"), 0 => s("Sans opération bancaire")],
			'needsAsset' => [0 => s("Immobilisation avec fiche"), 1 => s("Immobilisation sans fiche")],
			'unbalanced' => [1 => s("Écritures déséquilibrées")],
			'vatRate' => [1 => s("Taux de TVA à revoir")],
			'rate' => self::getOmniboxRates(),
			'type' => OperationUi::p('type')->values,
		];

	}

	/**
	 * Les taux de la zone de la structure, du plus fort au plus faible, comme le pied du livre des recettes.
	 * En texte brut et non par TextUi::pc() : la boîte échappe ses libellés.
	 */
	private static function getOmniboxRates(): array {

		$rates = array_filter(\product\ProductSetting::getVatRates(\structure\Structure::getConnected()), fn(?float $rate) => $rate !== NULL);
		rsort($rates);

		$choices = [];

		foreach($rates as $rate) {
			$choices[(string)(float)$rate] = ((float)$rate === 0.0) ? s("Sans TVA") : s("{value} %", \util\TextUi::number((float)$rate, NULL));
		}

		return $choices;

	}

	/**
	 * Le libellé de la période quand ses bornes couvrent un mois ou un trimestre entier, que le déroulant
	 * propose, ou NULL pour deux bornes quelconques.
	 */
	private static function getOmniboxPeriodLabel(?string $periodStart, ?string $periodEnd): ?string {

		if($periodStart === NULL or $periodEnd === NULL or $periodStart !== date('Y-m-01', strtotime($periodStart))) {
			return NULL;
		}

		if($periodEnd === date('Y-m-t', strtotime($periodStart))) {
			return \util\DateUi::textual($periodStart, \util\DateUi::MONTH_YEAR);
		}

		if(self::isOmniboxQuarter($periodStart) and $periodEnd === self::getOmniboxQuarterEnd($periodStart)) {
			return self::getOmniboxQuarterLabel($periodStart);
		}

		return NULL;

	}

	/** Le premier jour de chaque trimestre civil qui commence entre les deux dates. */
	private static function getOmniboxQuarters(string $startDate, string $endDate): array {

		$quarters = [];
		$month = date('Y-m-01', strtotime($startDate));

		while($month <= $endDate) {

			if(self::isOmniboxQuarter($month)) {
				$quarters[] = $month;
			}

			$month = date('Y-m-01', strtotime($month.' +1 month'));

		}

		return $quarters;

	}

	private static function isOmniboxQuarter(string $month): bool {
		return in_array((int)mb_substr($month, 5, 2), [1, 4, 7, 10], TRUE);
	}

	private static function getOmniboxQuarterEnd(string $quarter): string {
		return date('Y-m-t', strtotime($quarter.' +2 months'));
	}

	private static function getOmniboxQuarterLabel(string $quarter): string {

		$year = mb_substr($quarter, 0, 4);

		return match((int)mb_substr($quarter, 5, 2)) {
			1 => s("1er trimestre {value}", $year),
			4 => s("2e trimestre {value}", $year),
			7 => s("3e trimestre {value}", $year),
			10 => s("4e trimestre {value}", $year),
		};

	}

	/**
	 * Les deux bornes de période n'en font qu'une quand elles couvrent un mois entier, qui est ce que
	 * le déroulant propose : deux jetons pour un geste unique se retirent mal.
	 *
	 * Les libellés sont du texte brut, saisi en partie par le membre : l'appelant les encode. Le PDF du livre
	 * des recettes les lit aussi, pour imprimer la recherche.
	 */
	public static function getOmniboxLabels(array $filters, \thirdParty\ThirdParty $eThirdParty, \bank\Cashflow $eCashflow, \Collection $cPaymentMethod): array {

		$labels = [];

		$periodLabel = self::getOmniboxPeriodLabel($filters['periodStart'] ?? NULL, $filters['periodEnd'] ?? NULL);

		foreach(array_keys(self::getOmniboxGroups()) as $criterion) {

			if($criterion === 'period') {
				continue;
			}

			$value = $filters[$criterion] ?? NULL;

			if($value === NULL) {
				continue;
			}

			if($periodLabel !== NULL) {

				if($criterion === 'periodEnd') {
					continue;
				}

				if($criterion === 'periodStart') {
					$labels[] = ['period', $periodLabel, ['periodStart', 'periodEnd']];
					continue;
				}

			}

			$choices = self::getOmniboxChoices();

			$label = match($criterion) {
				'accountLabel' => (mb_strlen((string)$value) >= 8) ? $value : s("Comptes {value}", $value),
				'thirdParty' => $eThirdParty->notEmpty() ? $eThirdParty['name'] : s("Tiers"),
				'description' => s("Libellé : {value}", $value),
				'document' => s("Pièce : {value}", $value),
				'amount' => s("Montant : {value}", \util\TextUi::money((float)$value)),
				'periodStart' => s("À partir du {value}", \util\DateUi::numeric($value, \util\DateUi::DATE)),
				'periodEnd' => s("Jusqu'au {value}", \util\DateUi::numeric($value, \util\DateUi::DATE)),
				'paymentMethod' => $cPaymentMethod->offsetExists($value) ? $cPaymentMethod[$value]['name'] : s("Règlement"),
				// Une saisie payée par un associé ou un lot de justificatifs en désignent plusieurs (`OperationLib::splitHashes()`)
				'hash' => p("Un groupe d'écritures", "{value} groupes d'écritures", count(array_unique(explode(',', $value)))),
				'cashflow' => $eCashflow->notEmpty() ? s("Opération bancaire du {value}", \util\DateUi::numeric($eCashflow['date'], \util\DateUi::DATE)) : s("Opération bancaire"),
				'hasDocument', 'withoutProof', 'cashflowFilter', 'needsAsset', 'unbalanced', 'vatRate', 'rate', 'type' => $choices[$criterion][$value] ?? $value,
			};

			$labels[] = [$criterion, $label, [$criterion]];

		}

		return $labels;

	}

	/**
	 * Publique parce qu'elle sert la réponse ajax de la boîte, qui est son seul transport : la liste
	 * dépend de ce qui est tapé et n'existe pas au rendu de la page.
	 */
	public function getOmniboxSuggestions(
		\structure\Structure $eStructure,
		\financialYear\FinancialYear $eFinancialYear,
		array $context,
		array $filters,
		array $accountLabels,
		\Collection $cThirdParty,
		\Collection $cPaymentMethod,
		int $nUnbalanced,
		string $query,
		array $criteriaExcluded = [],
	): array {

		$base = $this->getBaseUrl($eStructure, $eFinancialYear);
		$groups = self::getOmniboxGroups();

		$needle = toFqn($query);
		$matches = fn(string $label) => ($needle === '' or str_contains(toFqn($label), $needle));

		$suggestions = [];

		$add = function(string $criterion, string $value, string $label, array $erases = []) use (&$suggestions, $groups, $base, $context, $filters, $criteriaExcluded) {

			// Un choix en puce déjà posé reste cerné à sa place et mène à la liste sans lui, comme son jeton ; une saisie
			// déjà posée ne se propose plus.
			$isSelected = ((string)($filters[$criterion] ?? '') === $value);

			if(in_array($criterion, $criteriaExcluded, TRUE) or ($isSelected and isset(self::getOmniboxChoices()[$criterion]) === FALSE)) {
				return;
			}

			$suggestion = [
				'group' => $groups[$criterion],
				'value' => $criterion.':'.$value,
				'label' => $label,
				'url' => $isSelected ?
					self::getOmniboxUrl($base, $context, $filters, [$criterion => NULL]) :
					self::getOmniboxUrl($base, $context, $filters, [$criterion => $value] + array_fill_keys($erases, NULL)),
			];

			if($isSelected) {
				$suggestion['selected'] = TRUE;
			}

			$tint = self::getOmniboxTint($criterion, $value);

			if($tint !== NULL) {
				$suggestion['tint'] = $tint;
			}

			$suggestions[] = $suggestion;

		};

		$number = self::readOmniboxNumber($query);
		$date = self::readOmniboxDate($query);

		// Le préfixe **avant** les comptes eux-mêmes : le déroulant ne montre que huit entrées par
		// famille, et posé après il tombait en soixante-quatrième position, invisible. C'est pourtant
		// ce que le champ « numéro de compte » faisait déjà, et la seule façon de chercher une classe
		// entière ; aucun compte ne s'appelle « 6 ».
		if($number !== NULL and ctype_digit($query) and mb_strlen($query) < 8) {
			$add('accountLabel', $query, s("Tous les comptes {value}", $query));
		}

		// Deux libellés pour un même compte : l'intitulé est ce qui permet de choisir dans le
		// déroulant, le numéro seul suffit à se rappeler ce qu'on a posé. Un intitulé va jusqu'à
		// quatre-vingts caractères, et le jeton ne le tronque pas.
		foreach($accountLabels as $accountLabel => $accountDescription) {

			$found = (
				str_starts_with((string)$accountLabel, $query) or
				($accountDescription !== NULL and str_contains(toFqn($accountDescription), $needle))
			);

			if($found) {
				$add('accountLabel', (string)$accountLabel, trim($accountLabel.' '.$accountDescription));
			}

		}

		foreach($cThirdParty as $eThirdParty) {
			if($matches($eThirdParty['name'])) {
				$add('thirdParty', (string)$eThirdParty['id'], $eThirdParty['name']);
			}
		}

		if($number !== NULL) {
			$add('amount', (string)$number, \util\TextUi::money($number));
		}

		// Les mois de l'exercice tiennent sur une rangée de pastilles de calendrier, comme dans la liste des ventes : les plus
		// récents d'abord, ceux qui entourent aujourd'hui, puis « Autre mois ». Les trimestres suivent dans leur famille, sur
		// leur propre rangée, et leur jeton reste celui de la période.
		$monthUrls = [];
		$selectedMonth = NULL;

		foreach(array_reverse(self::getOmniboxMonths($eFinancialYear)) as $month) {

			$monthEnd = date('Y-m-t', strtotime($month));
			$isSelected = (($filters['periodStart'] ?? NULL) === $month and ($filters['periodEnd'] ?? NULL) === $monthEnd);

			if($isSelected) {
				$selectedMonth = substr($month, 0, 7);
			}

			$monthUrls[substr($month, 0, 7)] = $isSelected ?
				self::getOmniboxUrl($base, $context, $filters, ['periodStart' => NULL, 'periodEnd' => NULL]) :
				self::getOmniboxUrl($base, $context, $filters, ['periodStart' => $month, 'periodEnd' => $monthEnd]);

		}

		array_push($suggestions, ...\main\OmniboxUi::getMonthSuggestions(
			$groups['period'],
			$monthUrls,
			$selectedMonth,
			self::getOmniboxMonthsShown(array_keys($monthUrls)),
			self::getOmniboxUrl($base, $context, $filters, []),
			$query,
			fn(string $month) => 'period:'.$month.'-01'
		));

		$quarters = $eFinancialYear->empty() ? [] : self::getOmniboxQuarters($eFinancialYear['startDate'], $eFinancialYear['endDate']);

		foreach($quarters as $quarter) {

			$label = self::getOmniboxQuarterLabel($quarter);
			$quarterEnd = self::getOmniboxQuarterEnd($quarter);

			if($matches($label) === FALSE) {
				continue;
			}

			if(($filters['periodStart'] ?? NULL) === $quarter and ($filters['periodEnd'] ?? NULL) === $quarterEnd) {
				continue;
			}

			$suggestions[] = [
				'group' => s("Trimestre"),
				'value' => 'period:'.$quarter,
				'label' => $label,
				'url' => self::getOmniboxUrl($base, $context, $filters, ['periodStart' => $quarter, 'periodEnd' => $quarterEnd]),
			];

		}

		if($date !== NULL) {
			$add('periodStart', $date, \util\DateUi::numeric($date, \util\DateUi::DATE));
			$add('periodEnd', $date, \util\DateUi::numeric($date, \util\DateUi::DATE));
		}

		// Le libellé et la pièce viennent après ce que la frappe désigne sans ambiguïté, parce que
		// la touche Entrée retient la première suggestion : sur « 120,55 », on cherche un montant
		// avant de chercher un texte qui contiendrait ces caractères.
		if($query !== '') {
			$add('description', $query, $query);
			$add('document', $query, $query, ['hasDocument']);
		}

		foreach(self::getOmniboxChoices() as $criterion => $values) {

			// L'équilibre ne se cherche que là où il manque : proposer un filtre qui ne rendrait
			// rien sur une comptabilité juste ferait douter de ce qu'on vient de lire.
			if($criterion === 'unbalanced' and $nUnbalanced === 0) {
				continue;
			}

			if($criterion === 'withoutProof' and $eStructure->canProof() === FALSE) {
				continue;
			}

			// Les taux ne valent que pour une structure assujettie, et leur contrôle se borne à l'exercice
			if(in_array($criterion, ['vatRate', 'rate'], TRUE) and ($eFinancialYear->empty() or $eFinancialYear['hasVat'] === FALSE)) {
				continue;
			}

			// Les états qui disent le travail à faire passent devant le règlement et le sens de l'écriture.
			if($criterion === 'type') {
				foreach($cPaymentMethod as $eMethod) {
					if($matches($eMethod['name'])) {
						$add('paymentMethod', (string)$eMethod['id'], $eMethod['name']);
					}
				}
			}

			foreach($values as $value => $label) {
				if($matches($label)) {
					$add($criterion, (string)$value, $label, $criterion === 'hasDocument' ? ['document'] : []);
				}
			}

		}

		// Sans frappe, la période passe sous les autres familles, comme la date dans la recherche des ventes : les états qui
		// disent le travail à faire se lisent d'abord, et « Autre mois » s'ouvre sans repousser les familles. Devant du
		// texte, elle garde sa place, pour qu'un mois tapé reste ce que la touche Entrée retient.
		if($query === '') {
			$isPeriod = fn(array $suggestion) => in_array($suggestion['group'], [$groups['period'], s("Trimestre")], TRUE);
			$suggestions = [...array_values(array_filter($suggestions, fn(array $suggestion) => $isPeriod($suggestion) === FALSE)), ...array_values(array_filter($suggestions, $isPeriod))];
		}

		return $suggestions;

	}

	/**
	 * Les mois de l'exercice posés en pastilles, `AAAA-MM` : le mois suivant, le courant et les trois précédents, comme
	 * dans la liste des ventes, ou les cinq derniers d'un exercice passé, les cinq premiers d'un exercice à venir.
	 */
	public static function getOmniboxMonthsShown(array $months): array {

		$current = substr(\Clock::date(), 0, 7).'-01';
		$shown = [];

		foreach([1, 0, -1, -2, -3] as $shift) {

			$month = date('Y-m', strtotime($current.' '.sprintf('%+d', $shift).' months'));

			if(in_array($month, $months, TRUE)) {
				$shown[] = $month;
			}

		}

		if($shown !== []) {
			return $shown;
		}

		// Les mois arrivent du plus récent au plus ancien.
		return ($months !== [] and reset($months) < substr($current, 0, 7)) ? array_slice($months, 0, 5) : array_slice($months, -5);

	}

	/** Un exercice de reprise en compte parfois plus de douze. */
	public static function getOmniboxMonths(\financialYear\FinancialYear $eFinancialYear): array {

		if($eFinancialYear->empty()) {
			return [];
		}

		$months = [];
		$month = date('Y-m-01', strtotime($eFinancialYear['startDate']));

		while($month <= $eFinancialYear['endDate']) {
			$months[] = $month;
			$month = date('Y-m-01', strtotime($month.' +1 month'));
		}

		return $months;

	}

	private static function readOmniboxNumber(string $query): ?float {

		$query = str_replace([' ', ',', '€'], ['', '.', ''], trim($query));

		if($query === '' or is_numeric($query) === FALSE or (float)$query <= 0) {
			return NULL;
		}

		return (float)$query;

	}

	public static function readOmniboxDate(string $query): ?string {

		$query = trim($query);

		if(preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$#', $query, $parts) === 1) {
			[, $day, $month, $year] = $parts;
		} else if(preg_match('#^(\d{4})-(\d{1,2})-(\d{1,2})$#', $query, $parts) === 1) {
			[, $year, $month, $day] = $parts;
		} else {
			return NULL;
		}

		return checkdate((int)$month, (int)$day, (int)$year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : NULL;

	}

	public function getJournalTabs(\structure\Structure $eStructure, \Search $search, ?string $selectedJournalCode, \Collection $cJournalCode, bool $hasVat): string {

		$args = $search->toQuery(exclude: ['code']);

		$h = '<style>';
			foreach($cJournalCode as $eJournalCode) {

				if($eJournalCode['color']) {

					$h .= '.journal-code-'.$eJournalCode['id'].':hover,';
					$h .= '.journal-code-'.$eJournalCode['id'].'.selected {';
						$h .= '& { color: '.$eJournalCode['color'].' !important; }';
						$h .= '&:after { background-color: '.$eJournalCode['color'].' !important; }';
					$h .= '}';

				}

			}
		$h .= '</style>';

		$general = '<a class="tab-item '.($selectedJournalCode === NULL ? ' selected' : '').'" data-tab="journal" href="'.\structure\StructureUi::urlJournal($eStructure).'/livre-journal?'.$args.'">';
			$general .= '<div class="text-center">';
				$general .= s("Général");
			$general .= '</div>';
		$general .= '</a>';

		// Au livre des recettes, l'onglet Général, qui montre la partie double, vient après le livre
		if($eStructure['eFinancialYear']->isCashReceipts()) {
			$h .= new CashReceiptsBookUi()->getTabs($eStructure, $selectedJournalCode, $args);
			$h .= $general;
		} else {

			$h .= $general;

			$h .= '<a class="tab-item'.($selectedJournalCode === \journal\JournalSetting::JOURNAL_CODE_BANK ? ' selected' : '').'" data-tab="journal-'.\journal\JournalSetting::JOURNAL_CODE_BANK.'" href="'.\structure\StructureUi::urlJournal($eStructure).'/livre-journal?journalCode='.\journal\JournalSetting::JOURNAL_CODE_BANK.'&'.$args.'">';
				$h .= '<div class="text-center">';
					$h .= s("Banque");
					$h .= '<br /><small><span style="font-weight: lighter" class="opacity-75">('.s("BAN").')</span></small>';
				$h .= '</div>';
			$h .= '</a>';

		}

		foreach($cJournalCode as $eJournalCode) {

			if($eJournalCode['isDisplayed'] === FALSE and (int)$selectedJournalCode !== $eJournalCode['id']) {
				continue;
			}

			$name = $eJournalCode['name'];

			$isSelected = (int)$selectedJournalCode === $eJournalCode['id'];

			$attributes = [
				'class' => 'tab-item journal-code-'.$eJournalCode['id'].' '.($isSelected ? 'selected' : ''),
				'data-tab' => 'journal-'.$eJournalCode['id'],
				'href' => \structure\StructureUi::urlJournal($eStructure).'/livre-journal?journalCode='.$eJournalCode['id'].'&'.$args,
			];

			$h .= '<a '.attrs($attributes).'>';
				$h .= '<div class="text-center">';
					$h .= encode($name);
					$h .= '<br /><small><span style="font-weight: lighter" class="opacity-75">('.encode($eJournalCode['code']).')</span></small>';
				$h .= '</div>';
			$h .= '</a>';

		}

		// Journaux de TVA
		if($hasVat and $eStructure['eFinancialYear']->isCashReceipts() === FALSE) {

			$journalCode = 'vat-buy';
			$h .= '<a class="tab-item'.($selectedJournalCode === $journalCode ? ' selected' : '').'" data-tab="journal-'.$journalCode.'" href="'.\structure\StructureUi::urlJournal($eStructure).'/livre-journal?journalCode='.$journalCode.'&'.$args.'">';
				$h .= '<div class="text-center">';
					$h .= s("TVA");
					$h .= '<br /><small><span style="font-weight: lighter" class="opacity-75">('.s("Achats").')</span></small>';
				$h .= '</div>';
			$h .= '</a>';

			$journalCode = 'vat-sell';
			$h .= '<a class="tab-item'.($selectedJournalCode === $journalCode ? ' selected' : '').'" data-tab="journal-'.$journalCode.'" href="'.\structure\StructureUi::urlJournal($eStructure).'/livre-journal?journalCode='.$journalCode.'&'.$args.'">';
				$h .= '<div class="text-center">';
					$h .= s("TVA");
					$h .= '<br /><small><span style="font-weight: lighter" class="opacity-75">('.s("Ventes").')</span></small>';
				$h .= '</div>';
			$h .= '</a>';

		}

		return \main\DesignUi::getPageTabs($h, fold: TRUE);

	}

	/**
	 * Pour chaque date d'écriture, les groupes d'écritures qu'elle porte, chacun avec sa survenance quand une de
	 * ses lignes la sépare de la date d'écriture, NULL sinon.
	 */
	private function getOccurredByDate(\Collection $cOperation): array {

		$occurredByDate = [];

		foreach($cOperation as $eOperation) {

			$hash = $eOperation['hash'] ?? '#'.$eOperation['id'];
			$occurred = ($eOperation['occurredAt'] !== $eOperation['date']) ? $eOperation['occurredAt'] : NULL;

			$occurredByDate[$eOperation['date']][$hash] ??= $occurred;

		}

		return $occurredByDate;

	}

	public static function getOccurred(string $occurredAt): string {
		return s("Survenance le {value}", \util\DateUi::numeric($occurredAt));
	}

	public function list(
		\structure\Structure $eStructure,
		?string $selectedJournalCode,
		\Collection $cOperation,
		\financialYear\FinancialYear $eFinancialYearSelected,
		\Search $search = new \Search(),
		bool $readonly = FALSE,
		bool $displayTotal = FALSE,
		array $columnsSelected = [],
		\asset\Asset $eAssetReference = new \asset\Asset(), // S'il faut afficher le montant entre l'opération et l'asset
		bool $batch = FALSE, // Sélection de groupes d'écritures pour les modifier en masse
		bool $proofTags = FALSE,
		bool $displayOccurred = TRUE, // La survenance, quand elle s'écarte de la date d'écriture
	): string {

		// L'appelant qui n'a rien à montrer sans recherche rend getEmpty() à la place de la liste
		if($readonly === FALSE and $cOperation->empty() === TRUE) {
			return $this->getNoResult();
		}

		\Asset::js('util', 'form.js');
		\Asset::css('util', 'form.css');

		\Asset::css('util', 'batch.css');
		\Asset::js('util', 'batch.js');

		if($batch) {
			\Asset::js('journal', 'operation.js');
		}

		$showLockColumn = ($readonly === FALSE and $cOperation->find(fn($e) => $e->isLocked())->notEmpty());
		$showDocumentColumn = in_array('document', $columnsSelected);
		$showJournalColumn = ($selectedJournalCode === NULL and $readonly === FALSE);
		$showAssetColumn = ($eAssetReference->notEmpty() or in_array('assetReference', $columnsSelected));

		$totalDebit = 0;
		$totalCredit = 0;

		// Les colonnes sont celles du gabarit de .journal-list (journal.css), où chaque cellule se place par sa
		// classe : une colonne qu'un écran n'affiche pas n'a pas de cellule, et sa piste tombe à zéro.
		$tableClass = 'util-table util-table-even util-table-sticky journal-list';

		if($batch === FALSE and $eAssetReference->empty()) {
			$tableClass .= ' util-table-hover';
		}

		$h = '<div class="'.$tableClass.'"'.($batch ? ' data-batch="#batch-operation" onrender="Operation.bindGroupHover(this)"' : '').'>';

			$h .= '<div class="util-table-head">';

				if($batch) {
					$h .= '<div class="journal-list-check"></div>';
				}

				if($showLockColumn) {
					$h .= '<div class="journal-list-lock"></div>';
				}

				$h .= '<div class="journal-list-account">'.s("Numéro de compte").'</div>';

				if($showDocumentColumn) {
					$h .= '<div class="journal-list-document">'.s("Pièce comptable").'</div>';
				}

				if($showJournalColumn) {
					$h .= '<div class="journal-list-journal"></div>';
				}

				$h .= '<div class="journal-list-label">'.s("Libellé").'</div>';
				$h .= '<div class="journal-list-third">'.s("Tiers").'</div>';

				$h .= '<div class="journal-list-amount text-end hide-md-up">'.s("Montant").'</div>';

				$h .= '<div class="journal-list-debit util-table-veil text-end hide-sm-down">'.s("Débit (D)").'</div>';
				$h .= '<div class="journal-list-credit util-table-veil text-end hide-sm-down">'.s("Crédit (C)").'</div>';

				if($showAssetColumn) {
					$h .= '<div class="journal-list-asset text-end">'.s("Montant affecté").'</div>';
				}

				if($readonly === FALSE) {
					$h .= '<div class="journal-list-gear"></div>';
				}

			$h .= '</div>';

			$currentDate = NULL;

			// La survenance se dit une fois par groupe d'écritures, et non sous chacune de ses lignes : à côté de
			// la date quand le groupe est seul à cette date, sous la première ligne du groupe quand d'autres la partagent
			$occurredByDate = $displayOccurred ? $this->getOccurredByDate($cOperation) : [];
			$hashesOccurred = [];

			foreach($cOperation as $eOperation) {

				$referenceDate = $eOperation['date'];
				$occurredByHash = $occurredByDate[$referenceDate] ?? [];

				if($currentDate === NULL or $currentDate !== $referenceDate) {

					$h .= '<div class="util-table-title">';
						$dateDisplay = \util\DateUi::numeric($referenceDate);
						if($currentDate === NULL and $readonly === FALSE) {
							$h .= $search->linkSort('date', $dateDisplay, SORT_DESC);
						} else {
							$h .= $dateDisplay;
						}
						if(count($occurredByHash) === 1 and first($occurredByHash) !== NULL) {
							$h .= ' <span class="util-annotation">· '.self::getOccurred(first($occurredByHash)).'</span>';
						}
					$h .= '</div>';

				}

				$currentDate = $referenceDate;

				$h .= '<div class="util-table-row"'.($batch ? ' data-hash="'.encode($eOperation['hash']).'"' : '').'>';

					if($batch) {

						$h .= '<div class="journal-list-check batch-checkbox">';

							// Une seule case par groupe d'écritures, sur sa première ligne : la modification
							// porte sur le hash entier, cocher ligne à ligne laisserait croire le contraire.
							if($eOperation['isHashFirst'] and $eOperation['acceptBatch']) {
								$h .= '<label>';
									$h .= '<input type="checkbox" name="batch[]" value="'.$eOperation['id'].'" oninput="Operation.changeBatchSelection(this)" />';
								$h .= '</label>';
							}

						$h .= '</div>';

					}

					if($showLockColumn) {
						$h .= '<div class="journal-list-lock">';
							if($eOperation->isLocked()) {
								$h .= \Asset::icon('lock-fill');
							}
						$h .= '</div>';
					}

					$h .= '<div class="journal-list-account">';
						if($eOperation['accountLabel'] !== NULL) {
							$text = encode($eOperation['accountLabel']);
						} else {
							$text = encode(str_pad($eOperation['accountNumber'], 8, 0));
						}
						if(isset($eOperation['account?'])) {
							$eAccount = $eOperation['account?']()->fetch($eStructure, $eOperation['financialYear']);
							if($eAccount->notEmpty()) {
								$subtitle = $eAccount['description'];
							} else {
								$subtitle = NULL;
							}
						} else {
							$subtitle = NULL;
						}
						$h .= new \overview\CommonUi()->getDropdownClass($eStructure, $eFinancialYearSelected, $text, $subtitle);
					$h .= '</div>';

					if($showDocumentColumn) {
						$h .= '<div class="journal-list-document">'.encode($eOperation['document']).'</div>';
					}

					if($showJournalColumn) {

						$h .= '<div class="journal-list-journal">';
							$h .= $eOperation['journalCode']->empty()
								? ''
								: new JournalCodeUi()->getColoredButton($eOperation['journalCode'], link: $this->getJournalLink($eStructure, $eFinancialYearSelected, $eOperation['journalCode']));
						$h .= '</div>';

					}

					$h .= '<div class="journal-list-label">';
						$class = ($eOperation['type'] === Operation::CREDIT ? ' journal-margin-credit' : '');
						$h .= '<div class="description'.$class.'">';

							foreach($eOperation['cOperationAsset'] ?? new \Collection() as $eOperationAsset) {
								$h .= \asset\AssetUi::getIcon($eOperationAsset['asset']).'&nbsp;';
							}

							$h .= '<a href="'.OperationUi::url($eOperation).'">'.encode($eOperation['description']).'</a>';

							// Sous le libellé, la pièce ne sert qu'à qui la cherche
							if(
								$showDocumentColumn === FALSE and
								$eOperation['document'] !== NULL and
								(
									$search->get('document') or
									$search->get('hasDocument') !== NULL or
									$search->get('withoutProof') === TRUE
								)
							) {
								$h .= '<div class="util-annotation">'.encode($eOperation['document']).'</div>';
							}

							$hash = $eOperation['hash'] ?? '#'.$eOperation['id'];

							if(
								count($occurredByHash) > 1 and
								$occurredByHash[$hash] !== NULL and
								in_array($referenceDate.$hash, $hashesOccurred) === FALSE
							) {
								$h .= '<div class="util-annotation">'.self::getOccurred($occurredByHash[$hash]).'</div>';
								$hashesOccurred[] = $referenceDate.$hash;
							}

							if($search->get('vatRate') === TRUE) {
								$h .= '<div class="util-annotation">'.s("TVA à {value}", \util\TextUi::pc($eOperation['vatRate'], 2)).'</div>';
							}

							$h .= $this->detailsLinks($eOperation, $readonly, $proofTags);

							// Le journal filtré sur les immobilisations sans fiche est celui où mène la saisie : le geste qu'elle annonce
							// est là. Le rattachement l'accompagne, parce qu'une fiche saisie à part attend parfois cette écriture, et
							// la créer de nouveau en ferait un doublon. Un avoir n'a que le rattachement (acceptCreateAsset()).
							if(
								$readonly === FALSE and
								$search->get('needsAsset') === 1 and
								$eOperation->assertAttachAsset()
							) {
								$h .= '<div class="journal-list-asset-actions">';
									if($eOperation->assertCreateAsset()) {
										$h .= '<a href="'.\structure\StructureUi::urlConnected('/asset/:create', $eStructure).'&operation='.$eOperation['id'].'" class="btn btn-xs btn-outline-primary">'.\Asset::icon('plus-circle').' '.s("Créer la fiche").'</a>';
									}
									$h .= '<a href="'.\structure\StructureUi::urlConnected('/asset/:attach', $eStructure).'&id='.$eOperation['id'].'" class="btn btn-xs btn-outline-primary">'.\Asset::icon('link-45deg').' '.s("Rattacher à une fiche").'</a>';
								$h .= '</div>';
							}

						$h .= '</div>';
					$h .= '</div>';

					$h .= '<div class="journal-list-third">';
						if($eOperation['thirdParty']->exists() === TRUE) {
							$h .= '<a href="'.\structure\StructureUi::urlConnected('/thirdParty/:view').'&id='.$eOperation['thirdParty']['id'].'">';
								$h .= encode($eOperation['thirdParty']['name']);
							$h .= '</a>';
						}
					$h .= '</div>';

					$h .= '<div class="journal-list-amount text-end hide-md-up">';
						if($eOperation['type'] === Operation::DEBIT) {
							$h .= \util\TextUi::money($eOperation['amount']);
						} else {
							$h .= \util\TextUi::money(-1 * $eOperation['amount']);
						}
					$h .= '</div>';

					$h .= '<div class="journal-list-debit util-table-veil text-end hide-sm-down">';
						if($eOperation['type'] === Operation::DEBIT) {
							$h .= \util\TextUi::money($eOperation['amount']);
						}
					$h .= '</div>';

					$h .= '<div class="journal-list-credit util-table-veil text-end hide-sm-down">';
						if($eOperation['type'] === Operation::CREDIT) {
							$h .= \util\TextUi::money($eOperation['amount']);
						}
					$h .= '</div>';

					if($showAssetColumn) {

						if($eAssetReference->notEmpty()) {

							$eOperationAsset = $eOperation['cOperationAsset']->find(fn($e) => $e['asset']->is($eAssetReference), limit: 1);
							$amount = $eOperationAsset['amount'];

						} else {

							$amount = round($eOperation['cOperationAsset']->sum(fn($e) => $e['amount']), 2);

						}

						// Au téléphone, l'en-tête est parti et le montant passe sous le libellé : il se nomme
						$h .= '<div class="journal-list-asset text-end">';
							if($amount !== 0.0) {
								$h .= '<span class="color-muted hide-md-up">'.s("Montant affecté").' </span>';
								$h .= \util\TextUi::money($amount);
							}
						$h .= '</div>';

					}

					if($readonly === FALSE) {
						$h .= '<div class="journal-list-gear">';
							$h .= $this->displayActions($eStructure, $eOperation, $search, $proofTags);
						$h .= '</div>';
					}

					if($eOperation['type'] === Operation::DEBIT) {
						$totalDebit += $eOperation['amount'];
					}
					if($eOperation['type'] === Operation::CREDIT) {
						$totalCredit += $eOperation['amount'];
					}

				$h .= '</div>';

			}

			// Au livre des recettes, la partie double s'équilibre par construction : ses totaux n'ont rien à dire
			if($displayTotal and $eFinancialYearSelected->isCashReceipts() === FALSE) {
				$h .= $this->totals(round($totalDebit, 2), round($totalCredit, 2));
			}

		$h .= '</div>';

		if($batch) {
			$h .= $this->getBatch($eStructure);
		}

		return $h;

	}

	/**
	 * Barre d'actions de la sélection de groupes d'écritures.
	 *
	 * Chaque entrée ouvre le même panneau, à la propriété près : l'utilisateur voit les écritures
	 * que sa sélection emporte avant de valider, ce qui compte pour un geste qui touche des groupes
	 * entiers dont il n'a coché qu'une ligne.
	 */
	protected function getBatch(\structure\Structure $eStructure): string {

		$url = \structure\StructureUi::urlConnected('/journal/operation:updatePropertyCollection', $eStructure);

		// Au livre des recettes, une écriture se range par son compte et non par un journal
		$properties = ($eStructure['eFinancialYear']->isCashReceipts() ? [] : ['journalCode' => ['journal-text', s("Journal")]]) + [
			'document' => ['paperclip', $eStructure['eFinancialYear']->isCashReceipts() ? s("N° de facture ou de ticket") : s("Pièce comptable")],
			'thirdParty' => ['person-fill', s("Tiers")],
			'description' => ['card-text', s("Libellé")],
		];

		$menu = '';

		foreach($properties as $property => [$icon, $label]) {

			// La date de la pièce n'a pas de sens sans son numéro : les deux se saisissent ensemble.
			$query = ($property === 'document' ? '&property[]=document&property[]=documentDate' : '&property[]='.$property);

			$menu .= '<a data-ajax-submit="'.$url.$query.'" data-ajax-method="get" class="batch-item">';
				$menu .= \Asset::icon($icon);
				$menu .= '<span>'.$label.'</span>';
			$menu .= '</a>';

		}

		return \util\BatchUi::group('batch-operation', $menu, title: $eStructure['eFinancialYear']->isCashReceipts() ? s("Pour les écritures sélectionnées") : s("Pour les groupes d'écritures sélectionnés"), hide: 'Operation.hideBatchSelection()');

	}

	protected function totals(float $totalDebit, float $totalCredit): string {

		if($totalCredit > $totalDebit) {
			$text = s("Solde créditeur");
		} else if($totalCredit < $totalDebit) {
			$text = s("Solde débiteur");
		} else {
			$text = s("Soldé");
		}

		$h = '<div class="util-table-row journal-list-total">';
			$h .= '<div class="journal-list-total-label">'.s("Totaux").'</div>';
			$h .= '<div class="journal-list-amount text-end hide-md-up">'.\util\TextUi::money($totalDebit - $totalCredit).'</div>';
			$h .= '<div class="journal-list-debit util-table-veil text-end hide-sm-down">'.\util\TextUi::money($totalDebit).'</div>';
			$h .= '<div class="journal-list-credit util-table-veil text-end hide-sm-down">'.\util\TextUi::money($totalCredit).'</div>';
		$h .= '</div>';

		$h .= '<div class="util-table-row journal-list-total">';
			$h .= '<div class="journal-list-total-label">'.$text.'</div>';
			$h .= '<div class="journal-list-amount text-end hide-md-up">'.\util\TextUi::money(round($totalDebit - $totalCredit, 2)).'</div>';
			$h .= '<div class="journal-list-debit util-table-veil text-end hide-sm-down">';
				if($totalDebit > $totalCredit) {
					$h .= \util\TextUi::money(round($totalDebit - $totalCredit, 2));
				}
			$h .= '</div>';
			$h .= '<div class="journal-list-credit util-table-veil text-end hide-sm-down">';
				if($totalDebit < $totalCredit) {
					$h .= \util\TextUi::money(round($totalCredit - $totalDebit, 2));
				}
			$h .= '</div>';
		$h .= '</div>';

		return $h;

	}

	protected function detailsLinks(Operation $eOperation, bool $readonly, bool $proofTags): string {

		$h = '';

		// Écritures créées directement depuis l'opération bancaire
		if(
			\account\AccountLabelLib::isFromClass($eOperation['accountLabel'], \account\AccountSetting::BANK_ACCOUNT_CLASS) and
			$eOperation['cOperationCashflow']->notEmpty()
		) {

			foreach($eOperation['cOperationCashflow'] as $eOperationCashflow) {
				$h .= ' '.\bank\CashflowUi::getOperationLinkIcon($eOperationCashflow['cashflow']);
			}

		// Écritures créées depuis un rapprochement
		} else if(
			$readonly === FALSE and
			($eOperation['reconciliation'] ?? new \bank\Reconciliation())->notEmpty() and
			$eOperation['accountNumber'] === $eOperation['reconciliation']['cashflow']['account']['accountNumber']
		) {

			$h .= ' '.\bank\CashflowUi::getOperationLinkIcon($eOperation['reconciliation']['cashflow']);

		}

		if($readonly === FALSE and $eOperation['cash']->notEmpty()) {
			$h .= ' '.\bank\CashflowUi::getLinkIcon(\cash\CashUi::getUrl($eOperation['cash']), \bank\CashflowUi::getReconciliationIcon(\bank\Reconciliation::CASH), \cash\CashUi::getName($eOperation['cash']));
		}

		$tags = $proofTags ? new \proof\ProofUi()->getOperationTags($eOperation, $readonly === FALSE) : '';

		if($tags !== '') {
			$h .= ' '.$tags;
		}

		return $h;

	}

	/**
	 * Les onglets du livre des recettes passent leur titre, qui dit la recette ou la dépense et son montant
	 * TTC, et n'ont pas de groupe d'écritures à filtrer : une ligne y est toute la recette ou toute la dépense.
	 */
	public function displayActions(\structure\Structure $eStructure, Operation $eOperation, \Search $search, bool $proofTags, ?string $title = NULL): string {

		$isBook = ($title !== NULL);

		$title = ($eOperation->isLocked() ? \Asset::icon('lock-fill').' ' : '').($title ?? new OperationUi()->getTitle($eOperation, $eStructure['eFinancialYear']));

		if($isBook) {
			$items = '';
		} else {
			$items = '<a href="'.\structure\StructureUi::urlJournal($eStructure).'/livre-journal?hash='.$eOperation['hash'].'" class="dropdown-item" data-view-operation="'.$eOperation['id'].'">'.s("Filtrer sur le groupe d'écritures").'</a>';
		}

		if($proofTags) {
			$proofActions = new \proof\ProofUi()->getOperationActions($eOperation);
		} else {
			$proofActions = '';
		}

		if($proofActions !== '') {
			$items .= '<div class="dropdown-divider"></div>';
			$items .= $proofActions;
		}

		if($eOperation->canWrite() and $eOperation->acceptWrite()) {

			// L'écriture qui porte cOperationHash figure dans la collection
			$isNotLinkedToAssetValueInGroup = $eOperation['cOperationHash']->find(fn($e) => $e->isLinkedToAssetValue())->empty();
			$isNotAttached = ($eOperation->isSharedBetweenCashflows() === FALSE);

			if($isNotLinkedToAssetValueInGroup and $isNotAttached) {

				$items .= '<a href="'.\structure\StructureUi::urlConnected('/journal/operation:update').'&id='.$eOperation['id'].'" class="dropdown-item">'.s("Modifier l'écriture").'</a>';

				if($eOperation->acceptLockView() and $search->empty(['financialYear']) and $search->getSort() === 'date-') {
					$items .= '<div class="dropdown-divider"></div>';
					$items .= '<a href="'.\structure\StructureUi::urlConnected('/journal/operation:lock').'&id='.$eOperation['id'].'" class="dropdown-item">'.\Asset::icon('lock-fill').' '.s("Valider les écritures jusqu'à cette date").'</a>';
				}

			}

			// Rattacher à une opération bancaire
			if($eOperation->assertAttachCashflow()) {

				$items .= '<div class="dropdown-divider"></div>';
				$items .= '<a href="'.\structure\StructureUi::urlConnected('/journal/operations:attach').'&ids[]='.$eOperation['id'].'" class="dropdown-item">'.s("Rattacher à une opération bancaire").'</a>';

			}

			// SUPPRIMER

			// La suppression, sauf pour une écriture liée à une immobilisation ou à une subvention, à dissocier d'abord. Une
			// écriture née d'une opération bancaire se supprime par le panneau de l'opération, qui dit ce que le geste détache
			if($eOperation->isLinkedToAssetAcquisition() === FALSE and ($eOperation['cOperationCashflow']->empty() or $eOperation->acceptDeleteFromReconciliation())) {
				$deleteUrl = \structure\StructureUi::urlConnected('/journal/operation:delete').'&id='.$eOperation['id'];
			} else if($eOperation->isLinkedToAssetAcquisition() === FALSE and $eOperation->getCashflowToDelete()->notEmpty()) {
				$deleteUrl = \structure\StructureUi::urlConnected('/bank/cashflow:deAllocate').'&id='.$eOperation->getCashflowToDelete()['id'].'&action=delete';
			} else {
				$deleteUrl = NULL;
			}

			if($deleteUrl !== NULL) {

				$items .= '<div class="dropdown-divider"></div>';
				$items .= '<a href="'.$deleteUrl.'" class="dropdown-item">';
					// Au livre des recettes, une saisie, TVA comprise, est une écriture : la roue le dit dans chaque onglet,
					// comme le panneau que le lien ouvre (OperationWriteUi::getDelete())
					if($eStructure['eFinancialYear']->isCashReceipts()) {
						$items .= s("Supprimer l'écriture");
					} else {
						$items .= p(
							"Supprimer l'écriture",
							"Supprimer les {value} écritures",
							$eOperation['cOperationHash']->count()
						);
					}
				$items .= '</a>';
			}

		} else {

			if($eOperation->canWrite() and $eOperation->isWrittenByClosing() and $eOperation['financialYear']->acceptAdd()) {

				// Au livre des recettes, une saisie est une écriture, dans chaque onglet : la clôture corrige l'écriture, pas ses lignes
				$closingText = $eStructure['eFinancialYear']->isCashReceipts() ?
					s("Modifier ou supprimer <div>(Passez par la clôture pour corriger cette écriture)</div>", ['div' => '<div class="operations-action-more">']) :
					s("Modifier ou supprimer <div>(Passez par la clôture pour corriger ces écritures)</div>", ['div' => '<div class="operations-action-more">']);

				$items .= '<div class="dropdown-divider"></div>';
				$items .= '<a href="'.\financialYear\FinancialYearUi::urlCheckByHash($eOperation['financialYear'], $eOperation['hash']).'" class="dropdown-item">'.$closingText.'</a>';

			} else if($eOperation->canWrite() and $eOperation->getWriteRefusal() === 'vatDeclaration') {

				$items .= '<div class="dropdown-divider"></div>';
				$items .= new OperationUi()->getVatDeclarationRefusal($eOperation);

			}

		}

		// Chaque action s'ouvre sur son filet, qui ne sépare plus rien quand elle vient en tête du menu
		$divider = '<div class="dropdown-divider"></div>';

		if(str_starts_with($items, $divider)) {
			$items = substr($items, strlen($divider));
		}

		// Au livre, une écriture qui ne se modifie plus n'a aucune action : une roue ne s'ouvrirait que sur son titre
		if($items === '') {
			return '';
		}

		return \main\DesignUi::getGear($items, $title, 'btn-xs');

	}

}

?>
