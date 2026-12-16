<?php
namespace selling;

/**
 * Les ventes de la ferme école et de la duplication d'une ferme (`structure\SchoolLib`), qui les
 * demande sous `StructureSetting::hasCommercialisationApp()` : la copie ne nomme aucun module des ventes,
 * absent de la version publique.
 * Elles ne se copient pas, elles s'agrègent, et l'agrégat est écrit par le modèle comme le reste de la copie.
 */
class SchoolLib {

	/** Les deux clients de synthèse, au pluriel : ce sont des sommes, pas des personnes. */
	const CUSTOMERS = [
		Customer::PRIVATE => "Ventes aux particuliers",
		Customer::PRO => "Ventes aux professionnels",
	];

	/**
	 * Les ventes livrées, agrégées par semaine ISO, type et produit.
	 *
	 * ⚠️ **L'agrégation ne recopie aucun client, aucune facture, aucun nom de personne** : une fois
	 * regroupé, il n'y a rien à brouiller, donc rien à rater. Quelqu'un sera tenté un jour de
	 * « copier les vraies ventes et anonymiser après » — ce serait refaire le problème que ce choix
	 * supprime.
	 *
	 * ⚠️ **Aucun seuil de clients, et aucune ligne écartée** (décidé le 2026-12-14) : la ferme
	 * école et la duplication rendent le chiffre d'affaires de la source tel quel, sur toutes ses
	 * ventes livrées, sans client compris. Les fermes qui servent de source ont accepté de le
	 * partager. Le seuil de trois clients par ligne qui l'a précédé laissait 169 € sur 6 382 € à
	 * une source dont un seul client particulier porte toutes les ventes de marché.
	 *
	 * Une ligne sans produit se regroupe sur son nom, faute d'autre axe : elle porte 2 573 € sur
	 * 754 886 € dans une autre source, et la laisser dehors faussait le total.
	 *
	 * ⚠️ **Le montant agrégé est `netPriceIncludingVat` et non `price`.** Mesuré : la ferme 7 vend
	 * en HT à des professionnels et en TTC à des particuliers, et pas uniformément — sommer les
	 * deux donnerait un nombre qui n'est ni l'un ni l'autre. Le net TTC est renseigné sur les
	 * 86 042 lignes et se compare quel que soit le régime.
	 *
	 * Le prix unitaire ne se recopie pas : il se déduit du rapport prix / quantité, ce qui donne
	 * la moyenne pondérée de la semaine. Un prix unitaire copié serait celui d'une ligne
	 * arbitraire.
	 *
	 * `$until` borne les ventes livrées, sans borner la production : la dissymétrie est l'exercice
	 * — l'étudiant a l'assolement et pas encore ce qu'il a rapporté. Absente, on copie tout.
	 *
	 */
	public static function aggregate(int $structureSource, int $structureSchool, int $offset, ?string $until): array {

		$mSale = Sale::model();
		$mItem = Item::model();
		$mProduct = \product\Product::model();
		$pdo = $mSale->pdo();

		$customers = self::prepareCustomers($structureSchool);

		// La date agrégée représente une semaine entière, pas un jour : les ventes qu'elle porte
		// sont étalées sur sept jours, et le lundi est le premier d'entre eux. Ce n'est pas un
		// rattachement à un mois, donc la règle du jeudi de \util\DateLib::convertWeeksToMonths()
		// n'a rien à y faire.
		$sql = 'SELECT'
			.' STR_TO_DATE(CONCAT(YEARWEEK(s.deliveredAt, 3), " Monday"), "%X%V %W") AS monday,'
			// Le décalage vise le catalogue de la ferme école : sans lui, chaque ligne agrégée
			// renvoie au produit de la source, donc à ses vrais clients pour qui peut l'ouvrir.
			.' s.type AS type, i.product + '.$offset.' AS product,'
			// ⚠️ `number * packaging` et non `number` seul : `number` compte des colis, pas des
			// kilos. Sur 87 749 lignes de la ferme source, 11 662 portent un colisage, et pour
			// celles-là la quantité nue divise le montant par la taille du colis — un épinard
			// vendu par 4 ressortait à 14,77 €/kg au lieu de 3,69. Le produit fait le même calcul
			// à l'affichage (`selling/ui/Item.u.php`, `number * packaging`), l'agrégat le fait
			// une fois pour toutes et n'écrit pas de colisage : une somme de colis de tailles
			// différentes n'en a plus.
			.' SUM(i.number * COALESCE(i.packaging, 1)) AS number,'
			.' ROUND(SUM(i.netPriceIncludingVat), 2) AS price,'
			// ⚠️ L'unité se décale comme le produit quand elle est propre à la source : chaque ferme
			// porte sa copie des unités du référentiel (`UnitLib::duplicateForStructure()`), et
			// recopiée telle quelle, la ligne pointerait l'unité de la source. Mesuré le 15/09/2026 :
			// 2 228 lignes d'une école pointaient les unités de sa source.
			.' MAX(i.name) AS name, MAX(IF(u.id IS NULL, i.unit, i.unit + '.$offset.')) AS unit,'
			// ⚠️ L'axe d'agrégation des statistiques, que `ItemLib::prepareCreate()` pose sur toute
			// ligne écrite par le produit : le principal quand la ligne est une variante, la ligne
			// elle-même sinon. L'écriture est ici directe, elle doit donc le poser elle-même —
			// `selling/test/AnalyzeFamily.t.php` refuse toute ligne qui ne le porte pas, l'onglet
			// « Par produit » groupant dessus et laissant sortir de l'écran celles qui l'ignorent.
			// Décalé comme le produit : `variantOf` pointe une ligne de la source, que la copie
			// décale du même offset (`structure\SchoolLib::getColumns()`).
			.' MAX(COALESCE(p.variantOf, p.id)) + '.$offset.' AS productVariantOf'
			.' FROM '.\structure\SchoolLib::getTable($mSale, $structureSource).' s'
			.' INNER JOIN '.\structure\SchoolLib::getTable($mItem, $structureSource).' i ON i.sale = s.id'
			.' LEFT JOIN '.\structure\SchoolLib::getTable($mProduct, $structureSource).' p ON p.id = i.product'
			.' LEFT JOIN '.\structure\SchoolLib::getTable(\product\Unit::model(), $structureSource).' u ON u.id = i.unit AND u.structure = '.$structureSource
			.' WHERE s.structure = '.$structureSource
			.' AND s.preparationStatus = '.$pdo->quote(Sale::DELIVERED)
			.($until === NULL ? '' : ' AND s.deliveredAt <= '.$pdo->quote($until))
			.' GROUP BY monday, s.type, i.product, IF(i.product IS NULL, i.name, NULL)'
			.' ORDER BY monday, s.type';

		$sales = [];

		foreach($pdo->select($sql) as $row) {
			$sales[$row['monday'].'|'.$row['type']][] = $row;
		}

		return self::writeAggregated($sales, $customers, $structureSchool);

	}

	/**
	 * Les deux clients de synthèse, créés une fois et réemployés à chaque rejeu.
	 *
	 * Leur nom est au pluriel des deux côtés : ce ne sont pas des personnes dont on aurait effacé
	 * le nom, ce sont des sommes, et le nom doit le dire.
	 */
	private static function prepareCustomers(int $structureSchool): array {

		$mCustomer = Customer::model();
		$customers = [];

		// ⚠️ **Deux colonnes et non une** : `document` est le compteur, `number` est ce que l'écran
		// affiche — « C3 », le préfixe venant de `SellingSetting::CUSTOMER`. Posé le premier seul,
		// la colonne « Numéro » de l'écran Clients restait deux pastilles vides : elle lit
		// `number`. `CustomerLib::create()` écrit les deux, ce script écrit par le modèle et doit
		// donc les écrire aussi — mais par `calculateNumber()`, pour que le préfixe ne se retape
		// pas ici.
		//
		// Le compteur repart de l'existant plutôt que de 1, pour qu'un client ajouté à la main
		// entre-temps ne se retrouve pas avec le même numéro.
		$document = (int)$mCustomer->select(['document'])->whereStructure($structureSchool)->sort(['document' => SORT_DESC])->getValue('document');

		foreach(self::CUSTOMERS as $type => $name) {

			$eCustomer = $mCustomer->select(['id'])->whereStructure($structureSchool)->whereType($type)->whereName($name)->get();

			if($eCustomer->empty()) {

				$document++;

				$eCustomer = new Customer([
					'document' => $document,
					'name' => $name,
					'structure' => new \structure\Structure(['id' => $structureSchool]),
					'type' => $type,
					'destination' => Customer::COLLECTIVE,
					'invoiceCountry' => new \user\Country(['id' => 75]),
					'deliveryCountry' => new \user\Country(['id' => 75]),
					'createdAt' => new \Sql('NOW()'),
				]);

				$eCustomer['number'] = $eCustomer->calculateNumber();

				$mCustomer->insert($eCustomer);

			}

			$customers[$type] = $eCustomer['id'];

		}

		// ⚠️ Le compteur de la configuration des ventes suit, sinon le premier client créé à la
		// main reprendrait un numéro déjà porté. Posé d'un coup et non par
		// `getNextDocumentCustomers()`, qui incrémente d'une unité.
		self::placeDocument($structureSchool, 'documentCustomers', $document);

		return $customers;

	}

	/**
	 * Écrit les ventes agrégées et leurs lignes.
	 *
	 * Une vente agrégée n'est pas une transaction : ni paiement, ni numéro de document, ni remise,
	 * ni état de règlement. Lui donner un numéro de facture la ferait passer pour une pièce.
	 */
	private static function writeAggregated(array $sales, array $customers, int $structureSchool): array {

		$mSale = Sale::model();
		$mItem = Item::model();

		$written = ['ventes' => 0, 'lignes' => 0];

		// Le numéro suit la date de livraison : c'est ce qu'un numéro de vente dit dans le produit,
		// et une liste où il décroît au fil du temps se lit comme une liste cassée. Le tri se fait
		// ici parce que l'agrégation groupe par (type, semaine) et rend ses groupes dans l'ordre
		// où elle les a rencontrés, qui n'est celui d'aucune lecture.
		usort($sales, fn(array $sale1, array $sale2) => [$sale1[0]['monday'], $sale1[0]['type']] <=> [$sale2[0]['monday'], $sale2[0]['type']]);

		$document = 0;

		foreach($sales as $sale) {

			$type = $sale[0]['type'];
			$monday = $sale[0]['monday'];

			$price = 0;
			$items = 0;

			foreach($sale as $line) {
				$price += (float)$line['price'];
				$items++;
			}

			$document++;

			$eSale = new Sale([
				'structure' => new \structure\Structure(['id' => $structureSchool]),
				'document' => $document,
				'customer' => new Customer(['id' => $customers[$type]]),
				'type' => $type,
				'preparationStatus' => Sale::DELIVERED,
				'deliveredAt' => $monday,
				'items' => $items,
				// Le net TTC est la base commune ; l'agrégat ne porte pas de TVA propre, il n'est
				// pas une pièce comptable.
				'taxes' => Sale::INCLUDING,
				'hasVat' => FALSE,
				'vat' => 0,
				'vatByRate' => [],
				'priceIncludingVat' => round($price, 2),
				'priceExcludingVat' => round($price, 2),
				'statusAt' => new \Sql('NOW()'),
				'createdAt' => new \Sql('NOW()'),
			]);

			$mSale->insert($eSale);

			// Une requête par vente et non par ligne : une ferme ancienne rend dix fois plus de
			// lignes que de ventes, et la duplication les écrit pendant un geste.
			$cItem = new \Collection();

			foreach($sale as $line) {

				$number = (float)$line['number'];

				$cItem[] = new Item([
					'sale' => $eSale,
					'structure' => new \structure\Structure(['id' => $structureSchool]),
					'customer' => new Customer(['id' => $customers[$type]]),
					'type' => $type,
					'status' => Sale::DELIVERED,
					'deliveredAt' => $monday,
					'name' => $line['name'],
					// Une ligne sans produit n'a pas d'axe, comme celle que `ItemLib::getProductVariantOf()` écrit.
					'product' => $line['product'] === NULL ? new \product\Product() : new \product\Product(['id' => $line['product']]),
					'productVariantOf' => $line['productVariantOf'] === NULL ? new \product\Product() : new \product\Product(['id' => $line['productVariantOf']]),
					'unit' => $line['unit'] === NULL ? NULL : new \product\Unit(['id' => $line['unit']]),
					'number' => $number,
					'price' => round((float)$line['price'], 2),
					// ⚠️ Les deux prix nets sont ce que lisent les statistiques, et non `price` :
					// `AnalyzeLib::filterItemStats()` écarte toute ligne dont
					// `netPriceExcludingVat` est NULL (`selling/lib/Analyze.l.php:613`). Sans eux,
					// l'écran des ventes affichait bien ses montants — ils viennent de
					// `sellingSale` — et l'analyse par culture restait vide en annonçant
					// « aucune vente sur des cultures en production », ce qui accusait la donnée
					// alors qu'il manquait deux colonnes.
					//
					// Les deux portent la même valeur parce que l'agrégat est en net TTC sans
					// TVA propre (`hasVat = FALSE`) : il n'est pas une pièce comptable.
					'netPriceIncludingVat' => round((float)$line['price'], 2),
					'netPriceExcludingVat' => round((float)$line['price'], 2),
					// Déduit du montant et de la quantité, et non recopié : le rapport donne la
					// moyenne pondérée de la semaine, là où un prix unitaire copié serait celui
					// d'une ligne arbitraire. Arrondi comme un prix, à deux décimales : le montant
					// reste la valeur exacte, le prix unitaire est ce qu'on en lit.
					'unitPrice' => ($number > 0) ? round((float)$line['price'] / $number, 2) : 0,
					'organic' => Item::NO,
					'qualities' => new \Set([]),
					'createdAt' => new \Sql('NOW()'),
				]);

				$written['lignes']++;

			}

			$mItem->insert($cItem);

			$written['ventes']++;

		}

		// ⚠️ Le compteur de la configuration suit, sinon la première vente créée à la main dans
		// cette ferme reprendrait le numéro 1, déjà porté par une vente agrégée : le numéro de
		// document est le seul identifiant que l'utilisateur voit, et deux ventes qui le partagent
		// ne se distinguent plus nulle part. Posé d'un coup et non par
		// `getNextDocumentSales()`, qui incrémente d'une unité.
		self::placeDocument($structureSchool, 'documentSales', $document);

		return $written;

	}

	/**
	 * Le compteur de documents de la configuration des ventes, placé d'un coup au-dessus de ce que
	 * la copie a écrit.
	 */
	private static function placeDocument(int $structure, string $property, int $document): void {

		if(in_array($property, ConfigurationLib::getPropertiesCounter()) === FALSE) {
			throw new \Exception('Property \''.$property.'\' is not a document counter');
		}

		ConfigurationLib::updateProperty(new \structure\Structure(['id' => $structure]), $property, $document);

	}

	/**
	 * Efface les ventes de la ferme école.
	 *
	 * La vente n'est pas copiée mais **fabriquée**, donc elle n'est dans aucun catalogue —
	 * et sans balayage explicite elle s'accumulerait à chaque rejeu. Les lignes avant les
	 * ventes, les clients en dernier : rien ne doit rester qui pointe ce qui vient de partir.
	 */
	public static function clear(int $structureSchool): int {

		$deleted = 0;

		foreach([Item::model(), Sale::model(), Customer::model()] as $m) {
			$deleted += $m->whereStructure($structureSchool)->delete();
		}

		return $deleted;

	}

	/** La dernière livraison de la ferme école quand elle s'arrête avant celle de sa source, NULL sinon. */
	public static function getSalesUntil(int $structureSchool, int $structureSource): ?string {

		$mSale = Sale::model();

		$last = fn(int $structure) => $mSale
			->select(['last' => new \Sql('MAX(deliveredAt)', 'string')])
			->whereStructure($structure)
			->wherePreparationStatus(Sale::DELIVERED)
			->get()['last'];

		$school = $last($structureSchool);
		$source = $last($structureSource);

		if($school === NULL or $source === NULL) {
			return NULL;
		}

		return ($school < $source) ? $school : NULL;

	}

	/**
	 * ⚠️ Les ventes d'une ferme à dupliquer se comptent comme `aggregate()` les écrira : une par
	 * semaine ISO et par type, sur les ventes livrées qui ont au moins une ligne. Compter
	 * les ventes livrées annoncerait 15 375 ventes là où la ferme en recevra 426.
	 */
	public static function getDuplicateCounts(\structure\Structure $eStructure): array {

		$monday = 'STR_TO_DATE(CONCAT(YEARWEEK(m1.deliveredAt, 3), " Monday"), "%X%V %W")';

		$eSale = Sale::model()
			->select([
				'count' => new \Sql('COUNT(DISTINCT '.$monday.', m1.type)', 'int'),
				'first' => new \Sql('YEAR(MIN('.$monday.'))', 'int'),
				'last' => new \Sql('YEAR(MAX('.$monday.'))', 'int'),
				'types' => new \Sql('COALESCE(GROUP_CONCAT(DISTINCT m1.type ORDER BY m1.type), "")', 'string'),
			])
			->join(Item::model(), 'm2.sale = m1.id')
			->where('m1.structure', $eStructure)
			->where('m1.preparationStatus', Sale::DELIVERED)
			->get();

		$customers = [];

		foreach(self::CUSTOMERS as $type => $name) {

			if(in_array($type, explode(',', $eSale['types']), TRUE)) {
				$customers[] = $name;
			}

		}

		return [
			'sales' => $eSale['count'],
			'salesFirst' => $eSale['first'],
			'salesLast' => $eSale['last'],
			'customers' => $customers,
		];

	}

}
?>
