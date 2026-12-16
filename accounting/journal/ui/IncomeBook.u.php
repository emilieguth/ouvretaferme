<?php
namespace journal;

/**
 * Le livre-journal des recettes à l'écran et en PDF.
 *
 * L'écran met en tête le total de chaque catégorie avec sa case de la 2042-C-PRO, ce qu'on vient y
 * recopier, puis une section par catégorie avec ses lignes. Le PDF reprend le même ordre : une page de
 * récapitulatif, puis une catégorie par page.
 */
class IncomeBookUi {

	public function __construct() {
		\Asset::css('company', 'company.css');
		\Asset::css('journal', 'incomeBook.css');
	}

	public static function url(\structure\Structure $eStructure, int $year): string {
		return \structure\StructureUi::urlJournal($eStructure).'/livre-journal-des-recettes?year='.$year;
	}

	public function getHeader(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, int $year, array $years, bool $hasIncome, bool $isAncillary): string {

		return self::getEditionHeader(
			$eStructure,
			s("Le livre-journal des recettes {value}", $year).($isAncillary ? \account\AncillaryUi::getBetaStamp() : ''),
			$eFinancialYear,
			\financialYear\Document::getYearlyType(\financialYear\DocumentLib::INCOME_BOOK, $year),
			$hasIncome,
			$year,
			array_map(fn(int $yearAvailable) => [$yearAvailable, self::url($eStructure, $yearAvailable)], $years)
		);

	}

	/**
	 * L'en-tête commun des éditions du micro : le titre, le menu des années quand il y en a plusieurs, et le PDF
	 * seulement si l'édition a des lignes, comme le grand-livre sans écriture.
	 *
	 * @param array<array{int, string}> $years chaque année de l'édition avec l'adresse de sa page
	 */
	public static function getEditionHeader(\structure\Structure $eStructure, string $title, \financialYear\FinancialYear $eFinancialYear, string $type, bool $hasLines, int $year, array $years): string {

		$pages = [
			['title' => s("Changer d'année")],
		];

		foreach($years as [$yearAvailable, $url]) {
			$pages[] = [
				'url' => $url,
				'label' => s("Année {value}", $yearAvailable),
				'selected' => ($yearAvailable === $year),
			];
		}

		if($hasLines) {
			$tools = new \financialYear\DocumentUi()->getPdfButton($eFinancialYear, $type);
		} else {
			$tools = '';
		}

		return \main\DesignUi::getPageHeader(
			$title,
			back: \structure\StructureUi::urlOverview($eStructure),
			tools: $tools,
			pages: (count($years) > 1) ? new \main\DesignUi()->getPages($pages) : '',
		);

	}

	public function getCashPending(int $year, array $cashPending): string {

		if($cashPending['count'] === 0) {
			return '';
		}

		$h = '<p>'.p(
			"Elle totalise {amount} HT sur {year}. Le livre-journal ne compte que les recettes enregistrées en comptabilité.",
			"Elles totalisent {amount} HT sur {year}. Le livre-journal ne compte que les recettes enregistrées en comptabilité.",
			$cashPending['count'],
			['amount' => \util\TextUi::money($cashPending['amount']), 'year' => $year]
		).'</p>';
		$h .= '<a href="'.\structure\StructureUi::urlCash().'" class="btn btn-outline-primary">'.s("Ouvrir le cahier de caisse").'</a>';

		return \main\DesignUi::getAccentCard('todo', NULL, p("{value} recette du cahier de caisse n'est pas en comptabilité", "{value} recettes du cahier de caisse ne sont pas en comptabilité", $cashPending['count']), $h);

	}

	/**
	 * @param \financialYear\FinancialYear $eFinancialYearFirstMicro La première année au micro-BA que couvre l'année
	 * civile, avec ses créances à retirer (`firstMicroReceivables`), ou vide
	 */
	public function getBook(\structure\Structure $eStructure, int $year, array $book, \financialYear\FinancialYear $eFinancialYearFirstMicro = new \financialYear\FinancialYear()): string {

		if($book['sections'] === []) {
			return \main\DesignUi::getBlockEmpty(s("Aucune recette en {value}", $year));
		}

		$h = $this->getFigures($book);

		// La table des activités porte la mention du millésime, qui vaut aussi pour les cases des chiffres
		if($book['activities'] !== []) {
			$h .= self::getActivities($year, $book['activities']);
		} else {
			$h .= self::getVintage($year, '<div class="util-info">', '</div>');
		}

		$isNarrow = in_array(\account\Account::NON_COMMERCIAL, array_column($book['sections'], 'category'), TRUE);

		foreach($book['sections'] as $section) {
			$h .= $this->getSection($eStructure, $year, $section, $book, $isNarrow, $eFinancialYearFirstMicro);
		}

		return $h;

	}

	private function getFigures(array $book): string {

		$figures = [];

		foreach($book['sections'] as $section) {
			$box = self::getBox($section['category'], $book);
			$figures[] = \main\DesignUi::getFigure(\util\TextUi::money($section['total']), self::getCategoryName($section['category']), labelTop: TRUE, sublabel: ($box === NULL) ? '' : s("Case {value} de la 2042-C-PRO", $box));
		}

		return \main\DesignUi::getFigures($figures);

	}

	private function getSection(\structure\Structure $eStructure, int $year, array $section, array $book, bool $isNarrow, \financialYear\FinancialYear $eFinancialYearFirstMicro): string {

		$category = $section['category'];
		$isNonCommercial = ($category === \account\Account::NON_COMMERCIAL);

		$isAncillary = in_array($category, [IncomeBookLib::AGRICULTURAL, IncomeBookLib::MICRO_ENTREPRISE], TRUE) === FALSE;

		$h = '<h3 class="mt-2">'.self::getCategoryName($category).($isAncillary ? \account\AncillaryUi::getBetaStamp() : '').' '.\main\DesignUi::getCounter($section['cOperation']->count()).'</h3>';

		foreach(self::getHeadNotes($year, $section, $book) as $note) {
			$h .= \main\DesignUi::getCallout('info', $note);
		}

		if($category === IncomeBookLib::AGRICULTURAL and $eFinancialYearFirstMicro->notEmpty()) {
			$h .= new \taxReturn\TaxSystemChangeUi()->getFirstMicroBookBlock($eStructure, $eFinancialYearFirstMicro, $eFinancialYearFirstMicro['firstMicroReceivables']);
		}

		$h .= '<div class="stick-sm">';
			$h .= '<table class="tr-hover income-book-table'.($isNarrow ? ' income-book-table-narrow' : '').'">';

				$h .= '<colgroup>';
					$h .= '<col class="income-book-date"/>';
					$h .= '<col class="income-book-document hide-sm-down"/>';
					$h .= '<col/>';
					$h .= '<col class="income-book-third-party hide-sm-down"/>';
					if($isNonCommercial) {
						$h .= '<col class="income-book-payment hide-sm-down"/>';
					}
					$h .= '<col class="income-book-amount"/>';
				$h .= '</colgroup>';

				$h .= '<thead class="thead-sticky">';
					$h .= '<tr>';
						$h .= '<th class="td-min-content">'.s("Date").'</th>';
						$h .= '<th class="hide-sm-down">'.s("Pièce").'</th>';
						$h .= '<th>'.s("Libellé").'</th>';
						$h .= '<th class="hide-sm-down">'.s("Client").'</th>';
						if($isNonCommercial) {
							$h .= '<th class="hide-sm-down">'.s("Versement").'</th>';
						}
						$h .= '<th class="td-min-content text-end">'.s("Montant HT").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';

					foreach($section['cOperation'] as $eOperation) {

						$h .= '<tr class="tr-border-bottom">';
							$h .= '<td>'.\util\DateUi::numeric($eOperation['date']).'</td>';
							$h .= '<td class="hide-sm-down">'.self::getDocument($eOperation).'</td>';
							$h .= '<td>'.encode($eOperation['description']).'</td>';
							$h .= '<td class="hide-sm-down">'.self::getThirdParty($eOperation, $isNonCommercial).'</td>';
							if($isNonCommercial) {
								$h .= '<td class="hide-sm-down">'.self::getPaymentMethod($eOperation).'</td>';
							}
							$h .= '<td class="text-end t-highlight">'.\util\TextUi::money($eOperation['income']).'</td>';
						$h .= '</tr>';

					}

					$h .= '<tr class="tr-bold">';
						$h .= '<td></td>';
						$h .= '<td class="hide-sm-down"></td>';
						$h .= '<td class="text-end">'.s("Total").'</td>';
						$h .= '<td class="hide-sm-down"></td>';
						if($isNonCommercial) {
							$h .= '<td class="hide-sm-down"></td>';
						}
						$h .= '<td class="text-end t-highlight">'.\util\TextUi::money($section['total']).'</td>';
					$h .= '</tr>';

				$h .= '</tbody>';

			$h .= '</table>';
		$h .= '</div>';

		$content = '';

		foreach(self::getReminders($section, $book) as $reminder) {
			$content .= '<p>'.$reminder.'</p>';
		}

		$h .= \main\DesignUi::getCallout('info', $content);

		return $h;

	}

	public function getPdf(\structure\Structure $eStructure, int $year, array $book): string {

		\Asset::css('financialYear', 'pdf.css');

		$title = new \financialYear\PdfUi()->getTitle(\financialYear\Document::getYearlyType(\financialYear\DocumentLib::INCOME_BOOK, $year), $book['isProvisional']);
		$period = s("Année civile {year}, du {start} au {end}", [
			'year' => $year,
			'start' => \util\DateUi::numeric($book['startDate']),
			'end' => \util\DateUi::numeric($book['endDate']),
		]);

		// Un exercice ouvert propose le PDF de chacune de ses années, y compris une année encore sans recette
		$h = ($book['sections'] === []) ? '<div>' : '<div class="util-print-break-after">';

			$h .= \main\PdfUi::getHeader();
			$h .= \main\PdfUi::getStructure($eStructure, $title, $period);

			if($book['sections'] === []) {
				$h .= '<div class="pdf-note">'.s("Aucune recette en {value}", $year).'</div>';
			} else {

				$h .= '<table class="pdf-table-bordered">';

					$h .= '<thead>';
						$h .= '<tr>';
							$h .= '<th>'.s("Catégorie de revenu").'</th>';
							$h .= '<th>'.s("Case de la 2042-C-PRO").'</th>';
							$h .= '<th class="text-end">'.s("Recettes").'</th>';
							$h .= '<th class="text-end">'.s("Total HT").'</th>';
						$h .= '</tr>';
					$h .= '</thead>';

					$h .= '<tbody>';
						foreach($book['sections'] as $section) {
							$h .= '<tr>';
								$h .= '<td>'.self::getCategoryName($section['category']).'</td>';
								$h .= '<td>'.self::getBox($section['category'], $book).'</td>';
								$h .= '<td class="text-end">'.$section['cOperation']->count().'</td>';
								$h .= '<td class="text-end">'.\util\TextUi::money($section['total']).'</td>';
							$h .= '</tr>';
						}
					$h .= '</tbody>';

				$h .= '</table>';

				$h .= self::getVintage($year, '<div class="pdf-note">', '</div>');

			}

			$h .= self::getPdfFooter($eStructure);

		$h .= '</div>';

		$position = 0;

		foreach($book['sections'] as $section) {

			$position++;
			$isLast = ($position === count($book['sections']));

			$h .= $isLast ? '<div>' : '<div class="util-print-break-after">';
				$h .= $this->getPdfSection($eStructure, $year, $title, $period, $section, $book);
			$h .= '</div>';

		}

		return $h;

	}

	private function getPdfSection(\structure\Structure $eStructure, int $year, string $title, string $period, array $section, array $book): string {

		$category = $section['category'];
		$isNonCommercial = ($category === \account\Account::NON_COMMERCIAL);

		$h = \main\PdfUi::getHeader();
		$h .= \main\PdfUi::getStructure($eStructure, $title, self::getCategoryName($category).' · '.$period);

		$box = self::getBox($category, $book);

		$figures = [[\util\TextUi::money($section['total']), s("Total des recettes")]];

		if($box !== NULL) {
			$figures[] = [$box, s("Case de la 2042-C-PRO")];
		}

		$figures[] = [$section['cOperation']->count(), s("Recettes")];

		$h .= \main\PdfUi::getFigures($figures);

		foreach(self::getHeadNotes($year, $section, $book) as $note) {
			$h .= '<div class="pdf-note">'.$note.'</div>';
		}

		$h .= '<table class="pdf-table-bordered">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Date").'</th>';
					$h .= '<th>'.s("Pièce").'</th>';
					$h .= '<th>'.s("Libellé").'</th>';
					$h .= '<th>'.s("Client").'</th>';
					if($isNonCommercial) {
						$h .= '<th>'.s("Versement").'</th>';
					}
					$h .= '<th class="text-end">'.s("Montant HT").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($section['cOperation'] as $eOperation) {
					$h .= '<tr>';
						$h .= '<td>'.\util\DateUi::numeric($eOperation['date']).'</td>';
						$h .= '<td>'.self::getDocument($eOperation).'</td>';
						$h .= '<td>'.encode($eOperation['description']).'</td>';
						$h .= '<td>'.self::getThirdParty($eOperation, $isNonCommercial).'</td>';
						if($isNonCommercial) {
							$h .= '<td>'.self::getPaymentMethod($eOperation).'</td>';
						}
						$h .= '<td class="text-end">'.\util\TextUi::money($eOperation['income']).'</td>';
					$h .= '</tr>';
				}

				$h .= '<tr class="tr-bold pdf-tr-title">';
					$h .= '<td colspan="'.($isNonCommercial ? 5 : 4).'">'.s("Total").'</td>';
					$h .= '<td class="text-end">'.\util\TextUi::money($section['total']).'</td>';
				$h .= '</tr>';

			$h .= '</tbody>';

		$h .= '</table>';

		foreach(self::getReminders($section, $book) as $reminder) {
			$h .= '<div class="pdf-note">'.$reminder.'</div>';
		}

		$h .= self::getPdfFooter($eStructure);

		return $h;

	}

	/** La pagination vient du `footerTemplate` de Puppeteer, comme au grand-livre. */
	public static function getPdfFooter(\structure\Structure $eStructure): string {

		return \main\PdfUi::getFooter(
			$eStructure,
			note: s("Document établi le {date}, non attesté par un expert-comptable.", ['date' => \util\DateUi::numeric(\Clock::date(), \util\DateUi::DATE)])
		);

	}

	/**
	 * Ce que l'en-tête d'une section dit de la tenue et des manques : le changement de tenue en section
	 * commerciale, la datation à l'engagement en Agricole et en Non commerciale, les seules qui se comptent
	 * encaissées, et les recettes sans client ou sans versement en Non commerciale.
	 */
	private static function getHeadNotes(int $year, array $section, array $book): array {

		$category = $section['category'];
		$notes = [];

		if(
			$book['change'] !== NULL and
			in_array($category, \financialYear\Income::COMMERCIAL, TRUE)
		) {
			$notes[] = self::getChangeNote($year, $book['change']);
		}

		// Au réel, le bénéfice agricole se déclare à l'engagement : la datation par la facture n'y est pas un écart
		if(
			$book['isAccrual'] and
			(
				$category === \account\Account::NON_COMMERCIAL or
				($category === IncomeBookLib::AGRICULTURAL and $book['isReal'] === FALSE)
			)
		) {
			$notes[] = s("Votre comptabilité de {value} est tenue à l'engagement. Les recettes sont datées de leur facture, alors que la déclaration attend les sommes encaissées dans l'année. Une facture de décembre réglée en janvier relève ainsi de l'année suivante.", $year);
		}

		if($section['missing'] > 0) {
			$notes[] = p(
				"{value} recette n'a pas son client ou sa forme de versement. Le micro-BNC demande les deux pour chaque recette, sauf pour un paiement en espèces de moins de 76 €.",
				"{value} recettes n'ont pas leur client ou leur forme de versement. Le micro-BNC demande les deux pour chaque recette, sauf pour un paiement en espèces de moins de 76 €.",
				$section['missing']
			);
		}

		return $notes;

	}

	private static function getChangeNote(int $year, array $change): string {

		$tenures = [
			\financialYear\FinancialYear::CASH => s("en trésorerie"),
			\financialYear\FinancialYear::CASH_RECEIPTS => s("au livre des recettes"),
			\financialYear\FinancialYear::ACCRUAL => s("à l'engagement"),
		];

		$dated = [
			\financialYear\FinancialYear::CASH => s("de leur encaissement"),
			\financialYear\FinancialYear::CASH_RECEIPTS => s("de leur encaissement"),
			\financialYear\FinancialYear::ACCRUAL => s("de leur facture"),
		];

		return s("En {year}, votre comptabilité est tenue {tenureBefore} jusqu'au {date}, puis {tenureAfter}. Les recettes de cette section sont datées {datedBefore} jusqu'à cette date, {datedAfter} ensuite. Régularisez les comptes clients à la date du changement, pour qu'aucune recette ne soit comptée deux fois ni oubliée.", [
			'year' => $year,
			'date' => \util\DateUi::numeric($change['date']),
			'tenureBefore' => $tenures[$change['before']],
			'tenureAfter' => $tenures[$change['after']],
			'datedBefore' => $dated[$change['before']],
			'datedAfter' => $dated[$change['after']],
		]);

	}

	/**
	 * Les rappels sous chaque section : ce que compte le total agricole et ce qu'il reste à y corriger, les
	 * cases voisines que la comptabilité ne sait pas distinguer, et la colonne de la case selon le membre du
	 * foyer.
	 *
	 * Au réel, la section agricole n'a pas de case (B4-A7) : ce qu'il faut corriger avant le report et la
	 * colonne de la case n'ont plus d'objet, seul reste ce que compte le total.
	 */
	private static function getReminders(array $section, array $book): array {

		$category = $section['category'];

		$reminders = match($category) {
			IncomeBookLib::MICRO_ENTREPRISE => [
				self::getMicroEntrepriseReminder($section['aid']),
			],
			IncomeBookLib::AGRICULTURAL => [
				s("Ce total compte les ventes (comptes 70 à 708), les aides, subventions d'exploitation et le remboursement forfaitaire de TVA (74, hors subventions d'équipement du 747), les ristournes des coopératives (754) et les indemnités d'assurance (7587)."),
			],
			\account\Account::COMMERCIAL_FURNISHED_CLASSIFIED => [
				s("Si la MSA ne prélève pas les cotisations sur ces locations, la case est 5NG (5OG pour le déclarant 2, 5PG pour une personne à charge)."),
			],
			\account\Account::COMMERCIAL_FURNISHED => [
				s("Si la MSA ne prélève pas les cotisations sur ces locations, la case est 5NH (5OH pour le déclarant 2, 5PH pour une personne à charge)."),
			],
			\account\Account::COMMERCIAL_SALES, \account\Account::COMMERCIAL_SERVICES, \account\Account::NON_COMMERCIAL => [],
		};

		if(self::getBox($category, $book) === NULL) {
			return $reminders;
		}

		if($category === IncomeBookLib::AGRICULTURAL) {
			$reminders[] = s("Avant de le reporter, retirez-en l'indemnité compensatoire de handicap naturel, les remboursements de charges de l'entraide agricole et les redevances du droit de propriété. Ajoutez-y les produits prélevés pour le personnel salarié ou pour payer le fermage, les intérêts de vos comptes de coopérateur et les prix de concours.");
		}

		$boxes = IncomeBookLib::BOXES[$category];

		if(count($boxes) === 3) {
			$reminders[] = s("La case dépend du membre du foyer qui exploite, {first} pour le déclarant 1, {second} pour le déclarant 2 et {dependent} pour une personne à charge.", [
				'first' => $boxes[0],
				'second' => $boxes[1],
				'dependent' => $boxes[2],
			]);
		}

		return $reminders;

	}

	/**
	 * Ce que compte le total d'une micro-entreprise, que le livre-journal et la carte des seuils disent tous deux.
	 * Sans activité déclarée, le total garde tout ce que lit la section agricole, et c'est la structure qui retire
	 * la part hors des ventes si elle est au micro-BIC (BOI-BIC-DECLA-10-10-20 § 1). Le micro-BNC la garde, une
	 * subvention y étant une recette (BOI-BNC-BASE-20-20 § 110).
	 */
	public static function getMicroEntrepriseReminder(float $aid): string {

		// Sans aide, il n'y a rien à retirer avant de reporter le total
		if($aid === 0.0) {
			return s("Ce total compte les ventes (comptes 70 à 708, rabais du 709 déduits), les aides et subventions d'exploitation (74, hors 747), les ristournes (754) et les indemnités d'assurance (7587).");
		}

		return s("Ce total compte les ventes (comptes 70 à 708, rabais du 709 déduits), les aides et subventions d'exploitation (74, hors 747), les ristournes (754) et les indemnités d'assurance (7587), dont {amount} hors ventes. Au micro-BIC, retirez cette part avant de reporter le total et de le comparer au seuil. Au micro-BNC, une subvention reste une recette.", ['amount' => \util\TextUi::money($aid)]);

	}

	/**
	 * Les cases de la 2042-C-PRO et le seuil de chaque activité de la micro-entreprise, que la comptabilité ne
	 * distingue pas : la structure lit la ligne de la sienne.
	 *
	 * @param array<string, array{professional: string, nonProfessional: string, liberatory: string, threshold: ?int}> $activities `ThresholdLib::getMicroEntrepriseActivities()`
	 */
	public static function getActivities(int $year, array $activities): string {

		$h = '<div class="util-overflow-sm mt-1 mb-1">';
			$h .= '<table class="tr-even">';

				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th rowspan="2">'.s("Activité").'</th>';
						$h .= '<th colspan="3" class="text-center">'.s("Case de la 2042-C-PRO").'</th>';
						$h .= '<th rowspan="2" class="text-end">'.s("Seuil {value}", $year).'</th>';
					$h .= '</tr>';
					$h .= '<tr>';
						$h .= '<th class="text-center">'.s("Professionnel").'</th>';
						$h .= '<th class="text-center">'.s("Non professionnel").'</th>';
						$h .= '<th class="text-center">'.s("Versement libératoire").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';

				$h .= '<tbody>';
					foreach($activities as $activity => $properties) {
						$h .= '<tr>';
							$h .= '<td>'.self::getActivityName($activity).'</td>';
							$h .= '<td class="text-center">'.$properties['professional'].'</td>';
							$h .= '<td class="text-center">'.$properties['nonProfessional'].'</td>';
							$h .= '<td class="text-center">'.$properties['liberatory'].'</td>';
							$h .= '<td class="text-end">'.(($properties['threshold'] === NULL) ? '<span class="util-empty">'.s("non connu").'</span>' : \util\TextUi::money($properties['threshold'], precision: 0)).'</td>';
						$h .= '</tr>';
					}
				$h .= '</tbody>';

			$h .= '</table>';
		$h .= '</div>';

		$h .= self::getVintage($year, '<div class="util-info">', '</div>');

		return $h;

	}

	private static function getActivityName(string $activity): string {

		return match($activity) {
			\overview\ThresholdLib::SALES_GOODS => s("Vente de marchandises"),
			\overview\ThresholdLib::SERVICES_OTHER => s("Prestations de services"),
			\overview\ThresholdLib::FURNISHED_CLASSIFIED => s("Meublé de tourisme classé, chambres d'hôtes"),
			\overview\ThresholdLib::FURNISHED_UNCLASSIFIED => s("Meublé de tourisme non classé"),
			\overview\ThresholdLib::FURNISHED_OTHER => s("Autre location meublée"),
			\overview\ThresholdLib::PROFESSION => s("Activité non commerciale"),
		};

	}

	/** Au-delà de l'année du dernier formulaire relu, les cases peuvent avoir changé. */
	private static function getVintage(int $year, string $open, string $close): string {

		if($year <= IncomeBookLib::FORM_YEAR) {
			return '';
		}

		return $open.s("Cases du formulaire des revenus {value}, le dernier paru.", IncomeBookLib::FORM_YEAR).$close;

	}

	/** La référence de la pièce est une mention exigée aux livres des recettes et des achats (code de commerce, art. D123-205-1) : sans elle, la mention manque et se dit, sur chaque écran qui la montre. */
	public static function getDocument(Operation $eOperation): string {

		if($eOperation['document'] !== NULL) {
			return encode($eOperation['document']);
		}

		return self::getMissing();

	}

	/** Seul le micro-BNC exige le client et le versement (CGI, art. 102 ter, 4) : ailleurs, aucun texte n'exige le tiers, et son absence prend le tiret. */
	public static function getThirdParty(Operation $eOperation, bool $isRequired): string {

		if($eOperation['thirdParty']->notEmpty()) {
			return encode($eOperation['thirdParty']['name']);
		}

		return $isRequired ? self::getMissing() : \util\TextUi::none();

	}

	public static function getPaymentMethod(Operation $eOperation): string {

		if($eOperation['paymentMethod']->notEmpty()) {
			return encode($eOperation['paymentMethod']['name']);
		}

		return self::getMissing();

	}

	/** Une mention que la loi exige et que l'écriture ne porte pas. */
	private static function getMissing(): string {

		return '<span class="util-empty">'.s("non renseigné").'</span>';

	}

	/**
	 * Au réel, le bénéfice agricole ne se déclare pas en 5XB : la section agricole n'a pas de case (B4-A7). La
	 * micro-entreprise n'en a pas non plus : sa case dépend de son activité, que la table des activités donne.
	 */
	private static function getBox(string $category, array $book): ?string {

		if(
			$category === IncomeBookLib::MICRO_ENTREPRISE or
			($category === IncomeBookLib::AGRICULTURAL and $book['isReal'])
		) {
			return NULL;
		}

		return IncomeBookLib::BOXES[$category][0];

	}

	public static function getCategoryName(string $category): string {

		if($category === IncomeBookLib::AGRICULTURAL) {
			return s("Activité agricole");
		}

		if($category === IncomeBookLib::MICRO_ENTREPRISE) {
			return s("Recettes");
		}

		return \account\AccountUi::p('incomeCategory')->values[$category];

	}

}
?>
