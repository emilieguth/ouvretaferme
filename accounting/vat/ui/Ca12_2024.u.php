<?php
namespace vat;

/**
 * Rendu du formulaire 3517-S-SD CA12/CA12E (n°11417*26), millésime 2024 — régime simplifié de
 * déclaration.
 *
 * Une classe de rendu par millésime, comme pour le calcul (cf. Ca12_2024Lib) : d'un CERFA à l'autre
 * des lignes apparaissent, disparaissent et changent de numéro. Le châssis du formulaire et les
 * gabarits de ligne sont dans CerfaUi.
 *
 * Les numéros de case (0207, 4303…) sont les identifiants officiels du CERFA et servent de `name`
 * aux champs : c'est la même clé que celle produite par Ca12_2024Lib::compute().
 */
class Ca12_2024Ui extends CerfaUi {

	protected function getFormId(): string {
		return 'cerfa-12';
	}

	/**
	 * Le 3517-S se lit en sept cadres, le premier étant assez large pour tenir en trois tableaux.
	 */
	protected function getFrames(): string {

		return $this->getEmptyDeclaration()
			.$this->getFrame($this->getUntaxedOperations())
			.$this->getFrame($this->getTaxedOperations())
			.$this->getFrame($this->getGrossTaxTotal())
			.$this->getFrame($this->getDeductibleTax())
			.$this->getFrame($this->getNetTax())
			.$this->getFrame($this->getAssimilatedTaxes())
			.$this->getFrame($this->getExcises())
			.$this->getFrame($this->getSummary())
			.$this->getFrame($this->getRefund());

	}

	/**
	 * Cadre I, opérations non taxées : le 3517-S les présente sur deux colonnes.
	 */
	protected function getUntaxedOperations(): string {

		$h = '';

		$h .= '<table class="vat-cerfa">';

			$h .= '<thead>';

				$h .= '<tr>';
					$h .= '<th class="vat-cerfa-chapter-title" colspan="8">'.s("I - TVA BRUTE").'</th>';
				$h .= '</tr>';

				$h .= '<tr>';
					$h .= '<th class="vat-cerfa-title vat-upper" colspan="3">'.s("Opérations non taxées").'</th>';
					$h .= '<th class="vat-cerfa-title">'.s("Base HT").'</th>';
					$h .= '<th class="vat-cerfa-title vat-upper" colspan="3">'.s("Opérations non taxées").'</th>';
					$h .= '<th class="vat-cerfa-title">'.s("Base HT").'</th>';
				$h .= '</tr>';

			$h .= '</thead>';

			$h .= '<tbody>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number">'.s("01").'</td>';
					$h .= '<td>'.s("Achats en franchise").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0037").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0037', $this->data['0037'] ?? 0, $this->attributes).'</td>';

					$h .= '<td class="vat-cerfa-number" rowspan="3">'.s("04").'</td>';
					$h .= '<td rowspan="3">'.s("Livraisons intracommunautaires à destination d’une personne assujettie ").'</td>';
					$h .= '<td class="vat-cerfa-identifier" rowspan="3">'.s("0034").'</td>';
					$h .= '<td class="vat-cerfa-input" rowspan="3">'.$this->form->number('0034', $this->data['0034'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= $this->line('02', s("Exportations hors UE"), '0032');

				$h .= $this->line('03', s("Autres opérations non imposables"), '0033');

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("3A").'</span></td>';
					$h .= '<td>'.s("Ventes à distance taxables dans un autre État membre au profit de personnes non assujetties").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0047").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0047', $this->data['0047'] ?? 0, $this->attributes).'</td>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("4B").'</span></td>';
					$h .= '<td>'.s("Ventes de biens ou prestations de services réalisées par un assujetti non établi en France (article 283-1 du code général des impôts)").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0043").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0043', $this->data['0043'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';

				$h .= '<tr>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("3B").'</span></td>';
					$h .= '<td>'.s("Mises à la consommation de produits pétroliers").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0049").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0049', $this->data['0049'] ?? 0, $this->attributes).'</td>';

					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("4D").'</span></td>';
					$h .= '<td>'.s("Livraisons d’électricité, de gaz naturel, de chaleur ou de froid non imposables en France ").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0029").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0029', $this->data['0029'] ?? 0, $this->attributes).'</td>';

				$h .= '</tr>';
			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Cadre I, opérations taxées : base et taxe par taux, puis les autres opérations imposables.
	 */
	protected function getTaxedOperations(): string {

		$h = '';

		$h .= '<table class="vat-cerfa" data-chapter="1">';

			$h .= '<thead>';

				$h .= '<tr>';
					$h .= '<th class="vat-cerfa-title vat-upper" colspan="3">'.s("Opérations taxées").'</th>';
					$h .= '<th class="vat-cerfa-title">'.s("Base HT").'</th>';
					$h .= '<th class="vat-cerfa-title">'.s("Taxe due").'</th>';
				$h .= '</tr>';

				$h .= '<tr>';
					$h .= '<th class="vat-cerfa-title"></th>';
					$h .= '<th class="vat-cerfa-title vat-upper" colspan="2">'.s("- réalisées en France métropolitaine").'</th>';
					$h .= '<th class="vat-cerfa-title vat-upper"></th>';
					$h .= '<th class="vat-cerfa-title vat-upper"></th>';
				$h .= '</tr>';

			$h .= '</thead>';

			$h .= '<tbody>';

				$h .= $this->taxedLine('5A', s("Taux normal 20 %"), '0207', 20);

				$h .= '<tr>';
					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("5B").'</span></td>';
					$h .= '<td>'.s("Taux normal 20 % sur les produits pétroliers").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0208").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0208-base', $this->data['0208-base'] ?? 0, ['data-rate' => 20] + $this->attributes).'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0208', $this->data['0208'] ?? 0, $this->attributes).'</td>';
				$h .= '</tr>';

				$h .= $this->taxedLine('06', s("Taux réduit 5,5 %"), '0105', 5.5);

				$h .= $this->taxedLine('6C', s("Taux réduit 10 %"), '0151', 10);

				$h .= '<tr>';
					$h .= '<th class="vat-cerfa-title"></th>';
					$h .= '<th class="vat-cerfa-title vat-upper" colspan="2">'.s("- réalisées dans les DOM").'</th>';
					$h .= '<th></th>';
					$h .= '<th></th>';
				$h .= '</tr>';

				$h .= '<tr>';
					$h .= $this->number(s("07"), $this->isVatDom());
					$h .= '<td>'.s("Taux normal 8,5 %").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0201").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0201-base', $this->data['0201-base'] ?? 0, ['data-rate' => 8.5] + $this->attributes).'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0201', $this->data['0201'] ?? 0, $this->attributes).'</td>';
				$h .= '</tr>';

				$h .= '<tr>';
					$h .= $this->number(s("08"), $this->isVatDom());
					$h .= '<td>'.s("Taux réduit 2,1 %").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0100").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0100-base', $this->data['0100-base'] ?? 0, ['data-rate' => 2.1] + $this->attributes).'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0100', $this->data['0100'] ?? 0, $this->attributes).'</td>';
				$h .= '</tr>';

				$h .= '<tr>';
					$h .= '<th class="vat-cerfa-title"></th>';
					$h .= '<th class="vat-cerfa-title vat-upper" colspan="2">'.s("- à un autre taux (France métropolitaine ou DOM)").'</th>';
					$h .= '<th></th>';
					$h .= '<th></th>';
				$h .= '</tr>';

				$h .= '<tr>';
					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("09").'</span></td>';
					$h .= '<td>'.s("Opérations imposables à un taux particulier").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0950").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0950-base', $this->data['0950-base'] ?? 0, $this->attributes).'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0950', $this->data['0950'] ?? 0, $this->attributes).'</td>';
				$h .= '</tr>';

				$h .= '<tr>';
					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("9A").'</span></td>';
					$h .= '<td>'.s("Taux réduit 13 % sur les produits pétroliers").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0152").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0152-base', $this->data['0152-base'] ?? 0, ['data-rate' => 13] + $this->attributes).'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0152', $this->data['0152'] ?? 0, $this->attributes).'</td>';
				$h .= '</tr>';

				$h .= '<tr>';
					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("10").'</span></td>';
					$h .= '<td>'.s("Anciens taux").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0900").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0900-base', $this->data['0900-base'] ?? 0, $this->attributes).'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0900', $this->data['0900'] ?? 0, $this->attributes).'</td>';
				$h .= '</tr>';

				$h .= '<tr>';
					$h .= '<th class="vat-cerfa-title"></th>';
					$h .= '<th class="vat-cerfa-title vat-upper" colspan="2">'.s("- autres opérations").'</th>';
					$h .= '<th></th>';
					$h .= '<th></th>';
				$h .= '</tr>';

				$h .= '<tr>';
					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("AA").'</span></td>';
					$h .= '<td>'.s("Achats d'électricité, de gaz naturel, de chaleur ou de froid imposables en France").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0030").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0030-base', $this->data['0030-base'] ?? 0, $this->attributes).'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0030', $this->data['0030'] ?? 0, $this->attributes).'</td>';
				$h .= '</tr>';

				$h .= '<tr>';
					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("AB").'</span></td>';
					$h .= '<td>'.s("Achats de biens ou de prestations de services réalisés auprès d’un assujetti non établi en France (article 283-1 du code général des impôts)").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0040").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0040-base', $this->data['0040-base'] ?? 0, $this->attributes).'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0040', $this->data['0040'] ?? 0, $this->attributes).'</td>';
				$h .= '</tr>';

				$h .= $this->taxedLine('AC', s("Achats de prestations de services auprès d’un assujetti non établi en France (article 283-2 du code général des impôts)"), '0044');

				$h .= $this->taxedLine('11', s("Cessions d'immobilisations"), '0970');

				$h .= $this->taxedLine('12', s("Livraisons à soi-même"), '0980');
				$h .= $this->getWithdrawalsNotice();

				$h .= '<tr>';
					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("13").'</span></td>';
					$h .= '<td>'.s("Autres opérations imposables").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0981").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0981-base', $this->data['0981-base'] ?? 0, $this->attributes).'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0981', $this->data['0981'] ?? 0, $this->attributes).'</td>';
				$h .= '</tr>';

				$h .= '<tr>';
					$h .= '<td class="vat-cerfa-number">'.s("16").'</td>';
					$h .= '<td colspan="3">'.s("TOTAL DE LA TAXE DUE (ligne 5A à 13)").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('16-number', $this->data['16-number'] ?? 0, $this->attributes).'</td>';
				$h .= '</tr>';
			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Les pièces qui peuvent être un prélèvement (`RawLib::getWithdrawals()`), listées sous la ligne 12 sans rien y
	 * ajouter : la notice 3517-S-SD (n° 5424, millésime 2025) y demande « l'ensemble des livraisons à soi-même ». Pour
	 * une entreprise individuelle, le reversement va en ligne 18, celle de la TVA antérieurement déduite à reverser sur
	 * le formulaire, que BOI-TVA-DED-60-30-20200826, § 140 désigne pour le 3517-S. Le reste suit `Ca12a_2025Ui::getWithdrawalsNotice()`,
	 * le GAEC compris (code rural et de la pêche maritime, art. L. 323-13),
	 * sauf la nourriture des salariés, dont le barème et l'exception des repas pris en commun ne valent que pour
	 * l'exploitation agricole (BOI-TVA-SECT-80-30-10-20220629, § 310) : ne reste que l'imposition de ce qui est prélevé
	 * pour le personnel (CGI, art. 257, II, 1, 1° ; BOI-TVA-CHAMP-10-20-20-20200826, § 110).
	 */
	protected function getWithdrawalsNotice(): string {

		if($this->vatParameters['withdrawals']['pieces'] === []) {
			return '';
		}

		$end = '<p class="mb-0">'.s("Vous reportez vous-même ces montants sur les lignes qui conviennent. En cas de doute, renseignez-vous auprès de votre service des impôts des entreprises (SIE).").'</p>';

		if($this->vatParameters['withdrawals']['isIndividual']) {

			$intro = '<p>'.s("Ces écritures de l'année passent un produit au crédit contre votre compte de l'exploitant (108), sans passer par la banque ni par la caisse. Rien ne dit si ce sont des ventes encaissées sur votre compte personnel ou des produits que vous avez prélevés. Elles ne sont pas comptées sur cette ligne.").'</p>';

			$text = '<p>'.s("Ce que vous prélevez pour vos besoins normaux et ceux de votre famille à charge n'est pas taxé. La TVA que vous avez déduite sur ces produits, ou sur ce qui a servi à les produire, est alors à reverser en ligne 18.").'</p>';
			$text .= '<p>'.s("Si vous avez taxé un de ces prélèvements, déclarez-le en ligne 12, sur son prix de revient hors taxe, ou son prix d'achat hors taxe pour un bien acheté puis prélevé en l'état, retirez-le de la ligne de son taux s'il y figure, et ne reversez rien en ligne 18 pour lui.").'</p>';
			$text .= '<p>'.s("Les produits que vous prélevez pour vos salariés restent imposables en ligne 12.").'</p>';

		} else if($this->vatParameters['withdrawals']['isGaec']) {

			$intro = '<p>'.s("Ces écritures de l'année passent un produit au crédit contre le compte courant d'un associé (455) ou le compte de l'exploitant (108), sans passer par la banque ni par la caisse. Rien ne dit si ce sont des ventes encaissées par un associé ou des produits qu'un associé a prélevés pour lui. Elles ne sont pas comptées sur cette ligne.").'</p>';

			$text = '<p>'.s("Dans un GAEC, un associé peut être traité comme un exploitant individuel, qui n'est pas taxé sur ce qu'il prélève pour ses besoins normaux et ceux de sa famille à charge. La TVA déduite sur ces produits, ou sur ce qui a servi à les produire, est alors à reverser en ligne 18.").'</p>';
			$text .= '<p>'.s("Il peut aussi être traité comme l'associé d'une société. Son prélèvement est alors à déclarer en ligne 12, sur son prix de revient hors taxe, ou son prix d'achat hors taxe pour un bien acheté puis prélevé en l'état, avec sa taxe quand ce bien ou ce qui a servi à le produire vous a ouvert droit à déduction, et à retirer de la ligne de son taux s'il y figure.").'</p>';
			$text .= '<p>'.s("Les produits que vous prélevez pour vos salariés restent imposables en ligne 12.").'</p>';

			$end = '<p class="mb-0">'.s("Vous reportez vous-même ces montants sur les lignes qui conviennent. Renseignez-vous auprès de votre service des impôts des entreprises (SIE) avant de déclarer ces prélèvements.").'</p>';

		} else {

			$intro = '<p>'.s("Ces écritures de l'année passent un produit au crédit contre le compte courant d'un associé (455) ou le compte de l'exploitant (108), sans passer par la banque ni par la caisse. Rien ne dit si ce sont des ventes encaissées par un associé ou des produits qu'un associé a prélevés pour lui. Elles ne sont pas comptées sur cette ligne.").'</p>';

			$text = '<p>'.s("Un produit prélevé par un associé est une livraison à soi-même, à déclarer en ligne 12 :").'</p>';
			$text .= '<ul>';
				$text .= '<li>'.s("sur une base égale à son prix de revient hors taxe, ou à son prix d'achat hors taxe pour un bien acheté puis prélevé en l'état, et non à son prix de vente ;").'</li>';
				$text .= '<li>'.s("avec sa taxe, quand ce bien ou ce qui a servi à le produire vous a ouvert droit à déduction de la TVA, même si aucune TVA n'est inscrite dans l'écriture ;").'</li>';
				$text .= '<li>'.s("en le retirant de la ligne de son taux s'il y figure.").'</li>';
			$text .= '</ul>';

		}

		return $this->getWithdrawalsRow($intro, $text.$end);

	}

	/**
	 * Cadre I, totaux : ligne 16, les autres TVA dues, puis la ligne 19.
	 */
	protected function getGrossTaxTotal(): string {

		$h = '';

		$h .= '<table class="vat-cerfa">';

			$h .= '<tbody>';

				$h .= '<tr>';
					$h .= '<th class="vat-cerfa-title"></th>';
					$h .= '<th class="vat-cerfa-title" colspan="3">'.s("Autre TVA DUE").'</th>';
					$h .= '<th class="vat-cerfa-title"></th>';
				$h .= '</tr>';

				$h .= '<tr>';
					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("17").'</span></td>';
					$h .= '<td colspan="2">'.s("Remboursements provisionnels obtenus en cours d'année ou d'exercice").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0983").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0983', $this->data['0983'] ?? 0, $this->attributes).'</td>';
				$h .= '</tr>';

				$h .= '<tr>';
					$h .= '<td class="vat-cerfa-number">'.s("18").'</td>';
					$h .= '<td colspan="2">';
						$h .= s("TVA antérieurement déduite à reverser");
						$h .= '<div style="display: flex; align-items: center; white-space: nowrap">';
							$h .= s("(<span>dont TVA sur les produits pétroliers {input}</span>)", ['span' => '<span style="display: flex; align-items: center;">', 'input' => $this->form->number('0600-petrol', $this->data['0600-petrol'] ?? 0, attributes: ['class' => 'ml-1'] + $this->attributes)]);
						$h .= '</div>';
					$h .= '</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0600").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0600', $this->data['0600'] ?? 0, $this->attributes).'</td>';
				$h .= '</tr>';

				$h .= '<tr>';
					$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("AD").'</span></td>';
					$h .= '<td colspan="2">'.s("Sommes à ajouter").'</td>';
					$h .= '<td class="vat-cerfa-identifier">'.s("0602").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('0602', $this->data['0602'] ?? 0, $this->attributes).'</td>';
				$h .= '</tr>';

				$h .= '<tr>';
					$h .= '<td class="vat-cerfa-number">'.s("19").'</td>';
					$h .= '<td colspan="3">'.s("TOTAL DE LA TVA BRUTE DUE (lignes 16 + 17 + 18 + AD)").'</td>';
					$h .= '<td class="vat-cerfa-input">'.$this->form->number('19-number', $this->data['19-number'] ?? 0, $this->attributes).'</td>';
				$h .= '</tr>';
			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Cadre II - TVA déductible.
	 */
	protected function getDeductibleTax(): string {

		$h = '';

		$h .= '<table class="vat-cerfa">';

			$h .= '<tr>';
				$h .= '<th class="vat-cerfa-chapter-title" colspan="4">'.s("II - TVA DÉDUCTIBLE").'</th>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<th class="vat-cerfa-title"></th>';
				$h .= '<th class="vat-cerfa-title vat-upper" colspan="2">'.s("Autres biens et services").'</th>';
				$h .= '<th class="vat-cerfa-title">'.s("Taxe déductible").'</th>';
			$h .= '</tr>';

			$h .= $this->line('20', s("Déductions sur factures (1)"), '0702');

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("21").'</span></td>';
				$h .= '<td>'.s("Déductions forfaitaires (1)").'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("0704").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('0704', $this->data['0704'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("22").'</td>';
				$h .= '<td>'.s("TOTAL (lignes 20 + 21)").'</td>';
				$h .= '<td></td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('22-number', $this->data['22-number'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<th class="vat-cerfa-title"></th>';
				$h .= '<th class="vat-cerfa-title vat-upper" colspan="2">'.s("Immobilisations").'</th>';
				$h .= '<th class="vat-cerfa-title"></th>';
			$h .= '</tr>';

			$h .= $this->line('23', s("TVA déductible sur immobilisations (1)"), '0703');

			$h .= '<tr>';
				$h .= '<th class="vat-cerfa-title"></th>';
				$h .= '<th class="vat-cerfa-title vat-upper" colspan="2">'.s("Autre TVA à déduire").'</th>';
				$h .= '<th class="vat-cerfa-title"></th>';
			$h .= '</tr>';

			$h .= $this->line('24', s("Crédit antérieur non imputé et non remboursé"), '0058');

			$h .= '<tr>';
				// Les omissions rattrapées et la taxe des avoirs qui dépassent les ventes d'un taux (`Ca12_2024Lib::collect()`)
				$h .= $this->number('25', array_key_exists('0059', $this->collectedData));
				$h .= '<td>'.s("Ommissions ou compléments de déductions dont régularisations TVA déductible sur les produits pétroliers").'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("0059").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('0059', $this->data['0059'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("25A").'</span></td>';
				$h .= '<td>';
					$h .= '<div style="display: flex; align-items: center;">';
					$h .= s("(1) Compte-tenu, les cas échéant, du coefficient de déduction {input}", ['input' => $this->form->number('25A', $this->data['25A'] ?? 0, ['class' => 'ml-1 vat-cerfa-input'] + $this->attributes)]);
					$h .= '</div>';
				$h .= '</td>';
				$h .= '<td class=""></td>';
				$h .= '<td class=""></td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("AE").'</span></td>';
				$h .= '<td>'.s("Sommes à imputer").'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("0603").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('0603', $this->data['0603'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("26").'</td>';
				$h .= '<td>'.s("TOTAL DE LA TVA DÉDUCTIBLE (lignes 22 + 23 + 24 + 25 + AE)").'</td>';
				$h .= '<td class="vat-cerfa-identifier"></td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('26-number', $this->data['26-number'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("2E").'</span></td>';
				$h .= '<td>'.s("Dont TVA déductible sur les produits pétroliers").'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("0711").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('0711', $this->data['0711'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Cadre III - TVA nette, acomptes compris.
	 */
	protected function getNetTax(): string {

		$h = '';

		$h .= '<table class="vat-cerfa" data-chapter="3">';

			$h .= '<tr>';
				$h .= '<th class="vat-cerfa-chapter-title" colspan="6">'.s("III - TVA NETTE").'</th>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<th class="vat-cerfa-title"></th>';
				$h .= '<th class="vat-cerfa-title vat-upper" colspan="3">'.s("Résultat de la liquidation").'</th>';
				$h .= '<th class="vat-cerfa-title"></th>';
				$h .= '<th class="vat-cerfa-title">'.s("Taxe déductible").'</th>';
			$h .= '</tr>';

			$h .= $this->line('28', s("TVA due : (Ligne 19 - Ligne 26) ou"), '8900', labelColspan: 3);

			$h .= $this->line('29', s("CRÉDIT : (Ligne 26 - Ligne 19)"), '0705', labelColspan: 3);

			$h .= '<tr>';
				$h .= '<th class="vat-cerfa-title"></th>';
				$h .= '<th class="vat-cerfa-title vat-upper" colspan="5">';
					$h .= '<span class="vat-not-auto">'.s("Imputations / Régularisation des acomptes").'</span>';
				$h .= '</th>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td></td>';
				$h .= '<td>';
					$h .= '<table>';
						$h .= '<tr>';
							$h .= '<td colspan="3">';
								$h .= ' <a class="mt-1" href="'.\structure\StructureUi::urlFinancialYear(NULL, $this->eStructure).'/journal/livre-journal?accountLabel='.\account\AccountSetting::VAT_DEPOSIT_CLASS.'" target="_blank">'.s("Voir les écritures d'acompte de TVA dans le livre-journal").' '.\Asset::icon('box-arrow-up-right').' </a>';
							$h .= '</td>';
						$h .= '</tr>';
						$h .= '<tr>';
							$h .= '<td></td>';
							$h .= '<td class="text-center">'.s("Col. 1 : Montant<br /><b>effectivement payé</b>").'</td>';
							$h .= '<td class="text-center">'.s("Col. 2 : Montant<br /><b>restant à payer</b>").'</td>';
						$h .= '</tr>';
						// Les deux versements se relisent dans le tableau que PHP construit à partir de
						// `deposit[<index>][<colonne>]`, et non sous une clé littérale à crochets, qui
						// n'existe jamais dans la déclaration : c'est cette forme-là qu'enregistre le POST
						// et que totalise derive(). Les deux cases de total, elles, gardent leur clé
						// littérale — c'est le calcul qui la produit, pas le formulaire.
						$h .= '<tr>';
							$h .= '<td>'.s("Acompte&nbsp;1").'</td>';
							$h .= '<td class="vat-cerfa-input"><div class="vat-reverse-direction">'.$this->form->number('deposit[0][paid]', $this->data['deposit'][0]['paid'] ?? 0, $this->attributes).'</div></td>';
							$h .= '<td class="vat-cerfa-input"><div class="vat-reverse-direction">'.$this->form->number('deposit[0][not-paid]', $this->data['deposit'][0]['not-paid'] ?? 0, $this->attributes).'</div></td>';
						$h .= '</tr>';
						$h .= '<tr>';
							$h .= '<td>'.s("Acompte&nbsp;2").'</td>';
							$h .= '<td class="vat-cerfa-input"><div class="vat-reverse-direction">'.$this->form->number('deposit[1][paid]', $this->data['deposit'][1]['paid'] ?? 0, $this->attributes).'</div></td>';
							$h .= '<td class="vat-cerfa-input"><div class="vat-reverse-direction">'.$this->form->number('deposit[1][not-paid]', $this->data['deposit'][1]['not-paid'] ?? 0, $this->attributes).'</div></td>';
						$h .= '</tr>';
						$h .= '<tr>';
							$h .= '<td></td>';
							$h .= '<td class="vat-cerfa-input">';
								$h .= '<div class="vat-reverse-direction">';
									$h .= s("Tot.&nbsp;1").' '.$this->form->number('deposit[total][paid]', $this->data['deposit[total][paid]'] ?? 0, $this->attributes);
								$h .= '</div>';
							$h .= '</td>';
							$h .= '<td class="vat-cerfa-input">';
								$h .= '<div class="vat-reverse-direction">';
									$h .= s("Tot.&nbsp;2").' '.$this->form->number('deposit[total][not-paid]', $this->data['deposit[total][not-paid]'] ?? 0, $this->attributes);
								$h .= '</div>';
							$h .= '</td>';
						$h .= '</tr>';
					$h .= '</table>';
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-number td-vertical-align-top">'.s("30").'</td>';
				$h .= '<td class="td-vertical-align-top">';
					$h .= s("Acomptes payés et / ou restant dus<br />(Tot. 1 + Tot. 2)");
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-identifier td-vertical-align-top">'.s("0018").'</td>';
				$h .= '<td class="vat-cerfa-input td-vertical-align-top">'.$this->form->number('0018', $this->data['0018'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<th class="vat-cerfa-title"></th>';
				$h .= '<th class="vat-cerfa-title vat-upper" colspan="3">'.s("Résultat net").'</th>';
				$h .= '<th class="vat-cerfa-title"></th>';
				$h .= '<th class="vat-cerfa-title"></th>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("33").'</td>';
				$h .= '<td colspan="3">'.s("<b>SOLDE DÛ</b> si ligne 28 - (lignes 29 + 30) >= 0").'</td>';
				$h .= '<td class="vat-cerfa-identifier"></td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('33-number', $this->data['33-number'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("34").'</td>';
				$h .= '<td colspan="3">'.s("<b>EXCÉDENT DE VERSEMENT</b> si ligne 30 - ligne 28 >= 0").'</td>';
				$h .= '<td class="vat-cerfa-identifier"></td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('34-number', $this->data['34-number'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= $this->line('35', s("<b>SOLDE EXCÉDENTAIRE</b> : (lignes 29 + 34)"), '0020', labelColspan: 3);

		$h .= '</table>';

		return $h;

	}

	/**
	 * Cadre IV - décompte des taxes assimilées.
	 *
	 * Découpé en un bloc par famille de taxes, et en une méthode par ligne susceptible de bouger
	 * d'un millésime à l'autre : un formulaire suivant n'a alors qu'à surcharger la ligne concernée.
	 */
	protected function getAssimilatedTaxes(): string {

		$h = '';

		$h .= '<table class="vat-cerfa" data-chapter="4">';

			$h .= '<tr>';
				$h .= '<th class="vat-cerfa-chapter-title" colspan="7">'.s("IV - Décompte des taxes assimilées").' <span class="vat-not-auto">'.s("Cette section est à remplir manuellement").'</span></th>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<th class="vat-cerfa-title"></th>';
				$h .= '<th class="vat-cerfa-title vat-upper" colspan="4">'.s("Nature des taxes").'</th>';
				$h .= '<th class="vat-cerfa-title"></th>';
				$h .= '<th class="vat-cerfa-title">'.s("Taxe brute").'</th>';
			$h .= '</tr>';

			$h .= $this->getAnnexAudiovisual();

			$h .= $this->getAnnexServices();

			$h .= $this->getAnnexSanitary();

			$h .= $this->getAnnexVehicles();

			$h .= $this->getAnnexGames();

			$h .= $this->getAnnexOthers();

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number"></td>';
				$h .= '<td colspan="4">';
					$h .= s("TOTAL DES LIGNES 36 à 94 (à reporter ligne 55)");
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-identifier"></td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('total-taxes-assimilees', $this->data['total-taxes-assimilees'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Lignes 36 à 43B - droits sportifs, exploitants agricoles, vidéogrammes, contenus à la demande.
	 */
	protected function getAnnexAudiovisual(): string {

		$h = '';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("36").'</td>';
				$h .= '<td colspan="2">';
					$h .= s("Taxe sur la cession de droits d’exploitation audiovisuelle des manifestations sportives au taux de 5 % (CIBS, art. L455-28)");
				$h .= '</td>';
				$h .= '<td>'.s("Base imposable").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4215-base', $this->data['4215-base'] ?? 0, ['data-rate' => 5] + $this->attributes).'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4215").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4215', $this->data['4215'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= $this->line('37', s("Taxe sur le chiffre d’affaires des exploitants agricoles (CGI, art. 302 bis MB)"), '4220', labelColspan: 4);

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number"></td>';
				$h .= '<th colspan="4">';
					$h .= s("Taxe sur les vidéogrammes (CIBS, art. L452-28)");
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-identifier"</td>';
				$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("38A").'</td>';
				$h .= '<td colspan="2">';
					$h .= '<span class="ml-1">'.s("- au taux de 1,8025 %").'</span>';
				$h .= '</td>';
				$h .= '<td>'.s("Base imposable").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4330-base', $this->data['4330-base'] ?? 0, ['data-rate' => 1.8025] + $this->attributes).'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4330").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4330', $this->data['4330'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("38B").'</td>';
				$h .= '<td colspan="2">';
					$h .= '<span class="ml-1">'.s("- au taux de 15 %").'</span>';
				$h .= '</td>';
				$h .= '<td>'.s("Base imposable").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4331-base', $this->data['4331-base'] ?? 0, ['data-rate' => 15] + $this->attributes).'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4331").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4331', $this->data['4331'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= $this->getAnnexOnDemand();

		return $h;

	}

	/**
	 * Lignes 42 à 43B - services de contenus audiovisuels à la demande et publicité qui s'y diffuse.
	 */
	protected function getAnnexOnDemand(): string {

		$h = '';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number"></td>';
				$h .= '<th colspan="4">';
					$h .= s("Taxe sur les services de contenus audiovisuels à la demande (CIBS, art. L453-25)");
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-identifier"</td>';
				$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("42").'</td>';
				$h .= '<td colspan="2">';
					$h .= '<span class="ml-1">'.s("- au taux de 5,15 %").'</span>';
				$h .= '</td>';
				$h .= '<td>'.s("Base imposable").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4229-base', $this->data['4229-base'] ?? 0, ['data-rate' => 5.15] + $this->attributes).'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4229").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4229', $this->data['4229'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("43").'</td>';
				$h .= '<td colspan="2">';
					$h .= '<span class="ml-1">'.s("- au taux de 15 %").'</span>';
				$h .= '</td>';
				$h .= '<td>'.s("Base imposable").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4228-base', $this->data['4228-base'] ?? 0, ['data-rate' => 15] + $this->attributes).'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4228").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4228', $this->data['4228'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number"></td>';
				$h .= '<th colspan="4">';
					$h .= s("Taxe sur la la publicité diffusée au moyen de contenus audiovisuels à la demande (CIBS, art. L454-16)");
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-identifier"</td>';
				$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("43A").'</td>';
				$h .= '<td colspan="2">';
					$h .= '<span class="ml-1">'.s("- au taux de 5,15 %").'</span>';
				$h .= '</td>';
				$h .= '<td>'.s("Base imposable").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4298-base', $this->data['4298-base'] ?? 0, ['data-rate' => 5.15] + $this->attributes).'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4298").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4298', $this->data['4298'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("43B").'</td>';
				$h .= '<td colspan="2">';
					$h .= '<span class="ml-1">'.s("- au taux de 15 %").'</span>';
				$h .= '</td>';
				$h .= '<td>'.s("Base imposable").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4299-base', $this->data['4299-base'] ?? 0, ['data-rate' => 15] + $this->attributes).'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4299").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4299', $this->data['4299'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

		return $h;

	}

	/**
	 * Lignes 44 à 4N - taxes diverses, des actes d'huissier aux réductions de capital.
	 */
	protected function getAnnexServices(): string {

		$h = '';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("44").'</td>';
				$h .= '<td colspan="2">';
					$h .= s("Taxe sur les actes des huissiers de justice (CGI, art. 302 bis Y) (14,89 € par acte accompli à compter du 1er janvier 2017) ");
				$h .= '</td>';
				$h .= '<td>'.s("Nombre d'actes").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4206-number', $this->data['4206-number'] ?? 0, ['data-fixed-price' => 14.89] + $this->attributes).'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4206").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4206', $this->data['4206'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= $this->getAnnexInfraMarginal();

			$h .= $this->line('45', s("Taxe due par les employeurs de main-d’œuvre étrangère (CESEDA, art. L436-10)"), '4314', labelColspan: 4);

			$h .= $this->getAnnexCorsica();

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("46").'</td>';
				$h .= '<td colspan="2">';
					$h .= s("Taxe pour le développement de la formation professionnelle dans les métiers de la réparation de l’automobile, du cycle et du motocycle (CGI, art 1609 sexvicies) au taux de 0,75 %");
				$h .= '</td>';
				$h .= '<td>'.s("Base imposable").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4217-base', $this->data['4217-base'] ?? 0, ['data-rate' => 0.75] + $this->attributes).'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4217").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4217', $this->data['4217'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= $this->getAnnexPrintedAdvertising();

			$h .= $this->line('4F', s("Taxe sur les excédents de provision des entreprises d’assurance de dommages (CGI, art. 235 ter X)"), '4238', labelColspan: 4);

			$h .= $this->line('4K', s("Contribution due par les gestionnaires des réseaux publics d’électricité (CGCT, art. L 2224-31 I bis)"), '4236', labelColspan: 4);

			$h .= $this->line('4L', s("Taxe sur les ordres annulés dans le cadre d’opérations à haute fréquence (CGI, art. 235 ter ZD bis)"), '4239', labelColspan: 4);

			$h .= $this->line('4M', s("Taxe spéciale due en cas de non-respect de l’engagement de conserver pendant 5 ans les parts de FCPR ou FCPI (article 209-0 A du CGI)"), '4326', labelColspan: 4);

			$h .= $this->getAnnexCapitalReduction();

		return $h;

	}

	/**
	 * Ligne 44A - contribution sur la rente infra-marginale de la production d'électricité.
	 */
	protected function getAnnexInfraMarginal(): string {

		$h = '';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number"></td>';
				$h .= '<td colspan="4">';
					$h .= s("Contribution sur la rente infra-marginale de la production d’électricité due au titre de la période 4 du 01/01/2024 au 31/12/2024");
					$h .= '<table>';
						$h .= '<tr>';
							$h .= '<td rowspan="2">'.s("P4 - Calcul de la marge forfaitaire").'</td>';
							$h .= '<td class="font-sm text-center">'.s("Quantité d'électricité produite sur la période (en MWh)").'</td>';
							$h .= '<td class="font-sm text-center">'.s("Forfait").'</td>';
							$h .= '<td class="font-sm text-center">'.s("Report d'un montant négatif d'une période antérieure").'</td>';
							$h .= '<td class="font-sm text-center">'.s("Marge forfaitaire (minorée du report le cas échéant) (a)").'</td>';
						$h .= '</tr>';
						$h .= '<tr>';
							$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4-quantity', $this->data['p4-quantity'] ?? 0, $this->attributes).'</td>';
							$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4-forfait', $this->data['p4-forfait'] ?? 0, $this->attributes).'</td>';
							$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4-report', $this->data['p4-report'] ?? 0, $this->attributes).'</td>';
							$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4-a', $this->data['p4-a'] ?? 0, $this->attributes).'</td>';
						$h .= '</tr>';
						$h .= '<tr>';
							$h .= '<td colspan="4" rowspan="2">'.s("P4 – Sommes déductibles au titre des redevances hydrauliques").'</td>';
							$h .= '<td class="font-sm text-center">'.s("Montant déductible (b)").'</td>';
						$h .= '</tr>';
						$h .= '<tr>';
							$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4-b', $this->data['p4-b'] ?? 0, $this->attributes).'</td>';
						$h .= '</tr>';
						$h .= '<tr>';
							$h .= '<td colspan="4" rowspan="2">'.s("P4 – Sommes déductibles au titre du service public de traitement des déchets").'</td>';
							$h .= '<td class="font-sm text-center">'.s("Montant déductible (c)").'</td>';
						$h .= '</tr>';
						$h .= '<tr>';
							$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4-c', $this->data['p4-c'] ?? 0, $this->attributes).'</td>';
						$h .= '</tr>';
						$h .= '<tr>';
							$h .= '<td colspan="4" class="text-end">'.s("Taxe due au titre de P4 si (a – b – c) > 0").'</td>';
							$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4-total', $this->data['p4-total'] ?? 0, $this->attributes).'</td>';
						$h .= '</tr>';
						$h .= '<tr>';
							$h .= '<td colspan="4" class="text-end">'.s("Régularisation au titre d’une période antérieure").'</td>';
							$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4-regularisation', $this->data['p4-regularisation'] ?? 0, $this->attributes).'</td>';
						$h .= '</tr>';
						$h .= '<tr>';
							$h .= '<td colspan="4" class="text-end">'.s("Montant de la contribution sur la rente infra-marginale de la production d’électricité due au titre de P4 (Taxe due au titre de P4 +/- Régularisation au titre d’une période antérieure) (A)").'</td>';
							$h .= '<td class="vat-cerfa-input">'.$this->form->number('p4-A', $this->data['p4-A'] ?? 0, $this->attributes).'</td>';
						$h .= '</tr>';
					$h .= '</table>';
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-identifier"></td>';
				$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("44A").'</td>';
				$h .= '<td colspan="4"><b>';
					$h .= s("Total de la contribution sur la rente inframarginale de la production d’électricité due (report de A si > 0)");
				$h .= '</b></td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4315").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4315', $this->data['4315'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

		return $h;

	}

	/**
	 * Lignes 45A et 45B - embarquements et débarquements de passagers en Corse.
	 */
	protected function getAnnexCorsica(): string {

		$h = '';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number"></td>';
				$h .= '<th colspan="3">';
					$h .= s("Taxes sur les embarquements ou débarquements (aériens et maritimes) de passagers en Corse");
				$h .= '</th>';
				$h .= '<td class="font-sm text-center">'.s("Nombre de passagers").'</td>';
				$h .= '<td class="vat-cerfa-identifier"></td>';
				$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("45A").'</td>';
				$h .= '<td colspan="3">';
					$h .= '<span class="ml-1">'.s("- Taxe sur le transport aérien de passagers – Majoration en Corse (CIBS, art. L422-13 et L422-29)").'</span>';
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4324-number', $this->data['4324-number'] ?? 0, $this->attributes).'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4324").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4324', $this->data['4324'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("45B").'</td>';
				$h .= '<td colspan="3">';
					$h .= '<span class="ml-1">'.s("- Taxe sur le transport maritime de passagers dans certains territoires côtiers – Embarquement ou débarquement en Corse (CIBS, art. L423-57 et suivants)").'</span>';
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4325-number', $this->data['4325-number'] ?? 0, $this->attributes).'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4325").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4325', $this->data['4325'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

		return $h;

	}

	/**
	 * Ligne 47 - taxe sur la publicité.
	 */
	protected function getAnnexPrintedAdvertising(): string {

		$h = '';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("47").'</td>';
				$h .= '<td colspan="2">';
					$h .= s("Taxe sur certaines dépenses de publicité au taux de 1 % (CGI, art 302 bis MA)");
				$h .= '</td>';
				$h .= '<td>'.s("Base imposable").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4213-base', $this->data['4213-base'] ?? 0, ['data-rate' => 1] + $this->attributes).'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4213").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4213', $this->data['4213'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

		return $h;

	}

	/**
	 * Ligne 4N - taxe sur les réductions de capital.
	 */
	protected function getAnnexCapitalReduction(): string {

		$h = '';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("4N").'</td>';
				$h .= '<td colspan="2"><b>';
					$h .= s("Taxe sur les réductions de capital consécutives au rachat par certaines sociétés de leurs propres actions (CGI, art. 235 ter XB), au taux de 8 %");
				$h .= '</b></td>';
				$h .= '<td>'.s("Base imposable").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4334-base', $this->data['4334-base'] ?? 0, ['data-rate' => 8] + $this->attributes).'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4334").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4334', $this->data['4334'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

		return $h;

	}

	/**
	 * Lignes 60A à 70 - redevances sanitaires, phytosanitaires et métaux précieux.
	 */
	protected function getAnnexSanitary(): string {

		$h = '';

			$h .= $this->line('60A', s("Redevance sanitaire d’abattage (CGI, art. 302 bis N à 302 bis R)"), '4253', labelColspan: 4);

			$h .= $this->line('60B', s("Redevance sanitaire de découpage (CGI, art. 302 bis S à 302 bis W)"), '4254', labelColspan: 4);

			$h .= $this->line('61', s("Redevance sanitaire pour le contrôle de certaines substances et de leurs résidus (CGI, art. 302 bis WC)"), '4247', labelColspan: 4);

			$h .= $this->line('62', s("Redevance sanitaire de première mise sur le marché des produits de la pêche ou de l’aquaculture (CGI, art. 302 bis WA)"), '4248', labelColspan: 4);

			$h .= $this->basedLine('63', s("Redevance sanitaire de transformation des produits de la pêche ou de l’aquaculture (CGI, art. 302 bis WB)"), '4249', s("Nombre de tonnes"), labelColspan: 2, baseField: '4249-number');

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("64").'</td>';
				$h .= '<td colspan="2">';
					$h .= s("Redevance pour agrément des établissements du secteur de l’alimentation animale (125 € par établissement) (CGI, art. 302 bis WD à WG)");
				$h .= '</td>';
				$h .= '<td>'.s("Nombre d'établissements").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4250-number', $this->data['4250-number'] ?? 0, ['data-fixed-price' => 125] + $this->attributes).'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4250").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4250', $this->data['4250'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number"></td>';
				$h .= '<th colspan="4">';
				$h .= s("Redevance phytosanitaire à la circulation intracommunautaire et à l’exportation (Code rural et de la pêche maritime, art. L 251-17-1)");
				$h .= '</th>';
				$h .= '<td class="vat-cerfa-identifier"></td>';
				$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("65").'</td>';
				$h .= '<td colspan="4">';
					$h .= '<span class="ml-1">';
						$h .= s("– à la circulation intracommunautaire (PPE)");
					$h .= '</span>';
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4273").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4273', $this->data['4273'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("66").'</td>';
				$h .= '<td colspan="4">';
					$h .= '<span class="ml-1">';
						$h .= s("– à l'exportation");
					$h .= '</span>';
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4274").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4274', $this->data['4274'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number"></td>';
				$h .= '<td colspan="4">';
				$h .= s("Taxe sur les produits phytopharmaceutiques (Code rural et de la pêche maritime, art. L 253-8-2)");
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-identifier"></td>';
				$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number"></td>';
				$h .= '<td colspan="2">';
					$h .= '<span class="ml-1">';
						$h .= s("– au taux de 0,9 %");
					$h .= '</span>';
				$h .= '</td>';
				$h .= '<td>'.s("Base imposable a").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4321-a', $this->data['4321-a'] ?? 0, ['data-rate' => 0.9] + $this->attributes).'</td>';
				$h .= '<td class="vat-cerfa-identifier"></td>';
				$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number"></td>';
				$h .= '<td colspan="2">';
					$h .= '<span class="ml-1">';
						$h .= s("– au taux de 0,1 %");
					$h .= '</span>';
				$h .= '</td>';
				$h .= '<td>'.s("Base imposable b").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4321-b', $this->data['4321-b'] ?? 0, ['data-rate' => 0.1] + $this->attributes).'</td>';
				$h .= '<td class="vat-cerfa-identifier"></td>';
				$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("66A").'</td>';
				$h .= '<td colspan="4" class="text-end">';
					$h .= s("Total de la taxe sur les produits phytopharmaceutiques due (a x 0,9 % + b x 0,1 %)");
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4321").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4321', $this->data['4321'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number"></td>';
				$h .= '<td colspan="4">';
					$h .= s("Taxe forfaitaire sur les ventes de métaux précieux, de bijoux, d’objets d’art, de collection et d’antiquité (CGI, art. 150 VI à VM)");
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-identifier"></td>';
				$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("67").'</td>';
				$h .= '<td colspan="2">';
					$h .= '<span class="ml-1">';
						$h .= s("– sur les ventes de métaux précieux au taux de 11 %");
					$h .= '</span>';
				$h .= '</td>';
				$h .= '<td>'.s("Base imposable").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4268-base', $this->data['4268-base'] ?? 0, ['data-rate' => 11] + $this->attributes).'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4268").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4268', $this->data['4268'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("68").'</td>';
				$h .= '<td colspan="2">';
					$h .= '<span class="ml-1">';
						$h .= s("– sur les ventes de bijoux, objets d’art, de collection ou d’antiquité au taux de 6 %");
					$h .= '</span>';
				$h .= '</td>';
				$h .= '<td>'.s("Base imposable").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4270-base', $this->data['4270-base'] ?? 0, ['data-rate' => 6] + $this->attributes).'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4270").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4270', $this->data['4270'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number"></td>';
				$h .= '<td colspan="4">';
					$h .= s("Contribution pour le remboursement de la dette sociale (CRDS) (CGI, art. 1600-0 I)");
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-identifier"></td>';
				$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("69").'</td>';
				$h .= '<td colspan="2">';
					$h .= '<span class="ml-1">';
						$h .= s("– sur les ventes de métaux précieux au taux de 0,5 %");
					$h .= '</span>';
				$h .= '</td>';
				$h .= '<td>'.s("Base imposable").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4269-base', $this->data['4269-base'] ?? 0, ['data-rate' => 0.5] + $this->attributes).'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4269").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4269', $this->data['4269'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("70").'</td>';
				$h .= '<td colspan="2">';
					$h .= '<span class="ml-1">';
						$h .= s("– sur les ventes de bijoux, objets d’art, de collection ou d’antiquité au taux de 0,5 %");
					$h .= '</span>';
				$h .= '</td>';
				$h .= '<td>'.s("Base imposable").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4271-base', $this->data['4271-base'] ?? 0, ['data-rate' => 0.5] + $this->attributes).'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4271").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4271', $this->data['4271'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

		return $h;

	}

	/**
	 * Lignes 70A à 70D - taxes annuelles sur les véhicules.
	 */
	protected function getAnnexVehicles(): string {

		$h = '';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number td-vertical-align-top" rowspan="3">'.s("70A").'</td>';
				$h .= '<td colspan="4">';
					$h .= s("Taxe annuelle sur les véhicules lourds de transport de marchandises (CIBS, art. L421-94)");
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-identifier"></td>';
				$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td colspan="4">';
					$h .= '<table>';
						$h .= '<tr>';
							$h .= '<td></td>';
							$h .= '<td></td>';
							$h .= '<td class="font-sm text-center">'.s("Nb de véhicules").'</td>';
							$h .= '<td class="font-sm text-center">'.s("dont nb de véhicules rail-route").'</td>';
							$h .= '<td class="font-sm text-center" colspan="2">'.s("Montant de la taxe").'</td>';
						$h .= '</tr>';
						$h .= '<tr>';
							$h .= '<td rowspan="2">'.s("1-Véhicules à moteur isolés").'</td>';
							$h .= '<td>'.s("PTAC inférieur à 27t").'</td>';
							$h .= '<td class="vat-cerfa-input">'.$this->form->number('4303-1a-number', $this->data['4303-1a-number'] ?? 0, $this->attributes).'</td>';
							$h .= '<td class="vat-cerfa-input">'.$this->form->number('4303-1a-sub-number', $this->data['4303-1a-sub-number'] ?? 0, $this->attributes).'</td>';
							$h .= '<td>'.s("1a").'</td>';
							$h .= '<td class="vat-cerfa-input">'.$this->form->number('4303-1a-tax', $this->data['4303-1a-tax'] ?? 0, $this->attributes).'</td>';
						$h .= '</tr>';
						$h .= '<tr>';
							$h .= '<td>'.s("PTAC supérieur ou égal à 27t").'</td>';
							$h .= '<td class="vat-cerfa-input">'.$this->form->number('4303-1b-number', $this->data['4303-1b-number'] ?? 0, $this->attributes).'</td>';
							$h .= '<td class="vat-cerfa-input">'.$this->form->number('4303-1b-sub-number', $this->data['4303-1b-sub-number'] ?? 0, $this->attributes).'</td>';
							$h .= '<td>'.s("1b").'</td>';
							$h .= '<td class="vat-cerfa-input">'.$this->form->number('4303-1b-tax', $this->data['4303-1b-tax'] ?? 0, $this->attributes).'</td>';
						$h .= '</tr>';
						$h .= '<tr>';
							$h .= '<td rowspan="2">'.s("2-Ensembles articulés constitués d’un tracteur et d’une ou plusieurs semi-remorques").'</td>';
							$h .= '<td>'.s("PTRA inférieur à 39t").'</td>';
							$h .= '<td class="vat-cerfa-input">'.$this->form->number('4303-2a-number', $this->data['4303-2a-number'] ?? 0, $this->attributes).'</td>';
							$h .= '<td class="vat-cerfa-input">'.$this->form->number('4303-2a-sub-number', $this->data['4303-2a-sub-number'] ?? 0, $this->attributes).'</td>';
							$h .= '<td>'.s("2a").'</td>';
							$h .= '<td class="vat-cerfa-input">'.$this->form->number('4303-2a-tax', $this->data['4303-2a-tax'] ?? 0, $this->attributes).'</td>';
						$h .= '</tr>';
						$h .= '<tr>';
							$h .= '<td>'.s("PTRA supérieur ou égal à 39t").'</td>';
							$h .= '<td class="vat-cerfa-input">'.$this->form->number('4303-2b-number', $this->data['4303-2b-number'] ?? 0, $this->attributes).'</td>';
							$h .= '<td class="vat-cerfa-input">'.$this->form->number('4303-2b-sub-number', $this->data['4303-2b-sub-number'] ?? 0, $this->attributes).'</td>';
							$h .= '<td>'.s("2b").'</td>';
							$h .= '<td class="vat-cerfa-input">'.$this->form->number('4303-2b-tax', $this->data['4303-2b-tax'] ?? 0, $this->attributes).'</td>';
						$h .= '</tr>';
						$h .= '<tr>';
							$h .= '<td colspan="2">'.s("3-Remorques de la catégorie O4").'</td>';
							$h .= '<td class="vat-cerfa-input">'.$this->form->number('4303-3-number', $this->data['4303-3-number'] ?? 0, $this->attributes).'</td>';
							$h .= '<td class="vat-cerfa-input">'.$this->form->number('4303-3-sub-number', $this->data['4303-3-sub-number'] ?? 0, $this->attributes).'</td>';
							$h .= '<td>'.s("3").'</td>';
							$h .= '<td class="vat-cerfa-input">'.$this->form->number('4303-3-tax', $this->data['4303-3-tax'] ?? 0, $this->attributes).'</td>';
						$h .= '</tr>';
					$h .= '</table>';
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-identifier"></td>';
				$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td colspan="4">';
					$h .= s("Total de la taxe annuelle sur les véhicules lourds de transport de marchandises due (1a + 1b + 2a + 2b + 3)");
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4303").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4303', $this->data['4303'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number td-vertical-align-top" rowspan="6">'.s("70B").'</td>';
				$h .= '<td colspan="4">';
					$h .= s("Taxe annuelle sur les émissions de dioxyde de carbone des véhicules de tourisme (CIBS, a du 1° de l’art. L421-94) Une fiche d’aide au calcul (formulaire n°2857-FC-SD) et sa notice sont disponibles sur impots.gouv.fr");
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4323").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4323', $this->data['4323'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td colspan="3">';
					$h .= s("Nombre de véhicules relevant du nouveau dispositif d’immatriculation (depuis le 1er mars 2020)");
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-input">';
					$h .= $this->form->number('4323-1', $this->data['4323-1'] ?? 0, $this->attributes);
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-identifier"></td>';
				$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td colspan="3">';
					$h .= s("Nombre de véhicules ne relevant pas du nouveau dispositif d’immatriculation: (réception européenne, dont la première mise en circulation est intervenue à compter du 1er juin 2004 et non utilisés par le redevable avant le 1er janvier 2006)");
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-input">';
					$h .= $this->form->number('4323-2', $this->data['4323-2'] ?? 0, $this->attributes);
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-identifier"></td>';
				$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td colspan="3">';
					$h .= s("Nombre d’autres véhicules soumis à la taxe");
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-input">';
					$h .= $this->form->number('4323-3', $this->data['4323-3'] ?? 0, $this->attributes);
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-identifier"></td>';
				$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td colspan="3">';
					$h .= s("Nombre de véhicules exonérés dont la source d’énergie est l’électricité, l’hydrogène ou une combinaison des deux");
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-input">';
					$h .= $this->form->number('4323-4', $this->data['4323-4'] ?? 0, $this->attributes);
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-identifier"></td>';
				$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td colspan="3">';
					$h .= s("Nombre des autres véhicules exonérés");
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-input">';
					$h .= $this->form->number('4323-5', $this->data['4323-5'] ?? 0, $this->attributes);
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-identifier"></td>';
				$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number td-vertical-align-top" rowspan="2">'.s("70C").'</td>';
				$h .= '<td colspan="4">';
					$h .= s("Taxe annuelle sur les émissions de polluants atmosphériques des véhicules de tourisme (CIBS, b du 1° de l’art. L421-94). Une fiche d’aide au calcul (formulaire n°2858-FC-SD) et sa notice sont disponibles sur impots.gouv.fr");
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4313").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4313', $this->data['4313'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td colspan="3">';
					$h .= s("Nombre de véhicules exonérés");
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-input">';
					$h .= $this->form->number('4313-number', $this->data['4313-number'] ?? 0, $this->attributes);
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-identifier"></td>';
				$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= $this->getAnnexIncentiveVehicles();

		return $h;

	}

	/**
	 * Ligne 70D - taxe annuelle incitative sur les flottes d'au moins 100 véhicules.
	 */
	protected function getAnnexIncentiveVehicles(): string {

		$h = '';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("70D").'</td>';
				$h .= '<td colspan="4"><b>';
					$h .= s("Taxe annuelle incitative relative à l’acquisition de véhicules légers à faibles émissions pour les flottes comprenant au moins 100 véhicules (CIBS, 1°bis de l’art. L421-94). Une fiche d’aide au calcul (formulaire n°2854-FC-SD) et sa notice n°2854-FC-NOT-SD sont disponibles sur impots.gouv.fr");
				$h .= '</b></td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4335").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4335', $this->data['4335'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

		return $h;

	}

	/**
	 * Lignes 71 à 80A - prélèvements sur les jeux et paris.
	 */
	protected function getAnnexGames(): string {

		$h = '';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number"></td>';
				$h .= '<td colspan="4">';
					$h .= s("Prélèvement sur les paris hippiques");
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-identifier"></td>';
				$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("71").'</td>';
				$h .= '<td colspan="2">';
					$h .= '<span class="ml-1">';
						$h .= s("– au profit de l’État (CGI, art. 302 bis ZG) au taux de 20,2 %");
					$h .= '</span>';
				$h .= '</td>';
				$h .= '<td>'.s("Base imposable").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4256-base', $this->data['4256-base'] ?? 0, ['data-rate' => 20.2] + $this->attributes).'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4256").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4256', $this->data['4256'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("72").'</td>';
				$h .= '<td colspan="2">';
					$h .= '<span class="ml-1">';
						$h .= s("– au profit des organismes de sécurité sociale (CSS, art. L137-20) au taux de 6,9 %");
					$h .= '</span>';
				$h .= '</td>';
				$h .= '<td>'.s("Base imposable").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4259-base', $this->data['4259-base'] ?? 0, ['data-rate' => 6.9] + $this->attributes).'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4259").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4259', $this->data['4259'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("73").'</td>';
				$h .= '<td colspan="2">';
					$h .= '<span class="ml-1">';
						$h .= s("– engagés depuis l’étranger sur des courses françaises et regroupés en France (CGI, art. 302 bis ZO) au taux de 12 %");
					$h .= '</span>';
				$h .= '</td>';
				$h .= '<td>'.s("Base imposable").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4255-base', $this->data['4255-base'] ?? 0, ['data-rate' => 12] + $this->attributes).'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4255").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4255', $this->data['4255'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("73A").'</td>';
				$h .= '<td colspan="2"><b>';
					$h .= s("Prélèvement sur les paris hippiques portant sur des épreuves passées (CGI, art. 302 bis ZG, II), au taux de 20,2 %");
				$h .= '</b></td>';
				$h .= '<td>'.s("Base imposable").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4336-base', $this->data['4336-base'] ?? 0, ['data-rate' => 20.2] + $this->attributes).'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4336").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4336', $this->data['4336'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number"></td>';
				$h .= '<td colspan="4">';
					$h .= s("Redevance due par les opérateurs agréés de paris hippiques en ligne");
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-identifier"></td>';
				$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("74").'</td>';
				$h .= '<td colspan="4">';
					$h .= '<span class="ml-1">';
						$h .= s("– Enjeux relatifs aux courses de trot (CGI, art. 1609 tertricies) (cf. notice pour les taux applicables)");
					$h .= '</span>';
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4266").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4266', $this->data['4266'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("75").'</td>';
				$h .= '<td colspan="4">';
					$h .= '<span class="ml-1">';
						$h .= s("– Enjeux relatifs aux courses de galop (CGI, art. 1609 tertricies) (cf. notice pour les taux applicables)");
					$h .= '</span>';
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4267").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4267', $this->data['4267'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number"></td>';
				$h .= '<th colspan="4">';
					$h .= s("Prélèvement sur les paris sportifs en ligne");
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-identifier"></td>';
				$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("76A").'</td>';
				$h .= '<td colspan="2">';
					$h .= '<span class="ml-1">';
						$h .= s("– au profit de l’État (CGI, art. 302 bis ZH) au taux de 33,7 %");
					$h .= '</span>';
				$h .= '</td>';
				$h .= '<td>'.s("Base imposable").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4309-base', $this->data['4309-base'] ?? 0, ['data-rate' => 33.7] + $this->attributes).'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4309").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4309', $this->data['4309'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("77A").'</td>';
				$h .= '<td colspan="2">';
					$h .= '<span class="ml-1">';
						$h .= s("– au profit des organismes de sécurité sociale (CSS, art. L137-21) (cf. notice pour les taux applicables)");
					$h .= '</span>';
				$h .= '</td>';
				$h .= '<td>'.s("Base imposable").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4310-number', $this->data['4310-number'] ?? 0, $this->attributes).'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4310").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4310', $this->data['4310'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("78A").'</td>';
				$h .= '<td colspan="2">';
					$h .= '<span class="ml-1">';
						$h .= s("– au profit de l’agence nationale du sport (ANS) (CGI, art. 1609 tricies) au taux de 10,6 %");
					$h .= '</span>';
				$h .= '</td>';
				$h .= '<td>'.s("Base imposable").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4311-base', $this->data['4311-base'] ?? 0, ['data-rate' => 10.6] + $this->attributes).'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4311").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4311', $this->data['4311'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number"></td>';
				$h .= '<th colspan="4">';
					$h .= s("Prélèvements sur les paris sportifs commercialisés en réseau physique de distribution");
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-identifier"></td>';
				$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("76B").'</td>';
				$h .= '<td colspan="2">';
					$h .= '<span class="ml-1">';
						$h .= s("– au profit de l’État (CGI, art. 302 bis ZH) au taux de 27,9 %");
					$h .= '</span>';
				$h .= '</td>';
				$h .= '<td>'.s("Base imposable").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4306-base', $this->data['4306-base'] ?? 0, ['data-rate' => 27.9] + $this->attributes).'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4306").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4306', $this->data['4306'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("77B").'</td>';
				$h .= '<td colspan="2">';
					$h .= '<span class="ml-1">';
						$h .= s("– au profit des organismes de sécurité sociale (CSS, art. L137-21) (cf. notice pour les taux applicables)");
					$h .= '</span>';
				$h .= '</td>';
				$h .= '<td>'.s("Base imposable").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4307-base', $this->data['4307-base'] ?? 0, $this->attributes).'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4307").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4307', $this->data['4307'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("78B").'</td>';
				$h .= '<td colspan="2">';
					$h .= '<span class="ml-1">';
						$h .= s("– au profit de l’agence nationale du sport (ANS) (CGI, art. 1609 tricies) au taux de 6,6 %");
					$h .= '</span>';
				$h .= '</td>';
				$h .= '<td>'.s("Base imposable").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4308-base', $this->data['4308-base'] ?? 0, ['data-rate' => 6.6] + $this->attributes).'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4308").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4308', $this->data['4308'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number"></td>';
				$h .= '<th colspan="4">';
					$h .= s("Prélèvement sur les jeux de cercle en ligne");
				$h .= '</td>';
				$h .= '<td class="vat-cerfa-identifier"></td>';
				$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("79").'</td>';
				$h .= '<td colspan="2">';
					$h .= '<span class="ml-1">';
						$h .= s("– au profit de l’État (CGI, art. 302 bis ZI) au taux de 1,8 %");
					$h .= '</span>';
				$h .= '</td>';
				$h .= '<td>'.s("Base imposable").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4258-base', $this->data['4258-base'] ?? 0, ['data-rate' => 1.8] + $this->attributes).'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4258").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4258', $this->data['4258'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("80").'</td>';
				$h .= '<td colspan="2">';
					$h .= '<span class="ml-1">';
						$h .= s("– au profit des organismes de sécurité sociale (CSS, art. L137-22) (cf. notice pour les taux applicables)");
					$h .= '</span>';
				$h .= '</td>';
				$h .= '<td>'.s("Base imposable").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4261-base', $this->data['4261-base'] ?? 0, $this->attributes).'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4261").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4261', $this->data['4261'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("80A").'</td>';
				$h .= '<td colspan="2"><b>';
					$h .= s("Contribution sur les publicités et actions promotionnelles due par les opérateurs de jeux et paris (CSS, art. L137-27), au taux de 15 %");
				$h .= '</b></td>';
				$h .= '<td>'.s("Base imposable").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4337-base', $this->data['4337-base'] ?? 0, ['data-rate' => 15] + $this->attributes).'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4337").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4337', $this->data['4337'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

		return $h;

	}

	/**
	 * Lignes 84 à 94 - hydrocarbures, boissons, eaux minérales, services numériques.
	 */
	protected function getAnnexOthers(): string {

		$h = '';

			$h .= $this->getAnnexHydrocarbons();

			$h .= $this->basedLine('88', s("Contribution sur les boissons non alcooliques contenant des sucres ajoutés (CGI, art.1613 ter)"), '4294', s("Nombre d'hectolitres"), labelColspan: 2, baseField: '4294-number');

			$h .= $this->getAnnexSoftDrinks();

			$h .= $this->basedLine('90', s("Contribution sur les boissons non alcooliques contenant des édulcorants de synthèse (CGI, art. 1613 quater II 2°)"), '4295', s("Nombre d'hectolitres"), labelColspan: 2, baseField: '4295-number');

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("92").'</td>';
				$h .= '<td>';
					$h .= s("Contribution sur les eaux minérales naturelles (CGI, art. 1582)");
				$h .= '</td>';
				$h .= '<td class="font-sm text-center">'.s("Code INSEE de la commune").'</td>';
				$h .= '<td class="font-sm text-center">'.s("Nombre d'hectolitres").'</td>';
				$h .= '<td class="font-sm text-center">'.s("Montant").'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4293").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4293', $this->data['4293'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			for($i = 0; $i < 7; $i++) {

				$h .= '<tr>';
					$h .= '<td class="vat-cerfa-number"></td>';
					$h .= '<td>';
						$h .= '<span class="ml-1">';
							$h .= s("– Droits pour la commune :");
						$h .= '</span>';
					$h .= '</td>';
					$h .= $this->indexedText('4293-code', $i);
					$h .= $this->indexedInput('4293-quantity', $i);
					$h .= $this->indexedInput('4293-amount', $i);
					$h .= '<td class="vat-cerfa-identifier"></td>';
					$h .= '<td class="vat-cerfa-input"></td>';
				$h .= '</tr>';

			}

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number" rowspan="2">'.s("93").'</td>';
				$h .= '<td colspan="2" rowspan="2">';
					$h .= s("Taxe sur certains services numériques (TSN) (CIBS, art. L453-45 et L453-82)");
				$h .= '</td>';
				$h .= '<td class="font-sm text-center">'.s("Montant dû au titre de la mise en relation (a)").'</td>';
				$h .= '<td class="font-sm text-center">'.s("Montant dû au titre de la publicité (b)").'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4301").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4301', $this->data['4301'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';
			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4301-a', $this->data['4301-a'] ?? 0, $this->attributes).'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4301-b', $this->data['4301-b'] ?? 0, $this->attributes).'</td>';
				$h .= '<td class="vat-cerfa-identifier"></td>';
				$h .= '<td class="vat-cerfa-input"></td>';
			$h .= '</tr>';

			$h .= $this->getAnnexTransportPlatforms();

		return $h;

	}

	/**
	 * Ligne 84 - taxe sur l'exploration d'hydrocarbures, ventilée par collectivité.
	 */
	protected function getAnnexHydrocarbons(): string {

		$h = '';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("84").'</td>';
				$h .= '<td colspan="2">';
					$h .= s("Taxe sur l’exploration d’hydrocarbures calculée selon le barème fixé à l’article 1590 du CGI et perçue au profit des collectivités territoriales");
				$h .= '</td>';
				$h .= '<td class="font-sm text-center">'.s("Base INSEE de la collectivité").'</td>';
				$h .= '<td class="font-sm text-center">'.s("Montant").'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4291").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4291', $this->data['4291'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

			for($i = 0; $i < 5; $i++) {

				$h .= '<tr>';
					$h .= '<td class="vat-cerfa-number"></td>';
					$h .= '<td colspan="2">';
						$h .= '<span class="ml-1">';
							$h .= s("– Droits pour le département ou la collectivité territoriale :");
						$h .= '</span>';
					$h .= '</td>';
					$h .= $this->indexedText('4291-code', $i);
					$h .= $this->indexedInput('4291-amount', $i);
					$h .= '<td class="vat-cerfa-identifier"></td>';
					$h .= '<td class="vat-cerfa-input"></td>';
				$h .= '</tr>';

			}

		return $h;

	}

	/**
	 * Ligne 89 - contribution sur les boissons non alcooliques.
	 */
	protected function getAnnexSoftDrinks(): string {

		$h = '';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number">'.s("89").'</td>';
				$h .= '<td colspan="2">';
					// Tarif du millésime rendu : en dur, l'écran annoncerait un tarif et le total en
					// appliquerait un autre
					$h .= s("Contribution sur les boissons non alcooliques (CGI, art. 1613 quater II 1°), {value} € / hL", \util\TextUi::number($this->getLibClass()::NON_ALCOHOLIC_BEVERAGE_PRICE));
				$h .= '</td>';
				$h .= '<td>'.s("Nombre d'hectolitres").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4296-number', $this->data['4296-number'] ?? 0, $this->attributes).'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("4296").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('4296', $this->data['4296'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

		return $h;

	}

	/**
	 * Ligne 94 - taxe sur la mise en relation par voie électronique.
	 */
	protected function getAnnexTransportPlatforms(): string {

		$h = '';

			$h .= $this->basedLine('94', s("Taxe sur les exploitants de plateformes de mise en relation par voie électronique en vue de fournir certaines prestations de transport (CGI, article 300 bis)"), '4322', s("Base imposable"), labelColspan: 2);

		return $h;

	}


	/**
	 * Cadre V - consommateurs d'énergie : régularisation d'accise.
	 */
	protected function getExcises(): string {

		$h = '';

		$h .= '<table class="vat-cerfa vat-cerfa-excises" data-chapter="5">';

			$h .= '<tr>';
				$h .= '<th class="vat-cerfa-chapter-title" colspan="12">'.s("V - CONSOMMATEURS D'ÉNERGIE : RÉGULARISATION D'ACCISE SUR LES ÉNERGIES").' <span class="vat-not-auto">'.s("Cette section est à remplir manuellement").'</th>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number"></td>';
				$h .= '<th></th>';
				$h .= '<th colspan="7">'.s("Crédit d'accise sur les énergies").'</th>';
				$h .= '<th colspan="3">'.s("Versement d'accise sur les énergies").'</th>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number"></td>';
				$h .= '<td></td>';
				$h .= '<td class="font-sm text-center">'.s("Crédit constaté (a)").'</td>';
				$h .= '<td class="font-sm text-center" colspan="3">'.s("Crédit imputé sur la TVA (dans la limite de la ligne 33) (b)").'</td>';
				$h .= '<td class="font-sm text-center" colspan="3">'.s("Reliquat de crédit à rembourser<br />(a-b)").'</td>';
				$h .= '<td class="font-sm text-center" colspan="3">'.s("Taxe due").'</td>';
			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<td class="vat-cerfa-number"></td>';
				$h .= '<td></td>';
				$h .= '<td class="font-sm text-center">'.s("Montant").'</td>';
				$h .= '<td></td>';
				$h .= '<td></td>';
				$h .= '<td class="font-sm text-center">'.s("Montant").'</td>';
				$h .= '<td></td>';
				$h .= '<td></td>';
				$h .= '<td class="font-sm text-center">'.s("Montant").'</td>';
				$h .= '<td></td>';
				$h .= '<td></td>';
				$h .= '<td class="font-sm text-center">'.s("Montant").'</td>';
			$h .= '</tr>';

			$h .= $this->getExciseRows();

			$h .= $this->getExciseTotals();

		$h .= '</table>';

		return $h;

	}

	/**
	 * Les lignes d'énergie du cadre V, dans l'ordre du formulaire : le 11417*26 intercale la
	 * majoration après chaque énergie.
	 */
	protected function getExciseRows(): string {

		$h = '';

		$h .= $this->exciseLine(s("Accise sur l'électricité"), 'electricite', ['X1', '8100'], ['Y1', '8110'], ['Z1', '8120']);
		$h .= $this->exciseLine(s("Majoration de l’accise sur l’électricité"), 'electricite-majoration', ['M1', '8200'], ['M4', '8210'], ['M7', '8220'], strong: TRUE);
		$h .= $this->exciseLine(s("Accise sur les gaz naturels"), 'gaz', ['X2', '8101'], ['Y2', '8111'], ['Z2', '8121']);
		$h .= $this->exciseLine(s("Majoration de l’accise sur les gaz naturels"), 'gaz-majoration', ['M2', '8201'], ['M5', '8211'], ['M8', '8221'], strong: TRUE);
		$h .= $this->exciseLine(s("Accise sur les charbons"), 'charbon', ['X3', '8102'], ['Y3', '8112'], ['Z3', '8122']);
		$h .= $this->exciseLine(s("Majoration de l’accise sur les charbons"), 'charbon-majoration', ['M3', '8202'], ['M6', '8212'], ['M9', '8222'], strong: TRUE);
		$h .= $this->exciseLine(s("Accise sur les autres produits énergétiques"), 'others', ['XA', '8105'], ['YA', '8115'], NULL, strong: TRUE);
		$h .= $this->exciseLine(s("Accise sur le gazole non routier agricole"), NULL, NULL, NULL, ['ZB', '8125'], strong: TRUE);

		return $h;

	}

	/**
	 * Ligne TOTAL du cadre V : les formules affichées suivent l'ordre des lignes du millésime.
	 */
	protected function getExciseTotals(): string {

		return $this->exciseTotalLine([
			['X4', ['X1', 'X2', 'X3', 'M1', 'M2', 'M3', 'XA'], 'X5'],
			['Y4', ['Y1', 'Y2', 'Y3', 'M4', 'M5', 'M6', 'YA'], 'Y5'],
			['Z4', ['Z1', 'Z2', 'Z3', 'M7', 'M8', 'M9', 'ZB'], 'Z5'],
		]);

	}


	/**
	 * Cadre VI - récapitulation, et base de calcul des acomptes de l'exercice suivant.
	 */
	protected function getSummary(): string {

		$h = '';

		$h .= '<table class="vat-cerfa">';

			$h .= '<tr>';
				$h .= '<th class="vat-cerfa-chapter-title" colspan="8">'.s("VI - RÉCAPITULATION").'</th>';
			$h .= '</tr>';

			$h .= '<tr>';

				$h .= '<td class="vat-cerfa-number">'.s("49").'</td>';
				$h .= '<td>'.s("Solde excédentaire (report de la ligne 35)").'</td>';
				$h .= '<td class="vat-cerfa-identifier"></td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('49-number', $this->data['0020'] ?? 0, $this->attributes).'</td>';

				$h .= '<td class="vat-cerfa-number">'.s("X5").'</td>';
				$h .= '<td>'.s("Crédit d’accise sur les énergies des consommateurs imputé sur la TVA (report de la ligne X4)").'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("8103").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('8103', $this->data['8103'] ?? 0, $this->attributes).'</td>';

			$h .= '</tr>';

			$h .= '<tr>';

				$h .= '<td class="vat-cerfa-number">'.s("50").'</td>';
				$h .= '<td>'.s("Remboursement de crédit de TVA demandé au cadre VII").'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("8002").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('8002', $this->data['8002'] ?? 0, $this->attributes).'</td>';

				$h .= '<td class="vat-cerfa-number">'.s("54").'</td>';
				$h .= '<td>'.s("TVA nette due (ligne 33 – ligne X5)").'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("8901").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('8901', $this->data['8901'] ?? 0, $this->attributes).'</td>';

			$h .= '</tr>';

			$h .= '<tr>';

				$h .= '<td class="vat-cerfa-number">'.s("51").'</td>';
				$h .= '<td>'.s("Crédit à reporter (cette somme, ligne 49 - 50, est à reporter ligne 24 de la prochaine déclaration CA 12 / CA 12 E)").'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("8003").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('8003', $this->data['8003'] ?? 0, $this->attributes).'</td>';

				$h .= '<td class="vat-cerfa-number">'.s("55").'</td>';
				$h .= '<td>'.s("Taxes assimilées (total lignes 36 à 94)").'</td>';
				$h .= '<td class="vat-cerfa-identifier"></td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('55-number', $this->data['55-number'] ?? 0, $this->attributes).'</td>';

			$h .= '</tr>';

			$h .= '<tr>';

				$h .= '<td class="vat-cerfa-number">'.s("52").'</td>';
				$h .= '<td>'.s("Crédit imputé sur les prochains acomptes").'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("8004").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('8004', $this->data['8004'] ?? 0, $this->attributes).'</td>';

				$h .= '<td class="vat-cerfa-number">'.s("Z5").'</td>';
				$h .= '<td>'.s("Total de l’accise sur les énergies dû par les consommateurs (report de la ligne Z4)").'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("8123").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('8123', $this->data['8123'] ?? 0, $this->attributes).'</td>';

			$h .= '</tr>';

			$h .= '<tr>';

				$h .= '<td class="vat-cerfa-number">'.s("Y5").'</td>';
				$h .= '<td>'.s("Remboursement de reliquat d’accise sur les énergies demandé par les consommateurs (report de la ligne Y4)").'</td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("8113").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('8113', $this->data['8113'] ?? 0, $this->attributes).'</td>';

				$h .= '<td class="vat-cerfa-number"></td>';
				$h .= '<td class="vat-cerfa-identifier text-center" colspan="3">'.s("ATTENTION ! UNE SITUATION DE TVA CRÉDITRICE (LIGNE 49 SERVIE) NE DISPENSE PAS DU PAIEMENT DES TAXES ASSIMILÉES DÉCLARÉES LIGNE 55 ET DE L’ACCISE SUR LES ÉNERGIES DÉCLARÉE LIGNE Z5.").'</td>';

			$h .= '</tr>';

			$h .= '<tr>';

				$h .= '<td colspan="4" class="text-center"><small>'.s("Acomptes (Indiquez les années des acomptes déduits I. 30)").'</small></td>';

				$h .= '<td class="vat-cerfa-number"></td>';
				$h .= '<td colspan="3"></td>';

			$h .= '</tr>';

			$h .= '<tr>';

				$years = [];
				for($i = \Clock::year() - 5; $i < \Clock::year() + 5; $i++) {
					$years[$i] = $i;
				}

				$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("58").'</span></td>';
				$h .= '<td colspan="3">';
					$h .= '<div style="display: flex; align-items: center;">';
						$h .= s("Juillet").'&nbsp;:&nbsp;'.$this->form->select(
							'deposit[0][year]', $years, $this->data['deposit'][0]['year'] ?? NULL, $this->attributes
						);
						$h .= '&nbsp;'.s("Décembre").'&nbsp;:&nbsp;'.$this->form->select(
							'deposit[1][year]', $years, $this->data['deposit'][1]['year'] ?? NULL, $this->attributes
						);
						$h .= '</div>';
					$h .= '</td>';
				$h .= '<td class="vat-cerfa-number">'.s("56").'</td>';
				$h .= '<td>'.s("TOTAL À PAYER (lignes 54 + 55 + Z5)").'<br /><small>'.s("(N’oubliez pas d’effectuer le règlement correspondant)").'</small></td>';
				$h .= '<td class="vat-cerfa-identifier">'.s("9992").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('9992', $this->data['9992'] ?? 0, $this->attributes).'</td>';

			$h .= '</tr>';

			$h .= '<tr>';
				$h .= '<th class="vat-cerfa-title vat-upper" colspan="8">'.s("BASE DE CALCUL DES ACOMPTES DUS AU TITRE DE L’EXERCICE SUIVANT").'</th>';
			$h .= '</tr>';

			$h .= '<tr>';

				$h .= '<td class="vat-cerfa-number">'.s("57").'</td>';
				$h .= '<td colspan="6">'.s("TVA [ligne 16 – (lignes 11 + 12 + 22)]").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('57-number', $this->data['57-number'] ?? 0, $this->attributes).'</td>';

			$h .= '</tr>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Cadre VII - demande de remboursement.
	 */
	protected function getRefund(): string {

		$h = '';

		$h .= '<table class="vat-cerfa">';

			$h .= '<tr>';
				$h .= '<th class="vat-cerfa-chapter-title" colspan="8">'.s("VII - Demande de remboursement").'</th>';
			$h .= '</tr>';
			$h .= '<tr>';
				$h .= '<td>'.s("Crédit remboursable dégagé à la clôture de l’année ou de l’exercice (≥ 150 €, ou, < à 150 € uniquement en cas de cession, décès, entrée dans un groupe TVA) (ligne 29)").'</td>';
				$h .= '<td class="vat-cerfa-number">'.s("a").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('reimburse-a', $this->data['reimburse-a'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';
			$h .= '<tr>';
				$h .= '<td>'.s("Excédent de versement dégagé (ligne 34) ").'</td>';
				$h .= '<td class="vat-cerfa-number">'.s("b").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('reimburse-b', $this->data['reimburse-b'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';
			$h .= '<tr>';
				$h .= '<td>'.s("Maximum remboursable (a + b)").'</td>';
				$h .= '<td class="vat-cerfa-number">'.s("c").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('reimburse-c', $this->data['reimburse-c'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';
			$h .= '<tr>';
				$h .= '<td>'.s("Remboursement demandé").'</td>';
				$h .= '<td class="vat-cerfa-number"><span class="vat-not-auto">'.s("d").'</span></td>';
				$h .= '<td class="vat-cerfa-input" data-wrapper="reimburse-d">'.$this->form->number('reimburse-d', $this->data['reimburse-d'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';
			$h .= '<tr>';
				$h .= '<td>'.s("Crédit reportable (c – d)").'</td>';
				$h .= '<td class="vat-cerfa-number">'.s("e").'</td>';
				$h .= '<td class="vat-cerfa-input">'.$this->form->number('reimburse-e', $this->data['reimburse-e'] ?? 0, $this->attributes).'</td>';
			$h .= '</tr>';

		$h .= '</table>';

		$h .= $this->getRefundAction('reimburse-d');

		return $h;

	}
}
?>
