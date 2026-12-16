<?php
namespace amap;

/**
 * Ce que Mon espace prépare pour la carte de l'AMAP du tableau de bord, son deck, l'échéancier de tous les
 * contrats de l'onglet Règlements et la bande de l'espace, lu sur `$data` tel que chaque route le pose.
 * 1. « Le règlement » liste, dans l'ordre des dates, les échéances des seuls contrats dont la fiche liste
 *    l'échéancier, chacune avec sa souscription.
 * 2. Chaque producteur porte les souscriptions que l'adhérent tient chez lui.
 * 3. La bande de l'espace ne nomme plus de période : l'accueil n'en prépare aucune (décidé le 2026-11-21).
 * 4. La permanence de la date montrée va dans le deck, à l'arrivée comme après la flèche qui change de date, et la
 *    carte propose le premier poste où l'adhérent peut s'inscrire, ce qu'un jour d'absence du foyer n'est pas.
 *    « À faire » n'existe plus (onglet Permanences sans « À faire », arbitrage du 07/12).
 * 5. En mode bureau, la carte ne propose aucun poste ; sans permanences, ni poste ni permanence au deck.
 * 6. Dans une AMAP de deux points, la carte propose d'abord un poste du point où l'adhérent retire ses paniers,
 *    même quand l'autre point a un poste ouvert plus tôt, et nomme ce point.
 *
 * Décor : `SubscriptionFixtureTest`, deux contrats d'un même producteur souscrits par Lison, adhérente reliée au compte
 * salarié du décor, l'un réglé par l'échéancier en deux échéances, l'autre passé à la cagnotte après l'engagement,
 * qui garde en base une échéance que sa fiche ne liste plus, dans la transaction annulée de chaque méthode.
 *
 * Lancement : dev/test package=amap file=HomeGlance
 */
class HomeGlanceTest extends SubscriptionFixtureTest {

	protected function getTransactionModel(): \ModuleModel {
		return Configuration::model();
	}

	public function testHomePreparesWhatTheMemberHasToDo(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, $cDistribution, $eSubscriptionSchedule, $eSubscriptionWallet, $eCustomer] = $this->member();

		$eDutyHeld = $this->duty($this->nth($cDistribution, 0), 'Accueil', 1);
		$eDutyOpen = $this->duty($this->nth($cDistribution, 1), 'Distribution', 2);
		$this->signup($eDutyHeld, $eCustomer);

		$data = $this->home($eStructure);
		$dataPayment = $this->home($eStructure, '/reglements');

		$cSubscriptionPayment = SubscriptionPayment::model()
			->select(['id'])
			->whereSubscription($eSubscriptionSchedule)
			->sort(['dueAt' => SORT_ASC])
			->getCollection();

		$this->assertEquals(2, $cSubscriptionPayment->count(), 'le contrat réglé par l\'échéancier n\'a pas ses deux échéances');
		$this->assertEquals($cSubscriptionPayment->getIds(), $dataPayment->cSubscriptionPayment->getIds(), 'l\'échéancier de l\'accueil ne liste pas, dans l\'ordre des dates, les seules échéances du contrat qui les liste');
		$this->assertEquals([$eSubscriptionSchedule['id']], array_values(array_unique($dataPayment->cSubscriptionPayment->getColumnCollection('subscription')->getIds())), 'une échéance ne porte pas sa souscription');
		$contractName = Subscription::model()->select(['contract' => ['name']])->whereId($eSubscriptionSchedule)->get()['contract']['name'];
		$this->assertEquals($contractName, $dataPayment->cSubscriptionPayment->first()['subscription']['contract']['name'], 'la souscription d\'une échéance ne porte pas le nom de son contrat, qui la nomme');

		$this->assertEquals(1, $data->cProducer->count(), 'le décor n\'a pas son producteur');
		$cSubscriptionHeld = $data->cProducer->first()['cSubscriptionRunning'];
		$this->assertEquals([$eSubscriptionSchedule['id'], $eSubscriptionWallet['id']], $this->sorted($cSubscriptionHeld->getIds()), 'le producteur ne porte pas les deux contrats que l\'adhérente tient chez lui');

		$this->assertFalse(property_exists($data, 'seasonCurrent'), 'l\'accueil prépare encore une période pour la bande de l\'espace');

		// Une seule permanence, sur la date que le deck montre : elle est dans le deck.
		$this->assertEquals($this->getDeliveryDate($this->nth($cDistribution, 0)), $data->eDistributionHome['shopDate']['deliveryDate'], 'l\'accueil ne montre pas la première date');
		$this->assertEquals([$eDutyHeld['id']], $data->cVolunteerHome->getColumnCollection('duty')->getIds(), 'la permanence de la date montrée ne va pas dans le deck');
		$this->assertEquals($eDutyOpen['id'], $data->eDutyOpen['id'], 'la carte ne propose pas le premier poste où l\'adhérente peut s\'inscrire');
		$this->assertTrue($data->eDutyOpen['ePoint']->empty(), 'dans une AMAP d\'un seul point, la carte nomme le point du poste');

		// Le foyer s'absente de la date du poste, ses deux paniers reportés sur la suivante : « Où il manque du
		// monde » n'y propose plus rien, et la carte passe au poste de la date suivante.
		$eDutyLater = $this->duty($this->nth($cDistribution, 2), 'Accueil', 1);

		foreach([$eSubscriptionSchedule, $eSubscriptionWallet] as $eSubscription) {
			$this->absent($eSubscription, $this->nth($cDistribution, 1), $this->nth($cDistribution, 2));
		}

		$data = $this->home($eStructure);

		$this->assertEquals($eDutyLater['id'], $data->eDutyOpen['id'], 'la carte propose un poste le jour où le foyer est absent');

		// Deux permanences : celle de la date montrée reste au deck, la seconde se lit dans l'onglet Permanences.
		$this->signup($eDutyLater, $eCustomer);

		$data = $this->home($eStructure);

		$this->assertEquals([$eDutyHeld['id']], $data->cVolunteerHome->getColumnCollection('duty')->getIds(), 'avec deux permanences, le deck ne porte plus celle de sa date');

		// La flèche vers la date de la seconde, dans l'onglet Distributions : le deck la porte.
		$dateLater = $this->getDeliveryDate($this->nth($cDistribution, 2));

		$data = $this->home($eStructure, '/distribution', ['date' => $dateLater]);

		$this->assertEquals([$eDutyLater['id']], $data->cVolunteerHome->getColumnCollection('duty')->getIds(), 'sur la date de la seconde permanence, le deck ne la porte pas');

		// Sans `build()` : le mode se change sur la page des permanences, que `DutyTest` éprouve.
		$eConfiguration = ConfigurationLib::readByStructure($eStructure);
		$eConfiguration['dutyMode'] = Configuration::OFFICE;
		ConfigurationLib::update($eConfiguration, ['dutyMode']);

		$data = $this->home($eStructure);

		$this->assertTrue($data->eDutyOpen->empty(), 'en mode bureau, la carte propose un poste où l\'adhérente ne s\'inscrit pas');

		$this->features($eStructure, array_values(array_diff(Configuration::FEATURES, ['duties'])));

		$data = $this->home($eStructure);

		$this->assertTrue($data->eDutyOpen->empty(), 'sans permanences, la carte propose un poste');
		$this->assertTrue($data->cVolunteerHome->empty(), 'sans permanences, le deck porte une permanence');

	}

	public function testHomeProposesADutyAtTheMembersPointFirst(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$this->solePoint($this->getStructure($this->amap));
		$ePointHall = $this->hall($this->getStructure($this->amap));

		[$eStructure, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		$this->carry($cDistribution, $ePoint, $ePointHall);

		// Le point de l'adhérente vient second dans l'ordre de la saison : sinon « d'abord » se confondrait avec
		// l'ordre des points.
		$cPoint = DutyLib::getPoints($eStructure);
		[$ePointMine, $ePointOther] = $cPoint->first()->is($ePoint) ? [$ePointHall, $ePoint] : [$ePoint, $ePointHall];

		$this->duty($this->nth($cDistribution, 0), 'Accueil', 1, $ePointOther);
		$eDutyMine = $this->duty($this->nth($cDistribution, 1), 'Accueil', 1, $ePointMine);

		$eCustomer = $this->customer($eStructure, 'Lison', $this->getUser($this->userEmployee));
		$this->engage($eStructure, $eContract, $eCustomer, $eProduct, $ePointMine, $cDistribution);

		$this->features($eStructure, Configuration::FEATURES);

		$data = $this->home($eStructure);

		$this->assertEquals($eDutyMine['id'], $data->eDutyOpen['id'], 'la carte propose le poste ouvert le plus tôt, et non d\'abord un poste du point de l\'adhérente');
		$this->assertEquals($ePointMine['id'], $data->eDutyOpen['ePoint']['id'], 'la carte ne nomme pas le point du poste qu\'elle propose');

	}

	/**
	 * Lison et ses deux contrats, toutes fonctionnalités allumées : l'un réglé par l'échéancier en deux échéances,
	 * l'autre passé à la cagnotte, dont la fiche ne liste plus l'échéancier.
	 */
	private function member(): array {

		$this->connect(self::USER);

		[$eStructure, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene(3);

		// Sans `build()` : le décor veut un état du contrat, que `PaymentModeTest` éprouve par la route des réglages.
		$this->tune($eContract, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => [$this->day(10), $this->day(60)]]);

		$eContractWallet = $this->contractOther($eStructure, $eContract, $cDistribution, $eProduct);
		$this->tune($eContractWallet, ['paymentMode' => Contract::SCHEDULE, 'paymentDates' => [$this->day(20)]]);

		$eCustomer = $this->customer($eStructure, 'Lison', $this->getUser($this->userEmployee));
		$eSubscriptionSchedule = $this->engage($eStructure, $eContract, $eCustomer, $eProduct, $ePoint, $cDistribution);
		$eSubscriptionWallet = $this->engage($eStructure, $eContractWallet, $eCustomer, $eProduct, $ePoint, $cDistribution);

		// Sans `build()`, pour la même raison. Le second contrat passe à la cagnotte après l'engagement : son
		// échéance reste en base, et sa fiche ne la liste plus. L'accueil ne doit pas la lister non plus.
		$this->tune($eContractWallet, ['paymentMode' => Contract::WALLET]);
		$this->assertEquals(1, SubscriptionPayment::model()->whereSubscription($eSubscriptionWallet)->count(), 'le contrat passé à la cagnotte n\'a plus son échéance');

		$this->features($eStructure, Configuration::FEATURES);

		return [$eStructure, $cDistribution, $eSubscriptionSchedule, $eSubscriptionWallet, $eCustomer];

	}

	/** Sans `build()` : le décor veut un poste tel quel, le formulaire du bureau n'est pas ce qui s'éprouve ici. */
	private function duty(Distribution $eDistribution, string $name, int $places, \shop\Point $ePoint = new \shop\Point()): Duty {

		$eDuty = new Duty([
			'distribution' => $eDistribution,
			'point' => $ePoint,
			'name' => $name,
			'places' => $places
		]);

		DutyLib::create($eDuty);

		return $eDuty;

	}

	/** Sans `build()` : l'inscription de l'adhérent est éprouvée par `VolunteerTest`, le décor la veut posée. */
	private function signup(Duty $eDuty, \selling\Customer $eCustomer): void {

		$eVolunteer = VolunteerLib::getNew(DutyLib::getById($eDuty['id']));
		$eVolunteer['customer'] = $eCustomer;

		VolunteerLib::create($eVolunteer);

	}

	/** Un second point de retrait, nommé à part à chaque lancement : la transaction défait la ligne, pas l'unique sur le nom. */
	private function hall(\structure\Structure $eStructure): \shop\Point {

		$ePoint = new \shop\Point([
			'structure' => $eStructure,
			'type' => \shop\Point::PLACE,
			'mode' => NULL,
			'slotStart' => NULL,
			'slotEnd' => NULL
		]);

		$fw = new \FailWatch();

		$ePoint->build(\shop\PointLib::getPropertiesCreate()($ePoint), [
			'name' => 'zzTest Halle '.uniqid(),
			'address' => 'Place du Marché',
			'place' => '69670 Vaugneray'
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('point refusé : '.json_encode($fw->get())));

		\shop\PointLib::create($ePoint);

		return $ePoint;

	}

	/** L'absence de l'adhérente sur une date, son panier reporté sur une autre, par le geste du produit. */
	private function absent(Subscription $eSubscription, Distribution $eDistribution, Distribution $eDistributionHost): void {

		$eSubscriptionDistribution = SubscriptionDistribution::model()
			->select(SubscriptionDistribution::getSelection())
			->whereSubscription($eSubscription)
			->whereDistribution($eDistribution)
			->get();

		SubscriptionDistributionLib::absent($eSubscriptionDistribution, ['postponedTo' => (string)$eDistributionHost['id']]);

	}

	/** Sans `build()` : l'interrupteur de l'écran poste une fonctionnalité à la fois, le décor en veut plusieurs. */
	private function features(\structure\Structure $eStructure, array $features): void {

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);
		$eConfiguration['features'] = $features;

		ConfigurationLib::update($eConfiguration, ['features']);

	}

	/** L'accueil tel que sa route le prépare pour l'adhérente, ou la flèche qui change de date (`/distribution`). */
	private function home(\structure\Structure $eStructure, string $route = '', array $get = []): \stdClass {

		// `ConfigurationLib::getByStructure()` mémoïse la ligne par structure pour tout le processus.
		$this->forgetSeed();

		$this->connect($this->userEmployee);

		$data = $this->viewData('amap/'.$eStructure['id'].$route, $get);

		$this->connect(self::USER);

		return $data;

	}

	private function sorted(array $ids): array {

		sort($ids);

		return $ids;

	}

}
?>
