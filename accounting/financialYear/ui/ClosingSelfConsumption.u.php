<?php
namespace financialYear;

/**
 * Le point « selfConsumption » de la clôture : la valeur de l'autoconsommation, saisie par client, et la
 * TVA déduite à rendre sur ce qui a été consommé (planche validée le 2026-11-11, forme A, une seule carte).
 *
 * L'écran de clôture est lui-même un formulaire : chaque bloc ramasse ses champs, marqués
 * `data-self-consumption`, par `FinancialYearReconciliation.collectSelection()` et les poste à
 * l'adresse qu'il porte. La même carte se rend sur la page du point, que la clôture du livre des recettes
 * et la déclaration annuelle désignent. Le tableau d'écriture est celui des autres points de la clôture,
 * hérité de `ClosingSelectionUi`.
 */
class ClosingSelfConsumptionUi extends ClosingSelectionUi {

	const BLOCK_VALUE = 'financial-year-self-consumption';
	const BLOCK_REVERSAL = 'financial-year-self-consumption-reversal';
	const BLOCK_CHOICE = 'financial-year-self-consumption-choice';

	const PRODUCTS_SHOWN = 4;

	public function __construct() {

		\Asset::js('financialYear', 'reconciliation.js');
		\Asset::js('financialYear', 'selfConsumption.js');

	}

	public static function getTitle(array $selfConsumption): string {

		if($selfConsumption['isCashReceipts'] === FALSE) {
			return s("Comptabiliser votre autoconsommation de {year}", ['year' => $selfConsumption['year']]);
		}

		if($selfConsumption['isComplete']) {
			return s("Votre autoconsommation de {year}", ['year' => $selfConsumption['year']]);
		}

		if($selfConsumption['isValueComplete']) {
			return s("Indiquer la TVA à rendre sur votre autoconsommation de {year}", ['year' => $selfConsumption['year']]);
		}

		return s("Saisir la valeur de votre autoconsommation de {year}", ['year' => $selfConsumption['year']]);

	}

	/** Ce que le point demande, tant que la valeur n'est pas dite : une fois saisie, le tableau parle seul. */
	public static function getIntro(FinancialYear $eFinancialYear, array $selfConsumption): ?string {

		if($selfConsumption['isValueComplete'] or $selfConsumption['isUndecided']) {
			return NULL;
		}

		if($eFinancialYear->isIndividual()) {
			return s("Les produits que vous prenez pour vous et votre famille sans les payer entrent dans votre résultat, à ce qu'ils vous ont coûté à produire. Indiquez ce prix de revient hors taxe pour chaque client que vous avez créé pour votre autoconsommation dans vos ventes. Le relevé de ses ventes vous sert de repère, Ouvretaferme ne calcule pas cette valeur à votre place.");
		}

		$isTaxed = (array_filter($selfConsumption['rows'], fn(array $row) => $row['isTaxed']) !== []);

		return ($isTaxed
				? s("Les produits que vos associés prennent sans les payer entrent dans le résultat de la société, à ce qu'ils lui ont coûté à produire, et sont soumis à la TVA au taux de ces produits.")
				: s("Les produits que vos associés prennent sans les payer entrent dans le résultat de la société, à ce qu'ils lui ont coûté à produire."))
			.' '.s("Indiquez ce prix de revient hors taxe pour chaque associé. Le relevé de ses ventes vous sert de repère, Ouvretaferme ne calcule pas cette valeur à votre place.");

	}

	/**
	 * La carte entière, pour la page du point : la même que sur l'écran de clôture, liseré à faire au livre
	 * tant que le point attend quelque chose, comme la synthèse le montre.
	 */
	public function getCard(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $selfConsumption): string {

		if($selfConsumption['isComplete']) {
			$accent = 'success';
		} else {
			$accent = $selfConsumption['isCashReceipts'] ? 'todo' : 'info';
		}

		$intro = self::getIntro($eFinancialYear, $selfConsumption);

		$h = '<div class="financial-year-check-content">';
			if($intro !== NULL) {
				$h .= '<p>'.$intro.'</p>';
			}
			$h .= $this->closeCheckDetail($eStructure, $eFinancialYear, $selfConsumption);
		$h .= '</div>';

		return \main\DesignUi::getAccentCard($accent, NULL, encode(self::getTitle($selfConsumption)), $h, margin: 'mb-1');

	}

	public function closeCheckDetail(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $selfConsumption): string {

		if($selfConsumption['hasProductAccount'] === FALSE) {
			return '<p>'.s("Pour comptabiliser votre autoconsommation, ajoutez d'abord à votre plan comptable le compte n°{class}, Production autoconsommée, ou réactivez-le s'il y est déjà. <link>Ouvrir le plan comptable</link>", [
				'class' => \account\AccountSetting::PRODUCT_SELF_CONSUMPTION_ACCOUNT_CLASS,
				'link' => '<a href="'.\structure\StructureUi::urlConnected('/account/', $eStructure).'&classPrefix='.\account\AccountSetting::PRODUCT_SELF_CONSUMPTION_ACCOUNT_CLASS.'">',
			]).'</p>';
		}

		$h = '';

		if($eFinancialYear->isGaec() and $selfConsumption['hasVat']) {

			$h .= $this->getChoice($eStructure, $eFinancialYear, $selfConsumption);

			if($selfConsumption['isUndecided']) {
				return $h;
			}

		}

		$h .= $this->getImportedNotice($selfConsumption);
		$h .= $this->getManual($eStructure, $eFinancialYear, $selfConsumption);

		$h .= $this->openBlock($eStructure, $eFinancialYear, self::BLOCK_VALUE, 'doSave', 'preview');
			$h .= new \util\FormUi()->hidden('part', 'value', ['data-self-consumption' => '1']);
			$h .= $this->getValueTable($eFinancialYear, $selfConsumption, $selfConsumption['values']);
			$h .= $this->getAccountNotices($eStructure, $eFinancialYear, $selfConsumption);
			$h .= $this->getValueEntry($eStructure, $eFinancialYear, $selfConsumption, $selfConsumption['entry']);
		$h .= '</div>';

		$h .= $this->getReversal($eStructure, $eFinancialYear, $selfConsumption);

		if($selfConsumption['isEditable'] === FALSE) {
			$h .= $this->getClosedNotice($eFinancialYear, $selfConsumption);
		}

		return $h;

	}

	private function openBlock(\structure\Structure $eStructure, FinancialYear $eFinancialYear, string $id, string $action, ?string $previewAction): string {

		$h = '<div class="financial-year-reconciliation-form" id="'.$id.'"';
			$h .= ' data-url="'.\structure\StructureUi::urlConnected('/financialYear/selfConsumption:'.$action, $eStructure).'"';
			if($previewAction !== NULL) {
				$h .= ' data-preview-url="'.\structure\StructureUi::urlConnected('/financialYear/selfConsumption:'.$previewAction, $eStructure).'"';
			}
			$h .= ' data-financial-year="'.$eFinancialYear['id'].'"';
			$h .= ' data-check-key="'.ClosingSelfConsumptionLib::CHECK.'"';
			$h .= ' data-manual-complete=""';
			$h .= ' onrender="FinancialYearReconciliation.watchSelection(this);"';
		$h .= '>';

		return $h;

	}

	/** Le choix du GAEC, avant toute valeur (R25 à R27) : il dit si la valeur porte une TVA collectée. */
	private function getChoice(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $selfConsumption): string {

		$form = new \util\FormUi();

		$isOpen = $selfConsumption['isUndecided'];
		$selected = $eFinancialYear['selfConsumptionVat'] ?? $selfConsumption['selfConsumptionVatPrevious']['selfConsumptionVat'] ?? NULL;

		$h = '';

		if($isOpen === FALSE) {

			$h .= '<p class="financial-year-self-consumption-summary">';
				$h .= match($eFinancialYear['selfConsumptionVat']) {
					FinancialYear::EXEMPTION => s("En {year}, les produits pris par les associés ne sont pas soumis à la TVA, et la TVA déduite sur les achats qui ont servi à les produire est reversée.", ['year' => $selfConsumption['year']]),
					FinancialYear::SELF_SUPPLY => s("En {year}, les produits pris par les associés sont soumis à la TVA, au taux de ces produits.", ['year' => $selfConsumption['year']]),
				};
				if($eFinancialYear->acceptSelfConsumptionVat()) {
					$h .= ' <a '.attr('onclick', 'FinancialYearSelfConsumption.change(this)').'>'.s("Changer").'</a>';
				}
			$h .= '</p>';

		}

		if($eFinancialYear->acceptSelfConsumptionVat() === FALSE) {
			return $h;
		}

		$h .= '<div class="financial-year-reconciliation-form'.($isOpen ? '' : ' hide').'" id="'.self::BLOCK_CHOICE.'"';
			$h .= ' data-url="'.\structure\StructureUi::urlConnected('/financialYear/:doUpdateSelfConsumptionVat', $eStructure).'"';
			$h .= ' data-financial-year="'.$eFinancialYear['id'].'"';
			$h .= ' data-check-key="'.ClosingSelfConsumptionLib::CHECK.'"';
			$h .= ' data-manual-complete=""';
			$h .= ' onrender="FinancialYearReconciliation.watchSelection(this);"';
		$h .= '>';

			$h .= '<p>'.s("Comment traiter les produits pris par les associés ?").'</p>';

			$h .= '<div data-wrapper="selfConsumptionVat">';
				$h .= $form->radios('selfConsumptionVat', FinancialYearUi::p('selfConsumptionVat')->values, $selected, [
					'required' => TRUE,
					'callbackRadioAttributes' => fn() => ['data-self-consumption' => '1'],
				]);
			$h .= '</div>';

			if($eFinancialYear['selfConsumptionVat'] === NULL and ($selfConsumption['selfConsumptionVatPrevious']['selfConsumptionVat'] ?? NULL) !== NULL) {
				$h .= '<p class="util-annotation"><span class="util-follow">'.\Asset::icon('link-45deg').'</span> '.s("Repris de votre choix de {year}, à confirmer.", ['year' => FinancialYearUi::getYear($selfConsumption['selfConsumptionVatPrevious'])]).'</p>';
			}

			$h .= '<p class="mt-1">'.s("La doctrine fiscale ne tranche pas ce cas pour un GAEC, c'est donc à vous de choisir. Vous pouvez changer ce choix tant que l'exercice est ouvert, les écritures déjà passées ne sont pas modifiées.").'</p>';

			$h .= '<div class="util-card-buttons mt-1">'.$form->button(s("Enregistrer"), ['class' => 'btn btn-primary', 'onclick' => 'FinancialYearReconciliation.saveSelection(this)']).'</div>';

		$h .= '</div>';

		return $h;

	}

	/** Les ventes déjà passées en comptabilité au prix de vente, que le relevé ne compte pas (R31). */
	private function getImportedNotice(array $selfConsumption): string {

		if($selfConsumption['importedSales']['count'] === 0) {
			return '';
		}

		return \main\DesignUi::getCallout('info', p(
			"{value} vente à vos clients en autoconsommation, pour {amount} TTC, est déjà en comptabilité par l'import de vos ventes, à son prix de vente. Elle n'est pas dans le relevé ci-dessous, et vous n'avez pas à saisir sa valeur une seconde fois.",
			"{value} ventes à vos clients en autoconsommation, pour {amount} TTC, sont déjà en comptabilité par l'import de vos ventes, à leur prix de vente. Elles ne sont pas dans le relevé ci-dessous, et vous n'avez pas à saisir leur valeur une seconde fois.",
			$selfConsumption['importedSales']['count'],
			['amount' => \util\TextUi::money($selfConsumption['importedSales']['amount'])]
		), 'mb-1');

	}

	/** Les écritures au 73 passées à la main, que la structure peut reconnaître comme sa valeur (R32). */
	private function getManual(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $selfConsumption): string {

		$manual = $selfConsumption['manual'];

		if($manual['cOperation']->empty()) {
			return '';
		}

		$h = '<div class="util-block-info mb-1">';

			$h .= '<p>'.p(
				"Vous avez passé vous-même {value} écriture au compte n°{class} de {year}, pour {amount}.",
				"Vous avez passé vous-même {value} écritures au compte n°{class} de {year}, pour {amount}.",
				$manual['cOperation']->count(),
				['amount' => \util\TextUi::money($manual['amount']), 'class' => \account\AccountSetting::PRODUCT_SELF_CONSUMPTION_ACCOUNT_CLASS, 'year' => $selfConsumption['year']]
			).'</p>';

			if($manual['isRecognized']) {
				$h .= '<p>'.s("Vous avez indiqué le {date} que ces écritures sont la valeur de votre autoconsommation de {year}.", [
					'date' => \util\DateUi::numeric($manual['eCheck']['checkedAt'], \util\DateUi::DATE),
					'year' => $selfConsumption['year'],
				]).'</p>';
			} else {
				$h .= '<p>'.s("Si elles sont la valeur de votre autoconsommation de {year}, indiquez-le, et ne saisissez rien de plus ci-dessous.", ['year' => $selfConsumption['year']]).'</p>';
			}

			if($eFinancialYear->acceptCheck()) {
				$h .= '<div class="util-card-buttons mt-1">';
					$h .= new \util\FormUi()->button(
						$manual['isRecognized'] ? s("Revenir sur ce choix") : s("Ce sont mes écritures d'autoconsommation"),
						[
							'class' => 'btn btn-outline-primary btn-sm',
							'data-ajax' => \structure\StructureUi::urlConnected('/financialYear/selfConsumption:'.($manual['isRecognized'] ? 'doUnrecognizeManual' : 'doRecognizeManual'), $eStructure),
							'post-id' => $eFinancialYear['id'],
						]
					);
				$h .= '</div>';
			}

		$h .= '</div>';

		return $h;

	}

	/** Une tête de groupe par client, taux et période, le relevé dessous, la valeur à droite (CL-05). */
	private function getValueTable(FinancialYear $eFinancialYear, array $selfConsumption, array $values): string {

		$form = new \util\FormUi();
		$hasSeveralPeriods = (count($selfConsumption['periods']) > 1);

		$h = '<table class="tr-even util-table-stack util-list-cards">';

			$h .= '<thead><tr>';
				$h .= '<th>'.s("Client en autoconsommation").'</th>';
				$h .= '<th class="text-end">'.s("Prix de vente HT (€)").'</th>';
				$h .= '<th class="text-end">'.s("Prix de revient HT (€)").'</th>';
			$h .= '</tr></thead>';

			foreach($selfConsumption['rows'] as $index => $row) {

				$eSelfConsumption = $row['eSelfConsumption'];
				$isEditable = ($selfConsumption['isEditable'] and $row['isValidated'] === FALSE);

				$name = encode($row['eCustomer']['name']);

				if($row['isTaxed']) {
					$name .= ' · '.s("TVA à {rate}", ['rate' => \util\TextUi::pc($row['vatRate'], 2)]);
				}

				if($hasSeveralPeriods) {
					$name .= ' · '.s("au {date}", ['date' => \util\DateUi::numeric($row['periodEnd'], \util\DateUi::DATE)]);
				}

				$annotation = p("{value} vente", "{value} ventes", $row['sales']);

				if($eFinancialYear->isIndividual() === FALSE and $row['eAccountCounterpart']->notEmpty()) {
					$annotation .= ', '.s("compte courant {account}", ['account' => $row['accountCounterpartLabel']]);
				}

				$h .= '<tbody class="tbody-group tbody-group-fold">';
					$h .= '<tr>';
						$h .= '<td class="util-list-subject">';
							$h .= '<a class="tbody-group-toggle" '.attr('onclick', 'this.closest("tbody").classList.toggle("tbody-group-open")').'>';
								$h .= $name;
								$h .= ' '.\main\DesignUi::getCounter(count($row['products']));
								$h .= \main\DesignUi::getFoldChevron();
							$h .= '</a>';
							$h .= '<div class="util-annotation">'.$annotation.'</div>';
						$h .= '</td>';
						$h .= '<td class="text-end" data-label="'.s("Prix de vente HT (€)").'">'.\util\TextUi::number($row['amountExcludingVat'], 2).'</td>';
						$h .= '<td class="text-end" data-wrapper="value['.$index.']" data-label="'.s("Prix de revient HT (€)").'">';

							if($isEditable) {
								$h .= '<div class="financial-year-amount">';
									$h .= $form->inputGroup(
										$form->number('value['.$index.']', $values[$index], [
											'step' => 0.01,
											'min' => 0,
											'class' => 'text-end',
											'data-self-consumption' => '1',
											'data-confirm-zero' => s("Rien à comptabiliser pour {customer} en {year} ? Aucune écriture ne sera passée pour ce client.", ['customer' => $row['eCustomer']['name'], 'year' => $selfConsumption['year']]),
											'onchange' => 'FinancialYearReconciliation.previewSelection(this)',
										]).
										$form->unit(s("€"))
									);
								$h .= '</div>';
							} else if($values[$index] !== NULL) {
								$h .= \util\TextUi::number($values[$index], 2);
							} else {
								$h .= '<span class="util-empty">'.s("Non saisie").'</span>';
							}

						$h .= '</td>';
					$h .= '</tr>';
				$h .= '</tbody>';

				if($row['products'] !== []) {

					$h .= '<tbody class="tbody-group-sub">';

						foreach(array_slice($row['products'], 0, self::PRODUCTS_SHOWN) as $product) {
							$h .= '<tr>';
								$h .= '<td class="util-list-subject">'.encode($product['name']).'<div class="util-annotation">'.s("Quantité {value}", ['value' => \util\TextUi::number($product['number'])]).'</div></td>';
								$h .= '<td class="text-end" data-label="'.s("Prix de vente HT (€)").'">'.\util\TextUi::number($product['amountExcludingVat'], 2).'</td>';
								$h .= '<td></td>';
							$h .= '</tr>';
						}

						$productsHidden = count($row['products']) - self::PRODUCTS_SHOWN;

						if($productsHidden > 0) {
							$h .= '<tr><td colspan="3" class="util-annotation">'.p("et {value} autre produit", "et {value} autres produits", $productsHidden).'</td></tr>';
						}

					$h .= '</tbody>';

				}

			}

		$h .= '</table>';

		return $h;

	}

	/**
	 * Une fiche sans compte débité ouvert ne donne aucune écriture, et le dit (CL-31, CL-63) : en société,
	 * sa fiche se corrige ; en entreprise individuelle, c'est le compte de l'exploitant qui manque.
	 */
	private function getAccountNotices(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $selfConsumption): string {

		$h = '';
		$customersShown = [];

		foreach($selfConsumption['rows'] as $row) {

			$eCustomer = $row['eCustomer'];

			if($row['eAccountCounterpart']->notEmpty() or in_array($eCustomer['id'], $customersShown, TRUE)) {
				continue;
			}

			$customersShown[] = $eCustomer['id'];

			if($eFinancialYear->isIndividual()) {
				$h .= \main\DesignUi::getCallout('todo', s("Pour comptabiliser votre autoconsommation, ajoutez d'abord à votre plan comptable le compte de l'exploitant, compte n°{class}, ou réactivez-le s'il y est déjà.", ['class' => \account\AccountSetting::OWNER_S_ACCOUNT_CLASS]), 'mt-1');
				break;
			}

			$link = '<a href="/selling/customer:update?id='.$eCustomer['id'].'">'.s("Modifier la fiche").'</a>';

			if($eCustomer['accountingAccountNumber'] === NULL) {
				$message = s("Aucun compte courant d'associé n'est saisi sur la fiche de {customer}. Aucune écriture n'est passée pour {customer} tant que sa fiche n'est pas corrigée.", ['customer' => encode($eCustomer['name'])]);
			} else {
				$message = s("Le compte {account} de cette fiche n'est plus un compte courant d'associé ouvert. Aucune écriture n'est passée pour {customer} tant que sa fiche n'est pas corrigée.", ['account' => encode($eCustomer['accountingAccountNumber']), 'customer' => encode($eCustomer['name'])]);
			}

			$h .= \main\DesignUi::getCallout('todo', $message.' '.$link, 'mt-1');

		}

		return $h;

	}

	/**
	 * Sous le tableau : les écritures passées, ou celles que les valeurs donnent et le bouton qui les passe.
	 * Au livre des recettes, « Enregistrer » passe aussi les écritures, comme au réel (R17).
	 */
	public function getValueEntry(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $selfConsumption, array $entry): string {

		$form = new \util\FormUi();
		$h = '<div id="'.self::BLOCK_VALUE.'-entry">';

		if($selfConsumption['isCashReceipts']) {

			// Comme au réel, la phrase attend les écritures passées : une fiche sans compte n'en donne aucune
			if($selfConsumption['isWritten'] and $entry['isDiverging'] === FALSE) {
				$h .= '<p class="mt-1">'.s("Valeurs enregistrées le {date}. Elles entrent dans votre comptabilité au {endDate}, hors de vos recettes.", [
					'date' => \util\DateUi::numeric($selfConsumption['savedAt'], \util\DateUi::DATE),
					'endDate' => \util\DateUi::numeric($eFinancialYear['endDate'], \util\DateUi::DATE),
				]).'</p>';
			}

			if($selfConsumption['isEditable']) {
				$h .= '<div class="util-card-buttons mt-1">'.$form->button(s("Enregistrer"), ['class' => 'btn btn-primary', 'onclick' => 'FinancialYearSelfConsumption.save(this)']).'</div>';
			}

			$h .= '</div>';

			return $h;

		}

		$cOperationWritten = $selfConsumption['cOperationWritten'];
		$isWritten = $selfConsumption['isWritten'];

		if($isWritten and $entry['isDiverging'] === FALSE) {

			$h .= '<div class="financial-year-reconciliation-entry mt-1">';
				$h .= \main\DesignUi::getTitle('h4', s("Écritures passées"));
				$h .= $this->getWrittenSentence($cOperationWritten);
				$h .= $this->getEntryTable($this->getWrittenLines($cOperationWritten));
				$h .= '<div class="util-card-buttons mt-1">';
					$h .= '<a href="'.\structure\StructureUi::urlJournal($eStructure, $eFinancialYear).'/livre-journal?accountLabel='.\account\AccountSetting::PRODUCT_SELF_CONSUMPTION_ACCOUNT_CLASS.'" class="btn btn-outline-primary btn-sm">'.s("Voir au livre journal").'</a>';
					if($selfConsumption['isEditable']) {
						$h .= $form->button(s("Reprendre les écritures"), ['class' => 'btn btn-outline-primary btn-sm', 'onclick' => 'FinancialYearSelfConsumption.save(this)']);
					}
				$h .= '</div>';
			$h .= '</div>';

		} else if($entry['entry'] !== []) {

			$h .= '<div class="financial-year-reconciliation-entry mt-1">';
				$h .= \main\DesignUi::getTitle('h4', s("Écritures proposées"));
				$h .= $this->getEntryTable($entry['entry']);
				if($isWritten) {
					$h .= \main\DesignUi::getCallout('todo', s("Les valeurs ne correspondent plus à ce qui a déjà été enregistré, cliquez sur « Reprendre les écritures » pour mettre à jour vos écritures."), 'mt-1');
				}
				if($selfConsumption['isEditable']) {
					$h .= '<div class="util-card-buttons mt-1">'.$form->button($isWritten ? s("Reprendre les écritures") : s("Passer les écritures"), ['class' => 'btn btn-primary', 'onclick' => 'FinancialYearSelfConsumption.save(this)']).'</div>';
				}
			$h .= '</div>';

		} else if($selfConsumption['isEditable'] and ($isWritten or $entry['isDiverging'])) {

			// Plus aucune valeur à écrire : l'enregistrement retire les groupes passés, ou garde les réponses à 0.
			$h .= '<div class="util-card-buttons mt-1">'.$form->button($isWritten ? s("Retirer les écritures") : s("Enregistrer"), ['class' => 'btn btn-primary', 'onclick' => 'FinancialYearSelfConsumption.save(this)']).'</div>';

		}

		$h .= '</div>';

		return $h;

	}

	/** La TVA à rendre, une fois la valeur dite (R18 à R24bis, R34). */
	private function getReversal(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $selfConsumption): string {

		$reversal = $selfConsumption['reversal'];
		$eSelfConsumptionReversal = $reversal['eSelfConsumptionReversal'];

		$title = $eFinancialYear->isIndividual()
			? s("Rendre la TVA récupérée sur ce que vous avez consommé")
			: s("Rendre la TVA récupérée sur ce que vos associés ont consommé");

		// Une écriture au 73 porte déjà une TVA collectée : rien n'est demandé (R22)
		if($reversal['isDueByForm'] and $reversal['taxed']['amount'] > 0.0) {

			$h = '<div class="financial-year-reconciliation-entry mt-2">';
				$h .= \main\DesignUi::getTitle('h4', $title);
				$h .= '<p>'.s("Vous avez déjà collecté {amount} de TVA dans l'écriture du {date} au compte n°{class}. Une autoconsommation soumise à la TVA ne donne pas lieu au reversement de la TVA déduite.", [
					'date' => \util\DateUi::numeric($reversal['taxed']['date'], \util\DateUi::DATE),
					'class' => \account\AccountSetting::PRODUCT_SELF_CONSUMPTION_ACCOUNT_CLASS,
					'amount' => \util\TextUi::money($reversal['taxed']['amount']),
				]).'</p>';
			$h .= '</div>';

			return $h;

		}

		if($reversal['isShown'] === FALSE and $eSelfConsumptionReversal->empty()) {
			return '';
		}

		$h = '<div class="financial-year-reconciliation-entry mt-2">';

			$h .= \main\DesignUi::getTitle('h4', $title);

			if($eSelfConsumptionReversal->notEmpty() and $eSelfConsumptionReversal['status'] === SelfConsumptionReversal::ALREADY_RETURNED) {

				$h .= '<p>'.s("Vous avez indiqué le {date} avoir déjà rendu cette TVA dans vos déclarations de {year}.", [
					'date' => \util\DateUi::numeric($eSelfConsumptionReversal['updatedAt'], \util\DateUi::DATE),
					'year' => $selfConsumption['year'],
				]).'</p>';

				if($selfConsumption['isEditable'] and $reversal['isValidated'] === FALSE) {
					$h .= '<div class="util-card-buttons mt-1">'.$this->getDeleteReversalButton($eStructure, $eFinancialYear, s("Revenir sur ce choix"), NULL).'</div>';
				}

			} else if($reversal['isWritten']) {

				$h .= $this->getWrittenSentence($reversal['cOperationWritten']);
				$h .= $this->getEntryTable($this->getWrittenLines($reversal['cOperationWritten']));
				$h .= '<p class="util-annotation">'.$this->getDeclarationSentence($eFinancialYear, $selfConsumption).'</p>';
				$h .= '<div class="util-card-buttons mt-1">';
					$h .= '<a href="'.\structure\StructureUi::urlJournal($eStructure, $eFinancialYear).'/livre-journal?hash='.urlencode($eSelfConsumptionReversal['hash']).'" class="btn btn-outline-primary btn-sm">'.s("Voir au livre journal").'</a>';
					if($selfConsumption['isEditable'] and $reversal['isValidated'] === FALSE) {
						$h .= $this->getDeleteReversalButton($eStructure, $eFinancialYear, s("Reprendre l'écriture"), s("L'écriture de la TVA à rendre sera retirée du journal, et vous pourrez en indiquer une autre."));
					}
				$h .= '</div>';

			} else if($selfConsumption['isCashReceipts'] and $eSelfConsumptionReversal->notEmpty()) {

				$h .= '<div class="financial-year-self-consumption-summary">';
					$h .= '<p>'.s("Vous avez indiqué {amount} de TVA à rendre pour {year}, le {date}.", [
						'amount' => \util\TextUi::money($eSelfConsumptionReversal['amount']),
						'year' => $selfConsumption['year'],
						'date' => \util\DateUi::numeric($eSelfConsumptionReversal['updatedAt'], \util\DateUi::DATE),
					]).' '.$this->getDeclarationSentence($eFinancialYear, $selfConsumption).'</p>';
					if($selfConsumption['isEditable']) {
						$h .= '<div class="util-card-buttons mt-1"><a class="btn btn-outline-primary btn-sm" '.attr('onclick', 'FinancialYearSelfConsumption.change(this)').'>'.s("Modifier").'</a></div>';
					}
				$h .= '</div>';

				if($selfConsumption['isEditable']) {
					$h .= '<div class="hide">'.$this->getReversalForm($eStructure, $eFinancialYear, $selfConsumption).'</div>';
				}

			} else if($selfConsumption['isEditable']) {

				$h .= $this->getReversalForm($eStructure, $eFinancialYear, $selfConsumption);

			}

		$h .= '</div>';

		return $h;

	}

	private function getDeleteReversalButton(\structure\Structure $eStructure, FinancialYear $eFinancialYear, string $label, ?string $confirm): string {

		$attributes = [
			'class' => 'btn btn-outline-primary btn-sm',
			'data-ajax' => \structure\StructureUi::urlConnected('/financialYear/selfConsumption:doDeleteReversal', $eStructure),
			'post-id' => $eFinancialYear['id'],
		];

		if($confirm !== NULL) {
			$attributes['data-confirm'] = $confirm;
		}

		return new \util\FormUi()->button($label, $attributes);

	}

	/**
	 * La déclaration qui reprendra le montant (R40) : celle de l'année de l'écriture, ou la suivante quand
	 * celle-ci est déjà déposée. Au livre des recettes, une déclaration déposée se rectifie.
	 */
	public function getDeclarationSentence(FinancialYear $eFinancialYear, array $selfConsumption): string {

		$date = $selfConsumption['reversal']['date'];

		if($date === NULL) {
			return s("Ce montant ira dans la déclaration de TVA de la période de l'écriture.");
		}

		$year = (int)mb_substr($date, 0, 4);

		if($selfConsumption['reversal']['isDeclared'] === FALSE) {
			return s("Ce montant ira dans votre déclaration de TVA de l'année {year}, en ligne 0600.", ['year' => $year]);
		}

		if($selfConsumption['isCashReceipts']) {
			return s("Votre déclaration de TVA de l'année {year} est déjà déposée, sans ce montant. Ouvrez-la pour y ajouter ce montant, puis déposez-la de nouveau comme déclaration rectificative.", ['year' => $year]);
		}

		return s("Votre déclaration de TVA de l'année {year} est déjà déposée. Ce montant ira dans votre déclaration de l'année {next}, en ligne 0600.", ['year' => $year, 'next' => $year + 1]);

	}

	private function getReversalForm(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $selfConsumption, ?float $amount = NULL, ?string $date = NULL): string {

		$form = new \util\FormUi();
		$reversal = $selfConsumption['reversal'];
		$eSelfConsumptionReversal = $reversal['eSelfConsumptionReversal'];

		$amount ??= ($eSelfConsumptionReversal['amount'] ?? NULL);
		$date ??= $reversal['date'];

		$isIndividual = $eFinancialYear->isIndividual();
		$hasAccount = ($isIndividual and $selfConsumption['isCashReceipts'] === FALSE);
		// Au livre, la date proposée suffit, sauf à la déclaration mensuelle ou trimestrielle où il n'y en a pas (CL-21)
		$hasOptions = ($selfConsumption['isCashReceipts'] === FALSE or $date === NULL);

		$h = $this->openBlock($eStructure, $eFinancialYear, self::BLOCK_REVERSAL, 'doReversal', 'preview');

			$h .= $form->hidden('part', 'reversal', ['data-self-consumption' => '1']);

			if($isIndividual) {
				$h .= $this->getWhy($selfConsumption);
				$h .= $this->getEstimate($selfConsumption);
				$h .= '<p class="mt-1"><b>'.s("Indiquer le montant que vous retenez.").'</b></p>';
			}

			if($reversal['isVatEntryBefore']) {
				$h .= \main\DesignUi::getCallout('todo', s("L'écriture de TVA de l'exercice est déjà passée, sans ce montant. Passez celle-ci, puis reprenez l'écriture de TVA.").' <a href="'.\structure\StructureUi::urlConnected('/financialYear/:close', $eStructure).'&id='.$eFinancialYear['id'].'&tab='.ClosingLib::PHASE_RECONCILIATION.'">'.s("Voir l'écriture de TVA").'</a>', 'mt-1');
			}

			if($hasAccount and $reversal['eAccountOwner']->empty()) {
				$h .= \main\DesignUi::getCallout('todo', s("Pour rendre cette TVA, ajoutez d'abord à votre plan comptable le compte de l'exploitant, compte n°{class}, ou choisissez un autre compte dans « Plus d'options ».", ['class' => \account\AccountSetting::OWNER_S_ACCOUNT_CLASS]), 'mt-1');
			}

			if($selfConsumption['isCashReceipts'] === FALSE and $reversal['hasVatAccount'] === FALSE) {
				$h .= \main\DesignUi::getCallout('todo', s("Pour rendre cette TVA, ajoutez d'abord à votre plan comptable le compte n°{class}, ou réactivez-le s'il y est déjà.", ['class' => \account\AccountSetting::VAT_DEDUCTED_TO_REVERSE_CLASS]), 'mt-1');
			}

			$h .= '<div class="flex-buttons mt-1" data-wrapper="amount">';
				$h .= '<label class="control-label">'.s("TVA à rendre pour {year}", ['year' => $selfConsumption['year']]).'</label>';
				$h .= '<div class="financial-year-amount">';
					$h .= $form->inputGroup(
						$form->number('amount', $amount, [
							'step' => 0.01,
							'min' => 0,
							'class' => 'text-end',
							'data-self-consumption' => '1',
							'onchange' => 'FinancialYearReconciliation.previewSelection(this)',
						]).
						$form->unit(s("€"))
					);
				$h .= '</div>';
				$h .= $form->button($selfConsumption['isCashReceipts'] ? s("Enregistrer") : s("Passer l'écriture"), ['class' => 'btn btn-primary', 'onclick' => 'FinancialYearSelfConsumption.saveReversal(this)']);
			$h .= '</div>';

			$h .= '<p class="util-annotation">'.$this->getDeclarationSentence($eFinancialYear, $selfConsumption).'</p>';

			if($hasOptions) {

				$isOpen = ($date === NULL or ($hasAccount and $reversal['eAccountOwner']->empty()));

				$options = '<div class="mt-1">';
					if($hasAccount) {
						$options .= '<div class="form-group" data-wrapper="account" data-self-consumption-account>';
							$options .= '<label class="control-label">'.s("Compte débité").'</label>';
							// La recherche n'émet pas de change : sa sélection, envoyée au bloc, redemande l'aperçu (watchSelection())
							$options .= $form->dynamicField(new \journal\Operation(['account' => $reversal['eAccountOwner']]), 'accountNumber', function(\PropertyDescriber $d) {
								$d->name = 'account';
								$d->wrapper = 'account';
								$d->autocompleteBody = [];
								$d->autocompleteDispatch = '#'.self::BLOCK_REVERSAL;
							});
						$options .= '</div>';
					}
					$options .= '<div class="form-group" data-wrapper="date">';
						$options .= '<label class="control-label">'.s("Date de l'écriture").'</label>';
						$options .= $form->date('date', $date, [
							'min' => $eFinancialYear['startDate'],
							'max' => $eFinancialYear['endDate'],
							'data-self-consumption' => '1',
							'onchange' => 'FinancialYearReconciliation.previewSelection(this)',
						]);
					$options .= '</div>';
				$options .= '</div>';

				$h .= \main\DesignUi::getFold(\main\DesignUi::getFoldHead(s("Plus d'options")), $options, $isOpen, 'mt-1');

			}

			$h .= $this->getReversalEntry($eFinancialYear, $selfConsumption, []);

			if($isIndividual) {
				$h .= '<div class="util-card-buttons mt-1">';
					$h .= $form->button(s("J'ai déjà rendu cette TVA dans mes déclarations de {year}", ['year' => $selfConsumption['year']]), [
						'class' => 'btn btn-outline-primary btn-sm',
						'data-ajax' => \structure\StructureUi::urlConnected('/financialYear/selfConsumption:doReversal', $eStructure),
						'post-id' => $eFinancialYear['id'],
						'post-status' => SelfConsumptionReversal::ALREADY_RETURNED,
					]);
					$h .= $form->button(s("Je verrai plus tard"), ['class' => 'btn btn-outline-primary btn-sm', 'onclick' => 'FinancialYearSelfConsumption.later(this)']);
				$h .= '</div>';
			}

		$h .= '</div>';

		return $h;

	}

	/** L'écriture que le montant saisi donne, redemandée à chaque saisie : ce qui est montré est ce qui sera écrit. */
	public function getReversalEntry(FinancialYear $eFinancialYear, array $selfConsumption, array $lines): string {

		$h = '<div id="'.self::BLOCK_REVERSAL.'-entry">';

			if($lines !== []) {
				$h .= \main\DesignUi::getTitle('h4', s("Écriture proposée"), class: 'mt-1');
				$h .= $this->getEntryTable($lines);
			}

		$h .= '</div>';

		return $h;

	}

	private function getWhy(array $selfConsumption): string {

		return '<p><b>'.s("Pourquoi.").'</b> '.s("En {year}, vous avez consommé pour {consumed} de vos produits. Vous ne payez pas de TVA sur ce que vous consommez, mais vous avez récupéré la TVA des achats qui ont servi à le produire. Cette part de TVA est à rendre. Les achats de matériel et de bâtiments ne comptent pas. Cette règle vaut pour ce que consomme habituellement votre foyer. Si vous avez pris des quantités sans rapport avec la taille de votre foyer, la TVA est due sur ce surplus.", [
			'year' => $selfConsumption['year'],
			'consumed' => \util\TextUi::money($selfConsumption['consumed']),
		]).'</p>';

	}

	/** Les trois repères (R19), et ce qu'en tire la méthode courante, montré sans être retenu. */
	private function getEstimate(array $selfConsumption): string {

		$markers = $selfConsumption['reversal']['markers'];

		$figure = fn(string $value, string $label) => '<div class="util-card-figure"><div class="util-figure-value">'.$value.'</div><div class="util-figure-label">'.$label.'</div></div>';

		$h = '<p class="mt-1"><b>'.s("Estimer le montant.").'</b> '.s("Vous choisissez la méthode. Voici vos chiffres de {year}.", ['year' => $selfConsumption['year']]).'</p>';

		$h .= '<div class="util-card-figures mt-1 mb-1">';
			$h .= $figure(\util\TextUi::money($markers['vatDeducted']), s("TVA récupérée sur vos achats, hors matériel et bâtiments"));
			$h .= $figure(\util\TextUi::money($markers['sales']), s("Vos ventes hors taxes"));
			$h .= $figure(\util\TextUi::money($markers['consumed']), s("Ce que vous avez consommé"));
		$h .= '</div>';

		if($markers['proposal'] !== NULL) {
			$h .= '<p>'.s("Une façon courante de faire est de rendre la même part de cette TVA que la part de votre production que vous avez consommée. Avec vos chiffres, vous avez consommé {consumed} sur une production de {production} ({sales} vendus et {consumed} consommés), et {vat} × {consumedNumber} ÷ {productionNumber} donnent {proposal}.", [
				'consumed' => \util\TextUi::money($markers['consumed']),
				'production' => \util\TextUi::money($markers['production']),
				'sales' => \util\TextUi::money($markers['sales']),
				'vat' => \util\TextUi::money($markers['vatDeducted']),
				'consumedNumber' => \util\TextUi::number($markers['consumed'], 2),
				'productionNumber' => \util\TextUi::number($markers['production'], 2),
				'proposal' => \util\TextUi::money($markers['proposal']),
			]).' '.s("Vous pouvez retenir une autre méthode si elle reflète mieux vos achats, par exemple si vous avez consommé surtout des produits qui demandent peu d'achats.").'</p>';
		}

		return $h;

	}

	/** Un exercice clos dit ce qui n'a pas été fait, sans plus rien proposer. */
	private function getClosedNotice(FinancialYear $eFinancialYear, array $selfConsumption): string {

		if($eFinancialYear->isClosed() === FALSE) {
			return '';
		}

		$customersMissing = [];

		foreach($selfConsumption['rows'] as $row) {
			if($row['eSelfConsumption']->empty()) {
				$customersMissing[$row['eCustomer']['id']] = encode($row['eCustomer']['name']);
			}
		}

		$isReversalMissing = ($selfConsumption['reversal']['isDue'] and $selfConsumption['reversal']['eSelfConsumptionReversal']->empty());

		$sentences = [s("L'exercice est clôturé.")];

		if($customersMissing !== [] and $isReversalMissing) {
			$sentences[] = s("Aucune valeur n'a été saisie pour {customers}, et aucune TVA à rendre n'a été indiquée.", ['customers' => implode(', ', $customersMissing)]);
		} else if($customersMissing !== []) {
			$sentences[] = s("Aucune valeur n'a été saisie pour {customers}.", ['customers' => implode(', ', $customersMissing)]);
		} else if($isReversalMissing) {
			$sentences[] = s("Aucune TVA à rendre n'a été indiquée.");
		} else {
			return '';
		}

		return '<p class="mt-1">'.implode(' ', $sentences).'</p>';

	}

	/** La carte du point dans la synthèse du livre des recettes : un avertissement, qui mène à la page du point. */
	public function getSummaryCard(\structure\Structure $eStructure, FinancialYear $eFinancialYear, array $selfConsumption): string {

		$aside = '<div class="financial-year-check-aside"><div class="util-card-buttons">';
			$aside .= '<a href="'.self::url($eStructure, $eFinancialYear).'" class="btn btn-outline-primary btn-sm">'.($selfConsumption['isValueComplete'] ? s("Indiquer la TVA à rendre") : s("Saisir la valeur")).'</a>';
		$aside .= '</div></div>';

		$content = '<div class="financial-year-check-content"><p>'.self::getCashReceiptsDetail($selfConsumption).'</p></div>';

		return \main\DesignUi::getAccentCard('warning', NULL, encode(self::getTitle($selfConsumption)), $content, aside: $aside);

	}

	public static function getCashReceiptsDetail(array $selfConsumption): string {

		if($selfConsumption['isValueComplete']) {
			return s("La TVA récupérée sur ce que vous avez consommé en {year} est à rendre. Sans son montant, elle ne va pas dans votre déclaration.", ['year' => $selfConsumption['year']]);
		}

		$customers = count(array_unique(array_map(fn(array $row) => $row['eCustomer']['id'], $selfConsumption['rows'])));

		return p(
			"{value} client en autoconsommation a pris des produits en {year}. Sans sa valeur, rien n'entre dans votre comptabilité pour lui, et la TVA à rendre ne va pas dans votre déclaration.",
			"{value} clients en autoconsommation ont pris des produits en {year}. Sans leur valeur, rien n'entre dans votre comptabilité pour eux, et la TVA à rendre ne va pas dans votre déclaration.",
			$customers,
			['year' => $selfConsumption['year']]
		);

	}

	/**
	 * Le renvoi de la déclaration annuelle vers le point, quand une TVA est à rendre sur l'autoconsommation.
	 */
	public function getVatLink(\structure\Structure $eStructure, FinancialYear $eFinancialYear, ?array $selfConsumption): string {

		if($selfConsumption === NULL or $selfConsumption['reversal']['isDue'] === FALSE) {
			return '';
		}

		$h = '<div class="util-block-info">';
			$h .= s("Vous saisissez la TVA à rendre sur votre autoconsommation de {year} avec sa valeur.", ['year' => $selfConsumption['year']]).' ';
			$h .= '<a href="'.self::url($eStructure, $eFinancialYear).'">'.s("Voir l'autoconsommation de {year}", ['year' => $selfConsumption['year']]).'</a>';
		$h .= '</div>';

		return $h;

	}

	public static function url(\structure\Structure $eStructure, FinancialYear $eFinancialYear): string {
		return \structure\StructureUi::urlConnected('/financialYear/selfConsumption', $eStructure).'&id='.$eFinancialYear['id'];
	}

	private function getWrittenSentence(\Collection $cOperation): string {

		$eOperationFirst = $cOperation->first();

		return '<p>'.p("{value} écriture passée le {date} dans le journal {journal}, datée du {endDate}.", "{value} écritures passées le {date} dans le journal {journal}, datées du {endDate}.", $cOperation->count(), [
			'date' => \util\DateUi::numeric($eOperationFirst['createdAt'], \util\DateUi::DATE),
			'journal' => encode($eOperationFirst['journalCode']['code']),
			'endDate' => \util\DateUi::numeric($eOperationFirst['date'], \util\DateUi::DATE),
		]).'</p>';

	}

	private function getWrittenLines(\Collection $cOperation): array {

		$lines = [];

		foreach($cOperation as $eOperation) {
			$lines[] = [
				'date' => $eOperation['date'],
				'journal' => $eOperation['journalCode']['code'],
				'accountLabel' => $eOperation['accountLabel'],
				'name' => $eOperation['thirdParty']->empty() ? '' : $eOperation['thirdParty']['name'],
				'description' => $eOperation['description'],
				'type' => $eOperation['type'],
				'amount' => $eOperation['amount'],
			];
		}

		return $lines;

	}

	// Ce que ClosingSelectionUi demande, dont ce point n'a que le tableau d'écriture : il n'a ni sélection, ni ligne de total.

	public function getBlockId(): string {
		return self::BLOCK_VALUE;
	}

	protected function getPreviewAction(): string {
		return 'selfConsumption:preview';
	}

	protected function getManualComplete(): array {
		return [];
	}

	protected function getNewCandidatesNotice(int $newCandidates): string {
		return '';
	}

	public function getTotalCells(FinancialYear $eFinancialYear, array $check): string {
		return '';
	}

}
?>
