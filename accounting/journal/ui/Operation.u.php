<?php
namespace journal;

class OperationUi {

	public function __construct() {
		\Asset::css('company', 'company.css');
		\Asset::css('journal', 'journal.css');
	}

	public static function url(Operation $eOperation): string {

		return \structure\StructureUi::urlConnected('/journal/operation/').'&id='.$eOperation['id'];

	}

	public function getTitle(Operation $eOperation, \financialYear\FinancialYear $eFinancialYear): string {

		if($eFinancialYear->isCashReceipts()) {
			return match(self::isIncome($eOperation)) {
				TRUE => s("Entrée du {date} de {amount}", ['date' => \util\DateUi::numeric($eOperation['date']), 'amount' => \util\TextUi::money($eOperation['amount'])]),
				FALSE => s("Sortie du {date} de {amount}", ['date' => \util\DateUi::numeric($eOperation['date']), 'amount' => \util\TextUi::money($eOperation['amount'])]),
			};
		}

		if($eOperation['type'] === Operation::CREDIT) {
			return s(
				"Crédit du {date} de {amount}",
				['date' => \util\DateUi::numeric($eOperation['date']), 'amount' => \util\TextUi::money($eOperation['amount'])]
			);
		}

		return s(
			"Débit du {date} de {amount}",
			['date' => \util\DateUi::numeric($eOperation['date']), 'amount' => \util\TextUi::money($eOperation['amount'])]
		);

	}

	/**
	 * Ce qui fige une écriture rattachée à une déclaration de TVA. La période, et non la date du dépôt, parce
	 * que l'écriture reste rattachée quand la déclaration est rouverte (DeclarationLib::reopen()).
	 */
	public function getVatDeclarationReason(Operation $eOperation): string {

		return s("Écriture rattachée à la déclaration de TVA du {from} au {to}", [
			'from' => \util\DateUi::numeric($eOperation['vatDeclaration']['from']),
			'to' => \util\DateUi::numeric($eOperation['vatDeclaration']['to']),
		]);

	}

	/** L'entrée inactive des menus d'une écriture, à la place de « Modifier » et « Supprimer ». */
	public function getVatDeclarationRefusal(Operation $eOperation): string {

		return '<a class="dropdown-item inactive">'.s("Modifier ou supprimer").' <div class="operations-action-more">('.$this->getVatDeclarationReason($eOperation).')</div></a>';

	}

	/**
	 * Le refus de supprimer un groupe que des fiches retiennent (OperationLib::getAssetAcquisitions()), dit avant
	 * le geste par le panneau de suppression et après lui par le bandeau d'erreur.
	 *
	 * Le bouton « Dissocier » vit sur l'écran de l'écriture, pas sur la fiche. Une fiche qui ne s'en dissocie plus
	 * ne laisse aucun geste à proposer.
	 */
	public static function getAssetAcquisitionRefusal(array $assets, bool $acceptUnattach): string {

		$arguments = ['assets' => implode(', ', array_map(encode(...), $assets))];

		if($acceptUnattach) {
			return p(
				"La fiche {assets} est liée à ces écritures. Dissociez-la depuis l'écriture à laquelle elle est rattachée avant de supprimer les écritures.",
				"Les fiches {assets} sont liées à ces écritures. Dissociez-les depuis les écritures auxquelles elles sont rattachées avant de supprimer les écritures.",
				count($assets),
				$arguments
			);
		}

		return p(
			"La fiche {assets}, déjà amortie ou mise en service, s'appuie sur ces écritures. Ces écritures ne peuvent donc pas être supprimées.",
			"Les fiches {assets} s'appuient sur ces écritures, et l'une au moins est déjà amortie ou mise en service. Ces écritures ne peuvent donc pas être supprimées.",
			count($assets),
			$arguments
		);

	}

	/**
	 * Le libellé d'un champ de la saisie, qui parle comme le livre quand l'exercice est au livre des
	 * recettes. Le describer garde le sien, lu en chaîne par la fiche d'une écriture.
	 */
	public static function getWriteLabel(string $property, \financialYear\FinancialYear $eFinancialYear): string {

		if($eFinancialYear->isCashReceipts()) {
			return match($property) {
				'date' => s("Date"),
				'document' => s("N° de facture ou de ticket"),
				'type' => s("Sens"),
			};
		}

		return self::p($property)->label;

	}

	/**
	 * Les valeurs du sens d'une écriture, en entrée et sortie quand l'exercice est au livre des recettes.
	 */
	public static function getTypeValues(\financialYear\FinancialYear $eFinancialYear): array {

		if($eFinancialYear->isCashReceipts()) {
			return [
				Operation::DEBIT => s("Sortie"),
				Operation::CREDIT => s("Entrée"),
			];
		}

		return self::p('type')->values;

	}

	/**
	 * Le sens d'une écriture lue, en entrée et sortie quand l'exercice est au livre des recettes.
	 */
	public static function getTypeValue(Operation $eOperation, \financialYear\FinancialYear $eFinancialYear): string {

		if($eFinancialYear->isCashReceipts()) {
			return self::getTypeValues($eFinancialYear)[self::isIncome($eOperation) ? Operation::CREDIT : Operation::DEBIT];
		}

		return self::getTypeValues($eFinancialYear)[$eOperation['type']];

	}

	/**
	 * Au livre des recettes, la saisie dit le sens sur la ligne de recette ou de dépense, où le crédit est une
	 * entrée. Sur une ligne de banque ou de caisse, l'argent qui entre est au débit.
	 */
	private static function isIncome(Operation $eOperation): bool {

		return match($eOperation['type']) {
			Operation::CREDIT => ($eOperation->isFinancialAccount() === FALSE),
			Operation::DEBIT => $eOperation->isFinancialAccount(),
		};

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Operation::model()->describer($property, [
			'accountNumber' => s("Compte"),
			'accountLabel' => s("Numéro de compte"),
			'date' => s("Date de l'écriture"),
			'occurredAt' => s("Date de survenance"),
			'description' => s("Libellé"),
			'document' => s("Pièce comptable"),
			'documentDate' => s("Date de la pièce comptable"),
			'amount' => s("Montant HT"),
			'type' => s("Type (débit / crédit)"),
			'thirdParty' => s("Tiers"),
			'paymentMethod' => s("Mode de paiement"),
			'paymentDate' => s("Date de paiement"),
			'vatRate' => s("Taux de TVA"),
			'vatValue' => s("Valeur de TVA"),
			'journalCode' => s("Journal"),
		]);

		switch($property) {

			case 'documentDate' :
			case 'date' :
			case 'occurredAt' :
				$d->prepend = \Asset::icon('calendar-date');
				break;

			case 'type':
				$d->values = [
					Operation::DEBIT => s("Débit"),
					Operation::CREDIT => s("Crédit"),
				];
				break;

			case 'journalCode':
				$d->field = 'select';
				$d->values = fn($e) => JournalCodeLib::deferred();

				break;

			case 'accountNumber':
				$d->autocompleteDefault = fn(Operation $e) => (isset($e['account?']) ? $e['account?']()->fetch() : $e['account'] ?? new \account\Account());
				$d->wrapper = 'accountNumber';
				$d->autocompleteBody = [
					'withVat' => TRUE,
					'withJournal' => TRUE,
					'withDetail' => TRUE,
					'breakdown' => \account\SaleBreakdownLib::SEARCH_JOURNAL,
				];
				new \account\AccountUi()->query($d, GET('structure', 'structure\Structure'));
				break;

			case 'description':
				$d->autocompleteBody = function(\util\FormUi $form, Operation $e) {
					return [
					];
				};
				$d->wrapper = 'account';
				new OperationWriteUi()->queryDescription($d, GET('structure', 'structure\Structure'));
				break;

			case 'accountLabel':
				$d->autocompleteBody = function(\util\FormUi $form, Operation $e) {
					return [
					];
				};
				$d->wrapper = 'accountLabel';
				new \account\AccountUi()->queryLabel($d, GET('structure', 'structure\Structure'), query: GET('query'));
				break;

			case 'vatValue' :
				$d->field = 'calculation';
				$d->unit = s("€");
				break;

			case 'amount' :
				$d->field = 'calculation';
				$d->unit = s("€");
				$d->before = fn(\util\FormUi $form, $e) => ($e->isQuick() and (int)substr($e['accountLabel'], 0, 3) !== \account\AccountSetting::VAT_CLASS) ? \util\FormUi::info(s("Attention, pensez à répercuter ce changement sur la ligne de TVA si elle existe")) : '';
				break;

			case 'thirdParty':
				$d->autocompleteBody = function(\util\FormUi $form, Operation $e) {
					return [
					];
				};
				new \thirdParty\ThirdPartyUi()->query($d, GET('structure', 'structure\Structure'));
				break;

			case 'paymentDate' :
				$d->prepend = \Asset::icon('calendar-date');
				break;

			case 'paymentMethod' :
				$d->values = fn(Operation $e) => $e['cPaymentMethod'] ?? $e->expects(['cPaymentMethod']);
				break;

			case 'vatRule' :
				$d->placeholder = s("Aucune règle");
				$d->field = 'select';
				$d->values = [
					Operation::VAT_STD => s("Avec TVA"),
					Operation::VAT_STD_COLLECTED => s("Avec TVA (collectée)"),
					Operation::VAT_STD_DEDUCTIBLE => s("Avec TVA (déductible)"),
					Operation::VAT_NON_DEDUCTIBLE => s("Avec TVA (non déductible)"),
					Operation::VAT_AUTO_LIQUIDATION => s("TVA autoliquidée"),
					Operation::VAT_0 => s("Exonéré de TVA"),
					Operation::VAT_0_EXPORT => s("Exonéré de TVA (export hors UE)"),
					Operation::VAT_0_INTRACOM => s("Exonéré de TVA (livraison intracommunautaire)"),
					Operation::VAT_HC => s("Hors champ d'application de la TVA"),
					Operation::VAT_HCA => s("Hors chiffre d'affaires"),
				];
				break;

		}

		return $d;

	}

}
