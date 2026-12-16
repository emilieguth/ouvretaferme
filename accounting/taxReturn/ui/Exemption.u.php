<?php
namespace taxReturn;

/**
 * L'exonération des plus-values de l'exercice au titre de l'article 151 septies du CGI, telle que la page 1 de la 2139
 * la propose à la ligne 7 (lot L9c, planche 1 du 20/10/2026) : la note sous la case à long terme, et le panneau qui
 * détaille le calcul. Les phrases sont celles de la fiche (\asset\AssetUi::getFiscalExemption()), au pluriel de l'exercice.
 */
class ExemptionUi {

	public static function urlDetail(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): string {
		return TaxReturnUi::url($eStructure, $eFinancialYear).':detailExemption';
	}

	/**
	 * Le taux et ce qui le fonde, en une ligne sous la case à long terme. L'absence de plus-value nette passe avant
	 * tout le reste : il n'y a rien à exonérer.
	 *
	 * @param array $exemption Les montants exonérés (ExemptionLib::applyAmounts())
	 */
	public function getNote(array $exemption): string {

		if($exemption['reason'] === ExemptionLib::NO_GAIN) {
			return s("Pas de plus-value nette sur l'exercice, rien à exonérer");
		}

		if($exemption['rate'] === NULL) {

			return match($exemption['reason']) {
				ExemptionLib::RECEIPTS_MISSING => ($exemption['yearsMissing'] === []) ?
					s("À vérifier, exercices clos en {years} absents", ['years' => $this->getYears($exemption['years'])]) :
					s("À vérifier, recettes de {years} absentes", ['years' => $this->getYears($exemption['yearsMissing'])]),
				ExemptionLib::STARTED_AT_MISSING => s("À vérifier, année de création absente"),
				ExemptionLib::ACTIVITY_UNDECIDED => s("À vérifier, cinq ans d'activité atteints si elle a commencé au plus tard le {date}", ['date' => \util\DateUi::numeric($exemption['limitDate'], \util\DateUi::DATE)]),
				ExemptionLib::ANCILLARY => s("À vérifier, recettes de l'activité annexe"),
				ExemptionLib::DEP, ExemptionLib::DEP_UNREAD => s("À vérifier, matériel roulant et déduction pour épargne de précaution"),
			};

		}

		if($exemption['rate'] === 0.0) {

			return match($exemption['reason']) {
				ExemptionLib::ACTIVITY => s("0 %, activité commencée en {year}, moins de cinq ans", ['year' => $exemption['startedAt']]),
				ExemptionLib::RECEIPTS => s("0 %, recettes de {amount} en moyenne, au-delà de {limit}", ['amount' => $this->getReceipts($exemption), 'limit' => \util\TextUi::money(ExemptionLib::PARTIAL_LIMIT, precision: 0)]),
			};

		}

		$rate = $this->getRate($exemption);

		return match($exemption['reason']) {
			ExemptionLib::RECEIPTS => s("{rate}, activité depuis {year} et recettes de {amount} en moyenne", ['rate' => $rate, 'year' => $exemption['startedAt'], 'amount' => $this->getReceipts($exemption)]),
			ExemptionLib::MICRO => s("{rate}, activité depuis {year}", ['rate' => $rate, 'year' => $exemption['startedAt']]),
			ExemptionLib::LOSS => s("{rate}, sinistre, sans condition de cinq ans d'activité", ['rate' => $rate]),
		};

	}

	/**
	 * Le calcul de l'exonération : la phrase du taux, puis les plus-values nettes du 2139-Bis, ce qui en est exonéré et
	 * ce qui reste imposable, puis les conditions que {siteName} ne lit pas. Un zéro et un montant à vérifier restent
	 * vides : « à renseigner » ne se pose que sur la case, là où il se saisit.
	 *
	 * @param array $exemption Les montants exonérés, avec les adresses et les droits de la page, et `taxed` (ExemptionLib::getTaxed())
	 * @param array $disposalTotals Les totaux du cadre E (FixedAssetLib::getDisposalTotals())
	 * @param array $cases Les cases de la page 1
	 * @param bool $isWritable Le droit de saisir les cases de la page 1, sans lequel la consigne de les renseigner tombe
	 */
	public function getDetail(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $exemption, array $disposalTotals, array $cases, bool $isWritable): \Panel {

		$h = '<p>';
			$h .= '<span class="badge badge-reference">7</span> ';
			$h .= s("2139, exercice {year}", ['year' => $eFinancialYear->getLabel()]);
		$h .= '</p>';

		$uiDeclaration = new DeclarationUi();

		foreach([DeclarationLib::LONG_EXEMPT, DeclarationLib::SHORT_EXEMPT] as $code) {

			$case = $cases[$code];

			if($case['isManual'] === FALSE) {
				continue;
			}

			$arguments = [
				'date' => \util\DateUi::numeric($case['entry']['updatedAt'], \util\DateUi::DATE),
				'user' => \user\UserUi::name($case['entry']['updatedBy']),
				'value' => $uiDeclaration->getValue($code, $case['value'], '0'),
				'computed' => $uiDeclaration->getValue($code, $case['computed'], '0'),
			];

			$h .= '<div class="util-block-info">';
				$h .= match($code) {
					DeclarationLib::LONG_EXEMPT => s("{user} a saisi {value} à long terme le {date}, à la place du calcul {computed}.", $arguments),
					DeclarationLib::SHORT_EXEMPT => s("{user} a saisi {value} à court terme le {date}, à la place du calcul {computed}.", $arguments),
				};
			$h .= '</div>';

		}

		$h .= $this->getSentence($eStructure, $exemption, $isWritable);
		$h .= $this->getTable($eStructure, $eFinancialYear, $exemption, $disposalTotals);

		$h .= '<h3 class="mt-2">'.s("Les conditions de l'exonération").'</h3>';
		$h .= '<p>'.$this->getConditions().'</p>';

		return new \Panel(
			id: 'panel-tax-return-detail',
			title: s("Plus-values exonérées"),
			body: $h
		);

	}

	/**
	 * Les seuils et les cas que {siteName} ne lit pas, sous le tableau du panneau, et sous la case d'une liasse qui ne
	 * propose rien.
	 */
	public function getConditions(): string {
		return s("Après cinq ans d'activité, l'article 151 septies exonère en totalité jusqu'à 350&nbsp;000&nbsp;€ de recettes et en partie jusqu'à 450&nbsp;000&nbsp;€. Pour la cession d'une entreprise ou d'une branche complète d'activité à un jeune agriculteur aidé, ces seuils passent à 450&nbsp;000&nbsp;€ et 550&nbsp;000&nbsp;€. Les cinq ans ne sont pas exigés pour une indemnité d'assurance ou une expropriation. Un matériel roulant acquis pendant un exercice où la DEP a été rapportée et cédé dans les deux ans n'est pas exonéré, sauf cessation de l'activité (article 73, 4).");
	}

	/**
	 * En vert dès qu'une part est exonérée, en bleu sinon, puisque rien n'y est une erreur (planche de L9, 6B). Qui ne
	 * peut pas saisir les deux cases lit le constat sans la consigne de les renseigner.
	 */
	protected function getSentence(\structure\Structure $eStructure, array $exemption, bool $isWritable): string {

		$link = '<a href="'.encode($exemption['url']).'" target="_blank">';

		if($exemption['reason'] === ExemptionLib::NO_GAIN) {
			return '<div class="util-block-info">'.s("Il n'y a pas de plus-value nette sur l'exercice, donc rien à exonérer (<link>article 151 septies du CGI</link>).", ['link' => $link]).'</div>';
		}

		if($exemption['rate'] !== NULL and $exemption['rate'] > 0.0) {
			return '<div class="util-block-success">'.$this->getShare($exemption, $link).'</div>';
		}

		$years = $this->getYears($exemption['years']);

		$text = match($exemption['reason']) {
			ExemptionLib::ACTIVITY => s("Les plus-values de l'exercice ne sont pas exonérées. L'<link>article 151 septies du CGI</link> demande cinq ans d'activité, et la vôtre a commencé en {year}.", ['link' => $link, 'year' => $exemption['startedAt']]),
			ExemptionLib::RECEIPTS => s("Les plus-values de l'exercice ne sont pas exonérées. L'<link>article 151 septies du CGI</link> demande des recettes inférieures à {limit} en moyenne, et les vôtres sont de {amount} en moyenne en {years}.", ['link' => $link, 'limit' => \util\TextUi::money(ExemptionLib::PARTIAL_LIMIT, precision: 0), 'amount' => $this->getReceipts($exemption), 'years' => $years]),
			ExemptionLib::RECEIPTS_MISSING => $this->getReceiptsMissing($exemption, $link, $isWritable),
			ExemptionLib::STARTED_AT_MISSING => s("L'exonération (<link>article 151 septies du CGI</link>) demande cinq ans d'activité, et l'année de création de votre structure n'est pas renseignée.", ['link' => $link]),
			ExemptionLib::ACTIVITY_UNDECIDED => s("L'exonération (<link>article 151 septies du CGI</link>) demande cinq ans d'activité à la clôture de l'exercice, le {endDate}. Votre structure, créée en {year}, les atteint si son activité a commencé au plus tard le {limitDate}. Sinon, les plus-values de l'exercice ne sont pas exonérées.", ['link' => $link, 'endDate' => \util\DateUi::numeric($exemption['endDate'], \util\DateUi::DATE), 'year' => $exemption['startedAt'], 'limitDate' => \util\DateUi::numeric($exemption['limitDate'], \util\DateUi::DATE)]),
			ExemptionLib::ANCILLARY => s("L'exonération (<link>article 151 septies du CGI</link>) dépend de vos recettes de {years}. {siteName} ne sait pas les compter quand votre activité annexe ne se rattache pas au bénéfice agricole (article 75 du CGI), ou quand ce rattachement n'est pas mesuré pour ces années.", ['link' => $link, 'years' => $years]),
			ExemptionLib::DEP => s("Les plus-values de l'exercice ne sont peut-être pas exonérées (<link>article 151 septies du CGI</link>). Une déduction pour épargne de précaution, pour investissement ou pour aléas a été réintégrée sur l'exercice d'acquisition d'un bien cédé. Si c'est une déduction pour épargne de précaution, un matériel roulant cédé dans les deux ans est exclu de l'exonération (article 73 du CGI, II, 4), sauf départ à la retraite, transmission à titre gratuit, apport de l'exploitation ou d'une branche complète d'activité à une société, dissolution ou décès.", ['link' => $link]),
			ExemptionLib::DEP_UNREAD => s("Les plus-values de l'exercice ne sont peut-être pas exonérées (<link>article 151 septies du CGI</link>). Un bien cédé a été acquis sur un exercice qui n'est pas dans {siteName}, et un matériel roulant cédé dans les deux ans de son acquisition est exclu de l'exonération si une déduction pour épargne de précaution a été réintégrée sur cet exercice (article 73 du CGI, II, 4), sauf départ à la retraite, transmission à titre gratuit, apport de l'exploitation ou d'une branche complète d'activité à une société, dissolution ou décès.", ['link' => $link]),
		};

		if(
			$isWritable and
			in_array($exemption['reason'], [ExemptionLib::ANCILLARY, ExemptionLib::DEP, ExemptionLib::DEP_UNREAD], TRUE)
		) {
			$text .= ' '.s("Renseignez les deux cases.");
		}

		$buttons = '';

		if($exemption['reason'] === ExemptionLib::STARTED_AT_MISSING) {

			if($exemption['canWriteStartedAt']) {
				$buttons .= '<a href="'.\structure\StructureUi::urlStructureGeneral($eStructure).'" class="btn btn-outline-primary btn-sm">'.s("Renseigner l'année de création").'</a>';
			} else {
				$text .= ' '.s("Elle se renseigne dans les paramètres de la structure.");
			}

		} else if($exemption['reason'] === ExemptionLib::RECEIPTS_MISSING) {

			foreach($exemption['yearsWritable'] as $year) {
				$buttons .= '<a href="'.\financialYear\IncomeUi::url($year).'" class="btn btn-outline-primary btn-sm">'.s("Saisir {year}", ['year' => $year]).'</a> ';
			}

		}

		$h = '<div class="util-block-info">';
			$h .= $text;
			if($buttons !== '') {
				$h .= '<div class="mt-1">'.$buttons.'</div>';
			}
		$h .= '</div>';

		return $h;

	}

	/**
	 * La part exonérée, avec sa raison. Un sinistre n'exonère que le net de ses plus et moins-values, que la phrase
	 * nomme ; une part entre les deux seuils s'arrondit vers le bas, comme sur la fiche.
	 */
	protected function getShare(array $exemption, string $link): string {

		$arguments = [
			'link' => $link,
			'rate' => $this->getRate($exemption),
			'years' => $this->getYears($exemption['years']),
			'amount' => $this->getReceipts($exemption),
			'total' => \util\TextUi::money(ExemptionLib::TOTAL_LIMIT, precision: 0),
			'partial' => \util\TextUi::money(ExemptionLib::PARTIAL_LIMIT, precision: 0),
		];

		$isLoss = ($exemption['reason'] === ExemptionLib::LOSS);

		if($exemption['rate'] === 1.0) {

			if($isLoss) {
				return s("Les plus-values nettes des sinistres de l'exercice sont exonérées d'impôt sur le revenu en totalité (<link>article 151 septies du CGI</link>), un sinistre n'exigeant pas cinq ans d'activité.", $arguments);
			} else if($exemption['reason'] === ExemptionLib::RECEIPTS) {
				return s("Les plus-values nettes de l'exercice sont exonérées d'impôt sur le revenu en totalité (<link>article 151 septies du CGI</link>), votre activité ayant au moins cinq ans et vos recettes de {years} étant de {amount} en moyenne.", $arguments);
			} else {
				return s("Les plus-values nettes de l'exercice sont exonérées d'impôt sur le revenu en totalité (<link>article 151 septies du CGI</link>), votre activité ayant au moins cinq ans.", $arguments);
			}

		}

		if($exemption['rate'] === 0.5) {

			if($isLoss) {
				return s("La moitié des plus-values nettes des sinistres de l'exercice est exonérée d'impôt sur le revenu (<link>article 151 septies du CGI</link>), un sinistre n'exigeant pas cinq ans d'activité, et vos recettes de {years} étant de {amount} en moyenne, entre {total} et {partial}.", $arguments);
			} else {
				return s("La moitié des plus-values nettes de l'exercice est exonérée d'impôt sur le revenu (<link>article 151 septies du CGI</link>), vos recettes de {years} étant de {amount} en moyenne, entre {total} et {partial}.", $arguments);
			}

		}

		if($isLoss) {
			return s("{rate} des plus-values nettes des sinistres de l'exercice sont exonérées d'impôt sur le revenu (<link>article 151 septies du CGI</link>), un sinistre n'exigeant pas cinq ans d'activité, et vos recettes de {years} étant de {amount} en moyenne, entre {total} et {partial}.", $arguments);
		} else {
			return s("{rate} des plus-values nettes de l'exercice sont exonérées d'impôt sur le revenu (<link>article 151 septies du CGI</link>), vos recettes de {years} étant de {amount} en moyenne, entre {total} et {partial}.", $arguments);
		}

	}

	/**
	 * Une année civile sans exercice se saisit, par qui peut saisir les recettes de l'année (`yearsWritable`) ; un
	 * exercice décalé qui manque ne se remplace par aucune saisie. Sans saisie, les deux cases se renseignent, par qui
	 * peut les saisir ; aux autres, la phrase s'arrête au constat.
	 */
	protected function getReceiptsMissing(array $exemption, string $link, bool $isWritable): string {

		if($exemption['yearsMissing'] === []) {

			$h = s("L'exonération (<link>article 151 septies du CGI</link>) dépend des recettes de vos exercices clos en {years}, et certains de ces exercices ne sont pas dans {siteName}.", ['link' => $link, 'years' => $this->getYears($exemption['years'])]);

			if($isWritable) {
				$h .= ' '.s("Renseignez les deux cases.");
			}

			return $h;

		}

		if($exemption['yearsMissing'] === $exemption['years']) {
			$h = s("L'exonération (<link>article 151 septies du CGI</link>) dépend de vos recettes de {years}, qui ne sont pas dans {siteName}.", ['link' => $link, 'years' => $this->getYears($exemption['years'])]);
		} else {
			$h = s("L'exonération (<link>article 151 septies du CGI</link>) dépend de vos recettes de {years}, et celles de {missing} ne sont pas dans {siteName}.", ['link' => $link, 'years' => $this->getYears($exemption['years']), 'missing' => $this->getYears($exemption['yearsMissing'])]);
		}

		if($isWritable === FALSE) {
			return $h;
		}

		if($exemption['yearsWritable'] === []) {
			$h .= ' '.s("Renseignez les deux cases.");
		} else if($exemption['yearsWritable'] === $exemption['yearsMissing']) {
			$h .= ' '.s("Saisissez-les, ou renseignez les deux cases.");
		} else {
			$h .= ' '.s("Saisissez celles de {written}, ou renseignez les deux cases.", ['written' => $this->getYears($exemption['yearsWritable'])]);
		}

		return $h;

	}

	/**
	 * Les plus-values nettes du 2139-Bis, qui mènent au cadre E, la reprise de provision de titre écartée du net
	 * exonérable, ce qui est exonéré, et ce qui reste imposable quand un montant connu reste.
	 */
	protected function getTable(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $exemption, array $disposalTotals): string {

		$go = 'href="#tax-return-disposals" data-tab="c" data-url="'.TaxReturnUi::url($eStructure, $eFinancialYear).'" onclick="TaxReturnControl.go(this, event)"';

		$getGross = function(int $value) use($go): string {
			$amount = $this->getAmount($value, '+');
			return ($amount === '') ? '' : '<a '.$go.'>'.$amount.'</a>';
		};

		$h = '<table class="tr-even mt-1">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th></th>';
					$h .= '<th class="text-end">'.s("Court terme").'</th>';
					$h .= '<th class="text-end">'.s("Long terme").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				$h .= '<tr>';
					$h .= '<td>'.s("Plus-values nettes du 2139-Bis").'</td>';
					$h .= '<td class="text-end">'.$getGross($disposalTotals['short']).'</td>';
					$h .= '<td class="text-end">'.$getGross($disposalTotals['long']).'</td>';
				$h .= '</tr>';

				// Sous une plus-value nette à long terme nulle ou négative, rien ne s'exonère, et la reprise se lirait
				// comme un second retrait
				if(
					$exemption['recovery'] > 0 and
					$disposalTotals['long'] > 0
				) {
					$h .= '<tr>';
						$h .= '<td>'.s("Reprise de provision sur un titre").'</td>';
						$h .= '<td class="text-end"></td>';
						$h .= '<td class="text-end">'.$this->getAmount(-$exemption['recovery']).'</td>';
					$h .= '</tr>';
				}

				$h .= '<tr class="tr-bold">';
					$h .= '<td>'.s("Exonérées").'</td>';
					$h .= '<td class="text-end">'.$this->getAmount($exemption['shortExempt']).'</td>';
					$h .= '<td class="text-end">'.$this->getAmount($exemption['longExempt']).'</td>';
				$h .= '</tr>';

				if(
					(int)$exemption['taxed']['short'] > 0 or
					(int)$exemption['taxed']['long'] > 0
				) {
					$h .= '<tr>';
						$h .= '<td>'.s("Restent imposables").'</td>';
						$h .= '<td class="text-end">'.$this->getAmount($exemption['taxed']['short']).'</td>';
						$h .= '<td class="text-end">'.$this->getAmount($exemption['taxed']['long']).'</td>';
					$h .= '</tr>';
				}

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Comme ResultUi::getDetailTotal() : un zéro et un montant inconnu restent vides, une valeur négative porte son
	 * signe, et une positive seulement quand elle compose un total.
	 */
	protected function getAmount(?int $value, string $sign = ''): string {

		if($value === NULL or $value === 0) {
			return '';
		} else if($value < 0) {
			return '-'.\util\TextUi::number(abs($value), 0);
		} else {
			return $sign.\util\TextUi::number($value, 0);
		}

	}

	/**
	 * Le taux porte quatre décimales, donc deux une fois en pourcentage : l'arrondi à deux retire l'erreur du calcul
	 * flottant avant l'arrondi vers le bas, et « 100 % » ne sort que d'une exonération totale. Sous 1 %, cet arrondi
	 * écrirait le zéro d'une exonération qui s'applique.
	 */
	protected function getRate(array $exemption): string {

		$percent = round($exemption['rate'] * 100, 2);

		return ($percent < 1) ? '&lt;&nbsp;'.\util\TextUi::pc(1) : \util\TextUi::pc(floor($percent));

	}

	protected function getReceipts(array $exemption): ?string {
		return ($exemption['receipts'] === NULL) ? NULL : \util\TextUi::money($exemption['receipts'], precision: 0);
	}

	protected function getYears(array $years): string {

		return match(count($years)) {
			1 => (string)$years[0],
			2 => s("{first} et {second}", ['first' => $years[0], 'second' => $years[1]]),
		};

	}

}
?>
