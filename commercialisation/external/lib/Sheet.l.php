<?php
namespace external;

/**
 * La feuille de distribution d'AmapJ s'importe de deux façons : une vente par adhérent, chacune à son
 * client, ou une vente pour la feuille entière, au client que l'on choisit, souvent l'AMAP elle-même. La
 * lecture écrit la feuille, ses lignes au total de la ligne « Cumul », et la vente de chaque adhérent en
 * document enfant (`Document::sheet`, `ReadLib::writeMembers()`). Les enfants ne se montrent que sur la
 * feuille : ni la liste des ventes à importer, ni le registre ne les comptent.
 *
 * Le mode choisi pour une AMAP, reconnue au nom que porte sa feuille, est retenu (`SheetMapping`) et
 * proposé d'office à sa feuille suivante.
 */
class SheetLib {

	// Ce qu'il reste à faire de la vente d'un adhérent sur la feuille
	const TODO = 'todo';
	const IMPORTED = 'imported';
	const CANCELED = 'canceled';

	/**
	 * Les ventes des adhérents de la feuille encore à importer, ou celles d'une feuille importée, dans
	 * l'ordre de la feuille.
	 */
	public static function getMembers(Document $eDocumentSheet, string $status = Document::READ): \Collection {

		return Document::model()
			->select(Document::getSelection())
			->whereSheet($eDocumentSheet)
			->whereStatus($status)
			->sort(['id' => SORT_ASC])
			->getCollection(index: 'id');

	}

	/**
	 * Le mode retenu pour l'AMAP de la feuille, sinon une vente par adhérent, que la planche propose
	 * d'office à une AMAP qui n'a encore rien choisi (décidé le 2026-11-23).
	 */
	public static function getMode(Document $eDocumentSheet): SheetMapping {

		$label = self::getLabel($eDocumentSheet);

		$eSheetMapping = ($label === NULL) ? new SheetMapping() : SheetMapping::model()
			->select(SheetMapping::getSelection())
			->whereSoftware(SheetMapping::AMAPJ)
			->whereLabel($label)
			->get();

		if($eSheetMapping->empty()) {
			return new SheetMapping([
				'software' => SheetMapping::AMAPJ,
				'label' => $label,
				'sales' => SheetMapping::MEMBER,
				'customer' => new \selling\Customer(),
			]);
		}

		return $eSheetMapping;

	}

	/**
	 * Pose sur le document le mode retenu pour sa feuille (`sheetMode`), NULL pour tout autre document et pour
	 * une feuille lue sans ses adhérents, qui n'offre pas le choix. Importée par adhérent, la feuille se lit au
	 * prix qu'elle imprime, celui de chaque vente : le prix du catalogue choisi pour une vente de toute la
	 * feuille reste en base, où ce mode le retrouve.
	 */
	public static function fillMode(Document $eDocument): void {

		$eDocument['sheetMode'] = ($eDocument->isSheet() and self::getMembers($eDocument)->notEmpty()) ?
			self::getMode($eDocument)['sales'] :
			NULL;

		if($eDocument->isSheetMember()) {
			$eDocument['pricing'] = Document::DOCUMENT;
		}

	}

	/**
	 * Le refus d'une feuille modifiée (`isChanged()`), que l'import oppose au clic et que la fiche annonce
	 * avant lui, sous le choix des ventes à créer. Les adhérents viennent de `fillMembers()`.
	 */
	public static function fillChanged(Document $eDocumentSheet, \Collection $cLineSheet): void {

		$eDocumentSheet->expects(['cMember']);
		$eDocumentSheet['sheetChanged'] = self::isChanged($cLineSheet, $eDocumentSheet['cMember']);

	}

	/**
	 * Les lignes de la feuille ne sont plus celles que la lecture a écrites : une ligne supprimée, ajoutée,
	 * renommée, dont la quantité ou le montant a changé, ou dont la vente a un prix ou une quantité saisis pour
	 * une vente de toute la feuille. Les ventes des adhérents se font de leurs propres lignes, qui n'en savent
	 * rien. La comparaison se fait par libellé et unité, entre la feuille et tous ses adhérents, importés ou
	 * non : un libellé que portent deux produits les additionne.
	 *
	 * Chaque ligne est arrondie à la lecture, de chaque côté : l'écart admis croît avec le nombre de lignes,
	 * quantités au millième et montants au centime. S'y ajoute l'écart que la lecture admet entre la ligne
	 * « Cumul » et la somme des adhérents, une fois par produit. La TVA d'une ligne n'y entre pas.
	 */
	public static function isChanged(\Collection $cLineSheet, \Collection $cMember): bool {

		if($cLineSheet->contains(fn(Line $eLine) => $eLine['unitPrice'] !== NULL or $eLine['quantitySale'] !== NULL)) {
			return TRUE;
		}

		$sheet = self::getTotals($cLineSheet);

		$cLineMember = new \Collection();

		foreach($cMember as $eMember) {
			$cLineMember->mergeCollection($eMember['cLine']);
		}

		$members = self::getTotals($cLineMember);

		if(array_diff_key($members, $sheet) !== []) {
			return TRUE;
		}

		foreach($sheet as $key => $totalSheet) {

			$totalMembers = $members[$key] ?? ['lines' => 0, 'quantity' => 0.0, 'amount' => 0.0];

			$lines = $totalSheet['lines'] + $totalMembers['lines'];

			$quantityGap = $totalSheet['lines'] * ReadAmapjLib::TOLERANCE + $lines * 0.0005;
			$amountGap = $lines * 0.005 + $totalSheet['lines'] * ReadAmapjLib::TOLERANCE * $totalSheet['price'];

			if(
				round(abs($totalSheet['quantity'] - $totalMembers['quantity']) - $quantityGap, 6) > 0.0 or
				round(abs($totalSheet['amount'] - $totalMembers['amount']) - $amountGap, 6) > 0.0
			) {
				return TRUE;
			}

		}

		return FALSE;

	}

	// Par libellé sans casse et unité, le nombre de lignes, leur quantité, leur montant et le plus haut de leurs prix
	private static function getTotals(\Collection $cLine): array {

		$totals = [];

		foreach($cLine as $eLine) {

			$key = mb_strtolower($eLine['label']).' '.($eLine['unit']->empty() ? '' : $eLine['unit']['id']);

			$totals[$key] ??= ['lines' => 0, 'quantity' => 0.0, 'amount' => 0.0, 'price' => 0.0];

			$totals[$key]['lines']++;
			$totals[$key]['quantity'] += $eLine['quantity'] ?? 0.0;
			$totals[$key]['amount'] += $eLine['amountIncludingVat'] ?? 0.0;

			if($eLine['quantity'] > 0.0 and $eLine['amountIncludingVat'] !== NULL) {
				$totals[$key]['price'] = max($totals[$key]['price'], $eLine['amountIncludingVat'] / $eLine['quantity']);
			}

		}

		return $totals;

	}

	/**
	 * À la lecture, une AMAP qui fait une vente pour sa feuille retrouve son client, s'il est encore actif :
	 * c'est celui que l'utilisateur a choisi la dernière fois.
	 */
	public static function writeModeCustomer(Document $eDocumentSheet): void {

		$eSheetMapping = self::getMode($eDocumentSheet);

		if(
			$eSheetMapping['sales'] !== SheetMapping::AMAP or
			$eSheetMapping['customer']->empty()
		) {
			return;
		}

		$eCustomer = \selling\Customer::model()
			->select(['id', 'type'])
			->whereId($eSheetMapping['customer'])
			->whereStatus(\selling\Customer::ACTIVE)
			->whereMergedTo(NULL)
			->get();

		if($eCustomer->notEmpty()) {
			$eDocumentSheet['customer'] = $eCustomer;
			DocumentLib::update($eDocumentSheet, ['customer']);
		}

	}

	// Le mode choisi sur la feuille, retenu pour son AMAP avant même l'import
	public static function updateMode(Document $eDocumentSheet, string $sales): void {

		if(in_array($sales, [SheetMapping::MEMBER, SheetMapping::AMAP], TRUE) === FALSE) {
			SheetMapping::fail('sales.check');
			return;
		}

		$eSheetMapping = self::getMode($eDocumentSheet);

		if($eSheetMapping['label'] === NULL) {
			return;
		}

		$eSheetMapping['sales'] = $sales;

		SheetMappingLib::save($eSheetMapping);

	}

	/**
	 * Pose sur la feuille ses adhérents encore à importer (`cMember`), chacun avec ses lignes, son montant,
	 * le client qui recevra sa vente (`eCustomerSheet`, vide quand il sera créé) et ce qu'il en reste à
	 * faire (`sheetState`) : à importer, déjà importé sur une feuille précédente du même jour et de la même
	 * AMAP, ou dont cette vente a été annulée depuis, qui ne se refait pas d'office (`eSaleSheet`). Le client
	 * désigné par le nom l'est comme sur une commande (`DocumentLib::getCustomerProposed()`), sans casse ni
	 * accents, par un seul client actif, en une requête pour toute la feuille. Deux adhérents du même nom ne
	 * se donnent pas le même client d'office ; un client choisi à la main sur la ligne d'un adhérent reste le
	 * sien, même porté par un autre.
	 */
	public static function fillMembers(Document $eDocumentSheet, \structure\Structure $eStructure): void {

		$cMember = self::getMembers($eDocumentSheet);

		$cLineByMember = $cMember->empty() ? new \Collection() : LineLib::getByDocuments($cMember);

		$cCustomerChosen = \selling\CustomerLib::getByIds($cMember->getColumnCollection('customer')->getIds(), index: 'id');
		$customersByName = self::getCustomersByName($eStructure, $cMember);

		// Un client choisi à la main l'emporte : il n'est plus proposé d'office à un autre adhérent
		$used = $cCustomerChosen->getIds();

		foreach($cMember as $eMember) {

			$eMember['cLine'] = $cLineByMember[$eMember['id']];
			$eMember['amount'] = round($eMember['cLine']->sum('amountIncludingVat'), 2);
			$eMember['sheetState'] = self::TODO;
			$eMember['eSaleSheet'] = new \selling\Sale();

			if($eMember['customer']->notEmpty() and $cCustomerChosen->offsetExists($eMember['customer']['id'])) {
				$eMember['eCustomerSheet'] = $cCustomerChosen[$eMember['customer']['id']];
				continue;
			}

			$name = self::getMemberName($eMember);
			$eCustomer = ($name === NULL) ? new \selling\Customer() : ($customersByName[$name] ?? new \selling\Customer());

			if($eCustomer->notEmpty() and in_array($eCustomer['id'], $used, TRUE)) {
				$eCustomer = new \selling\Customer();
			}

			if($eCustomer->notEmpty()) {
				$used[] = $eCustomer['id'];
			}

			$eMember['eCustomerSheet'] = $eCustomer;

		}

		self::fillImported($eDocumentSheet, $cMember);

		$eDocumentSheet['cMember'] = $cMember;

	}

	/**
	 * Les clients actifs dont le nom est celui d'un adhérent, rangés par ce nom sans casse ni accents. Un nom
	 * que portent deux clients n'en désigne aucun.
	 */
	private static function getCustomersByName(\structure\Structure $eStructure, \Collection $cMember): array {

		$names = [];

		foreach($cMember as $eMember) {
			if(($eMember['buyer']['name'] ?? NULL) !== NULL) {
				$names[] = $eMember['buyer']['name'];
			}
		}

		if($names === []) {
			return [];
		}

		$cCustomer = \selling\Customer::model()
			->select(\selling\Customer::getSelection())
			->whereStructure($eStructure)
			->whereStatus(\selling\Customer::ACTIVE)
			->whereMergedTo(NULL)
			->whereName('IN', array_values(array_unique($names)))
			->getCollection();

		$customers = [];
		$ambiguous = [];

		foreach($cCustomer as $eCustomer) {

			$key = toFqn($eCustomer['name'], ' ');

			if(array_key_exists($key, $customers)) {
				$ambiguous[] = $key;
			}

			$customers[$key] = $eCustomer;

		}

		return array_diff_key($customers, array_flip($ambiguous));

	}

	/**
	 * L'adhérent déjà importé, à la date de la feuille, d'une feuille de la même AMAP : déposée de nouveau, la
	 * feuille ne refait pas sa vente. Il se reconnaît d'abord à son nom lu parmi les adhérents de ces feuilles,
	 * quel que soit le client que le rapprochement propose cette fois (un client choisi à la main au premier
	 * import n'est plus celui que le nom désigne), puis au client du document de l'adhérent importé, que
	 * `DocumentLib::getDuplicate()` lit aussi, sur les seules ventes qu'aucun nom n'a prises. Une vente annulée ne se refait pas non plus, l'annulation pouvant être voulue ; une vente
	 * supprimée laisse l'adhérent à importer. La vente d'une autre commande du client, ou d'une feuille d'une
	 * autre AMAP, est une autre vente du même jour et ne retient pas l'adhérent.
	 */
	private static function fillImported(Document $eDocumentSheet, \Collection $cMember): void {

		if($cMember->empty() or $eDocumentSheet['date'] === NULL) {
			return;
		}

		$cDocument = Document::model()
			->select(['id', 'customer', 'sale', 'sheet', 'buyer'])
			->whereType(Document::ORDER)
			->whereStatus(Document::IMPORTED)
			->whereSale('!=', NULL)
			->whereSheet('!=', NULL)
			->whereDate($eDocumentSheet['date'])
			->sort(['id' => SORT_ASC])
			->getCollection();

		$cDocument = self::getMembersSame($eDocumentSheet, $cDocument);

		$cSale = \selling\SaleLib::getByIds($cDocument->getColumnCollection('sale')->getIds(), ['id', 'document', 'customer' => ['name'], 'preparationStatus'], index: 'id');

		// Par nom lu, les ventes dans l'ordre des adhérents importés : deux homonymes d'une feuille en ont deux
		$salesByName = [];

		foreach($cDocument as $eDocument) {

			$name = self::getMemberName($eDocument);

			if($name !== NULL and $cSale->offsetExists($eDocument['sale']['id'])) {
				$salesByName[$name][] = $cSale[$eDocument['sale']['id']];
			}

		}

		// Le nom d'abord pour tous les adhérents, puis le client sur les seules ventes qu'aucun nom n'a prises :
		// un adhérent ajouté à la feuille ne reçoit pas la vente d'un autre, dont le client avait été choisi à la main
		$salesTaken = [];

		foreach($cMember as $eMember) {

			$name = self::getMemberName($eMember);

			if($name !== NULL and ($salesByName[$name] ?? []) !== []) {
				$eSale = array_shift($salesByName[$name]);
				$salesTaken[] = $eSale['id'];
				self::fillMemberImported($eMember, $eSale);
			}

		}

		$salesByCustomer = [];

		// Par le client du document, que lit aussi `DocumentLib::getDuplicate()`
		foreach($cDocument as $eDocument) {

			if(
				$eDocument['customer']->empty() or
				$cSale->offsetExists($eDocument['sale']['id']) === FALSE or
				in_array($eDocument['sale']['id'], $salesTaken, TRUE)
			) {
				continue;
			}

			$eSale = $cSale[$eDocument['sale']['id']];

			// Une vente gardée l'emporte sur une vente annulée du même client
			if(
				isset($salesByCustomer[$eDocument['customer']['id']]) === FALSE or
				$eSale['preparationStatus'] !== \selling\Sale::CANCELED
			) {
				$salesByCustomer[$eDocument['customer']['id']] = $eSale;
			}

		}

		foreach($cMember as $eMember) {

			if(
				$eMember['sheetState'] === self::TODO and
				$eMember['eCustomerSheet']->notEmpty() and
				isset($salesByCustomer[$eMember['eCustomerSheet']['id']])
			) {
				self::fillMemberImported($eMember, $salesByCustomer[$eMember['eCustomerSheet']['id']]);
			}

		}

	}

	// L'adhérent retenu par sa vente reçoit le client de cette vente, et non celui que le rapprochement propose
	private static function fillMemberImported(Document $eMember, \selling\Sale $eSale): void {

		$eMember['sheetState'] = ($eSale['preparationStatus'] === \selling\Sale::CANCELED) ? self::CANCELED : self::IMPORTED;
		$eMember['eSaleSheet'] = $eSale;
		$eMember['eCustomerSheet'] = $eSale['customer'];

	}

	// Le nom lu d'un adhérent, sans casse ni accents
	private static function getMemberName(Document $eDocumentMember): ?string {

		$name = $eDocumentMember['buyer']['name'] ?? NULL;

		return ($name === NULL) ? NULL : toFqn($name, ' ');

	}

	/**
	 * Parmi ces documents, les adhérents d'une feuille de la même AMAP que la feuille, reconnue à son nom : un
	 * adhérent de deux AMAP reçoit une vente par AMAP le même jour, et seule celle de la même AMAP le retient,
	 * dans son état (`fillMembers()`) comme en doublon (`DocumentLib::getDuplicate()`).
	 */
	public static function getMembersSame(Document $eDocumentSheet, \Collection $cDocument): \Collection {

		$cDocument = $cDocument->find(fn(Document $eDocument) => $eDocument['sheet']->notEmpty());

		$label = self::getLabel($eDocumentSheet);

		if($label === NULL or $cDocument->empty()) {
			return new \Collection();
		}

		$sheetsSame = Document::model()
			->select(['id', 'buyer'])
			->whereId('IN', $cDocument->getColumnCollection('sheet')->getIds())
			->getCollection()
			->find(fn(Document $eDocumentSheetOther) => toFqn($eDocumentSheetOther['buyer']['name'] ?? '', ' ') === toFqn($label, ' '))
			->getIds();

		return $cDocument->find(fn(Document $eDocument) => in_array($eDocument['sheet']['id'], $sheetsSame, TRUE));

	}

	/**
	 * La vente déjà faite pour toute une feuille du même jour et de la même AMAP, si elle compte encore : la
	 * feuille déposée de nouveau ne fait pas en plus une vente par adhérent. Une vente supprimée ou annulée
	 * ne retient plus rien, comme pour un doublon (`DocumentLib::getDuplicate()`).
	 */
	public static function getSaleImportedAsOne(Document $eDocumentSheet): \selling\Sale {

		$label = self::getLabel($eDocumentSheet);

		if($label === NULL or $eDocumentSheet['date'] === NULL) {
			return new \selling\Sale();
		}

		$cDocument = Document::model()
			->select(['id', 'buyer', 'sale'])
			->whereSoftware(ReadAmapjLib::SOFTWARE)
			->whereSheet(NULL)
			->whereStatus(Document::IMPORTED)
			->whereSale('!=', NULL)
			->whereDate($eDocumentSheet['date'])
			->whereId('!=', $eDocumentSheet['id'])
			->getCollection()
			->find(fn(Document $eDocument) => toFqn($eDocument['buyer']['name'] ?? '', ' ') === toFqn($label, ' '));

		$cSale = \selling\SaleLib::getByIds($cDocument->getColumnCollection('sale')->getIds(), ['id', 'document', 'customer' => ['name'], 'deliveredAt', 'preparationStatus']);

		return $cSale->find(fn(\selling\Sale $eSale) => $eSale['preparationStatus'] !== \selling\Sale::CANCELED)->first() ?? new \selling\Sale();

	}

	/**
	 * Avant la préparation de sa vente, l'adhérent reçoit son client, créé s'il le faut, la date de la
	 * feuille et, sur chaque ligne, le produit de la ligne de la feuille de même libellé (`getLineSheet()`),
	 * ou le taux de TVA d'une ligne sans produit (`$rates`, indexés comme les lignes de la feuille).
	 */
	public static function writeMember(Document $eDocumentSheet, Document $eMember, \Collection $cLineSheet, array $rates): void {

		$fw = new \FailWatch();

		$eCustomer = $eMember['eCustomerSheet'];

		if($eCustomer->empty()) {
			$eCustomer = self::createCustomer($eMember);
		}

		$eMember['customer'] = $eCustomer;
		$eMember['date'] = $eDocumentSheet['date'];
		$eMember['dateDeduced'] = FALSE;

		DocumentLib::update($eMember, ['customer', 'date']);

		$linesByLabel = [];

		foreach($cLineSheet as $eLineSheet) {
			$linesByLabel[mb_strtolower($eLineSheet['label'])][] = $eLineSheet;
		}

		foreach($eMember['cLine'] as $eLine) {

			$eLineSheet = self::getLineSheet($linesByLabel[mb_strtolower($eLine['label'])] ?? [], $eLine);

			// Une ligne changée depuis la vérification, sans quoi `isChanged()` l'aurait refusée
			if($eLineSheet->empty()) {
				Document::fail('sheetChanged');
				$fw->validate();
			}

			LineLib::writeMember($eLine, $eLineSheet, $rates[$eLineSheet['position']]);

		}

	}

	/**
	 * La ligne de la feuille dont l'adhérent a recopié la ligne : même libellé, puis, si deux produits de la
	 * feuille le portent, le prix le plus proche. Le prix se relit par montant et quantité, l'un et l'autre
	 * arrondis : une demi-quantité à 2,25 € donne 1,13 €, soit 2,26 € l'unité, et la comparaison par
	 * égalité échouerait.
	 */
	private static function getLineSheet(array $linesSheet, Line $eLine): Line {

		if(count($linesSheet) <= 1) {
			return $linesSheet[0] ?? new Line();
		}

		$eLineClosest = new Line();
		$gapClosest = NULL;

		foreach($linesSheet as $eLineSheet) {

			if(
				$eLineSheet['quantity'] === NULL or $eLineSheet['quantity'] === 0.0 or $eLineSheet['amountIncludingVat'] === NULL or
				$eLine['quantity'] === NULL or $eLine['amountIncludingVat'] === NULL
			) {
				continue;
			}

			$gap = abs($eLine['amountIncludingVat'] - $eLine['quantity'] * $eLineSheet['amountIncludingVat'] / $eLineSheet['quantity']);

			if($gapClosest === NULL or $gap < $gapClosest) {
				$eLineClosest = $eLineSheet;
				$gapClosest = $gap;
			}

		}

		return $eLineClosest;

	}

	// Le client particulier d'un adhérent qu'aucun client ne désigne, au prénom et au nom lus sur la feuille
	private static function createCustomer(Document $eMember): \selling\Customer {

		$eStructure = \structure\Structure::getConnected();

		$eCustomer = new \selling\Customer([
			'structure' => $eStructure,
			'user' => new \user\User(),
			'type' => \selling\Customer::PRIVATE,
			'destination' => \selling\Customer::INDIVIDUAL,
			'deliveryCountry' => $eStructure['legalCountry'],
			'invoiceCountry' => $eStructure['legalCountry'],
		]);

		$fw = new \FailWatch();

		$eCustomer->build(['firstName', 'lastName'], [
			'firstName' => $eMember['buyer']['firstName'] ?? NULL,
			'lastName' => $eMember['buyer']['lastName'] ?? NULL,
		], new \PropertyList('create'));

		$fw->validate();

		\selling\CustomerLib::create($eCustomer);

		return $eCustomer;

	}

	/**
	 * La feuille importée par adhérent : elle passe importée sans vente à elle, les adhérents restés hors de
	 * l'import sont abandonnés, ses lignes retiennent leurs produits pour la feuille suivante, et l'AMAP
	 * retient le mode.
	 */
	public static function writeImported(Document $eDocumentSheet, \Collection $cLineSheet, array $suggestions): void {

		DocumentLib::abandonMembers($eDocumentSheet);

		$eDocumentSheet['status'] = Document::IMPORTED;

		DocumentLib::update($eDocumentSheet, ['status']);

		foreach(array_keys($suggestions) as $position) {
			LineLib::update($cLineSheet[$position], ['product']);
		}

		MappingLib::saveByLines($cLineSheet);

		$eSheetMapping = self::getMode($eDocumentSheet);

		if($eSheetMapping['label'] !== NULL) {
			$eSheetMapping['sales'] = SheetMapping::MEMBER;
			$eSheetMapping['customer'] = new \selling\Customer();
			SheetMappingLib::save($eSheetMapping);
		}

	}

	// La feuille importée en une seule vente : aucun adhérent n'en aura, et l'AMAP retient le mode et le client
	public static function writeImportedAsOne(Document $eDocumentSheet): void {

		DocumentLib::abandonMembers($eDocumentSheet);

		$eSheetMapping = self::getMode($eDocumentSheet);

		if($eSheetMapping['label'] !== NULL) {
			$eSheetMapping['sales'] = SheetMapping::AMAP;
			$eSheetMapping['customer'] = $eDocumentSheet['customer'];
			SheetMappingLib::save($eSheetMapping);
		}

	}

	// Le nom de l'AMAP, lu en A1 de la feuille
	private static function getLabel(Document $eDocumentSheet): ?string {

		$eDocumentSheet->expects(['buyer']);

		return $eDocumentSheet['buyer']['name'] ?? NULL;

	}

}
?>
