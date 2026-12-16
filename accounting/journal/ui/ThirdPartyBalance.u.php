<?php
namespace journal;

/**
 * L'écran des comptes de tiers (bout 21 de l'étude de l'engagement), arbitré sur sa planche :
 * deux onglets, Clients et Fournisseurs, deux lectures par onglet, « Soldes » d'abord puis
 * « Ancienneté », et une recherche en champ unique.
 *
 * Le grand livre des tiers (lot C, planche « engagement-grand-livre-tiers ») est
 * une troisième lecture du même écran, mais il se range sous le grand livre et non sous les balances
 * (arbitrage du 09/10/2026, sur le rangement par document des logiciels comptables) : il a son entrée
 * de menu, ses pages voisines et pas d'onglet, le côté se choisissant dans les pages.
 *
 * Le nom d'un tiers ouvre ses écritures, sur le modèle du grand livre avec l'échéance et la lettre en
 * plus (demande du 20/09/2026, pour les fournisseurs qui n'ont pas de fiche ailleurs). La
 * pièce d'une écriture née d'une vente ou d'une facture mène à ce document, et la vue d'un client
 * mène à ses factures côté vente, là où se font les relances.
 */
class ThirdPartyBalanceUi {

	const PAGE_BALANCE = 'balance';
	const PAGE_THIRD_PARTY = 'thirdParty';
	const PAGE_BOOK = 'book';

	public static function url(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear = new \financialYear\FinancialYear()): string {
		// urlJournal() ne retombe sur l'exercice affiché que pour NULL : un exercice vide y mènerait hors exercice.
		return \structure\StructureUi::urlJournal($eStructure, $eFinancialYear->empty() ? NULL : $eFinancialYear).'/comptes-de-tiers';
	}

	/**
	 * Les pages voisines des deux écrans que l'entrée « Balances » du menu réunit : elles mènent de
	 * l'un à l'autre, comme sur les comptes bancaires ou les cahiers de caisse.
	 */
	public static function getPages(\structure\Structure $eStructure, string $selected): array {

		return [
			[
				'url' => \structure\StructureUi::urlJournal($eStructure).'/balance',
				'label' => s("La balance"),
				'selected' => ($selected === self::PAGE_BALANCE),
			],
			[
				'url' => self::url($eStructure),
				'label' => s("Les comptes de tiers"),
				'selected' => ($selected === self::PAGE_THIRD_PARTY),
			],
		];

	}

	/**
	 * Les pages voisines de l'entrée « Grand livre » du menu : le grand livre général, puis celui de
	 * chaque côté (`$selected` vaut `PAGE_BOOK` ou le côté).
	 */
	public static function getBookPages(\structure\Structure $eStructure, string $selected): array {

		return [
			[
				'url' => \structure\StructureUi::urlJournal($eStructure).'/grand-livre',
				'label' => s("Le grand livre"),
				'selected' => ($selected === self::PAGE_BOOK),
			],
			[
				'url' => self::urlFiltered($eStructure, ThirdPartyBalanceLib::CUSTOMER, ThirdPartyBalanceLib::VIEW_BOOK, []),
				'label' => s("Le grand livre des clients"),
				'selected' => ($selected === ThirdPartyBalanceLib::CUSTOMER),
			],
			[
				'url' => self::urlFiltered($eStructure, ThirdPartyBalanceLib::SUPPLIER, ThirdPartyBalanceLib::VIEW_BOOK, []),
				'label' => s("Le grand livre des fournisseurs"),
				'selected' => ($selected === ThirdPartyBalanceLib::SUPPLIER),
			],
		];

	}

	/** Le PDF imprime l'onglet et la lecture ouverts, avec ce que la recherche a posé (arbitrage du 09/10/2026). */
	public function getTitle(\structure\Structure $eStructure, string $side, string $view, array $filters, bool $hasContent, string $search = ''): string {

		if($view === ThirdPartyBalanceLib::VIEW_BOOK) {

			$title = match($side) {
				ThirdPartyBalanceLib::CUSTOMER => s("Le grand livre des clients"),
				ThirdPartyBalanceLib::SUPPLIER => s("Le grand livre des fournisseurs"),
			};

			$pages = self::getBookPages($eStructure, $side);

		} else {
			$title = s("Les comptes de tiers");
			$pages = self::getPages($eStructure, self::PAGE_THIRD_PARTY);
		}

		return \main\DesignUi::getPageHeader(
			$title.\financialYear\FinancialYearUi::getAccrualBeta(),
			context: \structure\StructureUi::getSelectedFinancialYear($eStructure),
			pages: new \main\DesignUi()->getPages($pages),
			tools: $hasContent ? $this->getPdf($eStructure, $side, $view, $filters) : '',
			search: $search
		);

	}

	/**
	 * Le titre du PDF, le côté d'abord (arbitrage du 09/10/2026) : « Grand-livre des clients, écritures
	 * non lettrées au 31/12/2025 ». La date d'arrêté ne s'écrit pas quand c'est la fin de l'exercice,
	 * comme au grand livre (`BookUi::getPdfTitle()`), sauf au grand livre sans les écritures lettrées,
	 * qui ne se lit qu'à une date. « Provisoire » tant que l'exercice est ouvert.
	 */
	public static function getPdfTitle(\financialYear\FinancialYear $eFinancialYear, string $side, string $view, string $date, bool $withLettered, array $row): string {

		$isTemporary = ($eFinancialYear->isClosed() === FALSE);

		if($row !== []) {

			if($row['name'] === NULL) {
				$accounts = encode(implode(', ', $row['accounts']));
				$title = $isTemporary ? s("Grand-livre provisoire du compte {value}", $accounts) : s("Grand-livre du compte {value}", $accounts);
			} else {
				$name = encode($row['name']);
				$title = $isTemporary ? s("Grand-livre provisoire du tiers {value}", $name) : s("Grand-livre du tiers {value}", $name);
			}

		} else {

			$title = match($view) {
				ThirdPartyBalanceLib::VIEW_BALANCE => match($side) {
					ThirdPartyBalanceLib::CUSTOMER => $isTemporary ? s("Balance provisoire des clients") : s("Balance des clients"),
					ThirdPartyBalanceLib::SUPPLIER => $isTemporary ? s("Balance provisoire des fournisseurs") : s("Balance des fournisseurs"),
				},
				ThirdPartyBalanceLib::VIEW_AGED => match($side) {
					ThirdPartyBalanceLib::CUSTOMER => $isTemporary ? s("Balance âgée provisoire des clients") : s("Balance âgée des clients"),
					ThirdPartyBalanceLib::SUPPLIER => $isTemporary ? s("Balance âgée provisoire des fournisseurs") : s("Balance âgée des fournisseurs"),
				},
				ThirdPartyBalanceLib::VIEW_BOOK => match($side) {
					ThirdPartyBalanceLib::CUSTOMER => $isTemporary ? s("Grand-livre provisoire des clients") : s("Grand-livre des clients"),
					ThirdPartyBalanceLib::SUPPLIER => $isTemporary ? s("Grand-livre provisoire des fournisseurs") : s("Grand-livre des fournisseurs"),
				},
			};

		}

		$values = ['title' => $title, 'date' => \util\DateUi::numeric($date)];

		if($view === ThirdPartyBalanceLib::VIEW_BOOK and $withLettered === FALSE) {
			return s("{title}, écritures non lettrées au {date}", $values);
		}

		return ($date === $eFinancialYear['endDate']) ? $title : s("{title} au {date}", $values);

	}

	/**
	 * Le bouton PDF, sur le modèle du grand livre : le document se génère à la volée, et ses filtres
	 * voyagent dans son type jusqu'à la page qui le rend (`\overview\PdfLib::generateDocument()`).
	 */
	protected function getPdf(\structure\Structure $eStructure, string $side, string $view, array $filters): string {

		$type = \financialYear\DocumentLib::THIRD_PARTY.'&'.http_build_query(['side' => $side, 'view' => $view] + $filters);

		return new \financialYear\DocumentUi()->getPdfButton($eStructure['eFinancialYear'], $type);

	}

	/**
	 * Le titre de la vue d'un tiers : son nom, le retour à la liste d'où l'on vient, et ses factures
	 * côté vente s'il y est client. Ouvrir les factures n'est pas une création : le bouton est en
	 * contour.
	 */
	public function getThirdPartyTitle(\structure\Structure $eStructure, string $side, string $view, array $filters, array $row, \Collection $cCustomer, string $search): string {

		$filtersBack = array_intersect_key($filters, ['date' => NULL]);

		if($row['eThirdParty']->notEmpty() and $cCustomer->offsetExists($row['eThirdParty']['id'])) {
			$tools = '<a href="'.\selling\CustomerUi::url($cCustomer[$row['eThirdParty']['id']]).'?tab=invoices" class="btn btn-outline-secondary">'.\Asset::icon('receipt').' '.s("Factures de vente").'</a> ';
		} else {
			$tools = '';
		}

		// Le PDF d'un tiers est son grand livre, quelle que soit la lecture d'où l'on vient.
		$tools .= $this->getPdf($eStructure, $side, ThirdPartyBalanceLib::VIEW_BOOK, ['thirdParty' => $row['key']] + $filters);

		return \main\DesignUi::getPageHeader(
			self::getRowName($row).\financialYear\FinancialYearUi::getAccrualBeta(),
			context: \structure\StructureUi::getSelectedFinancialYear($eStructure),
			back: self::urlFiltered($eStructure, $side, $view, $filtersBack),
			tools: $tools,
			search: $search
		);

	}

	/**
	 * Les onglets et les sous-onglets des deux lectures des balances sont des liens : chaque lecture a
	 * son adresse, et passer de l'une à l'autre garde ce que la recherche a posé. Le grand livre des
	 * tiers n'en a pas, son côté se choisit dans ses pages voisines.
	 */
	public function getTabs(\structure\Structure $eStructure, string $side, string $view, array $filters): string {

		$sides = [
			ThirdPartyBalanceLib::CUSTOMER => s("Clients"),
			ThirdPartyBalanceLib::SUPPLIER => s("Fournisseurs"),
		];

		$views = [
			ThirdPartyBalanceLib::VIEW_BALANCE => s("Soldes"),
			ThirdPartyBalanceLib::VIEW_AGED => s("Ancienneté"),
		];

		// Les tiers soldés ne se lisent que dans les soldes : tant qu'ils sont affichés, l'ancienneté
		// ne se propose pas, plutôt que d'y mener en perdant ce que la recherche a posé.
		if(array_key_exists('settled', $filters)) {
			unset($views[ThirdPartyBalanceLib::VIEW_AGED]);
		}

		$tabs = '';

		foreach($sides as $sideCurrent => $label) {

			$tabs .= '<a href="'.self::urlFiltered($eStructure, $sideCurrent, $view, $filters).'" class="tab-item '.($sideCurrent === $side ? 'selected' : '').'">';
				$tabs .= '<div class="text-center">';
					$tabs .= $label;
					$tabs .= '<br /><small><span style="font-weight: lighter" class="opacity-75">('.implode(', ', ThirdPartyBalanceLib::ACCOUNT_CLASSES[$sideCurrent]).')</span></small>';
				$tabs .= '</div>';
			$tabs .= '</a>';

		}

		$panels = '';

		// Une lecture seule ne se choisit pas : sa rangée ne s'affiche pas.
		if(count($views) > 1) {

			$panels .= '<div class="tab-panel selected">';
				$panels .= '<div class="tabs">';
					$panels .= '<div class="tabs-item tabs-sub">';

						foreach($views as $viewCurrent => $label) {
							$panels .= '<a href="'.self::urlFiltered($eStructure, $side, $viewCurrent, $filters).'" class="tab-item '.($viewCurrent === $view ? 'selected' : '').'">'.$label.'</a>';
						}

					$panels .= '</div>';
				$panels .= '</div>';
			$panels .= '</div>';

		}

		return \main\DesignUi::getPageTabs($tabs, panels: $panels);

	}

	/**
	 * La recherche : un champ unique où l'on désigne un tiers, une date d'arrêté, et selon l'écran
	 * l'affichage des tiers soldés ou des écritures lettrées. En navigation et non en local, parce
	 * qu'une date d'arrêté change les montants eux-mêmes : la page recalcule.
	 *
	 * Désigner un tiers ouvre ses écritures. Il se pose en jeton bien que le titre le nomme : retirer
	 * le jeton ramène à la liste sans perdre la date d'arrêté ni les autres critères posés, là où le
	 * retour du titre ne garde que la date.
	 */
	public function getOmnibox(
		\structure\Structure $eStructure,
		string $side,
		string $view,
		array $rowsAll,
		array $situationChoices,
		?string $key,
		bool $hasSettled,
		bool $hasLettered,
		array $filters,
		int $count
	): string {

		// Le côté et la lecture sont l'écran, pas des critères : ils restent dans l'adresse de la liste.
		return \main\OmniboxUi::getFromSearch(
			new \Search(['thirdParty' => $key] + $filters),
			self::getSearchFields($rowsAll, $situationChoices, $hasSettled, $hasLettered, $filters),
			self::urlFiltered($eStructure, $side, $view, []),
			placeholder: s("Tiers, date d'arrêté..."),
			count: ($key === NULL) ? s("{value} tiers", $count) : p("{value} écriture", "{value} écritures", $count)
		);

	}

	/**
	 * L'ordre est celui du déroulant. Un tiers se trouve en tapant son nom ; l'arrêté, les tiers soldés et les
	 * écritures lettrées ne se devinent pas, ils passent donc devant une famille qui peut compter des centaines
	 * d'entrées et dont le composant ne montre que les premières.
	 */
	public static function getSearchFields(array $rowsAll, array $situationChoices, bool $hasSettled, bool $hasLettered, array $filters): array {

		$fields = [];

		if($hasSettled) {
			$fields[] = [
				'name' => 'settled',
				'group' => s("Tiers soldés"),
				'values' => ['1' => s("Afficher les tiers soldés")],
				'tokens' => ['1' => s("Avec les tiers soldés")],
			];
		}

		if($hasLettered) {
			$fields[] = [
				'name' => 'lettered',
				'group' => s("Écritures lettrées"),
				'values' => ['1' => s("Afficher les écritures lettrées")],
				'tokens' => ['1' => s("Avec les écritures lettrées")],
			];
		}

		$dates = [];

		foreach($situationChoices as $date) {
			$dates[$date] = \util\DateUi::numeric($date);
		}

		// Une date d'arrêté posée à la main dans l'adresse est admise par la page : son jeton doit
		// pouvoir se nommer même si elle n'est pas une fin de mois.
		if(array_key_exists('date', $filters)) {
			$dates[$filters['date']] ??= \util\DateUi::numeric($filters['date']);
		}

		$fields[] = [
			'name' => 'date',
			'group' => s("Situation au"),
			'values' => $dates,
			'tokens' => array_map(fn(string $date) => s("Au {value}", $date), $dates),
		];

		$thirdParties = [];
		$thirdPartiesToken = [];

		foreach($rowsAll as $row) {
			$thirdParties[$row['key']] = ($row['name'] === NULL) ? implode(', ', $row['accounts']) : $row['name'].' '.implode(', ', $row['accounts']);
			$thirdPartiesToken[$row['key']] = $row['name'] ?? implode(', ', $row['accounts']);
		}

		$fields[] = [
			'name' => 'thirdParty',
			'group' => s("Tiers"),
			'values' => $thirdParties,
			'tokens' => $thirdPartiesToken,
		];

		return $fields;

	}

	public function getList(
		\structure\Structure $eStructure,
		string $side,
		string $view,
		string $situationDate,
		array $rows,
		array $rowsAll,
		array $books,
		array $totals,
		array $filters
	): string {

		if($rowsAll === []) {

			return \main\DesignUi::getBlockEmpty(match($side) {
				ThirdPartyBalanceLib::CUSTOMER => s("Aucune écriture sur les comptes clients au {value}", \util\DateUi::numeric($situationDate)),
				ThirdPartyBalanceLib::SUPPLIER => s("Aucune écriture sur les comptes fournisseurs au {value}", \util\DateUi::numeric($situationDate)),
			});

		}

		if($view === ThirdPartyBalanceLib::VIEW_BOOK) {
			return $this->getBook($eStructure, $side, $situationDate, $rowsAll, $books, $totals, $filters);
		}

		if($rows === []) {

			// Le constat et le geste qui en sort tiennent dans le même bloc : sans lui, l'écran est une impasse.
			// Les tiers soldés ne se lisent que dans les soldes : depuis l'ancienneté, le geste y mène.
			return \main\DesignUi::getBlockEmpty(
				match($side) {
					ThirdPartyBalanceLib::CUSTOMER => s("Tous les clients sont soldés au {value}", \util\DateUi::numeric($situationDate)),
					ThirdPartyBalanceLib::SUPPLIER => s("Tous les fournisseurs sont soldés au {value}", \util\DateUi::numeric($situationDate)),
				},
				buttons: '<a href="'.self::urlFiltered($eStructure, $side, ThirdPartyBalanceLib::VIEW_BALANCE, $filters + ['settled' => '1']).'" class="btn btn-primary">'.s("Afficher les tiers soldés").'</a>'
			);

		}

		return match($view) {
			ThirdPartyBalanceLib::VIEW_BALANCE => $this->getBalance($eStructure, $side, $situationDate, $rows, $totals, $filters),
			ThirdPartyBalanceLib::VIEW_AGED => $this->getAged($eStructure, $side, $situationDate, $rows, $totals, $filters),
		};

	}

	/**
	 * Les mouvements et le solde de chaque tiers, colonne pour colonne comme la balance générale. Le
	 * sens du solde se lit à sa colonne, il ne se marque donc pas.
	 */
	protected function getBalance(\structure\Structure $eStructure, string $side, string $situationDate, array $rows, array $totals, array $filters): string {

		$h = '<div class="stick-sm">';

			$h .= '<table class="tr-even tr-hover">';

				$h .= '<thead class="thead-sticky">';
					$h .= '<tr>';
						$h .= '<th rowspan="2" class="td-vertical-align-middle">'.s("Tiers").'</th>';
						$h .= '<th rowspan="2" class="td-vertical-align-middle hide-sm-down">'.s("Compte").'</th>';
						$h .= '<th colspan="2" class="text-center hide-xs-down">'.s("Totaux").'</th>';
						$h .= '<th colspan="2" class="text-center">'.s("Soldes au {value}", \util\DateUi::numeric($situationDate)).'</th>';
					$h .= '</tr>';
					$h .= '<tr>';
						$h .= '<th class="text-end hide-xs-down">'.s("Débit").'</th>';
						$h .= '<th class="text-end hide-xs-down">'.s("Crédit").'</th>';
						$h .= '<th class="text-end">'.s("Débit").'</th>';
						$h .= '<th class="text-end">'.s("Crédit").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';

					foreach($rows as $row) {

						$h .= '<tr>';
							$h .= '<td>'.$this->getName($eStructure, $side, ThirdPartyBalanceLib::VIEW_BALANCE, $filters, $row).'</td>';
							$h .= '<td class="hide-sm-down">'.$this->getAccounts($eStructure, $row).'</td>';
							$h .= '<td class="text-end t-highlight hide-xs-down">'.\util\TextUi::money($row['debit']).'</td>';
							$h .= '<td class="text-end t-highlight hide-xs-down">'.\util\TextUi::money($row['credit']).'</td>';
							[$balanceDebit, $balanceCredit] = self::getBalanceAmounts($row);
							$h .= '<td class="text-end t-highlight">'.$balanceDebit.'</td>';
							$h .= '<td class="text-end t-highlight">'.$balanceCredit.'</td>';
						$h .= '</tr>';

					}

					$h .= '<tr class="tr-bold">';
						$h .= '<td>'.s("Total").'</td>';
						$h .= '<td class="hide-sm-down"></td>';
						$h .= '<td class="text-end t-highlight hide-xs-down">'.\util\TextUi::money($totals['debit']).'</td>';
						$h .= '<td class="text-end t-highlight hide-xs-down">'.\util\TextUi::money($totals['credit']).'</td>';
						$h .= '<td class="text-end t-highlight">'.\util\TextUi::money($totals['balanceDebit']).'</td>';
						$h .= '<td class="text-end t-highlight">'.\util\TextUi::money($totals['balanceCredit']).'</td>';
					$h .= '</tr>';

				$h .= '</tbody>';

			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Ce qui reste dû par tranche de retard. Sous 767 px il ne reste que le tiers et son solde : les
	 * tranches sont le détail d'un montant, et cinq colonnes de montants ne tiennent pas à 360 px.
	 */
	protected function getAged(\structure\Structure $eStructure, string $side, string $situationDate, array $rows, array $totals, array $filters): string {

		$ages = [
			s("Non échu"),
			s("1 à 30 j"),
			s("31 à 60 j"),
			s("61 à 90 j"),
			s("Plus de 90 j"),
		];

		$reverse = match($side) {
			ThirdPartyBalanceLib::CUSTOMER => s("Solde créditeur"),
			ThirdPartyBalanceLib::SUPPLIER => s("Solde débiteur"),
		};

		$h = '<div class="stick-sm">';

			$h .= '<table class="tr-even tr-hover">';

				$h .= '<thead class="thead-sticky">';
					$h .= '<tr>';
						$h .= '<th>'.s("Tiers").'</th>';
						$h .= '<th class="hide-sm-down">'.s("Compte").'</th>';
						foreach($ages as $age) {
							$h .= '<th class="text-end hide-sm-down">'.$age.'</th>';
						}
						$h .= '<th class="text-end">'.s("Solde au {value}", \util\DateUi::numeric($situationDate)).'</th>';
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';

					foreach($rows as $row) {

						$h .= '<tr>';
							$h .= '<td>';
								$h .= $this->getName($eStructure, $side, ThirdPartyBalanceLib::VIEW_AGED, $filters, $row);
								if($row['balance'] < 0) {
									$h .= ' <span class="badge badge-neutral">'.$reverse.'</span>';
								}
							$h .= '</td>';
							$h .= '<td class="hide-sm-down">'.$this->getAccounts($eStructure, $row).'</td>';
							foreach($row['ages'] as $value) {
								$h .= '<td class="text-end hide-sm-down">'.\util\TextUi::money($value).'</td>';
							}
							$h .= '<td class="text-end t-highlight"><b>'.\util\TextUi::money($row['balance']).'</b></td>';
						$h .= '</tr>';

					}

					$h .= '<tr class="tr-bold">';
						$h .= '<td>'.s("Total").'</td>';
						$h .= '<td class="hide-sm-down"></td>';
						foreach($totals['ages'] as $value) {
							$h .= '<td class="text-end hide-sm-down">'.\util\TextUi::money($value).'</td>';
						}
						$h .= '<td class="text-end t-highlight">'.\util\TextUi::money($totals['balance']).'</td>';
					$h .= '</tr>';

				$h .= '</tbody>';

			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le nom ouvre les écritures du tiers, à la même date d'arrêté, et avec les écritures lettrées
	 * quand le grand livre les montre. Un compte sans fiche s'ouvre aussi, c'est le seul moyen de lire
	 * ce qu'il porte.
	 */
	protected function getName(\structure\Structure $eStructure, string $side, string $view, array $filters, array $row): string {

		$filtersThirdParty = ['thirdParty' => $row['key']] + array_intersect_key($filters, ['date' => NULL, 'lettered' => NULL]);

		return '<a href="'.self::urlFiltered($eStructure, $side, $view, $filtersThirdParty).'">'.self::getRowName($row).'</a>';

	}

	/**
	 * Le point de clôture des tiers anciens (bout 38), tel que ClosingLib::getChecks() le pose : les lignes
	 * que ThirdPartyBalanceLib::getOverdue() a rendues et le seuil en jours. Chaque ligne mène à
	 * l'ancienneté de son tiers, du côté où il se trouve et arrêtée au dernier jour de l'exercice, la date
	 * où la clôture l'a lu : arrêté au jour même, l'onglet rangerait ses lignes dans d'autres tranches que
	 * celles que le point annonce.
	 */
	public function listOverdueForClosing(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $check): string {

		$sides = [
			ThirdPartyBalanceLib::CUSTOMER => s("Client"),
			ThirdPartyBalanceLib::SUPPLIER => s("Fournisseur"),
		];

		$h = '<div class="mt-1">';

			$h .= '<table class="tr-even tr-hover">';

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th>'.s("Tiers").'</th>';
						$h .= '<th></th>';
						$h .= '<th>'.s("Numéro de compte").'</th>';
						$h .= '<th class="text-end">'.s("Solde").'</th>';
						$h .= '<th class="text-end">'.s("Plus de {value} jours", $check['overdueDays']).'</th>';
						$h .= '<th></th>';
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';

				foreach($check['overdueThirdParties'] as $row) {

					$url = self::urlFiltered($eStructure, $row['side'], ThirdPartyBalanceLib::VIEW_AGED, ['thirdParty' => $row['key'], 'date' => $eFinancialYear['endDate']]);

					$h .= '<tr>';
						$h .= '<td>'.self::getRowName($row).'</td>';
						$h .= '<td>'.$sides[$row['side']].'</td>';
						$h .= '<td>'.encode(implode(', ', $row['accounts'])).'</td>';
						$h .= '<td class="text-end">'.\util\TextUi::money($row['balance']).'</td>';
						$h .= '<td class="text-end t-highlight">'.\util\TextUi::money($row['overdue']).'</td>';
						$h .= '<td class="text-center td-min-content"><a class="btn btn-xs btn-outline-primary" href="'.$url.'">'.s("Voir").'</a></td>';
					$h .= '</tr>';

				}

				$h .= '</tbody>';

			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	/** Le nom d'un tiers, que les PDF reprennent : un compte sans fiche se nomme par son numéro. */
	public static function getRowName(array $row): string {

		if($row['name'] === NULL) {
			return s("Compte {value}", encode(implode(', ', $row['accounts'])));
		}

		return encode($row['name']);

	}

	/**
	 * Les écritures d'un tiers, sur le modèle du grand livre : l'échéance en plus, le tiers en moins.
	 * La pièce d'une écriture née d'un document mène à ce document, les autres au livre journal comme
	 * au grand livre.
	 *
	 * La colonne « Lettre » n'existe qu'avec les écritures lettrées, ou dès qu'une écriture ouverte porte
	 * la lettre d'un groupe partiel : sans elles, aucune ligne affichée n'en porte. `$canLetter`
	 * (bout 22) pose les cases du lettrage manuel sur les écritures ouvertes et fait de chaque lettre un
	 * menu qui délettre ; sans lui la lettre reste un repère. La case d'une écriture d'un groupe partiel
	 * coche tout son groupe (`data-lettering`).
	 */
	public function getOperations(\structure\Structure $eStructure, string $side, string $view, string $situationDate, array $filters, array $row, array $book, bool $canLetter): string {

		$withLettering = (array_key_exists('lettered', $filters) or $book['hasPartial']);
		$columnsLettering = $withLettering ? 1 : 0;

		// Un tiers dont tout est lettré n'a rien à cocher : la colonne des cases et la barre s'effacent.
		$withBoxes = ($canLetter and $book['hasOpen']);

		if($book['count'] === 0) {

			// Un tiers ne figure dans la liste que par ses écritures : un livre vide ici n'a que des lignes lettrées.
			$filtersLettered = ['thirdParty' => $row['key']] + $filters + ['lettered' => '1'];

			return \main\DesignUi::getBlockEmpty(
				s("Toutes les écritures de ce tiers sont lettrées au {value}", \util\DateUi::numeric($situationDate)),
				buttons: '<a href="'.self::urlFiltered($eStructure, $side, $view, $filtersLettered).'" class="btn btn-primary">'.s("Afficher les écritures lettrées").'</a>'
			);

		}

		if($withBoxes) {
			\Asset::css('journal', 'thirdPartyBalance.css');
			\Asset::js('journal', 'thirdPartyBalance.js');
		}

		$form = new \util\FormUi();

		$posts = 'post-side="'.$side.'" post-view="'.$view.'" post-third-party="'.encode($row['key']).'"';

		$h = '<div class="stick-sm">';

			$h .= '<table class="tr-hover"'.($withBoxes ? ' id="journal-third-party-lettering" data-batch="#batch-lettering" onrender="JournalThirdPartyLettering.update()"' : '').'>';

				$h .= '<thead class="thead-sticky">';
					$h .= $this->getHeadLine($withLettering, $withBoxes);
				$h .= '</thead>';

				$h .= '<tbody>';

					foreach($book['accounts'] as $account) {

						if($withBoxes) {

							$box = '';

							if($account['hasOpen']) {
								$box .= '<label>';
									$box .= $form->inputCheckbox(NULL, '1', [
										'class' => 'batch-all',
										'data-account' => $account['accountLabel'],
										'oninput' => 'JournalThirdPartyLettering.changeAccount(this)',
									]);
								$box .= '</label>';
							}

						} else {
							$box = NULL;
						}

						$h .= $this->getTitleLine($this->getAccountTitle($account), $columnsLettering, $box);

						foreach($account['lines'] as $line) {

							if($withBoxes) {

								$box = '';

								// La lettre portée par la ligne décide, et non celle que la date d'arrêté laisse voir.
								if($line['eOperation']['letteredAt'] === NULL) {
									$box .= '<label>';
										$box .= $form->inputCheckbox('batch[]', $line['eOperation']['id'], [
											'data-batch' => 'accept-letter',
											'data-batch-amount' => $line['amount'],
											'data-account' => $account['accountLabel'],
											'data-lettering' => $line['eOperation']['lettering'] ?? '',
											'oninput' => 'JournalThirdPartyLettering.changeLine(this)',
										]);
									$box .= '</label>';
								}

							} else {
								$box = NULL;
							}

							$h .= $this->getLine($eStructure, $line, $book, $withLettering, $posts, $canLetter, $box);

						}

					}

					$h .= $this->getTotalLine($this->getBalanceLabel($book), $book, $columnsLettering, $withBoxes, 'tr-bold');

				$h .= '</tbody>';

			$h .= '</table>';

		$h .= '</div>';

		if($withBoxes) {
			$h .= $this->getBatch($eStructure, $posts);
		}

		return $h;

	}

	/**
	 * Le grand livre des tiers (lot C) : la vue d'un tiers étendue à tous ceux du côté, sans les cases
	 * du lettrage, qui se fait tiers par tiers. Un bloc par tiers, ouvert par son nom, qui mène à sa
	 * vue, et fermé par son solde, puis le total du côté. Les tiers sans fiche passent devant, dans
	 * l'ordre de la liste.
	 *
	 * Un tiers qui porte plusieurs comptes (401 et 404) les reprend un par un, chacun avec son solde
	 * progressif, comme dans sa vue.
	 */
	protected function getBook(\structure\Structure $eStructure, string $side, string $situationDate, array $rowsAll, array $books, array $totals, array $filters): string {

		if($books === []) {

			// Un tiers ne figure dans la liste que par ses écritures : sans livre affiché, il n'y a que des lignes lettrées.
			return \main\DesignUi::getBlockEmpty(
				match($side) {
					ThirdPartyBalanceLib::CUSTOMER => s("Toutes les écritures des clients sont lettrées au {value}", \util\DateUi::numeric($situationDate)),
					ThirdPartyBalanceLib::SUPPLIER => s("Toutes les écritures des fournisseurs sont lettrées au {value}", \util\DateUi::numeric($situationDate)),
				},
				buttons: '<a href="'.self::urlFiltered($eStructure, $side, ThirdPartyBalanceLib::VIEW_BOOK, $filters + ['lettered' => '1']).'" class="btn btn-primary">'.s("Afficher les écritures lettrées").'</a>'
			);

		}

		$withLettering = (array_key_exists('lettered', $filters) or array_any($books, fn(array $book) => $book['hasPartial']));
		$columnsLettering = $withLettering ? 1 : 0;

		$h = '<div class="stick-sm">';

			$h .= '<table class="tr-hover">';

				$h .= '<thead class="thead-sticky">';
					$h .= $this->getHeadLine($withLettering, FALSE);
				$h .= '</thead>';

				$h .= '<tbody>';

					foreach($books as $key => $book) {

						$row = $rowsAll[$key];

						$title = $this->getName($eStructure, $side, ThirdPartyBalanceLib::VIEW_BOOK, $filters, $row);

						if($row['name'] !== NULL) {
							// Le compte part à la ligne avec le point qui le sépare du nom, jamais seul.
							$title .= '&nbsp;<span class="color-muted">·&nbsp;'.encode(implode(', ', $row['accounts'])).'</span>';
						}

						$h .= $this->getTitleLine($title, $columnsLettering, NULL);

						foreach($book['accounts'] as $account) {

							if(count($book['accounts']) > 1) {
								$h .= $this->getTitleLine($this->getAccountTitle($account), $columnsLettering, NULL);
							}

							foreach($account['lines'] as $line) {
								$h .= $this->getLine($eStructure, $line, $book, $withLettering, '', FALSE, NULL);
							}

						}

						$h .= $this->getTotalLine($this->getBalanceLabel($book), $book, $columnsLettering, FALSE, 'tr-bold');

					}

					$label = match($side) {
						ThirdPartyBalanceLib::CUSTOMER => s("Total des clients"),
						ThirdPartyBalanceLib::SUPPLIER => s("Total des fournisseurs"),
					};

					// En capitales, comme le total général du bilan : il se distingue des soldes de chaque tiers, en gras eux aussi.
					$h .= $this->getTotalLine($label, $totals, $columnsLettering, FALSE, 'tr-bold tr-upper');

				$h .= '</tbody>';

			$h .= '</table>';

		$h .= '</div>';

		return $h;

	}

	/** L'intitulé des colonnes des écritures, que la vue d'un tiers et le grand livre des tiers partagent. */
	protected function getHeadLine(bool $withLettering, bool $withBoxes): string {

		$h = '<tr>';
			if($withBoxes) {
				$h .= '<th class="td-min-content"></th>';
			}
			$h .= '<th>'.s("Date").'</th>';
			$h .= '<th class="hide-sm-down">'.s("Pièce").'</th>';
			$h .= '<th>'.s("Description").'</th>';
			$h .= '<th class="hide-sm-down">'.s("Échéance").'</th>';
			if($withLettering) {
				$h .= '<th>'.s("Lettre").'</th>';
			}
			$h .= '<th class="text-end hide-md-up">'.s("Montant").'</th>';
			$h .= '<th class="text-end hide-sm-down">'.s("Débit (D)").'</th>';
			$h .= '<th class="text-end hide-sm-down">'.s("Crédit (C)").'</th>';
			$h .= '<th class="text-end hide-xs-down">'.s("Solde progressif").'</th>';
			$h .= '<th class="td-min-content"></th>';
		$h .= '</tr>';

		return $h;

	}

	protected function getAccountTitle(array $account): string {

		if($account['name'] === NULL) {
			return encode($account['accountLabel']);
		}

		return s("{class} - {description}", [
			'class' => encode($account['accountLabel']),
			'description' => encode($account['name']),
		]);

	}

	/** Un intertitre. `$box` est le contenu de la cellule des cases, NULL quand la table n'en a pas. */
	protected function getTitleLine(string $title, int $columnsLettering, ?string $box): string {

		$h = '<tr class="tr-title">';
			if($box !== NULL) {
				$h .= '<td class="td-min-content batch-checkbox">'.$box.'</td>';
			}
			// La cellule des écrans étroits passe devant : le retrait de gauche d'une table
			// est celui de sa première cellule, masquée ou non.
			$h .= '<td colspan="'.(2 + $columnsLettering).'" class="hide-md-up">'.$title.'</td>';
			$h .= '<td class="hide-sm-down"></td>';
			$h .= '<td colspan="'.(3 + $columnsLettering).'" class="hide-sm-down">'.$title.'</td>';
			$h .= '<td class="t-highlight hide-md-up"></td>';
			$h .= '<td class="t-highlight hide-sm-down"></td>';
			$h .= '<td class="t-highlight hide-sm-down"></td>';
			$h .= '<td class="t-highlight hide-xs-down"></td>';
			$h .= '<td></td>';
		$h .= '</tr>';

		return $h;

	}

	/** Une écriture. `$box` est le contenu de la cellule des cases, NULL quand la table n'en a pas. */
	protected function getLine(\structure\Structure $eStructure, array $line, array $book, bool $withLettering, string $posts, bool $canLetter, ?string $box): string {

		$h = '<tr class="tr-border-bottom">';
			if($box !== NULL) {
				$h .= '<td class="td-min-content batch-checkbox">'.$box.'</td>';
			}
			$h .= '<td class="td-vertical-align-top">'.\util\DateUi::numeric($line['eOperation']['date']).'</td>';
			// La pièce mène au groupe d'écritures de la ligne au livre journal, là où menait le rouage
			// (retour du 21/09/2026, qui revient sur la retouche du 20/09 où la pièce était du texte).
			$document = $line['eOperation']['document'] === NULL ? IncomeBookUi::getDocument($line['eOperation']) : '<a href="'.\structure\StructureUi::urlJournal($eStructure).'/livre-journal?hash='.$line['eOperation']['hash'].'">'.encode($line['eOperation']['document']).'</a>';
			$h .= '<td class="td-vertical-align-top hide-sm-down">'.$document.'</td>';
			$h .= '<td>';
				$h .= encode($line['eOperation']['description']);
				// La colonne « Pièce » s'efface sous 768 px : la pièce passe sous la description.
				if($line['eOperation']['document'] !== NULL) {
					$h .= '<div class="hide-md-up font-sm color-muted">'.$document.'</div>';
				}
			$h .= '</td>';
			$h .= '<td class="hide-sm-down">'.($line['dueDate'] === NULL ? '' : \util\DateUi::numeric($line['dueDate'])).'</td>';
			if($withLettering) {
				$h .= '<td>';
					if($line['lettering'] !== NULL) {
						$h .= $this->getLettering($eStructure, $line['lettering'], $book['letterings'][$line['lettering']], $posts, $canLetter);
					}
				$h .= '</td>';
			}
			$h .= '<td class="text-end t-highlight hide-md-up">'.\util\TextUi::money($line['amount']).'</td>';
			$h .= '<td class="text-end t-highlight hide-sm-down">'.($line['debit'] === NULL ? '' : \util\TextUi::money($line['debit'])).'</td>';
			$h .= '<td class="text-end t-highlight hide-sm-down">'.($line['credit'] === NULL ? '' : \util\TextUi::money($line['credit'])).'</td>';
			$h .= '<td class="text-end t-highlight util-annotation hide-xs-down"><i>'.\util\TextUi::money($line['balance']).'</i></td>';
			$h .= '<td class="td-vertical-align-top td-min-content">'.$this->getActions($eStructure, $line).'</td>';
		$h .= '</tr>';

		return $h;

	}

	/** Un pied : les mouvements et le solde d'un tiers, ou du côté entier. */
	protected function getTotalLine(string $label, array $totals, int $columnsLettering, bool $withBoxes, string $class): string {

		$h = '<tr class="'.$class.'">';
			if($withBoxes) {
				$h .= '<td></td>';
			}
			$h .= '<td colspan="'.(2 + $columnsLettering).'" class="hide-md-up">'.$label.'</td>';
			$h .= '<td class="hide-sm-down"></td>';
			$h .= '<td colspan="'.(3 + $columnsLettering).'" class="text-end hide-sm-down">'.$label.'</td>';
			$h .= '<td class="text-end t-highlight hide-md-up">'.\util\TextUi::money($totals['balance']).'</td>';
			$h .= '<td class="text-end t-highlight hide-sm-down">'.\util\TextUi::money($totals['debit']).'</td>';
			$h .= '<td class="text-end t-highlight hide-sm-down">'.\util\TextUi::money($totals['credit']).'</td>';
			$h .= '<td class="text-end t-highlight hide-xs-down">'.\util\TextUi::money($totals['balance']).'</td>';
			$h .= '<td></td>';
		$h .= '</tr>';

		return $h;

	}

	protected function getBalanceLabel(array $book): string {

		if($book['balanceDebit'] > 0) {
			return s("Solde débiteur");
		} else if($book['balanceCredit'] > 0) {
			return s("Solde créditeur");
		} else {
			return s("Soldé");
		}

	}

	/**
	 * La lettre d'une écriture. Avec le droit de délettrer, elle ouvre un menu, et le chevron du
	 * bouton dit qu'elle s'ouvre (arbitrage du 20/09/2026) ; sans lui, elle reste un repère. Le menu
	 * d'un groupe partiel dit ce qui en reste à régler ou ce qui a été réglé en trop, la barre du
	 * lettrage n'en donnant pas le sens (arbitrage du 04/10/2026).
	 */
	protected function getLettering(\structure\Structure $eStructure, string $lettering, array $group, string $posts, bool $canLetter): string {

		if($canLetter === FALSE) {
			return '<span class="badge badge-reference">'.encode($lettering).'</span>';
		}

		$confirm = p(
			"Délettrer cette écriture ? Elle redeviendra à lettrer.",
			"Délettrer ces {value} écritures ? Elles redeviendront à lettrer.",
			$group['count']
		);

		$h = '<a class="btn btn-badge btn-xs badge badge-reference dropdown-toggle" data-dropdown="bottom-start">'.encode($lettering).'</a>';
		$h .= '<div class="dropdown-list">';
			$h .= '<div class="dropdown-title">'.self::getLetteringTitle($lettering, $group).'</div>';
			$h .= '<div class="dropdown-block">'.self::getLetteringGroup($group).'</div>';
			$h .= '<a data-ajax="'.self::url($eStructure).':doUnletter" '.$posts.' post-lettering="'.encode($lettering).'" data-confirm="'.$confirm.'" class="dropdown-item">';
				$h .= p("Délettrer cette écriture", "Délettrer ces {value} écritures", $group['count']);
			$h .= '</a>';
		$h .= '</div>';

		return $h;

	}

	/** Le titre du menu d'une lettre, que la liste des opérations bancaires reprend. */
	public static function getLetteringTitle(string $lettering, array $group): string {

		if($group['letteredAt'] === NULL) {
			return s("Lettrage partiel {value}", encode($lettering));
		}

		return s("Lettrage {value}", encode($lettering));

	}

	/** Ce que le menu d'une lettre dit de son groupe, que la liste des opérations bancaires reprend. */
	public static function getLetteringGroup(array $group): string {

		if($group['letteredAt'] !== NULL) {
			return p("{value} écriture, soldée le {date}", "{value} écritures, soldées le {date}", $group['count'], ['date' => \util\DateUi::numeric($group['letteredAt'])]);
		}

		if($group['due'] > 0) {
			return p("{value} écriture, {amount} restent à régler", "{value} écritures, {amount} restent à régler", $group['count'], ['amount' => \util\TextUi::money($group['due'])]);
		}

		return p("{value} écriture, {amount} réglés en trop", "{value} écritures, {amount} réglés en trop", $group['count'], ['amount' => \util\TextUi::money(-1 * $group['due'])]);

	}

	/**
	 * La barre du lettrage manuel : l'écart des écritures cochées, et le geste, que
	 * `JournalThirdPartyLettering.update()` allume sur au moins deux écritures qui ne sont pas déjà
	 * exactement un groupe partiel, et lit « Lettrer partiellement » tant qu'il reste à régler. Un
	 * trop-perçu se lettre en entier, le dernier règlement étant coupé (`LetteringLib`). Le serveur
	 * refuse le reste de toute façon (`LetteringLib::letter()`).
	 */
	protected function getBatch(\structure\Structure $eStructure, string $posts): string {

		$menu = '<div class="batch-amount batch-item">';
			$menu .= '<span><span class="batch-item-number"></span></span>';
			$menu .= '<span>'.s("Écart").'</span>';
		$menu .= '</div>';

		$menu .= '<a data-ajax="'.self::url($eStructure).':doLetter" '.$posts.' data-batch-test="accept-letter" data-batch-contains="post" class="batch-item disabled" id="batch-lettering-letter" data-label-settled="'.s("Lettrer").'" data-label-partial="'.s("Lettrer partiellement").'">';
			$menu .= \Asset::icon('link-45deg');
			$menu .= '<span>'.s("Lettrer").'</span>';
		$menu .= '</a>';

		return \util\BatchUi::group('batch-lettering', $menu, title: s("Pour les écritures sélectionnées"), hide: 'JournalThirdPartyLettering.hide()');

	}

	/**
	 * Le rouage d'une écriture : son groupe d'écritures au livre journal, et le document dont elle est
	 * la pièce ou le règlement, quand il y en a un. Depuis le 21/09/2026 la pièce de la ligne mène
	 * elle-même au livre journal, et le rouage disparaît quand il n'aurait que cela à proposer
	 * (retour de recette) ; il reste sur une écriture sans pièce, seule voie vers ses écritures.
	 */
	protected function getActions(\structure\Structure $eStructure, array $line): string {

		if($line['eOperation']['document'] !== NULL and $line['eInvoice']->empty() and $line['eSale']->empty() and $line['eInvoicing']->empty()) {
			return '';
		}

		$items = '<a href="'.\structure\StructureUi::urlJournal($eStructure).'/livre-journal?hash='.$line['eOperation']['hash'].'" class="dropdown-item">'.s("Voir les écritures comptables").'</a>';

		if($line['eInvoice']->notEmpty()) {
			$items .= '<a href="'.\selling\InvoiceUi::url($line['eInvoice']).'" class="dropdown-item">'.s("Voir la facture").'</a>';
		} else if($line['eSale']->notEmpty()) {
			$items .= '<a href="'.\selling\SaleUi::url($line['eSale']).'" class="dropdown-item">'.s("Voir la vente").'</a>';
		} else if($line['eInvoicing']->notEmpty()) {
			$items .= '<a href="'.\invoicing\InvoicingUi::url($line['eInvoicing']).'" class="dropdown-item">'.s("Voir la facture électronique").'</a>';
		}

		return \main\DesignUi::getGear($items, encode($line['eOperation']['document'] ?? $line['eOperation']['description']), 'btn-xs');

	}

	protected function getAccounts(\structure\Structure $eStructure, array $row): string {

		$links = [];

		foreach($row['accounts'] as $accountLabel) {

			$arguments = ['accountLabel' => $accountLabel];

			if($row['eThirdParty']->notEmpty()) {
				$arguments['thirdParty'] = $row['eThirdParty']['id'];
			}

			$links[] = '<a href="'.\structure\StructureUi::urlJournal($eStructure).'/grand-livre?'.http_build_query($arguments).'" class="color-muted font-sm">'.encode($accountLabel).'</a>';

		}

		return implode(', ', $links);

	}

	/**
	 * Le solde d'un tiers en deux cellules, débiteur puis créditeur : un seul sens porte le montant, la cellule de l'autre sens reste
	 * vide. Un tiers soldé n'a pas de sens : il écrit 0 une seule fois, au débit. L'écran et le PDF des soldes l'appellent tous deux.
	 */
	public static function getBalanceAmounts(array $row): array {

		if($row['balance'] === 0.0) {
			return [\util\TextUi::money(0.0), ''];
		}

		return [
			($row['balanceDebit'] !== 0.0) ? \util\TextUi::money($row['balanceDebit']) : '',
			($row['balanceCredit'] !== 0.0) ? \util\TextUi::money($row['balanceCredit']) : '',
		];

	}

	public static function urlFiltered(\structure\Structure $eStructure, string $side, string $view, array $filters, \financialYear\FinancialYear $eFinancialYear = new \financialYear\FinancialYear()): string {

		$arguments = [];

		// Le côté et la lecture par défaut ne s'écrivent pas dans l'adresse.
		if($side !== ThirdPartyBalanceLib::CUSTOMER) {
			$arguments['side'] = $side;
		}

		if($view !== ThirdPartyBalanceLib::VIEW_BALANCE) {
			$arguments['view'] = $view;
		}

		$arguments += $filters;

		if($arguments === []) {
			return self::url($eStructure, $eFinancialYear);
		}

		return self::url($eStructure, $eFinancialYear).'?'.http_build_query($arguments);

	}

}
?>
