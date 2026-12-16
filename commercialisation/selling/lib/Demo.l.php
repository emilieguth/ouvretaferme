<?php
namespace selling;

/**
 * La part des ventes dans le rechargement de la démonstration (`structure\DemoLib::rebuild()`), qui
 * l'appelle sous `StructureSetting::hasCommercialisationApp()` : la copie, la mise à jour et
 * l'anonymisation de la démonstration ne nomment aucun module des ventes, absent de la version publique.
 */
class DemoLib {

	/**
	 * La démonstration ne recopie que les ventes et les factures des particuliers, et les deux ventes
	 * d'exemple, aux professionnels comprises.
	 */
	public static function getCopyConditions(\ModuleModel $m): array {

		$conditions = [];

		if($m->getModule() === 'selling\\Item') {
			$conditions[] = 'type = "'.Customer::PRIVATE.'" OR (sale IN ('.SellingSetting::EXAMPLE_SALE_PRIVATE.', '.SellingSetting::EXAMPLE_SALE_PRO.'))';
			$conditions[] = 'status != "'.Sale::BASKET.'"';
		}

		if($m->getModule() === 'selling\\Sale') {
			$conditions[] = 'preparationStatus != "'.Sale::BASKET.'"';
			$conditions[] = 'type = "'.Customer::PRIVATE.'" OR (id IN ('.SellingSetting::EXAMPLE_SALE_PRIVATE.', '.SellingSetting::EXAMPLE_SALE_PRO.'))';
		}

		if($m->getModule() === 'selling\\Invoice') {
			$conditions[] = 'taxes = "'.Invoice::INCLUDING.'"';
		}

		return $conditions;

	}

	/**
	 * La copie ne prend des ventes et des factures que celles des particuliers (`getCopyConditions()`),
	 * mais recopie tout ce qui les cite : un règlement ou un rapprochement bancaire d'un document écarté
	 * pointerait vers une ligne absente, et l'écran des opérations bancaires lève dessus. Ils sont
	 * retirés avec leur document, en masse et sans Lib, comme le reste de la recopie, qui ne rejoue
	 * aucune règle des modules. Ceux d'une facture électronique partent tous : la copie n'en prend
	 * aucune (`\structure\DemoLib::COPY_MODULE_EXCLUDE`).
	 *
	 * Une liste vide retire toutes les lignes qui citent un document de son type, aucun n'ayant été
	 * copié : l'ORM rend un NOT IN vide par (0), qui n'en retirerait aucune.
	 */
	public static function deleteExcludedDocumentPayments(): void {

		$sales = new SaleModel()
			->select('id')
			->getCollection()
			->getIds();

		$invoices = new InvoiceModel()
			->select('id')
			->getCollection()
			->getIds();

		new \payment\PaymentModel()
			->or(
				fn() => $this->whereSale('NOT IN', $sales, if: $sales !== [])->whereSale('!=', NULL, if: $sales === []),
				fn() => $this->whereInvoice('NOT IN', $invoices, if: $invoices !== [])->whereInvoice('!=', NULL, if: $invoices === []),
				fn() => $this->whereInvoiceFinal('NOT IN', $invoices, if: $invoices !== [])->whereInvoiceFinal('!=', NULL, if: $invoices === []),
				fn() => $this->whereSource(\payment\Payment::INVOICING)
			)
			->delete();

		$payments = new \payment\PaymentModel()
			->select('id')
			->getCollection()
			->getIds();

		\structure\StructureLib::connectDatabase(new \structure\Structure(['id' => \structure\Structure::DEMO]), migrate: FALSE, isDemo: TRUE);

		new \bank\ReconciliationModel()
			->or(
				fn() => $this->whereSale('NOT IN', $sales, if: $sales !== [])->whereSale('!=', NULL, if: $sales === []),
				fn() => $this->whereInvoice('NOT IN', $invoices, if: $invoices !== [])->whereInvoice('!=', NULL, if: $invoices === []),
				fn() => $this->wherePayment('NOT IN', $payments, if: $payments !== [])->wherePayment('!=', NULL, if: $payments === []),
				fn() => $this->whereSource(\bank\Reconciliation::INVOICING)
			)
			->delete();

	}

	/**
	 * Les comptes des clients, que l'anonymisation des personnes garde.
	 *
	 * @return int[]
	 */
	public static function getUsersKept(): array {

		return new CustomerModel()
			->whereUser('!=', NULL)
			->getColumn('user')
			->getIds();

	}

	public static function anonymize(): void {

		self::anonymizeSales();
		self::anonymizeCustomers();

	}

	public static function anonymizeSales(): void {

		new CustomerModel()
			->whereUser(\structure\DemoLib::USER)
			->update([
				'user' => NULL
			]);

		// Une facture copiée garde le numéro qu'elle porte dans la structure d'origine, et ce numéro
		// la désigne chez son client : il se refait sur la numérotation de la démonstration, posée
		// avant par `ConfigurationLib::anonymizeDemo()`. Le rang de la facture dans sa structure
		// remplace son document, qui se répète d'un préfixe à l'autre de l'origine quand le numéro est
		// unique, et `ConfigurationLib::getNextDocumentInvoices()` reprend après le plus grand rang.
		$structureId = NULL;
		$numbers = [];

		foreach(new InvoiceModel()
			->select('id', 'structure', 'document', 'number')
			->sort(['structure' => SORT_ASC, 'date' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection() as $eInvoice) {

			if($eInvoice['structure']['id'] !== $structureId) {
				$structureId = $eInvoice['structure']['id'];
				$document = 0;
			}

			if($eInvoice['document'] !== NULL) {
				$eInvoice['document'] = ++$document;
			}

			$numberOrigin = $eInvoice['number'];
			$eInvoice['number'] = $eInvoice->calculateNumber($eInvoice['structure']);

			if($numberOrigin !== NULL and $eInvoice['number'] !== NULL) {
				$numbers[$structureId][$numberOrigin] = $eInvoice['number'];
			}

			// La facture électronique transmise pour l'origine n'est pas copiée
			$eInvoice['invoicing'] = NULL;

			new InvoiceModel()
				->select('document', 'number', 'invoicing')
				->update($eInvoice);

		}

		// Le libellé d'un article peut citer le numéro d'origine d'une facture
		foreach($numbers as $structureId => $numbersStructure) {
			ItemLib::anonymizeDemoNumbers(new \structure\Structure(['id' => $structureId]), $numbersStructure);
		}

	}

	public static function anonymizeCustomers(): void {

		foreach(new CustomerModel()
        ->select('id', 'type', 'number', 'user')
        ->getCollection() as $eCustomer) {

			switch($eCustomer['type']) {

				case Customer::PRIVATE :
					$eCustomer['firstName'] = \structure\DemoLib::getFirstName($eCustomer['user']['id'] ?? $eCustomer['id']);
					$eCustomer['lastName'] = \structure\DemoLib::getLastName();
					$eCustomer['name'] = $eCustomer['firstName'].' '.$eCustomer['lastName'];
					$properties = ['firstName', 'lastName', 'name'];
					break;

				case Customer::PRO :
					$eCustomer['commercialName'] = 'Client pro '.$eCustomer['number'];
					$eCustomer['name'] = $eCustomer['commercialName'];
					$properties = ['name', 'commercialName'];
					break;

			}


			new CustomerModel()
				->select($properties)
				->update($eCustomer);

		}

	}

}
?>
