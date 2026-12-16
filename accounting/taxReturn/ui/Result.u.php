<?php
namespace taxReturn;

/**
 * La section B de la 2139-B et le bas du feuillet (incrément 3 de la liasse fiscale), selon la
 * seconde version de la planche, validée le 26/09/2026 :
 * - une case saisissable devient champ dans sa cellule, au clic sur sa valeur ou sur son code
 *   (util-quick-inline), Entrée enregistre, Échap et la perte du focus annulent ;
 * - une case saisie manuellement garde son calcul barré devant la valeur saisie (R66), et sous le
 *   libellé, pendant la saisie, le calcul d'aujourd'hui et le retour au calcul ;
 * - une carte en tête signale les cases dont le calcul a changé depuis la saisie (R68, section 3 A) ;
 * - sans le droit d'écrire, les mêmes valeurs sans champ (R72, section 6).
 *
 * Chaque case est un `<tbody>` qui porte son identifiant : l'enregistrement ne renvoie que les cases
 * qu'il a pu faire bouger (ResultLib::getDependents()), et la piste 6413 fait partie de
 * FM, dont elle disparaît quand FM est saisie manuellement.
 */
class ResultUi {

	/**
	 * Les cases qui ne se saisissent pas dans la cellule : FP et FR s'ouvrent sur leurs lignes de
	 * détail, HK reprend le cadre C du 2139-E (planche, sections 4 et 5), HM s'ouvre sur ses lignes comme
	 * FP et FR.
	 */
	const NOT_INLINE = ['FP', 'HK', 'FR', 'HM'];

	public static function urlUpdateCase(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear): string {
		return TaxReturnUi::url($eStructure, $eFinancialYear).':doUpdateCase';
	}

	public static function urlDetail(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $code): string {
		return TaxReturnUi::url($eStructure, $eFinancialYear).':detailResult?code='.$code;
	}

	/**
	 * Ce qu'ouvre une case (R77) : FM ses comptes, FN les fiches dont l'amortissement excède le fiscal, les totaux leur calcul case par case, FP et FR leurs
	 * lignes, HK le cadre C qu'elle reprend, HN aussi, qui en reprend la ligne de CSG non déductible, CO
	 * et FX les comptes du 2139-A qui les composent. NULL pour une case sans détail.
	 */
	public static function getDetailUrl(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $code): ?string {

		if(in_array($code, ['FM', 'FN'], TRUE) or in_array($code, ResultLib::TOTALS, TRUE)) {
			return self::urlDetail($eStructure, $eFinancialYear, $code);
		}

		if(
			array_key_exists($code, Form2139_2026Lib::PRECOMPUTED) or
			array_key_exists($code, Form2033_2026Lib::PRECOMPUTED)
		) {
			return TaxReturnUi::urlDetail($eStructure, $eFinancialYear, $code);
		}

		return match($code) {
			ResultLib::REINTEGRATIONS, ResultLib::DEDUCTIONS, ResultLib::SOCIAL_ADDITIONS => LineUi::urlLines($eStructure, $eFinancialYear, $code),
			'HK', 'HN' => LineUi::urlLines($eStructure, $eFinancialYear, ResultLib::PROVISIONS),
			default => NULL,
		};

	}

	public function getSection(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $result, bool $isWritable): string {

		$h = '<table class="vat-cerfa tax-return-amounts">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th class="vat-cerfa-title"></th>';
					$h .= '<th class="vat-cerfa-title"></th>';
					$h .= '<th class="vat-cerfa-title text-center">'.s("Montant (€)").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			foreach($this->getRows() as $row) {

				[$kind, $label] = $row;

				$h .= match($kind) {
					'chapter' => '<tbody><tr><th class="vat-cerfa-chapter-title" colspan="3">'.$label.'</th></tr></tbody>',
					'section' => '<tbody><tr><th class="vat-cerfa-title" colspan="3">'.$label.'</th></tr></tbody>',
					'line', 'part', 'total' => self::getBody($row[2], $this->getCaseRows($eStructure, $eFinancialYear, $row[2], $result, $isWritable)),
				};

			}

		$h .= '</table>';

		return new TaxReturnUi()->getForm('<h3 class="mt-2">'.s("Section B · Résultat fiscal").'</h3>', $h);

	}

	/**
	 * Le tbody d'une case, que son enregistrement vide et remplit : une réponse ajax ne peut pas le
	 * remplacer entier, renderOuter() analysant le HTML hors d'un tableau, où tbody, tr et td
	 * disparaissent (lime.js). Le innerHTML d'un tbody, lui, s'analyse dans le contexte du tableau.
	 */
	public static function getBody(string $code, string $rows): string {
		return '<tbody id="tax-return-case-'.$code.'">'.$rows.'</tbody>';
	}

	/**
	 * Les rangs d'une case de la section B, avec les pistes 64116 et 6413 sous FM (R54, R55).
	 */
	public function getCaseRows(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $code, array $result, bool $isWritable): string {

		[$kind, $label] = $this->getRow($code);

		$case = $result['cases'][$code];

		$isInline = (
			$isWritable and
			$case['nature'] !== ResultLib::COPIED and
			in_array($code, self::NOT_INLINE, TRUE) === FALSE
		);

		$text = ($kind === 'part') ? '<i>'.$label.'</i>' : $label;

		$note = $this->getNote($code, $case, $result);

		if($note !== NULL) {
			$text .= '<br><span class="util-annotation">'.$note.'</span>';
		}

		$help = $this->getHelp($eFinancialYear, $code);

		if($help !== NULL) {
			$text .= '<br><span class="util-annotation">'.$help.'</span>';
		}

		[$identifier, $cell, $class, $links] = $this->getCell($eStructure, $eFinancialYear, $code, $case, $isInline);

		// Le code d'une case à lignes ouvre ses lignes, comme celui d'une case saisissable ouvre sa saisie :
		// vide, la case n'a pas d'autre accès pour y ajouter une première ligne
		if(
			$isWritable and
			in_array($code, self::NOT_INLINE, TRUE)
		) {
			$identifier = '<a href="'.self::getDetailUrl($eStructure, $eFinancialYear, $code).'" class="util-quick">'.$identifier.'</a>';
		}

		$today = TaxReturnUi::getToday($eFinancialYear, $code, fn(int $value) => $this->getValue($code, $value, '0'));

		$h = '<tr'.($kind === 'total' ? ' class="tr-bold"' : '').'>';
			$h .= '<td>'.$text.$links.'</td>';
			$h .= '<td class="vat-cerfa-identifier">'.$identifier.'</td>';
			$h .= '<td class="'.$class.'">'.$cell.$today.'</td>';
		$h .= '</tr>';

		if($code === 'FM') {
			$h .= $this->getHint($eStructure, $eFinancialYear, $result, $isWritable);
		}

		return $h;

	}

	/**
	 * Le rang d'une case à renseigner de l'incrément 1, dans le tableau de la 2139-A ou de la section A :
	 * elle se saisit comme une case de la section B (V7).
	 *
	 * @param bool $isPart Un « dont » se lit en italique sous sa ligne, une ligne entière à renseigner en romain
	 * @param int $emptyColumns Les colonnes de montant que le rang laisse vides devant la sienne, dans un tableau qui en a plusieurs
	 */
	public function getToFillRows(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $code, string $label, array $case, bool $isWritable, bool $isPart = TRUE, int $emptyColumns = 0): string {

		[$identifier, $cell, $class, $links] = $this->getCell($eStructure, $eFinancialYear, $code, $case, $isWritable);

		$today = TaxReturnUi::getToday($eFinancialYear, $code, fn(int $value) => $this->getValue($code, $value, '0'));

		$h = '<tr>';
			$h .= '<td>'.($isPart ? '<i>'.$label.'</i>' : $label).$links.'</td>';
			$h .= str_repeat('<td class="vat-cerfa-identifier"></td><td class="vat-cerfa-input"></td>', $emptyColumns);
			$h .= '<td class="vat-cerfa-identifier">'.$identifier.'</td>';
			$h .= '<td class="'.$class.'">'.$cell.$today.'</td>';
		$h .= '</tr>';

		return $h;

	}

	/**
	 * Le code, la cellule, sa classe, et ce qui s'ouvre sous le libellé pendant la saisie.
	 *
	 * Une case vide et une case à zéro sont deux choses (R70) : vide, elle reste marquée à renseigner.
	 */
	public function getCell(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $code, array $case, bool $isInline): array {

		$class = 'vat-cerfa-input text-end';
		$value = $this->getValue($code, $case['value']);

		$identifier = $case['isToFill'] ? '<span class="util-not-auto">'.TaxReturnUi::getCode($code).'</span>' : TaxReturnUi::getCode($code);

		if(TaxReturnUi::isPhoto($eFinancialYear)) {
			$url = NULL;
		} else if($case['nature'] === ResultLib::COPIED) {
			$url = TaxReturnUi::urlDetail($eStructure, $eFinancialYear, 'FJ');
		} else {
			$url = self::getDetailUrl($eStructure, $eFinancialYear, $code);
		}

		// Hors saisie, la valeur ouvre ce qui la compose (R77), y compris celle d'une case saisie manuellement
		$read = function(string $html) use($url, $value): string {

			if($url === NULL or $value === '') {
				return $html;
			}

			return '<a href="'.$url.'">'.$html.'</a>';

		};

		if($case['isManual']) {

			$class .= ' tax-return-manual';

			$view = '<span class="util-strikethrough color-muted">'.$this->getValue($code, $case['computed'], '0').'</span> ';
			$view .= $isInline ? \main\QuickInlineUi::open($value) : $read($value);

		} else if($isInline and $value !== '') {
			$view = \main\QuickInlineUi::open($value);
		} else {
			$view = $read($value);
		}

		$entry = $case['isManual'] ? TaxReturnUi::getManualEntry($case['entry']) : '';

		if($isInline === FALSE) {
			return [$identifier, $view.$entry, $class, ''];
		}

		$id = 'tax-return-box-'.$code;

		$links = [];

		if($case['isManual']) {
			$links[] = s("Calcul {value}", ['value' => $this->getValue($code, $case['computed'], '0')]);
			$links[] = '<a data-ajax="'.self::urlUpdateCase($eStructure, $eFinancialYear).'" post-code="'.$code.'" post-value="">'.s("Revenir au calcul").'</a>';
		}

		if($url !== NULL) {
			$links[] = '<a href="'.$url.'">'.s("Voir le détail du calcul").'</a>';
		}

		return [
			\main\QuickInlineUi::open($identifier, $id),
			\main\QuickInlineUi::get($id, $view, self::urlUpdateCase($eStructure, $eFinancialYear), ['code' => $code], $this->getField($code, $case['value'])).$entry,
			$class,
			($links === []) ? '' : \main\QuickInlineUi::linked($id, implode(' · ', $links), 'div', 'font-sm'),
		];

	}

	/**
	 * Le détail d'une case (R77) : FM ses comptes (R54), un total son calcul case par case (R64, R65).
	 * Une case saisie manuellement dit qui l'a saisie et quand, au-dessus de ce qui la calcule.
	 *
	 * @param array $cases Les cases de l'incrément 1, dont EY que compte le revenu brut social
	 * @param array $descriptions Le libellé de chaque compte de FM
	 */
	public function getDetail(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $code, array $result, array $cases, array $descriptions): \Panel {

		$case = $result['cases'][$code];

		$h = '<p>';
			$h .= '<span class="badge badge-reference">'.$code.'</span> ';
			$h .= s("2139-B, exercice {year}", ['year' => $eFinancialYear->getLabel()]);
		$h .= '</p>';

		if($case['isManual']) {
			$h .= '<div class="util-block-info">';
				$h .= s("{user} a saisi {value} le {date}, à la place du calcul {computed}.", [
					'date' => \util\DateUi::numeric($case['entry']['updatedAt'], \util\DateUi::DATE),
					'user' => \user\UserUi::name($case['entry']['updatedBy']),
					'value' => $this->getValue($code, $case['value'], '0'),
					'computed' => $this->getValue($code, $case['computed'], '0'),
				]);
			$h .= '</div>';
		}

		if($code === 'FM') {
			$h .= $this->getDetailAccounts($eStructure, $eFinancialYear, $result['accounts']['FM'], $descriptions, (int)$case['computed']);
		} else if($code === 'FN') {
			$h .= $this->getDetailAssets($eStructure, $result['excessReintegration']['assets'], (int)$case['computed']);
		} else {
			$h .= $this->getDetailTotal($eStructure, $eFinancialYear, $code, $result, $cases);
		}

		return new \Panel(
			id: 'panel-tax-return-detail',
			title: $this->getRow($code)[1],
			body: $h
		);

	}

	/**
	 * Les fiches dont l'amortissement comptable de l'exercice excède le fiscal, qui font le calcul de FN
	 * (FixedAssetLib::getExcessReintegration()).
	 */
	protected function getDetailAssets(\structure\Structure $eStructure, array $assets, int $computed): string {

		$assets = array_filter($assets, fn($asset) => $asset['reintegrated'] > 0.0);

		if($assets === []) {
			return '<div class="util-empty">'.s("Aucune immobilisation du registre n'a d'amortissement comptable au-delà de son amortissement fiscal sur l'exercice.").'</div>';
		}

		$h = '<table class="tr-even">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th>'.s("Immobilisation").'</th>';
					$h .= '<th class="text-end">'.s("Excédent non déductible").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($assets as $asset) {

					$h .= '<tr>';
						$h .= '<td><a href="'.\structure\StructureUi::urlConnected('/immobilisation/'.$asset['id'], $eStructure).'">'.encode($asset['description']).'</a></td>';
						$h .= '<td class="text-end">'.\util\TextUi::money($asset['reintegrated']).'</td>';
					$h .= '</tr>';

				}

				$h .= '<tr class="tr-bold">';
					$h .= '<td>'.s("Calcul de FN, arrondi à l'euro").'</td>';
					$h .= '<td class="text-end">'.\util\TextUi::number($computed, 0).'</td>';
				$h .= '</tr>';

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	protected function getDetailAccounts(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $accounts, array $descriptions, int $computed): string {

		if($accounts === []) {
			return '<div class="util-empty">'.s("Aucun compte de rémunération de l'exploitant ou des associés n'est mouvementé sur l'exercice.").'</div>';
		}

		$h = '<table class="tr-even">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th class="td-min-content">'.s("Compte").'</th>';
					$h .= '<th>'.s("Libellé").'</th>';
					$h .= '<th class="text-end">'.s("Solde").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($accounts as $accountLabel => $balance) {

					$accountLabel = (string)$accountLabel;

					$h .= '<tr>';
						$h .= '<td class="td-min-content">'.new \overview\CommonUi()->getDropdownClass($eStructure, $eFinancialYear, $accountLabel, $descriptions[$accountLabel]).'</td>';
						$h .= '<td>'.encode($descriptions[$accountLabel]).'</td>';
						$h .= '<td class="text-end">'.\util\TextUi::money($balance).'</td>';
					$h .= '</tr>';

				}

				$h .= '<tr class="tr-bold">';
					$h .= '<td></td>';
					$h .= '<td>'.s("Calcul de FM, arrondi à l'euro").'</td>';
					$h .= '<td class="text-end">'.\util\TextUi::number($computed, 0).'</td>';
				$h .= '</tr>';

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Les cases qu'additionne un total, avec leur signe. FS et FT se partagent le même calcul, comme HO
	 * et HP : le résultat va dans l'une ou dans l'autre selon son signe.
	 */
	protected function getDetailTotal(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, string $code, array $result, array $cases): string {

		$components = in_array($code, ['FS', 'FT'], TRUE) ? ResultLib::FISCAL : ResultLib::SOCIAL;

		$total = 0;

		$h = '<table class="tr-even">';

			$h .= '<thead>';
				$h .= '<tr>';
					$h .= '<th class="td-min-content">'.s("Case").'</th>';
					$h .= '<th>'.s("Libellé").'</th>';
					$h .= '<th class="text-end">'.s("Montant").'</th>';
				$h .= '</tr>';
			$h .= '</thead>';

			$h .= '<tbody>';

				foreach($components as $component => $sign) {

					if($component === 'EY') {
						$value = $cases['EY'];
						$label = s("Cotisations personnelles de l'exploitant");
						$url = TaxReturnUi::urlDetail($eStructure, $eFinancialYear, 'EY');
					} else {
						$value = (int)$result['cases'][$component]['value'];
						$label = $this->getRow($component)[1];
						$url = self::getDetailUrl($eStructure, $eFinancialYear, $component);
					}

					$total += $sign * $value;

					$amount = ($value === 0) ? '' : (($sign < 0) ? '-' : '+').\util\TextUi::number($value, 0);

					$h .= '<tr>';
						$h .= '<td class="td-min-content"><span class="badge badge-reference">'.$component.'</span></td>';
						$h .= '<td>'.$label.'</td>';
						$h .= '<td class="text-end">'.(($url === NULL or $amount === '') ? $amount : '<a href="'.$url.'">'.$amount.'</a>').'</td>';
					$h .= '</tr>';

				}

				$h .= '<tr class="tr-bold">';
					$h .= '<td></td>';
					$h .= '<td>'.match($code) {
						'FS', 'FT' => ($total >= 0) ? s("Bénéfice fiscal, en FS") : s("Déficit fiscal, en FT"),
						'HO', 'HP' => ($total < 0) ? s("Revenu brut social négatif, en HO") : s("Revenu brut social positif, en HP"),
					}.'</td>';
					$h .= '<td class="text-end">'.\util\TextUi::number(abs($total), 0).'</td>';
				$h .= '</tr>';

			$h .= '</tbody>';

		$h .= '</table>';

		return $h;

	}

	/**
	 * Le champ d'une case : les surfaces en hectares et ares, l'effectif avec sa décimale, le taux d'intérêt servi
	 * aux associés en pourcentage, les montants en euros entiers (R69).
	 */
	public function getField(string $code, int|float|null $value): string {

		$form = new \util\FormUi();

		if(in_array($code, ResultLib::AREAS, TRUE)) {

			return $form->inputGroup(
				$form->number('hectares', ($value === NULL) ? NULL : intdiv((int)$value, 100), ['min' => 0]).
				$form->unit(s("ha")).
				$form->number('ares', ($value === NULL) ? NULL : (int)$value % 100, ['min' => 0, 'max' => 99]).
				$form->unit(s("a")),
				['class' => 'tax-return-area']
			);

		}

		if(in_array($code, ResultLib::WORKFORCES, TRUE)) {
			return $form->dynamicField(new Entry(['workforce' => $value]), 'workforce', function(\PropertyDescriber $d) {
				$d->attributes['class'] = 'tax-return-workforce';
			});
		}

		if($code === ResultLib::VAT_LIABILITY) {

			return $form->select('value', [
				ResultLib::VAT_LIABILITY_FULL => $this->getValue($code, ResultLib::VAT_LIABILITY_FULL),
				ResultLib::VAT_LIABILITY_PARTIAL => $this->getValue($code, ResultLib::VAT_LIABILITY_PARTIAL),
			], ($value === NULL) ? NULL : (int)$value);

		}

		if($code === Form2143_2026Lib::DETAILS_RATE) {

			return $form->inputGroup(
				$form->number('value', ($value === NULL) ? NULL : $value / 100, ['min' => 0, 'step' => 0.01]).
				$form->unit('%'),
				['class' => 'tax-return-amount']
			);

		}

		if(in_array($code, [...Form2033_2026Lib::COUNTS, Form2143_2026Lib::DETAILS_COUNT], TRUE)) {
			return $form->number('value', ($value === NULL) ? NULL : (int)$value, ['min' => 0, 'class' => 'tax-return-amount']);
		}

		return $form->inputGroup(
			$form->number('value', ($value === NULL) ? NULL : (int)$value, ['min' => 0]).
			$form->unit('€'),
			['class' => 'tax-return-amount']
		);

	}

	/**
	 * Ce que dit la ligne sous son libellé : pourquoi une case reste à renseigner, ou qu'une somme est
	 * incomplète (R62, R75, R76).
	 */
	protected function getNote(string $code, array $case, array $result): ?string {

		if(
			$code === ResultLib::DEDUCTIONS and
			array_any($result['lines'][ResultLib::DEDUCTIONS], fn($line) => $line['isIncomplete'])
		) {
			return s("Incomplet, sans les cessions à classer");
		}

		if($case['value'] !== NULL) {
			return NULL;
		}

		return match($code) {
			ResultLib::COLLECTED_VAT => $this->getCollectedVatNote($result['collectedVat']),
			'GB', 'GC' => s("En comptabilité TVA incluse seulement"),
			ResultLib::VAT_LIABILITY => $case['isToFill'] ? NULL : s("Pour une exploitation assujettie seulement"),
			default => NULL,
		};

	}

	/**
	 * Ce qu'une case réintègre ou retire et qu'aucun compte ne peut repérer, toujours visible : en FN, ce que le calcul
	 * prend du registre et le plafond d'amortissement d'un véhicule de tourisme, qu'il ne connaît pas (article 39-4 du
	 * CGI, de 9 900 € à 30 000 € selon ses émissions de CO2, 18 300 € sinon), les intérêts de comptes courants d'associés au-delà du taux de
	 * l'article 39-1-3° du CGI en FP pour une société, et pour un exploitant individuel les indemnités journalières portées
	 * en produits en HN (notice 2139, rubrique HN).
	 */
	protected function getHelp(\financialYear\FinancialYear $eFinancialYear, string $code): ?string {

		return match($code) {
			'FN' => s("Le calcul reprend l'amortissement comptable des immobilisations du registre au-delà de leur amortissement fiscal. La part des amortissements d'un véhicule de tourisme au-delà de son plafond, de 9 900 € à 30 000 € selon ses émissions de CO2, est à ajouter au calcul."),
			'FP' => $eFinancialYear->isIndividual() ? NULL : s("Les intérêts de comptes courants d'associés au-delà du taux de l'article 39-1-3° du CGI s'y réintègrent, sur une ligne libre."),
			'HN' => $eFinancialYear->isIndividual() ? s("Les indemnités journalières et autres revenus de remplacement portés en produits s'y ajoutent.") : NULL,
			default => NULL,
		};

	}

	/**
	 * Pourquoi GA, et 374 de la 2033, ne sont pas pré-calculées (R75, précisée le 26/09/2026) : une période que ne couvre
	 * aucune déclaration, une déclaration à cheval sur deux exercices, la ligne d'une déclaration
	 * qui mêle de la TVA autoliquidée aux lignes par taux, ou des sommes à ajouter (Y6). Une raison par ligne, pour que chacune se
	 * corrige là où elle se trouve.
	 */
	public function getCollectedVatNote(array $collectedVat): string {

		if($collectedVat['declarations'] === []) {
			return s("Aucune déclaration de TVA de l'exercice dans {siteName}");
		}

		$notes = [];

		foreach($collectedVat['missing'] as $missing) {

			$notes[] = match($missing['type']) {
				VatLib::UNCOVERED => s("Aucune déclaration de TVA du {from} au {to}", [
					'from' => \util\DateUi::numeric($missing['from'], \util\DateUi::DATE),
					'to' => \util\DateUi::numeric($missing['to'], \util\DateUi::DATE),
				]),
				VatLib::OVERFLOW => s("La déclaration {cerfa} du {from} au {to} déborde de l'exercice", $this->getDeclarationArguments($missing['declaration'])),
				VatLib::OVERLAP => $this->getOverlap($missing),
				VatLib::BASE => ($missing['line'] === VatLib::INTRACOM_GOODS) ?
					s("La déclaration {cerfa} du {from} au {to} compte des acquisitions intracommunautaires de biens dans ses lignes par taux", $this->getDeclarationArguments($missing['declaration'])) :
					s("La ligne {line} de la déclaration {cerfa} du {from} au {to} mêle de la TVA autoliquidée à la TVA collectée", $this->getDeclarationArguments($missing['declaration']) + ['line' => $missing['line']]),
				VatLib::ADDED => s("La déclaration {cerfa} du {from} au {to} porte des sommes à ajouter en ligne {line}, dont {siteName} ne sait pas quelle part est de la TVA collectée", $this->getDeclarationArguments($missing['declaration']) + ['line' => $missing['line']]),
			};

		}

		return implode('<br>', $notes);

	}

	/**
	 * Deux déclarations de TVA qui couvrent les mêmes jours, nommées par leur formulaire et leur période. La phrase
	 * sert à la note de GA et au bloquant `uncomputed`.
	 */
	public function getOverlap(array $missing): string {

		$previous = $this->getDeclarationArguments($missing['previous']);
		$declaration = $this->getDeclarationArguments($missing['declaration']);

		return s("Les déclarations {cerfaPrevious} du {fromPrevious} au {toPrevious} et {cerfa} du {from} au {to} se chevauchent, leur TVA serait comptée deux fois", [
			'cerfaPrevious' => $previous['cerfa'],
			'fromPrevious' => $previous['from'],
			'toPrevious' => $previous['to'],
		] + $declaration);

	}

	protected function getDeclarationArguments(array $declaration): array {

		return [
			'cerfa' => \vat\DeclarationUi::p('cerfa')->values[$declaration['cerfa']],
			'from' => \util\DateUi::numeric($declaration['from'], \util\DateUi::DATE),
			'to' => \util\DateUi::numeric($declaration['to'], \util\DateUi::DATE),
		];

	}

	/**
	 * Les pistes de FM d'une société (R54, R55, Y10) : un solde en 64116 ou en 6413, qui peut porter des
	 * rémunérations d'associés. En reprendre une ajoute son montant au calcul de FM, saisie alors
	 * manuellement, et les pistes disparaissent.
	 */
	protected function getHint(\structure\Structure $eStructure, \financialYear\FinancialYear $eFinancialYear, array $result, bool $isWritable): string {

		if($result['cases']['FM']['isManual']) {
			return '';
		}

		$h = '';

		foreach($result['hints'] as ['account' => $account, 'amount' => $amount]) {

			$arguments = [
				'account' => $account,
				'amount' => \util\TextUi::money($amount, precision: 0),
			];

			$h .= '<tr>';
				$h .= '<td colspan="3">';
					$h .= '<div class="util-block-optional mb-0">';
						$h .= match($account) {
							'64116' => s("Le compte {account} porte {amount} sur l'exercice. Il reçoit la rémunération des associés d'exploitation, qui est déductible. S'il porte des rémunérations d'associés de la société, elles ne le sont pas.", $arguments),
							'6413' => s("Le compte {account} porte {amount} sur l'exercice. Si ce sont des rémunérations d'associés, elles ne sont pas déductibles.", $arguments),
						};
						// Une saisie est positive ou nulle (R69) : un solde créditeur ne se reprend pas
						if(
							$isWritable and
							$amount > 0
						) {
							$h .= ' <a data-ajax="'.self::urlUpdateCase($eStructure, $eFinancialYear).'" post-code="FM" post-value="'.((int)$result['cases']['FM']['computed'] + $amount).'" class="btn btn-sm btn-outline-primary ml-1">'.s("Reprendre dans FM").'</a>';
						}
					$h .= '</div>';
				$h .= '</td>';
			$h .= '</tr>';

		}

		return $h;

	}

	/**
	 * Le libellé d'une case de la section B, ou d'une de ses lignes, que nomment les contrôles.
	 */
	public function getCaseLabel(string $code, ?string $key): string {

		if($key !== NULL) {
			return new LineUi()->getLabel($key);
		}

		// Lue hors du feuillet, une sous-ligne « dont … » a besoin de sa ligne, une surface de sa section, et
		// les sommes de HM et HN de leur chapitre, le revenu brut social
		$line = '';
		$section = '';
		$chapter = '';

		foreach($this->getRows() as $row) {

			if($row[0] === 'chapter') {
				$chapter = $row[1];
				$section = '';
			} else if($row[0] === 'section') {
				$section = $row[1];
			} else if(in_array($row[0], ['line', 'total'], TRUE)) {
				$line = $row[1];
			}

			if(count($row) === 3 and $row[2] === $code) {

				if($row[0] === 'part') {
					return s("{parent}, {label}", ['parent' => $line, 'label' => $row[1]]);
				} else if(
					$section !== '' and
					in_array($code, ResultLib::AREAS, TRUE)
				) {
					return s("{parent}, {label}", ['parent' => $section, 'label' => mb_strtolower($row[1])]);
				} else if(in_array($code, ['HM', 'HN'], TRUE)) {
					return s("{parent}, {label}", ['parent' => $chapter, 'label' => mb_strtolower($row[1])]);
				} else {
					return strip_tags($row[1]);
				}

			}

		}

		throw new \Exception('Unknown case '.$code);

	}

	/**
	 * Une valeur telle qu'elle s'affiche : une surface en hectares et ares, l'effectif avec sa
	 * décimale quand il en a une, un taux en pourcentage, un montant en euros entiers.
	 *
	 * @param string $empty Ce qu'affiche une valeur absente : rien pour une case, zéro pour un calcul
	 */
	public function getValue(string $code, int|float|null $value, string $empty = ''): string {

		if($value === NULL) {
			return $empty;
		}

		if(in_array($code, ResultLib::AREAS, TRUE)) {
			return s("{hectares} ha {ares} a", [
				'hectares' => \util\TextUi::number(intdiv((int)$value, 100), 0),
				'ares' => sprintf('%02d', (int)$value % 100),
			]);
		}

		if(in_array($code, ResultLib::WORKFORCES, TRUE)) {
			return \util\TextUi::number($value, NULL);
		}

		if($code === Form2143_2026Lib::DETAILS_RATE) {
			return s("{value} %", ['value' => \util\TextUi::number($value / 100, 2)]);
		}

		if($code === ResultLib::VAT_LIABILITY) {
			return match((int)$value) {
				ResultLib::VAT_LIABILITY_FULL => s("Totalement (1)"),
				ResultLib::VAT_LIABILITY_PARTIAL => s("Partiellement (2)"),
			};
		}

		return \util\TextUi::number($value, 0);

	}

	protected function getRow(string $code): array {

		foreach($this->getRows() as $row) {
			if(count($row) === 3 and $row[2] === $code) {
				return $row;
			}
		}

		throw new \Exception('Unknown case '.$code);

	}

	/**
	 * Les lignes de la section B et du bas du feuillet, dans l'ordre et avec les libellés du Cerfa
	 * 2026, comme TaxReturnUi::getResultRows().
	 */
	protected function getRows(): array {

		return [
			['chapter', s("Résultat fiscal")],
			['section', s("Résultat comptable")],
			['line', s("Bénéfice comptable"), 'FK'],
			['line', s("Déficit comptable"), 'FL'],
			['section', s("Réintégrations")],
			['line', s("Rémunérations et avantages personnels non déductibles"), 'FM'],
			['line', s("Amortissements excédentaires (art. 39-4 du CGI) et autres amortissements non déductibles"), 'FN'],
			['line', s("Impôts et taxes non déductibles"), 'FO'],
			['line', s("Divers"), 'FP'],
			['part', s("dont provisions non déductibles"), 'HK'],
			['section', s("Déductions")],
			['line', s("Régimes particuliers applicables dans les départements d'outre-mer"), 'FQ'],
			['line', s("Zones franches d'outre-mer"), 'JS'],
			['line', s("Divers"), 'FR'],
			['part', s("dont déduction exceptionnelle (art. 39 decies du CGI)"), 'HL'],
			['section', s("Résultat fiscal")],
			['total', s("Bénéfice fiscal"), 'FS'],
			['total', s("Déficit fiscal"), 'FT'],
			['chapter', s("Renseignements")],
			['line', s("Effectif moyen du personnel"), 'HA'],
			['line', s("Superficie mise à la disposition par l'associé"), 'HB'],
			['section', s("Superficie de l'exploitation")],
			['line', s("Totale"), 'HC'],
			['line', s("En faire-valoir direct"), 'HD'],
			['line', s("En fermage"), 'HE'],
			['line', s("En métayage"), 'HF'],
			['section', s("TVA")],
			['line', s("Exploitation assujettie à la TVA totalement (1) ou partiellement (2)"), ResultLib::VAT_LIABILITY],
			['line', s("TVA collectée"), 'GA'],
			['line', s("TVA déductible sur biens et services (sauf immobilisations)"), 'GB'],
			['line', s("TVA déductible afférente aux stocks"), 'GC'],
			['chapter', s("Revenu brut social")],
			['line', s("Sommes à réintégrer"), 'HM'],
			['line', s("Sommes à déduire"), 'HN'],
			['total', s("Revenu brut social, s'il est négatif"), 'HO'],
			['total', s("Revenu brut social, s'il est positif"), 'HP'],
		];

	}

}
?>
