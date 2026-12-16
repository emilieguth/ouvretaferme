<?php
namespace amap;

/**
 * Ce que la fiche de l'adhérent compte, et les rendus de l'AMAP qu'aucun autre test ne fait tourner.
 *
 * Ce qui s'y prouve :
 * 1. la fiche de l'adhérent compte des paniers et non des dates : une absence reportée retire un
 *    panier à la date quittée et le pose sur sa date d'accueil ; les absences se comptent « 1 sur 2 » ;
 * 2. la création d'une AMAP, la confirmation de son pays et les deux e-mails de permanence se rendent ;
 * 3. les tuiles des paniers comptent sur le total facturé, celui de la fiche du bureau, qui dépasse
 *    les paniers faits et à venir quand la date d'accueil d'une absence reportée est annulée ;
 * 4. la liste vide d'une structure archivée dans une AMAP ouverte le dit, pas celle d'une AMAP fermée.
 *
 * Décor : `SubscriptionFixtureTest`. La saison part à trente jours, donc toutes ses dates sont à
 * venir et aucun panier n'est livré.
 *
 * Lancement : dev/test package=amap file=Vocabulary
 */
class VocabularyTest extends SubscriptionFixtureTest {

	public function testTheRecordCountsBaskets(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->tune($eContract, ['absence' => Contract::POSTPONE, 'absencesMax' => 2]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Inès'), $eProduct, $ePoint, $cDistribution);

		$eDistributionHost = $this->nth($cDistribution, 2);

		SubscriptionDistributionLib::absent(
			SubscriptionDistribution::model()
				->select(SubscriptionDistribution::getSelection())
				->whereSubscription($eSubscription)
				->whereDistribution($this->nth($cDistribution, 1))
				->get(),
			['postponedTo' => (string)$eDistributionHost['id']]
		);

		[$countsByDeliveryDate, $absent, $absencesAllowed] = $this->recordCounts($eSubscription);

		$this->assertEquals(0, $countsByDeliveryDate['deliveredBaskets'], 'la fiche ne compte pas les paniers livrés');
		$this->assertEquals($cDistribution->count(), $countsByDeliveryDate['upcomingBaskets'], 'la fiche ne compte pas le panier reporté dans les paniers à venir');
		$this->assertEquals([1, 2], [$absent, $absencesAllowed], 'les absences ne se lisent pas « 1 sur 2 »');

	}

	/**
	 * Le collectif annule la date d'accueil après le report : `postponedTo` reste posé sur la ligne
	 * quittée, et le panier reporté ne doit plus compter sur une date qui n'aura pas lieu. L'absence
	 * reste facturée : les tuiles des paniers comptent sur le total facturé, celui de la fiche du bureau,
	 * qui dépasse alors les paniers faits et à venir.
	 */
	public function testACanceledHostCarriesNoBasket(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->tune($eContract, ['absence' => Contract::POSTPONE, 'absencesMax' => 2]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Sacha'), $eProduct, $ePoint, $cDistribution);

		$eDistributionHost = $this->nth($cDistribution, 2);

		SubscriptionDistributionLib::absent(
			SubscriptionDistribution::model()
				->select(SubscriptionDistribution::getSelection())
				->whereSubscription($eSubscription)
				->whereDistribution($this->nth($cDistribution, 1))
				->get(),
			['postponedTo' => (string)$eDistributionHost['id']]
		);

		$this->connect(self::USER);
		$this->cancelAll(new \Collection([$eDistributionHost['id'] => $eDistributionHost]));
		$this->connect($this->userProducer);

		[$countsByDeliveryDate, , , $billedDistributions] = $this->recordCounts($eSubscription);

		$this->assertEquals($cDistribution->count() - 2, $countsByDeliveryDate['upcomingBaskets'], 'le panier reporté compte encore sur une date d\'accueil annulée');
		$this->assertEquals($cDistribution->count() - 1, $billedDistributions, 'le total des tuiles ne compte pas l\'absence dont la date d\'accueil est annulée');

	}

	public function testTheRecordSaysNoAbsenceIsPossible(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$this->tune($eContract, ['absence' => Contract::DEDUCT, 'absencesMax' => 0]);

		$eSubscription = $this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Rémi'), $eProduct, $ePoint, $cDistribution);

		[, $absent, $absencesAllowed] = $this->recordCounts($eSubscription);

		$this->assertEquals([0, 0], [$absent, $absencesAllowed], 'la tuile des absences ne dit pas qu\'aucune n\'est possible');

	}

	public function testTheReopenedContractNamesItsFormulas(): void {

		$eStructure = new \structure\Structure(['id' => 1, 'name' => 'Ferme du Coteau']);

		$eProducer = new Producer([
			'id' => 1,
			'producer' => $eStructure,
			'amap' => new \structure\Structure(['id' => 2, 'name' => 'AMAP des Vergers', 'logo' => NULL])
		]);

		$this->assertTrue(ContractUi::getTunnelHeader($eStructure, $eProducer, Contract::PRODUCER) !== '', 'l\'en-tête du tunnel ne se rend pas');

	}

	public function testTheCreationFormsRender(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->amap);

		$create = new \structure\StructureAmapUi()->getCreateForm(new \util\FormUi(), new \structure\Structure(['type' => \structure\Structure::AMAP, 'legalCountry' => $eStructure['legalCountry']]));

		$this->assertTrue($create !== '', 'le formulaire de création ne se rend pas');

		$eStructure['isLegal'] = TRUE;
		$eStructure['verifiedCountry'] = FALSE;

		$legal = new \structure\StructureUi()->getLegalForm($eStructure, TRUE);

		$this->assertTrue($legal !== '', 'la confirmation du pays ne se rend pas');

	}

	public function testTheDutyMailsRender(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eConfiguration = new Configuration(['amap' => $this->getStructure($this->amap)]);

		$eDistribution = new Distribution([
			'shopDate' => new \shop\Date(['deliveryDate' => $this->day(30)]),
			'withYear' => FALSE,
			'slotStart' => NULL,
			'slotEnd' => NULL,
			'cPoint' => new \Collection()
		]);

		$eDuty = new Duty(['distribution' => $eDistribution, 'name' => 'Accueil', 'ePoint' => new \shop\Point(), 'eConfiguration' => $eConfiguration, 'eCustomer' => new \selling\Customer(['firstName' => 'Camille', 'lastName' => 'Martin', 'name' => 'Camille Martin'])]);

		[, $remind] = MailUi::getDutyRemindMail($eDuty, new \mail\Customize());
		[, $withdrawal] = MailUi::getDutyWithdrawalMail($eConfiguration, $eDuty);

		$this->assertTrue($remind !== '', 'le rappel de la permanence ne se rend pas');
		$this->assertTrue($withdrawal !== '', 'l\'appel au collectif ne se rend pas');

	}

	public function testTheEmptyListSaysWhoLeft(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureProducer = $this->getStructure($this->structureSecond);

		if($this->assertDecorPresent(ProducerLib::hasArchivedInActiveAmap($eStructureProducer) === FALSE, 'la structure du décor n\'est sortie d\'aucune AMAP ouverte') === FALSE) {
			return;
		}

		$eProducer = $this->link($this->structureSecond);

		$this->assertFalse(ProducerLib::hasArchivedInActiveAmap($eStructureProducer), 'un rattachement actif se lit comme une sortie');

		ProducerLib::archive($eProducer);

		$this->assertTrue(ProducerLib::hasArchivedInActiveAmap($eStructureProducer), 'la sortie par une AMAP ouverte ne se lit pas');

		// Sans `build()` ni `CloseLib` : la fermeture refuserait une AMAP qui a encore des contrats dans
		// le décor, et le cas ne demande que l'état fermé de l'AMAP.
		\structure\Structure::model()->update($this->getStructure($this->amap), ['status' => \structure\Structure::CLOSED]);

		$this->assertFalse(ProducerLib::hasArchivedInActiveAmap($eStructureProducer), 'une AMAP fermée se lit comme pouvant faire revenir la structure');

	}

	/**
	 * Ce que les tuiles de la fiche comptent, préparé comme la fiche le prépare : les paniers par date,
	 * les absences posées, celles que le contrat permet, et le total facturé sur lequel les tuiles
	 * des paniers comptent.
	 */
	private function recordCounts(Subscription $eSubscription): array {

		$eSubscriptionRead = SubscriptionLib::getById($eSubscription['id']);
		$cSubscriptionDistribution = SubscriptionDistributionLib::getBySubscription($eSubscriptionRead);
		SubscriptionDistributionLib::fillInContract($eSubscriptionRead, $cSubscriptionDistribution);
		SubscriptionLib::fillAmounts($eSubscriptionRead, $eSubscriptionRead['keptInContract'], $eSubscriptionRead['absentInContract']);
		$counts = SubscriptionDistributionLib::countBySubscription($eSubscriptionRead);

		return [
			SubscriptionDistributionLib::countKeptByDeliveryDate($eSubscriptionRead, $cSubscriptionDistribution->find(fn(SubscriptionDistribution $eSubscriptionDistribution) => $eSubscriptionDistribution['inContract'])),
			$eSubscriptionRead['absentInContract'],
			SubscriptionLib::getAbsencesAllowed($eSubscriptionRead['contract'], $eSubscriptionRead['absencesSigned'], $counts[SubscriptionDistribution::KEPT] + $counts[SubscriptionDistribution::ABSENT] + $counts[SubscriptionDistribution::DEDUCTED]),
			$eSubscriptionRead['billedDistributions']
		];

	}

}
