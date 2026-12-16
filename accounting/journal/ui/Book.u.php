<?php
namespace journal;

class BookUi {

	/** Les dates d'arrêté posées en pastilles avant « Autre mois », les plus récentes. */
	const OMNIBOX_MONTHS_SHOWN = 5;

	public function __construct() {
		\Asset::css('journal', 'journal.css');
		\Asset::css('company', 'company.css');
	}

	public function getEmpty(bool $canCreate): string {

		$buttons = '';

		if($canCreate) {
			$buttons .= '<a href="'.\structure\StructureUi::urlConnected('/journal/operation:create').'" class="btn btn-primary">'.s("Enregistrer une écriture").'</a>';
		}

		return \main\DesignUi::getBlockEmpty(
			s("Il n'y a aucune écriture comptable sur cet exercice"),
			s("Le grand livre se construit à partir des écritures comptables de votre <link>livre-journal</link>.", ['link' => '<a href="'.\structure\StructureUi::urlJournal().'/livre-journal">']),
			$buttons
		);

	}

	/**
	 * Le retour du grand livre vers la question de la revue manuelle qui l'a ouvert sur un compte, et
	 * dont il rouvre le panneau. La question dit seule d'où l'on vient : la réécriture des écrans de
	 * structure pose son propre `origin=internal`, qui recouvre celui qu'un lien y mettrait.
	 */
	public static function getReviewUrl(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, ?string $question): string {

		return ($question === NULL) ? '' : \financialYear\ReviewUi::urlBack($eStructure, $eFinancialYear, $question);

	}

	/** À l'engagement, le grand livre des clients et celui des fournisseurs sont ses pages voisines (arbitrage du 09/10/2026). */
	public function getBookTitle(\structure\Structure $eStructure, \financialYear\Document $eDocument, array $filters, string $search = '', string $back = ''): string {

		$type = \financialYear\DocumentLib::BOOK.($filters === [] ? '' : '&'.http_build_query($filters));

		if($eStructure['eFinancialYear']->isAccrualEnabled()) {
			$pages = new \main\DesignUi()->getPages(ThirdPartyBalanceUi::getBookPages($eStructure, ThirdPartyBalanceUi::PAGE_BOOK));
		} else {
			$pages = '';
		}

		return \main\DesignUi::getPageHeader(
			s("Le grand livre"),
			context: \structure\StructureUi::getSelectedFinancialYear($eStructure),
			back: $back,
			tools: new \financialYear\DocumentUi()->getPdfLink($eStructure, $eDocument, $type),
			pages: $pages,
			search: $search
		);

	}

	private static function getBookHead(bool $withLettering, bool $sizer = FALSE): string {

		$h = '<div class="util-table-head'.($sizer ? ' journal-book-sizer' : '').'">';
			$h .= '<div class="journal-book-date">'.s("Date").'</div>';
			$h .= '<div class="journal-book-document hide-sm-down">'.s("Pièce").'</div>';
			$h .= '<div class="journal-book-third">'.s("Tiers").'</div>';
			$h .= '<div class="journal-book-label">'.s("Description").'</div>';
			if($withLettering) {
				$h .= '<div class="journal-book-lettering">'.s("Lettre").'</div>';
			}
			$h .= '<div class="journal-book-amount text-end hide-md-up">'.s("Montant").'</div>';
			$h .= '<div class="journal-book-debit util-table-veil text-end hide-sm-down">'.s("Débit (D)").'</div>';
			$h .= '<div class="journal-book-credit util-table-veil text-end hide-sm-down">'.s("Crédit (C)").'</div>';
			$h .= '<div class="journal-book-balance util-table-veil text-end">'.s("Solde progressif").'</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * L'en-tête du grand-livre imprimé, calé sur celui de la balance : une seule
	 * ligne, les colonnes de montants à droite.
	 *
	 * Distinct de `getBookHead()`, qui sert l'écran : celui-ci porte des
	 * colonnes masquées selon la largeur, qui n'ont pas de sens sur du papier.
	 */
	public static function getPdfTHead(bool $withLettering): string {

		$h = '<tr>';
			$h .= '<th>'.s("Date").'</th>';
			$h .= '<th>'.s("Pièce").'</th>';
			$h .= '<th>'.s("Tiers").'</th>';
			$h .= '<th>'.s("Description").'</th>';
			if($withLettering) {
				$h .= '<th>'.s("Lettre").'</th>';
			}
			$h .= '<th class="text-end">'.s("Débit").'</th>';
			$h .= '<th class="text-end">'.s("Crédit").'</th>';
			$h .= '<th class="text-end">'.s("Solde").'</th>';
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Les écritures groupées par compte.
	 *
	 * Le compte ouvre son bloc en intertitre, comme la classe ouvre le sien dans la
	 * balance, et le referme par ses totaux. Les deux lignes de pied du document
	 * précédent, un total puis une phrase donnant le sens du solde, n'en font plus
	 * qu'une : le signe du solde dit déjà s'il est débiteur ou créditeur.
	 */
	public static function getPdfTBody(\Collection $cOperation, bool $withLettering): string {

		$book = \journal\OperationLib::groupForBook($cOperation, $withLettering);
		$columns = $withLettering ? 5 : 4;

		$h = '';

		foreach($book['accounts'] as $account) {

			$h .= '<tr class="overview_group-total tr-bold">';
				$h .= '<td colspan="'.($columns + 3).'">';
					if($account['label'] !== NULL) {
						$h .= encode($account['account'].' · '.$account['label']);
					} else {
						$h .= encode($account['account']);
					}
				$h .= '</td>';
			$h .= '</tr>';

			foreach($account['operations'] as $operation) {

				$h .= '<tr class="pdf-tr-ml-1">';

					$h .= '<td>'.\util\DateUi::numeric($operation['date']).'</td>';
					$h .= '<td>'.encode($operation['document']).'</td>';
					$h .= '<td>'.encode($operation['thirdPartyName'] ?? '').'</td>';
					$h .= '<td>'.encode($operation['description']).'</td>';
					if($withLettering) {
						$h .= '<td>'.($operation['lettering']['group'] !== NULL ? encode($operation['lettering']['group']['lettering']).($operation['lettering']['isLate'] ? '*' : '') : '').'</td>';
					}
					$h .= '<td class="text-end">'.($operation['debit'] !== NULL ? \util\TextUi::money($operation['debit']) : '').'</td>';
					$h .= '<td class="text-end">'.($operation['credit'] !== NULL ? \util\TextUi::money($operation['credit']) : '').'</td>';
					$h .= '<td class="text-end">'.\util\TextUi::money($operation['balance']).'</td>';

				$h .= '</tr>';

			}

			$h .= self::getPdfSubTotal($account['account'], $account['debit'], $account['credit'], $account['balance'], $columns);

		}

		$h .= '<tr class="overview_line tr-bold pdf-tr-title text-upper">';
			$h .= '<td colspan="'.$columns.'">'.s("Totaux").'</td>';
			$h .= '<td class="text-end">'.\util\TextUi::money($book['debit']).'</td>';
			$h .= '<td class="text-end">'.\util\TextUi::money($book['credit']).'</td>';
			$h .= '<td class="text-end">'.\util\TextUi::money($book['balance']).'</td>';
		$h .= '</tr>';

		return $h;

	}


	private static function getPdfSubTotal(string $accountLabel, float $debit, float $credit, float $balance, int $columns): string {

		$h = '<tr class="tr-bold">';
			$h .= '<td colspan="'.$columns.'">'.s("Total du compte {class}", ['class' => $accountLabel]).'</td>';
			$h .= '<td class="text-end">'.\util\TextUi::money($debit).'</td>';
			$h .= '<td class="text-end">'.\util\TextUi::money($credit).'</td>';
			$h .= '<td class="text-end">'.\util\TextUi::money($balance).'</td>';
		$h .= '</tr>';

		return $h;

	}

	/** Les emprunts signés du compte et ce que leurs tableaux disent devoir au jour où le grand livre s'arrête. */
	private static function getLoans(\structure\Structure $eStructure, array $remaining): string {

		$links = $remaining['cLoan']->makeArray(fn(\loan\Loan $eLoan) => '<a href="'.\loan\LoanUi::url($eLoan, $eStructure).'" class="journal-book-loan">'.encode($eLoan['name']).'</a>');

		return '<span class="util-presentation-detail font-sm ml-2">'.\Asset::icon('bank').' '.s("{loans}, {value} restant dû au {date}", ['loans' => implode(', ', $links), 'value' => \util\TextUi::money($remaining['remaining']), 'date' => \util\DateUi::numeric($remaining['date'])]).'</span>';

	}

	/**
	 * Chaque compte se pose en grilles de `BookLib::CHUNK` écritures au plus (`BookLib::chunk()`). Dans une
	 * page confinée (`BookLib::prepareChunks()`), le navigateur ne les met en page qu'à l'approche de l'écran
	 * (`.journal-book-confined`, journal.css). En une seule grille, le grand livre d'un exercice de quelques
	 * milliers d'écritures était remis en page en entier à chaque police chargée et à chaque changement de
	 * largeur : de 220 à 480 ms à chaque fois pour 5 000 écritures (mesuré le 2026-12-03). Un compte en une
	 * seule grille reportait ce coût au défilement, d'où les tranches. L'intertitre ouvre la première tranche
	 * d'un compte et ses totaux ferment la dernière : une tranche du milieu n'a que des écritures.
	 *
	 * Une grille confinée ne connaît que son propre contenu : chacune reçoit donc, sans hauteur, l'en-tête et les
	 * valeurs les plus larges du livre (`BookLib::getWidest()`), qui donnent à toutes les mêmes colonnes. Hors
	 * du confinement, les grilles reprennent les colonnes du livre (subgrid) et se passent de ces rangs.
	 * Ces rangs comptent dans l'alternance des fonds, qui se compte par grille : un rang vide la décale
	 * quand il le faut, pour que deux rangs voisins ne portent jamais le même fond d'une grille à la suivante.
	 * Au téléphone, le second rang du total de chaque compte est caché mais compte encore : après un nombre
	 * impair de comptes, la grille inverse ses fonds (`journal-book-account-shifted`, journal.css).
	 *
	 * Le dernier enfant d'une grille prend les coins bas (`.util-table > *:last-child`) : l'en-tête sans
	 * hauteur finit chaque grille, sauf la dernière du livre, dont le dernier rang visible garde ainsi ses coins.
	 * Au téléphone, quand un compte filtre le livre, le second rang du total, caché, finit la dernière grille :
	 * le premier prend alors les coins à sa place (journal.css).
	 */
	private static function getBookBody(
		\structure\Structure $eStructure,
		array $book,
		\financialYear\FinancialYear $eFinancialYear,
		bool $withLettering
	): string {

		[$sizer, $sizerRows] = $book['confined'] ? self::getBookSizer($eStructure, $eFinancialYear, $book['widest'], $withLettering) : ['', 0];
		$sizerHead = self::getBookHead($withLettering, sizer: TRUE);

		$h = '';
		$rows = 0;
		$accounts = 0;
		$last = array_key_last($book['accounts']);

		foreach($book['accounts'] as $key => $account) {

			$chunkLast = array_key_last($account['chunks']);

			foreach($account['chunks'] as $chunk => $operations) {

				$isFirst = ($chunk === 0);
				$isLast = ($chunk === $chunkLast);
				$isBookLast = ($isLast and $key === $last);

				// Les rangs visibles de la grille, intertitre compris, qui estiment sa hauteur avant qu'elle soit mise en page.
				$visible = count($operations) + ($isFirst ? 1 : 0) + ($isLast ? 2 : 0) + (($isBookLast and $book['hasBalance']) ? 1 : 0);
				$style = $book['confined'] ? ' style="--journal-book-rows: '.$visible.'"' : '';

				$h .= '<div class="util-table util-table-even util-table-hover journal-book journal-book-account'.(($accounts % 2 === 1) ? ' journal-book-account-shifted' : '').'"'.$style.'>';

					$h .= $sizer;

					if(($rows + $sizerRows) % 2 === 1) {
						$h .= '<div class="util-table-row journal-book-sizer"></div>';
					}

					if($isFirst) {

						$h .= '<div class="util-table-title">';
							if($account['label'] !== NULL) {
								$h .= s("{class} - {description}", [
									'class' => $account['account'],
									'description' => $account['label'],
								]);
							} else {
								$h .= encode($account['account']);
							}
							if(isset($book['loans'][$account['account']])) {
								$h .= self::getLoans($eStructure, $book['loans'][$account['account']]);
							}
						$h .= '</div>';

					}

					foreach($operations as $operation) {
						$h .= self::getBookRow($eStructure, $eFinancialYear, $operation, $withLettering);
					}

					if($isBookLast) {
						$h .= $sizerHead;
					}

					if($isLast) {
						$h .= self::getSubTotal($account['account'], $account['debit'], $account['credit'], $account['balance']);
					}

					if($isBookLast === FALSE) {
						$h .= $sizerHead;
					}

					if($isBookLast and $book['hasBalance']) {
						$h .= self::getTotal($book['debit'], $book['credit'], $book['balance']);
					}

				$h .= '</div>';

				$rows += count($operations) + ($isLast ? 2 : 0);

			}

			$accounts++;

		}

		return $h;

	}

	/**
	 * Les rangs sans hauteur qui règlent les colonnes d'une grille du grand livre sur les valeurs les plus larges,
	 * et leur nombre, qui compte dans l'alternance des fonds.
	 */
	private static function getBookSizer(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $widest, bool $withLettering): array {

		$h = '';

		foreach($widest['operations'] as $operation) {
			$h .= self::getBookRow($eStructure, $eFinancialYear, $operation, $withLettering, sizer: TRUE);
		}

		$h .= self::getSubTotal('', $widest['debit'], $widest['credit'], $widest['balance'], sizer: TRUE);

		$rows = count($widest['operations']) + 2;

		// La première pièce est déjà dans les écritures ci-dessus.
		foreach(array_slice($widest['documents'], 1) as $document) {
			$h .= '<div class="util-table-row journal-book-sizer">'.self::getBookDocument($eStructure, $eFinancialYear, $document).'</div>';
			$rows++;
		}

		foreach($widest['operationsLettering'] as $operation) {
			$h .= '<div class="util-table-row journal-book-sizer"><div class="journal-book-lettering">'.self::getLettering($eStructure, $eFinancialYear, $operation).'</div></div>';
			$rows++;
		}

		return [$h, $rows];

	}

	private static function getTotal(float $debit, float $credit, float $balance): string {

		$h = '<div class="util-table-row journal-book-total journal-book-grand-total">';
			$h .= '<div class="journal-book-total-label text-end">'.s("Solde").'</div>';
			$h .= '<div class="journal-book-amount text-end hide-md-up">'.\util\TextUi::money($balance).'</div>';
			$h .= '<div class="journal-book-debit util-table-veil text-end hide-sm-down">'.($debit > $credit ? \util\TextUi::money(abs($balance)) : '').'</div>';
			$h .= '<div class="journal-book-credit util-table-veil text-end hide-sm-down">'.($debit <= $credit ? \util\TextUi::money(abs($balance)) : '').'</div>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * @param array $book Les comptes d'une page du grand livre (`BookLib::paginate()`), les valeurs les plus larges de chaque colonne (`BookLib::getWidest()`) et la présence du solde du livre, à la fin de la dernière page (`BookLib::hasBalance()`).
	 */
	public function getBook(
		\structure\Structure $eStructure,
		array $book,
		\financialYear\FinancialYear $eFinancialYear,
		bool $withLettering
	): string {

		if($book['accounts'] === []) {
			return new JournalUi()->getNoResult();
		}

		$h = '<div class="util-table util-table-sticky journal-book'.($book['confined'] ? ' journal-book-confined' : '').'">';
			$h .= self::getBookHead($withLettering);
			if($book['confined']) {
				$h .= self::getBookSizer($eStructure, $eFinancialYear, $book['widest'], $withLettering)[0];
			}
			$h .= self::getBookBody($eStructure, $book, $eFinancialYear, $withLettering);
		$h .= '</div>';

		return $h;

	}

	private static function getBookDocument(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, ?string $document): string {

		$query = [
			'document' => $document,
			'financialYear' => $eFinancialYear['id'],
		];

		return '<div class="journal-book-document hide-sm-down"><a href="'.\structure\StructureUi::urlJournal($eStructure).'/livre-journal?'.http_build_query($query).'">'.encode($document).'</a></div>';

	}

	private static function getBookRow(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $operation, bool $withLettering, bool $sizer = FALSE): string {

		$h = '<div class="util-table-row'.($sizer ? ' journal-book-sizer' : '').'">';

			$h .= '<div class="journal-book-date">';
				$h .= \util\DateUi::numeric($operation['date']);
			$h .= '</div>';

			$h .= self::getBookDocument($eStructure, $eFinancialYear, $operation['document']);

			$h .= '<div class="journal-book-third">';
				if($operation['thirdParty'] !== NULL) {
					$h .= '<a href="'.\structure\StructureUi::urlConnected('/thirdParty/:view').'&id='.$operation['thirdParty'].'">';
						$h .= encode($operation['thirdPartyName'] ?? '');
					$h .= '</a>';
				}
			$h .= '</div>';

			$h .= '<div class="journal-book-label">';
				$h .= encode($operation['description']);
			$h .= '</div>';

			if($withLettering) {
				$h .= '<div class="journal-book-lettering">';
					$h .= self::getLettering($eStructure, $eFinancialYear, $operation);
				$h .= '</div>';
			}

			$h .= '<div class="journal-book-amount text-end hide-md-up">';
				$h .= \util\TextUi::money($operation['debit'] ?? -1 * $operation['credit']);
			$h .= '</div>';

			$h .= '<div class="journal-book-debit util-table-veil text-end hide-sm-down">';
				$h .= $operation['debit'] !== NULL ? \util\TextUi::money($operation['debit']) : '';
			$h .= '</div>';

			$h .= '<div class="journal-book-credit util-table-veil text-end hide-sm-down">';
				$h .= $operation['credit'] !== NULL ? \util\TextUi::money($operation['credit']) : '';
			$h .= '</div>';

			$h .= '<div class="journal-book-balance util-table-veil text-end util-annotation">';
				$h .= '<i>'.\util\TextUi::money($operation['balance']).'</i>';
			$h .= '</div>';

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le grand livre d'un compte en raccourci, pour le panneau d'une question de revue : ses trois
	 * premières écritures, ses deux dernières, et son total.
	 */
	public function getExtract(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $account): string {

		$operations = $account['operations'];
		$hidden = count($operations) - 5;

		$h = '<div class="util-table util-table-even util-table-hover journal-book">';

			$h .= self::getBookHead(FALSE);

			if($hidden > 0) {

				foreach(array_slice($operations, 0, 3) as $operation) {
					$h .= self::getBookRow($eStructure, $eFinancialYear, $operation, FALSE);
				}

				$h .= '<div class="util-table-row journal-book-hidden">';
					$h .= '<div class="color-muted text-center">'.p("{value} autre écriture", "{value} autres écritures", $hidden).'</div>';
				$h .= '</div>';

				foreach(array_slice($operations, -2) as $operation) {
					$h .= self::getBookRow($eStructure, $eFinancialYear, $operation, FALSE);
				}

			} else {

				foreach($operations as $operation) {
					$h .= self::getBookRow($eStructure, $eFinancialYear, $operation, FALSE);
				}

			}

			$h .= self::getSubTotal($account['account'], $account['debit'], $account['credit'], $account['balance']);

		$h .= '</div>';

		return $h;

	}

	private static function getSubTotal(string $class, float $debit, float $credit, float $balance, bool $sizer = FALSE): string {

		$h = '<div class="util-table-row journal-book-total'.($sizer ? ' journal-book-sizer' : '').'">';
			$h .= '<div class="journal-book-total-label text-end">'.s("Total pour le compte {class}", ['class' => $class]).'</div>';
			$h .= '<div class="journal-book-amount text-end hide-md-up">'.\util\TextUi::money($balance).'</div>';
			$h .= '<div class="journal-book-debit util-table-veil text-end hide-sm-down">'.\util\TextUi::money($debit).'</div>';
			$h .= '<div class="journal-book-credit util-table-veil text-end hide-sm-down">'.\util\TextUi::money($credit).'</div>';
			$h .= '<div class="journal-book-balance util-table-veil text-end color-muted font-sm"><i>'.\util\TextUi::money($balance).'</i></div>';
		$h .= '</div>';

		$h .= '<div class="util-table-row journal-book-total hide-sm-down'.($sizer ? ' journal-book-sizer' : '').'">';
			$h .= '<div class="journal-book-total-label text-end">';
				if($balance < 0) {
					$h .= s("Solde créditeur pour le compte {class}", ['class' => $class]);
				} else if($balance > 0) {
					$h .= s("Solde débiteur pour le compte {class}", ['class' => $class]);
				} else {
					$h .= s("Solde nul pour le compte {class}", ['class' => $class]);
				}
			$h .= '</div>';
			$h .= '<div class="journal-book-debit util-table-veil"></div>';
			$h .= '<div class="journal-book-credit util-table-veil"></div>';
			$h .= '<div class="journal-book-balance util-table-veil text-end color-muted font-sm"><i>'.\util\TextUi::money($balance).'</i></div>';
		$h .= '</div>';

		return $h;

	}

	/*
	 * La recherche du grand livre et la lettre de chaque écriture (lots A et B du chantier engagement,
	 * planche « lettrage au grand livre » arbitrée le 06/10/2026).
	 *
	 * La recherche est l'omnibox du livre-journal et des comptes de tiers : le compte, le tiers, l'état
	 * de lettrage et la date d'arrêté s'y posent en jetons, et chaque jeton se retire seul.
	 */

	public static function url(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $filters): string {
		return \structure\StructureUi::urlJournal($eStructure, $eFinancialYear).'/grand-livre'.($filters === [] ? '' : '?'.http_build_query($filters));
	}

	/** Les familles de critères, dans l'ordre où les jetons se lisent. La clé est le paramètre de l'adresse. */
	public static function getOmniboxGroups(): array {

		return [
			'accountLabel' => s("Compte"),
			'thirdParty' => s("Tiers"),
			'lettering' => s("Lettrage"),
			'date' => s("Arrêté au"),
		];

	}

	/** Une seule source pour le déroulant, le jeton et le titre du PDF. */
	public static function getLetteringLabels(): array {

		return [
			BookLib::LETTERED => s("Lettrées"),
			BookLib::UNLETTERED => s("Non lettrées"),
			BookLib::PARTIAL => s("Partiellement lettrées"),
		];

	}

	public function getOmnibox(
		\structure\Structure $eStructure,
		\financialYear\FinancialYear $eFinancialYear,
		array $filters,
		\thirdParty\ThirdParty $eThirdParty,
		int $count
	): string {

		$groups = self::getOmniboxGroups();

		$tokens = [];

		foreach(array_intersect_key($groups, $filters) as $criterion => $group) {

			$value = $filters[$criterion];

			$tokens[] = [
				'group' => $group,
				'value' => $criterion.':'.$value,
				'label' => match($criterion) {
					'accountLabel' => (mb_strlen($value) >= 8) ? $value : s("Comptes {value}", $value),
					'thirdParty' => $eThirdParty['name'],
					'lettering' => self::getLetteringLabels()[$value],
					'date' => s("Au {value}", \util\DateUi::numeric($value)),
				},
				'url' => self::url($eStructure, $eFinancialYear, array_diff_key($filters, [$criterion => NULL])),
			];

		}

		return \main\OmniboxUi::get(
			suggestionsUrl: '/journal/book:query',
			// L'exercice voyage d'ordinaire dans le chemin, que la source de suggestions n'a pas : sans
			// lui elle retomberait sur le dernier exercice que le membre a ouvert.
			suggestionsBody: ['structure' => $eStructure['id'], 'financialYear' => $eFinancialYear['id']] + $filters,
			tokens: $tokens,
			placeholder: $eFinancialYear->isAccrualEnabled() ? s("Compte, tiers, lettrage...") : s("Compte, tiers..."),
			count: p("{value} écriture", "{value} écritures", $count),
			clear: ($filters === []) ? NULL : self::url($eStructure, $eFinancialYear, []),
			folded: TRUE,
			chips: [$groups['lettering'], $groups['date']],
			familyAside: TRUE
		);

	}

	/**
	 * Ce que la recherche propose pour ce qui est tapé. L'état de lettrage passe avant les comptes et les
	 * tiers quand rien n'est tapé : il ne se devine pas, alors qu'un compte ou un tiers se trouve en tapant
	 * son nom. La date d'arrêté ferme la liste, sa rangée de mois ne repoussant pas les autres familles.
	 */
	public function getOmniboxSuggestions(
		\structure\Structure $eStructure,
		\financialYear\FinancialYear $eFinancialYear,
		array $filters,
		array $accountLabels,
		\Collection $cThirdParty,
		array $dates,
		string $query
	): array {

		$groups = self::getOmniboxGroups();

		$needle = toFqn($query);
		$matches = fn(string $label) => ($needle === '' or str_contains(toFqn($label), $needle));

		$suggestions = [];

		$add = function(string $criterion, string $value, string $label) use (&$suggestions, $groups, $eStructure, $eFinancialYear, $filters) {

			// L'état de lettrage déjà posé reste cerné à sa place, en puce, et mène à la liste sans lui, comme son jeton ; un
			// compte, un tiers ou une date déjà posés ne se proposent plus.
			$isSelected = (($filters[$criterion] ?? NULL) === $value);

			if($isSelected and $criterion !== 'lettering') {
				return;
			}

			$suggestion = [
				'group' => $groups[$criterion],
				'value' => $criterion.':'.$value,
				'label' => $label,
				'url' => self::url($eStructure, $eFinancialYear, $isSelected ? array_diff_key($filters, [$criterion => NULL]) : array_merge($filters, [$criterion => $value])),
			];

			if($isSelected) {
				$suggestion['selected'] = TRUE;
			}

			// La marque de l'état, celle de son badge : lettré en vert, partiellement en orange.
			$tint = ($criterion === 'lettering') ? match($value) {
				BookLib::LETTERED => 'badge-success',
				BookLib::PARTIAL => 'badge-warning',
				BookLib::UNLETTERED => NULL,
			} : NULL;

			if($tint !== NULL) {
				$suggestion['tint'] = $tint;
			}

			$suggestions[] = $suggestion;

		};

		// L'état de lettrage vient en tête quand rien n'est tapé, comme l'état d'une vente : c'est le tri qu'on vient faire.
		// Devant du texte, les comptes passent d'abord, la touche Entrée retenant la première suggestion.
		$lettering = [];

		if($eFinancialYear->isAccrualEnabled()) {
			foreach(self::getLetteringLabels() as $value => $label) {
				if($matches($label)) {
					$lettering[] = [$value, $label];
				}
			}
		}

		if($query === '') {
			foreach($lettering as [$value, $label]) {
				$add('lettering', $value, $label);
			}
		}

		// Le préfixe avant les comptes eux-mêmes, comme sur le livre-journal : c'est la seule façon de
		// chercher une classe entière, et le déroulant ne montre que les premières entrées par famille.
		if(ctype_digit($query) and mb_strlen($query) < 8) {
			$add('accountLabel', $query, s("Tous les comptes {value}", $query));
		}

		foreach($accountLabels as $accountLabel => $accountDescription) {

			if(
				str_starts_with((string)$accountLabel, $query) or
				($accountDescription !== NULL and str_contains(toFqn($accountDescription), $needle))
			) {
				$add('accountLabel', (string)$accountLabel, trim($accountLabel.' '.$accountDescription));
			}

		}

		foreach($cThirdParty as $eThirdParty) {
			if($matches($eThirdParty['name'])) {
				$add('thirdParty', (string)$eThirdParty['id'], $eThirdParty['name']);
			}
		}

		if($query !== '') {
			foreach($lettering as [$value, $label]) {
				$add('lettering', $value, $label);
			}
		}

		// Une date d'arrêté par fin de mois écoulée : elles se lisent en mois, sur une rangée de pastilles de calendrier
		// suivie de « Autre mois », comme les périodes des autres recherches. Le mois retenu mène à la liste sans lui.
		$dateByMonth = [];
		$monthUrls = [];

		foreach($dates as $date) {
			$month = substr($date, 0, 7);
			$dateByMonth[$month] = $date;
			$monthUrls[$month] = self::url($eStructure, $eFinancialYear, (($filters['date'] ?? NULL) === $date) ? array_diff_key($filters, ['date' => NULL]) : array_merge($filters, ['date' => $date]));
		}

		array_push($suggestions, ...\main\OmniboxUi::getMonthSuggestions(
			$groups['date'],
			$monthUrls,
			isset($filters['date']) ? substr($filters['date'], 0, 7) : NULL,
			array_slice(array_keys($monthUrls), 0, self::OMNIBOX_MONTHS_SHOWN),
			self::url($eStructure, $eFinancialYear, $filters),
			$query,
			fn(string $month) => 'date:'.$dateByMonth[$month]
		));

		return $suggestions;

	}

	/**
	 * La lettre d'une écriture, en badge à menu comme sur la liste des opérations bancaires. L'étoile
	 * dit une lettre posée après la date d'arrêté ; le menu dit quand, et mène là où la lettre se lit :
	 * le compte du tiers, ou le grand livre de l'exercice suivant quand c'est son à-nouveau qui a été
	 * lettré.
	 */
	public static function getLettering(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $operation): string {

		$lettering = $operation['lettering'];
		$group = $lettering['group'];

		if($group === NULL) {
			return '';
		}

		$eFinancialYearLettered = $lettering['eFinancialYear'];
		$isNext = ($eFinancialYearLettered->is($eFinancialYear) === FALSE);

		$h = '<a class="btn btn-badge btn-xs badge badge-reference dropdown-toggle" data-dropdown="bottom-start">'.encode($group['lettering']).($lettering['isLate'] ? '*' : '').'</a>';
		$h .= '<div class="dropdown-list">';
			$h .= '<div class="dropdown-title">'.ThirdPartyBalanceUi::getLetteringTitle($group['lettering'], $group).'</div>';
			$h .= '<div class="dropdown-block">';
				$h .= encode($group['name']).'<br />';
				$h .= ThirdPartyBalanceUi::getLetteringGroup($group);
				if($isNext) {
					$h .= '<br />'.s("Lettrée dans l'exercice {value}.", $eFinancialYearLettered->getLabel());
				}
			$h .= '</div>';

			if($isNext) {

				$filters = array_filter([
					'accountLabel' => $operation['accountLabel'],
					'thirdParty' => $operation['thirdParty'],
				]);

				$h .= '<a href="'.self::url($eStructure, $eFinancialYearLettered, $filters).'" class="dropdown-item">'.s("Voir dans l'exercice {value}", $eFinancialYearLettered->getLabel()).'</a>';

			} else if($lettering['isThirdPartyAccount']) {

				$filters = ['thirdParty' => $group['key']];

				if($group['letteredAt'] !== NULL) {
					$filters['lettered'] = '1';
				}

				$h .= '<a href="'.ThirdPartyBalanceUi::urlFiltered($eStructure, $group['side'], ThirdPartyBalanceLib::VIEW_BALANCE, $filters, $group['eFinancialYear']).'" class="dropdown-item">'.s("Voir le compte de tiers").'</a>';

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Le titre du PDF dit le filtre de lettrage, puisque c'est ce qui en fait une justification du
	 * solde : « Grand-livre des écritures non lettrées au 31/12/2025 ». Sans filtre, il ne dit la date
	 * que si elle n'est pas la fin de l'exercice, que la période sous le titre donne déjà.
	 */
	public static function getPdfTitle(string $title, \financialYear\FinancialYear $eFinancialYear, ?string $lettering, string $date): string {

		$values = ['title' => $title, 'date' => \util\DateUi::numeric($date)];

		if($lettering === NULL) {
			return ($date === $eFinancialYear['endDate']) ? $title : s("{title} au {date}", $values);
		}

		return match($lettering) {
			BookLib::LETTERED => s("{title} des écritures lettrées au {date}", $values),
			BookLib::UNLETTERED => s("{title} des écritures non lettrées au {date}", $values),
			BookLib::PARTIAL => s("{title} des écritures partiellement lettrées au {date}", $values),
		};

	}

}

?>
