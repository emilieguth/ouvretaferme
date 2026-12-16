<?php
namespace amap;

/**
 * La lecture des engagements d'une date, dans ses deux formes (lot A, morceau A1).
 *
 * Ce qui s'y prouve :
 * 1. la lecture des engagés voit l'adhérent déjà servi, que celle des engagements à servir écarte par
 *    son anti-join : c'est la seule différence entre les deux, et c'est pour cela qu'elles coexistent ;
 * 2. les deux prennent les reports de la même façon, la date d'accueil servant la ligne reportée en
 *    plus de la sienne ;
 * 3. les deux écartent les brouillons, par la jointure sur la souscription ;
 * 4. une vente annulée ne remet pas son adhérent dans les engagements à servir : sa ligne
 *    d'engagement est marquée servie (`saleCreatedAt`), et une vente n'est créée qu'une fois.
 *
 * Décor : `SubscriptionFixtureTest`, qui pose la saison tenue, le contrat ouvert qui la couvre et sa
 * formule dans la transaction de chaque méthode.
 *
 * Lancement : dev/test package=amap file=SubscriptionDistribution
 */
class SubscriptionDistributionTest extends SubscriptionFixtureTest {

	public function testTheEngagedReadingSeesServedAndPending(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Adèle'), $eProduct, $ePoint, $cDistribution);

		SaleLib::createByDistribution($eProducer, $eDistribution);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Blandine'), $eProduct, $ePoint, $cDistribution);

		$this->assertEquals(
			2,
			$this->engaged($eProducer, $eDistribution)->count(),
			'la lecture des engagés ne voit pas l\'adhérente déjà servie'
		);

		// Le témoin de l'assertion ci-dessus : la seconde lecture, sur le même décor, n'en voit qu'une.
		// Sans lui, une lecture qui rendrait tout le monde deux fois passerait aussi.
		$this->assertEquals(
			1,
			$this->missing($eProducer, $eDistribution)->count(),
			'la lecture des engagements à servir voit l\'adhérente déjà servie'
		);

	}

	public function testTheEngagedReadingTakesPostponements(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		if($cDistribution->count() < 2) {
			$this->assertFail('la saison n\'a pas assez de distributions pour éprouver un report');
			return;
		}

		$eProducer = $this->producer($eContract);
		$eDistributionAbsent = $this->nth($cDistribution, 0);
		$eDistributionHost = $this->nth($cDistribution, 1);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Adèle'), $eProduct, $ePoint, $cDistribution);

		// Écriture directe de l'absence : sur un contrat qui reporte, le geste exige une date
		// d'accueil (`postponedTo.host`), alors que ce décor a besoin d'une absence sans report pour
		// éprouver ce que les lecteurs en font. Une date décochée à la souscription n'a pas de ligne
		// (R26), d'où l'absence posée après la signature.
		$eSubscriptionDistributionLeft = SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistributionAbsent)
			->get();

		$eSubscriptionDistributionLeft['status'] = SubscriptionDistribution::ABSENT;

		SubscriptionDistributionLib::update($eSubscriptionDistributionLeft, ['status']);

		$this->assertEquals(
			1,
			$this->engaged($eProducer, $eDistributionHost)->count(),
			'la date d\'accueil ne porte pas déjà son propre engagement'
		);

		$eSubscriptionDistributionAbsent = SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistributionAbsent)
			->get();

		// Écriture directe : aucun écran du produit ne pose encore une destination de report, la seule
		// écriture du dépôt sur cette colonne la remet à NULL. `build()` aurait vérifié que la date
		// choisie appartient au contrat, ce qui est le cas ici par construction du décor.
		$eSubscriptionDistributionAbsent['postponedTo'] = $eDistributionHost;

		SubscriptionDistributionLib::update($eSubscriptionDistributionAbsent, ['postponedTo']);

		$this->assertEquals(
			2,
			$this->engaged($eProducer, $eDistributionHost)->count(),
			'la date d\'accueil ne reçoit pas la ligne reportée en plus de la sienne'
		);

		// Le témoin de ce zéro est l'assertion juste au-dessus : la même lecture, sur le même décor et à
		// la même seconde, rend deux sur la date d'accueil.
		$this->assertEquals(
			0,
			$this->engaged($eProducer, $eDistributionAbsent)->count(),
			'la date d\'origine du report reste à servir'
		);

	}

	public function testTheEngagedReadingExcludesDrafts(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		// Souscrite sans être signée : la ligne d'engagement existe dès la création, et c'est bien
		// l'état de la souscription qui doit l'écarter.
		$this->subscribe($eStructureAmap, $eContract, $this->post($eContract, $this->customer($eStructureAmap, 'Adèle'), $eProduct, $ePoint, $cDistribution->getIds()));

		$this->assertEquals(
			0,
			$this->engaged($eProducer, $eDistribution)->count(),
			'un brouillon entre dans les engagés'
		);

		// Le zéro ci-dessus ne dit rien tant que la lecture n'a pas montré qu'elle sait trouver.
		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Blandine'), $eProduct, $ePoint, $cDistribution);

		$this->assertEquals(
			1,
			$this->engaged($eProducer, $eDistribution)->count(),
			'le signé n\'est pas vu, ou le brouillon l\'est aussi'
		);

	}

	public function testACanceledSaleKeepsItsCustomerServed(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Adèle'), $eProduct, $ePoint, $cDistribution);

		SaleLib::createByDistribution($eProducer, $eDistribution);

		$this->assertEquals(
			0,
			$this->missing($eProducer, $eDistribution)->count(),
			'l\'adhérente servie reste à servir'
		);

		// L'annulation se pose sur la vente et non sur sa ligne : aucun `ItemLib` ne pose ce statut, et
		// `SaleLib::update()` le propage aux lignes (`selling/lib/Sale.l.php:1764`). C'est le seul chemin
		// par lequel une ligne annulée existe, donc le seul que le décor a le droit de prendre.
		$eSale = \selling\Sale::model()
			->select(['id', 'preparationStatus'])
			->whereStructure($eProducer['producer'])
			->whereShopDate($eDistribution['shopDate'])
			->get();

		if($eSale->empty()) {
			$this->assertFail('la vente de l\'adhérente est introuvable');
			return;
		}

		$this->updatePreparationStatus($eSale, \selling\Sale::CANCELED);

		$this->assertEquals(
			0,
			$this->missing($eProducer, $eDistribution)->count(),
			'une vente annulée remet son adhérente dans les engagements à servir'
		);

		$this->assertEquals(
			1,
			$this->engaged($eProducer, $eDistribution)->count(),
			'la lecture des engagés perd l\'adhérente quand sa vente est annulée'
		);

	}

}
?>
