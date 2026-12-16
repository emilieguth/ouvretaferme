<?php
namespace external;

/**
 * L'import d'un ticket lu en une vente (R-25, R-29, R-32). Il n'écrit rien lui-même dans `selling`
 * ni dans `payment` : il passe par les chemins de « Nouvelle vente » (`build()` en saisie directe,
 * `SaleLib::create()`), du formulaire de règlement (`PaymentTransactionLib`) et du passage en livrée,
 * pour que la vente importée soit une vente comme les autres et que chaque règle des ventes s'y
 * applique d'elle-même.
 *
 * L'import est un tout (R-32). Ce qui se vérifie sans rien écrire se vérifie avant d'ouvrir la
 * transaction, et un refus y laisse intacte celle de l'appelant. Ce qui ne peut se vérifier
 * qu'après une écriture (un règlement porte la vente qu'on vient de créer) se refuse dans la
 * transaction, qui est alors annulée en entier avant que le refus ne remonte : `rollBack()` vide la
 * pile de l'appelant aussi (`framework/core/Module.php`), et `Page` exécute une `FailAction` sans rien
 * annuler (`framework/core/Route.php`), donc un refus qui remonterait sans `rollBack()` laisserait
 * une vente à moitié écrite dans une transaction ouverte.
 */
class ImportLib {

	/**
	 * Importe le ticket en une vente à son client, livrée à la date de vente et payée selon le partage
	 * saisi (R-29). Rend la vente.
	 *
	 * `$input` : `deliveredAt`, la date de vente, proposée depuis le ticket et modifiable (R-11) ;
	 * `paid` pour une facture, payée ou à régler (R-54) ; `method[]` et `amountIncludingVat[]` pour le
	 * partage des paiements (R-25), ignorés pour une facture à régler ; `duplicate` pour confirmer un
	 * doublon probable (R-12).
	 */
	public static function import(Document $eDocument, array $input): \selling\Sale {

		if($eDocument->isOrder()) {
			return self::importOrder($eDocument, $input);
		}

		[
			'eSale' => $eSale,
			'cLine' => $cLine,
			'control' => $control,
			'payments' => $payments,
		] = self::prepare($eDocument, $input);

		// Les lignes et le total de la vente, une fois retirés d'un rapport Z les tickets déjà importés
		$deduction = $control['deduction'];
		$cLineSale = $deduction['cLine'];
		$vat = round($cLineSale->sum('vatAmount'), 2);

		$fw = new \FailWatch();

		// Écritures, toutes annulées au premier refus

		\selling\Sale::model()->beginTransaction();

		$eDocumentLocked = self::lock($eDocument);

		// Deux imports du même ticket lancés ensemble ont passé tous deux la précondition : relu sous
		// verrou, le second trouve le ticket importé et n'écrit pas une seconde vente. De même pour un
		// rapport Z et un ticket de sa période importés ensemble (CL-105) : le second relit ce que le premier
		// a importé, et un retrait qui a changé depuis l'écran se refuse. Rien n'est encore écrit : la
		// transaction se ferme sans `rollBack()`, qui viderait celle de l'appelant
		if($eDocumentLocked->acceptImport() === FALSE) {
			\selling\Sale::model()->commit();
			Document::fail('status');
			$fw->validate();
		}

		if(DocumentLib::getReportImported($eDocument)->notEmpty()) {
			\selling\Sale::model()->commit();
			Document::fail('reportImported');
			$fw->validate();
		}

		$deductionLocked = DocumentLib::getDeduction($eDocument, $control['cLine'], \structure\Structure::getConnected());

		if(
			$deductionLocked['cDocument']->getIds() !== $deduction['cDocument']->getIds() or
			$deductionLocked['amountIncludingVat'] !== $deduction['amountIncludingVat']
		) {
			\selling\Sale::model()->commit();
			Document::fail('reportChanged');
			$fw->validate();
		}

		try {

			\selling\SaleLib::create($eSale);

			$fw->validate();

			// Les frais de livraison font un seul article, que `SaleLib::create()` pose hors de `cItemCreate`
			$linesItem = $cLineSale->find(fn(Line $eLine) => $eLine->isShipping() === FALSE)->count();

			if($eSale['cItemCreate']->count() !== $linesItem) {
				throw new \Exception('Document #'.$eDocument['id'].' has '.$linesItem.' lines and sale #'.$eSale['id'].' '.$eSale['cItemCreate']->count().' items');
			}

			self::writeNotDiscountable($eSale['cItemCreate']);

			$cItemCreate = $eSale['cItemCreate'];

			$eSale = \selling\SaleLib::getById($eSale['id']);

			// La TVA du ticket fait foi ligne par ligne, comme son montant (R-23) : la vente la recalculerait
			// depuis le taux, à quelques centimes près (82,42 € au lieu des 82,40 € imprimés)
			if($eSale['hasVat']) {

				\selling\ItemLib::updateNetPricingFromVat($eSale, self::getVatByItem($eSale, $cLineSale, $cItemCreate));

				$eSale = \selling\SaleLib::getById($eSale['id']);

				if($eSale['vat'] !== $vat) {
					throw new \Exception('Sale #'.$eSale['id'].' of ticket #'.$eDocument['id'].' carries '.$eSale['vat'].' of VAT instead of '.$vat);
				}

			}

			// Le montant du ticket fait foi ligne par ligne (R-20) : la vente porte donc son total au centime
			if($eSale['priceIncludingVat'] !== $deduction['amountIncludingVat']) {
				throw new \Exception('Sale #'.$eSale['id'].' of ticket #'.$eDocument['id'].' totals '.$eSale['priceIncludingVat'].' instead of '.$deduction['amountIncludingVat']);
			}

			// Remplace le règlement « non payé » que `SaleLib::create()` pose au moyen par défaut du client.
			// Sans règlement, il reste : une facture à régler (R-54), ou un ticket dont les règlements se
			// renseignent ensuite sur la vente
			if($payments !== []) {

				$cPayment = \payment\PaymentTransactionLib::prepare($eSale, self::getPaymentInput($eSale, $payments));

				$fw->validate();

				\payment\PaymentTransactionLib::replaceCollection($eSale, $cPayment);

				$eSale = \selling\SaleLib::getById($eSale['id']);

			}

			\selling\SaleLib::updatePreparationStatusCollection(new \Collection([$eSale]), \selling\Sale::DELIVERED);

			$eSale = \selling\SaleLib::getById($eSale['id']);

			if($eSale['preparationStatus'] !== \selling\Sale::DELIVERED) {
				throw new \Exception('Sale #'.$eSale['id'].' of ticket #'.$eDocument['id'].' was not delivered');
			}

			$eSale['imported'] = TRUE;

			\selling\SaleLib::update($eSale, ['imported']);

			// Le retrait se fige à l'import : la vente du rapport le montre ensuite tel qu'il a été fait (R-31)
			foreach($deduction['cDocument'] as $eDocumentDeducted) {
				$eDocumentDeducted['deductedFrom'] = $eDocument;
				DocumentLib::update($eDocumentDeducted, ['deductedFrom']);
			}

			self::writeImported($eDocument, $eSale, $cLine, $control['suggestions']);

			// Les fichiers restent jusqu'au ménage d'un an après le dépôt (`DocumentLib::clean()`), qui
			// effacera ceux d'un ticket importé, jamais le PDF d'une facture (R-56)

		} catch(\Throwable $exception) {
			\selling\Sale::model()->rollBack();
			throw $exception;
		}

		\selling\Sale::model()->commit();

		\selling\ExternalRegisterLib::synchronizeDocument(\structure\Structure::getConnected(), $eDocument['id']);

		return $eSale;

	}

	private static function importOrder(Document $eDocument, array $input): \selling\Sale {

		$prepared = self::prepare($eDocument, $input);

		$fw = new \FailWatch();

		\selling\Sale::model()->beginTransaction();

		if(self::lock($eDocument)->acceptImport() === FALSE) {
			\selling\Sale::model()->commit();
			Document::fail('status');
			$fw->validate();
		}

		try {

			$eSale = self::writeOrder($eDocument, $prepared);

			// La feuille importée en une vente : ses adhérents n'en auront pas, et l'AMAP retient ce choix
			if($eDocument->isSheet()) {
				SheetLib::writeImportedAsOne($eDocument);
			}

		} catch(\Throwable $exception) {
			\selling\Sale::model()->rollBack();
			throw $exception;
		}

		\selling\Sale::model()->commit();

		\selling\ExternalRegisterLib::synchronizeDocument(\structure\Structure::getConnected(), $eDocument['id']);

		return $eSale;

	}

	/**
	 * Les ventes des adhérents d'une feuille AmapJ, une par adhérent qui reste à importer
	 * (`SheetLib::fillMembers()`), créées et confirmées ensemble ou pas du tout. Chaque adhérent reçoit son
	 * client, celui choisi sur sa ligne, sinon celui que son nom désigne, sinon un client particulier créé
	 * à son nom. Chaque ligne reçoit le produit de la ligne de même libellé de la feuille, ou son taux de TVA
	 * quand elle n'a pas de produit. La feuille passe importée, sans vente à elle, et les adhérents qui n'en
	 * reçoivent pas (déjà importés, vente annulée) sont abandonnés. Rend les ventes créées.
	 *
	 * Le client et les produits s'écrivent sur chaque adhérent avant que sa vente se prépare
	 * (`prepare()`), qui les relit en base : la préparation se fait donc dans la transaction, et un refus
	 * l'annule en entier avant de remonter.
	 */
	public static function importSheet(Document $eDocumentSheet): \Collection {

		$eStructure = \structure\Structure::getConnected();

		[
			'cLine' => $cLineSheet,
			'control' => $control,
		] = self::checkSheet($eDocumentSheet, $eStructure);

		$cMemberImported = $eDocumentSheet['cMember']->find(fn(Document $eMember) => $eMember['sheetState'] === SheetLib::TODO);

		$fw = new \FailWatch();

		$cSale = new \Collection();

		// Le taux de TVA de chaque ligne de la feuille sans produit, une structure non redevable n'en portant aucun
		$rates = $eStructure->hasVat() ?
			$control['rates'] :
			array_fill_keys($cLineSheet->getKeys(), NULL);

		\selling\Sale::model()->beginTransaction();

		if(self::lock($eDocumentSheet)->acceptImport() === FALSE) {
			\selling\Sale::model()->commit();
			Document::fail('status');
			$fw->validate();
		}

		try {

			foreach($cMemberImported as $eMember) {

				SheetLib::writeMember($eDocumentSheet, $eMember, $cLineSheet, $rates);

				$prepared = self::prepare($eMember, ['deliveredAt' => $eDocumentSheet['date']]);

				$cSale[] = self::writeOrder($eMember, $prepared);

			}

			SheetLib::writeImported($eDocumentSheet, $cLineSheet, $control['suggestions']);

		} catch(\Throwable $exception) {
			\selling\Sale::model()->rollBack();
			throw $exception;
		}

		\selling\Sale::model()->commit();

		\selling\ExternalRegisterLib::synchronizeDocument($eStructure, $eDocumentSheet['id']);

		return $cSale;

	}

	/**
	 * Ce que l'import d'une feuille par adhérent vérifie sans rien écrire, que la pesée rejoue : la feuille
	 * à importer, sa date confirmée, au moins un adhérent dont la vente reste à importer, et ses lignes,
	 * celles que la lecture a écrites, toutes associées et au total de la feuille. Pose les adhérents sur la
	 * feuille (`SheetLib::fillMembers()`).
	 *
	 * @return array{cLine: \Collection, control: array}
	 */
	public static function checkSheet(Document $eDocumentSheet, \structure\Structure $eStructure): array {

		$fw = new \FailWatch();

		if(
			$eDocumentSheet->acceptUpdateSheet() === FALSE or
			SheetLib::getMode($eDocumentSheet)['sales'] !== SheetMapping::MEMBER
		) {
			Document::fail('status');
			$fw->validate();
		}

		$eSaleSheet = SheetLib::getSaleImportedAsOne($eDocumentSheet);

		if($eSaleSheet->notEmpty()) {
			Document::fail('duplicate', ['eSale' => $eSaleSheet]);
			$fw->validate();
		}

		if($eDocumentSheet['date'] === NULL) {
			Document::fail('date.check');
		}

		if($eDocumentSheet['dateDeduced']) {
			Document::fail('dateDeduced');
		}

		SheetLib::fillMode($eDocumentSheet);

		$cLineSheet = LineLib::getByDocument($eDocumentSheet);

		SheetLib::fillMembers($eDocumentSheet, $eStructure);

		if($eDocumentSheet['cMember']->find(fn(Document $eMember) => $eMember['sheetState'] === SheetLib::TODO)->empty()) {
			Document::fail('sheetNothing');
			$fw->validate();
		}

		SheetLib::fillChanged($eDocumentSheet, $cLineSheet);

		// Avant le contrôle des lignes, dont les refus mèneraient à des gestes que la feuille n'ouvre plus
		if($eDocumentSheet['sheetChanged']) {
			Document::fail('sheetChanged');
			$fw->validate();
		}

		$control = DocumentLib::getControl($eDocumentSheet, $cLineSheet, $eStructure);

		foreach($control['suggestions'] as $position => $eProduct) {
			$cLineSheet[$position]['product'] = $eProduct;
		}

		self::checkOrder($cLineSheet, $control);

		$fw->validate();

		// Les adhérents reçoivent les produits de la feuille à sa date : un panier sans composition ce jour-là
		// se refuse ici, avant la transaction, plutôt qu'à la vente du premier adhérent qui le prend
		self::checkComposition($cLineSheet, $eDocumentSheet['date']);

		$fw->validate();

		return [
			'cLine' => $cLineSheet,
			'control' => $control,
		];

	}

	/**
	 * L'écriture de la vente d'une commande préparée (`prepare()`), dans la transaction de l'appelant.
	 */
	private static function writeOrder(Document $eDocument, array $prepared): \selling\Sale {

		[
			'eSale' => $eSale,
			'eSaleOrder' => $eSaleOrder,
			'cLine' => $cLine,
			'control' => $control,
		] = $prepared;

		$fw = new \FailWatch();

		\selling\SaleLib::create($eSale);

		$fw->validate();

		if($eSale['cItemCreate']->count() !== $cLine->count()) {
			throw new \Exception('Document #'.$eDocument['id'].' has '.$cLine->count().' lines and sale #'.$eSale['id'].' '.$eSale['cItemCreate']->count().' items');
		}

		self::writeNotDiscountableOrder($eSale, $eSaleOrder, $cLine);

		$eSale = \selling\SaleLib::getById($eSale['id']);

		self::writeImported($eDocument, $eSale, $cLine, $control['suggestions']);

		return $eSale;

	}

	/**
	 * Les articles d'une commande que l'aperçu dit non remisables, ceux au montant lu (`getItemsOrder()`),
	 * le deviennent, et seule une vente déjà remisée change de total.
	 */
	private static function writeNotDiscountableOrder(\selling\Sale $eSale, \selling\Sale $eSaleOrder, \Collection $cLine): void {

		$cItem = new \Collection();

		foreach($cLine as $eLine) {
			if($eSaleOrder['cItem'][$eLine['id']]['discountable'] === FALSE) {
				$cItem[] = $eSale['cItemCreate'][$eLine['position']];
			}
		}

		self::writeNotDiscountable($cItem);

		if($eSaleOrder['discountPercent'] > 0) {
			\selling\SaleLib::recalculate(\selling\SaleLib::getById($eSale['id']));
		}

	}

	/**
	 * Un montant lu n'est pas remisable (décidé le 2026-11-10), celui d'un ticket comme celui d'une ligne
	 * de commande, mais la création d'un article reprend `discountable` du produit
	 * (`ItemLib::prepareCreate()`) : l'article le perd ici, pour toute remise que la vente portera.
	 */
	private static function writeNotDiscountable(\Collection $cItem): void {

		foreach($cItem as $eItem) {
			if($eItem['discountable']) {
				$eItem['discountable'] = FALSE;
				\selling\ItemLib::update($eItem, ['discountable']);
			}
		}

	}

	private static function writeImported(Document $eDocument, \selling\Sale $eSale, \Collection $cLine, array $suggestions): void {

		$eDocument->merge([
			'status' => Document::IMPORTED,
			'sale' => $eSale,
		]);

		DocumentLib::update($eDocument, ['status', 'sale', 'date']);

		// Les lignes suggérées gardent le produit avec lequel elles ont été importées
		foreach(array_keys($suggestions) as $position) {
			LineLib::update($cLine[$position], ['product']);
		}

		MappingLib::saveByLines($cLine);

	}

	/**
	 * Le verrou de l'import, première lecture de sa transaction : la ligne du document, ou pour un
	 * document qui porte un numéro de rapport toute la plage de sa balance et de son rapport, qui contient
	 * la sienne. Un rapport Z et les tickets de sa période se verrouillent ainsi les uns les autres, et
	 * un seul verrou évite que deux imports tiennent chacun sa ligne en attendant celle de l'autre.
	 */
	private static function lock(Document $eDocument): Document {

		if($eDocument['report'] === NULL) {

			return Document::model()
				->select(['status'])
				->whereId($eDocument['id'])
				->getForUpdate();

		}

		$cDocumentLocked = Document::model()
			->select(['id', 'status'])
			->whereScale($eDocument['scale'])
			->whereReport($eDocument['report'])
			->option('for-update')
			->getCollection(index: 'id');

		return $cDocumentLocked->offsetExists($eDocument['id']) ? $cDocumentLocked[$eDocument['id']] : new Document();

	}

	/**
	 * Tout ce que l'import vérifie avant d'écrire, sans rien écrire : la pesée le rejoue pour ne
	 * s'ouvrir que sur un ticket qui s'importerait (S7), et l'import le rejoue au moment d'écrire, la
	 * vérification ayant pu changer entre-temps. Un refus remonte par la chaîne d'erreur.
	 *
	 * @return array{eSale: \selling\Sale, eCustomer: \selling\Customer, cLine: \Collection, control: array, payments: float[]}
	 */
	public static function prepare(Document $eDocument, array $input): array {

		$eDocument->expects(['id', 'type', 'status', 'customer', 'scale', 'report', 'number', 'documentDate', 'date', 'amountIncludingVat', 'vat', 'cash', 'nonCash', 'sellerConfirmed']);

		$eStructure = \structure\Structure::getConnected();

		if($eDocument->isOrder()) {
			return self::prepareOrder($eStructure, $eDocument, $input);
		}

		$fw = new \FailWatch();

		// Préconditions, sans aucune écriture

		if($eDocument->acceptImport() === FALSE) {
			Document::fail('status');
			$fw->validate();
		}

		// Une facture dont l'émetteur n'est pas reconnu comme la structure peut être un achat (CL-83) : elle
		// ne s'importe qu'une fois l'émetteur confirmé sur l'écran de vérification
		if($eDocument['sellerConfirmed'] === FALSE) {
			Document::fail('seller');
		}

		$cLine = LineLib::getByDocument($eDocument);
		$control = DocumentLib::getControl($eDocument, $cLine, $eStructure);

		$deduction = $control['deduction'];

		// Une ligne suggérée s'importe avec le produit que l'écran lui suggérait, sans confirmation (R-14),
		// et la vente d'un rapport Z porte des copies des lignes lues
		foreach($control['suggestions'] as $position => $eProduct) {

			$cLine[$position]['product'] = $eProduct;

			if($deduction['cLine']->offsetExists($position)) {
				$deduction['cLine'][$position]['product'] = $eProduct;
			}

		}

		// Un refus par cause, pour que le message dise ce qui reste à faire sur l'écran de vérification
		if($control['unread']) {
			Document::fail(($eDocument['amountIncludingVat'] === NULL) ? 'unread' : 'unreadVat');
		} else if($control['open'] !== []) {
			Document::fail('open', ['lines' => count($control['open'])]);
		} else if($control['rateUnknown'] !== []) {
			Document::fail('rate', ['lines' => count($control['rateUnknown'])]);
		} else if(array_key_exists('weight', $control['doubts'])) {
			Document::fail('weight', ['labels' => $control['doubts']['weight']]);
		} else if($control['quantityMissing'] !== []) {
			Document::fail('quantityMissing', ['labels' => array_map(fn(int $position) => $cLine[$position]['label'], $control['quantityMissing'])]);
		} else if($control['reportImported']->notEmpty()) {
			Document::fail('reportImported');
		} else if($deduction['blocked'] !== []) {
			Document::fail('reportDeduction');
		} else if($control['reportCovered']) {
			Document::fail('reportCovered');
		} else if($control['ready'] === FALSE) {
			Document::fail(($control['amountGap'] !== 0.0) ? 'controlAmount' : 'controlVat');
		}

		$eCustomer = self::getCustomer($eStructure, $eDocument);

		if(
			$eCustomer->notEmpty() and
			$eDocument->acceptCustomerVat($eCustomer, $control['vat']) === FALSE
		) {
			Document::fail('customer.exempt');
		}

		$fw->validate();

		// L'association refuse déjà une unité incompatible (R-16) : vérifié de nouveau, le produit ayant pu
		// changer d'unité depuis
		foreach($cLine as $eLine) {
			if(
				$eLine['product']->notEmpty() and
				$eLine->acceptProduct($eLine['product']) === FALSE
			) {
				Document::fail('unit', ['eLine' => $eLine, 'eProduct' => $eLine['product']]);
			}
		}

		$fw->validate();

		self::checkShipping($deduction['cLine'], $control['rates']);

		$fw->validate();

		$eSale = self::buildSale($eStructure, $eCustomer, $deduction['cLine'], $control['rates'], $input);

		$fw->validate();

		self::checkComposition($deduction['cLine'], $eSale['deliveredAt']);

		$fw->validate();

		// Comparé à la date de vente validée, celle que portent les tickets déjà importés
		$eDocument['date'] = $eSale['deliveredAt'];

		$eDocumentDuplicate = DocumentLib::getDuplicate($eDocument);

		if($eDocumentDuplicate->notEmpty()) {

			$eSaleDuplicate = \selling\SaleLib::getById($eDocumentDuplicate['sale']);

			if($eDocumentDuplicate['probable'] === FALSE) {
				Document::fail('duplicate', ['eSale' => $eSaleDuplicate]);
			} else if(var_filter($input['duplicate'] ?? NULL, 'bool') === FALSE) {
				Document::fail('duplicateProbable', ['eSale' => $eSaleDuplicate]);
			}

		}

		$payments = self::getPayments($eStructure, $eCustomer, $eDocument, $deduction['amountIncludingVat'], $input);

		$fw->validate();

		return [
			'eSale' => $eSale,
			'eCustomer' => $eCustomer,
			'cLine' => $cLine,
			'control' => $control,
			'payments' => $payments,
		];

	}

	private static function prepareOrder(\structure\Structure $eStructure, Document $eDocument, array $input): array {

		$fw = new \FailWatch();

		if($eDocument->acceptImport() === FALSE) {
			Document::fail('status');
			$fw->validate();
		}

		if($eDocument['dateDeduced']) {
			Document::fail('dateDeduced');
		}

		$cLine = LineLib::getByDocument($eDocument);
		$control = DocumentLib::getControl($eDocument, $cLine, $eStructure);

		foreach($control['suggestions'] as $position => $eProduct) {
			$cLine[$position]['product'] = $eProduct;
		}

		self::checkOrder($cLine, $control);

		$eCustomer = self::getCustomer($eStructure, $eDocument);

		$fw->validate();

		$eSaleOrder = self::getSaleOrder($eStructure, $eCustomer, $cLine);
		$cItem = $eSaleOrder['cItem'];

		$prices = $cItem->find(fn(\selling\Item $eItem) => $eItem['price'] === NULL)->count();

		if($prices > 0) {
			Document::fail('price', ['lines' => $prices]);
		}

		$fw->validate();

		$eSale = self::buildSaleOrder($eStructure, $eCustomer, $cLine, $eSaleOrder, $input);

		$fw->validate();

		self::checkComposition($cLine, $eSale['deliveredAt']);

		$fw->validate();

		$eDocument['date'] = $eSale['deliveredAt'];

		// Une feuille AmapJ dont un adhérent a déjà sa vente du jour, née d'une feuille de la même AMAP, ne fait
		// pas en plus une vente pour toute la feuille ; une autre commande du même client ce jour-là ne la retient pas
		if($eDocument->isSheet()) {

			SheetLib::fillMembers($eDocument, $eStructure);

			$eDocumentMember = $eDocument['cMember']->find(fn(Document $eDocumentMember) => $eDocumentMember['sheetState'] === SheetLib::IMPORTED)->first();

			if($eDocumentMember !== NULL) {
				Document::fail('sheetMembers', ['eSale' => $eDocumentMember['eSaleSheet']]);
				$fw->validate();
			}

		}

		$eDocumentDuplicate = DocumentLib::getDuplicate($eDocument);

		if($eDocumentDuplicate->notEmpty()) {
			Document::fail('duplicateOrder', ['eSale' => \selling\SaleLib::getById($eDocumentDuplicate['sale'])]);
		}

		$fw->validate();

		return [
			'eSale' => $eSale,
			'eSaleOrder' => $eSaleOrder,
			'eCustomer' => $eCustomer,
			'cLine' => $cLine,
			'control' => $control,
			'payments' => [],
		];

	}

	// Un refus par cause, pour que le message dise ce qui reste à faire sur les lignes de la commande
	private static function checkOrder(\Collection $cLine, array $control): void {

		if($control['open'] !== []) {
			Document::fail('openOrder', ['lines' => count($control['open'])]);
		} else if($control['quantityMissing'] !== []) {
			Document::fail('quantityMissing', ['labels' => array_map(fn(int $position) => $cLine[$position]['label'], $control['quantityMissing'])]);
		} else if($control['rateUnknown'] !== []) {
			Document::fail('rateMissing', ['labels' => array_map(fn(int $position) => $cLine[$position]['label'], $control['rateUnknown'])]);
		} else if(in_array($control['amountGap'], [NULL, 0.0], TRUE) === FALSE) {
			Document::fail('controlAmount');
		} else if($control['ready'] === FALSE) {
			Document::fail('empty');
		}

	}

	/**
	 * Le client se choisit à la vérification (R-47, R-48), et l'import l'attend. Choisi puis supprimé ou
	 * fusionné, il ne reçoit plus de vente : la vente le refuserait aussi, mais sous un message qui
	 * parle d'un champ absent de l'écran.
	 */
	private static function getCustomer(\structure\Structure $eStructure, Document $eDocument): \selling\Customer {

		if($eDocument['customer']->empty()) {
			Document::fail('customer.check');
			return new \selling\Customer();
		}

		$eCustomer = \selling\CustomerLib::getById($eDocument['customer']);

		if(
			$eCustomer->empty() or
			$eCustomer['structure']->is($eStructure) === FALSE or
			$eCustomer['status'] !== \selling\Customer::ACTIVE or
			$eCustomer['mergedTo']->notEmpty()
		) {
			Document::fail('customer');
			return new \selling\Customer();
		}

		return $eCustomer;

	}

	/**
	 * La TVA que la vente porterait si elle la calculait depuis les taux, comme toute vente
	 * (`SaleLib::recalculate()`), au lieu de reprendre celle du ticket (R-23) : la pesée avertit quand
	 * les deux diffèrent (S7). Les articles sont construits en mémoire depuis la même saisie que
	 * l'import, sans `build()` ni écriture, et la remise du client n'y entre pas plus qu'à l'import.
	 * `$rates` vient d'un contrôle `ready` : chaque ligne a son taux.
	 */
	public static function getVatComputed(\structure\Structure $eStructure, \selling\Customer $eCustomer, \Collection $cLine, array $rates): float {

		$eSale = new \selling\Sale([
			'structure' => $eStructure,
			'profile' => \selling\Sale::SALE,
			'customer' => $eCustomer,
			'type' => $eCustomer['type'],
			'discountPercentCalculated' => 0,
		]);

		$eSale['taxes'] = $eSale->getTaxesFromType();

		\selling\SaleLib::fillVat($eSale);

		if($eSale['hasVat'] === FALSE) {
			return 0.0;
		}

		$input = self::getItemsInput($eSale, $cLine, $rates);

		$cItem = new \Collection();

		// Une ligne de livraison compte à son taux, comme l'article de livraison que la vente porterait
		foreach($cLine as $eLine) {

			$position = $eLine['position'];

			$eItem = new \selling\Item([
				'sale' => $eSale,
				'price' => $eLine->isShipping() ? self::getPriceRead($eSale, $eLine) : $input['price'][$position],
				'vatRate' => $rates[$position],
				'discountable' => FALSE,
			]);

			\selling\ItemLib::recalculateNetPricing($eItem);

			$cItem[] = $eItem;

		}

		return round(array_sum(array_column(\selling\SaleLib::getVatByRate($cItem, $eSale['taxes']), 'vat')), 2);

	}

	/**
	 * Les lignes associées au produit des frais de livraison font les frais de livraison de la vente, un
	 * seul montant à un seul taux (`Sale.shipping`, `Sale.shippingVatRate`) : deux taux ne s'y
	 * additionnent pas, et un montant négatif n'est pas une livraison. Leur taux vient du contrôle, qui a
	 * déjà refusé une ligne sans taux (`Document::rate`).
	 */
	private static function checkShipping(\Collection $cLine, array $rates): void {

		$cLineShipping = $cLine->find(fn(Line $eLine) => $eLine->isShipping());

		if($cLineShipping->empty()) {
			return;
		}

		$ratesShipping = array_unique(array_map(fn(int $position) => $rates[$position], $cLineShipping->getKeys()));

		if(count($ratesShipping) > 1) {
			Document::fail('shippingRates');
		} else if(round($cLineShipping->sum('amountIncludingVat'), 2) < 0.0) {
			Document::fail('shippingNegative');
		}

	}

	/**
	 * Un produit composé se vend avec la composition qui vaut à la date de vente, dont la vente reprend
	 * les ingrédients (`ItemLib::createIngredients()`). Sans composition ce jour-là, l'article naîtrait sans
	 * ingrédients et sans rien en dire : l'import se refuse avant d'écrire.
	 */
	private static function checkComposition(\Collection $cLine, string $deliveredAt): void {

		$cProductComposition = new \Collection();

		foreach($cLine as $eLine) {
			if(
				$eLine['product']->notEmpty() and
				$eLine['product']->isComposed()
			) {
				$cProductComposition[$eLine['product']['id']] = $eLine['product'];
			}
		}

		$ingredients = \selling\SaleLib::getHasIngredientsByDates($cProductComposition, [$deliveredAt]);

		$cProductMissing = $cProductComposition->find(fn(\product\Product $eProduct) => $ingredients[$eProduct['id']][$deliveredAt] === FALSE);

		if($cProductMissing->notEmpty()) {
			Document::fail('composition', ['labels' => array_values($cProductMissing->makeArray(fn(\product\Product $eProduct) => $eProduct->getName()))]);
		}

	}

	/**
	 * La vente construite comme « Nouvelle vente » la construit : client, date et articles en saisie
	 * directe, par `build()`, qui refuse seul une date absente ou illisible et un article invalide. Rien
	 * n'est écrit.
	 *
	 * Le client se construit d'abord, seul : il fixe la base des prix de la vente (`taxes`, hors taxes
	 * pour un professionnel) et son assujettissement (`hasVat`, par `SaleLib::fillVat()`), dont dépend le
	 * prix à poser sur chaque article.
	 */
	private static function buildSale(\structure\Structure $eStructure, \selling\Customer $eCustomer, \Collection $cLine, array $rates, array $input): \selling\Sale {

		$fw = new \FailWatch();

		$eSale = new \selling\Sale([
			'structure' => $eStructure,
			'profile' => \selling\Sale::SALE,
			'shop' => new \shop\Shop(),
			'shopDate' => new \shop\Date(),
		]);

		$eSale->build(['customer'], [
			'customer' => $eCustomer['id'],
		], new \PropertyList('create'));

		$fw->validate();

		// Les montants du ticket sont ceux encaissés à la balance : la remise permanente du client, que
		// `build()` reprend de sa fiche, s'y ajouterait et écarterait la vente du ticket
		$eSale['discountPercent'] = 0;

		$eSale->build(['deliveredAt', 'source', 'productsList', 'shipping', 'shippingVatRate', 'preparationStatus'], [
			'deliveredAt' => var_filter($input['deliveredAt'] ?? NULL, '?string'),
			'source' => 'sale-direct',
			'productsList' => TRUE,
			'preparationStatus' => \selling\Sale::CONFIRMED,
		] + self::getShippingInput($eSale, $cLine, $rates) + self::getItemsInput($eSale, $cLine, $rates), new \PropertyList('create'));

		// Comparée après `build()` : une date refusée par `build()` serait sinon aussi dite future
		if(
			$fw->has('Sale::deliveredAt.check') === FALSE and
			$eSale['deliveredAt'] > \Clock::date()
		) {
			Document::fail('date.future');
		}

		return $eSale;

	}

	/**
	 * La saisie des articles, au format du formulaire de « Nouvelle vente » (un tableau par propriété,
	 * indexé par position) : un article par ligne du ticket, dans son ordre, et non un par produit
	 * (R-29), pour que la vente se relise contre le ticket papier. Le montant de la ligne fait foi
	 * (R-20) : l'article porte le prix unitaire au centime qui le redonne (`getUnitPrice()`), verrouillé
	 * sur le montant comme une pesée saisie à la main, et à défaut `locked` à `UNIT_PRICE` fait calculer
	 * le prix unitaire depuis le montant (86,97 € pour 67 salades donnent 1,2981 €). Une ligne au montant
	 * non nul et sans quantité (CL-09) compte une
	 * unité, le prix unitaire ne se divisant pas par zéro. Une vente hors taxes, celle d'un professionnel
	 * assujetti, lit le prix de l'article hors taxes : il reçoit le montant moins la TVA imprimée.
	 */
	private static function getItemsInput(\selling\Sale $eSale, \Collection $cLine, array $rates): array {

		$eSale->expects(['taxes', 'hasVat']);

		$input = [];

		foreach($cLine as $eLine) {

			if($eLine->isShipping()) {
				continue;
			}

			$position = $eLine['position'];

			$free = $eLine['product']->empty();

			$input['product'][$position] = $free ? '' : $eLine['product']['id'];
			$input['nature'][$position] = \selling\Item::GOOD;
			$input['organic'][$position] = $free ? \selling\Item::NO : $eLine['product']['organic'];
			$input['qualities'][$position] = $free ? new \Set() : $eLine['product']['qualities'];
			$input['name'][$position] = $free ? $eLine['label'] : NULL;
			// L'unité de l'article : celle du produit, ou pour une ligne libre celle de la ligne, aucune
			// quand le document n'en imprime pas de reconnue (R-55b)
			$input['unit'][$position] = $free ? $eLine['unit'] : $eLine['product']['unit'];

			$number = ($eLine['quantity'] > 0.0) ? $eLine['quantity'] : 1.0;
			['price' => $price, 'unitPrice' => $unitPrice, 'locked' => $locked] = self::getPricingRead($eSale, $eLine, $number);

			$input['locked'][$position] = $locked;
			$input['number'][$position] = $number;
			$input['price'][$position] = $price;
			$input['unitPrice'][$position] = $unitPrice;
			$input['unitPriceDiscount'][$position] = NULL;
			$input['packaging'][$position] = NULL;
			$input['vatRate'][$position] = $rates[$position];

		}

		return $input;

	}

	/**
	 * Les frais de livraison de la vente, saisis comme sur « Nouvelle vente » : la somme des lignes de
	 * livraison dans la base de prix de la vente, et leur taux, unique (`checkShipping()`). Des frais à
	 * zéro, une expédition offerte, ne font aucune livraison sur la vente.
	 */
	private static function getShippingInput(\selling\Sale $eSale, \Collection $cLine, array $rates): array {

		$cLineShipping = $cLine->find(fn(Line $eLine) => $eLine->isShipping());

		$shipping = round(array_sum($cLineShipping->makeArray(fn(Line $eLine) => self::getPriceRead($eSale, $eLine))), 2);

		if($shipping === 0.0) {
			return ['shipping' => '', 'shippingVatRate' => ''];
		}

		return [
			'shipping' => $shipping,
			'shippingVatRate' => $rates[$cLineShipping->first()['position']],
		];

	}

	/**
	 * Le montant lu de la ligne dans la base de prix de la vente : hors taxes pour un professionnel.
	 */
	private static function getPriceRead(\selling\Sale $eSale, Line $eLine): float {

		return ($eSale['hasVat'] and $eSale['taxes'] === \selling\Sale::EXCLUDING) ?
			round($eLine['amountIncludingVat'] - $eLine['vatAmount'], 2) :
			$eLine['amountIncludingVat'];

	}

	private static function getPricingRead(\selling\Sale $eSale, Line $eLine, float $number): array {

		$price = self::getPriceRead($eSale, $eLine);
		$unitPrice = self::getUnitPrice($price, $number);

		return [
			'price' => $price,
			'unitPrice' => $unitPrice,
			'locked' => ($unitPrice === NULL) ? \selling\Item::UNIT_PRICE : \selling\Item::PRICE,
		];

	}

	private static function buildSaleOrder(\structure\Structure $eStructure, \selling\Customer $eCustomer, \Collection $cLine, \selling\Sale $eSaleOrder, array $input): \selling\Sale {

		$fw = new \FailWatch();

		$eSale = new \selling\Sale([
			'structure' => $eStructure,
			'profile' => \selling\Sale::SALE,
			'shop' => new \shop\Shop(),
			'shopDate' => new \shop\Date(),
		]);

		$eSale->build(['customer'], [
			'customer' => $eCustomer['id'],
		], new \PropertyList('create'));

		$fw->validate();

		// La remise que `build()` reprend de la fiche du client est celle de l'aperçu, qui l'écarte quand
		// aucun article ne la reçoit (`getSaleOrder()`)
		$eSale['discountPercent'] = $eSaleOrder['discountPercent'];

		$eSale->build(['deliveredAt', 'source', 'productsList', 'preparationStatus'], [
			'deliveredAt' => var_filter($input['deliveredAt'] ?? NULL, '?string'),
			'source' => 'sale-direct',
			'productsList' => TRUE,
			'preparationStatus' => \selling\Sale::CONFIRMED,
		] + self::getItemsInputOrder($cLine, $eSaleOrder['cItem']), new \PropertyList('create'));

		return $eSale;

	}

	public static function getSaleOrder(\structure\Structure $eStructure, \selling\Customer $eCustomer, \Collection $cLine, array $suggestions = []): \selling\Sale {

		$eSale = new \selling\Sale([
			'structure' => $eStructure,
			'profile' => \selling\Sale::SALE,
			'customer' => $eCustomer,
			'type' => $eCustomer['type'],
			'shop' => new \shop\Shop(),
			'shopDate' => new \shop\Date(),
			'discountPercent' => 0,
			'discountValue' => 0.0,
			'discountPercentCalculated' => 0,
		]);

		$eSale['taxes'] = $eSale->getTaxesFromType();

		\selling\SaleLib::fillVat($eSale);

		$eSale['cItem'] = self::getItemsOrder($eSale, $eCustomer, $cLine, $suggestions);

		// La remise permanente du client ne s'applique pas à un montant lu (décidé le 2026-11-10) : l'article
		// qui le porte n'est pas remisable, et une vente dont aucune ligne ne reçoit la remise n'en a pas
		if($eSale['cItem']->contains(fn(\selling\Item $eItem) => $eItem->isInDiscountBase())) {
			$eSale['discountPercent'] = $eCustomer['discount'];
			\selling\SaleLib::applyDiscount($eSale, $eSale['cItem']);
		}

		$eSale['priceComplete'] = ($eSale['cItem']->contains(fn(\selling\Item $eItem) => $eItem['price'] === NULL) === FALSE);
		$eSale['priceInitial'] = round($eSale['cItem']->sum('price'), 2);
		$eSale['vat'] = 0.0;
		$eSale['priceIncludingVat'] = 0.0;
		$eSale['priceExcludingVat'] = 0.0;

		foreach(\selling\SaleLib::getVatByRate($eSale['cItem'], $eSale['taxes']) as ['amountIncludingVat' => $priceIncludingVat, 'amountExcludingVat' => $priceExcludingVat, 'vat' => $vat]) {
			$eSale['vat'] = round($eSale['vat'] + $vat, 2);
			$eSale['priceIncludingVat'] = round($eSale['priceIncludingVat'] + $priceIncludingVat, 2);
			$eSale['priceExcludingVat'] = round($eSale['priceExcludingVat'] + $priceExcludingVat, 2);
		}

		$eSale['price'] = match($eSale['taxes']) {
			\selling\Sale::INCLUDING => $eSale['priceIncludingVat'],
			\selling\Sale::EXCLUDING => $eSale['priceExcludingVat'],
		};

		self::fillPriceReadGap($eSale);

		return $eSale;

	}

	/**
	 * Si le geste sur une ligne vient de faire apparaître ou disparaître la remise de la vente : la mention
	 * « Pas de remise » de chaque article en dépend, et la réponse rend alors tout le tableau de la vente.
	 * Elle ne bascule que si aucun autre article ne reçoit la remise, la ligne touchée décidant seule de la
	 * remise : son article d'avant le geste se recalcule seul, les autres n'ayant pas changé.
	 */
	public static function isDiscountChanged(\structure\Structure $eStructure, Document $eDocument, Line $eLineBefore): bool {

		$eSaleOrder = $eDocument['eSaleOrder'];

		if($eSaleOrder->empty()) {
			return FALSE;
		}

		foreach($eSaleOrder['cItem'] as $lineId => $eItem) {
			if($lineId !== $eLineBefore['id'] and $eItem->isInDiscountBase()) {
				return FALSE;
			}
		}

		$eSaleBefore = self::getSaleOrder($eStructure, $eDocument['customer'], new \Collection([$eLineBefore['id'] => $eLineBefore]), $eDocument['control']['suggestions']);

		return ($eSaleBefore['discountPercent'] !== $eSaleOrder['discountPercent']);

	}

	/**
	 * L'écart de chaque article à son montant lu (`priceGap`), et leur somme sur la vente (`priceReadGap`),
	 * dans sa base de prix et remise comprise : un prix saisi sur la ligne, ou une quantité saisie sur une
	 * quantité lue, écarte la vente des montants imprimés, ce que l'écran dit avant l'import. Un état de
	 * dépôt-vente ne porte pas de total imprimé : les montants lus le font. 0 sans montant lu ni prix connu.
	 */
	private static function fillPriceReadGap(\selling\Sale $eSale): void {

		$eSale['priceReadGap'] = 0.0;

		foreach($eSale['cItem'] as $eItem) {

			if($eItem['priceRead'] === NULL or $eItem['price'] === NULL) {
				$eItem['priceGap'] = 0.0;
				continue;
			}

			$priceNet = match($eSale['taxes']) {
				\selling\Sale::INCLUDING => $eItem['netPriceIncludingVat'],
				\selling\Sale::EXCLUDING => $eItem['netPriceExcludingVat'],
			};

			$eItem['priceGap'] = round($priceNet - $eItem['priceRead'], 2);
			$eSale['priceReadGap'] = round($eSale['priceReadGap'] + $eItem['priceGap'], 2);

		}

	}

	private static function getItemsOrder(\selling\Sale $eSale, \selling\Customer $eCustomer, \Collection $cLine, array $suggestions): \Collection {

		$products = [];

		foreach($cLine as $eLine) {

			$eProduct = $eLine['product']->notEmpty() ? $eLine['product'] : ($suggestions[$eLine['position']] ?? new \product\Product());

			if($eProduct->notEmpty()) {
				$products[$eLine['id']] = $eProduct['id'];
			}

		}

		$cProduct = \product\ProductLib::getByIds(array_values(array_unique($products)), index: 'id');

		\selling\ItemLib::generateItemsByCustomer($cProduct, $eCustomer, $eSale);

		$cItem = new \Collection();

		foreach($cLine as $eLine) {

			if($eLine['free'] and $eLine['amountIncludingVat'] !== NULL) {
				$cItem[$eLine['id']] = self::getItemFree($eSale, $eLine);
				continue;
			}

			if(array_key_exists($eLine['id'], $products) === FALSE) {
				continue;
			}

			$eProduct = $cProduct[$products[$eLine['id']]];

			$number = LineLib::getNumberOrder($eLine, $eProduct);

			$eItem = clone $eProduct['item'];
			$eItem['discountable'] = $eProduct['discountable'];
			$eLineRead = self::getLineVatItem($eSale, $eLine, $eItem);
			$amountPricing = ($eLineRead['amountIncludingVat'] !== NULL and $eLine->isAmountPricing());

			$eItem['priceRead'] = ($eLineRead['amountIncludingVat'] === NULL) ? NULL : self::getPriceRead($eSale, $eLineRead);

			// Sur un relevé aux prix du document, l'écran dit quelles lignes gardent le prix du client
			// faute de montant lu, et le prix du client que remplace un montant lu
			$pricingDocument = ($eLine['document']['pricing'] === Document::DOCUMENT);
			$eItem['isPriceCatalog'] = ($pricingDocument and $amountPricing === FALSE and $eLine['unitPrice'] === NULL);
			$eItem['unitPriceCatalog'] = NULL;

			if($number === NULL) {

				$eItem['number'] = NULL;
				$eItem['packaging'] = NULL;
				$eItem['unitPrice'] = $eLine['unitPrice'] ?? $eItem['unitPrice'];
				$eItem['unitPriceInitial'] = NULL;
				$eItem['price'] = NULL;

				\selling\ItemLib::recalculateNetPricing($eItem);

				$cItem[$eLine['id']] = $eItem;

				continue;

			}

			if(
				$eLine['quantitySale'] === NULL and
				$eItem['packaging'] !== NULL and
				round($eItem['packaging'], 4) === round($number / $eLine['quantity'], 4)
			) {
				$number = $eLine['quantity'];
			} else {
				$eItem['packaging'] = NULL;
			}

			$eItem['number'] = $number;

			$numberRead = $amountPricing ? LineLib::getNumberRead($eLine, $eProduct) : NULL;

			// Une quantité saisie sur une quantité lue qui ne se compte pas dans l'unité du produit (8,484 de
			// mesclun vers des pièces) porte le montant lu : le prix unitaire lu est celui d'une autre unité
			$numberUncounted = (
				$eLine['quantitySale'] !== NULL and
				$amountPricing and
				$number > 0.0 and
				LineLib::isReadUncounted($eLine, $eProduct)
			);

			// Une quantité lue qui ne se convertit pas dans l'unité du produit, ou qui s'y arrondit à zéro, est
			// saisie dans « Vente » : c'est alors elle qui porte le montant lu, que l'article garde entier
			if($numberUncounted) {
				$numberPriced = $number;
			} else if($numberRead !== NULL and $numberRead > 0.0) {
				$numberPriced = $numberRead;
			} else if($amountPricing and $number > 0.0) {
				$numberPriced = $number;
			} else {
				$numberPriced = NULL;
			}

			if(
				$eLine['unitPrice'] !== NULL and
				$numberUncounted === FALSE
			) {

				$eItem['unitPrice'] = $eLine['unitPrice'];
				$eItem['unitPriceInitial'] = NULL;

			} else if($numberPriced !== NULL) {

				['price' => $price, 'unitPrice' => $unitPrice, 'locked' => $locked] = self::getPricingRead($eSale, $eLineRead, $numberPriced);
				$unitPriceCustomer = $eItem['unitPrice'];

				// Une quantité saisie sur une quantité lue garde le prix unitaire lu, et change le montant, sauf
				// quand la quantité lue ne se compte pas dans l'unité du produit
				if(
					$eLine['quantitySale'] === NULL or
					$numberUncounted or
					$numberPriced !== $numberRead
				) {
					$eItem['locked'] = $locked;
					$eItem['price'] = $price;
				}

				$eItem['unitPrice'] = $unitPrice ?? round($price / $numberPriced, 4);
				$eItem['unitPriceInitial'] = NULL;
				$eItem['discountable'] = FALSE;

				if(
					$pricingDocument and
					$unitPriceCustomer !== NULL and
					round($unitPriceCustomer, 2) !== round($eItem['unitPrice'], 2)
				) {
					$eItem['unitPriceCatalog'] = $unitPriceCustomer;
				}

			} else if($eItem['unitPrice'] !== NULL) {

				$base = $eItem['unitPriceInitial'] ?? $eItem['unitPrice'];
				$unitPrice = $eItem->getPriceStepsUnitPrice($number);

				if($unitPrice !== $base) {
					$eItem['unitPriceInitial'] = $base;
					$eItem['unitPrice'] = $unitPrice;
				}

			}

			if(
				$eItem['unitPrice'] === NULL or
				\selling\Item::model()->check('price', $eItem->calcPrice()) === FALSE
			) {
				$eItem['price'] = NULL;
			} else {
				\selling\ItemLib::preparePricing($eItem);
			}

			\selling\ItemLib::recalculateNetPricing($eItem);

			$cItem[$eLine['id']] = $eItem;

		}

		return $cItem;

	}

	/**
	 * Une copie de la ligne dont le taux n'est pas lu (`DocumentLib::isVatUnprinted()`), qui porte la TVA
	 * de son montant au taux de l'article, celui du produit associé : sans elle, la vente d'un
	 * professionnel prendrait le TTC imprimé pour du hors taxes. Une ligne qui n'imprime que son HT
	 * (`amountExcludingVatPrinted`) y prend aussi son TTC, et n'en a pas tant que ce taux manque ; sans
	 * TVA, son HT est le prix.
	 */
	private static function getLineVatItem(\selling\Sale $eSale, Line $eLine, \selling\Item $eItem): Line {

		if($eLine['amountIncludingVat'] === NULL and $eLine['amountExcludingVatPrinted'] !== NULL) {

			if($eSale['hasVat'] and $eItem['vatRate'] === NULL) {
				return $eLine;
			}

			$vat = $eSale['hasVat'] ? ReadLib::getVatFromRate($eLine['amountExcludingVatPrinted'], $eItem['vatRate'], Document::EXCLUDING) : 0.0;

			$eLineCopy = clone $eLine;
			$eLineCopy['amountIncludingVat'] = round($eLine['amountExcludingVatPrinted'] + $vat, 2);
			$eLineCopy['vatAmount'] = $vat;

			return $eLineCopy;

		}

		// Une ligne sans montant imprimé prend le prix du client, et n'a aucune TVA à répartir
		if(
			$eLine['amountIncludingVat'] === NULL or
			DocumentLib::isVatUnprinted($eLine) === FALSE or
			$eItem['vatRate'] === NULL
		) {
			return $eLine;
		}

		$eLineCopy = clone $eLine;
		$eLineCopy['vatAmount'] = ReadLib::getVatFromRate($eLine['amountIncludingVat'], $eItem['vatRate'], Document::INCLUDING);

		return $eLineCopy;

	}

	private static function getItemFree(\selling\Sale $eSale, Line $eLine): \selling\Item {

		$eStructure = $eSale['structure'];

		$number = $eLine['quantitySale'] ?? $eLine['quantity'];
		$number = ($number > 0.0) ? $number : 1.0;

		['price' => $price, 'unitPrice' => $unitPrice, 'locked' => $locked] = self::getPricingRead($eSale, $eLine, $number);

		$eItem = new \selling\Item([
			'sale' => $eSale,
			'product' => new \product\Product(),
			'name' => $eLine['label'],
			'organic' => \selling\Item::NO,
			'qualities' => new \Set(),
			'unit' => $eLine['unit'],
			'number' => $number,
			'packaging' => NULL,
			'discountable' => FALSE,
			'locked' => $locked,
			'price' => $price,
			'priceRead' => $price,
			'unitPrice' => $unitPrice ?? round($price / $number, 4),
			'unitPriceInitial' => NULL,
			'isPriceCatalog' => FALSE,
			'unitPriceCatalog' => NULL,
			'vatRate' => $eStructure->hasVat() ? DocumentLib::getRate($eStructure, $eLine) : 0.0,
		]);

		if($eItem['vatRate'] === NULL) {
			$eItem['price'] = NULL;
		} else {
			\selling\ItemLib::preparePricing($eItem);
		}

		\selling\ItemLib::recalculateNetPricing($eItem);

		return $eItem;

	}

	private static function getItemsInputOrder(\Collection $cLine, \Collection $cItem): array {

		$input = [];

		foreach($cLine as $eLine) {

			$position = $eLine['position'];
			$eItem = $cItem[$eLine['id']];

			$input['product'][$position] = $eItem['product']->empty() ? '' : $eItem['product']['id'];
			$input['nature'][$position] = \selling\Item::GOOD;
			$input['organic'][$position] = $eItem['organic'];
			$input['qualities'][$position] = $eItem['qualities'];
			$input['name'][$position] = $eItem['product']->empty() ? $eItem['name'] : NULL;
			$input['unit'][$position] = $eItem['unit'];
			$input['locked'][$position] = $eItem['locked'];
			$input['number'][$position] = $eItem['number'];
			$input['price'][$position] = ($eItem['locked'] === \selling\Item::UNIT_PRICE) ? $eItem['price'] : NULL;
			$input['unitPrice'][$position] = $eItem['unitPriceInitial'] ?? $eItem['unitPrice'];
			$input['unitPriceDiscount'][$position] = ($eItem['unitPriceInitial'] === NULL) ? NULL : $eItem['unitPrice'];
			$input['packaging'][$position] = $eItem['packaging'];
			$input['vatRate'][$position] = $eItem['vatRate'];

		}

		return $input;

	}

	/**
	 * Le prix unitaire au centime qui redonne le montant de la ligne par le calcul même de la vente
	 * (`ItemLib`, verrou `PRICE`), le plus rond s'il y en a plusieurs : une balance pèse à un prix au
	 * kilo affiché au centime, et 3,46 € pour 0,288 kg se relit 12,00 €/kg et non 12,0139 €/kg. Dans un
	 * même palier d'arrondi, le plus proche du quotient l'emporte : 0,03 € pour 0,002 kg admet des prix
	 * de 12,50 à 17,49 €/kg, et rend 15,00 €/kg. NULL quand aucun ne redonne le montant, ou pour un montant nul.
	 */
	public static function getUnitPrice(float $price, float $number): ?float {

		if($price <= 0.0 or $number <= 0.0) {
			return NULL;
		}

		// Les candidats s'énumèrent en centimes entiers et chacun se vérifie par la formule de la vente :
		// des bornes calculées en flottants gagneraient ou perdraient un demi-centime
		$centsMin = max(1, (int)floor(($price - 0.005) / $number * 100));
		$centsMax = (int)ceil(($price + 0.005) / $number * 100);

		$candidates = [];

		for($cents = $centsMin; $cents <= $centsMax; $cents++) {
			if(round($cents / 100 * $number, 2) === $price) {
				$candidates[] = $cents;
			}
		}

		if($candidates === []) {
			return NULL;
		}

		$quotient = $price / $number * 100;

		foreach([100, 10, 5] as $step) {

			$candidatesRound = array_values(array_filter($candidates, fn(int $cents) => $cents % $step === 0));

			if($candidatesRound !== []) {
				$candidates = $candidatesRound;
				break;
			}

		}

		usort($candidates, fn(int $cents1, int $cents2) => abs($cents1 - $quotient) <=> abs($cents2 - $quotient));

		return $candidates[0] / 100;

	}

	/**
	 * La TVA imprimée de chaque ligne du ticket, portée par l'article créé à sa position : la saisie des
	 * articles est indexée par la position des lignes, et `buildFromInput()` garde cet index. Les lignes
	 * de livraison portent ensemble la TVA de l'article de livraison, que `SaleLib::create()` a créé sur
	 * leur produit.
	 *
	 * @return float[] la TVA indexée par l'id de l'article
	 */
	private static function getVatByItem(\selling\Sale $eSale, \Collection $cLine, \Collection $cItemCreate): array {

		$vatByItem = [];

		$cLineShipping = $cLine->find(fn(Line $eLine) => $eLine->isShipping());

		foreach($cLine as $eLine) {
			if($eLine->isShipping() === FALSE) {
				$vatByItem[$cItemCreate[$eLine['position']]['id']] = $eLine['vatAmount'];
			}
		}

		if($eSale['shipping'] !== NULL) {

			$eItemShipping = \selling\Item::model()
				->select('id')
				->whereSale($eSale)
				->whereProduct($cLineShipping->first()['product'])
				->get();

			$vatByItem[$eItemShipping['id']] = round($cLineShipping->sum('vatAmount'), 2);

		}

		return $vatByItem;

	}

	/**
	 * Le partage des règlements que l'écran propose, indexé par moyen de paiement (R-26) : les
	 * espèces lues vont aux espèces, le hors-espèces au moyen par défaut du client, et un ticket qui ne
	 * dit rien des paiements met tout sur ce moyen par défaut. Un montant sans moyen où aller reste à
	 * répartir à la main, l'import refusant une somme qui ne fait pas le total (`getPayments()`). Les
	 * montants sont ceux de la vente, une fois retirés d'un rapport Z les tickets déjà importés
	 * (`DocumentLib::getDeduction()`).
	 *
	 * @return float[]
	 */
	public static function getPaymentsProposed(\Collection $cMethod, \selling\Customer $eCustomer, array $deduction): array {

		$eMethodCash = $cMethod->find(fn(\payment\Method $eMethod) => $eMethod['fqn'] === \payment\MethodLib::CASH, limit: 1, default: new \payment\Method());

		$eMethodDefault = ($eCustomer['defaultPaymentMethod']->notEmpty() and $cMethod->offsetExists($eCustomer['defaultPaymentMethod']['id'])) ?
			$cMethod[$eCustomer['defaultPaymentMethod']['id']] :
			new \payment\Method();

		if($deduction['cash'] === NULL and $deduction['nonCash'] === NULL) {
			$parts = [[$eMethodDefault, $deduction['amountIncludingVat']]];
		} else {
			$parts = [[$eMethodCash, $deduction['cash']], [$eMethodDefault, $deduction['nonCash']]];
		}

		$payments = [];

		foreach($parts as [$eMethod, $amount]) {

			if($eMethod->empty() or $amount === NULL or $amount === 0.0) {
				continue;
			}

			$payments[$eMethod['id']] = round(($payments[$eMethod['id']] ?? 0.0) + $amount, 2);

		}

		return $payments;

	}

	/**
	 * Les espèces d'une vente payée vont au cahier de caisse qui reçoit ce moyen (R-27), et la pesée
	 * ne l'annonce que si la structure en tient un : sans comptabilité, elle n'a pas de cahier.
	 */
	public static function hasCashRegister(\structure\Structure $eStructure, \Collection $cMethod): bool {

		if($eStructure->usesAccounting() === FALSE) {
			return FALSE;
		}

		$eMethodCash = $cMethod->find(fn(\payment\Method $eMethod) => $eMethod['fqn'] === \payment\MethodLib::CASH, limit: 1, default: new \payment\Method());

		return (
			$eMethodCash->notEmpty() and
			\cash\RegisterLib::getByPaymentMethod($eMethodCash)->notEmpty()
		);

	}

	/**
	 * Les espèces que l'import proposera au cahier de caisse (R-27), 0 quand la structure n'en tient pas
	 * ou que le partage n'en porte pas : `$payments` n'indexe que les moyens qui reçoivent un montant.
	 */
	public static function getCashRegistered(\structure\Structure $eStructure, \Collection $cMethod, array $payments): float {

		if(self::hasCashRegister($eStructure, $cMethod) === FALSE) {
			return 0.0;
		}

		$eMethodCash = $cMethod->find(fn(\payment\Method $eMethod) => $eMethod['fqn'] === \payment\MethodLib::CASH, limit: 1);

		return $payments[$eMethodCash['id']] ?? 0.0;

	}

	/**
	 * Le partage des paiements (R-25) : un montant par moyen que le client peut régler à la main, dont
	 * la somme égale le total du ticket au centime. Un ticket sans aucun montant s'importe en vente
	 * « non payée », dont les règlements se renseignent ensuite sur la vente, comme sur toute vente ;
	 * une facture dite payée attend son partage. Les règlements eux-mêmes sont construits par
	 * `PaymentTransactionLib::prepare()`, qui lit ceux que porte déjà la vente et ne peut donc venir
	 * qu'après elle ; ce qui se vérifie avant est ce que le formulaire de règlement ne vérifie pas : la
	 * somme, et l'appartenance des moyens à la structure. `$total` est le total de la vente : celui du
	 * document, moins les tickets qu'un rapport Z retire (`DocumentLib::getDeduction()`).
	 *
	 * @return float[] le montant indexé par l'id du moyen
	 */
	private static function getPayments(\structure\Structure $eStructure, \selling\Customer $eCustomer, Document $eDocument, float $total, array $input): array {

		// Une facture n'est pas forcément payée (R-54) : l'utilisateur dit si elle l'est, rien n'étant
		// présélectionné quand elle ne se dit pas acquittée. À régler, elle ne reçoit aucun règlement, et
		// la vente garde le « non payé » que pose sa création
		if($eDocument['type'] === Document::INVOICE) {

			$paid = var_filter($input['paid'] ?? NULL, '?bool');

			if($paid === NULL) {
				Document::fail('paid.check');
				return [];
			}

			if($paid === FALSE) {
				return [];
			}

		}

		$methods = (array)($input['method'] ?? []);
		$amounts = (array)($input['amountIncludingVat'] ?? []);

		$cMethod = \payment\MethodLib::getForManualPayment($eStructure, $eCustomer);

		$payments = [];

		foreach($methods as $position => $method) {

			$method = var_filter($method, '?int');
			$amount = var_filter($amounts[$position] ?? NULL, '?float');

			if($amount === NULL or $amount === 0.0) {
				continue;
			}

			if(
				$method === NULL or
				$cMethod->offsetExists($method) === FALSE or
				$amount < 0.0
			) {
				Document::fail('payments', ['amount' => $total]);
				return [];
			}

			$payments[$method] = round(($payments[$method] ?? 0.0) + $amount, 2);

		}

		if($payments === [] and $eDocument['type'] !== Document::INVOICE) {
			return [];
		}

		if(
			$payments === [] or
			round(array_sum($payments), 2) !== $total
		) {
			Document::fail('payments', ['amount' => $total]);
			return [];
		}

		return $payments;

	}

	private static function getPaymentInput(\selling\Sale $eSale, array $payments): array {

		$input = [
			'id' => $eSale['id'],
			'payment' => [],
			'method' => [],
			'status' => [],
			'amountIncludingVat' => [],
			'paidAt' => [],
		];

		foreach($payments as $method => $amount) {

			$input['payment'][] = '';
			$input['method'][] = $method;
			$input['status'][] = \payment\Payment::PAID;
			$input['amountIncludingVat'][] = $amount;
			$input['paidAt'][] = $eSale['deliveredAt'];

		}

		// Le gabarit vide que le formulaire poste en dernier, et que `prepare()` écarte
		$input['payment'][] = '';

		return $input;

	}

}
?>
