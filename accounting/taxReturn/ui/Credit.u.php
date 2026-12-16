<?php
namespace taxReturn;

/**
 * La 2079-BIO et la 2069-RCI d'une liasse à l'impôt sur le revenu (CreditLib), dans la forme des feuillets de la page 1 :
 * les cases se saisissent comme celles de la 2139, et les lignes calculées se lisent comme ses cases recopiées. La
 * 2069-RCI ne montre que les deux lignes que la liasse prépare, le crédit HVE et le crédit biologique.
 *
 * Chaque imprimé tient dans un bloc que l'enregistrement d'une de ses cases redessine en entier : une saisie peut
 * faire passer la 2079-BIO d'un cas du cadre II à l'autre, et elle change le crédit que reporte la 2069-RCI.
 */
class CreditUi extends DeclarationUi {

	public function getBio(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $credit, bool $isWritable, bool $isPdf = FALSE): string {

		$uiTaxReturn = new TaxReturnUi();

		$credit['isPdf'] = $isPdf;

		$h = '<div id="tax-return-credit-bio">';

			$h .= $this->getAlerts($credit['alerts']['bio'], $credit['period']['year']);

			// L'état de la structure aujourd'hui, qu'une liasse déposée n'a pas à rappeler
			if(
				$isPdf === FALSE and
				TaxReturnUi::isPhoto($eFinancialYear) === FALSE and
				in_array($eStructure['organic'], [\structure\Structure::YES, \structure\Structure::CONVERSION], TRUE)
			) {
				$h .= \main\DesignUi::getCallout('info', s("Votre structure est déclarée en agriculture biologique ou en conversion. Elle peut demander ce crédit d'impôt si 40 % au moins de ses recettes agricoles, hors recettes accessoires, proviennent d'activités certifiées, dans la limite des plafonds des aides."));
			}

			$h .= $uiTaxReturn->getForm(
				'<h3>'.s("Cadre I · Champ d'application").'</h3>'.
				'<p>'.$this->getYear($credit['period']).'</p>',
				$this->getTable($eStructure, $eFinancialYear, [
					'columns' => [],
					'rows' => [
						$this->row(s("Montant total des recettes de l'entreprise"), [CreditLib::RECEIPTS], '1'),
						$this->row(s("Part des recettes provenant d'activités certifiées en agriculture biologique"), [CreditLib::SHARE], '2'),
						$this->row(s("Nombre d'hectares exploités selon le mode de production biologique"), [CreditLib::HECTARES], '3'),
					],
				], $credit, $isWritable, 'tax-return-identification')
			);

			if($credit['isPrepared'] === FALSE) {
				$h .= $uiTaxReturn->getForm('<p class="util-empty">'.$this->getNotPrepared($credit['period']['year']).'</p>');
			} else if($credit['isBio'] === FALSE) {

				$share = $credit['cases'][CreditLib::SHARE]['value'];

				if($share === NULL) {
					$text = s("Saisissez la part des recettes certifiées en agriculture biologique pour calculer le crédit d'impôt, qui demande 40 % au moins.");
				} else {
					$text = s("Avec {value} % des recettes certifiées en agriculture biologique, l'entreprise n'a pas droit au crédit d'impôt, qui demande 40 % au moins.", $share);
				}

				$h .= $uiTaxReturn->getForm('<p class="util-empty">'.$text.'</p>');

			} else if($credit['isAssociatesMissing']) {
				$h .= $uiTaxReturn->getForm('<p class="util-empty">'.$this->getAssociatesMissing().'</p>');
			} else {

				// Le PDF imprime la ligne 7 dans la limite du plafond, l'écran garde ce qui a été saisi
				if($isPdf) {
					$credit['cases'][CreditLib::MINIMIS]['value'] = $credit['minimisPrinted'];
				}

				$h .= $uiTaxReturn->getForm(
					'<h3>'.s("Cadre II · Détermination du crédit d'impôt").'</h3>'.
					'<p>'.$this->getCase($credit).'</p>',
					$this->getTable($eStructure, $eFinancialYear, [
						'columns' => [s("Montant (€)")],
						'rows' => array_map(fn(array $row) => $this->row($this->getLineLabel($row[0], $credit['isGaec'], $credit['period']['year']), [$row[1]], $row[0], in_array($row[0], ['9a', '17a', '25a', '35a'], TRUE)), $credit['rows']),
					], $credit, $isWritable, 'tax-return-amounts')
				);

				$h .= $uiTaxReturn->getForm('<h3>'.s("Cadre IV · Utilisation du crédit d'impôt").'</h3>'.$this->getShares($eFinancialYear, $credit['shares'], TRUE));

			}

		$h .= '</div>';

		return $h;

	}

	public function getRci(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $credit, bool $isWritable, bool $isPdf = FALSE): string {

		$uiTaxReturn = new TaxReturnUi();

		$credit['isPdf'] = $isPdf;

		$h = '<div id="tax-return-credit-rci">';

			$h .= $this->getAlerts($credit['alerts']['rci'], $credit['period']['year']);

			$h .= $uiTaxReturn->getForm(
				'<h3>'.s("Certification à haute valeur environnementale").'</h3>',
				$this->getTable($eStructure, $eFinancialYear, [
					'columns' => [],
					'rows' => [
						$this->row(s("Certification HVE obtenue pour la première fois pendant cet exercice, au plus tard le 31 décembre 2026"), [CreditLib::HVE]),
					],
				], $credit, $isWritable, 'tax-return-identification')
			);

			if($credit['isPrepared'] === FALSE) {
				$h .= $uiTaxReturn->getForm('<p class="util-empty">'.$this->getNotPrepared($credit['period']['year']).'</p>');
				$h .= '</div>';
				return $h;
			}

			if($credit['isHve']) {

				$rows = [
					$this->row(s("Aides publiques reçues pour obtenir la certification HVE"), [CreditLib::HVE_AIDS]),
				];

				// Sans crédit biologique, la 2079-BIO ne demande pas les aides de minimis, dont le crédit HVE dépend aussi. Un
				// GAEC sans nombre d'associés ne calcule aucun crédit, et la feuille le dit plus bas
				if(
					$credit['isBio'] === FALSE and
					$credit['isAssociatesMissing'] === FALSE
				) {

					if($isPdf) {
						$credit['cases'][CreditLib::MINIMIS]['value'] = $credit['minimisPrinted'];
					}

					$rows[] = $this->row($this->getLineLabel('7', $credit['isGaec'], $credit['period']['year']), [CreditLib::MINIMIS]);

				}

				$h .= $uiTaxReturn->getForm(
					'',
					$this->getTable($eStructure, $eFinancialYear, [
						'columns' => [s("Montant (€)")],
						'rows' => $rows,
					], $credit, $isWritable, 'tax-return-amounts')
				);

			}

			if(
				$credit['isAssociatesMissing'] and
				$credit['isClaimed']
			) {
				$h .= $uiTaxReturn->getForm('<p class="util-empty">'.$this->getAssociatesMissing().'</p>');
			} else {

				$h .= $uiTaxReturn->getForm(
					'<h3>'.s("Réductions et crédits d'impôt").'</h3>',
					$this->getTable($eStructure, $eFinancialYear, [
						'columns' => [s("Montant (€)")],
						'rows' => [
							$this->title(s("I · Sans déclaration spéciale")),
							$this->row(s("Crédit d'impôt en faveur des entreprises agricoles disposant d'une certification d'exploitation à haute valeur environnementale"), [CreditLib::RCI_HVE]),
							$this->title(s("II · Avec déclaration spéciale")),
							$this->row(s("Crédit d'impôt en faveur de l'agriculture biologique, selon la 2079-BIO"), [CreditLib::RCI_BIO]),
						],
					], $credit, $isWritable, 'tax-return-amounts')
				);

				// La 2069-RCI n'a pas de cadre pour la quote-part de chaque associé dans le crédit HVE (art. 151, III)
				if(
					$credit['isHve'] and
					$eFinancialYear->isCompany()
				) {
					$h .= $uiTaxReturn->getForm('<h3>'.s("Répartition du crédit d'impôt HVE entre les associés").'</h3>'.$this->getShares($eFinancialYear, $credit['hveShares'], FALSE));
				}

			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * L'année au titre de laquelle le crédit se demande, et, pour un exercice qui ne suit pas l'année civile, ce que
	 * cela change aux saisies.
	 */
	protected function getYear(array $period): string {

		$h = s("Au titre de l'année {value}", $period['year']);

		if($period['isCalendar'] === FALSE) {
			$h .= '<br><span class="util-annotation">'.s("L'exercice ne suit pas l'année civile. La part des recettes certifiées et les aides se comptent sur l'année civile {value}, et non sur l'exercice.", $period['year']).'</span>';
		}

		return $h;

	}

	protected function getNotPrepared(int $year): string {
		return s("{siteName} ne prépare pas les crédits d'impôt agriculture biologique et HVE au titre de l'année {value}, dont les montants n'ont pas été relus. Remplissez la 2079-BIO et la 2069-RCI de cette année-là sur impots.gouv.fr.", $year);
	}

	/**
	 * Ce que l'année du crédit et les autres exercices de la structure font signaler (CreditLib::getAlerts()).
	 */
	protected function getAlerts(array $alerts, int $year): string {

		$h = '';

		foreach($alerts as $alert) {
			$h .= \main\DesignUi::getCallout('warning', match($alert) {
				'noDecember' => s("L'exercice ne contient aucun 31 décembre, date à laquelle le crédit d'impôt agriculture biologique se constate chaque année. Vérifiez qu'il ne se demande pas pour l'année {value} sur un autre exercice.", $year),
				'twoDecembers' => s("L'exercice contient deux 31 décembre, qui ouvrent chacun un crédit d'impôt agriculture biologique. {siteName} ne prépare que celui de l'année {value}, et l'autre se demande sur une 2079-BIO à part.", $year),
				'sameYear' => s("Un autre exercice de la structure atteint déjà 40 % de recettes certifiées pour l'année {value}. Le crédit d'impôt agriculture biologique ne se demande qu'une fois par année civile.", $year),
				'hveAgain' => s("La certification HVE est déjà cochée sur un exercice précédent. Le crédit d'impôt HVE ne se demande qu'une fois, l'année de la première certification, et pas à chaque renouvellement."),
			});
		}

		return $h;

	}

	protected function getAssociatesMissing(): string {
		return s("Indiquez le nombre d'associés du GAEC en modifiant l'exercice comptable pour calculer le crédit d'impôt.");
	}

	/**
	 * Le cas du cadre II qui s'applique, que l'imprimé distingue par la forme de l'entreprise et par les aides reçues.
	 */
	protected function getCase(array $credit): string {

		if($credit['isGaec']) {
			return $credit['hasAids'] ?
				s("Groupement agricole d'exploitation en commun qui bénéficie d'une aide à la conversion ou au maintien de l'agriculture biologique (B, 2e cas)") :
				s("Groupement agricole d'exploitation en commun sans aide à la conversion ni au maintien de l'agriculture biologique (B, 1er cas)");
		} else {
			return $credit['hasAids'] ?
				s("Entreprise qui bénéficie d'une aide à la conversion ou au maintien de l'agriculture biologique (A, 2e cas)") :
				s("Entreprise sans aide à la conversion ni au maintien de l'agriculture biologique (A, 1er cas)");
		}

	}

	/**
	 * Le libellé d'une ligne du cadre II, par son numéro sur l'imprimé. La saisie des aides vient sans numéro en tête du
	 * 1er cas, qui n'a pas de ligne pour elles. Les plafonds sont ceux de l'année du crédit.
	 */
	protected function getLineLabel(string $number, bool $isGaec, int $year): string {

		$amounts = CreditLib::AMOUNTS[$year];

		return match($number) {
			'', '11', '29' => s("Aides à la conversion ou au maintien de l'agriculture biologique perçues au titre de l'année civile"),
			'4', '10' => s("Montant du crédit d'impôt"),
			'18', '26' => s("Montant du crédit d'impôt avant majoration"),
			'5', '13', '21', '31' => s("Quote-part résultant de la participation dans des sociétés de personnes"),
			'6', '14', '22', '32' => s("Montant du crédit d'impôt brut avant plafonnement"),
			'7', '15', '23', '33' => $isGaec ?
				s("Aides de minimis accordées au titre des trois années précédentes, dans la limite de {value} par associé", \util\TextUi::money($amounts['minimis'], precision: 0)) :
				s("Aides de minimis accordées au titre des trois années précédentes, dans la limite de {value}", \util\TextUi::money($amounts['minimis'], precision: 0)),
			'8', '16', '24', '34' => s("Montant cumulé du crédit d'impôt et des aides de minimis"),
			'9a', '17a', '25a', '35a' => s("Montant du crédit d'impôt net après plafonnement"),
			'12', '30' => s("Montant du crédit d'impôt avant plafonnement"),
			'19', '27' => s("Nombre d'associés du GAEC"),
			'20', '28' => s("Crédit d'impôt après majoration, dans la limite de {value}", \util\TextUi::money($amounts['credit'] * CreditLib::GAEC_MULTIPLIER, precision: 0)),
		};

	}

	/**
	 * La quote-part de chaque associé d'une société au prorata de ses droits dans les bénéfices, au cadre IV de la
	 * 2079-BIO avec sa ligne 37, ou sous la 2069-RCI pour le crédit HVE. Seuls ceux qui participent à l'exploitation
	 * peuvent la faire valoir (note 5 de l'imprimé).
	 */
	protected function getShares(\financialYear\FinancialYear $eFinancialYear, array $shares, bool $isBio): string {

		if($eFinancialYear->isCompany() === FALSE) {
			return '<p>'.s("Le crédit d'impôt se reporte sur la déclaration 2042-C-PRO et sur la 2069-RCI.").'</p>';
		}

		if($shares === []) {
			return '<p class="util-empty">'.s("Ajoutez les associés de la structure et leurs droits dans les bénéfices pour répartir le crédit d'impôt entre eux.").'</p>';
		}

		$h = '<p>'.s("Seuls les associés qui participent à l'exploitation peuvent faire valoir leur quote-part.").'</p>';

		$h .= '<div class="stick-sm util-overflow">';
			$h .= '<table class="vat-cerfa tax-return-amounts">';
				$h .= '<thead>';
					$h .= '<tr>';
						$h .= '<th class="vat-cerfa-title">'.s("Associé").'</th>';
						$h .= '<th class="vat-cerfa-title text-center">'.s("Droits dans la société").'</th>';
						$h .= '<th class="vat-cerfa-title text-center">'.s("Quote-part du crédit d'impôt (€)").'</th>';
					$h .= '</tr>';
				$h .= '</thead>';
				$h .= '<tbody>';
					foreach($shares as ['eAssociate' => $eAssociate, 'amount' => $amount]) {
						$h .= '<tr>';
							$h .= '<td>'.encode($eAssociate->getName()).'</td>';
							$h .= '<td class="vat-cerfa-input text-end">'.\util\TextUi::pc($eAssociate['profitShare'], 2, fixed: TRUE).'</td>';
							$h .= '<td class="vat-cerfa-input text-end">'.\util\TextUi::number($amount, 0).'</td>';
						$h .= '</tr>';
					}
					$h .= '<tr class="tr-bold">';
						$h .= '<td colspan="2">'.($isBio ? s("Total (ligne 37)") : s("Total")).'</td>';
						$h .= '<td class="vat-cerfa-input text-end">'.\util\TextUi::number(array_sum(array_column($shares, 'amount')), 0).'</td>';
					$h .= '</tr>';
				$h .= '</tbody>';
			$h .= '</table>';
		$h .= '</div>';

		return $h;

	}

	/**
	 * Les consignes de saisie, sous les lignes 2 et 7, ne s'impriment pas : getBio() et getRci() posent `isPdf` sur le
	 * crédit, seul tableau que getTable() fait descendre jusqu'ici.
	 */
	protected function getNote(string $code, array $declaration): ?string {

		$year = $declaration['period']['year'];

		// La part se compare au seuil de 40 % sans arrondi (CGI, art. 244 quater L, I), en points entiers comme la ligne 2
		if($code === CreditLib::SHARE) {

			if($declaration['isPdf']) {
				return NULL;
			}

			return s("La part se tronque à l'entier inférieur, sans arrondi, si bien que 39,6 % s'écrit 39.");

		}

		if($declaration['isPrepared'] === FALSE) {
			return NULL;
		}

		$amounts = CreditLib::AMOUNTS[$year];

		if($code === CreditLib::MINIMIS) {
			return $this->getMinimisNote($declaration);
		}

		// Attestation de la 2079-BIO : au-delà du plafond, « l'aide demandée dans le présent formulaire n° 2079-BIO-SD ne
		// sera pas accordée », quand la ligne 9a la réduit seulement. Le calcul suit la ligne, la note rappelle l'attestation
		$attestation = s("L'attestation de l'imprimé précise pourtant que l'aide n'est pas accordée si les aides de minimis et l'aide demandée dépassent ensemble {value}.", \util\TextUi::money($amounts['minimis'], precision: 0));

		if(
			in_array($code, CreditLib::MINIMIS_REDUCED_LINES, TRUE) and
			$declaration['isMinimisReduced']
		) {
			return s("Réduit pour tenir sous le plafond des aides de minimis.").' '.$attestation;
		}

		if(
			$code === CreditLib::PRINTED_LINE and
			$declaration['printed'] !== NULL
		) {
			return s("L'imprimé écrit {ceiling} pour un GAEC de quatre associés ou plus, ce qui donnerait {printed}. Le montant retenu suit l'article 244 quater L du CGI, qui plafonne aides et crédit à {credit} par associé, quatre au plus.", [
				'ceiling' => \util\TextUi::money($amounts['printed'], precision: 0),
				'printed' => \util\TextUi::money($declaration['printed'], precision: 0),
				'credit' => \util\TextUi::money($amounts['ceiling'], precision: 0),
			]);
		}

		if($code === CreditLib::RCI_HVE) {

			if($declaration['isHveMinimisReduced']) {
				return s("Diminué pour tenir sous le plafond des aides de minimis.").' '.$attestation;
			}

			if($declaration['isHveReduced']) {
				return s("Diminué pour respecter le plafond commun aux aides à la certification et aux crédits HVE et biologique.");
			}

		}

		return NULL;

	}

	/**
	 * Sous la ligne 7 : une saisie au-delà du plafond, que l'imprimé ne reçoit pas, et les crédits des années
	 * précédentes, qui comptent parmi ces aides, rappel de saisie que le PDF n'imprime pas.
	 */
	protected function getMinimisNote(array $declaration): ?string {

		$notes = [];

		if($declaration['isMinimisAbove']) {
			$notes[] = s("La saisie dépasse le plafond, et la ligne s'imprime à {value}, ce qui ne laisse aucun crédit.", \util\TextUi::money($declaration['minimisCeiling'], precision: 0));
		}

		if(
			$declaration['previous'] !== NULL and
			$declaration['isPdf'] === FALSE
		) {
			$notes[] = s("Comptez-y les {value} de crédits d'impôt agriculture biologique et HVE que {siteName} a calculés sur les trois années précédentes.", \util\TextUi::money($declaration['previous'], precision: 0));
		}

		return ($notes === []) ? NULL : implode('<br>', $notes);

	}

	/**
	 * Les lignes calculées ne sont pas des cases saisies : elles se lisent toutes en montant, hors CASES.
	 */
	protected function getKind(string $code): string {
		return CreditLib::CASES[$code] ?? DeclarationLib::AMOUNT;
	}

	/**
	 * Des hectares se saisissent sans le symbole de l'euro.
	 */
	public function getField(string $code, int|string|null $value): string {

		if($code === CreditLib::HECTARES) {

			$form = new \util\FormUi();

			return $form->inputGroup(
				$form->number('value', $value, ['min' => 0]).
				$form->unit(s("ha")),
				['class' => 'tax-return-amount']
			);

		}

		return parent::getField($code, $value);

	}

	/**
	 * Le cadre I n'a pas de colonne de montant : les recettes s'y écrivent en euros, les surfaces en hectares.
	 */
	public function getValue(string $code, int|string|null $value, string $empty = ''): string {

		if($value !== NULL) {

			if($code === CreditLib::RECEIPTS) {
				return \util\TextUi::money($value, precision: 0);
			}

			if($code === CreditLib::HECTARES) {
				return s("{value} ha", \util\TextUi::number($value, 0));
			}

		}

		return parent::getValue($code, $value, $empty);

	}

}
?>
