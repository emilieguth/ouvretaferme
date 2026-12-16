<?php
namespace selling;

/**
 * La tête de la liste des ventes (`HeaderUi::getSales()`), seul chemin vers ses trois vues.
 *
 * Les onglets « Ventes », « Professionnels », « Particuliers » répétaient sous la tête le menu de
 * ses pages voisines, et ils ont été retirés (« vire les onglets comme on a remis dans le menu en
 * haut », revue de B3 L8, R3). Sans eux, le titre « Ventes » ne disait plus quelle vue est ouverte :
 * en Professionnels et en Particuliers, la pastille de la vue se pose à côté du titre, la vue Ventes
 * n'en porte pas (tranché sous mandat le 2026-10-05).
 *
 * La tête se rend sur la structure F1 du décor (`FixtureLib`), dont elle lit les fonctionnalités. Seul le cas
 * des jours de vente écrit, dans la transaction de la méthode.
 *
 * Lancement : dev/test package=selling file=SalesHeaderView
 */
class SalesHeaderViewTest extends \dev\TransactionTest {

	const STRUCTURE = \structure\FixtureLib::F1;

	private \structure\Structure $eStructure;

	protected function getTransactionModel(): \ModuleModel {
		return new SaleModel();
	}

	public function init() {

		$this->eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(self::STRUCTURE)
			->get();

		// Les droits de la tête et du « + » se lisent sur la structure connectée, comme sous une page de la structure.
		\structure\Structure::setConnected($this->eStructure);

	}

	/** Ce que la tête pose après le bloc du titre et de son menu, dans la même boîte : la marque d'état. */
	private function getState(string $view): string {

		$document = new \DOMDocument();
		$document->loadHTML('<?xml encoding="utf-8"?>'.HeaderUi::getSales($this->eStructure, $view), LIBXML_NOERROR);

		$title = new \DOMXPath($document)->query('//div[@class="util-page-header-title"]')->item(0);

		$state = '';

		for($node = $title->nextSibling; $node !== NULL; $node = $node->nextSibling) {
			$state .= $document->saveHTML($node);
		}

		return $state;

	}

	public function testProfessionalViewWearsItsBadge(): void {

		$state = $this->getState(\structure\Member::SALE_PRO);

		$this->assertTrue(str_contains($state, 'badge'), 'la vue Professionnels se lit à côté du titre : '.$state);

	}

	public function testPrivateViewWearsItsBadge(): void {

		$state = $this->getState(\structure\Member::SALE_PRIVATE);

		$this->assertTrue(str_contains($state, 'badge'), 'la vue Particuliers se lit à côté du titre : '.$state);

	}

	public function testSaleViewWearsNoBadge(): void {

		$state = $this->getState(\structure\Member::SALE);

		$this->assertFalse(str_contains($state, 'badge'), 'la vue Ventes n\'a pas de pastille : '.$state);

	}

	public function testTitleStaysSales(): void {

		$titles = [];

		foreach([\structure\Member::SALE, \structure\Member::SALE_PRO, \structure\Member::SALE_PRIVATE] as $view) {

			preg_match('/<h1[^>]*>(.*?)<\/h1>/s', HeaderUi::getSales($this->eStructure, $view), $match);

			$titles[$view] = $match[1];

		}

		$this->assertEquals(1, count(array_unique($titles)), 'le titre reste celui de la vue Ventes dans les trois vues');

	}

	/**
	 * Le bouton d'import reste dans la tête là où le « + » propose aussi la vente (décidé le 2026-11-14) : la tête se
	 * rend pour l'administratrice de F1, dont le « + » propose la vente. L'adresse du dépôt est l'accès à l'import.
	 */
	public function testImportStaysBesideTheEntryPlus(): void {

		$eUserBefore = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\UserLib::getByEmail(\structure\FixtureLib::AUTHOR));

		try {

			$this->assertTrue(array_key_exists('sale', \entry\EntryLib::getAllowed($this->eStructure)), 'le « + » de l\'administratrice de F1 propose la vente');
			$this->assertTrue(str_contains(HeaderUi::getSales($this->eStructure, \structure\Member::SALE), '/external/document:create'), 'la tête des ventes garde l\'import à côté du « + »');

		} finally {
			\user\ConnectionLib::setOnline($eUserBefore);
		}

	}

	public function testNextSalesAreKeyFigures(): void {

		$nextSales = [
			['deliveredAt' => '2026-09-22', 'turnover' => 522.0, 'past' => FALSE],
			['deliveredAt' => '2026-10-13', 'turnover' => 0.0, 'past' => FALSE],
		];

		$h = new SaleUi()->getNextSales($this->eStructure, NULL, $nextSales);

		foreach($nextSales as ['deliveredAt' => $date]) {
			$this->assertTrue(str_contains($h, attr('href', '/selling/item:summary?structure='.$this->eStructure['id'].'&date='.$date)), 'la tuile mène à la préparation du '.$date);
		}

		$this->assertFalse(str_contains($h, \util\TextUi::money(0, precision: 0)), 'un jour sans chiffre d\'affaires n\'affiche pas de montant nul');

		$this->assertEquals('', new SaleUi()->getNextSales($this->eStructure, NULL, []), 'rien sans jour de vente');

	}

	/**
	 * Un jour de vente du décor, livré à la date dite.
	 *
	 * `build()` refuserait une date de livraison passée, qui est précisément le cas éprouvé ; le client
	 * et la vente ne portent que ce que `getNextByStructure()` lit, et aucune valeur de formulaire.
	 */
	private function createSale(Customer $eCustomer, string $deliveredAt): void {

		$eSale = new Sale([
			'structure' => $this->eStructure,
			'customer' => $eCustomer,
			'profile' => Sale::SALE,
			'type' => Sale::PRIVATE,
			'taxes' => Sale::EXCLUDING,
			'hasVat' => FALSE,
			'items' => 1,
			'preparationStatus' => Sale::DELIVERED,
			'priceExcludingVat' => 10.00,
			'priceIncludingVat' => 10.00,
			'deliveredAt' => $deliveredAt
		]);

		Sale::model()->insert($eSale);

	}

	public function testNextByStructureMarksPastDays(): void {

		$this->setClock('2026-10-14 12:00:00');

		// `build()` demanderait un nom saisi et un pays de facturation : le client ne sert qu'à porter les ventes.
		$eCustomer = new Customer([
			'structure' => $this->eStructure,
			'type' => Customer::PRIVATE,
			'name' => 'Ai tête des ventes',
			'firstName' => 'Ai',
			'lastName' => 'Ventes',
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR')
		]);

		Customer::model()->insert($eCustomer);

		foreach(['2026-10-12', '2026-10-14', '2026-10-16'] as $deliveredAt) {
			$this->createSale($eCustomer, $deliveredAt);
		}

		$past = [];

		foreach(SaleLib::getNextByStructure($this->eStructure) as $eSale) {
			$past[$eSale['deliveredAt']] = $eSale['past'];
		}

		$this->assertEquals(['2026-10-14' => FALSE, '2026-10-16' => FALSE, '2026-10-12' => TRUE], $past, 'le jour même et ceux qui viennent sont à venir, celui qui complète la rangée est passé');

	}

}
?>
