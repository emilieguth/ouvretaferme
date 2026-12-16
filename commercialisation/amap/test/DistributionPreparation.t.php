<?php
namespace amap;

/**
 * Ce que le producteur a à préparer sur la date qu'il tient (AmapJ, lot J2) : un total par produit,
 * que le pli et le titre de chaque groupe du tableau affichent.
 *
 * Ce qui s'y prouve :
 * 1. deux souscriptions au même produit s'additionnent, quantités comprises, et chaque produit
 *    garde le sien ;
 * 2. une date déclarée absente ne compte pas, et le panier reporté compte sur sa date d'accueil, en
 *    plus de celui qui y était déjà engagé ;
 * 3. une commande par date sans ligne sur la date n'y forme pas de groupe, et la date
 *    où la commande est posée la compte ;
 * 4. une commande par date compte chaque produit de sa grille sous le sien, avec la quantité de sa
 *    case, et deux commandes du même produit s'additionnent.
 *
 * Le total n'est pas un calcul de plus : il se pose dans `SaleLib::groupByProduct()`, sur la
 * population des rangs du tableau, donc il ne peut pas dire autre chose que la colonne « Paniers ».
 *
 * Décor : `SubscriptionFixtureTest`, transaction annulée à chaque méthode.
 *
 * Lancement : dev/test package=amap file=DistributionPreparation
 */
class DistributionPreparationTest extends SubscriptionFixtureTest {

	public function testTwoSubscriptionsToTheSameProductAreAdded(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$eProductSecond = $this->formula($eContract, 2.0);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);
		$this->engageNumber($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Léa'), $eProduct, $ePoint, $cDistribution, 2);
		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Inès'), $eProductSecond, $ePoint, $cDistribution);

		SaleLib::fillSales($eProducer, $eDistribution);

		$this->assertEquals(3.0, $this->preparation($eDistribution, $eProduct), 'les deux souscriptions au même produit ne sont pas additionnées');
		$this->assertEquals(1.0, $this->preparation($eDistribution, $eProductSecond), 'le second produit ne garde pas son propre total');

	}

	public function testAnAbsenceIsLeftOutAndItsPostponementIsCounted(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		if($this->assertDecorPresent($cDistribution->count() >= 2, 'une saison d\'au moins deux distributions pour éprouver un report') === FALSE) {
			return;
		}

		$eProducer = $this->producer($eContract);

		$eDistributionAbsent = $this->nth($cDistribution, 0);
		$eDistributionHost = $this->nth($cDistribution, 1);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);
		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Léa'), $eProduct, $ePoint, $cDistribution);

		$eSubscriptionDistribution = SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistributionAbsent)
			->get();

		// Écriture directe de l'absence et de son report : le geste `absent()` exige une date d'accueil
		// choisie dans un formulaire et refuse sur les ventes, deux contrôles que `build()` aurait faits
		// et que ce décor n'éprouve pas, la date d'accueil appartenant au contrat par construction.
		$eSubscriptionDistribution['status'] = SubscriptionDistribution::ABSENT;
		$eSubscriptionDistribution['postponedTo'] = $eDistributionHost;

		SubscriptionDistributionLib::update($eSubscriptionDistribution, ['status', 'postponedTo']);

		SaleLib::fillSales($eProducer, $eDistributionAbsent);

		$this->assertEquals(1.0, $this->preparation($eDistributionAbsent, $eProduct), 'la date déclarée absente est comptée');

		SaleLib::fillSales($eProducer, $eDistributionHost);

		$this->assertEquals(3.0, $this->preparation($eDistributionHost, $eProduct), 'le panier reporté n\'est pas compté sur sa date d\'accueil');

	}

	public function testAnOrderByDateWithoutOrderIsNotShown(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		if($this->assertDecorPresent($cDistribution->count() >= 2, 'une saison d\'au moins deux distributions pour une date sans commande') === FALSE) {
			return;
		}

		$eProducer = $this->producer($eContract);

		$eDistributionEmpty = $this->nth($cDistribution, 0);
		$eDistributionOrdered = $this->nth($cDistribution, 1);

		$eProductOrder = $this->formula($eContract, 2.0);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $eProduct, $ePoint, $cDistribution);

		// Une commande par date n'a de ligne que sur les dates où elle est posée (`getHome()`) : la
		// date laissée vide n'a donc pas de ligne, ce qu'une souscription sans cette date reproduit.
		// Le profil se pose après la signature, le formulaire refusant de souscrire ce profil.
		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Léa'), $eProductOrder, $ePoint, $cDistribution, [$eDistributionOrdered['id']]);

		$this->tune($eContract, ['profile' => Contract::ORDER_BY_DATE]);

		SaleLib::fillSales($eProducer, $eDistributionEmpty);

		$this->assertEquals(1.0, $this->preparation($eDistributionEmpty, $eProduct), 'témoin : le produit engagé sur la date n\'a pas son total');
		$this->assertFalse($eDistributionEmpty['cProduct']->offsetExists($eProductOrder['id']), 'le produit sans commande sur la date y forme un groupe');

		SaleLib::fillSales($eProducer, $eDistributionOrdered);

		$this->assertEquals(1.0, $this->preparation($eDistributionOrdered, $eProductOrder), 'la commande posée sur la date n\'est pas comptée');

	}

	public function testAnOrderByDateIsCountedByProduct(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);
		[$eProductSecond, $eCustomer] = $this->orderByDate($eStructureAmap, $eContract);

		$eProducer = $this->producer($eContract);
		$eDistribution = $this->nth($cDistribution, 0);

		$this->engageGrid($eStructureAmap, $eContract, $eCustomer, $ePoint, [
			$eDistribution['id'].'_'.$eProduct['id'] => '2',
			$eDistribution['id'].'_'.$eProductSecond['id'] => '1'
		]);

		$this->engageGrid($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Noé'), $ePoint, [
			$eDistribution['id'].'_'.$eProduct['id'] => '1',
			$this->nth($cDistribution, 1)['id'].'_'.$eProductSecond['id'] => '4'
		]);

		SaleLib::fillSales($eProducer, $eDistribution);

		$this->assertEquals(3.0, $this->preparation($eDistribution, $eProduct), 'les deux commandes du premier produit ne sont pas additionnées');
		$this->assertEquals(1.0, $this->preparation($eDistribution, $eProductSecond), 'le second produit ne compte pas la seule case de la date');

	}

	/** Une souscription à une autre quantité que celle de `post()`, par le même chemin que `engage()`. */
	protected function engageNumber(\structure\Structure $eStructureAmap, Contract $eContract, \selling\Customer $eCustomer, \product\Product $eProduct, \shop\Point $ePoint, \Collection $cDistribution, int $number): Subscription {

		$input = $this->post($eContract, $eCustomer, $eProduct, $ePoint, $cDistribution->getIds());
		$input['number'] = $number;

		$eSubscription = $this->subscribe($eStructureAmap, $eContract, $input);

		SubscriptionLib::sign($eSubscription, $this->consent());

		return $eSubscription;

	}

	protected function preparation(Distribution $eDistribution, \product\Product $eProduct): ?float {

		$cProduct = $eDistribution['cProduct'];

		if($cProduct->offsetExists($eProduct['id']) === FALSE) {
			return NULL;
		}

		return $cProduct[$eProduct['id']]['numberDistribution'];

	}

}
?>
