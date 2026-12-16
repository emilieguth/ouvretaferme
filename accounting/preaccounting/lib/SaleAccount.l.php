<?php
namespace preaccounting;

/**
 * Où se pose le compte d'une vente, et l'écriture qui l'y pose.
 *
 * ⚠️ **Deux cascades qui ne se correspondent pas.** Celle de *lecture* vit dans
 * `selling\Item::getAccountNumber()` et décide si une ligne entre dans la liste, en cinq étages :
 * l'article, puis le produit selon `Item.type`, puis la configuration de la structure selon le profil,
 * puis, pour une vente professionnelle, le compte particulier du produit et enfin celui de la
 * configuration. Celle d'*écriture* est ici, et décide où la valeur se range, en quatre :
 *
 * 1. l'article a un produit dont la colonne du type est vide → **le produit** ;
 * 2. l'article a un produit dont la colonne du type est renseignée → **l'article** ;
 * 3. l'article n'a pas de produit → **l'article** ;
 * 4. il n'y a pas d'article → **la ligne de facture**.
 *
 * ⚠️ L'étage 2 est inatteignable depuis l'écran d'import et il est écrit quand même : une ligne n'y
 * entre que si les cinq étages de lecture rendent NULL, donc sa colonne de produit l'est
 * nécessairement. Il coûte trois lignes, il protège une décision antérieure, et le jour où la cascade
 * de lecture change il est le seul rempart.
 *
 * ⚠️ Écrire le produit fait passer l'étage 2 de la lecture devant l'étage 3 : les autres ventes du
 * même produit, servies jusque-là par le compte de la catégorie, prennent celui du produit. C'est
 * voulu — un compte posé sur **un** produit doit primer un compte posé sur **une famille** de
 * produits, sans quoi poser un compte précis n'aurait aucun effet là où un compte général existe.
 */
Class SaleAccountLib {

	/**
	 * Les classes de compte qu'un article vendu peut porter, et ce que la garde d'écriture accepte.
	 *
	 * ⚠️ Le champ, lui, ne lit plus cette liste : il ouvre sur la classe 7 et laisse retrouver un
	 * compte d'une autre classe par son numéro entier, ce que `classPrefixes` ne sait pas faire. Il
	 * propose donc un peu plus que ce qui est accepté ; le refus est ici, et il est nommé.
	 *
	 * La raison, pour qui voudra élargir : la **classe 7** est le compte normal d'une vente, la
	 * **classe 6** admet la revente, qui est une vente comme une autre. La **classe 4** en est
	 * exclue : en trésorerie un compte de tiers n'a rien à porter sur un article vendu, il n'y a pas
	 * de créance. Elle deviendra légitime en comptabilité d'engagement — **qui fera l'objet d'un
	 * projet dédié**, et c'est là qu'il faudra toucher, ici et nulle part ailleurs.
	 */
	public static function getAccountClasses(): array {

		return [
			(string)\account\AccountSetting::CHARGE_ACCOUNT_CLASS,
			(string)\account\AccountSetting::PRODUCT_ACCOUNT_CLASS,
		];

	}

	/**
	 * Les rangs que ces lignes désignent, relus sur la liste fraîche.
	 *
	 * ⚠️ La même lecture que le champ qui déclenche le geste, jamais une requête à part : un rang
	 * réglé entre-temps par un autre geste ne doit plus rien accepter, et c'est cette lecture qui le
	 * dit. Même motif que `purchase.p.php::doAcceptAccount`.
	 *
	 * ⚠️ L'appariement se fait sur les clés de `cLineCouple`, préfixées de la nature du couple par
	 * `ResumeLib::getCoupleKey()`, et non sur des identifiants nus : une ligne de facture et un
	 * article vendu vivent dans deux bases et peuvent porter le même id.
	 */
	public static function getRows(\Collection $cItemMissing, array $coupleKeys): \Collection {

		return $cItemMissing->find(
			fn($eRow) => array_intersect(array_keys($eRow['cLineCouple']->getArrayCopy()), $coupleKeys) !== []
		);

	}

	/**
	 * Ce que le geste va écrire, sans rien écrire : les cibles, ligne par ligne.
	 *
	 * Sert deux fois — au décompte que le panneau annonce, et à l'écriture elle-même —, et c'est la
	 * raison d'être de la méthode : deux parcours de la même cascade divergeraient.
	 *
	 * @return array{products: array<string, \product\Product>, items: array<int, \selling\Item>,
	 *               lines: array<int, \invoicing\Line>, columns: array<string, string>}
	 */
	public static function getTargets(\Collection $cRow): array {

		$couples = [];

		foreach($cRow as $eRow) {

			foreach($eRow['cLineCouple'] as $eElement) {

				// Les deux natures d'un rang : une ligne de facture électronique porte l'article qu'elle
				// recouvre, quand l'article d'une facture classique est déjà cet article. Le quatrième
				// étage de la cascade a besoin de la ligne, les trois premiers de l'article.
				$couples[] = ($eElement instanceof \invoicing\Line)
					? [$eElement, $eElement->getItem()]
					: [new \invoicing\Line(), $eElement];

			}

		}

		return self::getTargetsByCouples($couples);

	}

	/**
	 * Les cibles d'une correction : celles que le choix précédent vient d'écrire, reprises telles quelles.
	 *
	 * ⚠️ Ni relecture de la liste ni cascade, à l'inverse du premier choix. Le rang réglé est sorti de la
	 * liste, et la cascade relancée sur ses couples n'écrirait plus au même étage : le produit qui vient
	 * de recevoir son compte fait passer ses articles à l'étage 2, et la correction se poserait en
	 * surcharge sur eux en laissant au produit le compte qu'on voulait corriger.
	 *
	 * Les identifiants viennent du POST : getProductsToWrite() et getItemsToWrite() les bornent à la
	 * structure, les lignes vivent dans sa base, et la colonne se limite à celles que
	 * getTargetsByCouples() sait produire.
	 *
	 * @param list<string> $productKeys les clés `<produit>|<colonne>` de getTargets()
	 */
	public static function getTargetsByKeys(array $productKeys, array $itemIds, array $lineIds): array {

		$targets = ['products' => [], 'items' => [], 'lines' => [], 'columns' => []];

		$columns = [\selling\Item::PRIVATE.'AccountNumber', \selling\Item::PRO.'AccountNumber'];

		foreach($productKeys as $key) {

			[$productId, $column] = explode('|', (string)$key, 2) + [1 => NULL];

			if(ctype_digit($productId) === FALSE or in_array($column, $columns, TRUE) === FALSE) {
				continue;
			}

			$targets['products'][$productId.'|'.$column] = new \product\Product(['id' => (int)$productId]);
			$targets['columns'][$productId.'|'.$column] = $column;

		}

		foreach(array_map(intval(...), $itemIds) as $itemId) {
			$targets['items'][$itemId] = new \selling\Item(['id' => $itemId]);
		}

		foreach(array_map(intval(...), $lineIds) as $lineId) {
			$targets['lines'][$lineId] = new \invoicing\Line(['id' => $lineId]);
		}

		return $targets;

	}

	/**
	 * Les cibles d'une liste de couples (ligne de facture, article vendu).
	 *
	 * ⚠️ Le couple et non l'article : l'étage 4 écrit **la ligne** quand il n'y a pas d'article, et
	 * un `selling\Item` vide n'a pas d'identifiant pour le dire. Une entrée par articles seuls ferait
	 * tomber cet étage, qui est celui des factures reçues de l'extérieur, des acomptes et des lignes
	 * dont le BT-126 ne se résout pas.
	 *
	 * Le cahier de caisse passe des couples dont la ligne est vide : il n'a pas de facture derrière
	 * ses articles, donc son quatrième étage ne peut pas se présenter.
	 *
	 * @param list<array{\invoicing\Line, \selling\Item}> $couples
	 */
	public static function getTargetsByCouples(array $couples): array {

		$targets = ['products' => [], 'items' => [], 'lines' => [], 'columns' => []];

		foreach($couples as [$eLine, $eItem]) {

			if($eItem->empty()) {
				$targets['lines'][$eLine['id']] = $eLine;
				continue;
			}

			if($eItem['product']->empty()) {
				$targets['items'][$eItem['id']] = $eItem;
				continue;
			}

			$eProduct = $eItem->getAccountProduct();
			$eProduct->expects(['status']);

			// La colonne que la lecture relira pour ce client, et elle seule : un produit peut
			// recevoir une écriture directe pour les particuliers et une surcharge d'article pour
			// les professionnels, ou l'inverse.
			$column = $eItem['type'].'AccountNumber';

			if(
				$eProduct[$column] !== NULL or
				$eProduct->acceptUpdate() === FALSE
			) {
				$targets['items'][$eItem['id']] = $eItem;
				continue;
			}

			// Indexé par la paire, un même produit pouvant recevoir ses deux colonnes
			$targets['products'][$eProduct['id'].'|'.$column] = $eProduct;
			$targets['columns'][$eProduct['id'].'|'.$column] = $column;

		}

		return $targets;

	}

	/**
	 * Combien de produits distincts la sélection va écrire.
	 *
	 * ⚠️ Le suffixe n'est pas cosmétique : `AccountLib::countProducts()` existe et compte tout autre
	 * chose — les produits du catalogue par numéro de compte, en base. Ici on compte des cibles
	 * d'écriture, comme `getProductsToWrite()` et `getItemsToWrite()` juste en dessous, qui prennent
	 * le même `$targets`.
	 *
	 * ⚠️ Se calcule sur les couples réellement sélectionnés, à chaque ouverture, et jamais sur une
	 * propriété du rang : un même libellé peut recouvrir des articles avec produit et des articles
	 * sans, et rien dans le modèle ne l'empêche.
	 *
	 * ⚠️ `getTargets()` indexe ses produits par la paire (produit, colonne), parce que l'écriture
	 * parcourt les colonnes et qu'un produit peut en recevoir deux. La phrase du panneau dit
	 * « produits » : elle compte donc des produits distincts, pas des colonnes. Compter les clés
	 * annoncerait deux produits là où il n'y en a qu'un.
	 */
	public static function countProductsToWrite(array $targets): int {

		$products = [];

		foreach($targets['products'] as $eProduct) {
			$products[$eProduct['id']] = TRUE;
		}

		return count($products);

	}

	/**
	 * Combien de factures distinctes la sélection couvre.
	 *
	 * Le décompte se calcule ici et non au rendu, comme countProductsToWrite() : c'est une propriété
	 * de la sélection, pas de sa mise en page.
	 *
	 * ⚠️ Les deux natures de facture se comptent ensemble mais ne se confondent pas — d'où la clé
	 * préfixée. Contrairement au nombre de rangs, ce décompte ne se dérive pas de la clé de
	 * groupement : découpés autrement, les mêmes rangs porteraient les mêmes factures.
	 */
	public static function countInvoices(\Collection $cRow): int {

		$invoices = [];

		foreach($cRow as $eRow) {

			foreach($eRow['cInvoice'] as $eInvoice) {
				$invoices[ResumeLib::getReferentKey($eInvoice)] = TRUE;
			}

			foreach($eRow['cInvoicing'] as $eInvoicing) {
				$invoices[ResumeLib::getReferentKey($eInvoicing)] = TRUE;
			}

		}

		return count($invoices);

	}

	public static function getTargetsFromItems(\Collection $cItem): array {

		$couples = [];

		foreach($cItem as $eItem) {
			$couples[] = [new \invoicing\Line(), $eItem];
		}

		return self::getTargetsByCouples($couples);

	}

	/**
	 * Les articles que ces libellés désignent, relus sur la liste fraîche du mois.
	 *
	 * ⚠️ Le geste porte un libellé et non des identifiants, mais sa portée reste celle de l'écran :
	 * les noms sont résolus contre les seuls articles que la génération du mois a déclarés
	 * manquants, jamais contre l'historique de la structure. Un rang en montre un, il en écrit
	 * autant que le mois en bloque, et pas un de plus. C'est aussi ce qui garde l'URL courte : un
	 * mois peut bloquer 3 000 articles pour 38 libellés.
	 */
	public static function getCashItems(\structure\Structure $eStructure, \cash\Register $eRegister, string $from, array $names): \Collection {

		$cItem = new \Collection();

		foreach(ResumeLib::getCash($eStructure, $eRegister, $from, FALSE) as $eCash) {

			foreach($eCash['missing']['cItem'] as $eItem) {

				if(in_array($eItem['name'], $names, TRUE)) {
					$cItem->offsetSet($eItem['id'], $eItem);
				}

			}

		}

		return $cItem;

	}

	/**
	 * Le geste, sur les trois cibles à la fois.
	 *
	 * ⚠️ Un seul `FailWatch` et une seule transaction pour les trois : sans cela un compte refusé par
	 * `Item::accountNumber.check` laisserait le produit écrit et la ligne non écrite, et l'écran
	 * afficherait un mois à moitié réglé sans le dire.
	 *
	 * ⚠️ La transaction traverse deux bases — `product` et `sellingItem` vivent dans la base commune,
	 * `invoicingLine` dans celle de la structure. Elle ne le peut que parce que
	 * `StructureLib::connectDatabase()` les pose sur la même connexion et que `Module::beginTransaction()`
	 * empile par serveur et non par base (`Module.php:1853`). Le jour où une base de structure part
	 * sur un autre serveur, elle se scinde sans erreur. Même fragilité que `invoicing\LineLib`.
	 */
	public static function updateAccounts(\structure\Structure $eStructure, array $targets, ?string $accountNumber, bool $removable = FALSE): void {

		$fw = new \FailWatch();

		// La classe se contrôle au serveur en plus du champ, parce qu'un POST se forge et parce que
		// `invoicing\Line.accountNumber` n'a, lui, aucun contrôle de classe : sans cette garde un
		// `ZZZZ9999` s'écrivait sur les lignes d'un rang avec un message de succès.
		//
		// Les classes permises et leur raison vivent dans getAccountClasses().
		//
		// Le vide ne retire un compte que sur une correction ($removable) : c'est le seul geste qui
		// l'offre, sur les cibles que l'écran vient d'écrire, pour laisser le rang en attente. Ailleurs
		// il se refuse plutôt que de se taire : un envoi sans numéro ne peut venir que d'un POST forgé,
		// et un succès annoncé sur une écriture qui n'a pas lieu est un mensonge. Sur un rang qui attend
		// son compte, effacer le champ n'envoie rien (`preaccounting.js`, délégué `autocompleteSelect`).
		if($accountNumber === NULL or $accountNumber === '') {

			if($removable === FALSE) {
				\Fail::log('preaccounting\Sale::accountNumber.empty');
			}

		} else if(\account\AccountLabelLib::isFromClasses($accountNumber, self::getAccountClasses()) === FALSE) {
			\Fail::log('preaccounting\Sale::accountNumber.class');
		}

		$fw->validate();

		// Relus avec ce que leur Lib attend, et non réutilisés depuis la liste : celle-ci ne charge du
		// produit que ses deux comptes (`ResumeLib::itemPropertiesSelect()`), quand
		// `ProductLib::update()` exige `variantOf`/`variants` et `ItemLib::update()` le profil de la
		// vente pour `acceptWriteAccounting()`. Et c'est une lecture de plus juste avant l'écriture.
		$cProduct = self::getProductsToWrite($eStructure, $targets);
		$cItem = self::getItemsToWrite($eStructure, $targets);
		$cLine = \invoicing\LineLib::getByIds(array_keys($targets['lines']), \invoicing\Line::getSelection() + ['invoicing' => ['profile']]);

		\product\Product::model()->beginTransaction();

		try {

			foreach($targets['columns'] as $key => $column) {

				$productId = (int)mb_substr($key, 0, mb_strpos($key, '|'));

				if($cProduct->offsetExists($productId) === FALSE) {
					continue;
				}

				$eProduct = $cProduct[$productId];

				$eProduct->validate('canUpdateAccounting', 'acceptUpdate', 'acceptUpdateAccounting');
				$eProduct->build([$column], [$column => $accountNumber]);

				\product\ProductLib::update($eProduct, [$column]);

			}

			// ⚠️ Aucun `acceptUpdate` ici, et c'est la porte du dépôt : `Item::acceptWrite()` refuse tout
			// article dont la vente porte une facture — c'est-à-dire **tous** ceux que cet écran
			// atteint —, et `selling/page/item.p.php:230` déclare `validate: []` pour cette raison. Le
			// droit se joue sur la structure, en tête de la route.
			foreach($cItem as $eItem) {

				$eItem->build(['accountNumber'], ['accountNumber' => $accountNumber]);

				\selling\ItemLib::update($eItem, ['accountNumber']);

			}

			foreach($cLine as $eLine) {

				$eLine->validate('canUpdate', 'acceptUpdate', 'acceptUpdateAccountNumber');

				if($accountNumber === NULL or $accountNumber === '') {
					\invoicing\LineLib::removeAccountNumber($eLine);
					continue;
				}

				$eLine->build(['accountNumber'], ['accountNumber' => $accountNumber]);

				\invoicing\LineLib::update($eLine, ['accountNumber']);

			}

			$fw->validate();

		} catch(\Throwable $e) {

			\product\Product::model()->rollBack();

			throw $e;

		}

		\product\Product::model()->commit();

	}

	/** ⚠️ Bornés à la structure : les identifiants viennent du POST, la liste relue ne les garantit
	 *  que par ce qu'elle a servi. */
	private static function getProductsToWrite(\structure\Structure $eStructure, array $targets): \Collection {

		$ids = [];

		foreach(array_keys($targets['columns']) as $key) {
			$ids[] = (int)mb_substr($key, 0, mb_strpos($key, '|'));
		}

		if($ids === []) {
			return new \Collection();
		}

		// La sélection entière, et non les seules colonnes écrites : `acceptWrite()` lit `status`, les
		// contrôles de `build()` lisent la structure et la TVA, et `ProductLib::update()` relit le
		// régime de prix. Une colonne absente y devient un avertissement PHP, donc une réponse qui
		// n'est plus du JSON — mesuré deux fois sur ce lot.
		return \product\Product::model()
			->select(\product\Product::getSelection())
			->whereId('IN', array_unique($ids))
			->whereStructure($eStructure)
			->getCollection(index: 'id');

	}

	private static function getItemsToWrite(\structure\Structure $eStructure, array $targets): \Collection {

		if($targets['items'] === []) {
			return new \Collection();
		}

		// La sélection entière, pour la même raison que les produits : les contrôles de `build()`
		// remontent jusqu'à la vente et à la structure.
		return \selling\Item::model()
			->select(\selling\Item::getSelection())
			->whereId('IN', array_keys($targets['items']))
			->whereStructure($eStructure)
			->getCollection(index: 'id');

	}

}
?>
