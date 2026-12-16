<?php
namespace proof;

/**
 * La recherche de la page Justificatifs, en omnibox (planche 6, RB).
 *
 * Même mécanique que la recherche des opérations bancaires (`bank\CashflowOmniboxUi`) : l'état vit
 * dans l'adresse, chaque critère posé est un jeton qui renvoie vers la page sans lui, et les suggestions
 * sont rendues par le serveur à chaque frappe. Trois critères : le texte tapé, qui cherche à la fois le
 * nom du fichier, le tiers, le numéro, le texte lu, le montant et la date (`ProofLib::applySearch()`), la
 * nature, proposée au focus (planche 21, S1), et le mois de dépôt, proposé quand la frappe nomme un mois
 * (décidé le 2026-12-12) : la date de dépôt ne trie plus que « Nouveaux », elle se retrouve par là.
 *
 * Le champ de l'omnibox ne garde pas sa frappe d'une page à l'autre : c'est le jeton qui porte la
 * recherche posée, là où la planche la dessinait dans le champ.
 */
class ProofOmniboxUi {

	/**
	 * Les mois de dépôt et de date du justificatif posés en pastilles avant « Autre mois », les plus récents.
	 */
	const DEPOSIT_MONTHS_SHOWN = 5;

	/**
	 * @param int $found Ce que trouve la recherche dans tous les onglets à la fois, corbeille comprise,
	 *                   que chaque onglet compte ensuite pour lui.
	 */
	public function get(\structure\Structure $eStructure, string $tab, \Search $search, int $found, Folder $eFolder = new Folder()): string {

		$text = $search->get('text');
		$nature = $search->get('nature');
		$deposit = $search->get('deposit');
		$document = $search->get('document');
		$sort = $search->getSort();

		$tokens = [];

		if($text !== '') {
			$tokens[] = [
				'group' => $this->getGroup('search'),
				'value' => 'search:'.$text,
				'label' => $text,
				'url' => $this->getUrl($tab, '', $nature, $sort, $eFolder, deposit: $deposit, document: $document),
			];
		}

		if($nature !== NULL) {
			$tokens[] = [
				'group' => $this->getGroup('nature'),
				'value' => 'nature:'.$nature,
				'label' => $this->getNatures()[$nature],
				'url' => $this->getUrl($tab, $text, NULL, $sort, $eFolder, deposit: $deposit, document: $document),
			];
		}

		if($deposit !== NULL) {
			$tokens[] = [
				'group' => $this->getGroup('deposit'),
				'value' => 'deposit:'.$deposit,
				'label' => ProofUi::getPeriodName($deposit, TRUE),
				'url' => $this->getUrl($tab, $text, $nature, $sort, $eFolder, document: $document),
			];
		}

		if($document !== NULL) {
			$tokens[] = [
				'group' => $this->getGroup('document'),
				'value' => 'document:'.$document,
				'label' => s("Datés de {value}", \util\DateUi::textual($document.'-01', \util\DateUi::MONTH_YEAR)),
				'url' => $this->getUrl($tab, $text, $nature, $sort, $eFolder, deposit: $deposit),
			];
		}

		return \main\OmniboxUi::get(
			suggestionsUrl: '/proof/index:query',
			suggestionsBody: ['structure' => $eStructure['id'], 'tab' => $tab, 'customFolder' => $eFolder->empty() ? '' : $eFolder['id'], 'search' => $text, 'nature' => $nature ?? '', 'deposit' => $deposit ?? '', 'document' => $document ?? '', 'sort' => $sort],
			tokens: $tokens,
			placeholder: s("Tiers, montant, nom de fichier..."),
			count: $search->empty() ? NULL : p("{value} justificatif", "{value} justificatifs", $found),
			clear: $search->empty() ? NULL : $this->getUrl($tab, '', NULL, $sort, $eFolder),
			folded: TRUE,
			chips: [$this->getGroup('deposit'), $this->getGroup('document'), $this->getGroup('nature')],
			familyAside: TRUE
		);

	}

	/**
	 * Ce que le déroulant propose pour une frappe : le texte tapé, que la touche Entrée retient, puis les
	 * natures que la frappe désigne, toutes au focus, les mois de dépôt que la frappe nomme parmi ceux de
	 * `$depositMonths`, les plus récents d'abord, les dossiers que montre l'onglet « Dossiers », qui
	 * s'ouvrent comme depuis leur carte (DL-8), et les fichiers dont le nom la contient, qui ouvrent
	 * leur justificatif. Un critère posé reste posé quand on pose l'autre, et la page s'ouvre sur l'onglet
	 * d'où l'on tape.
	 */
	public function getSuggestions(string $tab, \Search $search, string $query, \Collection $cProof, \Collection $cFolder, bool $hasAssets, array $depositMonths, array $documentMonths, Folder $eFolder = new Folder()): array {

		$suggestions = [];

		if($query !== '') {
			$suggestions[] = [
				'group' => $this->getGroup('search'),
				'value' => 'search:'.$query,
				'label' => $query,
				'url' => $this->getUrl($tab, $query, $search->get('nature'), $search->getSort(), $eFolder, deposit: $search->get('deposit'), document: $search->get('document')),
			];
		}

		$needle = toFqn($query);

		if($needle !== '') {

			// La frappe trouve le mois mot à mot, par son nom, par ce que dit son jeton (« Déposés en novembre 2026 »)
			// ou par sa famille : « déposé en nov » comme « dépôt »
			$words = explode('-', $needle);

			foreach($depositMonths as $month) {

				$haystack = toFqn(ProofUi::getPeriodName($month, TRUE).' '.$this->getGroup('deposit'));

				if(
					$month === $search->get('deposit') or
					array_filter($words, fn(string $word) => str_contains($haystack, $word) === FALSE) !== []
				) {
					continue;
				}

				// Sous sa famille, la puce ne dit que le mois ; le jeton, seul, dit aussi le dépôt
				$suggestions[] = [
					'group' => $this->getGroup('deposit'),
					'value' => 'deposit:'.$month,
					'label' => \util\DateUi::textual($month.'-01', \util\DateUi::MONTH_YEAR),
					'calendar' => [\util\DateUi::getMonthName((int)substr($month, 5, 2), type: 'short'), substr($month, 0, 4)],
					'url' => $this->getUrl($tab, $search->get('text'), $search->get('nature'), $search->getSort(), $eFolder, deposit: $month, document: $search->get('document')),
				];

			}

		} else {

			// Sans frappe, les mois de dépôt tiennent sur une rangée de pastilles de calendrier, comme dans la liste des
			// ventes : les plus récents et le mois retenu, puis « Autre mois ». Le mois retenu mène à la liste sans lui.
			$depositUrls = [];

			foreach($depositMonths as $month) {
				$depositUrls[$month] = $this->getUrl($tab, $search->get('text'), $search->get('nature'), $search->getSort(), $eFolder, deposit: ($month === $search->get('deposit')) ? NULL : $month, document: $search->get('document'));
			}

			array_push($suggestions, ...\main\OmniboxUi::getMonthSuggestions(
				$this->getGroup('deposit'),
				$depositUrls,
				$search->get('deposit'),
				array_slice($depositMonths, 0, self::DEPOSIT_MONTHS_SHOWN),
				$this->getSearchUrl($tab, $search, $eFolder),
				'',
				fn(string $month) => 'deposit:'.$month
			));

		}

		// La date du justificatif, celle que porte la pièce, en mois comme le dépôt : la rangée des plus récents sans frappe,
		// les mois que la frappe nomme devant du texte.
		$documentUrls = [];

		foreach($documentMonths as $month) {
			$documentUrls[$month] = $this->getUrl($tab, $search->get('text'), $search->get('nature'), $search->getSort(), $eFolder, deposit: $search->get('deposit'), document: ($month === $search->get('document')) ? NULL : $month);
		}

		array_push($suggestions, ...\main\OmniboxUi::getMonthSuggestions(
			$this->getGroup('document'),
			$documentUrls,
			$search->get('document'),
			array_slice($documentMonths, 0, self::DEPOSIT_MONTHS_SHOWN),
			$this->getSearchUrl($tab, $search, $eFolder),
			$query,
			fn(string $month) => 'document:'.$month
		));

		foreach($this->getNatures() as $nature => $label) {

			if($needle !== '' and str_contains(toFqn($label), $needle) === FALSE) {
				continue;
			}

			// Le type retenu reste cerné à sa place et mène à la liste sans lui, comme son jeton.
			$isSelected = ($nature === $search->get('nature'));

			$suggestion = [
				'group' => $this->getGroup('nature'),
				'value' => 'nature:'.$nature,
				'label' => $label,
				'url' => $this->getUrl($tab, $search->get('text'), $isSelected ? NULL : $nature, $search->getSort(), $eFolder, deposit: $search->get('deposit'), document: $search->get('document')),
			];

			if($isSelected) {
				$suggestion['selected'] = TRUE;
			}

			$suggestions[] = $suggestion;

		}


		if($needle !== '') {

			foreach(ProofUi::getFolderChoices($cFolder, $hasAssets, hasPurchases: TRUE) as $folder => $label) {

				if(str_contains(toFqn($label), $needle) === FALSE) {
					continue;
				}

				$suggestions[] = [
					'group' => $this->getGroup('folder'),
					'value' => 'folder:'.$folder,
					'label' => $label,
					'url' => is_int($folder) ? $this->getUrl('customFolder', $search->get('text'), $search->get('nature'), $search->getSort(), $cFolder[$folder], $tab, $search->get('deposit'), $search->get('document')) : $this->getUrl($folder, $search->get('text'), $search->get('nature'), $search->getSort(), tabFrom: $tab, deposit: $search->get('deposit'), document: $search->get('document')),
				];

			}

		}

		foreach($cProof as $eProof) {

			$suggestions[] = [
				'group' => $this->getGroup('file'),
				'value' => 'file:'.$eProof['id'],
				'label' => ProofUi::getName($eProof),
				'url' => ProofUi::url($eProof),
			];

		}

		// Sans frappe, la période passe sous les autres familles, comme la date dans la recherche des ventes : les états qui
		// disent le travail à faire se lisent d'abord, et « Autre mois » s'ouvre sans repousser les familles. Devant du
		// texte, elle garde sa place, pour qu'un mois tapé reste ce que la touche Entrée retient.
		if($query === '') {
			$isPeriod = fn(array $suggestion) => in_array($suggestion['group'], [$this->getGroup('deposit'), $this->getGroup('document')], TRUE);
			$suggestions = [...array_values(array_filter($suggestions, fn(array $suggestion) => $isPeriod($suggestion) === FALSE)), ...array_values(array_filter($suggestions, $isPeriod))];
		}

		return $suggestions;

	}

	protected function getGroup(string $criterion): string {

		return match($criterion) {
			'search' => s("Recherche"),
			'nature' => s("Type"),
			'deposit' => s("Dépôt"),
			'document' => s("Date du justificatif"),
			'folder' => s("Dossiers"),
			'file' => s("Fichiers"),
		};

	}

	// Au pluriel, comme les valeurs de famille de la banque : le jeton se lit comme un filtre
	protected function getNatures(): array {

		return [
			Proof::INVOICE => s("Factures"),
			Proof::CREDIT_NOTE => s("Avoirs"),
			Proof::RECEIPT => s("Tickets"),
			Proof::OTHER => s("Autres documents"),
			Proof::CASH_WITHDRAWAL => s("Retraits d'espèces"),
			Proof::CASH_DEPOSIT => s("Remises d'espèces"),
			Proof::PAYMENT_NOTICE => s("Avis de versement"),
			Proof::SOCIAL_CONTRIBUTION => s("Appels de cotisations sociales"),
			Proof::PAYMENT_SCHEDULE => s("Échéanciers"),
			Proof::TAX_PAYMENT => s("Paiements d'impôts"),
			Proof::CHEQUE_DEPOSIT => s("Remises de chèques"),
			Proof::REMINDER => s("Relances"),
			Proof::PAYOUT_STATEMENT => s("Relevés de versements"),
			Proof::PAYSLIP => s("Bulletins de paie"),
			Proof::BANK_STATEMENT => s("Relevés bancaires"),
		];

	}

	/**
	 * L'onglet et le tri voyagent avec la recherche, pas la page de la pagination : une autre recherche
	 * repart de la première page. Le tri par défaut ne s'écrit pas dans l'adresse, ni celui de l'onglet
	 * visé, ni celui de l'onglet `$tabFrom` d'où l'on part : chaque onglet s'ouvre alors sur le sien
	 * (`Proof::getSortDefault()`), et seul un tri choisi passe d'un onglet à l'autre.
	 */
	public function getUrl(string $tab, string $search = '', ?string $nature = NULL, ?string $sort = NULL, Folder $eFolder = new Folder(), ?string $tabFrom = NULL, ?string $deposit = NULL, ?string $document = NULL): string {

		$query = ['tab' => $tab];

		if($tab === 'customFolder') {
			$query['customFolder'] = $eFolder['id'];
		}

		if($search !== '') {
			$query['search'] = $search;
		}

		if($nature !== NULL) {
			$query['nature'] = $nature;
		}

		if($deposit !== NULL) {
			$query['deposit'] = $deposit;
		}

		if($document !== NULL) {
			$query['document'] = $document;
		}

		if($sort !== NULL and in_array($sort, [Proof::getSortDefault($tab), Proof::getSortDefault($tabFrom ?? $tab)], TRUE) === FALSE) {
			$query['sort'] = $sort;
		}

		return \structure\StructureUi::urlProofs().'?'.http_build_query($query);

	}

	public function getSearchUrl(string $tab, \Search $search, Folder $eFolder = new Folder(), ?string $tabFrom = NULL): string {
		return $this->getUrl($tab, $search->get('text'), $search->get('nature'), $search->getSort(), $eFolder, $tabFrom, $search->get('deposit'), $search->get('document'));
	}

}
?>
