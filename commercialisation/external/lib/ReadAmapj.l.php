<?php
namespace external;

/**
 * La lecture d'une feuille de distribution d'AmapJ, déposée en .xls : le producteur la télécharge dans
 * AmapJ pour une date de distribution, ou la reçoit chaque semaine par e-mail. Elle se lit cellule par
 * cellule, sans partir à la lecture (`ReaderLib`), comme le Factur-X d'une facture (`ReadFacturxLib`).
 *
 * La feuille porte, de haut en bas :
 * - en A1, « <nom de l'AMAP> - Feuille de distribution producteur du <date en lettres> » ;
 * - à la sixième ligne, « Nom », « Prénom », « Montant total », puis la date de distribution au-dessus
 *   des colonnes de produit ;
 * - sous chaque colonne de produit, son nom, son prix et sa description ;
 * - la ligne « Cumul », le montant et la quantité de chaque produit pour toute l'AMAP ;
 * - une ligne par adhérent, son montant et sa quantité de chaque produit, vide quand il ne prend rien.
 *
 * Deux contrôles tiennent la feuille avant qu'elle s'importe : le montant de chaque adhérent est la
 * somme de ses quantités par leur prix, et la ligne « Cumul » est la somme des adhérents. Une feuille
 * retouchée à la main qui ne tombe plus juste ne s'importe pas.
 */
class ReadAmapjLib {

	const SOFTWARE = 'AmapJ';

	const TITLE = '/^(.+) - Feuille de distribution producteur du .+$/u';
	const COLUMNS = ['Nom', 'Prénom', 'Montant total'];
	const CUMUL = 'Cumul';

	// Les lignes de la feuille, comptées depuis 0
	const ROW_TITLE = 0;
	const ROW_HEADER = 5;
	const ROW_PRODUCT = 6;
	const ROW_PRICE = 7;

	// La première colonne de produit
	const COLUMN_FIRST = 3;

	// Les colonnes d'une feuille Excel 97, au plus 256 : une feuille forgée en déclare jusqu'à 65 536, autant de lignes à écrire au document
	const PRODUCTS_MAX = 256;

	// Les quantités qu'une feuille peut porter, produits par adhérents : une distribution réelle en porte quelques milliers, et une feuille forgée de quelques Ko en demanderait des millions, chacune gardée en mémoire
	const QUANTITIES_MAX = 200000;

	// Les adhérents qu'une feuille peut porter, chacun une vente créée dans la requête de l'import : une AMAP en compte quelques dizaines, rarement plus de deux cents. Mesuré en dev le 2026-11-23, 300 adhérents à 5 articles s'importent en 5 s, 500 en 9 s, et 1 000 dépassent les 30 s d'une requête web
	const MEMBERS_MAX = 300;

	// Les articles des adhérents, chacun une ligne écrite à la lecture et une ligne de vente à l'import : 5 par adhérent au plafond mesuré ci-dessus, quand une feuille forgée en demanderait un par produit pour chacun
	const MEMBERS_ARTICLES_MAX = 1500;

	// L'écart d'arrondi toléré entre deux montants, sous le centime
	const TOLERANCE = 0.005;

	/**
	 * Le relevé de la feuille, dans la forme de celui de la lecture (`ReaderLib`) : une commande de
	 * l'AMAP, client de la vente, dont chaque produit est une ligne, à la quantité et au montant de la
	 * ligne « Cumul ». La clé `adherents` porte en plus la commande de chaque adhérent qui prend au moins
	 * un produit, son nom, son prénom, son montant et ses articles. Une feuille refusée rend la cause de son refus
	 * (`getSheet()`).
	 */
	public static function read(string $content): array|string {

		$sheet = self::getSheet($content);

		if(is_string($sheet)) {
			return $sheet;
		}

		return [
			'type' => 'commande',
			'conversation' => FALSE,
			'depot_vente' => FALSE,
			// Les montants sont ceux que les adhérents ont souscrits, la vente les reprend (`Document::DOCUMENT`)
			'releve_ventes' => TRUE,
			'nature' => 'vente',
			'balance' => NULL,
			'rapport' => NULL,
			'numero' => NULL,
			'logiciel' => self::SOFTWARE,
			'date_document' => NULL,
			'date_livraison' => $sheet['date'],
			'date_phrase' => NULL,
			'date_echeance' => NULL,
			// La feuille n'imprime aucune TVA : les prix sont ceux que paient les adhérents
			'base' => 'ttc',
			'total' => $sheet['amount'],
			'tva' => NULL,
			'tva_par_taux' => [],
			'especes' => NULL,
			'hors_especes' => NULL,
			'tickets' => NULL,
			'tickets_vendeurs' => [],
			'commission' => NULL,
			'acquittee' => NULL,
			'cloture' => NULL,
			'emetteur' => NULL,
			'client' => [
				'nom' => $sheet['amap'],
				'siren' => NULL,
				'tva' => NULL,
				'adresse' => NULL,
				'code_postal' => NULL,
				'ville' => NULL,
				'email' => NULL,
			],
			'articles' => self::getArticles($sheet['products'], array_map(fn(array $product) => $product['quantity'], $sheet['products'])),
			// Hors du format de la lecture : la vente de chaque adhérent servi ce jour-là, pour l'import par adhérent
			'adherents' => array_values(array_filter(array_map(fn(array $member) => [
				'nom' => trim($member['firstName'].' '.$member['lastName']),
				'prenom' => $member['firstName'],
				'nom_famille' => $member['lastName'],
				'total' => $member['amount'],
				'articles' => self::getArticles($sheet['products'], $member['quantities']),
			], $sheet['members']), fn(array $member) => $member['articles'] !== [])),
		];

	}

	// Un article du relevé par produit pris, à sa quantité et à son prix de la feuille
	private static function getArticles(array $products, array $quantities): array {

		$articles = [];

		foreach($products as $column => $product) {

			$quantity = $quantities[$column];

			if($quantity <= 0.0) {
				continue;
			}

			$articles[] = [
				'numero' => '',
				'libelle' => $product['name'],
				'quantite' => $quantity,
				'unite' => NULL,
				'pieces' => NULL,
				'poids' => NULL,
				'passages' => NULL,
				'montant' => round($quantity * $product['price'], 2),
				'montant_ht' => NULL,
				'tva' => NULL,
				'taux' => NULL,
				'conditionnement' => NULL,
				'contenu' => NULL,
				'photo' => NULL,
			];

		}

		return $articles;

	}

	/**
	 * La feuille lue : le nom de l'AMAP, la date de distribution, le montant de la ligne « Cumul », les
	 * produits (nom, prix, quantité de la ligne « Cumul ») rangés par colonne, et les adhérents (nom,
	 * prénom, montant, quantité par colonne de produit). Rend `Document::SHEET` pour un fichier qui n'est
	 * pas une feuille de distribution d'AmapJ, `Document::SHEET_GAP` pour une feuille dont les totaux ne
	 * tombent pas juste, et `Document::SHEETS` pour un classeur qui porte plusieurs dates de distribution,
	 * en plusieurs onglets ou en plusieurs colonnes.
	 *
	 * @return array{amap: string, date: string, amount: float, products: array<int, array{name: string, price: float, quantity: float}>, members: list<array{lastName: string, firstName: string, amount: float, quantities: array<int, float>}>}|string
	 */
	public static function getSheet(string $content): array|string {

		$workbook = \util\XlsLib::read($content);

		if($workbook === NULL or $workbook === []) {
			return Document::SHEET;
		}

		// AmapJ écrit la feuille d'un contrat entier en un onglet par date, plus un récapitulatif dont la place n'est pas connue
		if(count($workbook) > 1) {

			foreach($workbook as $rows) {

				if(self::getAmap($rows) !== NULL) {
					return Document::SHEETS;
				}

			}

			return Document::SHEET;

		}

		$rows = first($workbook);

		$amap = self::getAmap($rows);

		if($amap === NULL) {
			return Document::SHEET;
		}

		$products = [];
		$dates = [];

		foreach($rows[self::ROW_PRODUCT] ?? [] as $column => $name) {

			$name = self::getString($name);

			if($column < self::COLUMN_FIRST or $name === NULL) {
				continue;
			}

			$price = $rows[self::ROW_PRICE][$column] ?? NULL;

			if(is_float($price) === FALSE or $price < 0.0) {
				return Document::SHEET;
			}

			$products[$column] = [
				'name' => $name,
				'price' => $price,
				'quantity' => 0.0,
			];

		}

		foreach($rows[self::ROW_HEADER] as $column => $date) {

			if($column < self::COLUMN_FIRST or self::getString($date) === NULL) {
				continue;
			}

			$date = self::getDate($date);

			if($date === NULL) {
				return Document::SHEET;
			}

			$dates[$date] = TRUE;

		}

		if($products === [] or $dates === [] or count($products) > self::PRODUCTS_MAX) {
			return Document::SHEET;
		}

		if(count($dates) > 1) {
			return Document::SHEETS;
		}

		$cumul = self::getCumul($rows);

		if($cumul === NULL) {
			return Document::SHEET;
		}

		$below = count(array_filter(array_keys($rows), fn(int $row) => $row > $cumul));

		if(count($products) * $below > self::QUANTITIES_MAX) {
			return Document::SHEET;
		}

		$members = [];

		foreach($rows as $row => $cells) {

			if($row <= $cumul) {
				continue;
			}

			$member = self::getMember($cells, $products);

			if(is_string($member)) {
				return $member;
			}

			if($member !== NULL) {
				$members[] = $member;
			}

		}

		if(
			count($members) > self::MEMBERS_MAX or
			array_sum(array_map(fn(array $member) => count(array_filter($member['quantities'], fn(float $quantity) => $quantity > 0.0)), $members)) > self::MEMBERS_ARTICLES_MAX
		) {
			return Document::SHEET;
		}

		$total = self::getNumber($rows[$cumul][2] ?? NULL);

		if(
			$total === NULL or
			self::isEqual($total, array_sum(array_column($members, 'amount'))) === FALSE
		) {
			return ($total === NULL) ? Document::SHEET : Document::SHEET_GAP;
		}

		foreach($products as $column => $product) {

			$quantity = self::getNumber($rows[$cumul][$column] ?? 0.0);

			if($quantity === NULL) {
				return Document::SHEET;
			}

			if(self::isEqual($quantity, array_sum(array_map(fn(array $member) => $member['quantities'][$column], $members))) === FALSE) {
				return Document::SHEET_GAP;
			}

			$products[$column]['quantity'] = $quantity;

		}

		return [
			'amap' => $amap,
			'date' => array_key_first($dates),
			'amount' => $total,
			'products' => $products,
			'members' => $members,
		];

	}

	// Le nom de l'AMAP, que la feuille porte en A1 avant son titre, et les trois colonnes de son en-tête
	private static function getAmap(array $rows): ?string {

		$title = self::getString($rows[self::ROW_TITLE][0] ?? NULL);

		if($title === NULL or preg_match(self::TITLE, $title, $match) !== 1) {
			return NULL;
		}

		foreach(self::COLUMNS as $column => $label) {
			if(self::getString($rows[self::ROW_HEADER][$column] ?? NULL) !== $label) {
				return NULL;
			}
		}

		return mb_substr(trim($match[1]), 0, 255);

	}

	// La ligne « Cumul », la première qui le dit en colonne A sous les produits
	private static function getCumul(array $rows): ?int {

		foreach($rows as $row => $cells) {
			if($row > self::ROW_PRICE and self::getString($cells[0] ?? NULL) === self::CUMUL) {
				return $row;
			}
		}

		return NULL;

	}

	/**
	 * Un adhérent, sa ligne sous « Cumul » : NULL pour une ligne vide, `Document::SHEET` pour un montant ou
	 * une quantité qui n'est pas un nombre, `Document::SHEET_GAP` quand son montant n'est pas la somme de ses
	 * quantités par leur prix. Une quantité vide vaut zéro, comme AmapJ l'écrit
	 * pour un produit que l'adhérent ne prend pas ce jour-là.
	 */
	private static function getMember(array $cells, array $products): array|string|null {

		$lastName = self::getString($cells[0] ?? NULL);
		$firstName = self::getString($cells[1] ?? NULL);

		if($lastName === NULL and $firstName === NULL) {
			return NULL;
		}

		$amount = self::getNumber($cells[2] ?? 0.0);

		if($amount === NULL) {
			return Document::SHEET;
		}

		$quantities = [];
		$expected = 0.0;

		foreach($products as $column => $product) {

			$quantity = self::getNumber($cells[$column] ?? 0.0);

			if($quantity === NULL or $quantity < 0.0) {
				return Document::SHEET;
			}

			$quantities[$column] = $quantity;
			$expected += $quantity * $product['price'];

		}

		if(self::isEqual($amount, $expected) === FALSE) {
			return Document::SHEET_GAP;
		}

		return [
			'lastName' => $lastName ?? '',
			'firstName' => $firstName ?? '',
			'amount' => $amount,
			'quantities' => $quantities,
		];

	}

	private static function getString(mixed $value): ?string {

		if(is_string($value) === FALSE) {
			return NULL;
		}

		$value = trim($value);

		return ($value === '') ? NULL : $value;

	}

	// Un nombre, ou une cellule vide, qui vaut zéro ; NULL pour un texte
	private static function getNumber(mixed $value): ?float {

		if(is_float($value)) {
			return $value;
		}

		return (self::getString($value) === NULL) ? 0.0 : NULL;

	}

	// La date de distribution, qu'AmapJ écrit en texte, « 24/11/2026 »
	private static function getDate(mixed $value): ?string {

		if(
			is_string($value) === FALSE or
			preg_match('/^([0-9]{2})\/([0-9]{2})\/([0-9]{4})$/', trim($value), $match) !== 1 or
			checkdate((int)$match[2], (int)$match[1], (int)$match[3]) === FALSE
		) {
			return NULL;
		}

		return $match[3].'-'.$match[2].'-'.$match[1];

	}

	private static function isEqual(float $first, float $second): bool {
		return abs($first - $second) < self::TOLERANCE;
	}

}
?>
